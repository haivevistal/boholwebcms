<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Scheduler;

use App\Models\ScheduledAction;
use App\Sdk\Hook;
use App\Sdk\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Scheduled tasks (Tools → Scheduled Tasks): trigger an event later, once or
 * on repeat. Use it through App\Sdk\Cron:
 *
 *   Cron::at(time() + Cron::HOUR, 'shop:send_reminder', [$orderId], ['group' => 'simple-shop']);
 *   Cron::every(Cron::DAY, 'shop:daily_report');
 *   Cron::soon('shop:sync_stock', [$productId]);
 *   Hook::on('shop:send_reminder', function (int $orderId) { … });
 *
 * Tasks run from the server cron (`php artisan schedule:run` every minute,
 * event cron:tick). When no cron job is set up, they run after admin and
 * site requests instead ("traffic runner").
 *
 * Hooks: events cron:task:starting / cron:task:done ($task), cron:task:failed ($task, $exception);
 *        modifiers cron:batch_size (25), cron:time_limit (30 seconds), cron:retention (31 days),
 *        cron:traffic_runner (true).
 */
class ActionScheduler
{
    public const HEARTBEAT_OPTION = 'cms_cron_last_run';

    public const RUNNER_OPTION = 'action_scheduler_last_run';

    protected ?bool $ready = null;

    /** Is the table there (false before the 1.6 migration has run)? */
    public function ready(): bool
    {
        if ($this->ready === null) {
            try {
                $this->ready = Schema::hasTable('scheduled_actions');
            } catch (Throwable) {
                $this->ready = false;
            }
        }

        return $this->ready;
    }

    /* ----------------------------------------------------------- schedule */

    public function schedule(string $hook, array $args = [], int|Carbon|null $when = null, ?int $interval = null, string $group = '', int $priority = 10, bool $unique = false): int
    {
        $hook = trim($hook);
        if ($hook === '' || ! $this->ready()) {
            return 0;
        }
        $args = array_values($args);
        $hash = static::hash($args);
        if ($unique && ($existing = $this->find($hook, $args, $group, ['pending', 'running']))) {
            return $existing->id;
        }
        $when = $when instanceof Carbon ? $when : Carbon::createFromTimestamp($when ?? time());

        $action = ScheduledAction::create([
            'hook' => mb_substr($hook, 0, 191),
            'args' => $args,
            'args_hash' => $hash,
            'group' => mb_substr($group, 0, 100),
            'status' => 'pending',
            'scheduled_at' => $when,
            'interval' => $interval && $interval > 0 ? $interval : null,
            'priority' => max(0, min(255, $priority)),
        ]);
        $action->log($interval ? 'Recurring action created (every '.static::humanInterval($interval).').' : 'Action created.');

        return $action->id;
    }

    /** Cancel pending actions for a hook (optionally only with these args / group). Returns the count. */
    public function unschedule(string $hook, ?array $args = null, string $group = '', bool $all = true): int
    {
        if (! $this->ready()) {
            return 0;
        }
        $q = ScheduledAction::where('hook', $hook)->where('status', 'pending');
        if ($args !== null) {
            $q->where('args_hash', static::hash(array_values($args)));
        }
        if ($group !== '') {
            $q->where('group', $group);
        }
        if (! $all) {
            $q->orderBy('scheduled_at')->limit(1);
        }
        $count = 0;
        foreach ($q->get() as $action) {
            $this->cancel($action, 'Canceled by unschedule.');
            $count++;
        }

        return $count;
    }

    public function cancel(ScheduledAction $action, string $why = 'Action canceled.'): void
    {
        if (in_array($action->status, ['pending', 'running'], true)) {
            $action->update(['status' => 'canceled', 'claim' => null]);
            $action->log($why);
        }
    }

    /** Next pending run time (null when nothing is scheduled; true when one is running). */
    public function next(string $hook, ?array $args = null, string $group = ''): Carbon|bool|null
    {
        $action = $this->find($hook, $args, $group, ['pending', 'running']);
        if (! $action) {
            return null;
        }

        return $action->status === 'running' ? true : $action->scheduled_at;
    }

    public function find(string $hook, ?array $args = null, string $group = '', array $statuses = ['pending']): ?ScheduledAction
    {
        if (! $this->ready()) {
            return null;
        }
        $q = ScheduledAction::where('hook', $hook)->whereIn('status', $statuses);
        if ($args !== null) {
            $q->where('args_hash', static::hash(array_values($args)));
        }
        if ($group !== '') {
            $q->where('group', $group);
        }

        return $q->orderBy('scheduled_at')->first();
    }

    /* ---------------------------------------------------------------- run */

