<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Engine;

use RuntimeException;

/**
 * Renders one weathermap config file to png + thumbnail + imagemap JSON (schema v2, contract A5) using the
 * vendored engine. All engine access goes through {@see EngineBoot::run()}.
 *
 * The engine is only used in CLI / queue contexts. Web requests serve the pre-rendered files.
 */
class MapRenderer
{
    public const JSON_VERSION = 2;

    /** refuse maps larger than this many pixels (WIDTH * HEIGHT) or sides longer than MAX_SIDE: GD would exhaust memory */
    public const MAX_PIXELS = 25_000_000;

    public const MAX_SIDE = 10_000;

    /** matches a plain rrd target (the engine rrd datasource recognises `*.rrd` with optional DS names) */
    private const RRD_TARGET_REGEX = '/\.rrd(?::[\-A-Za-z0-9_]+:[\-A-Za-z0-9_]+)?$/';

    /** @var (callable(int): string)|null */
    private $urlBuilder;

    /**
     * @param  string|null  $rrdtool  absolute rrdtool path from Binaries::find(), null when not installed.
     *                                Never a bare command name. Only needed for plain `.rrd` targets.
     * @param  string|null  $fping  absolute fping path or null
     * @param  string  $rrdDir  LibreNMS rrd_dir, base for relative rrd targets (engine rra_path, C7)
     * @param  array<string, mixed>  $engineSettings  further WeathermapSettings::resolve() keys for EngineBoot
     *                                                (storage_dir, configs_dir, history_dir). Defaults to storage_path().
     * @param  (callable(int): string)|null  $urlBuilder  port id -> hover graph URL for `librenms:port:` links without
     *                                                    OVERLIBGRAPH. Default: `route('graph', ...)`, which needs
     *                                                    Laravel. Inject it to render without an application.
     */
    public function __construct(
        private readonly ?string $rrdtool = null,
        private readonly string $defaultInDs = 'INOCTETS',
        private readonly string $defaultOutDs = 'OUTOCTETS',
        private readonly int $thumbSize = 250,
        private readonly string $rrdcached = '',
        private readonly ?string $fping = null,
        private readonly string $rrdDir = '',
        private readonly array $engineSettings = [],
        ?callable $urlBuilder = null,
    ) {
        $this->urlBuilder = $urlBuilder;
    }

    /**
     * @param  array<string, mixed>  $settings  the array returned by WeathermapSettings::resolve()
     * @param  (callable(int): string)|null  $urlBuilder
     */
    public static function fromSettings(array $settings, ?callable $urlBuilder = null): self
    {
        return new self(
            rrdtool: $settings['rrdtool'] ?? null,
            defaultInDs: $settings['default_in_ds'] ?? 'INOCTETS',
            defaultOutDs: $settings['default_out_ds'] ?? 'OUTOCTETS',
            thumbSize: (int) ($settings['thumb_size'] ?? 250),
            rrdcached: $settings['rrdcached'] ?? '',
            fping: $settings['fping'] ?? null,
            rrdDir: $settings['rrd_dir'] ?? '',
            engineSettings: $settings,
            urlBuilder: $urlBuilder,
        );
    }

    public static function corePath(): string
    {
        return EngineBoot::corePath();
    }

    /**
     * Default hover graph for a LibreNMS port: the LibreNMS graph route as a path without host and without the
     * installation's base path (rendering runs in the CLI, which has no request). The viewer adds the base path
     * when it serves the data (WeathermapController).
     */
    public static function defaultGraphUrl(int $portId): string
    {
        return route('graph', [
            'type' => 'port_bits',
            'id' => $portId,
            'from' => '-1d',
            'width' => 350,
            'height' => 100,
        ], false);
    }

