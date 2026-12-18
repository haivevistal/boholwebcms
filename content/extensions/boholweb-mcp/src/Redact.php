<?php
/** Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */

namespace BoholwebMcp;

/** Takes secrets and server paths out of text (logs, errors) before it leaves the site. */
final class Redact
{
    public static function path(string $path): string
    {
        $base = rtrim(base_path(), '/\\');

        return str_replace([$base.'/', $base.'\\', str_replace('\\', '/', $base).'/'], '', $path);
    }

    public static function text(string $s): string
    {
        $s = self::path($s);
        $s = preg_replace([
            '/\b(bwcms_|bwmcp[acr]_|sk-[a-z]*-?|sk_live_|sk_test_|rk_live_|pk_live_|ghp_|github_pat_|xox[a-z]-|AKIA|AIza|whsec_)[A-Za-z0-9_\-]{8,}/',
            '/\bBearer\s+[A-Za-z0-9._~+\/=\-]{8,}/i',
            '/\beyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]*/',
            '/((?:password|passwd|pwd|secret|api[_-]?key|access[_-]?token|refresh[_-]?token|client[_-]?secret|private[_-]?key|app[_-]?key|authorization)["\']?\s*(?:=>|[:=])\s*)(["\']?)[^\s"\',;)}\]]{3,}\2/i',
            '#\b([a-z][a-z0-9+]*://[^\s:/@]+):[^\s@/]+@#i',
            '/\$2[aby]\$\d{2}\$[.\/A-Za-z0-9]{53}/',
            '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?-----END [A-Z ]*PRIVATE KEY-----/s',
        ], ['[hidden]', 'Bearer [hidden]', '[hidden]', '$1[hidden]', '$1:[hidden]@', '[hidden]', '[hidden]'], $s) ?? '';

        return $s;
    }
}
