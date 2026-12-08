<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/** php tests/standalone/optimizer.php — Settings → Performance: joined stylesheets, local Google Fonts, search patterns (2.20.0). */

namespace App\Sdk {
    class Hook { public static function process($n, $v, ...$a) { return $GLOBALS['hooks'][$n] ?? $v; } }
    class Setting { public static function get($k, $d = null) { return $GLOBALS['settings'][$k] ?? $d; } }
}

namespace {
    $base = dirname(__DIR__, 2);
    $tmp = sys_get_temp_dir().'/cms-opt-'.bin2hex(random_bytes(4));
    @mkdir("$tmp/public/content/templates/t/dist", 0755, true);
    @mkdir("$tmp/public/content/extensions/shop/assets", 0755, true);

    function public_path($p = '') { global $tmp; return "$tmp/public".($p ? '/'.ltrim($p, '/') : ''); }
    function asset($p = '') { return 'http://example.test/'.ltrim($p, '/'); }
    function config($k, $d = null) { return ['cms.version' => '2.20.0', 'app.url' => 'http://example.test'][$k] ?? $d; }
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
    function request() { return new class { function getHost() { return 'example.test'; } }; }
    function report($e) { echo '      (reported: '.$e->getMessage().")\n"; }

    require $base.'/app/Cms/Support/FrontOptimizer.php';
    require $base.'/app/Cms/Support/DbSearch.php';

    use App\Cms\Support\DbSearch;
    use App\Cms\Support\FrontOptimizer as O;

    $pass = $fail = 0;
    function check($name, $actual, $expected) {
        global $pass, $fail;
        if ($actual === $expected) { $pass++; echo "  ✓ $name\n"; }
        else { $fail++; echo "  ✗ $name\n      expected ".var_export($expected, true)."\n      got      ".var_export($actual, true)."\n"; }
    }

    echo "Minify\n";
    check('comments and spaces go', O::minify("/* x */\na {\n  color : red ;\n  margin: 0 auto;\n}\n\nb , i { x: 1 }"), 'a{color : red;margin: 0 auto}b,i{x: 1}');
    check('/*! licence */ comments stay', str_contains(O::minify('/*! MIT */ a{b:c}'), '/*! MIT */'), true);
    check('strings are untouched', O::minify('a::before { content: "a ,  b ; } /* c */"; }'), 'a::before{content: "a ,  b ; } /* c */"}');
    check('calc() keeps its spaces', O::minify('a { width: calc(100% - 2rem); }'), 'a{width: calc(100% - 2rem)}');

    echo "\nRelative URLs\n";
    check('url(../img.png) from a template folder', O::rebase('a{background:url(../img/x.png)}', '/content/templates/t/dist'), 'a{background:url(/content/templates/t/img/x.png)}');
    check('quoted urls keep their quotes', O::rebase("a{src:url('fonts/a.woff2')}", '/content/extensions/shop/assets'), "a{src:url('/content/extensions/shop/assets/fonts/a.woff2')}");
    check('absolute, data and # urls are left alone', O::rebase('a{b:url(/x.png);c:url(data:image/png;base64,AA);d:url(https://cdn.test/y.png);e:url(#f)}', '/q'), 'a{b:url(/x.png);c:url(data:image/png;base64,AA);d:url(https://cdn.test/y.png);e:url(#f)}');

