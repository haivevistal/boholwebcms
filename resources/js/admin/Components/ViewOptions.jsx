/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { router, usePage } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { createContext, useCallback, useContext, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Button, cx } from './ui';
import { __ } from '../../shared/i18n';

/** Save options for a screen; resolves with the saved options. */
export function saveViewOptions(screen, data) {
    return axios.post(`/admin/view-options/${screen}`, data, { headers: { Accept: 'application/json' } }).then((r) => r.data.options);
}

/**
 * The "View Options" tab + panel.
 *
 *   <ViewOptions
 *       screen="dashboard"
 *       title="Screen elements"
 *       elements={[{ id: 'activity', label: 'Activity' }]}   // checkboxes (checked = shown)
 *       hidden={hiddenIds} onHiddenChange={setHidden}
 *       perPage={20} onPerPageApply={(n) => …}               // optional "Items shown per page"
 *   >{extra panel content}</ViewOptions>
 *
 * Toggling a checkbox saves right away; "Apply" saves the page size and reloads the list.
 */
export default function ViewOptions({ screen, title = __("Screen elements"), description, elements = [], hidden = [], onHiddenChange, perPage, perPageLabel = 'Items shown per page:', onPerPageApply, children }) {
    const [open, setOpen] = useState(false);
    // A screen that draws its own View Options tells the layout, so it doesn't add the automatic one too.
    const host = useContext(ViewOptionsContext);
    useLayoutEffect(() => host?.claim(), [host]);
    const [size, setSize] = useState(perPage ?? 20);
    const [saving, setSaving] = useState(false);

    const toggle = (id, shown) => {
        const next = shown ? hidden.filter((h) => h !== id) : [...hidden, id];
        onHiddenChange?.(next);
        saveViewOptions(screen, { hidden: next }).catch(() => {});
    };

    const apply = () => {
        const n = Math.max(1, Math.min(999, parseInt(size, 10) || 20));
        setSaving(true);
        saveViewOptions(screen, { per_page: n })
            .then(() => (onPerPageApply ? onPerPageApply(n) : router.reload({ preserveScroll: true })))
            .finally(() => setSaving(false));
    };

    return (
        <div className="relative -mt-2 mb-4" data-view-options={screen}>
            {open && (
                <div className="mb-3 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" role="region" aria-label={__("View Options")}>
                    {elements.length > 0 && (
                        <fieldset>
                            <legend className="mb-1 text-sm font-semibold text-slate-800">{title}</legend>
                            {description !== false && (
                                <p className="mb-3 text-xs text-slate-500">{description || 'Choose what to show on this screen. Your choices are saved for your account.'}</p>
                            )}
                            <div className="flex flex-wrap gap-x-5 gap-y-2">
                                {elements.map((el) => (
                                    <label key={el.id} className="inline-flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" className="rounded border-slate-300 text-brand-600" checked={!hidden.includes(el.id)} onChange={(e) => toggle(el.id, e.target.checked)} />
                                        {el.label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}
                    {perPage !== undefined && (
                        <fieldset className={cx(elements.length > 0 && 'mt-4 border-t border-slate-100 pt-4')}>
                            <legend className="mb-2 text-sm font-semibold text-slate-800">{__("Pagination")}</legend>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-slate-700">
                                <label htmlFor={`${screen}-per-page`}>{perPageLabel}</label>
                                <input
                                    id={`${screen}-per-page`}
                                    type="number"
                                    min={1}
                                    max={999}
                                    value={size}
                                    onChange={(e) => setSize(e.target.value)}
                                    onKeyDown={(e) => e.key === 'Enter' && apply()}
                                    className="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm"
                                />
                                <Button size="sm" onClick={apply} loading={saving}>
                                    {__("Apply")}
                                </Button>
                            </div>
                        </fieldset>
                    )}
                    {children}
                </div>
            )}
            <div className="flex justify-end">
                <button
                    type="button"
                    aria-expanded={open}
                    onClick={() => setOpen((o) => !o)}
                    className={cx('inline-flex items-center gap-1 rounded-b-md border border-t-0 border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-600 shadow-sm hover:text-slate-900', open && 'text-slate-900')}
                >
                    {__("View Options")}
                    <ChevronDown className={cx('size-3.5 transition', open && 'rotate-180')} />
                </button>
            </div>
        </div>
    );
}


/* ------------------------------------------------------------------ View Options on every screen (2.16.2) */

/** Provided by AdminLayout: lets a screen's own <ViewOptions> replace the automatic one, and shares choices. */
export const ViewOptionsContext = createContext(null);

/** Screen-specific choices saved with View Options, e.g. const [size, setSize] = useViewSetting('size', 'medium'). */
export function useViewSetting(key, fallback) {
    const host = useContext(ViewOptionsContext);
    const value = host?.settings?.[key];
    return [value === undefined ? fallback : value, (v) => host?.setSetting(key, v)];
}

export function screenIdFromUrl(url) {
    const path = String(url || '').split(/[?#]/)[0].replace(/^\/admin\/?/, '');
    const id = path.split('/').filter((p) => p && !/^\d+$/.test(p)).join('-').toLowerCase().replace(/[^a-z0-9_-]/g, '');
    return (id || 'dashboard').slice(0, 80);
}

const slug = (t) => String(t || '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60);
const textOf = (el) => (el?.textContent || '').replace(/\s+/g, ' ').trim();
const esc = (v) => (window.CSS?.escape ? window.CSS.escape(v) : String(v).replace(/["\\]/g, '\\$&'));

/** Finds what can be shown or hidden on the screen: boxes, list-table columns and help text. */
function discover(root) {
    const boxes = [];
    const seen = new Set();
    let auto = 0;
    root.querySelectorAll('[data-view-box]').forEach((el) => {
        if (el.closest('[data-view-options]')) return;
        const id = el.getAttribute('data-view-box');
        if (!id || seen.has(id)) return;
        seen.add(id);
        const label = el.getAttribute('data-view-label') || textOf(el.querySelector('h2, h3, header')) || id;
        if (el.hasAttribute('data-view-auto')) auto++;
        boxes.push({ id, label, auto: el.hasAttribute('data-view-auto') });
    });
    // Titled cards are offered automatically only when a screen has two or more of them.
    const shownBoxes = boxes.filter((b) => !b.auto || auto >= 2);

    const columns = [];
    const colSeen = new Set();
    root.querySelectorAll('table[data-view-columns]').forEach((table, t) => {
        table.setAttribute('data-view-table', String(t));
        const ths = [...(table.tHead?.rows[0]?.cells || [])];
        let first = true;
        ths.forEach((th, i) => {
            const label = th.getAttribute('data-view-label') || textOf(th);
            if (!label || th.getAttribute('data-view-col') === 'none') return;
            if (first) { first = false; return; } // the main column always stays
            const id = th.getAttribute('data-view-col') || slug(label);
            columns.push({ id, label, table: t, index: i + 1 });
            colSeen.add(id);
        });
    });
    const uniqueColumns = [...colSeen].map((id) => columns.find((c) => c.id === id));
    const help = !!root.querySelector('.pm-help, [data-view-help]');
    return { boxes: shownBoxes, columns: uniqueColumns, allColumns: columns, help };
}

/**
 * The automatic View Options tab AdminLayout adds to every screen that doesn't draw its own.
 *   <AdminLayout viewOptions={{ screen: 'media', perPage: 40, extra: <MyOptions /> }}>
 *   <AdminLayout viewOptions={false}>   no tab
 * Extensions add panel content with the JS modifier `admin:view_options:panel` (nodes, { screen, settings, setSetting }).
 */
export function AutoViewOptions({ screen, perPage, extra, root = '#cms-main' }) {
    const page = usePage();
    const saved = page.props.viewOptions?.[screen] || {};
    const host = useContext(ViewOptionsContext);
    const [open, setOpen] = useState(false);
    const [hidden, setHidden] = useState(saved.hidden || []);
    const [found, setFound] = useState({ boxes: [], columns: [], allColumns: [], help: false });
    const [size, setSize] = useState(perPage ?? 20);
    const [saving, setSaving] = useState(false);
    const timer = useRef(null);

    useEffect(() => setHidden((page.props.viewOptions?.[screen] || {}).hidden || []), [screen]); // eslint-disable-line react-hooks/exhaustive-deps
    useEffect(() => setSize(perPage ?? 20), [perPage]);

    useEffect(() => {
        const el = document.querySelector(root);
        if (!el) return undefined;
        const scan = () => setFound((prev) => {
            const next = discover(el);
            return JSON.stringify(next) === JSON.stringify(prev) ? prev : next;
        });
        scan();
        const obs = new MutationObserver((list) => {
            if (list.every((m) => m.target.closest?.('[data-view-options]'))) return;
            clearTimeout(timer.current);
            timer.current = setTimeout(scan, 120);
        });
        obs.observe(el, { childList: true, subtree: true });
        return () => (obs.disconnect(), clearTimeout(timer.current));
    }, [root, screen]);

    const css = useMemo(() => {
        const rules = [];
        hidden.forEach((id) => {
            if (id === 'help') {
                rules.push(`${root} .pm-help, ${root} [data-view-help] { display: none !important; }`);
                return;
            }
            rules.push(`${root} [data-view-box="${esc(id)}"]:not([data-view-options] *) { display: none !important; }`);
            found.allColumns.filter((c) => c.id === id).forEach((c) => rules.push(`${root} table[data-view-table="${c.table}"] tr > :nth-child(${c.index}) { display: none !important; }`));
        });
        return rules.join('\n');
    }, [hidden, found, root]);

    const toggle = (id, shown) => {
        const next = shown ? hidden.filter((h) => h !== id) : [...new Set([...hidden, id])];
        setHidden(next);
        saveViewOptions(screen, { hidden: next }).catch(() => {});
    };
    const apply = () => {
        const n = Math.max(1, Math.min(999, parseInt(size, 10) || 20));
        setSaving(true);
        saveViewOptions(screen, { per_page: n }).then(() => router.reload({ preserveScroll: true })).finally(() => setSaving(false));
    };

    const pluginNodes = window.CMS?.Hook ? window.CMS.Hook.process('admin:view_options:panel', [], { screen, settings: host?.settings || {}, setSetting: host?.setSetting }) : [];
    const groups = [
        found.boxes.length > 0 && { title: __('Boxes'), items: found.boxes },
        found.columns.length > 0 && { title: __('Columns'), items: found.columns },
        found.help && { title: __('Help'), items: [{ id: 'help', label: __('Help text and descriptions') }] },
    ].filter(Boolean);
    const hasAnything = groups.length || perPage !== undefined || extra || pluginNodes.length;
    if (!hasAnything) return css ? <style>{css}</style> : null;

    return (
        <div className="relative -mt-2 mb-4" data-view-options={screen}>
            {css && <style>{css}</style>}
            {open && (
                <div className="mb-3 space-y-4 rounded-lg border border-slate-200 bg-white p-4 shadow-sm" role="region" aria-label={__('View Options')}>
                    {groups.map((g, gi) => (
                        <fieldset key={g.title} className={cx(gi > 0 && 'border-t border-slate-100 pt-4')}>
                            <legend className="mb-2 text-sm font-semibold text-slate-800">{g.title}</legend>
                            <div className="flex flex-wrap gap-x-5 gap-y-2">
                                {g.items.map((el) => (
                                    <label key={el.id} className="inline-flex items-center gap-2 text-sm text-slate-700">
                                        <input type="checkbox" className="rounded border-slate-300 text-brand-600" checked={!hidden.includes(el.id)} onChange={(e) => toggle(el.id, e.target.checked)} />
                                        {el.label}
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    ))}
                    {perPage !== undefined && (
                        <fieldset className={cx(groups.length > 0 && 'border-t border-slate-100 pt-4')}>
                            <legend className="mb-2 text-sm font-semibold text-slate-800">{__('Pagination')}</legend>
                            <div className="flex flex-wrap items-center gap-2 text-sm text-slate-700">
                                <label htmlFor={`${screen}-per-page`}>{__('Items shown per page:')}</label>
                                <input id={`${screen}-per-page`} type="number" min={1} max={999} value={size} onChange={(e) => setSize(e.target.value)} onKeyDown={(e) => e.key === 'Enter' && (e.preventDefault(), apply())} className="w-20 rounded-md border border-slate-300 px-2 py-1 text-sm" />
                                <Button size="sm" onClick={apply} loading={saving}>{__('Apply')}</Button>
                            </div>
                        </fieldset>
                    )}
                    {extra && <div className={cx((groups.length > 0 || perPage !== undefined) && 'border-t border-slate-100 pt-4')}>{extra}</div>}
                    {pluginNodes.map((n, i) => <div key={i} className="border-t border-slate-100 pt-4">{n}</div>)}
                    <p className="text-xs text-slate-500">{__('Your choices are saved for your account.')}</p>
                </div>
            )}
            <div className="flex justify-end">
                <button type="button" aria-expanded={open} onClick={() => setOpen((o) => !o)}
                    className={cx('inline-flex items-center gap-1 rounded-b-md border border-t-0 border-slate-200 bg-white px-3 py-1 text-xs font-medium text-slate-600 shadow-sm hover:bg-slate-50 hover:text-slate-900', open && 'text-slate-900')}>
                    {__('View Options')}
                    <ChevronDown className={cx('size-3.5 transition', open && 'rotate-180')} />
                </button>
            </div>
        </div>
    );
}

/** Used by AdminLayout: the context value (claim + per-screen settings). */
export function useViewOptionsHost(screen) {
    const page = usePage();
    const [claims, setClaims] = useState(0);
    const [settings, setSettings] = useState(() => (page.props.viewOptions?.[screen] || {}).settings || {});
    useEffect(() => setSettings((page.props.viewOptions?.[screen] || {}).settings || {}), [screen]); // eslint-disable-line react-hooks/exhaustive-deps
    const claim = useCallback(() => {
        setClaims((c) => c + 1);
        return () => setClaims((c) => c - 1);
    }, []);
    const setSetting = useCallback((key, value) => {
        setSettings((s) => ({ ...s, [key]: value }));
        saveViewOptions(screen, { settings: { [key]: value } }).catch(() => {});
    }, [screen]);
    const value = useMemo(() => ({ claim, settings, setSetting, screen }), [claim, settings, setSetting, screen]);
    return { value, claimed: claims > 0 };
}
