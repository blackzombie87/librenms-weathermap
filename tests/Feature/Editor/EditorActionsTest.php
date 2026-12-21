<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use LibrenmsWeathermap\Http\Editor\EditorActions;

final class EditorActionsTest extends EditorTestCase
{
    public function testPageActionsRenderTheBuilderDataThroughTheEditorView(): void
    {
        foreach (['', 'nothing'] as $action) {
            $response = $this->get($this->editorUrl($action));
            $response->assertOk();
            $response->assertSee('EDITOR PAGE t.conf ' . $this->configPath());
        }
    }

    public function testHistoryDirectoryIsCreatedOwnerOnly(): void
    {
        $dir = $this->storage . '/app/weathermap';
        rmdir("$dir/history");
        $old = umask(0);
        try {
            $this->get($this->editorUrl(''))->assertOk();
        } finally {
            umask($old);
        }

        $this->assertSame(0700, fileperms("$dir/history") & 0777);
    }

    public function testPageBuilderExceptionCodeBecomesTheStatus(): void
    {
        foreach ([404, 409, 422] as $code) {
            $this->app->bind(\LibrenmsWeathermap\Http\Controllers\EditorController::PAGE_BUILDER, fn () => function () use ($code): array {
                throw new \RuntimeException('nope', $code);
            });
            $this->get($this->editorUrl(''))->assertStatus($code);
        }
    }

    public function testReadActionsAnswerGet(): void
    {
        $this->get($this->editorUrl('show_config'))->assertOk()->assertSee('TITLE editor-test')
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

        $fetch = $this->get($this->editorUrl('fetch_config', ['item_type' => 'node', 'item_name' => 'a']));
        $fetch->assertOk()->assertSee('NODE a');
        $this->assertStringStartsWith('text/plain', $fetch->headers->get('Content-Type'));

        $this->getJson($this->editorUrl('graphs', ['paged' => 1]))->assertOk()->assertJsonStructure(['items', 'offset', 'next_offset']);
        $this->getJson($this->editorUrl('datasources', ['paged' => 1]))->assertOk()->assertJsonStructure(['items']);
        $this->getJson($this->editorUrl('image_data'))->assertOk()->assertJsonStructure(['images']);
        $colour = $this->getJson($this->editorUrl('colour_data'))->assertOk();
        $colour->assertJsonStructure(['colours', 'revision']);
        $this->assertStringStartsWith('application/json', $colour->headers->get('Content-Type'));
    }

    public function testEveryWriteActionRefusesGetWith405(): void
    {
        $this->assertContains('undo', EditorActions::WRITE);
        foreach (EditorActions::WRITE as $action) {
            $this->get($this->editorUrl($action))->assertStatus(405)->assertHeader('Allow', 'POST');
        }
    }

    public function testUnsupportedAndUnknownActions(): void
    {
        foreach (EditorActions::UNSUPPORTED as $action) {
            $this->get($this->editorUrl($action))->assertNotFound();
            $this->post($this->editorUrl($action))->assertNotFound();
        }
        $this->get($this->editorUrl('bogus'))->assertStatus(400);
    }

    public function testMapNameValidationAndUnknownMap(): void
    {
        $this->get(route('weathermap.editor', ['action' => 'show_config', 'mapname' => '../t.conf'], false))->assertNotFound();
        $this->get(route('weathermap.editor', ['action' => 'show_config', 'mapname' => 'other.conf'], false))->assertNotFound();
        $this->get(route('weathermap.editor', [], false))->assertRedirect(route('weathermap.manage.index'));
    }

    public function testRoutesNeedAdmin(): void
    {
        $this->actingAsUser(['global-read']);
        $this->get($this->editorUrl('show_config'))->assertForbidden();
    }

