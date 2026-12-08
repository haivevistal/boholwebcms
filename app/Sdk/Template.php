<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Extensions\TemplateManager;

/**
 * The active template: its Customizer settings, features and files.
 *
 *   $accent = Template::get('accent_color', '#2563eb');
 *   Template::support('custom-logo');
 */
final class Template
{
    /** A Customizer value of the active template. */
    public static function get(string $name, mixed $default = null): mixed
    {
        return app(TemplateManager::class)->setting($name, $default);
    }

    public static function set(string $name, mixed $value): void
    {
        app(TemplateManager::class)->saveSetting($name, $value);
    }

    public static function forget(string $name): void
    {
        app(TemplateManager::class)->forgetSetting($name);
    }

    /** Every Customizer value of the active template. */
    public static function all(): array
    {
        return app(TemplateManager::class)->settings();
    }

    /**
     * The layout widths chosen in Site Designer → Layout: width (px), header / footer ("contained" | "full"),
     * content ("contained" | "full" | "custom") and content_width (px). Null when the template doesn't support them.
     */
    public static function layout(): ?array
    {
        return app(TemplateManager::class)->layout();
    }

    /** Declare a feature the template supports (custom-logo, menus, …). */
    public static function support(string $feature, mixed $options = true): void
    {
        $features = app()->bound('cms.template_support') ? app('cms.template_support') : [];
        $features[$feature] = $options;
        app()->instance('cms.template_support', $features);
    }

    public static function supports(string $feature): bool
    {
        return isset((app()->bound('cms.template_support') ? app('cms.template_support') : [])[$feature]);
    }

    /** The options given to Template::support(), or null. */
    public static function supportOptions(string $feature): mixed
    {
        return (app()->bound('cms.template_support') ? app('cms.template_support') : [])[$feature] ?? null;
    }

    /** Slug of the active template. */
    public static function slug(): string
    {
        return app(TemplateManager::class)->activeSlug();
    }

    /** Folder of the active template. */
    public static function path(): string
    {
        return app(TemplateManager::class)->active()['dir'] ?? '';
    }

    /** Folder of the parent template (the active one when it has no parent). */
    public static function parentPath(): string
    {
        $stack = app(TemplateManager::class)->stack();

        return $stack ? $stack[0]['dir'] : '';
    }

    /** Public URL of a file inside the active template. */
    public static function url(string $path = ''): string
    {
        return Site::contentUrl('templates/'.static::slug().($path !== '' ? '/'.ltrim($path, '/') : ''));
    }
}
