<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Unit;

use LibrenmsWeathermap\Support\ArtisanProcess;
use LibrenmsWeathermap\Tests\UnitTestCase;
use Symfony\Component\Process\PhpExecutableFinder;

final class ArtisanProcessTest extends UnitTestCase
{
    public function testCliSapiUsesPhpBinary(): void
    {
        $this->assertSame('/opt/php/bin/php', ArtisanProcess::phpBinary('cli', '/opt/php/bin/php'));
    }

    public function testNonCliSapiNeverUsesPhpBinary(): void
    {
        $finder = new class extends PhpExecutableFinder
        {
            public function find(bool $includeArgs = true): string|false
            {
                return '/usr/bin/php-cli-found';
            }
        };

        $this->assertSame('/usr/bin/php-cli-found', ArtisanProcess::phpBinary('fpm-fcgi', '/usr/sbin/php-fpm', $finder));
        $this->assertSame('/usr/bin/php-cli-found', ArtisanProcess::phpBinary('apache2handler', '/usr/sbin/apache2', $finder));
    }

    public function testFallsBackToBinDirWhenFinderFails(): void
    {
        $finder = new class extends PhpExecutableFinder
        {
            public function find(bool $includeArgs = true): string|false
            {
                return false;
            }
        };

        $this->assertSame('/usr/local/bin/php', ArtisanProcess::phpBinary('fpm-fcgi', '/usr/sbin/php-fpm', $finder, '/usr/local/bin'));
    }

    public function testEnvironmentIsReducedToAllowList(): void
    {
        $env = ArtisanProcess::minimalEnv([
            'PATH' => '/bin', 'DB_HOST' => 'x', 'LIBRENMS_USER' => 'librenms', 'LC_ALL' => 'C',
            'AWS_SECRET_ACCESS_KEY' => 'nope', 'HTTP_COOKIE' => 'nope',
        ]);

        $this->assertSame('/bin', $env['PATH']);
        $this->assertSame('x', $env['DB_HOST']);
        $this->assertSame('librenms', $env['LIBRENMS_USER']);
        $this->assertSame('C', $env['LC_ALL']);
        $this->assertFalse($env['AWS_SECRET_ACCESS_KEY']);
        $this->assertFalse($env['HTTP_COOKIE']);
    }
}
