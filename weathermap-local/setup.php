<?php

/*
 * Stub for the upstream Cacti setup.php. The engine tree (lib/editor.inc.php)
 * does require __DIR__ . '/../setup.php', so this file must exist and must be
 * side-effect free: it requires nothing and defines only guarded helpers.
 * The Cacti function shims live in src/Engine/cacti-shim.php (WP-06).
 */

if (! function_exists('plugin_weathermap_csp_nonce')) {
    function plugin_weathermap_csp_nonce(): string
    {
        return '';
    }
}

if (! defined('WM_COPYRIGHT_YEARS')) {
    define('WM_COPYRIGHT_YEARS', '2008-2026');
}

if (! function_exists('plugin_weathermap_numeric_version')) {
    function plugin_weathermap_numeric_version(): string
    {
        static $version = null;

        if ($version === null) {
            $version = '0';
            $line = is_readable(__DIR__ . '/VERSION') ? (string) file_get_contents(__DIR__ . '/VERSION') : '';
            if (preg_match('/\btag v?(\d[0-9A-Za-z.\-]*)/', $line, $m)) {
                $version = $m[1];
            }
        }

        return $version;
    }
}

if (! function_exists('plugin_weathermap_escape_attr')) {
    function plugin_weathermap_escape_attr($value): string
    {
        return str_replace('`', '&#96;', htmlspecialchars((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8', true));
    }
}
