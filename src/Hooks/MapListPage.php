<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Hooks;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibrenmsWeathermap\Models\WeathermapMap;

/**
 * Plugin page at `/plugin/weathermap`, served by LibreNMS' `plugin.page` route (PluginPageController).
 *
 * Contract (verified against LibreNMS 26.12 PluginPageController + resources/views/plugins/settings.blade.php):
 * the returned array is merged over the defaults, `title` becomes the page title and the wrapper does
 * `@include($content_view, $settings)`, so the data for the content view must live under the `settings` key.
 *
 * Authorization: viewer = `global-read` (see routes/web.php for the whole model).
 */
final class MapListPage implements SinglePageHook
{
    public function authorize(Authenticatable $user): bool
    {
        return Gate::forUser($user)->allows('global-read');
    }

    /**
     * @param  array<string, mixed>  $settings  plugin settings stored by LibreNMS (not used here)
     * @return array{content_view: string, title: string, settings: array{maps: \Illuminate\Database\Eloquent\Collection<int, WeathermapMap>}}
     */
    public function handle(string $pluginName, array $settings = []): array
    {
        return [
            'content_view' => "$pluginName::index",
            'title' => 'Weathermap',
            'settings' => [
                'maps' => WeathermapMap::query()->where('active', true)->orderBy('sortorder')->orderBy('id')->get(),
            ],
        ];
    }
}
