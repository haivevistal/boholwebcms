<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Extensions;

use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Keeps a broken extension or template from taking the site down.
 *
 * A code error — a PHP Error (undefined function or class, wrong argument type, syntax error …), a fatal error PHP
 * can't recover from (memory, time limit), or a missing database table or column — is traced back to the extension
 * or template whose code caused it. Then:
 *
 *  - while it is being activated: it is not activated, and the error is shown;
 *  - while the site starts up (loading extensions, functions.php, the ready hooks): it is deactivated (a template:
 *    the site switches to the default template), because it would fail on every request;
 *  - on a page opened by someone who may manage extensions: the same, and the page reloads without it;
 *  - on a page opened by anyone else: it stays on (a visitor must not be able to switch your extensions off by
 *    sending odd input), and administrators see the error at the top of the admin with a Deactivate link.
 *
 * Exceptions an extension throws on purpose (validation, 404, permission) are not code errors and are left alone.
 * Hooks: modifier `recovery:is_code_error` ($bool, $e); events `recovery:deactivated` ($type, $key, $message),
 * `recovery:recorded` ($type, $key, $message).
 */
final class Recovery
{
    /** What is happening right now, for the shutdown handler: ['activate'|'boot', 'extension'|'template', key]. */
    private static ?array $phase = null;

    private static bool $registered = false;

    private static ?string $reserve = null;

    /** @var array<string, true> handled in this request */
    private static array $done = [];

    /** Minutes after activating (or updating) an extension during which any error it causes switches it off. */
    public const GRACE_MINUTES = 15;

    /** Different addresses a still-active extension may break for visitors (within 10 minutes) before it is switched off. */
    public const VISITOR_LIMIT = 3;

    public static function markActivated(string $key): void
    {
        try {
            $list = (array) Setting::get('extension_activated_at', []);
            $list = array_filter($list, fn ($t) => is_int($t) && $t > time() - 86400);
            $list[$key] = time();
            Setting::set('extension_activated_at', $list);
        } catch (Throwable) {
        }
    }

    /** Activated or updated in the last GRACE_MINUTES. */
    public static function isRecent(string $key): bool
    {
        try {
            $t = ((array) Setting::get('extension_activated_at', []))[$key] ?? 0;

            return is_int($t) && $t > time() - self::GRACE_MINUTES * 60;
        } catch (Throwable) {
            return false;
        }
    }

    public static function begin(string $phase, string $type, string $key): void
    {
        self::$phase = [$phase, $type, $key];
    }

    public static function end(): void
    {
        self::$phase = null;
    }

