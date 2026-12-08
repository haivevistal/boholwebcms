<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Install;

/**
 * Names used before 1.3 (WordPress-era names) → 1.x names.
 *
 * Only the upgrade routines (RenameUpgrade, EntriesUpgrade) and the importer
 * of old export files use this, to convert stored data. Code never uses
 * these names at run time; 2.0 names are applied afterwards by NamesUpgrade.
 */
final class OldNames
{
    public const HOOKS = [
        'muplugins_loaded' => 'mu_extensions_loaded',
        'plugins_loaded' => 'extensions_loaded',
        'plugin_loaded' => 'extension_loaded',
        'activate_plugin' => 'activate_extension',
        'activated_plugin' => 'activated_extension',
        'deactivate_plugin' => 'deactivate_extension',
        'deactivated_plugin' => 'deactivated_extension',
        'delete_plugin' => 'delete_extension',
        'deleted_plugin' => 'deleted_extension',
        'installed_plugin' => 'installed_extension',
        'after_setup_theme' => 'after_setup_template',
        'switch_theme' => 'switch_template',
        'after_switch_theme' => 'after_switch_template',
        'delete_theme' => 'delete_template',
        'deleted_theme' => 'deleted_template',
        'installed_theme' => 'installed_template',
        'theme_mods' => 'template_mods',
        'theme_page_templates' => 'template_page_layouts',
        'theme_props' => 'template_props',
        // Entries (formerly posts)
        'save_post' => 'save_entry',
        'before_delete_post' => 'before_delete_entry',
        'delete_post' => 'delete_entry',
        'deleted_post' => 'deleted_entry',
        'duplicate_post' => 'duplicate_entry',
        'wp_trash_post' => 'trash_entry',
        'trashed_post' => 'trashed_entry',
        'untrashed_post' => 'untrashed_entry',
        'transition_post_status' => 'transition_entry_status',
        'publish_future_post' => 'publish_future_entry',
        'post_link' => 'entry_link',
        'post_type_link' => 'entry_type_link',
        'post_row_actions' => 'entry_row_actions',
        'cms_insert_post' => 'cms_insert_entry',
        'cms_insert_post_data' => 'cms_insert_entry_data',
        'cms_post_data' => 'cms_entry_data',
        'post_public_meta' => 'entry_public_meta',
        'register_post_type_args' => 'register_entry_type_args',
        'registered_post_type' => 'registered_entry_type',
        'pre_get_posts' => 'pre_get_entries',
        'posts_query' => 'entries_query',
        'admin_posts_query' => 'admin_entries_query',
        'admin_post_editor_props' => 'admin_entry_editor_props',
        'edit_posts_per_page' => 'edit_entries_per_page',
        'posts_per_page' => 'entries_per_page',
        'load-post' => 'load-entry',
        'load-post-new' => 'load-entry-new',
    ];

    /** Dynamic hook names: prefix → prefix. */
    public const HOOK_PREFIXES = [
        'plugin_action_links_' => 'extension_action_links_',
        'theme_mod_' => 'template_mod_',
        'save_post_' => 'save_entry_',
        'sanitize_post_meta_' => 'sanitize_entry_meta_',
    ];

    /** Dynamic hook names that need a pattern: regex → replacement. */
    public const HOOK_PATTERNS = [
        '/^manage_(.+)_posts_columns$/' => 'manage_$1_entries_columns',
        '/^manage_(.+)_posts_custom_column$/' => 'manage_$1_entries_custom_column',
        '/^(publish|draft|pending|private|future|trash|inherit)_post$/' => '$1_entry', // {status}_{type}
    ];

    public const OPTIONS = [
        'active_plugins' => 'active_extensions',
        'plugin_errors' => 'extension_errors',
        'active_theme' => 'active_template',
        'theme_error' => 'template_error',
        'theme_switched' => 'template_switched',
        'page_for_posts' => 'page_for_entries',
        'posts_per_page' => 'entries_per_page',
        'close_comments_for_old_posts' => 'close_comments_for_old_entries',
        'default_post_status' => 'default_entry_status',
    ];

    public const OPTION_PREFIXES = [
        'theme_mods_' => 'template_mods_',
    ];

