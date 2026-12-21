<?php

declare(strict_types=1);

/*
 * Cacti API compatibility layer for the vendored weathermap engine (weathermap-core/, v2.2.2 plus our patches).
 *
 * The engine calls a handful of Cacti global functions and constants. This file provides the LibreNMS-side
 * implementations, the POLLER_VERBOSITY_* constants, wm__() and the global-scope engine/editor loaders
 * (librenms_weathermap_load_engine / librenms_weathermap_load_editor). EngineBoot (WP-04) requires this file;
 * nothing else loads engine files.
 *
 * strict_types note: strict mode only affects calls made FROM this file. The engine (non-strict) calls these
 * functions, so the shim functions are untyped (except wm__) and coerce inside; any call from the shim into
 * built-ins casts explicitly.
 *
 * Every definition is guarded with function_exists()/defined(). plugin_weathermap_numeric_version() and the
 * other setup.php helpers live in weathermap-local/setup.php (A8), which the loaders require first.
 *
 * Symbol audit: `php scripts/scan-undefined.php` tokenizes weathermap-core and lists every function, constant
 * and class that is used but defined by nobody. It must report zero reachable symbols. The editor path counts
 * as reachable. Symbols that are used but deliberately NOT shimmed:
 *
 * | Symbol                    | Where (2.2.2)                     | Why it is unreachable from LibreNMS                          |
 * |---------------------------|-----------------------------------|--------------------------------------------------------------|
 * | rrdtool_function_fetch()  | datasources/..._rrd.php:689       | only if read_config_option('boost_rrd_update_enable') is 'on'; this shim never returns that |
 * | api_plugin_is_enabled()   | datasources/..._cactithold.php    | guarded by function_exists(); Cacti-only plugin datasource   |
 * | csrf_get_tokens()         | editor.inc.php:499                | guarded by function_exists(); the editor posts through Laravel CSRF (WP-09) |
 * | CACTI_PATH_BASE           | WeatherMap.class.php:4950,4993    | guarded by defined(); falls back to the engine dir           |
 *
 * (The scanner treats anything read behind defined('X') / function_exists('x') as guarded automatically; the
 * UNREACHABLE table in the scanner lists the rest.)
 *
 * Editor-path functions that are only minimal here and need real behaviour from WP-09/WP-10 if the page that
 * calls them is used: get_md5_include_js() (script URL), html_start_box()/html_end_box() (markup),
 * is_graph_allowed() (denies everything; the Cacti graph picker query returns no rows anyway),
 * cacti_cookie_set() (no-op; called by editor.actions.php for the editor prefs cookie).
 */

use LibrenmsWeathermap\Engine\EngineContext;

if (! function_exists('read_config_option')) {
    function read_config_option($config_name, $force = false)
    {
        return EngineContext::$options[$config_name] ?? '';
    }
}

if (! function_exists('cacti_log')) {
    function cacti_log($string, $output = false, $environ = 'CMDPHP', $level = '')
    {
        (EngineContext::$logger ?? fn ($m) => error_log('weathermap: ' . $m))($string);
    }
}

if (! function_exists('cacti_sizeof')) {
    function cacti_sizeof($array)
    {
        return is_countable($array) ? count($array) : 0;
    }
}

if (! function_exists('cacti_count')) {
    function cacti_count($array)
    {
        return is_countable($array) ? count($array) : 0;
    }
}

if (! function_exists('cacti_escapeshellarg')) {
    function cacti_escapeshellarg($string, $quote = true)
    {
        return escapeshellarg((string) $string);
    }
}

if (! function_exists('html_escape')) {
    function html_escape($html)
    {
        return htmlspecialchars((string) ($html ?? ''), ENT_QUOTES);
    }
}

/*
 * Request helpers used by the vendored editor code (lib/editor.actions.php).
 * Laravel keeps $_REQUEST populated, so these map straight through.
 */

if (! function_exists('isset_request_var')) {
    function isset_request_var($name)
    {
        return isset($_REQUEST[$name]);
    }
}

