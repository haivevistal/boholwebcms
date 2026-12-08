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
use RuntimeException;
use Throwable;

/**
 * Keys that may sign extension and template packages in the directory (not core updates).
 *
 * The directory on boholwebcms.com signs approved packages with its own key, so the release key that signs core
 * updates can stay offline. Sites learn which directory keys to trust from directory-keys.json — a list that is
 * itself signed with the release key (php tools/release.php directory-key <public key>):
 *
 *   {"keys": ["base64…"], "issued": "2026-10-09", "signature": "base64…"}
 *
 * The signed message is ReleaseSignature::message('directory-keys', sha256(json_encode(keys))). The list is
 * fetched at most once a day (or when a package signature doesn't match), and CMS_DIRECTORY_PUBLIC_KEYS adds keys.
 */
class DirectoryKeys
{
    public const CACHE_OPTION = 'directory_keys_cache';

    public const SIGNED_VERSION = 'directory-keys';

    public function __construct(protected UpdateManager $core)
    {
    }

    /** Message signed for a key list (shared with tools/release.php). */
    public static function digest(array $keys): string
    {
        return hash('sha256', (string) json_encode(array_values($keys), JSON_UNESCAPED_SLASHES));
    }

    /**
     * Check a directory-keys.json document against the release keys.
     *
     * @return list<string> the keys, or [] when the document isn't valid or isn't signed by a release key
     */
    public static function fromDocument(mixed $doc, array $releaseKeys): array
    {
        if (! is_array($doc) || ! is_array($doc['keys'] ?? null) || ! is_string($doc['signature'] ?? null)) {
            return [];
        }
        $keys = array_values(array_filter($doc['keys'], fn ($k) => is_string($k) && strlen((string) base64_decode($k, true)) === 32));
        if (! $keys || count($keys) !== count($doc['keys'])) {
            return [];
        }
        try {
            return ReleaseSignature::verify(self::SIGNED_VERSION, self::digest($keys), $doc['signature'], $releaseKeys) ? $keys : [];
        } catch (Throwable) {
            return [];
        }
    }

    public function url(): string
    {
        return (string) Hook::process('directory:keys_url', (string) config('cms.directory.keys_url', 'https://boholwebcms.com/versions/directory-keys.json'));
    }

    /** @return list<string> */
    public function keys(bool $refresh = false): array
    {
        $configured = array_values(array_filter(array_map('trim', (array) config('cms.directory.public_keys', []))));
        $cache = $this->cache();
        $stale = time() - (int) ($cache['fetched_at'] ?? 0) > 86400;
        if (($refresh || $stale) && $this->url() !== '') {
            try {
                $cache = ['keys' => $this->fetch(), 'fetched_at' => time()];
            } catch (Throwable) {
                // Keep the last good list; try again in an hour.
                $cache = ['keys' => (array) ($cache['keys'] ?? []), 'fetched_at' => time() - 86400 + 3600];
            }
            $this->store($cache);
        }

        return array_values(array_unique(array_merge($configured, (array) ($cache['keys'] ?? []))));
    }

    /** The cached list (best effort: a settings problem never breaks a signature check). */
    protected function cache(): array
    {
        try {
            return (array) Setting::get(self::CACHE_OPTION, []);
        } catch (Throwable) {
            return [];
        }
    }

    protected function store(array $cache): void
    {
        try {
            Setting::set(self::CACHE_OPTION, $cache, false);
        } catch (Throwable) {
        }
    }

    /** @return list<string> */
    protected function fetch(): array
    {
        $url = $this->url();
        $this->core->assertSafeUrl($url, 'feed');
        $response = $this->core->http(10)->acceptJson()->get($url);
        if ($response->status() === 404) {
            return [];
        }
        if (! $response->successful()) {
            throw new RuntimeException("HTTP {$response->status()}");
        }

        return self::fromDocument($response->json(), $this->core->publicKeys());
    }

    /** Does a release key or a trusted directory key sign this package? */
    public function verifyPackage(string $type, string $slug, string $version, string $sha256, string $signature): bool
    {
        $message = ReleaseSignature::packageVersion($type, $slug, $version);
        if ($signature === '') {
            return false;
        }
        if (ReleaseSignature::verify($message, $sha256, $signature, $this->core->publicKeys())) {
            return true;
        }
        foreach ([false, true] as $refresh) {
            try {
                $keys = $this->keys($refresh);
            } catch (Throwable) {
                $keys = [];
            }
            if ($keys && ReleaseSignature::verify($message, $sha256, $signature, $keys)) {
                return true;
            }
        }

        return false;
    }
}
