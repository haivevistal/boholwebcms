<?php
/**
 * Framework-free smoke tests for the CMS core. Runs with plain PHP:
 *   php tests/standalone/run.php
 * Laravel helpers are stubbed just enough to exercise the core classes.
 * (The full PHPUnit suite in tests/Feature needs `composer install`.)
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\')) {
        $file = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    }
});

// ---- minimal framework stubs ------------------------------------------------
$GLOBALS['__c'] = [];
$GLOBALS['__options'] = ['active_extensions' => [], 'active_template' => 'aurora'];
function app($abstract = null) {
    if ($abstract === null) return new class { function bound($a) { return isset($GLOBALS['__c'][$a]) || class_exists($a); } function instance($a, $v) { $GLOBALS['__c'][$a] = $v; } };
    if (! isset($GLOBALS['__c'][$abstract])) {
        $GLOBALS['__c'][$abstract] = match ($abstract) {
            App\Cms\Shortcodes\ShortcodeManager::class => new App\Cms\Shortcodes\ShortcodeManager(fn ($h, $v, ...$a) => Hook::process($h, $v, ...$a)),
            App\Cms\Extensions\ExtensionManager::class => new App\Cms\Extensions\ExtensionManager($GLOBALS['base'].'/content/extensions'),
            App\Cms\Extensions\TemplateManager::class => new App\Cms\Extensions\TemplateManager($GLOBALS['base'].'/content/templates'),
            default => new $abstract,
        };
    }
    return $GLOBALS['__c'][$abstract];
}
$GLOBALS['base'] = $base;
function url($p = '') { return 'http://localhost'.($p === '' || $p === '/' ? '' : '/'.ltrim($p, '/')); }
function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function config($k, $d = null) { return ['cms.content_url_prefix' => 'content', 'cms.extensions_path' => $GLOBALS['base'].'/content/extensions', 'cms.default_template' => 'aurora', 'cms.disallow_file_edit' => false, 'cms.disallow_file_mods' => false, 'cms.editable_extensions' => ['php', 'json', 'js', 'jsx', 'css', 'md']][$k] ?? $d; }
function collect($items = []) { return new class($items) { function __construct(public $i) {} function contains($k, $v) { foreach ($this->i as $x) if (($x[$k] ?? null) === $v) return true; return false; } }; }
function csrf_field() { return '<input type="hidden" name="_token" value="x">'; }
function auth() { return new class { function user() { return null; } function id() { return null; } function check() { return false; } }; }

require $base.'/app/Cms/helpers.php';

// Settings live in memory; every permission except "nope" is granted.
$GLOBALS['__c'][App\Cms\Support\Options::class] = new class extends App\Cms\Support\Options {
    public function get(string $name, mixed $default = null): mixed { return array_key_exists($name, $GLOBALS['__options']) ? $GLOBALS['__options'][$name] : $default; }
    public function update(string $name, mixed $value, ?bool $autoload = null): bool { $GLOBALS['__options'][$name] = $value; return true; }
    public function add(string $name, mixed $value, bool $autoload = true): bool { if (array_key_exists($name, $GLOBALS['__options'])) return false; $GLOBALS['__options'][$name] = $value; return true; }
    public function delete(string $name): bool { unset($GLOBALS['__options'][$name]); return true; }
};
$GLOBALS['__c'][App\Cms\Support\Permissions::class] = new class extends App\Cms\Support\Permissions {
    public function userCan(?App\Models\User $user, string $permission, mixed ...$args): bool { return $permission !== 'nope'; }
};

use App\Cms\Content\NavMenus;
use App\Sdk\Asset;
use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Shortcode;
use App\Sdk\Template;
use App\Sdk\ContentBlock;

// ---- tiny assertion helper ---------------------------------------------------
$pass = 0; $fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "Hooks\n";
check('short class names work without a use statement', [class_exists('Hook'), \Hook::class === 'Hook', (new ReflectionClass('Setting'))->getName()], [true, true, 'App\\Sdk\\Setting']);
Hook::modify('title', fn ($t) => "<$t>", 20);
Hook::modify('title', 'strtoupper', 10);
Hook::modify('title', fn ($t, $suffix) => $t.$suffix, 5);
check('priorities + argument counting + internal functions', Hook::process('title', 'hi', '!'), '<HI!>');
$log = [];
Hook::on('saved', function ($id, $update) use (&$log) { $log[] = [$id, $update]; });
Hook::trigger('saved', 7, true);
check('event receives args', $log, [[7, true]]);
check('triggered count', Hook::triggered('saved'), 1);
$cb = fn ($v) => $v * 2;
Hook::modify('num', $cb);
check('has() returns priority', Hook::has('num', $cb), 10);
Hook::off('num', $cb);
check('off()', Hook::process('num', 3), 3);
Hook::modify('nested', function ($v) { return Hook::process('inner', $v).Hook::current(); });
Hook::modify('inner', fn ($v) => $v.'+');
check('nested modifiers / current()', Hook::process('nested', 'x'), 'x+nested');

echo "Shortcodes\n";
Shortcode::add('hello', fn ($a, $c) => 'Hello '.($a['name'] ?? 'world').($c ? " [$c]" : ''));
Shortcode::add('wrap', fn ($a, $c) => '<div>'.Shortcode::render($c).'</div>');
check('self-closing + attrs', Shortcode::render('[hello name="Haive"]'), 'Hello Haive');
check('enclosing + nesting', Shortcode::render('[wrap][hello name=Bob]x[/hello][/wrap]'), '<div>Hello Bob [x]</div>');
check('escaped shortcode', Shortcode::render('[[hello]]'), '[hello]');
check('unknown shortcode untouched', Shortcode::render('[nope] [hello]'), '[nope] Hello world');
check('<p> unwrapping', Shortcode::render('<p>[wrap]a[/wrap]</p>'), '<div>a</div>');
check('entity-encoded quotes from editors', Shortcode::render('<p>[hello name=&quot;Ann&quot;]</p>'), 'Hello Ann');
check('Shortcode::attributes', Shortcode::attributes(['a' => 1, 'b' => 2], ['b' => 3, 'c' => 4]), ['a' => 1, 'b' => 3]);
check('Shortcode::strip', Shortcode::strip('a [hello] b'), 'a  b');
check('Shortcode::usedIn', Shortcode::usedIn('x [wrap]y[/wrap]', 'wrap'), true);

echo "File headers\n";
$h = App\Cms\Support\FileHeader::parse("<?php\n/**\n * Extension Name: Demo Thing\n * Version: 2.1\n * Description: Does stuff */", App\Cms\Support\FileHeader::EXTENSION_HEADERS);
check('extension name', $h['name'], 'Demo Thing');
check('version', $h['version'], '2.1');
check('description strips */', $h['description'], 'Does stuff');

