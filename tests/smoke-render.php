<?php

declare(strict_types=1);

/*
 * Smoke test: render a map end-to-end with the 2.2.2 engine, without Laravel or LibreNMS.
 *
 *   php -d error_reporting=E_ALL tests/smoke-render.php
 *
 * Needs gd (freetype), intl and the rrdtool binary (for the plain RRD target). The librenms:port: target uses
 * a stubbed reader and a stubbed hover URL builder. Any PHP warning, notice or deprecation, and any engine
 * warning, fails the run (non-zero exit).
 */

require __DIR__ . '/../vendor/autoload.php';

use LibrenmsWeathermap\Engine\EngineContext;
use LibrenmsWeathermap\Engine\MapRenderer;

function fail(string $message): never
{
    fwrite(STDERR, "SMOKE FAIL: $message\n");
    exit(1);
}

// every PHP diagnostic is fatal
set_error_handler(function (int $severity, string $message, string $file, int $line): never {
    fail("PHP diagnostic ($severity): $message at $file:$line");
});

$rrdtool = trim((string) shell_exec('command -v rrdtool 2>/dev/null'));
if ($rrdtool === '') {
    fail('rrdtool binary not found');
}

$dir = sys_get_temp_dir() . '/wm-smoke-' . getmypid();
if (! mkdir($dir . '/rrd', 0777, true)) {
    fail("cannot create $dir");
}
register_shutdown_function(function () use ($dir): void {
    exec('rm -rf ' . escapeshellarg($dir));
});

// --- synthetic RRD: 300s step, 30 minutes of data, known rates ---
$rrd = "$dir/rrd/test.rrd";
$now = time();
$start = $now - 2100;

exec(escapeshellarg($rrdtool) . ' create ' . escapeshellarg($rrd)
    . " --start $start --step 300"
    . ' DS:INOCTETS:COUNTER:600:0:U DS:OUTOCTETS:COUNTER:600:0:U'
    . ' RRA:AVERAGE:0.5:1:100', $output, $code);
if ($code !== 0) {
    fail('rrdtool create failed: ' . implode("\n", $output));
}

$counterIn = 1_000_000;
$counterOut = 1_000_000;
for ($t = $start + 300; $t <= $now; $t += 300) {
    $counterIn += 4_375_000;
    $counterOut += 1_458_333;
    exec(escapeshellarg($rrdtool) . ' update ' . escapeshellarg($rrd) . " $t:$counterIn:$counterOut", $output, $code);
    if ($code !== 0) {
        fail("rrdtool update failed at $t: " . implode("\n", $output));
    }
}

$conf = "$dir/smoke.conf";
file_put_contents($conf, str_replace('__RRD__', $rrd, (string) file_get_contents(__DIR__ . '/fixtures/smoke.conf')));

// --- render ---
$logged = [];
EngineContext::$logger = function (string $message) use (&$logged): void {
    $logged[] = trim($message);
    fwrite(STDERR, trim($message) . "\n");
};

$readerCalls = [];
EngineContext::$librenmsReader = function (int $portId, string $dsIn, string $dsOut) use (&$readerCalls, $now): array {
    $readerCalls[] = [$portId, $dsIn, $dsOut];

    return [500_000.0, 250_000.0, $now]; // 0.5 / 0.25 Mbit/s
};

$settings = [
    'storage_dir' => "$dir/storage",
    'configs_dir' => "$dir/storage/configs",
    'history_dir' => "$dir/storage/history",
    'rrd_dir' => "$dir/rrd",
    'fping' => null,
];

$cwdBefore = getcwd();
$reportingBefore = error_reporting();
$configBefore = $GLOBALS['config'] ?? 'unset';

$renderer = new MapRenderer(
    rrdtool: $rrdtool,
    rrdDir: "$dir/rrd",
    engineSettings: $settings,
    urlBuilder: fn (int $portId): string => "/graph?type=port_bits&id=$portId",
);
$result = $renderer->render($conf, "$dir/map");

// --- assertions ---
if (getcwd() !== $cwdBefore || error_reporting() !== $reportingBefore || ($GLOBALS['config'] ?? 'unset') !== $configBefore) {
    fail('EngineBoot::run() did not restore cwd / error_reporting / $GLOBALS[config]');
}
if ($logged !== [] || $result['warncount'] !== 0) {
    fail("expected 0 warnings, got {$result['warncount']}: " . implode(' | ', $logged));
}
if ($result['title'] !== 'smoke-test') {
    fail("unexpected title '{$result['title']}'");
}
if ($readerCalls !== [[42, 'INOCTETS', 'OUTOCTETS']]) {
    fail('reader not called once with the default DS names: ' . json_encode($readerCalls));
}

$size = getimagesize("$dir/map.png");
if ($size === false || $size[0] !== 500 || $size[1] !== 300 || $size['mime'] !== 'image/png') {
    fail('map.png missing or wrong size/type');
}
if (getimagesize("$dir/map.thumb.png") === false) {
    fail('thumbnail missing or invalid');
}

$json = json_decode((string) file_get_contents("$dir/map.json"), true, 512, JSON_THROW_ON_ERROR);
if (($json['version'] ?? null) !== 2 || $json['title'] !== 'smoke-test' || $json['width'] !== 500 || $json['height'] !== 300) {
    fail('json header wrong: ' . json_encode(array_diff_key($json, ['areas' => 1, 'traffic' => 1])));
}
if (! is_int($json['generated_at']) || ! is_int($json['warncount']) || ! is_array($json['areas']) || ! array_key_exists('traffic', $json)) {
    fail('json v2 keys missing');
}

$byName = [];
foreach ($json['areas'] as $area) {
    foreach (['shape', 'coords', 'href', 'name', 'item', 'hover'] as $key) {
        if (! array_key_exists($key, $area)) {
            fail("area without key $key: " . json_encode($area));
        }
    }
    $byName[$area['name']] = $area;
}

$hrefs = array_column($json['areas'], 'href');
if (! in_array('/device/1', $hrefs, true)) {
    fail('INFOURL not present in imagemap areas: ' . json_encode($hrefs));
}
if (in_array('javascript:alert(1)', $hrefs, true)) {
    fail('unsafe javascript: href reached the json');
}

$hovers = array_filter(array_column($json['areas'], 'hover'));
$graphs = array_merge(...array_map(fn (array $h): array => $h['graphs'], $hovers));
if (! in_array('/graph?type=port_bits&id=42', $graphs, true)) {
    fail('default port graph missing from hover data: ' . json_encode($hovers));
}
$notes = array_column($hovers, 'notes');
if (! in_array('plain rrd link', $notes, true)) {
    fail('NOTES missing from hover data: ' . json_encode($hovers));
}

echo "SMOKE OK: engine 2.2.2 rendered 500x300 PNG, thumb, json v2 (areas, hover, traffic), no warnings\n";
