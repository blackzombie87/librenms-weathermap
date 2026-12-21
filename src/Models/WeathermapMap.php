<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Models;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LibrenmsWeathermap\WeathermapSettings;

/**
 * @property int $id
 * @property string $configfile basename of the .conf inside configs_dir
 * @property string|null $titlecache
 * @property bool $active
 * @property int $sortorder
 * @property \Illuminate\Support\Carbon|null $last_rendered_at
 * @property float|null $render_duration
 * @property int $warncount
 * @property string|null $last_error
 */
class WeathermapMap extends Model
{
    protected $table = 'weathermap_maps';

    protected $fillable = ['configfile', 'titlecache', 'active', 'sortorder'];

    protected $casts = [
        'active' => 'boolean',
        'last_rendered_at' => 'datetime',
        'render_duration' => 'float',
    ];

    /** Allowed config file names (S2). Also used for upload and create. */
    public const CONFIG_NAME_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._-]*\.conf$/';

    /**
     * Reduce a client or database supplied name to a safe config file name, or null.
     */
    public static function sanitizeConfigName(?string $name): ?string
    {
        $base = basename((string) $name);

        return $base === (string) $name && preg_match(self::CONFIG_NAME_PATTERN, $base) === 1 ? $base : null;
    }

    public function hasValidConfigName(): bool
    {
        return self::sanitizeConfigName($this->configfile) !== null;
    }

    /**
     * Absolute path of the config file inside configs_dir.
     *
     * @throws InvalidArgumentException when the stored name is not a plain .conf file name (S2)
     */
    public function configPath(): string
    {
        $name = self::sanitizeConfigName($this->configfile);

        if ($name === null) {
            throw new InvalidArgumentException('Invalid weathermap config file name');
        }

        return rtrim(WeathermapSettings::resolve()['configs_dir'], '/') . '/' . $name;
    }

    /**
     * All files rendered or generated for this map (C4): image, thumbnail, JSON, editor preview.
     *
     * @return list<string>
     */
    public function outputPaths(): array
    {
        $base = $this->outputBasePath();

        return array_map(fn (string $suffix): string => $base . $suffix, ['.png', '.thumb.png', '.json', '.editor.png']);
    }

    /**
     * Leftovers that are not part of {@see outputPaths()}: per-request editor previews
     * (`map-{id}.editor.{token}.png`) and temp files of an interrupted render (`map-{id}.tmp*.png`,
     * `map-{id}.thumb.tmp*.png`, `map-{id}.json.tmp*`).
     *
     * @return list<string>
     */
    public function strayOutputPaths(): array
    {
        // the id is an integer, so the pattern contains no glob metacharacters from user input
        $base = $this->outputBasePath();
        $found = [];
        foreach (['.editor.*.png', '.tmp*.png', '.thumb.tmp*.png', '.json.tmp*'] as $pattern) {
            $found = array_merge($found, glob($base . $pattern) ?: []);
        }

        return array_values(array_unique($found));
    }

    public function outputBasePath(): string
    {
        return rtrim(WeathermapSettings::resolve()['output_dir'], '/') . '/map-' . $this->id;
    }

    public function title(): string
    {
        return $this->titlecache ?: $this->configfile;
    }
}
