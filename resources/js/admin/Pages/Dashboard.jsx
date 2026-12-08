/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowRight, Brush, ChevronDown, ChevronsUpDown, ChevronUp, FilePlus, LayoutTemplate, MessageSquare, Plug, Settings, X } from 'lucide-react';
import AdminLayout from '../Layouts/AdminLayout';
import Icon from '../Components/Icon';
import { Badge, Button, cx, Input, Notice, Textarea } from '../Components/ui';
import ViewOptions, { saveViewOptions } from '../Components/ViewOptions';
import HtmlContent from '../../shared/HtmlContent';
import { useRegistry } from '../../shared/registry';
import { __ } from '../../shared/i18n';

const WELCOME = 'welcome';

/** Columns from the saved order; widgets not in it go to their own column. */
function initialColumns(widgets, order) {
    const boxes = widgets.filter((w) => w.component !== 'core/welcome');
    const ids = new Set(boxes.map((w) => w.id));
    const cols = { normal: [], side: [] };
    if (order) {
        ['normal', 'side'].forEach((c) => (order[c] || []).forEach((id) => ids.has(id) && !cols.normal.includes(id) && !cols.side.includes(id) && cols[c].push(id)));
    }
    boxes.forEach((w) => !cols.normal.includes(w.id) && !cols.side.includes(w.id) && cols[w.column === 'side' ? 'side' : 'normal'].push(w.id));
    return cols;
}

