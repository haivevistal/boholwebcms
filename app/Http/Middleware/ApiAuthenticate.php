<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Cms\Api\ApiKeys;
use App\Cms\Api\RestError;
use App\Sdk\Hook;
use App\Sdk\Site;
use Closure;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Every /api request: CORS, then who is asking.
 *
 *  - Authorization: Bearer <API key>  or  Basic username:<API key>
 *  - or the admin's login cookie — then writes need the X-CSRF-TOKEN / X-XSRF-TOKEN header
 *    so other sites can't act for a logged-in user.
 *  - otherwise anonymous: public data only.
 */
class ApiAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('cms.api.enabled', true) || ! Site::installed()) {
            return (new RestError('api_disabled', 'The REST API is disabled on this site.', 404))->toResponse();
        }
        app()->instance('cms.rest_request', true);

        if ($request->isMethod('OPTIONS')) {
            return $this->cors($request, response('', 204));
        }

        $error = $this->authenticate($request);
        $response = $error ? $error->toResponse() : $next($request);

        return $this->cors($request, $response);
    }

    protected function authenticate(Request $request): ?RestError
    {
        $header = (string) $request->header('Authorization', '');
        $keys = app(ApiKeys::class);

        if (preg_match('/^(Bearer|Basic)\s+(.+)$/i', $header, $m)) {
            $login = null;
            $key = trim($m[2]);
            if (strcasecmp($m[1], 'Basic') === 0) {
                $decoded = base64_decode($key, true);
                if ($decoded === false || ! str_contains($decoded, ':')) {
                    return new RestError('invalid_authorization', __('Malformed Basic authorization header.'), 401);
                }
                [$login, $key] = explode(':', $decoded, 2);
            }
            $record = $keys->verify($key, $login);
            if (! $record) {
                Hook::trigger('api_key:rejected', $request);

                return new RestError('invalid_api_key', __('The API key is not valid.'), 401);
            }
            if ($keys->isReadOnly($record) && $this->isWrite($request)) {
                return new RestError('read_only_key', __('This API key is read-only.'), 403);
            }
            Auth::guard('web')->setUser($record->user);
            app()->instance('cms.api_key', $record);
            $keys->touch($record, $request->ip());
            Hook::trigger('api_key:authenticated', $record->user, $record);

            return null;
        }

        // Login cookie: writes need the CSRF token (reads are fine).
        if (Auth::guard('web')->check() && ! $request->isMethodSafe() && ! $this->validCsrf($request)) {
            Auth::guard('web')->forgetUser();
        }

        return null;
    }

    /** Does this request change something? (REST: any unsafe method. GraphQL decides per operation.) */
    protected function isWrite(Request $request): bool
    {
        return ! $request->isMethodSafe();
    }

    protected function validCsrf(Request $request): bool
    {
        $session = $request->hasSession() ? (string) $request->session()->token() : '';
        if ($session === '') {
            return false;
        }
        $token = (string) $request->header('X-CSRF-TOKEN', '');
        if ($token === '' && ($xsrf = $request->header('X-XSRF-TOKEN'))) {
            try {
                $token = CookieValuePrefix::remove(app('encrypter')->decrypt($xsrf, false));
            } catch (Throwable) {
                $token = '';
            }
        }

        return $token !== '' && hash_equals($session, $token);
    }

    protected function cors(Request $request, Response $response): Response
    {
        $origin = (string) $request->headers->get('Origin', '');
        $allowed = array_filter(array_map('trim', explode(',', (string) config('cms.api.cors_origins', ''))));
        $allowed = (array) Hook::process('api:cors_origins', $allowed, $request);
        if ($origin !== '' && (in_array('*', $allowed, true) || in_array(rtrim($origin, '/'), array_map(fn ($o) => rtrim($o, '/'), $allowed), true))) {
            $response->headers->set('Access-Control-Allow-Origin', in_array('*', $allowed, true) ? '*' : $origin);
            $response->headers->set('Vary', 'Origin', false);
            $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE, OPTIONS');
            $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, Content-Disposition, X-CSRF-TOKEN, X-XSRF-TOKEN, X-Requested-With');
            $response->headers->set('Access-Control-Expose-Headers', 'X-Total-Count, X-Total-Pages, Link');
            $response->headers->set('Access-Control-Max-Age', '600');
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
