<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\Editor;

use LibrenmsWeathermap\Http\Editor\ActionRunner;
use LibrenmsWeathermap\Tests\UnitTestCase;

final class EditorControllerSourceTest extends UnitTestCase
{
    /** D1: dead upstream functions must never be called by the editor backend. */
    public function testNoDeadUpstreamFunctionIsReferenced(): void
    {
        $forbidden = ['show_editor_startpage', 'display_graphs', 'display_datasources', 'drawMap', 'showConfig',
            'newMap', 'newMapCopy', 'fixMapBackgroundAndImages', 'getMapAreaData', 'displayFontSamples'];
        $files = array_merge(
            [dirname(__DIR__, 3) . '/src/Http/Controllers/EditorController.php', dirname(__DIR__, 3) . '/src/Http/Controllers/EditorAssetController.php'],
            glob(dirname(__DIR__, 3) . '/src/Http/Editor/*.php'),
        );

        foreach ($files as $file) {
            $source = (string) file_get_contents($file);
            // strip comments: they may name the functions to explain why they are avoided
            $code = '';
            foreach (token_get_all($source) as $token) {
                if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                $code .= is_array($token) ? $token[1] : $token;
            }
            foreach ($forbidden as $name) {
                $this->assertDoesNotMatchRegularExpression('/\b' . $name . '\b/', $code, basename($file) . " references $name");
            }
            $this->assertDoesNotMatchRegularExpression('/\bDrawMap\b|weathermap-core\/null|\bexit\b|\bdie\b/', $code, basename($file));
        }
    }

    public function testContentTypeFromEngineHeaders(): void
    {
        $this->assertSame('application/json', ActionRunner::contentType(['X-A: b', 'Content-Type: application/json'], 'show_config'));
        $this->assertSame('image/png', ActionRunner::contentType(['content-type:  image/png '], 'draw'));
        // last header wins like PHP's header() replace semantics
        $this->assertSame('text/plain', ActionRunner::contentType(['Content-Type: text/html', 'Content-Type: text/plain'], 'x'));
    }

    public function testContentTypeFallbackWhenHeadersAreUnavailableUnderCli(): void
    {
        $this->assertSame('application/json', ActionRunner::contentType([], 'undo'));
        $this->assertSame('application/json', ActionRunner::contentType([], 'colour_data'));
        $this->assertSame('text/plain; charset=UTF-8', ActionRunner::contentType([], 'fetch_config'));
        $this->assertNull(ActionRunner::contentType([], 'move_node'));
    }
}
