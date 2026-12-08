/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Head, Link, router, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import { ChevronDown, ChevronRight, ExternalLink, Info, LogOut, Menu as MenuIcon, Plus, User, X } from 'lucide-react';
import Icon from '../Components/Icon';
import { Copyright, cx, Dropdown, DropdownItem, Notice } from '../Components/ui';
import HtmlContent from '../../shared/HtmlContent';
import { AutoViewOptions, screenIdFromUrl, useViewOptionsHost, ViewOptionsContext } from '../Components/ViewOptions';
import { __ } from '../../shared/i18n';

/**
 * Admin shell: the sidebar is built entirely from the server-side menu
 * (core items + everything extensions add via Panel::menu / Panel::submenu).
 */
export default function AdminLayout({ title, children, wide = false, viewOptions }) {
    const { adminMenu = [], adminNotices = [], auth, site, flash, cms, toolbar } = usePage().props;
    const [mobileOpen, setMobileOpen] = useState(false);
    const [toast, setToast] = useState(null);
    const [dismissed, setDismissed] = useState([]);

    const currentUrl = usePage().url;
    const activeMenu = useMemo(() => findActive(adminMenu, currentUrl), [adminMenu, currentUrl]);
    // View Options on every screen: a page passes viewOptions={{ screen, perPage, extra }} or false for none.
    const vo = viewOptions === false ? null : { screen: screenIdFromUrl(currentUrl), ...(viewOptions || {}) };
    const viewHost = useViewOptionsHost(vo?.screen || '');

    useEffect(() => {
        const msg = flash?.success || flash?.error || flash?.info;
        if (msg) {
            setToast({ type: flash.error ? 'error' : flash.success ? 'success' : 'info', message: msg, id: Date.now() });
        }
    }, [flash]);

    useEffect(() => {
        if (!toast || toast.type === 'error') return;
        const t = setTimeout(() => setToast(null), 5000);
        return () => clearTimeout(t);
    }, [toast]);

    useEffect(() => router.on('navigate', () => setMobileOpen(false)), []);
    useEffect(() => labelListCells(), []);

    return (
        <div className="min-h-screen bg-slate-100">
            <Head title={title ? `${title} ‹ ${site?.name ?? ''}` : site?.name} />

            {/* Top bar */}
            <a href="#cms-main" className="sr-only focus:not-sr-only focus:fixed focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:text-slate-900">
                {__('Skip to main content')}
            </a>
            <header className="fixed inset-x-0 top-0 z-30 flex h-12 items-center gap-2 bg-slate-950 px-3 text-sm text-slate-200">
                <button className="rounded p-1.5 hover:bg-slate-800 lg:hidden" onClick={() => setMobileOpen((o) => !o)} aria-label={__("Toggle menu")}>
                    {mobileOpen ? <X className="size-5" /> : <MenuIcon className="size-5" />}
                </button>
                <a href={site?.url} className="flex items-center gap-2 rounded px-2 py-1 font-medium hover:bg-slate-800 hover:text-white" target="_blank" rel="noreferrer">
                    <span className="grid size-6 place-items-center rounded bg-brand-600 text-xs font-bold text-white">{(cms?.name || 'P')[0]}</span>
                    <span className="max-w-48 truncate">{site?.name}</span>
                    <ExternalLink className="size-3.5 opacity-60" />
                </a>
                {(auth?.user?.can?.['entries.edit'] || auth?.user?.can?.edit_entries) && (
                    <Dropdown
                        align="left"
                        trigger={
                            <button className="flex items-center gap-1 rounded px-2 py-1 hover:bg-slate-800 hover:text-white">
                                <Plus className="size-4" /> {__("New")}
                            </button>
                        }
                    >
                        <DropdownItem href="/admin/content/entry/create">{__("Entry")}</DropdownItem>
                        <DropdownItem href="/admin/content/page/create">{__("Page")}</DropdownItem>
                        <DropdownItem href="/admin/media">{__("Media")}</DropdownItem>
                        <DropdownItem href="/admin/users/create">{__("User")}</DropdownItem>
                    </Dropdown>
                )}
                <ToolbarItems items={toolbar} />
                <div className="ml-auto" />
                {auth?.user && (
                    <div>
                    <Dropdown
                        trigger={
                            <button className="flex items-center gap-2 rounded px-2 py-1 hover:bg-slate-800">
                                <span className="hidden sm:inline">{__("Hi,")} {auth.user.name}</span>
                                {auth.user.avatar ? <img src={auth.user.avatar} alt="" className="size-6 rounded-full bg-slate-700" /> : <span className="size-6 rounded-full bg-slate-700" aria-hidden="true" />}
                                <ChevronDown className="size-3.5" />
                            </button>
                        }
                    >
                        <div className="border-b border-slate-100 px-3 py-2 text-xs text-slate-500">
                            {__("Signed in as")} <strong className="text-slate-700">{auth.user.username}</strong>
                        </div>
                        <DropdownItem href="/admin/profile">
                            <span className="flex items-center gap-2">
                                <User className="size-4" /> {__("Edit Profile")}
                            </span>
                        </DropdownItem>
                        <DropdownItem href="/admin/about">
                            <span className="flex items-center gap-2">
                                <Info className="size-4" /> {__('About')} {cms?.name}
                            </span>
                        </DropdownItem>
                        <DropdownItem href="/logout" method="post" as="button">
                            <span className="flex items-center gap-2">
                                <LogOut className="size-4" /> {__("Log Out")}
                            </span>
                        </DropdownItem>
                    </Dropdown>
                    </div>
                )}
            </header>

            {/* Sidebar: grouped under headings (General, Apps, Administration …) */}
            <aside
                className={cx(
                    'cms-sidebar fixed bottom-0 left-0 top-12 z-20 flex w-64 flex-col border-r border-white/5 bg-[#0b0f19] text-slate-300 transition-transform lg:translate-x-0',
                    mobileOpen ? 'translate-x-0' : '-translate-x-full',
                )}
            >
                <nav className="flex-1 overflow-y-auto px-3 pb-4 pt-3 [scrollbar-color:#334155_transparent] [scrollbar-width:thin]" aria-label={__('Main menu')}>
                    {groupMenu(adminMenu).map((group) => (
                        <div key={group.key} className="mb-4 last:mb-0">
                            {group.title && <p className="px-2 pb-1.5 pt-1 text-[11px] font-medium tracking-wide text-slate-500">{group.title}</p>}
                            <ul className="space-y-0.5">
                                {group.items.map((item) => (
                                    <MenuItem key={item.slug} item={item} active={activeMenu} />
                                ))}
                            </ul>
                        </div>
                    ))}
                </nav>
            </aside>
            {mobileOpen && <div className="fixed inset-0 z-10 bg-black/30 lg:hidden" onClick={() => setMobileOpen(false)} />}

            {/* Content */}
            <main id="cms-main" className="pt-12 lg:pl-64">
                <div className={cx('mx-auto p-4 sm:p-6 lg:p-8', wide ? 'max-w-none' : 'max-w-screen-2xl')}>
                    <div className="cms-notices mb-4 space-y-2 empty:hidden">
                        {adminNotices
                            .map((n, i) => ({ n, id: n.key || `${i}:${n.message}` }))
                            .filter(({ id }) => !dismissed.includes(id))
                            .map(({ n, id }) => (
                                <Notice
                                    key={id}
                                    type={n.type}
                                    onDismiss={n.dismissible === false ? undefined : () => {
                                        setDismissed((d) => [...d, id]);
                                        if (n.dismiss) router.post(n.dismiss, {}, { preserveScroll: true, preserveState: true });
                                    }}
                                >
                                    {n.html ? <HtmlContent html={n.message} /> : n.message}
                                </Notice>
                            ))}
                    </div>
                    <ViewOptionsContext.Provider value={viewHost.value}>
                        {vo && !viewHost.claimed && <AutoViewOptions screen={vo.screen} perPage={vo.perPage} extra={vo.extra} />}
                        {children}
                    </ViewOptionsContext.Provider>
                    <footer className="mt-12 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-4 text-xs text-slate-500">
                        <span>
                            {cms?.footer ? (
                                <HtmlContent html={cms.footer} as="span" />
                            ) : (
                                <>
                                    {__("Thank you for creating with")}{' '}
                                    <a href={cms?.website} target="_blank" rel="noopener noreferrer" className="font-medium text-brand-700 hover:underline">
                                        {cms?.name}
                                    </a>
                                    .
                                </>
                            )}
                        </span>
                        <span>
                            <Copyright cms={cms} className="font-medium text-brand-700 hover:underline" /> ·{' '}
                            <Link href="/admin/about" className="hover:text-brand-700 hover:underline">
                                {__('Version')} {cms?.version}
                            </Link>
                        </span>
                    </footer>
                </div>
            </main>

            {/* Flash toast (raised above floating buttons such as BoholwebAI's: they set --cms-toast-bottom) */}
            {toast && (
                <div className="cms-toast fixed right-5 z-50 w-[22rem] max-w-[calc(100vw-2.5rem)]" style={{ bottom: 'var(--cms-toast-bottom, 1.25rem)' }}>
                    <Notice type={toast.type} onDismiss={() => setToast(null)} className="shadow-lg">
                        {toast.message}
                    </Notice>
                </div>
            )}
        </div>
    );
}

