<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use App\Models\Device;
use App\Models\Port;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use LibrenmsWeathermap\Http\Controllers\EditorController;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Tests\TestCase;

/**
 * Base for editor endpoint tests: temp storage tree, one registered map `t.conf`, admin user, and a seam for
 * the page builder (WP-10's EditorPage::data) so the tests do not depend on it.
 */
abstract class EditorTestCase extends TestCase
{
    use RefreshDatabase;

    protected string $storage;

    protected WeathermapMap $map;

    protected const CONF = <<<'CONF'
        WIDTH 400
        HEIGHT 300
        TITLE editor-test
        NODE a
        	POSITION 100 100
        NODE b
        	POSITION 250 100
        LINK a-b
        	NODES a b
        	BANDWIDTH 1M

        CONF;

    /**
     * @param  Application  $app
     */
    protected function defineEnvironment($app): void
    {
        $this->storage = $this->tempDir();
        $app->useStoragePath($this->storage);
        parent::defineEnvironment($app);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $dir = $this->storage . '/app/weathermap';
        foreach (['configs', 'output', 'history', 'images/objects', 'images/backgrounds'] as $sub) {
            mkdir("$dir/$sub", 0775, true);
        }
        file_put_contents("$dir/configs/t.conf", self::CONF);
        $this->map = WeathermapMap::create(['configfile' => 't.conf', 'titlecache' => 'editor-test']);

        // page seam: fixed data + a minimal view (WP-10 owns the real builder and Blade)
        $views = $this->tempDir();
        file_put_contents($views . '/editor.blade.php', 'EDITOR PAGE {{ $mapName }} {{ $configPath }}');
        View::prependNamespace('weathermap', $views);
        $this->app->bind(EditorController::PAGE_BUILDER, fn () => fn (string $path, string $name): array => [
            'configPath' => $path,
            'mapName' => $name,
        ]);

        Schema::create('devices', function (Blueprint $t): void {
            $t->increments('device_id');
            $t->string('hostname');
            $t->string('sysName')->nullable();
            $t->string('display')->nullable();
        });
        Schema::create('ports', function (Blueprint $t): void {
            $t->increments('port_id');
            $t->unsignedInteger('device_id');
            $t->string('ifName')->nullable();
            $t->string('ifDescr')->nullable();
            $t->string('ifAlias')->nullable();
        });
        Device::$accessibleIds = null;
        Port::$accessibleIds = null;

        $this->actingAsUser(['global-read', 'admin']);
    }

    /** Tests send no cookies, so every request would get a new Laravel session id; pin one like a browser does. */
    protected function sameBrowserSession(): void
    {
        // withCookie() encrypts the value like the browser's cookie would be
        $this->withCookie(config('session.cookie'), str_repeat('a', 40));
    }

    protected function configPath(): string
    {
        return $this->storage . '/app/weathermap/configs/t.conf';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function editorUrl(string $action, array $params = []): string
    {
        return route('weathermap.editor', ['action' => $action, 'mapname' => 't.conf'] + $params, false);
    }

    /** current config revision token as the editor page would hold it (colour_data returns it) */
    protected function revision(): string
    {
        return $this->get($this->editorUrl('colour_data'))->assertOk()->json('revision');
    }
}
