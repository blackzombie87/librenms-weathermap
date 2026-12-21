<?php

declare(strict_types=1);

/*
 * Scan the generated engine tree (weathermap-core/) for functions, constants and classes it uses
 * but that nobody defines: not PHP or a loaded extension, not the engine itself, not setup.php,
 * not the Cacti shim (src/Engine/cacti-shim.php).
 *
 * Usage: php scripts/scan-undefined.php [--verbose]
 * Exit code 0 only when there are zero REACHABLE undefined symbols.
 *
 * Unreachable symbols are listed in UNREACHABLE below, each with the reason; the same table is
 * documented in the comment block of src/Engine/cacti-shim.php. Anything not in the table is reachable.
 * The editor path (lib/editor.*.php) counts as reachable.
 *
 * Symbols used only behind defined('X') / function_exists('x') are treated as guarded (optional) automatically.
 *
 * Extension symbols are resolved against the PHP running the scan, so run it with the extensions
 * LibreNMS requires (gd, mbstring, json, pcre, ctype ...).
 */

/** symbol => reason it cannot be reached from LibreNMS */
const UNREACHABLE = [
    'function:rrdtool_function_fetch' => 'rrd datasource: only when read_config_option("boost_rrd_update_enable") is "on"; the shim never returns that',
];

/** ext-snmp is optional (composer suggest); without it these are only used behind function_exists('snmpget') in Init() */
const UNREACHABLE_WITHOUT_SNMP = [
    'constant:SNMP_OID_OUTPUT_NUMERIC' => 'snmp datasource: only after Init() found snmpget() (ext-snmp is optional)',
    'constant:SNMP_VALUE_PLAIN' => 'snmp datasource: only after Init() found snmpget() (ext-snmp is optional)',
];

$root = dirname(__DIR__);
$core = $root . '/weathermap-core';
$verbose = in_array('--verbose', $argv, true);

/** @return list<string> */
function phpFiles(string $dir): array
{
    $out = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
            $out[] = $f->getPathname();
        }
    }
    sort($out);

    return $out;
}

