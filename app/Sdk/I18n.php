<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\I18n\Translations;
use App\Models\User;

/**
 * Interface translation. Plain strings use Laravel's own __():
 *
 *   __('Add to cart', 'simple-shop');
 *   I18n::context('Order', 'noun', 'simple-shop');
 *   sprintf(I18n::plural('%d item', '%d items', $count, 'simple-shop'), $count);
 *
 * A "Translation Domain" header (translation_domain in template.json) plus a languages/ folder is picked up automatically
 * for extensions and templates.
 */
final class I18n
{
    protected static function t(): Translations
    {
        return app(Translations::class);
    }

    /** Translate a string that needs a context to tell it apart ("Post" the verb vs the noun). */
    public static function context(string $text, string $context, string $domain = 'default'): string
    {
        return static::t()->translate($text, $domain, $context);
    }

    /** Singular or plural form for $count. */
    public static function plural(string $single, string $plural, int $count, string $domain = 'default'): string
    {
        return static::t()->plural($single, $plural, $count, $domain);
    }

    public static function pluralContext(string $single, string $plural, int $count, string $context, string $domain = 'default'): string
    {
        return static::t()->plural($single, $plural, $count, $domain, $context);
    }

    /** Mark a singular/plural pair for translation now and translate it later with I18n::pluralOf(). */
    public static function pluralPair(string $single, string $plural, ?string $domain = null, ?string $context = null): array
    {
        return ['singular' => $single, 'plural' => $plural, 'context' => $context, 'domain' => $domain];
    }

    public static function pluralOf(array $pair, int $count, string $domain = 'default'): string
    {
        return static::t()->plural($pair['singular'], $pair['plural'], $count, $pair['domain'] ?? $domain, $pair['context'] ?? null);
    }

    /** Translated and escaped for HTML. */
    public static function html(string $text, string $domain = 'default'): string
    {
        return e(__($text, $domain));
    }

    /** Translated and escaped for an HTML attribute. */
    public static function attr(string $text, string $domain = 'default'): string
    {
        return e(__($text, $domain));
    }

    public static function htmlContext(string $text, string $context, string $domain = 'default'): string
    {
        return e(static::context($text, $context, $domain));
    }

    /** Load a .json or .po file into a text domain for the current language. */
    public static function load(string $domain, string $file): bool
    {
        return static::t()->loadFile($domain, $file);
    }

    public static function unload(string $domain): void
    {
        static::t()->unload($domain);
    }

    /**
     * Where a text domain keeps its translation files (only needed when it is
     * not the extension's or template's languages/ folder).
     */
    public static function addPath(string $domain, string $dir): bool
    {
        static::t()->addPath($domain, $dir);

        return is_dir($dir);
    }

    /** The site language (Configuration → General). */
    public static function locale(): string
    {
        $locale = Translations::normalize((string) Setting::get('site_language', 'en')) ?: 'en';

        return (string) Hook::process('i18n:locale', $locale);
    }

    /** A user's admin language (Profile → Language), falling back to the site language. */
    public static function userLocale(User|int|null $user = null): string
    {
        $user = $user === null ? Account::user() : (is_int($user) ? User::find($user) : $user);
        $locale = $user ? Translations::normalize((string) $user->getMeta('locale', '')) : '';

        return $locale !== '' ? $locale : static::locale();
    }

    /** The language of this request: the user's in the admin, the site's on the site. */
    public static function requestLocale(): string
    {
        $request = request();
        $admin = $request && $request->is('admin', 'admin/*', 'auth:login', 'auth:logout', 'register', 'forgot-password', 'reset-password/*');
        $locale = $admin && Account::loggedIn() ? static::userLocale() : static::locale();

        return (string) Hook::process('i18n:request_locale', $locale);
    }

    /** Use another language for a while (e.g. an email to a user who chose another language). */
    public static function switchTo(string $locale): void
    {
        $GLOBALS['__cms_locale_stack'][] = app()->getLocale();
        app()->setLocale(Translations::normalize($locale) ?: 'en');
        Hook::trigger('i18n:switched', $locale);
    }

    /** Go back to the language used before switchTo(). */
    public static function restore(): bool
    {
        if (empty($GLOBALS['__cms_locale_stack'])) {
            return false;
        }
        app()->setLocale(array_pop($GLOBALS['__cms_locale_stack']));
        Hook::trigger('i18n:restored', app()->getLocale());

        return true;
    }

    /** Is the current language written right to left? */
    public static function rtl(): bool
    {
        return static::t()->isRtl();
    }

    /** Installed interface languages: ['en', 'fil', …]. */
    public static function languages(): array
    {
        return array_merge(['en'], array_keys(static::t()->installed()));
    }

    /** A number with the separators of the current language. */
    public static function number(float|int $number, int $decimals = 0): string
    {
        $separators = (array) Hook::process('i18n:number_separators', [
            'decimal' => I18n::context('.', 'decimal point'),
            'thousands' => I18n::context(',', 'thousands separator'),
        ]);

        return number_format((float) $number, max(0, $decimals), $separators['decimal'] ?? '.', $separators['thousands'] ?? ',');
    }

    /** Send a text domain's translations to the browser (for __() in JavaScript). */
    public static function forScripts(string $domain, ?string $dir = null): void
    {
        if ($dir) {
            static::t()->addPath($domain, $dir);
        }
        $GLOBALS['__cms_script_domains'][$domain] = true;
    }

    /** The <script> with the translations the browser needs (printed in the <head>). */
    public static function script(): string
    {
        return '<script>window.cmsI18n='.json_encode(static::scriptData(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE).';</script>';
    }

    /** The window.cmsI18n data (also handed to the server-side renderer, so SSR output matches the browser). */
    public static function scriptData(): array
    {
        $t = static::t();
        $domains = array_merge(['default'], $t->domains(), array_keys($GLOBALS['__cms_script_domains'] ?? []));

        return $t->getLocale() === 'en' ? ['locale' => 'en', 'rtl' => false, 'domains' => (object) []] : $t->jsData($domains);
    }

    /**
     * Translate the readable values of a registry array (menu items, settings
     * fields, entry type labels …) when it is sent to the browser, so it follows
     * the user's language even though it was registered at boot.
     */
    public static function strings(array $data, array $keys = ['title', 'page_title', 'menu_title', 'label', 'description', 'placeholder', 'action_label', 'name', 'singular', 'plural'], string $domain = 'default'): array
    {
        foreach ($data as $key => $value) {
            if (is_string($value) && $value !== '' && is_string($key) && in_array($key, $keys, true)) {
                $data[$key] = __($value, $domain);
            } elseif ($key === 'labels' && is_array($value)) {
                $data[$key] = array_map(fn ($v) => is_string($v) && $v !== '' ? __($v, $domain) : $v, $value);
            } elseif ($key === 'choices' && is_array($value)) {
                $data[$key] = array_map(fn ($v) => is_string($v) && $v !== '' ? __($v, $domain) : (is_array($v) ? static::strings($v, ['label'], $domain) : $v), $value);
            } elseif (is_array($value) && in_array($key, ['children', 'sections', 'fields', 'controls', 'actions'], true)) {
                $data[$key] = array_map(fn ($v) => is_array($v) ? static::strings($v, $keys, $domain) : $v, $value);
            }
        }

        return $data;
    }

    /** lang="…" dir="…" for the <html> tag. */
    public static function htmlAttributes(): string
    {
        $locale = str_replace('_', '-', app()->getLocale());

        return 'lang="'.e($locale).'"'.(static::rtl() ? ' dir="rtl"' : '');
    }
}
