<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Editor;

/**
 * Action allowlist of the editor endpoint (contract A7, ED4, ED11).
 */
final class EditorActions
{
    /** Read-only actions: GET (and POST) allowed. '' and 'nothing' render the editor page. */
    public const READ = ['', 'nothing', 'draw', 'show_config', 'fetch_config', 'graphs', 'datasources', 'image_data', 'colour_data'];

    /** Every other supported upstream 2.2.2 action: POST required. */
    public const WRITE = [
        'history_status', 'undo', 'redo',
        'upload_image', 'delete_image', 'set_map_colours',
        'set_link_config', 'set_node_config', 'set_note_properties',
        'set_node_properties', 'set_link_properties', 'set_map_properties', 'set_map_style',
        'add_link2', 'place_legend', 'place_stamp', 'via_link', 'move_node', 'link_tidy',
        'retidy', 'retidy_all', 'untidy', 'delete_link', 'add_node', 'editor_settings',
        'delete_node', 'clone_node',
    ];

    /** Upstream actions this plugin does not offer (404). */
    public const UNSUPPORTED = ['newmap', 'newmapcopy', 'font_samples', 'load_area_data', 'load_map_javascript'];

    /** Actions that answer JSON; used as content type fallback when the engine's header cannot be read (CLI). */
    public const JSON = [
        'history_status', 'undo', 'redo', 'image_data', 'upload_image', 'delete_image', 'colour_data', 'set_map_colours',
        'graphs', 'datasources',
    ];

    /** @return 'read'|'write'|'unsupported'|'unknown' */
    public static function classify(string $action): string
    {
        return match (true) {
            in_array($action, self::READ, true) => 'read',
            in_array($action, self::WRITE, true) => 'write',
            in_array($action, self::UNSUPPORTED, true) => 'unsupported',
            default => 'unknown',
        };
    }
}
