<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Console;

use Illuminate\Console\Command;
use LibrenmsWeathermap\Engine\MapRenderer;
use LibrenmsWeathermap\Models\WeathermapMap;
use LibrenmsWeathermap\WeathermapSettings;
use Throwable;

/**
 * The one editor preview path (D4): renders the editor preview PNG in a child process of the editor's `draw`
 * action. The file is `outputBasePath() . '.editor.' . {token} . '.png'`; the controller passes a random token per
 * request so concurrent requests never share a file (without a token: `outputBasePath() . '.editor.png'`).
 */
class EditorPreviewCommand extends Command
{
    protected $signature = 'weathermap:editor-preview
        {map : Map id}
        {--selected= : Highlight this item (NODE:name or LINK:name)}
        {--token= : Random hex token (8-32 chars) naming the output file, unique per request}
        {--overlay : Show VIAs (editor setting)}
        {--relative-overlay : Show relative positions (editor setting)}';

    protected $description = 'Render the editor preview image for a map (no data, config only)';

    protected $hidden = true;

    public function handle(): int
    {
        $map = WeathermapMap::findOrFail((int) $this->argument('map'));
        $settings = WeathermapSettings::resolve();

        $token = (string) $this->option('token');
        if ($token !== '' && preg_match('/^[a-f0-9]{8,32}$/D', $token) !== 1) {
            $this->error('Invalid token');

            return self::FAILURE;
        }
        $png = $map->outputBasePath() . '.editor.' . ($token !== '' ? $token . '.' : '') . 'png';

        if (! is_dir(dirname($png))) {
            @mkdir(dirname($png), 0775, true);
        }

        try {
            MapRenderer::fromSettings($settings)->renderEditorPreview(
                $map->configPath(),
                $png,
                (string) $this->option('selected'),
                (bool) $this->option('overlay'),
                (bool) $this->option('relative-overlay'),
            );
        } catch (Throwable $e) {
            @unlink($png);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
