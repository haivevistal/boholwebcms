<?php
/**
 * FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License.
 *
 * Every hook FlexiBuild adds goes through here: if one of its callbacks throws, the error is
 * logged and shown as an admin notice instead of turning the page into a 500 error.
 *
 * BoholwebCMS passes a callback as many arguments as its signature declares, so the wrapper is
 * built with exactly the same number of parameters as the wrapped callback.
 */

namespace FlexiBuild;

final class Guard
{
    private static array $reported = [];

    /** Listen to an event (Hook::on). */
    public static function on(string $hook, callable $cb, int $priority = 10): void
    {
        Compat::on($hook, self::wrap($hook, $cb, false), $priority);
    }

    /** Add a modifier (Hook::modify). */
    public static function modify(string $hook, callable $cb, int $priority = 10): void
    {
        Compat::modify($hook, self::wrap($hook, $cb, true), $priority);
    }

    /** Run a callable; on error log it and return $fallback. */
    public static function run(string $where, callable $cb, $fallback = null)
    {
        try {
            return $cb();
        } catch (\Throwable $e) {
            if (self::isResponse($e)) {
                throw $e;
            }
            self::report($e, $where);

            return $fallback;
        }
    }

    public static function arity(callable $cb): int
    {
        try {
            $ref = is_array($cb) ? new \ReflectionMethod($cb[0], $cb[1])
                : (is_string($cb) && str_contains($cb, '::') ? new \ReflectionMethod($cb) : new \ReflectionFunction(\Closure::fromCallable($cb)));

            return $ref->isVariadic() ? 8 : $ref->getNumberOfParameters();
        } catch (\Throwable) {
            return 1;
        }
    }

    private static function wrap(string $hook, callable $cb, bool $isModifier): \Closure
    {
        $call = function (array $args) use ($hook, $cb, $isModifier) {
            try {
                return $cb(...$args);
            } catch (\Throwable $e) {
                if (self::isResponse($e)) {
                    throw $e; // redirects, aborts and sent responses must go through
                }
                self::report($e, $hook);

                return $isModifier ? ($args[0] ?? null) : null;
            }
        };
        // Same number of parameters as the callback (a modifier always takes at least the value).
        $n = max($isModifier ? 1 : 0, self::arity($cb));

        return match (true) {
            $n === 0 => fn () => $call([]),
            $n === 1 => fn ($a = null) => $call(array_slice(func_get_args(), 0, 1)),
            $n === 2 => fn ($a = null, $b = null) => $call(func_get_args()),
            $n === 3 => fn ($a = null, $b = null, $c = null) => $call(func_get_args()),
            $n === 4 => fn ($a = null, $b = null, $c = null, $d = null) => $call(func_get_args()),
            default => fn ($a = null, $b = null, $c = null, $d = null, $e = null, $f = null, $g = null, $h = null) => $call(func_get_args()),
        };
    }

    /** Exceptions the framework uses to send a response (abort(), redirects, Respond::…). */
    public static function isResponse(\Throwable $e): bool
    {
        return $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
            || $e instanceof \Illuminate\Http\Exceptions\HttpResponseException
            || $e instanceof \Illuminate\Validation\ValidationException
            || method_exists($e, 'getResponse')
            || property_exists($e, 'response');
    }

    public static function report(\Throwable $e, string $where): void
    {
        $key = $where.'|'.$e->getMessage();
        if (isset(self::$reported[$key])) {
            return;
        }
        self::$reported[$key] = true;
        $info = [
            'where' => $where,
            'message' => $e->getMessage(),
            'file' => basename($e->getFile()).':'.$e->getLine(),
            'type' => get_class($e),
            'time' => date('c'),
        ];
        try {
            if (function_exists('logger')) {
                logger()->error('[FlexiBuild] '.$where.': '.$e->getMessage(), ['exception' => $e]);
            }
        } catch (\Throwable) {
        }
        try {
            $last = Compat::option('flexibuild_last_error', null);
            if (! is_array($last) || ($last['message'] ?? '') !== $info['message'] || ($last['where'] ?? '') !== $where) {
                Compat::updateOption('flexibuild_last_error', $info);
            }
        } catch (\Throwable) {
        }
    }

    public static function lastError(): ?array
    {
        try {
            $e = Compat::option('flexibuild_last_error', null);

            return is_array($e) ? $e : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
