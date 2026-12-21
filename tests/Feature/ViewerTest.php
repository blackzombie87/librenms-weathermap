<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use LibrenmsWeathermap\Http\Controllers\WeathermapController;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\Tests\TestCase;

final class ViewerTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR";

    private string $outDir;

    protected function setUp(): void
    {
        parent::setUp();
        $storage = $this->tempDir();
        $this->app->useStoragePath($storage);
        // minimal stand-in for the LibreNMS layout (not part of this repository)
        $this->app['view']->addLocation(__DIR__ . '/../fixtures/views');
        $this->outDir = $storage . '/app/weathermap/output';
        mkdir($this->outDir, 0777, true);
    }

    private function makeMap(bool $active = true, ?array $json = null, string $png = self::PNG): WeathermapMap
    {
        $map = WeathermapMap::create(['configfile' => 'm.conf', 'titlecache' => 'My Map', 'active' => $active]);
        $base = $this->outDir . '/map-' . $map->id;
        file_put_contents($base . '.png', $png);
        file_put_contents($base . '.thumb.png', $png);
        if ($json !== null) {
            file_put_contents($base . '.json', json_encode($json));
        }

        return $map;
    }

    private function mapJson(array $areas = [], mixed $traffic = null): array
    {
        return ['version' => 2, 'title' => 't', 'width' => 400, 'height' => 300, 'generated_at' => 1, 'warncount' => 0, 'areas' => $areas, 'traffic' => $traffic];
    }

    public function testInactiveMapIsNotFoundForViewerButVisibleForAdmin(): void
    {
        $map = $this->makeMap(false, $this->mapJson());

        $this->actingAsUser(['global-read']);
        foreach (['show', 'image', 'thumb'] as $name) {
            $this->get(route("weathermap.$name", ['map' => $map->id]))->assertNotFound();
        }

        $this->actingAsUser(['global-read', 'admin']);
        foreach (['show', 'image', 'thumb'] as $name) {
            $this->get(route("weathermap.$name", ['map' => $map->id]))->assertOk();
        }
    }

    public function testActiveMapPageRendersImageAndHoverIsland(): void
    {
        $map = $this->makeMap(true, $this->mapJson([[
            'shape' => 'rect', 'coords' => '1,2,3,4', 'href' => '/device/1', 'name' => 'LINK:L1:0',
            'item' => ['type' => 'link', 'name' => 'a-b'],
            'hover' => ['caption' => 'a-b', 'graphs' => ['/graph/x?a=1', 'ftp://x/y.png'], 'notes' => 'hello', 'width' => 0, 'height' => 0],
        ]]));
        $this->actingAsUser();

        $html = $this->get(route('weathermap.show', ['map' => $map->id]))->assertOk()->getContent();

        $this->assertStringContainsString('usemap="#weathermap_imap"', $html);
        $this->assertStringContainsString('coords="1,2,3,4"', $html);
        $this->assertStringContainsString('data-coords="1,2,3,4"', $html);
        $this->assertStringContainsString('href="/device/1"', $html);
        $this->assertStringContainsString('data-wm-hover="0"', $html);
        $this->assertStringContainsString('\\/graph\\/x?a=1', $html);
        $this->assertStringNotContainsString('ftp://', $html);
    }

    /** LibreNMS below `/librenms`: the JSON stores base-less paths, the viewer adds the base URL (all relative `/...` URLs) */
    public function testSubPathInstallPrefixesRelativeHoverAndHrefUrlsWithTheBaseUrl(): void
    {
        $map = $this->makeMap(true, $this->mapJson([[
            'shape' => 'rect', 'coords' => '1,2,3,4', 'href' => '/device/1', 'name' => 'LINK:L1:0',
            'item' => ['type' => 'link', 'name' => 'a-b'],
            'hover' => ['caption' => 'a-b', 'graphs' => [
                '/graph/x?a=1', '/librenms/graph/already', 'https://other.example/g.png', 'relative/g.png', '//evil.example/x',
            ], 'notes' => '', 'width' => 0, 'height' => 0],
        ]]));
        $this->actingAsUser();

        $response = $this->call('GET', '/librenms/plugin/weathermap/map/' . $map->id, [], [], [], [
            'SCRIPT_NAME' => '/librenms/index.php',
            'SCRIPT_FILENAME' => '/var/www/librenms/html/index.php',
            'PHP_SELF' => '/librenms/index.php',
        ]);
        $html = $response->assertOk()->getContent();

        $this->assertStringContainsString('href="/librenms/device/1"', $html);
        $this->assertStringContainsString('\\/librenms\\/graph\\/x?a=1', $html);
        $this->assertStringContainsString('\\/librenms\\/graph\\/already', $html);
        $this->assertStringNotContainsString('/librenms/librenms', str_replace('\\/', '/', $html));
        $this->assertStringContainsString('https:\\/\\/other.example\\/g.png', $html, 'absolute URLs are left alone');
        $this->assertStringContainsString('relative\\/g.png', $html);
        $this->assertStringNotContainsString('evil.example', $html, 'protocol-relative URLs are still dropped');
    }

    public function testWithBaseUrl(): void
    {
        $this->assertSame('/g/1', WeathermapController::withBaseUrl('/g/1', ''));
        $this->assertSame('/nms/g/1', WeathermapController::withBaseUrl('/g/1', '/nms'));
        $this->assertSame('/nms/g/1', WeathermapController::withBaseUrl('/nms/g/1', '/nms'));
        $this->assertSame('/nms', WeathermapController::withBaseUrl('/nms', '/nms'));
        $this->assertSame('/nms/nmsx', WeathermapController::withBaseUrl('/nmsx', '/nms'));
        $this->assertSame('x/y', WeathermapController::withBaseUrl('x/y', '/nms'));
        $this->assertSame('//h/x', WeathermapController::withBaseUrl('//h/x', '/nms'));
        $this->assertSame('http://h/x', WeathermapController::withBaseUrl('http://h/x', '/nms'));
    }

    public function testImageHasNosniffAndPngContentType(): void
    {
        $map = $this->makeMap(true, $this->mapJson());
        $this->actingAsUser();

        foreach (['image', 'thumb'] as $name) {
            $response = $this->get(route("weathermap.$name", ['map' => $map->id]))->assertOk();
            $response->assertHeader('X-Content-Type-Options', 'nosniff');
            $this->assertSame('image/png', $response->headers->get('Content-Type'));
        }
    }

    public function testImagesArePrivatelyCachedAndPagesAddARenderVersion(): void
    {
        $map = $this->makeMap(true, $this->mapJson());
        $this->actingAsUser();

        foreach (['image', 'thumb'] as $name) {
            $cache = (string) $this->get(route("weathermap.$name", ['map' => $map->id]))->headers->get('Cache-Control');
            $this->assertStringContainsString('private', $cache);
            $this->assertStringNotContainsString('public', $cache);
        }

        $generatedAt = (int) json_decode((string) file_get_contents($map->outputBasePath() . '.json'), true)['generated_at'];
        $this->get(route('weathermap.show', ['map' => $map->id]))
            ->assertOk()
            ->assertSee(route('weathermap.image', ['map' => $map->id, 'v' => $generatedAt]), false);
    }

    public function testNonPngFileIsNotStreamed(): void
    {
        $map = $this->makeMap(true, $this->mapJson(), '<html><script>alert(1)</script></html>');
        $this->actingAsUser();

        $this->get(route('weathermap.image', ['map' => $map->id]))->assertNotFound();
        $this->get(route('weathermap.thumb', ['map' => $map->id]))->assertNotFound();
    }

    public function testMissingOutputIsNotFound(): void
    {
        $map = WeathermapMap::create(['configfile' => 'n.conf', 'active' => true]);
        $this->actingAsUser();

        $this->get(route('weathermap.image', ['map' => $map->id]))->assertNotFound();
        $this->get(route('weathermap.show', ['map' => $map->id]))->assertOk()->assertSee('not been rendered yet');
    }

    public function testXssPayloadsRenderInert(): void
    {
        $map = $this->makeMap(true, $this->mapJson([
            ['shape' => 'rect', 'coords' => '1,2,3,4', 'href' => 'javascript:alert(1)', 'name' => '"><script>alert(2)</script>',
                'hover' => ['caption' => '"><script>alert(3)</script>', 'graphs' => ['javascript:alert(4)', "java\tscript:alert(5)", 'data:text/html,x'], 'notes' => '</script><script>alert(6)</script>']],
            ['shape' => 'poly', 'coords' => '1,2"><script>alert(7)</script>', 'href' => "\x01javascript:alert(8)", 'name' => 'x'],
        ], [
            'enabled' => true, 'width' => 400, 'height' => 300, 'regions' => [], 'occlusions' => [],
            'evil' => '</script><script>alert(9)</script>',
        ]));
        $this->actingAsUser();

        $html = $this->get(route('weathermap.show', ['map' => $map->id]))->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('data:text/html', $html);
        $this->assertStringNotContainsString('"><script', $html);
        // no extra script element beyond the layout-less partial: exactly one inline <script> from the viewer
        $this->assertSame(1, substr_count($html, '<script>'));
        $this->assertSame(1, substr_count($html, '</script>'));
    }

    public function testViewerJsNeverPassesHoverStringsAsHtml(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-js.blade.php');

        $this->assertStringNotContainsString('title: h.caption', $src);
        $this->assertStringContainsString("\$('<div>').text(h.caption", $src);
        $this->assertStringContainsString('title: safeTitle', $src);
        $this->assertStringContainsString('sanitize: true', $src);
        $this->assertStringNotContainsString('.html(h.', $src);
        $this->assertStringNotContainsString('innerHTML', $src);
    }

    public function testViewerJsRescalesImagemapCoordsOnResize(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-js.blade.php');

        $this->assertStringContainsString('function rescaleAreas', $src);
        $this->assertStringContainsString("getAttribute('data-coords')", $src);
        $this->assertStringContainsString('image.getBoundingClientRect()', $src);
        $this->assertStringContainsString('rect.width / w', $src);
        $this->assertStringContainsString("addEventListener('resize', rescaleAreas)", $src);
        $this->assertStringContainsString("addEventListener('load', rescaleAreas)", $src);
        $this->assertStringContainsString('new ResizeObserver(rescaleAreas).observe(image)', $src);
        $this->assertStringContainsString("shape === 'circle'", $src);
    }

    public function testViewerJsAutoRefreshReloadsThePageUnlessPopoverOrHiddenTab(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-js.blade.php');

        $this->assertStringContainsString('REFRESH_MS = 5 * 60 * 1000', $src);
        $this->assertStringContainsString('location.reload()', $src);
        $this->assertStringContainsString('if (document.hidden || shown) { return; }', $src);
        $this->assertStringNotContainsString('image.src = baseSrc', $src);
    }

    public function testViewerJsShowsPopoverOnFocusAndHidesOnBlurAndEscape(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-js.blade.php');

        $this->assertStringContainsString("area.addEventListener('focus'", $src);
        $this->assertStringContainsString("area.addEventListener('blur', hidePopoverNow)", $src);
        $this->assertStringContainsString("e.key === 'Escape'", $src);
        $this->assertStringContainsString('function areaCentre', $src);
    }

    public function testViewerJsCachesPopoverContentAndDelaysHide(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-js.blade.php');

        $this->assertStringContainsString('contentCache[index] = buildContent(h)', $src);
        $this->assertStringContainsString('content: contentCache[index]', $src);
        $this->assertStringContainsString('setTimeout(hidePopoverNow, 150)', $src);
        $this->assertStringNotContainsString('innerHTML', $src);
    }

    public function testViewerJsSkipsAreasWithEmptyCoords(): void
    {
        $src = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-js.blade.php');

        $this->assertStringContainsString("if (raw.trim() === '') { return; }", $src);
    }

    public function testViewerCssFramesTheSurfaceWithoutResizingTheImage(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../resources/views/partials/viewer-css.blade.php');

        $this->assertStringContainsString('outline: 1px solid #ddd; outline-offset: -1px', $css);
        $this->assertStringContainsString('width: fit-content', $css);
        $this->assertStringContainsString('margin: 0 auto', $css);
        $this->assertStringContainsString('#wm-image { display: block; max-width: 100%; height: auto; }', $css);
    }

    public function testEditorCssButtonRulesExcludeColourSwatchButtons(): void
    {
        $patch = (string) file_get_contents(__DIR__ . '/../../patches/css/0001-standalone-base-styles.patch');

        foreach (explode("\n", $patch) as $line) {
            if (str_contains($line, '!important') || ! preg_match('/\.ui-dialog :is\(\.ui-button, button/', $line)) {
                continue;
            }
            $this->assertStringContainsString(':not(.wm-asset-swatches button)', $line, $line);
        }
        // the !important colour declarations live in rules whose selector excludes the swatches
        $this->assertMatchesRegularExpression('/:not\(\.wm-asset-swatches button\)(:not\(\.ui-selectmenu-button\))?\s*\{\s*\+\s*background: #fff !important;/', $patch);
        $this->assertStringContainsString('.wm-asset-swatches button {', $patch);
        $this->assertStringContainsString('.wm_submit, #wm-colours-save', $patch);
    }

    public function testEditorCssButtonRulesExcludeSelectmenuButtons(): void
    {
        $patch = (string) file_get_contents(__DIR__ . '/../../patches/css/0001-standalone-base-styles.patch');

        $buttonRules = 0;
        foreach (explode("\n", $patch) as $line) {
            if (! preg_match('/\.ui-dialog :is\((\.ui-button, button|\.wm_submit|#node_delete)/', $line)) {
                continue;
            }
            $buttonRules++;
            $this->assertStringContainsString(':not(.ui-selectmenu-button)', $line, $line);
        }
        // normal, hover, size, primary (2), danger (2)
        $this->assertGreaterThanOrEqual(7, $buttonRules);
        // the selectmenu trigger has its own form-control rule with the caret on the right
        $this->assertStringContainsString('.ui-selectmenu-button.ui-button {', $patch);
        $this->assertStringContainsString('.ui-selectmenu-icon.ui-icon {', $patch);
        $this->assertMatchesRegularExpression('/\.ui-selectmenu-icon\.ui-icon \{[^}]*right: 8px;/', $patch);
    }

    public function testEmptyStatesUseInfoAlerts(): void
    {
        $map = $this->makeMap(true, null);
        $this->actingAsUser(['global-read', 'admin']);

        $this->get(route('weathermap.show', $map))->assertOk()
            ->assertSee('alert alert-info', false)
            ->assertSee(route('weathermap.manage.index'), false);
    }

    public function testSafeUrl(): void
    {
        $this->assertSame('https://a/b', WeathermapController::safeUrl('https://a/b'));
        $this->assertSame('/graph?x=1', WeathermapController::safeUrl('/graph?x=1'));
        $this->assertSame('graph/1', WeathermapController::safeUrl('graph/1'));
        foreach (['javascript:x', 'JaVaScRiPt:x', 'data:x', '//evil/x', '\\\\evil', "java\nscript:x", null, 5] as $bad) {
            $this->assertSame('', WeathermapController::safeUrl($bad));
        }
    }
}
