<?php
/**
 * Extension manifests: version constraints, extension.json / header reading, compatibility and dependency checks,
 * and the extension manager enforcing them (activate, deactivate, dependency order).
 *   php tests/standalone/manifest.php
 */

$base = dirname(__DIR__, 2);
spl_autoload_register(function ($class) use ($base) {
    if (str_starts_with($class, 'App\\')) {
        $file = $base.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($file)) require $file;
    }
});

// A throwaway extensions folder with fixtures.
$tmp = sys_get_temp_dir().'/bwcms-manifest-'.getmypid();
$ext = $tmp.'/extensions';
@mkdir($ext, 0777, true);
register_shutdown_function(function () use ($tmp) { exec('rm -rf '.escapeshellarg($tmp)); });

$GLOBALS['__c'] = [];
$GLOBALS['__options'] = ['active_extensions' => []];
$GLOBALS['__cfg'] = ['cms.version' => '2.2.6', 'cms.name' => 'BoholwebCMS', 'cms.extensions_path' => $ext, 'cms.disallow_file_mods' => false];
function app($abstract = null) {
    if (! isset($GLOBALS['__c'][$abstract])) {
        $GLOBALS['__c'][$abstract] = match ($abstract) {
            App\Cms\Extensions\ExtensionManager::class => new App\Cms\Extensions\ExtensionManager($GLOBALS['__cfg']['cms.extensions_path']),
            default => new $abstract,
        };
    }
    return $GLOBALS['__c'][$abstract];
}
function config($k, $d = null) { return $GLOBALS['__cfg'][$k] ?? $d; }
function url($p = '') { return 'http://localhost/'.ltrim($p, '/'); }
function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
function collect($items = []) { return new class($items) { function __construct(public $i) {} }; }
require $base.'/app/Cms/helpers.php';
$GLOBALS['__c'][App\Cms\Support\Options::class] = new class extends App\Cms\Support\Options {
    public function get(string $name, mixed $default = null): mixed { return array_key_exists($name, $GLOBALS['__options']) ? $GLOBALS['__options'][$name] : $default; }
    public function update(string $name, mixed $value, ?bool $autoload = null): bool { $GLOBALS['__options'][$name] = $value; return true; }
    public function add(string $name, mixed $value, bool $autoload = true): bool { $GLOBALS['__options'][$name] = $value; return true; }
    public function delete(string $name): bool { unset($GLOBALS['__options'][$name]); return true; }
};

use App\Cms\Extensions\Manifest;
use App\Cms\Extensions\Requirements;
use App\Cms\Extensions\RequirementsException;
use App\Cms\Support\VersionConstraint as V;

$pass = 0;
$fail = 0;
function check(string $label, $actual, $expected) {
    global $pass, $fail;
    if ($actual === $expected) { $pass++; echo "  ✓ {$label}\n"; return; }
    $fail++; echo "  ✗ {$label}\n      expected: ".var_export($expected, true)."\n      actual:   ".var_export($actual, true)."\n";
}

echo "Version constraints\n";
$cases = [
    ['1.5.0', '^1.5', true], ['1.9.3', '^1.5', true], ['2.0.0', '^1.5', false], ['1.4.9', '^1.5', false],
    ['0.3.5', '^0.3', true], ['0.4.0', '^0.3', false], ['2.1.9', '~2.1', true], ['2.2.0', '~2.1', false], ['2.9.0', '~2', true],
    ['3.0.0', '3.x', true], ['3.9.9', '3.x', true], ['4.0.0', '3.x', false], ['2.1.5', '2.1.*', true], ['2.2.0', '2.1.*', false],
    ['2.2.0', '>=2.2 <3', true], ['3.0.0', '>=2.2 <3', false], ['2.5.0', '>=2.2, <3', true], ['1.0.0', '^1 || ^2', true], ['2.4.0', '^1 || ^2', true], ['3.0.0', '^1 || ^2', false],
    ['2.2.0', '2.2', true], ['2.2.7', '2.2', true], ['2.3.0', '2.2', false], ['2.2.0', '2.2.0', true], ['2.2.1', '2.2.0', false],
    ['2.2.0', '*', true], ['2.2.0', '', true], ['2.3.0-beta.1', '>=2.3.0', false], ['2.3.0', '>2.2', true], ['1.2.0', '1.0 - 2.0', true], ['2.0.5', '1.0 - 2.0', false],
    ['v2.2.0', '^2.2', true], ['8.3.4', '>=8.2', true], ['8.1.0', '>=8.2', false], ['2.2.0', '!=2.2.0', false],
];
$bad = [];
foreach ($cases as [$v, $c, $want]) {
    if (V::satisfies($v, $c) !== $want) {
        $bad[] = "{$v} {$c}";
    }
}
check(count($cases).' constraint cases', $bad, []);
check('valid / invalid constraints', [V::valid('^1.5'), V::valid('>=2.2 <4'), V::valid('3.x'), V::valid('banana'), V::valid('^^1')], [true, true, true, false, false]);
check('normalize', [V::normalize('2.2'), V::normalize('v3'), V::normalize('x')], ['2.2.0', '3.0.0', null]);
check('describe', [V::describe('^1.5'), V::describe('>=2.2'), V::describe('3.x')], ['1.5 or newer (below 2.0)', '2.2 or newer', '3.x']);

