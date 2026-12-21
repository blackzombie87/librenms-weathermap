<?php

/*
 * LibreNMS port datasource for PHP Network Weathermap.
 *
 * NOTE: this file belongs to the blackzombie87/librenms-weathermap plugin, it is
 * NOT part of the vendored upstream (Cacti/plugin_weathermap) code. It lives
 * in this directory because the engine loads datasource plugins from here.
 *
 * TARGET syntax:
 *   librenms:port:{port_id}                  - uses the map default DS names (rrd_default_in_ds / rrd_default_out_ds,
 *                                              INOCTETS / OUTOCTETS when the map sets none)
 *   librenms:port:{port_id}:{ds_in}:{ds_out} - explicit RRD data source names
 *
 * The datasource only parses the target and hands (port id, DS names) to the reader callable
 * LibrenmsWeathermap\Engine\EngineContext::$librenmsReader. The reader resolves the port, applies access
 * rules and reads the RRD through the LibreNMS RRD backend, so rrdtool, php-rrd and a remote rrdcached all
 * work. This file does no filesystem checks.
 *
 * Contract (A4): the reader returns [in, out, unix_time] in the units the engine rrd datasource would
 * return (bits/s for counters), or null when the port does not exist or is not accessible.
 * Any failure yields [null, null, 0]; the engine then reports "no valid data" for the item.
 */

class WeatherMapDataSource_librenms extends WeatherMapDataSource
{
    const TARGET_REGEX = '/^librenms:port:(\d+)(?::([A-Za-z0-9_\-]+):([A-Za-z0-9_\-]+))?$/';

    public function Init(&$map)
    {
        return true;
    }

    public function Recognise($targetstring)
    {
        return (bool) preg_match(self::TARGET_REGEX, $targetstring);
    }

    public function ReadData($targetstring, &$map, &$item)
    {
        if (! preg_match(self::TARGET_REGEX, $targetstring, $matches)) {
            return [null, null, 0];
        }

        $reader = class_exists('\LibrenmsWeathermap\Engine\EngineContext', false)
            ? LibrenmsWeathermap\Engine\EngineContext::$librenmsReader
            : null;

        if (! is_callable($reader)) {
            wm_debug('librenms datasource: no reader injected');

            return [null, null, 0];
        }

        $dsIn = $matches[2] ?? (string) $map->get_hint('rrd_default_in_ds');
        $dsOut = $matches[3] ?? (string) $map->get_hint('rrd_default_out_ds');

        if ($dsIn === '') {
            $dsIn = 'INOCTETS';
        }
        if ($dsOut === '') {
            $dsOut = 'OUTOCTETS';
        }

        try {
            $result = $reader((int) $matches[1], $dsIn, $dsOut);
        } catch (Throwable $e) {
            wm_debug("librenms datasource: reading port {$matches[1]} failed: " . $e->getMessage());

            return [null, null, 0];
        }

        if (! is_array($result)) {
            wm_debug("librenms datasource: port {$matches[1]} unknown or not accessible");

            return [null, null, 0];
        }

        return [
            isset($result[0]) ? (float) $result[0] : null,
            isset($result[1]) ? (float) $result[1] : null,
            (int) ($result[2] ?? 0),
        ];
    }
}
