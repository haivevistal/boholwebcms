<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for one-click updates:
 *   php tests/standalone/update.php
 * Builds a signed release of a fake project with tools/release.php, then
 * verifies, extracts and swaps it into a fake installed site, and rolls back.
 */

$base = dirname(__DIR__, 2);
require $base.'/app/Cms/Updates/ReleaseSignature.php';
require $base.'/app/Cms/Updates/CoreUpdater.php';

use App\Cms\Updates\CoreUpdater;
use App\Cms\Updates\ReleaseSignature;

$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return true; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
    return false;
}
function throws(string $label, callable $fn, string $contains) {
    try { $fn(); check($label, 'no exception', $contains); }
    catch (Throwable $e) { check($label, str_contains($e->getMessage(), $contains), true); }
}
function put(string $file, string $content = 'x') { @mkdir(dirname($file), 0755, true); file_put_contents($file, $content); }
function cms_config(string $version, string $key = '') {
    return "<?php\nreturn [\n    'version' => '{$version}',\n    'updates' => [\n        'public_keys' => array_filter([\n            '{$key}',\n        ]),\n    ],\n];\n";
}

$tmp = sys_get_temp_dir().'/cms-update-test-'.bin2hex(random_bytes(4));
mkdir($tmp);
register_shutdown_function(fn () => CoreUpdater::deleteDirectory($tmp));
$php = escapeshellarg(PHP_BINARY);
$tool = escapeshellarg($base.'/tools/release.php');
$keyFile = $tmp.'/keys/release.key';

echo "Release tool\n";
exec("$php $tool keygen --key=".escapeshellarg($keyFile).' 2>&1', $out, $code);
check('keygen exits 0', $code, 0);
check('secret key file written', is_file($keyFile), true);
$public = ReleaseSignature::publicKeyFromSecret(trim(file_get_contents($keyFile)));
check('public key printed', str_contains(implode("\n", $out), $public), true);

// A fake project at version 9.9.9
$src = $tmp.'/src';
put("$src/config/cms.php", cms_config('9.9.9', $public));
put("$src/artisan", "#!/usr/bin/env php\n<?php\n");
put("$src/bootstrap/app.php", '<?php // new');
put("$src/bootstrap/cache/.gitignore", "*\n");
put("$src/bootstrap/cache/services.php", '<?php // cached');
put("$src/vendor/autoload.php", '<?php // new vendor');
put("$src/public/index.php", '<?php // new index');
put("$src/public/build/manifest.json", '{}');
put("$src/app/NewThing.php", '<?php // new');
put("$src/composer.json", '{"require":{"php":"^8.3"}}');
put("$src/CHANGELOG.md", "# Changelog\n\n## 9.9.9\n\n- Shiny thing\n\n## 1.0.0\n\n- Old\n");
put("$src/.env", 'APP_KEY=secret');
put("$src/storage/logs/.gitignore", "*\n");
put("$src/storage/logs/laravel.log", 'log');
put("$src/storage/app/.cms-installed", 'x');
put("$src/database/database.sqlite", 'db');
put("$src/content/extensions/demo/demo.php", '<?php // bundled extension');
put("$src/public/versions/boholwebcms-1.0.0.zip", 'old release');

$out = [];
$outDir = $tmp.'/versions';
exec("$php $tool build --root=".escapeshellarg($src).' --key='.escapeshellarg($keyFile).' --out='.escapeshellarg($outDir).' --requires-from=1.0.0 2>&1', $out, $code);
check('build exits 0', $code, 0) || print(implode("\n", $out)."\n");
$latest = json_decode((string) @file_get_contents("$outDir/latest.json"), true);
check('latest.json version', $latest['version'] ?? null, '9.9.9');
check('latest.json relative download', $latest['download'] ?? null, 'boholwebcms-9.9.9.zip');
check('latest.json requires_php from composer.json', $latest['requires_php'] ?? null, '8.3');
check('latest.json requires_from', $latest['requires_from'] ?? null, '1.0.0');
check('changelog section extracted', $latest['changelog'] ?? null, '- Shiny thing');
check('releases.json history', count(json_decode(file_get_contents("$outDir/releases.json"), true)), 1);
$zipPath = "$outDir/boholwebcms-9.9.9.zip";
check('sha256 matches zip', hash_file('sha256', $zipPath), $latest['sha256']);

