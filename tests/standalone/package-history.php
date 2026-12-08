<?php

/**
 * BoholwebCMS — extension and template history: what goes in a saved version, change detection, the zip layout.
 * php tests/standalone/package-history.php
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\Cms\\') && is_file($f = $base.'/app/Cms/'.str_replace('\\', '/', substr($class, 8)).'.php')) {
        require $f;
    }
});

use App\Cms\Extensions\PackageHistory;
use App\Models\PackageRevision;
use App\Sdk\Hook;
use App\Sdk\Setting;

$pass = $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++;
    echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

$tmp = sys_get_temp_dir().'/bw-history-'.bin2hex(random_bytes(4));
$pkg = $tmp.'/extensions/simple-shop';
foreach (['simple-shop.php' => "<?php // v1\n", 'extension.json' => '{"version":"1.0.0"}', 'assets/shop.css' => 'a{}', 'node_modules/big/index.js' => 'x', '.git/HEAD' => 'ref', 'vendor/lib/a.php' => '<?php'] as $rel => $text) {
    @mkdir(dirname($pkg.'/'.$rel), 0777, true);
    file_put_contents($pkg.'/'.$rel, $text);
}
@symlink('/etc', $pkg.'/linked');

echo "What a saved version contains\n";
$rel = fn (array $files, string $root) => array_map(fn ($f) => substr($f, strlen($root) + 1), $files);
$files = PackageHistory::listFiles($pkg);
check('every file, sorted; not node_modules, .git or symlinks (vendor kept: the code needs it)', $rel($files, $pkg), ['assets/shop.css', 'extension.json', 'simple-shop.php', 'vendor/lib/a.php']);
check('a single-file extension is just that file', PackageHistory::listFiles($pkg.'/simple-shop.php'), [$pkg.'/simple-shop.php']);

echo "Change detection\n";
$h1 = PackageHistory::treeHash($pkg, $files);
check('same files → same fingerprint', PackageHistory::treeHash($pkg, PackageHistory::listFiles($pkg)), $h1);
file_put_contents($pkg.'/assets/shop.css', 'a{color:red}');
$h2 = PackageHistory::treeHash($pkg, PackageHistory::listFiles($pkg));
check('an edited file changes it', $h2 !== $h1, true);
rename($pkg.'/assets/shop.css', $pkg.'/assets/store.css');
check('a renamed file changes it', PackageHistory::treeHash($pkg, PackageHistory::listFiles($pkg)) !== $h2, true);
file_put_contents($pkg.'/node_modules/big/index.js', 'changed');
$h3 = PackageHistory::treeHash($pkg, PackageHistory::listFiles($pkg));
file_put_contents($pkg.'/node_modules/big/index.js', 'changed again');
check('node_modules does not count', PackageHistory::treeHash($pkg, PackageHistory::listFiles($pkg)), $h3);

echo "The zip\n";
PackageHistory::zip($pkg, PackageHistory::listFiles($pkg), $tmp.'/v1.zip', 'simple-shop');
$zip = new ZipArchive();
$zip->open($tmp.'/v1.zip');
$names = [];
for ($i = 0; $i < $zip->numFiles; $i++) {
    $names[] = $zip->getNameIndex($i);
}
sort($names);
check('a folder package sits in a folder named after it (the way installs expect)', $names, ['simple-shop/assets/store.css', 'simple-shop/extension.json', 'simple-shop/simple-shop.php', 'simple-shop/vendor/lib/a.php']);
$zip->extractTo($tmp.'/out');
$zip->close();
check('files come back byte for byte', [file_get_contents($tmp.'/out/simple-shop/assets/store.css'), file_get_contents($tmp.'/out/simple-shop/simple-shop.php')], ['a{color:red}', "<?php // v1\n"]);

file_put_contents($tmp.'/extensions/hello.php', "<?php /* Extension Name: Hello */\n");
PackageHistory::zip($tmp.'/extensions/hello.php', PackageHistory::listFiles($tmp.'/extensions/hello.php'), $tmp.'/hello.zip', null);
$zip = new ZipArchive();
$zip->open($tmp.'/hello.zip');
check('a single-file extension is stored at the zip root', [$zip->numFiles, $zip->getNameIndex(0)], [1, 'hello.php']);
$zip->close();

