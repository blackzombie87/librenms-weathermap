<?php

declare(strict_types=1);

namespace App\Facades;

use App\ConfigRepository;
use Illuminate\Support\Facades\Facade;

/**
 * @method static mixed get(string $key, mixed $default = null)
 * @method static bool set(string $key, mixed $value, bool $persist = false)
 * @method static bool has(string $key)
 * @method static mixed getOsSetting(?string $os, string $key, mixed $default = null)
 */
class LibrenmsConfig extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'librenms-config';
    }

    public static function reload(): void
    {
        app()->forgetInstance('librenms-config');
        self::clearResolvedInstances();
    }

    public static function reloadDefaults(): void
    {
        app()->instance('librenms-config', new ConfigRepository());
        self::clearResolvedInstances();
    }
}
