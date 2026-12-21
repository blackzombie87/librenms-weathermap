<?php

declare(strict_types=1);

namespace LibreNMS\RRD;

use App\Facades\LibrenmsConfig;
use LibreNMS\Data\Store\Rrd;

final readonly class RrdPath implements \Stringable
{
    private function __construct(private string $relativePath)
    {
    }

    /**
     * Easy way to start a new instance
     */
    public static function make(string $hostname, string $filename = ''): RrdPath
    {
        return self::fromParts(trim($hostname, '[]'), $filename);
    }

    /**
     * Sanitize each path component and join them, skipping empty components
     */
    private static function fromParts(string ...$parts): RrdPath
    {
        $parts = array_filter($parts, fn (string $part): bool => $part !== '');

        return new RrdPath(implode(DIRECTORY_SEPARATOR, array_map(Rrd::safeName(...), $parts)));
    }

    public function relativePath(): string
    {
        return $this->relativePath;
    }

    public function fullPath(): string
    {
        return LibrenmsConfig::get('rrd_dir') . DIRECTORY_SEPARATOR . $this->relativePath;
    }

    /**
     * The path relative to the rrd directory, backends resolve it from there
     */
    public function __toString(): string
    {
        return $this->relativePath;
    }
}
