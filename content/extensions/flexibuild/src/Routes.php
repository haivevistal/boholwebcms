<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Makes sure FlexiBuild's own addresses (/flexibuild/edit/…, /flexibuild/canvas/…, /flexibuild/api/…,
 * /flexibuild/asset/…, /flexibuild/ping …) reach FlexiBuild:
 *  - on sites with cached routes (`php artisan optimize` / `route:cache`), where the routes:register hook
 *    doesn't run and the addresses would otherwise fall through to the site's page router (404 or 500);
 *  - on cores whose catch-all page route is registered before extension routes.
 */

namespace FlexiBuild;

final class Routes
{
    private static bool $done = false;

    public static function register(): void
    {
        if (! function_exists('app')) {
            return;
        }
        // A global middleware runs after routes (cached or not) are loaded and before the router picks one.
        try {
            $kernel = app(\Illuminate\Contracts\Http\Kernel::class);
            if (method_exists($kernel, 'hasMiddleware') && $kernel->hasMiddleware(self::class)) {
                return;
            }
            if (method_exists($kernel, 'prependMiddleware')) {
                $kernel->prependMiddleware(self::class);
            }
        } catch (\Throwable) {
        }
        // Also once the app has booted, for cores that boot extensions after the HTTP middleware list is read.
        try {
            app()->booted(function () {
                if (self::isOurs()) {
                    self::prioritize();
                }
            });
        } catch (\Throwable) {
        }
    }

    /** Middleware entry point. */
    public function handle($request, \Closure $next)
    {
        if (self::isOurs($request)) {
            self::prioritize();
        }

        return $next($request);
    }

    private static function isOurs($request = null): bool
    {
        try {
            $request ??= request();

            return (bool) preg_match('#^flexibuild(/|$)#', trim((string) $request->path(), '/'));
        } catch (\Throwable) {
            return false;
        }
    }

    /** Put FlexiBuild's routes first (registering them if the site's route cache left them out). */
    public static function prioritize(): void
    {
        if (self::$done) {
            return;
        }
        self::$done = true;
        try {
            $router = app('router');
            $collection = $router->getRoutes();
            $mine = fn ($r) => str_starts_with(ltrim((string) $r->uri(), '/'), 'flexibuild/') || ltrim((string) $r->uri(), '/') === 'flexibuild';

            $all = array_values($collection->getRoutes());
            if (! array_filter($all, $mine)) {
                Api::routes($router);
                Guard::run('export route', function () use ($router) {
                    $router->middleware('web')->group(function ($r) {
                        $r->get('/flexibuild/export/{what}', fn (string $what) => Admin::download($what))->where('what', '[a-z0-9-]+');
                    });
                });
                $all = array_values($router->getRoutes()->getRoutes());
            }

            $ours = array_values(array_filter($all, $mine));
            $rest = array_values(array_filter($all, fn ($r) => ! $mine($r)));
            if (! $ours) {
                return;
            }
            $fresh = new \Illuminate\Routing\RouteCollection();
            foreach ([...$ours, ...$rest] as $route) {
                $fresh->add($route);
            }
            $router->setRoutes($fresh);
        } catch (\Throwable $e) {
            try {
                Guard::report($e, 'routes');
            } catch (\Throwable) {
            }
        }
    }
}
