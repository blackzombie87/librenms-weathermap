<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use Illuminate\Http\UploadedFile;

final class EditorImagesAssetsTest extends EditorTestCase
{
    private function png(): UploadedFile
    {
        $path = $this->tempDir() . '/icon.png';
        $im = imagecreatetruecolor(16, 16);
        imagepng($im, $path);

        return new UploadedFile($path, 'My Icon!.png', 'image/png', null, true);
    }

    public function testUploadLandsInTheStorageOverlayAndIsListed(): void
    {
        $response = $this->post($this->editorUrl('upload_image'), [
            'config_revision' => $this->revision(),
            'image_kind' => 'objects',
            'image_file' => $this->png(),
        ]);

        $response->assertOk();
        $this->assertStringStartsWith('application/json', $response->headers->get('Content-Type'));
        $name = $response->json('name');
        $this->assertMatchesRegularExpression('/^My_Icon_-[0-9a-f]{32}\.png$/', $name);
        $this->assertFileExists($this->storage . '/app/weathermap/images/objects/' . $name);
        $this->assertFileDoesNotExist(dirname(__DIR__, 3) . '/weathermap-core/images/objects/' . $name);
        $this->assertContains($name, array_column($response->json('images'), 'name'));

        $this->assertContains($name, array_column($this->get($this->editorUrl('image_data'))->json('images'), 'name'));
        // served through the overlay route
        $this->get(route('weathermap.editor.images', ['path' => "objects/$name"], false))->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        // no extra files land in the engine tree
        $this->assertSame([], glob(dirname(__DIR__, 3) . '/weathermap-core/images/objects/My_Icon*'));
    }

    public function testUploadRejectsNonImagesAndStaleRevision(): void
    {
        $text = $this->tempDir() . '/x.png';
        file_put_contents($text, 'not an image');
        $bad = new UploadedFile($text, 'x.png', 'image/png', null, true);

        $this->post($this->editorUrl('upload_image'), ['config_revision' => $this->revision(), 'image_kind' => 'objects', 'image_file' => $bad])
            ->assertStatus(400)->assertJsonStructure(['error']);
        $this->post($this->editorUrl('upload_image'), ['config_revision' => 'stale', 'image_kind' => 'objects', 'image_file' => $this->png()])
            ->assertStatus(409);
        $this->post($this->editorUrl('upload_image'), ['config_revision' => $this->revision(), 'image_kind' => 'weird', 'image_file' => $this->png()])
            ->assertStatus(400);
        $this->assertSame([], glob($this->storage . '/app/weathermap/images/objects/*'));
    }

    public function testDeleteImage(): void
    {
        $name = $this->post($this->editorUrl('upload_image'), ['config_revision' => $this->revision(), 'image_kind' => 'objects', 'image_file' => $this->png()])->json('name');

        $this->post($this->editorUrl('delete_image'), ['config_revision' => $this->revision(), 'image_kind' => 'objects', 'image_name' => $name])->assertOk();
        $this->assertFileDoesNotExist($this->storage . '/app/weathermap/images/objects/' . $name);
        $this->post($this->editorUrl('delete_image'), ['config_revision' => $this->revision(), 'image_kind' => 'objects', 'image_name' => '../x.png'])->assertStatus(400);
    }

    public function testAssetRouteServesAllowedFilesWithNosniff(): void
    {
        $js = $this->get(route('weathermap.editor.asset', ['path' => 'js/editor.js'], false));
        $js->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('application/javascript', $js->baseResponse->headers->get('Content-Type'));
        $this->assertStringStartsWith('text/css', $this->get(route('weathermap.editor.asset', ['path' => 'css/editor.css'], false))->baseResponse->headers->get('Content-Type'));
        $this->get(route('weathermap.editor.asset', ['path' => 'jquery-ui/jquery-ui.min.js'], false))->assertOk();
        $this->get(route('weathermap.editor.asset', ['path' => 'jquery-ui/images/ui-icons_777777_256x240.png'], false))->assertOk()
            ->assertHeader('Content-Type', 'image/png');
        $this->get(route('weathermap.editor.images', ['path' => 'icons/cross.png'], false))->assertOk();
        $this->get(route('weathermap.editor.js', ['file' => 'editor.history.worker.js'], false))->assertOk();
    }

    public function testAssetRoutesRefuseTraversalAndOtherFiles(): void
    {
        foreach ([
            'js/../setup.php', '../composer.json', 'js/%2e%2e/setup.php', 'js/..%2fsetup.php', 'lib/WeatherMap.class.php',
            'js/', 'js', 'jquery-ui/../../composer.json', 'images/index.php', 'js/nope.js', 'js%5C..%5Csetup.php', 'jquery-ui/..',
        ] as $path) {
            $this->get('/plugin/weathermap/editor-asset/' . $path)->assertNotFound();
        }
        $this->get('/plugin/weathermap/images/../setup.php')->assertNotFound();
        $this->get('/plugin/weathermap/images/objects/..%2f..%2fx.png')->assertNotFound();
        $this->get('/plugin/weathermap/js/editor.js')->assertNotFound();
        $this->get('/plugin/weathermap/js/..%2feditor.js')->assertNotFound();
    }

    public function testAssetRoutesNeedAdmin(): void
    {
        $this->actingAsUser(['global-read']);
        $this->get(route('weathermap.editor.asset', ['path' => 'js/editor.js'], false))->assertForbidden();
        $this->get(route('weathermap.editor.js', ['file' => 'editor.history.worker.js'], false))->assertForbidden();
    }
}
