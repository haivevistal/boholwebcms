<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(prepend: [
            \App\Http\Middleware\UpdateMaintenance::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\EnsureEmailConfirmed::class,
            \App\Http\Middleware\TrackUserSession::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->alias([
            'admin' => \App\Http\Middleware\AdminAccess::class,
            'permission' => \App\Http\Middleware\RequirePermission::class,
            'cms.api' => \App\Http\Middleware\ApiAuthenticate::class,
            'cms.graphql' => \App\Http\Middleware\GraphQLAuthenticate::class,
        ]);

        // The AJAX endpoint (like admin-ajax.php) keeps CSRF protection.
        // Extensions that need third-party callbacks (payment webhooks, etc.)
        // should register their routes under /cms-webhook/* which is exempt.
        // The REST API checks CSRF itself for cookie-authenticated requests
        // (App\Http\Middleware\ApiAuthenticate); API keys need no token.
        $middleware->validateCsrfTokens(except: ['cms-webhook/*', 'api/*', 'graphql']);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // REST API errors: {"error": {"code": "…", "message": "…", "status": 400, "details": {…}}}
        $exceptions->shouldRenderJsonWhen(fn ($request) => $request->is('api/*') || $request->expectsJson());
        // An extension or template with a code error: switched off when an administrator meets it (the page then
        // reloads without it and the error is shown at the top of the admin); recorded for administrators otherwise.
        $exceptions->render(function (\Throwable $e, $request) {
            if ($request->is('api/*') || app()->runningInConsole()) {
                return null;
            }
            try {
                if (\App\Cms\Extensions\Recovery::handle($e) === null) {
                    return null;
                }
            } catch (\Throwable) {
                return null;
            }
            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return null;
            }
            $to = $request->isMethod('GET') ? $request->fullUrl() : (url()->previous() ?: url('/admin'));

            return $request->header('X-Inertia') ? \Inertia\Inertia::location($to) : redirect()->to($to);
        });
        $exceptions->render(function (\Throwable $e, $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            [$code, $status, $details] = match (true) {
                $e instanceof \Illuminate\Validation\ValidationException => ['invalid_params', 400, ['params' => $e->errors()]],
                $e instanceof \Illuminate\Auth\AuthenticationException => ['unauthenticated', 401, []],
                $e instanceof \Illuminate\Auth\Access\AuthorizationException => ['forbidden', 403, []],
                $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException => ['not_found', 404, []],
                $e instanceof \Illuminate\Http\Exceptions\ThrottleRequestsException => ['too_many_requests', 429, []],
                $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface => ['http_error', $e->getStatusCode(), []],
                default => ['server_error', 500, []],
            };
            $message = $status === 500 && ! config('app.debug') ? 'Something went wrong.' : ($e->getMessage() ?: 'Error');

            return (new \App\Cms\Api\RestError($code, $message, $status, $details))->toResponse();
        });
    })->create();