    public function testSetConfigActionsAnswerEmpty200(): void
    {
        $rev = $this->revision();
        $this->post($this->editorUrl('set_node_config'), ['node_name' => 'a', 'item_configtext' => '', 'config_revision' => $rev])
            ->assertOk()->assertContent('');
        $this->post($this->editorUrl('set_link_config'), ['link_name' => 'a-b', 'item_configtext' => '', 'config_revision' => $this->revision()])
            ->assertOk()->assertContent('');
    }

    public function testStaleRevisionPassesThroughAs409(): void
    {
        $this->post($this->editorUrl('set_map_properties'), [
            'config_revision' => str_repeat('0', 64), 'map_title' => 'x', 'map_width' => 400, 'map_height' => 300, 'map_bgfile' => '--NONE--',
        ])->assertStatus(409);

        // and also when the file changed after the revision was read
        $rev = $this->revision();
        file_put_contents($this->configPath(), self::CONF . "\n# changed\n");
        $this->post($this->editorUrl('set_node_config'), ['node_name' => 'a', 'item_configtext' => '', 'config_revision' => $rev])
            ->assertStatus(409);
        $this->assertStringNotContainsString('TITLE x', (string) file_get_contents($this->configPath()));
    }

    public function testMissingRevisionOnMutationIs409(): void
    {
        $this->post($this->editorUrl('set_map_properties'), ['map_title' => 'x'])->assertStatus(409);
    }

    public function testEngineStatusIsResetBetweenRequests(): void
    {
        $this->post($this->editorUrl('set_map_properties'), ['config_revision' => 'bad'])->assertStatus(409);
        $this->get($this->editorUrl('show_config'))->assertOk();
    }

    public function testSetMapPropertiesWritesAndRefreshesTitleCache(): void
    {
        $this->post($this->editorUrl('set_map_properties'), [
            'config_revision' => $this->revision(), 'map_title' => 'Renamed', 'map_width' => 400, 'map_height' => 300, 'map_bgfile' => '--NONE--',
        ])->assertOk();

        $this->assertStringContainsString('TITLE Renamed', (string) file_get_contents($this->configPath()));
        $this->assertSame('Renamed', $this->map->fresh()->titlecache);
    }

    public function testUndoRedoRoundTrip(): void
    {
        $this->sameBrowserSession();
        $historyId = bin2hex(random_bytes(16));
        $session = ['history_id' => $historyId];

        $status = $this->post($this->editorUrl('history_status'), $session + ['config_revision' => $this->revision()]);
        $status->assertOk();
        $this->assertStringStartsWith('application/json', $status->headers->get('Content-Type'));

        $this->post($this->editorUrl('set_map_properties'), $session + [
            'config_revision' => $this->revision(), 'map_title' => 'Second', 'map_width' => 400, 'map_height' => 300, 'map_bgfile' => '--NONE--',
        ])->assertOk();
        $this->assertStringContainsString('TITLE Second', (string) file_get_contents($this->configPath()));
        $this->assertSame('Second', $this->map->fresh()->titlecache);

        $undo = $this->post($this->editorUrl('history_status'), $session + ['config_revision' => $this->revision()]);
        $undo->assertOk();
        $this->assertSame(1, $undo->json('undo'));
        $this->assertSame(0, $undo->json('redo'));

        $this->post($this->editorUrl('undo'), $session + ['config_revision' => $this->revision()])->assertOk();
        $this->assertStringContainsString('TITLE editor-test', (string) file_get_contents($this->configPath()));
        $this->assertSame('editor-test', $this->map->fresh()->titlecache);

        $this->post($this->editorUrl('redo'), $session + ['config_revision' => $this->revision()])->assertOk();
        $this->assertStringContainsString('TITLE Second', (string) file_get_contents($this->configPath()));
        $this->assertSame('Second', $this->map->fresh()->titlecache);

        $this->assertSame('', session_id(), 'native session id is restored');
        $this->assertNotEmpty(glob($this->storage . '/app/weathermap/history/*.json'));
    }
}
