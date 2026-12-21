<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Engine;

use App\Facades\LibrenmsConfig;
use LibreNMS\Util\Binaries;
use LibrenmsWeathermap\Tests\TestCase;
use LibrenmsWeathermap\WeathermapSettings;

class WeathermapSettingsTest extends TestCase
{
    public function test_binaries_come_from_binaries_find_and_a_bare_default_is_never_returned(): void
    {
        $binaries = $this->app->make(Binaries::class);
        $binaries->set('rrdtool', null);
        $binaries->set('fping', '/usr/bin/fping');

        $settings = WeathermapSettings::resolve();

        $this->assertNull($settings['rrdtool']);
        $this->assertSame('/usr/bin/fping', $settings['fping']);

        $binaries->set('rrdtool', '/usr/bin/rrdtool');
        $this->assertSame('/usr/bin/rrdtool', WeathermapSettings::resolve()['rrdtool']);
    }

    public function test_plugin_settings_cannot_override_binaries_or_directories(): void
    {
        $this->pluginManager()->settings['weathermap'] = [
            'rrdtool' => '/tmp/evil', 'configs_dir' => '/etc', 'output_dir' => '/etc', 'thumb_size' => '100', 'default_in_ds' => 'X',
        ];
        $this->app->make(Binaries::class)->set('rrdtool', '/usr/bin/rrdtool');

        $settings = WeathermapSettings::resolve();

        $this->assertSame('/usr/bin/rrdtool', $settings['rrdtool']);
        $this->assertSame(storage_path('app/weathermap/configs'), $settings['configs_dir']);
        $this->assertSame(storage_path('app/weathermap/output'), $settings['output_dir']);
        $this->assertSame(100, $settings['thumb_size']);
        $this->assertSame('X', $settings['default_in_ds']);
        $this->assertSame('OUTOCTETS', $settings['default_out_ds']);
    }

    public function test_rrdcached_and_rrd_dir_come_from_librenms_config(): void
    {
        LibrenmsConfig::set('rrdcached', 'unix:/run/rrdcached.sock');
        LibrenmsConfig::set('rrd_dir', '/opt/librenms/rrd/');

        $settings = WeathermapSettings::resolve();

        $this->assertSame('unix:/run/rrdcached.sock', $settings['rrdcached']);
        $this->assertSame('/opt/librenms/rrd', $settings['rrd_dir']);
    }
}
