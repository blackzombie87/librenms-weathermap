<?php

/*
 * Test-only stand-ins for engine-support symbols that WP-06 adds to src/Engine/cacti-shim.php.
 * Every definition is guarded, so the real shim wins once it provides the symbol.
 */

if (! function_exists('wm__')) {
    function wm__($text, ...$args)
    {
        if ($args !== []) {
            array_pop($args); // textdomain
        }

        return $args === [] ? $text : vsprintf($text, $args);
    }
}

foreach (['POLLER_VERBOSITY_NONE' => 1, 'POLLER_VERBOSITY_LOW' => 2, 'POLLER_VERBOSITY_MEDIUM' => 3, 'POLLER_VERBOSITY_HIGH' => 4, 'POLLER_VERBOSITY_DEBUG' => 5] as $name => $value) {
    if (! defined($name)) {
        define($name, $value);
    }
}

if (! function_exists('cacti_snmp_get')) {
    function cacti_snmp_get(...$args)
    {
        return false;
    }
}
