<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Security;

use App\Sdk\Hook;

/**
 * Known security problems in the PHP and Laravel versions a site runs on, for System Status and Site Audit.
 *
 * Each advisory says which versions are fixed per branch ('8.3' => '8.3.36'); a version below the fix on its branch, or a
 * branch the list doesn't name (older ones), is affected. Extensions add advisories with the `security:advisories`
 * modifier.
 */
final class Advisories
{
    /** @return list<array{id: string, product: string, title: string, cves: list<string>, fixed: array<string, string>, unsupported_below: string, url: string, summary: string}> */
    public static function all(): array
    {
        return (array) Hook::process('security:advisories', [
            [
                'id' => 'php-2026-10',
                'product' => 'php',
                'title' => 'PHP remote code execution (“PHP2Shell”, October 2026)',
                'cves' => ['CVE-2026-109618', 'CVE-2026-109619'],
                'fixed' => ['8.2' => '8.2.35', '8.3' => '8.3.36', '8.4' => '8.4.27', '8.5' => '8.5.12'],
                'unsupported_below' => '8.2',
                'url' => 'https://thephp.foundation/blog/2026/10/21/todays-php-security-release-and-how-were-strengthening-php-security/',
                'summary' => 'Two memory-safety bugs let an attacker run code on the server with crafted requests that run PHP out of memory or into a fatal error — before your site’s own code runs. PHP-FPM, Apache mod_php, php-cgi and LiteSpeed are all affected; mod_php is the easiest to attack.',
            ],
            [
                'id' => 'laravel-2026-10',
                'product' => 'laravel',
                'title' => 'Laravel token-guard login bypass and data deletion (October 2026)',
                'cves' => ['CVE-2026-114509', 'CVE-2026-114508'],
                'fixed' => ['12' => '12.68.0', '13' => '13.29.0'],
                'unsupported_below' => '12',
                'url' => 'https://github.com/laravel/framework/security/advisories',
                'summary' => 'Laravel’s built-in “token” guard can be bypassed on MySQL/MariaDB, and relationship inclusion on some read-only API endpoints can empty a table. BoholwebCMS doesn’t use either feature, but extensions might — update the framework anyway.',
            ],
        ]);
    }

    /** The advisories that apply to a version of a product (php | laravel). */
    public static function affecting(string $product, string $version): array
    {
        $out = [];
        foreach (self::all() as $a) {
            if (($a['product'] ?? '') === $product && self::isAffected($version, (array) $a['fixed'], (string) ($a['unsupported_below'] ?? ''))) {
                $out[] = $a;
            }
        }

        return $out;
    }

    /** Below the fixed version on its branch, or on a branch older than any the advisory lists. */
    public static function isAffected(string $version, array $fixed, string $unsupportedBelow = ''): bool
    {
        $version = (string) preg_replace('/[^0-9.].*$/', '', $version);
        if ($version === '') {
            return false;
        }
        if ($unsupportedBelow !== '' && version_compare($version, $unsupportedBelow, '<')) {
            return true;
        }
        // The longest branch key that the version starts with: "8.3" for 8.3.10, "12" for 12.40.1.
        uksort($fixed, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        foreach ($fixed as $branch => $fix) {
            $branch = (string) $branch;
            if ($version === $branch || str_starts_with($version, $branch.'.')) {
                return version_compare($version, (string) $fix, '<');
            }
        }

        return false; // a newer branch than the advisory lists
    }

    /** The fix for this version's branch ("8.3.36"), or the lowest listed fix. */
    public static function fixFor(array $advisory, string $version): string
    {
        $fixed = (array) $advisory['fixed'];
        uksort($fixed, fn ($a, $b) => strlen((string) $b) <=> strlen((string) $a));
        foreach ($fixed as $branch => $fix) {
            if ($version === (string) $branch || str_starts_with($version, $branch.'.')) {
                return (string) $fix;
            }
        }

        return (string) (array_values($fixed)[0] ?? '');
    }

    /**
     * Server settings that make the October 2026 PHP bugs easier to reach, with what to change.
     *
     * @param  array<string, string|false>  $ini  ini values (defaults to the running PHP's)
     * @return list<string>
     */
    public static function phpHardening(?array $ini = null, string $version = PHP_VERSION, string $sapi = PHP_SAPI): array
    {
        $get = fn (string $k) => $ini !== null ? ($ini[$k] ?? false) : ini_get($k);
        $on = fn ($v) => in_array(strtolower(trim((string) $v)), ['1', 'on', 'yes', 'true'], true);
        $tips = [];
        if ($on($get('session.upload_progress.enabled'))) {
            $tips[] = 'Turn off <code>session.upload_progress.enabled</code> (set it to 0 in php.ini or the PHP-FPM pool — not in .user.ini — and restart PHP). BoholwebCMS doesn’t use it.';
        }
        if (version_compare($version, '8.5', '>=') && $on($get('fatal_error_backtraces'))) {
            $tips[] = 'Set <code>fatal_error_backtraces = 0</code> in php.ini or the PHP-FPM pool and restart PHP.';
        }
        $post = \App\Cms\Support\Uploads::bytes((string) $get('post_max_size'));
        if ($post === 0 || $post > 64 * 1024 * 1024) {
            $tips[] = 'Lower <code>post_max_size</code> to what your uploads need (for example 32M, with <code>upload_max_filesize</code> a little lower). Huge request bodies are how these bugs are reached.';
        }
        if ($sapi === 'apache2handler') {
            $tips[] = 'This site runs PHP as an Apache module (mod_php), the easiest setup to attack. Ask your host to switch to PHP-FPM.';
        }

        return $tips;
    }
}
