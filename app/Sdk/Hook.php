<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Hooks\HookManager;

/**
 * Events and modifiers — how extensions and templates change BoholwebCMS.
 *
 *   // Events: run code when something happens.
 *   Hook::on('entry:saved', function (Entry $entry) { … }, priority: 20);
 *   Hook::trigger('shop:order:created', $order);
 *
 *   // Modifiers: change a value on its way through.
 *   Hook::modify('entry:title', fn (string $title, Entry $entry) => strtoupper($title));
 *   $title = Hook::process('entry:title', $title, $entry);
 *
 * Hook names are "subject:event", with more colon-separated parts when they
 * are dynamic ("entry:saved:product", "setting:saved:site_title").
 * Callbacks get as many arguments as their signature asks for. Lower
 * priority runs first. Listen to "*" to see every hook (debugging).
 */
final class Hook
{
    protected static function manager(): HookManager
    {
        return app(HookManager::class);
    }

    /** Run $callback whenever the event is triggered. */
    public static function on(string $hook, callable|array|string $callback, int $priority = 10): void
    {
        static::manager()->listen($hook, $callback, $priority);
    }

    /** Trigger an event: every listener runs, return values are ignored. */
    public static function trigger(string $hook, mixed ...$args): void
    {
        static::manager()->fire($hook, ...$args);
    }

    /** Change the hook's value with $callback (it must return the value). */
    public static function modify(string $hook, callable|array|string $callback, int $priority = 10): void
    {
        static::manager()->listen($hook, $callback, $priority);
    }

    /** Run a value through every modifier on the hook and return the result. */
    public static function process(string $hook, mixed $value = null, mixed ...$args): mixed
    {
        return static::manager()->apply($hook, $value, ...$args);
    }

    /** Detach a callback (from an event or a modifier). */
    public static function off(string $hook, callable|array|string $callback, ?int $priority = null): bool
    {
        return static::manager()->remove($hook, $callback, $priority);
    }

    /** Detach every callback from a hook (optionally only one priority). */
    public static function clear(string $hook, ?int $priority = null): void
    {
        static::manager()->clear($hook, $priority);
    }

    /**
     * Without a callback: whether anything listens. With one: the priority it
     * listens at, or false.
     */
    public static function has(string $hook, callable|array|string|null $callback = null): bool|int
    {
        return static::manager()->has($hook, $callback);
    }

    /** How many times an event has been triggered during this request. */
    public static function triggered(string $hook): int
    {
        return static::manager()->fired($hook);
    }

    /** The hook currently running, or null. */
    public static function current(): ?string
    {
        return static::manager()->current();
    }

    /** Whether a hook (or any hook when null) is running right now. */
    public static function running(?string $hook = null): bool
    {
        return static::manager()->running($hook);
    }

    /** Trigger an event and return whatever its listeners printed. */
    public static function capture(string $hook, mixed ...$args): string
    {
        ob_start();
        try {
            static::trigger($hook, ...$args);
        } finally {
            $out = (string) ob_get_clean();
        }

        return $out;
    }

    /** Every hook with listeners and how many there are (Tools → Hooks). @return array<string, int> */
    public static function registered(): array
    {
        return static::manager()->registered();
    }
}
