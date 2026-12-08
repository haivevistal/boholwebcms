<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Frontend;

use App\Cms\Frontend\RequestResolver;
use App\Cms\Frontend\TemplateData;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Sdk\Hook;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

/**
 * Renders every front-end URL through the active template.
 *
 * The server resolves the URL (permalinks → query → template hierarchy),
 * runs content filters/shortcodes, and hands the template a single
 * "Front/Template" Inertia page. The template's React bundle picks the first
 * view in `view.templates` (the template hierarchy) that it implements.
 */
class FrontendController extends Controller
{
    public function show(Request $request, RequestResolver $resolver, TemplateData $templateData, ?string $path = null)
    {
        if (! Site::installed()) {
            return redirect()->route('install.notice');
        }

        Hook::trigger('front:before_render', $request, $path);

        $context = $resolver->resolve($request, (string) $path);

        if ($context['redirect']) {
            return redirect($context['redirect'], 301);
        }

        $props = $templateData->build($request, $context);
        $props['meta'] = $templateData->meta($context, $props);

        $response = Inertia::render('Front/Template', $props)
            ->withViewData(['meta' => $props['meta']]);

        $httpResponse = $response->toResponse($request);

        // Real status codes for crawlers / full page loads; Inertia XHR visits
        // stay 200 so the client renders the template's 404 view.
        if (! $request->header('X-Inertia')) {
            $httpResponse->setStatusCode($context['status']);
        }

        return $httpResponse;
    }

    /**
     * Unlock a password-protected entry for this session.
     */
    public function unlock(Request $request, Entry $entry)
    {
        $data = $request->validate(['password' => 'required|string']);

        $ok = $entry->password && (hash_equals((string) $entry->password, $data['password']) || (str_starts_with((string) $entry->password, '$2y$') && Hash::check($data['password'], $entry->password)));

        if (! $ok) {
            return back()->withErrors(['password' => 'Incorrect password.']);
        }

        $request->session()->put('entry_password_'.$entry->id, true);

        return redirect($entry->permalink);
    }
}