$zip = new ZipArchive; $zip->open($zipPath);
$names = []; for ($i = 0; $i < $zip->numFiles; $i++) $names[] = $zip->getNameIndex($i); $zip->close();
check('zip wraps files in boholwebcms/', in_array('boholwebcms/app/NewThing.php', $names, true), true);
check('.env excluded', in_array('boholwebcms/.env', $names, true), false);
check('logs excluded', in_array('boholwebcms/storage/logs/laravel.log', $names, true), false);
check('storage skeleton kept', in_array('boholwebcms/storage/logs/.gitignore', $names, true), true);
check('installed marker excluded', in_array('boholwebcms/storage/app/.cms-installed', $names, true), false);
check('sqlite db excluded', in_array('boholwebcms/database/database.sqlite', $names, true), false);
check('published releases (public/versions) excluded', in_array('boholwebcms/public/versions/boholwebcms-1.0.0.zip', $names, true), false);
check('bootstrap cache excluded', in_array('boholwebcms/bootstrap/cache/services.php', $names, true), false);

$out = [];
exec("$php $tool verify --root=".escapeshellarg($src).' --out='.escapeshellarg($outDir).' 2>&1', $out, $code);
check('verify command passes', $code, 0);

echo "\nSignatures\n";
check('valid signature', ReleaseSignature::verify('9.9.9', $latest['sha256'], $latest['signature'], [$public]), true);
check('other version rejected (no re-labelling)', ReleaseSignature::verify('9.9.10', $latest['sha256'], $latest['signature'], [$public]), false);
check('other hash rejected', ReleaseSignature::verify('9.9.9', str_repeat('a', 64), $latest['signature'], [$public]), false);
$other = ReleaseSignature::generateKeyPair()['public'];
check('unknown key rejected', ReleaseSignature::verify('9.9.9', $latest['sha256'], $latest['signature'], [$other]), false);
check('any of several keys accepted', ReleaseSignature::verify('9.9.9', $latest['sha256'], $latest['signature'], ['garbage', $other, $public]), true);
check('garbage signature rejected', ReleaseSignature::verify('9.9.9', $latest['sha256'], 'bm9wZQ==', [$public]), false);

echo "\nBuild refuses unsafe releases\n";
$out = [];
put("$src/config/cms.php", cms_config('9.9.8', $public));
exec("$php $tool build --root=".escapeshellarg($src).' --key='.escapeshellarg($keyFile).' --out='.escapeshellarg($outDir).' 2>&1', $out, $code);
check('won’t overwrite latest.json with an older version', $code, 1);
put("$src/config/cms.php", cms_config('9.9.9', ''));
exec("$php $tool build --root=".escapeshellarg($src).' --key='.escapeshellarg($keyFile).' --out='.escapeshellarg($tmp.'/v2').' 2>&1', $out, $code);
check('refuses when own public key is not configured', $code, 1);
put("$src/config/cms.php", cms_config('9.9.9', $public));
$out = [];
exec("$php $tool build --root=".escapeshellarg($src).' --key='.escapeshellarg($keyFile).' --out='.escapeshellarg($outDir).' 2>&1', $out, $code);
check('won’t build a published version again (cached checksums would break)', [$code, str_contains(implode("\n", $out), 'was already built')], [1, true]);
$before = json_decode(file_get_contents("$outDir/latest.json"), true)['sha256'];
check('…latest.json is left alone', $before, $latest['sha256']);

echo "\nInstalling into a site\n";
$site = $tmp.'/site';
put("$site/config/cms.php", cms_config('1.0.0', $public));
put("$site/app/OldThing.php", '<?php // old');
put("$site/vendor/autoload.php", '<?php // old vendor');
put("$site/vendor/old/package.php", '<?php');
put("$site/bootstrap/app.php", '<?php // old');
put("$site/bootstrap/cache/config.php", '<?php // stale cache');
put("$site/public/index.php", '<?php // old index');
put("$site/public/robots.txt", 'custom robots');
put("$site/.env", 'APP_KEY=site-secret');
put("$site/content/extensions/mine/mine.php", '<?php // site extension');
put("$site/storage/app/public/photo.jpg", 'jpeg');
put("$site/storage/app/.cms-installed", 'x');

$updater = new CoreUpdater($site);
$work = "$site/storage/app/updates/work";
$root = $updater->extract($zipPath, $work);
check('extract finds package folder', basename($root), 'boholwebcms');
check('validate returns version', $updater->validate($root, '9.9.9'), '9.9.9');
throws('validate rejects unexpected version', fn () => $updater->validate($root, '9.9.10'), 'expected');
check('no problems (writable, disk space)', $updater->problems(filesize($zipPath)), []);

