<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Admin\AdminMenu;
use App\Cms\Admin\DashboardCards;
use App\Cms\Admin\EditorPanelRegistry;
use App\Cms\Admin\SettingsRegistry;
use App\Cms\Admin\ToolsRegistry;

/**
 * The admin panel: menus, pages, settings screens, tools, dashboard cards,
 * editor boxes and notices. Call these in the "admin:menu" event (menus) or
 * "cms:init" (everything else).
 *
 *   Panel::menu('shop', [
 *       'title' => 'Shop', 'permission' => 'shop.manage', 'icon' => 'shopping-bag', 'order' => 26,
 *       'render' => fn () => Inertia::render('Shop/Orders'),
 *   ]);
 *   Panel::submenu('tools', 'shop-report', ['title' => 'Sales report', 'render' => [Report::class, 'show']]);
 */
final class Panel
{
    /**
     * A top-level menu item and its page at /admin/page/{slug}.
     * Options: title, menu_title (defaults to title), permission (settings.manage),
     * render (callable; omit for a menu that only groups submenus), icon, order.
     */
    public static function menu(string|array $slug, array $options = []): string
    {
        [$slug, $options] = self::slugAndOptions($slug, $options);

        return app(AdminMenu::class)->addMenu($slug, $options);
    }

    /**
     * A submenu item. $parent is a menu slug — core ones: dashboard, entries,
     * media, pages, comments, appearance, extensions, users, tools, settings.
     * Options: title, menu_title, permission, render, order.
     */
    public static function submenu(string $parent, string|array $slug, array $options = []): string
    {
        [$slug, $options] = self::slugAndOptions($slug, $options);

        return app(AdminMenu::class)->addSubmenu($parent, $slug, $options);
    }

    /**
     * Also accepts the options as the only argument with the slug inside them (2.20.3), as many extensions written
     * for WordPress habits do: Panel::submenu('tools', ['slug' => 'my-page', 'title' => 'My page', 'render' => …]).
     * The slug is "slug" (or "menu_slug" / "id"), else made from the title.
     */
    private static function slugAndOptions(string|array $slug, array $options): array
    {
        if (is_string($slug)) {
            return [$slug, $options];
        }
        $options = $slug + $options;
        $found = (string) ($options['slug'] ?? $options['menu_slug'] ?? $options['id'] ?? '');
        if ($found === '') {
            $found = \Illuminate\Support\Str::slug((string) ($options['menu_title'] ?? $options['title'] ?? $options['page_title'] ?? ''));
        }
        if ($found === '') {
            throw new \InvalidArgumentException('Panel menu: give a slug, e.g. Panel::submenu(\'tools\', \'my-page\', [\'title\' => \'My page\']).');
        }
        if (! isset($options['title']) && isset($options['page_title'])) {
            $options['title'] = $options['page_title'];
        }
        if (! isset($options['permission']) && isset($options['capability'])) {
            $options['permission'] = $options['capability'];
        }
        if (! isset($options['render']) && isset($options['callback'])) {
            $options['render'] = $options['callback'];
        }
        unset($options['slug'], $options['menu_slug'], $options['id'], $options['callback'], $options['capability'], $options['page_title']);

        return [$found, $options];
    }

    /**
     * A heading in the sidebar. Core ones: general (10), apps (50, where extension menus go by default) and
     * administration (90). Put a menu under it with Panel::menu($slug, ['group' => 'marketing', …]).
     * Options: title, order.
     */
    public static function group(string $slug, array $options = []): void
    {
        app(AdminMenu::class)->addGroup($slug, $options);
    }

    /** An admin page without a menu item, at /admin/page/{slug}. Options: title, permission, render. */
    public static function page(string $slug, array $options): void
    {
        app(AdminMenu::class)->addPage($slug, $options);
    }

    public static function removeMenu(string $slug): void
    {
        app(AdminMenu::class)->removeMenu($slug);
    }

    public static function removeSubmenu(string $parent, string $slug): void
    {
        app(AdminMenu::class)->removeSubmenu($parent, $slug);
    }

    /** URL of a page added with menu()/submenu()/page(). */
    public static function pageUrl(string $slug, array $query = []): string
    {
        return url('/admin/page/'.$slug).($query ? '?'.http_build_query($query) : '');
    }

    /** Any admin URL: Panel::url('entries') → /admin/entries */
    public static function url(string $path = ''): string
    {
        return url('/admin/'.ltrim($path, '/'));
    }

    /** A settings screen under Settings. Keys: title, menu_title, permission, sections, fields, order. */
    public static function settingsPage(string $slug, array $options): void
    {
        app(SettingsRegistry::class)->register($slug, $options);
    }

    public static function settingsSection(string $page, string $id, ?string $title = null, ?string $description = null): void
    {
        app(SettingsRegistry::class)->addSection($page, ['id' => $id, 'title' => $title, 'description' => $description]);
    }

    /** Add a field to an existing settings screen (core: general, writing, reading, discussion, media, permalinks, privacy). */
    public static function settingsField(string $page, string $section, array $field): void
    {
        app(SettingsRegistry::class)->addField($page, $section, $field);
    }

    public static function removeSettingsField(string $page, string $name): void
    {
        app(SettingsRegistry::class)->removeField($page, $name);
    }

    /** A card on Tools → Available Tools. Keys: title, description, permission, url | render, action_label. */
    public static function tool(string $slug, array $options): void
    {
        app(ToolsRegistry::class)->add($slug, $options);
    }

    /** A dashboard box. Options: title, render (returns HTML or an array for a component), permission, column, order, … */
    public static function dashboardCard(string $id, array $options): void
    {
        $title = (string) ($options['title'] ?? $id);
        $render = $options['render'] ?? null;
        unset($options['title'], $options['render']);
        app(DashboardCards::class)->add($id, $title, $render, $options);
    }

    public static function removeDashboardCard(string $id): void
    {
        app(DashboardCards::class)->remove($id);
    }

    /** A box in the entry editor. Options: title, types (entry type or list, '*' = all), fields, context, order, permission … */
    public static function editorPanel(string $id, array $options): void
    {
        $title = (string) ($options['title'] ?? $id);
        $types = $options['types'] ?? '*';
        unset($options['title'], $options['types']);
        app(EditorPanelRegistry::class)->add($id, $title, $types, $options);
    }

    public static function removeEditorPanel(string $id): void
    {
        app(EditorPanelRegistry::class)->remove($id);
    }

    /** Show a notice at the top of admin screens for this request. $type: info | success | warning | error */
    public static function notice(string $message, string $type = 'info', bool $html = false): void
    {
        Hook::modify('admin:notices', function (array $notices) use ($message, $type, $html) {
            $notices[] = compact('message', 'type', 'html');

            return $notices;
        });
    }
}
