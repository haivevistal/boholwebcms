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
 * Serves uploaded media from storage/app/public when the web server can't (2.20.4).
 *
 * Normally public/storage is a link to storage/app/public and the web server sends the file without reaching PHP.
 * When that link is missing or points somewhere else — common on local installs (Windows, Laragon, XAMPP, a site
 * copied or unzipped from another machine) — every upload showed as a broken image. This route only runs in that
 * case, so working sites are unaffected.
 */
class MediaFileController extends Controller
{
    /** Never served, even if such a file ends up in the folder. */
    protected const BLOCKED = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'phps', 'cgi', 'pl', 'py', 'sh', 'asp', 'aspx', 'jsp', 'htaccess', 'htpasswd', 'ini', 'env'];

    public function show(string $path): BinaryFileResponse
    {
        $root = realpath(storage_path('app/public'));
        $file = $root ? realpath($root.DIRECTORY_SEPARATOR.str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path)) : false;

        abort_unless($file && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        $name = strtolower(basename($file));
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        abort_if(str_starts_with($name, '.') || in_array($ext, self::BLOCKED, true), 404);

        $headers = [
            'Cache-Control' => 'public, max-age=31536000',
            'X-Content-Type-Options' => 'nosniff',
        ];
        // An SVG opened directly can't run scripts on this site.
        if ($ext === 'svg') {
            $headers['Content-Type'] = 'image/svg+xml';
            $headers['Content-Security-Policy'] = "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox";
        }

        return response()->file($file, $headers);
    }
}
