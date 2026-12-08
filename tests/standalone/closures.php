<?php

/**
 * BoholwebCMS — every `function () use (…) { … }` closure must be given the outer variables it reads.
 * (A missing `use` is only noticed when that code runs — e.g. 2.7–2.10.2 extension updates failed with
 * "Undefined variable $update".)  Arrow functions (fn) capture automatically and are not checked.
 *
 *   php tests/standalone/closures.php
 */

$root = dirname(__DIR__, 2);
$dirs = $argv[1] ?? null ? array_slice($argv, 1) : [$root.'/app', $root.'/content/extensions', $root.'/routes', $root.'/config'];
const SUPER = ['$this', '$GLOBALS', '$_GET', '$_POST', '$_SERVER', '$_FILES', '$_COOKIE', '$_SESSION', '$_ENV', '$_REQUEST'];

function ws(array $t, int $i, int $dir): int
{
    while (isset($t[$i]) && is_array($t[$i]) && in_array($t[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
        $i += $dir;
    }

    return $i;
}

/** Index of the token that closes the bracket opened at $i. */
function closing(array $t, int $i): int
{
    $open = $t[$i];
    $close = ['(' => ')', '[' => ']', '{' => '}'][$open];
    $depth = 0;
    for ($n = count($t); $i < $n; $i++) {
        $s = is_array($t[$i]) ? (in_array($t[$i][0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true) ? '{' : null) : $t[$i];
        if ($s === $open || ($open === '{' && $s === '{')) {
            $depth++;
        } elseif ($s === $close) {
            if (--$depth === 0) {
                return $i;
            }
        }
    }

    return $i;
}

/** Variables a closure body declares itself: assignments, foreach targets, catch, list(), static/global, inner closure params. */
function declared(array $t, int $from, int $to): array
{
    $d = [];
    for ($i = $from; $i < $to; $i++) {
        if (! is_array($t[$i])) {
            // [$a, $b] = …  /  [, $b] = …
            if ($t[$i] === '[') {
                $end = closing($t, $i);
                $next = ws($t, $end + 1, 1);
                if (($t[$next] ?? null) === '=') {
                    for ($k = $i; $k < $end; $k++) {
                        if (is_array($t[$k]) && $t[$k][0] === T_VARIABLE) {
                            $d[$t[$k][1]] = 1;
                        }
                    }
                }
            }
            continue;
        }
        [$id] = $t[$i];
        // Functions that fill a variable passed by reference: preg_match($re, $s, $m) …
        if ($id === T_STRING && in_array(strtolower($t[$i][1]), ['preg_match', 'preg_match_all', 'preg_replace', 'preg_replace_callback', 'parse_str', 'exec', 'similar_text', 'openssl_sign', 'openssl_seal', 'openssl_open', 'getimagesize', 'is_callable', 'settype', 'str_replace', 'str_ireplace', 'mb_parse_str', 'array_walk'], true)) {
            $k = ws($t, $i + 1, 1);
            if (($t[$k] ?? null) === '(') {
                $end = closing($t, $k);
                for ($m = $k; $m < $end; $m++) {
                    if (is_array($t[$m]) && $t[$m][0] === T_VARIABLE) {
                        $prev = ws($t, $m - 1, -1);
                        if (($t[$prev] ?? null) === ',') {
                            $d[$t[$m][1]] = 1;
                        }
                    }
                }
            }
        }
        if ($id === T_VARIABLE) {
            $next = ws($t, $i + 1, 1);
            $nt = $t[$next] ?? null;
            if ($nt === '=' || (is_array($nt) && in_array($nt[0], [T_CONCAT_EQUAL, T_PLUS_EQUAL, T_MINUS_EQUAL, T_MUL_EQUAL, T_DIV_EQUAL, T_COALESCE_EQUAL, T_OR_EQUAL, T_AND_EQUAL, T_INC, T_DEC], true))) {
                $d[$t[$i][1]] = 1;
            }
        } elseif ($id === T_AS) {                       // foreach (… as $k => $v)
            for ($k = $i + 1; $k < $to && $t[$k] !== ')'; $k++) {
                if (is_array($t[$k]) && $t[$k][0] === T_VARIABLE) {
                    $d[$t[$k][1]] = 1;
                }
            }
        } elseif (in_array($id, [T_CATCH, T_STATIC, T_GLOBAL, T_LIST, T_FUNCTION, T_FN], true)) {
            // catch (X $e) · static $x · global $x · list($a) = · inner function/fn parameters
            $k = ws($t, $i + 1, 1);
            if (($t[$k] ?? null) === '&') {
                $k = ws($t, $k + 1, 1);
            }
            if (($t[$k] ?? null) === '(') {
                $end = closing($t, $k);
                for ($m = $k; $m < $end; $m++) {
                    if (is_array($t[$m]) && $t[$m][0] === T_VARIABLE) {
                        $d[$t[$m][1]] = 1;
                    }
                }
            } elseif ($id === T_STATIC || $id === T_GLOBAL) {
                for ($m = $k; $m < $to && $t[$m] !== ';'; $m++) {
                    if (is_array($t[$m]) && $t[$m][0] === T_VARIABLE) {
                        $d[$t[$m][1]] = 1;
                    }
                }
            }
        }
    }

    return $d;
}

$problems = [];
foreach ($dirs as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->getExtension() !== 'php' || preg_match('#/(vendor|node_modules|dist)/#', $f->getPathname())) {
            continue;
        }
        $t = token_get_all(file_get_contents($f->getPathname()));
        $n = count($t);
        for ($i = 0; $i < $n; $i++) {
            if (! is_array($t[$i]) || $t[$i][0] !== T_FUNCTION) {
                continue;
            }
            $p = ws($t, $i + 1, 1);
            if (($t[$p] ?? null) === '&') {
                $p = ws($t, $p + 1, 1);
            }
            if (($t[$p] ?? null) !== '(') {
                continue; // a named function or method
            }
            $known = array_fill_keys(SUPER, 1);
            $pe = closing($t, $p);
            for ($k = $p; $k < $pe; $k++) {
                if (is_array($t[$k]) && $t[$k][0] === T_VARIABLE) {
                    $known[$t[$k][1]] = 1;
                }
            }
            $u = ws($t, $pe + 1, 1);
            if (is_array($t[$u] ?? null) && $t[$u][0] === T_USE) {
                $u = ws($t, $u + 1, 1);
                $ue = closing($t, $u);
                for ($k = $u; $k < $ue; $k++) {
                    if (is_array($t[$k]) && $t[$k][0] === T_VARIABLE) {
                        $known[$t[$k][1]] = 1;
                    }
                }
                $u = $ue;
            }
            $b = $u;
            while ($b < $n && $t[$b] !== '{' && $t[$b] !== ';') {
                $b++;
            }
            if (($t[$b] ?? null) !== '{') {
                continue; // abstract / interface
            }
            $be = closing($t, $b);
            $known += declared($t, $b, $be);
            // Skip the bodies of nested closures (checked on their own) and of anonymous classes (their methods have their own variables).
            for ($k = $b + 1; $k < $be; $k++) {
                $prevTok = $t[ws($t, $k - 1, -1)] ?? null;
                if (is_array($t[$k]) && $t[$k][0] === T_CLASS && is_array($prevTok) && $prevTok[0] === T_NEW) {
                    $qq = $k;
                    while ($qq < $be && $t[$qq] !== '{') {
                        $qq++;
                    }
                    $k = closing($t, $qq);
                    continue;
                }
                if (is_array($t[$k]) && $t[$k][0] === T_FUNCTION) {
                    $q = ws($t, $k + 1, 1);
                    $q = ($t[$q] ?? null) === '&' ? ws($t, $q + 1, 1) : $q;
                    if (($t[$q] ?? null) === '(') {
                        $qq = closing($t, $q);
                        while ($qq < $be && $t[$qq] !== '{') {
                            $qq++;
                        }
                        $k = closing($t, $qq);
                        continue;
                    }
                }
                $before = $t[ws($t, $k - 1, -1)] ?? null;
                if (is_array($before) && $before[0] === T_DOUBLE_COLON) {
                    continue; // self::$property
                }
                if (is_array($t[$k]) && $t[$k][0] === T_VARIABLE && ! isset($known[$t[$k][1]])) {
                    $problems[] = substr($f->getPathname(), strlen($root) + 1).':'.$t[$k][2].': '.$t[$k][1].' is used but not passed in with use()';
                    $known[$t[$k][1]] = 1;
                }
            }
        }
    }
}

foreach ($problems as $p) {
    echo "  ✗ {$p}\n";
}
echo $problems ? "\n0 passed, ".count($problems)." failed\n" : "  ✓ every closure is given the variables it reads\n\n1 passed, 0 failed\n";
exit($problems ? 1 : 0);
