<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

use App\Cms\Extensions\Requirements;
use App\Cms\Support\VersionConstraint;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\TemplateManager;
use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * Updates for installed extensions and templates (Dashboard → System Updates).
 *
 * Where updates come from:
 *
 *  1. The package's own update source:
 *       extension header   Update Feed: https://example.com/updates/my-extension.json
 *       template.json      "update_feed": "https://example.com/updates/my-template.json"
 *     The JSON is either one package
 *       {"version": "1.2.0", "download": "my-extension-1.2.0.zip", "sha256": "…", "requires": "1.5",
 *        "requires_php": "8.2", "changelog": "…", "info_url": "…"}
 *     or a list: {"extensions": {"my-extension": {…}}, "templates": {"my-template": {…}}}.
 *     "Update Feed: false" turns updates off for a package.
 *
 *  2. The official BoholwebCMS packages feed (packages.json next to the core
 *     release feed) for packages whose Update Feed points at boholwebcms.com.
 *     These must also carry an Ed25519 "signature" made with the release key
 *     (php tools/release.php package …), like core updates.
 *
 *  3. The official directories (PackageDirectory: boholwebcms.com/extensions/ and /templates/)
 *     for packages listed there — when the Update Feed points at boholwebcms.com, or when there is
 *     no Update Feed and the folder and author match the directory entry. Signed like core updates.
 *
 *  4. Code: Hook::modify('package:updates', fn ($updates, $installed) => …) — e.g. a
 *     licensed extension that checks its own store.
 *
 * Every download needs a sha256 checksum and an https:// URL. The old folder is
 * kept as a backup until the new one is in place, and restored if anything fails.
 *
 * Hooks: filters package_updates, package_update_feed, package_update_problems;
 *        actions cms_package_updated ($type, $slug, $from, $to), cms_package_update_failed.
 */
class PackageUpdater
{
    public const STATE_OPTION = 'package_update_state';

    public const TYPES = ['extension', 'template'];

    /** @var array<int, array{step:string, ok:bool, detail:?string}> */
    protected array $log = [];

    public function __construct(protected ?UpdateManager $core = null)
    {
        $this->core ??= app(UpdateManager::class);
    }

    public function enabled(): bool
    {
        return $this->core->enabled();
    }

    public function officialFeedUrl(): string
    {
        $default = preg_replace('#[^/]*$#', '', (string) config('cms.updates.feed_url')).'packages.json';

        return (string) Hook::process('package:update_feed', config('cms.updates.packages_url') ?: $default);
    }

    /* ------------------------------------------------------------ installed */

    /**
     * Installed packages that can be updated, keyed "type:slug".
     *
     * @return array<string, array{type:string, slug:string, id:string, name:string, version:string, update_uri:string, folder:bool, active:bool, dir:string}>
     */
    public function installed(): array
    {
        $out = [];
        $extensions = app(ExtensionManager::class);
        foreach ($extensions->all(true) as $key => $e) {
            $out['extension:'.$e['slug']] = [
                'type' => 'extension', 'slug' => $e['slug'], 'id' => $key, 'name' => $e['name'], 'version' => (string) $e['version'], 'author' => (string) ($e['author'] ?? ''),
                'update_uri' => trim((string) ($e['update_uri'] ?? '')), 'folder' => (bool) $e['is_folder'],
                'active' => $extensions->isActive($key), 'dir' => $e['dir'],
            ];
        }
        $templates = app(TemplateManager::class);
        foreach ($templates->all(true) as $slug => $t) {
            $out['template:'.$slug] = [
                'type' => 'template', 'slug' => $slug, 'id' => $slug, 'name' => $t['name'], 'version' => (string) $t['version'], 'author' => (string) ($t['author'] ?? ''),
                'update_uri' => trim((string) ($t['update_uri'] ?? '')), 'folder' => true,
                'active' => in_array($slug, array_column($templates->stack(), 'slug'), true), 'dir' => $t['dir'],
            ];
        }

        return $out;
    }

    /* ---------------------------------------------------------------- check */

    public function state(): array
    {
        $state = Setting::get(self::STATE_OPTION);
        $empty = ['checked_at' => 0, 'updates' => [], 'errors' => []];

        return is_array($state) ? $state + $empty : $empty;
    }

    public function isStale(): bool
    {
        return time() - (int) $this->state()['checked_at'] > (int) config('cms.updates.check_interval', 43200);
    }

