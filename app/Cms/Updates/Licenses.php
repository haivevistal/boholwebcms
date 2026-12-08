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
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Throwable;

/**
 * License keys for paid extensions and templates.
 *
 * A paid package in the directory has no public download. The site sends its license key to the license server
 * (the License Manager extension on boholwebcms.com), which checks the key and the number of sites it is used on
 * and answers with a download link that works for a few minutes. The downloaded zip is then checked like every
 * other package (sha256 + release signature), so the license server never has to be trusted with code.
 *
 * Keys are stored encrypted (APP_KEY) in the `package_licenses` setting, keyed "extension:slug" / "template:slug".
 * Paid extensions can check their own license: App\Sdk\License::valid('my-extension').
 *
 * Hooks: modifier licenses:server ($url, $type, $slug); events license:activated, license:deactivated, license:checked.
 */
class Licenses
{
    public const OPTION = 'package_licenses';

    public function __construct(protected ?UpdateManager $core = null)
    {
        $this->core ??= app(UpdateManager::class);
    }

    public function server(string $type = '', string $slug = '', ?array $entry = null): string
    {
        $url = (string) ($entry['license_server'] ?? '') ?: (string) config('cms.licenses.server', 'https://boholwebcms.com/api/license-manager/v1');

        return rtrim((string) Hook::process('licenses:server', $url, $type, $slug), '/');
    }

    /** @return array<string, array{key:string,status:string,expires_at:?string,sites:?array,checked_at:int,message:?string,customer:?string}> */
    protected function all(): array
    {
        $stored = Setting::get(self::OPTION, []);

        return is_array($stored) ? $stored : [];
    }

    protected function save(array $all): void
    {
        Setting::set(self::OPTION, $all, false);
    }

    public function get(string $type, string $slug): ?array
    {
        $row = $this->all()[$type.':'.$slug] ?? null;
        if (! is_array($row)) {
            return null;
        }
        try {
            $row['key'] = Crypt::decryptString((string) $row['key']);
        } catch (DecryptException) {
            $row['key'] = '';
            $row['status'] = 'invalid';
            $row['message'] = 'The saved key can’t be read (the site’s APP_KEY changed). Enter it again.';
        }

        return $row;
    }

    public function key(string $type, string $slug): string
    {
        return (string) ($this->get($type, $slug)['key'] ?? '');
    }

    public function valid(string $type, string $slug): bool
    {
        $row = $this->get($type, $slug);
        if (! $row || $row['key'] === '' || $row['status'] !== 'active') {
            return false;
        }
        if (! empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
            return false;
        }

        return true;
    }

    /** What the screens may show — never the key itself. */
    public function forScreen(string $type, string $slug): ?array
    {
        $row = $this->get($type, $slug);
        if (! $row) {
            return null;
        }

        return [
            'hint' => $row['key'] !== '' ? substr($row['key'], 0, 6).'…'.substr($row['key'], -4) : '',
            'status' => $row['status'],
            'valid' => $this->valid($type, $slug),
            'expires_at' => $row['expires_at'] ?? null,
            'sites' => $row['sites'] ?? null,
            'customer' => $row['customer'] ?? null,
            'message' => $row['message'] ?? null,
            'checked_at' => ! empty($row['checked_at']) ? date(DATE_ATOM, (int) $row['checked_at']) : null,
        ];
    }

    /** Activate a key for this site and remember it. */
    public function activate(string $type, string $slug, string $key): array
    {
        $key = trim($key);
        if (! preg_match('/^[A-Za-z0-9-]{12,80}$/', $key)) {
            throw new RuntimeException('That doesn’t look like a license key.');
        }
        $res = $this->call('activate', $type, $slug, $key);
        $all = $this->all();
        $all[$type.':'.$slug] = [
            'key' => Crypt::encryptString($key),
            'status' => (string) ($res['status'] ?? 'active'),
            'expires_at' => $res['expires_at'] ?? null,
            'sites' => isset($res['sites']) && is_array($res['sites']) ? $res['sites'] : null,
            'customer' => isset($res['customer']) ? mb_substr((string) $res['customer'], 0, 120) : null,
            'message' => null,
            'checked_at' => time(),
        ];
        $this->save($all);
        Hook::trigger('license:activated', $type, $slug);

        return $this->forScreen($type, $slug);
    }