echo "Save, change, restore (with stand-ins for Laravel)\n";
eval('namespace Illuminate\Support\Facades; final class File {
    public static function ensureDirectoryExists($d) { is_dir($d) || mkdir($d, 0777, true); }
    public static function deleteDirectory($d) { if (is_dir($d)) { exec("rm -rf ".escapeshellarg($d)); } return true; }
    public static function copyDirectory($a, $b) { exec("mkdir -p ".escapeshellarg($b)." && cp -a ".escapeshellarg($a)."/. ".escapeshellarg($b), $o, $c); return $c === 0; }
}');
eval('namespace Illuminate\Support; final class Str { public static function random($n = 16) { return substr(bin2hex(random_bytes($n)), 0, $n); } public static function lower($s) { return strtolower($s); } }');
eval('namespace App\Sdk; final class Hook { public static array $on = []; public static function on($n, $cb, $p = 10) { self::$on[$n][] = $cb; } public static function trigger($n, ...$a) { foreach (self::$on[$n] ?? [] as $cb) { $cb(...$a); } } public static function process($n, $v, ...$a) { return $v; } }');
eval('namespace App\Sdk; final class Setting { public static array $v = []; public static function get($k, $d = null) { return self::$v[$k] ?? $d; } }');
eval('namespace App\Sdk; final class Account { public static function id() { return 7; } }');
eval('namespace App\Models; class PackageRevision {
    public static array $rows = []; public static int $next = 1; public array $a = [];
    public function __get($k) { return $this->a[$k] ?? null; } public function __set($k, $v) { $this->a[$k] = $v; }
    public static function create(array $a) { $r = new static; $r->a = $a + ["id" => self::$next++, "created_at" => new \DateTimeImmutable()]; self::$rows[$r->a["id"]] = $r; return $r; }
    public function delete() { unset(self::$rows[$this->a["id"]]); }
    public static function where(array $w) { return new PRQuery(array_values(array_filter(self::$rows, function ($r) use ($w) { foreach ($w as $k => $v) { if ($r->$k !== $v) return false; } return true; }))); }
    public static function whereIn($k, array $ids) { return new PRQuery(array_values(array_filter(self::$rows, fn ($r) => in_array($r->$k, $ids, true)))); }
}
class PRList extends \\ArrayObject { public function first() { return $this[0] ?? null; } public function all() { return $this->getArrayCopy(); } }
class PRQuery { private int $skip = 0; private ?int $take = null; public function __construct(public array $rows) {}
    public function orderByDesc($k) { usort($this->rows, fn ($a, $b) => $b->$k <=> $a->$k); return $this; }
    public function skip($n) { $this->skip = $n; return $this; } public function take($n) { $this->take = $n; return $this; }
    private function slice() { return array_slice($this->rows, $this->skip, $this->take); }
    public function first() { return $this->slice()[0] ?? null; } public function get() { return new PRList($this->slice()); }
    public function pluck($k) { return new class(array_map(fn ($r) => $r->$k, $this->slice())) { public function __construct(public array $v) {} public function all() { return $this->v; } }; }
    public function delete() { foreach ($this->rows as $r) { $r->delete(); } return count($this->rows); }
}');
$GLOBALS['storage'] = $tmp.'/storage';
function storage_path($p = '') { return $GLOBALS['storage'].($p ? '/'.$p : ''); }
function config($k, $d = null) { return $GLOBALS['config'][$k] ?? $d; }
function __($s, $r = []) { foreach ($r as $k => $v) { $s = str_replace(':'.$k, $v, $s); } return $s; }
function report($e) { echo "      (reported: ".$e->getMessage().")\n"; }
$GLOBALS['config'] = [];
$extRoot = $tmp.'/extensions';
$GLOBALS['managers'] = [
    App\Cms\Extensions\ExtensionManager::class => new class($extRoot) {
        public function __construct(public string $root) {}
        public function path() { return $this->root; }
        public function all($fresh = false) {
            $out = [];
            foreach (glob($this->root.'/*') as $p) {
                if (is_dir($p)) { $f = $p.'/'.basename($p).'.php'; $v = json_decode((string) @file_get_contents($p.'/extension.json'), true)['version'] ?? ''; $out[basename($p).'/'.basename($p).'.php'] = ['slug' => basename($p), 'name' => ucfirst(basename($p)), 'version' => $v, 'is_folder' => true, 'dir' => $p, 'file' => $f]; }
                elseif (str_ends_with($p, '.php')) { $out[basename($p)] = ['slug' => basename($p, '.php'), 'name' => 'Hello', 'version' => '1.0', 'is_folder' => false, 'dir' => $this->root, 'file' => $p]; }
            }
            return $out;
        }
    },
    App\Cms\Extensions\TemplateManager::class => new class($tmp.'/templates') { public function __construct(public string $root) {} public function path() { return $this->root; } public function get($s) { return null; } public function all($f = false) { return []; } },
];
function app($abstract = null) { return $GLOBALS['managers'][$abstract] ?? null; }

