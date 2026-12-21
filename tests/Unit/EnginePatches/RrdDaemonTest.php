<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * B2: rrd_options with --daemon makes the RRD datasource skip its local file_exists() check.
 * rrdtool is replaced by a fake executable that records its arguments and prints a canned `fetch` result.
 */
final class RrdDaemonTest extends EnginePatchesTestCase
{
    private string $fakeRrdtool = '';

    private string $argLog = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->argLog = $this->root . '/rrdtool-args.log';
        $this->fakeRrdtool = $this->root . '/rrdtool';
        file_put_contents($this->fakeRrdtool, <<<SH
#!/bin/sh
echo "\$@" >> '{$this->argLog}'
echo "          traffic_in traffic_out"
echo ""
echo "1700000000: 1.0000000000e+02 2.0000000000e+02"
SH);
        chmod($this->fakeRrdtool, 0755);

        require_once EngineLoader::corePath() . '/lib/datasources/WeatherMapDataSource_rrd.php';
    }

    /**
     * @return array{0: ?float, 1: ?float, 2: int}
     */
    private function read(string $target, ?string $rrdOptions): array
    {
        $map = new \WeatherMap;
        $map->rrdtool = $this->fakeRrdtool;
        if ($rrdOptions !== null) {
            $map->add_hint('rrd_options', $rrdOptions);
        }
        $item = $map->nodes['DEFAULT'];
        $ds = new \WeatherMapDataSource_rrd;

        return $ds->ReadData($target, $map, $item);
    }

    public function testDaemonOptionSkipsLocalFileExists(): void
    {
        $missing = $this->root . '/does/not/exist.rrd'; // never created: only rrdcached would have it
        $this->assertFileDoesNotExist($missing);

        [$in, $out] = $this->read($missing, '--daemon unix:/var/run/rrdcached.sock');

        $this->assertSame(800.0, $in); // 100 bytes/s * 8
        $this->assertSame(1600.0, $out);
        $this->assertStringContainsString('--daemon', (string) file_get_contents($this->argLog));
        $this->assertSame(0, $this->loggedMatching('WMRRD06'));
    }

    public function testSingleTokenDaemonFormIsAccepted(): void
    {
        [$in, $out] = $this->read($this->root . '/nope.rrd', '--daemon=unix:/var/run/rrdcached.sock');

        $this->assertSame(800.0, $in);
        $this->assertSame(1600.0, $out);
        $this->assertStringContainsString('--daemon=unix:/var/run/rrdcached.sock', (string) file_get_contents($this->argLog));
    }

    public function testWithoutDaemonAMissingFileIsStillRefused(): void
    {
        [$in, $out] = $this->read($this->root . '/nope.rrd', null);

        $this->assertNull($in);
        $this->assertNull($out);
        $this->assertFileDoesNotExist($this->argLog); // rrdtool never ran
        $this->assertSame(1, $this->loggedMatching('WMRRD06'));
    }

    public function testOtherOptionsDoNotCountAsDaemon(): void
    {
        $this->assertFalse(\WeatherMapDataSource_rrd::wmrrd_uses_daemon('--noflush'));
        $this->assertFalse(\WeatherMapDataSource_rrd::wmrrd_uses_daemon('--daemon'));
        $this->assertFalse(\WeatherMapDataSource_rrd::wmrrd_uses_daemon("--daemon='unix:/x'")); // quotes: options are dropped
        $this->assertFalse(\WeatherMapDataSource_rrd::wmrrd_uses_daemon(null));
        $this->assertTrue(\WeatherMapDataSource_rrd::wmrrd_uses_daemon('--noflush --daemon 192.0.2.1:42217'));
        $this->assertTrue(\WeatherMapDataSource_rrd::wmrrd_uses_daemon('--daemon=192.0.2.1'));
    }

    public function testExistingFileStillWorksWithoutDaemon(): void
    {
        $rrd = $this->root . '/real.rrd';
        touch($rrd);

        [$in] = $this->read($rrd, null);

        $this->assertSame(800.0, $in);
    }
}
