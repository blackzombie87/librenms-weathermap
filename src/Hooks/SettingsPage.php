<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Hooks;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibrenmsWeathermap\WeathermapSettings;

/**
 * Plugin settings page. Authorization: `plugin.admin` (see routes/web.php for the whole model).
 */
final class SettingsPage implements SettingsHook
{
    /**
     * Same ability as LibreNMS' own settings route (`plugin/settings/{plugin}` runs under `can:plugin.admin`),
     * so the hook and the route can never disagree. Admins pass via LibreNMS' Gate::before.
     */
    public function authorize(Authenticatable $user): bool
    {
        return Gate::forUser($user)->allows('plugin.admin');
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    public function handle(string $pluginName, array $settings): array
    {
        // The LibreNMS wrapper view does @include($content_view, $settings): only the `settings` key reaches the
        // view, so everything it needs is nested here and spread into view variables.
        $editable = ['default_in_ds', 'default_out_ds', 'thumb_size'];

        return [
            'content_view' => "$pluginName::settings",
            'settings' => [
                'values' => array_intersect_key($settings, array_flip($editable)),
                // stored keys the form cannot edit: re-posted as hidden inputs because core update replaces the JSON
                'extra' => array_diff_key($settings, array_flip($editable)),
                'effective' => WeathermapSettings::resolve(),
            ],
        ];
    }
}