    /**
     * Run due actions until the batch or time limit is reached.
     *
     * @return int  actions processed
     */
    public function run(string $context = 'cron'): int
    {
        if (! $this->ready()) {
            return 0;
        }
        Setting::set(self::RUNNER_OPTION, ['at' => time(), 'context' => $context], false);
        $this->releaseStale();

        $batch = (int) Hook::process('cron:batch_size', 25);
        $until = microtime(true) + (int) Hook::process('cron:time_limit', 30);
        $claim = Str::random(20);

        // Claim due actions so two runners never run the same one.
        $ids = ScheduledAction::where('status', 'pending')->where('scheduled_at', '<=', now())
            ->orderBy('priority')->orderBy('scheduled_at')->orderBy('id')->limit($batch)->pluck('id');
        if ($ids->isEmpty()) {
            return 0;
        }
        ScheduledAction::whereIn('id', $ids)->where('status', 'pending')->whereNull('claim')->update(['claim' => $claim]);

        $done = 0;
        foreach (ScheduledAction::where('claim', $claim)->orderBy('priority')->orderBy('scheduled_at')->get() as $action) {
            if (microtime(true) > $until) {
                ScheduledAction::where('claim', $claim)->where('status', 'pending')->update(['claim' => null]);
                break;
            }
            $this->execute($action, $context);
            $done++;
        }

        return $done;
    }

    /** Run one action now (also used by the "Run" link in the admin). */
    public function execute(ScheduledAction $action, string $context = 'admin'): bool
    {
        $action->update(['status' => 'running', 'attempts' => $action->attempts + 1, 'last_attempt_at' => now()]);
        $action->log("Action started via {$context}.");

        try {
            Hook::trigger('cron:task:starting', $action);
            if (! Hook::has($action->hook)) {
                throw new \RuntimeException("No callbacks are registered for the hook “{$action->hook}” (is its extension active?).");
            }
            Hook::trigger($action->hook, ...array_values((array) $action->args));
            $action->update(['status' => 'complete', 'claim' => null]);
            $action->log('Action complete.');
            Hook::trigger('cron:task:done', $action);
            $ok = true;
        } catch (Throwable $e) {
            report($e);
            $action->update(['status' => 'failed', 'claim' => null]);
            $action->log('Action failed: '.$e->getMessage());
            Hook::trigger('cron:task:failed', $action, $e);
            $ok = false;
        }

        // Recurring: queue the next run (even after a failure, like Action Scheduler).
        if ($action->interval) {
            $next = $action->scheduled_at->copy();
            $now = now();
            do {
                $next->addSeconds($action->interval);
            } while ($next->lte($now));
            if (! $this->find($action->hook, (array) $action->args, $action->group)) {
                $id = $this->schedule($action->hook, (array) $action->args, $next, $action->interval, $action->group, $action->priority);
                $action->log("Next run scheduled (#{$id}) for ".$next->toDateTimeString().' UTC.');
            }
        }

        return $ok;
    }

    /** Actions stuck in "running" (a crashed runner) go back to the queue after 5 minutes. */
    protected function releaseStale(): void
    {
        foreach (ScheduledAction::where('status', 'running')->where('last_attempt_at', '<', now()->subMinutes(5))->get() as $action) {
            $action->update(['status' => 'failed', 'claim' => null]);
            $action->log('Action timed out (it was still running after 5 minutes).');
        }
        ScheduledAction::where('status', 'pending')->whereNotNull('claim')->where('updated_at', '<', now()->subMinutes(5))->update(['claim' => null]);
    }

    /** Delete finished actions older than the retention period. */
    public function cleanup(): int
    {
        if (! $this->ready()) {
            return 0;
        }
        $days = (int) Hook::process('cron:retention', 31);

        return ScheduledAction::whereIn('status', ['complete', 'canceled'])->where('updated_at', '<', now()->subDays($days))->limit(1000)->delete();
    }

    /* ------------------------------------------------------------- status */

    /** Is a real cron job calling the scheduler (heartbeat in the last 10 minutes)? */
    public function cronActive(): bool
    {
        return time() - (int) Setting::get(self::HEARTBEAT_OPTION, 0) < 600;
    }

    public function pastDueCount(int $minutes = 10): int
    {
        return $this->ready() ? ScheduledAction::where('status', 'pending')->where('scheduled_at', '<', now()->subMinutes($minutes))->count() : 0;
    }

    /** After a response is sent: run due actions when no cron job does (at most once a minute). */
    public function maybeRunOnTraffic(): void
    {
        if (! $this->ready() || $this->cronActive() || ! Hook::process('cron:traffic_runner', true)) {
            return;
        }
        $last = Setting::get(self::RUNNER_OPTION);
        if (is_array($last) && time() - (int) ($last['at'] ?? 0) < 60) {
            return;
        }
        if (! ScheduledAction::where('status', 'pending')->where('scheduled_at', '<=', now())->exists()) {
            Setting::set(self::RUNNER_OPTION, ['at' => time(), 'context' => 'traffic'], false);

            return;
        }
        $this->run('traffic');
    }

    public static function hash(array $args): string
    {
        return hash('sha256', json_encode(array_values($args)));
    }

    public static function humanInterval(?int $seconds): string
    {
        if (! $seconds) {
            return '';
        }
        foreach ([604800 => 'week', 86400 => 'day', 3600 => 'hour', 60 => 'minute', 1 => 'second'] as $size => $unit) {
            if ($seconds % $size === 0) {
                $n = intdiv($seconds, $size);

                return $n === 1 ? $unit : "{$n} {$unit}s";
            }
        }

        return "{$seconds} seconds";
    }
}
