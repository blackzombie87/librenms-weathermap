<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

use LibrenmsWeathermap\Tests\Support;

/**
 * Loads the patched engine and editor libraries the way the A8 loaders do: the `global` declarations
 * make the engine's file-scope variables land in true global scope even though this runs inside a method.
 */
final class EngineLoader
{
    public static function corePath(): string
    {
        return Support::repoRoot() . '/weathermap-core';
    }

    public static function load(): void
    {
        // WeatherMap.class.php sets error_reporting(E_ALL) at file scope: put the caller's value back.
        $errorReporting = error_reporting();

        Support::loadShim();
        require_once __DIR__ . '/fallbacks.php';

        if (function_exists('librenms_weathermap_load_editor')) {
            // WP-06 loaders (rewrite/v2): preferred once they are in this tree.
            librenms_weathermap_load_editor(self::corePath());
        } else {
            self::requireAll(self::corePath());
        }

        error_reporting($errorReporting);
    }

    private static function requireAll(string $core): void
    {
        global $config,
            $weathermap_debugging,
            $weathermap_map,
            $weathermap_warncount,
            $weathemap_lazycounter,
            $WM_config_keywords2,
            $weathermap_debug_suppress,
            $weathermap_error_suppress;

        require_once $core . '/setup.php';
        require_once $core . '/lib/WeatherMap.class.php';
        require_once $core . '/lib/editor.inc.php';
        require_once $core . '/lib/editor.actions.php';
    }
}
