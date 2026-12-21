<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\Engine;

use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Engine\EngineContext;
use LibrenmsWeathermap\Tests\UnitTestCase;

class LibrenmsDatasourceTest extends UnitTestCase
{
    protected function tearDown(): void
    {
        EngineContext::$librenmsReader = null;
        parent::tearDown();
    }

    /**
     * @param  callable(\WeatherMapDataSource_librenms, \WeatherMap): mixed  $callback
     */
    private function withDatasource(callable $callback): mixed
    {
        return EngineBoot::run(function () use ($callback) {
            $map = new \WeatherMap;
            $map->add_hint('rrd_default_in_ds', 'DIN');
            $map->add_hint('rrd_default_out_ds', 'DOUT');

            return $callback(new \WeatherMapDataSource_librenms, $map);
        }, ['storage_dir' => $this->tempDir()]);
    }

    public function test_recognise(): void
    {
        $this->withDatasource(function (\WeatherMapDataSource_librenms $ds): void {
            $this->assertTrue($ds->Recognise('librenms:port:12'));
            $this->assertTrue($ds->Recognise('librenms:port:12:INOCTETS:OUTOCTETS'));
            $this->assertFalse($ds->Recognise('librenms:port:abc'));
            $this->assertFalse($ds->Recognise('/x/y.rrd'));
        });
    }

    public function test_reads_through_reader_with_hint_defaults_and_explicit_names(): void
    {
        $calls = [];
        EngineContext::$librenmsReader = function (int $id, string $in, string $out) use (&$calls): array {
            $calls[] = [$id, $in, $out];

            return [1.5, 2.5, 99];
        };

        $this->withDatasource(function (\WeatherMapDataSource_librenms $ds, \WeatherMap $map): void {
            $item = null;
            $this->assertSame([1.5, 2.5, 99], $ds->ReadData('librenms:port:12', $map, $item));
            $this->assertSame([1.5, 2.5, 99], $ds->ReadData('librenms:port:13:A:B', $map, $item));
        });

        $this->assertSame([[12, 'DIN', 'DOUT'], [13, 'A', 'B']], $calls);
    }

    public function test_failure_paths_return_null_null_zero(): void
    {
        $this->withDatasource(function (\WeatherMapDataSource_librenms $ds, \WeatherMap $map): void {
            $item = null;

            // no reader injected
            EngineContext::$librenmsReader = null;
            $this->assertSame([null, null, 0], $ds->ReadData('librenms:port:1', $map, $item));

            // unknown / not accessible port
            EngineContext::$librenmsReader = fn () => null;
            $this->assertSame([null, null, 0], $ds->ReadData('librenms:port:1', $map, $item));

            // reader throws
            EngineContext::$librenmsReader = function (): never {
                throw new \RuntimeException('rrd broke');
            };
            $this->assertSame([null, null, 0], $ds->ReadData('librenms:port:1', $map, $item));

            // not parseable
            $this->assertSame([null, null, 0], $ds->ReadData('nonsense', $map, $item));
        });
    }

    public function test_no_filesystem_checks_in_datasource(): void
    {
        $source = (string) file_get_contents(dirname(__DIR__, 3) . '/weathermap-local/lib/datasources/WeatherMapDataSource_librenms.php');
        $code = preg_replace('~/\*.*?\*/~s', '', $source);

        $this->assertDoesNotMatchRegularExpression('/file_exists|is_readable|is_file|portResolver/', (string) $code);
    }
}
