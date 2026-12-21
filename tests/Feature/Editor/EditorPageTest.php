<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use LibrenmsWeathermap\Editor\EditorPage;
use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Tests\Support;
use LibrenmsWeathermap\Tests\TestCase;
use RuntimeException;

/**
 * WP-10: EditorPage::data() called the way WP-09 calls it (inside EngineBoot::run() after loadEditorLibraries()),
 * then the editor Blade rendered with that array.
 */
class EditorPageTest extends TestCase
{
    private string $storage;

    private string $configs;

    /**
     * @param  \Illuminate\Routing\Router  $router
     */
    protected function defineRoutes($router): void
    {
        parent::defineRoutes($router);

        // placeholders for the WP-09 routes until routes/editor.php exists
        if (! file_exists(Support::repoRoot() . '/routes/editor.php')) {
            $router->middleware('web')->group(function (): void {
                Route::match(['get', 'post'], 'plugin/weathermap/editor', fn () => 'editor')->name('weathermap.editor');
                Route::get('plugin/weathermap/editor-asset/{path}', fn () => 'asset')->where('path', '.*')->name('weathermap.editor.asset');
                Route::get('plugin/weathermap/images/{path}', fn () => 'img')->where('path', '.*')->name('weathermap.editor.images');
                Route::get('plugin/weathermap/js/{file}', fn () => 'js')->name('weathermap.editor.js');
            });
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->storage = $this->tempDir();
        $this->configs = $this->storage . '/configs';
        foreach (['configs', 'images/objects', 'images/backgrounds', 'history', 'output'] as $dir) {
            mkdir($this->storage . '/' . $dir, 0777, true);
        }
        copy(Support::repoRoot() . '/tests/fixtures/editor.conf', $this->configs . '/editor.conf');
    }

    /**
     * @return array<string, mixed>
     */
    private function pageData(string $name = 'editor.conf'): array
    {
        return EngineBoot::run(function () use ($name): array {
            EngineBoot::loadEditorLibraries();

            return EditorPage::data($this->configs . '/' . $name, $name);
        }, [
            'storage_dir' => $this->storage,
            'configs_dir' => $this->configs,
            'history_dir' => $this->storage . '/history',
            'rrd_dir' => $this->storage . '/rrd',
        ], [
            'mapdir' => $this->configs,
            'use_overlay' => false,
            'use_relative_overlay' => true,
            'grid_snap_value' => 10,
        ]);
    }

    private function html(): string
    {
        return view('weathermap::editor', $this->pageData())->render();
    }

    public function test_page_renders_with_every_dialog_and_toolbar_id(): void
    {
        $html = $this->html();

        $ids = [
            'toolbar', 'tb_newfile', 'tb_addnode', 'tb_addlink', 'tb_addnote', 'tb_poslegend', 'tb_postime',
            'tb_mapprops', 'tb_mapstyle', 'tb_colours', 'tb_manageimages', 'tb_prefs', 'tb_coords', 'tb_help',
            'wm-undo', 'wm-redo', 'wm-history-status', 'frmMain', 'xycapture', 'existingdata', 'mapname', 'action',
            'param', 'param2', 'x', 'y',
            'dlgNoteProperties', 'note_text', 'note_palette', 'note_x', 'note_y', 'note_move', 'note_clone', 'note_delete',
            'note_advanced', 'wm-note-error',
            'dlgNodeProperties', 'node_name', 'node_x', 'node_y', 'node_new_name', 'node_label', 'node_labelposition',
            'node_iconfilename', 'node_infourl', 'node_hover', 'node_template', 'node_picker', 'node_edit', 'node_delete',
            'dlgLinkProperties', 'link_name', 'link_bandwidth_in', 'link_bandwidth_out', 'link_bandwidth_out_cb', 'viastyle',
            'link_target', 'link_target_picker', 'link_width', 'link_infourl', 'link_hover', 'wm-link-primary-hover',
            'wm-link-extra-hover', 'link_template', 'link_picker', 'link_commentin', 'link_commentposin',
            'link_commentout', 'link_commentposout', 'link_commentstyle', 'link_labelposmode', 'link_delete', 'link_edit',
            'link_tidy', 'link_via', 'dlgMapProperties', 'map_title', 'map_legend', 'map_stamp', 'map_bgfile',
            'map_background_colour', 'wm-map-background-colour', 'map_background_sizing', 'map_width', 'map_height',
            'map_linkdefaultbwin', 'map_linkdefaultbwout', 'dlgMapStyle', 'mapstyle_htmlstyle', 'mapstyle_keystyle',
            'mapstyle_defaultwidth', 'mapstyle_linkfont', 'mapstyle_commentfont', 'mapstyle_labelposin',
            'mapstyle_nodewidth', 'mapstyle_linkheight', 'dlgColours', 'wm-colours-error', 'wm-outline-colour',
            'wm-traffic-pulse', 'wm-traffic-preset', 'wm-traffic-preview', 'wm-traffic-advanced', 'wm-scale-rows',
            'wm-scale-add', 'wm-colours-save', 'dlgImages', 'wm-images-error', 'wm-image-file-objects',
            'wm-image-file-backgrounds', 'wm-images-objects', 'wm-images-backgrounds', 'dlgTextEdit', 'item_configtext',
            'dlgEditorSettings', 'editorsettings_showvias', 'editorsettings_showrelative', 'editorsettings_gridsnap',
        ];
        foreach ($ids as $id) {
            $this->assertMatchesRegularExpression('/\bid=[\'"]' . preg_quote($id, '/') . '[\'"]/', $html, "missing id $id");
        }
    }

    public function test_page_carries_scripts_globals_csrf_and_imagemap(): void
    {
        $html = $this->html();

        $this->assertStringContainsString("<meta name='csrf-token' content='", $html);
        $this->assertStringContainsString('X-CSRF-TOKEN', $html);
        $this->assertStringContainsString('/js/jquery.min.js', $html);
        $this->assertMatchesRegularExpression('#window\.wm_editor_url = ".*/plugin/weathermap/editor"#', $html);
        $this->assertMatchesRegularExpression('#window\.wm_manage_url = ".*/plugin/weathermap/manage"#', $html);
        $this->assertMatchesRegularExpression('#window\.wm_info_url_target = "/device/"#', $html);
        $this->assertStringContainsString('window.wmGraphUrls = {', $html);
        $this->assertStringContainsString('var wmEditorText = ', $html);
        $this->assertStringContainsString('var WMConfigRevision = ', $html);
        $this->assertStringContainsString('var WMNotes = ', $html);
        $this->assertStringContainsString('map name="weathermap_imap"', str_replace("'", '"', $html));
        $this->assertMatchesRegularExpression('/<area id="NODE:N\d+:0"/', $html);

        // load order (PLAN 9.3 ED3): css, jQuery, jQuery UI, then editor scripts
        $order = ['editor.css', 'editor-ui-dialog-legacy.css', 'jquery.min.js', 'jquery-ui.min.js', 'js%2Feditor.js', 'editor.dialogs.js', 'editor.picker.js', 'editor.compact.js', 'editor.assets.js', 'editor.history.js', 'jquery.ddslick.js', 'jquery.ui-contextmenu.js'];
        $html = str_replace('js%2Feditor.js', 'js/editor.js', $html);
        $order[4] = 'js/editor.js';
        $last = -1;
        foreach ($order as $needle) {
            $pos = strpos($html, $needle);
            $this->assertNotFalse($pos, "missing $needle");
            $this->assertGreaterThan($last, $pos, "$needle out of order");
            $last = $pos;
        }
    }

    public function test_preview_image_has_explicit_logical_size_and_draw_url(): void
    {
        $data = $this->pageData();
        $html = view('weathermap::editor', $data)->render();

        $this->assertSame(500, $data['editor_width']);
        $this->assertSame(300, $data['editor_height']);
        $this->assertMatchesRegularExpression("#<img id='existingdata'[^>]* width='500' height='300'[^>]* src='[^']*action=draw[^']*mapname=editor\\.conf|<img id='existingdata'[^>]* width='500' height='300'[^>]* src='[^']*mapname=editor\\.conf[^']*action=draw#", $html);
    }

    public function test_editor_settings_reflect_the_editor_globals(): void
    {
        $html = $this->html();

        $this->assertMatchesRegularExpression("/<option\\s+selected\\s+value='0'>No<\\/option>\\s*<\\/select>\\s*<\\/td>\\s*<\\/tr>\\s*<tr>\\s*<td>Show Relative/s", $html);
        $this->assertMatchesRegularExpression("/<option\\s+selected\\s+value='1'>Yes<\\/option>\\s*<option\\s+value='0'>No<\\/option>\\s*<\\/select>\\s*<\\/td>\\s*<\\/tr>\\s*<tr><td colspan='2'>/s", $html);
        $this->assertMatchesRegularExpression("/<option\\s+selected\\s+value='10'>10 pixels/", $html);
    }

    public function test_untrusted_map_values_cannot_break_out_of_script_or_attributes(): void
    {
        $html = $this->html();

        // the title and a node label contain </script>; no raw closing tag may come from them
        $this->assertStringNotContainsString('</script><img src=x', $html);
        $this->assertStringNotContainsString('</script><script>alert(2)', $html);
        $this->assertStringNotContainsString('<script>alert(2)', $html);
        // the title input value is HTML-escaped
        $this->assertStringContainsString("value='editor-test &lt;/script&gt;&lt;img src=x onerror=alert(1)&gt;'", $html);
        $this->assertSame(0, preg_match('/<img src=x onerror/i', $html));
    }

    public function test_return_target_defaults_to_the_map_list_and_follows_return_to_manage(): void
    {
        $html = $this->html();
        $this->assertMatchesRegularExpression("#data-return-label='Return to Map' data-return-map='[^']*/plugin/weathermap'#", $html);

        $this->app->make('request')->merge(['return_to' => 'manage']);
        $html = $this->html();
        $this->assertMatchesRegularExpression("#data-return-label='Return to Manage' data-return-map='[^']*/plugin/weathermap/manage'#", $html);
    }

    public function test_url_templates_come_from_named_routes(): void
    {
        $urls = EditorPage::urls();

        $this->assertSame('/device/', $urls['info_target']);
        $this->assertSame('/device/999999991/port/999999992', $urls['port_info_template']);
        $this->assertStringStartsWith('/graph?', $urls['hover_template']);
        $this->assertStringContainsString('type=port_bits', $urls['hover_template']);
        $this->assertStringContainsString('id=999999992', $urls['hover_template']);
        $this->assertSame('/graph', $urls['graph_path']);
    }

    /** LibreNMS below a sub-path: URLs carry the base path but no scheme or host */
    public function test_urls_include_the_base_path_of_a_sub_path_install(): void
    {
        $request = Request::create('/librenms/plugin/weathermap/editor', 'GET', [], [], [], [
            'SCRIPT_NAME' => '/librenms/index.php',
            'SCRIPT_FILENAME' => '/var/www/librenms/html/index.php',
            'PHP_SELF' => '/librenms/index.php',
            'HTTP_HOST' => 'nms.example.net',
        ]);
        $this->assertSame('/librenms', $request->getBaseUrl());
        $this->app->instance('request', $request);

        $urls = EditorPage::urls();

        $this->assertSame('/librenms/device/', $urls['info_target']);
        $this->assertSame('/librenms/device/999999991', $urls['device_overview_template']);
        $this->assertSame('/librenms/device/999999991/port/999999992', $urls['port_info_template']);
        $this->assertStringStartsWith('/librenms/graph?', $urls['hover_template']);
        $this->assertStringStartsWith('/librenms/graph?', $urls['graph_info_template']);
        $this->assertSame('/librenms/graph', $urls['graph_path']);
        $this->assertSame('/librenms/plugin/weathermap/editor', $urls['editor']);
        $this->assertSame('/librenms/plugin/weathermap/manage', $urls['manage']);

        $data = $this->pageData();
        $this->assertStringStartsWith('/librenms/plugin/weathermap/editor?', $data['image_url']);
        $this->assertStringStartsWith('/librenms/plugin/weathermap/editor?', $data['config_url']);
        $this->assertSame('/librenms/plugin/weathermap', $data['return_url']);
        foreach ([$data['image_url'], $data['config_url'], $data['return_url']] as $url) {
            $this->assertStringNotContainsString('nms.example.net', $url);
        }
    }

    public function test_unreadable_config_throws_runtime_exception_with_status(): void
    {
        try {
            $this->pageData('missing.conf');
            $this->fail('expected exception');
        } catch (RuntimeException $e) {
            $this->assertSame(404, $e->getCode());
        }
    }
}
