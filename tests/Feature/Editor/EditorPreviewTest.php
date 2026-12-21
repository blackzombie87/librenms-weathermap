<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature\Editor;

use Illuminate\Support\Facades\Artisan;
use LibrenmsWeathermap\Http\Controllers\ManagementController;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

final class EditorPreviewTest extends EditorTestCase
{
    private const PNG_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABBAEAHnOcQAAAAABJRU5ErkJggg==';

    public function testCommandWritesTokenNamedPngAndPrintsNoSize(): void
    {
        $exit = Artisan::call('weathermap:editor-preview', [
            'map' => $this->map->id, '--selected' => 'NODE:a', '--token' => 'abcdef0123456789',
        ]);
        $output = Artisan::output();

        $this->assertSame(0, $exit, $output);
        $png = $this->map->outputBasePath() . '.editor.abcdef0123456789.png';
        $this->assertFileExists($png);
        $this->assertStringStartsWith($this->storage . '/app/weathermap/output/', $png);
        $this->assertSame('image/png', getimagesize($png)['mime']);
        $this->assertStringNotContainsString('width', $output, 'the logical size output was removed');
        // C5: nothing is written into the engine tree
        $this->assertFileDoesNotExist(dirname(__DIR__, 3) . '/weathermap-core/null');
    }

    public function testCommandRejectsAnInvalidToken(): void
    {
        $this->assertSame(1, Artisan::call('weathermap:editor-preview', ['map' => $this->map->id, '--token' => '../x']));
        $this->assertSame([], glob($this->storage . '/app/weathermap/output/*'));
    }

    public function testCommandFailsForUnreadableConfig(): void
    {
        unlink($this->configPath());

        $this->assertSame(1, Artisan::call('weathermap:editor-preview', ['map' => $this->map->id]));
    }

    /** upstream drawMap() passes the editor cookie's "show VIAs" / "show relative" settings to DrawMap() */
    public function testCommandOverlayOptionsChangeTheImage(): void
    {
        // a fixed TIMEPOS text: the default "Created: ... %H:%M:%S" stamp would differ when a second boundary
        // falls between two renders and make the determinism check below flaky
        file_put_contents($this->configPath(), "TIMEPOS 0 10 fixed stamp\n" . str_replace(
            "NODES a b\n",
            "NODES a b\n\tVIA 175 200\n",
            (string) file_get_contents($this->configPath())
        ));

        $render = function (array $options): string {
            $token = bin2hex(random_bytes(4));
            $this->assertSame(0, Artisan::call('weathermap:editor-preview', ['map' => $this->map->id, '--token' => $token] + $options));

            return (string) file_get_contents($this->map->outputBasePath() . ".editor.$token.png");
        };

        $plain = $render([]);
        $this->assertNotSame($plain, $render(['--overlay' => true]), '--overlay draws the VIA markers');
        $this->assertSame($plain, $render([]), 'rendering is deterministic');
    }

    /**
     * `draw` runs the command in a child `php` process (ArtisanProcess). The child here is a stand-in artisan
     * script in a temporary base path: it records its arguments and writes the PNG like the real command.
     */
    private function fakeArtisan(string $body): string
    {
        $base = $this->tempDir();
        file_put_contents($base . '/artisan', "<?php\n" . $body);
        $this->app->setBasePath($base);

        return $base;
    }

    private function writePngSnippet(): string
    {
        return sprintf(<<<'PHP'
            file_put_contents(%s . '.editor.' . substr($argv[3], 8) . '.png', base64_decode('%s'));
            PHP, var_export($this->map->outputBasePath(), true), self::PNG_B64);
    }

