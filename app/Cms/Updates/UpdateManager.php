<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

use App\Sdk\Hook;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * One-click core updates.
 *
 *  1. check()   — reads the release feed (latest.json) and caches the result.
 *  2. install() — downloads the zip, verifies its SHA-256 and Ed25519
 *                 signature, extracts it, swaps the core files (with backup
 *                 and rollback) and returns a one-time "finish" token.
 *  3. finish()  — runs in a NEW request, i.e. with the new code loaded:
 *                 migrations, cache clearing, the `core:updated` action.
 *
 * Hooks: filters `core:update_feed`, `core:update_manifest`,
 * `core:update_paths`, `core:update_problems`, `core:update_http`;
 * actions `core:updating`, `core:update_failed`,
 * `core:updated` ($from, $to).
 */
class UpdateManager
{
    public const STATE_OPTION = 'core_update_state';

    /** Steps of the last install() run: [step, ok, detail]. */
    protected array $log = [];

    /* ------------------------------------------------------------- config */

    public function enabled(): bool
    {
        return (bool) config('cms.updates.enabled', true) && ! config('cms.disallow_file_mods');
    }

    public function feedUrl(): string
    {
        return (string) Hook::process('core:update_feed', config('cms.updates.feed_url'));
    }

    /** @return array<int,string> */
    public function publicKeys(): array
    {
        return array_values(array_filter((array) config('cms.updates.public_keys', [])));
    }

    public function currentVersion(): string
    {
        return Site::version();
    }

    public function dir(string $path = ''): string
    {
        return storage_path('app/updates'.($path !== '' ? '/'.ltrim($path, '/') : ''));
    }

    public function updater(): CoreUpdater
    {
        $paths = (array) Hook::process('core:update_paths', CoreUpdater::CORE_PATHS);

        return new CoreUpdater(base_path(), array_values(array_unique($paths)));
    }

    /* -------------------------------------------------------------- check */

    /**
     * Cached state: ['checked_at' => int, 'manifest' => ?array, 'error' => ?string].
     */
    public function state(): array
    {
        $state = Setting::get(self::STATE_OPTION);

        return is_array($state) ? $state + ['checked_at' => 0, 'manifest' => null, 'error' => null] : ['checked_at' => 0, 'manifest' => null, 'error' => null];
    }

    public function isStale(): bool
    {
        return time() - (int) $this->state()['checked_at'] > (int) config('cms.updates.check_interval', 43200);
    }

    /** Fetch the release feed (or return the cached result unless $force). */
    public function check(bool $force = false): array
    {
        if (! $force && ! $this->isStale()) {
            return $this->state();
        }

        $state = ['checked_at' => time(), 'manifest' => null, 'error' => null];

        try {
            $url = $this->feedUrl();
            $this->assertSafeUrl($url, 'feed');
            $response = $this->http(10)->acceptJson()->get($url);
            if (! $response->successful()) {
                throw new RuntimeException("The update server answered with HTTP {$response->status()}.");
            }
            $manifest = $this->normalizeManifest((array) $response->json(), $url);
            $state['manifest'] = Hook::process('core:update_manifest', $manifest);
        } catch (Throwable $e) {
            $state['error'] = 'Could not check for updates: '.$e->getMessage();
        }

        Setting::set(self::STATE_OPTION, $state, false);

        return $state;
    }

    /** The newer release, or null when the site is up to date. */
    public function available(): ?array
    {
        $manifest = $this->state()['manifest'] ?? null;

        return $manifest && version_compare($manifest['version'], $this->currentVersion(), '>') ? $manifest : null;
    }

