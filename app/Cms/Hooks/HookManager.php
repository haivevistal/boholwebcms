<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Hooks;

use Closure;
use ReflectionFunction;
use ReflectionMethod;
use Throwable;

/**
 * The engine behind App\Sdk\Hook.
 *
 *   Hook::modify('entry:title', fn (string $title, Entry $entry) => strtoupper($title));
 *   Hook::on('entry:saved', [$this, 'onSave'], 20);
 *   $title = Hook::process('entry:title', $title, $entry);
 *   Hook::trigger('entry:saved', $entry);
 *
 * Events (Hook::on/trigger) ignore return values; modifiers (Hook::modify/process)
 * pass a value through every callback. Lower priority runs first; equal
 * priorities run in the order they were added. Callbacks receive as many
 * arguments as their signature accepts — there is no argument count to pass.
 */
class HookManager
{
    /** @var array<string, array<int, array<string, array{callback: callable, accepted_args: int}>>> */
    protected array $hooks = [];

    /** @var array<string, bool> hooks whose priority buckets need sorting */
    protected array $dirty = [];

    /** @var array<string, int> number of times each action has fired */
    protected array $actionCounts = [];

    /** @var array<int, string> stack of hooks currently running */
    protected array $current = [];

    /** Hook names renamed in 2.10 → their new names. Listening on an old name fails with a clear message. */
    public const RENAMED = [
        'widgets:register' => 'content_blocks:register', 'widgets:types' => 'content_blocks:types',
        'widgets:areas' => 'content_blocks:areas', 'widgets:area_html' => 'content_blocks:area_html',
        'widgets:saved' => 'content_blocks:saved', 'widget:display' => 'content_block:display',
        'widget:title' => 'content_block:title', 'widget:title_tag' => 'content_block:title_tag',
        'widget:html' => 'content_block:html', 'dashboard:widgets' => 'dashboard:cards',
        'admin:meta_boxes' => 'admin:editor_panels',
        'site_health:tests' => 'system_status:tests', 'site_health:info' => 'system_status:info',
        'admin:screen_options' => 'admin:view_options', 'admin:screen_options:defaults' => 'admin:view_options:defaults',
        'admin:screen_options:saved' => 'admin:view_options:saved',
    ];

    /* ---------------------------------------------------------------------
     | Registration
     * ------------------------------------------------------------------- */

    /**
     * @param  int|null  $acceptedArgs  null = detect from the callback signature
     */
    public function listen(string $hook, callable|array|string $callback, int $priority = 10, ?int $acceptedArgs = null): bool
    {
        if (isset(self::RENAMED[$hook])) {
            throw new \RuntimeException("The hook \"{$hook}\" was renamed to \"".self::RENAMED[$hook].'" in BoholwebCMS 2.10. Update the extension or template to use the new name.');
        }
        $id = $this->callbackId($callback);

        $this->hooks[$hook][$priority][$id] = [
            'callback' => $callback,
            'accepted_args' => $acceptedArgs ?? $this->detectArgCount($callback),
        ];
        $this->dirty[$hook] = true;

        return true;
    }

    public function remove(string $hook, callable|array|string $callback, ?int $priority = null): bool
    {
        $id = $this->callbackId($callback);
        $removed = false;

        foreach ($this->hooks[$hook] ?? [] as $p => $callbacks) {
            if ($priority !== null && $p !== $priority) {
                continue;
            }
            if (isset($callbacks[$id])) {
                unset($this->hooks[$hook][$p][$id]);
                $removed = true;
                if (empty($this->hooks[$hook][$p])) {
                    unset($this->hooks[$hook][$p]);
                }
            }
        }

        if (empty($this->hooks[$hook])) {
            unset($this->hooks[$hook]);
        }

        return $removed;
    }

    public function clear(string $hook, ?int $priority = null): void
    {
        if ($priority === null) {
            unset($this->hooks[$hook]);

            return;
        }
        unset($this->hooks[$hook][$priority]);
    }

    /**
     * Without a callback: whether anything is attached.
     * With a callback: the priority it's attached at, or false.
     */
    public function has(string $hook, callable|array|string|null $callback = null): bool|int
    {
        if ($callback === null) {
            return ! empty($this->hooks[$hook]);
        }

        $id = $this->callbackId($callback);
        foreach ($this->hooks[$hook] ?? [] as $priority => $callbacks) {
            if (isset($callbacks[$id])) {
                return $priority;
            }
        }

        return false;
    }

    /* ---------------------------------------------------------------------
     | Execution
     * ------------------------------------------------------------------- */