if (! function_exists('get_nfilter_request_var')) {
    function get_nfilter_request_var($name, $default = '')
    {
        return $_REQUEST[$name] ?? $default;
    }
}

if (! function_exists('get_request_var')) {
    function get_request_var($name, $default = '')
    {
        return $_REQUEST[$name] ?? $default;
    }
}

if (! function_exists('get_filter_request_var')) {
    function get_filter_request_var($name, $filter = FILTER_VALIDATE_INT, $options = [])
    {
        if (! isset($_REQUEST[$name])) {
            return false;
        }

        return filter_var($_REQUEST[$name], $filter, $options);
    }
}

/*
 * Called by editor.actions.php (editor prefs cookie). Deliberately a no-op: the editor JS keeps its own state.
 */
if (! function_exists('cacti_cookie_set')) {
    function cacti_cookie_set($name, $value)
    {
    }
}

/*
 * Cacti's __() with translation dropped: the engine/editor call wm__('text', [args...,] 'weathermap'), rewritten
 * from __() when vendoring (scripts/rewrite-gettext.php). The trailing textdomain is dropped, vsprintf() runs only
 * if format args remain, and the result is NOT escaped (see __esc() for that).
 */
if (! function_exists('wm__')) {
    function wm__(string $text, ...$args): string
    {
        if ($args !== []) {
            array_pop($args); // trailing textdomain
        }

        return $args === [] ? $text : vsprintf($text, $args);
    }
}

/*
 * Cacti's __esc() with translation dropped. Deliberately does NOT call __():
 * Laravel defines a global __($key, array $replace) helper whose signature is
 * incompatible with Cacti-style __('text', 'textdomain') calls.
 */
if (! function_exists('__esc')) {
    function __esc(...$args)
    {
        return html_escape(wm__(...$args));
    }
}

/*
 * Cacti poller log verbosity levels (lib/poller.php / include/global_constants.php). The rrd datasource passes
 * POLLER_VERBOSITY_LOW to cacti_log() when it rejects unsafe rrd_options.
 */
if (! defined('POLLER_VERBOSITY_NONE')) {
    define('POLLER_VERBOSITY_NONE', 0);
}
if (! defined('POLLER_VERBOSITY_LOW')) {
    define('POLLER_VERBOSITY_LOW', 1);
}
if (! defined('POLLER_VERBOSITY_MEDIUM')) {
    define('POLLER_VERBOSITY_MEDIUM', 2);
}
if (! defined('POLLER_VERBOSITY_HIGH')) {
    define('POLLER_VERBOSITY_HIGH', 3);
}
if (! defined('POLLER_VERBOSITY_DEBUG')) {
    define('POLLER_VERBOSITY_DEBUG', 4);
}
if (! defined('POLLER_VERBOSITY_DEVDBG')) {
    define('POLLER_VERBOSITY_DEVDBG', 5);
}

if (! function_exists('get_selected_theme')) {
    function get_selected_theme()
    {
        return 'modern';
    }
}

/*
 * DB stubs: the engine only queries the DB to resolve Cacti graph-id based
 * TARGETs and the Cacti weathermap_data cache. Plain "file.rrd:ds:ds" and
 * LibreNMS targets never hit these; empty results make the engine fall
 * back gracefully.
 */

if (! function_exists('db_fetch_assoc')) {
    function db_fetch_assoc($sql, $log = true)
    {
        return [];
    }
}

if (! function_exists('db_fetch_assoc_prepared')) {
    function db_fetch_assoc_prepared($sql, $params = [], $log = true)
    {
        return [];
    }
}

if (! function_exists('db_fetch_row_prepared')) {
    function db_fetch_row_prepared($sql, $params = [], $log = true)
    {
        return [];
    }
}

if (! function_exists('db_fetch_cell_prepared')) {
    function db_fetch_cell_prepared($sql, $params = [], $col_name = '', $log = true)
    {
        return false;
    }
}

if (! function_exists('db_execute')) {
    function db_execute($sql, $log = true)
    {
        return true;
    }
}

