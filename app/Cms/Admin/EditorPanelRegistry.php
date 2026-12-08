<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Admin;

use App\Models\Entry;
use App\Sdk\Account;
use App\Sdk\Hook;

/**
 * Editor panels on the entry editor.
 *
 * Declarative (values saved to entry meta automatically):
 *   Panel::editorPanel('product_data', [
 *       'title' => 'Product data', 'types' => 'product', 'column' => 'main',
 *       'fields' => [
 *           ['name' => '_price', 'label' => 'Price', 'type' => 'number', 'attributes' => ['step' => '0.01']],
 *           ['name' => '_sku',   'label' => 'SKU'],
 *       ],
 *   ]);
 *
 * Or HTML (inputs named "editor_panel[...]" are posted back; handle them on "entry:saved"):
 *   Panel::editorPanel('seo', ['title' => 'SEO', 'types' => ['entry', 'page'], 'render' => fn (Entry $entry) => '<input name="editor_panel[seo_title]">']);
 */
class EditorPanelRegistry
{
    /** @var array<string, array> */
    protected array $boxes = [];

    /** @param string|array|\Closure $types type names, '*', or fn (string $type, array $typeArgs): bool */
    public function add(string $id, string $title, string|array|\Closure $types, array $options = []): void
    {
        $this->boxes[$id] = array_merge([
            'id' => $id,
            'title' => $title,
            'types' => $types instanceof \Closure ? $types : (array) $types,
            'column' => 'main',   // main | side
            'order' => 10,
            'fields' => [],
            'render' => null,
            'permission' => null,
        ], $options);
    }

    public function remove(string $id): void
    {
        unset($this->boxes[$id]);
    }

    /**
     * @return array<int, array>
     */
    public function forType(string $type): array
    {
        $args = app(\App\Cms\Content\EntryTypeRegistry::class)->get($type) ?? [];
        $boxes = array_filter($this->boxes, fn ($b) => $b['types'] instanceof \Closure
            ? (bool) ($b['types'])($type, $args)
            : in_array($type, $b['types'], true) || in_array('*', $b['types'], true));
        $boxes = Hook::process('admin:editor_panels', $boxes, $type);
        uasort($boxes, fn ($a, $b) => $a['order'] <=> $b['order']);

        return array_values(array_filter($boxes, fn ($b) => ! $b['permission'] || Account::can($b['permission'])));
    }

    /**
     * Data for the editor UI.
     */
    public function resolveFor(string $type, ?Entry $entry): array
    {
        return array_map(function ($box) use ($entry) {
            $values = [];
            $previews = [];
            foreach ($box['fields'] as $i => $field) {
                $field = array_merge(['name' => null, 'label' => null, 'type' => 'text', 'default' => null, 'choices' => [], 'description' => null, 'attributes' => [], 'placeholder' => null], $field);
                if (is_callable($field['choices'])) {
                    $field['choices'] = call_user_func($field['choices']);
                }
                $box['fields'][$i] = $field;
                if ($field['name']) {
                    $values[$field['name']] = $entry ? ($entry->getMeta($field['name']) ?? $field['default']) : $field['default'];
                    // Thumbnails for image fields that already have a picture.
                    if ($field['type'] === 'media' && (int) $values[$field['name']] > 0 && ($m = \App\Models\Media::find((int) $values[$field['name']]))) {
                        $previews[(int) $m->id] = $m->sizeUrl('thumbnail');
                    }
                }
            }

            $html = null;
            if ($box['render']) {
                $html = (string) call_user_func($box['render'], $entry);
            }

            return [
                'id' => $box['id'],
                'title' => $box['title'],
                'column' => $box['column'] === 'side' ? 'side' : 'main',
                'fields' => array_map(fn ($f) => array_diff_key($f, ['sanitize' => 1]), $box['fields']),
                'values' => $values,
                'previews' => (object) $previews,
                'html' => $html,
            ];
        }, $this->forType($type));
    }

    /**
     * Persist declarative editor panel fields.
     */
    public function save(Entry $entry, array $input): void
    {
        foreach ($this->forType($entry->type) as $box) {
            foreach ($box['fields'] as $field) {
                $name = $field['name'] ?? null;
                if (! $name || ! array_key_exists($name, $input)) {
                    continue;
                }
                $value = $input[$name];
                if (isset($field['sanitize']) && is_callable($field['sanitize'])) {
                    $value = call_user_func($field['sanitize'], $value);
                } elseif (($field['type'] ?? 'text') === 'checkbox' || ($field['type'] ?? '') === 'toggle') {
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0';
                }
                $entry->setMeta($name, Hook::process("entry:meta:clean:{$name}", $value, $entry));
            }
        }
    }
}
