<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\SettingsRegistry;
use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Inertia\Inertia;

/**
 * Renders and saves every settings page registered with Panel::settingsPage()
 * — core (General, Writing, Reading, ...) and extension pages alike.
 */
class SettingsController extends Controller
{
    public function __construct(protected SettingsRegistry $settings) {}

    public function show(string $page)
    {
        $definition = $this->settings->resolve($page) ?? abort(404);
        $this->authorizePermission($definition['permission']);

        return Inertia::render('Settings/Page', [
            'page' => $definition,
            'roles' => Role::orderBy('id')->pluck('name', 'slug'),
            'mediaPreviews' => $this->mediaPreviews($definition),
        ]);
    }

    public function update(Request $request, string $page)
    {
        $definition = $this->settings->resolve($page) ?? abort(404);
        $this->authorizePermission($definition['permission']);

        $fields = $this->settings->fields($page);
        $input = (array) $request->input('values', []);

        $rules = [];
        foreach ($fields as $name => $field) {
            if ($field['rules']) {
                $rules[$name] = $field['rules'];
            }
        }
        $validator = Validator::make($input, $rules, [], collect($fields)->mapWithKeys(fn ($f, $n) => [$n => $f['label'] ?: $n])->all());
        if ($validator->fails()) {
            return back()->withErrors(collect($validator->errors()->messages())->mapWithKeys(fn ($m, $k) => ["values.{$k}" => $m[0]])->all())->withInput();
        }

        Hook::trigger("settings_page:saving:{$page}", $input);

        foreach ($fields as $name => $field) {
            if (! array_key_exists($name, $input) && ! in_array($field['type'], ['checkbox', 'toggle'], true)) {
                continue;
            }
            if ($field['type'] === 'password' && ($input[$name] ?? '') === '') {
                continue; // blank = keep the saved password
            }
            $value = $this->cast($field, $input[$name] ?? null);
            if (is_callable($field['sanitize'])) {
                $value = call_user_func($field['sanitize'], $value);
            }
            $value = Hook::process("setting:clean:{$name}", $value, $name);
            Setting::set($name, $value);
        }

        Hook::trigger("settings_page:saved:{$page}", $input);
        Hook::trigger('settings_page:saved', $page, $input);

        return back()->with('success', 'Settings saved.');
    }

    protected function cast(array $field, mixed $value): mixed
    {
        return match ($field['type']) {
            'checkbox', 'toggle' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'number' => is_numeric($value) ? $value + 0 : ($field['default'] ?? 0),
            'page', 'category', 'media' => (int) $value,
            'email' => is_string($value) ? trim($value) : '',
            'url' => is_string($value) ? trim($value) : '',
            'textarea', 'code' => (string) $value,
            'select', 'radio', 'role', 'timezone' => is_array($value) ? null : (string) $value,
            'multiselect', 'checkboxes' => array_values((array) $value),
            default => is_string($value) ? Safe::text($value) : $value,
        };
    }

    protected function mediaPreviews(array $definition): array
    {
        $ids = [];
        foreach ($definition['sections'] as $section) {
            foreach ($section['fields'] as $field) {
                if ($field['type'] === 'media' && ($v = $definition['values'][$field['name']] ?? null)) {
                    $ids[] = (int) $v;
                }
            }
        }

        return \App\Models\Media::whereIn('id', $ids)->get()->mapWithKeys(fn ($m) => [$m->id => $m->sizeUrl('thumbnail')])->all();
    }
}
