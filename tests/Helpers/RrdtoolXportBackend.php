<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Helpers;

use LibreNMS\RRD\Backend\FakeRrdBackend;

/**
 * Test-only backend whose xport() runs the real rrdtool binary in rrd_dir, parsing the JSON the way
 * LibreNMS\RRD\Backend\Rrdtool::xport() does (checked against .ref/librenms, 26.12).
 */
class RrdtoolXportBackend extends FakeRrdBackend
{
    public function __construct(private readonly string $rrdtool, private readonly string $rrdDir)
    {
    }

    public static function findRrdtool(): ?string
    {
        $path = trim((string) shell_exec('command -v rrdtool 2>/dev/null'));

        return $path === '' ? null : $path;
    }

    public function xport(array $options): array
    {
        $this->xportCalls[] = $options;

        $command = escapeshellarg($this->rrdtool) . ' xport --json';
        foreach ($options as $option) {
            $command .= ' ' . escapeshellarg($option);
        }

        $output = (string) shell_exec('cd ' . escapeshellarg($this->rrdDir) . ' && ' . $command . ' 2>&1');
        $export = json_decode($output, true);
        $meta = $export['meta'] ?? null;

        if (! is_int($meta['start'] ?? null) || ! is_int($meta['step'] ?? null)) {
            throw new \RuntimeException('Unexpected rrdtool xport output: ' . $output);
        }

        $legends = $meta['legend'] ?? [];
        $columns = array_fill_keys($legends, []);
        foreach ($export['data'] ?? [] as $row => $values) {
            $time = $meta['start'] + $row * $meta['step'];
            foreach ($legends as $index => $legend) {
                $value = $values[$index] ?? null;
                $columns[$legend][$time] = is_float($value) ? $value : (is_int($value) ? (float) $value : null);
            }
        }

        return $columns;
    }
}
