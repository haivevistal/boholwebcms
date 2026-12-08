<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Admin;

use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\I18n;

/**
 * Cards on Tools → Available Tools.
 *
 *   Panel::tool('regenerate-thumbnails', [
 *       'title' => 'Regenerate Thumbnails',
 *       'description' => 'Rebuild all image sizes.',
 *       'icon' => 'images',
 *       'render' => fn () => '<form method="post" ...>',   // served at /admin/page/regenerate-thumbnails
 *   ]);
 *
 * Use 'url' instead of 'render' to link anywhere.
 */
class ToolsRegistry
{
    protected array $tools = [];

    public function add(string $slug, array $options): void
    {
        $this->tools[$slug] = array_merge([
            'slug' => $slug,
            'title' => $slug,
            'description' => null,
            'icon' => 'wrench',
            'permission' => 'settings.manage',
            'url' => null,
            'render' => null,
            'action_label' => 'Open',
        ], $options);
    }

    public function remove(string $slug): void
    {
        unset($this->tools[$slug]);
    }

    public function all(): array
    {
        return $this->tools;
    }

    public function resolve(): array
    {
        $tools = Hook::process('admin:tools', $this->tools);

        return array_values(array_map(function ($t) {
            $t['url'] = $t['url'] ?? url('/admin/page/'.$t['slug']);
            unset($t['render'], $t['permission']);

            return I18n::strings($t, ['title', 'description', 'action_label']);
        }, array_filter($tools, fn ($t) => Account::can($t['permission']))));
    }
}