    /** Ask every update source; cache the result. */
    public function check(bool $force = false): array
    {
        if (! $force && ! $this->isStale()) {
            return $this->state();
        }

        $installed = $this->installed();
        $updates = [];
        $errors = [];

        // Group packages by update source, so one feed is fetched once.
        $sources = [];
        foreach ($installed as $id => $pkg) {
            $uri = $pkg['update_uri'];
            if (in_array(strtolower($uri), ['false', 'none', 'off', 'no'], true)) {
                continue;
            }
            if ($uri === '') {
                continue; // no update source (code can still add one with the filter)
            }
            if (! preg_match('#^https?://#i', $uri)) {
                continue; // a plain identifier, not a URL — for modifiers only
            }
            $official = $this->isOfficial($uri);
            $url = $official ? $this->officialFeedUrl() : $uri;
            $sources[$url]['official'] = $official;
            $sources[$url]['packages'][$id] = $pkg;
        }

        foreach ($sources as $url => $source) {
            try {
                $feed = $this->fetch($url);
            } catch (Throwable $e) {
                if (! ($source['official'] && str_contains($e->getMessage(), 'HTTP 404'))) {
                    $errors[] = 'Could not check '.parse_url($url, PHP_URL_HOST).': '.$e->getMessage();
                }

                continue;
            }
            foreach ($source['packages'] as $id => $pkg) {
                $raw = $this->entryFor($feed, $pkg);
                if (! $raw) {
                    continue;
                }
                try {
                    $info = $this->normalize($raw, $url, $pkg, $source['official']);
                } catch (Throwable $e) {
                    $errors[] = "{$pkg['name']}: ".$e->getMessage();

                    continue;
                }
                if (version_compare($info['version'], $pkg['version'] ?: '0', '>')) {
                    $updates[$id] = $info;
                }
            }
        }

        // The official directories: packages listed there update from there (newest version wins).
        $directory = app(PackageDirectory::class);
        if ($directory->enabled()) {
            foreach (self::TYPES as $type) {
                $catalog = $directory->catalog($type, true);
                if ($catalog['error']) {
                    $errors[] = $catalog['error'];
                }
                foreach ($installed as $id => $pkg) {
                    $entry = $pkg['type'] === $type ? ($catalog['entries'][$pkg['slug']] ?? null) : null;
                    $uri = strtolower($pkg['update_uri']);
                    if (! $entry || in_array($uri, ['false', 'none', 'off', 'no'], true) || ($uri !== '' && ! $this->isOfficial($pkg['update_uri']))) {
                        continue; // not listed, updates off, or the package names another source
                    }
                    if (! $pkg['folder'] || ! $directory->matches($pkg, $entry)) {
                        continue;
                    }
                    if (version_compare($entry['version'], $pkg['version'] ?: '0', '>')
                        && (! isset($updates[$id]) || version_compare($entry['version'], $updates[$id]['version'], '>'))) {
                        $updates[$id] = array_intersect_key($entry, array_flip(['version', 'download', 'sha256', 'signature', 'official', 'feed', 'paid', 'license_server', 'requires', 'requires_php', 'tested', 'released', 'size', 'changelog']))
                            + ['info_url' => $entry['info_url'] ?: $entry['website']];
                    }
                }
            }
        }

        // Extensions can add (or remove) updates from their own sources.
        $filtered = (array) Hook::process('package:updates', $updates, $installed);
        $updates = [];
        foreach ($filtered as $id => $info) {
            if (! isset($installed[$id]) || ! is_array($info)) {
                continue;
            }
            try {
                $info = $this->normalize($info, (string) ($info['feed'] ?? ''), $installed[$id], (bool) ($info['official'] ?? false));
            } catch (Throwable $e) {
                $errors[] = "{$installed[$id]['name']}: ".$e->getMessage();

                continue;
            }
            if (version_compare($info['version'], $installed[$id]['version'] ?: '0', '>')) {
                $updates[$id] = $info;
            }
        }

        $state = ['checked_at' => time(), 'updates' => $updates, 'errors' => array_values(array_unique($errors))];
        Setting::set(self::STATE_OPTION, $state, false);

        return $state;
    }

    /**
     * Available updates joined with what is installed, for the Updates screen.
     *
     * @return array<string, array>
     */
    public function available(): array
    {
        $installed = $this->installed();
        $out = [];
        foreach ($this->state()['updates'] as $id => $info) {
            $pkg = $installed[$id] ?? null;
            if (! $pkg || ! version_compare($info['version'], $pkg['version'] ?: '0', '>')) {
                continue; // updated or removed since the last check
            }
            $out[$id] = $info + ['id' => $id, 'type' => $pkg['type'], 'slug' => $pkg['slug'], 'name' => $pkg['name'], 'current' => $pkg['version'], 'active' => $pkg['active'], 'problems' => $this->problems($info, $pkg)];
        }

        return $out;
    }