echo "Extension discovery\n";
$extensions = app(App\Cms\Extensions\ExtensionManager::class)->all();
check('simple-shop discovered', isset($extensions['simple-shop/simple-shop.php']), true);
check('extension metadata', $extensions['simple-shop/simple-shop.php']['name'] ?? null, 'Simple Shop');
check('migrations detected', $extensions['simple-shop/simple-shop.php']['has_migrations'] ?? null, true);
check('keyForFile', app(App\Cms\Extensions\ExtensionManager::class)->keyForFile($base.'/content/extensions/simple-shop/src/Shop.php'), 'simple-shop/simple-shop.php');

echo "Templates\n";
$tm = app(App\Cms\Extensions\TemplateManager::class);
check('three templates', array_keys($tm->all()), ['aurora', 'aurora-child', 'minimal']);
$GLOBALS['__options']['active_template'] = 'aurora-child';
check('child template stack (parent first)', array_column($tm->stack(), 'slug'), ['aurora', 'aurora-child']);
$values = $tm->settings();
check('settings merge parent + child defaults', [$values['accent_color'], $values['promo_text'] !== null], ['#4f46e5', true]);
check('page layouts inherited', array_keys($tm->pageLayouts()), ['full-width', 'landing', 'narrow']);
$GLOBALS['__options']['template_settings_aurora-child'] = ['accent_color' => '#ff0000'];
check('saved setting overrides default', $tm->settings()['accent_color'], '#ff0000');
check('layout: child inherits the parent defaults', $tm->layoutDefaults(), ['width' => 1280, 'header' => 'contained', 'footer' => 'contained', 'content' => 'contained', 'content_width' => 820]);
$GLOBALS['__options']['template_settings_aurora-child'] = ['layout_header' => 'full', 'layout_content' => 'custom', 'layout_content_width' => '900', 'layout_footer' => 'bogus', 'layout_width' => 99999];
check('layout: saved values are cleaned', $tm->layout(), ['width' => 3840, 'header' => 'full', 'footer' => 'contained', 'content' => 'custom', 'content_width' => 900]);
check('layout: CSS variables', App\Cms\Extensions\TemplateManager::layoutCss(['width' => 1200, 'header' => 'full', 'footer' => 'contained', 'content' => 'custom', 'content_width' => 900]), ':root{--cms-site-width:1200px;--cms-header-width:100%;--cms-footer-width:1200px;--cms-content-width:900px}');
check('layout: full content', str_contains(App\Cms\Extensions\TemplateManager::layoutCss(['width' => 1200, 'header' => 'contained', 'footer' => 'contained', 'content' => 'full', 'content_width' => 900]), '--cms-content-width:100%'), true);
check('layout: minimal has its own default width', $tm->layoutDefaults('minimal')['width'], 760);
check('layout: a template without "layout" has none', $tm->layoutDefaults('__none__'), null);
$GLOBALS['__options']['active_template'] = 'aurora';

