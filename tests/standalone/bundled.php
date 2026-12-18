<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for official packages shipped with the core
 * (resources/bundled) and the guard against 1.x packages on 2.x:
 *   php tests/standalone/bundled.php
 */

namespace Illuminate\Support\Facades {
    class File
    {
        public static function ensureDirectoryExists($p) { is_dir($p) || mkdir($p, 0755, true); }

        public static function deleteDirectory($p)
        {
            if (! is_dir($p)) {
                return false;
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($p, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $f) {
                $f->isDir() && ! $f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
            }

            return rmdir($p);
        }

        public static function copyDirectory($from, $to)
        {
            if (! is_dir($from)) {
                return false;
            }
            self::ensureDirectoryExists($to);
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST);
            foreach ($it as $f) {
                $dest = $to.'/'.substr($f->getPathname(), strlen($from) + 1);
                $f->isDir() ? self::ensureDirectoryExists($dest) : copy($f->getPathname(), $dest);
            }

            return true;
        }

        public static function moveDirectory($from, $to) { return rename($from, $to); }

        public static function put($p, $c) { return file_put_contents($p, $c); }
    }
    class Log
    {
        public static array $lines = [];

        public static function __callStatic($m, $a) { self::$lines[] = $m.': '.$a[0]; }
    }
    class Artisan
    {
        public static array $calls = [];

        public static function call($c, $a = []) { self::$calls[] = $c; return 0; }
    }
}

namespace Illuminate\Support {
    class Str
    {
        public static function random($n = 16) { return substr(bin2hex(random_bytes($n)), 0, $n); }

        public static function slug($s) { return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $s)), '-'); }
    }
}

namespace {
    $base = dirname(__DIR__, 2);
    spl_autoload_register(function ($class) use ($base) {
        if (str_starts_with($class, 'App\\')) {
            $file = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });

    $tmp = sys_get_temp_dir().'/cms-bundled-'.bin2hex(random_bytes(4));
    $GLOBALS['site'] = $tmp.'/site';
    $GLOBALS['__c'] = [];
    $GLOBALS['__options'] = ['active_extensions' => [], 'active_template' => 'aurora'];
    $GLOBALS['__reported'] = [];

    function app($abstract = null)
    {
        if (! isset($GLOBALS['__c'][$abstract])) {
            $GLOBALS['__c'][$abstract] = match ($abstract) {
                App\Cms\Extensions\ExtensionManager::class => new App\Cms\Extensions\ExtensionManager($GLOBALS['site'].'/content/extensions'),
                App\Cms\Extensions\TemplateManager::class => new App\Cms\Extensions\TemplateManager($GLOBALS['site'].'/content/templates'),
                default => new $abstract,
            };
        }

        return $GLOBALS['__c'][$abstract];
    }
    function config($k, $d = null) { return ['cms.version' => $GLOBALS['version'] ?? '2.1.0', 'cms.name' => 'BoholwebCMS', 'cms.default_template' => 'aurora', 'cms.disallow_file_mods' => false][$k] ?? $d; }
    function storage_path($p = '') { return $GLOBALS['site'].'/storage'.($p ? '/'.$p : ''); }
    function resource_path($p = '') { return $GLOBALS['site'].'/resources'.($p ? '/'.$p : ''); }
    function collect($items = []) { return new class($items) { function __construct(public $i) {} function first($cb) { foreach ($this->i as $x) if ($cb($x)) return $x; return null; } function contains($k, $v) { foreach ($this->i as $x) if (($x[$k] ?? null) === $v) return true; return false; } }; }
    function report($e) { $GLOBALS['__reported'][] = $e->getMessage(); }

    require $base.'/app/Cms/helpers.php';
    $GLOBALS['__c'][App\Cms\Support\Options::class] = new class extends App\Cms\Support\Options
    {
        public function get(string $name, mixed $default = null): mixed { return array_key_exists($name, $GLOBALS['__options']) ? $GLOBALS['__options'][$name] : $default; }

        public function update(string $name, mixed $value, ?bool $autoload = null): bool { $GLOBALS['__options'][$name] = $value; return true; }

        public function add(string $name, mixed $value, bool $autoload = true): bool { $GLOBALS['__options'][$name] ??= $value; return true; }

        public function delete(string $name): bool { unset($GLOBALS['__options'][$name]); return true; }
    };

    use App\Cms\Extensions\BundledPackages;
    use App\Cms\Extensions\ExtensionManager;
    use App\Cms\Extensions\TemplateManager;
    use App\Sdk\Hook;
    use Illuminate\Support\Facades\File;

    $pass = 0;
    $fail = 0;
    function check(string $label, $actual, $expected)
    {
        global $pass, $fail;
        if ($actual === $expected) {
            $pass++;
            echo "  ✓ {$label}\n";

            return;
        }
        $fail++;
        echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
    }
    function put(string $file, string $content) { File::ensureDirectoryExists(dirname($file)); file_put_contents($file, $content); }
    function template(string $dir, array $data, string $functions = '') { put("$dir/template.json", json_encode($data)); if ($functions !== '') put("$dir/functions.php", $functions); }
    function ext(string $file, string $version, string $requires, string $body = '', string $author = 'BoholwebWP')
    {
        put($file, "<?php\n/**\n * Extension Name: ".ucfirst(basename($file, '.php'))."\n * Version: {$version}\n * Author: {$author}\n * Requires CMS: {$requires}\n */\n{$body}\n");
    }
    function zipDir(string $src, string $slug, string $zipFile)
    {
        $zip = new ZipArchive;
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            $zip->addFile($f->getPathname(), $slug.'/'.substr($f->getPathname(), strlen($src) + 1));
        }
        $zip->close();
    }
    register_shutdown_function(fn () => File::deleteDirectory($tmp));

