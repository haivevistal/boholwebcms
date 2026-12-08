<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\ContentBlocks\ContentBlockManager;
use App\Http\Controllers\Controller;
use App\Sdk\Account;
use App\Sdk\I18n;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Design and Branding → Content Blocks.
 */
class WidgetController extends Controller
{
    public function index(ContentBlockManager $widgets)
    {
        $types = [];
        foreach ($widgets->types() as $slug => $type) {
            if (! Account::can($type['permission'] ?? 'templates.customize')) {
                continue;
            }
            $types[] = [
                'type' => $slug,
                'name' => __((string) $type['name']),
                'description' => __((string) $type['description']),
                'icon' => (string) $type['icon'],
                'fields' => array_map(fn ($f) => I18n::strings($this->fieldForEditor($f), ['label', 'description', 'placeholder']), $widgets->fields($slug)),
                'defaults' => (object) $widgets->defaults($slug),
            ];
        }
        usort($types, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        $state = $widgets->state();
        $areas = [];
        foreach ($widgets->areas() as $id => $area) {
            $areas[] = ['id' => (string) $id, 'name' => $area['name'], 'description' => $area['description'], 'widgets' => $state['areas'][$id] ?? []];
        }

        return Inertia::render('Appearance/Widgets', [
            'types' => $types,
            'areas' => $areas,
            'inactive' => $state['inactive'],
            'max' => ContentBlockManager::MAX_PER_AREA,
            'template' => app(\App\Cms\Extensions\TemplateManager::class)->active()['name'] ?? null,
        ]);
    }

    public function update(Request $request, ContentBlockManager $widgets)
    {
        $data = $request->validate([
            'areas' => 'array',
            'areas.*' => 'array|max:'.ContentBlockManager::MAX_PER_AREA,
            'areas.*.*' => 'array',
            'areas.*.*.type' => 'required|string|max:60',
            'inactive' => 'array|max:'.ContentBlockManager::MAX_PER_AREA,
            'inactive.*' => 'array',
        ]);

        // Widget types the user may not add can still be moved, but not created.
        $allowed = fn (array $w) => ($t = $widgets->type((string) ($w['type'] ?? ''))) && (Account::can($t['permission'] ?? 'templates.customize') || $this->exists($widgets, (string) ($w['id'] ?? '')));
        // validated() keeps only the keys that have rules ("type"), so read the blocks themselves — with their
        // id and settings — from the input; ContentBlockManager::save() cleans every field.
        $input = (array) $request->input('areas', []);
        $areas = [];
        foreach (array_keys($data['areas'] ?? []) as $area) {
            $areas[$area] = array_values(array_filter(array_filter((array) ($input[$area] ?? []), 'is_array'), $allowed));
        }
        $inactive = array_values(array_filter(array_filter((array) $request->input('inactive', []), 'is_array'), $allowed));

        $widgets->save($areas, $inactive);

        return back()->with('success', 'Widgets saved.');
    }

    protected function exists(ContentBlockManager $widgets, string $id): bool
    {
        $state = $widgets->state();
        foreach (array_merge($state['inactive'], ...array_values($state['areas'] ?: [[]])) as $w) {
            if (($w['id'] ?? null) === $id) {
                return true;
            }
        }

        return false;
    }

    /** Choices as an ordered list so numeric keys keep their order in JSON. */
    protected function fieldForEditor(array $field): array
    {
        if (isset($field['choices']) && is_array($field['choices']) && ! array_is_list($field['choices'])) {
            $field['choices'] = array_map(fn ($value, $label) => ['value' => (string) $value, 'label' => (string) $label], array_keys($field['choices']), $field['choices']);
        }
        if (($field['type'] ?? '') === 'url') {
            $field['type'] = 'text';
        }

        return $field;
    }
}
