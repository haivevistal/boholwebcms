<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Sdk\Hook;
use App\Sdk\Site;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers for every response. Filterable with
 * "http:security_headers" (e.g. to add a Content-Security-Policy that matches
 * the extensions and templates you use).
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'SAMEORIGIN',          // blocks click-jacking; the Customizer preview is same-origin
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), interest-cohort=()',
        ];

        if ($request->isSecure() && app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        if ($request->is('admin', 'admin/*', 'login', 'install', 'install/*')) {
            $headers['Cache-Control'] = 'no-store, private';
        }

        if (Site::installed()) {
            $headers = Hook::process('http:security_headers', $headers, $request);
        }

        foreach ($headers as $name => $value) {
            if ($value !== null && ! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
