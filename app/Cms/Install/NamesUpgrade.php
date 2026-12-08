<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Install;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * 2.0 upgrade: settings, permissions and hook names got their own
 * BoholwebCMS names (site_title, settings.manage, entry:saved …).
 *
 * Run by the 2026_10_10 migration. Idempotent and safe on fresh installs:
 *   - settings:     blogname → site_title, template_mods_* → template_settings_*, …
 *   - values:       URL structure tags (%postname% → {slug}), home page "posts" → "entries"
 *   - roles:        manage_options → settings.manage, edit_products → products.edit, …
 *   - scheduled tasks waiting to run: publish_future_entry → entry:publish_scheduled, …
 */
class NamesUpgrade
{
    public const SETTINGS = [
        'blogname' => 'site_title',
        'blogdescription' => 'site_tagline',
        'site_icon' => 'site_favicon',
        'admin_email' => 'owner_email',
        'users_can_register' => 'allow_registration',
        'default_role' => 'new_user_role',
        'timezone_string' => 'timezone',
        'start_of_week' => 'week_starts_on',
        'default_category' => 'default_entry_category',
        'show_on_front' => 'home_shows',
        'page_on_front' => 'home_page',
        'page_for_entries' => 'entries_page',
        'default_comment_status' => 'comments_enabled',
        'require_name_email' => 'comments_require_name_email',
        'comment_registration' => 'comments_require_login',
        'close_comments_for_old_entries' => 'comments_auto_close',
        'close_comments_days_old' => 'comments_close_after_days',
        'thread_comments' => 'comments_threaded',
        'thread_comments_depth' => 'comments_thread_depth',
        'comment_moderation' => 'comments_hold_all',
        'comment_previously_approved' => 'comments_trust_returning',
        'comment_max_links' => 'comments_max_links',
        'moderation_keys' => 'comments_hold_words',
        'disallowed_keys' => 'comments_block_words',
        'show_avatars' => 'avatars_enabled',
        'thumbnail_size_w' => 'thumbnail_width',
        'thumbnail_size_h' => 'thumbnail_height',
        'medium_size_w' => 'medium_width',
        'medium_size_h' => 'medium_height',
        'large_size_w' => 'large_width',
        'large_size_h' => 'large_height',
        'uploads_use_yearmonth_folders' => 'uploads_by_month',
        'permalink_structure' => 'url_structure',
        'category_base' => 'category_prefix',
        'tag_base' => 'tag_prefix',
        'privacy_policy_page' => 'privacy_page',
    ];

    public const SETTING_PREFIXES = [
        'template_mods_' => 'template_settings_',
    ];

