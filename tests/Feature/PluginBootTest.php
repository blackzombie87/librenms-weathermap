<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use LibreNMS\Interfaces\Plugins\Hooks\MenuEntryHook;
use LibreNMS\Interfaces\Plugins\Hooks\SettingsHook;
use LibreNMS\Interfaces\Plugins\Hooks\SinglePageHook;
use LibrenmsWeathermap\Hooks\MapListPage;
use LibrenmsWeathermap\Hooks\MenuEntry;
use LibrenmsWeathermap\Hooks\SettingsPage;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Tests\TestCase;

/**
 * Plugin enabled: hooks, routes, authorization, page contract.
 */
final class PluginBootTest extends TestCase
{
    use RefreshDatabase;

    public function testHooksArePublished(): void
    {
        $hooks = $this->pluginManager()->hooks['weathermap'];

        $this->assertSame(MenuEntry::class, $hooks[MenuEntryHook::class]);
        $this->assertSame(MapListPage::class, $hooks[SinglePageHook::class]);
        $this->assertSame(SettingsPage::class, $hooks[SettingsHook::class]);
    }

    public function testPluginPageIsServedByLibrenmsNotByAnOwnRoute(): void
    {
        $this->assertFalse(Route::has('weathermap.index'));

        $match = Route::getRoutes()->match(\Illuminate\Http\Request::create('/plugin/weathermap'));
        $this->assertSame('plugin.page', $match->getName());
        foreach (Route::getRoutes() as $route) {
            $this->assertNotSame('plugin/weathermap', $route->uri());
        }
        $this->assertSame('/plugin/weathermap', route('plugin.page', ['plugin' => 'weathermap'], false));
    }

    public function testMenuLinkPointsToPluginPage(): void
    {
        [$view] = (new MenuEntry)->handle('weathermap');

        $html = view($view)->render();

        $this->assertStringContainsString('href="' . route('plugin.page', ['plugin' => 'weathermap']) . '"', $html);
    }

    public function testMapListPageContract(): void
    {
        WeathermapMap::create(['configfile' => 'a.conf', 'titlecache' => 'Alpha', 'active' => true, 'sortorder' => 2]);
        WeathermapMap::create(['configfile' => 'b.conf', 'titlecache' => 'Beta', 'active' => false, 'sortorder' => 1]);
        WeathermapMap::create(['configfile' => 'c.conf', 'titlecache' => 'Gamma', 'active' => true, 'sortorder' => 1]);

        // LibreNMS calls hooks through the container with pluginName / settings injected
        $data = app()->call([new MapListPage, 'handle'], ['pluginName' => 'weathermap', 'settings' => []]);

        $this->assertSame('weathermap::index', $data['content_view']);
        $this->assertSame('Weathermap', $data['title']);
        // LibreNMS wrapper does @include($content_view, $settings): data must be under 'settings'
        $this->assertSame(['Gamma', 'Alpha'], $data['settings']['maps']->map->title()->all());

        $this->actingAsUser(['global-read']);
        $html = view($data['content_view'], $data['settings'])->render();
        $this->assertStringContainsString('Alpha', $html);
        $this->assertStringNotContainsString('Beta', $html);
        $this->assertStringContainsString(route('weathermap.thumb', ['map' => 1], false), $html);
        $this->assertStringContainsString(route('weathermap.show', ['map' => 1], false), $html);
    }

    public function testMenuAndPageAuthorizeGlobalRead(): void
    {
        foreach ([new MenuEntry, new MapListPage] as $hook) {
            $this->actingAsUser(['global-read']);
            $this->assertTrue(app()->call([$hook, 'authorize']));

            $this->actingAsUser([]);
            $this->assertFalse(app()->call([$hook, 'authorize']));
        }
    }

    public function testSettingsHookIsAuthorizedForPluginAdminOnlyUser(): void
    {
        $this->actingAsUser(['plugin.admin']);
        $this->assertTrue(app()->call([new SettingsPage, 'authorize']));

        $this->actingAsUser(['global-read', 'admin']);
        $this->assertFalse(app()->call([new SettingsPage, 'authorize']));

        $this->assertInstanceOf(Authenticatable::class, $this->app->make(Authenticatable::class));
    }

    public function testViewerAndManageRoutesAreGuardedByGates(): void
    {
        $this->assertTrue(Route::has('weathermap.show'));
        $this->assertTrue(Route::has('weathermap.manage.index'));

        $this->get('/plugin/weathermap/manage')->assertRedirect('/login');

        // route model binding runs before the gate, so the map must exist to reach `can:`
        $map = WeathermapMap::create(['configfile' => 'a.conf', 'active' => true, 'sortorder' => 1]);

        $this->actingAsUser(['global-read']);
        $this->get('/plugin/weathermap/manage')->assertForbidden();
        $this->post("/plugin/weathermap/manage/{$map->id}/delete")->assertForbidden();

        $this->actingAsUser([]);
        $this->get("/plugin/weathermap/map/{$map->id}")->assertForbidden();
    }

    public function testEveryWebRouteHasEnabledMiddleware(): void
    {
        $count = 0;
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getName(), 'weathermap.')) {
                $count++;
                $this->assertContains('weathermap.enabled', $route->gatherMiddleware(), (string) $route->getName());
                $this->assertContains('auth', $route->gatherMiddleware());
            }
        }
        $this->assertGreaterThan(8, $count);
    }

    public function testScheduleIsRegisteredWhenEnabled(): void
    {
        $events = collect($this->app->make(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'weathermap:generate'));

        $this->assertCount(1, $events);
        $this->assertSame('*/5 * * * *', $events->first()->expression);
    }
}