function MenuItem({ item, active }) {
    const isActive = active?.parent === item.slug;
    const [open, setOpen] = useState(isActive);
    useEffect(() => setOpen(isActive), [isActive]);
    const hasChildren = item.children?.length > 0;
    const exact = isActive && !active?.child;
    const badge = (n) => (n ? <span className="rounded-full bg-amber-500 px-1.5 text-[11px] font-semibold leading-[18px] text-white">{n}</span> : null);

    return (
        <li>
            <div
                className={cx(
                    'group flex items-stretch rounded-lg transition-colors',
                    isActive ? 'bg-brand-500/15 text-brand-300' : 'text-slate-300 hover:bg-white/5 hover:text-white',
                )}
            >
                <Link href={item.url} className="flex min-w-0 flex-1 items-center gap-3 rounded-lg px-2.5 py-2 text-sm font-medium" aria-current={exact ? 'page' : undefined}>
                    <Icon name={item.icon} className={cx('size-[18px] shrink-0', isActive ? 'text-brand-400' : 'text-slate-400 group-hover:text-slate-200')} />
                    <span className="flex-1 truncate">{item.title}</span>
                    {badge(item.badge)}
                </Link>
                {hasChildren && (
                    <button
                        type="button"
                        className={cx('grid w-8 shrink-0 place-items-center rounded-lg', isActive ? 'text-brand-300' : 'text-slate-500 hover:text-white')}
                        onClick={() => setOpen((o) => !o)}
                        aria-expanded={open}
                        aria-label={`${open ? __('Close') : __('Open')} ${item.title}`}
                    >
                        <ChevronRight className={cx('size-4 transition-transform', open && 'rotate-90')} />
                    </button>
                )}
            </div>
            {hasChildren && open && (
                <ul className="mb-1 ml-[1.35rem] mt-0.5 space-y-0.5 border-l border-white/10 pl-3">
                    {item.children.map((child) => {
                        const on = isActive && active?.child === child.slug;
                        return (
                            <li key={child.slug}>
                                <Link
                                    href={child.url}
                                    aria-current={on ? 'page' : undefined}
                                    className={cx(
                                        'flex items-center gap-2 rounded-md px-2.5 py-1.5 text-[13px] transition-colors',
                                        on ? 'bg-white/5 font-semibold text-white' : 'text-slate-400 hover:bg-white/5 hover:text-white',
                                    )}
                                >
                                    <span className="flex-1 truncate">{child.title}</span>
                                    {badge(child.badge)}
                                </Link>
                            </li>
                        );
                    })}
                </ul>
            )}
        </li>
    );
}

