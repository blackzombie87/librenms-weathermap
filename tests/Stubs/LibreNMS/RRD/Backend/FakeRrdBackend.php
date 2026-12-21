<?php

declare(strict_types=1);

namespace LibreNMS\RRD\Backend;

use LibreNMS\RRD\RrdDefinition;
use LibreNMS\RRD\RrdPath;

/**
 * Test-only (not a LibreNMS class): configurable backend. Set $xportResult to what xport() should return
 * and inspect $xportCalls for the options it received.
 */
class FakeRrdBackend implements RrdBackendInterface
{
    /** @var array<string, array<int, float|null>> */
    public array $xportResult = [];

    /** @var list<string[]> */
    public array $xportCalls = [];

    public bool $remote = false;

    public function create(RrdPath $rrd, RrdDefinition $definition): void
    {
    }

    public function update(RrdPath $rrd, array $values, ?int $timestamp = null): void
    {
    }

    public function tune(RrdPath $rrd, array $limits): void
    {
    }

    public function last(RrdPath $rrd): int
    {
        return 0;
    }

    public function list(string $hostname, string $prefix = ''): array
    {
        return [];
    }

    public function graph(array $options, ?string $timezone = null): string
    {
        return '';
    }

    public function xport(array $options): array
    {
        $this->xportCalls[] = $options;

        return $this->xportResult;
    }

    public function remote(): bool
    {
        return $this->remote;
    }
}
