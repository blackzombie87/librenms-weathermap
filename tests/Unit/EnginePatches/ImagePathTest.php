<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * B9: ICON, BACKGROUND and FONTDEFINE paths are confined to the image roots / docs/example / map dir.
 */
final class ImagePathTest extends EnginePatchesTestCase
{
    private function readMap(string $body): \WeatherMap
    {
        $file = $this->writeConfig('t.conf', "WIDTH 200\nHEIGHT 100\n" . $body);
        $map = new \WeatherMap;
        $map->context = 'cli';
        $this->assertTrue($map->ReadConfig($file));

        return $map;
    }

    public function testEtcPasswdAndParentTraversalAreRefused(): void
    {
        $this->placeImage('upload/images/objects/ok.png');

        $this->assertFalse(wm_resolve_image_path('/etc/passwd'));
        $this->assertFalse(wm_resolve_image_path('../../../../../../etc/passwd'));
        $this->assertFalse(wm_resolve_image_path('images/objects/../../../../../../../etc/passwd'));
        $this->assertFalse(wm_resolve_image_path('http://example.com/x.png'));
        $this->assertFalse(wm_resolve_image_path("images/objects/ok.png\0.txt"));
        $this->assertNotFalse(wm_resolve_image_path('images/objects/ok.png'));
    }

    public function testAbsolutePathOutsideRootsIsRefusedEvenForAnImage(): void
    {
        $outside = $this->placeImage('elsewhere/pic.png');
        $this->assertFalse(wm_resolve_image_path($outside));

        $inside = $this->placeImage('upload/images/objects/in.png');
        $this->assertSame(realpath($inside), wm_resolve_image_path($inside));
    }

    public function testExtensionAllowlistAndSymlinkEscape(): void
    {
        file_put_contents($this->root . '/upload/images/objects/evil.php', 'x');
        $this->assertFalse(wm_resolve_image_path('images/objects/evil.php'));

        $outside = $this->placeImage('elsewhere/secret.png');
        if (@symlink($outside, $this->root . '/upload/images/objects/link.png')) {
            $this->assertFalse(wm_resolve_image_path('images/objects/link.png'));
        }

        // a root only matches with a trailing separator: <root>/images2 is not <root>/images
        $this->placeImage('upload/images2/x.png');
        $this->assertFalse(wm_resolve_image_path('images2/x.png'));
    }

    public function testOverlayIconResolvesUnderTheSameRelativeName(): void
    {
        $uploaded = $this->placeImage('upload/images/objects/ov.png');

        $this->assertSame(realpath($uploaded), wm_resolve_image_path('images/objects/ov.png'));
        // bundled file in the first root
        $this->assertNotFalse(wm_resolve_image_path('images/icons/application.png'));
        $this->assertStringStartsWith(realpath(EngineLoader::corePath()), (string) wm_resolve_image_path('images/icons/application.png'));
    }

    public function testRendererRefusesIconPasswdWithWarningAndRendersOverlayIcon(): void
    {
        $this->placeImage('upload/images/objects/ov.png');

        $bad = $this->readMap("NODE n1\n\tPOSITION 50 50\n\tICON /etc/passwd\nNODE n2\n\tPOSITION 100 50\n\tICON ../../../../../etc/passwd\n");
        $bad->DrawMap('null');
        $this->assertSame(2, $this->loggedMatching('WMWARN38'));
        $this->assertSame(0, $bad->nodes['n1']->width ?? 0);

        $this->logged = [];
        $good = $this->readMap("NODE n1\n\tPOSITION 50 50\n\tICON images/objects/ov.png\n");
        $good->DrawMap('null');
        $this->assertSame(0, $this->loggedMatching('WMWARN38'));
        $this->assertSame(16, $good->nodes['n1']->width);
    }