    public function count(): int
    {
        return count($this->available());
    }

    /** @return array<int,string> */
    public function problems(array $info, array $pkg): array
    {
        $problems = [];
        if (! $this->enabled()) {
            $problems[] = 'Updates are turned off on this site (CMS_DISALLOW_FILE_MODS or CMS_UPDATES_ENABLED).';
        }
        if (! $pkg['folder']) {
            $problems[] = 'Single-file extensions can’t be updated automatically; upload the new version instead.';
        }
        // The new version's manifest: CMS range, PHP and dependencies (inactive dependencies don't stop an update).
        $manifest = ['name' => $pkg['name'] ?? $pkg['slug'], 'slug' => $pkg['slug'], 'errors' => [],
            'cms' => (string) ($info['cms'] ?? ($info['requires'] !== '' ? '>='.$info['requires'] : '')),
            'cms_min' => (string) ($info['cms_min'] ?? $info['requires']), 'cms_max' => (string) ($info['cms_max'] ?? ''),
            'php' => (string) ($info['php'] ?? ($info['requires_php'] !== '' ? '>='.$info['requires_php'] : '')),
            'dependencies' => (array) ($info['dependencies'] ?? [])];
        $extensions = app(ExtensionManager::class)->bySlug();
        $others = $extensions;
        if ($pkg['type'] === 'extension') {
            unset($others[$pkg['slug']]);
        }
        foreach (Requirements::check($manifest, $others, Site::version(), PHP_VERSION, 'update') as $p) {
            $problems[] = $p['message'];
        }
        // Updating a dependency must not break the extensions that need it.
        if ($pkg['type'] === 'extension') {
            foreach (Requirements::dependents($pkg['slug'], $extensions, $info['version']) as $d) {
                $problems[] = "{$d['name']} needs {$pkg['name']} ".VersionConstraint::describe($d['constraint'])."; version {$info['version']} would break it. Update {$d['name']} first.";
            }
        }
        if (! class_exists(\ZipArchive::class)) {
            $problems[] = 'The PHP zip extension is missing.';
        }
        if (! empty($info['paid']) && ! app(Licenses::class)->valid($pkg['type'], $pkg['slug'])) {
            $problems[] = 'This is a paid '.$pkg['type'].': enter an active license key to get updates.';
        }
        if (! is_writable(dirname($pkg['dir']))) {
            $problems[] = 'The '.$pkg['type'].'s folder is not writable by the web server.';
        }

        return (array) Hook::process('package:update_problems', $problems, $info, $pkg);
    }

    /* -------------------------------------------------------------- install */