echo "Manifest\n";
$m = Manifest::normalize(['name' => 'FlexiBuild', 'slug' => 'flexibuild', 'version' => '2.2.4', 'author' => 'BoholWeb', 'cms' => ['min' => '2.2.0', 'max' => '3.x'], 'dependencies' => ['entry-fields' => '^1.5']], 'flexibuild');
check('your example manifest', [$m['cms'], $m['dependencies'], $m['errors']], ['>=2.2.0 <4.0.0', ['entry-fields' => '^1.5'], []]);
check('cms max is inclusive', [Manifest::cmsConstraint('2.0', '2.x'), Manifest::cmsConstraint('', '3.2'), Manifest::cmsConstraint('2.0', '3.2.1')], ['>=2.0 <3.0.0', '<3.3.0', '>=2.0 <=3.2.1']);
check('cms as a string', Manifest::normalize(['cms' => '>=2.2 <4'], 'x')['cms'], '>=2.2 <4');
$bad = Manifest::normalize(['slug' => 'other', 'version' => 'one', 'cms' => 'banana', 'dependencies' => ['Bad Slug!' => '^1', 'ok' => 'nope']], 'mine');
check('manifest mistakes reported', count($bad['errors']), 5);
$h = Manifest::fromHeader(['name' => 'Old', 'version' => '1.0', 'requires' => '2.0', 'requires_php' => '8.2', 'requires_extensions' => 'entry-fields:^1.5, seo (>=2), shop'], 'old');
check('header fallback with constraints', [$h['cms'], $h['php'], $h['dependencies'], $h['source']], ['>=2.0', '>=8.2', ['entry-fields' => '^1.5', 'seo' => '>=2', 'shop' => '*'], 'header']);
check('toJson round trip', Manifest::normalize(json_decode(Manifest::toJson($m), true), 'flexibuild')['dependencies'], ['entry-fields' => '^1.5']);

echo "Requirements\n";
$installed = ['entry-fields' => ['slug' => 'entry-fields', 'name' => 'Entry Fields', 'version' => '1.6.0', 'active' => true, 'manifest' => []]];
check('all good', Requirements::check($m, $installed, '2.2.6'), []);
check('CMS too old', array_column(Requirements::check($m, $installed, '2.1.0'), 'code'), ['cms']);
check('CMS too new (max 3.x)', array_column(Requirements::check($m, $installed, '4.0.0'), 'code'), ['cms']);
check('dependency missing', array_column(Requirements::check($m, [], '2.2.6'), 'code'), ['missing']);
$old = ['entry-fields' => ['version' => '1.4.0'] + $installed['entry-fields']];
check('dependency too old', array_column(Requirements::check($m, $old, '2.2.6'), 'code'), ['version']);
$off = ['entry-fields' => ['active' => false] + $installed['entry-fields']];
check('inactive dependency stops activation, not install', [array_column(Requirements::check($m, $off, '2.2.6', PHP_VERSION, 'activate'), 'code'), Requirements::check($m, $off, '2.2.6', PHP_VERSION, 'install')], [['inactive'], []]);
check('PHP too old', array_column(Requirements::check(['php' => '>=99.0'] + $m, $installed, '2.2.6'), 'code'), ['php']);
check('messages say what to do', Requirements::check($m, [], '2.1.0')[0]['message'], 'FlexiBuild works with BoholwebCMS 2.2.0 – 3.x; this site runs 2.1.0.');
$all = ['entry-fields' => $installed['entry-fields'], 'flexibuild' => ['slug' => 'flexibuild', 'name' => 'FlexiBuild', 'version' => '2.2.4', 'active' => true, 'manifest' => $m]];
check('dependents', [array_column(Requirements::dependents('entry-fields', $all), 'name'), Requirements::dependents('entry-fields', $all, '1.9.0'), array_column(Requirements::dependents('entry-fields', $all, '2.0.0'), 'name')],
    [['FlexiBuild'], [], ['FlexiBuild']]);