    public const PERMISSIONS = [
        'edit_entries' => 'entries.edit',
        'edit_others_entries' => 'entries.edit_others',
        'edit_published_entries' => 'entries.edit_published',
        'publish_entries' => 'entries.publish',
        'delete_entries' => 'entries.delete',
        'delete_others_entries' => 'entries.delete_others',
        'delete_published_entries' => 'entries.delete_published',
        'read_private_entries' => 'entries.read_private',
        'edit_pages' => 'pages.edit',
        'edit_others_pages' => 'pages.edit_others',
        'edit_published_pages' => 'pages.edit_published',
        'publish_pages' => 'pages.publish',
        'delete_pages' => 'pages.delete',
        'delete_others_pages' => 'pages.delete_others',
        'delete_published_pages' => 'pages.delete_published',
        'read_private_pages' => 'pages.read_private',
        'edit_products' => 'products.edit',
        'edit_others_products' => 'products.edit_others',
        'publish_products' => 'products.publish',
        'delete_products' => 'products.delete',
        'delete_others_products' => 'products.delete_others',
        'read_private_products' => 'products.read_private',
        'manage_categories' => 'terms.manage',
        'moderate_comments' => 'comments.moderate',
        'upload_files' => 'media.upload',
        'unfiltered_html' => 'html.unfiltered',
        'unfiltered_upload' => 'media.unfiltered_upload',
        'switch_templates' => 'templates.switch',
        'edit_template_options' => 'templates.customize',
        'edit_templates' => 'templates.edit_files',
        'install_templates' => 'templates.install',
        'update_templates' => 'templates.update',
        'delete_templates' => 'templates.delete',
        'activate_extensions' => 'extensions.activate',
        'edit_extensions' => 'extensions.edit_files',
        'install_extensions' => 'extensions.install',
        'update_extensions' => 'extensions.update',
        'delete_extensions' => 'extensions.delete',
        'list_users' => 'users.list',
        'create_users' => 'users.create',
        'edit_users' => 'users.edit',
        'delete_users' => 'users.delete',
        'promote_users' => 'users.promote',
        'manage_roles' => 'roles.manage',
        'manage_options' => 'settings.manage',
        'update_core' => 'core.update',
        'edit_entry' => 'entry.edit',
        'delete_entry' => 'entry.delete',
        'publish_entry' => 'entry.publish',
        'read_entry' => 'entry.read',
        'edit_user' => 'user.edit',
        'delete_user' => 'user.delete',
        'edit_comment' => 'comment.edit',
        'do_not_allow' => 'never',
        'manage_shop' => 'shop.manage',
        'read' => 'site.read',
        'import' => 'tools.import',
        'export' => 'tools.export',
    ];

