<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Editor;

use Illuminate\Http\Request;
use InvalidArgumentException;
use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\WeathermapSettings;
use Throwable;

/**
 * Runs one editor action of the vendored 2.2.2 editor inside EngineBoot::run() and captures its output (ED5).
 *
 * Upstream's entry point (weathermap-cacti-plugin-editor.php) is ported as an action switch minus the Cacti UI.
 * Its `exit` calls live only in that entry point, so calling the action functions directly never exits.
 *
 * Status and content type: the engine signals with http_response_code() and header(). http_response_code()
 * is read back (it works in every SAPI). The content type is parsed from headers_list(), which is EMPTY under the
 * CLI SAPI (tests), so then the type falls back to a fixed table (JSON actions, text/plain for config text).
 * Headers set by the engine are removed afterwards so they cannot leak into the Laravel response.
 */
final class ActionRunner
{
    /**
     * @param  callable(string, string): array<string, mixed>  $pageBuilder  EditorPage::data(), A7
     */
    public function run(Request $request, WeathermapMap $map, string $action, callable $pageBuilder): EditorResult
    {
        $settings = WeathermapSettings::resolve();
        self::ensureDirectories($settings['storage_dir']);

        $mapfile = $map->configPath();
        [$overlay, $relative, $grid] = self::editorPrefs($request);

        $globals = [
            'mapdir' => $settings['configs_dir'],
            'config_loaded' => true,
            'configerror' => '',
            'use_overlay' => $overlay,
            'use_relative_overlay' => $relative,
            'grid_snap_value' => $grid,
        ];

        return RequestScope::run($request, fn () => EngineBoot::run(
            function () use ($action, $map, $mapfile, $grid, $pageBuilder): EditorResult {
                EngineBoot::loadEditorLibraries();

                if ($action === '' || $action === 'nothing') {
                    return $this->page($map, $mapfile, $pageBuilder);
                }

                $level = ob_get_level();
                self::resetStatus();
                ob_start();
                try {
                    $this->dispatch($action, $mapfile, $grid);
                    $status = http_response_code();
                } catch (Throwable $e) {
                    while (ob_get_level() > $level) {
                        ob_end_clean();
                    }
                    self::resetStatus();

                    throw $e;
                }
                $body = '';
                while (ob_get_level() > $level) {
                    $body = (string) ob_get_clean() . $body;
                }
                $type = self::contentType(headers_list(), $action);
                self::clearHeaders();

                $status = is_int($status) && $status >= 100 && $status <= 599 ? $status : 200;

                if ($status < 400 && in_array($action, ['set_map_properties', 'undo', 'redo'], true)) {
                    self::refreshTitle($map, $mapfile);
                }

                return new EditorResult($status, $type, $body);
            },
            $settings,
            $globals,
        ));
    }

    /**
     * @param  list<string>  $headers  as returned by headers_list()
     */
    public static function contentType(array $headers, string $action): ?string
    {
        foreach (array_reverse($headers) as $header) {
            if (preg_match('/^content-type\s*:\s*(.+)$/i', $header, $m) === 1) {
                return trim($m[1]);
            }
        }

        return match (true) {
            in_array($action, EditorActions::JSON, true) => 'application/json',
            in_array($action, ['show_config', 'fetch_config'], true) => 'text/plain; charset=UTF-8',
            default => null,
        };
    }

    /**
     * Editor prefs cookie `wmeditor` = "overlay:relative:grid" (upstream format).
     *
     * @return array{0: bool, 1: bool, 2: int}
     */
    public static function editorPrefs(Request $request): array
    {
        $cookie = $request->cookie('wmeditor', '');
        $parts = explode(':', is_string($cookie) ? $cookie : '');

        return [
            (int) ($parts[0] ?? 0) === 1,
            (int) ($parts[1] ?? 0) === 1,
            (int) ($parts[2] ?? 0) !== 0 ? (int) $parts[2] : 0,
        ];
    }

    private function page(WeathermapMap $map, string $mapfile, callable $pageBuilder): EditorResult
    {
        try {
            $data = $pageBuilder($mapfile, $map->configfile);
        } catch (\RuntimeException $e) {
            // A7: the exception code is the HTTP status (404/409/422); fall back to what the engine set, else 500
            $code = $e->getCode() >= 400 && $e->getCode() <= 599 ? $e->getCode() : http_response_code();
            self::clearHeaders();

            return new EditorResult(is_int($code) && $code >= 400 && $code <= 599 ? $code : 500, null, 'Cannot read the map configuration.');
        }

        return new EditorResult(200, null, '', $data);
    }