$h = new PackageHistory();
$h->register();
file_put_contents($pkg.'/extension.json', '{"version":"1.0.0"}');
$first = $h->snapshot('extension', 'simple-shop', 'Saved by hand');
check('a snapshot is saved (version, note, author, zip in storage)', [$first?->version, $first?->note, $first?->author_id, is_file(storage_path('app/'.$first?->archive))], ['1.0.0', 'Saved by hand', 7, true]);
check('nothing changed → no second copy', $h->snapshot('extension', 'simple-shop'), null);

// An update replaces the folder: ZipInstaller announces it first.
$h->noteNext('Before updating to 2.0.0');
Hook::trigger('package:replacing', $pkg, 'simple-shop');
exec('rm -rf '.escapeshellarg($pkg));
mkdir($pkg.'/assets', 0777, true);
file_put_contents($pkg.'/simple-shop.php', "<?php // v2\n");
file_put_contents($pkg.'/extension.json', '{"version":"2.0.0"}');
file_put_contents($pkg.'/assets/new.css', 'b{}');
check('the update noted, and identical to the copy just saved → kept once', [count($h->snapshots('extension', 'simple-shop')), $h->snapshots('extension', 'simple-shop')[0]->note], [1, 'Saved by hand']);

file_put_contents($pkg.'/simple-shop.php', "<?php // v2 edited\n");
$h->noteNext('Before updating to 2.1.0');
Hook::trigger('package:replacing', $pkg, 'simple-shop');
check('a changed folder gets a new copy with the note', [count($h->snapshots('extension', 'simple-shop')), $h->snapshots('extension', 'simple-shop')[0]->note, $h->snapshots('extension', 'simple-shop')[0]->version], [2, 'Before updating to 2.1.0', '2.0.0']);