    /**
     * @param  string  $configFile  absolute path to the map .conf
     * @param  string  $outputBase  absolute path prefix; writes $outputBase.png, .thumb.png and .json
     * @return array{title: string, warncount: int}
     *
     * @throws RuntimeException when the config is unreadable or invalid, or rrdtool is missing for plain RRD targets
     */
    public function render(string $configFile, string $outputBase): array
    {
        if (! is_readable($configFile)) {
            throw new RuntimeException("Map config is not readable: $configFile");
        }

        return EngineBoot::run(function () use ($configFile, $outputBase): array {
            $GLOBALS['weathermap_warncount'] = 0;

            $map = new \WeatherMap;
            $map->context = 'cli';
            // never a bare 'rrdtool': the engine would hand it to the shell and search $PATH
            $map->rrdtool = $this->rrdtool ?? '';

            if ($map->ReadConfig($configFile) === false) {
                throw new RuntimeException("Failed to parse map config: $configFile");
            }
            self::assertSizeAllowed($map);

            if ($map->get_hint('rrd_default_in_ds') == '') {
                $map->add_hint('rrd_default_in_ds', $this->defaultInDs);
            }
            if ($map->get_hint('rrd_default_out_ds') == '') {
                $map->add_hint('rrd_default_out_ds', $this->defaultOutDs);
            }

            $this->requireRrdtoolForPlainTargets($map);
            $this->warnRelativeTargets($map);
            $this->sanitizeRrdOptionsHint($map);
            $this->applyRrdcached($map);

            $map->ReadData();

            // images go to temp files in the same directory and are renamed into place only on success, so the
            // viewer never sees a half written png (upstream poller-common.php does the same)
            $suffix = '.tmp' . getmypid() . bin2hex(random_bytes(3));
            $tempImage = $outputBase . $suffix . '.png';
            $tempThumb = $outputBase . '.thumb' . $suffix . '.png';

            try {
                $map->DrawMap($tempImage, $tempThumb, $this->thumbSize);
                $map->PreloadMapHTML();

                // function-only file the engine itself loads lazily from MakeHTML(), which we do not call
                require_once EngineBoot::corePath() . '/lib/WeatherMap.animation.php';

                $json = [
                    'version' => self::JSON_VERSION,
                    'title' => (string) $map->title,
                    // logical size: the PNG can be 2x for sharp notes (E8), the viewer scales it down
                    'width' => (int) $map->width,
                    'height' => (int) $map->height,
                    'generated_at' => time(),
                    'warncount' => (int) ($GLOBALS['weathermap_warncount'] ?? 0),
                    'areas' => $this->extractAreas($map),
                    'traffic' => wm_traffic_animation_data($map),
                ];

                if (! is_file($tempImage)) {
                    throw new RuntimeException("The engine did not write the map image for $configFile");
                }
                foreach ([$tempImage => $outputBase . '.png', $tempThumb => $outputBase . '.thumb.png'] as $from => $to) {
                    if (is_file($from) && ! rename($from, $to)) {
                        throw new RuntimeException("Cannot write $to");
                    }
                }
            } finally {
                // after a successful rename the temp files are gone; only leftovers of a failed render remain
                foreach ([$tempImage, $tempThumb] as $temp) {
                    if (is_file($temp)) {
                        unlink($temp);
                    }
                }
            }

            $this->writeJson($outputBase . '.json', $json);

            $result = [
                'title' => (string) $map->title,
                'warncount' => (int) ($GLOBALS['weathermap_warncount'] ?? 0),
            ];

            $map->CleanUp();

            return $result;
        }, $this->engineSettings(), ['weathermap_error_suppress' => $this->suppressedWarnings()]);
    }

    /**
     * Engine warning codes that do not apply here: hover data is built from the items regardless of HTMLSTYLE,
     * and a missing rrdtool is only an error for maps with plain RRD targets (checked before the engine runs).
     *
     * @return list<string>
     */
    private function suppressedWarnings(): array
    {
        $codes = ['WMWARN41'];
        if ($this->rrdtool === null || $this->rrdtool === '') {
            $codes[] = 'WMRRD02';
        }

        return $codes;
    }