    /** Pending scheduled tasks are stored with their event name. */
    public const HOOKS = [
        '_core_admin_menu' => 'core:admin_menu',
        'action_scheduler_after_execute' => 'cron:task:done',
        'action_scheduler_before_execute' => 'cron:task:starting',
        'action_scheduler_failed_execution' => 'cron:task:failed',
        'action_scheduler_allow_traffic_runner' => 'cron:traffic_runner',
        'action_scheduler_queue_runner_batch_size' => 'cron:batch_size',
        'action_scheduler_queue_runner_time_limit' => 'cron:time_limit',
        'action_scheduler_retention_period' => 'cron:retention',
        'cms_cron' => 'cron:tick',
        'cms_cron_daily' => 'cron:daily',
        'cms_cron_hourly' => 'cron:hourly',
        'activate_extension' => 'extension:activating',
        'activated_extension' => 'extension:activated',
        'deactivate_extension' => 'extension:deactivating',
        'deactivated_extension' => 'extension:deactivated',
        'delete_extension' => 'extension:deleting',
        'deleted_extension' => 'extension:deleted',
        'installed_extension' => 'extension:installed',
        'extension_loaded' => 'extension:loaded',
        'extensions_loaded' => 'extensions:ready',
        'mu_extensions_loaded' => 'extensions:must_use_loaded',
        'after_setup_template' => 'template:booted',
        'switch_template' => 'template:switched',
        'after_switch_template' => 'template:first_load',
        'delete_template' => 'template:deleting',
        'deleted_template' => 'template:deleted',
        'installed_template' => 'template:installed',
        'template_mods' => 'template:settings',
        'template_page_layouts' => 'template:page_layouts',
        'add_attachment' => 'media:added',
        'add_attachment_data' => 'media:data',
        'delete_attachment' => 'media:deleted',
        'edit_attachment' => 'media:updated',
        'upload_mimes' => 'media:allowed_types',
        'intermediate_image_sizes' => 'media:image_sizes',
        'media_url' => 'link:media',
        'add_role' => 'role:added',
        'remove_role' => 'role:removed',
        'update_role' => 'role:updated',
        'user_register' => 'user:created',
        'profile_update' => 'user:updated',
        'delete_user' => 'user:deleting',
        'deleted_user' => 'user:deleted',
        'set_user_role' => 'user:role_changed',
        'get_avatar_url' => 'user:avatar_url',
        'editable_roles' => 'access:assignable_roles',
        'cms_capabilities' => 'access:permissions',
        'map_meta_cap' => 'access:map',
        'user_caps' => 'access:user_permissions',
        'user_has_cap' => 'access:check',
        'admin_bar_items' => 'admin:toolbar',
        'admin_bar_menu' => 'front:toolbar',
        'admin_enqueue_scripts' => 'admin:assets',
        'enqueue_scripts' => 'front:assets',
        'admin_head' => 'admin:head',
        'admin_footer' => 'admin:footer',
        'cms_head' => 'front:head',
        'cms_footer' => 'front:footer',
        'admin_entries_query' => 'admin:entries:query',
        'admin_entry_editor_props' => 'admin:editor:props',
        'admin_footer_text' => 'admin:footer_text',
        'admin_init' => 'admin:ready',
        'admin_menu' => 'admin:menu',
        'admin_menu_items' => 'admin:menu:items',
        'admin_notices' => 'admin:notices',
        'available_tools' => 'admin:tools',
        'edit_entries_per_page' => 'admin:entries:per_page',
        'entry_row_actions' => 'admin:entries:row_actions',
        'manage_users_columns' => 'admin:users:columns',
        'manage_users_custom_columns' => 'admin:users:cell',
        'meta_boxes' => 'admin:editor_panels',
        'screen_options' => 'admin:view_options',
        'screen_options_defaults' => 'admin:view_options:defaults',
        'screen_options_saved' => 'admin:view_options:saved',
        'user_profile_fields' => 'admin:profile_fields',
        'load-entry' => 'admin:load:entry',
        'load-entry-new' => 'admin:load:entry-new',
        'dashboard_glance_items' => 'dashboard:at_a_glance',
        'dashboard_setup' => 'dashboard:setup',
        'dashboard_widgets' => 'dashboard:cards',
        'settings_updated' => 'settings_page:saved',
        'customize_register' => 'customizer:sections',
        'customize_save_after' => 'customizer:saved',
        'debug_information' => 'system_status:info',
        'site_health_tests' => 'system_status:tests',
        'export_data' => 'tools:export_data',
        'importers' => 'tools:importers',
        'import_done' => 'tools:import_done',
        'after_password_reset' => 'auth:password_changed',
        'password_reset' => 'auth:password_changing',
        'allow_password_reset' => 'auth:can_reset_password',
        'lostpassword_post' => 'auth:reset_requested',
        'retrieve_password' => 'auth:reset_link_sent',
        'password_reset_email' => 'auth:reset_email',
        'authenticate' => 'auth:attempt',
        'login' => 'auth:login',
        'login_failed' => 'auth:login_failed',
        'login_message' => 'auth:login_message',
        'login_redirect' => 'auth:login_redirect',
        'logout' => 'auth:logout',
        'logout_redirect' => 'auth:logout_redirect',
        'registration_errors' => 'auth:register_errors',
        'author_link' => 'link:author',
        'entry_link' => 'link:entry',
        'entry_type_link' => 'link:entry_type',
        'page_link' => 'link:page',
        'term_link' => 'link:term',
        'before_delete_entry' => 'entry:deleting',
        'deleted_entry' => 'entry:deleted',
        'duplicate_entry' => 'entry:duplicated',
        'trash_entry' => 'entry:trashing',
        'trashed_entry' => 'entry:trashed',
        'untrashed_entry' => 'entry:restored',
        'save_entry' => 'entry:saved',
        'transition_entry_status' => 'entry:status_changed',
        'publish_future_entry' => 'entry:publish_scheduled',
        'cms_entry_data' => 'entry:data',
        'cms_insert_entry_data' => 'entry:before_save',
        'entry_public_meta' => 'entry:public_meta',
        'reserved_slugs' => 'entry:reserved_slugs',
        'get_the_excerpt' => 'entry:excerpt',
        'the_content' => 'entry:content',
        'the_title' => 'entry:title',
        'entries_per_page' => 'front:per_page',
        'entries_query' => 'entries:query',
        'pre_get_entries' => 'front:query',
        'register_entry_type_args' => 'entry_type:args',
        'registered_entry_type' => 'entry_type:registered',
        'register_taxonomy_args' => 'taxonomy:args',
        'registered_taxonomy' => 'taxonomy:registered',
        'cms_before_core_update' => 'core:updating',
        'cms_core_update_failed' => 'core:update_failed',
        'cms_core_updated' => 'core:updated',
        'cms_update_core_paths' => 'core:update_paths',
        'cms_update_feed_url' => 'core:update_feed',
        'cms_update_http_args' => 'core:update_http',
        'cms_update_manifest' => 'core:update_manifest',
        'cms_update_problems' => 'core:update_problems',
        'cms_cache_cleared' => 'cache:cleared',
        'cms_demo_content' => 'install:demo_content',
        'cms_installed' => 'install:done',
        'cms_loaded' => 'cms:ready',
        'init' => 'cms:init',
        'cms_routes' => 'routes:register',
        'security_headers' => 'http:security_headers',
        'kses_allowed_html' => 'html:allowed_tags',
        'cms_locale_set' => 'i18n:locale_set',
        'locale' => 'i18n:locale',
        'determine_locale' => 'i18n:request_locale',
        'switch_locale' => 'i18n:switched',
        'restore_previous_locale' => 'i18n:restored',
        'number_format_i18n_separators' => 'i18n:number_separators',
        'gettext' => 'i18n:text',
        'gettext_with_context' => 'i18n:text_context',
        'ngettext' => 'i18n:plural',
        'ngettext_with_context' => 'i18n:plural_context',
        'cms_nav_menu' => 'navigation:menu',
        'cms_nav_menu_deleted' => 'navigation:deleted',
        'cms_nav_menu_items' => 'navigation:items',
        'cms_nav_menu_saved' => 'navigation:saved',
        'nav_menu_item' => 'navigation:item',
        'nav_menu_item_url' => 'navigation:item_url',
        'nav_menu_locations' => 'navigation:locations',
        'nav_menu_sources' => 'navigation:sources',
        'cms_package_installed' => 'package:installed',
        'cms_package_update_failed' => 'package:update_failed',
        'cms_package_updated' => 'package:updated',
        'package_update_feed' => 'package:update_feed',
        'package_update_problems' => 'package:update_problems',
        'package_updates' => 'package:updates',
        'zip_install_max_bytes' => 'package:zip_max_bytes',
        'zip_install_max_files' => 'package:zip_max_files',
        'cms_request_context' => 'front:context',
        'cms_resolve_request' => 'front:resolve',
        'cms_structured_data' => 'front:structured_data',
        'template_hierarchy' => 'front:views',
        'template_redirect' => 'front:before_render',
        'template_props' => 'front:props',
        'document_meta' => 'front:meta',
        'document_title' => 'front:title',
        'cms_widgets_saved' => 'content_blocks:saved',
        'widget_area_output' => 'content_blocks:area_html',
        'widget_areas' => 'content_blocks:areas',
        'widget_display' => 'content_block:display',
        'widget_output' => 'content_block:html',
        'widget_title' => 'content_block:title',
        'widget_title_tag' => 'content_block:title_tag',
        'widget_types' => 'content_blocks:types',
        'widgets_init' => 'content_blocks:register',
        'comment_data' => 'comment:data',
        'comment_post' => 'comment:created',
        'comment_text' => 'comment:content',
        'comments_open' => 'comments:open',
        'delete_comment' => 'comment:deleting',
        'deleted_comment' => 'comment:deleted',
        'edit_comment' => 'comment:updated',
        'pre_comment_approved' => 'comment:approval',
        'preprocess_comment' => 'comment:before_save',
        'transition_comment_status' => 'comment:status_changed',
        'created_term' => 'term:created',
        'delete_term' => 'term:deleted',
        'edited_term' => 'term:updated',
        'pre_delete_term' => 'term:deleting',
        'pre_insert_term' => 'term:before_save',
        'added_option' => 'setting:added',
        'delete_option' => 'setting:deleting',
        'deleted_option' => 'setting:deleted',
        'update_option' => 'setting:saving',
        'updated_option' => 'setting:saved',
        'pre_update_option' => 'setting:before_save',
        'rest_allowed_cors_origins' => 'api:cors_origins',
        'rest_api_init' => 'api:routes',
        'rest_delete_entry' => 'api:entry:deleted',
        'rest_entry_query' => 'api:entries:query',
        'rest_index' => 'api:index',
        'rest_insert_comment' => 'api:comment:saved',
        'rest_insert_entry' => 'api:entry:saved',
        'rest_insert_term' => 'api:term:saved',
        'rest_openapi' => 'api:openapi',
        'rest_prepare_attachment' => 'api:media:response',
        'rest_prepare_comment' => 'api:comment:response',
        'rest_prepare_entry' => 'api:entry:response',
        'rest_prepare_term' => 'api:term:response',
        'rest_prepare_user' => 'api:user:response',
        'rest_settings_fields' => 'api:settings:fields',
        'rest_settings_updated' => 'api:settings:saved',
        'application_password_created' => 'api_key:created',
        'application_password_did_authenticate' => 'api_key:authenticated',
        'application_password_failed_authentication' => 'api_key:rejected',
        'application_password_revoked' => 'api_key:revoked',
        'pre_do_shortcode_tag' => 'shortcode:before_render',
        'do_shortcode_tag' => 'shortcode:html',
        'wordpress_import_allow_private_urls' => 'importer:wordpress:allow_private_urls',
        'wordpress_import_done' => 'importer:wordpress:done',
        'wordpress_import_entry' => 'importer:wordpress:entry_imported',
        'wordpress_import_entry_data' => 'importer:wordpress:entry_data',
        'wordpress_import_entry_meta' => 'importer:wordpress:entry_meta',
        'wordpress_import_max_kb' => 'importer:wordpress:max_kb',
        'wordpress_import_step_seconds' => 'importer:wordpress:step_seconds',
        'wordpress_import_type_map' => 'importer:wordpress:type_map',
        'shop_cart_html' => 'shop:cart_html',
        'shop_cart_item_added' => 'shop:cart:item_added',
        'shop_cart_total' => 'shop:cart:total',
        'shop_checkout_before_button' => 'shop:checkout:before_button',
        'shop_checkout_data' => 'shop:checkout:data',
        'shop_money' => 'shop:money',
        'shop_order_created' => 'shop:order:created',
        'shop_order_status_changed' => 'shop:order:status_changed',
        'shop_single_product_summary' => 'shop:product:summary',
        'admin_ajax_shop_report' => 'admin:ajax:shop_report',
        'admin_post_send_test_email' => 'admin:form:send_test_email',
        'admin_post_shop_export_orders' => 'admin:form:shop_export_orders',
        'admin_post_shop_update_order' => 'admin:form:shop_update_order',
        'ajax_shop_add_to_cart' => 'ajax:shop_add_to_cart',
        'ajax_nopriv_shop_add_to_cart' => 'ajax:guest:shop_add_to_cart',
        'save_entry_product' => 'entry:saved:product',
        'manage_product_entries_columns' => 'admin:entries:columns:product',
        'manage_product_entries_custom_column' => 'admin:entries:cell:product',
        'extension_action_links_simple-shop/simple-shop.php' => 'admin:extension_links:simple-shop/simple-shop:php',
        'cms_region_footer' => 'template:region:footer',
        'cms_region_sidebar' => 'template:region:sidebar',
    ];

