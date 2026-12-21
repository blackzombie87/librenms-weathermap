#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
 * Rewrites Cacti-style gettext calls `__(` and `\__(` to `wm__(` in PHP files.
 *
 * Token based: only calls of the global function `__` are touched. `__esc(`,
 * `__construct`, `__DIR__`, `->__(`, `::__(`, `function __(`, strings and
 * comments are left alone.
 *
 * Usage: rewrite-gettext.php <dir>     rewrite all *.php below <dir> in place
 *        rewrite-gettext.php --self-test
 */

function wm_rewrite_gettext(string $code, int &$count = 0): string
{
    $tokens = PhpToken::tokenize($code);
    $n = count($tokens);
    $out = '';
    $prev = null; // previous significant token

    for ($i = 0; $i < $n; $i++) {
        $t = $tokens[$i];
        $text = $t->text;

        if ($t->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && ($text === '__' || $text === '\\__')) {
            // next significant token must be "("
            $j = $i + 1;
            while ($j < $n && $tokens[$j]->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
                $j++;
            }
            $isCall = $j < $n && $tokens[$j]->text === '(';
            $blocked = $prev !== null && ($prev->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST]) || $prev->text === '&');
            if ($isCall && ! $blocked) {
                $text = 'wm__';
                $count++;
            }
        }

        $out .= $text;
        if (! $t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT])) {
            $prev = $t;
        }
    }

    return $out;
}

function wm_self_test(): int
{
    $in = <<<'PHP'
<?php
echo __('a', 'weathermap');
echo \__("b %s", $x, 'weathermap');
echo  __ ('spaced');
echo __esc('keep');
echo __DIR__ . '/x';
class A { function __construct() {} function __($s) {} }
$o->__('m'); A::__('s');
echo "__('in string')"; // __('in comment')
/* __('block') */
echo html_escape(__('nested')) . ___('three');
$f = '__';
PHP;
    $expect = <<<'PHP'
<?php
echo wm__('a', 'weathermap');
echo wm__("b %s", $x, 'weathermap');
echo  wm__ ('spaced');
echo __esc('keep');
echo __DIR__ . '/x';
class A { function __construct() {} function __($s) {} }
$o->__('m'); A::__('s');
echo "__('in string')"; // __('in comment')
/* __('block') */
echo html_escape(wm__('nested')) . ___('three');
$f = '__';
PHP;
    $count = 0;
    $got = wm_rewrite_gettext($in, $count);
    $ok = $got === $expect && $count === 4;
    echo $ok ? "self-test OK ($count rewrites)\n" : "self-test FAILED (count=$count)\n--- got ---\n$got\n";

    return $ok ? 0 : 1;
}

if (PHP_SAPI !== 'cli' || ! isset($argv[0]) || realpath($argv[0]) !== realpath(__FILE__)) {
    return;
}

if (($argv[1] ?? '') === '--self-test') {
    exit(wm_self_test());
}

$dir = $argv[1] ?? '';
if ($dir === '' || ! is_dir($dir)) {
    fwrite(STDERR, "usage: rewrite-gettext.php <dir> | --self-test\n");
    exit(2);
}

$files = 0;
$total = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
foreach ($it as $f) {
    if (! $f->isFile() || strtolower($f->getExtension()) !== 'php') {
        continue;
    }
    $code = (string) file_get_contents($f->getPathname());
    $c = 0;
    $new = wm_rewrite_gettext($code, $c);
    if ($c > 0) {
        file_put_contents($f->getPathname(), $new);
        $files++;
        $total += $c;
    }
}
echo "rewrite-gettext: $total call(s) in $files file(s)\n";
