<?php

/*
 * Defaults for the LibreNMS Weathermap plugin.
 * Storage directories are fixed (storage/app/weathermap/*) and the rrdtool/fping binaries are found via
 * LibreNMS; values set on the plugin settings page override these (see WeathermapSettings).
 */

return [
    // Render schedule: run `weathermap:generate` every N minutes (1-59), only while the plugin is enabled
    'schedule_interval' => 5,

    // Max pixel size of generated thumbnails
    'thumb_size' => 250,

    // Default RRD data source names when a TARGET does not name them explicitly.
    // LibreNMS port RRDs use INOCTETS/OUTOCTETS (upstream weathermap defaults to
    // Cacti's traffic_in/traffic_out). A map can still override via SET rrd_default_in_ds.
    'default_in_ds' => 'INOCTETS',
    'default_out_ds' => 'OUTOCTETS',
];
