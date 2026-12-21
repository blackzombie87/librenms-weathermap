<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibrenmsWeathermap\WeathermapSettings;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware alias `weathermap.enabled` (S5).
 *
 * Routes are always registered (route cache safety); this answers 404 while the plugin is disabled,
 * using the same check LibreNMS' PluginPageController uses.
 */
final class EnsurePluginEnabled
{
    public function __construct(private readonly PluginManagerInterface $pluginManager)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->pluginManager->pluginEnabled(WeathermapSettings::PLUGIN_NAME)) {
            abort(404);
        }

        return $next($request);
    }
}