    public const URL_TAGS = [
        '%year%' => '{year}', '%monthnum%' => '{month}', '%day%' => '{day}', '%hour%' => '{hour}', '%minute%' => '{minute}', '%second%' => '{second}',
        '%entry_id%' => '{id}', '%post_id%' => '{id}', '%entryname%' => '{slug}', '%postname%' => '{slug}', '%category%' => '{category}', '%author%' => '{author}',
    ];

    /** @var array<int,string> */
    public array $log = [];

    public function run(): array
    {
        if (Schema::hasTable('options')) {
            $this->renameSettings();
            $this->convertValues();
        }
        if (Schema::hasTable('roles')) {
            $this->renamePermissions();
        }
        if (Schema::hasTable('scheduled_actions')) {
            foreach (self::HOOKS as $old => $new) {
                DB::table('scheduled_actions')->where('hook', $old)->update(['hook' => $new]);
            }
        }

        return $this->log;
    }

    public function renameSettings(): void
    {
        foreach (self::SETTINGS as $old => $new) {
            $this->renameSetting($old, $new);
        }
        // Names from before 1.3 (blog names, theme_mods_*) go straight to the 2.0 names.
        foreach (OldNames::OPTIONS as $old => $mid) {
            $this->renameSetting($old, self::SETTINGS[$mid] ?? $mid);
        }
        foreach (array_merge(self::SETTING_PREFIXES, ['theme_mods_' => 'template_settings_']) as $oldPrefix => $newPrefix) {
            foreach (DB::table('options')->where('name', 'like', $oldPrefix.'%')->pluck('name') as $name) {
                if (str_starts_with($name, $oldPrefix)) {
                    $this->renameSetting($name, $newPrefix.substr($name, strlen($oldPrefix)));
                }
            }
        }
    }

