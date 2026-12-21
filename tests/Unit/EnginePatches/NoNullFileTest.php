<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * C5: upstream 2.2.2 already does nothing for DrawMap('null') (WeatherMap.class.php, "do nothing at all"),
 * so no patch is needed. This proves no file named "null" is created in the cwd.
 */
final class NoNullFileTest extends EnginePatchesTestCase
{
    public function testDrawMapNullAndEditorAreaDataCreateNoFile(): void
    {
        $conf = $this->writeConfig('n.conf', "WIDTH 200\nHEIGHT 100\nNODE n1\n\tPOSITION 50 50\n\tLABEL x\n");
        $map = new \WeatherMap;
        $this->assertTrue($map->ReadConfig($conf));

        $cwd = $this->tempDir();
        chdir($cwd);

        $map->DrawMap('null');
        chdir(EngineLoader::corePath()); // the editor entry point builds a fresh engine, which needs the core dir as cwd
        ob_start();
        getMapAreaData($conf);
        ob_end_clean();

        $this->assertSame([], array_values(array_diff(scandir($cwd) ?: [], ['.', '..'])));
        $this->assertFileDoesNotExist($cwd . '/null');
        $this->assertFileDoesNotExist(EngineLoader::corePath() . '/null');
    }
}
