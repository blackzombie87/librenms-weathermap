<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Engine;

/**
 * Runtime state shared with the Cacti shim functions (cacti-shim.php) and the librenms datasource plugin.
 */
class EngineContext
{
    /**
     * Values returned by the shimmed read_config_option().
     * Keys the engine actually reads: weathermap_width, weathermap_height,
     * weathermap_nolegend, boost_rrd_update_enable.
     *
     * @var array<string, mixed>
     */
    public static array $options = [];

    /** @var (\Closure(string): void)|null receives engine log lines */
    public static ?\Closure $logger = null;

    /**
     * Reader for `librenms:port:` targets (contract A4):
     * `callable(int $portId, string $dsIn, string $dsOut): ?array{0: ?float, 1: ?float, 2: int}`.
     * Returns [in, out, unix_time] in engine units, or null for an unknown / inaccessible port.
     * Declared untyped because PHP has no `callable` property type.
     *
     * @var (callable(int, string, string): ?array{0: ?float, 1: ?float, 2: int})|null
     */
    public static $librenmsReader = null;
}
