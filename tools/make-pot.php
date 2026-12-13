<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/*
|--------------------------------------------------------------------------
| Translation template generator 
|--------------------------------------------------------------------------
|   php tools/make-pot.php                                   core → lang/boholwebcms.pot + lang/en.json.example
|   php tools/make-pot.php content/extensions/my-extension   → content/extensions/my-extension/languages/my-extension.pot
|   php tools/make-pot.php content/templates/aurora           → content/templates/aurora/languages/aurora.pot
|   options: --domain=my-domain  --out=path.pot  --json (also write a {"text": ""} JSON template)
|
| Finds __(), echo __(), I18n::context(), echo \App\Sdk\I18n::context(), I18n::plural(), I18n::pluralContext(), I18n::html(), I18n::attr() …
| in PHP and __(), I18n::context(), I18n::plural(), I18n::pluralContext() in JavaScript/JSX. For core it also
| collects labels registered in arrays ('label' => 'Title', menu pages,
| tools), which are translated when they are shown.
|
| Translators copy the .pot to {domain}-{locale}.po (Poedit, Loco, …) or fill
| a {locale}.json, and drop it in the languages folder (core: lang/).
*/

require __DIR__.'/../app/Cms/I18n/PluralForms.php';
require __DIR__.'/../app/Cms/I18n/Translations.php';

$args = array_slice($argv, 1);
$opts = [];
$paths = [];
foreach ($args as $a) {
    if (preg_match('/^--([a-z-]+)(?:=(.*))?$/', $a, $m)) {
        $opts[$m[1]] = $m[2] ?? true;
    } else {
        $paths[] = $a;
    }
}
$root = dirname(__DIR__);
$target = $paths[0] ?? null;
$core = $target === null;
$dir = $core ? $root : (realpath($target) ?: realpath($root.'/'.$target) ?: exit("Folder not found: {$target}\n"));
$domain = $opts['domain'] ?? ($core ? 'default' : basename($dir));
if (! $core && ! isset($opts['domain']) && is_file($dir.'/template.json')) {
    $domain = json_decode((string) file_get_contents($dir.'/template.json'), true)['translation_domain'] ?? $domain;
}
$out = $opts['out'] ?? ($core ? $root.'/lang/boholwebcms.pot' : $dir.'/languages/'.$domain.'.pot');

$scan = $core ? ['app', 'resources/js', 'resources/views', 'routes'] : ['.'];
$skipFiles = ['resources/js/shared/i18n.js'];
$entries = [];
$add = function (string $text, ?string $context, ?string $plural, string $ref) use (&$entries) {
    if (trim($text) === '') {
        return;
    }
    $key = ($context ?? '')."\x04".$text;
    $entries[$key] ??= ['text' => $text, 'context' => $context, 'plural' => $plural, 'refs' => []];
    if ($plural) {
        $entries[$key]['plural'] = $plural;
    }
    $entries[$key]['refs'][] = $ref;
};

$functions = [
    '__' => ['text', 'domain'],
    'I18n::html' => ['text', 'domain'], 'I18n::attr' => ['text', 'domain'],
    'I18n::context' => ['text', 'context', 'domain'], 'I18n::htmlContext' => ['text', 'context', 'domain'],
    'I18n::plural' => ['text', 'plural', null, 'domain'], 'I18n::pluralContext' => ['text', 'plural', null, 'context', 'domain'],
    'I18n::pluralPair' => ['text', 'plural', 'domain', 'context'],
];
$registryKeys = ['label', 'title', 'description', 'menu_title', 'page_title', 'action_label', 'placeholder', 'singular', 'plural', 'all', 'add', 'add_title', 'edit_title', 'new_title', 'view_title', 'search', 'empty', 'menu'];
$registryFiles = ['app/Cms/Core/', 'app/Cms/ContentBlocks/CoreContentBlocks.php', 'app/Cms/Content/EntryTypeRegistry.php', 'app/Cms/Content/TaxonomyRegistry.php', 'app/Cms/Admin/SystemStatus.php'];