echo "Admin menu\n";
$menu = app(App\Cms\Admin\AdminMenu::class);
Hook::on('core:admin_menu', function ($m) {
    $m->addMenu('tools', ['title' => 'Tools', 'permission' => 'site.read', 'icon' => 'wrench', 'order' => 75]);
    $m->addSubmenu('tools', 'available-tools', ['title' => 'Available Tools', 'permission' => 'site.read', 'order' => 10, 'url' => url('/admin/tools')]);
    $m->addMenu('settings', ['title' => 'Settings', 'permission' => 'site.read', 'icon' => 'settings', 'order' => 80]);
    $m->addSubmenu('settings', 'settings-general', ['title' => 'General', 'permission' => 'site.read', 'order' => 10, 'url' => url('/admin/settings/general')]);
});
Hook::on('admin:menu', function () {
    Panel::submenu('tools', 'cache-tool', ['title' => 'Cache', 'menu_title' => 'Cache Tool', 'permission' => 'site.read', 'render' => fn () => '<p>hi</p>']);
    Panel::submenu('settings', 'my-extension', ['title' => 'My Settings', 'menu_title' => 'My Extension', 'permission' => 'site.read', 'render' => fn () => 'x', 'order' => 5]);
    Panel::menu('shop', ['title' => 'Shop', 'permission' => 'site.read', 'render' => fn () => 'overview', 'icon' => 'store', 'order' => 26]);
    Panel::submenu('shop', 'orders', ['title' => 'Orders', 'permission' => 'site.read', 'render' => fn () => 'orders']);
    Panel::menu('secret', ['title' => 'Secret', 'permission' => 'nope', 'render' => fn () => '']);
    Panel::removeSubmenu('tools', 'available-tools');
});
$tree = $menu->toArray();
$bySlug = array_column($tree, null, 'slug');
check('menus sorted by order', array_column($tree, 'slug'), ['shop', 'tools', 'settings']);
check('…extension menus without a group are under Apps', array_values(array_unique(array_column($tree, 'group_title'))), ['Apps']);
$menu2 = new App\Cms\Admin\AdminMenu();
(function () {
    $this->built = true;
    $this->addMenu('dashboard', ['group' => 'general', 'title' => 'Dashboard', 'permission' => 'site.read', 'url' => '/admin', 'order' => 2]);
    $this->addMenu('settings', ['group' => 'administration', 'title' => 'Configuration', 'permission' => 'site.read', 'url' => '/admin/settings', 'order' => 80]);
    $this->addMenu('shop', ['title' => 'Shop', 'permission' => 'site.read', 'url' => '/admin/shop', 'order' => 1]);
    $this->addGroup('marketing', ['title' => 'Marketing', 'order' => 60]);
    $this->addMenu('mail', ['group' => 'marketing', 'title' => 'Newsletters', 'permission' => 'site.read', 'url' => '/admin/mail', 'order' => 5]);
    $this->addMenu('lost', ['group' => 'nowhere', 'title' => 'Lost', 'permission' => 'site.read', 'url' => '/admin/lost', 'order' => 3]);
})->call($menu2);
$t2 = $menu2->toArray();
check('menus are grouped: General, Apps, Marketing, Administration (by group, then order)', array_map(fn ($i) => $i['group_title'].': '.$i['slug'], $t2),
    ['General: dashboard', 'Apps: shop', 'Apps: lost', 'Marketing: mail', 'Administration: settings']);
check('permission hides menu', isset($bySlug['secret']), false);
check('extension page added under Tools; core item removed', array_column($bySlug['tools']['children'], 'slug'), ['cache-tool']);
check('extension page under Settings respects order', array_column($bySlug['settings']['children'], 'slug'), ['my-extension', 'settings-general']);
check('top-level page becomes first child', array_column($bySlug['shop']['children'], 'slug'), ['shop', 'orders']);
check('rendered pages served at /admin/page/{slug}', $bySlug['tools']['children'][0]['url'], 'http://localhost/admin/page/cache-tool');
check('page registry', $menu->page('orders')['parent'], 'shop');
check('permission stripped from client payload', array_key_exists('permission', $tree[0]), false);

echo "Settings registry\n";
Panel::settingsPage('shop', ['title' => 'Shop', 'sections' => [['id' => 'main', 'fields' => [['name' => 'shop_currency', 'type' => 'select', 'default' => 'USD', 'choices' => fn () => ['USD' => 'Dollar']]]]]]);
Panel::settingsField('shop', 'main', ['name' => 'shop_extra', 'label' => 'Extra']);
Panel::settingsField('general', 'site', ['name' => 'company_phone']);
$resolved = app(App\Cms\Admin\SettingsRegistry::class)->resolve('shop');
check('lazy choices resolved', $resolved['sections'][0]['fields'][0]['choices'], ['USD' => 'Dollar']);
check('values default', $resolved['values'], ['shop_currency' => 'USD', 'shop_extra' => null]);
check('field added to core page', array_keys(app(App\Cms\Admin\SettingsRegistry::class)->fields('general')), ['company_phone']);

echo "Assets\n";
Asset::style('a', '/a.css');
Asset::script('b', '/b.js', ['deps' => ['c']]);
Asset::script('c', '/c.js', ['version' => '1.2']);
Asset::data('b', 'BConf', ['x' => 1]);
$footer = app(App\Cms\Support\Assets::class)->renderFooter();
check('deps ordered first', strpos($footer, 'c.js') < strpos($footer, 'b.js'), true);
check('versioned src', str_contains($footer, '/c.js?ver=1.2'), true);
check('localized data before script', strpos($footer, 'BConf') < strpos($footer, 'b.js'), true);
check('content url', Extension::url($base.'/content/extensions/simple-shop/simple-shop.php', 'assets/shop.js'), 'http://localhost/content/extensions/simple-shop/assets/shop.js');

echo "HTML sanitizer\n";
$clean = Safe::richText('<p onclick="x()">Hi <script>alert(1)</script><a href="javascript:bad()">l</a> <b>b</b><custom>t</custom><img src="/a.png" onerror="x"></p>');
check('scripts/handlers/js urls removed, unknown unwrapped', $clean, '<p>Hi <a>l</a> <b>b</b>t<img src="/a.png"></p>');

echo "File editor\n";
$fe = app(App\Cms\Extensions\FileEditor::class);
try { $fe->lint('<?php echo "ok";'); check('valid php passes lint', true, true); } catch (Throwable $e) { check('valid php passes lint', false, true); }
try { $fe->lint('<?php echo ;'); check('invalid php rejected', false, true); } catch (RuntimeException $e) { check('invalid php rejected', str_contains($e->getMessage(), 'syntax error'), true); }
try { $fe->read($base.'/content/templates/aurora', '../../../.env.example'); check('path traversal blocked', false, true); } catch (RuntimeException $e) { check('path traversal blocked', $e->getMessage(), 'Invalid file path.'); }
if (class_exists(Symfony\Component\Finder\Finder::class)) check('template file list includes functions.php', in_array('functions.php', array_column($fe->files($base.'/content/templates/aurora'), 'path'), true), true);

