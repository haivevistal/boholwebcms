<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\I18n;

use Illuminate\Translation\Translator as LaravelTranslator;

/**
 * Laravel's translator, taught __('Text', 'translation-domain').
 *
 * Laravel already defines __($key, $replace = [], $locale = null), so a
 * string second argument is treated as a text domain here. Strings found in
 * the CMS translations are returned (with Laravel's :placeholder
 * replacements when an array is given); everything else — Laravel's own
 * keys like "validation.required" — goes to Laravel as before.
 */
class Translator extends LaravelTranslator
{
    public function get($key, array|string|null $replace = [], $locale = null, $fallback = true)
    {
        $translations = app(Translations::class);

        if (is_string($replace)) {
            $domain = $replace === '' ? 'default' : $replace;

            return $locale && Translations::normalize((string) $locale) !== $translations->getLocale()
                ? $this->inLocale((string) $locale, fn () => $translations->translate((string) $key, $domain))
                : $translations->translate((string) $key, $domain);
        }

        $replace = (array) $replace;
        if (is_string($key) && ($locale === null || Translations::normalize((string) $locale) === $translations->getLocale()) && $translations->has($key)) {
            return $this->makeReplacements($translations->translate($key), $replace);
        }

        return parent::get($key, $replace, $locale, $fallback);
    }

    public function setLocale($locale)
    {
        parent::setLocale($locale);
        app(Translations::class)->setLocale((string) $locale);
    }

    protected function inLocale(string $locale, callable $callback): mixed
    {
        $translations = app(Translations::class);
        $previous = $translations->getLocale();
        $translations->setLocale($locale);
        try {
            return $callback();
        } finally {
            $translations->setLocale($previous);
        }
    }
}
