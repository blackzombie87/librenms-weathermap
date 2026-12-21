<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests;

final class Support
{
    public static function repoRoot(): string
    {
        return dirname(__DIR__);
    }

    /**
     * Load the Cacti function shims (WP-06) once, if the file exists.
     */
    public static function loadShim(): void
    {
        require_once self::repoRoot() . '/src/Engine/cacti-shim.php';
    }

    /**
     * Fresh scratch directory under the system temp dir (caller removes it, or use TestCase::tempDir()).
     */
    public static function makeTempDir(string $prefix = 'wm-test-'): string
    {
        $dir = sys_get_temp_dir() . '/' . $prefix . bin2hex(random_bytes(6));
        mkdir($dir, 0777, true);

        return $dir;
    }

    public static function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() && ! $f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        }
        rmdir($dir);
    }
}
