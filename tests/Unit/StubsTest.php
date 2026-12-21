<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit;

use LibreNMS\Data\Store\Rrd;
use LibreNMS\RRD\RrdPath;
use LibrenmsWeathermap\Tests\UnitTestCase;

final class StubsTest extends UnitTestCase
{
    public function testRrdNameReturnsRrdPath(): void
    {
        $path = (new Rrd())->name('core1.example', (new Rrd())->portName(42, 'adsl'));

        $this->assertInstanceOf(RrdPath::class, $path);
        $this->assertSame('core1.example/port-id42-adsl.rrd', $path->relativePath());
    }

    public function testPortNameWithoutSuffix(): void
    {
        $this->assertSame('port-id7', (new Rrd())->portName(7));
    }
}
