<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Controllers;

use Illuminate\Routing\Controller;
use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\WeathermapSettings;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Static editor assets (S3, S4, ED8). Auth-protected like every plugin route; only an extension allowlist is
 * served, with nosniff, and every path is checked with realpath() against its root.
 */
final class EditorAssetController extends Controller
{
    private const TYPES = [
        'js' => 'application/javascript; charset=UTF-8',
        'css' => 'text/css; charset=UTF-8',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
    ];

    /** `weathermap.editor.asset`: {path} relative to weathermap-core/ (js/, css/, images/) or `jquery-ui/` (editor-assets). */
    public function asset(string $path): BinaryFileResponse
    {
        $core = EngineBoot::corePath();
        $roots = [
            'js' => [$core . '/js'],
            'css' => [$core . '/css'],
            'images' => [$core . '/images'],
            'jquery-ui' => [dirname($core) . '/editor-assets/jquery-ui'],
        ];

        [$prefix, $rest] = $this->split($path);

        return $this->serve($roots[$prefix] ?? [], $rest);
    }

    /** `weathermap.editor.images`: `images/…` from each wm_image_roots entry in order (core, then upload overlay). */
    public function images(string $path): BinaryFileResponse
    {
        $settings = WeathermapSettings::resolve();
        $roots = array_map(
            fn (string $root): string => rtrim($root, '/') . '/images',
            [EngineBoot::corePath(), $settings['storage_dir']],
        );

        return $this->serve($roots, $this->clean($path));
    }

    /** `weathermap.editor.js`: the history worker only. */
    public function js(string $file): BinaryFileResponse
    {
        if ($file !== 'editor.history.worker.js') {
            abort(404);
        }

        return $this->serve([EngineBoot::corePath() . '/js'], $file);
    }

    /** @return array{0: string, 1: string} */
    private function split(string $path): array
    {
        $path = $this->clean($path);
        $parts = explode('/', $path, 2);

        return [$parts[0], $parts[1] ?? ''];
    }

    private function clean(string $path): string
    {
        $segments = explode('/', $path);
        if ($path === '' || str_contains($path, "\0") || str_contains($path, '\\') || in_array('..', $segments, true)
            || in_array('', $segments, true) || in_array('.', $segments, true)) {
            abort(404);
        }

        return $path;
    }

    /**
     * @param  list<string>  $roots  searched in order
     */
    private function serve(array $roots, string $relative): BinaryFileResponse
    {
        $extension = strtolower(pathinfo($relative, PATHINFO_EXTENSION));
        if ($relative === '' || ! isset(self::TYPES[$extension])) {
            abort(404);
        }

        foreach ($roots as $root) {
            $base = realpath($root);
            $full = realpath($root . '/' . $relative);
            if ($base === false || $full === false || ! is_file($full) || ! str_starts_with($full, $base . DIRECTORY_SEPARATOR)) {
                continue;
            }

            return response()->file($full, [
                'Content-Type' => self::TYPES[$extension],
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=3600',
            ]);
        }

        abort(404);
    }
}