    $site = $GLOBALS['site'];
    $old = 'Hook::on("x", fn () => 1); add_action("after_setup_template", fn () => 1);';

    // Installed (1.x era): official Aurora 1.3.0, a third-party template, official "demo" extension 1.0.0
    template("$site/content/templates/aurora", ['name' => 'Aurora', 'version' => '1.3.0', 'author' => 'BoholwebWP', 'requires' => '1.7'], "<?php {$old}");
    template("$site/content/templates/minimal", ['name' => 'Minimal Journal', 'version' => '2.0.0', 'author' => 'BoholwebWP', 'requires' => '2.0']);
    template("$site/content/templates/acme", ['name' => 'Acme', 'version' => '1.0.0', 'author' => 'Acme Inc', 'requires' => '1.5'], "<?php {$old}");
    template("$site/content/templates/modern", ['name' => 'Modern', 'version' => '1.0.0', 'author' => 'Someone'], '<?php $GLOBALS["modern_loaded"] = true;');
    ext("$site/content/extensions/demo/demo.php", '1.0.0', '1.7', 'add_action("init", "x");');
    ext("$site/content/extensions/oldie/oldie.php", '0.9.0', '1.2', 'add_action("init", "x");', 'Someone');
    put("$site/content/extensions/demo/user-notes.txt", 'kept in the backup');

    // Bundled with the 2.1.0 core: Aurora 2.0.0, Minimal 2.0.0, demo 2.0.0
    $b = "$tmp/build";
    template("$b/aurora", ['name' => 'Aurora', 'version' => '2.0.0', 'author' => 'BoholwebWP', 'requires' => '2.0'], '<?php $GLOBALS["aurora2_loaded"] = true;');
    template("$b/minimal", ['name' => 'Minimal Journal', 'version' => '2.0.0', 'author' => 'BoholwebWP', 'requires' => '2.0']);
    ext("$b/demo/demo.php", '2.0.0', '2.0', '$GLOBALS["demo2_loaded"] = true;');
    File::ensureDirectoryExists("$site/resources/bundled");
    $index = [];
    foreach ([['template', 'aurora', 'Aurora'], ['template', 'minimal', 'Minimal Journal'], ['extension', 'demo', 'Demo']] as [$type, $slug, $name]) {
        $file = "{$type}-{$slug}.zip";
        zipDir("$b/$slug", $slug, "$site/resources/bundled/$file");
        $index[] = ['type' => $type, 'slug' => $slug, 'name' => $name, 'version' => '2.0.0', 'requires' => '2.0', 'file' => $file, 'sha256' => hash_file('sha256', "$site/resources/bundled/$file")];
    }
    $index[] = ['type' => 'template', 'slug' => '../evil', 'name' => 'x', 'version' => '9', 'file' => 'template-aurora.zip', 'sha256' => ''];
    put("$site/resources/bundled/bundled.json", json_encode($index));