    /**
     * Reasons the update cannot be installed right now.
     *
     * @return array<int,string>
     */
    public function problems(?array $manifest = null): array
    {
        $manifest ??= $this->available();
        $problems = [];

        if (! $this->enabled()) {
            $problems[] = 'Updates are turned off for this site (cms.updates.enabled / CMS_DISALLOW_FILE_MODS).';
        }
        if (! ReleaseSignature::available()) {
            $problems[] = 'The PHP sodium extension is missing, so update signatures can’t be verified.';
        }
        if (! class_exists(\ZipArchive::class)) {
            $problems[] = 'The PHP zip extension is missing.';
        }
        if (! $this->publicKeys()) {
            $problems[] = 'No update signing key is configured (cms.updates.public_keys).';
        }
        if ($manifest) {
            if (! empty($manifest['requires_php']) && version_compare(PHP_VERSION, $manifest['requires_php'], '<')) {
                $problems[] = "Version {$manifest['version']} needs PHP {$manifest['requires_php']} or newer; this server runs PHP ".PHP_VERSION.'.';
            }
            if (! empty($manifest['requires_from']) && version_compare($this->currentVersion(), $manifest['requires_from'], '<')) {
                $problems[] = "Version {$manifest['version']} can only be installed over {$manifest['requires_from']} or newer. Update to an intermediate version first.";
            }
        }
        $problems = array_merge($problems, $this->updater()->problems((int) ($manifest['size'] ?? 0)));

        return array_values(Hook::process('core:update_problems', $problems, $manifest));
    }

    /* ------------------------------------------------------------ install */

