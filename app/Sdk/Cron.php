<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Sdk;

use App\Cms\Scheduler\ActionScheduler;

/**
 * Background tasks (Tools → Scheduled Tasks). A task fires an event later:
 *
 *   Cron::at(time() + Cron::HOUR, 'my-ext:send_reminder', [$orderId], ['group' => 'my-ext']);
 *   Cron::every(Cron::DAY, 'my-ext:cleanup');
 *   Hook::on('my-ext:send_reminder', fn (int $orderId) => …);
 *
 * Options: group, unique (skip when an identical task is pending), priority (lower runs first).
 */
final class Cron
{
    public const MINUTE = 60;
    public const HOUR = 3600;
    public const DAY = 86400;
    public const WEEK = 604800;
    public const MONTH = 2592000;
    public const YEAR = 31536000;

    /** Run once at a Unix timestamp. Returns the task id (0 when scheduling is not available yet). */
    public static function at(int $timestamp, string $hook, array $args = [], array $options = []): int
    {
        return static::scheduler()->schedule($hook, $args, $timestamp, null, (string) ($options['group'] ?? ''), (int) ($options['priority'] ?? 10), (bool) ($options['unique'] ?? false));
    }

    /** Run every $seconds, starting at $options['start'] (default: now). */
    public static function every(int $seconds, string $hook, array $args = [], array $options = []): int
    {
        return static::scheduler()->schedule($hook, $args, (int) ($options['start'] ?? time()), $seconds, (string) ($options['group'] ?? ''), (int) ($options['priority'] ?? 10), (bool) ($options['unique'] ?? false));
    }

    /** Run as soon as possible, in the background. */
    public static function soon(string $hook, array $args = [], array $options = []): int
    {
        return static::at(time(), $hook, $args, $options);
    }

    /** Cancel the next pending run of a task. Returns how many were cancelled. */
    public static function cancel(string $hook, ?array $args = null, string $group = ''): int
    {
        return static::scheduler()->unschedule($hook, $args, $group, false);
    }

    /** Cancel every pending run of a task. */
    public static function cancelAll(string $hook, ?array $args = null, string $group = ''): int
    {
        return static::scheduler()->unschedule($hook, $args, $group, true);
    }

    /** Timestamp of the next run, true while it is running, false when not scheduled. */
    public static function next(string $hook, ?array $args = null, string $group = ''): int|bool
    {
        $next = static::scheduler()->next($hook, $args, $group);

        return $next === true ? true : ($next ? $next->getTimestamp() : false);
    }

    public static function scheduled(string $hook, ?array $args = null, string $group = ''): bool
    {
        return static::scheduler()->next($hook, $args, $group) !== null;
    }

    protected static function scheduler(): ActionScheduler
    {
        return app(ActionScheduler::class);
    }
}
