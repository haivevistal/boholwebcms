<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\DashboardCards;
use App\Cms\Admin\ViewOptions;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Sdk\Account;
use App\Sdk\Content;
use Illuminate\Http\Request;
use Inertia\Inertia;

class DashboardController extends Controller
{
    public function index(DashboardCards $widgets, ViewOptions $screen)
    {
        if (! Account::can('entries.edit')) {
            return redirect()->route('admin.profile');
        }

        return Inertia::render('Dashboard', [
            'widgets' => $widgets->resolve(),
            'screen' => $screen->get('dashboard'),
        ]);
    }

    public function quickEntry(Request $request)
    {
        $data = $request->validate([
            'title' => 'nullable|string|max:255',
            'content' => 'nullable|string',
        ]);

        Content::save([
            'type' => 'entry',
            'status' => 'draft',
            'title' => $data['title'] ?? '',
            'content' => isset($data['content']) ? '<p>'.nl2br(e($data['content'])).'</p>' : '',
            'author_id' => Account::id(),
        ]);

        return back()->with('success', 'Draft saved.');
    }
}
