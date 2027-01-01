<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

use App\Cms\Extensions\Manifest;
use App\Cms\Extensions\Requirements;
use App\Cms\Extensions\RequirementsException;
use App\Cms\Support\VersionConstraint;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\TemplateManager;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Throwable;

/**
 * The official directories of extensions and templates:
 *
 *   https://boholwebcms.com/extensions/packages.json   {"extensions": {"flexibuild": {…}, …}}
 *   https://boholwebcms.com/templates/packages.json    {"templates": {"aurora": {…}, …}}
 *
 * (published with `php tools/release.php publish content/extensions/<slug>`). Each entry:
 *
 *   {"name", "version", "description", "author", "author_website", "website", "tags": [],
 *    "icon" (extensions) | "screenshot" (templates), "download": "<slug>/<slug>-<version>.zip",
 *    "sha256", "signature", "requires", "requires_php", "tested", "released", "size", "changelog"}
 *
 * Packages are signed with the release key, like core updates. The directory is used to
 *  - browse and install packages (Extensions → Add New Extension, Design and Branding → Templates → Add New Template), and
 *  - update installed packages that are listed in it (see PackageUpdater::check()).
 *
 * Hooks: modifiers directory:url ($url, $type), directory:entries ($entries, $type), directory:matches ($match, $pkg, $entry);
 *        events directory:installed ($type, $slug, $version).
 */
class PackageDirectory
{
    public const CACHE_OPTION = 'package_directory_cache';

    public function __construct(protected ?UpdateManager $core = null)
    {
        $this->core ??= app(UpdateManager::class);
    }

    public function enabled(): bool
    {
        return (bool) config('cms.directory.enabled', true) && $this->url('extension') !== '';
    }

    public function url(string $type): string
    {
        $default = $type === 'template'
            ? 'https://boholwebcms.com/templates/packages.json'
            : 'https://boholwebcms.com/extensions/packages.json';

        return (string) Hook::process('directory:url', (string) config("cms.directory.{$type}s_url", $default), $type);
    }

    /** The public page people can browse (the folder of packages.json). */
    public function pageUrl(string $type, string $slug = ''): string
    {
        return preg_replace('#[^/]*$#', '', $this->url($type)).($slug !== '' ? rawurlencode($slug).'/' : '');
    }

    /**
     * Every package in the directory for a type, keyed by slug, cached for 12 hours.
     *
     * @return array{entries: array<string, array>, fetched_at: int, error: ?string}
     */
    public function catalog(string $type, bool $fresh = false): array
    {
        $this->assertType($type);
        $cache = (array) Setting::get(self::CACHE_OPTION, []);
        $hit = $cache[$type] ?? null;
        $ttl = (int) config('cms.updates.check_interval', 43200);
        if (! $fresh && is_array($hit) && time() - (int) ($hit['fetched_at'] ?? 0) < $ttl) {
            return $hit + ['error' => null];
        }

        $result = ['entries' => [], 'fetched_at' => time(), 'error' => null];
        try {
            $url = $this->url($type);
            $this->core->assertSafeUrl($url, 'feed');
            $response = $this->core->http(10)->acceptJson()->get($url);
            if ($response->status() === 404) {
                $result['error'] = null; // no directory published yet: an empty list, not an error
            } elseif (! $response->successful()) {
                throw new RuntimeException("the directory answered with HTTP {$response->status()}.");
            } else {
                $data = $response->json();
                $list = is_array($data) ? ($data[$type.'s'] ?? null) : null;
                if (! is_array($list)) {
                    throw new RuntimeException('the directory is not valid JSON.');
                }
                foreach ($list as $slug => $raw) {
                    if (is_array($raw) && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', (string) $slug)) {
                        try {
                            $result['entries'][$slug] = $this->normalize($type, (string) $slug, $raw, $url);
                        } catch (Throwable) {
                            // A broken entry is skipped; the rest of the directory still works.
                        }
                    }
                }
                ksort($result['entries']);
            }
        } catch (Throwable $e) {
            // Keep showing the last good copy if there is one.
            if (is_array($hit) && ! empty($hit['entries'])) {
                return $hit + ['error' => 'Could not refresh the directory: '.$e->getMessage()];
            }
            $result['error'] = 'Could not load the directory: '.$e->getMessage();

            return $result;
        }

        $result['entries'] = (array) Hook::process('directory:entries', $result['entries'], $type);
        $cache[$type] = ['entries' => $result['entries'], 'fetched_at' => $result['fetched_at']];
        Setting::set(self::CACHE_OPTION, $cache, false);

        return $result;
    }

