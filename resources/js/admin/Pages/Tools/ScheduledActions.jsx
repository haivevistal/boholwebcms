/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router } from '@inertiajs/react';
import { Clock, Play } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import ViewOptions from '../../Components/ViewOptions';
import { Badge, Button, Card, EmptyState, Notice, Pagination, SearchBox, Select, StatusTabs, cx } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

const STATUS = { pending: ['Pending', 'amber'], running: ['In-progress', 'blue'], complete: ['Complete', 'green'], failed: ['Failed', 'red'], canceled: ['Canceled', 'slate'] };
const COLUMNS = [
    ['status', 'Status'],
    ['args', 'Arguments'],
    ['group', 'Group'],
    ['recurrence', 'Recurrence'],
    ['scheduled', 'Scheduled Date'],
    ['log', 'Log'],
];

export default function ScheduledActions({ ready, actions, tabs = [], filters = {}, groups = [], screen = {}, runner = {} }) {
    const [selected, setSelected] = useState([]);
    const [bulk, setBulk] = useState('');
    const [hidden, setHidden] = useState(screen.hidden || []);
    const base = '/admin/tools/scheduled-tasks';

    if (!ready) {
        return (
            <AdminLayout title={__("Scheduled Tasks")}>
                <h1 className="mb-4 text-2xl font-semibold tracking-tight">{__("Scheduled Tasks")}</h1>
                <Notice type="warning">{__("The scheduled tasks table doesn’t exist yet. Finish the update (Dashboard → System Updates) or run")} <code>php artisan migrate</code>.</Notice>
            </AdminLayout>
        );
    }

    const visit = (params) => router.get(base, { ...filters, ...params }, { preserveState: true, preserveScroll: true });
    const rows = actions.data;
    const show = (key) => !hidden.includes(key);
    const sort = (key, label) => (
        <button type="button" className="inline-flex items-center gap-1 hover:text-slate-900" onClick={() => visit({ orderby: key, order: filters.orderby === key && filters.order === 'asc' ? 'desc' : 'asc' })}>
            {label} {filters.orderby === key && <span className="text-xs">{filters.order === 'asc' ? '▲' : '▼'}</span>}
        </button>
    );
    const post = (url, data = {}) => router.post(url, data, { preserveScroll: true, onSuccess: () => setSelected([]) });

    return (
        <AdminLayout title={__("Scheduled Tasks")}>
            <ViewOptions screen="scheduled-tasks" title={__("Columns")} description={false} elements={COLUMNS.map(([id, label]) => ({ id, label }))} hidden={hidden} onHiddenChange={setHidden} perPage={screen.per_page ?? 20} />
            <div className="mb-2 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{__("Scheduled Tasks")}</h1>
                <Button size="sm" variant="secondary" icon={Play} onClick={() => post(`${base}/run-queue`)}>
                    {__("Run due tasks now")}
                </Button>
            </div>
            <p className="mb-4 max-w-3xl text-sm text-slate-600">
                {__("Background tasks that BoholwebCMS and your extensions schedule — sending emails later, syncing stock, daily reports. They run every minute from the server cron job.")}
                {runner.last_run && ` Last run ${runner.last_run}${runner.context ? ` (${runner.context})` : ''}.`}
            </p>
            {!runner.cron && (
                <Notice type="warning" className="mb-4 max-w-4xl">
                    {__("No cron job is running, so tasks only run when someone visits the site. Add this to your server’s cron jobs (CloudPanel: Site → Cron Jobs):")}
                    <code className="mt-2 block break-all rounded bg-white/70 px-2 py-1 text-xs">{runner.command}</code>
                </Notice>
            )}

            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <StatusTabs tabs={tabs} active={filters.status || 'all'} buildHref={(key) => `${base}?status=${key}`} />
                <SearchBox value={filters.s} onSearch={(s) => visit({ s, page: undefined })} placeholder={__("Search hook, args and group")} />
            </div>
            <div className="mb-3 flex flex-wrap items-center gap-2">
                <Select value={bulk} onChange={(e) => setBulk(e.target.value)} className="w-44" placeholder={__("Bulk actions")} options={{ run: 'Run', cancel: 'Cancel', delete: 'Delete' }} />
                <Button variant="secondary" disabled={!bulk || !selected.length} onClick={() => (bulk !== 'delete' || window.confirm(__("Delete the selected tasks and their logs?"))) && post(`${base}/bulk`, { action: bulk, ids: selected })}>
                    {__("Apply")}
                </Button>
                {groups.length > 0 && (
                    <Select value={filters.group || ''} onChange={(e) => visit({ group: e.target.value || undefined, page: undefined })} className="w-48" placeholder={__("All groups")} options={groups.map((g) => ({ value: g, label: g }))} />
                )}
            </div>

            <Card bodyClassName="p-0">
                <div className="overflow-x-auto">
                    <table className="w-full text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-left text-slate-600">
                            <tr>
                                <th className="w-10 px-4 py-2.5">
                                    <input type="checkbox" className="rounded border-slate-300" checked={rows.length > 0 && selected.length === rows.length} onChange={(e) => setSelected(e.target.checked ? rows.map((r) => r.id) : [])} aria-label={__("Select all")} />
                                </th>
                                <th className="px-3 py-2.5 font-medium">{sort('hook', 'Hook')}</th>
                                {show('status') && <th className="px-3 py-2.5 font-medium">{sort('status', 'Status')}</th>}
                                {show('args') && <th className="px-3 py-2.5 font-medium">{__("Arguments")}</th>}
                                {show('group') && <th className="px-3 py-2.5 font-medium">{sort('group', 'Group')}</th>}
                                {show('recurrence') && <th className="px-3 py-2.5 font-medium">{__("Recurrence")}</th>}
                                {show('scheduled') && <th className="whitespace-nowrap px-3 py-2.5 font-medium">{sort('scheduled_at', 'Scheduled Date')}</th>}
                                {show('log') && <th className="px-3 py-2.5 font-medium">{__("Log")}</th>}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-100">
                            {rows.map((a) => (
                                <tr key={a.id} className="group align-top hover:bg-slate-50/70" data-action={a.hook}>
                                    <td className="px-4 py-3">
                                        <input type="checkbox" className="rounded border-slate-300" checked={selected.includes(a.id)} onChange={(e) => setSelected((s) => (e.target.checked ? [...s, a.id] : s.filter((x) => x !== a.id)))} aria-label={`Select ${a.hook}`} />
                                    </td>
                                    <td className="px-3 py-3">
                                        <code className="font-medium text-slate-900">{a.hook}</code>
                                        {a.status === 'pending' && (
                                            <div className="mt-1 flex gap-2 text-xs opacity-0 transition group-hover:opacity-100 focus-within:opacity-100">
                                                <button type="button" className="text-brand-600 hover:underline" onClick={() => post(`${base}/${a.id}/run`)}>
                                                    {__("Run")}
                                                </button>
                                                <span className="text-slate-300">|</span>
                                                <button type="button" className="text-red-600 hover:underline" onClick={() => post(`${base}/${a.id}/cancel`)}>
                                                    {__("Cancel")}
                                                </button>
                                            </div>
                                        )}
                                    </td>
                                    {show('status') && (
                                        <td className="whitespace-nowrap px-3 py-3">
                                            <Badge color={STATUS[a.status]?.[1]}>{STATUS[a.status]?.[0] || a.status}</Badge>
                                            {a.past_due && (
                                                <Badge color="red" className="ml-1">
                                                    {__("Past-due")}
                                                </Badge>
                                            )}
                                        </td>
                                    )}
                                    {show('args') && (
                                        <td className="max-w-56 px-3 py-3">
                                            {a.args.length ? (
                                                <ul className="space-y-0.5 font-mono text-xs text-slate-700">
                                                    {a.args.map((v, i) => (
                                                        <li key={i} className="break-all">
                                                            {typeof v === 'object' ? JSON.stringify(v) : String(v)}
                                                        </li>
                                                    ))}
                                                </ul>
                                            ) : (
                                                <span className="text-slate-400">—</span>
                                            )}
                                        </td>
                                    )}
                                    {show('group') && <td className="whitespace-nowrap px-3 py-3 text-slate-600">{a.group || '—'}</td>}
                                    {show('recurrence') && <td className="whitespace-nowrap px-3 py-3 text-slate-600">{a.recurrence}</td>}
                                    {show('scheduled') && (
                                        <td className="whitespace-nowrap px-3 py-3 text-slate-600">
                                            {a.scheduled}
                                            <div className={cx('text-xs', a.past_due ? 'text-red-600' : 'text-slate-400')}>{a.relative}</div>
                                        </td>
                                    )}
                                    {show('log') && (
                                        <td className="min-w-64 px-3 py-3">
                                            <ol className="space-y-1 text-xs text-slate-600">
                                                {a.logs.map((l, i) => (
                                                    <li key={i}>
                                                        <span className="text-slate-400">{l.date}</span> {l.message}
                                                    </li>
                                                ))}
                                            </ol>
                                        </td>
                                    )}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {!rows.length && <EmptyState icon={Clock} title={__("No tasks found.")} />}
            </Card>
            <div className="mt-4">
                <Pagination meta={actions} />
            </div>
        </AdminLayout>
    );
}
