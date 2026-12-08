<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace Tests;

use App\Cms\Support\Permissions;
use App\Models\Option;
use App\Models\Role;
use App\Models\Term;
use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seed what `php artisan cms:install` would create.
     */
    protected function installCms(array $options = []): User
    {
        foreach (Permissions::DEFAULT_ROLES as $slug => $role) {
            Role::updateOrCreate(['slug' => $slug], ['name' => $role['name'], 'capabilities' => $role['permissions']]);
        }
        $defaults = [
            'site_title' => 'Test Site', 'site_tagline' => 'Testing', 'url_structure' => '/{slug}',
            'active_template' => 'aurora', 'active_extensions' => [], 'home_shows' => 'entries', 'entries_per_page' => 10,
            'comments_enabled' => true, 'comments_require_name_email' => true, 'comments_trust_returning' => false,
        ];
        foreach (array_merge($defaults, $options) as $name => $value) {
            Option::updateOrCreate(['name' => $name], ['value' => json_encode($value), 'autoload' => true]);
        }
        app(\App\Cms\Support\Options::class)->flush();
        app(Permissions::class)->flush();

        Term::firstOrCreate(['taxonomy' => 'category', 'slug' => 'general'], ['name' => 'General']);

        return User::factory()->administrator()->create(['username' => 'admin']);
    }
}