    public function testDrawRunsTheCommandInAChildPhpServesThePngAndDeletesIt(): void
    {
        $base = $this->fakeArtisan(sprintf(<<<'PHP'
            if (PHP_SAPI !== 'cli' || $argv[1] !== 'weathermap:editor-preview' || $argv[2] !== '%d'
                || ! preg_match('/^--token=[a-f0-9]{16}$/', $argv[3]) || $argv[4] !== '--selected=NODE:a') { fwrite(STDERR, 'bad args'); exit(2); }
            %s
            PHP, $this->map->id, $this->writePngSnippet()));

        $response = $this->get($this->editorUrl('draw', ['selected' => 'NODE:a']));

        $response->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertNull($response->headers->get('X-Weathermap-Width'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame(base64_decode(self::PNG_B64), $response->getFile()->getContent());
        // the response (and its deleteFileAfterSend) is only sent by a real server, so send it here
        ob_start();
        $response->baseResponse->sendContent();
        ob_end_clean();
        $this->assertSame([], glob($this->map->outputBasePath() . '.editor*'), 'per-request file is removed after sending');
        unset($base);
    }

    public function testEachDrawRequestUsesItsOwnFile(): void
    {
        $this->fakeArtisan('file_put_contents(' . var_export($this->storage . '/tokens', true) . ', $argv[3] . "\n", FILE_APPEND);' . $this->writePngSnippet());

        $this->get($this->editorUrl('draw'))->assertOk();
        $this->get($this->editorUrl('draw'))->assertOk();

        $tokens = array_filter(explode("\n", (string) file_get_contents($this->storage . '/tokens')));
        $this->assertCount(2, $tokens);
        $this->assertCount(2, array_unique($tokens));
    }

    public function testDrawPassesTheEditorCookieSettingsAsOptions(): void
    {
        $this->fakeArtisan('file_put_contents(' . var_export($this->storage . '/args', true) . ', json_encode(array_slice($argv, 4)));' . $this->writePngSnippet());

        $this->withCookie('wmeditor', '1:1:0')->get($this->editorUrl('draw'))->assertOk();
        $this->assertSame(['--overlay', '--relative-overlay', '--no-interaction'], json_decode((string) file_get_contents($this->storage . '/args'), true));

        $this->withCookie('wmeditor', '0:1:0')->get($this->editorUrl('draw'))->assertOk();
        $this->assertSame(['--relative-overlay', '--no-interaction'], json_decode((string) file_get_contents($this->storage . '/args'), true));

        $this->withCookie('wmeditor', '0:0:0')->get($this->editorUrl('draw'))->assertOk();
        $this->assertSame(['--no-interaction'], json_decode((string) file_get_contents($this->storage . '/args'), true));
    }

    public function testDrawFailureAnswers500(): void
    {
        $this->fakeArtisan('fwrite(STDERR, "boom"); exit(1);');

        $this->get($this->editorUrl('draw'))->assertStatus(500);
    }

    public function testDrawTimeoutAnswers500InsteadOfThrowing(): void
    {
        // ArtisanProcess::run() throws ProcessTimedOutException when the child outlives its timeout
        $this->app->instance(ManagementController::RUNNER_BINDING, function (array $args): never {
            throw new ProcessTimedOutException(new Process(['x'], null, null, null, 1), ProcessTimedOutException::TYPE_GENERAL);
        });

        $this->get($this->editorUrl('draw'))->assertStatus(500)->assertSee('Editor preview failed.');
        $this->assertSame([], glob($this->map->outputBasePath() . '.editor*'));
    }

    public function testDrawDropsMalformedSelectedValue(): void
    {
        $this->fakeArtisan('file_put_contents(' . var_export($this->storage . '/args', true) . ', json_encode($argv));');

        // child writes no PNG, so 500; the point is that no extra argument was passed
        $this->get($this->editorUrl('draw', ['selected' => "evil\nINJECT"]))->assertStatus(500);
        $this->assertStringNotContainsString('INJECT', (string) file_get_contents($this->storage . '/args'));
        $this->assertSame([], glob($this->map->outputBasePath() . '.editor*'));
    }

    public function testNonStringParametersAreClientErrorsNotServerErrors(): void
    {
        $this->get(route('weathermap.editor', ['action' => 'draw', 'mapname' => ['x']], false))->assertNotFound();
        $this->get(route('weathermap.editor', ['action' => ['x'], 'mapname' => 't.conf'], false))->assertStatus(400);

        // an array `selected` is dropped like an invalid one (the child still runs, so a failing child gives 500)
        $this->fakeArtisan('file_put_contents(' . var_export($this->storage . '/args', true) . ', json_encode($argv));');
        $this->get(route('weathermap.editor', ['action' => 'draw', 'mapname' => 't.conf', 'selected' => ['NODE:a']], false))->assertStatus(500);
        $this->assertStringNotContainsString('--selected', (string) file_get_contents($this->storage . '/args'));
    }
}
