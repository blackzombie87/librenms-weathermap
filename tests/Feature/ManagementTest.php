<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use LibrenmsWeathermap\Hooks\SettingsPage;
use LibrenmsWeathermap\Http\Controllers\ManagementController;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Tests\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class ManagementTest extends TestCase
{
    use RefreshDatabase;

    private string $configs;

    private string $output;

    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        // WP-09 registers the real editor route; a placeholder keeps the views renderable here
        if (! Route::has('weathermap.editor')) {
            $router->middleware('web')->get('plugin/weathermap/editor', fn () => 'editor')->name('weathermap.editor');
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $storage = $this->tempDir();
        $this->app->useStoragePath($storage);
        $this->configs = $storage . '/app/weathermap/configs';
        $this->output = $storage . '/app/weathermap/output';
        mkdir($this->configs, 0775, true);
        mkdir($this->output, 0775, true);

        $layouts = $this->tempDir();
        mkdir($layouts . '/layouts');
        file_put_contents($layouts . '/layouts/librenmsv1.blade.php', "@yield('content')");
        $this->app['view']->addLocation($layouts);

        $this->actingAsUser(['global-read', 'admin', 'plugin.admin']);
    }

    private function map(string $configfile = 'core.conf'): WeathermapMap
    {
        file_put_contents($this->configs . '/' . $configfile, "WIDTH 100\n");

        return WeathermapMap::create(['configfile' => $configfile]);
    }

    public function test_settings_round_trip_keeps_every_key(): void
    {
        $this->pluginManager()->settings['weathermap'] = ['future_key' => 'keep-me', 'thumb_size' => 250];

        // what the hook hands to the view, and what the view re-posts
        $data = (new SettingsPage)->handle('weathermap', $this->pluginManager()->getSettings('weathermap'));
        $this->assertSame('weathermap::settings', $data['content_view']);
        $html = view('weathermap::settings', $data['settings'])->render();
        $this->assertStringContainsString('name="settings[future_key]" value="keep-me"', $html);
        $this->assertStringNotContainsString('settings[rrdtool]', $html);
        $this->assertStringNotContainsString('settings[configs_dir]', $html);
        $this->assertStringContainsString('(not used)', $html);

        $this->post(route('weathermap.manage.settings'), [
            'settings' => ['future_key' => 'keep-me', 'default_in_ds' => 'IN', 'default_out_ds' => 'OUT', 'thumb_size' => '300'],
        ])->assertRedirect();

        $this->assertSame(
            ['future_key' => 'keep-me', 'thumb_size' => 300, 'default_in_ds' => 'IN', 'default_out_ds' => 'OUT'],
            $this->pluginManager()->getSettings('weathermap')
        );
    }

    public function test_save_keeps_stored_keys_even_when_not_reposted(): void
    {
        $this->pluginManager()->settings['weathermap'] = ['future_key' => 'keep-me'];

        $this->post(route('weathermap.manage.settings'), [
            'settings' => ['default_in_ds' => 'IN', 'default_out_ds' => 'OUT', 'thumb_size' => '100'],
        ]);

        $this->assertSame('keep-me', $this->pluginManager()->getSettings('weathermap')['future_key']);
    }

    public function test_thumb_size_out_of_range_is_rejected(): void
    {
        $this->pluginManager()->settings['weathermap'] = ['thumb_size' => 250];

        foreach (['5000', '49', 'abc'] as $bad) {
            $this->post(route('weathermap.manage.settings'), [
                'settings' => ['default_in_ds' => 'IN', 'default_out_ds' => 'OUT', 'thumb_size' => $bad],
            ])->assertSessionHasErrors('settings.thumb_size');
        }
        $this->assertSame(['thumb_size' => 250], $this->pluginManager()->getSettings('weathermap'));
    }

    public function test_invalid_config_name_in_db_yields_404_and_configpath_throws(): void
    {
        $map = WeathermapMap::create(['configfile' => '../../.env']);

        $this->get(route('weathermap.manage.config', $map))->assertNotFound();
        $this->post(route('weathermap.manage.render', $map))->assertNotFound();

        $this->expectException(\InvalidArgumentException::class);
        $map->configPath();
    }

    public function test_config_name_rules(): void
    {
        foreach (['a.conf', 'A-b_c.1.conf', '9.conf'] as $ok) {
            $this->assertSame($ok, WeathermapMap::sanitizeConfigName($ok));
        }
        foreach (['', '../a.conf', 'a/b.conf', '.hidden.conf', 'a.conf.php', 'a.txt', "a\n.conf", '-a.conf'] as $bad) {
            $this->assertNull(WeathermapMap::sanitizeConfigName($bad), $bad);
        }
    }

    public function test_view_config_shows_file(): void
    {
        $map = $this->map();

        $this->get(route('weathermap.manage.config', $map))->assertOk()->assertSee('WIDTH 100');
    }

    private function createOutputs(WeathermapMap $map): void
    {
        foreach ($map->outputPaths() as $file) {
            file_put_contents($file, 'x');
        }
    }

    public function test_delete_removes_all_four_outputs_and_keeps_config_by_default(): void
    {
        $map = $this->map();
        $this->createOutputs($map);
        $this->assertCount(4, $map->outputPaths());
        $this->assertStringEndsWith('.editor.png', $map->outputPaths()[3]);

        $this->post(route('weathermap.manage.delete', $map))->assertRedirect();

        foreach ($map->outputPaths() as $file) {
            $this->assertFileDoesNotExist($file);
        }
        $this->assertFileExists($this->configs . '/core.conf');
        $this->assertDatabaseMissing('weathermap_maps', ['configfile' => 'core.conf']);
    }

    public function test_delete_with_checkbox_removes_the_config(): void
    {
        $map = $this->map();
        $this->createOutputs($map);

        $this->post(route('weathermap.manage.delete', $map), ['delete_config' => '1'])->assertRedirect();

        $this->assertFileDoesNotExist($this->configs . '/core.conf');
        foreach ($map->outputPaths() as $file) {
            $this->assertFileDoesNotExist($file);
        }
    }

    public function test_delete_with_checkbox_never_touches_files_for_an_invalid_name(): void
    {
        file_put_contents($this->configs . '/../secret.conf', 'x');
        $map = WeathermapMap::create(['configfile' => '../secret.conf']);

        $this->post(route('weathermap.manage.delete', $map), ['delete_config' => '1'])->assertRedirect();

        $this->assertFileExists($this->configs . '/../secret.conf');
    }

    public function test_manage_page_renders_with_checkbox_and_plugin_page_link(): void
    {
        $this->map();

        $this->get(route('weathermap.manage.index'))->assertOk()
            ->assertSee('name="delete_config"', false)
            ->assertSee('rediscovered', false)
            ->assertSee(route('plugin.page', ['plugin' => 'weathermap']), false)
            ->assertSee(route('weathermap.editor', ['mapname' => 'core.conf']), false);
    }

    public function test_manage_page_markup_for_actions_and_add_map_forms(): void
    {
        $this->map();
        $html = $this->get(route('weathermap.manage.index'))->assertOk()->getContent();

        $this->assertStringContainsString('btn btn-sm btn-primary', $html);
        $this->assertStringContainsString('border-left: 1px solid #ddd', $html);
        $this->assertStringContainsString('<th style="white-space: nowrap;">Actions</th>', $html);
        $this->assertStringContainsString('Upload an existing .conf', $html);
        $this->assertStringContainsString('Create an empty map', $html);
        $this->assertStringContainsString('action="' . route('weathermap.manage.upload') . '"', $html);
        $this->assertStringContainsString('action="' . route('weathermap.manage.create') . '"', $html);
        $this->assertStringContainsString('name="config" accept=".conf" required', $html);
        $this->assertStringContainsString('name="name" placeholder="newmap.conf" required', $html);
        $this->assertGreaterThanOrEqual(5, substr_count($html, 'name="_token"'));
        $this->assertStringContainsString('discovered automatically on the next render run', $html);
    }

    public function test_render_now_builds_a_cli_artisan_command(): void
    {
        $map = $this->map();
        $captured = null;
        $this->app->instance(ManagementController::RUNNER_BINDING, function (array $args) use (&$captured): Process {
            $captured = $args;
            $process = new Process([PHP_BINARY, '-r', 'echo "rendered";']);
            $process->run();

            return $process;
        });

        $this->post(route('weathermap.manage.render', $map))->assertSessionHas('wm_success', 'rendered');

        $this->assertSame(['weathermap:generate', '--map=' . $map->id, '--force'], $captured);
    }

    public function test_artisan_process_command_line_is_a_cli_php(): void
    {
        $this->assertSame(PHP_BINARY, \LibrenmsWeathermap\Support\ArtisanProcess::phpBinary());
    }

    public function test_upload_jails_the_file_name(): void
    {
        $this->post(route('weathermap.manage.upload'), [
            'config' => UploadedFile::fake()->createWithContent('../evil.php', 'x'),
        ])->assertSessionHas('wm_error');
        $this->assertSame([], glob($this->configs . '/*'));

        $this->post(route('weathermap.manage.upload'), [
            'config' => UploadedFile::fake()->createWithContent('good.conf', "WIDTH 10\n"),
        ])->assertSessionHas('wm_success');
        $this->assertFileExists($this->configs . '/good.conf');
        $this->assertDatabaseHas('weathermap_maps', ['configfile' => 'good.conf']);
    }

    public function test_upload_size_limit(): void
    {
        $this->post(route('weathermap.manage.upload'), [
            'config' => UploadedFile::fake()->createWithContent('big.conf', str_repeat('#', 600 * 1024)),
        ])->assertSessionHasErrors('config');
    }

    public function test_create_uses_upstream_preset_and_redirects_to_editor(): void
    {
        $this->post(route('weathermap.manage.create'), ['name' => 'fresh'])
            ->assertRedirect(route('weathermap.editor', ['mapname' => 'fresh.conf']));

        $conf = (string) file_get_contents($this->configs . '/fresh.conf');
        $this->assertStringContainsString('WIDTH 1400', $conf);
        $this->assertStringContainsString('HEIGHT 750', $conf);
        $this->assertDatabaseHas('weathermap_maps', ['configfile' => 'fresh.conf']);

        $this->post(route('weathermap.manage.create'), ['name' => 'fresh.conf'])->assertSessionHas('wm_error');
        $this->post(route('weathermap.manage.create'), ['name' => '../x'])->assertSessionHas('wm_error');
    }

    /**
     * @return list<string> config file names in sortorder, id order
     */
    private function order(): array
    {
        return WeathermapMap::orderBy('sortorder')->orderBy('id')->pluck('configfile')->all();
    }

    public function test_reorder_with_equal_sortorder_swaps_with_the_adjacent_map(): void
    {
        // inserted in non-alphabetical order: the one order everywhere is sortorder, id
        $c = $this->map('c.conf');
        $a = $this->map('a.conf');
        $b = $this->map('b.conf');
        $this->assertSame(['c.conf', 'a.conf', 'b.conf'], $this->order());

        $this->post(route('weathermap.manage.reorder', $b), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['c.conf', 'b.conf', 'a.conf'], $this->order());

        // up on the first map: no change
        $this->post(route('weathermap.manage.reorder', $c), ['direction' => 'up'])->assertRedirect();
        $this->assertSame(['c.conf', 'b.conf', 'a.conf'], $this->order());

        // down on the last map: no change
        $this->post(route('weathermap.manage.reorder', $a), ['direction' => 'down'])->assertRedirect();
        $this->assertSame(['c.conf', 'b.conf', 'a.conf'], $this->order());

        $this->post(route('weathermap.manage.reorder', $c), ['direction' => 'down'])->assertRedirect();
        $this->assertSame(['b.conf', 'c.conf', 'a.conf'], $this->order());
        $this->assertCount(3, WeathermapMap::pluck('sortorder')->unique(), 'ties were normalized to distinct values');
    }

    public function test_reorder_up_on_the_middle_of_three_equal_maps_puts_it_first(): void
    {
        $this->map('a.conf');
        $b = $this->map('b.conf');
        $this->map('c.conf');

        $this->post(route('weathermap.manage.reorder', $b), ['direction' => 'up'])->assertRedirect();

        $this->assertSame(['b.conf', 'a.conf', 'c.conf'], $this->order());
    }

    public function test_manage_page_and_plugin_page_use_the_same_order(): void
    {
        $this->map('z.conf');
        $this->map('a.conf'); // equal sortorder: id decides, not the file name

        $manage = $this->get(route('weathermap.manage.index'))->assertOk()->viewData('maps')->pluck('configfile')->all();
        $list = (new \LibrenmsWeathermap\Hooks\MapListPage)->handle('weathermap')['settings']['maps']->pluck('configfile')->all();

        $this->assertSame(['z.conf', 'a.conf'], $manage);
        $this->assertSame($manage, $list);
    }

    public function test_delete_also_removes_per_request_editor_previews_and_render_temp_files(): void
    {
        $map = $this->map();
        $other = $this->map('other.conf');
        $base = $map->outputBasePath();
        $strays = [$base . '.editor.0123456789abcdef.png', $base . '.tmp1abc.png', $base . '.thumb.tmp1abc.png', $base . '.json.tmp77'];
        foreach ($strays as $file) {
            file_put_contents($file, 'x');
        }
        file_put_contents($other->outputBasePath() . '.editor.0123456789abcdef.png', 'x');

        $this->post(route('weathermap.manage.delete', $map))->assertRedirect();

        foreach ($strays as $file) {
            $this->assertFileDoesNotExist($file);
        }
        $this->assertFileExists($other->outputBasePath() . '.editor.0123456789abcdef.png');
    }

    public function test_render_now_timeout_is_a_flash_error_not_an_exception(): void
    {
        $map = $this->map();
        $this->app->instance(ManagementController::RUNNER_BINDING, function (array $args): never {
            throw new ProcessTimedOutException(new Process(['x'], null, null, null, 60), ProcessTimedOutException::TYPE_GENERAL);
        });

        $this->post(route('weathermap.manage.render', $map))->assertRedirect()->assertSessionHas('wm_error');
    }
}