    /**
     * Install one available update ("extension:simple-shop" or "template:aurora").
     *
     * @return array{name:string, from:string, to:string}
     */
    public function install(string $id): array
    {
        $this->log = [];
        $available = $this->available();
        $update = $available[$id] ?? throw new RuntimeException('No update is available for that package. Check again.');
        if ($update['problems']) {
            throw new RuntimeException(implode(' ', $update['problems']));
        }
        $pkg = $this->installed()[$id];

        $work = $this->core->dir('packages');
        File::ensureDirectoryExists($work);
        $zip = $work.'/'.$pkg['type'].'-'.$pkg['slug'].'-'.preg_replace('/[^0-9A-Za-z.-]/', '', $update['version']).'.zip';
        $backup = $work.'/backup-'.$pkg['type'].'-'.$pkg['slug'].'-'.time();

        try {
            $source = ! empty($update['paid'])
                ? app(Licenses::class)->downloadUrl($pkg['type'], $pkg['slug'], $update['version'], $update)
                : $update['download'];
            $this->step('Downloading '.$pkg['name'].' '.$update['version'], fn () => $this->download($source, $zip));
            $this->step('Verifying the package', fn () => $this->verify($update, $pkg, $zip));
            $this->step('Backing up the current version', function () use ($pkg, $backup) {
                if (! File::copyDirectory($pkg['dir'], $backup)) {
                    throw new RuntimeException('Could not back up '.$pkg['dir'].'.');
                }
            });

            try {
                $this->step('Installing the new version', function () use ($pkg, $zip, $update) {
                    $manager = $pkg['type'] === 'extension' ? app(ExtensionManager::class) : app(TemplateManager::class);
                    app(\App\Cms\Extensions\PackageHistory::class)->noteNext(__('Before updating to :version', ['version' => $update['version']]));
                    $installed = $manager->installZip($zip, true);
                    $folder = explode('/', $installed)[0];
                    if ($folder !== $pkg['slug']) {
                        File::deleteDirectory(dirname($pkg['dir']).'/'.$folder);
                        throw new RuntimeException("The package unpacks into “{$folder}” instead of “{$pkg['slug']}”.");
                    }
                });
                $this->step('Checking the new version', function () use ($pkg, $update) {
                    $now = $this->installed()[$pkg['type'].':'.$pkg['slug']] ?? null;
                    if (! $now || version_compare($now['version'] ?: '0', $update['version'], '<')) {
                        throw new RuntimeException('The installed files don’t report version '.$update['version'].'.');
                    }
                });
            } catch (Throwable $e) {
                // Put the previous version back.
                File::deleteDirectory($pkg['dir']);
                File::copyDirectory($backup, $pkg['dir']);
                $this->log[] = ['step' => 'Restored the previous version', 'ok' => true, 'detail' => null];
                throw $e;
            }

            // Database changes of an active extension.
            if ($pkg['type'] === 'extension' && $pkg['active'] && is_dir($pkg['dir'].'/migrations')) {
                $this->step('Updating the database', fn () => Artisan::call('migrate', ['--path' => $pkg['dir'].'/migrations', '--realpath' => true, '--force' => true]));
            }
        } catch (Throwable $e) {
            Hook::trigger('package:update_failed', $pkg['type'], $pkg['slug'], $e);
            $this->remember($pkg, $update, false, $e->getMessage());
            throw $e;
        } finally {
            @unlink($zip);
            File::deleteDirectory($backup);
        }

        // Drop it from the cached list and refresh published assets.
        $state = $this->state();
        unset($state['updates'][$id]);
        Setting::set(self::STATE_OPTION, $state, false);
        $this->remember($pkg, $update, true, null);

        Hook::trigger('package:updated', $pkg['type'], $pkg['slug'], $pkg['version'], $update['version']);

        return ['name' => $pkg['name'], 'from' => $pkg['version'], 'to' => $update['version']];
    }

    public function log(): array
    {
        return $this->log;
    }

    /* -------------------------------------------------------------- helpers */

    public function isOfficial(string $uri): bool
    {
        $host = strtolower((string) parse_url($uri, PHP_URL_HOST));
        $official = strtolower((string) parse_url($this->officialFeedUrl(), PHP_URL_HOST));

        return $host !== '' && ($host === $official || $host === 'www.'.$official);
    }

    protected function fetch(string $url): array
    {
        $this->core->assertSafeUrl($url, 'feed');
        $response = $this->core->http(10)->acceptJson()->get($url);
        if (! $response->successful()) {
            throw new RuntimeException("the server answered with HTTP {$response->status()}.");
        }
        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('the update information is not valid JSON.');
        }

