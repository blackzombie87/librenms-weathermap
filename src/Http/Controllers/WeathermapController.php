<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Gate;
use LibrenmsWeathermap\Models\WeathermapMap;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Map viewer: page, image and thumbnail (routes: WP-05, A6). The map list is the SinglePageHook, not a route here.
 *
 * Inactive maps are 404 for everyone but admins (B14). The viewer never emits engine HTML: the imagemap is rebuilt
 * from output JSON v2 (A5) and every value is escaped by Blade or passed to the JS as a JSON data island.
 */
class WeathermapController extends Controller
{
    private const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    public function show(WeathermapMap $map, Request $request): View
    {
        $this->authorizeView($map);

        $metaFile = $map->outputBasePath() . '.json';
        $meta = is_file($metaFile) ? json_decode((string) file_get_contents($metaFile), true) : null;
        if (! is_array($meta) || ! is_array($meta['areas'] ?? null)) {
            $meta = null;
        }

        $areas = [];
        $hover = [];
        $traffic = null;
        $width = 0;
        $height = 0;
        if ($meta !== null) {
            $width = max(0, (int) ($meta['width'] ?? 0));
            $height = max(0, (int) ($meta['height'] ?? 0));
            [$areas, $hover] = $this->sanitizeAreas($meta['areas'], $request->getBaseUrl());
            $traffic = is_array($meta['traffic'] ?? null) ? $meta['traffic'] : null;
        }

        return view('weathermap::show', [
            'map' => $map,
            'rendered' => $meta !== null,
            'width' => $width,
            'height' => $height,
            'areas' => $areas,
            'hover' => $hover,
            'traffic' => $traffic,
            'generatedAt' => $meta !== null ? (int) ($meta['generated_at'] ?? 0) : 0,
        ]);
    }

    public function image(WeathermapMap $map): BinaryFileResponse
    {
        $this->authorizeView($map);

        return $this->servePng($map->outputBasePath() . '.png');
    }

    public function thumb(WeathermapMap $map): BinaryFileResponse
    {
        $this->authorizeView($map);

        $thumb = $map->outputBasePath() . '.thumb.png';

        return $this->servePng(is_file($thumb) ? $thumb : $map->outputBasePath() . '.png');
    }

    private function authorizeView(WeathermapMap $map): void
    {
        abort_unless($map->active || Gate::allows('admin'), 404);
    }

    /**
     * Only http(s) and relative URLs survive (A5). Anything with a control character, another scheme or a
     * protocol-relative form is dropped, which also covers "java\tscript:" tricks.
     */
    public static function safeUrl(mixed $url): string
    {
        if (! is_string($url)) {
            return '';
        }

        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1f\x7f\\\\]/', $url) === 1 || str_starts_with($url, '//')) {
            return '';
        }

        if (preg_match('#^([a-z][a-z0-9+.\-]*):#i', $url, $m) === 1) {
            return in_array(strtolower($m[1]), ['http', 'https'], true) ? $url : '';
        }

        return $url;
    }

    /**
     * Prefix a root-relative URL (`/x`, not `//x`) with the base URL; see {@see sanitizeAreas()}.
     */
    public static function withBaseUrl(string $url, string $baseUrl): string
    {
        if ($baseUrl === '' || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return $url;
        }
        if ($url === $baseUrl || str_starts_with($url, $baseUrl . '/') || str_starts_with($url, $baseUrl . '?')) {
            return $url;
        }

        return $baseUrl . $url;
    }

    /**
     * Output JSON is written by the CLI renderer, which has no request and so stores root-relative URLs without the
     * installation's base path (e.g. `/graph/...`). With LibreNMS below a sub-path (`/librenms`) every relative
     * `/...` URL (hover graphs and area hrefs, whether plugin generated or written in the map config) is therefore
     * prefixed with the request's base URL here. A URL that already starts with the base path is left alone.
     *
     * @param  array<mixed>  $areas
     * @return array{0: list<array{shape: string, coords: string, href: string, name: string, hover: int|null}>, 1: list<array{caption: string, graphs: list<string>, notes: string}>}
     */
    private function sanitizeAreas(array $areas, string $baseUrl = ''): array
    {
        $safe = [];
        $hovers = [];

        foreach ($areas as $area) {
            if (! is_array($area) || ! in_array($area['shape'] ?? null, ['poly', 'rect', 'circle'], true)) {
                continue;
            }

            $hoverIndex = null;
            if (is_array($area['hover'] ?? null)) {
                $h = $area['hover'];
                $graphs = [];
                foreach (is_array($h['graphs'] ?? null) ? $h['graphs'] : [] as $graph) {
                    $url = self::withBaseUrl(self::safeUrl($graph), $baseUrl);
                    if ($url !== '') {
                        $graphs[] = $url;
                    }
                }
                $hoverIndex = count($hovers);
                $hovers[] = [
                    'caption' => is_scalar($h['caption'] ?? null) ? (string) $h['caption'] : '',
                    'graphs' => $graphs,
                    'notes' => is_scalar($h['notes'] ?? null) ? (string) $h['notes'] : '',
                ];
            }

            $safe[] = [
                'shape' => $area['shape'],
                'coords' => (string) preg_replace('/[^0-9,.\-]/', '', is_scalar($area['coords'] ?? null) ? (string) $area['coords'] : ''),
                'href' => self::withBaseUrl(self::safeUrl($area['href'] ?? ''), $baseUrl),
                'name' => is_scalar($area['name'] ?? null) ? (string) $area['name'] : '',
                'hover' => $hoverIndex,
            ];
        }

        return [$safe, $hovers];
    }

    private function servePng(string $path): BinaryFileResponse
    {
        abort_unless(is_file($path) && $this->hasPngSignature($path), 404, 'Map has not been rendered yet');

        $response = response()->file($path, [
            'Content-Type' => 'image/png',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        // BinaryFileResponse marks itself public in its constructor; these images need a login, so shared caches
        // must not keep them. The pages add ?v=<render time>, so a new render is fetched at once.
        $response->setPrivate();
        $response->setMaxAge(60);

        return $response;
    }

    private function hasPngSignature(string $path): bool
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        $head = fread($handle, 8);
        fclose($handle);

        return $head === self::PNG_SIGNATURE;
    }
}