    $bundled = app(BundledPackages::class);
    $templates = app(TemplateManager::class);
    $extensions = app(ExtensionManager::class);

    echo "Index and detection\n";
    check('index ignores unsafe entries', array_column($bundled->index(), 'slug'), ['aurora', 'minimal', 'demo']);
    check('legacy: Requires CMS 1.7 on 2.1', BundledPackages::isLegacy(['requires' => '1.7']), true);
    check('not legacy: 2.0 on 2.1', BundledPackages::isLegacy(['requires' => '2.0']), false);
    check('not legacy: no requirement', BundledPackages::isLegacy(['requires' => '']), false);
    check('outdated = official, installed and older', array_map(fn ($p) => $p['slug'].' '.$p['installed_version'], $bundled->outdated()), ['aurora 1.3.0', 'demo 1.0.0']);
    $msg = BundledPackages::legacyMessage($templates->get('acme'), 'template');
    check('legacy message is clear', str_contains($msg, 'Acme 1.0.0 was made for BoholwebCMS 1.5 and can’t run on version 2.1.0') && str_contains($msg, 'its 2.x version'), true);

    echo "\nTemplates\n";
    $GLOBALS['__options']['template_error'] = 'Aurora: Call to undefined function add_action() (/x/content/templates/aurora/functions.php:18)';
    $templates->loadFunctions();
    check('outdated official Aurora replaced before loading', $templates->get('aurora')['version'], '2.0.0');
    check('the new functions.php ran', $GLOBALS['aurora2_loaded'] ?? false, true);
    check('the old "undefined function" error is cleared', $GLOBALS['__options']['template_error'] ?? null, null);
    check('previous version backed up', count(glob("$site/storage/app/updates/package-backups/template-aurora-1.3.0-*/functions.php")), 1);
    check('a hook announces it', Hook::triggered('bundled:refreshed'), 1);
    check('last refresh remembered', $GLOBALS['__options']['bundled_refresh_last']['results'][0]['to'] ?? null, '2.0.0');

    $GLOBALS['__options']['active_template'] = 'acme';
    $t2 = new TemplateManager("$site/content/templates");
    $GLOBALS['__c'][TemplateManager::class] = $t2;
    $t2->loadFunctions();
    check('a 1.x third-party template is not loaded (no fatal error)', str_contains((string) $GLOBALS['__options']['template_error'], 'Acme 1.0.0 was made for'), true);
    check('…and is left as it is', $t2->get('acme')['version'], '1.0.0');
    try {
        $t2->switch('acme');
        check('switching to a 1.x template is refused', 'no exception', 'exception');
    } catch (RuntimeException $e) {
        check('switching to a 1.x template is refused', str_contains($e->getMessage(), 'can’t run on version'), true);
    }
    $GLOBALS['__options']['active_template'] = 'modern';
    $GLOBALS['__options']['template_error'] = null;
    $t3 = new TemplateManager("$site/content/templates");
    $GLOBALS['__c'][TemplateManager::class] = $t3;
    $t3->loadFunctions();
    check('a template without "requires" still loads', [$GLOBALS['modern_loaded'] ?? false, $GLOBALS['__options']['template_error']], [true, null]);
    $GLOBALS['__c'][TemplateManager::class] = $templates;

    echo "\nExtensions\n";
    // demo 1.0.0 was switched off by the old fatal error; oldie (third-party, 1.x) is active.
    $GLOBALS['__options']['active_extensions'] = ['oldie/oldie.php'];
    $GLOBALS['__options']['extension_errors'] = ['demo/demo.php' => 'Deactivated because it caused an error: Call to undefined function add_action() in demo.php:7'];
    $results = $bundled->refresh();
    check('refresh() updates the remaining outdated packages', array_map(fn ($r) => [$r['slug'], $r['from'], $r['to'], $r['ok']], $results), [['demo', '1.0.0', '2.0.0', true]]);
    check('an extension the old version broke is switched back on', in_array('demo/demo.php', $GLOBALS['__options']['active_extensions'], true), true);
    check('…its error is gone', isset($GLOBALS['__options']['extension_errors']['demo/demo.php']), false);
    check('…and the new code ran', $GLOBALS['demo2_loaded'] ?? false, true);
    check('the replaced folder is the bundled one (user file only in the backup)', [is_file("$site/content/extensions/demo/user-notes.txt"), count(glob("$site/storage/app/updates/package-backups/extension-demo-1.0.0-*/user-notes.txt"))], [false, 1]);
    check('nothing left to refresh', $bundled->refresh(), []);