    /**
     * Download, verify and install the available release. Returns the
     * one-time token that finish() needs (call it from a new request).
     */
    public function install(): string
    {
        $manifest = $this->available() ?? throw new RuntimeException('There is no update to install. Check for updates first.');
        if ($problems = $this->problems($manifest)) {
            throw new RuntimeException(implode(' ', $problems));
        }

        @set_time_limit(0);
        @ignore_user_abort(true);
        $this->log = [];
        CoreUpdater::ensureDirectory($this->dir());

        $lock = fopen($this->dir('.lock'), 'c');
        if (! $lock || ! flock($lock, LOCK_EX | LOCK_NB)) {
            throw new RuntimeException('Another update is already running.');
        }

        $from = $this->currentVersion();
        $to = $manifest['version'];
        $zip = $this->dir('boholwebcms-'.$to.'.zip');
        $work = $this->dir('work');
        $backup = $this->dir('backup-'.$from);
        $updater = $this->updater();

        try {
            Hook::trigger('core:updating', $from, $to, $manifest);

            $this->step('Downloading '.$manifest['download'], fn () => $this->download($manifest, $zip));
            try {
                $this->step('Verifying checksum and signature', fn () => $this->verify($manifest, $zip));
            } catch (RuntimeException $e) {
                // The cached release info may be older than the file on the server
                // (the release was rebuilt): read the feed again and retry once.
                $fresh = $this->check(true)['error'] === null ? $this->available() : null;
                if (! $fresh || $fresh['sha256'] === $manifest['sha256'] || $fresh['version'] !== $manifest['version']) {
                    throw $e;
                }
                $manifest = $fresh;
                $this->step('Downloading again (the release was updated) '.$manifest['download'], fn () => $this->download($manifest, $zip));
                $this->step('Verifying checksum and signature', fn () => $this->verify($manifest, $zip));
            }
            $root = $this->step('Unpacking the update', fn () => $updater->extract($zip, $work));
            $this->step('Checking the package', fn () => $updater->validate($root, $to));

            $this->maintenance(true);
            CoreUpdater::deleteDirectory($backup);
            $this->step('Replacing core files', fn () => $updater->swap($root, $backup));

            $token = Str::random(40);
            file_put_contents($this->dir('pending.json'), json_encode([
                'from' => $from, 'to' => $to, 'token' => hash('sha256', $token), 'backup' => $backup, 'at' => time(),
            ]));
            $this->cleanup($zip, $work);

            return $token;
        } catch (Throwable $e) {
            $this->maintenance(false);
            $this->cleanup($zip, $work);
            Hook::trigger('core:update_failed', $from, $to, $e);
            throw $e instanceof RuntimeException ? $e : new RuntimeException($e->getMessage(), 0, $e);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function pending(): ?array
    {
        $file = $this->dir('pending.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) ? $data : null;
    }

    /**
     * Second half of an update, run with the new code: database migrations,
     * caches, hooks. $token comes from install(); pass null from the CLI or
     * an admin "finish update" action that is already authorised.
     *
     * @return array{from:string,to:string}
     */
    public function finish(?string $token): array
    {
        $pending = $this->pending() ?? throw new RuntimeException('There is no update waiting to be finished.');
        if ($token !== null && ! hash_equals($pending['token'], hash('sha256', $token))) {
            throw new RuntimeException('Invalid update token.');
        }

        @set_time_limit(0);
        try {
            Artisan::call('migrate', ['--force' => true]);
            foreach (['view:clear', 'route:clear', 'config:clear', 'cache:clear'] as $command) {
                try {
                    Artisan::call($command);
                } catch (Throwable) {
                    // A cache store that can't be cleared shouldn't block the update.
                }
            }
        } finally {
            @unlink($this->dir('pending.json'));
            $this->maintenance(false);
        }

        // Keep only the backup of the version we just left.
        foreach (glob($this->dir('backup-*')) ?: [] as $dir) {
            if ($dir !== $pending['backup']) {
                CoreUpdater::deleteDirectory($dir);
            }
        }
        // Bring the official extensions and templates up to the versions shipped with this release.
        $packages = [];
        try {
            $packages = app(\App\Cms\Extensions\BundledPackages::class)->refresh();
        } catch (Throwable $e) {
            report($e);
        }

        Setting::set(self::STATE_OPTION, ['checked_at' => 0, 'manifest' => null, 'error' => null], false);
        Setting::set('core_update_last', ['from' => $pending['from'], 'to' => $pending['to'], 'at' => time(), 'packages' => $packages], false);

        Hook::trigger('core:updated', $pending['from'], $pending['to']);

        return ['from' => $pending['from'], 'to' => $pending['to'], 'packages' => $packages];
    }

    /**
     * Emergency undo: put back the files of the version before the last
     * update (from storage/app/updates/backup-<version>). Database changes
     * made by the new version's migrations are NOT reverted.
     */
    public function rollback(): string
    {
        $backups = glob($this->dir('backup-*')) ?: [];
        usort($backups, fn ($a, $b) => filemtime($b) <=> filemtime($a));
        $backup = $backups[0] ?? throw new RuntimeException('No backup of a previous version was found.');
        $journal = json_decode((string) @file_get_contents($backup.'/.journal.json'), true);
        if (! is_array($journal)) {
            throw new RuntimeException('The backup in '.$backup.' has no journal and can’t be restored automatically.');
        }

        $this->updater()->rollback($journal, $backup);
        @unlink($this->dir('pending.json'));
        $this->maintenance(false);
        CoreUpdater::deleteDirectory($backup);
        Setting::set(self::STATE_OPTION, ['checked_at' => 0, 'manifest' => null, 'error' => null], false);

        return substr(basename($backup), strlen('backup-'));
    }

    public function log(): array
    {
        return $this->log;
    }

    /* ------------------------------------------------------- maintenance */

    public function maintenanceFile(): string
    {
        return $this->dir('.maintenance');
    }

    public function maintenance(bool $on): void
    {
        if ($on) {
            CoreUpdater::ensureDirectory($this->dir());
            file_put_contents($this->maintenanceFile(), (string) time());
        } else {
            @unlink($this->maintenanceFile());
        }
    }

    /** Front-end is paused while files are swapped (auto-expires after 10 min). */
    public static function inMaintenance(): bool
    {
        $file = storage_path('app/updates/.maintenance');

        return is_file($file) && time() - (int) @filemtime($file) < 600;
    }

    /* ------------------------------------------------------------ helpers */

    protected function download(array $manifest, string $target): void
    {
        $this->assertSafeUrl($manifest['download'], 'download');
        @unlink($target);
        $response = $this->http(300)->sink($target)->get($manifest['download']);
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

    protected function verify(array $manifest, string $zip): void
    {
        $hash = hash_file('sha256', $zip);
        if (! hash_equals(strtolower($manifest['sha256']), $hash)) {
            throw new RuntimeException(static::mismatchMessage($manifest, $zip, $hash));
        }
        if (! ReleaseSignature::verify($manifest['version'], $hash, $manifest['signature'], $this->publicKeys())) {
            throw new RuntimeException('The update’s signature is not valid. It was not installed, to keep your site safe.');
        }
    }

    /** A checksum error that says what to do about it. */
    public static function mismatchMessage(array $info, string $file, string $hash): string
    {
        $size = (int) @filesize($file);
        $expected = (int) ($info['size'] ?? 0);
        $head = (string) @file_get_contents($file, false, null, 0, 512);
        $why = ! str_starts_with($head, "PK")
            ? 'The update server sent something that is not a zip file'.(preg_match('/<(html|!doctype|head|body)/i', $head) ? ' (a web page — e.g. a firewall, bot protection, a redirect or an error page)' : '').', '.number_format($size).' bytes.'
            : ($expected > 0 && $size !== $expected
            ? sprintf('It is %s bytes instead of %s — the file on the update server is incomplete or was uploaded in text (ASCII) mode instead of binary.', number_format($size), number_format($expected))
            : 'The file on the update server is not the one its release information describes (it was rebuilt or replaced after latest.json was made).');

        return 'The downloaded file is corrupted or was modified (checksum mismatch: expected '.substr((string) $info['sha256'], 0, 12).'…, got '.substr($hash, 0, 12).'…). '
            .$why.' Nothing was changed on this site. The publisher can check the release with `php tools/release.php verify --url=<feed URL>`.';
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

    protected function cleanup(string $zip, string $work): void
    {
        @unlink($zip);
        CoreUpdater::deleteDirectory($work);
    }

    public function http(int $timeout)
    {
        $args = Hook::process('core:update_http', ['timeout' => $timeout, 'connect_timeout' => 10]);

        return Http::timeout($args['timeout'])
            ->connectTimeout($args['connect_timeout'])
            ->withUserAgent(config('cms.name').'/'.$this->currentVersion().'; '.url('/'));
    }

    public function assertSafeUrl(string $url, string $what): void
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');
        $local = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($scheme !== 'https' && ! ($scheme === 'http' && ($local || config('cms.updates.allow_http')))) {
            throw new RuntimeException("The update {$what} URL must use https:// ({$url}).");
        }
    }

    /** Validate the feed and resolve a relative download URL. */
    public function normalizeManifest(array $data, string $feedUrl): array
    {
        foreach (['version', 'download', 'sha256', 'signature'] as $key) {
            if (empty($data[$key]) || ! is_string($data[$key])) {
                throw new RuntimeException("The release feed is missing \"{$key}\".");
            }
        }
        if (! preg_match('/^\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?$/', $data['version'])) {
            throw new RuntimeException('The release feed has an invalid version number.');
        }
        if (! preg_match('/^[a-f0-9]{64}$/i', $data['sha256'])) {
            throw new RuntimeException('The release feed has an invalid checksum.');
        }

        $download = $data['download'];
        if (! preg_match('#^https?://#i', $download)) {
            $download = preg_replace('#[^/]*$#', '', $feedUrl).ltrim($download, '/');
        }

        return [
            'name' => (string) ($data['name'] ?? config('cms.name')),
            'version' => $data['version'],
            'released' => (string) ($data['released'] ?? ''),
            'download' => $download,
            'size' => (int) ($data['size'] ?? 0),
            'sha256' => strtolower($data['sha256']),
            'signature' => $data['signature'],
            'requires_php' => (string) ($data['requires_php'] ?? ''),
            'requires_from' => (string) ($data['requires_from'] ?? ''),
            'changelog' => mb_substr((string) ($data['changelog'] ?? ''), 0, 20000),
            'info_url' => (string) ($data['info_url'] ?? ''),
        ];
    }
}