if (! function_exists('db_execute_prepared')) {
    function db_execute_prepared($sql, $params = [], $log = true)
    {
        return true;
    }
}

/*
 * Editor-path Cacti UI helpers (editor.inc.php show_editor_startpage / graph picker). Minimal on purpose.
 */

if (! function_exists('get_md5_include_js')) {
    /** Cacti returns a cache-busted <script> tag for a plugin file; here a plain tag relative to url_path. */
    function get_md5_include_js($path)
    {
        $base = (string) ($GLOBALS['config']['url_path'] ?? '/');
        $nonce = function_exists('plugin_weathermap_csp_nonce') ? plugin_weathermap_csp_nonce() : '';

        return '<script type="text/javascript"' . ($nonce !== '' ? ' nonce="' . html_escape($nonce) . '"' : '')
            . ' src="' . html_escape($base . ltrim((string) $path, '/')) . '"></script>' . "\n";
    }
}

if (! function_exists('html_start_box')) {
    function html_start_box($title, $width, $div, $cell_padding, $align, $add_text)
    {
        echo '<table class="wm-box" style="width:' . html_escape($width) . '"><thead><tr><th>' . $title . '</th></tr></thead><tbody>';
    }
}

if (! function_exists('html_end_box')) {
    function html_end_box($trailing_br = true)
    {
        echo '</tbody></table>';
        if ($trailing_br) {
            echo '<br />';
        }
    }
}

if (! function_exists('is_graph_allowed')) {
    /** Cacti graph ACL check. Denies: there are no Cacti graphs in LibreNMS (db_fetch_* stubs return no rows). */
    function is_graph_allowed($local_graph_id)
    {
        return false;
    }
}

/*
 * SNMP. Cacti signature (lib/snmp.php): returns the plain value, or the string 'U' when the device does not
 * answer. The snmp2c/snmp3 datasources treat false, null, '' and 'U' alike as failure (wm_snmp_failed()), so 'U'
 * is the safe failure value: the map renders grey instead of fatal.
 *
 * Timeout is in milliseconds (Cacti), converted to microseconds for ext-snmp. Test hook: set
 * $GLOBALS['librenms_weathermap_snmp_disabled'] = true to simulate a missing ext-snmp.
 */
if (! function_exists('librenms_weathermap_snmp_available')) {
    function librenms_weathermap_snmp_available(): bool
    {
        if (! empty($GLOBALS['librenms_weathermap_snmp_disabled'])) {
            return false;
        }

        return function_exists('snmp2_get') && function_exists('snmp3_get');
    }
}

if (! function_exists('cacti_snmp_get')) {
    function cacti_snmp_get(
        $hostname,
        $community,
        $oid,
        $version = '2',
        $auth_user = '',
        $auth_pass = '',
        $auth_proto = '',
        $priv_pass = '',
        $priv_proto = '',
        $context = '',
        $port = 161,
        $timeout = 500,
        $retries = 0
    ) {
        static $warned = false;

        if (! librenms_weathermap_snmp_available()) {
            if (! $warned) {
                $warned = true;
                cacti_log('SNMP datasources need the PHP snmp extension (ext-snmp), which is not loaded; SNMP targets are reported as down.');
            }

            return 'U';
        }

        $host = (string) $hostname;
        if (is_numeric($port) && (int) $port > 0 && (int) $port !== 161) {
            $host .= ':' . (int) $port;
        }
        $timeoutUs = max(1, (int) $timeout) * 1000;
        $retries = max(0, (int) $retries);
        $oid = (string) $oid;
        $version = (string) $version;

        $previous = snmp_get_valueretrieval();
        snmp_set_valueretrieval(SNMP_VALUE_LIBRARY);
        try {
            if ($version === '3') {
                $level = (string) $auth_pass === '' ? 'noAuthNoPriv' : ((string) $priv_pass === '' ? 'authNoPriv' : 'authPriv');
                $privProto = strtoupper((string) $priv_proto);
                $result = @snmp3_get(
                    $host,
                    (string) $auth_user,
                    $level,
                    strtoupper((string) $auth_proto) === 'SHA' ? 'SHA' : 'MD5',
                    (string) $auth_pass,
                    str_starts_with($privProto, 'AES') ? 'AES' : 'DES',
                    (string) $priv_pass,
                    $oid,
                    $timeoutUs,
                    $retries
                );
            } elseif ($version === '1') {
                $result = @snmpget($host, (string) $community, $oid, $timeoutUs, $retries);
            } else {
                $result = @snmp2_get($host, (string) $community, $oid, $timeoutUs, $retries);
            }
        } catch (Throwable) {
            $result = false;
        } finally {
            snmp_set_valueretrieval($previous);
        }

        if (! is_string($result)) {
            return 'U';
        }

        // "INTEGER: up(1)", "Gauge32: 7", "STRING: \"x\"", "Timeticks: (123) 0:00:01.23" -> plain value
        $value = trim($result);
        if (preg_match('/^(?:[A-Za-z0-9\- ]+):\s*(.*)$/s', $value, $m) === 1) {
            $value = trim($m[1]);
        }
        if (preg_match('/^[A-Za-z][\w\-]*\((-?\d+)\)$/', $value, $m) === 1) {
            $value = $m[1];
        }
        if (preg_match('/^\((\d+)\)/', $value, $m) === 1) {
            $value = $m[1];
        }
        $value = trim($value, " \t\n\r\0\x0B\"");

        return $value === '' ? 'U' : $value;
    }
}

