<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Cms\Updates\UpdateManager;
use App\Sdk\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * While core files are being replaced, visitors get a short "updating"
 * page (503 + Retry-After). The admin area and login keep working so the
 * update can finish. The flag expires on its own after 10 minutes.
 */
class UpdateMaintenance
{
    public function handle(Request $request, Closure $next): Response
    {
        if (UpdateManager::inMaintenance() && ! $request->is('admin', 'admin/*', 'login', 'logout')) {
            try {
                $name = e((string) Setting::get('site_title', config('app.name')));
            } catch (\Throwable) {
                $name = e((string) config('app.name'));
            }

            return response(
                '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
                .'<meta name="robots" content="noindex"><title>'.$name.' — updating</title>'
                .'<style>body{margin:0;min-height:100vh;display:grid;place-items:center;background:#f8fafc;color:#0f172a;font:16px/1.6 system-ui,-apple-system,"Segoe UI",sans-serif;padding:24px;text-align:center}p{color:#475569}</style></head>'
                .'<body><div><h1>We’re updating the site</h1><p>'.$name.' will be back in a minute. Please refresh the page shortly.</p></div></body></html>',
                503,
                ['Retry-After' => '60', 'Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store']
            );
        }

        return $next($request);
    }
}
