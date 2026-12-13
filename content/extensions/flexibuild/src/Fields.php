<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Dynamic data from custom fields:
 *  - EntryField (field groups, incl. options pages)  → {{entryfield.name}}, {{entryfield.name.url}}, {{entryfield.option.name}}
 *  - plain entry meta ("custom fields")               → {{entry.meta.key}}
 *
 * The editor's dynamic-data picker lists the real field names, and the tokens resolve on the server
 * (EntryField's own `flexibuild:token` handler first; FlexiBuild falls back to EntryField::get()).
 */

namespace FlexiBuild;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class Fields
{
    /** Field types that hold no value. */
    private const LAYOUT_TYPES = ['message', 'accordion', 'tab', 'flexible_content', 'repeater', 'clone'];

    private const IMAGE_TYPES = ['image', 'file'];

    private const HTML_TYPES = ['wysiwyg', 'oembed'];

    private static ?array $groups = null;

    public static function entryFieldActive(): bool
    {
        return class_exists('EntryField\\EntryField') || class_exists('EntryField');
    }

    private static function api(): ?string
    {
        foreach (['EntryField\\EntryField', 'EntryField'] as $c) {
            if (class_exists($c)) {
                return $c;
            }
        }

        return null;
    }

    /** EntryField field groups, normalised: [['title', 'options' => bool, 'fields' => [['name','label','type']]]]. */
    public static function entryFieldGroups(): array
    {
        if (self::$groups !== null) {
            return self::$groups;
        }
        $raw = [];
        if (self::entryFieldActive()) {
            $api = self::api();
            foreach (['groups', 'getGroups', 'fieldGroups', 'getFieldGroups'] as $m) {
                if ($api && method_exists($api, $m)) {
                    try {
                        $raw = (array) $api::$m();
                    } catch (\Throwable) {
                    }
                    if ($raw) {
                        break;
                    }
                }
            }
            if (! $raw) {
                $raw = (array) Compat::process('entryfield:field_groups', []);
            }
            if (! $raw) {
                $raw = self::groupsFromTable();
            }
        }
        self::$raw = $raw;
        $out = [];
        foreach ($raw as $g) {
            $g = self::arr($g);
            $fields = self::arr($g['fields'] ?? []);
            if (! $fields) {
                continue;
            }
            $isOptions = false;
            foreach (self::arr($g['location'] ?? []) as $or) {
                foreach (self::arr($or) as $rule) {
                    $rule = self::arr($rule);
                    if (($rule['param'] ?? '') === 'options_page') {
                        $isOptions = true;
                    }
                }
            }
            $list = [];
            foreach ($fields as $f) {
                $f = self::arr($f);
                $name = (string) ($f['name'] ?? '');
                $type = (string) ($f['type'] ?? 'text');
                if ($name === '' || in_array($type, self::LAYOUT_TYPES, true)) {
                    continue;
                }
                if ($type === 'group') {
                    foreach (self::arr($f['sub_fields'] ?? $f['fields'] ?? []) as $sub) {
                        $sub = self::arr($sub);
                        if (! empty($sub['name']) && ! in_array($sub['type'] ?? '', self::LAYOUT_TYPES, true)) {
                            $list[] = ['name' => $name.'.'.$sub['name'], 'label' => ($f['label'] ?? $name).' → '.($sub['label'] ?? $sub['name']), 'type' => (string) ($sub['type'] ?? 'text')];
                        }
                    }
                    continue;
                }
                $list[] = ['name' => $name, 'label' => (string) ($f['label'] ?? $name), 'type' => $type];
            }
            if ($list) {
                $out[] = ['title' => (string) ($g['title'] ?? 'Fields'), 'options' => $isOptions, 'fields' => $list];
            }
        }

        return self::$groups = (array) Compat::process('flexibuild:entryfield_groups', $out);
    }

    private static array $raw = [];

    /**
     * Repeater and Flexible Content fields, for the Repeater Loop and Flexible Content elements:
     * [['name', 'label', 'type' => repeater|flexible_content, 'group', 'options', 'sub' => [names], 'layouts' => [['name','label','sub']]]].
     */
    public static function loopFields(): array
    {
        self::entryFieldGroups();
        $out = [];
        $walk = function (array $fields, string $prefix, string $group, bool $options) use (&$walk, &$out) {
            foreach ($fields as $f) {
                $f = self::arr($f);
                $name = (string) ($f['name'] ?? '');
                $type = (string) ($f['type'] ?? '');
                if ($name === '') {
                    continue;
                }
                if ($type === 'repeater') {
                    $subs = self::arr($f['sub_fields'] ?? $f['fields'] ?? []);
                    $out[] = ['name' => $name, 'label' => (string) ($f['label'] ?? $name), 'type' => 'repeater', 'group' => $group, 'options' => $options, 'nested' => $prefix !== '',
                        'sub' => array_values(array_filter(array_map(fn ($x) => (string) (self::arr($x)['name'] ?? ''), $subs)))];
                    $walk($subs, $prefix.$name.'.', $group, $options);
                } elseif (in_array($type, ['flexible_content', 'flexible', 'flex'], true)) {
                    $layouts = [];
                    foreach (self::arr($f['layouts'] ?? []) as $k => $l) {
                        $l = self::arr($l);
                        $subs = self::arr($l['sub_fields'] ?? $l['fields'] ?? []);
                        $layouts[] = ['name' => (string) ($l['name'] ?? (is_string($k) ? $k : '')), 'label' => (string) ($l['label'] ?? $l['name'] ?? $k),
                            'sub' => array_values(array_filter(array_map(fn ($x) => (string) (self::arr($x)['name'] ?? ''), $subs)))];
                        $walk($subs, $prefix.$name.'.', $group, $options);
                    }
                    $out[] = ['name' => $name, 'label' => (string) ($f['label'] ?? $name), 'type' => 'flexible_content', 'group' => $group, 'options' => $options, 'nested' => $prefix !== '', 'layouts' => array_values(array_filter($layouts, fn ($l) => $l['name'] !== ''))];
                } elseif ($type === 'group') {
                    $walk(self::arr($f['sub_fields'] ?? $f['fields'] ?? []), $prefix, $group, $options);
                }
            }
        };
        foreach (self::$raw as $g) {
            $g = self::arr($g);
            $isOptions = str_contains(json_encode($g['location'] ?? []) ?: '', 'options_page');
            $walk(self::arr($g['fields'] ?? []), '', (string) ($g['title'] ?? 'Fields'), $isOptions);
        }

        return (array) Compat::process('flexibuild:loop_fields', $out);
    }

    /** Field groups straight from EntryField's table (when its PHP API doesn't list them). */
    private static function groupsFromTable(): array
    {
        try {
            if (! Schema::hasTable('entryfield_groups')) {
                return [];
            }
            $rows = DB::table('entryfield_groups')->limit(200)->get();
        } catch (\Throwable) {
            return [];
        }
        $out = [];
        foreach ($rows as $row) {
            $r = (array) $row;
            if (isset($r['active']) && ! $r['active']) {
                continue;
            }
            $g = ['title' => $r['title'] ?? ''];
            foreach (['fields', 'location'] as $k) {
                if (isset($r[$k])) {
                    $g[$k] = is_string($r[$k]) ? json_decode($r[$k], true) : $r[$k];
                }
            }
            foreach (['data', 'definition', 'config', 'content', 'settings'] as $k) {
                if (empty($g['fields']) && isset($r[$k])) {
                    $d = is_string($r[$k]) ? json_decode($r[$k], true) : (array) $r[$k];
                    if (is_array($d)) {
                        $g += $d;
                    }
                }
            }
            $out[] = $g;
        }

        return $out;
    }

    /** Plain custom-field (entry meta) keys in use — the preview entry's first, then the site's. */
    public static function metaKeys(?array $entry = null): array
    {
        $keys = [];
        $model = $entry['raw'] ?? null;
        if (is_object($model)) {
            try {
                $meta = $model->meta ?? null;
                foreach ((is_iterable($meta) ? $meta : []) as $k => $m) {
                    $keys[] = is_object($m) ? (string) ($m->key ?? $m->meta_key ?? '') : (string) $k;
                }
            } catch (\Throwable) {
            }
        }
        foreach ([['entry_meta', 'key'], ['entry_meta', 'meta_key'], ['entries_meta', 'key'], ['entrymeta', 'meta_key'], ['meta', 'key']] as [$table, $col]) {
            try {
                if (Schema::hasTable($table) && Schema::hasColumn($table, $col)) {
                    $keys = array_merge($keys, DB::table($table)->distinct()->orderBy($col)->limit(300)->pluck($col)->all());
                    break;
                }
            } catch (\Throwable) {
            }
        }
        $efNames = [];
        foreach (self::entryFieldGroups() as $g) {
            foreach ($g['fields'] as $f) {
                $efNames[] = explode('.', $f['name'])[0];
            }
        }
        $keys = array_values(array_unique(array_filter(array_map('strval', $keys), fn ($k) => $k !== '' && $k[0] !== '_' && ! in_array($k, $efNames, true) && ! str_starts_with($k, 'flx') && preg_match('/^[A-Za-z0-9_\-]+$/', $k))));

        return array_slice((array) Compat::process('flexibuild:meta_keys', $keys, $entry), 0, 150);
    }

    /** Tokens for the editor's dynamic-data picker. */
    public static function tokens(?array $previewEntry = null): array
    {
        $out = [];
        foreach (self::entryFieldGroups() as $g) {
            foreach ($g['fields'] as $f) {
                $base = ($g['options'] ? 'entryfield.option.' : 'entryfield.').$f['name'];
                $group = 'Entry Fields: '.$g['title'];
                $kind = in_array($f['type'], self::IMAGE_TYPES, true) ? 'image' : (in_array($f['type'], ['url', 'page_link', 'link'], true) ? 'url' : 'text');
                if ($kind === 'image') {
                    $out[] = ['group' => $group, 'token' => $base.'.url', 'label' => $f['label'].' (URL)', 'kind' => 'image'];
                    $out[] = ['group' => $group, 'token' => $base.'.alt', 'label' => $f['label'].' (alt text)', 'kind' => 'text'];
                } elseif ($f['type'] === 'link') {
                    $out[] = ['group' => $group, 'token' => $base.'.url', 'label' => $f['label'].' (URL)', 'kind' => 'url'];
                    $out[] = ['group' => $group, 'token' => $base.'.title', 'label' => $f['label'].' (text)', 'kind' => 'text'];
                } else {
                    $out[] = ['group' => $group, 'token' => $base, 'label' => $f['label'], 'kind' => $kind];
                }
            }
        }
        foreach (self::metaKeys($previewEntry) as $k) {
            $out[] = ['group' => 'Custom fields', 'token' => 'entry.meta.'.$k, 'label' => $k, 'kind' => 'text'];
        }

        return $out;
    }

    /** {{entryfield.name[.sub]}} / {{entryfield.option.name}} when EntryField didn't answer the token itself. */
    public static function entryFieldToken(array $parts, array $ctx): array
    {
        $api = self::api();
        if (! $api || ! method_exists($api, 'get') || ! $parts) {
            return [null, false];
        }
        $where = ($ctx['entry']['id'] ?? null);
        if ($parts[0] === 'option' || $parts[0] === 'options') {
            array_shift($parts);
            $where = 'option';
        }
        $name = array_shift($parts);
        if ($name === null || $name === '') {
            return [null, false];
        }
        try {
            $value = $where === null ? $api::get($name) : $api::get($name, $where);
        } catch (\Throwable) {
            return [null, false];
        }
        foreach ($parts as $p) {
            $value = is_array($value) ? ($value[$p] ?? null) : (is_object($value) ? ($value->{$p} ?? null) : null);
        }
        $type = self::fieldType($name);
        if (is_array($value)) {
            if (isset($value['url'])) {
                return [(string) $value['url'], false];
            }
            if (isset($value['title']) && isset($value['id'])) {
                return [(string) $value['title'], false];
            }
            $flat = array_filter($value, 'is_scalar');

            return [$flat ? implode(', ', $flat) : null, false];
        }
        if ($value === null || $value === false) {
            return [null, false];
        }
        if (is_bool($value)) {
            return [$value ? 'Yes' : 'No', false];
        }
        if (in_array($type, self::HTML_TYPES, true)) {
            return [self::cleanHtml((string) $value), true];
        }

        return [(string) $value, false];
    }

    /** A field's raw value through EntryField (EntryField::get), or null when EntryField isn't active. */
    public static function value(string $name, $where = null)
    {
        $api = self::api();
        if (! $api || ! method_exists($api, 'get')) {
            return null;
        }
        try {
            return $where === null || $where === 0 ? $api::get($name) : $api::get($name, $where);
        } catch (\Throwable) {
            return null;
        }
    }

    /** Any field value as token output: images → URL, links → URL, entries → title, lists → joined, rich text → cleaned HTML. */
    public static function format($value): array
    {
        if (is_object($value)) {
            $value = method_exists($value, 'toArray') ? $value->toArray() : get_object_vars($value);
        }
        if (is_array($value)) {
            foreach (['url', 'src', 'href'] as $k) {
                if (isset($value[$k]) && is_string($value[$k])) {
                    return [$value[$k], false];
                }
            }
            if (isset($value['title']) && is_scalar($value['title'])) {
                return [(string) $value['title'], false];
            }
            if (isset($value['name']) && is_scalar($value['name'])) {
                return [(string) $value['name'], false];
            }
            $flat = array_filter($value, 'is_scalar');

            return [$flat ? implode(', ', $flat) : null, false];
        }
        if ($value === null || $value === false || $value === '') {
            return [null, false];
        }
        if (is_bool($value)) {
            return [$value ? 'Yes' : 'No', false];
        }
        $str = (string) $value;
        if (preg_match('/<(p|br|strong|em|a|ul|ol|li|h[1-6]|span|img|blockquote)\b/i', $str)) {
            return [self::cleanHtml($str), true];
        }

        return [$str, false];
    }

    /** Rich text from a field, made safe to print (the CMS's Safe::richText(), or a strict fallback). */
    public static function cleanHtml(string $html): string
    {
        $c = Compat::sdk('Safe');
        if ($c && method_exists($c, 'richText')) {
            return (string) $c::richText($html);
        }
        $html = preg_replace('#<(script|style|iframe|object|embed|form|input|button|textarea|select)\b[^>]*>.*?</\1>#is', '', $html) ?? '';
        $html = strip_tags($html, '<p><br><strong><b><em><i><u><s><a><ul><ol><li><h1><h2><h3><h4><h5><h6><blockquote><code><pre><span><img><figure><figcaption><table><thead><tbody><tr><th><td><hr><sub><sup>');
        $html = preg_replace('#\s+on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)#i', '', $html) ?? '';

        return preg_replace('#(href|src)\s*=\s*(["\']?)\s*(javascript|vbscript|data):[^"\'\s>]*\2#i', '$1="#"', $html) ?? '';
    }

    private static function fieldType(string $name): string
    {
        foreach (self::entryFieldGroups() as $g) {
            foreach ($g['fields'] as $f) {
                if ($f['name'] === $name) {
                    return $f['type'];
                }
            }
        }

        return '';
    }

    private static function arr($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (is_string($v) && $v !== '' && ($v[0] === '[' || $v[0] === '{')) {
            return (array) json_decode($v, true);
        }
        if (is_object($v)) {
            return method_exists($v, 'toArray') ? (array) $v->toArray() : get_object_vars($v);
        }

        return [];
    }
}
