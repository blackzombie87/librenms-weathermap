<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests;

use App\ConfigRepository;
use App\Models\User;
use App\Plugins\PluginManager;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibreNMS\RRD\Backend\FakeRrdBackend;
use LibreNMS\RRD\Backend\RrdBackendInterface;
use LibreNMS\Util\Binaries;
use LibrenmsWeathermap\WeathermapServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

/**
 * Base class for Feature tests: Testbench application with the plugin provider and the LibreNMS stubs
 * (tests/Stubs) wired in. See tests/Stubs/README.md.
 */
abstract class TestCase extends Orchestra
{
    /** @var list<string> */
    private array $tempDirs = [];

    /**
     * Abilities LibreNMS defines that the plugin uses. Override in a test to change.
     * Gates resolve from the user's `abilities` attribute (see actingAsUser()).
     *
     * @var list<string>
     */
    protected array $gateAbilities = ['global-read', 'admin', 'plugin.admin'];

    /**
     * @param  Application  $app
     * @return list<class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [WeathermapServiceProvider::class];
    }

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));

        // LibreNMS services the plugin resolves from the container
        $app->instance('librenms-config', new ConfigRepository(['rrd_dir' => sys_get_temp_dir() . '/wm-rrd']));
        $app->singleton(PluginManager::class);
        $app->bind(PluginManagerInterface::class, PluginManager::class);
        $app->singleton(FakeRrdBackend::class);
        $app->bind(RrdBackendInterface::class, FakeRrdBackend::class);
        $app->singleton(Binaries::class);
        $app->singleton(\LibreNMS\Data\Store\Rrd::class);

        // the plugin is enabled by default so the provider registers routes/views
        $app->make(PluginManager::class)->enabled['weathermap'] = true;
    }

    /**
     * Named routes the plugin links to, mirroring LibreNMS routes/web.php (verified against 26.12; plus a minimal login route for the auth middleware).
     * The 'web' group is applied by Testbench.
     */
    protected function defineRoutes($router): void
    {
        $router->middleware('web')->group(function (): void {
            Route::get('plugin/{plugin}', fn (string $plugin) => "plugin page $plugin")->name('plugin.page');
            Route::get('device/{device}', fn ($device) => "device $device")->name('device.overview')->whereNumber('device');
            Route::get('device/{device}/port/{port}', fn ($device, $port) => "port $port")->name('device.port')->whereNumber(['device', 'port']);
            Route::get('login', fn () => 'login')->name('login');
            Route::get('graph/{path?}', fn () => 'graph')->where('path', '.*')->name('graph');
        });
    }

    protected function setUp(): void
    {
        parent::setUp();

        foreach ($this->gateAbilities as $ability) {
            Gate::define($ability, fn ($user): bool => in_array($ability, $user->abilities ?? [], true));
        }
    }

    /**
     * Authenticate a stub User holding the given abilities (e.g. ['global-read'], ['global-read', 'admin']).
     *
     * @param  list<string>  $abilities
     */
    protected function actingAsUser(array $abilities = ['global-read'], int $id = 1): User
    {
        $user = new User(['user_id' => $id, 'username' => "user$id"]);
        $user->abilities = $abilities;
        $this->actingAs($user);

        return $user;
    }

    protected function pluginManager(): PluginManager
    {
        return $this->app->make(PluginManager::class);
    }

    protected function tempDir(): string
    {
        return $this->tempDirs[] = Support::makeTempDir();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            Support::removeDir($dir);
        }
        $this->tempDirs = [];
        parent::tearDown();
    }
}
