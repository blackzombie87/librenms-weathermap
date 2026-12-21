<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Console;

use App\Models\User;
use Illuminate\Console\Command;
use LibreNMS\RRD\Backend\RrdBackendInterface;
use LibrenmsWeathermap\Engine\EngineContext;
use LibrenmsWeathermap\Engine\LibrenmsRrdReader;
use LibrenmsWeathermap\Engine\MapRenderer;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\WeathermapSettings;
use Throwable;

class GenerateCommand extends Command
{
    protected $signature = 'weathermap:generate
        {--map= : Render only this map (id or config filename)}
        {--force : Render maps even if marked inactive}
        {--as-user= : Read port data as this LibreNMS user id (only ports that user may see). Default: no access filtering}';

    protected $description = 'Discover weathermap configs and render all active maps';

    public function handle(): int
    {
        $settings = WeathermapSettings::resolve();

        foreach (['configs_dir', 'output_dir'] as $dir) {
            if (! is_dir($settings[$dir]) && ! mkdir($settings[$dir], 0775, true) && ! is_dir($settings[$dir])) {
                $this->error("Cannot create directory: {$settings[$dir]}");

                return self::FAILURE;
            }
        }

        $this->discoverConfigs($settings['configs_dir']);

        $user = null;
        if ($this->option('as-user') !== null) {
            $user = User::find((int) $this->option('as-user'));
            if ($user === null) {
                $this->error('Unknown user id: ' . $this->option('as-user'));

                return self::FAILURE;
            }
        }

        $renderer = MapRenderer::fromSettings($settings);

        $previousLogger = EngineContext::$logger;
        $previousReader = EngineContext::$librenmsReader;
        EngineContext::$logger = fn (string $message) => $this->warn(trim($message));
        // CLI has no logged-in user: without --as-user every port is readable (see LibrenmsRrdReader)
        EngineContext::$librenmsReader = new LibrenmsRrdReader(app(RrdBackendInterface::class), $user);

        try {
            return $this->renderMaps($renderer, $settings);
        } finally {
            EngineContext::$logger = $previousLogger;
            EngineContext::$librenmsReader = $previousReader;
        }
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    private function renderMaps(MapRenderer $renderer, array $settings): int
    {
        $maps = WeathermapMap::query()
            ->when(! $this->option('force'), fn ($q) => $q->where('active', true))
            ->when($this->option('map'), function ($q, $only) {
                $q->where(is_numeric($only) ? 'id' : 'configfile', $only);
            })
            ->orderBy('sortorder')
            ->get();

        if ($maps->isEmpty()) {
            $this->info("No maps to render. Drop .conf files into {$settings['configs_dir']}");

            return self::SUCCESS;
        }

        $failures = 0;

        foreach ($maps as $map) {
            if (! $map->hasValidConfigName()) {
                $this->warn("{$map->configfile}: invalid config file name, skipped");
                $this->recordError($map, 'Invalid config file name');
                $failures++;

                continue;
            }
            if (! is_file($map->configPath())) {
                $this->warn("{$map->configfile}: config file missing, skipped");
                $this->recordError($map, 'Config file missing: ' . $map->configPath());
                $failures++;

                continue;
            }

            $start = microtime(true);

            try {
                $result = $renderer->render($map->configPath(), $map->outputBasePath());

                $map->forceFill([
                    'titlecache' => $result['title'],
                    'warncount' => $result['warncount'],
                    'render_duration' => round(microtime(true) - $start, 3),
                    'last_rendered_at' => now(),
                    'last_error' => null,
                ])->save();

                $this->info(sprintf(
                    '%s: rendered "%s" in %.2fs%s',
                    $map->configfile,
                    $result['title'],
                    $map->render_duration,
                    $result['warncount'] ? " ({$result['warncount']} warnings)" : ''
                ));
            } catch (Throwable $e) {
                $failures++;
                $this->recordError($map, $e->getMessage());
                $this->error("{$map->configfile}: {$e->getMessage()}");
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** `last_error` is a string(255) column; mb_strimwidth counts the ellipsis inside the width */
    private function recordError(WeathermapMap $map, string $message): void
    {
        $map->forceFill(['last_error' => mb_strimwidth($message, 0, 255, '…')])->save();
    }

    private function discoverConfigs(string $configsDir): void
    {
        $files = glob(rtrim($configsDir, '/') . '/*.conf') ?: [];
        $included = null; // computed lazily, only when there is a new config

        foreach ($files as $file) {
            $name = WeathermapMap::sanitizeConfigName(basename($file));
            if ($name === null) {
                $this->warn(basename($file) . ': invalid config file name, skipped');

                continue;
            }
            if (WeathermapMap::where('configfile', $name)->exists()) {
                continue; // maps already registered are never touched
            }

            $included ??= self::includedConfigs($configsDir, $files);
            if (isset($included[$name])) {
                $this->info("$name: used by INCLUDE in {$included[$name]}, not registered as a map");

                continue;
            }

            WeathermapMap::create(['configfile' => $name]);
        }
    }

    /**
     * Config file names in the configs dir that another config there INCLUDEs, mapped to the first including file.
     * Matches like the engine's resolve_include_path (patch 0007): the path is compared by file name, a leading
     * `configs/` is accepted, and an absolute path only counts when it points into the configs dir.
     *
     * @param  list<string>  $files  absolute paths of all `*.conf` files in the configs dir
     * @return array<string, string>
     */
    public static function includedConfigs(string $configsDir, array $files): array
    {
        $dir = rtrim($configsDir, '/');
        $included = [];

        foreach ($files as $file) {
            $content = @file_get_contents($file);
            if ($content === false || preg_match_all('/^\s*INCLUDE\s+(.*)$/mi', $content, $matches) === 0) {
                continue;
            }

            foreach ($matches[1] as $path) {
                $path = trim($path);
                if (str_starts_with($path, '/') && rtrim(dirname($path), '/') !== $dir) {
                    continue;
                }
                $target = basename($path);
                if ($target !== basename($file)) {
                    $included[$target] ??= basename($file);
                }
            }
        }

        return $included;
    }
}
