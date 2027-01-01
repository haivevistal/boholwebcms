<?php

namespace App\Cms\Support;

/**
 * 2.24.2: the page's root element (`<div id="app" data-page='…'>`) without the HTML-escaping overhead.
 *
 * Inertia's own `@inertia` writes `data-page="{{ json_encode($page) }}"`: every `"` in the page data becomes `&quot;`
 * (6 bytes instead of 1), every `/` is written `\/` and every non-English letter as `\uXXXX`. On a typical page that
 * makes the page data about a third larger than the data itself.
 *
 * Here the attribute is in single quotes and the JSON writes its own `'` and `&` as `\u0027` and `\u0026`, so the value
 * holds neither and needs no HTML escaping at all: it can't end the attribute early and has no entities for a browser to
 * decode. Readers see exactly the same thing as before — the `data-page` attribute on `#app`, holding the page as JSON
 * (`el.dataset.page`, `getAttribute('data-page')`, or `html_entity_decode()` on the server) — so nothing that reads it
 * has to change.
 */
class InertiaRoot
{
    public const FLAGS = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE;

    /** The PHP that `@cmsInertia` compiles to: the same SSR handling as Inertia's `@inertia`, with the lighter root element. */
    public static function compile(string $expression = ''): string
    {
        $id = trim(trim($expression), "\'\"") ?: 'app';
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', $id) ?: 'app';

        return '<?php if (!isset($__inertiaSsrDispatched)) { $__inertiaSsrDispatched = true; $__inertiaSsrResponse = app(\Inertia\Ssr\Gateway::class)->dispatch($page); } '
            .'if ($__inertiaSsrResponse) { echo \\'.self::class.'::ssrBody((string) $__inertiaSsrResponse->body, $page, \''.$id.'\'); } '
            .'else { echo \\'.self::class.'::html($page, \''.$id.'\'); } ?>';
    }

    /**
     * The server-rendered page with the same lighter `data-page`. React writes the root as `<div id="app" data-page="…">`
     * with `&quot;` escaping; only that attribute changes, the rendered markup inside stays exactly as it is.
     */
    public static function ssrBody(string $body, array $page, string $id = 'app'): string
    {
        $out = preg_replace_callback(
            '/^(\s*<div id="'.preg_quote($id, '/').'") data-page="[^"]*"/',
            fn (array $m) => $m[1]." data-page='".self::json($page)."'",
            $body, 1, $n
        );

        return $n === 1 && is_string($out) ? $out : $body; // anything unexpected: leave the page as the SSR service made it
    }

    /** `<div id="app" data-page='{…}'></div>` */
    public static function html(array $page, string $id = 'app'): string
    {
        return '<div id="'.e($id).'" data-page=\''.self::json($page).'\'></div>';
    }

    /** The page as JSON that is safe inside a single-quoted attribute: it holds no `'` and no `&`. */
    public static function json(array $page): string
    {
        $json = json_encode($page, self::FLAGS);
        if ($json === false) {
            $json = json_encode($page); // something json_encode can't write with these options: fall back to the plain form
        }

        // json_encode with JSON_HEX_APOS | JSON_HEX_AMP never writes these, but the attribute's safety must not depend on it.
        return str_replace(["'", '&'], ['\u0027', '\u0026'], (string) $json);
    }
}
