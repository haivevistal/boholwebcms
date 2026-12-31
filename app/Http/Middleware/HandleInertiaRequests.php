<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Middleware;

use App\Cms\Admin\AdminMenu;
use App\Cms\Extensions\ExtensionManager;
use App\Cms\Updates\UpdateManager;
use App\Sdk\Account;
use App\Sdk\Hook;
use App\Sdk\Safe;
use App\Sdk\Setting;
use App\Sdk\Site;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'admin';

    public function rootView(Request $request): string
    {
        return $this->isAdmin($request) || $request->routeIs('login', 'login.*', 'register', 'password.*', 'install.*') ? 'admin' : 'front';
    }

    public function version(Request $request): ?string
    {
        // Template / extension asset changes also invalidate the client.
        return md5((string) parent::version($request).'|'.Setting::get('active_template').'|'.json_encode(Setting::get('active_extensions')));
    }

    public function share(Request $request): array
    {
        $user = $request->user();

        $shared = [
            ...parent::share($request),
            'auth' => [
                'user' => $user ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'role' => $user->role,
                    'avatar' => $user->avatarUrl(64),
                    'can' => [
                        'admin' => Account::can('site.read'),
                        'entries.edit' => Account::can('entries.edit'),
                        'settings.manage' => Account::can('settings.manage'),
                        'templates.customize' => Account::can('templates.customize'),
                    ],
                ] : null,
            ],
            'locale' => fn () => app()->getLocale(),
            'flash' => fn () => [
                'success' => is_string($m = $request->session()->get('success')) ? __($m) : $m,
                'error' => is_string($m = $request->session()->get('error')) ? __($m) : $m,
                'info' => is_string($m = $request->session()->get('info')) ? __($m) : $m,
                'requirements' => $request->session()->get('requirements'),
            ],
            'site' => fn () => [
                'name' => Site::installed() ? Setting::get('site_title', config('app.name')) : config('app.name'),
                'url' => url('/'),
            ],
            'cms' => fn () => Site::credits() + [
                // Admin footer text — extensions can change it with the `admin:footer_text` modifier.
                'footer' => Site::installed() && $this->isAdmin($request) ? (($t = Hook::process('admin:footer_text', null)) ? Safe::richText((string) $t) : null) : null,
            ],
        ];

        if ($this->isAdmin($request) && $user && Site::installed()) {
            $shared['adminMenu'] = fn () => app(AdminMenu::class)->toArray();
            $shared['adminNotices'] = fn () => $this->notices();
            $shared['toolbar'] = fn () => Hook::process('admin:toolbar', []);
            $shared['viewOptions'] = fn () => (object) app(\App\Cms\Admin\ViewOptions::class)->all();
        }

        return $shared;
    }

    protected function notices(): array
    {
        $notices = [];

        if (Account::can('extensions.activate')) {
            foreach (app(ExtensionManager::class)->errors() as $key => $message) {
                $notices[] = ['type' => 'error', 'message' => str_starts_with((string) $message, 'The extension ') ? $message : "Extension {$key}: {$message}", 'html' => false, 'dismiss' => url('/admin/extensions/dismiss-errors')];
            }
        }
        if (Account::can('templates.switch') && ($err = Setting::get('template_error'))) {
            $notices[] = ['type' => 'error', 'message' => "Template error: {$err}", 'html' => false, 'dismiss' => url('/admin/templates/dismiss-error')];
        }
        $notices = array_merge($notices, $this->updateNotices());
        if (! request()->is('admin/about*') && ($about = app(\App\Cms\Admin\AboutPage::class)->notice())) {
            $notices[] = $about;
        }
        // Uploaded images 404 when public/storage isn't linked and the web server answers /storage itself (2.20.5).
        if (request()->is('admin/media*', 'admin', 'admin/dashboard*') && Account::can('media.upload')
            && ! \App\Cms\Support\MediaAddress::repairLink()) {
            $notices[] = ['type' => 'warning', 'html' => true, 'message' => 'Uploaded images may not show: <code>public/storage</code> isn’t linked to <code>storage/app/public</code> and BoholwebCMS couldn’t create the link. In the site folder run <code>php artisan storage:link</code> (on Windows in a terminal opened as Administrator; delete <code>public/storage</code> first if it exists). Site Audit has the details.'];
        }
        if (Account::can('settings.manage') && Setting::get('discourage_search_engines')) {
            $notices[] = ['type' => 'warning', 'message' => 'Search engines are discouraged from indexing this site (Configuration → Reading).', 'html' => false];
        }

        // An extension that listens with Hook::on() instead of Hook::modify() returns nothing: keep the notices, don't crash the admin.
        $filtered = Hook::process('admin:notices', $notices);

        return self::rememberDismissed(array_values(is_array($filtered) ? $filtered : $notices));
    }

    /**
     * Notices without a dismiss action of their own (most notices extensions add) used to come back on the next
     * page after their × was clicked. Each now gets a key from its text, and the × hides that text for this user
     * for 30 days; a different message (a new error) still shows.
     */
    protected static function rememberDismissed(array $notices): array
    {
        $user = auth()->id();
        $hidden = $user ? self::dismissedNotices((string) $user) : [];
        $out = [];
        foreach ($notices as $n) {
            if (! is_array($n)) {
                continue;
            }
            if (($n['dismissible'] ?? true) !== false && empty($n['dismiss'])) {
                $key = preg_match('/^[a-z0-9]{1,40}$/', (string) ($n['key'] ?? '')) ? (string) $n['key']
                    : substr(md5(($n['type'] ?? '').'|'.(string) ($n['message'] ?? '')), 0, 16);
                if (isset($hidden[$key])) {
                    continue;
                }
                $n['key'] = $key;
                $n['dismiss'] = url('/admin/notices/'.$key.'/dismiss');
            }
            $out[] = $n;
        }

        return $out;
    }

    /** @return array<string, int> key => time dismissed (last 30 days) */
    protected static function dismissedNotices(string $user): array
    {
        try {
            $list = (array) \App\Sdk\Account::meta((int) $user, 'dismissed_notices', []);
        } catch (\Throwable) {
            return [];
        }

        return array_filter($list, fn ($t) => is_int($t) && $t > time() - 30 * 86400);
    }

    public static function dismissNotice(string $user, string $key): void
    {
        if (! $user) {
            return;
        }
        $list = self::dismissedNotices($user);
        $list[$key] = time();
        arsort($list);
        \App\Sdk\Account::setMeta((int) $user, 'dismissed_notices', array_slice($list, 0, 200, true));
    }

    /** "New version available" / "finish the update" notices + background check. */
    protected function updateNotices(): array
    {
        $updates = app(UpdateManager::class);
        if (! $updates->enabled()) {
            return [];
        }
        // Refresh the release feed after the response is sent, never blocking the page.
        if ($updates->isStale()) {
            app()->terminating(function () use ($updates) {
                try {
                    $updates->check(true);
                } catch (\Throwable) {
                }
            });
        }
        // Extensions and templates (own feeds + the directories), also after the response.
        $packages = app(\App\Cms\Updates\PackageUpdater::class);
        if ($packages->enabled() && $packages->isStale()) {
            app()->terminating(function () use ($packages) {
                try {
                    $packages->check(true);
                } catch (\Throwable) {
                }
            });
        }

        $request = request();
        $notices = [];
        $link = fn (string $url, string $text) => '<a href="'.e($url).'" class="font-medium text-brand-700 underline">'.e($text).'</a>';

        // Core: a banner on every admin page while a newer BoholwebCMS is waiting.
        if (Account::can('core.update')) {
            if ($pending = $updates->pending()) {
                $notices[] = [
                    'type' => 'update',
                    'message' => __('The update to :v isn’t finished yet.', ['v' => e(config('cms.name').' '.$pending['to'])]).' '.$link(url('/admin/updates'), __('Finish the update')),
                    'html' => true,
                    'dismissible' => false,
                    'key' => 'core-update-pending',
                ];
            } elseif (($available = $updates->available()) && ! $request->is('admin/updates*')) {
                $notices[] = [
                    'type' => 'update',
                    'message' => __(':version is ready to install.', ['version' => $link(url('/admin/updates'), config('cms.name').' '.$available['version'])])
                        .' '.$link(url('/admin/updates'), __('Open System Updates')),
                    'html' => true,
                    'dismissible' => false,
                    'key' => 'core-update',
                ];
            }
        }

        // Extensions and templates — one line with links, except on the screens that list them (they show a notice per package).
        if (! $packages->enabled() || $request->is('admin/updates*')) {
            return $notices;
        }
        try {
            $available = $packages->available();
        } catch (\Throwable) {
            return $notices;
        }
        $parts = [];
        $links = [];
        foreach (['extension' => ['extensions.update', '/admin/extensions?status=updates', 'admin/extensions*'], 'template' => ['templates.update', '/admin/templates', 'admin/templates*']] as $type => [$perm, $url, $here]) {
            $n = count(array_filter($available, fn ($u) => ($u['type'] ?? '') === $type));
            if (! $n || ! Account::can($perm) || $request->is($here)) {
                continue;
            }
            $parts[] = $type === 'extension' ? trans_choice(':n extension|:n extensions', $n, ['n' => $n]) : trans_choice(':n template|:n templates', $n, ['n' => $n]);
            $links[] = $link(url($url), $type === 'extension' ? __('Update extensions') : __('Update templates'));
        }
        if ($parts) {
            $notices[] = [
                'type' => 'update',
                'message' => __('New versions are available for :what.', ['what' => implode(' '.__('and').' ', $parts)]).' '.implode(' · ', $links),
                'html' => true,
                'dismissible' => false,
                'key' => 'package-updates',
            ];
        }

        return $notices;
    }

    /**
     * Server HTML (shortcodes, blocks) is rendered by the React front end, which
     * sends its forms through Inertia. Extension endpoints that answer AJAX with
     * JSON (they see X-Requested-With) would break that visit with "a plain JSON
     * response was received". Turn such a JSON answer into a normal visit: flash
     * its message and go to its redirect (or back).
     */
    public function handle(Request $request, Closure $next)
    {
        $response = parent::handle($request, $next);

        if (! $request->header('X-Inertia') || $request->isMethod('GET')
            || ! $response instanceof JsonResponse || $response->headers->has('X-Inertia')) {
            return $response;
        }

        $data = $response->getData(true);
        $data = is_array($data) ? $data : [];
        $ok = $response->isSuccessful() && ($data['ok'] ?? $data['success'] ?? true) !== false;
        $message = $data['message'] ?? ($data['error'] ?? null);
        if (is_string($message) && $message !== '' && $request->hasSession()) {
            $request->session()->flash($ok ? 'success' : 'error', $message);
        }

        $to = $data['redirect'] ?? ($data['redirect_to'] ?? null);
        if (! is_string($to) || $to === '' || parse_url($to, PHP_URL_HOST) && parse_url($to, PHP_URL_HOST) !== $request->getHost()) {
            $to = url()->previous();
        }

        // The site, the admin and the sign-in pages are separate apps: a full load between them.
        $path = '/'.ltrim((string) parse_url($to, PHP_URL_PATH), '/');
        $app = fn (string $p) => preg_match('#^/admin(/|$)#', $p) ? 'admin'
            : (preg_match('#^/(login|register|forgot-password|reset-password|password|install)(/|$)#', $p) ? 'auth' : 'site');
        $from = '/'.ltrim($request->header('Referer') ? (string) parse_url($request->header('Referer'), PHP_URL_PATH) : $request->path(), '/');

        return $app($path) === $app($from) ? redirect()->to($to, 303) : Inertia::location($to);
    }

    protected function isAdmin(Request $request): bool
    {
        return $request->is('admin') || $request->is('admin/*');
    }
}
