<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit;

use LibrenmsWeathermap\Engine\EngineContext;
use LibrenmsWeathermap\Tests\Support;
use LibrenmsWeathermap\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;

/**
 * WP-06: Cacti shim completion.
 */
final class ShimTest extends UnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Support::loadShim();
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['librenms_weathermap_snmp_disabled']);
        EngineContext::$logger = null;
        parent::tearDown();
    }

    public function testPollerVerbosityConstantsHaveCactiValues(): void
    {
        $this->assertSame(0, POLLER_VERBOSITY_NONE);
        $this->assertSame(1, POLLER_VERBOSITY_LOW);
        $this->assertSame(2, POLLER_VERBOSITY_MEDIUM);
        $this->assertSame(3, POLLER_VERBOSITY_HIGH);
        $this->assertSame(4, POLLER_VERBOSITY_DEBUG);
        $this->assertSame(5, POLLER_VERBOSITY_DEVDBG);
    }

    public function testWmGettextDropsDomainAndFormatsWithoutEscaping(): void
    {
        $this->assertSame('Hello <b>', wm__('Hello <b>', 'weathermap'));
        $this->assertSame('Scale foo & bar', wm__('Scale %s & bar', 'foo', 'weathermap'));
        $this->assertSame('1 of <2>', wm__('%d of %s', 1, '<2>', 'weathermap'));
        $this->assertSame('plain', wm__('plain'));
    }

    public function testEscWrapperEscapes(): void
    {
        $this->assertSame('a &lt;b&gt; &amp; c', __esc('a <b> & %s', 'c', 'weathermap'));
        $this->assertSame('&lt;x&gt;', __esc('<x>', 'weathermap'));
    }

    public function testDeadShimsRemovedAndNumericVersionNotInShim(): void
    {
        $src = (string) file_get_contents(Support::repoRoot() . '/src/Engine/cacti-shim.php');
        $this->assertStringNotContainsString("function_exists('set_config_option')", $src);
        $this->assertStringNotContainsString("function_exists('plugin_weathermap_numeric_version')", $src);
        $this->assertFalse(function_exists('set_config_option'));
        // set_config_option has no caller in the generated tree
        $hits = shell_exec('grep -rl set_config_option ' . escapeshellarg(Support::repoRoot() . '/weathermap-core') . ' 2>/dev/null');
        $this->assertSame('', trim((string) $hits));
        // cacti_cookie_set stays: editor.actions.php calls it
        $this->assertTrue(function_exists('cacti_cookie_set'));
        $this->assertStringContainsString('cacti_cookie_set(', (string) file_get_contents(Support::repoRoot() . '/weathermap-core/lib/editor.actions.php'));
    }

    public function testSnmpGetWithoutExtensionLogsOnceAndReturnsU(): void
    {
        $GLOBALS['librenms_weathermap_snmp_disabled'] = true;
        $log = [];
        EngineContext::$logger = function (string $m) use (&$log): void {
            $log[] = $m;
        };

        $this->assertSame('U', cacti_snmp_get('192.0.2.1', 'public', '1.3.6.1.2.1.1.3.0', '2', '', '', '', '', '', '', '', 1000, 2));
        $this->assertSame('U', cacti_snmp_get('192.0.2.1', '', '1.3.6.1.2.1.1.3.0', 3, 'u', 'a', 'SHA', 'p', 'AES', '', 161, 1000, 2));
        $this->assertLessThanOrEqual(1, count($log));
    }

    public function testSnmpGetWithExtensionAndUnreachableHostReturnsU(): void
    {
        if (! function_exists('snmp2_get')) {
            $this->markTestSkipped('ext-snmp not loaded');
        }
        // 192.0.2.0/24 is TEST-NET-1; port 1 on localhost refuses/ignores. Tiny timeout, no retries.
        $this->assertSame('U', cacti_snmp_get('127.0.0.1', 'public', '1.3.6.1.2.1.1.3.0', '2', '', '', '', '', '', '', 1, 50, 0));
        $this->assertSame('U', cacti_snmp_get('127.0.0.1', '', '1.3.6.1.2.1.1.3.0', '3', 'user', '', '', '', '', '', 1, 50, 0));
    }

    /**
     * @return array{0: string, 1: string} [coreDir, tmpDir]
     */
    private function bootEngine(): array
    {
        $core = Support::repoRoot() . '/weathermap-core';
        $tmp = $this->tempDir();
        $GLOBALS['config'] = [
            'url_path' => '/',
            'rra_path' => $tmp,
            'base_path' => $core,
            'wm_configs_dir' => $tmp,
            'wm_image_roots' => [$core],
            'wm_upload_dir' => $tmp,
            'wm_history_dir' => $tmp,
            'wm_fping' => '',
        ];
        librenms_weathermap_load_engine($core);
        chdir($core);

        return [$core, $tmp];
    }

    /**
     * @return array<string, mixed>
     */
    private function renderMap(string $tmp, string $conf, string $rrdtool = ''): array
    {
        $file = $tmp . '/test.conf';
        file_put_contents($file, $conf);
        $log = [];
        EngineContext::$logger = function (string $m) use (&$log): void {
            $log[] = $m;
        };

        $map = new \WeatherMap;
        $map->context = 'cli';
        $map->rrdtool = $rrdtool;
        $this->assertNotFalse($map->ReadConfig($file));
        $map->ReadData();
        $png = $tmp . '/out.png';
        $map->DrawMap($png, '', 250);

        return ['map' => $map, 'png' => $png, 'log' => $log];
    }

    private const SNMP_MAP = <<<'CONF'
