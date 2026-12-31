<?php
/**
 * 2.24.2: the root element's page data (InertiaRoot) — smaller, still the data-page attribute, and safe to put in it.
 *   php tests/standalone/inertia-root.php
 */

$base = dirname(__DIR__, 2);
require $base.'/app/Cms/Support/InertiaRoot.php';
if (! function_exists('e')) {
    function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}
use App\Cms\Support\InertiaRoot;

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

/** What a browser gives code that reads the attribute: the value with entities decoded. */
function attr(string $html): ?string {
    $doc = new DOMDocument();
    @$doc->loadHTML('<!doctype html><html><head><meta charset="utf-8"></head><body>'.$html.'</body></html>');
    $el = $doc->getElementById('app');
    return $el ? $el->getAttribute('data-page') : null;
}

$page = [
    'component' => 'Front/Template',
    'props' => [
        'html' => "<p class=\"x\">Tom's & Jerry's</p></div></script><!-- --> <img src=x onerror=alert(1)> \u{2028} / é 日本 🙂",
        'quote' => "'\"'\"", 'amp' => '&amp; &lt; &#39;', 'backslash' => 'C:\\path\\$1', 'nested' => ['a' => [1, 2.5, null, true]],
    ],
    'url' => '/page?a=1&b=2',
    'version' => 'abc',
];

$html = InertiaRoot::html($page);
$old = '<div id="app" data-page="'.e(json_encode($page)).'"></div>';
check('the root element is still #app with data-page', str_starts_with($html, '<div id="app" data-page=\''), true);
check('reads back as the same page', json_decode((string) attr($html), true), $page);
check('the old form reads back the same too (sanity)', json_decode((string) attr($old), true), $page);
preg_match("/data-page='([^']*)'/", $html, $m);
check('the value holds no quote that could end the attribute', isset($m[1]) && ! str_contains($m[1], "'"), true);
check('the value holds no & (so no entities for a browser to decode)', isset($m[1]) && ! str_contains($m[1], '&'), true);
check('the whole element is just one tag pair', substr_count($html, '<div') === 1 && str_ends_with($html, "'></div>"), true);
check('smaller than the old form', strlen($html) < strlen($old), true);

$ssr = '<div id="app" data-page="'.e(json_encode($page)).'"><main>Hello \\ $1 world</main></div>';
$out = InertiaRoot::ssrBody($ssr, $page);
check('server-rendered page: the data reads back the same', json_decode((string) attr($out), true), $page);
check('server-rendered page: the markup inside is untouched', str_ends_with($out, '><main>Hello \\ $1 world</main></div>'), true);
check('server-rendered page in another shape is left alone', InertiaRoot::ssrBody('<section>x</section>', $page), '<section>x</section>');
check('compile() keeps the SSR handling', str_contains(InertiaRoot::compile(''), '$__inertiaSsrResponse = app(\Inertia\Ssr\Gateway::class)->dispatch($page)'), true);
check('compile() takes an id and cleans it', str_contains(InertiaRoot::compile("'my\"app'"), "'myapp'"), true);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