    private function dispatch(string $action, string $mapfile, int $grid): void
    {
        switch ($action) {
            case 'history_status':
            case 'undo':
            case 'redo':
                \WeathermapEditorHistory\handle($mapfile, $action);
                break;
            case 'image_data':
            case 'delete_image':
                wm_editor_assets($mapfile, $action);
                break;
            case 'upload_image':
                $this->uploadImage($mapfile);
                break;
            case 'colour_data':
            case 'set_map_colours':
                wm_editor_colours($mapfile, $action);
                break;
            case 'show_config':
                // not upstream's showConfig() (D1); same behaviour: raw config text, 404 when unreadable
                header('Content-Type: text/plain');
                $text = is_file($mapfile) ? @file_get_contents($mapfile) : false;
                if ($text === false) {
                    http_response_code(404);
                } else {
                    echo $text;
                }
                break;
            case 'fetch_config':
                fetchConfig($mapfile);
                break;
            case 'set_link_config':
                setLinkConfig($mapfile);
                break;
            case 'set_node_config':
                setNodeConfig($mapfile);
                break;
            case 'set_note_properties':
                setNoteProperties($mapfile, $grid);
                break;
            case 'set_node_properties':
                setNodeProperties($mapfile);
                break;
            case 'set_link_properties':
                setLinkProperties($mapfile);
                break;
            case 'set_map_properties':
                setMapProperties($mapfile);
                break;
            case 'set_map_style':
                setMapStyle($mapfile);
                break;
            case 'add_link2':
                addLink($mapfile);
                break;
            case 'place_legend':
                placeLegend($mapfile, $grid);
                break;
            case 'place_stamp':
                placeStamp($mapfile, $grid);
                break;
            case 'via_link':
                viaLink($mapfile);
                break;
            case 'move_node':
                moveNode($mapfile, $grid);
                break;
            case 'link_tidy':
                linkTidy($mapfile);
                break;
            case 'retidy':
                reTidy($mapfile);
                break;
            case 'retidy_all':
                reTidyAll($mapfile);
                break;
            case 'untidy':
                unTidy($mapfile);
                break;
            case 'delete_link':
                deleteLink($mapfile);
                break;
            case 'add_node':
                addNode($mapfile, $grid);
                break;
            case 'editor_settings':
                editorSettings($mapfile);
                break;
            case 'delete_node':
                deleteNode($mapfile);
                break;
            case 'clone_node':
                cloneNode($mapfile);
                break;
            default:
                http_response_code(400);
        }
    }

    /**
     * Mirror of upstream wm_editor_assets() for `upload_image`. The only difference: the upload is validated by
     * Symfony's UploadedFile::isValid() (see RequestScope) instead of is_uploaded_file(), which can never be true
     * for requests built in tests. Storage, size/type checks, re-encoding and name sanitising are upstream's
     * wm_asset_store_image().
     */
    private function uploadImage(string $mapfile): void
    {
        header('Content-Type: application/json');
        try {
            $map = new \WeatherMap;
            $map->context = 'editor';
            if (! wm_editor_read_config($map, $mapfile, true)) {
                echo json_encode(['error' => http_response_code() === 409
                    ? wm__('This map has changed since you opened it. Reload the editor before saving your changes.', 'weathermap')
                    : wm__('Cannot read the map configuration.', 'weathermap')]);

                return;
            }
            $references = wm_asset_image_reference_index();
            $file = $_FILES['image_file'] ?? [];
            if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || ! is_file($file['tmp_name'] ?? '')) {
                throw new InvalidArgumentException(wm__('Choose a PNG, JPG or GIF file up to 5 MB.', 'weathermap'));
            }
            $name = wm_asset_store_image(get_nfilter_request_var('image_kind'), $file['tmp_name'], $file['name']);
            echo json_encode(['name' => $name, 'images' => wm_asset_image_list($references)]);
        } catch (Throwable $error) {
            http_response_code($error instanceof InvalidArgumentException ? 400 : 500);
            echo json_encode(['error' => $error->getMessage()]);
        }
    }

    /** upstream's replacement for db_execute_prepared('UPDATE weathermap_maps SET titlecache ...') */
    private static function refreshTitle(WeathermapMap $row, string $mapfile): void
    {
        $map = new \WeatherMap;
        $map->context = 'editor';
        if ($map->ReadConfig($mapfile) && is_string($map->title) && $map->title !== $row->titlecache) {
            WeathermapMap::where('configfile', $row->configfile)->update(['titlecache' => $map->title]);
            $row->titlecache = $map->title;
        }
    }

    private static function resetStatus(): void
    {
        if (! headers_sent()) {
            http_response_code(200);
        }
    }

    private static function clearHeaders(): void
    {
        if (! headers_sent()) {
            header_remove();
            http_response_code(200);
        }
    }

    private static function ensureDirectories(string $storage): void
    {
        // history holds the editor's undo data: owner only (patch 0003 skips the private-dir check)
        foreach (['configs' => 0775, 'output' => 0775, 'history' => 0700, 'images/objects' => 0775, 'images/backgrounds' => 0775] as $dir => $mode) {
            if (! is_dir("$storage/$dir")) {
                @mkdir("$storage/$dir", $mode, true);
            }
        }
    }
}
