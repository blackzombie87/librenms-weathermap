<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use LibrenmsWeathermap\Editor\EditorPage;
use LibrenmsWeathermap\Http\Editor\ActionRunner;
use LibrenmsWeathermap\Http\Editor\EditorActions;
use LibrenmsWeathermap\Http\Editor\EditorResult;
use LibrenmsWeathermap\Http\Editor\PickerSearch;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Support\ArtisanProcess;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/**
 * Editor endpoint: GET|POST /plugin/weathermap/editor?action=...&mapname=... (contract A7).
 *
 * Port of upstream 2.2.2 weathermap-cacti-plugin-editor.php minus the Cacti UI. The action allowlist and the
 * GET/POST rules live in {@see EditorActions}; engine access and output capture in {@see ActionRunner}.
 */
final class EditorController extends Controller
{
    /** Container key for the page data builder, `callable(string $configPath, string $mapName): array` (A7). */
    public const PAGE_BUILDER = 'weathermap.editor.page-builder';

    public function __invoke(Request $request): SymfonyResponse
    {
        $action = $request->input('action') ?? '';
        if (! is_string($action)) {
            abort(400);
        }

        $kind = EditorActions::classify($action);
        if ($kind === 'unsupported') {
            abort(404);
        }
        if ($kind === 'unknown') {
            abort(400);
        }
        if ($kind === 'write' && ! $request->isMethod('POST')) {
            abort(405, 'Use POST.', ['Allow' => 'POST']);
        }

        $mapname = $request->input('mapname', '');
        if (! is_string($mapname)) {
            abort(404); // an array or other non-string value is an invalid map name, not a server error
        }
        if ($mapname === '') {
            return redirect()->route('weathermap.manage.index');
        }
        // S2: the map name must be exactly a valid config file name (weathermap_maps filename regex, no path parts)
        $valid = WeathermapMap::sanitizeConfigName($mapname) === $mapname;
        $map = $valid ? WeathermapMap::where('configfile', $mapname)->first() : null;
        try {
            if ($map === null || ! is_file($map->configPath())) {
                abort(404);
            }
        } catch (\InvalidArgumentException) {
            abort(404);
        }

        if ($action === 'graphs' || $action === 'datasources') {
            return response()->json((new PickerSearch)->search($action, $request->all(), $request->user()));
        }

        if ($action === 'draw') {
            return $this->draw($request, $map);
        }

        $result = (new ActionRunner)->run($request, $map, $action, $this->pageBuilder());

        return $result->pageData !== null
            ? $this->page($request, $result)
            : $this->respond($request, $action, $result);
    }

    /**
     * Preview PNG: one path only, the `weathermap:editor-preview` command in a child process (D4). Every request
     * renders to its own temp file `map-{id}.editor.{token}.png` in the output dir, which is deleted after sending,
     * so concurrent requests never share a file. The "show VIAs" / "show relative" settings come from the
     * `wmeditor` cookie, like upstream drawMap() reads them.
     */
    private function draw(Request $request, WeathermapMap $map): SymfonyResponse
    {
        $selected = $request->input('selected', '');
        if (! is_string($selected) || preg_match('/^(NODE|LINK):[^\r\n\0]{1,200}$/D', $selected) !== 1) {
            $selected = '';
        }

        [$overlay, $relative] = ActionRunner::editorPrefs($request);

        $token = bin2hex(random_bytes(8));
        $png = $map->outputBasePath() . '.editor.' . $token . '.png';
        $args = ['weathermap:editor-preview', (string) $map->id, '--token=' . $token];
        if ($selected !== '') {
            $args[] = '--selected=' . $selected;
        }
        if ($overlay) {
            $args[] = '--overlay';
        }
        if ($relative) {
            $args[] = '--relative-overlay';
        }

        try {
            // same injectable runner as the manage page (tests bind a callable instead of spawning artisan)
            $process = app()->bound(ManagementController::RUNNER_BINDING)
                ? app(ManagementController::RUNNER_BINDING)($args)
                : ArtisanProcess::run($args, 60);
        } catch (ProcessTimedOutException) {
            @unlink($png);

            return $this->previewFailed();
        }

        if (! $process->isSuccessful() || ! is_file($png)) {
            @unlink($png);

            return $this->previewFailed();
        }

        return response()->file($png, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'no-store',
        ])->deleteFileAfterSend(true);
    }

    private function previewFailed(): Response
    {
        return response('Editor preview failed.', 500, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    private function page(Request $request, EditorResult $result): SymfonyResponse
    {
        [$overlay, $relative, $grid] = ActionRunner::editorPrefs($request);

        return response()->view('weathermap::editor', $result->pageData)
            ->cookie('wmeditor', ($overlay ? '1' : '0') . ':' . ($relative ? '1' : '0') . ':' . $grid, 60 * 24 * 365);
    }

    private function respond(Request $request, string $action, EditorResult $result): Response
    {
        $response = response($result->body, $result->status);
        if ($result->contentType !== null) {
            $response->header('Content-Type', $result->contentType);
        }
        $response->header('X-Content-Type-Options', 'nosniff');

        if ($action === 'editor_settings' && $result->status < 400) {
            $response->cookie(
                'wmeditor',
                (int) $request->input('editorsettings_showvias', 0)
                . ':' . (int) $request->input('editorsettings_showrelative', 0)
                . ':' . (int) $request->input('editorsettings_gridsnap', 0),
                60 * 24 * 365
            );
        }

        return $response;
    }

    /** @return callable(string, string): array<string, mixed> */
    private function pageBuilder(): callable
    {
        return app()->bound(self::PAGE_BUILDER)
            ? app(self::PAGE_BUILDER)
            : [EditorPage::class, 'data'];
    }
}
