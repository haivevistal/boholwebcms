<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers;

use App\Sdk\Account;

abstract class Controller
{
    /**
     * Abort with 403 unless the current user has the permission.
     */
    protected function authorizePermission(string $permission, mixed ...$args): void
    {
        abort_unless(Account::can($permission, ...$args), 403, 'You don’t have permission for this.');
    }
}
