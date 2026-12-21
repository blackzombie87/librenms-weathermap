<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * Patch 0007: relative INCLUDE paths resolve against the map's dir / wm_configs_dir (cwd is the engine tree),
 * a leading "configs/" from the upstream layout is accepted, and include_allowed() still confines the result.
 */
final class IncludePathTest extends EnginePatchesTestCase
{
    private function readMap(string $body): \WeatherMap
    {
        $this->writeConfig('common.conf', "SCALE DEFAULT 0 100 1 2 3\nSET include_marker yes\n");
        $file = $this->writeConfig('main.conf', $body);
        $map = new \WeatherMap;
        $map->context = 'cli';
        $this->assertTrue($map->ReadConfig($file));

        return $map;
    }

    public function testBareNameResolvesInTheConfigsDir(): void
    {
        $map = $this->readMap("INCLUDE common.conf\nWIDTH 100\nHEIGHT 100\n");

        $this->assertSame('yes', $map->get_hint('include_marker'));
        $this->assertSame(0, $this->loggedMatching('INCLUDE File'));
    }

    public function testUpstreamConfigsPrefixStillWorks(): void
    {
        $map = $this->readMap("INCLUDE configs/common.conf\nWIDTH 100\nHEIGHT 100\n");

        $this->assertSame('yes', $map->get_hint('include_marker'));
    }

    public function testTraversalOutOfTheConfigsDirIsStillRefused(): void
    {
        file_put_contents($this->root . '/outside.conf', "SET include_marker leaked\n");
        $map = $this->readMap("INCLUDE ../outside.conf\nWIDTH 100\nHEIGHT 100\n");

        $this->assertNotSame('leaked', $map->get_hint('include_marker'));
        $this->assertSame(1, $this->loggedMatching('INCLUDE File'));
    }

    public function testDirectiveIsKeptVerbatimForWriteConfig(): void
    {
        $map = $this->readMap("INCLUDE common.conf\nWIDTH 100\nHEIGHT 100\n");

        $this->assertSame(['common.conf'], $map->include_directives);
    }
}