    public function testBackgroundIsConfinedAndOverlayBackgroundLoads(): void
    {
        $this->placeImage('upload/images/backgrounds/bg.png');

        $bad = $this->readMap("BACKGROUND /etc/passwd\n");
        $bad->DrawMap('null');
        $this->assertSame(1, $this->loggedMatching('background image file could not be read'));
        $this->assertEquals(200, $bad->width);

        $this->logged = [];
        $good = $this->readMap("BACKGROUND images/backgrounds/bg.png\n");
        $good->DrawMap('null');
        $this->assertSame(0, $this->loggedMatching('background image'));
        $this->assertEquals(16, $good->width); // background_sizing=image takes the image size
    }

    public function testFontdefineIsConfined(): void
    {
        copy(EngineLoader::corePath() . '/docs/example/Vera.ttf', $this->root . '/configs/mine.ttf');
        copy(EngineLoader::corePath() . '/docs/example/Vera.ttf', $this->root . '/configs/mine.txt');
        // GD bitmap font: header (nchars, offset, width, height) + one 1x1 glyph
        file_put_contents($this->root . '/configs/f.gdf', pack('L4', 1, 65, 1, 1) . "\x01");

        $map = $this->readMap(
            "FONTDEFINE 10 docs/example/Vera.ttf 12\n" .
            "FONTDEFINE 11 mine.ttf 12\n" .
            "FONTDEFINE 12 /etc/hosts 12\n" .
            "FONTDEFINE 13 ../../../../../../etc/hosts 12\n" .
            "FONTDEFINE 14 mine.txt 12\n" .
            "FONTDEFINE 15 f.gdf\n" .
            "FONTDEFINE 16 /etc/hosts\n"
        );

        $this->assertArrayHasKey(10, $map->fonts);
        $this->assertArrayHasKey(11, $map->fonts);
        $this->assertArrayNotHasKey(12, $map->fonts);
        $this->assertArrayNotHasKey(13, $map->fonts);
        $this->assertArrayNotHasKey(14, $map->fonts);
        $this->assertArrayHasKey(15, $map->fonts);
        $this->assertArrayNotHasKey(16, $map->fonts);
        $this->assertSame(3, $this->loggedMatching('WMWARN30'));
        $this->assertSame(1, $this->loggedMatching('WMWARN32'));
    }

    public function testIncludeAllowedDirectoryFollowsConfigsDir(): void
    {
        $inc = $this->writeConfig('inc.conf', "KILO 1000\n");
        $outsideDir = $this->tempDir();
        file_put_contents($outsideDir . '/o.conf', "KILO 1000\n");

        $map = $this->readMap('');
        $this->assertTrue($map->include_allowed($inc));
        $this->assertFalse($map->include_allowed($outsideDir . '/o.conf'));
        $this->assertFalse($map->include_allowed('/etc/passwd'));
    }

    public function testEditorRejectsIconOutsideImageRoots(): void
    {
        $this->placeImage('upload/images/objects/ov.png');
        $conf = $this->writeConfig('e.conf', "WIDTH 200\nHEIGHT 100\nNODE n1\n\tPOSITION 50 50\n");
        $before = file_get_contents($conf);

        $probe = new \WeatherMap;
        $this->assertTrue($probe->ReadConfig($conf));
        $revision = \WeathermapConfig\snapshotRevision($probe->config_revision, $probe->config_dependencies, $probe->config_root_identity);

        $request = static fn (string $icon): array => [
            'node_name' => 'n1', 'node_new_name' => 'n1', 'node_label' => 'n1', 'node_x' => '50', 'node_y' => '50',
            'node_iconfilename' => $icon, 'config_revision' => $revision,
        ];

        foreach (['/etc/passwd', '../../../../etc/passwd', 'images/objects/missing.png'] as $icon) {
            $_REQUEST = $request($icon);
            http_response_code(200);
            setNodeProperties($conf);
            $this->assertSame(422, http_response_code(), $icon);
            $this->assertSame($before, file_get_contents($conf), $icon);
        }

        // an image from the overlay root is accepted and saved
        $_REQUEST = $request('images/objects/ov.png');
        session_id('wmtest' . bin2hex(random_bytes(4)));
        http_response_code(200);
        setNodeProperties($conf);
        $this->assertStringContainsString('ICON images/objects/ov.png', (string) file_get_contents($conf));
        $_REQUEST = [];
        session_id('');
    }
}
