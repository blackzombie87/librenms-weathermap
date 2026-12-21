<?php

declare(strict_types=1);

namespace LibrenmsWeathermap\Tests\Feature;

use LibrenmsWeathermap\Support\ArtisanProcess;
use LibrenmsWeathermap\Tests\TestCase;

final class ArtisanProcessRunTest extends TestCase
{
    public function testRunsBasePathArtisanWithMinimalEnvironment(): void
    {
        $base = $this->tempDir();
        file_put_contents($base . '/artisan', <<<'PHP'
            <?php
            echo PHP_SAPI, '|', json_encode(array_slice($argv, 1)), '|', getenv('AWS_SECRET_ACCESS_KEY') === false ? 'unset' : 'LEAKED', '|', getenv('DB_HOST');
            PHP);
        $this->app->setBasePath($base);

        putenv('AWS_SECRET_ACCESS_KEY=must-not-leak');
        putenv('DB_HOST=db.example');

        try {
            $process = ArtisanProcess::run(['weathermap:editor-preview', '3'], 60);
        } finally {
            putenv('AWS_SECRET_ACCESS_KEY');
            putenv('DB_HOST');
        }

        $this->assertTrue($process->isSuccessful(), $process->getErrorOutput());
        $this->assertSame('cli|["weathermap:editor-preview","3","--no-interaction"]|unset|db.example', $process->getOutput());
    }
}
