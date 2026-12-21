<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Editor;

use Illuminate\Database\QueryException;
use LibrenmsWeathermap\Models\WeathermapMap;
use RuntimeException;

/**
 * Builds the data array for `resources/views/editor.blade.php` (contract A7).
 *
 * Everything that needs the engine (cwd = weathermap-core, A3 globals, editor libraries loaded) is evaluated here and
 * handed to the view as plain strings and arrays; the Blade never calls engine functions. Call it inside
 * `EngineBoot::run()` after `EngineBoot::loadEditorLibraries()`.
 *
 * HTML-valued entries (suffix `_html`, plus `editor_js_block`, `map_js`, `area_html`, `skipped_notice`) are produced
 * by upstream helpers that already escape their content (PLAN 9.3 ED11); the Blade prints them with `{!! !!}`.
 * Every other value is raw and is escaped by the Blade (`{{ }}` or JSON_HEX_* encoding).
 */
class EditorPage
{
    /** Marker ids that stand in for real ids in URL templates, replaced by the browser. Numeric to satisfy route constraints. */
    public const DEVICE_PLACEHOLDER = 999999991;

    public const PORT_PLACEHOLDER = 999999992;

    /**
     * @return array<string, mixed>
     *
     * @throws RuntimeException when the config cannot be read (code = the HTTP status the engine chose: 404, 409, 422)
     */
    public static function data(string $configPath, string $mapName): array
    {
        $map = new \WeatherMap;
        $map->context = 'editor';

        if (! \wm_editor_read_config($map, $configPath)) {
            $status = http_response_code();
            http_response_code(200);

            throw new RuntimeException("Cannot read map configuration {$mapName}", is_int($status) ? $status : 404);
        }

        // The engine only creates $map->plugins['post'] when a post-processor class file exists, and
        // wm_note_effective_dimensions() reads it unconditionally (undefined-key warning). This tree ships none.
        foreach (['data', 'pre', 'post'] as $type) {
            $map->plugins[$type] ??= [];
        }

        \fixMapBackgroundAndImages($map);
        [$editorWidth, $editorHeight] = \wm_note_effective_dimensions($map);

        $imageList = \wm_editor_image_options('objects', $map->used_images);
        $backgroundList = \wm_editor_image_options('backgrounds');

        $useOverlay = (bool) ($GLOBALS['use_overlay'] ?? false);
        $useRelativeOverlay = (bool) ($GLOBALS['use_relative_overlay'] ?? false);
        $gridSnap = (int) ($GLOBALS['grid_snap_value'] ?? 0);

        $returnToManage = request()->input('return_to', '') === 'manage';
        $selectedInput = request()->input('selected', '');
        $selected = \wm_editor_sanitize_selected(is_string($selectedInput) ? $selectedInput : '');

        $bg = $map->colours['DEFAULT']['BG'];
        $backgroundSizing = $map->get_hint('background_sizing', 'image');
        if (! in_array($backgroundSizing, ['fit', 'stretch', 'image'], true)) {
            $backgroundSizing = 'image';
        }

        $queryString = ['mapname' => $mapName, 'action' => 'draw'];
        if ($selected !== '') {
            $queryString['selected'] = $selected;
        }
        $queryString['unique'] = time();

        $defaultLink = $map->links['DEFAULT'];
        $defaultNode = $map->nodes['DEFAULT'];

        return [
            'mapname' => $mapName,
            'version' => \plugin_weathermap_numeric_version(),
            'editor_width' => $editorWidth,
            'editor_height' => $editorHeight,
            'image_url' => self::url('weathermap.editor', $queryString),
            'return_context' => $returnToManage ? 'manage' : 'map',
            'return_url' => $returnToManage ? self::url('weathermap.manage.index') : self::mapUrl($mapName),
            'return_label' => $returnToManage ? 'Return to Manage' : 'Return to Map',
            'urls' => self::urls(),
            'config_url' => self::url('weathermap.editor', ['action' => 'show_config', 'mapname' => $mapName]),

            // engine-rendered HTML (already escaped upstream)
            'editor_js_block' => self::capture(fn () => \getEditorJs()),
            'map_js' => self::capture(fn () => \getMapJavaScript($configPath, $map)),
            'area_html' => self::capture(fn () => \getMapAreaData($configPath)),
            'skipped_notice' => \wm_editor_skipped_include_notice($map),
            'note_font_options_html' => \wm_style_font_options($map, $defaultNode->labelfont),
            'icon_options_html' => self::iconOptions($imageList),
            'background_options_html' => self::backgroundOptions($backgroundList, (string) $map->background),
            'legend_font_html' => \get_fontlist($map, 'mapstyle_legendfont', $map->keyfont),
            'node_font_html' => \get_fontlist($map, 'mapstyle_nodefont', $defaultNode->labelfont),
            'link_font_html' => \wm_style_font_select($map, 'mapstyle_linkfont', $defaultLink->bwfont),
            'link_position_fields_html' => \wm_link_position_fields($map),
            'comment_style_fields_html' => \wm_comment_style_fields($map),
            'link_override_fields_html' => \wm_link_override_fields(),
            'sizing_options_html' => self::options([
                'fit' => 'Fit to map', 'stretch' => 'Stretch to map', 'image' => 'Use image size',
            ], $backgroundSizing),
            'keystyle_options_html' => self::options([
                'classic' => 'Classic', 'horizontal' => 'Horizontal', 'vertical' => 'Vertical',
                'inverted' => 'Inverted', 'tags' => 'Tags',
            ], (string) $map->keystyle['DEFAULT']),

            // raw map values, escaped by the Blade
            'map' => [
                'title' => (string) $map->title,
                'legend' => (string) $map->keytext['DEFAULT'],
                'stamp' => (string) $map->stamptext,
                'background_colour' => sprintf('#%02x%02x%02x', $bg['red1'], $bg['green1'], $bg['blue1']),
                'width' => $map->width,
                'height' => $map->height,
                'bw_in' => $defaultLink->max_bandwidth_in_cfg,
                'bw_out' => $defaultLink->max_bandwidth_out_cfg,
                'htmlstyle' => (string) $map->htmlstyle,
                'link_width' => $defaultLink->width,
                'labelstyle' => (string) $defaultLink->labelstyle,
                'arrowstyle' => (string) $defaultLink->arrowstyle,
                'node_hover_width' => $defaultNode->overlibwidth,
                'node_hover_height' => $defaultNode->overlibheight,
                'link_hover_width' => $defaultLink->overlibwidth,
                'link_hover_height' => $defaultLink->overlibheight,
            ],
            'settings' => [
                'use_overlay' => $useOverlay,
                'use_relative_overlay' => $useRelativeOverlay,
                'grid_snap' => $gridSnap,
            ],
            'has_icons' => $imageList !== [],
            'has_backgrounds' => $backgroundList !== [],
        ];
    }

