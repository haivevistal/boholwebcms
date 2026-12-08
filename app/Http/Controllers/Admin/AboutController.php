<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\AboutPage;
use App\Http\Controllers\Controller;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * About BoholwebCMS — What's New, Release History, Credits, Your Rights,
 * Privacy and Community. Opened automatically after a core update.
 */
class AboutController extends Controller
{
    public function show(Request $request, AboutPage $about)
    {
        $tabs = $about->tabList();
        $keys = array_column($tabs, 'key');
        $tab = (string) $request->query('tab', 'whats-new');
        if (! in_array($tab, $keys, true)) {
            $tab = $keys[0] ?? 'whats-new';
        }

        $about->syncVersion();
        $about->markSeen();
        Hook::trigger('admin:about:viewed', $tab);

        $data = match ($tab) {
            'whats-new' => $about->whatsNew(),
            'history' => ['releases' => $about->history()],
            'credits' => $about->credits(),
            'license' => $about->license(),
            'privacy' => $about->privacy(),
            'community' => ['links' => $about->links()],
            default => ['html' => $about->renderTab($tab) ?? ''],
        };

        return Inertia::render('About/Index', [
            'tab' => $tab,
            'tabs' => $tabs,
            'version' => $about->version(),
            'line' => $about->line(),
            'credits' => Site::credits(),
            'justUpdated' => $request->boolean('updated'),
            'data' => $data,
        ]);
    }

    /** "Dismiss" on the what's-new notice. */
    public function dismiss(AboutPage $about)
    {
        $about->markSeen();

        return back();
    }
}
