<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Engine;

use App\Facades\LibrenmsConfig;
use App\Models\Device;
use App\Models\Port;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LibreNMS\RRD\Backend\FakeRrdBackend;
use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Engine\LibrenmsRrdReader;
use LibrenmsWeathermap\Tests\Helpers\RrdtoolXportBackend;
use LibrenmsWeathermap\Tests\TestCase;

class LibrenmsRrdReaderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('devices', function (Blueprint $t): void {
            $t->increaseDigits ?? null;
            $t->increments('device_id');
            $t->string('hostname');
            $t->string('display')->nullable();
        });
        Schema::create('ports', function (Blueprint $t): void {
            $t->increments('port_id');
            $t->unsignedInteger('device_id');
            $t->string('ifName')->nullable();
        });

        // the test stub Port has no relations; the real model has device()
        Port::resolveRelationUsing('device', fn (Port $port) => $port->belongsTo(Device::class, 'device_id', 'device_id'));

        Device::create(['device_id' => 1, 'hostname' => 'core1.example.net']);
        Port::create(['port_id' => 5, 'device_id' => 1, 'ifName' => 'eth0']);
        Port::create(['port_id' => 6, 'device_id' => 99, 'ifName' => 'orphan']);

        Device::$accessibleIds = null;
        Port::$accessibleIds = null;
    }

    protected function tearDown(): void
    {
        Device::$accessibleIds = null;
        Port::$accessibleIds = null;
        parent::tearDown();
    }

    private function backend(): FakeRrdBackend
    {
        return $this->app->make(FakeRrdBackend::class);
    }

    public function test_xport_options_use_relative_path_and_return_engine_units(): void
    {
        $backend = $this->backend();
        $backend->xportResult = [
            'in' => [1000 => 10.0, 1300 => 20.0, 1600 => null],
            'out' => [1000 => 1.0, 1300 => 2.0, 1600 => NAN],
        ];

        $reader = new LibrenmsRrdReader($backend, null, fn () => 2000);
        $result = $reader(5, 'INOCTETS', 'OUTOCTETS');

        $this->assertSame([160.0, 16.0, 1300], $result, 'newest row with data, bytes -> bits (x8)');
        $this->assertSame([[
            '--start', '1200', '--end', '2000',
            'DEF:in=core1.example.net/port-id5.rrd:INOCTETS:AVERAGE', 'XPORT:in:in',
            'DEF:out=core1.example.net/port-id5.rrd:OUTOCTETS:AVERAGE', 'XPORT:out:out',
        ]], $backend->xportCalls, 'relative path (RrdPath::relativePath), never fullPath()');
    }

    public function test_one_valid_value_is_enough_other_counts_as_zero(): void
    {
        $backend = $this->backend();
        $backend->xportResult = ['in' => [1000 => 5.0, 1300 => null], 'out' => [1000 => null, 1300 => null]];

        $this->assertSame([40.0, 0.0, 1000], (new LibrenmsRrdReader($backend))(5, 'INOCTETS', 'OUTOCTETS'));
    }

    public function test_no_data_returns_nulls_and_unknown_port_returns_null(): void
    {
        $backend = $this->backend();
        $backend->xportResult = ['in' => [1000 => null], 'out' => [1000 => null]];
        $reader = new LibrenmsRrdReader($backend);

        $this->assertSame([null, null, 0], $reader(5, 'INOCTETS', 'OUTOCTETS'));
        $this->assertNull($reader(404, 'INOCTETS', 'OUTOCTETS'));
        $this->assertNull($reader(6, 'INOCTETS', 'OUTOCTETS'), 'port without device');
    }

    public function test_user_without_access_gets_null_and_cli_context_reads_everything(): void
    {
        $backend = $this->backend();
        $backend->xportResult = ['in' => [1000 => 1.0], 'out' => [1000 => 1.0]];
        Port::$accessibleIds = [];
        $user = $this->actingAsUser(['global-read']);

        $this->assertNull((new LibrenmsRrdReader($backend, $user))(5, 'INOCTETS', 'OUTOCTETS'));
        $this->assertSame([], $backend->xportCalls, 'no RRD access without port access');
        $this->assertNotNull((new LibrenmsRrdReader($backend, null))(5, 'INOCTETS', 'OUTOCTETS'), 'CLI: no user, all ports');

        Port::$accessibleIds = [5];
        $this->assertNotNull((new LibrenmsRrdReader($backend, $user))(5, 'INOCTETS', 'OUTOCTETS'));
    }

    public function test_value_parity_with_engine_rrd_datasource_on_fixture_rrd(): void
    {
        $rrdtool = RrdtoolXportBackend::findRrdtool();
        if ($rrdtool === null) {
            $this->markTestSkipped('rrdtool not found');
        }

        $rrdDir = $this->tempDir();
        mkdir("$rrdDir/core1.example.net");
        LibrenmsConfig::set('rrd_dir', $rrdDir);
        $file = "$rrdDir/core1.example.net/port-id5.rrd";

        $now = intdiv(time(), 300) * 300 + 10;
        $start = $now - 2400;
        $this->sh(escapeshellarg($rrdtool) . ' create ' . escapeshellarg($file) . " --start $start --step 300"
            . ' DS:INOCTETS:COUNTER:600:0:U DS:OUTOCTETS:COUNTER:600:0:U DS:OTHER:GAUGE:600:0:U RRA:AVERAGE:0.5:1:100');
        $in = 1_000_000;
        $out = 5_000_000;
        for ($t = $start + 300; $t <= $now; $t += 300) {
            $in += 4_375_000 + ($t % 7) * 1000;
            $out += 1_458_333;
            $this->sh(escapeshellarg($rrdtool) . ' update ' . escapeshellarg($file) . " $t:$in:$out:" . ($t % 1000));
        }

        $reader = new LibrenmsRrdReader(new RrdtoolXportBackend($rrdtool, $rrdDir));

        foreach ([['INOCTETS', 'OUTOCTETS'], ['OTHER', 'INOCTETS']] as [$dsIn, $dsOut]) {
            $viaReader = $reader(5, $dsIn, $dsOut);
            $viaEngine = EngineBoot::run(function () use ($rrdtool, $file, $dsIn, $dsOut): array {
                $map = new \WeatherMap;
                $map->rrdtool = $rrdtool;
                $item = new \WeatherMapLink;
                $item->name = 'fixture';

                return (new \WeatherMapDataSource_rrd)->ReadData("$file:$dsIn:$dsOut", $map, $item);
            }, ['storage_dir' => $this->tempDir(), 'rrd_dir' => $rrdDir]);

            $this->assertNotNull($viaReader);
            $this->assertEqualsWithDelta((float) $viaEngine[0], $viaReader[0], 1e-6, "in ($dsIn)");
            $this->assertEqualsWithDelta((float) $viaEngine[1], $viaReader[1], 1e-6, "out ($dsOut)");
            $this->assertGreaterThan(0.0, $viaReader[0]);
            $this->assertEqualsWithDelta($viaEngine[2], $viaReader[2], 300, 'timestamps agree within one step');
        }
    }

    private function sh(string $command): void
    {
        exec($command . ' 2>&1', $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
    }

    public function test_invalid_ds_names_are_never_put_into_a_def_and_are_reported_once(): void
    {
        $backend = $this->backend();
        $log = [];
        \LibrenmsWeathermap\Engine\EngineContext::$logger = function (string $m) use (&$log): void {
            $log[] = $m;
        };
        $reader = new LibrenmsRrdReader($backend, null, fn () => 2000);

        try {
            foreach ([['INOCTETS:step=1', 'OUTOCTETS'], ['INOCTETS', 'a b'], ['a b', 'a b'], ['', 'OUTOCTETS'], [str_repeat('x', 20), '-']] as [$in, $out]) {
                $this->assertSame([null, null, 0], $reader(5, $in, $out), "$in / $out");
            }
            $reader(5, 'INOCTETS:step=1', 'OUTOCTETS'); // same bad name again: no second message
        } finally {
            \LibrenmsWeathermap\Engine\EngineContext::$logger = null;
        }

        $this->assertSame([], $backend->xportCalls);
        $this->assertCount(4, $log, 'each distinct invalid name is reported once');
        $this->assertStringContainsString('not valid', $log[0]);
    }

    public function test_valid_ds_names_and_the_dash_marker_are_accepted(): void
    {
        $backend = $this->backend();
        $backend->xportResult = ['in' => [1000 => 1.0], 'out' => []];
        $reader = new LibrenmsRrdReader($backend, null, fn () => 2000);

        foreach ([['INOCTETS', '-'], ['ds_1', 'OUT_2'], [str_repeat('x', 19), '-']] as [$in, $out]) {
            $reader(5, $in, $out);
        }

        $this->assertCount(3, $backend->xportCalls);
    }
}
