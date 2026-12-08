<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Sdk\Account;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Route middleware:  ->middleware('permission:settings.manage')
 * Several permissions separated by "|" mean "any of".
 */
class RequirePermission
{
    public function handle(Request $request, Closure $next, string $permissions): Response
    {
        foreach (explode('|', $permissions) as $permission) {
            if (Account::can($permission)) {
                return $next($request);
            }
        }

        abort(403, 'You don’t have permission to open this page.');
    }
}