    protected function renameSetting(string $old, string $new): void
    {
        if ($old === $new || ! DB::table('options')->where('name', $old)->exists()) {
            return;
        }
        if (DB::table('options')->where('name', $new)->exists()) {
            DB::table('options')->where('name', $old)->delete(); // the new value wins

            return;
        }
        DB::table('options')->where('name', $old)->update(['name' => $new]);
        $this->log[] = "Setting {$old} → {$new}.";
    }

    public function convertValues(): void
    {
        $row = DB::table('options')->where('name', 'url_structure')->first();
        if ($row) {
            $value = json_decode((string) $row->value, true);
            if (is_string($value) && str_contains($value, '%')) {
                DB::table('options')->where('name', 'url_structure')->update(['value' => json_encode(static::urlStructure($value))]);
            }
        }
        $row = DB::table('options')->where('name', 'home_shows')->first();
        if ($row && json_decode((string) $row->value, true) === 'posts') {
            DB::table('options')->where('name', 'home_shows')->update(['value' => json_encode('entries')]);
        }
    }

    /** "/%year%/%postname%/" → "/{year}/{slug}/" */
    public static function urlStructure(string $structure): string
    {
        return strtr($structure, self::URL_TAGS);
    }

    public function renamePermissions(): void
    {
        foreach (DB::table('roles')->get(['id', 'capabilities']) as $role) {
            $list = json_decode((string) $role->capabilities, true);
            if (! is_array($list)) {
                continue;
            }
            $renamed = array_values(array_unique(array_map([static::class, 'permission'], $list)));
            if ($renamed !== $list) {
                DB::table('roles')->where('id', $role->id)->update(['capabilities' => json_encode($renamed)]);
            }
        }
    }

    /** "manage_options" → "settings.manage", "edit_products" → "products.edit" (names that already have a dot stay). */
    public static function permission(string $name): string
    {
        if ($name === '*' || str_contains($name, '.')) {
            return $name;
        }
        $name = OldNames::capability($name);
        if (isset(self::PERMISSIONS[$name])) {
            return self::PERMISSIONS[$name];
        }
        if (preg_match('/^(edit_others|edit_published|delete_others|delete_published|read_private|edit|publish|delete)_([a-z0-9_]+)$/', $name, $m)) {
            return $m[2].'.'.$m[1];
        }
        if (preg_match('/^manage_([a-z0-9_]+)$/', $name, $m)) {
            return $m[1].'.manage';
        }

        return $name;
    }
}
