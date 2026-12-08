<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Import\WordPressImporter;
use App\Http\Controllers\Controller;
use App\Sdk\Hook;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

/**
 * Tools → Import → WordPress: upload a WXR file, map authors and content
 * types, then import in batches (the page polls step()).
 */
class WordPressImportController extends Controller
{
    public function show(Request $request, WordPressImporter $importer)
    {
        $summary = null;
        if ($token = (string) $request->query('token')) {
            try {
                $summary = $importer->summary($token);
            } catch (Throwable $e) {
                return redirect()->route('admin.tools.import.wordpress.show')->with('error', $e->getMessage());
            }
        }

        return Inertia::render('Tools/ImportWordPress', [
            'summary' => $summary,
            'maxUpload' => min($this->bytes(ini_get('upload_max_filesize')), $this->bytes(ini_get('post_max_size'))),
            'downloadsAllowed' => true,
        ]);
    }

    public function upload(Request $request, WordPressImporter $importer)
    {
        \App\Cms\Support\Uploads::check($request, 'file');
        $request->validate(['file' => 'bail|required|file|extensions:xml|max:'.(int) Hook::process('importer:wordpress:max_kb', 512000)]);
        $file = $request->file('file');

        try {
            $token = $importer->prepare(\App\Cms\Support\Uploads::path($file), $file->getClientOriginalName());
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.tools.import.wordpress.show', ['token' => $token]);
    }

    public function start(Request $request, WordPressImporter $importer, string $token)
    {
        $options = $request->validate([
            'types' => 'array', 'types.*' => 'nullable|string|max:50',
            'taxonomies' => 'array', 'taxonomies.*' => 'nullable|string|max:50',
            'authors' => 'array', 'authors.*' => 'nullable|string|max:20',
            'attachments' => 'boolean', 'comments' => 'boolean', 'menus' => 'boolean',
            'skip_existing' => 'boolean', 'strip_blocks' => 'boolean', 'rewrite_links' => 'boolean',
        ]);

        try {
            return response()->json($importer->start($token, $options));
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage(), 'finished' => true, 'phase' => 'error'], 422);
        }
    }

    public function step(WordPressImporter $importer, string $token)
    {
        try {
            return response()->json($importer->step($token, (float) Hook::process('importer:wordpress:step_seconds', 8)));
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage(), 'finished' => true, 'phase' => 'error'], 422);
        }
    }

    public function cancel(WordPressImporter $importer, string $token)
    {
        $importer->cancel($token);

        return redirect()->route('admin.tools.import.wordpress.show')->with('success', 'The import was cancelled and its temporary files removed.');
    }

    protected function bytes(string|false $value): int
    {
        $value = trim((string) $value);
        $n = (int) $value;

        return match (strtolower(substr($value, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        } ?: PHP_INT_MAX;
    }
}