    public function apply(string $hook, mixed $value = null, mixed ...$args): mixed
    {
        // The special "*" hook sees every filter & event (debugging tools).
        if ($hook !== '*' && ! empty($this->hooks['*'])) {
            $this->runAll($hook, [$value, ...$args]);
        }

        if (empty($this->hooks[$hook])) {
            return $value;
        }

        $this->current[] = $hook;

        try {
            foreach ($this->sorted($hook) as $callbacks) {
                foreach ($callbacks as $entry) {
                    $all = [$value, ...$args];
                    $params = $entry['accepted_args'] < 0
                        ? $all
                        : array_slice($all, 0, max(1, $entry['accepted_args']));
                    $value = call_user_func_array($entry['callback'], $params);
                }
            }
        } finally {
            array_pop($this->current);
        }

        return $value;
    }

    public function fire(string $hook, mixed ...$args): void
    {
        $this->actionCounts[$hook] = ($this->actionCounts[$hook] ?? 0) + 1;

        if ($hook !== '*' && ! empty($this->hooks['*'])) {
            $this->runAll($hook, $args);
        }

        if (empty($this->hooks[$hook])) {
            return;
        }

        $this->current[] = $hook;

        try {
            foreach ($this->sorted($hook) as $callbacks) {
                foreach ($callbacks as $entry) {
                    $params = $entry['accepted_args'] < 0
                        ? $args
                        : array_slice($args, 0, $entry['accepted_args']);
                    call_user_func_array($entry['callback'], $params);
                }
            }
        } finally {
            array_pop($this->current);
        }
    }

    public function fired(string $hook): int
    {
        return $this->actionCounts[$hook] ?? 0;
    }

    public function current(): ?string
    {
        return $this->current ? end($this->current) : null;
    }

    public function running(?string $hook = null): bool
    {
        return $hook === null ? ! empty($this->current) : in_array($hook, $this->current, true);
    }

    /**
     * Debug helper: list of hooks with the number of callbacks attached.
     *
     * @return array<string, int>
     */
    public function registered(): array
    {
        $out = [];
        foreach ($this->hooks as $hook => $priorities) {
            $out[$hook] = array_sum(array_map('count', $priorities));
        }
        ksort($out);

        return $out;
    }

    /* ---------------------------------------------------------------------
     | Internals
     * ------------------------------------------------------------------- */

    protected function sorted(string $hook): array
    {
        if (! empty($this->dirty[$hook])) {
            ksort($this->hooks[$hook], SORT_NUMERIC);
            unset($this->dirty[$hook]);
        }

        // Copy so callbacks may add/remove hooks while we iterate.
        return $this->hooks[$hook];
    }

    protected function runAll(string $hook, array $args): void
    {
        foreach ($this->sorted('*') as $callbacks) {
            foreach ($callbacks as $entry) {
                call_user_func($entry['callback'], $hook, ...$args);
            }
        }
    }

    protected function callbackId(callable|array|string $callback): string
    {
        if (is_string($callback)) {
            return $callback;
        }

        if ($callback instanceof Closure || is_object($callback)) {
            return spl_object_hash($callback);
        }

        if (is_array($callback)) {
            [$target, $method] = $callback + [null, null];
            $prefix = is_object($target) ? spl_object_hash($target) : (string) $target;

            return $prefix.'::'.$method;
        }

        return md5(serialize($callback));
    }

    /**
     * Detect how many arguments a callback accepts so we never pass extra
     * arguments to internal PHP functions (e.g. "trim"), which would throw.
     * Returns -1 for variadic callbacks (= pass everything).
     */
    protected function detectArgCount(callable|array|string $callback): int
    {
        try {
            if (is_array($callback)) {
                $ref = new ReflectionMethod($callback[0], $callback[1]);
            } elseif (is_string($callback) && str_contains($callback, '::')) {
                $ref = new ReflectionMethod($callback);
            } elseif (is_object($callback) && ! $callback instanceof Closure) {
                $ref = new ReflectionMethod($callback, '__invoke');
            } else {
                $ref = new ReflectionFunction(Closure::fromCallable($callback));
            }

            // Internal functions (trim, strtoupper, ...) only get their
            // required arguments, so e.g. trim() never receives a charlist.
            if ($ref->isInternal()) {
                return max(1, $ref->getNumberOfRequiredParameters());
            }

            if ($ref->isVariadic()) {
                return -1;
            }

            return $ref->getNumberOfParameters();
        } catch (Throwable) {
            return 1;
        }
    }
}
