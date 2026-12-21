<?php

declare(strict_types=1);

namespace LibreNMS\Util;

/**
 * Test stub of the binary locator. Real class resolves via PATH/config; here set paths with set().
 */
class Binaries
{
    /** @var array<string, string|null> */
    private array $paths = [];

    public function set(string $binary, ?string $path): void
    {
        $this->paths[$binary] = $path;
    }

    /**
     * Full path to the binary, or just the name if it was not found
     */
    public function path(string $binary): string
    {
        return $this->find($binary) ?? $binary;
    }

    /**
     * Full path to the binary, or null if it was not found
     */
    public function find(string $binary): ?string
    {
        return $this->paths[$binary] ?? null;
    }
}
