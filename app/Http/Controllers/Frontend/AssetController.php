<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves public files from content/extensions and content/templates
 * . Only allow-listed extensions are served,
 * so PHP sources and config files are never exposed.
 */
class AssetController extends Controller
{
    protected const MIME = [
        'js' => 'text/javascript', 'mjs' => 'text/javascript', 'css' => 'text/css', 'map' => 'application/json',
        'json' => 'application/json', 'svg' => 'image/svg+xml', 'png' => 'image/png', 'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'webp' => 'image/webp', 'avif' => 'image/avif', 'ico' => 'image/x-icon',
        'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf', 'eot' => 'application/vnd.ms-fontobject',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mp3' => 'audio/mpeg', 'txt' => 'text/plain',
    ];

    public function show(string $type, string $path): BinaryFileResponse
    {
        $root = realpath($type === 'extensions' ? config('cms.extensions_path') : config('cms.templates_path'));
        $file = $root ? realpath($root.'/'.$path) : false;

        abort_unless($file && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        abort_unless(in_array($ext, config('cms.public_asset_extensions', []), true), 404);

        // Never expose package manifests that may contain private info.
        abort_if(in_array(basename($file), ['composer.json', 'package.json', 'package-lock.json'], true), 404);

        $type = self::MIME[$ext] ?? 'application/octet-stream';
        // Text files are UTF-8: without the charset, a browser opening one directly shows "—" as "â€”" (2.18.1).
        if (str_starts_with($type, 'text/') || in_array($ext, ['json', 'map', 'svg'], true)) {
            $type .= '; charset=utf-8';
        }

        $headers = [
            'Content-Type' => $type,
            'Cache-Control' => 'public, max-age=31536000',
            'X-Content-Type-Options' => 'nosniff',
        ];
        // An SVG opened directly can't run scripts on this site (2.21.1) — as for uploaded media.
        if ($ext === 'svg') {
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; font-src data:; sandbox";
        }

        return response()->file($file, $headers);
    }
}