echo "Extension manager\n";
$write = function (string $slug, string $header, ?array $json = null) use ($ext) {
    @mkdir("{$ext}/{$slug}", 0777, true);
    file_put_contents("{$ext}/{$slug}/{$slug}.php", "<?php\n/**\n{$header} */\n\$GLOBALS['loaded'][] = '{$slug}';\n");
    if ($json !== null) {
        file_put_contents("{$ext}/{$slug}/extension.json", json_encode($json));
    }
};
$write('entry-fields', " * Extension Name: Entry Fields\n * Version: 1.6.0\n", ['name' => 'Entry Fields', 'slug' => 'entry-fields', 'version' => '1.6.0', 'cms' => ['min' => '2.0', 'max' => '2.x']]);
$write('flexibuild', " * Extension Name: FlexiBuild\n * Version: 2.2.4\n", ['name' => 'FlexiBuild', 'slug' => 'flexibuild', 'version' => '2.2.4', 'cms' => ['min' => '2.2.0', 'max' => '3.x'], 'dependencies' => ['entry-fields' => '^1.5']]);
$write('legacy', " * Extension Name: Legacy\n * Version: 2.0.0\n * Requires CMS: 2.0\n", ['name' => 'Legacy', 'version' => '2.0.0', 'cms' => ['min' => '2.0', 'max' => '2.1']]);
$write('headeronly', " * Extension Name: Header Only\n * Version: 3.0\n * Requires CMS: 2.0\n * Requires Extensions: flexibuild:^2.2\n");
@mkdir("{$ext}/jsononly", 0777, true);
file_put_contents("{$ext}/jsononly/main.php", "<?php\n\$GLOBALS['loaded'][] = 'jsononly';\n");
file_put_contents("{$ext}/jsononly/extension.json", json_encode(['name' => 'JSON Only', 'version' => '0.1.0', 'main' => 'main.php']));

$em = app(App\Cms\Extensions\ExtensionManager::class);
$list = $em->all(true);
check('discovered (manifest-only extension included)', array_keys($list), ['entry-fields/entry-fields.php', 'flexibuild/flexibuild.php', 'headeronly/headeronly.php', 'jsononly/main.php', 'legacy/legacy.php']);
check('manifest values used', [$list['flexibuild/flexibuild.php']['cms_range'], $list['flexibuild/flexibuild.php']['dependencies'], $list['flexibuild/flexibuild.php']['has_manifest']], ['2.2.0 – 3.x', ['entry-fields' => '^1.5'], true]);
check('header extension still works', [$list['headeronly/headeronly.php']['dependencies'], $list['headeronly/headeronly.php']['has_manifest']], [['flexibuild' => '^2.2'], false]);

$err = function (callable $fn) { try { $fn(); return null; } catch (Throwable $e) { return $e->getMessage(); } };
check('FlexiBuild refused until Entry Fields is active', $err(fn () => $em->activate('flexibuild/flexibuild.php')), 'FlexiBuild requires Entry Fields. Activate Entry Fields first.');
check('Legacy (CMS 2.0 – 2.1 only) refused on 2.2.6', $err(fn () => $em->activate('legacy/legacy.php')), 'Legacy works with BoholwebCMS 2.0 – 2.1; this site runs 2.2.6.');
check('activate with dependencies', [$err(fn () => $em->activateWithDependencies('flexibuild/flexibuild.php')), $em->activeKeys()], [null, ['entry-fields/entry-fields.php', 'flexibuild/flexibuild.php']]);
check('Required by', array_column($em->requiredBy('entry-fields/entry-fields.php'), 'name'), ['FlexiBuild']);
check('can\'t deactivate a dependency in use', $err(fn () => $em->deactivate('entry-fields/entry-fields.php')), 'Entry Fields can\'t be deactivated while FlexiBuild needs it. Deactivate FlexiBuild first.');
check('dependency order', [$em->dependencyOrder(['headeronly/headeronly.php', 'flexibuild/flexibuild.php', 'entry-fields/entry-fields.php']), array_reverse($em->dependencyOrder(['entry-fields/entry-fields.php', 'flexibuild/flexibuild.php']))],
    [['entry-fields/entry-fields.php', 'flexibuild/flexibuild.php', 'headeronly/headeronly.php'], ['flexibuild/flexibuild.php', 'entry-fields/entry-fields.php']]);
