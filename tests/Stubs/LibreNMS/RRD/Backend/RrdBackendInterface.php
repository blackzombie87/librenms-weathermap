<?php

declare(strict_types=1);

namespace LibreNMS\RRD\Backend;

use LibreNMS\Exceptions\RrdException;
use LibreNMS\Exceptions\RrdGraphException;
use LibreNMS\Exceptions\RrdNotFoundException;
use LibreNMS\RRD\RrdDefinition;
use LibreNMS\RRD\RrdPath;

interface RrdBackendInterface
{
    /**
     * @throws RrdException
     */
    public function create(RrdPath $rrd, RrdDefinition $definition): void;

    /**
     * @param  array<int|float|string|null>  $values  values in data source order
     * @param  int|null  $timestamp  unix time of the values, defaults to now
     *
     * @throws RrdNotFoundException if the file does not exist
     * @throws RrdException
     */
    public function update(RrdPath $rrd, array $values, ?int $timestamp = null): void;

    /**
     * @param  array<string, array{min?: int|float|null, max?: int|float|null}>  $limits  data source name => limits
     *
     * @throws RrdNotFoundException if the file does not exist
     * @throws RrdException
     */
    public function tune(RrdPath $rrd, array $limits): void;

    /**
     * Gets the timestamp of the last update to the RRD file
     *
     * @throws RrdException if the store can not be checked
     */
    public function last(RrdPath $rrd): int;

    /**
     * @return RrdPath[]
     *
     * @throws RrdException
     */
    public function list(string $hostname, string $prefix = ''): array;

    /**
     * @param  string[]  $options  rrdtool graph options
     * @param  string|null  $timezone  timezone to draw the graph in, defaults to the server timezone
     * @return string the image
     *
     * @throws RrdGraphException
     */
    public function graph(array $options, ?string $timezone = null): string;

    /**
     * Export the values a graph would draw
     *
     * @param  string[]  $options  rrdtool xport options, each XPORT needs a unique legend
     * @return array<string, array<int, float|null>> the values by legend and unix time, null where there is no data
     *
     * @throws RrdException
     */
    public function xport(array $options): array;

    /**
     * Whether rrdcached is on another host, so the files may not be local.
     */
    public function remote(): bool;
}