        return $data;
    }

    /** The feed entry for one package (single-package or list format). */
    public function entryFor(array $feed, array $pkg): ?array
    {
        $list = $feed[$pkg['type'].'s'] ?? null;
        if ($list === null && $pkg['type'] === 'extension') {
            $list = $feed['plugins'] ?? null;
        }
        if ($list === null && $pkg['type'] === 'template') {
            $list = $feed['themes'] ?? null;
        }
        if (is_array($list)) {
            return is_array($list[$pkg['slug']] ?? null) ? $list[$pkg['slug']] : null;
        }

        return isset($feed['version']) ? $feed : null;
    }

    /** Validate one update entry; resolve a relative download URL. */
    public function normalize(array $data, string $feedUrl, array $pkg, bool $official): array
    {
        $download = (string) ($data['download'] ?? $data['download_url'] ?? $data['package'] ?? '');
        $version = (string) ($data['version'] ?? $data['new_version'] ?? '');
        if (! preg_match('/^\d+(\.\d+){0,3}([.-][0-9A-Za-z.-]+)?$/', $version)) {
            throw new RuntimeException('the update has an invalid version number.');
        }
        $paid = in_array(strtolower((string) ($data['license'] ?? '')), ['paid', 'commercial', 'premium'], true) || ! empty($data['paid']);
        if ($download === '' && ! $paid) {
            throw new RuntimeException('the update has no download URL.');
        }
        if ($download !== '' && ! preg_match('#^https?://#i', $download)) {
            if ($feedUrl === '') {
                throw new RuntimeException('the download URL must be absolute.');
            }
            $download = preg_replace('#[^/]*$#', '', $feedUrl).ltrim($download, '/');
        }
        $sha = strtolower((string) ($data['sha256'] ?? ''));
        if (! preg_match('/^[a-f0-9]{64}$/', $sha)) {
            throw new RuntimeException('the update has no valid sha256 checksum.');
        }
        if ($official && empty($data['signature'])) {
            throw new RuntimeException('the official package is not signed.');
        }

        return [
            'version' => $version,
            'download' => $download,
            'sha256' => $sha,
            'signature' => (string) ($data['signature'] ?? ''),
            'official' => $official,
            'feed' => $feedUrl,
            'paid' => $paid,
            'license_server' => preg_match('#^https://#i', (string) ($data['license_server'] ?? '')) ? (string) $data['license_server'] : '',
            'requires' => (string) ($data['requires'] ?? $data['requires_cms'] ?? (is_array($data['cms'] ?? null) ? ($data['cms']['min'] ?? '') : '')),
            'requires_php' => (string) ($data['requires_php'] ?? (is_string($data['php'] ?? null) ? ltrim($data['php'], '>=') : '')),
        ] + self::manifestFields($data, (string) ($pkg['slug'] ?? '')) + [
            'tested' => (string) ($data['tested'] ?? ''),
            'released' => (string) ($data['released'] ?? ''),
            'size' => (int) ($data['size'] ?? 0),
            'changelog' => mb_substr(strip_tags((string) ($data['changelog'] ?? '')), 0, 10000),
            'info_url' => preg_match('#^https?://#i', (string) ($data['info_url'] ?? $data['url'] ?? '')) ? (string) ($data['info_url'] ?? $data['url']) : '',
        ];
    }

    /** cms (constraint), cms_max and dependencies from a feed / directory entry (same keys as extension.json). */
    public static function manifestFields(array $data, string $slug): array
    {
        $m = \App\Cms\Extensions\Manifest::normalize([
            'cms' => $data['cms'] ?? (($data['cms_max'] ?? '') !== '' ? ['min' => $data['requires'] ?? $data['requires_cms'] ?? '', 'max' => $data['cms_max']] : null),
            'requires' => $data['requires'] ?? $data['requires_cms'] ?? '',
            'php' => $data['php'] ?? $data['requires_php'] ?? '',
            'dependencies' => $data['dependencies'] ?? $data['requires_extensions'] ?? [],
        ], $slug !== '' ? $slug : '_');

        return ['cms' => $m['cms'], 'cms_min' => $m['cms_min'], 'cms_max' => $m['cms_max'], 'php' => $m['php'], 'dependencies' => $m['dependencies']];
    }

    protected function download(string $url, string $target): void
    {
        $this->core->assertSafeUrl($url, 'download');
        @unlink($target);
        $response = $this->core->http(300)->sink($target)->get($url);
        if (! $response->successful()) {
            @unlink($target);
            throw new RuntimeException("Download failed (HTTP {$response->status()}).");
        }
        $max = (int) config('cms.updates.max_download_bytes', 200 * 1024 * 1024);
        if (filesize($target) > $max) {
            @unlink($target);
            throw new RuntimeException('The downloaded file is larger than allowed.');
        }
    }

    public function verify(array $update, array $pkg, string $zip): void
    {
        $hash = hash_file('sha256', $zip);
        if (! hash_equals($update['sha256'], $hash)) {
            throw new RuntimeException(UpdateManager::mismatchMessage($update, $zip, $hash));
        }
        if ($update['official']) {
            // Signed by the release key, or by a directory key the release key vouches for (DirectoryKeys).
            if (! (new DirectoryKeys($this->core))->verifyPackage($pkg['type'], $pkg['slug'], (string) $update['version'], $hash, (string) ($update['signature'] ?? ''))) {
                throw new RuntimeException('The package’s signature is not valid. It was not installed, to keep your site safe.');
            }
        }
    }

    protected function step(string $label, callable $callback): mixed
    {
        try {
            $result = $callback();
            $this->log[] = ['step' => $label, 'ok' => true, 'detail' => null];

            return $result;
        } catch (Throwable $e) {
            $this->log[] = ['step' => $label, 'ok' => false, 'detail' => $e->getMessage()];
            throw $e;
        }
    }

    protected function remember(array $pkg, array $update, bool $ok, ?string $error): void
    {
        Setting::set('package_update_last', [
            'name' => $pkg['name'], 'type' => $pkg['type'], 'from' => $pkg['version'], 'to' => $update['version'],
            'ok' => $ok, 'error' => $error, 'at' => date(DATE_ATOM), 'log' => $this->log,
        ], false);
    }
}
