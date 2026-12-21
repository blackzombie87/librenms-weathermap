<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Engine;

use App\Facades\Rrd;
use App\Models\Port;
use App\Models\User;
use LibreNMS\RRD\Backend\RrdBackendInterface;

/**
 * Reads the current in/out rate of a LibreNMS port for `librenms:port:` map targets (contract A4).
 *
 * Instances are callable and fit EngineContext::$librenmsReader.
 *
 * Path and options: the port RRD is addressed with RrdPath::relativePath() (what `(string) $rrdPath` yields),
 * as LibreNMS' own graph code does. Both backends resolve relative names themselves: the rrdtool process and
 * php-rrd run in rrd_dir, a remote rrdcached resolves against its base directory. No fullPath(), no
 * file_exists(), so this works with remote rrdcached.
 *
 * Units and selection mirror the engine rrd datasource (WeatherMapDataSource_rrd::ReadData) for a plain
 * `file.rrd:in:out` target: AVERAGE over the last 800 s, the newest row where at least one of the two data
 * sources is a number, the other one counted as 0, both multiplied by 8 (counters in bytes -> bits).
 * The multiplication happens here, the engine does not rescale librenms: results.
 *
 * Access (CLI): when no user is given, which is the case in `weathermap:generate`, every port is readable.
 * With a user, only ports that user may see (Port::hasAccess) are read; others yield null.
 */
class LibrenmsRrdReader
{
    /** window read from the RRD, same default as the engine's rrd_period */
    public const WINDOW_SECONDS = 800;

    /** bytes -> bits, the engine rrd datasource default multiplier */
    public const MULTIPLIER = 8.0;

    /**
     * @param  User|null  $user  null = no access filtering (CLI / system context)
     * @param  (callable(): int)|null  $clock  unix time source, for tests
     */
    /** RRD data source names: 1-19 characters of [A-Za-z0-9_] (rrdtool rule); `-` is the engine's "no data source" marker */
    private const DS_NAME_REGEX = '/^[A-Za-z0-9_]{1,19}$/D';

    /** @var array<string, true> invalid DS names already reported in this process */
    private static array $reportedInvalid = [];

    public function __construct(
        private readonly RrdBackendInterface $backend,
        private readonly ?User $user = null,
        private readonly mixed $clock = null,
    ) {
    }

    /**
     * @return array{0: ?float, 1: ?float, 2: int}|null [in, out, unix time]; null when the port does not exist or is
     *                                                  not accessible. In/out are null when the RRD holds no number.
     *
     * @throws \LibreNMS\Exceptions\RrdException when the backend cannot read the file (missing DS, missing file)
     */
    public function __invoke(int $portId, string $dsIn, string $dsOut): ?array
    {
        $query = Port::with('device');
        if ($this->user !== null) {
            $query->hasAccess($this->user);
        }

        // the names come from map hints / targets and go into a DEF: argument; never pass anything but a plain DS name
        foreach ([$dsIn, $dsOut] as $ds) {
            if ($ds !== '-' && preg_match(self::DS_NAME_REGEX, $ds) !== 1) {
                $this->reportInvalidDs($portId, $ds);

                return [null, null, 0];
            }
        }

        $port = $query->find($portId);
        if ($port === null || $port->device === null) {
            return null;
        }

        $path = Rrd::name($port->device->hostname, Rrd::portName($portId));
        // a colon in a DEF file name has to be escaped for rrdtool
        $file = str_replace(':', '\:', $path->relativePath());

        $now = $this->clock !== null ? (int) ($this->clock)() : time();
        $options = ['--start', (string) ($now - self::WINDOW_SECONDS), '--end', (string) $now];

        $legends = [];
        foreach (['in' => $dsIn, 'out' => $dsOut] as $legend => $ds) {
            if ($ds === '-') {
                continue; // the engine's "no data source" marker
            }
            $options[] = "DEF:$legend=$file:$ds:AVERAGE";
            $options[] = "XPORT:$legend:$legend";
            $legends[] = $legend;
        }

        if ($legends === []) {
            return [null, null, 0];
        }

        $export = $this->backend->xport($options);

        $times = [];
        foreach ($legends as $legend) {
            $times = array_merge($times, array_keys($export[$legend] ?? []));
        }
        rsort($times, SORT_NUMERIC);

        foreach (array_unique($times) as $time) {
            $in = $export['in'][$time] ?? null;
            $out = $export['out'][$time] ?? null;
            $in = is_float($in) && is_finite($in) ? $in : null;
            $out = is_float($out) && is_finite($out) ? $out : null;

            if ($in === null && $out === null) {
                continue;
            }

            // like the engine: one valid value is enough, the other counts as 0
            return [($in ?? 0.0) * self::MULTIPLIER, ($out ?? 0.0) * self::MULTIPLIER, (int) $time];
        }

        return [null, null, 0];
    }

    private function reportInvalidDs(int $portId, string $ds): void
    {
        if (isset(self::$reportedInvalid[$ds])) {
            return;
        }
        self::$reportedInvalid[$ds] = true;

        $message = sprintf(
            'librenms:port:%d: data source name "%s" is not valid (1-19 letters, digits or underscore), no data read.',
            $portId,
            mb_strimwidth(preg_replace('/[^\x20-\x7e]/', '?', $ds) ?? '', 0, 40, '...')
        );
        (EngineContext::$logger ?? static fn (string $m) => error_log('weathermap: ' . $m))($message);
    }
}