echo "\nRegressions\n";
// the_content passes ($content, $entry): do_shortcode must not receive the Entry as $ignoreHtml (500 on single pages).
Shortcode::add('hi', fn () => 'Hello');
Hook::modify('content_like', [Shortcode::class, 'render'], 11);
check('Shortcode::render as a modifier', Hook::process('content_like', '[hi]', new stdClass), 'Hello');
Hook::modify('widget_like', [Shortcode::class, 'render']);
$ok = true; try { $r = Hook::process('widget_like', '[hi]', new stdClass); } catch (TypeError $e) { $ok = false; $r = null; }
check('Shortcode::render tolerates an extra argument', [$ok, $r], [true, 'Hello']);
// Region HTML: actions echo, the filter runs under its own name and nothing leaks out of the buffer.
Hook::on('template:region:test', function () { echo '<p>widget</p>'; });
ob_start();
$html = Hook::capture('template:region:test');
$html = (string) Hook::process('template:region_html:test', $html);
$leak = ob_get_clean();
check('region captured once, nothing printed', [$html, $leak], ['<p>widget</p>', '']);

echo "\nNav menus\n";
$flat = [
    ['id' => 'a', 'type' => 'entry_type', 'object' => 'page', 'object_id' => 1, 'depth' => 0],
    ['id' => 'b', 'type' => 'entry_type', 'object' => 'page', 'object_id' => 2, 'depth' => 1],
    ['id' => 'c', 'type' => 'custom', 'title' => 'Docs', 'url' => 'https://docs.example.com', 'depth' => 5], // jump clamped to 2
    ['id' => 'd', 'type' => 'taxonomy', 'object' => 'category', 'object_id' => 9, 'depth' => 0],
    ['id' => 'x', 'type' => 'custom', 'title' => 'Evil', 'url' => 'javascript:alert(1)', 'depth' => 0],     // dropped
    ['id' => 'y', 'type' => 'custom', 'title' => '', 'url' => '/x', 'depth' => 0],                          // no label: dropped
    ['id' => 'z', 'type' => 'entry_type', 'object' => 'page', 'object_id' => 0, 'depth' => 0],               // no target: dropped
];
$tree = NavMenus::fromFlat($flat);
check('flat → tree shape', [count($tree), $tree[0]['children'][0]['id'], $tree[0]['children'][0]['children'][0]['id'], $tree[1]['id']], [2, 'b', 'c', 'd']);
check('tree → flat round trip', array_map(fn ($i) => [$i['id'], $i['depth']], NavMenus::toFlat($tree)), [['a', 0], ['b', 1], ['c', 2], ['d', 0]]);
check('safe urls kept', array_map([NavMenus::class, 'safeUrl'], ['https://x.com', '/about', '#top', 'mailto:a@b.co', 'tel:+639', 'contact']), ['https://x.com', '/about', '#top', 'mailto:a@b.co', 'tel:+639', 'contact']);
check('dangerous urls rejected', array_map([NavMenus::class, 'safeUrl'], ['javascript:alert(1)', ' JavaScript:x', "java\tscript:x", 'data:text/html,x', 'vbscript:x']), [null, null, null, null, null]);
$item = NavMenus::sanitizeItem(['type' => 'custom', 'title' => '<b>Hi</b> &amp; you', 'url' => '/x', 'classes' => 'a b"onclick=x <c>', 'target' => '_top']);
check('labels stripped, classes cleaned, target limited', [$item['title'], $item['classes'], $item['target']], ['Hi & you', 'a bonclickx c', '']);

$GLOBALS['__options']['nav_menus'] = [];
$GLOBALS['__options']['nav_menu_locations'] = [];
$nm = new NavMenus;
$nm->registerLocation('primary', 'Primary');
$nm->registerLocation('footer', 'Footer');
$nm->setResolver(fn () => [
    'entry_type:page:1' => ['title' => 'About', 'url' => 'http://localhost/about'],
    'taxonomy:category:9' => ['title' => 'News', 'url' => 'http://localhost/category/news'],
    // page 2 is missing (deleted / draft)
]);
$m = $nm->create('Main');
$nm->update($m['id'], 'Main menu', $flat, flat: true);
check('no menu assigned → null (template default)', $nm->itemsFor('primary'), null);
$nm->assignMenuTo($m['id'], ['primary', 'nowhere']);
check('assign only to known locations', $nm->assignments(), ['primary' => $m['id']]);
$out = $nm->itemsFor('primary');
check('titles/urls resolved, missing item hidden, its child promoted', array_map(fn ($i) => [$i['title'], $i['url'], array_column($i['children'], 'title')], $out), [
    ['About', 'http://localhost/about', ['Docs']],
    ['News', 'http://localhost/category/news', []],
]);
$nm->update($m['id'], 'Main menu', [['type' => 'entry_type', 'object' => 'page', 'object_id' => 1, 'title' => 'Who we are', 'depth' => 0]], flat: true);
check('custom label overrides the page title', $nm->itemsFor('primary')[0]['title'], 'Who we are');
check('hasMenu()', [$nm->hasMenu('primary'), $nm->hasMenu('footer')], [true, false]);
$m2 = $nm->create('Footer links');
check('menus listed by name', array_column($nm->all(), 'name'), ['Footer links', 'Main menu']);
$nm->delete($m['id']);
check('deleting a menu frees its locations', [$nm->get($m['id']), $nm->assignments()], [null, []]);

