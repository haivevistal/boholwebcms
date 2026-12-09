<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Frontend;

use App\Cms\Extensions\TemplateManager;
use App\Sdk\I18n;
use Exception;
use Illuminate\Http\Client\StrayRequestException;
use Illuminate\Support\Facades\Http;
use Inertia\Ssr\HttpGateway;
use Inertia\Ssr\Response;

/**
 * Server-side rendering of the public site (search engines and AI crawlers get the page text in the HTML).
 *
 * Turn it on with INERTIA_SSR_ENABLED=true in .env and keep `php artisan inertia:start-ssr` running.
 * Only front-end pages are rendered on the server: the admin and the sign-in pages stay client-side.
 * If the SSR service is down or slow, the page is sent as before (rendered in the browser).
 *
 * The SSR service needs the active template's bundle (dist/template.js), which the browser loads as a
 * separate script, so the files are passed along under `_ssr`. That key never reaches the page's HTML:
 * resources/js/ssr.jsx removes it before rendering.
 */
class SsrGateway extends HttpGateway
{
    public function dispatch(array $page): ?Response
    {
        if (! $this->isFrontPage($page) || ! $this->shouldDispatch()) {
            return null;
        }

        $page['_ssr'] = [
            'scripts' => $this->templateScripts(),
            'i18n' => I18n::scriptData(),
        ];

        try {
            $response = Http::connectTimeout((float) config('inertia.ssr.connect_timeout', 1))
                ->timeout((float) config('inertia.ssr.timeout', 5))
                ->post($this->getUrl('/render'), $page)
                ->throw()
                ->json();
        } catch (Exception $e) {
            if ($e instanceof StrayRequestException) {
                throw $e;
            }

            return null;
        }

        if (! is_array($response) || ! isset($response['body']) || ! is_string($response['body']) || $response['body'] === '') {
            return null;
        }

        return new Response(implode("\n", (array) ($response['head'] ?? [])), $response['body']);
    }

    protected function isFrontPage(array $page): bool
    {
        $component = (string) ($page['component'] ?? '');
        $request = request();

        return in_array($component, ['Front/Template', 'Front/Theme'], true)
            && ! $request->is('admin', 'admin/*')
            && ! $request->query('customize_preview');
    }

    /** Absolute paths of the template stack's bundles, parent first (the order the browser loads them). */
    protected function templateScripts(): array
    {
        $scripts = [];
        try {
            foreach (app(TemplateManager::class)->stack() as $template) {
                $file = $template['script'] ? $template['dir'].'/'.$template['script'] : null;
                if ($file && is_file($file)) {
                    $scripts[] = ['slug' => $template['slug'], 'file' => realpath($file) ?: $file];
                }
            }
        } catch (\Throwable) {
        }

        return $scripts;
    }
}
