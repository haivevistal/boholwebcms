<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/** php tests/standalone/assets.php — public asset mirroring (nginx static files). */

$base = dirname(__DIR__, 2);
require $base.'/app/Cms/Updates/CoreUpdater.php';
require $base.'/app/Cms/Support/AssetPublisher.php';

use App\Cms\Support\AssetPublisher;

$tmp = sys_get_temp_dir().'/cms-assets-'.bin2hex(random_bytes(4));
$GLOBALS['cfg'] = [
    'cms.publish_assets' => true,
    'cms.content_url_prefix' => 'content',
    'cms.extensions_path' => "$tmp/content/extensions",
    'cms.templates_path' => "$tmp/content/templates",
    'cms.public_asset_extensions' => ['js', 'css', 'png', 'woff2', 'json'],
];
function config($k, $d = null) { return $GLOBALS['cfg'][$k] ?? $d; }
function public_path($p = '') { global $tmp; return "$tmp/public".($p ? '/'.$p : ''); }
function put($f, $c = 'x') { @mkdir(dirname($f), 0755, true); file_put_contents($f, $c); }
register_shutdown_function(fn () => App\Cms\Updates\CoreUpdater::deleteDirectory($tmp));

$pass = 0; $fail = 0;
function check($label, $actual, $expected) { global $pass, $fail; if ($actual === $expected) { $pass++; echo "  ✓ $label\n"; } else { $fail++; echo "  ✗ $label\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n"; } }

put("$tmp/content/templates/aurora/dist/template.css", 'body{background:url(img/bg.png)}');
put("$tmp/content/templates/aurora/dist/template.js", 'js');
put("$tmp/content/templates/aurora/dist/img/bg.png", 'png');
put("$tmp/content/templates/aurora/dist/fonts/a.woff2", 'font');
put("$tmp/content/templates/aurora/dist/evil.php", '<?php');
put("$tmp/content/templates/aurora/functions.php", '<?php');
put("$tmp/content/templates/aurora/template.json", '{}');
put("$tmp/content/extensions/shop/shop.php", '<?php');
put("$tmp/content/extensions/shop/assets/shop.css", 'css');
put("$tmp/content/extensions/shop/assets/package.json", '{}');
put("$tmp/content/extensions/shop/src/Secret.php", '<?php');
mkdir("$tmp/public", 0755, true);

echo "Publishing\n";
AssetPublisher::ensure('templates/aurora/dist/template.css?ver=1');
$pub = "$tmp/public/content";
check('css copied', @file_get_contents("$pub/templates/aurora/dist/template.css"), 'body{background:url(img/bg.png)}');
check('sibling js copied', is_file("$pub/templates/aurora/dist/template.js"), true);
check('nested image copied (relative url works)', is_file("$pub/templates/aurora/dist/img/bg.png"), true);
check('fonts copied', is_file("$pub/templates/aurora/dist/fonts/a.woff2"), true);
check('php never copied', is_file("$pub/templates/aurora/dist/evil.php"), false);
check('files outside the asset folder not copied', is_file("$pub/templates/aurora/functions.php"), false);

AssetPublisher::ensure('extensions/shop/assets/shop.css');
check('extension asset copied', is_file("$pub/extensions/shop/assets/shop.css"), true);
check('package.json never copied', is_file("$pub/extensions/shop/assets/package.json"), false);
check('extension php not copied', is_file("$pub/extensions/shop/shop.php") || is_file("$pub/extensions/shop/src/Secret.php"), false);

echo "\nRefresh & safety\n";
sleep(1);
put("$tmp/content/templates/aurora/dist/template.css", 'body{color:red}');
$r = new ReflectionProperty(AssetPublisher::class, 'done'); $r->setValue(null, []);
AssetPublisher::ensure('templates/aurora/dist/template.css');
check('changed source refreshed', file_get_contents("$pub/templates/aurora/dist/template.css"), 'body{color:red}');
AssetPublisher::ensure('templates/../../etc/passwd.css');
check('path traversal ignored', is_dir("$tmp/public/etc"), false);
AssetPublisher::ensure('templates/aurora/functions.php');
check('php url ignored', is_file("$pub/templates/aurora/functions.php"), false);
AssetPublisher::ensure('templates/aurora/template.json');
check('template.json ignored', is_file("$pub/templates/aurora/template.json"), false);

echo "\nFlush & symlink setups\n";
AssetPublisher::flush();
check('flush removes copies', is_dir("$pub/templates") || is_dir("$pub/extensions"), false);
App\Cms\Updates\CoreUpdater::deleteDirectory($pub);
symlink("$tmp/content", $pub);
AssetPublisher::ensure('templates/aurora/dist/template.css');
AssetPublisher::flush();
check('symlinked public/content left alone', is_link($pub) && is_file("$tmp/content/templates/aurora/dist/template.css"), true);
unlink($pub);
$GLOBALS['cfg']['cms.publish_assets'] = false;
AssetPublisher::ensure('templates/aurora/dist/template.css');
check('can be turned off', is_dir($pub), false);

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