    /**
     * Renders the editor preview image: config only, no data access, optional highlighted item.
     *
     * `$selected` is `NODE:name` or `LINK:name` or ''. `$overlay` / `$relativeOverlay` are the editor settings
     * "show VIAs" / "show relative positions" (upstream drawMap() passes them as use_via_overlay / use_rel_overlay).
     * Runs through EngineBoot::run().
     */
    public function renderEditorPreview(
        string $configFile,
        string $outputPng,
        string $selected = '',
        bool $overlay = false,
        bool $relativeOverlay = false,
    ): void {
        if (! is_readable($configFile)) {
            throw new RuntimeException("Map config is not readable: $configFile");
        }

        EngineBoot::run(function () use ($configFile, $outputPng, $selected, $overlay, $relativeOverlay): void {
            $map = new \WeatherMap;
            $map->context = 'editor';
            $map->rrdtool = $this->rrdtool ?? '';

            if ($map->ReadConfig($configFile) === false) {
                throw new RuntimeException("Failed to parse map config: $configFile");
            }
            self::assertSizeAllowed($map);

            if (str_starts_with($selected, 'NODE:') && isset($map->nodes[substr($selected, 5)])) {
                $map->nodes[substr($selected, 5)]->selected = 1;
            } elseif (str_starts_with($selected, 'LINK:') && isset($map->links[substr($selected, 5)])) {
                $map->links[substr($selected, 5)]->selected = 1;
            }

            $map->sizedebug = true; // editor mode: draw without data

            $map->DrawMap($outputPng, '', 250, true, $overlay, $relativeOverlay);
        }, $this->engineSettings());
    }

    /**
     * Refuse maps whose canvas would exhaust PHP memory in GD (an uncatchable fatal error that would also end a
     * whole `weathermap:generate` run). Thrown like any other render error, so the run records it and continues.
     *
     * @throws RuntimeException
     */
    private static function assertSizeAllowed(\WeatherMap $map): void
    {
        $width = (int) $map->width;
        $height = (int) $map->height;

        if ($width > self::MAX_SIDE || $height > self::MAX_SIDE || $width * $height > self::MAX_PIXELS) {
            throw new RuntimeException(sprintf(
                'Map size %dx%d is too large (at most %d pixels in total and %d pixels per side).',
                $width,
                $height,
                self::MAX_PIXELS,
                self::MAX_SIDE
            ));
        }
    }