    /** Free this site's slot on the key (the key can then be used on another site) and forget it here. */
    public function deactivate(string $type, string $slug): void
    {
        $key = $this->key($type, $slug);
        if ($key !== '') {
            try {
                $this->call('deactivate', $type, $slug, $key);
            } catch (Throwable $e) {
                report($e); // forget it locally anyway
            }
        }
        $all = $this->all();
        unset($all[$type.':'.$slug]);
        $this->save($all);
        Hook::trigger('license:deactivated', $type, $slug);
    }

    /** Re-check every saved key (daily, from cron:daily). */
    public function checkAll(): void
    {
        $all = $this->all();
        foreach (array_keys($all) as $id) {
            [$type, $slug] = explode(':', $id, 2) + [1 => ''];
            $key = $this->key($type, $slug);
            if ($key === '') {
                continue;
            }
            try {
                $res = $this->call('check', $type, $slug, $key);
                $all[$id]['status'] = (string) ($res['status'] ?? 'invalid');
                $all[$id]['expires_at'] = $res['expires_at'] ?? null;
                $all[$id]['sites'] = isset($res['sites']) && is_array($res['sites']) ? $res['sites'] : null;
                $all[$id]['message'] = null;
            } catch (LicenseRejected $e) {
                $all[$id]['status'] = $e->status;
                $all[$id]['message'] = $e->getMessage();
            } catch (Throwable $e) {
                // Server unreachable: keep the last known status (don't lock people out over a network blip).
                $all[$id]['message'] = 'Could not reach the license server: '.$e->getMessage();
            }
            $all[$id]['checked_at'] = time();
        }
        $this->save($all);
        Hook::trigger('license:checked', array_keys($all));
    }

    /** A short-lived download link for a paid package version, from the license server. */
    public function downloadUrl(string $type, string $slug, string $version, ?array $entry = null): string
    {
        $key = $this->key($type, $slug);
        if ($key === '') {
            throw new RuntimeException('This is a paid '.$type.'. Enter your license key first.');
        }
        $res = $this->call('download', $type, $slug, $key, ['version' => $version], $entry);
        $url = (string) ($res['url'] ?? '');
        if (! preg_match('#^https://#i', $url) && ! (config('cms.updates.allow_http') && preg_match('#^http://#i', $url))) {
            throw new RuntimeException('The license server did not return a download link.');
        }

        return $url;
    }

    /** POST to the license server. Throws LicenseRejected with the server's reason when the key is not accepted. */
    protected function call(string $action, string $type, string $slug, string $key, array $extra = [], ?array $entry = null): array
    {
        $url = $this->server($type, $slug, $entry).'/'.$action;
        $this->core->assertSafeUrl($url, 'license server');
        $response = $this->core->http(20)->acceptJson()->asJson()->post($url, $extra + [
            'product' => $type.':'.$slug,
            'key' => $key,
            'site' => (string) config('app.url'),
            'site_name' => (string) Setting::get('site_title', ''),
            'cms_version' => (string) config('cms.version'),
        ]);
        $json = $response->json();
        $json = is_array($json) ? $json : [];
        if ($response->successful() && ($json['ok'] ?? false)) {
            return $json;
        }
        $message = (string) ($json['message'] ?? $json['error']['message'] ?? ('The license server answered with HTTP '.$response->status().'.'));
        if (in_array($response->status(), [400, 402, 403, 404, 409, 410, 422], true) || isset($json['status'])) {
            throw new LicenseRejected($message, (string) ($json['status'] ?? 'invalid'));
        }

        throw new RuntimeException($message);
    }
}