/** @return array{defined: array<string,true>, used: array<string, list<string>>, guarded: array<string,true>} */
function analyse(string $file): array
{
    $defined = [];
    $used = [];
    $t = array_values(array_filter(
        token_get_all((string) file_get_contents($file)),
        static fn ($k) => ! (is_array($k) && in_array($k[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true))
    ));
    $n = count($t);
    $text = static fn ($k) => is_array($k) ? $k[1] : $k;
    $id = static fn ($k) => is_array($k) && in_array($k[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true);
    $skipConst = ['true', 'false', 'null', 'self', 'static', 'parent', 'int', 'float', 'string', 'bool', 'array',
        'callable', 'iterable', 'object', 'mixed', 'void', 'never', 'resource', 'numeric'];
    $inNamespace = false;
    $inUse = false;
    $ns = '';
    $guarded = [];

    for ($i = 0; $i < $n; $i++) {
        $k = $t[$i];
        if (is_array($k) && $k[0] === T_NAMESPACE && ! (isset($t[$i + 1]) && is_array($t[$i + 1]) && $t[$i + 1][0] === T_NS_SEPARATOR)) {
            $inNamespace = true;
            $ns = '';
            $j = $i + 1;
            while (isset($t[$j]) && $t[$j] !== ';' && $t[$j] !== '{') {
                $ns .= $text($t[$j]);
                $j++;
            }
            $ns = strtolower(trim($ns, '\\')) === '' ? '' : strtolower(trim($ns, '\\')) . '\\';
        }
        if (is_array($k) && $k[0] === T_USE) {
            $inUse = true;
        }
        if ($k === ';' || $k === '{') {
            $inNamespace = false;
            $inUse = false;
        }
        if ($inNamespace || $inUse) {
            continue;
        }
        $prev = $i > 0 ? $t[$i - 1] : null;
        $next = $i + 1 < $n ? $t[$i + 1] : null;
        $prevT = is_array($prev) ? $prev[0] : $prev;

        if (is_array($k) && in_array($k[0], [T_FUNCTION, T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_CONST], true)
            && $next !== null && $id($next)) {
            $prefix = match ($k[0]) {
                T_FUNCTION => 'function',
                T_CONST => 'constant',
                default => 'class',
            };
            if ($k[0] === T_CLASS && $prevT === T_DOUBLE_COLON) {
                continue;
            }
            $defined[$prefix . ':' . ($prefix === 'constant' ? $next[1] : $ns . strtolower($next[1]))] = true;
            $i++;

            continue;
        }
        // define('NAME', ...)
        if ($id($k) && strtolower(ltrim($k[1], '\\')) === 'define' && $next === '(' && isset($t[$i + 2]) && is_array($t[$i + 2]) && $t[$i + 2][0] === T_CONSTANT_ENCAPSED_STRING) {
            $defined['constant:' . trim($t[$i + 2][1], '\'"')] = true;

            continue;
        }
        if (! $id($k)) {
            continue;
        }
        $name = ltrim($k[1], '\\');
        $fq = $k[0] === T_NAME_FULLY_QUALIFIED;
        $line = $k[2];
        $loc = basename($file) . ':' . $line;
        if (in_array($prevT, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CONST, T_GOTO, T_INSTEADOF], true)) {
            continue;
        }
        if ($next === '(') {
            if (in_array(strtolower($name), ['defined', 'function_exists'], true) && isset($t[$i + 2]) && is_array($t[$i + 2]) && $t[$i + 2][0] === T_CONSTANT_ENCAPSED_STRING) {
                $guarded[trim($t[$i + 2][1], '\'"')] = true;
            }
            $kind = $prevT === T_NEW ? 'class' : 'function';
            $used[$kind . ':' . ($fq || str_contains($name, '\\') ? '' : '?' . $ns) . strtolower($name)][] = $loc;

            continue;
        }
        if (in_array($prevT, [T_NEW, T_INSTANCEOF, T_EXTENDS, T_IMPLEMENTS, T_CATCH], true) || $next === ['::'] || (is_array($next) && $next[0] === T_DOUBLE_COLON)) {
            if (! in_array(strtolower($name), $skipConst, true)) {
                $used['class:' . ($fq || str_contains($name, '\\') ? '' : '?' . $ns) . strtolower($name)][] = $loc;
            }

            continue;
        }
        // type hints / declarations: followed by a variable, "&", "...", "|" , "?" or preceded by "(" "," in a signature
        if ($next === '{' || (is_array($next) && $next[0] === T_VARIABLE)) {
            continue;
        }
        if (in_array($next, ['&', '|', '?', '...'], true) || (is_array($next) && in_array($next[0], [T_ELLIPSIS, T_AMPERSAND_FOLLOWED_BY_VAR_OR_VARARG, T_AMPERSAND_NOT_FOLLOWED_BY_VAR_OR_VARARG], true))) {
            continue;
        }
        if ($prev === ':' || $prev === '?' || $prevT === T_CASE) {
            // return type / ternary / case label: only treat as constant when it is a plain constant lookup
        }
        if (in_array(strtolower($name), $skipConst, true) || str_contains($name, '\\')) {
            continue;
        }
        $used['constant:' . $name][] = $loc;
    }

    return ['defined' => $defined, 'used' => $used, 'guarded' => $guarded];
}

$defined = [];
$used = [];
$guardedConstants = [];
$sources = array_merge(phpFiles($core), [$root . '/src/Engine/cacti-shim.php'], phpFiles($root . '/src'));
foreach ($sources as $file) {
    $r = analyse($file);
    $defined += $r['defined'];
    $guardedConstants += $r['guarded'];
    if (str_starts_with($file, $core)) {
        foreach ($r['used'] as $sym => $locs) {
            $used[$sym] = array_merge($used[$sym] ?? [], $locs);
        }
    }
}

$undefined = [];
foreach ($used as $sym => $locs) {
    [$kind, $name] = explode(':', $sym, 2);
    if ($name[0] === '?') {
        // unqualified name inside a namespace: namespaced definition first, then global fallback
        $pos = strrpos($name, '\\');
        $nsPart = $pos === false ? '' : substr($name, 1, $pos);
        $short = $pos === false ? substr($name, 1) : substr($name, $pos + 1);
        $name = isset($defined[$kind . ':' . $nsPart . $short]) ? $nsPart . $short : $short;
        $sym = $kind . ':' . $name;
    }
    if (isset($guardedConstants[$kind === 'function' ? $name : $name]) && $kind !== 'class') {
        continue; // only read behind defined('NAME'); optional by construction
    }
    $known = isset($defined[$sym]) || match ($kind) {
        'function' => function_exists($name),
        'constant' => defined($name) || isset($defined['constant:' . $name]),
        'class' => class_exists($name) || interface_exists($name) || trait_exists($name) || enum_exists($name),
    };
    if (! $known) {
        $undefined[$sym] = array_merge($undefined[$sym] ?? [], array_values(array_unique($locs)));
    }
}
ksort($undefined);

$unreachableList = UNREACHABLE + (extension_loaded('snmp') ? [] : UNREACHABLE_WITHOUT_SNMP);
$reachable = array_diff_key($undefined, $unreachableList);
$unreachable = array_intersect_key($undefined, $unreachableList);

echo 'Scanned ' . count($sources) . ' files, ' . count($used) . " distinct symbols used.\n";
echo "\nUnreachable (documented, not used by LibreNMS):\n";
foreach ($unreachable as $sym => $locs) {
    echo "  $sym  [" . implode(', ', $locs) . "]\n    " . $unreachableList[$sym] . "\n";
}
foreach (array_diff_key(UNREACHABLE, $undefined) as $sym => $reason) {
    echo "  note: $sym is listed as unreachable but is now defined or unused; remove it from UNREACHABLE\n";
}
echo "\nReachable and undefined: " . count($reachable) . "\n";
foreach ($reachable as $sym => $locs) {
    echo "  $sym  [" . implode(', ', $verbose ? $locs : array_slice($locs, 0, 3)) . "]\n";
}

exit($reachable === [] ? 0 : 1);
