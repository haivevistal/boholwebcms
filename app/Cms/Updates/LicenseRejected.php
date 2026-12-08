<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Updates;

/** The license server refused a key (invalid, expired, revoked, site limit reached …). */
final class LicenseRejected extends \RuntimeException
{
    public function __construct(string $message, public readonly string $status = 'invalid')
    {
        parent::__construct($message);
    }
}