export default function Dashboard({ widgets, screen = {} }) {
    const custom = useRegistry(window.CMS.registries.adminComponents);
    const byId = Object.fromEntries(widgets.map((w) => [w.id, w]));
    const welcome = widgets.find((w) => w.component === 'core/welcome');

    const [hidden, setHidden] = useState(screen.hidden || []);
    const [collapsed, setCollapsed] = useState(screen.collapsed || []);
    const [cols, setCols] = useState(() => initialColumns(widgets, screen.order));
    const [drag, setDrag] = useState(null); // {id, from}
    const [over, setOver] = useState(null); // {col, index}

    const persist = (data) => saveViewOptions('dashboard', data).catch(() => {});

    const changeOrder = (next) => {
        setCols(next);
        persist({ order: next });
    };

    const move = (id, dir) => {
        const col = cols.normal.includes(id) ? 'normal' : 'side';
        const list = cols[col].filter((x) => !hidden.includes(x));
        const i = list.indexOf(id);
        const swapWith = list[i + dir];
        const other = col === 'normal' ? 'side' : 'normal';
        const next = { normal: [...cols.normal], side: [...cols.side] };
        if (swapWith) {
            const a = next[col].indexOf(id);
            const b = next[col].indexOf(swapWith);
            [next[col][a], next[col][b]] = [next[col][b], next[col][a]];
        } else {
            // Past the end of a column: move to the other column .
            next[col] = next[col].filter((x) => x !== id);
            if (dir > 0) next[other].unshift(id);
            else next[other].push(id);
        }
        changeOrder(next);
    };

    const toggleCollapsed = (id) => {
        const next = collapsed.includes(id) ? collapsed.filter((x) => x !== id) : [...collapsed, id];
        setCollapsed(next);
        persist({ collapsed: next });
    };

    const hide = (id) => {
        const next = [...hidden, id];
        setHidden(next);
        persist({ hidden: next });
    };

    const dropAt = (col, index) => {
        if (!drag) return;
        const next = { normal: cols.normal.filter((x) => x !== drag.id), side: cols.side.filter((x) => x !== drag.id) };
        // `index` counts visible boxes; translate to the full list.
        const visible = next[col].filter((x) => !hidden.includes(x));
        const before = visible[index];
        const at = before === undefined ? next[col].length : next[col].indexOf(before);
        next[col].splice(at, 0, drag.id);
        setDrag(null);
        setOver(null);
        changeOrder(next);
    };

    const body = (w) => {
        const Core = CORE[w.component];
        if (Core) return <Core {...w.props} />;
        const Extension = w.component ? custom[w.component] : null;
        if (Extension) return <Extension {...w.props} />;
        if (w.component) return <p className="text-sm text-slate-500">{__("Loading")} {w.component}…</p>;
        return <HtmlContent html={w.html} className="pm-html text-sm" />;
    };

    const column = (col) => {
        const list = cols[col].filter((id) => byId[id] && !hidden.includes(id));
        const zone = (index) => ({
            onDragOver: (e) => {
                if (!drag) return;
                e.preventDefault();
                e.stopPropagation();
                if (over?.col !== col || over?.index !== index) setOver({ col, index });
            },
            onDrop: (e) => {
                e.preventDefault();
                e.stopPropagation();
                dropAt(col, index);
            },
        });
        return (
            <div {...zone(list.length)} className={cx('min-h-24 space-y-6 rounded-xl', drag && 'outline-2 -outline-offset-2 outline-dashed outline-slate-300')} data-column={col}>
                {list.map((id, i) => (
                    <div key={id} {...zone(i)}>
                        {over?.col === col && over?.index === i && drag?.id !== id && <div className="mb-3 h-1 rounded bg-brand-400" />}
                        <DashboardBox
                            widget={byId[id]}
                            collapsed={collapsed.includes(id)}
                            dragging={drag?.id === id}
                            onToggle={() => toggleCollapsed(id)}
                            onUp={() => move(id, -1)}
                            onDown={() => move(id, 1)}
                            onHide={() => hide(id)}
                            onDragStart={() => setDrag({ id })}
                            onDragEnd={() => (setDrag(null), setOver(null))}
                        >
                            {body(byId[id])}
                        </DashboardBox>
                    </div>
                ))}
                {list.length === 0 && <p className="py-8 text-center text-sm text-slate-400">{drag ? 'Drop boxes here' : ''}</p>}
                {over?.col === col && over?.index === list.length && list.length > 0 && <div className="h-1 rounded bg-brand-400" />}
            </div>
        );
    };

    return (
        <AdminLayout title={__("Dashboard")}>
            <ViewOptions
                screen="dashboard"
                description={__("Some screen elements can be shown or hidden by using the checkboxes. Expand or collapse the boxes by clicking their headings, and arrange them by dragging their headings or by clicking the up and down arrows.")}
                elements={widgets.map((w) => ({ id: w.component === 'core/welcome' ? WELCOME : w.id, label: w.title }))}
                hidden={hidden}
                onHiddenChange={setHidden}
            />
            <h1 className="mb-6 text-2xl font-semibold tracking-tight">{__("Dashboard")}</h1>
            {welcome && !hidden.includes(WELCOME) && <Welcome onDismiss={() => hide(WELCOME)} />}
            <div className="mt-6 grid gap-6 xl:grid-cols-3">
                <div className="xl:col-span-2">{column('normal')}</div>
                <div>{column('side')}</div>
            </div>
        </AdminLayout>
    );
}

/** A dashboard box: heading (drag handle, click to collapse) + up/down/hide controls. */
function DashboardBox({ widget, collapsed, dragging, onToggle, onUp, onDown, onHide, onDragStart, onDragEnd, children }) {
    const btn = 'rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700';
    return (
        <section className={cx('rounded-xl border border-slate-200 bg-white shadow-sm', dragging && 'opacity-40')} data-box={widget.id}>
            <header
                draggable
                onDragStart={(e) => {
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', widget.id);
                    onDragStart();
                }}
                onDragEnd={onDragEnd}
                className={cx('flex cursor-move items-center gap-2 px-5 py-3', !collapsed && 'border-b border-slate-100')}
            >
                <h2 className="min-w-0 flex-1 text-sm font-semibold text-slate-800">
                    <button type="button" onClick={onToggle} className="w-full truncate text-left" aria-expanded={!collapsed}>
                        {widget.title}
                    </button>
                </h2>
                <button type="button" className={btn} title={__("Move up")} onClick={onUp}>
                    <ChevronUp className="size-4" />
                    <span className="sr-only">{__("Move")} {widget.title} up</span>
                </button>
                <button type="button" className={btn} title={__("Move down")} onClick={onDown}>
                    <ChevronDown className="size-4" />
                    <span className="sr-only">{__("Move")} {widget.title} down</span>
                </button>
                <button type="button" className={btn} title={collapsed ? 'Expand' : 'Collapse'} onClick={onToggle}>
                    <ChevronsUpDown className="size-4" />
                    <span className="sr-only">{__("Toggle panel:")} {widget.title}</span>
                </button>
                <button type="button" className={btn} title={__("Hide (View Options brings it back)")} onClick={onHide}>
                    <X className="size-4" />
                    <span className="sr-only">{__("Hide")} {widget.title}</span>
                </button>
            </header>
            {!collapsed && <div className="p-5">{children}</div>}
        </section>
    );
}