    /**
     * Allow only `--daemon` and `--daemon=ADDR` (also `--daemon ADDR` as two tokens) in a SET rrd_options value.
     * The engine appends the tokens to the rrdtool command line, so anything else would be argument injection.
     * Tokens with quotes or backslashes are dropped (B4). Dropped tokens are reported through $rejected.
     *
     * @param  list<string>|null  $rejected  receives the dropped tokens
     */
    public static function sanitizeRrdOptions(string $options, ?array &$rejected = null): string
    {
        $rejected = [];
        $tokens = preg_split('/\s+/', trim($options), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $safe = [];

        for ($i = 0, $count = count($tokens); $i < $count; $i++) {
            $token = $tokens[$i];

            if (strpbrk($token, "\"'\\") !== false) {
                $rejected[] = $token;

                continue;
            }

            if ($token === '--daemon') {
                $address = $tokens[$i + 1] ?? null;
                if ($address === null || str_starts_with($address, '-') || strpbrk($address, "\"'\\") !== false) {
                    $rejected[] = $token;

                    continue;
                }
                $safe[] = $token;
                $safe[] = $address;
                $i++;

                continue;
            }

            if (str_starts_with($token, '--daemon=') && strlen($token) > 9) {
                $safe[] = $token;

                continue;
            }

            $rejected[] = $token;
        }

        return implode(' ', $safe);
    }

    public function sanitizeRrdOptionsHint(\WeatherMap $map): void
    {
        $options = (string) $map->get_hint('rrd_options');

        if ($options === '') {
            return;
        }

        $safe = self::sanitizeRrdOptions($options, $rejected);

        foreach ($rejected as $token) {
            cacti_log("weathermap: rejected rrd_options token '$token'");
        }

        $map->add_hint('rrd_options', $safe);
    }

    /**
     * If LibreNMS is configured for rrdcached, pass it to rrdtool for plain RRD targets, unless the map already
     * names a daemon itself. `librenms:` targets use the LibreNMS backend, which handles rrdcached on its own.
     */
    public function applyRrdcached(\WeatherMap $map): void
    {
        if ($this->rrdcached === '') {
            return;
        }

        $options = (string) $map->get_hint('rrd_options');

        if (str_contains($options, '--daemon')) {
            return;
        }

        $map->add_hint('rrd_options', trim($options . ' --daemon ' . $this->rrdcached));
    }

    /**
     * @return list<array{0: string, 1: string}> [item label, raw target] of every plain RRD target of the map
     */
    private function plainRrdTargets(\WeatherMap $map): array
    {
        $found = [];

        foreach ($map->buildAllItemsList() as $item) {
            foreach ($item->targets ?? [] as $target) {
                $raw = (string) ($target[4] ?? '');
                if (! str_starts_with($raw, 'librenms:') && preg_match(self::RRD_TARGET_REGEX, $raw)) {
                    $found[] = [$item->my_type() . ' ' . $item->name, $raw];
                }
            }
        }

        return $found;
    }

    private function requireRrdtoolForPlainTargets(\WeatherMap $map): void
    {
        if ($this->rrdtool !== null && $this->rrdtool !== '') {
            return;
        }

        $targets = $this->plainRrdTargets($map);
        if ($targets !== []) {
            throw new RuntimeException(
                'rrdtool was not found (LibreNMS Binaries), but ' . $targets[0][0] . ' uses the RRD target "' . $targets[0][1]
                . '". Install rrdtool or switch the target to librenms:port:ID.'
            );
        }
    }

    /**
     * Relative RRD paths resolve below rrd_dir (rra_path, C7), which is rarely what a map author means.
     */
    private function warnRelativeTargets(\WeatherMap $map): void
    {
        if ((string) $map->get_hint('rrd_default_path') !== '') {
            return;
        }

        foreach ($this->plainRrdTargets($map) as [$label, $raw]) {
            $path = preg_replace('/^(?:-|\d+\.?\d*\*)+/', '', $raw);
            $path = preg_replace('/^(?:rrd:|gauge:|scale:[+-]?\d*\.?\d*:)/', '', (string) $path);
            $path = (string) preg_replace('/:[\-A-Za-z0-9_]+:[\-A-Za-z0-9_]+$/', '', (string) $path);

            if (! str_starts_with($path, '/') && ! str_starts_with($path, '.')) {
                wm_warn("$label: RRD target '$raw' is relative and is read from the LibreNMS rrd_dir ($this->rrdDir). Use an absolute path or librenms:port:ID. [WMLNMS03]");
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function engineSettings(): array
    {
        return array_merge($this->engineSettings, [
            'rrd_dir' => $this->rrdDir,
            'fping' => $this->fping,
        ]);
    }

    /**
     * Flatten the engine's imagemap into plain data (contract A5). Reverse insertion order approximates the
     * engine's reverse-Z emission so topmost items win hit-testing. extrahtml (the engine's overLIB markup)
     * is deliberately dropped; hover data is rebuilt from the items.
     *
     * @return list<array<string, mixed>>
     */
    private function extractAreas(\WeatherMap $map): array
    {
        $nodes = [];
        foreach ($map->nodes as $node) {
            $nodes[(int) $node->id] = $node;
        }
        $links = [];
        foreach ($map->links as $link) {
            $links[(int) $link->id] = $link;
        }

        $areas = [];

        foreach (array_reverse($map->imap->shapes ?? []) as $shape) {
            $coords = match (true) {
                $shape instanceof \HTML_ImageMap_Area_Polygon => implode(',', array_merge(...array_map(
                    fn ($p) => [(int) $p[0], (int) $p[1]],
                    $shape->points
                ))),
                $shape instanceof \HTML_ImageMap_Area_Rectangle => implode(',', [
                    (int) $shape->x1, (int) $shape->y1, (int) $shape->x2, (int) $shape->y2,
                ]),
                $shape instanceof \HTML_ImageMap_Area_Circle => implode(',', [
                    (int) $shape->centx,
                    (int) $shape->centy,
                    (int) round(hypot($shape->edgex - $shape->centx, $shape->edgey - $shape->centy)),
                ]),
                default => null,
            };

            if ($coords === null) {
                continue;
            }

            $name = (string) $shape->name;
            $item = ['type' => 'other', 'name' => ''];
            $hover = null;

            if (preg_match('/^(NODE|LINK):[NL](\d+):(\d+)$/', $name, $m)) {
                if ($m[1] === 'NODE' && isset($nodes[(int) $m[2]])) {
                    $object = $nodes[(int) $m[2]];
                    $item = ['type' => 'node', 'name' => (string) $object->name];
                    $hover = $this->hoverData($map, $object, IN);
                } elseif ($m[1] === 'LINK' && isset($links[(int) $m[2]])) {
                    $object = $links[(int) $m[2]];
                    $item = ['type' => 'link', 'name' => (string) $object->name];
                    $hover = $this->hoverData($map, $object, in_array((int) $m[3], [1, 3], true) ? OUT : IN);
                }
            }

            $areas[] = [
                'shape' => $shape instanceof \HTML_ImageMap_Area_Polygon ? 'poly'
                    : ($shape instanceof \HTML_ImageMap_Area_Circle ? 'circle' : 'rect'),
                'coords' => $coords,
                'href' => wm_href_is_safe((string) $shape->href) ? (string) $shape->href : '',
                'name' => $name,
                'item' => $item,
                'hover' => $hover,
            ];
        }

        return $areas;
    }

    /**
     * Hover popup data of one item direction, or null when the map defines nothing to show.
     *
     * @return array{caption: string, graphs: list<string>, notes: string, width: int, height: int}|null
     */
    private function hoverData(\WeatherMap $map, object $item, int $dir): ?array
    {
        $graphs = [];
        foreach ($item->overliburl[$dir] ?? [] as $url) {
            $processed = (string) $map->ProcessString($url, $item);
            if (wm_href_is_safe($processed)) {
                $graphs[] = $processed;
            }
        }

        if ($graphs === [] && ($item->overliburl[$dir] ?? []) === [] && $item->my_type() === 'LINK') {
            foreach ($item->targets ?? [] as $target) {
                if (preg_match('/^librenms:port:(\d+)(?::|$)/', (string) ($target[4] ?? ''), $m)) {
                    $graphs[] = ($this->urlBuilder ?? self::defaultGraphUrl(...))((int) $m[1]);
                    break;
                }
            }
        }

        $notes = trim((string) $map->ProcessString((string) ($item->notestext[$dir] ?? ''), $item));

        if ($graphs === [] && $notes === '') {
            return null;
        }

        $caption = (string) ($item->overlibcaption[$dir] ?? '');

        return [
            'caption' => (string) $map->ProcessString($caption !== '' ? $caption : (string) $item->name, $item),
            'graphs' => $graphs,
            'notes' => $notes,
            'width' => (int) $item->overlibwidth,
            'height' => (int) $item->overlibheight,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function writeJson(string $file, array $data): void
    {
        $json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $temp = $file . '.tmp' . getmypid();

        if (file_put_contents($temp, $json) === false || ! rename($temp, $file)) {
            @unlink($temp);

            throw new RuntimeException("Cannot write $file");
        }
    }
}