$result = $h->restoreSnapshot($first);
check('restore puts every file back, removes files added later', [
    file_get_contents($pkg.'/simple-shop.php'), json_decode(file_get_contents($pkg.'/extension.json'), true)['version'], is_file($pkg.'/assets/store.css'), is_file($pkg.'/assets/new.css'),
], ["<?php // v1\n", '1.0.0', true, false]);
check('…reports the versions', [$result['from'], $result['to']], ['2.0.0', '1.0.0']);
check('…what was there was already saved just before, so no duplicate', [count($h->snapshots('extension', 'simple-shop')), $h->snapshots('extension', 'simple-shop')[0]->note], [2, 'Before updating to 2.1.0']);
file_put_contents($pkg.'/simple-shop.php', "<?php // v1, edited after the restore\n");
$h->restoreSnapshot($h->snapshots('extension', 'simple-shop')[0]);
check('changed since: kept first, so the restore can be undone', [$h->snapshots('extension', 'simple-shop')[0]->note, file_get_contents($pkg.'/simple-shop.php')], ['Before restoring version 2.0.0', "<?php // v2 edited\n"]);
$h->restoreSnapshot($h->snapshots('extension', 'simple-shop')[0]);
check('…and undoing it works', file_get_contents($pkg.'/simple-shop.php'), "<?php // v1, edited after the restore\n");
check('no temporary folders left behind', glob(storage_path('app/tmp/*')) ?: [], []);

Setting::$v['package_snapshots_keep'] = 2;
file_put_contents($pkg.'/assets/store.css', 'c{}');
$h->snapshot('extension', 'simple-shop', 'one more');
$left = $h->snapshots('extension', 'simple-shop');
check('only the newest N are kept — and their zips are deleted with them', [count($left), count(glob(storage_path('app/package-history/extension/simple-shop/*.zip')))], [2, 2]);

$GLOBALS['config']['cms.disallow_file_mods'] = true;
try { $h->restoreSnapshot($left[1]); $blocked = false; } catch (RuntimeException $e) { $blocked = true; }
check('CMS_DISALLOW_FILE_MODS blocks restoring', $blocked, true);
unset($GLOBALS['config']['cms.disallow_file_mods']);

echo "Single-file extension\n";
$single = $h->snapshot('extension', 'hello', 'before edit');
file_put_contents($extRoot.'/hello.php', "<?php /* broken */\n");
$h->restoreSnapshot($single);
check('a one-file extension is restored in place', file_get_contents($extRoot.'/hello.php'), "<?php /* Extension Name: Hello */\n");

echo "File revisions\n";
Setting::$v['revisions_keep'] = 3;
$h->beforeEdit('extension', 'simple-shop', 'simple-shop.php', "<?php // v1\n");
$h->recordFile('extension', 'simple-shop', 'simple-shop.php', "<?php // v1 + fix\n");
check('first edit keeps the original, then the new text', array_map(fn ($r) => $r->note ?? '', $h->fileRevisions('extension', 'simple-shop', 'simple-shop.php')->all()), ['', 'Before the first edit']);
$h->beforeEdit('extension', 'simple-shop', 'simple-shop.php', "<?php // v1 + fix\n");
check('saving again from the same text adds nothing extra', count($h->fileRevisions('extension', 'simple-shop', 'simple-shop.php')), 2);
$h->beforeEdit('extension', 'simple-shop', 'simple-shop.php', "<?php // changed by FTP\n");
check('a change made outside the editor is kept and named', $h->fileRevisions('extension', 'simple-shop', 'simple-shop.php')[0]->note, 'Changed outside the editor');
$h->recordFile('extension', 'simple-shop', 'simple-shop.php', "<?php // v4\n");
$h->recordFile('extension', 'simple-shop', 'simple-shop.php', "<?php // v5\n");
check('the newest N per file are kept', array_map(fn ($r) => $r->content, $h->fileRevisions('extension', 'simple-shop', 'simple-shop.php')->all()), ["<?php // v5\n", "<?php // v4\n", "<?php // changed by FTP\n"]);

echo "Deleting\n";
Hook::trigger('extension:deleted', 'simple-shop/simple-shop.php');
clearstatcache();
check('deleting the extension removes its history and zips', [count(PackageRevision::where(['slug' => 'simple-shop'])->get()), is_dir(storage_path('app/package-history/extension/simple-shop'))], [0, false]);

exec('rm -rf '.escapeshellarg($tmp));
echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
