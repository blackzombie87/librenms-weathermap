<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use Illuminate\Support\Facades\View;
use LibrenmsWeathermap\Editor\EditorPage;
use LibrenmsWeathermap\Engine\EngineBoot;
use LibrenmsWeathermap\Http\Controllers\EditorController;
use LibrenmsWeathermap\WeathermapSettings;

/**
 * Lead integration test after merging WP-09 + WP-10: the real controller drives the real EditorPage builder and
 * the real Blade (each WP tested only against a stand-in of the other), plus engine patch 0006.
 */
final class EditorIntegrationTest extends EditorTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // undo the WP-09 test seam: real builder, real plugin views
        $this->app->bind(EditorController::PAGE_BUILDER, fn () => [EditorPage::class, 'data']);
        View::replaceNamespace('weathermap', [dirname(__DIR__, 3) . '/resources/views']);
    }

    public function testRealEditorPageRendersThroughTheController(): void
    {
        $response = $this->get(route('weathermap.editor', ['mapname' => 't.conf'], false))->assertOk();
        $html = (string) $response->getContent();

        $this->assertStringContainsString("id='toolbar'", $html);
        $this->assertStringContainsString("<meta name='csrf-token'", $html);
        $this->assertStringContainsString('window.wmGraphUrlTemplates', $html);
        $this->assertStringContainsString(route('weathermap.editor.asset', ['path' => 'js/editor.js']), $html);
        $this->assertStringNotContainsString('Undefined', $html);

        // action=nothing is the upstream reload target after AJAX saves
        $this->get(route('weathermap.editor', ['mapname' => 't.conf', 'action' => 'nothing'], false))->assertOk();
    }

    public function testNoteDimensionsWorkWithoutPostProcessors(): void
    {
        $config = $this->configPath();
        $dims = EngineBoot::run(function () use ($config) {
            EngineBoot::loadEditorLibraries();
            $map = new \WeatherMap;
            $map->context = 'editor';
            $map->ReadConfig($config);

            return wm_note_effective_dimensions($map);
        }, WeathermapSettings::resolve());

        $this->assertIsArray($dims);
    }
}
