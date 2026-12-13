<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * The full-screen visual editor (outside the admin layout) and its preview canvas.
 */

namespace FlexiBuild;

final class Editor
{
    public static function url(string $kind, int $id): string
    {
        return Compat::url('/flexibuild/edit/'.$kind.'/'.$id);
    }

    public static function canEdit(string $kind, int $id): bool
    {
        if (! Compat::loggedIn()) {
            return false;
        }
        $ok = Compat::can('html.unfiltered');
        if ($ok && $kind === 'entry') {
            $entry = Compat::entry($id);
            $ok = $entry && Compat::can('entry.edit', $entry['raw'] ?? $id);
        } elseif ($ok && $kind !== 'entry') {
            $ok = Compat::can('templates.customize') || Compat::can('settings.manage');
        }

        return (bool) Compat::process('flexibuild:can_edit', $ok, $kind, $id);
    }

    /**
     * Opens the editor. Any unexpected failure is caught and shown as a readable screen
     * (with the real message for administrators) instead of a bare "500 Server Error".
     */
    public static function page(string $kind, int $id)
    {
        self::guardFatal($kind, $id);
        try {
            $response = self::build($kind, $id);
            self::$done = true;

            return $response;
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e; // 403 / 404 / redirects keep their normal behaviour
        } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return self::errorPage($e, $kind, $id);
        }
    }

    private static bool $done = false;

    /**
     * Errors PHP can't hand to a catch block (memory or time limit, a missing class on a newer core)
     * would otherwise become the bare "Server Error" page: record them and show them to administrators.
     */
    private static function guardFatal(string $kind, int $id): void
    {
        try {
            $mem = ini_get('memory_limit');
            if ($mem !== false && $mem !== '-1' && self::bytes($mem) < 512 * 1024 * 1024) {
                @ini_set('memory_limit', '512M');
            }
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }
        } catch (\Throwable) {
        }
        $admin = false;
        try {
            $admin = Compat::loggedIn() && (Compat::can('settings.manage') || Compat::can('html.unfiltered'));
        } catch (\Throwable) {
        }
        self::$done = false;
        register_shutdown_function(function () use ($kind, $id, $admin) {
            if (self::$done) {
                return;
            }
            $err = error_get_last();
            if (! $err || ! in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                return;
            }
            $msg = 'FlexiBuild editor fatal error ('.$kind.' #'.$id.'): '.$err['message'].' @ '.$err['file'].':'.$err['line'];
            self::writeLog($msg);
            if ($admin) {
                echo '<div style="position:fixed;inset:auto 16px 16px 16px;z-index:99999;background:#fff;border:2px solid #dc2626;border-radius:10px;padding:16px 18px;font:14px/1.5 system-ui,sans-serif;color:#111;box-shadow:0 10px 30px rgba(0,0,0,.2)">'
                    .'<strong>FlexiBuild '.FLEXIBUILD_VERSION.' could not open the editor.</strong><br>'
                    .htmlspecialchars($err['message']).'<br><code>'.htmlspecialchars($err['file'].':'.$err['line']).'</code></div>';
            }
        });
    }

    private static function bytes(string $v): int
    {
        $v = trim($v);
        $n = (int) $v;

        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1073741824,
            'm' => $n * 1048576,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /** Also kept in storage/logs/flexibuild.log, so it can be found even if the main log is elsewhere. */
    private static function writeLog(string $msg): void
    {
        self::log($msg);
        try {
            $dir = function_exists('storage_path') ? storage_path('logs') : sys_get_temp_dir();
            @file_put_contents($dir.'/flexibuild.log', '['.date('Y-m-d H:i:s').'] '.$msg."\n", FILE_APPEND);
        } catch (\Throwable) {
        }
    }

    public static function registerErrorScreen(): void
    {
        if (! function_exists('app')) {
            return;
        }
        $handler = app(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        if (! is_object($handler) || ! method_exists($handler, 'renderable')) {
            return;
        }
        $handler->renderable(function (\Throwable $e, $request = null) {
            try {
                $request ??= request();
                $path = trim((string) $request->path(), '/');
                if (! preg_match('#^flexibuild/(edit|canvas)/([a-z]+)/(\d+)#', $path, $m)) {
                    return null;
                }
                if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
                    || $e instanceof \Illuminate\Http\Exceptions\HttpResponseException
                    || $e instanceof \Illuminate\Auth\AuthenticationException
                    || $e instanceof \Illuminate\Validation\ValidationException
                    || $e instanceof \Illuminate\Session\TokenMismatchException) {
                    return null; // normal 403 / 404 / login redirects
                }

                return self::errorPage($e, $m[2], (int) $m[3]);
            } catch (\Throwable) {
                return null;
            }
        });
    }

    /** Runs a piece of the editor setup; on failure logs it and returns the fallback. */
    public static function safe(string $what, callable $fn, $fallback = [])
    {
        try {
            return $fn();
        } catch (\Throwable $e) {
            self::log('FlexiBuild editor: '.$what.' failed: '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());

            return $fallback;
        }
    }

    private static function log(string $msg): void
    {
        try {
            if (function_exists('logger')) {
                logger()->error($msg);

                return;
            }
        } catch (\Throwable) {
        }
        error_log($msg);
    }

    public static function errorPage(\Throwable $e, string $kind, int $id)
    {
        self::$done = true;
        self::writeLog('FlexiBuild editor could not open '.$kind.' #'.$id.': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine()."\n".$e->getTraceAsString());
        $admin = false;
        try {
            $admin = Compat::can('settings.manage') || Compat::can('html.unfiltered');
        } catch (\Throwable) {
        }
        $detail = $admin
            ? '<p><strong>'.htmlspecialchars(get_class($e).': '.$e->getMessage()).'</strong></p><p><code>'.htmlspecialchars($e->getFile().':'.$e->getLine()).'</code></p>'
              .'<details><summary>Stack trace</summary><pre>'.htmlspecialchars(substr($e->getTraceAsString(), 0, 6000)).'</pre></details>'
            : '<p>Please ask a site administrator to check the error log.</p>';
        $back = Compat::url('/admin');
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>FlexiBuild could not open</title>'
            .'<style>body{font:15px/1.5 system-ui,sans-serif;background:#f4f5f7;color:#1f2937;margin:0;padding:40px}main{max-width:820px;margin:auto;background:#fff;border:1px solid #e5e7eb;border-radius:12px;padding:28px}pre{white-space:pre-wrap;font-size:12px;background:#f9fafb;padding:12px;border-radius:8px;overflow:auto}code{background:#f3f4f6;padding:2px 6px;border-radius:4px}a{color:#4f46e5}</style></head>'
            .'<body><main><h1>FlexiBuild could not open this '.htmlspecialchars($kind).' (#'.$id.')</h1>'.$detail
            .'<p>This has also been written to <code>storage/logs/flexibuild.log</code>. FlexiBuild version '.FLEXIBUILD_VERSION.'.</p>'
            .'<p><a href="'.htmlspecialchars($back).'">&larr; Back to the dashboard</a></p></main></body></html>';

        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8')->header('Cache-Control', 'no-store')->header('X-FlexiBuild-Error', '1');
    }

    private static function build(string $kind, int $id)
    {
        if (! Compat::loggedIn()) {
            return redirect(Compat::url('/admin'));
        }
        if (! in_array($kind, ['entry', 'template', 'global'], true)) {
            abort(404);
        }
        if (! self::canEdit($kind, $id)) {
            abort(403, 'You are not allowed to use FlexiBuild here.');
        }
        if ($kind === 'global') {
            $doc = ['kind' => 'global', 'id' => 0, 'type' => 'global', 'title' => 'Global Styles', 'data' => [], 'settings' => [], 'conditions' => [], 'priority' => 10, 'status' => 'publish', 'fonts' => []];
        } else {
            $doc = Storage::load($kind, $id);
            if (! $doc) {
                abort(404);
            }
            if ($kind === 'template' && Pro::isProKind((string) $doc['type']) && ! Pro::active()) {
                return redirect(Admin::pageUrl('flexibuild-'.$doc['type'])); // shows the upgrade screen
            }
            if ($kind === 'entry' && ! in_array($doc['type'], Storage::enabledTypes(), true) && ! Compat::process('flexibuild:allow_type', false, $doc['type'])) {
                abort(403, 'FlexiBuild is not enabled for this content type (FlexiBuild → Settings).');
            }
        }
        $config = self::config($doc);
        $title = 'FlexiBuild — '.(string) ($doc['title'] ?? '');

        $head = (string) self::safe('editor head hook', fn () => Compat::process('flexibuild:editor:head', '', $doc), '');
        $footer = '';
        $footer = (string) self::safe('editor footer hook', fn () => Compat::capture('flexibuild:editor:footer', $doc), '');
        foreach ((array) Compat::process('flexibuild:editor:scripts', [], $doc) as $src) {
            $footer .= '<script src="'.Compat::esc((string) $src).'"></script>';
        }

        $json = json_encode($config, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false) {
            throw new \RuntimeException('Could not encode the editor settings as JSON: '.json_last_error_msg());
        }
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<meta name="csrf-token" content="'.Compat::esc(Compat::csrf()).'">'
            .'<meta name="robots" content="noindex,nofollow">'
            .'<title>'.Compat::esc($title).'</title>'
            .'<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">'
            .'<link rel="stylesheet" href="'.Compat::esc(Compat::assetUrl('assets/editor.css')).'">'
            // Layout guard that doesn't depend on a fresh editor.css (cached copies keep the panel usable).
            .'<style>.flx-tabs-ui--wrap{display:grid!important;grid-template-columns:repeat(3,minmax(0,1fr));gap:4px;padding:8px 10px}.flx-tabs-ui--wrap button{min-width:0;margin:0;border-radius:8px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}.flx-group__head{justify-content:flex-start!important;text-align:left!important}.flx-group__head>*{flex:0 0 auto!important}.flx-group__head>.flx-group__label{flex:1 1 auto!important;text-align:left!important}</style>'
            .$head
            .'<script>window.FLX_CONFIG='.$json.';</script>'
            .'</head><body class="flx-editor-body"><div id="flx-app"><div class="flx-boot">Loading FlexiBuild…</div></div>'
            .'<script src="'.Compat::esc(Compat::assetUrl('assets/editor.js')).'"></script>'
            .$footer.'</body></html>';

        return self::noCache(response($html)->header('Content-Type', 'text/html; charset=UTF-8'))
            ->header('X-Frame-Options', 'SAMEORIGIN');
    }

    /** The blank document loaded into the editor iframe. */
    public static function canvas(string $kind, int $id)
    {
        if (! self::canEdit($kind, $id)) {
            abort(403);
        }
        $extra = (string) Compat::process('flexibuild:canvas:head', '', $kind, $id);
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            .'<link rel="stylesheet" href="'.Compat::esc(Compat::assetUrl('assets/frontend.css')).'">'
            .'<link rel="stylesheet" href="'.Compat::esc(Compat::assetUrl('assets/canvas.css')).'">'
            .$extra
            .'<style id="flx-global-css"></style><style id="flx-page-css"></style><style id="flx-extra-css"></style>'
            .'</head><body class="flx-canvas flx-page"><div id="flx-canvas-root"></div>'
            .'<script>window.FLX_EDITOR_CANVAS=true;</script>'
            .'<script src="'.Compat::esc(Compat::assetUrl('assets/frontend.js')).'"></script>'
            .'</body></html>';

        return self::noCache(response($html)->header('Content-Type', 'text/html; charset=UTF-8'));
    }

    /** Editor pages must never be served from a browser, page or CDN cache. */
    public static function noCache($response)
    {
        Compat::trigger('flexibuild:editor:no_cache'); // page-cache extensions can listen and skip this request
        if (! defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }

        return $response
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private')
            ->header('Pragma', 'no-cache')
            ->header('Expires', 'Thu, 01 Jan 1970 00:00:00 GMT')
            ->header('Surrogate-Control', 'no-store')
            ->header('CDN-Cache-Control', 'no-store')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache')
            ->header('X-Accel-Expires', '0');
    }

    /** Where “Exit to dashboard” goes: the FlexiBuild screen the user came from (URLs from Panel::pageUrl()). */
    private static function exitUrl(string $kind, array $doc): string
    {
        $slug = match ($kind) {
            'entry' => 'flexibuild',
            'global' => 'flexibuild-global',
            default => 'flexibuild-'.preg_replace('/[^a-z]/', '', (string) $doc['type']),
        };
        $url = Admin::pageUrl($slug);

        // Prefer the page the editor was opened from, when it is an admin screen of this site.
        $ref = function_exists('request') ? (string) request()->headers->get('referer', '') : '';
        $admin = Compat::url('/admin');
        if ($ref !== '' && str_starts_with($ref, $admin) && ! str_contains($ref, '/flexibuild/edit/')) {
            $url = $ref;
        }

        return $url;
    }

    public static function config(array $doc): array
    {
        $kind = $doc['kind'];
        $id = (int) $doc['id'];
        $previewEntry = null;
        if ($kind === 'entry') {
            $previewEntry = $doc['entry'] ?? Compat::entry($id);
        } elseif (! empty($doc['settings']['previewEntry'])) {
            $previewEntry = Compat::entry((int) $doc['settings']['previewEntry']);
        }
        if (! $previewEntry && $kind !== 'entry') {
            $previewEntry = Compat::entries(['type' => 'entry', 'number' => 1])[0] ?? Compat::entries(['type' => 'page', 'number' => 1])[0] ?? null;
        }
        $ctx = self::safe('preview context', fn () => Context::forEntry($previewEntry), []);
        unset($doc['entry']);

        $kinds = self::safe('template kinds', fn () => Storage::kinds());
        $config = [
            'version' => FLEXIBUILD_VERSION,
            'doc' => $doc,
            'kindLabel' => $kind === 'entry' ? (['page' => 'Page', 'entry' => 'Entry'][$doc['type']] ?? ucwords(str_replace(['_', '-'], ' ', $doc['type']))) : ($kinds[$doc['type']]['singular'] ?? 'Template'),
            'hasConditions' => $kind === 'template' && ! empty($kinds[$doc['type']]['conditions']),
            'globals' => self::safe('globals', fn () => Globals::get()),
            'globalsSaved' => self::safe('globals css', fn () => Globals::css() !== '', false),
            'globalDefaults' => self::safe('global defaults', fn () => Globals::defaults()),
            'elements' => self::safe('elements', fn () => Elements::forEditor()),
            'conditionTypes' => self::safe('condition types', fn () => Conditions::types()),
            'entryTypes' => self::safe('entry types', fn () => Compat::entryTypes()),
            'menuLocations' => self::safe('menu locations', fn () => Compat::menuLocations()),
            'widgetAreas' => self::safe('widget areas', fn () => Compat::widgetAreas()),
            'tokens' => self::safe('tokens', fn () => Renderer::tokenCatalogue()),
            'loopFields' => self::safe('loop fields', fn () => Fields::loopFields()),
            'taxonomies' => self::safe('taxonomies', fn () => Compat::taxonomies()),
            'previewValues' => self::safe('preview values', fn () => Renderer::previewValues($ctx)),
            'previewEntry' => $previewEntry ? ['id' => $previewEntry['id'] ?? 0, 'title' => (string) ($previewEntry['title'] ?? ''), 'type' => (string) ($previewEntry['type'] ?? '')] : null,
            'globalBlocks' => self::safe('global blocks', fn () => array_map(fn ($t) => ['id' => $t['id'], 'title' => $t['title']], Storage::templateList('block'))),
            'popups' => self::safe('popups', fn () => array_map(fn ($t) => ['id' => $t['id'], 'title' => $t['title']], Storage::templateList('popup'))),
            'urls' => [
                'api' => Compat::url('/flexibuild/api'),
                'canvas' => Compat::url('/flexibuild/canvas/'.$kind.'/'.$id),
                'exit' => self::safe('exit url', fn () => self::exitUrl($kind, $doc), Compat::url('/admin')),
                'view' => $kind === 'entry' ? ($doc['url'] ?? Compat::homeUrl('/')) : Compat::homeUrl('/'),
                'admin' => Compat::url('/admin'),
                'home' => Compat::homeUrl('/'),
                'assets' => rtrim(dirname(Compat::assetUrl('assets/editor.js')), '/'),
                'frontendCss' => Compat::assetUrl('assets/frontend.css'),
            ],
            'csrf' => Compat::csrf(),
            'pro' => self::safe('pro config', fn () => Pro::editorConfig()),
            'user' => self::safe('user', fn () => Compat::user()),
            'site' => self::safe('site info', fn () => ['title' => Compat::siteInfo('name'), 'tagline' => Compat::siteInfo('description')], ['title' => '', 'tagline' => '']),
            'settings' => [
                'googleFonts' => (bool) Compat::option('flexibuild_google_fonts', '1'),
            ],
            'breakpoints' => ['tablet' => 1024, 'mobile' => 767],
        ];
        if ($kind === 'entry') {
            $exitUrl = Compat::process('flexibuild:editor:exit_url', null, $doc);
            if ($exitUrl) {
                $config['urls']['exit'] = $exitUrl;
            }
        }

        return (array) Compat::process('flexibuild:editor:config', $config, $doc);
    }
}
