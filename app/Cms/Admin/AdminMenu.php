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
 * The admin sidebar. Every item — including the core ones — is registered
 * through this class during the "admin:menu" action, so extensions can add,
 * reorder or remove anything:
 *
 *   Hook::on('admin:menu', function () {
 *       Panel::menu('Shop', 'Shop', 'settings.manage', 'shop', fn () => '<h2>Hello</h2>', 'shopping-cart', 26);
 *       Panel::submenu('tools', 'Cache', 'Clear Cache', 'settings.manage', 'my-cache', [MyCache::class, 'page']);
 *       Panel::submenu('settings', 'Shop', 'Shop', 'settings.manage', 'shop-settings', fn () => ...);
 *       Panel::removeSubmenu('tools', 'available-tools');
 *   });
 */
class AdminMenu
{
    /** @var array<string, array> */
    protected array $menus = [];

    /** @var array<string, array<string, array>> parent slug => children */
    protected array $submenus = [];

    /** @var array<string, array> admin pages served at /admin/page/{slug} */
    protected array $pages = [];

    /** @var array<string, true> */
    protected array $removedMenus = [];

    /** @var array<string, array<string, true>> */
    protected array $removedSubmenus = [];

    /**
     * Headings the sidebar is split into. Top-level items name theirs with 'group'; extension menus without one go
     * under "Apps". Add your own with Panel::group() or the admin:menu:groups modifier.
     *
     * @var array<string, array{title: string, order: int|float}>
     */
    protected array $groups = [
        'general' => ['title' => 'General', 'order' => 10],
        'apps' => ['title' => 'Apps', 'order' => 50],
        'administration' => ['title' => 'Administration', 'order' => 90],
    ];

    protected int $sequence = 0;

    protected bool $built = false;

    /**
     * A top-level menu item. Options:
     *   title       page title (and menu label unless menu_title is given)
     *   menu_title  label in the menu
     *   permission  required permission (default settings.manage)
     *   render      callable returning an HTML string, ['component' => 'vendor/Name', 'props' => [...]]
     *               for a React component, or an Inertia/HTTP response; omit for a group-only menu
     *   icon        a lucide icon name ("shopping-cart"), an image URL or a data: URI
     *   order       position in the menu (lower = higher up)
     *   group       the sidebar heading it is listed under: general, apps (default), administration, or one added
     *               with addGroup()
     *   url, badge, separator_before
     */
    public function addMenu(string $slug, array $options): string
    {
        $title = (string) ($options['title'] ?? $slug);
        $permission = (string) ($options['permission'] ?? 'settings.manage');
        $render = $options['render'] ?? null;
        unset($options['render']);

        $this->menus[$slug] = array_merge([
            'slug' => $slug,
            'page_title' => $title,
            'title' => (string) ($options['menu_title'] ?? $title),
            'permission' => $permission,
            'icon' => ($options['icon'] ?? null) ?: 'puzzle',
            'order' => $options['order'] ?? 100 + (++$this->sequence) / 1000,
            'url' => $this->isUrl($slug) ? $slug : null,
            'badge' => null,
            'separator_before' => false,
            'group' => 'apps',
        ], array_diff_key($options, array_flip(['title', 'menu_title', 'permission', 'icon', 'order'])));

        if ($render !== null) {
            $this->addPage($slug, ['title' => $title, 'permission' => $permission, 'render' => $render], $slug);
        }

        return $slug;
    }

    /** A submenu item under $parent. Same options as addMenu() except icon. */
    public function addSubmenu(string $parent, string $slug, array $options): string
    {
        $this->sequence++;
        $title = (string) ($options['title'] ?? $slug);
        $permission = (string) ($options['permission'] ?? 'settings.manage');
        $render = $options['render'] ?? null;
        unset($options['render']);

        $this->submenus[$parent][$slug] = array_merge([
            'slug' => $slug,
            'page_title' => $title,
            'title' => (string) ($options['menu_title'] ?? $title),
            'permission' => $permission,
            'order' => $options['order'] ?? 1000 + $this->sequence,
            'url' => $this->isUrl($slug) ? $slug : null,
            'badge' => null,
        ], array_diff_key($options, array_flip(['title', 'menu_title', 'permission', 'order'])));

        if ($render !== null) {
            $this->addPage($slug, ['title' => $title, 'permission' => $permission, 'render' => $render], $parent);
        }

        return $slug;
    }

