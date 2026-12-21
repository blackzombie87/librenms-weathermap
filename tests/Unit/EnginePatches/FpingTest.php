<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * C6: fping binary comes from $config['wm_fping']; empty disables the datasource cleanly.
 */
final class FpingTest extends EnginePatchesTestCase
{
    private string $marker = '';

    private string $fakeFping = '';

    protected function setUp(): void
    {
        parent::setUp();
        require_once EngineLoader::corePath() . '/lib/datasources/WeatherMapDataSource_fping.php';

        $this->marker = $this->root . '/fping-ran';
        $this->fakeFping = $this->root . '/fping';
        file_put_contents($this->fakeFping, "#!/bin/sh\ntouch '{$this->marker}'\n");
        chmod($this->fakeFping, 0755);
    }

    public function testEmptyOrMissingSettingDisablesInit(): void
    {
        $map = new \WeatherMap;
        $ds = new \WeatherMapDataSource_fping;

        $GLOBALS['config']['wm_fping'] = '';
        $this->assertFalse($ds->Init($map));

        unset($GLOBALS['config']['wm_fping']);
        $this->assertFalse($ds->Init($map));
        $this->assertSame('', $ds->fping_cmd);
        $this->assertSame(0, $GLOBALS['weathermap_warncount']); // no warning noise on every map
    }

    public function testConfiguredPathIsUsed(): void
    {
        $GLOBALS['config']['wm_fping'] = $this->fakeFping;
        $ds = new \WeatherMapDataSource_fping;

        $map = new \WeatherMap;
        $this->assertTrue($ds->Init($map));
        $this->assertSame($this->fakeFping, $ds->fping_cmd);
    }

    public function testMapWithFpingTargetWarnsAndNeverRunsFpingWhenDisabled(): void
    {
        $conf = $this->writeConfig('f.conf', "WIDTH 200\nHEIGHT 100\nNODE n1\n\tPOSITION 50 50\n\tTARGET fping:192.0.2.1\n");
        $map = new \WeatherMap;
        $map->context = 'cli';
        $map->rrdtool = '/nonexistent/rrdtool';
        $this->assertTrue($map->ReadConfig($conf));

        $map->ReadData();

        $this->assertSame(1, $this->loggedMatching('WMWARN07'));
        $this->assertStringContainsString('WeatherMapDataSource_fping', implode("\n", $this->logged));
        $this->assertFileDoesNotExist($this->marker);
    }
}
