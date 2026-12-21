<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Tests\TestCase;

/**
 * weathermap:generate: error recording, discovery of configs, oversized maps; plus the schedule registration.
 */
final class GenerateCommandTest extends TestCase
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

    public function test_last_error_is_truncated_to_the_column_width(): void
    {
        $map = WeathermapMap::create(['configfile' => 'gone.conf']);

        // missing file: 'Config file missing: <absolute path>' - make the path long enough to overflow
        $this->app->useStoragePath($this->tempDir() . '/' . str_repeat('d', 100) . '/' . str_repeat('e', 100) . '/' . str_repeat('f', 100));

        $this->artisan('weathermap:generate', ['--force' => true])->assertFailed();

        $error = $map->fresh()->last_error;
        $this->assertStringStartsWith('Config file missing: ', $error);
        $this->assertLessThanOrEqual(255, mb_strlen($error));
        $this->assertStringEndsWith('…', $error);
    }

    public function test_oversized_map_is_recorded_and_the_run_continues(): void
    {
        file_put_contents($this->configs . '/a-big.conf', "WIDTH 30000\nHEIGHT 30000\n");
        file_put_contents($this->configs . '/b-ok.conf', "WIDTH 120\nHEIGHT 80\nTITLE fine\n");

        $this->artisan('weathermap:generate')->assertFailed();

        $big = WeathermapMap::where('configfile', 'a-big.conf')->firstOrFail();
        $this->assertStringContainsString('too large', (string) $big->last_error);
        $ok = WeathermapMap::where('configfile', 'b-ok.conf')->firstOrFail();
        $this->assertNull($ok->last_error);
        $this->assertFileExists($ok->outputBasePath() . '.png');
    }

    public function test_included_fragments_are_not_registered_as_new_maps(): void
    {
        file_put_contents($this->configs . '/main.conf', "WIDTH 100\nHEIGHT 100\nINCLUDE common.conf\n  include   configs/colours.conf  \nINCLUDE " . $this->configs . "/abs.conf\n");
        file_put_contents($this->configs . '/common.conf', "TITLE common\n");
        file_put_contents($this->configs . '/colours.conf', "TITLE colours\n");
        file_put_contents($this->configs . '/abs.conf', "TITLE abs\n");
        file_put_contents($this->configs . '/other.conf', "WIDTH 100\nHEIGHT 100\nINCLUDE /elsewhere/standalone.conf\n");
        file_put_contents($this->configs . '/standalone.conf', "WIDTH 100\nHEIGHT 100\n");

        $this->artisan('weathermap:generate', ['--map' => 'main.conf'])
            ->expectsOutputToContain('common.conf: used by INCLUDE in main.conf');

        $this->assertEqualsCanonicalizing(
            ['main.conf', 'other.conf', 'standalone.conf'],
            WeathermapMap::pluck('configfile')->all(),
            'an absolute INCLUDE outside the configs dir does not hide a same-named map'
        );
    }

    public function test_maps_already_in_the_database_are_not_touched_by_include_discovery(): void
    {
        file_put_contents($this->configs . '/main.conf', "WIDTH 100\nHEIGHT 100\nINCLUDE common.conf\n");
        file_put_contents($this->configs . '/common.conf', "WIDTH 100\nHEIGHT 100\n");
        WeathermapMap::create(['configfile' => 'common.conf', 'sortorder' => 7]);

        $this->artisan('weathermap:generate', ['--map' => 'main.conf']);

        $this->assertSame(7, WeathermapMap::where('configfile', 'common.conf')->value('sortorder'));
        $this->assertSame(2, WeathermapMap::count());
    }

    public function test_schedule_lock_expires_after_a_few_runs_not_after_a_day(): void
    {
        $events = array_filter(
            $this->app->make(Schedule::class)->events(),
            fn ($event): bool => str_contains((string) $event->command, 'weathermap:generate')
        );

        $this->assertCount(1, $events);
        $event = array_values($events)[0];
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(max(10, 2 * (int) config('weathermap.schedule_interval', 5)), $event->expiresAt);
        $this->assertLessThan(1440, $event->expiresAt);
    }
}