    $extensions->loadActive();
    check('a 1.x third-party extension is deactivated with a clear message, no fatal error', [in_array('oldie/oldie.php', $GLOBALS['__options']['active_extensions'], true), str_contains($GLOBALS['__options']['extension_errors']['oldie/oldie.php'] ?? '', 'Oldie 0.9.0 was made for BoholwebCMS 1.2')], [false, true]);
    try {
        $extensions->activate('oldie/oldie.php');
        check('activating a 1.x extension is refused', 'no exception', 'exception');
    } catch (RuntimeException $e) {
        check('activating a 1.x extension is refused', str_contains($e->getMessage(), 'can’t run on version'), true);
    }

    echo "\nSafety\n";
    // A damaged bundled zip is refused and the installed copy stays.
    template("$site/content/templates/minimal", ['name' => 'Minimal Journal', 'version' => '1.0.0', 'author' => 'BoholwebWP', 'requires' => '1.7']);
    $templates->all(true);
    file_put_contents("$site/resources/bundled/template-minimal.zip", 'garbage');
    $fresh = new BundledPackages;
    $r = $fresh->refreshOne('template', 'minimal');
    check('checksum mismatch → not installed', [$r['ok'], str_contains((string) $r['error'], 'checksum')], [false, true]);
    check('…the installed copy is untouched', $templates->all(true)['minimal']['version'], '1.0.0');

    Hook::modify('bundled:refresh', fn ($go, $p) => $p['slug'] === 'minimal' ? false : $go);
    check('bundled:refresh can keep a package', array_column($fresh->outdated(), 'slug'), []);

    $GLOBALS['__options']['active_extensions'] = [];
    template("$site/content/templates/aurora", ['name' => 'Aurora', 'version' => '1.9.0', 'author' => 'Not BoholwebWP'], '<?php');
    $templates->all(true);
    check('a package by another author with the same folder is never replaced', array_column((new BundledPackages)->outdated(), 'slug'), []);

    echo "\nThe real resources/bundled\n";
    $real = new BundledPackages($base.'/resources/bundled');
    $GLOBALS['version'] = trim((string) (preg_match("/'version'\s*=>\s*'([^']+)'/", file_get_contents($base.'/config/cms.php'), $m) ? $m[1] : ''));
    check('ships Aurora, Aurora Child, Minimal Journal, Boholweb MCP and FlexiBuild', array_map(fn ($p) => $p['type'].':'.$p['slug'], $real->index()), ['template:aurora-child', 'template:aurora', 'template:minimal', 'extension:boholweb-mcp', 'extension:flexibuild']);
    foreach ($real->index() as $p) {
        check("{$p['slug']} checksum", hash_file('sha256', $base.'/resources/bundled/'.$p['file']), $p['sha256']);
        check("{$p['slug']} {$p['version']} runs on {$GLOBALS['version']}", BundledPackages::isLegacy($p), false);
    }
    $zip = new ZipArchive;
    $zip->open($base.'/resources/bundled/template-aurora.zip');
    check('aurora zip has the built template and no node_modules', [$zip->locateName('aurora/dist/template.js') !== false, $zip->locateName('aurora/functions.php') !== false, str_contains(implode("\n", array_map(fn ($i) => $zip->getNameIndex($i), range(0, $zip->numFiles - 1))), 'node_modules')], [true, true, false]);
    $zip->close();
    check('bundled versions match content/', array_map(fn ($p) => $p['version'], $real->index()), array_map(fn ($p) => $p['type'] === 'template'
        ? json_decode(file_get_contents($base."/content/templates/{$p['slug']}/template.json"), true)['version']
        : (preg_match('/Version:\s*(\S+)/', file_get_contents($base."/content/extensions/{$p['slug']}/{$p['slug']}.php"), $mm) ? $mm[1] : ''), $real->index()));

    echo "\n{$pass} passed, {$fail} failed\n";
    exit($fail ? 1 : 0);
}
