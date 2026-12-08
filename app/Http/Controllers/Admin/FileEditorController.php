<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Extensions\ExtensionManager;
use App\Cms\Extensions\FileEditor;
use App\Cms\Extensions\PackageHistory;
use App\Cms\Extensions\TemplateManager;
use App\Http\Controllers\Controller;
use App\Sdk\Hook;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

/**
 * Design and Branding → Template File Editor and Extensions → Extension File Editor.
 */
class FileEditorController extends Controller
{
    public function __construct(protected FileEditor $editor) {}

    public function template(Request $request, TemplateManager $templates)
    {
        abort_if(config('cms.disallow_file_edit'), 403, 'File editing is disabled.');

        $all = $templates->all();
        $slug = $request->query('template', $templates->activeSlug());
        abort_unless(isset($all[$slug]), 404);
        $template = $all[$slug];

        $files = $this->editor->files($template['dir']);
        $file = $request->query('file', $this->defaultFile($files, ['template.json', 'functions.php']));

        return Inertia::render('Editors/FileEditor', [
            'kind' => 'template',
            'title' => 'Edit Templates',
            'packages' => collect($all)->map(fn ($t) => ['value' => $t['slug'], 'label' => $t['name']])->values(),
            'package' => $slug,
            'packageName' => $template['name'],
            'isActive' => $slug === $templates->activeSlug(),
            'files' => $files,
            'file' => $file,
            'contents' => $file ? $this->safeRead($template['dir'], $file) : '',
            'saveUrl' => route('admin.template-editor.save'),
            'history' => $this->historyProps('template', $slug, $file),
            'notice' => 'Changes to dist/ files, template.json and functions.php apply immediately. Changes to React sources in src/ require rebuilding the template bundle (see template-kit/README.md).',
        ]);
    }

    public function saveTemplate(Request $request, TemplateManager $templates)
    {
        $data = $request->validate(['package' => 'required|string', 'file' => 'required|string', 'contents' => 'present|nullable|string']);
        $template = $templates->get($data['package']) ?? abort(404);

        return $this->save($template['dir'], $data, 'template', $data['package']);
    }

    public function extension(Request $request, ExtensionManager $extensions)
    {
        abort_if(config('cms.disallow_file_edit'), 403, 'File editing is disabled.');

        $all = $extensions->all();
        abort_if(empty($all), 404, 'No extensions installed.');

        $key = $request->query('extension', array_key_first($all));
        abort_unless(isset($all[$key]), 404);
        $extension = $all[$key];

        $root = $extension['is_folder'] ? $extension['dir'] : dirname($extension['file']);
        $files = $extension['is_folder'] ? $this->editor->files($root) : [['path' => basename($extension['file']), 'size' => filesize($extension['file'])]];
        $file = $request->query('file', basename($extension['file']));

        return Inertia::render('Editors/FileEditor', [
            'kind' => 'extension',
            'title' => 'Edit Extensions',
            'packages' => collect($all)->map(fn ($p) => ['value' => $p['key'], 'label' => $p['name']])->values(),
            'package' => $key,
            'packageName' => $extension['name'],
            'isActive' => $extensions->isActive($key),
            'files' => $files,
            'file' => $file,
            'contents' => $this->safeRead($root, $file),
            'saveUrl' => route('admin.extension-editor.save'),
            'history' => $this->historyProps('extension', $extension['slug'], $file),
            'notice' => 'Editing an active extension takes effect immediately. PHP files are syntax-checked before saving, and every save is kept under Revisions, so you can compare and restore it.',
        ]);
    }

    public function saveExtension(Request $request, ExtensionManager $extensions)
    {
        $data = $request->validate(['package' => 'required|string', 'file' => 'required|string', 'contents' => 'present|nullable|string']);
        $extension = $extensions->get($data['package']) ?? abort(404);
        $root = $extension['is_folder'] ? $extension['dir'] : dirname($extension['file']);

        return $this->save($root, $data, 'extension', $extension['slug']);
    }

    protected function save(string $root, array $data, string $kind, string $slug)
    {
        $history = app(PackageHistory::class);
        $contents = (string) ($data['contents'] ?? '');
        try {
            $before = $this->editor->read($root, $data['file']);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        try {
            $history->beforeEdit($kind, $slug, $data['file'], $before);
        } catch (Throwable $e) {
            report($e); // history is a convenience: never block a save
        }
        try {
            $this->editor->write($root, $data['file'], $contents);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        try {
            $history->recordFile($kind, $slug, $data['file'], $contents);
        } catch (Throwable $e) {
            report($e);
        }

        Hook::trigger("file_editor:saved:{$kind}", $data['package'], $data['file']);

        return back()->with('success', 'File edited successfully.');
    }

    /** Revisions of the open file, and where the package history is. */
    protected function historyProps(string $type, string $slug, ?string $file): array
    {
        try {
            $rows = $file ? app(PackageHistoryController::class)->fileRows($type, $slug, $file) : [];
        } catch (Throwable) {
            $rows = []; // table not there yet
        }

        return [
            'revisions' => $rows,
            'compareUrl' => url('/admin/package-history/files/__ID__/compare'),
            'restoreUrl' => url('/admin/package-history/files/__ID__/restore'),
            'packageUrl' => \App\Sdk\Account::can($type.'s.update') ? route('admin.package-history.show', [$type, $slug]) : null,
        ];
    }

    protected function safeRead(string $root, ?string $file): string
    {
        if (! $file) {
            return '';
        }
        try {
            return $this->editor->read($root, $file);
        } catch (Throwable) {
            abort(404, 'File not found or not editable.');
        }
    }

    protected function defaultFile(array $files, array $preferred): ?string
    {
        $paths = array_column($files, 'path');
        foreach ($preferred as $p) {
            if (in_array($p, $paths, true)) {
                return $p;
            }
        }

        return $paths[0] ?? null;
    }
}
