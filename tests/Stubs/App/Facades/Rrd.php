<?php

declare(strict_types=1);

namespace App\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \LibreNMS\RRD\RrdPath name(string $hostname, array|string $filename)
 * @method static string portName(int $port_id, ?string $suffix = null)
 */
class Rrd extends Facade
{
    protected static function getFacadeAccessor()
    {
        return \LibreNMS\Data\Store\Rrd::class;
    }
}
