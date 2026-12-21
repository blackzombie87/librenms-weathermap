<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Tests\TestCase;
use LibrenmsWeathermap\WeathermapSettings;

/**
 * Lead integration fixes after Wave 2 (WP-08 follow-ups): settings save route, invalid config names in
 * weathermap:generate, thumb_size clamp in WeathermapSettings::resolve().
 */
final class LeadGlueTest extends TestCase
{
    use RefreshDatabase;

    private string $configs;

    protected function setUp(): void
    {
        parent::setUp();

        $storage = $this->tempDir();
        $this->app->useStoragePath($storage);
        $this->configs = $storage . '/app/weathermap/configs';
        mkdir($this->configs, 0775, true);
        mkdir($storage . '/app/weathermap/output', 0775, true);
    }

    public function test_settings_save_route_is_registered_and_gated_by_plugin_admin(): void
    {
        $route = Route::getRoutes()->getByName('weathermap.manage.settings');
        $this->assertNotNull($route);
        $this->assertSame(['POST'], $route->methods());
        $this->assertContains('can:plugin.admin', $route->gatherMiddleware());
        $this->assertContains('weathermap.enabled', $route->gatherMiddleware());

        $this->actingAsUser(['global-read', 'admin']);
        $this->post(route('weathermap.manage.settings'), [
            'settings' => ['default_in_ds' => 'IN', 'default_out_ds' => 'OUT', 'thumb_size' => '300'],
        ])->assertForbidden();
    }

    public function test_generate_skips_invalid_config_names(): void
    {
        file_put_contents($this->configs . '/a b.conf', "WIDTH 100\n");
        WeathermapMap::create(['configfile' => '../../.env']);

        $this->artisan('weathermap:generate')
            ->expectsOutputToContain('invalid config file name')
            ->assertFailed();

        $this->assertFalse(WeathermapMap::where('configfile', 'a b.conf')->exists());
        $this->assertSame('Invalid config file name', WeathermapMap::where('configfile', '../../.env')->value('last_error'));
    }

    public function test_thumb_size_is_clamped_on_resolve(): void
    {
        $this->pluginManager()->settings['weathermap'] = ['thumb_size' => 5000];
        $this->assertSame(1000, WeathermapSettings::resolve()['thumb_size']);

        $this->pluginManager()->settings['weathermap'] = ['thumb_size' => 1];
        $this->assertSame(50, WeathermapSettings::resolve()['thumb_size']);
    }
}
