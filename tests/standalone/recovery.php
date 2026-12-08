<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

/**
 * Framework-free tests for recovery: an extension or template with a code error is not activated, is switched off
 * at start-up or when an administrator meets it, and is only reported when a visitor does:
 *   php tests/standalone/recovery.php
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

    $tmp = sys_get_temp_dir().'/cms-recovery-'.bin2hex(random_bytes(4));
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
    function base_path($p = '') { return $GLOBALS['site'].($p ? '/'.$p : ''); }
    function request() { return new class { function getRequestUri() { return '/shop'; } }; }
    $GLOBALS['__admin'] = false;
    function auth() { return new class { function user() { return $GLOBALS['__admin'] ? new class { function can($p) { return true; } } : null; } }; }

    require $base.'/app/Cms/helpers.php';
    $GLOBALS['__c'][App\Cms\Support\Options::class] = new class extends App\Cms\Support\Options
    {
        public function get(string $name, mixed $default = null): mixed { return array_key_exists($name, $GLOBALS['__options']) ? $GLOBALS['__options'][$name] : $default; }

        public function update(string $name, mixed $value, ?bool $autoload = null): bool { $GLOBALS['__options'][$name] = $value; return true; }

        public function add(string $name, mixed $value, bool $autoload = true): bool { $GLOBALS['__options'][$name] ??= $value; return true; }

        public function delete(string $name): bool { unset($GLOBALS['__options'][$name]); return true; }
    };


    use App\Cms\Extensions\ExtensionManager;
    use App\Cms\Extensions\Recovery;
    use App\Cms\Extensions\TemplateManager;
    use Illuminate\Support\Facades\File;

    $pass = $fail = 0;
    function check(string $label, $actual, $expected)
    {
        global $pass, $fail;
        if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
        $fail++;
        echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
    }
    function put(string $file, string $content) { File::ensureDirectoryExists(dirname($file)); file_put_contents($file, $content); }
    function ext(string $slug, string $body = '', array $more = []) {
        put($GLOBALS['site']."/content/extensions/$slug/$slug.php", "<?php\n/**\n * Extension Name: ".ucfirst($slug)."\n * Version: 1.0.0\n * Author: Test\n */\n{$body}\n");
        foreach ($more as $f => $c) put($GLOBALS['site']."/content/extensions/$slug/$f", $c);
    }
    $site = $GLOBALS['site'];
    $opt = &$GLOBALS['__options'];

    echo "Activation\n";
    ext('good', 'namespace Good; function boom() { return strlen([]); }', ['src/Ok.php' => "<?php\nnamespace Good;\nclass Ok {}\n"]);
    ext('typo', '', ['src/Later.php' => "<?php\nfunction later( {\n"]);
    ext('crash', 'undefined_function_xyz();');
    $extensions = app(ExtensionManager::class);
    $extensions->all(true);
    $try = function (string $key) use ($extensions) { try { $extensions->activate($key); return 'activated'; } catch (\Throwable $e) { return $e->getMessage(); } };
    check('a syntax error in a file loaded later is found before activating', [str_contains($try('typo/typo.php'), 'PHP syntax error in src/Later.php on line 2'), $extensions->isActive('typo/typo.php')], [true, false]);
    check('an error while loading: not activated', [str_contains($try('crash/crash.php'), 'Call to undefined function undefined_function_xyz()'), $extensions->isActive('crash/crash.php')], [true, false]);
    check('a healthy extension activates', [$try('good/good.php'), $extensions->isActive('good/good.php')], ['activated', true]);

    echo "\nWhich package caused it\n";
    try { \Good\boom(); } catch (\Throwable $e) { $boom = $e; }
    check('an error in extension code is traced to it', Recovery::culprit($boom), ['type' => 'extension', 'key' => 'good/good.php']);
    $pipeline = new \Exception('core');
    $r = new \ReflectionProperty(\Exception::class, 'trace');
    $r->setValue($pipeline, [['file' => "$site/vendor/laravel/x.php"], ['file' => "$site/app/Core.php"], ['file' => "$site/content/extensions/good/src/Ok.php", 'class' => 'Illuminate\Pipeline\Pipeline', 'function' => '{closure}']]);
    check('…but not to an extension whose middleware only passed the request on', Recovery::culprit($pipeline), null);
    $r->setValue($pipeline, [['file' => "$site/vendor/laravel/Builder.php"], ['file' => "$site/content/extensions/good/src/Ok.php", 'class' => 'Illuminate\Database\Query\Builder']]);
    check('…a database error is traced through the framework to the extension that ran the query', Recovery::culprit($pipeline), ['type' => 'extension', 'key' => 'good/good.php']);
    check('code errors vs errors thrown on purpose', [Recovery::isCodeError(new \TypeError('x')), Recovery::isCodeError(new \RuntimeException('Not allowed')), Recovery::isCodeError(new \PDOException('SQLSTATE[HY000]: General error: 1 no such table: bw_x'))], [true, false, true]);

    echo "\nOn a page\n";
    $GLOBALS['__admin'] = false;
    check('a visitor meets it: still active, administrators are told', [Recovery::handle($boom), $extensions->isActive('good/good.php'), str_contains($opt['extension_errors']['good/good.php'] ?? '', 'caused an error on /shop')], [null, true, true]);
    check('…a deliberate exception is left alone', Recovery::handle(new \RuntimeException('nope')), null);
    $GLOBALS['__admin'] = true;
    (new \ReflectionProperty(Recovery::class, 'done'))->setValue(null, []);
    $msg = Recovery::handle($boom);
    check('an administrator meets it: deactivated, and the error is shown', [is_string($msg), $extensions->isActive('good/good.php'), str_starts_with($opt['extension_errors']['good/good.php'] ?? '', 'The extension Good was deactivated because it caused an error: strlen(): Argument #1')], [true, false, true]);
    $GLOBALS['__admin'] = false;

    echo "\nAt start-up\n";
    ext('late', 'App\Sdk\Hook::on("cms:ready", function () { $x = null; $x->go(); });');
    $extensions->all(true);
    $opt['active_extensions'][] = 'late/late.php';
    $extensions->loadActive();
    try { App\Sdk\Hook::trigger('cms:ready'); } catch (\Throwable $e) { $late = Recovery::handle($e, 'boot'); }
    check('a start-up hook that fails is switched off even on a visitor\'s request', [is_string($late ?? null), $extensions->isActive('late/late.php')], [true, false]);

    echo "\nTemplates\n";
    put("$site/content/templates/aurora/template.json", json_encode(['name' => 'Aurora', 'version' => '1.0.0']));
    put("$site/content/templates/broken/template.json", json_encode(['name' => 'Broken', 'version' => '1.0.0']));
    put("$site/content/templates/broken/functions.php", "<?php\nnot_a_function_abc();\n");
    put("$site/content/templates/badsyntax/template.json", json_encode(['name' => 'Bad Syntax', 'version' => '1.0.0']));
    put("$site/content/templates/badsyntax/parts/header.php", "<?php echo 'x'\n echo 1;");
    $templates = app(TemplateManager::class);
    $templates->all(true);
    try { $templates->switch('badsyntax'); $res = 'switched'; } catch (\Throwable $e) { $res = $e->getMessage(); }
    check('a template with a syntax error is not activated', [str_contains($res, 'Bad Syntax could not be activated: PHP syntax error in parts/header.php'), $opt['active_template']], [true, 'aurora']);
    $opt['active_template'] = 'broken';
    $templates->loadFunctions();
    check('a template whose functions.php fails is switched off; the site uses the default and says why', [$opt['active_template'], str_contains((string) $opt['template_error'], 'The template Broken was switched off because it caused an error: Call to undefined function not_a_function_abc()'), str_contains((string) $opt['template_error'], 'The site now uses Aurora')], ['aurora', true, true]);

    File::deleteDirectory(dirname($site));
    echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
    exit($fail ? 1 : 0);
}
