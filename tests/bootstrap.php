<?php

declare(strict_types=1);

/*
 * PHPUnit bootstrap: composer autoload (src/ + tests/Stubs via autoload-dev).
 * The Cacti shim (src/Engine/cacti-shim.php) is NOT loaded here globally; Unit tests that need it call
 * LibrenmsWeathermap\Tests\Support::loadShim().
 */

require __DIR__ . '/../vendor/autoload.php';
