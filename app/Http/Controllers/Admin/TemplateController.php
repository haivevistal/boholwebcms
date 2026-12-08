<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Extensions\TemplateManager;
use App\Cms\Updates\PackageDirectory;
use App\Http\Controllers\Admin\Concerns\ManagesPackages;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\Media;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

class TemplateController extends Controller
{
    use ManagesPackages;

    public function __construct(protected TemplateManager $templates) {}

    public function index(Request $request)
    {
        $active = $this->templates->activeSlug();

        $updates = $this->packageUpdates('template');

        return Inertia::render('Appearance/Templates', [
            'templates' => collect($this->templates->all(true))->map(fn ($t) => [
                'slug' => $t['slug'],
                'name' => $t['name'],
                'description' => $t['description'],
                'version' => $t['version'],
                'author' => $t['author'],
                'author_uri' => $t['author_uri'],
                'tags' => $t['tags'],
                'parent' => $t['parent'],
                'screenshot' => $t['screenshot'] ? $this->templates->assetUrl($t, $t['screenshot']) : null,
                'active' => $t['slug'] === $active,
                'built' => is_file($t['dir'].'/'.$t['script']),
                'update' => $updates[$t['slug']] ?? null,
            ])->values(),
            'updateMeta' => $this->packageMeta(),
            'licenses' => (object) $this->packageLicenses('template', array_keys($this->templates->all())),
            // Loaded when "Add New Template → Browse" opens (router.reload({ only: ['directory'] })).
            'directory' => Inertia::optional(function () use ($request) {
                $directory = app(PackageDirectory::class);

                return $directory->enabled() ? $directory->forScreen('template', $request->boolean('refresh')) : null;
            }),
            'can' => [
                'install' => Account::can('templates.install') && ! config('cms.disallow_file_mods'),
                'delete' => Account::can('templates.delete') && ! config('cms.disallow_file_mods'),
                'customize' => Account::can('templates.customize'),
                'update' => Account::can('templates.update') && ! config('cms.disallow_file_mods'),
                'switch' => Account::can('templates.switch'),
                'history' => Account::can('templates.update'),
            ],
        ]);
    }

    /** Install a template from the directory (Add New Template → Browse). */
    public function installFromDirectory(Request $request)
    {
        $data = $request->validate(['slug' => 'required|string|max:64|regex:/^[a-z0-9][a-z0-9_-]*$/', 'activate' => 'nullable|boolean', 'license_key' => 'nullable|string|max:120']);
        [$slug, $error] = $this->installDirectoryPackage('template', $data['slug'], $data['license_key'] ?? null);
        if ($error) {
            return back()->with('error', 'Installation failed: '.$error);
        }
        if ($request->boolean('activate') && Account::can('templates.switch')) {
            try {
                $this->templates->all(true);
                $this->templates->switch($slug);
            } catch (Throwable $e) {
                return back()->with('error', 'Installed, but it could not be activated: '.$e->getMessage());
            }

            return back()->with('success', 'Template installed and activated. Visit your site to see it.');
        }

        return back()->with('success', 'Template installed.');
    }

    /** Update one or more templates. */
    public function update(Request $request)
    {
        $data = $request->validate(['templates' => 'required|array|min:1|max:100', 'templates.*' => 'string|max:64']);

        return $this->packageResult(...$this->runPackageUpdates('template', $data['templates']));
    }

    public function checkUpdates()
    {
        return $this->checkPackages('template');
    }

    public function license(Request $request)
    {
        return $this->licenseAction('template', $request);
    }

    public function activate(string $slug)
    {
        try {
            $this->templates->switch($slug);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'New template activated. Visit your site to see it.');
    }