$backup = "$site/storage/app/updates/backup-1.0.0";
$journal = $updater->swap($root, $backup);
check('new code installed', is_file("$site/app/NewThing.php"), true);
check('removed file gone', is_file("$site/app/OldThing.php"), false);
check('vendor replaced wholesale', is_dir("$site/vendor/old"), false);
check('version now 9.9.9', CoreUpdater::readVersion($site), '9.9.9');
check('.env kept', file_get_contents("$site/.env"), 'APP_KEY=site-secret');
check('site extension kept', is_file("$site/content/extensions/mine/mine.php"), true);
check('bundled content/ from package not forced in', is_dir("$site/content/extensions/demo"), false);
check('uploads kept', file_get_contents("$site/storage/app/public/photo.jpg"), 'jpeg');
check('installed marker kept', is_file("$site/storage/app/.cms-installed"), true);
check('custom robots.txt kept', file_get_contents("$site/public/robots.txt"), 'custom robots');
check('stale bootstrap cache cleared', is_file("$site/bootstrap/cache/config.php"), false);
check('old files in backup', is_file("$backup/app/OldThing.php"), true);
check('journal saved', is_file("$backup/.journal.json"), true);

echo "\nRollback\n";
$updater->rollback(json_decode(file_get_contents("$backup/.journal.json"), true), $backup);
check('old code back', is_file("$site/app/OldThing.php"), true);
check('new code removed', is_file("$site/app/NewThing.php"), false);
check('old vendor back', is_file("$site/vendor/old/package.php"), true);
check('version back to 1.0.0', CoreUpdater::readVersion($site), '1.0.0');
check('.env still there', file_get_contents("$site/.env"), 'APP_KEY=site-secret');

echo "\nBad packages\n";
$evil = "$tmp/evil.zip";
$z = new ZipArchive; $z->open($evil, ZipArchive::CREATE); $z->addFromString('../escape.php', '<?php'); $z->close();
throws('path traversal rejected', fn () => $updater->extract($evil, "$tmp/evil"), 'Unsafe path');
$partial = "$tmp/partial.zip";
$z = new ZipArchive; $z->open($partial, ZipArchive::CREATE); $z->addFromString('boholwebcms/config/cms.php', cms_config('9.9.9')); $z->close();
$proot = $updater->extract($partial, "$tmp/partial");
throws('incomplete package rejected', fn () => $updater->validate($proot, '9.9.9'), 'missing');
throws('not a zip rejected', fn () => $updater->extract("$site/.env", "$tmp/nz"), 'not a valid zip');

echo "\nFeed parsing\n";
// UpdateManager::normalizeManifest needs only config(); stub it.
function config($k, $d = null) { return $d ?? 'BoholwebCMS'; }
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\')) {
        $file = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require_once $file;
    }
});
$manager = new App\Cms\Updates\UpdateManager;
$m = $manager->normalizeManifest($latest, 'https://boholwebcms.com/versions/latest.json');
check('relative download resolved against feed', $m['download'], 'https://boholwebcms.com/versions/boholwebcms-9.9.9.zip');
$abs = $manager->normalizeManifest(['download' => 'https://cdn.example.com/x.zip'] + $latest, 'https://boholwebcms.com/versions/latest.json');
check('absolute download kept', $abs['download'], 'https://cdn.example.com/x.zip');
throws('missing signature rejected', fn () => $manager->normalizeManifest(array_diff_key($latest, ['signature' => 1]), 'https://x/latest.json'), 'signature');
throws('bad version rejected', fn () => $manager->normalizeManifest(['version' => '1.0; rm -rf'] + $latest, 'https://x/latest.json'), 'version');
throws('bad checksum rejected', fn () => $manager->normalizeManifest(['sha256' => 'abc'] + $latest, 'https://x/latest.json'), 'checksum');

