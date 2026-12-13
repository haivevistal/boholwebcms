<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Per-request memo + a persistent list of published templates (flushed on every save).
 */

namespace FlexiBuild;

final class Cache
{
    private static array $memo = [];

    public static function remember(string $key, callable $fn)
    {
        if (! array_key_exists($key, self::$memo)) {
            self::$memo[$key] = $fn();
        }

        return self::$memo[$key];
    }

    public static function flush(): void
    {
        self::$memo = [];
        try {
            if (function_exists('cache')) {
                cache()->forget('flexibuild_published_templates');
            }
        } catch (\Throwable) {
        }
    }

    /** Published templates grouped by kind (persistently cached). */
    public static function published(string $kind): array
    {
        $all = self::remember('published', function () {
            $load = function () {
                $out = [];
                foreach (Storage::templates(null, true) as $doc) {
                    if ($doc['type'] === 'section') {
                        continue;
                    }
                    $out[$doc['type']][] = $doc;
                }

                return $out;
            };
            try {
                return function_exists('cache') ? cache()->remember('flexibuild_published_templates', 3600, $load) : $load();
            } catch (\Throwable) {
                return $load();
            }
        });

        return $all[$kind] ?? [];
    }
}