echo "\nUpgrades\n";
$tmp = sys_get_temp_dir().'/cms-legacy-'.bin2hex(random_bytes(4));
// The 1.3 upgrade moves content folders.
@mkdir("$tmp/site/content/plugins/shop", 0777, true);
@mkdir("$tmp/site/content/themes/aurora", 0777, true);
@mkdir("$tmp/site/content/templates/custom", 0777, true);   // new folder already has something
@mkdir("$tmp/site/content/themes/custom", 0777, true);      // …with the same name
file_put_contents("$tmp/site/content/plugins/shop/shop.php", 'x');
file_put_contents("$tmp/site/content/themes/aurora/theme.json", '{}');
$up = new App\Cms\Install\RenameUpgrade("$tmp/site");
$up->moveFolder('content/plugins', 'content/extensions');
$up->moveFolder('content/themes', 'content/templates');
check('plugins folder renamed', [is_file("$tmp/site/content/extensions/shop/shop.php"), is_dir("$tmp/site/content/plugins")], [true, false]);
check('themes merged into existing templates folder', [is_file("$tmp/site/content/templates/aurora/theme.json"), is_dir("$tmp/site/content/templates/custom")], [true, true]);
check('same-name package kept in place, not overwritten', is_dir("$tmp/site/content/themes/custom"), true);
check('upgrade log', count($up->log), 3);
$up->moveFolder('content/plugins', 'content/extensions'); // second run is a no-op
check('upgrade is idempotent', count($up->log), 3);
App\Cms\Updates\CoreUpdater::deleteDirectory($tmp);

if (! class_exists(Illuminate\Support\Str::class)) {
    // Just enough of Laravel's Str for the registries (no vendor/ here).
    eval('namespace Illuminate\\Support; class Str {
        static function plural($s) { return str_ends_with($s, "y") ? substr($s, 0, -1)."ies" : (str_ends_with($s, "s") ? $s : $s."s"); }
        static function singular($s) { return str_ends_with($s, "ies") ? substr($s, 0, -3)."y" : rtrim($s, "s"); }
        static function headline($s) { return ucwords(str_replace(["_", "-"], " ", $s)); }
        static function slug($s) { return strtolower(trim(preg_replace("/[^A-Za-z0-9]+/", "-", $s), "-")); }
        static function lower($s) { return strtolower($s); }
        static function snake($s) { return strtolower(preg_replace("/(?<!^)[A-Z]/", "_$0", $s)); }
    }');
}

echo "\nEntry types\n";
$types = new App\Cms\Content\EntryTypeRegistry;
$GLOBALS['__c'][App\Cms\Content\EntryTypeRegistry::class] = $types;
$product = $types->register('product', ['label' => 'Products', 'archive' => true, 'url' => ['slug' => 'shop'], 'features' => ['title'], 'permission_type' => 'product']);
check('defaults and options', [$product['admin_ui'], $product['in_api'], $product['api_path'], $product['url']['slug'], $product['searchable']], [true, true, 'products', 'shop', true]);
check('permissions named "{plural}.{action}"', [$product['permissions']['edit'], $product['permissions']['edit_others']], ['products.edit', 'products.edit_others']);
check('labels', [$product['labels']['singular'], $product['labels']['add_title'], $product['labels']['empty']], ['Product', 'Add New Product', 'No products found.']);
check('has()', [$types->has('product', 'title'), $types->has('product', 'editor')], [true, false]);
check('byUrlSlug', $types->byUrlSlug('shop')['name'] ?? null, 'product');
$tax = new App\Cms\Content\TaxonomyRegistry;
$tax->register('product_cat', 'product', ['label' => 'Product Categories']);
check('taxonomy attached to its entry types', array_keys($tax->forType('product')), ['product_cat']);
check('taxonomy api path', $tax->get('product_cat')['api_path'], 'product-cats');

echo "\nData upgrades\n";
use App\Cms\Install\NamesUpgrade;
check('1.x and older permissions → 2.0 names', array_map([NamesUpgrade::class, 'permission'], ['manage_options', 'read', 'edit_theme_options', 'activate_plugins', 'edit_posts', 'edit_products', 'edit_others_products', 'manage_shop', 'import', '*', 'settings.manage']),
    ['settings.manage', 'site.read', 'templates.customize', 'extensions.activate', 'entries.edit', 'products.edit', 'products.edit_others', 'shop.manage', 'tools.import', '*', 'settings.manage']);
check('URL structure tags', [NamesUpgrade::urlStructure('/%year%/%monthnum%/%postname%/'), NamesUpgrade::urlStructure('/archives/%entry_id%')], ['/{year}/{month}/{slug}/', '/archives/{id}']);
check('setting names', [NamesUpgrade::SETTINGS['blogname'], NamesUpgrade::SETTINGS['show_on_front'], NamesUpgrade::SETTINGS['permalink_structure']], ['site_title', 'home_shows', 'url_structure']);
check('pending task names', [NamesUpgrade::HOOKS['publish_future_entry'], NamesUpgrade::HOOKS['save_entry']], ['entry:publish_scheduled', 'entry:saved']);
$up = App\Cms\Content\NavMenus::upgradeItems([['type' => 'post_type', 'object' => 'post', 'object_id' => 3, 'children' => [['type' => 'taxonomy', 'object' => 'post_tag', 'object_id' => 9]]], ['type' => 'post_type', 'object' => 'page', 'object_id' => 4]]);
check('menu items saved before 1.4 are upgraded', [$up[0]['type'], $up[0]['object'], $up[0]['children'][0]['object'], $up[1]['object']], ['entry_type', 'entry', 'entry_tag', 'page']);

