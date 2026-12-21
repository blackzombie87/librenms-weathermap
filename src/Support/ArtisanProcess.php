<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Support;

use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Runs `php artisan <args>` as a child process (used where the engine must run outside the web request,
 * e.g. editor preview and render-now).
 *
 * LibreNMS has no shared helper for this (it only uses `PHP_BINARY` after checking for the cli SAPI,
 * see LibreNMS\Util\EnvHelper), so the same rule is implemented here: under php-fpm / apache `PHP_BINARY`
 * is the fpm or httpd binary and must not be executed.
 */
final class ArtisanProcess
{
    /** Environment variable names (exact) or prefixes (ending in `_`) passed to the child. */
    private const ENV_ALLOW = [
        'PATH', 'HOME', 'USER', 'LOGNAME', 'TMPDIR', 'LANG', 'LC_',
        // artisan loads .env itself, but DB_* / APP_* / LIBRENMS_* may come from the real environment (docker, systemd)
        'DB_', 'APP_', 'LIBRENMS_', 'REDIS_', 'CACHE_', 'SESSION_',
    ];

    /**
     * @param  list<string>  $args  artisan arguments, e.g. ['weathermap:editor-preview', '3']
     */
    public static function run(array $args, int $timeout = 60): Process
    {
        $process = new Process(
            [self::phpBinary(), base_path('artisan'), ...$args, '--no-interaction'],
            base_path(),
            self::minimalEnv(getenv()),
            null,
            $timeout,
        );
        $process->run();

        return $process;
    }

    /**
     * Locate a PHP CLI binary. `$sapi`, `$phpBinary`, `$finder` and `$binDir` are injectable for tests.
     */
    public static function phpBinary(
        string $sapi = PHP_SAPI,
        string $phpBinary = PHP_BINARY,
        ?PhpExecutableFinder $finder = null,
        string $binDir = PHP_BINDIR,
    ): string {
        if ($sapi === 'cli' && $phpBinary !== '') {
            return $phpBinary;
        }

        $found = ($finder ?? new PhpExecutableFinder)->find(false);
        if (is_string($found) && $found !== '') {
            return $found;
        }

        return rtrim($binDir, '/') . '/php';
    }

    /**
     * Environment for the child: allow-listed variables only; everything else is explicitly unset (false),
     * because Symfony Process would otherwise inherit the whole parent environment.
     *
     * @param  array<string, string>  $parent
     * @return array<string, string|false>
     */
    public static function minimalEnv(array $parent): array
    {
        $env = [];
        foreach ($parent as $name => $value) {
            $env[$name] = self::allowed((string) $name) ? $value : false;
        }

        return $env;
    }

    private static function allowed(string $name): bool
    {
        foreach (self::ENV_ALLOW as $allow) {
            if ($name === $allow || (str_ends_with($allow, '_') && str_starts_with($name, $allow))) {
                return true;
            }
        }

        return false;
    }
}