foreach (array_reverse($em->dependencyOrder(['entry-fields/entry-fields.php', 'flexibuild/flexibuild.php'])) as $k) { $em->deactivate($k); }
check('deactivating in reverse order works', $em->activeKeys(), []);
$GLOBALS['__cfg']['cms.version'] = '2.1.0';
$e = null; try { $em->activateWithDependencies('flexibuild/flexibuild.php'); } catch (RequirementsException $x) { $e = $x; }
check('CMS too old for FlexiBuild: RequirementsException with codes', $e ? array_column($e->problems, 'code') : null, ['cms']);
$GLOBALS['__cfg']['cms.version'] = '2.2.6';

echo "Directory installs resolve dependencies\n";
$fakeDir = new class((new ReflectionClass(App\Cms\Updates\UpdateManager::class))->newInstanceWithoutConstructor()) extends App\Cms\Updates\PackageDirectory {
    public array $catalogEntries = [];
    public array $calls = [];
    public function catalog(string $type, bool $fresh = false): array { return ['entries' => $this->catalogEntries]; }
    public function install(string $type, string $slug, ?string $licenseKey = null, array $stack = []): string
    {
        $this->calls[] = $slug;
        $entry = $this->catalogEntries[$slug];
        $this->installDependencies($entry, [...$stack, 'extension:'.$slug]);
        return $slug;
    }
    public function resolve(array $entry): void { $this->installedDependencies = []; $this->installDependencies($entry, []); }
};
$fakeDir->catalogEntries = [
    'forms' => ['name' => 'Forms', 'version' => '3.1.0', 'paid' => false, 'dependencies' => ['entry-fields' => '^1.5', 'mailer' => '^2']],
    'mailer' => ['name' => 'Mailer', 'version' => '2.4.0', 'paid' => false, 'dependencies' => ['smtp-core' => '>=1']],
    'smtp-core' => ['name' => 'SMTP Core', 'version' => '1.0.2', 'paid' => false, 'dependencies' => []],
    'old-lib' => ['name' => 'Old Lib', 'version' => '0.9.0', 'paid' => false, 'dependencies' => []],
];
$fakeDir->resolve($fakeDir->catalogEntries['forms']);
check('Forms → installs Mailer (and its SMTP Core first); Entry Fields already there', [$fakeDir->calls, $fakeDir->installedDependencies], [['mailer', 'smtp-core'], ['smtp-core' => '1.0.2', 'mailer' => '2.4.0']]);
$e = null;
try { $fakeDir->resolve(['name' => 'Reports', 'dependencies' => ['old-lib' => '^1.0', 'not-there' => '*']]); } catch (RequirementsException $x) { $e = $x; }
check('unresolvable: too-old directory version and a missing package explained', $e ? $e->messages : null, [
    'Reports requires the extension "old-lib" 1.0 or newer (below 2.0), but the directory only has 0.9.0.',
    'Reports requires the extension "not-there" any version, which is not in the directory. Upload it first.',
]);
$e = null;
try { $fakeDir->resolve(['name' => 'Builder Pro', 'dependencies' => ['entry-fields' => '^2.0']]); } catch (RequirementsException $x) { $e = $x; }
check('installed but too old: asks to update it first', $e ? $e->messages[0] : null, 'Builder Pro requires Entry Fields 2.0 or newer (below 3.0); version 1.6.0 is installed. Update it first.');

echo "\n".($fail ? "{$fail} failed, {$pass} passed\n" : "{$pass} passed, 0 failed\n");
exit($fail ? 1 : 0);