echo "\nExtension & template updates\n";
if (! function_exists('apply_filters')) { function apply_filters($h, $v, ...$a) { return $v; } }
$pkgDir = "$tmp/content/extensions/hello-shop";
put("$pkgDir/hello-shop.php", "<?php\n/**\n * Extension Name: Hello Shop\n * Version: 2.1.0\n * Requires CMS: 1.5\n * Requires PHP: 8.2\n */\n");
put("$pkgDir/src/Thing.php", '<?php // v2');
put("$pkgDir/node_modules/junk.js", 'x');
put("$pkgDir/CHANGELOG.md", "# Changelog\n\n## 2.1.0\n\n- New thing.\n\n## 2.0.0\n\n- Old.\n");
$pout = "$tmp/pkgout";
exec("$php $tool package ".escapeshellarg($pkgDir).' --key='.escapeshellarg($keyFile).' --out='.escapeshellarg($pout).' 2>&1', $pkgOutput, $code);
check('package command exits 0', $code, 0) || print(implode("\n", $pkgOutput)."\n");
$feed = json_decode((string) @file_get_contents("$pout/packages.json"), true);
$entry = $feed['extensions']['hello-shop'] ?? [];
check('packages.json lists the extension', [$entry['version'] ?? null, $entry['download'] ?? null, $entry['requires'] ?? null], ['2.1.0', 'packages/hello-shop-2.1.0.zip', '1.5']);
check('release notes taken from the package CHANGELOG', $entry['changelog'] ?? null, '- New thing.');
$z = new ZipArchive; $z->open("$pout/packages/hello-shop-2.1.0.zip");
$names = []; for ($i = 0; $i < $z->numFiles; $i++) $names[] = $z->getNameIndex($i); $z->close();
check('zip has the slug folder and no node_modules', [in_array('hello-shop/hello-shop.php', $names, true), (bool) array_filter($names, fn ($n) => str_contains($n, 'node_modules'))], [true, false]);

$core = new class extends App\Cms\Updates\UpdateManager { public array $keys = []; public function publicKeys(): array { return $this->keys; } };
$core->keys = [$public];
$pu = new App\Cms\Updates\PackageUpdater($core);
$pkg = ['type' => 'extension', 'slug' => 'hello-shop', 'name' => 'Hello Shop', 'version' => '2.0.0'];
check('feed entry found by type + slug', $pu->entryFor($feed, $pkg)['version'] ?? null, '2.1.0');
check('single-package feed format', $pu->entryFor(['version' => '3.0.0'], $pkg)['version'] ?? null, '3.0.0');
check('no entry for other packages', $pu->entryFor($feed, ['slug' => 'other'] + $pkg), null);
check('legacy "plugins" list understood', $pu->entryFor(['plugins' => ['hello-shop' => ['version' => '4.0']]], $pkg)['version'] ?? null, '4.0');
$info = $pu->normalize($entry, 'https://boholwebcms.com/versions/packages.json', $pkg, true);
check('relative package download resolved', $info['download'], 'https://boholwebcms.com/versions/packages/hello-shop-2.1.0.zip');
throws('update without checksum rejected', fn () => $pu->normalize(['sha256' => ''] + $entry, 'https://x/p.json', $pkg, false), 'sha256');
throws('official update without signature rejected', fn () => $pu->normalize(['signature' => ''] + $entry, 'https://x/p.json', $pkg, true), 'not signed');
throws('bad package version rejected', fn () => $pu->normalize(['version' => '1;rm'] + $entry, 'https://x/p.json', $pkg, false), 'version');
$puo = new class($core) extends App\Cms\Updates\PackageUpdater { public function officialFeedUrl(): string { return 'https://boholwebcms.com/versions/packages.json'; } };
check('official source = same host as the release feed', [$puo->isOfficial('https://boholwebcms.com/versions/packages.json'), $puo->isOfficial('https://evil.example/boholwebcms.com')], [true, false]);
$zipFile = "$pout/packages/hello-shop-2.1.0.zip";
$pu->verify($info, $pkg, $zipFile); check('signed package verifies', true, true);
throws('signature of another package rejected', fn () => $pu->verify($info, ['slug' => 'other-shop'] + $pkg, $zipFile), 'signature');
throws('signature reused as a template rejected', fn () => $pu->verify($info, ['type' => 'template'] + $pkg, $zipFile), 'signature');
throws('core-style signature rejected', fn () => $pu->verify(['signature' => ReleaseSignature::sign('2.1.0', $info['sha256'], trim(file_get_contents($keyFile)))] + $info, $pkg, $zipFile), 'signature');
throws('modified package rejected', fn () => $pu->verify(['sha256' => str_repeat('a', 64)] + $info, $pkg, $zipFile), 'checksum');
$third = $pu->normalize(['signature' => ''] + $entry, 'https://shop.example/updates.json', $pkg, false);
$pu->verify($third, $pkg, $zipFile); check('third-party package needs only the checksum', true, true);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
