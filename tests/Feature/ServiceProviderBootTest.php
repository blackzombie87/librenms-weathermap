<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use App\Facades\LibrenmsConfig;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibrenmsWeathermap\Tests\TestCase;
use LibrenmsWeathermap\WeathermapServiceProvider;

final class ServiceProviderBootTest extends TestCase
{
    public function testProviderIsLoadedAndPublishesHooks(): void
    {
        $this->assertArrayHasKey(WeathermapServiceProvider::class, $this->app->getLoadedProviders());
        $this->assertTrue($this->pluginManager()->hasHooks(MenuEntryHook::class, [], 'weathermap'));
    }

    public function testConfigIsMerged(): void
    {
        $this->assertIsArray(config('weathermap'));
    }

    public function testLibrenmsStubRoutesExist(): void
    {
        $this->assertSame('/plugin/weathermap', route('plugin.page', ['plugin' => 'weathermap'], false));
        $this->assertSame('/device/3/port/9', route('device.port', ['device' => 3, 'port' => 9], false));
        $this->assertSame('/device/3', route('device.overview', ['device' => 3], false));
        $this->assertStringStartsWith('/graph', route('graph', ['type' => 'port_bits', 'id' => 9], false));
    }

    public function testLibrenmsConfigFacadeIsFake(): void
    {
        $this->assertStringEndsWith('wm-rrd', (string) LibrenmsConfig::get('rrd_dir'));
    }

    public function testGatesFollowUserAbilities(): void
    {
        $user = $this->actingAsUser(['global-read']);

        $this->assertTrue($user->can('global-read'));
        $this->assertFalse($user->can('admin'));
    }

    public function testRoutesRedirectGuestsToLogin(): void
    {
        $this->get('/plugin/weathermap/map/1')->assertRedirect('/login');
    }
}