    /** The last downloaded copy of the directory, without any request (for page loads). */
    public function cached(string $type): array
    {
        return (array) (((array) Setting::get(self::CACHE_OPTION, []))[$type]['entries'] ?? []);
    }

    public function get(string $type, string $slug): ?array
    {
        // Found by a search but newer than the downloaded list: fetch it again once.
        return $this->catalog($type)['entries'][$slug] ?? $this->catalog($type, true)['entries'][$slug] ?? null;
    }

    public function searchUrl(): string
    {
        return (string) Hook::process('directory:search_url', (string) config('cms.directory.search_url', ''));
    }

    /**
     * Search the whole directory on boholwebcms.com (the Marketplace search API); without it, or when it can't be
     * reached, search the downloaded list.
     *
     * @param array{q?: string, tag?: string, price?: string, sort?: string, page?: int} $args
     * @return array{items: list<array>, total: int, pages: int, page: int, tags: list<string>, source: string, error: ?string}
     */
    public function search(string $type, array $args): array
    {
        $this->assertType($type);
        $q = mb_substr(trim((string) ($args['q'] ?? '')), 0, 100);
        $tag = mb_substr(trim((string) ($args['tag'] ?? '')), 0, 50);
        $price = in_array($args['price'] ?? '', ['free', 'paid'], true) ? $args['price'] : '';
        $sort = in_array($args['sort'] ?? '', ['relevance', 'popular', 'newest', 'updated', 'name'], true) ? $args['sort'] : 'relevance';
        $page = max(1, (int) ($args['page'] ?? 1));
        $per = 24;
        $error = null;

        if (($url = $this->searchUrl()) !== '') {
            try {
                $this->core->assertSafeUrl($url, 'feed');
                $response = $this->core->http(8)->acceptJson()->get($url, array_filter(['type' => $type, 'q' => $q, 'tag' => $tag, 'price' => $price, 'sort' => $sort, 'page' => $page, 'per_page' => $per]));
                $data = $response->successful() ? $response->json() : null;
                if (! is_array($data) || ! is_array($data['items'] ?? null)) {
                    throw new RuntimeException($response->successful() ? 'the answer was not understood' : "HTTP {$response->status()}");
                }
                $entries = [];
                foreach ($data['items'] as $raw) {
                    $slug = (string) ($raw['slug'] ?? '');
                    if (is_array($raw) && preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug)) {
                        try {
                            $entries[$slug] = $this->normalize($type, $slug, $raw, $this->url($type));
                        } catch (Throwable) {
                        }
                    }
                }

                return [
                    'items' => $this->items($type, $entries), 'total' => (int) ($data['total'] ?? count($entries)), 'pages' => max(1, (int) ($data['pages'] ?? 1)),
                    'page' => $page, 'tags' => array_values(array_filter((array) ($data['tags'] ?? []), 'is_string')), 'source' => 'directory', 'error' => null,
                ];
            } catch (Throwable $e) {
                $error = 'The directory search could not be reached ('.$e->getMessage().'); showing matches from the downloaded list.';
            }
        }

        // The downloaded list.
        $entries = $this->catalog($type)['entries'];
        $words = array_filter(preg_split('/\s+/', mb_strtolower($q)) ?: []);
        $scored = [];
        foreach ($entries as $slug => $e) {
            if ($tag !== '' && ! in_array($tag, (array) $e['tags'], true)) {
                continue;
            }
            if ($price !== '' && ($price === 'paid') !== (bool) $e['paid']) {
                continue;
            }
            $score = 0;
            foreach ($words as $w) {
                $hit = (str_contains(mb_strtolower($e['name']), $w) ? 5 : 0) + (str_contains($slug, $w) ? 3 : 0)
                    + (in_array($w, array_map('mb_strtolower', (array) $e['tags']), true) ? 3 : 0)
                    + (str_contains(mb_strtolower($e['description'].' '.$e['author']), $w) ? 1 : 0);
                if (! $hit) {
                    continue 2;
                }
                $score += $hit;
            }
            $scored[$slug] = $score;
        }
        $keys = array_keys($scored);
        usort($keys, fn ($a, $b) => match ($sort) {
            'newest', 'updated' => strcmp((string) $entries[$b]['released'], (string) $entries[$a]['released']),
            'name' => strcasecmp($entries[$a]['name'], $entries[$b]['name']),
            default => [$scored[$b], $entries[$a]['name']] <=> [$scored[$a], $entries[$b]['name']],
        });
        $total = count($keys);
        $slice = array_slice($keys, ($page - 1) * $per, $per);

