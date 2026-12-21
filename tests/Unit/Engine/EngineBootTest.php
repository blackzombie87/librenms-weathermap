<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\Engine;

use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Tests\UnitTestCase;

class EngineBootTest extends UnitTestCase
{
    /** @var array<string, mixed> */
    private array $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = [
            'storage_dir' => '/var/lib/wm',
            'rrd_dir' => '/opt/librenms/rrd',
            'fping' => '/usr/bin/fping',
        ];
    }

    public function test_engine_config_has_contract_a3_keys(): void
    {
        $config = EngineBoot::engineConfig($this->settings);
        $core = EngineBoot::corePath();

        $this->assertSame('/', $config['url_path']);
        $this->assertSame('/opt/librenms/rrd', $config['rra_path']);
        $this->assertSame($core, $config['base_path']);
        $this->assertSame('/var/lib/wm/configs', $config['wm_configs_dir']);
        $this->assertSame([$core, '/var/lib/wm'], $config['wm_image_roots']);
        $this->assertSame('/var/lib/wm', $config['wm_upload_dir']);
        $this->assertSame('/var/lib/wm/history', $config['wm_history_dir']);
        $this->assertSame('/usr/bin/fping', $config['wm_fping']);
        $this->assertSame('', EngineBoot::engineConfig([...$this->settings, 'fping' => null])['wm_fping']);
    }

    public function test_run_sets_globals_and_cwd_then_restores_everything(): void
    {
        $GLOBALS['config'] = ['librenms_key' => 'keep', 'rra_path' => 'old'];
        $cwd = getcwd();
        $reporting = error_reporting(E_ALL & ~E_DEPRECATED);

        $seen = EngineBoot::run(fn () => [
            'cwd' => getcwd(),
            'config' => $GLOBALS['config'],
            'extra' => $GLOBALS['wm_test_extra'] ?? null,
        ], $this->settings, ['wm_test_extra' => 'x']);

        $this->assertSame(realpath(EngineBoot::corePath()), realpath($seen['cwd']));
        $this->assertSame('/opt/librenms/rrd', $seen['config']['rra_path']);
        $this->assertSame('keep', $seen['config']['librenms_key'], 'previous config keys are merged, not replaced');
        $this->assertSame('x', $seen['extra']);

        $this->assertSame($cwd, getcwd());
        $this->assertSame(['librenms_key' => 'keep', 'rra_path' => 'old'], $GLOBALS['config']);
        $this->assertSame(E_ALL & ~E_DEPRECATED, error_reporting(), 'the engine raises error_reporting to E_ALL on load');
        $this->assertArrayNotHasKey('wm_test_extra', $GLOBALS);

        error_reporting($reporting);
        unset($GLOBALS['config']);
    }

    public function test_run_unsets_config_that_did_not_exist_and_restores_after_exception(): void
    {
        unset($GLOBALS['config']);
        $cwd = getcwd();
        $reporting = error_reporting();

        try {
            EngineBoot::run(function (): void {
                error_reporting(0);
                throw new \RuntimeException('boom');
            }, $this->settings);
            $this->fail('exception expected');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $this->assertArrayNotHasKey('config', $GLOBALS);
        $this->assertSame($cwd, getcwd());
        $this->assertSame($reporting, error_reporting());
    }

    public function test_engine_is_loaded_once_and_classes_exist(): void
    {
        EngineBoot::run(fn () => null, $this->settings);
        EngineBoot::run(fn () => null, $this->settings);

        $this->assertTrue(class_exists(\WeatherMap::class, false));
        $this->assertTrue(function_exists('librenms_weathermap_load_engine'));
    }
}