    /**
     * Named-route URLs for the page globals and the `wmGraphUrls` adapter (A7).
     *
     * Templates use numeric placeholder ids (route constraints) which the browser replaces. They are relative URLs
     * with the installation's base path but no scheme or host (see {@see url()}), so URLs stored in map configs
     * survive a change of the LibreNMS hostname and work when LibreNMS runs below a sub-path such as `/librenms`.
     *
     * @return array<string, string>
     */
    public static function urls(): array
    {
        $device = self::DEVICE_PLACEHOLDER;
        $port = self::PORT_PLACEHOLDER;
        $deviceOverview = self::url('device.overview', ['device' => $device]);

        return [
            'editor' => self::url('weathermap.editor'),
            'manage' => self::url('weathermap.manage.index'),
            // prefix + device id = device overview URL (INFOURL for a device node)
            'info_target' => substr($deviceOverview, 0, (int) strrpos($deviceOverview, (string) $device)),
            'device_overview_template' => $deviceOverview,
            'port_info_template' => self::url('device.port', ['device' => $device, 'port' => $port]),
            // compact port_bits graph, same graph route and type as the viewer's default hover (A5)
            'hover_template' => self::url('graph', [
                'type' => 'port_bits', 'id' => $port, 'from' => '-1d', 'width' => 300, 'height' => 100, 'legend' => 'no',
            ]),
            // click destination when the device id is unknown: the full-size port graph
            'graph_info_template' => self::url('graph', ['type' => 'port_bits', 'id' => $port, 'from' => '-1d', 'width' => 1000, 'height' => 300]),
            'graph_path' => self::url('graph', []),
            'device_placeholder' => (string) $device,
            'port_placeholder' => (string) $port,
        ];
    }

    /**
     * Named route as a URL with the request's base path (`/librenms` for a sub-path install, empty otherwise) but
     * without scheme and host. `route(..., false)` alone drops the base path.
     *
     * @param  array<string, mixed>  $parameters
     */
    private static function url(string $name, array $parameters = []): string
    {
        return request()->getBaseUrl() . route($name, $parameters, false);
    }

    /**
     * URL of the map's viewer page, or the map list when the map is not registered.
     */
    private static function mapUrl(string $mapName): string
    {
        try {
            $id = WeathermapMap::query()->where('configfile', $mapName)->value('id');
        } catch (QueryException) {
            $id = null;
        }

        return $id !== null
            ? self::url('weathermap.show', ['map' => $id])
            : self::url('plugin.page', ['plugin' => 'weathermap']);
    }

    /**
     * @param  list<array<string, mixed>>  $images  entries from wm_editor_image_options()
     */
    private static function iconOptions(array $images): string
    {
        if ($images === []) {
            return \wm_editor_option('Label Only', ['data-value' => '--NONE--'])
                . \wm_editor_option('Special Icon (AICON)', ['data-value' => '--AICON--']);
        }

        $html = \wm_editor_option('Label Only', ['data-description' => 'Label Only Icon', 'data-imagesrc' => '', 'value' => '--NONE--'])
            . \wm_editor_option('Special Icon (AICON)', ['data-description' => 'Special Purpose Icon', 'data-imagesrc' => '', 'value' => '--AICON--']);

        foreach ($images as $image) {
            $html .= \wm_editor_image_option($image);
        }

        return $html;
    }

    /**
     * @param  list<array<string, mixed>>  $images
     */
    private static function backgroundOptions(array $images, string $current): string
    {
        if ($images === []) {
            return \wm_editor_option('(no images are available)', ['data-value' => '--NONE--']);
        }

        $html = \wm_editor_option('--NO BACKGROUND--', ['data-description' => 'Use Map Background Colour', 'data-imagesrc' => '', 'value' => '--NONE--']);

        foreach ($images as $image) {
            $html .= \wm_editor_image_option($image, $current);
        }

        return $html;
    }

    /**
     * @param  array<string, string>  $choices  value => label
     */
    private static function options(array $choices, string $selected): string
    {
        $html = '';
        foreach ($choices as $value => $label) {
            $html .= \wm_editor_option($label, ['value' => $value, 'selected' => (string) $value === $selected]);
        }

        return $html;
    }

    private static function capture(callable $fn): string
    {
        ob_start();
        try {
            $fn();

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