function Welcome({ onDismiss }) {
    const { site } = usePage().props;
    const links = [
        { icon: Brush, label: __("Open the Site Designer"), href: '/admin/customize' },
        { icon: LayoutTemplate, label: __("Choose a template"), href: '/admin/templates' },
        { icon: Plug, label: __("Add extensions"), href: '/admin/extensions' },
        { icon: FilePlus, label: __("Write your first entry"), href: '/admin/content/entry/create' },
        { icon: Settings, label: __("Open Configuration"), href: '/admin/settings/general' },
        { icon: MessageSquare, label: __("Manage comments"), href: '/admin/comments' },
    ];
    return (
        <section className="relative overflow-hidden rounded-xl bg-gradient-to-br from-brand-600 via-brand-700 to-slate-900 p-6 text-white shadow-sm sm:p-8">
            {onDismiss && (
                <button type="button" onClick={onDismiss} className="absolute right-4 top-4 inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs text-brand-100 hover:bg-white/10 hover:text-white">
                    <X className="size-3.5" /> {__("Dismiss")}
                </button>
            )}
            <h2 className="text-2xl font-semibold">{__("Welcome to")} {site?.name}!</h2>
            <p className="mt-1 text-brand-100">{__("A few places to start building your site.")}</p>
            <div className="mt-6 grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                {links.map(({ icon: I, label, href }) => (
                    <Link key={href} href={href} className="group flex items-center gap-3 rounded-lg bg-white/10 px-4 py-3 text-sm font-medium backdrop-blur transition hover:bg-white/20">
                        <I className="size-5 text-brand-200" />
                        <span className="flex-1">{label}</span>
                        <ArrowRight className="size-4 opacity-0 transition group-hover:opacity-100" />
                    </Link>
                ))}
            </div>
        </section>
    );
}

function SiteOverview({ items = [], pending_comments, template, version, search_discouraged }) {
    return (
        <>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                {items.map((item) => (
                    <Link key={item.label} href={item.url} className="flex items-center gap-3 rounded-lg border border-slate-200 p-3 hover:border-brand-300 hover:bg-brand-50/40">
                        <Icon name={item.icon} className="size-5 text-slate-400" />
                        <span>
                            <span className="block text-lg font-semibold leading-none text-slate-900">{item.count}</span>
                            <span className="text-xs text-slate-500">{item.label}</span>
                        </span>
                    </Link>
                ))}
            </div>
            {pending_comments > 0 && (
                <p className="mt-4 text-sm">
                    <Link href="/admin/comments?status=pending" className="text-amber-700 hover:underline">
                        {pending_comments} comment{pending_comments === 1 ? '' : 's'} {__("awaiting moderation")}
                    </Link>
                </p>
            )}
            <p className="mt-4 text-sm text-slate-600">
                {__("Running version")} {version} {__("with the")} <Link href="/admin/templates" className="text-brand-600 hover:underline">{template}</Link> {__("template.")}
            </p>
            {search_discouraged && (
                <Notice type="warning" className="mt-3">
                    {__("Search engines discouraged")}
                </Notice>
            )}
        </>
    );
}