    public function upload(Request $request)
    {
        \App\Cms\Support\Uploads::check($request, 'package');
        $request->validate(['package' => 'bail|required|file|mimes:zip|max:51200', 'overwrite' => 'nullable|boolean']);

        try {
            $slug = $this->templates->installZip(\App\Cms\Support\Uploads::path($request->file('package')), (bool) $request->boolean('overwrite'));
        } catch (Throwable $e) {
            return back()->with('error', 'Installation failed: '.$e->getMessage());
        }

        return back()->with('success', "Template \"{$slug}\" installed successfully.");
    }

    public function destroy(string $slug)
    {
        try {
            $this->templates->delete($slug);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Template deleted.');
    }

    public function dismissError()
    {
        abort_unless(Account::can('templates.switch'), 403);
        Setting::set('template_error', null);

        return back();
    }

    /* ---------------------------------------------------------------------
     | Customizer
     * ------------------------------------------------------------------- */

    public function customize()
    {
        $sections = $this->sections();
        $values = [];
        foreach ($sections as $section) {
            foreach ($section['controls'] as $control) {
                $values[$control['id']] = $this->currentValue($control);
            }
        }

        // Resolve media URLs so image controls can show a preview.
        $mediaIds = collect($sections)->flatMap(fn ($s) => $s['controls'])->where('type', 'media')->map(fn ($c) => $values[$c['id']] ?? null)->filter()->all();

        return Inertia::render('Appearance/Customize', [
            'template' => ['slug' => $this->templates->activeSlug(), 'name' => $this->templates->active()['name'] ?? ''],
            'sections' => $sections,
            'values' => $values,
            'media' => Media::whereIn('id', $mediaIds)->get()->mapWithKeys(fn ($m) => [$m->id => $m->sizeUrl('medium')]),
            'previewUrl' => url('/?customize_preview=1'),
        ]);
    }

    public function saveCustomize(Request $request)
    {
        $values = (array) $request->input('values', []);

        foreach ($this->sections() as $section) {
            foreach ($section['controls'] as $control) {
                if (! array_key_exists($control['id'], $values)) {
                    continue;
                }
                $value = $this->sanitize($control, $values[$control['id']]);
                $value = Hook::process("customizer:clean:{$control['id']}", $value, $control);

                if ($control['store'] === 'site') {
                    Setting::set($control['id'], $value);
                } else {
                    $this->templates->saveSetting($control['id'], $value);
                }
            }
        }

        Hook::trigger('customizer:saved', $values);

        return back()->with('success', 'Changes published.');
    }

    protected function sections(): array
    {
        $pages = fn () => ['0' => '— Select —'] + Entry::where('type', 'page')->where('status', 'publish')->orderBy('title')->pluck('title', 'id')->all();

        $sections = [
            [
                'id' => 'title_tagline', 'title' => 'Site Identity', 'priority' => 10,
                'controls' => [
                    ['id' => 'custom_logo', 'label' => 'Logo', 'type' => 'media'],
                    ['id' => 'site_title', 'label' => 'Site Title', 'type' => 'text', 'store' => 'site'],
                    ['id' => 'site_tagline', 'label' => 'Tagline', 'type' => 'text', 'store' => 'site'],
                    ['id' => 'site_favicon', 'label' => 'Site Icon', 'type' => 'media', 'store' => 'site', 'description' => 'Square image, at least 512 × 512 px.'],
                    ['id' => 'display_header_text', 'label' => 'Show the site title and tagline', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            [
                'id' => 'static_front_page', 'title' => 'Homepage Settings', 'priority' => 120,
                'description' => 'You can choose what’s displayed on the homepage of your site.',
                'controls' => [
                    ['id' => 'home_shows', 'label' => 'Your homepage displays', 'type' => 'radio', 'store' => 'site',
                        'choices' => ['entries' => 'Your latest entries', 'page' => 'A static page'], 'refresh' => true],
                    ['id' => 'home_page', 'label' => 'Homepage', 'type' => 'select', 'store' => 'site', 'choices' => $pages, 'refresh' => true],
                    ['id' => 'entries_page', 'label' => 'Entries page', 'type' => 'select', 'store' => 'site', 'choices' => $pages, 'refresh' => true],
                ],
            ],
            [
                'id' => 'custom_css', 'title' => 'Additional CSS', 'priority' => 200,
                'description' => 'CSS added here loads on every page, after the template’s own styles.',
                'controls' => [
                    ['id' => 'custom_css', 'label' => 'CSS', 'type' => 'code', 'attributes' => ['language' => 'css']],
                ],
            ],
        ];

        // Layout widths, for templates that support them ("layout" in template.json).
        if ($layout = $this->templates->layoutDefaults()) {
            $sections[] = [
                'id' => 'layout', 'title' => 'Layout', 'priority' => 30,
                'description' => 'How wide the header, the footer and the content are. “Site width” keeps them centred at the width below; “Full width” stretches them across the window.',
                'controls' => [
                    ['id' => 'layout_width', 'label' => 'Site width (px)', 'type' => 'range', 'default' => $layout['width'], 'attributes' => ['min' => 640, 'max' => 2400, 'step' => 10]],
                    ['id' => 'layout_header', 'label' => 'Header', 'type' => 'radio', 'default' => $layout['header'],
                        'choices' => ['contained' => 'Site width', 'full' => 'Full width']],
                    ['id' => 'layout_content', 'label' => 'Content', 'type' => 'radio', 'default' => $layout['content'],
                        'choices' => ['contained' => 'Site width', 'full' => 'Full width', 'custom' => 'Custom width']],
                    ['id' => 'layout_content_width', 'label' => 'Custom content width (px)', 'type' => 'range', 'default' => $layout['content_width'],
                        'description' => 'Used when Content is “Custom width”. Pages with their own layout (such as Full Width) keep it.',
                        'attributes' => ['min' => 480, 'max' => 2400, 'step' => 10]],
                    ['id' => 'layout_footer', 'label' => 'Footer', 'type' => 'radio', 'default' => $layout['footer'],
                        'choices' => ['contained' => 'Site width', 'full' => 'Full width']],
                ],
            ];
        }

        // Template-defined sections (template.json "customizer"), parent first.
        foreach ($this->templates->stack() as $template) {
            foreach ($template['customizer'] as $i => $section) {
                $section['priority'] ??= 50 + $i;
                $sections[] = $section;
            }
        }

        $sections = Hook::process('customizer:sections', $sections);

        return collect($sections)
            ->map(function ($section) {
                $section['controls'] = array_map(function ($c) {
                    $c = array_merge(['type' => 'text', 'store' => 'template', 'default' => null, 'choices' => [], 'description' => null, 'refresh' => false, 'attributes' => []], $c);
                    if (is_callable($c['choices'])) {
                        $c['choices'] = call_user_func($c['choices']);
                    }

                    return $c;
                }, $section['controls'] ?? []);
                $section['priority'] ??= 100;

                return $section;
            })
            ->sortBy('priority')->values()->all();
    }

    protected function currentValue(array $control): mixed
    {
        if ($control['store'] === 'site') {
            return Setting::get($control['id'], $control['default']);
        }

        return $this->templates->settings()[$control['id']] ?? $control['default'];
    }

    protected function sanitize(array $control, mixed $value): mixed
    {
        return match ($control['type']) {
            'checkbox', 'toggle' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'number', 'range' => is_numeric($value) ? $value + 0 : null,
            'color' => preg_match('/^#([0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i', (string) $value) ? $value : null,
            'media' => $value ? (int) $value : null,
            'url' => Safe::url((string) $value) !== '' ? (string) $value : '',
            'select', 'radio' => array_key_exists((string) $value, $control['choices']) ? $value : $control['default'],
            'code' => str_replace('</style', '', (string) $value),
            'textarea' => (string) $value,
            default => is_string($value) ? Safe::text($value) : $value,
        };
    }
}