WIDTH 300
HEIGHT 200
SCALE DEFAULT 0 100 0 255 0
NODE a
	POSITION 50 100
NODE b
	POSITION 250 100
LINK a-b
	NODES a b
	TARGET snmp2c:public:192.0.2.1:1.3.6.1.2.1.2.2.1.10.1:1.3.6.1.2.1.2.2.1.16.1
	BANDWIDTH 1M

CONF;

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSnmp2cMapRendersWithoutExtension(): void
    {
        [$core, $tmp] = $this->bootEngine();
        $GLOBALS['librenms_weathermap_snmp_disabled'] = true;
        $r = $this->renderMap($tmp, self::SNMP_MAP);
        $this->assertFileExists($r['png']);
        $this->assertGreaterThan(0, filesize($r['png']));
        $this->assertNotEmpty($r['log'], 'missing ext-snmp is logged');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSnmp2cMapRendersWithExtension(): void
    {
        if (! function_exists('snmp2_get')) {
            $this->markTestSkipped('ext-snmp not loaded');
        }
        [$core, $tmp] = $this->bootEngine();
        $conf = "SET snmp_timeout 50000\nSET snmp_retries 0\n" . self::SNMP_MAP;
        $r = $this->renderMap($tmp, $conf);
        $this->assertFileExists($r['png']);
        $this->assertGreaterThan(0, filesize($r['png']));
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testRrdOptionsWithQuotesNoLongerFatal(): void
    {
        [$core, $tmp] = $this->bootEngine();
        $fake = $tmp . '/rrdtool';
        file_put_contents($fake, "#!/bin/sh\nexit 0\n");
        chmod($fake, 0755);
        $rrd = $tmp . '/port.rrd';
        touch($rrd);

        $conf = "WIDTH 300\nHEIGHT 200\nSET rrd_options \"--daemon 'x'\"\nSCALE DEFAULT 0 100 0 255 0\n"
            . "NODE a\n\tPOSITION 50 100\nNODE b\n\tPOSITION 250 100\n"
            . "LINK a-b\n\tNODES a b\n\tTARGET $rrd:in:out\n\tBANDWIDTH 1M\n";
        $r = $this->renderMap($tmp, $conf, $fake);

        $this->assertFileExists($r['png']);
        $this->assertNotEmpty(array_filter($r['log'], static fn ($m) => str_contains($m, 'rrd_options')), 'rejection was logged via cacti_log');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLoadersAreIdempotentSilentAndDeclareGlobals(): void
    {
        $core = Support::repoRoot() . '/weathermap-core';
        $cwd = getcwd();
        $before = $GLOBALS['config'] ?? null;
        $level = error_reporting(E_ALL & ~E_DEPRECATED);

        ob_start();
        librenms_weathermap_load_editor($core);
        librenms_weathermap_load_editor($core);
        librenms_weathermap_load_engine($core);
        $out = ob_get_clean();

        $this->assertSame('', $out, 'loaders produce no output');
        $this->assertSame($cwd, getcwd(), 'no chdir');
        $this->assertSame($before, $GLOBALS['config'] ?? null, 'no $config writes');
        $this->assertSame(E_ALL, error_reporting(), 'upstream WeatherMap.class.php:76 sets E_ALL; EngineBoot must restore (reported)');
        error_reporting($level);

        foreach (['weathermap_debugging', 'weathermap_map', 'weathermap_warncount', 'weathemap_lazycounter', 'WM_config_keywords2', 'weathermap_debug_suppress', 'weathermap_error_suppress'] as $var) {
            $this->assertArrayHasKey($var, $GLOBALS, "\$$var is in true global scope");
        }
        $this->assertTrue(function_exists('plugin_weathermap_numeric_version'));
        $this->assertTrue(class_exists(\WeatherMap::class, false));
        $this->assertTrue(function_exists('display_graphs'));
        $this->assertTrue(function_exists('wm_editor_read_config'));
    }

    public function testScanUndefinedReportsZeroReachable(): void
    {
        $script = escapeshellarg(Support::repoRoot() . '/scripts/scan-undefined.php');
        exec(escapeshellarg(PHP_BINARY) . " $script 2>&1", $out, $code);
        $this->assertSame(0, $code, implode("\n", $out));
        $this->assertStringContainsString('Reachable and undefined: 0', implode("\n", $out));
    }
}