function Activity({ scheduled = [], recent = [], comments = [], show_comments = true }) {
    return (
        <>
            {scheduled.length > 0 && <EntryList heading={__("Publishing Soon")} items={scheduled} />}
            <EntryList heading={__("Recently Published")} items={recent} empty="Nothing published yet." />
            {show_comments && <h3 className="mb-2 mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">{__("Recent Comments")}</h3>}
            {show_comments && comments.length === 0 && <p className="text-sm text-slate-500">{__("No comments yet.")}</p>}
            <ul className="divide-y divide-slate-100">
                {comments.map((c) => (
                    <li key={c.id} className="py-2 text-sm">
                        <p className="text-slate-600">
                            {__("From")} <strong className="text-slate-800">{c.author}</strong> on{' '}
                            {c.entry_url ? (
                                <Link href={c.entry_url} className="text-brand-600 hover:underline">
                                    {c.entry}
                                </Link>
                            ) : (
                                c.entry
                            )}{' '}
                            {c.status === 'pending' && <Badge color="amber">{__("Pending")}</Badge>}
                        </p>
                        <p className="text-slate-500">{c.excerpt}</p>
                    </li>
                ))}
            </ul>
        </>
    );
}

function EntryList({ heading, items, empty }) {
    return (
        <>
            <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{heading}</h3>
            {!items.length && empty && <p className="mb-2 text-sm text-slate-500">{empty}</p>}
            <ul className="mb-4 space-y-1.5">
                {items.map((p) => (
                    <li key={p.id} className="flex gap-3 text-sm">
                        <span className="w-28 shrink-0 text-slate-500">{p.date}</span>
                        <Link href={p.edit_url} className="truncate text-brand-600 hover:underline">
                            {p.title}
                        </Link>
                    </li>
                ))}
            </ul>
        </>
    );
}

function QuickEntry({ drafts = [] }) {
    const form = useForm({ title: '', content: '' });
    return (
        <>
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/admin/quick-entry', { preserveScroll: true, onSuccess: () => form.reset() });
                }}
                className="space-y-3"
            >
                <Input placeholder={__("Title")} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                <Textarea placeholder={__("What’s on your mind?")} value={form.data.content} onChange={(e) => form.setData('content', e.target.value)} rows={4} />
                <Button type="submit" variant="secondary" loading={form.processing}>
                    {__("Save Draft")}
                </Button>
            </form>
            {drafts.length > 0 && (
                <>
                    <h3 className="mb-2 mt-5 text-xs font-semibold uppercase tracking-wide text-slate-500">{__("Your Recent Drafts")}</h3>
                    <ul className="space-y-1.5">
                        {drafts.map((d) => (
                            <li key={d.id} className="text-sm">
                                <Link href={d.edit_url} className="text-brand-600 hover:underline">
                                    {d.title}
                                </Link>{' '}
                                <span className="text-slate-500">{d.date}</span>
                            </li>
                        ))}
                    </ul>
                </>
            )}
        </>
    );
}

function SystemStatusCard({ counts = {} }) {
    const critical = counts.critical || 0;
    const recommended = counts.recommended || 0;
    const good = critical === 0 && recommended <= 2;
    return (
        <div className="flex items-start gap-5">
            <div className="flex w-28 shrink-0 flex-col items-center gap-2 text-center">
                <span className={`grid size-12 place-items-center rounded-full border-4 ${good ? 'border-emerald-500' : 'border-amber-500'}`} />
                <span className="text-sm font-medium text-slate-700">{good ? __('Good') : __('Should be improved')}</span>
            </div>
            <div className="text-sm text-slate-600">
                {critical + recommended === 0 ? (
                    <p>{__("Everything checks out. No problems found.")}</p>
                ) : (
                    <p>
                        {critical > 0 ? __('There is a critical problem to fix. Open the details to see what it is and how to fix it.') : __('Your site’s health is looking good, but there are still some things you can do to improve its performance and security.')}
                    </p>
                )}
                <p className="mt-2">
                    {__("Take a look at the")} <strong>{critical + recommended} items</strong> {__("on the")}{' '}
                    <Link href="/admin/tools/system-status" className="text-brand-600 hover:underline">
                        {__("System Status screen")}
                    </Link>
                    .
                </p>
            </div>
        </div>
    );
}

const CORE = {
    'core/system-status': SystemStatusCard,
    'core/welcome': Welcome,
    'core/overview': SiteOverview,
    'core/activity': Activity,
    'core/quick-entry': QuickEntry,
};
