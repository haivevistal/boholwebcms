<?php

/**
 * BoholwebCMS — revisions: what is kept, the diff, and the admin comparison (no Laravel needed).
 * php tests/standalone/revisions.php
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\Cms\\') && is_file($f = $base.'/app/Cms/'.str_replace('\\', '/', substr($class, 8)).'.php')) {
        require $f;
    }
});
eval('namespace App\Sdk; final class Hook { public static array $mods = []; public static function process($n, $v, ...$a) { foreach (self::$mods[$n] ?? [] as $cb) { $v = $cb($v, ...$a); } return $v; } public static function modify($n, $cb) { self::$mods[$n][] = $cb; } public static function trigger($n, ...$a) {} public static function on($n, $cb, $p = 10) {} }');
eval('namespace App\Sdk; final class Setting { public static array $v = []; public static function get($k, $d = null) { return array_key_exists($k, self::$v) ? self::$v[$k] : $d; } }');
eval('namespace App\Sdk; final class Account { public static function can($p) { return true; } public static function id() { return 1; } }');
$GLOBALS['container'] = [];
function app($abstract = null) { return $GLOBALS['container'][$abstract] ?? null; }
function __($s, $r = []) { foreach ($r as $k => $v) { $s = str_replace(':'.$k, $v, $s); } return $s; }

use App\Cms\Content\RevisionDiff;
use App\Cms\Content\RevisionPresenter;
use App\Cms\Content\Revisions;
use App\Sdk\Hook;
use App\Sdk\Setting;

$pass = $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++;
    echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "What a revision keeps\n";
$patterns = ['_meta_description', '_noindex', '_flx_*', '_price'];
$meta = ['_price' => '49.50', '_stock' => 7, '_flx_data' => ['tree' => [1]], '_flx_html' => '<p>x</p>', '_meta_description' => 'Dive', '_edit_lock' => '123', 'color' => 'blue'];
$p = Revisions::payloadFrom('Night Dive', '<p>Hi</p>', null, $meta, $patterns);
check('title, content, excerpt and only the revisioned meta (never stock or locks)', [array_keys($p), array_keys($p['meta']), $p['excerpt']],
    [['title', 'content', 'excerpt', 'meta'], ['_flx_data', '_flx_html', '_meta_description', '_price'], '']);
check('prefix patterns', [Revisions::keyMatches('_flx_css', $patterns), Revisions::keyMatches('_flx', $patterns), Revisions::keyMatches('_stock', $patterns)], [true, false, false]);
$reordered = Revisions::payloadFrom('Night Dive', '<p>Hi</p>', '', array_reverse($meta, true), $patterns);
check('same content → same hash, whatever the meta order', Revisions::hash($p) === Revisions::hash($reordered), true);
check('any change → new hash', Revisions::hash($p) === Revisions::hash(Revisions::payloadFrom('Night Dive', '<p>Hi!</p>', '', $meta, $patterns)), false);
check('48.5 and 48.50 are different values', Revisions::hash(Revisions::payloadFrom('', '', '', ['_price' => 48.5], $patterns)) === Revisions::hash(Revisions::payloadFrom('', '', '', ['_price' => '48.50'], $patterns)), false);

echo "How many are kept\n";
check('25 by default', Revisions::keep(), 25);
Setting::$v['revisions_keep'] = '0';
check('0 = off', Revisions::keep(), 0);
Setting::$v['revisions_keep'] = -5;
check('never negative', Revisions::keep(), 0);
Setting::$v = [];
Hook::modify('revisions:keep', fn ($n) => $n * 2);
check('revisions:keep modifier', Revisions::keep(), 50);
Hook::$mods = [];

$GLOBALS['container'][App\Cms\Content\EntryTypeRegistry::class] = $types = new class extends App\Cms\Content\EntryTypeRegistry {
    public function __construct() {}
    public function get(string $name): ?array { return ['page' => ['admin_ui' => true, 'revisions' => true], 'shop_order' => ['admin_ui' => true, 'revisions' => false], 'internal' => ['admin_ui' => false, 'revisions' => false]][$name] ?? null; }
};
$revisions = new Revisions($types);
check('on for content types, off where a type opts out or is unknown', [$revisions->enabledFor('page'), $revisions->enabledFor('shop_order'), $revisions->enabledFor('internal'), $revisions->enabledFor('nope')], [true, false, false, false]);
Hook::modify('revisions:meta_keys', fn (array $k, string $type) => $type === 'page' ? [...$k, '_hero_*'] : $k);
check('extensions add meta keys', in_array('_hero_*', $revisions->metaKeys('page'), true), true);

echo "The diff\n";
$old = "<h2>Night dives</h2><p>Every evening at 6 pm.</p><p>Bring a torch.</p><ul><li>Panglao</li><li>Balicasag</li></ul>";
$new = "<h2>Night dives</h2><p>Every evening at 7 pm, all year.</p><p>Bring a torch.</p><ul><li>Panglao</li><li>Cabilao</li><li>Balicasag</li></ul>";
$d = RevisionDiff::compare($old, $new);
$ops = array_map(fn ($r) => $r['op'].' '.$r['text'], $d['rows']);
check('HTML split into blocks; changes found line by line', $ops, [
    'same <h2>Night dives</h2>', 'del <p>Every evening at 6 pm.</p>', 'add <p>Every evening at 7 pm, all year.</p>', 'same <p>Bring a torch.</p>',
    'same <ul>', 'same <li>Panglao</li>', 'add <li>Cabilao</li>', 'same <li>Balicasag</li>', 'same </ul>',
]);
check('counts', [$d['added'], $d['removed']], [2, 1]);
$words = fn (array $parts, string $op) => implode('|', array_map(fn ($x) => $x['text'], array_filter($parts, fn ($x) => $x['op'] === $op)));
check('changed words marked inside an edited line', [$words($d['rows'][1]['parts'], 'del'), $words($d['rows'][2]['parts'], 'add')], ['6', '7|, all year']);
check('plain text diffs by line', array_column(RevisionDiff::compare("a\nb\nc", "a\nB\nc")['rows'], 'op'), ['same', 'del', 'add', 'same']);
check('code mode keeps blank lines and HTML as written', array_map(fn ($r) => $r['op'].':'.$r['text'], RevisionDiff::compare("<?php\n\n\$a = '<p>x</p><p>y</p>';\n", "<?php\n\n\$a = '<p>x</p><p>z</p>';\n", true)['rows']),
    ['same:<?php', 'same:', "del:\$a = '<p>x</p><p>y</p>';", "add:\$a = '<p>x</p><p>z</p>';"]);
check('identical → no changes', [RevisionDiff::compare('<p>x</p>', '<p>x</p>')['added'], RevisionDiff::compare('', '')['rows']], [0, []]);
check('from nothing (the first revision)', array_column(RevisionDiff::compare('', "<p>a</p><p>b</p>")['rows'], 'op'), ['add', 'add']);

$long = implode("\n", array_map(fn ($i) => "line {$i}", range(1, 40)));
$collapsed = RevisionDiff::collapse(RevisionDiff::compare($long, str_replace('line 20', 'line twenty', $long))['rows'], 2);
check('unchanged stretches collapsed, 2 lines of context', array_map(fn ($r) => $r['op'] === 'skip' ? 'skip '.$r['count'] : $r['op'], $collapsed), ['skip 17', 'same', 'same', 'del', 'add', 'same', 'same', 'skip 18']);

$big = implode("\n", array_map(fn ($i) => "row {$i}", range(1, 2000)));
$bigNew = implode("\n", array_map(fn ($i) => $i % 2 ? "row {$i}" : "changed {$i}", range(1, 2000)));
$t = microtime(true);
$m0 = memory_get_usage();
$bd = RevisionDiff::compare($big, $bigNew);
check('a long page with edits far apart: just those lines', (function () use ($big) {
    $edited = str_replace(["row 10\n", "row 1990\n"], ["row ten\n", ''], $big);
    $r = RevisionDiff::compare($big, $edited);
    return [$r['added'], $r['removed']];
})(), [1, 2]);
check('a big rewrite stays fast and small', [$bd['added'], $bd['removed'], microtime(true) - $t < 3, memory_get_peak_usage() - $m0 < 96 * 1024 * 1024], [1999, 1999, true, true]);
check('a huge page gets a summary', RevisionDiff::compare(str_repeat("x\n", 6000), str_repeat("y\n", 6000))['truncated'], true);

echo "Showing meta values\n";
check('values as text', [RevisionPresenter::text(null), RevisionPresenter::text(true), RevisionPresenter::text(12.5), RevisionPresenter::text(['a' => 1])], ['', '1', '12.5', "{\n    \"a\": 1\n}"]);

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
