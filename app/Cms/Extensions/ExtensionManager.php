<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Sdk\Site;

use App\Cms\Support\FileHeader;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Discovers, loads, activates, deactivates, installs and deletes extensions.
 *
 * An extension is a folder in content/extensions with a main PHP file that
 * starts with a header comment ("Extension Name: ..."). The extension "key" is "folder/main-file.php".
 *
 * Optional extension conventions:
 *   migrations/      run on activation (and by `php artisan migrate` while active)
 *   uninstall.php    executed when the extension is deleted
 *   assets/          public files: Extension::url(__FILE__, 'assets/app.js')
 */
class ExtensionManager
{
    /** @var array<string, array>|null */
    protected ?array $cache = null;

    /** @var array<string, string> loaded keys => main file */
    protected array $loaded = [];

    public function __construct(protected string $path) {}

    public function path(string $append = ''): string
    {
        return rtrim($this->path, '/').($append !== '' ? '/'.ltrim($append, '/') : '');
    }

    /**
     * @return array<string, array> key => extension data
     */
    public function all(bool $fresh = false): array
    {
        if ($this->cache !== null && ! $fresh) {
            return $this->cache;
        }

        $extensions = [];
        if (! is_dir($this->path)) {
            return $this->cache = [];
        }

        foreach (scandir($this->path) as $entry) {
            if ($entry[0] === '.') {
                continue;
            }
            $full = $this->path($entry);

            if (is_file($full) && str_ends_with($entry, '.php')) {
                // Single-file extension in the extensions root.
                if ($data = $this->readExtension($full, $entry)) {
                    $extensions[$entry] = $data;
                }

                continue;
            }

            if (! is_dir($full)) {
                continue;
            }

            // extension.json "main" first, then folder/folder.php, then any root PHP file with a header.
            $manifest = Manifest::fromFolder($full, $entry);
            $candidates = [];
            if ($manifest && $manifest['main'] !== '' && ! str_contains($manifest['main'], '..')) {
                $candidates[] = $full.'/'.$manifest['main'];
            }
            array_push($candidates, $full.'/'.$entry.'.php', $full.'/extension.php', $full.'/plugin.php');
            foreach (glob($full.'/*.php') ?: [] as $file) {
                $candidates[] = $file;
            }
            foreach (array_unique($candidates) as $file) {
                if (! is_file($file)) {
                    continue;
                }
                $key = $entry.'/'.basename($file);
                if ($data = $this->readExtension($file, $key, $manifest)) {
                    $extensions[$key] = $data;
                    break;
                }
            }
        }

        uasort($extensions, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $this->cache = $extensions;
    }

    public function get(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<int, string> */
    public function activeKeys(): array
    {
        return array_values(array_filter((array) Setting::get('active_extensions', []), 'is_string'));
    }

    public function isActive(string $key): bool
    {
        return in_array($key, $this->activeKeys(), true);
    }

    /**
     * Include every active extension. Broken extensions are deactivated instead of
     * taking the site down, and the error is shown in the admin.
     */
    public function loadActive(): void
    {
        // Dependencies load first: the active list is sorted by path, which puts
        // "name-pro/" before "name/" (so a Pro add-on would boot before its free extension).
        foreach ($this->dependencyOrder($this->activeKeys()) as $key) {
            $extension = $this->get($key);
            if (! $extension) {
                $this->setActive(array_diff($this->activeKeys(), [$key]));
                $this->recordError($key, 'Extension file does not exist. It has been deactivated.');

                continue;
            }

            // Official extensions are brought up to date from resources/bundled;
            // extensions made for an older major version are not loaded.
            if ($extension['is_folder']) {
                app(BundledPackages::class)->ensureCurrent('extension', $extension['slug']);
                $extension = $this->get($key) ?? $extension;
            }
            if (BundledPackages::isLegacy($extension)) {
                $this->setActive(array_diff($this->activeKeys(), [$key]));
                $this->recordError($key, BundledPackages::legacyMessage($extension, 'extension'));

                continue;
            }

            try {
                Recovery::begin('boot', 'extension', $key);
                $this->includeFile($key, $extension['file']);
                Hook::trigger('extension:loaded', $key, $extension);
                Recovery::end();
            } catch (Throwable $e) {
                Recovery::end();
                Log::error("Extension {$key} failed to load: {$e->getMessage()}", ['exception' => $e]);
                $this->setActive(array_diff($this->activeKeys(), [$key]));
                $this->recordError($key, 'Deactivated because it caused an error: '.RenamedApis::explain($e->getMessage()).' in '.basename($e->getFile()).':'.$e->getLine());
            }
        }
    }

    /**
     * Migration folders of active extensions (registered with the migrator).
     *
     * @return array<int, string>
     */
    public function activeMigrationPaths(): array
    {
        $paths = [];
        foreach ($this->activeKeys() as $key) {
            if (($extension = $this->get($key)) && is_dir($extension['dir'].'/migrations')) {
                $paths[] = $extension['dir'].'/migrations';
            }
        }

        return $paths;
    }

    public function activate(string $key): void
    {
        $extension = $this->get($key) ?? throw new RuntimeException('Extension not found.');

        if ($this->isActive($key)) {
            return;
        }

        if (BundledPackages::isLegacy($extension)) {
            throw new RuntimeException(BundledPackages::legacyMessage($extension, 'extension'));
        }
        // CMS version range, PHP, and every dependency installed, recent enough and active (extension.json or header).
        $problems = Requirements::blocking($this->requirementProblems($key, 'activate'));
        if ($problems) {
            throw new RequirementsException(Requirements::messages($problems), $problems);
        }

        // Every PHP file must at least parse (files loaded later too).
        $syntax = $extension['is_folder'] ? Recovery::syntaxError($extension['dir']) : Recovery::syntaxErrorInFile($extension['file']);
        if ($syntax) {
            throw new RuntimeException("Extension could not be activated: {$syntax}");
        }

        // Sandbox: load the file and run its activation hook; if anything
        // throws, the extension stays inactive. A fatal error PHP can't catch
        // is recorded by the shutdown handler (Recovery) and it stays inactive too.
        Recovery::begin('activate', 'extension', $key);
        try {
            $this->includeFile($key, $extension['file']);

            if (is_dir($extension['dir'].'/migrations')) {
                Artisan::call('migrate', ['--path' => $extension['dir'].'/migrations', '--realpath' => true, '--force' => true]);
            }

            Hook::trigger('extension:activating', $key);
            Hook::trigger("extension:activate:{$key}");
        } catch (Throwable $e) {
            throw new RuntimeException("Extension could not be activated: {$e->getMessage()} ({$this->relative($e->getFile())}:{$e->getLine()})", 0, $e);
        } finally {
            Recovery::end();
        }

        $this->setActive(array_merge($this->activeKeys(), [$key]));
        $this->clearError($key);
        Recovery::markActivated($key);

        // The site is opened once with the extension on (a fresh request, like a visitor's). If that page fails,
        // the extension is switched off again straight away instead of leaving every page broken.
        $others = array_values(array_diff($this->activeKeys(), [$key]));
        if ($problem = $this->healthCheck($key, true, $others)) {
            $this->deactivate($key, true);
            // Extensions the check switched off because of a clash with this one are switched back on.
            $lost = array_values(array_diff($others, $this->storedActiveKeys() ?? $others));
            if ($lost) {
                $this->setActive(array_merge($this->storedActiveKeys() ?? [], $lost));
                foreach ($lost as $other) {
                    $this->clearError($other);
                }
            }
            // Still failing without it? Then the site was already broken and this extension isn't to blame.
            if ($this->healthCheck($key, false)) {
                $this->setActive(array_merge($this->activeKeys(), [$key]));
                $this->clearError($key);
                Log::warning("Activation check: the site also fails without {$key} ({$problem}), so it was left active.");
                Hook::trigger('extension:activated', $key);

                return;
            }
            $name = $extension['name'] ?? $key;
            $text = "{$name} was activated, but the site then failed to load ({$problem}), so it has been deactivated again. Check the extension or ask its developer.";
            $this->recordError($key, $text);
            Log::error($text);
            Hook::trigger('extension:activation_failed', $key, $problem);

            throw new RuntimeException($text);
        }

        Hook::trigger('extension:activated', $key);
    }

    /**
     * Open the home page and the admin dashboard in a fresh request and report the first failure, or null.
     * Only a real answer counts: when the site can't reach itself (firewall, DNS, timeout) nothing is reported.
     * Turn off with CMS_ACTIVATION_CHECK=false or Hook::modify('extensions:health_check_urls', fn () => []).
     */
    /** The active list as saved right now (another request may have changed it), or null if it can't be read. */
    private function storedActiveKeys(): ?array
    {
        try {
            $stored = \App\Models\Option::where('name', 'active_extensions')->value('value');
            $stored = is_string($stored) ? json_decode($stored, true) : $stored;

            return is_array($stored) ? array_values(array_filter($stored, 'is_string')) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param  string[]  $others  extensions that were active before; one switched off by the check means a clash */
    public function healthCheck(string $key, bool $expectActive = true, array $others = []): ?string
    {
        if (app()->runningUnitTests() || app()->runningInConsole() || ! config('cms.activation_check', true)) {
            return null;
        }
        $request = request();
        $urls = Hook::process('extensions:health_check_urls', [url('/'), url('/admin')], $key);
        foreach ((array) $urls as $url) {
            try {
                $headers = ['X-LightLoad-Bypass' => '1', 'X-CMS-Health-Check' => '1', 'Accept' => 'text/html', 'Cache-Control' => 'no-cache'];
                if ($request && $request->header('Cookie')) {
                    $headers['Cookie'] = $request->header('Cookie'); // the admin's own session: the dashboard is checked too
                }
                if ($request && $request->userAgent()) {
                    $headers['User-Agent'] = $request->userAgent();
                }
                $response = \Illuminate\Support\Facades\Http::withHeaders($headers)->timeout(15)->connectTimeout(4)
                    ->withOptions(['allow_redirects' => ['max' => 3]])->get($url);
            } catch (Throwable $e) {
                Log::info("Activation check of {$key} skipped: the site could not reach {$url} ({$e->getMessage()}).");

                return null; // can't reach itself: don't wait on the other addresses too
            }
            $path = parse_url($url, PHP_URL_PATH) ?: '/';
            if ($response->status() >= 500) {
                return 'HTTP '.$response->status().' on '.$path;
            }
            // The fresh request may already have switched it off (an administrator met the error).
            $stored = $this->storedActiveKeys();
            if ($expectActive && is_array($stored) && ! in_array($key, $stored, true)) {
                return 'an error on '.$path;
            }
            if ($expectActive && is_array($stored) && ($lost = array_diff($others, $stored))) {
                $names = implode(', ', array_map(fn ($k) => $this->get($k)['name'] ?? $k, $lost));

                return "it clashes with {$names}, which failed with it switched on";
            }
        }

        return null;
    }

    /** Activate an extension after the installed-but-inactive extensions it depends on (deepest first). */
    public function activateWithDependencies(string $key, int $depth = 0): void
    {
        $e = $this->get($key) ?? throw new RuntimeException('Extension not found.');
        if ($depth > 10) {
            throw new RuntimeException('The extension dependencies are nested too deeply (or circular).');
        }
        $bySlug = $this->bySlug();
        foreach (array_keys($e['dependencies']) as $dep) {
            if (isset($bySlug[$dep]) && ! $bySlug[$dep]['active']) {
                $this->activateWithDependencies($bySlug[$dep]['key'], $depth + 1);
            }
        }
        $this->activate($key);
    }

    public function deactivate(string $key, bool $force = false): void
    {
        if (! $this->isActive($key)) {
            return;
        }
        if (! $force && ($needed = $this->requiredBy($key))) {
            $name = $this->get($key)['name'] ?? $key;
            $names = implode(', ', array_column($needed, 'name'));
            throw new RequirementsException(["{$name} can't be deactivated while {$names} ".(count($needed) > 1 ? 'need' : 'needs')." it. Deactivate {$names} first."],
                array_map(fn ($d) => ['code' => 'required_by', 'slug' => $d['slug'], 'message' => "{$d['name']} needs {$name}.", 'blocking' => true], $needed));
        }

        try {
            Hook::trigger('extension:deactivating', $key);
            Hook::trigger("extension:deactivate:{$key}");
        } catch (Throwable $e) {
            Log::warning("Deactivation hook of {$key} failed: {$e->getMessage()}");
        }

        $this->setActive(array_diff($this->activeKeys(), [$key]));

        Hook::trigger('extension:deactivated', $key);
    }

    public function delete(string $key): void
    {
        if (config('cms.disallow_file_mods')) {
            throw new RuntimeException('Extension installation and deletion is disabled (CMS_DISALLOW_FILE_MODS).');
        }

        $extension = $this->get($key) ?? throw new RuntimeException('Extension not found.');
        if ($this->isActive($key)) {
            throw new RuntimeException('Deactivate the extension before deleting it.');
        }

        Hook::trigger('extension:deleting', $key);

        try {
            $uninstall = $extension['dir'].'/uninstall.php';
            if ($extension['is_folder'] && is_file($uninstall)) {
                if (! defined('CMS_UNINSTALL_EXTENSION')) {
                    define('CMS_UNINSTALL_EXTENSION', $key);
                }
                (static function ($__file) {
                    require $__file;
                })($uninstall);
            } else {
                $this->includeFile($key, $extension['file']);
                Hook::trigger("extension:uninstall:{$key}");
            }
        } catch (Throwable $e) {
            Log::warning("Uninstall routine of {$key} failed: {$e->getMessage()}");
        }

        if ($extension['is_folder']) {
            File::deleteDirectory($extension['dir']);
        } else {
            File::delete($extension['file']);
        }

        $this->cache = null;
        Hook::trigger('extension:deleted', $key);
    }

    /**
     * @param bool $ignoreDependencies install even when required extensions are missing (it can't be activated until they are)
     * @throws RequirementsException when the package doesn't fit this site (CMS/PHP) or needs extensions that aren't installed
     */
    public function installZip(string $zipPath, bool $overwrite = false, bool $ignoreDependencies = false): string
    {
        if (config('cms.disallow_file_mods')) {
            throw new RuntimeException('Extension installation is disabled (CMS_DISALLOW_FILE_MODS).');
        }

        $folder = app(ZipInstaller::class)->install($zipPath, $this->path, function (string $dir) use ($ignoreDependencies, $overwrite) {
            $slug = \Illuminate\Support\Str::slug(basename($dir));
            $manifest = Manifest::fromFolder($dir, $slug);
            $header = null;
            foreach (array_filter([$manifest && $manifest['main'] !== '' ? $dir.'/'.$manifest['main'] : null, ...(glob($dir.'/*.php') ?: [])]) as $file) {
                $h = FileHeader::read($file, FileHeader::EXTENSION_HEADERS);
                if ($h['name'] !== '' || ($manifest && $manifest['name'] !== '' && is_file($file) && basename($file) === basename($manifest['main']))) {
                    $header = $h;
                    break;
                }
            }
            if ($header === null) {
                return false;
            }
            // Check the manifest before anything is copied into content/extensions.
            $m = $manifest ?? Manifest::fromHeader($header, $slug);
            $installed = $this->bySlug();
            if ($overwrite) {
                unset($installed[$slug]);
            }
            $problems = Requirements::blocking(Requirements::check($m, $installed, Site::version(), PHP_VERSION, 'install'));
            if ($ignoreDependencies) {
                $problems = array_values(array_filter($problems, fn ($p) => ! in_array($p['code'], ['missing', 'version'], true)));
            }
            if ($problems) {
                throw new RequirementsException(Requirements::messages($problems), $problems, $m);
            }
            if ($overwrite && isset($this->bySlug()[$slug]) && ($broken = Requirements::dependents($slug, $this->bySlug(), $m['version'] ?: null)) && $m['version'] !== '') {
                $names = implode(', ', array_column($broken, 'name'));
                throw new RequirementsException(["Replacing it with version {$m['version']} would break {$names}, which ".(count($broken) > 1 ? 'need' : 'needs')." another version."], [], $m);
            }

            return true;
        }, $overwrite);

        $this->cache = null;
        $key = collect($this->all())->first(fn ($p) => $p['slug'] === $folder)['key'] ?? $folder;

        Hook::trigger('extension:installed', $key);

        return $key;
    }

    /**
     * Generate a ready-to-edit extension skeleton.
     */
    public function scaffold(string $name, string $description = '', string $author = ''): string
    {
        $slug = Str::slug($name);
        if ($slug === '') {
            throw new RuntimeException('Please enter an extension name.');
        }
        $dir = $this->path($slug);
        if (is_dir($dir)) {
            throw new RuntimeException("An extension folder named \"{$slug}\" already exists.");
        }

        $fn = Str::snake(Str::camel($slug));
        $stub = <<<PHP
<?php
/**
 * Extension Name: {$name}
 * Description: {$description}
 * Version: 1.0.0
 * Author: {$author}
 * Requires CMS: 2.0
 */

defined('CMS_LOADED') || exit;

use App\Sdk\Extension;
use App\Sdk\Hook;
use App\Sdk\Panel;
use App\Sdk\Setting;
use App\Sdk\Shortcode;

// Runs once when the extension is activated.
Extension::onActivate(__FILE__, function () {
    Setting::add('{$fn}_greeting', 'Hello from {$name}!');
});

// Example shortcode: [{$slug}]
Shortcode::add('{$slug}', function (array \$attrs, ?string \$content = null) {
    \$attrs = Shortcode::attributes(['greeting' => Setting::get('{$fn}_greeting')], \$attrs, '{$slug}');

    return '<div class="{$slug}">'.e(\$attrs['greeting']).'</div>';
});

// Example admin page under Tools.
Hook::on('admin:menu', function () {
    Panel::submenu('tools', '{$slug}', [
        'title' => '{$name}',
        'permission' => 'settings.manage',
        'render' => fn () => '<p>Edit <code>content/extensions/{$slug}/{$slug}.php</code> to build your extension.</p>',
    ]);
});

PHP;

        File::ensureDirectoryExists($dir.'/assets');
        File::put($dir.'/'.$slug.'.php', $stub);
        File::put($dir.'/assets/.gitkeep', '');
        File::put($dir.'/readme.md', "# {$name}\n\n{$description}\n");
        $major = (int) explode('.', Site::version())[0];
        File::put($dir.'/'.Manifest::FILE, Manifest::toJson(Manifest::normalize([
            'name' => $name, 'slug' => $slug, 'version' => '1.0.0', 'description' => $description, 'author' => $author,
            'main' => $slug.'.php', 'cms' => ['min' => Site::version(), 'max' => $major.'.x'], 'dependencies' => [],
        ], $slug)));

        $this->cache = null;

        return $slug.'/'.$slug.'.php';
    }

    public function errors(): array
    {
        return (array) Setting::get('extension_errors', []);
    }

    public function clearErrors(): void
    {
        Setting::set('extension_errors', []);
    }

    /**
     * Remember which file belongs to which extension key, so
     * Extension::onActivate(__FILE__) can find it.
     */
    public function keyForFile(string $file): ?string
    {
        $file = realpath($file) ?: $file;
        foreach ($this->all() as $key => $extension) {
            if ((realpath($extension['file']) ?: $extension['file']) === $file) {
                return $key;
            }
        }

        // A file deeper inside an extension folder.
        $root = realpath($this->path) ?: $this->path;
        if (str_starts_with($file, $root.DIRECTORY_SEPARATOR)) {
            $folder = explode(DIRECTORY_SEPARATOR, substr($file, strlen($root) + 1))[0];
            foreach ($this->all() as $key => $extension) {
                if ($extension['slug'] === $folder) {
                    return $key;
                }
            }
        }

        return null;
    }

    public function isLoaded(string $key): bool
    {
        return isset($this->loaded[$key]);
    }

    /* ------------------------------------------------------------------ */

    protected function includeFile(string $key, string $file): void
    {
        if (isset($this->loaded[$key])) {
            return;
        }
        $this->loaded[$key] = $file;

        // Isolated scope so extension variables don't leak.
        (static function ($__file) {
            require_once $__file;
        })($file);
    }

    protected function readExtension(string $file, string $key, ?array $manifest = null): ?array
    {
        $h = FileHeader::read($file, FileHeader::EXTENSION_HEADERS);
        $isFolder = str_contains($key, '/');
        $slug = $isFolder ? explode('/', $key)[0] : basename($key, '.php');
        // An extension is a PHP file with an "Extension Name" header, or the main file named by extension.json.
        if ($h['name'] === '' && ! ($manifest && $manifest['name'] !== '' && $manifest['main'] !== '' && basename($file) === basename($manifest['main']))) {
            return null;
        }
        $dir = $isFolder ? dirname($file) : $this->path;
        $m = $manifest ?? Manifest::fromHeader($h, $slug);
        $pick = fn (string $key, string $header) => $manifest && ($manifest[$key] ?? '') !== '' ? $manifest[$key] : $header;

        return [
            'key' => $key,
            'slug' => $slug,
            'file' => $file,
            'dir' => $dir,
            'is_folder' => $isFolder,
            'name' => $pick('name', $h['name']),
            'description' => $pick('description', $h['description']),
            'version' => $pick('version', $h['version']),
            'author' => $pick('author', $h['author']),
            'author_uri' => $pick('author_uri', $h['author_uri']),
            'uri' => $pick('homepage', $h['uri']),
            'requires' => $m['cms_min'] !== '' ? $m['cms_min'] : $h['requires'],
            'requires_php' => ltrim($m['php'], '>=') ?: $h['requires_php'],
            'requires_extensions' => array_keys($m['dependencies']),
            'dependencies' => $m['dependencies'],
            'cms' => $m['cms'],
            'cms_range' => Manifest::cmsRange($m),
            'manifest' => $m,
            'has_manifest' => $manifest !== null,
            'license' => $pick('license', $h['license']),
            'update_uri' => $pick('update_feed', $h['update_uri'] ?? ''),
            'text_domain' => ($manifest['text_domain'] ?? '') ?: (($h['text_domain'] ?? '') ?: $slug),
            'domain_path' => ($h['domain_path'] ?? '') ?: '/languages',
            'has_migrations' => $isFolder && is_dir($dir.'/migrations'),
        ];
    }

    /**
     * Installed extensions by slug, the way Requirements expects them.
     *
     * @return array<string, array{slug:string, key:string, name:string, version:string, active:bool, manifest:array}>
     */
    public function bySlug(): array
    {
        $out = [];
        foreach ($this->all() as $key => $e) {
            $out[$e['slug']] = ['slug' => $e['slug'], 'key' => $key, 'name' => $e['name'], 'version' => $e['version'], 'active' => $this->isActive($key), 'manifest' => $e['manifest']];
        }

        return $out;
    }

    /** Problems that stop `$key` from being activated (empty = fine). @return list<array> */
    public function requirementProblems(string $key, string $for = 'activate'): array
    {
        $e = $this->get($key);
        if (! $e) {
            return [];
        }

        return Requirements::check($e['manifest'], $this->bySlug(), Site::version(), PHP_VERSION, $for);
    }

    /** Active extensions that need `$key` (they would stop working without it). */
    public function requiredBy(string $key): array
    {
        $e = $this->get($key);

        return $e ? Requirements::dependents($e['slug'], $this->bySlug()) : [];
    }

    /** Order keys so dependencies come before the extensions that need them (reverse it to deactivate). */
    public function dependencyOrder(array $keys): array
    {
        $bySlug = $this->bySlug();
        $slugOf = fn ($k) => $this->get($k)['slug'] ?? $k;
        $wanted = array_flip(array_map($slugOf, $keys));
        $ordered = [];
        $visit = function (string $slug, int $depth = 0) use (&$visit, &$ordered, $bySlug, $wanted) {
            if (isset($ordered[$slug]) || $depth > 20 || ! isset($bySlug[$slug])) {
                return;
            }
            foreach (array_keys($bySlug[$slug]['manifest']['dependencies'] ?? []) as $dep) {
                if (isset($wanted[$dep])) {
                    $visit($dep, $depth + 1);
                }
            }
            $ordered[$slug] = $bySlug[$slug]['key'];
        };
        foreach (array_keys($wanted) as $slug) {
            $visit($slug);
        }

        return array_values(array_unique([...array_values($ordered), ...array_filter($keys, fn ($k) => ! in_array($k, $ordered, true))]));
    }

    protected function setActive(array $keys): void
    {
        $keys = array_values(array_unique($keys));
        sort($keys);
        Setting::set('active_extensions', $keys);
    }

    public function recordError(string $key, string $message): void
    {
        $errors = $this->errors();
        $errors[$key] = $message;
        Setting::set('extension_errors', $errors);
    }

    public function clearError(string $key): void
    {
        $errors = $this->errors();
        if (isset($errors[$key])) {
            unset($errors[$key]);
            Setting::set('extension_errors', $errors);
        }
    }

    protected function relative(string $file): string
    {
        return str_replace(base_path().'/', '', $file);
    }
}
