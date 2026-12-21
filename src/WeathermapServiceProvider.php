<?php

declare(strict_types=1);

namespace LibrenmsWeathermap;

use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Http\Kernel as FoundationKernel;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibrenmsWeathermap\Console\EditorPreviewCommand;
use LibrenmsWeathermap\Console\GenerateCommand;
use LibrenmsWeathermap\Hooks\MapListPage;
use LibrenmsWeathermap\Hooks\MenuEntry;
use LibrenmsWeathermap\Hooks\SettingsPage;
use LibrenmsWeathermap\Http\Middleware\EnsurePluginEnabled;

class WeathermapServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/weathermap.php', 'weathermap');
    }

    public function boot(PluginManagerInterface $pluginManager, Router $router): void
    {
        $pluginName = WeathermapSettings::PLUGIN_NAME;

        // Everything except the schedule is registered regardless of plugin state: migrations must run for a
        // disabled plugin, and routes must exist for `route:cache` (the middleware 404s while disabled).
        $pluginManager->publishHook($pluginName, MenuEntryHook::class, MenuEntry::class);
        $pluginManager->publishHook($pluginName, SinglePageHook::class, MapListPage::class);
        $pluginManager->publishHook($pluginName, SettingsHook::class, SettingsPage::class);

        $router->aliasMiddleware('weathermap.enabled', EnsurePluginEnabled::class);
        // run before route model binding, so a disabled plugin answers 404 without touching its tables
        // (the kernel re-syncs its priority list to the router on every request, so it must be set there)
        $kernel = $this->app->make(HttpKernel::class);
        if ($kernel instanceof FoundationKernel) {
            $kernel->prependToMiddlewarePriority(EnsurePluginEnabled::class);
        }

        $this->loadViewsFrom(__DIR__ . '/../resources/views', $pluginName);
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
        $this->loadRoutesFrom(__DIR__ . '/../routes/web.php');
        if (file_exists($editorRoutes = __DIR__ . '/../routes/editor.php')) {
            $this->loadRoutesFrom($editorRoutes);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([GenerateCommand::class, EditorPreviewCommand::class]);

            if ($pluginManager->pluginEnabled($pluginName)) {
                $this->callAfterResolving(Schedule::class, function (Schedule $schedule): void {
                    $minutes = max(1, min(59, (int) config('weathermap.schedule_interval', 5)));

                    $schedule->command('weathermap:generate')
                        ->cron("*/$minutes * * * *")
                        ->onOneServer()
                        // lock expiry in minutes: a killed run must not block rendering for the default 24 hours
                        ->withoutOverlapping(max(10, 2 * $minutes));
                });
            }
        }
    }
}