    echo "\nJoining stylesheets\n";
    file_put_contents("$tmp/public/content/templates/t/dist/template.css", "@charset \"UTF-8\";\n/* template */\n.t { background: url(bg.png); }\n");
    file_put_contents("$tmp/public/content/extensions/shop/assets/shop.css", ".s { color: red; }\n");
    file_put_contents("$tmp/public/content/extensions/shop/assets/print.css", ".p { color: black; }\n");
    $head = '<link rel="stylesheet" id="t-css" href="http://example.test/content/templates/t/dist/template.css?ver=1" media="all">'."\n"
        .'<link rel="stylesheet" id="shop-css" href="/content/extensions/shop/assets/shop.css?ver=2" media="all">'."\n"
        .'<link rel="stylesheet" id="print-css" href="/content/extensions/shop/assets/print.css" media="print">'."\n"
        .'<style id="vars">:root{--a:1}</style>'."\n"
        .'<link rel="stylesheet" href="https://cdn.other.test/lib.css">';
    $out = O::process($head);
    check('two stylesheets in a row become one', substr_count($out, 'cms-combined-css'), 1);
    check('print-only, other sites and inline styles stay', [str_contains($out, 'print.css'), str_contains($out, 'cdn.other.test/lib.css'), str_contains($out, '<style id="vars">')], [true, true, true]);
    preg_match('#href="(/cache/front/[a-f0-9]+\.css)#', $out, $m);
    $css = $m ? (string) file_get_contents(public_path($m[1])) : '';
    check('joined file: both parts, in order, urls made absolute, one @charset', [strpos($css, '.t{') < strpos($css, '.s{'), str_contains($css, 'url(/content/templates/t/dist/bg.png)'), substr_count($css, '@charset')], [true, true, 1]);
    check('the same page reuses the file', O::process($head), $out);
    touch("$tmp/public/content/extensions/shop/assets/shop.css", time() + 5);
    clearstatcache();
    check('a changed part makes a new file', O::process($head) !== $out, true);
    $GLOBALS['hooks']['front:combine_css'] = false;
    check('front:combine_css can keep files out', str_contains(O::process($head), 'cms-combined-css'), false);
    unset($GLOBALS['hooks']['front:combine_css']);
    $GLOBALS['settings']['perf_combine_css'] = false;
    check('can be turned off', O::process($head), $head);
    $GLOBALS['settings']['perf_combine_css'] = true;
    file_put_contents("$tmp/public/content/extensions/shop/assets/shop.css", "@import url(x.css);\n.s{}");
    clearstatcache();
    check('a file with @import is not joined', str_contains(O::process($head), 'cms-combined-css'), false);

    echo "\nGoogle Fonts\n";
    $google = "/* cyrillic */\n@font-face {\n  font-family: 'Inter';\n  src: url(https://fonts.gstatic.com/s/inter/cyr.woff2) format('woff2');\n}\n/* latin */\n@font-face {\n  font-family: 'Inter';\n  font-display: swap;\n  src: url(https://fonts.gstatic.com/s/inter/latin.woff2) format('woff2');\n}\n";
    $fetched = [];
    $json = public_path('cache/front/fonts/test.json');
    check('fonts saved here', O::saveFonts($google, $json, function ($u) use (&$fetched) { $fetched[] = $u; return 'wOF2'; }), true);
    $data = json_decode(file_get_contents($json), true);
    check('both files downloaded once', count($fetched), 2);
    check('no Google urls left; swap added where missing', [str_contains($data['css'], 'gstatic'), substr_count($data['css'], 'font-display')], [false, 2]);
    check('only the Latin font is preloaded, site-relative', [count($data['preload']), str_starts_with($data['preload'][0], '/cache/front/fonts/')], [1, true]);
    array_map('unlink', glob(public_path('cache/front/fonts/*.woff2')));
    check('a failed download keeps Google', [O::saveFonts($google, public_path('cache/front/fonts/fail.json'), fn () => null), is_file(public_path('cache/front/fonts/fail.json'))], [false, false]);

    echo "\nSearch patterns\n";
    check('% and _ typed by someone are plain text', DbSearch::pattern('50%_off'), '%50\%\_off%');
    check('backslashes too', DbSearch::pattern('a\\b'), '%a\\\\b%');
    check('SQL Server also escapes [', DbSearch::pattern('[x]', 'sqlsrv'), '%\[x]%');

    exec('rm -rf '.escapeshellarg($tmp));
    echo "\n$pass passed, $fail failed\n";
    exit($fail ? 1 : 0);
}
