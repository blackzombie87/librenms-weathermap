<?php

declare(strict_types=1);

namespace LibrenmsWeathermap;

use App\Facades\LibrenmsConfig;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibreNMS\Util\Binaries;

/**
 * Resolves the effective plugin settings.
 *
 * Only the data source defaults and the thumbnail size come from the plugin settings page (DB) over
 * config/weathermap.php. Everything else is fixed or comes from LibreNMS (S1, A2):
 *  - storage directories: always below storage_path('app/weathermap'), never configurable;
 *  - rrdtool / fping: only through LibreNMS' Binaries::find(), null when not installed (never a bare
 *    command name that the engine would resolve against $PATH);
 *  - rrdcached and rrd_dir: LibreNMS config.
 */
class WeathermapSettings
{
    public const PLUGIN_NAME = 'weathermap';

    /**
     * @return array{
     *     storage_dir: string,
     *     configs_dir: string,
     *     output_dir: string,
     *     history_dir: string,
     *     rrdtool: string|null,
     *     fping: string|null,
     *     rrdcached: string,
     *     rrd_dir: string,
     *     thumb_size: int,
     *     default_in_ds: string,
     *     default_out_ds: string,
     * }
     */
    public static function resolve(): array
    {
        $settings = array_filter(
            app(PluginManagerInterface::class)->getSettings(self::PLUGIN_NAME),
            fn ($value) => $value !== null && $value !== ''
        );

        $merged = array_merge((array) config('weathermap', []), $settings);

        $storage = storage_path('app/weathermap');
        $binaries = app(Binaries::class);

        return [
            'storage_dir' => $storage,
            'configs_dir' => $storage . '/configs',
            'output_dir' => $storage . '/output',
            'history_dir' => $storage . '/history',
            'rrdtool' => $binaries->find('rrdtool'),
            'fping' => $binaries->find('fping'),
            'rrdcached' => (string) LibrenmsConfig::get('rrdcached', ''),
            'rrd_dir' => rtrim((string) LibrenmsConfig::get('rrd_dir', ''), '/'),
            'thumb_size' => max(50, min(1000, (int) ($merged['thumb_size'] ?? 250))),
            'default_in_ds' => (string) ($merged['default_in_ds'] ?? 'INOCTETS'),
            'default_out_ds' => (string) ($merged['default_out_ds'] ?? 'OUTOCTETS'),
        ];
    }
}