        return [
            'items' => $this->items($type, array_intersect_key($entries, array_flip($slice)), $slice), 'total' => $total,
            'pages' => max(1, (int) ceil($total / $per)), 'page' => $page,
            'tags' => array_values(array_unique(array_merge(...array_values(array_map(fn ($e) => (array) $e['tags'], $entries)) ?: [[]]))),
            'source' => 'local', 'error' => $error,
        ];
    }

    /**
     * Does a directory entry describe this installed package? The folder must match and, unless the package names
     * the directory as its Update Feed, the author too — so a private extension that happens to share a folder
     * name with a directory package is never overwritten.
     */
    public function matches(array $pkg, array $entry): bool
    {
        $explicit = $pkg['update_uri'] !== '' && app(PackageUpdater::class)->isOfficial($pkg['update_uri']);
        $sameAuthor = strcasecmp(self::publisher((string) ($pkg['author'] ?? '')), self::publisher((string) ($entry['author'] ?? ''))) === 0
            && trim((string) ($entry['author'] ?? '')) !== '';

        return (bool) Hook::process('directory:matches', $explicit || $sameAuthor, $pkg, $entry);
    }

    /** IslandWebStack is BoholwebWP's new name: both are the same publisher. */
    public static function publisher(string $author): string
    {
        $author = trim($author);

        return strcasecmp($author, 'IslandWebStack') === 0 ? 'BoholwebWP' : $author;
    }

    /** Validate one directory entry and resolve its URLs. */
    public function normalize(string $type, string $slug, array $raw, string $feedUrl): array
    {
        $base = preg_replace('#[^/]*$#', '', $feedUrl);
        $abs = function (?string $url) use ($base): string {
            $url = trim((string) $url);
            if ($url === '') {
                return '';
            }

            return preg_match('#^https?://#i', $url) ? $url : $base.ltrim($url, '/');
        };
        $info = app(PackageUpdater::class)->normalize($raw, $feedUrl, ['type' => $type, 'slug' => $slug], true);
        $image = $abs($raw[$type === 'template' ? 'screenshot' : 'icon'] ?? '');

        return $info + [
            'slug' => $slug,
            'type' => $type,
            'name' => mb_substr(strip_tags((string) ($raw['name'] ?? $slug)), 0, 120),
            'description' => mb_substr(strip_tags((string) ($raw['description'] ?? '')), 0, 600),
            'author' => mb_substr(strip_tags((string) ($raw['author'] ?? '')), 0, 120),
            'author_website' => preg_match('#^https?://#i', (string) ($raw['author_website'] ?? '')) ? (string) $raw['author_website'] : '',
            'website' => preg_match('#^https?://#i', (string) ($raw['website'] ?? '')) ? (string) $raw['website'] : $this->pageUrl($type, $slug),
            'tags' => array_values(array_slice(array_map(fn ($t) => mb_substr(strip_tags((string) $t), 0, 40), (array) ($raw['tags'] ?? [])), 0, 12)),
            'image' => preg_match('#^https://#i', $image) || config('cms.updates.allow_http') ? $image : '',
            'requires_extensions' => array_keys($info['dependencies'] ?? []),
            'price' => mb_substr(strip_tags((string) ($raw['price'] ?? '')), 0, 40),
            'downloads' => isset($raw['downloads']) && is_numeric($raw['downloads']) ? max(0, (int) $raw['downloads']) : null,
            'developer' => mb_substr(strip_tags((string) ($raw['developer'] ?? '')), 0, 120),
            'rating' => isset($raw['rating']) && is_numeric($raw['rating']) ? round(min(5, max(0, (float) $raw['rating'])), 1) : null,
            'buy_url' => preg_match('#^https://#i', (string) ($raw['buy_url'] ?? '')) ? (string) $raw['buy_url'] : ($info['paid'] ? $this->pageUrl($type, $slug) : ''),
        ];
    }

    /** Problems that stop an install on this site (empty = OK). */
    public function problems(array $entry): array
    {
        $problems = [];
        if (config('cms.disallow_file_mods')) {
            $problems[] = 'Installing is disabled on this site (CMS_DISALLOW_FILE_MODS).';
        }
        if (($entry['cms'] ?? '') !== '' && ! VersionConstraint::satisfies((string) config('cms.version'), $entry['cms'])) {
            $problems[] = 'Works with '.config('cms.name').' '.(Manifest::cmsRange($entry) ?: $entry['cms']).'; this site runs '.config('cms.version').'.';
        } elseif (($entry['cms'] ?? '') === '' && $entry['requires'] !== '' && version_compare(config('cms.version'), $entry['requires'], '<')) {
            $problems[] = 'Requires '.config('cms.name').' '.$entry['requires'].' or newer.';
        }
        if ($entry['requires_php'] !== '' && version_compare(PHP_VERSION, $entry['requires_php'], '<')) {
            $problems[] = 'Requires PHP '.$entry['requires_php'].' or newer.';
        }
        if (! class_exists(\ZipArchive::class)) {
            $problems[] = 'The PHP zip extension is missing.';
        }

        return $problems;
    }

    /**
     * Download, verify (sha256 + signature) and install a directory package that is not installed yet.
     *
     * @return string the installed key (extension "folder/main.php" or template slug)
     */
    /** Extensions installed as dependencies by the last install() call: [slug => version]. */
    public array $installedDependencies = [];

    public function install(string $type, string $slug, ?string $licenseKey = null, array $stack = []): string
    {
        if (! $stack) {
            $this->installedDependencies = [];
        }
        if (in_array($type.':'.$slug, $stack, true) || count($stack) > 8) {
            throw new RuntimeException('Circular or too deep dependencies: '.implode(' → ', [...$stack, $type.':'.$slug]).'.');
        }
        $stack[] = $type.':'.$slug;
        $this->assertType($type);
        $entry = $this->catalog($type, true)['entries'][$slug] ?? throw new RuntimeException('That package is not in the directory.');
        if ($problems = $this->problems($entry)) {
            throw new RuntimeException(implode(' ', $problems));
        }
        $manager = $type === 'extension' ? app(ExtensionManager::class) : app(TemplateManager::class);
        $dir = $type === 'extension' ? rtrim((string) config('cms.extensions_path'), '/').'/'.$slug : $manager->path($slug);
        if (is_dir($dir)) {
            throw new RuntimeException('A folder named “'.$slug.'” is already installed. Update it from the '.($type === 'extension' ? 'Extensions' : 'Templates').' screen instead.');
        }
        $licenses = app(Licenses::class);
        if ($entry['paid']) {
            if ($licenseKey !== null && trim($licenseKey) !== '') {
                $licenses->activate($type, $slug, $licenseKey); // throws with the server's reason when refused
            } elseif (! $licenses->valid($type, $slug)) {
                throw new RuntimeException($entry['name'].' is a paid '.$type.'. Enter your license key to install it'.($entry['buy_url'] ? ', or buy one at '.$entry['buy_url'] : '').'.');
            }
        }

        // Dependencies first: install every required extension the directory has (in a version that fits).
        $this->installDependencies($entry, $stack);

        $work = $this->core->dir('packages');
        File::ensureDirectoryExists($work);
        $zip = $work.'/directory-'.$type.'-'.$slug.'-'.preg_replace('/[^0-9A-Za-z.-]/', '', $entry['version']).'.zip';
        try {
            $source = $entry['paid'] ? $licenses->downloadUrl($type, $slug, $entry['version'], $entry) : $entry['download'];
            $this->core->assertSafeUrl($source, 'download');
            @unlink($zip);
            $response = $this->core->http(300)->sink($zip)->get($source);
            if (! $response->successful()) {
                throw new RuntimeException("Download failed (HTTP {$response->status()}).");
            }
            if (filesize($zip) > (int) config('cms.updates.max_download_bytes', 200 * 1024 * 1024)) {
                throw new RuntimeException('The download is larger than allowed.');
            }
            app(PackageUpdater::class)->verify($entry, ['type' => $type, 'slug' => $slug], $zip);

            $installed = $manager->installZip($zip, false);
            $folder = explode('/', $installed)[0];
            if ($folder !== $slug) {
                File::deleteDirectory(dirname($dir).'/'.$folder);
                throw new RuntimeException("The package unpacks into “{$folder}” instead of “{$slug}”.");
            }
        } finally {
            @unlink($zip);
        }

        Hook::trigger('directory:installed', $type, $slug, $entry['version']);

        return $installed;
    }

    /**
     * Install the extensions `$entry` depends on from the directory. Already-installed ones must fit the version
     * constraint (updating them is left to the owner); missing ones are installed when the directory has a fitting version.
     *
     * @throws RequirementsException naming what can't be resolved
     */
    protected function installDependencies(array $entry, array $stack): void
    {
        $deps = (array) ($entry['dependencies'] ?? []);
        if (! $deps) {
            return;
        }
        $installed = app(ExtensionManager::class)->bySlug();
        $problems = [];
        foreach ($deps as $dep => $constraint) {
            if (isset($installed[$dep])) {
                if ($installed[$dep]['version'] !== '' && ! VersionConstraint::satisfies($installed[$dep]['version'], $constraint)) {
                    $problems[] = ['code' => 'version', 'slug' => $dep, 'constraint' => $constraint, 'installed' => $installed[$dep]['version'], 'blocking' => true,
                        'message' => "{$entry['name']} requires {$installed[$dep]['name']} ".VersionConstraint::describe($constraint)."; version {$installed[$dep]['version']} is installed. Update it first."];
                }
                continue;
            }
            $available = $this->catalog('extension')['entries'][$dep] ?? null;
            if (! $available || ! VersionConstraint::satisfies($available['version'], $constraint)) {
                $problems[] = ['code' => 'missing', 'slug' => $dep, 'constraint' => $constraint, 'blocking' => true,
                    'message' => "{$entry['name']} requires the extension \"{$dep}\" ".VersionConstraint::describe($constraint).($available ? ", but the directory only has {$available['version']}." : ', which is not in the directory. Upload it first.')];
                continue;
            }
            if ($available['paid'] && ! app(Licenses::class)->valid('extension', $dep)) {
                $problems[] = ['code' => 'missing', 'slug' => $dep, 'constraint' => $constraint, 'blocking' => true,
                    'message' => "{$entry['name']} requires {$available['name']}, a paid extension. Install it with its license key first."];
                continue;
            }
            $this->install('extension', $dep, null, $stack);
            $this->installedDependencies[$dep] = $available['version'];
        }
        if ($problems) {
            throw new RequirementsException(Requirements::messages($problems), $problems);
        }
    }

    /**
     * Directory entries for the Add screens, with what this site has installed.
     *
     * @return array{items: list<array>, error: ?string, page: string, checked_at: ?string}
     */
    public function forScreen(string $type, bool $fresh = false): array
    {
        $catalog = $this->catalog($type, $fresh);
        $items = $this->items($type, $catalog['entries']);

        return [
            'items' => $items,
            'error' => $catalog['error'],
            'page' => $this->pageUrl($type),
            'checked_at' => $catalog['fetched_at'] ? date(DATE_ATOM, (int) $catalog['fetched_at']) : null,
        ];
    }

    /**
     * Entries as the Add screens show them, with what this site has installed.
     *
     * @param array<string, array> $entries normalized entries by slug
     * @param list<string>|null $order slugs in the order to return
     */
    public function items(string $type, array $entries, ?array $order = null): array
    {
        $installed = app(PackageUpdater::class)->installed();
        $items = [];
        foreach ($order ?? array_keys($entries) as $slug) {
            $e = $entries[$slug] ?? null;
            if (! $e) {
                continue;
            }
            $pkg = $installed[$type.':'.$slug] ?? null;
            $state = 'available';
            if ($pkg) {
                $state = ! $this->matches($pkg, $e) ? 'conflict'
                    : (version_compare($e['version'], $pkg['version'] ?: '0', '>') ? 'update' : 'installed');
            }
            $items[] = [
                'slug' => $slug, 'name' => $e['name'], 'description' => $e['description'], 'version' => $e['version'],
                'author' => $e['author'], 'author_website' => $e['author_website'], 'website' => $e['website'],
                'image' => $e['image'], 'tags' => $e['tags'], 'requires' => $e['requires'], 'requires_php' => $e['requires_php'],
                'tested' => $e['tested'], 'released' => $e['released'], 'size' => $e['size'], 'changelog' => $e['changelog'],
                'requires_extensions' => $e['requires_extensions'],
                'state' => $state, 'installed_version' => $pkg['version'] ?? null, 'active' => (bool) ($pkg['active'] ?? false),
                'paid' => $e['paid'], 'price' => $e['price'], 'buy_url' => $e['buy_url'],
                'rating' => $e['rating'] ?? null, 'downloads' => $e['downloads'] ?? null, 'developer' => $e['developer'] ?? '',
                'license' => $e['paid'] ? app(Licenses::class)->forScreen($type, $slug) : null,
                'key' => $pkg['id'] ?? null, 'problems' => $this->problems($e),
            ];
        }

        return $items;
    }

    protected function assertType(string $type): void
    {
        if (! in_array($type, PackageUpdater::TYPES, true)) {
            throw new RuntimeException('Unknown package type.');
        }
    }
}
