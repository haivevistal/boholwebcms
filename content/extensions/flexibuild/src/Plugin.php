<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 */

namespace FlexiBuild;

final class Plugin
{
    private static ?self $instance = null;

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    public function boot(): void
    {
        Guard::run('version check', function () {
            if (Compat::option('flexibuild_version') !== FLEXIBUILD_VERSION) {
                Compat::updateOption('flexibuild_version', FLEXIBUILD_VERSION);
                Compat::forgetOption('flexibuild_last_error'); // old notices belong to the previous version
                // 2.4.6 labelled "replace the Template completely" as "On every page"; people choosing it meant
                // every page, which 2.4.8's swap mode does without dropping the Template's page layouts.
                if (! Compat::option('flexibuild_scope_v2', '')) {
                    // 2.4.6 – 2.4.8 had one setting for headers and footers; split it, and turn the old
                    // "replace the Template completely" into "on every page".
                    $old = (string) Compat::option('flexibuild_header_scope', '');
                    $old = in_array($old, ['builder', 'canvas'], true) ? $old : 'swap';
                    Compat::updateOption('flexibuild_header_scope', $old);
                    if (Compat::option('flexibuild_footer_scope', '') === '') {
                        Compat::updateOption('flexibuild_footer_scope', $old);
                    }
                    Compat::updateOption('flexibuild_override_template', '0');
                    Compat::updateOption('flexibuild_scope_v2', '1');
                }
            }
        });
        Frontend::register();
        Priority::register();
        Toolbar::register();
        Admin::register();
        Guard::on('cms:init', fn () => Compat::trigger('flexibuild:init'));
        Guard::on('routes:register', fn ($router) => Api::routes($router));
        // Anything that goes wrong on a FlexiBuild screen — even outside FlexiBuild's own code (a middleware,
        // another extension's hook) — is shown with its real message instead of the bare "500 Server Error".
        Guard::run('error screen', fn () => Editor::registerErrorScreen());
        // FlexiBuild's addresses must reach FlexiBuild even with cached routes or a catch-all page route.
        Guard::run('route priority', fn () => Routes::register());
        // Builder uploads from 2.9 and earlier → Media Library, a few per admin page until done.
        Guard::on('admin:ready', function () {
            if (Compat::option('flexibuild_media_imported', '') !== 'done' && Compat::can('media.upload')) {
                MediaStore::importOld(25);
            }
        });

        // Core revisions: designs (_flx_*) are kept with every save; show only the readable part in the diff.
        Guard::modify('revisions:meta_keys', fn ($keys) => in_array('_flx_*', (array) $keys, true) ? $keys : [...(array) $keys, '_flx_*']);
        Guard::modify('revisions:meta_labels', fn ($labels) => (array) $labels + [
            '_flx_html' => 'FlexiBuild design', '_flx_enabled' => 'FlexiBuild on',
            '_flx_data' => false, '_flx_css' => false, '_flx_fonts' => false, '_flx_settings' => false, '_flx_version' => false,
        ]);
        Guard::on('revision:restored', fn () => Cache::flush());
        Guard::on('boholwebai:flexibuild:saved', fn () => Cache::flush());

        // [flexibuild_block id="12"]
        Compat::addShortcode('flexibuild_block', fn (array $attrs = [], ?string $content = null, string $tag = 'flexibuild_block') => Guard::run('shortcode flexibuild_block', fn () => self::blockShortcode($attrs, $tag), ''));
    }

    private static function blockShortcode(array $attrs, string $tag): string
    {
        $attrs = Compat::shortcodeAttributes(['id' => 0], $attrs, $tag);
        $doc = Storage::load('template', (int) $attrs['id']);
        if (! $doc || $doc['status'] !== 'publish' || ! in_array($doc['type'], ['block', 'section'], true) || (Pro::isProKind($doc['type']) && ! Pro::active())) {
            return '';
        }

        return Renderer::document($doc, Context::current());
    }

    public static function activate(): void
    {
        Guard::run('activate', function () {
            Storage::ensureTables();
            Compat::addOption('flexibuild_entry_types', ['page', 'entry']);
            Compat::addOption('flexibuild_google_fonts', '1');
            Compat::addOption('flexibuild_shortcodes', '1');
            Compat::addOption('flexibuild_css_priority', '1');
            Compat::addOption('flexibuild_override_template', '0');
            Compat::addOption('flexibuild_header_scope', 'swap');
            Compat::addOption('flexibuild_footer_scope', 'swap');
        });
    }

    public static function deactivate(): void
    {
        Cache::flush();
    }
}
