<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit\EnginePatches;

/**
 * B17: wm_warn reaches cacti_log (EngineContext::$logger) even in the editor, where show_editor_startpage() exists.
 */
final class WmWarnTest extends EnginePatchesTestCase
{
    public function testWarningsReachTheLoggerWhenEditorMarkerIsDefined(): void
    {
        if (! function_exists('show_editor_startpage')) {
            eval('function show_editor_startpage() {}');
        }
        $this->assertTrue(function_exists('show_editor_startpage'));

        wm_warn('editor says hi [WMTEST01]');
        wm_warn('just a notice', true);

        $this->assertSame(['WARNING: editor says hi [WMTEST01]', 'just a notice'], $this->logged);
        $this->assertSame(1, $GLOBALS['weathermap_warncount']);
    }
}
