<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Support\Assets;

/**
 * Scripts and styles for the site ("front:assets" event) or the admin
 * ("admin:assets" event).
 *
 *   Hook::on('front:assets', function () {
 *       Asset::script('my-ext', Extension::url(__FILE__, 'app.js'), ['deps' => ['cms'], 'version' => '1.0']);
 *       Asset::data('my-ext', 'myExt', ['ajaxUrl' => url('/cms-ajax')]);
 *   });
 */
final class Asset
{
    /** Options: deps, version, footer (true), attributes (['defer' => true, 'type' => 'module'] …). */
    public static function script(string $handle, string $src, array $options = []): void
    {
        app(Assets::class)->enqueueScript(
            $handle,
            $src,
            (array) ($options['deps'] ?? []),
            isset($options['version']) ? (string) $options['version'] : null,
            (bool) ($options['footer'] ?? true),
            (array) ($options['attributes'] ?? []),
        );
    }

    /** Options: deps, version, media ('all'). */
    public static function style(string $handle, string $src, array $options = []): void
    {
        app(Assets::class)->enqueueStyle(
            $handle,
            $src,
            (array) ($options['deps'] ?? []),
            isset($options['version']) ? (string) $options['version'] : null,
            (string) ($options['media'] ?? 'all'),
        );
    }

    public static function removeScript(string $handle): void
    {
        app(Assets::class)->dequeueScript($handle);
    }

    public static function removeStyle(string $handle): void
    {
        app(Assets::class)->dequeueStyle($handle);
    }

    /** Give a script data as a global JavaScript object: window[$name] = $data. */
    public static function data(string $handle, string $name, array $data): void
    {
        app(Assets::class)->localizeScript($handle, $name, $data);
    }

    /** Inline JavaScript. $position: head | footer */
    public static function inlineScript(string $code, string $position = 'footer'): void
    {
        app(Assets::class)->addInline($position, $code, 'script');
    }

    /** Inline CSS (always printed in the <head>). */
    public static function inlineStyle(string $css): void
    {
        app(Assets::class)->addInline('head', $css, 'style');
    }

    /** Everything for the document <head>: queued assets plus the "front:head" / "admin:head" events. */
    public static function head(string $context = 'front'): string
    {
        $assets = app(Assets::class);
        $assets->setContext($context);

        ob_start();
        Hook::trigger($context === 'admin' ? 'admin:assets' : 'front:assets');
        Hook::trigger($context === 'admin' ? 'admin:head' : 'front:head');
        $printed = (string) ob_get_clean();
        $html = $assets->renderHead().$printed;

        // Settings → Performance: one joined stylesheet, Google Fonts from this server (2.20.0).
        return $context === 'front' ? \App\Cms\Support\FrontOptimizer::process($html) : $html;
    }

    /** Everything before </body>: footer scripts plus the "front:footer" / "admin:footer" events. */
    public static function footer(string $context = 'front'): string
    {
        $assets = app(Assets::class);
        $assets->setContext($context);

        ob_start();
        Hook::trigger($context === 'admin' ? 'admin:footer' : 'front:footer');
        $printed = (string) ob_get_clean();

        return $assets->renderFooter().$printed;
    }
}
