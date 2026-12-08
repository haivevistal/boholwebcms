<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Support\Facades\Schedule;

// Triggers the "cron:tick" event every minute (scheduled tasks run from it).
// Add `* * * * * php artisan schedule:run` to your server's crontab.
Schedule::call(function () {
    if (Site::installed()) {
        Hook::trigger('cron:tick');
    }
})->everyMinute()->name('cms-cron');

Schedule::call(function () {
    if (Site::installed()) {
        Hook::trigger('cron:hourly');
    }
})->hourly()->name('cms-cron-hourly');

Schedule::call(function () {
    if (Site::installed()) {
        Hook::trigger('cron:daily');
    }
})->daily()->name('cms-cron-daily');
