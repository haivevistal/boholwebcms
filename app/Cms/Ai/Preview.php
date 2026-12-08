<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai;

use App\Cms\Ai\Template\TemplateFiles;
use App\Sdk\Site;
use Illuminate\Http\Request;

/**
 * Signed links that show a draft template to the admin who asked for it (bwai_preview) or add the render probe to
 * the live site (bwai_probe). Nobody else ever sees a draft: the link is bound to the user, the template and a time limit.
 */
final class Preview
{
    public static function url(string $slug, string $path, int $userId, bool $probe = true): string
    {
        $exp = time() + (int) config('boholwebai.preview_ttl', 1800);
        $params = ['bwai_preview' => $slug, 'bwai_uid' => $userId, 'bwai_exp' => $exp];
        if ($probe) {
            $params['bwai_probe'] = 1;
        }
        $params['bwai_sig'] = self::sign($params);

        return self::join($path, $params);
    }

    /** Probe on the live site (after activation). */
    public static function probeUrl(string $path, int $userId): string
    {
        $params = ['bwai_probe' => 1, 'bwai_uid' => $userId, 'bwai_exp' => time() + 600];
        $params['bwai_sig'] = self::sign($params);

        return self::join($path, $params);
    }

    private static function join(string $path, array $params): string
    {
        $path = '/'.ltrim(preg_replace('#^https?://[^/]+#i', '', $path) ?: '/', '/');
        $base = rtrim(Site::url(), '/');

        return $base.$path.(str_contains($path, '?') ? '&' : '?').http_build_query($params);
    }

    private static function sign(array $params): string
    {
        ksort($params);

        return hash_hmac('sha256', 'bwai|'.http_build_query($params), (string) config('app.key'));
    }

    /** @return array{template:?string, probe:bool}|null  null when the request carries no valid signature */
    public static function fromRequest(Request $request, bool $checkUser = true): ?array
    {
        $sig = (string) $request->query('bwai_sig', '');
        if ($sig === '') {
            return null;
        }
        $params = array_filter([
            'bwai_preview' => $request->query('bwai_preview'),
            'bwai_uid' => $request->query('bwai_uid'),
            'bwai_exp' => $request->query('bwai_exp'),
            'bwai_probe' => $request->query('bwai_probe'),
        ], fn ($v) => $v !== null);
        if ((int) ($params['bwai_exp'] ?? 0) < time() || ! hash_equals(self::sign($params), $sig)) {
            return null;
        }
        // Bound to the admin who asked for it — and they must still be signed in and allowed.
        // (Early in the request the session isn't loaded yet; the front controller checks again with $checkUser.)
        if ($checkUser) {
            $user = $request->user();
            if (! $user || (int) $user->id !== (int) ($params['bwai_uid'] ?? -1) || ! Ai::canUse() || ! \App\Sdk\Account::can('templates.install')) {
                return null;
            }
        }
        $slug = isset($params['bwai_preview']) ? (string) $params['bwai_preview'] : null;
        if ($slug !== null && ! TemplateFiles::validSlug($slug)) {
            return null;
        }

        return ['template' => $slug, 'probe' => isset($params['bwai_probe'])];
    }
}