    /** Catch fatal errors PHP can't hand to the error handler (memory, time limit, compile errors). */
    public static function registerShutdown(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        self::$reserve = str_repeat('x', 64 * 1024); // freed for the handler after "memory exhausted"
        register_shutdown_function(static function () {
            self::$reserve = null;
            $err = error_get_last();
            if ($err && str_contains($err['message'], 'Allowed memory size')) {
                @ini_set('memory_limit', (string) (memory_get_usage(true) + 32 * 1024 * 1024));
            }
            if (! $err || ! in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true)) {
                return;
            }
            try {
                $culprit = self::$phase ? ['type' => self::$phase[1], 'key' => self::$phase[2]] : self::culpritForFiles([$err['file']]);
                if (! $culprit) {
                    return;
                }
                $message = self::clean($err['message']).' in '.basename($err['file']).':'.$err['line'];
                $firm = (self::$phase !== null) || self::canManage();
                self::apply($culprit, $message, $firm, self::$phase[0] ?? 'request');
                if (! headers_sent() && PHP_SAPI !== 'cli') {
                    http_response_code(500);
                    echo '<!doctype html><meta charset="utf-8"><title>Error</title><div style="font:16px system-ui;max-width:40rem;margin:4rem auto;padding:0 1rem">'
                        .'<h1 style="font-size:1.25rem">'.e(self::label($culprit)).' caused a fatal error.</h1>'
                        .'<p>'.($firm ? 'It has been switched off. <a href="">Reload the page</a>.' : 'An administrator has been told.').'</p></div>';
                }
            } catch (Throwable) {
                // never make a fatal error worse
            }
        });
    }

    /**
     * Handle an error. Returns the message shown when the extension or template was switched off, otherwise null.
     * $phase: 'boot' (start-up hooks) or 'request' (a page).
     */
    public static function handle(Throwable $e, string $phase = 'request'): ?string
    {
        $root = $e;
        while ($root->getPrevious() && ($root instanceof \Illuminate\View\ViewException || $root instanceof \ErrorException && $root->getPrevious() instanceof \Error)) {
            $root = $root->getPrevious();
        }
        // While a package is being activated or loaded, the error is that package's.
        if (self::$phase) {
            [$phase, $type, $key] = self::$phase;
            $culprit = ['type' => $type, 'key' => $key];
        } else {
            $culprit = self::culprit($root);
        }
        if (! $culprit) {
            return null;
        }
        // A just-activated extension that breaks a page with any server error (not only a code error) is switched
        // off, for visitors too: it worked before it was turned on. Errors meant for the visitor (404, 403,
        // validation, a redirect) are never counted.
        $recent = $culprit['type'] === 'extension' && self::isRecent($culprit['key']) && self::isServerError($root);
        if (! $recent && ! self::isCodeError($root)) {
            // Any other server error still counts towards the "broken on many pages" limit.
            if ($culprit['type'] === 'extension' && $phase === 'request' && self::isServerError($root) && self::brokenOnManyPages($culprit['key'])) {
                return self::apply($culprit, self::describe($root), false, 'request') ? self::describe($root) : null;
            }

            return null;
        }
        $message = self::describe($root);
        $firm = $phase === 'boot' || $phase === 'activate' || $recent || self::canManage();

        return self::apply($culprit, $message, $firm, $phase) ? $message : null;
    }

    /** A bug, not an exception thrown on purpose. */
    public static function isCodeError(Throwable $e): bool
    {
        $code = $e instanceof \Error
            || ($e instanceof \Illuminate\Database\QueryException && in_array((string) ($e->errorInfo[0] ?? $e->getCode()), ['42S02', '42S22', '42P01', '42703'], true))
            || ($e instanceof \PDOException && preg_match('/no such (table|column)/i', $e->getMessage()));
        try {
            return (bool) Hook::process('recovery:is_code_error', $code, $e);
        } catch (Throwable) {
            return $code;
        }
    }

    /** An error that becomes a 500 page — not a 404, 403, validation error, redirect or other answer meant for the visitor. */
    public static function isServerError(Throwable $e): bool
    {
        return ! ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface && $e->getStatusCode() < 500)
            && ! $e instanceof \Illuminate\Validation\ValidationException
            && ! $e instanceof \Illuminate\Auth\AuthenticationException
            && ! $e instanceof \Illuminate\Auth\Access\AuthorizationException
            && ! $e instanceof \Illuminate\Http\Exceptions\HttpResponseException
            && ! $e instanceof \Illuminate\Session\TokenMismatchException
            && ! $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException;
    }

    /** The extension or template whose code is nearest to the error. @return array{type: string, key: string}|null */
    public static function culprit(Throwable $e): ?array
    {
        $frames = [['file' => $e->getFile(), 'class' => null]];
        foreach ($e->getTrace() as $f) {
            if (isset($f['file'])) {
                $frames[] = ['file' => $f['file'], 'class' => $f['class'] ?? null];
            }
        }

        return self::culpritForFrames($frames);
    }

    /** @param list<string> $files */
    public static function culpritForFiles(array $files): ?array
    {
        return self::culpritForFrames(array_map(fn ($f) => ['file' => $f, 'class' => null], $files));
    }

    private static function culpritForFrames(array $frames): ?array
    {
        $extensions = app(ExtensionManager::class);
        $templates = app(TemplateManager::class);
        $extRoot = (realpath($extensions->path()) ?: $extensions->path()).DIRECTORY_SEPARATOR;
        $tplRoot = (realpath($templates->path()) ?: $templates->path()).DIRECTORY_SEPARATOR;

        foreach ($frames as $f) {
            $file = realpath((string) $f['file']) ?: (string) $f['file'];
            // An extension's middleware only passes the request on: the error is further in.
            if (str_starts_with((string) $f['class'], 'Illuminate\\Pipeline\\')) {
                continue;
            }
            if (str_starts_with($file, $extRoot) && ($key = $extensions->keyForFile($file)) && $extensions->isActive($key)) {
                return ['type' => 'extension', 'key' => $key];
            }
            if (str_starts_with($file, $tplRoot)) {
                $slug = explode(DIRECTORY_SEPARATOR, substr($file, strlen($tplRoot)))[0];
                if ($templates->get($slug)) {
                    return ['type' => 'template', 'key' => $slug];
                }
            }
        }

        return null;
    }

    public static function describe(Throwable $e): string
    {
        $msg = self::clean($e->getMessage());
        if ($e instanceof \Illuminate\Database\QueryException) {
            $msg = preg_replace('/\s*\(Connection:.*$/s', '', $msg) ?? $msg;
            if (preg_match("/Table '([^']+)' doesn't exist|no such table: (\S+)/i", $msg, $m)) {
                $msg = 'its database table '.($m[1] ?: $m[2]).' is missing (deactivate and activate it again to create it)';
            }
        }
        $at = basename($e->getFile()).':'.$e->getLine();
        foreach ($e->getTrace() as $f) { // the nearest file of the extension, not the framework's
            if (isset($f['file']) && ! str_contains($f['file'], DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR) && str_contains($f['file'], DIRECTORY_SEPARATOR.'content'.DIRECTORY_SEPARATOR)) {
                $at = basename($f['file']).':'.$f['line'];
                break;
            }
        }
        if (str_contains($e->getFile(), DIRECTORY_SEPARATOR.'content'.DIRECTORY_SEPARATOR)) {
            $at = basename($e->getFile()).':'.$e->getLine();
        }

        return mb_strimwidth(RenamedApis::explain($msg), 0, 400, '…').' ('.$at.')';
    }

    /**
     * Switch it off (firm) or only record the error. Returns true when it was switched off.
     *
     * @param  array{type: string, key: string}  $culprit
     */
    public static function apply(array $culprit, string $message, bool $firm, string $phase): bool
    {
        $id = $culprit['type'].':'.$culprit['key'];
        if (isset(self::$done[$id])) {
            return $firm;
        }
        self::$done[$id] = true;
        $label = self::label($culprit);

        if ($culprit['type'] === 'extension') {
            $extensions = app(ExtensionManager::class);
            if ($phase === 'activate') {
                $text = "{$label} could not be activated because it caused an error: {$message}";
                $extensions->recordError($culprit['key'], $text);
                Log::error($text);

                return true;
            }
            if ($firm && $extensions->isActive($culprit['key'])) {
                $extensions->deactivate($culprit['key'], true);
                $text = "{$label} was deactivated because it caused an error: {$message}";
                $extensions->recordError($culprit['key'], $text);
                Log::error($text);
                self::fire('recovery:deactivated', 'extension', $culprit['key'], $text);

                return true;
            }
            // The same extension breaking several different addresses for visitors is broken for everyone:
            // switch it off rather than leave the site failing until an administrator comes by.
            if (! $firm && $extensions->isActive($culprit['key']) && self::brokenOnManyPages($culprit['key'])) {
                $extensions->deactivate($culprit['key'], true);
                $text = "{$label} was deactivated because it caused errors on ".self::VISITOR_LIMIT." different pages within 10 minutes: {$message}";
                $extensions->recordError($culprit['key'], $text);
                Log::error($text);
                self::fire('recovery:deactivated', 'extension', $culprit['key'], $text);

                return true;
            }
            $text = "{$label} caused an error".(request() ? ' on '.request()->getRequestUri() : '').": {$message}. It is still active — deactivate it on the Extensions screen if this keeps happening.";
            if (($extensions->errors()[$culprit['key']] ?? null) !== $text) {
                $extensions->recordError($culprit['key'], $text);
            }
            self::fire('recovery:recorded', 'extension', $culprit['key'], $text);

            return false;
        }

        // Templates
        $templates = app(TemplateManager::class);
        $active = array_column($templates->stack(), 'slug');
        if ($firm && in_array($culprit['key'], $active, true) && ($fallback = self::fallbackTemplate($active))) {
            Setting::set('active_template', $fallback);
            $text = "{$label} was switched off because it caused an error: {$message}. The site now uses ".($templates->get($fallback)['name'] ?? $fallback).'.';
            Setting::set('template_error', $text);
            Log::error($text);
            self::fire('recovery:deactivated', 'template', $culprit['key'], $text);

            return true;
        }
        $text = "{$label} caused an error: {$message}";
        if (Setting::get('template_error') !== $text) {
            Setting::set('template_error', $text);
        }
        self::fire('recovery:recorded', 'template', $culprit['key'], $text);

        return false;
    }

    /** Count this address for the extension; true once it failed on VISITOR_LIMIT different addresses in 10 minutes. */
    private static function brokenOnManyPages(string $key): bool
    {
        try {
            $path = request() ? '/'.ltrim(request()->path(), '/') : 'cli';
            $cacheKey = 'cms:recovery:pages:'.md5($key);
            $pages = (array) \Illuminate\Support\Facades\Cache::get($cacheKey, []);
            $pages = array_filter($pages, fn ($t) => $t > time() - 600);
            $pages[$path] = time();
            \Illuminate\Support\Facades\Cache::put($cacheKey, $pages, 600);

            return count($pages) >= self::VISITOR_LIMIT;
        } catch (Throwable) {
            return false;
        }
    }

    /** The default template, or any other installed one, that isn't part of the broken stack. */
    private static function fallbackTemplate(array $broken): ?string
    {
        $templates = app(TemplateManager::class);
        foreach (array_merge([(string) config('cms.default_template')], array_keys($templates->all())) as $slug) {
            $t = $slug !== '' ? $templates->get($slug) : null;
            if ($t && ! in_array($slug, $broken, true) && (! $t['parent'] || ! in_array($t['parent'], $broken, true))) {
                return $slug;
            }
        }

        return null;
    }

    private static function label(array $culprit): string
    {
        try {
            $name = $culprit['type'] === 'extension'
                ? (app(ExtensionManager::class)->get($culprit['key'])['name'] ?? null)
                : (app(TemplateManager::class)->get($culprit['key'])['name'] ?? null);
        } catch (Throwable) {
            $name = null;
        }

        return ($culprit['type'] === 'extension' ? 'The extension ' : 'The template ').($name ?: $culprit['key']);
    }

    private static function canManage(): bool
    {
        try {
            $user = auth()->user();

            return $user && $user->can('extensions.activate');
        } catch (Throwable) {
            return false;
        }
    }

    private static function clean(string $m): string
    {
        return trim(str_replace(base_path().DIRECTORY_SEPARATOR, '', $m));
    }

    private static function fire(string $hook, ...$args): void
    {
        try {
            Hook::trigger($hook, ...$args);
        } catch (Throwable) {
        }
    }

    /**
     * The first PHP syntax error in a package's own files (bundled vendor/ and node_modules/ are skipped), or null.
     * Activation checks every file, not only the ones it loads straight away.
     */
    public static function syntaxError(string $dir, int $max = 3000): ?string
    {
        if (! is_dir($dir)) {
            return null;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            fn ($f) => ! ($f->isDir() && in_array($f->getFilename(), ['vendor', 'node_modules', '.git'], true))
        ));
        $n = 0;
        foreach ($it as $file) {
            if (! $file->isFile() || strtolower($file->getExtension()) !== 'php' || ++$n > $max) {
                continue;
            }
            try {
                token_get_all((string) file_get_contents($file->getPathname()), TOKEN_PARSE);
            } catch (\ParseError $e) {
                return 'PHP syntax error in '.ltrim(substr($file->getPathname(), strlen($dir)), '/\\').' on line '.$e->getLine().': '.$e->getMessage();
            }
        }

        return null;
    }

    public static function syntaxErrorInFile(string $file): ?string
    {
        try {
            token_get_all((string) @file_get_contents($file), TOKEN_PARSE);
        } catch (\ParseError $e) {
            return 'PHP syntax error in '.basename($file).' on line '.$e->getLine().': '.$e->getMessage();
        }

        return null;
    }
}
