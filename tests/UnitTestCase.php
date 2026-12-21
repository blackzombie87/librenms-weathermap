<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests;

use PHPUnit\Framework\TestCase as PhpUnitTestCase;

/**
 * Plain PHPUnit base class for tests that need no Laravel application (engine, shim, parsers).
 */
abstract class UnitTestCase extends PhpUnitTestCase
{
    /** @var list<string> */
    private array $tempDirs = [];

    protected function tempDir(): string
    {
        return $this->tempDirs[] = Support::makeTempDir();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempDirs as $dir) {
            Support::removeDir($dir);
        }
        $this->tempDirs = [];
        parent::tearDown();
    }
}