echo "\nCode consistency\n";
// Every app(Some::class)->method() call must point at a method that exists (catches rename slips).
$methods = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/app')) as $file) {
    if ($file->getExtension() !== 'php') continue;
    $src = file_get_contents($file->getPathname());
    if (preg_match('/\nclass\s+(\w+)/', $src, $c)) {
        preg_match_all('/function\s+(\w+)\s*\(/', $src, $m);
        $methods[$c[1]] = $m[1];
    }
}
$missing = [];
$scan = array_merge(glob($base.'/routes/*.php'), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/app'))), iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base.'/content/extensions'))));
foreach ($scan as $file) {
    $path = is_string($file) ? $file : $file->getPathname();
    if (! str_ends_with($path, '.php')) continue;
    preg_match_all('/app\((?:\\\\?[\w\\\\]*\\\\)?(\w+)::class\)->(\w+)\(/', file_get_contents($path), $calls, PREG_SET_ORDER);
    foreach ($calls as [, $class, $method]) {
        if (isset($methods[$class]) && ! in_array($method, $methods[$class], true)) $missing[] = basename($path).": {$class}->{$method}()";
    }
}
check('app(X::class)->method() calls all exist', $missing, []);
$selfCalls = [];
foreach (['/app/Cms/Support/Permalinks.php', '/app/Models/Entry.php', '/app/Cms/Frontend/RequestResolver.php', '/app/Cms/Frontend/TemplateData.php'] as $rel) {
    $src = file_get_contents($base.$rel);
    preg_match_all('/function\s+(\w+)\s*\(/', $src, $def);
    preg_match_all('/\$this->(\w+)\(/', $src, $used);
    foreach (array_unique($used[1]) as $m) {
        if (! in_array($m, $def[1], true) && ! in_array($m, ['belongsTo', 'hasMany', 'belongsToMany', 'fill', 'save', 'getFillable', 'getMeta', 'setMeta', 'loadMissing', 'newQuery', 'unsetRelation', 'setRelation', 'load', 'fromDateTime'], true)) $selfCalls[] = basename($rel)."::{$m}()";
    }
}
check('$this->method() calls in core content classes all exist', $selfCalls, []);

echo "\nWidgets\n";
if (! function_exists('report')) { function report($e) {} }
$w = new App\Cms\ContentBlocks\ContentBlockManager;
$GLOBALS['__c'][App\Cms\ContentBlocks\ContentBlockManager::class] = $w;
$w->setTemplateRegions(fn () => ['sidebar' => 'Sidebar', 'footer' => 'Footer']);
ContentBlock::area('shop_top', 'Shop top');
ContentBlock::register('hello', [
    'name' => 'Hello',
    'fields' => [
        ['name' => 'title', 'label' => 'Title', 'type' => 'text', 'default' => 'Hi'],
        ['name' => 'count', 'label' => 'Count', 'type' => 'number', 'default' => 3, 'attributes' => ['min' => 1, 'max' => 10]],
        ['name' => 'style', 'label' => 'Style', 'type' => 'select', 'default' => 'a', 'choices' => ['a' => 'A', 'b' => 'B']],
        ['name' => 'big', 'label' => 'Big', 'type' => 'checkbox', 'default' => false],
        ['name' => 'link', 'label' => 'Link', 'type' => 'url', 'default' => ''],
    ],
    'render' => fn ($s) => '<p>'.str_repeat('*', $s['count']).($s['big'] ? '!' : '').'</p>',
]);
ContentBlock::register('boom', ['render' => fn () => throw new RuntimeException('kaput')]);
ContentBlock::register('empty', ['render' => fn () => '']);
check('areas = template regions + registered areas', array_keys($w->areas()), ['sidebar', 'footer', 'shop_top']);
check('sanitize: clamp, choices, booleans, strip tags, unsafe url', $w->sanitize('hello', ['title' => '<b>Yo</b>', 'count' => 99, 'style' => 'zzz', 'big' => '1', 'link' => 'javascript:alert(1)']),
    ['title' => 'Yo', 'count' => 10, 'style' => 'a', 'big' => true, 'link' => '', '_visibility' => 'everywhere']);
check('sanitize: bad visibility falls back', $w->sanitize('hello', ['_visibility' => 'mars'])['_visibility'], 'everywhere');
$w->save(['sidebar' => [['id' => 'h1', 'type' => 'hello', 'settings' => ['count' => 2]], ['type' => 'unknown'], ['id' => 'e1', 'type' => 'empty']], 'nowhere' => [['type' => 'hello']]], [['id' => 'h2', 'type' => 'hello']]);
$state = Setting::get('widgets');
check('save drops unknown types and areas', [array_keys($state['areas']), count($state['areas']['sidebar']), $state['inactive'][0]['id']], [['sidebar'], 2, 'h2']);
check('ContentBlock::filled', [ContentBlock::filled('sidebar'), ContentBlock::filled('footer')], [true, false]);
check('render wraps with section + title, skips empty widgets', ContentBlock::render('sidebar'), '<section class="cms-block cms-block-hello" id="cms-block-h1"><h2 class="cms-block-title">Hi</h2><p>**</p></section>');
$GLOBALS['__options']['widgets']['areas']['old_template_area'] = [['id' => 'x', 'type' => 'hello', 'settings' => []]];
$w->save(['sidebar' => []]);
check('save keeps areas of other templates', array_keys(Setting::get('widgets')['areas']), ['old_template_area', 'sidebar']);
$w->add('footer', 'hello', ['_visibility' => 'front', 'title' => '']);
check('visibility: front page only', [ContentBlock::render('footer', ['kind' => 'single']), ContentBlock::render('footer', ['kind' => 'home', 'is_front_page' => true])], ['', '<div class="cms-block cms-block-hello" id="cms-block-'.Setting::get('widgets')['areas']['footer'][0]['id'].'"><p>***</p></div>']);
check('visibility rules', array_map(fn ($r) => App\Cms\ContentBlocks\ContentBlockManager::visible($r, ['kind' => 'page']), ['everywhere', 'front', 'not_front', 'entries', 'pages', 'lists']), [true, false, true, false, true, false]);
check('lists rule matches the blog on the front page', App\Cms\ContentBlocks\ContentBlockManager::visible('lists', ['kind' => 'home', 'is_front_page' => true]), true);
Hook::modify('content_block:display', fn ($show, $widget) => $widget['type'] !== 'hello' && $show, 10);
check('content_block:display modifier hides widgets', ContentBlock::render('footer', ['is_front_page' => true]), '');
$w->add('shop_top', 'boom');
check('a failing widget shows an error to admins instead of breaking the page', str_contains(ContentBlock::render('shop_top'), 'cms-block-error') && str_contains(ContentBlock::render('shop_top'), 'kaput'), true);
check('ContentBlock::register needs a render callback', (function () { try { ContentBlock::register('x', []); return 'no'; } catch (InvalidArgumentException) { return 'thrown'; } })(), 'thrown');
App\Cms\ContentBlocks\CoreContentBlocks::register($w);
check('12 core widget types', count(array_intersect(['text', 'custom_html', 'image', 'search', 'recent_entries', 'categories', 'tags', 'pages', 'archives', 'recent_comments', 'nav_menu', 'shortcode'], array_keys($w->types()))), 12);
check('search widget renders a GET form', str_contains(($w->type('search')['render'])(['placeholder' => 'Find'], [], []), 'name="s" placeholder="Find"'), true);
check('text widget: paragraphs + shortcodes', ($w->type('text')['render'])(['text' => "One\n\n[hello name=\"Ann\"]"], [], []), '<div class="cms-block-text"><p>One</p><p>Hello Ann</p></div>');
check('default state seeds the sidebar', array_column(App\Cms\ContentBlocks\ContentBlockManager::defaultState()['areas']['sidebar'], 'type'), ['search', 'recent_entries', 'categories']);


echo "\nRenamed in 2.10\n";
require_once $base.'/app/Cms/Extensions/RenamedApis.php';
check('listening on an old hook name says the new one', (function () { try { Hook::on('widgets:register', fn () => null); return 'no'; } catch (RuntimeException $e) { return $e->getMessage(); } })(), 'The hook "widgets:register" was renamed to "content_blocks:register" in BoholwebCMS 2.10. Update the extension or template to use the new name.');
check('old meta box hook is refused too', (function () { try { Hook::modify('admin:meta_boxes', fn ($b) => $b); return 'no'; } catch (RuntimeException) { return 'thrown'; } })(), 'thrown');
check('the new hook names work', (function () { Hook::on('content_blocks:saved', fn () => null); return Hook::has('content_blocks:saved'); })(), true);
check('missing Widget class is explained', App\Cms\Extensions\RenamedApis::explain('Class "Widget" not found'), 'Class "Widget" not found — Widget:: was renamed to ContentBlock:: in BoholwebCMS 2.10 (ContentBlock::register(), ::area(), ::render() …).');
check('Panel::metaBox is explained', str_contains(App\Cms\Extensions\RenamedApis::explain('Call to undefined method App\\Sdk\\Panel::metaBox()'), 'Panel::editorPanel()'), true);
check('Panel::dashboardWidget is explained', str_contains(App\Cms\Extensions\RenamedApis::explain('Call to undefined method App\\Sdk\\Panel::dashboardWidget()'), 'Panel::dashboardCard()'), true);
check('other errors are left alone', App\Cms\Extensions\RenamedApis::explain('Division by zero'), 'Division by zero');
check('the SDK has no Widget class', class_exists('App\\Sdk\\Widget'), false);

echo "\nRoles screen: permission groups from extensions\n";
check('every shape an extension may use becomes a list', App\Cms\Support\Permissions::normalizeGroups([
    'Shop' => ['shop.manage', 'shop.orders'],
    'TimeSpark' => ['timespark.manage' => 'Manage bookings and events'],
    'Labels first' => ['Manage courses' => 'coursehub.manage'],
    'Single' => 'single.cap',
    'Nested' => [['a.one', 'a.two'], 'b.three'],
    'Junk' => [null, 42, ['x' => new stdClass], 'not a permission'],
    0 => ['loose.cap'],
]), [
    'Shop' => ['shop.manage', 'shop.orders'],
    'TimeSpark' => ['timespark.manage'],
    'Labels first' => ['coursehub.manage'],
    'Single' => ['single.cap'],
    'Nested' => ['a.one', 'a.two', 'b.three'],
    'Other' => ['loose.cap'],
]);

echo "\nFields on categories and tags\n";
Hook::modify('admin:term_fields:category', fn ($f) => [...$f, ['name' => 'color', 'label' => 'Colour', 'type' => 'color', 'sanitize' => fn ($v) => $v], ['name' => 'name', 'label' => 'clash']]);
Hook::modify('admin:term_fields', fn ($f, $tax) => $tax === 'category' ? [...$f, ['name' => 'banner', 'type' => 'media'], ['name' => 'tier', 'type' => 'select', 'choices' => fn () => ['gold' => 'Gold', 'silver' => 'Silver']], 'junk'] : $f);
$defs = App\Cms\Content\TermFields::definitions('category');
check('fields from both hooks, core columns and junk left out, callable choices resolved', [array_column($defs, 'name'), $defs[2]['choices']], [['color', 'banner', 'tier'], ['gold' => 'Gold', 'silver' => 'Silver']]);
check('…other taxonomies get none', App\Cms\Content\TermFields::definitions('post_tag'), []);
$client = App\Cms\Content\TermFields::forClient($defs);
check('closures never go to the browser', [array_key_exists('sanitize', $client[0]), json_encode($client) !== false], [false, true]);
$c = fn ($type, $v, $extra = []) => App\Cms\Content\TermFields::clean($extra + ['type' => $type, 'choices' => [], 'default' => null], $v);
check('values are cleaned by type', [
    $c('color', ' #4F46E5 '), $c('color', 'red;x'), $c('media', '12'), $c('media', 'x'), $c('number', '3.5'), $c('number', 'abc'),
    $c('checkbox', 'on'), $c('checkbox', ''), $c('url', 'javascript:alert(1)'), $c('url', 'https://a.b'), $c('email', 'no'),
    $c('select', 'gold', ['choices' => ['gold' => 'Gold']]), $c('select', 'hack', ['choices' => ['gold' => 'Gold'], 'default' => 'gold']),
    $c('checkboxes', ['a', 'z'], ['choices' => ['a' => 'A', 'b' => 'B']]),
], ['#4f46e5', null, 12, null, 3.5, null, '1', '', null, 'https://a.b', null, 'gold', 'gold', ['a']]);

echo "\nSecurity advisories (PHP and Laravel versions)\n";
use App\Cms\Security\Advisories;
$ids = fn ($p, $v) => array_column(Advisories::affecting($p, $v), 'id');
check('PHP versions below the October 2026 fixes are affected; fixed and newer branches are not', [
    $ids('php', '8.3.6'), $ids('php', '8.3.36'), $ids('php', '8.4.26'), $ids('php', '8.4.27'), $ids('php', '8.2.34-1ubuntu'), $ids('php', '8.5.12'), $ids('php', '8.1.30'), $ids('php', '8.6.0'),
], [['php-2026-10'], [], ['php-2026-10'], [], ['php-2026-10'], [], ['php-2026-10'], []]);
check('Laravel 12.67 and 13.28 are affected; 12.68 and 13.29 are not', [$ids('laravel', '12.67.9'), $ids('laravel', '12.68.0'), $ids('laravel', '13.28.1'), $ids('laravel', '13.29.0'), $ids('laravel', '11.9.0')],
    [['laravel-2026-10'], [], ['laravel-2026-10'], [], ['laravel-2026-10']]);
check('the fix for a version’s branch', [Advisories::fixFor(Advisories::all()[0], '8.4.3'), Advisories::fixFor(Advisories::all()[1], '13.1.0')], ['8.4.27', '13.29.0']);
$tips = Advisories::phpHardening(['session.upload_progress.enabled' => '1', 'fatal_error_backtraces' => '1', 'post_max_size' => '512M'], '8.5.3', 'apache2handler');
check('hardening tips: upload progress, fatal backtraces (8.5), huge posts, mod_php', count($tips), 4);
check('…none on a hardened PHP-FPM server', Advisories::phpHardening(['session.upload_progress.enabled' => '0', 'fatal_error_backtraces' => '0', 'post_max_size' => '32M'], '8.4.27', 'fpm-fcgi'), []);

echo "\nSecurity fixes (October 2026 review)\n";
check('links: javascript: hidden with tabs, new lines or entities is blocked; normal links kept', array_map([App\Sdk\Safe::class, 'url'], [
    "java\tscript:alert(1)", "java\nscript:alert(1)", " JaVaScRiPt:alert(1)", "javascript&#58;alert(1)", "data:text/html,x", "vbscript:x", "filesystem:x",
    'https://example.com/a?b=1&c=2', '/about', '#top', 'mailto:me@example.com', 'tel:+639171234567', 'page.html',
]), ['', '', '', '', '', '', '', 'https://example.com/a?b=1&amp;c=2', '/about', '#top', 'mailto:me@example.com', 'tel:+639171234567', 'page.html']);
$redirect = new ReflectionMethod(App\Http\Controllers\Auth\AuthController::class, 'safeRedirect');
$auth = (new ReflectionClass(App\Http\Controllers\Auth\AuthController::class))->newInstanceWithoutConstructor();
check('after login, only this site’s addresses', array_map(fn ($u) => $redirect->invoke($auth, $u), [
    '/admin/entries', '//evil.net/x', 'http://localhost/admin', 'http://localhost.evil.net/x', 'http://localhost@evil.net/', 'https://localhost/admin', 'http://localhost:8080/x', 'javascript:alert(1)',
]), ['http://localhost/admin/entries', null, 'http://localhost/admin', null, null, null, null, null]);
if (! class_exists(Illuminate\Validation\ValidationException::class)) {
    eval('namespace Illuminate\Validation; class ValidationException extends \Exception { public static function withMessages(array $m) { return new self(json_encode($m)); } }');
}
$png = sys_get_temp_dir().'/bomb-'.getmypid().'.png';
file_put_contents($png, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 30000, 30000)."\x08\x02\x00\x00\x00".pack('N', 0));
try { App\Cms\Support\Uploads::checkPixels($png); $bomb = 'accepted'; } catch (Throwable $e) { $bomb = str_contains($e->getMessage(), 'too large') ? 'refused' : get_class($e).': '.$e->getMessage(); }
file_put_contents($png, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.pack('NN', 1920, 1080)."\x08\x02\x00\x00\x00".pack('N', 0));
try { App\Cms\Support\Uploads::checkPixels($png); $ok = 'accepted'; } catch (Throwable $e) { $ok = 'refused'; }
unlink($png);
check('an image declaring 30000 × 30000 pixels is refused before it is stored; a normal photo is fine', [$bomb, $ok], ['refused', 'accepted']);

echo "\n{$pass} passed, {$fail} failed\n";
exit($fail ? 1 : 0);