    public const CAPABILITIES = [
        'activate_plugins' => 'activate_extensions',
        'edit_plugins' => 'edit_extensions',
        'install_plugins' => 'install_extensions',
        'update_plugins' => 'update_extensions',
        'delete_plugins' => 'delete_extensions',
        'switch_themes' => 'switch_templates',
        'edit_theme_options' => 'edit_template_options',
        'edit_themes' => 'edit_templates',
        'install_themes' => 'install_templates',
        'update_themes' => 'update_templates',
        'delete_themes' => 'delete_templates',
        'edit_posts' => 'edit_entries',
        'edit_others_posts' => 'edit_others_entries',
        'edit_published_posts' => 'edit_published_entries',
        'publish_posts' => 'publish_entries',
        'delete_posts' => 'delete_entries',
        'delete_others_posts' => 'delete_others_entries',
        'delete_published_posts' => 'delete_published_entries',
        'read_private_posts' => 'read_private_entries',
        'edit_post' => 'edit_entry',
        'delete_post' => 'delete_entry',
        'publish_post' => 'publish_entry',
        'read_post' => 'read_entry',
    ];

    /** Built-in content type and taxonomy names. */
    public const TYPES = ['post' => 'entry'];

    public const TAXONOMIES = ['post_tag' => 'entry_tag'];

    /** Permalink structure tags. */
    public const PERMALINK_TAGS = ['%postname%' => '%entryname%', '%post_id%' => '%entry_id%'];

    /** Admin menu slugs used as `parent` by add_submenu_page(). */
    public const MENU_SLUGS = [
        'plugins' => 'extensions',
        'themes' => 'templates',
        'installed-plugins' => 'installed-extensions',
        'plugin-install' => 'extension-install',
        'plugin-editor' => 'extension-editor',
        'theme-editor' => 'template-editor',
        'posts' => 'entries',
    ];


    public static function hook(string $hook): string
    {
        if (isset(self::HOOKS[$hook])) {
            return self::HOOKS[$hook];
        }
        foreach (self::HOOK_PREFIXES as $old => $new) {
            if (str_starts_with($hook, $old)) {
                return $new.substr($hook, strlen($old));
            }
        }
        if (str_contains($hook, 'post')) {
            foreach (self::HOOK_PATTERNS as $pattern => $replacement) {
                if (preg_match($pattern, $hook)) {
                    return preg_replace($pattern, $replacement, $hook);
                }
            }
        }

        return $hook;
    }

    public static function option(string $name): string
    {
        if (isset(self::OPTIONS[$name])) {
            return self::OPTIONS[$name];
        }
        foreach (self::OPTION_PREFIXES as $old => $new) {
            if (str_starts_with($name, $old)) {
                return $new.substr($name, strlen($old));
            }
        }

        return $name;
    }

    /** The pre-1.3 name of an option (reverse of option()), or null. */
    public static function legacyOption(string $name): ?string
    {
        if ($old = array_search($name, self::OPTIONS, true)) {
            return $old;
        }
        foreach (self::OPTION_PREFIXES as $old => $new) {
            if (str_starts_with($name, $new)) {
                return $old.substr($name, strlen($new));
            }
        }

        return null;
    }

    public static function capability(string $cap): string
    {
        return self::CAPABILITIES[$cap] ?? $cap;
    }

    /** 'post' → 'entry' (content type names). */
    public static function type(string $type): string
    {
        return self::TYPES[$type] ?? $type;
    }

    /** 'post_tag' → 'entry_tag'. */
    public static function taxonomy(string $taxonomy): string
    {
        return self::TAXONOMIES[$taxonomy] ?? $taxonomy;
    }

    /** '/%year%/%postname%' → '/%year%/%entryname%'. */
    public static function permalinkStructure(string $structure): string
    {
        return strtr($structure, self::PERMALINK_TAGS);
    }

    /** Stored option values that changed: show_on_front 'posts' → 'entries'. */
    public static function optionValue(string $name, mixed $value): mixed
    {
        return match (true) {
            $name === 'show_on_front' && $value === 'posts' => 'entries',
            $name === 'permalink_structure' && is_string($value) => self::permalinkStructure($value),
            default => $value,
        };
    }

    public static function menuSlug(?string $slug): ?string
    {
        return $slug === null ? null : (self::MENU_SLUGS[$slug] ?? $slug);
    }
}