/** Consecutive items with the same group become one section under its heading. */
function groupMenu(menu) {
    const groups = [];
    for (const item of menu) {
        const key = item.group || 'apps';
        const last = groups[groups.length - 1];
        if (last && last.group === key) last.items.push(item);
        else groups.push({ group: key, key: key + '-' + groups.length, title: item.group_title || '', items: [item] });
    }
    return groups;
}

/**
 * Find the menu entry matching the current URL (longest prefix wins).
 */
function findActive(menu, currentUrl) {
    const current = new URL(currentUrl, window.location.origin);
    const path = current.pathname.replace(/\/+$/, '') || '/';
    let best = null;

    const score = (url) => {
        if (!url || url === '#') return -1;
        const u = new URL(url, window.location.origin);
        const p = u.pathname.replace(/\/+$/, '') || '/';
        let s = -1;
        if (p === path) s = 1000 + p.length;
        else if (path.startsWith(p + '/') && p !== '/admin') s = p.length;
        // Query-sensitive items (e.g. taxonomy screens per entry type)
        if (s >= 0 && u.search) {
            const wanted = new URLSearchParams(u.search);
            for (const [k, v] of wanted) {
                if (current.searchParams.get(k) === v) s += 10;
            }
        }
        return s;
    };

    for (const item of menu) {
        const own = score(item.url);
        if (own >= 0 && (!best || own > best.score)) best = { parent: item.slug, child: null, score: own };
        for (const child of item.children || []) {
            const s = score(child.url);
            if (s >= 0 && (!best || s >= best.score)) best = { parent: item.slug, child: child.slug, score: s };
        }
    }
    return best;
}

