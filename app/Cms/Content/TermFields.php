<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Content;

use App\Cms\I18n\I18n;
use App\Models\Media;
use App\Models\Term;
use App\Sdk\Hook;
use App\Sdk\Safe;

/**
 * Extra fields on categories, tags and other taxonomies (2.15), shown in the Add form and the Edit popup and saved as
 * term meta.
 *
 *   Hook::modify('admin:term_fields', function (array $fields, string $taxonomy, ?Term $term) {
 *       if ($taxonomy === 'category') {
 *           $fields[] = ['name' => 'color', 'label' => 'Colour', 'type' => 'color', 'default' => '#4f46e5'];
 *           $fields[] = ['name' => 'banner', 'label' => 'Banner image', 'type' => 'media'];
 *       }
 *       return $fields;
 *   });
 *   Content::termMeta($termId, 'color');                     // read it
 *   Hook::modify('term:public_meta', fn ($meta, $term) => $meta + ['color' => $term->getMeta('color')]);   // to templates and the API
 *
 * Field definitions are the settings-page ones: name, label, type (text, textarea, number, checkbox, toggle, select, radio,
 * checkboxes, multiselect, media, color, url, email, date, code, page, category, role …, or a type an extension registers
 * with CMS.registerField), default, description, placeholder, choices, attributes, sanitize. `admin:term_fields:{taxonomy}`
 * ($fields, $term) works too. After saving, `term:meta_saved` ($term, $values, $taxonomy) fires.
 */
final class TermFields
{
    /** @return list<array<string, mixed>> */
    public static function definitions(string $taxonomy, ?Term $term = null): array
    {
        $fields = Hook::process("admin:term_fields:{$taxonomy}", [], $term);
        $fields = Hook::process('admin:term_fields', is_array($fields) ? $fields : [], $taxonomy, $term);
        $out = [];
        foreach (is_array($fields) ? $fields : [] as $f) {
            if (! is_array($f) || empty($f['name']) || ! is_string($f['name']) || in_array($f['name'], ['name', 'slug', 'description', 'parent_id', 'taxonomy'], true)) {
                continue;
            }
            $f = array_merge(['label' => $f['name'], 'type' => 'text', 'default' => null, 'description' => null, 'placeholder' => null, 'choices' => [], 'attributes' => []], $f);
            if (is_callable($f['choices'])) {
                $f['choices'] = (array) call_user_func($f['choices'], $term);
            }
            $out[$f['name']] = $f;
        }

        return array_values($out);
    }

    /** Definitions without callbacks, translated, for the admin screen. */
    public static function forClient(array $defs): array
    {
        return array_map(function ($f) {
            unset($f['sanitize'], $f['render']);
            $f = array_filter($f, fn ($v) => ! is_object($v)); // closures and objects can't go to the browser
            try {
                return I18n::strings($f, ['label', 'description', 'placeholder']);
            } catch (\Throwable) {
                return $f;
            }
        }, $defs);
    }

    /** Saved values (or defaults) for a term. */
    public static function values(Term $term, array $defs): array
    {
        $values = [];
        foreach ($defs as $f) {
            $values[$f['name']] = $term->getMeta($f['name'], $f['default']);
        }

        return $values;
    }

    /** Thumbnails for image fields that have a picture. */
    public static function previews(array $values, array $defs): array
    {
        $ids = [];
        foreach ($defs as $f) {
            if ($f['type'] === 'media' && (int) ($values[$f['name']] ?? 0) > 0) {
                $ids[] = (int) $values[$f['name']];
            }
        }
        if (! $ids) {
            return [];
        }
        try {
            return Media::whereIn('id', array_unique($ids))->get()->mapWithKeys(fn ($m) => [$m->id => $m->sizeUrl('thumbnail')])->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /** Save what the form sent for the defined fields; returns the saved values. */
    public static function save(Term $term, array $input, string $taxonomy): array
    {
        $saved = [];
        foreach (self::definitions($taxonomy, $term) as $f) {
            $name = $f['name'];
            $isBox = in_array($f['type'], ['checkbox', 'toggle'], true);
            if (! array_key_exists($name, $input) && ! $isBox) {
                continue;
            }
            $value = self::clean($f, $input[$name] ?? null);
            if (isset($f['sanitize']) && is_callable($f['sanitize'])) {
                $value = call_user_func($f['sanitize'], $value, $term);
            }
            $value = Hook::process("term_field:clean:{$name}", $value, $f, $term);
            if ($value === null || $value === '' || $value === []) {
                $term->deleteMeta($name);
            } else {
                $term->setMeta($name, $value);
            }
            $saved[$name] = $value;
        }
        if ($saved) {
            Hook::trigger('term:meta_saved', $term, $saved, $taxonomy);
        }

        return $saved;
    }

    /** Clean a value by the field's type. */
    public static function clean(array $f, mixed $v): mixed
    {
        $choices = array_map('strval', array_keys(self::choiceMap($f['choices'] ?? [])));

        return match ($f['type']) {
            'checkbox', 'toggle' => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? '1' : '',
            'number', 'range' => is_numeric($v) ? $v + 0 : null,
            'media' => (int) $v > 0 ? (int) $v : null,
            'checkboxes', 'multiselect' => array_values(array_filter(array_map('strval', (array) $v), fn ($x) => ! $choices || in_array($x, $choices, true))),
            'select', 'radio', 'page', 'category', 'role' => is_scalar($v) && ($v === '' || ! $choices || in_array((string) $v, $choices, true)) ? (string) $v : ($f['default'] ?? null),
            'color' => is_string($v) && preg_match('/^#[0-9a-f]{3,8}$/i', trim($v)) ? strtolower(trim($v)) : null,
            'url' => is_string($v) && preg_match('#^(https?://|/)#i', trim($v)) ? mb_substr(trim($v), 0, 2000) : null,
            'email' => is_string($v) && filter_var(trim($v), FILTER_VALIDATE_EMAIL) ? trim($v) : null,
            'textarea' => is_scalar($v) ? Safe::multiline((string) $v) : null,
            'code', 'html' => is_scalar($v) ? (string) $v : null,
            default => is_array($v) ? $v : (is_scalar($v) ? Safe::text((string) $v) : null),
        };
    }

    private static function choiceMap(mixed $choices): array
    {
        if (! is_array($choices)) {
            return [];
        }
        if (array_is_list($choices)) {
            $map = [];
            foreach ($choices as $c) {
                is_array($c) ? $map[(string) ($c['value'] ?? '')] = $c['label'] ?? '' : $map[(string) $c] = $c;
            }

            return $map;
        }

        return $choices;
    }
}
