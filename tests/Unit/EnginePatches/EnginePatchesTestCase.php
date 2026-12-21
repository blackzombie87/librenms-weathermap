<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

use LibrenmsWeathermap\Engine\EngineContext;
use LibrenmsWeathermap\Tests\UnitTestCase;

/**
 * Base class: boots the patched engine once and gives every test a private $GLOBALS['config'],
 * a scratch layout (configs/, upload root, history/) and the engine's expected working directory.
 */
abstract class EnginePatchesTestCase extends UnitTestCase
{
    /** @var array<string, mixed>|null */
    private ?array $savedConfig = null;

    private string|false $savedCwd = false;

    /** @var list<string> */
    protected array $logged = [];

    protected string $root = '';

    protected function setUp(): void
    {
        parent::setUp();
        EngineLoader::load();

        $this->savedConfig = $GLOBALS['config'] ?? null;
        $this->savedCwd = getcwd();
        chdir(EngineLoader::corePath());

        $this->root = $this->tempDir();
        foreach (['configs', 'history', 'upload/images/objects', 'upload/images/backgrounds'] as $dir) {
            mkdir($this->root . '/' . $dir, 0777, true);
        }

        $core = EngineLoader::corePath();
        $GLOBALS['config'] = [
            'url_path' => '/',
            'rra_path' => $this->root . '/rrd',
            'base_path' => $core,
            'wm_configs_dir' => $this->root . '/configs',
            'wm_image_roots' => [$core, $this->root . '/upload'],
            'wm_upload_dir' => $this->root . '/upload',
            'wm_history_dir' => $this->root . '/history',
            'wm_fping' => '',
        ];

        $this->logged = [];
        EngineContext::$logger = function (string $line): void {
            $this->logged[] = $line;
        };
        $GLOBALS['weathermap_warncount'] = 0;
    }

    protected function tearDown(): void
    {
        EngineContext::$logger = null;
        if ($this->savedCwd !== false) {
            chdir($this->savedCwd);
        }
        if ($this->savedConfig === null) {
            unset($GLOBALS['config']);
        } else {
            $GLOBALS['config'] = $this->savedConfig;
        }
        parent::tearDown();
    }

    /** Copy a bundled PNG to $this->root/<relative> and return its path. */
    protected function placeImage(string $relative): string
    {
        $path = $this->root . '/' . $relative;
        @mkdir(dirname($path), 0777, true);
        $im = imagecreatetruecolor(16, 16);
        imagepng($im, $path);

        return $path;
    }

    protected function writeConfig(string $name, string $body): string
    {
        $path = $this->root . '/configs/' . $name;
        file_put_contents($path, $body);

        return $path;
    }

    protected function loggedMatching(string $needle): int
    {
        return count(array_filter($this->logged, fn (string $l): bool => str_contains($l, $needle)));
    }
}
