<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

use App\Cms\Install\EntriesUpgrade;
use Illuminate\Database\Migrations\Migration;

/**
 * 1.4: Posts → Entries (tables, columns, content type, taxonomy, options,
 * capabilities). On existing sites this usually already ran at boot
 * (EntriesUpgrade::ensure()); here it is a safe no-op. On fresh installs it
 * renames the tables the first migration created.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new EntriesUpgrade)->run();
    }

    public function down(): void
    {
        // Not reversible automatically.
    }
};
