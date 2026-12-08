<?php

/**
 * BoholwebCMS — the directory: trusted directory keys and searching the downloaded list (no Laravel needed).
 * php tests/standalone/directory.php
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\Cms\\') && is_file($f = $base.'/app/Cms/'.str_replace('\\', '/', substr($class, 8)).'.php')) {
        require $f;
    }
});
eval('namespace App\Sdk; final class Hook { public static function process($n, $v, ...$a) { return $v; } public static function trigger(...$a) {} }');
eval('namespace App\Sdk; final class Setting { public static array $v = []; public static function get($k, $d = null) { return self::$v[$k] ?? $d; } public static function set($k, $v, $a = null) { self::$v[$k] = $v; } }');
function config($k, $d = null) { return $GLOBALS['config'][$k] ?? $d; }
function app($a = null) { return null; }
$GLOBALS['config'] = ['cms.directory.search_url' => ''];

use App\Cms\Updates\DirectoryKeys;
use App\Cms\Updates\PackageDirectory;
use App\Cms\Updates\ReleaseSignature;

$pass = $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++;
    echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "Directory keys\n";
$release = ReleaseSignature::generateKeyPair();
$other = ReleaseSignature::generateKeyPair();
$dirKey = ReleaseSignature::generateKeyPair();
$keys = [$dirKey['public']];
$doc = ['keys' => $keys, 'issued' => '2026-10-09', 'signature' => ReleaseSignature::sign(DirectoryKeys::SIGNED_VERSION, DirectoryKeys::digest($keys), $release['secret'])];
check('a list signed by the release key is trusted', DirectoryKeys::fromDocument($doc, [$release['public']]), $keys);
check('…not when another key signed it', DirectoryKeys::fromDocument($doc, [$other['public']]), []);
$added = $doc;
$added['keys'][] = $other['public'];
check('…not when a key was added afterwards', DirectoryKeys::fromDocument($added, [$release['public']]), []);
$junk = $doc;
$junk['keys'] = [$dirKey['public'], 'not-a-key'];
check('…not with a malformed key in it', DirectoryKeys::fromDocument($junk, [$release['public']]), []);
check('garbage → nothing', [DirectoryKeys::fromDocument('x', [$release['public']]), DirectoryKeys::fromDocument(['keys' => $keys], [$release['public']])], [[], []]);
$coreSig = ReleaseSignature::sign('2.8.0', str_repeat('a', 64), $dirKey['secret']);
check('a directory key’s signature does not pass the release-key check that core updates use', ReleaseSignature::verify('2.8.0', str_repeat('a', 64), $coreSig, [$release['public']]), false);
$pkgSig = ReleaseSignature::sign(ReleaseSignature::packageVersion('extension', 'shop', '1.0.0'), str_repeat('b', 64), $dirKey['secret']);
check('…and a package signature is bound to its type, slug and version', [
    ReleaseSignature::verify(ReleaseSignature::packageVersion('extension', 'shop', '1.0.0'), str_repeat('b', 64), $pkgSig, $keys),
    ReleaseSignature::verify(ReleaseSignature::packageVersion('extension', 'shop2', '1.0.0'), str_repeat('b', 64), $pkgSig, $keys),
], [true, false]);

echo "Searching the downloaded list\n";
$entry = fn ($name, $desc, $tags, $paid = false, $released = '2026-09-01') => ['name' => $name, 'description' => $desc, 'author' => 'Dev', 'tags' => $tags, 'paid' => $paid, 'released' => $released];
$dir = new class(null) extends PackageDirectory {
    public array $entries = [];
    public function catalog(string $type, bool $fresh = false): array { return ['entries' => $this->entries, 'fetched_at' => time(), 'error' => null]; }
    public function items(string $type, array $entries, ?array $order = null): array { return array_values(array_map(fn ($s) => $s, $order ?? array_keys($entries))); }
};
$dir->entries = [
    'simple-shop' => $entry('Simple Shop', 'Sell products with a cart and checkout.', ['shop', 'ecommerce']),
    'shop-reports' => $entry('Reports', 'Sales charts for your shop.', ['reports'], true, '2026-10-05'),
    'seo-kit' => $entry('SEO Kit', 'Titles, sitemaps and schema.', ['seo']),
    'gallery' => $entry('Gallery', 'Image galleries.', ['media']),
];
check('name matches rank above description matches', $dir->search('extension', ['q' => 'shop'])['items'], ['simple-shop', 'shop-reports']);
check('every word must match', $dir->search('extension', ['q' => 'shop charts'])['items'], ['shop-reports']);
check('tag filter', $dir->search('extension', ['tag' => 'seo'])['items'], ['seo-kit']);
check('free / paid filter', [$dir->search('extension', ['q' => 'shop', 'price' => 'paid'])['items'], $dir->search('extension', ['q' => 'shop', 'price' => 'free'])['items']], [['shop-reports'], ['simple-shop']]);
check('newest first', $dir->search('extension', ['sort' => 'newest'])['items'][0], 'shop-reports');
$r = $dir->search('extension', ['q' => 'nothing-like-this']);
check('no match', [$r['items'], $r['total'], $r['source']], [[], 0, 'local']);
for ($i = 0; $i < 30; $i++) {
    $dir->entries['pkg-'.$i] = $entry('Package '.$i, 'Filler', ['bulk']);
}
$p2 = $dir->search('extension', ['tag' => 'bulk', 'page' => 2]);
check('24 a page', [$p2['total'], $p2['pages'], count($p2['items'])], [30, 2, 6]);
check('tags offered for filtering', in_array('seo', $dir->search('extension', [])['tags'], true), true);

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
