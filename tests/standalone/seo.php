<?php

/**
 * BoholwebCMS — meta descriptions, robots.txt and the XML sitemap (no Laravel needed).
 * php tests/standalone/seo.php
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    $map = ['App\\Cms\\' => '/app/Cms/', 'App\\Models\\' => '/app/Models/'];
    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix) && is_file($f = $base.$dir.str_replace('\\', '/', substr($class, strlen($prefix))).'.php')) {
            require $f;
        }
    }
});

eval('namespace App\Sdk; final class Hook { public static array $mods = []; public static function process($n, $v, ...$a) { foreach (self::$mods[$n] ?? [] as $cb) { $v = $cb($v, ...$a); } return $v; } public static function modify($n, $cb) { self::$mods[$n][] = $cb; } public static function trigger($n, ...$a) {} }');
eval('namespace App\Sdk; final class Setting { public static array $v = []; public static function get($k, $d = null) { return array_key_exists($k, self::$v) ? self::$v[$k] : $d; } }');
eval('namespace App\Sdk; final class Shortcode { public static function strip($t) { return preg_replace("/\[\/?[a-z_]+[^\]]*\]/i", "", $t); } }');
eval('namespace App\Sdk; final class Account { public static function can($p) { return true; } }');

// A stand-in for the Eloquent model.
eval('namespace App\Models; class Entry { public $password = null; public $excerpt = ""; public $content = ""; public array $metaValues = []; public function __construct(array $a = []) { foreach ($a as $k => $v) { $this->$k = $v; } } public function getMeta($k, $d = null) { return $this->metaValues[$k] ?? $d; } }');

$GLOBALS['container'] = [];
function app($abstract = null) { return $GLOBALS['container'][$abstract] ?? null; }
function url($p = '') { return 'https://dive.test'.($p === '' || $p === '/' ? '' : '/'.ltrim($p, '/')); }
function __($s, $r = []) { foreach ($r as $k => $v) { $s = str_replace(':'.$k, $v, $s); } return $s; }

use App\Cms\Seo\Seo;
use App\Cms\Seo\Sitemap;
use App\Sdk\Hook;
use App\Sdk\Setting;

$pass = $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++;
    echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "Meta descriptions\n";
check('tags, shortcodes, entities and whitespace removed',
    Seo::clean("<h2>Reef  dives</h2>\n<p>Night &amp; day [contact_form id=\"3\"] trips<br>daily.</p><script>alert(1)</script>"),
    'Reef dives Night & day trips daily.');
$long = str_repeat('Coral gardens and wrecks ', 20);
$cut = Seo::clean($long);
check('cut to 160 characters at a word, with …', [mb_strlen($cut) <= 160, str_ends_with($cut, '…'), str_contains($cut, 'wreck …')], [true, true, false]);
check('a short description is left alone', Seo::clean('Dive with us.'), 'Dive with us.');
check('first candidate with text wins', Seo::firstOf('', '  <p> </p> ', 'From the excerpt', 'From the content'), 'From the excerpt');
check('nothing anywhere → empty', Seo::firstOf(null, '', '[gallery]'), '');
check('saved text: plain, at most 320, no …', [mb_strlen(Seo::sanitizeDescription(str_repeat('a ', 400))), str_contains(Seo::sanitizeDescription('<b>Bold</b> text'), '<')], [320, false]);
check('multibyte text is cut safely', mb_check_encoding(Seo::clean(str_repeat('Pagsisid sa Bohol — ', 30)), 'UTF-8'), true);

echo "robots.txt\n";
$robots = Seo::robotsTxt('https://dive.test/sitemap.xml', "User-agent: GPTBot\r\nDisallow: /");
check('keeps search engines out of the admin and installer', [str_contains($robots, "Disallow: /admin/\n"), str_contains($robots, "Disallow: /install$\n"), str_contains($robots, "Disallow: /install/\n")], [true, true, true]);
check('does not hide pages whose address starts with "install"', str_contains($robots, "Disallow: /install\n"), false);
check('announces the sitemap', str_contains($robots, "\nSitemap: https://dive.test/sitemap.xml\n"), true);
check('adds the owner’s rules', str_contains($robots, "User-agent: GPTBot\nDisallow: /\n"), true);
check('discouraged: no sitemap, nothing blocked beyond the admin (pages say noindex)', [str_contains(Seo::robotsTxt('https://dive.test/sitemap.xml', '', true), 'Sitemap'), str_contains(Seo::robotsTxt(null, '', true), "Disallow: /\n")], [false, false]);

echo "Sitemap XML\n";
$xml = Sitemap::renderUrlset([
    ['loc' => 'https://dive.test/', 'lastmod' => new DateTimeImmutable('2026-10-01 09:00:00', new DateTimeZone('Asia/Manila'))],
    ['loc' => 'https://dive.test/?p=3&x=<y>', 'lastmod' => '2026-10-02 10:00:00'],
    ['loc' => 'javascript:alert(1)'],
    ['loc' => ''],
], 'https://dive.test/sitemap.xsl');
$dom = new DOMDocument();
check('well-formed XML', @$dom->loadXML($xml), true);
$x = new DOMXPath($dom);
$x->registerNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
check('only http(s) URLs, escaped', [$x->query('//s:url')->length, $x->evaluate('string(//s:url[2]/s:loc)')], [2, 'https://dive.test/?p=3&x=<y>']);
check('lastmod as W3C datetime', [$x->evaluate('string(//s:url[1]/s:lastmod)'), $x->evaluate('string(//s:url[2]/s:lastmod)')], ['2026-10-01T09:00:00+08:00', gmdate('Y-m-d\TH:i:s+00:00', strtotime('2026-10-02 10:00:00'))]);
check('stylesheet instruction', str_contains($xml, '<?xml-stylesheet type="text/xsl" href="https://dive.test/sitemap.xsl"?>'), true);
$index = Sitemap::renderIndex([['loc' => 'https://dive.test/sitemap-type-page-1.xml']]);
check('index root and entries', [str_contains($index, '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'), substr_count($index, '<sitemap><loc>')], [true, 1]);

$xsl = Sitemap::stylesheet('XML Sitemap', 'Pages & posts <here>', 'URL', 'Last modified');
$xslDom = new DOMDocument();
check('stylesheet is well-formed (labels escaped)', @$xslDom->loadXML($xsl), true);
if (class_exists(XSLTProcessor::class)) {
    $proc = new XSLTProcessor();
    $proc->importStylesheet($xslDom);
    $html = (string) $proc->transformToXml($dom);
    check('browsers see a table of the URLs', [substr_count($html, '<tr>'), str_contains($html, 'href="https://dive.test/?p=3&amp;x=&lt;y&gt;"'), str_contains($html, '2026-10-01')], [3, true, true]);
} else {
    echo "  - XSLTProcessor not installed, transform skipped\n";
}

echo "Sitemap pages\n";
$types = new class extends App\Cms\Content\EntryTypeRegistry { public function __construct() {} public function all(): array { return []; } };
$taxes = new class extends App\Cms\Content\TaxonomyRegistry { public function __construct() {} public function all(): array { return []; } };
$permalinks = (new ReflectionClass(App\Cms\Support\Permalinks::class))->newInstanceWithoutConstructor();
$sitemap = new Sitemap($types, $taxes, $permalinks);
Hook::modify('sitemap:per_page', fn () => 2);
Hook::modify('sitemap:providers', fn (array $p) => $p + ['shop-brands' => [
    'count' => fn () => 5,
    'urls' => fn (int $page, int $per) => array_map(fn ($i) => ['loc' => url('/brands/b'.$i)], range(($page - 1) * $per + 1, min(5, $page * $per))),
]]);
check('one sitemap per page of URLs', array_column($sitemap->index(), 'loc'), ['https://dive.test/sitemap-shop-brands-1.xml', 'https://dive.test/sitemap-shop-brands-2.xml', 'https://dive.test/sitemap-shop-brands-3.xml']);
check('last page', array_column($sitemap->urls('shop-brands', 3), 'loc'), ['https://dive.test/brands/b5']);
check('past the end, unknown provider, page 0 → 404', [$sitemap->urls('shop-brands', 4) ?? 'none', $sitemap->urls('nope', 1) ?? 'none', $sitemap->urls('shop-brands', 0) ?? 'none'], ['none', 'none', 'none']);
check('on by default', Sitemap::enabled(), true);
Setting::$v = ['discourage_search_engines' => true];
check('off while search engines are discouraged', Sitemap::enabled(), false);
Setting::$v = ['sitemap_enabled' => false];
check('off when unticked', Sitemap::enabled(), false);
Setting::$v = [];

echo "Search engines box\n";
$GLOBALS['container'][App\Cms\Content\EntryTypeRegistry::class] = new class extends App\Cms\Content\EntryTypeRegistry {
    public function __construct() {}
    public function get(string $name): ?array { return ['page' => ['public' => true, 'url' => ['slug' => 'page']], 'product' => ['public' => true, 'url' => ['slug' => 'shop']], 'shop_order' => ['public' => false, 'url' => false]][$name] ?? null; }
};
$boxes = new App\Cms\Admin\EditorPanelRegistry();
$boxes->add('search_engines', 'Search engines', fn (string $type, array $args) => ! empty($args['public']) && ($args['url'] ?? null) !== false || in_array($type, ['entry', 'page'], true));
$boxes->add('product_data', 'Product data', 'product');
check('on public types (also ones registered later), not on private ones', [
    array_column($boxes->forType('page'), 'id'), array_column($boxes->forType('product'), 'id'), array_column($boxes->forType('shop_order'), 'id'),
], [['search_engines'], ['search_engines', 'product_data'], []]);

echo "What each page gets\n";
use App\Models\Entry;
$td = (new ReflectionClass(App\Cms\Frontend\TemplateData::class))->newInstanceWithoutConstructor();
$describe = fn (array $context, array $view = []) => (fn () => $this->description($context + ['entry' => null, 'page' => null, 'archive' => null, 'kind' => 'single', 'is_front_page' => false, 'title' => ''], ['site' => ['name' => 'Bohol Dive Co', 'description' => 'Reefs and wrecks'], 'view' => $view]))->call($td);
$written = new Entry(['excerpt' => 'Excerpt text.', 'content' => '<p>Body text.</p>', 'metaValues' => [Seo::DESCRIPTION => 'Written for Google.', Seo::NOINDEX => '1']]);
check('written description wins; noindex read', $describe(['entry' => $written]), ['Written for Google.', true]);
check('then the excerpt', $describe(['entry' => new Entry(['excerpt' => 'Excerpt text.', 'content' => 'Body'])]), ['Excerpt text.', false]);
check('then the content', $describe(['entry' => new Entry(['content' => '<p>Body [gallery] text.</p>'])]), ['Body text.', false]);
check('page-builder page (no stored content): what visitors see', $describe(['entry' => new Entry()], ['entry' => ['content' => '<section><h1>Dive Bohol</h1><p>Daily trips.</p></section>']]), ['Dive Bohol Daily trips.', false]);
check('password-protected: never the content', $describe(['entry' => new Entry(['password' => 'x', 'content' => '<p>Secret</p>'])], ['entry' => ['content' => 'Secret']]), ['', false]);
check('an entry with no text does not borrow the tagline', $describe(['entry' => new Entry(), 'kind' => 'page']), ['', false]);
check('front page with no text: tagline', $describe(['entry' => new Entry(), 'kind' => 'front_page', 'is_front_page' => true]), ['Reefs and wrecks', false]);
check('Entries page: its own description', $describe(['kind' => 'entries_page', 'page' => new Entry(['metaValues' => [Seo::DESCRIPTION => 'News from the reef.']])]), ['News from the reef.', false]);
check('latest entries home: tagline', $describe(['kind' => 'home', 'is_front_page' => true]), ['Reefs and wrecks', false]);
check('category with a description', $describe(['kind' => 'archive', 'archive' => ['type' => 'category', 'term' => ['name' => 'Wrecks', 'description' => '<p>Sunken ships.</p>']]]), ['Sunken ships.', false]);
check('tag without one: names the list', $describe(['kind' => 'archive', 'archive' => ['type' => 'tag', 'term' => ['name' => 'Nudibranch', 'description' => '']]]), ['Entries in “Nudibranch” on Bohol Dive Co.', false]);
check('author', $describe(['kind' => 'archive', 'archive' => ['type' => 'author', 'author' => ['name' => 'Haive', 'bio' => '']]]), ['Entries by Haive on Bohol Dive Co.', false]);
check('page 2 differs from page 1', $describe(['kind' => 'archive', 'archive' => ['type' => 'category', 'term' => ['name' => 'Wrecks', 'description' => 'Sunken ships.']]], ['pagination' => ['current' => 2]]), ['Sunken ships – Page 2', false]);

echo "\nSEO title, canonical, social\n";
check('title: "Name – Site", separator from settings, typed SEO title used as is', [Seo::documentTitle('About <b>us</b>', 'Bohol Dive Co.'), Seo::documentTitle('About us', 'Bohol Dive Co.', '|'), Seo::documentTitle('About us', 'Site', '–', '  Dive with us in Bohol  '), Seo::documentTitle('', 'Site')],
    ['About us – Bohol Dive Co.', 'About us | Bohol Dive Co.', 'Dive with us in Bohol', 'Site']);
check('only offered separators', [Seo::separator('|'), Seo::separator('<script>'), Seo::separator(null)], ['|', '–', '–']);
check('SEO title: plain text, one line, at most 120', [Seo::sanitizeTitle("Dive <em>Bohol</em>\n now"), mb_strlen(Seo::sanitizeTitle(str_repeat('a', 300)))], ['Dive Bohol now', 120]);
check('canonical: only absolute http(s) addresses', array_map([Seo::class, 'sanitizeUrl'], ['https://medium.com/@me/post-1', 'javascript:alert(1)', '/relative', 'http://x', 'https://ex ample.com', '']), ['https://medium.com/@me/post-1', '', '', 'http://x', '', '']);
check('twitter:site from a name, @name or profile address', array_map([Seo::class, 'twitterHandle'], ['boholdive', '@boholdive', 'https://x.com/boholdive', 'https://twitter.com/boholdive/', 'not valid!', '']), ['@boholdive', '@boholdive', '@boholdive', '@boholdive', '', '']);
check('verification: the code, or the code from a pasted <meta> tag', array_map([Seo::class, 'verificationCode'], ['abc123XYZ_-', '<meta name="google-site-verification" content="tok-EN_123" />', '"><script>', '']), ['abc123XYZ_-', 'tok-EN_123', '', '']);
$e = new App\Models\Entry(['metaValues' => [Seo::TITLE => ' Best dives ', Seo::CANONICAL => 'https://a.b/c']]);
check('typed title and canonical are read from the entry', [Seo::writtenTitle($e), Seo::writtenCanonical($e), Seo::writtenTitle(new App\Models\Entry())], ['Best dives', 'https://a.b/c', '']);

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