    /**
     * An admin page without a menu item, at /admin/page/{slug}.
     * Options: title, permission, render.
     */
    public function addPage(string $slug, array $options, ?string $parent = null): void
    {
        $this->pages[$slug] = [
            'slug' => $slug,
            'title' => (string) ($options['title'] ?? $slug),
            'permission' => (string) ($options['permission'] ?? 'settings.manage'),
            'render' => $options['render'],
            'parent' => $parent,
        ];
    }

    /** A sidebar heading. Options: title, order (General 10, Apps 50, Administration 90). */
    public function addGroup(string $slug, array $options = []): void
    {
        $this->groups[$slug] = [
            'title' => (string) ($options['title'] ?? ($this->groups[$slug]['title'] ?? ucfirst($slug))),
            'order' => $options['order'] ?? ($this->groups[$slug]['order'] ?? 60),
        ];
    }

    /** @return array<string, array{title: string, order: int|float}> */
    public function groups(): array
    {
        return $this->groups;
    }

    public function removeMenu(string $slug): void
    {
        $this->removedMenus[$slug] = true;
    }

    public function removeSubmenu(string $parent, string $slug): void
    {
        $this->removedSubmenus[$parent][$slug] = true;
    }

    public function page(string $slug): ?array
    {
        $this->build();

        return $this->pages[$slug] ?? null;
    }

    public function menu(string $slug): ?array
    {
        return $this->menus[$slug] ?? null;
    }

    public function hasMenu(string $slug): bool
    {
        return isset($this->menus[$slug]);
    }

    /**
     * Fires the admin.menu event once per request.
     */
    public function build(): void
    {
        if ($this->built) {
            return;
        }
        $this->built = true;

        Hook::trigger('core:admin_menu', $this);
        Hook::trigger('admin:menu', $this);
    }

    /**
     * The final menu tree for the current user.
     */
    public function toArray(): array
    {
        $this->build();

        $items = [];

        foreach ($this->menus as $slug => $menu) {
            if (isset($this->removedMenus[$slug]) || ! Account::can($menu['permission'])) {
                continue;
            }

            $children = [];
            foreach ($this->submenus[$slug] ?? [] as $childSlug => $child) {
                if (isset($this->removedSubmenus[$slug][$childSlug]) || ! Account::can($child['permission'])) {
                    continue;
                }
                $child['url'] = $child['url'] ?? $this->pageUrl($childSlug);
                $children[] = $child;
            }

            // A top-level page with its own callback is listed as the first child.
            if ($children && isset($this->pages[$slug]) && ! collect($children)->contains('slug', $slug)) {
                array_unshift($children, [
                    'slug' => $slug,
                    'title' => $menu['title'],
                    'page_title' => $menu['page_title'],
                    'permission' => $menu['permission'],
                    'order' => -1,
                    'url' => $this->pageUrl($slug),
                    'badge' => null,
                ]);
            }

            usort($children, fn ($a, $b) => $a['order'] <=> $b['order']);

            $menu['url'] = $menu['url']
                ?? (isset($this->pages[$slug]) ? $this->pageUrl($slug) : ($children[0]['url'] ?? '#'));
            $menu['children'] = array_values($children);

            // Skip empty containers the user can't use.
            if ($menu['url'] === '#' && ! $children) {
                continue;
            }

            $items[] = $menu;
        }

        // Sorted by heading, then by order within it.
        $groups = (array) Hook::process('admin:menu:groups', $this->groups);
        foreach ($items as &$item) {
            if (! isset($groups[$item['group'] ?? ''])) {
                $item['group'] = 'apps';
            }
        }
        unset($item);
        $groupOrder = fn ($item) => (float) ($groups[$item['group']]['order'] ?? 50);
        usort($items, fn ($a, $b) => [$groupOrder($a), $a['order']] <=> [$groupOrder($b), $b['order']]);

        $items = Hook::process('admin:menu:items', $items);
        foreach ($items as &$item) {
            $g = $groups[$item['group'] ?? ''] ?? null;
            $item['group_title'] = $g ? __((string) $g['title']) : '';
        }
        unset($item);

        // Strip internal keys before sending to the browser.
        return array_map(function ($item) {
            $item = I18n::strings($item, ['title', 'page_title']);
            unset($item['permission']);
            $item['children'] = array_map(function ($c) {
                unset($c['permission']);

                return $c;
            }, $item['children'] ?? []);

            return $item;
        }, array_values($items));
    }

    public function pageUrl(string $slug): string
    {
        return url('/admin/page/'.$slug);
    }

    protected function isUrl(string $slug): bool
    {
        return str_starts_with($slug, '/') || str_starts_with($slug, 'http://') || str_starts_with($slug, 'https://');
    }
}
