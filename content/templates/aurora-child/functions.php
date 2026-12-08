<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Sdk\Hook;

/**
 * Child template functions run BEFORE the parent template's functions.php.
 */

defined('CMS_LOADED') || exit;

// Made for BoholwebCMS 2.x: stop with a clear message on an older core instead of a fatal error.
if (! class_exists(\App\Sdk\Hook::class)) {
    throw new \RuntimeException('Aurora Child 2.x needs BoholwebCMS 2.0 or newer. Update BoholwebCMS first (Dashboard → System Updates, or upload the new core files), or put back Aurora Child 1.x.');
}

// Add something to the parent's footer region.
Hook::on('template:region:footer', function () {
    echo '<section class="cms-block"><h2 class="cms-block-title">About</h2><p>This footer column comes from the <strong>Aurora Child</strong> template’s functions.php.</p></section>';
});
