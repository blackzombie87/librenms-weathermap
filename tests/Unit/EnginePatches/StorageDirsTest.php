<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * ED7: configs, uploads, history and the image lookup follow the $config wm_* keys.
 */
final class StorageDirsTest extends EnginePatchesTestCase
{
    protected function tearDown(): void
    {
        session_id('');
        parent::tearDown();
    }

    public function testLockFileLivesInTheConfiguredConfigsDir(): void
    {
        $lock = \WeathermapConfig\acquire();
        $this->assertIsResource($lock);
        \WeathermapConfig\release($lock);

        $this->assertFileExists($this->root . '/configs/.weathermap-config.lock');
        $this->assertFileDoesNotExist(EngineLoader::corePath() . '/configs/.weathermap-config.lock');
    }

    public function testMissingKeysFallBackToUpstreamLocations(): void
    {
        $core = realpath(EngineLoader::corePath());
        unset($GLOBALS['config']['wm_configs_dir'], $GLOBALS['config']['wm_upload_dir'], $GLOBALS['config']['wm_image_roots']);

        $this->assertSame($core . '/configs', wm_configs_dir());
        $this->assertSame($core, wm_upload_dir());
        $this->assertSame([$core], wm_image_roots());
    }

    public function testUploadAndDeleteTargetTheUploadDir(): void
    {
        $source = $this->placeImage('src/pic.png');

        $name = wm_asset_store_image('objects', $source, 'pic.png');

        $this->assertFileExists($this->root . '/upload/images/objects/' . $name);
        $this->assertSame($this->root . '/upload/images/objects/' . $name, wm_asset_image_path('objects', $name));
        $this->assertSame([], glob(EngineLoader::corePath() . '/images/objects/pic-*'));

        $listed = array_column(wm_asset_image_list([]), 'name');
        $this->assertSame([$name], $listed);
    }

    public function testReferenceIndexReadsTheConfiguredConfigsDir(): void
    {
        $this->writeConfig('a.conf', "NODE n1\n\tICON images/objects/foo.png\n");

        $users = wm_asset_image_users('foo.png', 'objects', wm_asset_image_reference_index());

        $this->assertSame(['a.conf'], $users);
    }

    public function testImageOptionsMergeAllRootsUnderTheSameRelativeName(): void
    {
        $this->placeImage('upload/images/objects/ov.png');
        $this->placeImage('upload/images/objects/shared.png');
        $this->placeImage('upload/images/backgrounds/bg.png');
        // same relative name in the first root: first root wins, no duplicate
        $core = EngineLoader::corePath() . '/images/objects';
        $bundled = array_values(array_filter(scandir($core) ?: [], fn ($f) => preg_match('/\.(png|gif|jpe?g)$/i', $f) === 1));

        $paths = array_column(wm_editor_image_options('objects'), 'path');

        $this->assertContains('images/objects/ov.png', $paths);
        $this->assertContains('images/objects/shared.png', $paths);
        foreach ($bundled as $file) {
            $this->assertContains('images/objects/' . $file, $paths);
        }
        $this->assertSame($paths, array_values(array_unique($paths)));
        $this->assertContains('images/backgrounds/bg.png', get_imagelist('backgrounds'));
        $this->assertSame(['images/objects/ov.png', 'images/objects/shared.png'], array_values(array_filter(get_imagelist('objects'), fn ($p) => str_contains($p, 'ov.') || str_contains($p, 'shared.'))));
    }

    public function testFixMapBackgroundAndImagesFindsOverlayImages(): void
    {
        $this->placeImage('upload/images/objects/ov.png');
        $conf = $this->writeConfig('m.conf', "NODE n1\n\tPOSITION 5 5\n\tICON old/place/ov.png\n");
        $map = new \WeatherMap;
        $this->assertTrue($map->ReadConfig($conf));

        fixMapBackgroundAndImages($map);

        $this->assertContains('images/objects/ov.png', $map->used_images);
    }

    public function testHistoryIsStoredInTheConfiguredHistoryDir(): void
    {
        session_id('wmtest' . bin2hex(random_bytes(4)));

        $file = \WeathermapEditorHistory\storagePath();
        $this->assertSame($this->root . '/history', dirname($file));

        $GLOBALS['weathermap_editor_history'] = ['k' => ['v' => 1]];
        $this->assertTrue(\WeathermapEditorHistory\persist());
        $this->assertFileExists($file);
        $this->assertSame([], glob(sys_get_temp_dir() . '/weathermap-history-' . hash('sha256', EngineLoader::corePath() . '/lib') . '/' . basename($file)));

        $GLOBALS['weathermap_editor_history'] = [];
        \WeathermapEditorHistory\load();
        $this->assertSame(['k' => ['v' => 1]], $GLOBALS['weathermap_editor_history']);
    }

    public function testHistoryDirIsCreatedWhenMissing(): void
    {
        $GLOBALS['config']['wm_history_dir'] = $this->root . '/new/history';
        session_id('wmtest' . bin2hex(random_bytes(4)));

        $this->assertSame($this->root . '/new/history', dirname(\WeathermapEditorHistory\storagePath()));
        $this->assertDirectoryExists($this->root . '/new/history');
    }
}