/*
 * Global-scope engine/editor loaders (A8). The engine files assign file-scope variables that its functions read
 * through `global`; a bare require from inside a method would make them locals. Declaring them `global` in these
 * functions makes the assignments land in true global scope. The loaders only load code: no chdir, no
 * $GLOBALS['config'] writes, no error_reporting changes. NOTE for EngineBoot: WeatherMap.class.php:76 calls
 * error_reporting(E_ALL) at file scope, so EngineBoot must restore the level after loading.
 *
 * File-scope variables of 2.2.2 (grep/tokenizer audit of lib/, lib/datasources, lib/pre, lib/post):
 *   WeatherMap.class.php:      $weathermap_debugging, $weathermap_map, $weathermap_warncount, $weathemap_lazycounter
 *                              (sic), $WM_config_keywords2, $weathermap_debug_suppress, $weathermap_error_suppress
 *   WeatherMap.keywords.inc.php: $WM_config_keywords2 (not required by anything; declared for safety)
 * No editor library has file-scope variables. $config, $mapdir, $config_loaded, $configerror, $use_overlay,
 * $use_relative_overlay and $grid_snap_value are read by editor functions via `global` and are set by the caller.
 */
if (! function_exists('librenms_weathermap_load_engine')) {
    function librenms_weathermap_load_engine(string $corePath): void
    {
        global $config,
            $weathermap_debugging,
            $weathermap_map,
            $weathermap_warncount,
            $weathemap_lazycounter,
            $WM_config_keywords2,
            $weathermap_debug_suppress,
            $weathermap_error_suppress;

        require_once $corePath . '/setup.php';
        require_once $corePath . '/lib/WeatherMap.class.php';
    }
}

if (! function_exists('librenms_weathermap_load_editor')) {
    function librenms_weathermap_load_editor(string $corePath): void
    {
        global $config,
            $mapdir,
            $config_loaded,
            $configerror,
            $use_overlay,
            $use_relative_overlay,
            $grid_snap_value;

        librenms_weathermap_load_engine($corePath);

        // editor.inc.php pulls in setup.php, MapnameValidator, comment-style, notes, interface-sources.
        // The others are normally required lazily inside functions; load them up front so load order never matters.
        foreach ([
            'editor.inc.php',
            'editor.comment-style.php',
            'editor.notes.php',
            'editor.assets.php',
            'editor.colours.php',
            'editor.history.php',
            'editor.new-map-preset.php',
            'editor.actions.php',
        ] as $file) {
            require_once $corePath . '/lib/' . $file;
        }
    }
}
