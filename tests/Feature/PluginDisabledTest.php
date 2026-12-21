<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use LibrenmsWeathermap\Tests\TestCase;

/**
 * Plugin disabled: everything is registered except the schedule, routes answer 404 (B5, S5).
 */
final class PluginDisabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->make(\App\Plugins\PluginManager::class)->enabled['weathermap'] = false;
    }

    public function testMigrationsAreRegisteredWhileDisabled(): void
    {
        $paths = array_map('realpath', $this->app->make('migrator')->paths());

        $this->assertContains(realpath(__DIR__ . '/../../database/migrations'), $paths);
    }

    public function testViewsAndCommandsAreRegisteredWhileDisabled(): void
    {
        $this->assertTrue(view()->exists('weathermap::index'));
        $commands = \Illuminate\Support\Facades\Artisan::all();
        $this->assertArrayHasKey('weathermap:generate', $commands);
        $this->assertArrayHasKey('weathermap:editor-preview', $commands);
    }

    public function testHooksArePublishedWhileDisabled(): void
    {
        $this->assertCount(3, $this->pluginManager()->hooks['weathermap']);
    }

    public function testRoutesExistButReturn404(): void
    {
        $this->assertTrue(Route::has('weathermap.show'));
        $this->assertTrue(Route::has('weathermap.manage.index'));

        $this->actingAsUser(['global-read', 'admin', 'plugin.admin']);
        $this->get('/plugin/weathermap/map/1')->assertNotFound();
        $this->get('/plugin/weathermap/map/1/image')->assertNotFound();
        $this->get('/plugin/weathermap/manage')->assertNotFound();
        $this->post('/plugin/weathermap/manage/upload')->assertNotFound();
    }

    public function testScheduleIsNotRegisteredWhileDisabled(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn ($e) => str_contains((string) $e->command, 'weathermap:generate'));

        $this->assertCount(0, $events);
    }

    public function testMiddlewareFollowsPluginStateAtRequestTime(): void
    {
        $this->actingAsUser(['global-read']);
        $this->get('/plugin/weathermap/manage')->assertNotFound();

        // enabled: the request gets past `weathermap.enabled` and is stopped by `can:admin` instead
        $this->pluginManager()->enabled['weathermap'] = true;
        $this->get('/plugin/weathermap/manage')->assertForbidden();
    }
}
