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
use App\Sdk\I18n;
use App\Sdk\Site;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Chooses the interface language for the request: the user's language
 * (Profile → Language) in the admin, the site language (Configuration → General)
 * on the site. Dates follow it too.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        if (Site::installed()) {
            try {
                $locale = I18n::requestLocale();
                app()->setLocale($locale);
                Carbon::setLocale($locale);
                Hook::trigger('i18n:locale_set', $locale);
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $next($request);
    }
}