$files = [];
foreach ($scan as $s) {
    $base = $core ? $root.'/'.$s : $dir;
    if (! is_dir($base)) {
        continue;
    }
    $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS),
        fn ($f) => ! in_array($f->getFilename(), ['node_modules', 'vendor', 'dist', '.git', 'build'], true)
    ));
    foreach ($it as $f) {
        if (preg_match('/\.(php|jsx?|mjs|tsx?)$/', $f->getFilename())) {
            $files[] = $f->getPathname();
        }
    }
}
sort($files);

foreach ($files as $file) {
    $rel = ltrim(str_replace([$dir, '\\'], ['', '/'], $file), '/');
    if (in_array($rel, $skipFiles, true)) {
        continue;
    }
    $code = (string) file_get_contents($file);
    if (str_ends_with($file, '.php')) {
        $tokens = token_get_all($code);
        $n = count($tokens);
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (! is_array($t)) {
                continue;
            }
            // __('Text', 'domain') and I18n::context(…), I18n::plural(…) …
            $fn = ltrim((string) $t[1], '\\');
            if ($t[0] === T_STRING && $i >= 2 && is_array($tokens[$i - 1]) && $tokens[$i - 1][0] === T_DOUBLE_COLON && is_array($tokens[$i - 2]) && preg_match('/(^|\\\\)I18n$/', $tokens[$i - 2][1])) {
                $fn = 'I18n::'.$fn;
            } elseif ($i >= 1 && is_array($tokens[$i - 1]) && $tokens[$i - 1][0] === T_DOUBLE_COLON) {
                $fn = '';
            }
            if (in_array($t[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) && isset($functions[$fn]) && phpNext($tokens, $i) === '(') {
                $argsFound = phpArgs($tokens, $i);
                $spec = $functions[$fn];
                $vals = [];
                foreach ($spec as $pos => $role) {
                    if ($role) {
                        $vals[$role] = $argsFound[$pos] ?? null;
                    }
                }
                $d = $vals['domain'] ?? 'default';
                if (is_string($vals['text'] ?? null) && ($d === $domain || ($d === null && $domain === 'default'))) {
                    $add($vals['text'], $vals['context'] ?? null, $vals['plural'] ?? null, $rel.':'.$t[2]);
                }
            }
            // Core registries: 'label' => 'Text', 'title' => 'Text' …
            if ($core && array_filter($registryFiles, fn ($p) => str_starts_with($rel, $p))) {
                if ($t[0] === T_CONSTANT_ENCAPSED_STRING && in_array(phpString($t[1]), $registryKeys, true) && phpNext($tokens, $i) === '=>') {
                    $j = phpNextIndex($tokens, phpNextIndex($tokens, $i));
                    if ($j !== null && is_array($tokens[$j]) && $tokens[$j][0] === T_CONSTANT_ENCAPSED_STRING) {
                        $s = phpString($tokens[$j][1]);
                        if (preg_match('/^[A-Z“"(]/u', $s) && ! str_contains($s, '<')) {
                            $add($s, null, null, $rel.':'.$tokens[$j][2]);
                        }
                    }
                }
            }
        }
    } else {
        $q = '(?:"((?:[^"\\\\]|\\\\.)*)"|\'((?:[^\'\\\\]|\\\\.)*)\')';
        $line = fn ($offset) => substr_count(substr($code, 0, $offset), "\n") + 1;
        $str = fn ($m, $a, $b) => stripcslashes(($m[$a][0] ?? '') !== '' || ($m[$a][1] ?? -1) >= 0 ? $m[$a][0] : $m[$b][0]);
        preg_match_all('/(?<![\w$.])__\(\s*'.$q.'\s*(?:,\s*'.$q.'\s*)?\)/', $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($ms as $m) {
            $text = jsString($m, 1, 2);
            $d = isset($m[3]) || isset($m[4]) ? jsString($m, 3, 4) : 'default';
            if ($d === $domain) {
                $add($text, null, null, $rel.':'.$line($m[0][1]));
            }
        }
        preg_match_all('/(?<![\w$.])context\(\s*'.$q.'\s*,\s*'.$q.'\s*(?:,\s*'.$q.'\s*)?\)/', $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($ms as $m) {
            $d = isset($m[5]) || isset($m[6]) ? jsString($m, 5, 6) : 'default';
            if ($d === $domain) {
                $add(jsString($m, 1, 2), jsString($m, 3, 4), null, $rel.':'.$line($m[0][1]));
            }
        }
        preg_match_all('/(?<![\w$.])plural\(\s*'.$q.'\s*,\s*'.$q.'\s*,[^,)]+(?:,\s*'.$q.'\s*)?\)/', $code, $ms, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($ms as $m) {
            $d = isset($m[5]) || isset($m[6]) ? jsString($m, 5, 6) : 'default';
            if ($d === $domain) {
                $add(jsString($m, 1, 2), null, jsString($m, 3, 4), $rel.':'.$line($m[0][1]));
            }
        }
    }
}

ksort($entries);
@mkdir(dirname($out), 0755, true);
file_put_contents($out, App\Cms\I18n\Translations::toPo(array_values($entries), $domain));
echo count($entries)." strings → {$out}\n";
if (isset($opts['json'])) {
    $json = ['' => ['domain' => $domain, 'plural-forms' => 'nplurals=2; plural=(n != 1);']];
    foreach ($entries as $e) {
        $key = $e['context'] ? $e['context']."\u{4}".$e['text'] : $e['text'];
        $json[$key] = $e['plural'] ? ['', ''] : '';
    }
    $jsonOut = preg_replace('/\.pot$/', '.json.example', $out);
    file_put_contents($jsonOut, json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n");
    echo "JSON template → {$jsonOut}\n";
}

/* ---------------------------------------------------------------- helpers */

function jsString(array $m, int $a, int $b): string
{
    $v = isset($m[$a]) && $m[$a][1] >= 0 ? $m[$a][0] : ($m[$b][0] ?? '');

    return stripcslashes($v);
}

function phpString(string $literal): string
{
    $q = $literal[0];
    $inner = substr($literal, 1, -1);

    return $q === "'" ? str_replace(["\\'", '\\\\'], ["'", '\\'], $inner) : stripcslashes($inner);
}

function phpNextIndex(array $tokens, int $i): ?int
{
    for ($j = $i + 1; $j < count($tokens); $j++) {
        if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }

        return $j;
    }

    return null;
}

function phpNext(array $tokens, int $i): ?string
{
    $j = phpNextIndex($tokens, $i);
    if ($j === null) {
        return null;
    }

    return is_array($tokens[$j]) ? $tokens[$j][1] : $tokens[$j];
}

/** Literal string arguments of a call (null for anything that isn't a plain string). */
function phpArgs(array $tokens, int $i): array
{
    $j = phpNextIndex($tokens, $i); // "("
    $depth = 0;
    $args = [];
    $current = [];
    for ($k = $j; $k < count($tokens); $k++) {
        $t = $tokens[$k];
        $v = is_array($t) ? $t[1] : $t;
        if (in_array($v, ['(', '[', '{'], true) || (is_array($t) && in_array($t[0], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
            $depth++;
            if ($depth === 1) {
                continue;
            }
        } elseif (in_array($v, [')', ']', '}'], true)) {
            $depth--;
            if ($depth === 0) {
                $args[] = $current;
                break;
            }
        } elseif ($v === ',' && $depth === 1) {
            $args[] = $current;
            $current = [];

            continue;
        }
        if (! (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT], true))) {
            $current[] = $t;
        }
    }

    return array_map(fn ($a) => count($a) === 1 && is_array($a[0]) && $a[0][0] === T_CONSTANT_ENCAPSED_STRING ? phpString($a[0][1]) : (count($a) === 0 ? null : false), $args);
}
