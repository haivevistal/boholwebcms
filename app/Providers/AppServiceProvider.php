<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Vite;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // "cms_email": an address mail can reach (format, typos, throwaway inboxes, domain without mail) — 2.21.0
        \Illuminate\Support\Facades\Validator::extend('cms_email', function ($attribute, $value, $parameters, $validator) {
            $problem = is_string($value) ? \App\Cms\Security\EmailCheck::problem($value) : __('Enter a valid email address.');
            if ($problem) {
                $validator->setCustomMessages([$attribute.'.cms_email' => $problem]);

                return false;
            }

            return true;
        });
    }
}
