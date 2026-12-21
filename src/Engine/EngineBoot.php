<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Engine;

use RuntimeException;

/**
 * Single entry point to the vendored weathermap engine (weathermap-core/).
 *
 * The engine is process-global code: it reads `$GLOBALS['config']`, resolves its plugin directories against the
 * current working directory and raises `error_reporting` when it is loaded. Every engine call therefore goes
 * through {@see EngineBoot::run()}, which sets the contract-A3 globals, changes into the core directory and
 * puts `$GLOBALS['config']`, the cwd and `error_reporting` back afterwards, also when the callback throws (B10).
 *
 * Loading: src/Engine/cacti-shim.php owns the global-scope loaders (A8). This class only requires the shim and
 * calls `librenms_weathermap_load_engine()` / `librenms_weathermap_load_editor()`.
 */
final class EngineBoot
{
    private static bool $engineLoaded = false;

    private static bool $editorLoaded = false;

    public static function corePath(): string
    {
        return dirname(__DIR__, 2) . '/weathermap-core';
    }

    /**
     * Build the engine's `$GLOBALS['config']` keys (contract A3) from resolved settings.
     *
     * @param  array<string, mixed>  $settings  as returned by WeathermapSettings::resolve(); read keys: storage_dir,
     *                                          configs_dir, history_dir, rrd_dir, fping. storage_dir defaults to
     *                                          storage_path('app/weathermap') when Laravel is available.
     * @return array<string, mixed>
     */
    public static function engineConfig(array $settings): array
    {
        $storage = $settings['storage_dir'] ?? null;
        if ($storage === null) {
            if (! function_exists('storage_path')) {
                throw new RuntimeException('EngineBoot needs a storage_dir setting outside Laravel');
            }
            $storage = storage_path('app/weathermap');
        }

        $core = self::corePath();

        return [
            'url_path' => '/',
            'rra_path' => $settings['rrd_dir'] ?? '',
            'base_path' => $core,
            'wm_configs_dir' => $settings['configs_dir'] ?? $storage . '/configs',
            'wm_image_roots' => [$core, $storage],
            'wm_upload_dir' => $storage,
            'wm_history_dir' => $settings['history_dir'] ?? $storage . '/history',
            'wm_fping' => $settings['fping'] ?? '',
        ];
    }

    /**
     * Run a callback with the engine loaded and its globals set.
     *
     * Restored afterwards, whatever happens: the previous `$GLOBALS['config']` (or its absence), the working
     * directory and `error_reporting`. Existing keys of a previous config array are kept and only overridden by
     * the A3 keys while the callback runs. Calls may be nested.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @param  array<string, mixed>  $settings  see engineConfig()
     * @param  array<string, mixed>  $globals  extra `$GLOBALS` entries the editor functions read via `global`
     *                                         (mapdir, config_loaded, configerror, use_overlay, use_relative_overlay,
     *                                         grid_snap_value, ...). Set for the call, then restored or unset.
     * @return T
     */
    public static function run(callable $callback, array $settings = [], array $globals = []): mixed
    {
        $previousGlobals = [];
        foreach ($globals as $key => $_) {
            $previousGlobals[$key] = array_key_exists($key, $GLOBALS) ? [$GLOBALS[$key]] : null;
        }

        $previousReporting = error_reporting();
        $previousCwd = getcwd();
        $hadConfig = array_key_exists('config', $GLOBALS);
        $previousConfig = $GLOBALS['config'] ?? null;

        try {
            // the engine file raises error_reporting() while it loads, that is undone in finally
            self::loadEngine();

            foreach ($globals as $key => $value) {
                $GLOBALS[$key] = $value;
            }

            $base = is_array($previousConfig) ? $previousConfig : [];
            $GLOBALS['config'] = array_merge($base, self::engineConfig($settings));

            if (! chdir(self::corePath())) {
                throw new RuntimeException('Cannot change into ' . self::corePath());
            }

            return $callback();
        } finally {
            if ($previousCwd !== false) {
                chdir($previousCwd);
            }
            if ($hadConfig) {
                $GLOBALS['config'] = $previousConfig;
            } else {
                unset($GLOBALS['config']);
            }
            foreach ($previousGlobals as $key => $previous) {
                if ($previous === null) {
                    unset($GLOBALS[$key]);
                } else {
                    $GLOBALS[$key] = $previous[0];
                }
            }
            error_reporting($previousReporting);
        }
    }

    /**
     * Load the engine (idempotent). Only loads code, see A8.
     */
    public static function loadEngine(): void
    {
        if (self::$engineLoaded) {
            return;
        }

        require_once __DIR__ . '/cacti-shim.php';
        \librenms_weathermap_load_engine(self::corePath());

        self::$engineLoaded = true;
    }

    /**
     * Load the engine plus the 2.2.2 editor libraries (idempotent). Used by the editor controller (WP-09);
     * call it inside the run() callback: the loader file raises error_reporting() on first load, which run() undoes.
     */
    public static function loadEditorLibraries(): void
    {
        if (self::$editorLoaded) {
            return;
        }

        require_once __DIR__ . '/cacti-shim.php';
        \librenms_weathermap_load_editor(self::corePath());

        self::$engineLoaded = true;
        self::$editorLoaded = true;
    }
}
