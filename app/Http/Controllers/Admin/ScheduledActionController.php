<?php

/**
 * BoholwebCMS
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Http\Controllers\Admin;

use App\Cms\Admin\ViewOptions;
use App\Cms\Scheduler\ActionScheduler;
use App\Http\Controllers\Controller;
use App\Models\ScheduledAction;
use App\Sdk\Account;
use App\Sdk\Setting;
use App\Sdk\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Tools → Scheduled Tasks.
 */
class ScheduledActionController extends Controller
{
    public function index(Request $request, ActionScheduler $scheduler, ViewOptions $screen)
    {
        if (! $scheduler->ready()) {
            return Inertia::render('Tools/ScheduledActions', ['ready' => false]);
        }

        $status = (string) $request->query('status', 'all');
        $q = ScheduledAction::query()->with(['logs' => fn ($l) => $l->latest('id')]);
        match ($status) {
            'past-due' => $q->where('status', 'pending')->where('scheduled_at', '<', now()->subMinutes(10)),
            'all' => null,
            default => array_key_exists($status, ScheduledAction::STATUSES) ? $q->where('status', $status) : null,
        };
        if ($s = trim((string) $request->query('s'))) {
            $q->whereSearch(['hook', 'args', 'group'], $s);
        }
        if ($group = (string) $request->query('group')) {
            $q->where('group', $group);
        }
        $order = $request->query('order') === 'asc' ? 'asc' : 'desc';
        $orderby = in_array($request->query('orderby'), ['hook', 'scheduled_at', 'group', 'status'], true) ? $request->query('orderby') : 'scheduled_at';
        $q->orderBy($orderby, $order)->orderByDesc('id');

        $perPage = $screen->perPage('scheduled-tasks', 20);
        $actions = $q->paginate($perPage)->withQueryString()->through(fn (ScheduledAction $a) => [
            'id' => $a->id,
            'hook' => $a->hook,
            'status' => $a->status,
            'args' => $a->args ?? [],
            'group' => $a->group,
            'recurrence' => $a->interval ? 'Every '.ActionScheduler::humanInterval($a->interval) : 'Non-repeating',
            'scheduled_at' => $a->scheduled_at?->toIso8601String(),
            'scheduled' => $a->scheduled_at ? Site::date($a->scheduled_at, 'Y-m-d H:i:s') : '—',
            'relative' => $a->scheduled_at?->diffForHumans(),
            'past_due' => $a->status === 'pending' && $a->scheduled_at && $a->scheduled_at->lt(now()->subMinutes(10)),
            'attempts' => $a->attempts,
            'logs' => $a->logs->take(6)->map(fn ($l) => ['message' => $l->message, 'date' => Site::date($l->created_at, 'Y-m-d H:i:s')])->values(),
        ]);

        $counts = ScheduledAction::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $tabs = [['key' => 'all', 'label' => 'All', 'count' => $counts->sum()]];
        foreach (ScheduledAction::STATUSES as $key => $label) {
            if (($counts[$key] ?? 0) > 0) {
                $tabs[] = ['key' => $key, 'label' => $label, 'count' => $counts[$key]];
            }
        }
        if ($pastDue = $scheduler->pastDueCount()) {
            $tabs[] = ['key' => 'past-due', 'label' => 'Past-due', 'count' => $pastDue];
        }

        $last = Setting::get(ActionScheduler::RUNNER_OPTION);

        return Inertia::render('Tools/ScheduledActions', [
            'ready' => true,
            'actions' => $actions,
            'tabs' => $tabs,
            'filters' => ['status' => $status, 's' => $request->query('s'), 'group' => $request->query('group'), 'orderby' => $orderby, 'order' => $order],
            'groups' => ScheduledAction::where('group', '!=', '')->distinct()->orderBy('group')->pluck('group'),
            'screen' => ['id' => 'scheduled-tasks', 'per_page' => $perPage] + $screen->get('scheduled-tasks'),
            'runner' => [
                'cron' => $scheduler->cronActive(),
                'last_run' => is_array($last) && ! empty($last['at']) ? \Illuminate\Support\Carbon::createFromTimestamp((int) $last['at'])->diffForHumans() : null,
                'context' => is_array($last) ? ($last['context'] ?? null) : null,
                'command' => '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1',
            ],
        ]);
    }

    public function run(ActionScheduler $scheduler, ScheduledAction $scheduled)
    {
        $action = $scheduled;
        if ($action->status !== 'pending') {
            return back()->with('error', 'Only pending actions can be run.');
        }
        $ok = $scheduler->execute($action, 'the admin');

        return back()->with($ok ? 'success' : 'error', $ok ? "Ran “{$action->hook}”." : "“{$action->hook}” failed — see its log.");
    }

    public function cancel(ActionScheduler $scheduler, ScheduledAction $scheduled)
    {
        $action = $scheduled;
        $scheduler->cancel($action, 'Canceled from the admin by '.(Account::user()?->username ?? 'a user').'.');

        return back()->with('success', "Canceled “{$action->hook}”.");
    }

    public function bulk(Request $request, ActionScheduler $scheduler)
    {
        $data = $request->validate(['action' => 'required|in:delete,cancel,run', 'ids' => 'required|array|max:500', 'ids.*' => 'integer']);
        $actions = ScheduledAction::whereIn('id', $data['ids'])->get();
        $n = 0;
        foreach ($actions as $action) {
            if ($data['action'] === 'delete') {
                $action->delete();
                $n++;
            } elseif ($data['action'] === 'cancel' && $action->status === 'pending') {
                $scheduler->cancel($action, 'Canceled from the admin.');
                $n++;
            } elseif ($data['action'] === 'run' && $action->status === 'pending') {
                $scheduler->execute($action, 'the admin');
                $n++;
            }
        }

        return back()->with('success', match ($data['action']) { 'delete' => "Deleted {$n} actions.", 'cancel' => "Canceled {$n} actions.", 'run' => "Ran {$n} actions." });
    }

    /** "Run due actions now" button. */
    public function runQueue(ActionScheduler $scheduler)
    {
        $n = $scheduler->run('the admin');

        return back()->with('success', $n ? "Processed {$n} due action".($n > 1 ? 's' : '').'.' : 'No actions were due.');
    }
}