/**
 * Top bar items from the admin:toolbar modifier (2.18.2). Each item: { title, href, method ('get'|'post'),
 * icon, description, order, badge, badge_color (red|amber|brand), children: { key: item } }. The core adds Clear Cache,
 * Site Audit and, when the last check found issues, System Status with their number.
 */
function ToolbarItems({ items }) {
    const [busy, setBusy] = useState(null);
    const list = Object.entries(items && typeof items === 'object' ? items : {})
        .filter(([, item]) => item && item.title)
        .sort(([, a], [, b]) => (a.order ?? 50) - (b.order ?? 50));
    if (!list.length) return null;

    const run = (key, item) => (e) => {
        if ((item.method || 'get').toLowerCase() === 'get') return;
        e.preventDefault();
        if (busy) return;
        setBusy(key);
        router.visit(item.href, { method: item.method.toLowerCase(), preserveScroll: true, preserveState: true, onFinish: () => setBusy(null) });
    };
    const cls = 'flex items-center gap-1.5 rounded px-2 py-1 text-slate-200 hover:bg-slate-800 hover:text-white disabled:opacity-60';

    return (
        <nav className="cms-toolbar flex items-center gap-0.5" aria-label={__('Quick actions')}>
            {list.map(([key, item]) => {
                const children = Object.entries(item.children && typeof item.children === 'object' ? item.children : {}).filter(([, c]) => c && c.title);
                const label = (
                    <>
                        {item.icon && <Icon name={item.icon} className={cx('size-4 opacity-80', busy === key && 'animate-spin')} />}
                        <span className="hidden md:inline">{__(item.title)}</span>
                        {item.badge ? (
                            <span className={cx('rounded-full px-1.5 text-[11px] font-semibold leading-5 text-white', item.badge_color === 'red' ? 'bg-red-600' : item.badge_color === 'amber' ? 'bg-amber-500' : 'bg-brand-600')}>{item.badge}</span>
                        ) : null}
                    </>
                );
                if (children.length) {
                    return (
                        <Dropdown key={key} align="left" trigger={<button type="button" className={cls} title={item.description || item.title}>{label}<ChevronDown className="size-3.5" /></button>}>
                            {children.map(([ck, c]) => (
                                <DropdownItem key={ck} href={c.href} method={c.method} as={c.method && c.method !== 'get' ? 'button' : undefined}>
                                    {__(c.title)}
                                </DropdownItem>
                            ))}
                        </Dropdown>
                    );
                }
                const post = (item.method || 'get').toLowerCase() !== 'get';
                return post ? (
                    <button key={key} type="button" className={cls} onClick={run(key, item)} disabled={busy === key} title={item.description || item.title} aria-label={item.title}>
                        {label}
                    </button>
                ) : item.external ? (
                    <a key={key} href={item.href} className={cls} title={item.description || item.title} target="_blank" rel="noreferrer">{label}</a>
                ) : (
                    <Link key={key} href={item.href} className={cls} title={item.description || item.title} aria-label={item.title}>
                        {label}
                    </Link>
                );
            })}
        </nav>
    );
}

/**
 * On phones, list tables (table.cms-list) show each row as a stacked card. Each cell gets its column's heading as
 * data-label so the stacked card can name it (2.20.6). Runs again whenever the list changes.
 */
function labelListCells() {
    if (typeof document === 'undefined') return undefined;
    const label = () => {
        document.querySelectorAll('table.cms-list').forEach((table) => {
            const heads = [...(table.tHead?.rows[0]?.cells || [])].map((th) => (th.querySelector('input') ? '' : th.textContent.trim()));
            [...table.tBodies].forEach((body) => [...body.rows].forEach((row) => [...row.cells].forEach((td, i) => {
                const text = td.colSpan > 1 ? '' : heads[i] || '';
                if (td.dataset.label !== text) td.dataset.label = text;
            })));
        });
    };
    label();
    const main = document.querySelector('main') || document.body;
    let queued = false;
    const observer = new MutationObserver(() => {
        if (queued) return;
        queued = true;
        requestAnimationFrame(() => {
            queued = false;
            label();
        });
    });
    observer.observe(main, { childList: true, subtree: true });

    return () => observer.disconnect();
}

