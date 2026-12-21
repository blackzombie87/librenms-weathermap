<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\Engine;

use LibrenmsWeathermap\Engine\EngineContext;
use LibrenmsWeathermap\Engine\MapRenderer;
use LibrenmsWeathermap\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class MapRendererTest extends UnitTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = $this->tempDir();
        EngineContext::$logger = fn (string $m) => null;
        EngineContext::$librenmsReader = null;
    }

    protected function tearDown(): void
    {
        EngineContext::$logger = null;
        EngineContext::$librenmsReader = null;
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string, list<string>}>
     */
    public static function sanitizerCases(): array
    {
        return [
            'empty' => ['', '', []],
            'daemon with value' => ['--daemon unix:/run/rrdcached.sock', '--daemon unix:/run/rrdcached.sock', []],
            'daemon=' => ['--daemon=unix:/run/rrdcached.sock', '--daemon=unix:/run/rrdcached.sock', []],
            'other flags dropped' => ['--daemon=x -s now-1d --slope-mode', '--daemon=x', ['-s', 'now-1d', '--slope-mode']],
            'quote in daemon=' => ['--daemon="a b"', '', ['--daemon="a', 'b"']],
            'quote and backslash' => ["--daemon='x' --daemon=a\\b", '', ["--daemon='x'", '--daemon=a\\b']],
            'daemon value with quote' => ['--daemon "x"', '', ['--daemon', '"x"']],
            'bare --daemon without value' => ['--daemon', '', ['--daemon']],
            'empty daemon=' => ['--daemon=', '', ['--daemon=']],
            'stray positional' => ['--daemon=a /etc/passwd', '--daemon=a', ['/etc/passwd']],
        ];
    }

    /**
     * @param  list<string>  $expectedRejected
     */
    #[DataProvider('sanitizerCases')]
    public function test_sanitize_rrd_options(string $input, string $expected, array $expectedRejected): void
    {
        $this->assertSame($expected, MapRenderer::sanitizeRrdOptions($input, $rejected));
        $this->assertSame($expectedRejected, $rejected);
    }

    private function config(string $links): string
    {
        $path = $this->dir . '/test.conf';
        file_put_contents($path, <<<CONF
WIDTH 400
HEIGHT 200
TITLE unit
FONTDEFINE 100 docs/example/Vera.ttf 10
SCALE DEFAULT 0 100 0 255 0
NODE DEFAULT
	LABELFONT 100
NODE a
	LABEL a
	POSITION 50 100
	INFOURL /device/1
NODE b
	LABEL b
	POSITION 300 100
$links
CONF);

        return $path;
    }

    private function renderer(?string $rrdtool, ?callable $url = null): MapRenderer
    {
        return new MapRenderer(
            rrdtool: $rrdtool,
            rrdDir: $this->dir,
            engineSettings: ['storage_dir' => $this->dir . '/storage'],
            urlBuilder: $url ?? fn (int $id): string => "/g/$id",
        );
    }

    public function test_json_v2_shape_and_hover_data(): void
    {
        EngineContext::$librenmsReader = fn (int $id, string $in, string $out): array => [1000.0, 2000.0, 1_700_000_000];
        $log = [];
        EngineContext::$logger = function (string $m) use (&$log): void {
            $log[] = $m;
        };

        $links = <<<'CONF'
LINK l1
	NODES a b
	TARGET librenms:port:7
	BANDWIDTH 1M
	NOTES hello <b>world</b>
	OVERLIBCAPTION Caption l1
LINK l2
	NODES a b
	TARGET librenms:port:8:IFIN:IFOUT
	BANDWIDTH 1M
	OVERLIBGRAPH /graph.php?id=1 javascript:alert(1)
CONF;
        $out = $this->dir . '/map';
        $result = $this->renderer(null)->render($this->config($links), $out);

        $this->assertSame([], $log);
        $this->assertSame(['title' => 'unit', 'warncount' => 0], $result);
        $json = json_decode((string) file_get_contents("$out.json"), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(2, $json['version']);
        $this->assertSame('unit', $json['title']);
        $this->assertSame(400, $json['width']);
        $this->assertSame(200, $json['height']);
        $this->assertIsInt($json['generated_at']);
        $this->assertSame(0, $json['warncount']);
        $this->assertArrayHasKey('traffic', $json);
        $this->assertSame(['enabled', 'width', 'height', 'regions', 'occlusions'], array_keys($json['traffic']));

        $link1 = array_values(array_filter($json['areas'], fn ($a) => $a['item'] === ['type' => 'link', 'name' => 'l1']));
        $this->assertNotEmpty($link1);
        foreach ($link1 as $area) {
            $this->assertContains($area['shape'], ['poly', 'rect', 'circle']);
            $this->assertMatchesRegularExpression('/^\d+(,\d+)+$/', $area['coords']);
            $this->assertSame(['caption', 'graphs', 'notes', 'width', 'height'], array_keys($area['hover']));
            $this->assertSame('Caption l1', $area['hover']['caption']);
            $this->assertSame(['/g/7'], $area['hover']['graphs'], 'default LibreNMS graph for librenms:port: links');
            $this->assertSame('hello <b>world</b>', $area['hover']['notes'], 'raw text, escaping is the viewer job');
        }

        $link2 = array_values(array_filter($json['areas'], fn ($a) => $a['item']['name'] === 'l2'));
        $this->assertSame(['/graph.php?id=1'], $link2[0]['hover']['graphs'], 'OVERLIBGRAPH wins, unsafe scheme filtered');

        $nodeA = array_values(array_filter($json['areas'], fn ($a) => $a['item'] === ['type' => 'node', 'name' => 'a']));
        $this->assertSame('/device/1', $nodeA[0]['href']);
        $this->assertNull($nodeA[0]['hover']);

        $this->assertFileExists("$out.png");
        $this->assertFileExists("$out.thumb.png");
    }

    public function test_reader_receives_map_default_ds_names(): void
    {
        $calls = [];
        EngineContext::$librenmsReader = function (int $id, string $in, string $out) use (&$calls): array {
            $calls[] = [$id, $in, $out];

            return [0.0, 0.0, 0];
        };

        $this->renderer(null)->render($this->config("LINK l1\n\tNODES a b\n\tTARGET librenms:port:7\n\tBANDWIDTH 1M\nLINK l2\n\tNODES a b\n\tTARGET librenms:port:8:X:Y\n\tBANDWIDTH 1M"), $this->dir . '/m');

        $this->assertSame([[7, 'INOCTETS', 'OUTOCTETS'], [8, 'X', 'Y']], $calls);
    }

    public function test_missing_rrdtool_fails_only_for_plain_rrd_targets(): void
    {
        $plain = $this->config("LINK l1\n\tNODES a b\n\tTARGET /var/rrd/x.rrd\n\tBANDWIDTH 1M");

        try {
            $this->renderer(null)->render($plain, $this->dir . '/m');
            $this->fail('expected exception');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('rrdtool was not found', $e->getMessage());
            $this->assertStringContainsString('/var/rrd/x.rrd', $e->getMessage());
        }

        EngineContext::$librenmsReader = fn () => null;
        $result = $this->renderer(null)->render(
            $this->config("LINK l1\n\tNODES a b\n\tTARGET librenms:port:1\n\tBANDWIDTH 1M"),
            $this->dir . '/m2'
        );
        $this->assertSame('unit', $result['title']);
    }

    public function test_no_rrdtool_means_no_rrdtool_warning_for_librenms_only_maps(): void
    {
        $log = [];
        EngineContext::$logger = function (string $m) use (&$log): void {
            $log[] = $m;
        };
        EngineContext::$librenmsReader = fn () => [1.0, 1.0, 1];

        $result = $this->renderer(null)->render($this->config("LINK l1\n\tNODES a b\n\tTARGET librenms:port:1\n\tBANDWIDTH 1M"), $this->dir . '/m');

        $this->assertSame(0, $result['warncount']);
        $this->assertSame([], array_values(array_filter($log, fn ($m) => str_contains($m, 'RRDTOOL'))));
    }

    public function test_relative_plain_rrd_target_is_warned_about(): void
    {
        $log = [];
        EngineContext::$logger = function (string $m) use (&$log): void {
            $log[] = $m;
        };

        // a fake executable: the engine only checks that it exists
        $rrdtool = $this->dir . '/rrdtool';
        file_put_contents($rrdtool, "#!/bin/sh\nexit 0\n");
        chmod($rrdtool, 0755);

        $result = $this->renderer($rrdtool)->render(
            $this->config("LINK l1\n\tNODES a b\n\tTARGET host/port-id1.rrd\n\tBANDWIDTH 1M"),
            $this->dir . '/m'
        );

        $this->assertGreaterThanOrEqual(1, $result['warncount']);
        $this->assertNotEmpty(array_filter($log, fn ($m) => str_contains($m, 'WMLNMS03')));
    }

    public function test_cwd_error_reporting_and_config_restored_after_render(): void
    {
        $GLOBALS['config'] = ['marker' => 1];
        $cwd = getcwd();
        $reporting = error_reporting();
        EngineContext::$librenmsReader = fn () => null;

        $this->renderer(null)->render($this->config("LINK l1\n\tNODES a b\n\tTARGET librenms:port:1\n\tBANDWIDTH 1M"), $this->dir . '/m');

        $this->assertSame($cwd, getcwd());
        $this->assertSame($reporting, error_reporting());
        $this->assertSame(['marker' => 1], $GLOBALS['config']);
        unset($GLOBALS['config']);
    }

    public function test_images_are_renamed_into_place_and_no_temp_files_remain(): void
    {
        $out = $this->dir . '/map';
        file_put_contents("$out.png", 'OLD');
        file_put_contents("$out.thumb.png", 'OLD');

        $this->renderer(null)->render($this->config(''), $out);

        $this->assertSame('image/png', getimagesize("$out.png")['mime']);
        $this->assertSame('image/png', getimagesize("$out.thumb.png")['mime']);
        $this->assertFileExists("$out.json");
        $this->assertSame(['map.json', 'map.png', 'map.thumb.png'], $this->outputFiles());
    }

    public function test_failed_render_keeps_previous_images_and_leaves_no_temp_files(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $this->markTestSkipped('root ignores directory permissions');
        }

        $outDir = $this->dir . '/out';
        mkdir($outDir);
        $out = $outDir . '/map';
        file_put_contents("$out.png", 'OLD');
        file_put_contents("$out.thumb.png", 'OLD');
        $config = $this->config('');

        chmod($outDir, 0555); // the engine cannot create its temp image here
        set_error_handler(static fn (): bool => true); // imagepng() warns about the permission error
        try {
            $this->renderer(null)->render($config, $out);
            $this->fail('expected a RuntimeException');
        } catch (\RuntimeException) {
        } finally {
            restore_error_handler();
            chmod($outDir, 0755);
        }

        $this->assertSame('OLD', file_get_contents("$out.png"));
        $this->assertSame('OLD', file_get_contents("$out.thumb.png"));
        $this->assertSame(['map.png', 'map.thumb.png'], array_map('basename', glob("$outDir/*")));
    }

    public function test_failed_render_before_drawing_leaves_previous_images(): void
    {
        $out = $this->dir . '/map';
        file_put_contents("$out.png", 'OLD');

        try {
            // plain rrd target without rrdtool: refused before anything is drawn
            $this->renderer(null)->render($this->config("LINK l1\n\tNODES a b\n\tTARGET /x/y.rrd\n"), $out);
            $this->fail('expected a RuntimeException');
        } catch (\RuntimeException) {
        }

        $this->assertSame('OLD', file_get_contents("$out.png"));
        $this->assertSame(['map.png'], $this->outputFiles());
    }

    /**
     * @return list<string>
     */
    private function outputFiles(): array
    {
        return array_values(array_map('basename', array_filter(glob($this->dir . '/map*') ?: [], 'is_file')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function oversizedCases(): array
    {
        return [
            'both sides huge' => ["WIDTH 30000\nHEIGHT 30000\n"],
            'one side over the limit' => ["WIDTH 10001\nHEIGHT 10\n"],
            'pixel count over the limit' => ["WIDTH 6000\nHEIGHT 5000\n"],
        ];
    }

    #[DataProvider('oversizedCases')]
    public function test_oversized_maps_are_refused_before_reading_data_or_drawing(string $size): void
    {
        $path = $this->dir . '/big.conf';
        file_put_contents($path, $size . "TITLE big\n");
        $out = $this->dir . '/bigout';

        foreach ([
            fn () => $this->renderer(null)->render($path, $out),
            fn () => $this->renderer(null)->renderEditorPreview($path, "$out.editor.png"),
        ] as $call) {
            try {
                $call();
                $this->fail('expected a RuntimeException');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('too large', $e->getMessage());
            }
        }
        $this->assertSame([], glob("$out.*"));
    }

    public function test_map_at_the_size_limit_is_accepted(): void
    {
        $path = $this->dir . '/ok.conf';
        file_put_contents($path, "WIDTH 100\nHEIGHT 100\n");

        $this->renderer(null)->renderEditorPreview($path, $this->dir . '/ok.png');

        $this->assertFileExists($this->dir . '/ok.png');
    }
}
