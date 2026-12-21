<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Support\ArtisanProcess;
use LibrenmsWeathermap\WeathermapSettings;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class ManagementController extends Controller
{
    /** Container key for an injectable `callable(list<string>): Process` that replaces ArtisanProcess::run(). */
    public const RUNNER_BINDING = 'weathermap.artisan-runner';

    public function index(): View
    {
        return view('weathermap::manage', [
            'maps' => WeathermapMap::orderBy('sortorder')->orderBy('id')->get(),
            'settings' => WeathermapSettings::resolve(),
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'config' => 'required|file|max:512', // .conf files are small; 512 KB is generous
        ]);

        $file = $request->file('config');
        $name = WeathermapMap::sanitizeConfigName(basename($file->getClientOriginalName()));

        if ($name === null) {
            return back()->with('wm_error', 'Invalid file name: use letters, digits, ., _, - and the .conf extension.');
        }

        $configsDir = WeathermapSettings::resolve()['configs_dir'];

        if (! is_dir($configsDir) && ! mkdir($configsDir, 0775, true) && ! is_dir($configsDir)) {
            return back()->with('wm_error', "Cannot create configs directory: $configsDir");
        }

        if (file_exists($configsDir . '/' . $name)) {
            return back()->with('wm_error', "A config named '$name' already exists. Delete the map first or use another name.");
        }

        $file->move($configsDir, $name);
        $map = WeathermapMap::firstOrCreate(['configfile' => $name]);

        return back()->with('wm_success', "Uploaded '$name' (map #{$map->id}). It renders on the next scheduled run, or use Render now.");
    }

    public function create(Request $request): RedirectResponse
    {
        $input = trim($request->validate(['name' => 'required|string|max:100'])['name']);
        $name = WeathermapMap::sanitizeConfigName(str_ends_with($input, '.conf') ? $input : $input . '.conf');

        if ($name === null) {
            return back()->with('wm_error', 'Invalid map name: use letters, digits, ., _, - and the .conf extension.');
        }

        $settings = WeathermapSettings::resolve();
        $configsDir = $settings['configs_dir'];

        if (! is_dir($configsDir) && ! mkdir($configsDir, 0775, true) && ! is_dir($configsDir)) {
            return back()->with('wm_error', "Cannot create configs directory: $configsDir");
        }

        $path = $configsDir . '/' . $name;

        if (file_exists($path)) {
            return back()->with('wm_error', "A config named '$name' already exists.");
        }

        // One create path (D4): the upstream new-map preset, written by the engine's own WriteConfig()
        try {
            $created = EngineBoot::run(function () use ($path): bool {
                EngineBoot::loadEditorLibraries();
                $map = new \WeatherMap;
                $map->context = 'editor';
                require_once EngineBoot::corePath() . '/lib/editor.new-map-preset.php';
                wm_new_map_preset($map);

                return (bool) $map->WriteConfig($path, true);
            }, $settings);
        } catch (Throwable $e) {
            report($e);
            $created = false;
        }

        if (! $created || ! is_file($path)) {
            return back()->with('wm_error', "Could not create '$name'.");
        }

        WeathermapMap::firstOrCreate(['configfile' => $name]);

        return redirect()->route('weathermap.editor', ['mapname' => $name]);
    }

    public function toggle(WeathermapMap $map): RedirectResponse
    {
        $map->active = ! $map->active;
        $map->save();

        return back()->with('wm_success', sprintf("Map '%s' %s.", $map->title(), $map->active ? 'activated' : 'deactivated'));
    }

    public function reorder(WeathermapMap $map, Request $request): RedirectResponse
    {
        $direction = $request->validate(['direction' => 'required|in:up,down'])['direction'];

        // one order everywhere: sortorder, id. Maps created with equal sortorder (default 0) are first given
        // distinct values in that order, so "directly above/below" is well defined.
        $ordered = WeathermapMap::orderBy('sortorder')->orderBy('id')->get()->values();
        if ($ordered->pluck('sortorder')->unique()->count() !== $ordered->count()) {
            $this->normalizeSortOrder();
            $ordered = WeathermapMap::orderBy('sortorder')->orderBy('id')->get()->values();
        }

        $index = $ordered->search(fn (WeathermapMap $m): bool => $m->id === $map->id);
        $neighbour = $index === false ? null : $ordered->get($direction === 'up' ? $index - 1 : $index + 1);

        if ($index !== false && $neighbour !== null) {
            $current = $ordered->get($index);
            [$current->sortorder, $neighbour->sortorder] = [$neighbour->sortorder, $current->sortorder];
            $current->save();
            $neighbour->save();
        }

        return back();
    }

    public function destroy(WeathermapMap $map, Request $request): RedirectResponse
    {
        $deleteConfig = $request->boolean('delete_config');
        $title = $map->title();
        $configPath = null;

        if ($deleteConfig) {
            try {
                $configPath = $map->configPath();
            } catch (InvalidArgumentException) {
                $configPath = null; // an invalid name never points at a file we manage
            }
        }

        foreach ([...$map->outputPaths(), ...$map->strayOutputPaths()] as $file) {
            @unlink($file);
        }

        if ($configPath !== null && is_file($configPath)) {
            @unlink($configPath);
        }

        $map->delete();

        return back()->with('wm_success', $deleteConfig
            ? "Map '$title' removed, including its config file."
            : "Map '$title' removed. The config file was kept in the configs directory and is rediscovered on the next render run; delete it there or tick 'also delete config file' to remove it for good.");
    }

    public function viewConfig(WeathermapMap $map): View
    {
        $path = $this->configPathOr404($map);

        return view('weathermap::config', [
            'map' => $map,
            'path' => $path,
            'content' => is_file($path) ? file_get_contents($path) : null,
        ]);
    }

    /**
     * Render a single map synchronously in a CLI subprocess (B11). Keeps the weathermap engine out of the web
     * request while giving immediate feedback.
     */
    public function render(WeathermapMap $map): RedirectResponse
    {
        $this->configPathOr404($map);

        try {
            $process = $this->runArtisan(['weathermap:generate', '--map=' . $map->id, '--force']);
        } catch (ProcessTimedOutException) {
            return back()->with('wm_error', 'Rendering took longer than 60 seconds and was stopped. Try again, or render with `lnms weathermap:generate` on the command line.');
        }
        $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());

        return back()->with(
            $process->isSuccessful() ? 'wm_success' : 'wm_error',
            mb_strimwidth($output ?: 'weathermap:generate produced no output', 0, 500, '…')
        );
    }

    /**
     * Save the plugin settings (B15/S1). Only the editable keys are validated and written; every other stored
     * key is kept, because LibreNMS' own update replaces the whole settings array.
     */
    public function saveSettings(Request $request, PluginManagerInterface $plugins): RedirectResponse
    {
        $data = $request->validate([
            'settings.default_in_ds' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'settings.default_out_ds' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'settings.thumb_size' => ['required', 'integer', 'between:50,1000'],
        ]);

        $current = $plugins->getSettings(WeathermapSettings::PLUGIN_NAME);
        $plugins->setSettings(WeathermapSettings::PLUGIN_NAME, array_merge($current, [
            'default_in_ds' => $data['settings']['default_in_ds'],
            'default_out_ds' => $data['settings']['default_out_ds'],
            'thumb_size' => (int) $data['settings']['thumb_size'],
        ]));

        return back()->with('wm_success', 'Settings saved.');
    }

    /**
     * @param  list<string>  $args
     */
    private function runArtisan(array $args): Process
    {
        // tests (and anything else) may bind a runner callable under this key instead of spawning artisan
        if (app()->bound(self::RUNNER_BINDING)) {
            return app(self::RUNNER_BINDING)($args);
        }

        return ArtisanProcess::run($args, 60);
    }

    private function configPathOr404(WeathermapMap $map): string
    {
        try {
            return $map->configPath();
        } catch (InvalidArgumentException) {
            abort(404);
        }
    }

    private function normalizeSortOrder(): void
    {
        WeathermapMap::orderBy('sortorder')->orderBy('id')->get()
            ->each(fn (WeathermapMap $m, int $i) => $m->forceFill(['sortorder' => $i])->save());
    }
}
