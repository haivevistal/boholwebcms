/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router, usePage } from '@inertiajs/react';
import { createContext, createElement, useContext, useEffect, useRef } from 'react';
import { saveViewOptions } from './ViewOptions';
import { __ } from '../../shared/i18n';

/**
 * A column of boxes people can drag into their own order (2.19.0), like the post editor's main column and sidebar.
 * Each child is one box. The order is saved per user and screen with View Options:
 * order: { normal: [ids], side: [ids] }.
 *
 *   <SortableBoxes screen="editor-page" column="normal" className="flex flex-col gap-5">
 *       <div data-sort-fixed>…always first…</div>
 *       <section data-view-box="my-box">…<h2>My box</h2>…</section>
 *   </SortableBoxes>
 *
 * Boxes are found on the page, so boxes added by extensions (hooks, HTML panels) can be moved too:
 *   id      data-sort-id, else data-view-box (on the box or inside it), else its first heading's text
 *   handle  its first h2 / h3 / header (or an element with data-sort-handle); drag it with the mouse, or focus
 *           it and press Alt+↑ / Alt+↓
 *   fixed   data-sort-fixed keeps a child where it is (it is never moved and nothing moves above it)
 * The column must lay its children out with flexbox or grid: the order is applied with CSS `order`.
 */

const BoxStateContext = createContext(null);

const slug = (t) => String(t || '').toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '').slice(0, 60);
const HANDLE = 'h2, h3, header, [data-sort-handle]';
const NO_DRAG = 'input, select, textarea, a[href], [contenteditable=""], [contenteditable="true"], [data-no-drag]';
const COLUMNS = ['normal', 'side'];

/** Gives every child box an id and a handle, and returns them in the order they are drawn. */
function scan(container) {
    const seen = new Set();
    return [...container.children].map((el, i) => {
        const fixed = el.hasAttribute('data-sort-fixed');
        let id = el.getAttribute('data-sort-id') || '';
        if (!id && !fixed) {
            const box = el.matches('[data-view-box]') ? el : el.querySelector('[data-view-box]');
            id = box?.getAttribute('data-view-box') || '';
            if (!id) {
                const heading = el.querySelector(HANDLE);
                id = heading ? `box-${slug(heading.textContent)}` : '';
            }
            if (id) {
                let unique = id;
                for (let n = 2; seen.has(unique); n++) unique = `${id}-${n}`;
                id = unique;
                el.setAttribute('data-sort-id', id);
            }
        }
        if (id) seen.add(id);
        const handle = fixed || !id ? null : el.querySelector('[data-sort-handle]') || el.querySelector(HANDLE);
        if (handle && !handle.hasAttribute('data-sort-handle')) handle.setAttribute('data-sort-handle', '');
        return { el, id: fixed ? '' : id, fixed, natural: i };
    });
}

/** The saved order merged with the boxes on the page: new boxes keep their place after the box drawn before them. */
function merge(items, saved) {
    const sortable = items.filter((it) => it.id);
    const byId = new Map(sortable.map((it) => [it.id, it]));
    const out = (saved || []).filter((id) => byId.has(id)).map((id) => byId.get(id));
    const placed = new Set(out);
    sortable.forEach((it, i) => {
        if (placed.has(it)) return;
        const before = sortable.slice(0, i).reverse().find((p) => placed.has(p));
        out.splice(before ? out.indexOf(before) + 1 : 0, 0, it);
        placed.add(it);
    });
    return out;
}

/** Writes the order to the page: fixed and unnamed children keep their place at the top. */
function apply(items, ordered) {
    let n = 0;
    items.filter((it) => !it.id).forEach((it) => (it.el.style.order = String(n++)));
    ordered.forEach((it) => (it.el.style.order = String(n++)));
}

function columnIds(screen, column, fallback) {
    const el = document.querySelector(`[data-sort-screen="${screen}"][data-sort-column="${column}"]`);
    if (!el) return fallback || [];
    return [...el.children]
        .filter((c) => c.getAttribute('data-sort-id') && !c.hasAttribute('data-sort-fixed'))
        .sort((a, b) => (Number(a.style.order) || 0) - (Number(b.style.order) || 0))
        .map((c) => c.getAttribute('data-sort-id'));
}

function saveOrder(screen, saved) {
    const order = Object.fromEntries(COLUMNS.map((c) => [c, columnIds(screen, c, saved?.[c])]));
    window.CMS?.Hook?.trigger?.('admin:boxes:ordered', { screen, order });
    return saveViewOptions(screen, { order }).catch(() => {});
}

export default function SortableBoxes({ screen, column = 'normal', as = 'div', className, children, ...rest }) {
    const ref = useRef(null);
    const page = usePage();
    const savedRef = useRef(null);
    savedRef.current = page.props.viewOptions?.[screen]?.order || null;
    const localRef = useRef(null); // the order chosen on this page, until the page is reloaded

    useEffect(() => {
        localRef.current = null;
    }, [screen]);

    // Order the boxes now and whenever boxes are added or removed.
    useEffect(() => {
        const container = ref.current;
        if (!container) return undefined;
        const layout = () => {
            const items = scan(container);
            apply(items, merge(items, localRef.current || savedRef.current?.[column]));
        };
        layout();
        const obs = new MutationObserver(layout);
        obs.observe(container, { childList: true });
        return () => obs.disconnect();
    }, [screen, column]);

    // Dragging (mouse and pen; touch keeps scrolling the page) and Alt+arrow keys.
    useEffect(() => {
        const container = ref.current;
        if (!container) return undefined;

        const boxOf = (target) => {
            let el = target;
            while (el && el.parentElement !== container) el = el.parentElement;
            return el && el.getAttribute('data-sort-id') && !el.hasAttribute('data-sort-fixed') ? el : null;
        };
        const fromHandle = (target, box) => {
            const handle = target.closest('[data-sort-handle]');
            return handle && box.contains(handle) && boxOf(handle) === box && !target.closest(NO_DRAG);
        };
        const visual = () => scan(container).filter((it) => it.id && it.el.offsetParent !== null)
            .sort((a, b) => (Number(a.el.style.order) || 0) - (Number(b.el.style.order) || 0));
        const commit = (list) => {
            const items = scan(container);
            apply(items, list);
            localRef.current = list.map((it) => it.id);
            saveOrder(screen, savedRef.current);
        };

        let drag = null;
        const onMove = (e) => {
            if (!drag) return;
            if (!drag.active) {
                if (Math.abs(e.clientY - drag.y) + Math.abs(e.clientX - drag.x) < 6) return;
                drag.active = true;
                drag.box.setAttribute('data-sort-dragging', '');
                document.body.setAttribute('data-sort-busy', '');
            }
            e.preventDefault();
            const others = visual().filter((it) => it.el !== drag.box);
            const target = others.findIndex((it) => {
                const r = it.el.getBoundingClientRect();
                return e.clientY < r.top + r.height / 2;
            });
            const me = scan(container).find((it) => it.el === drag.box);
            const list = [...others];
            list.splice(target === -1 ? list.length : target, 0, me);
            apply(scan(container), list);
            if (e.clientY < 60) window.scrollBy(0, -14);
            else if (e.clientY > window.innerHeight - 60) window.scrollBy(0, 14);
        };
        const onUp = () => {
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('pointerup', onUp);
            window.removeEventListener('pointercancel', onUp);
            if (!drag) return;
            const { active, box } = drag;
            drag = null;
            if (!active) return;
            box.removeAttribute('data-sort-dragging');
            document.body.removeAttribute('data-sort-busy');
            // The click that ends a drag must not open or close the box.
            const swallow = (ev) => (ev.stopPropagation(), ev.preventDefault());
            window.addEventListener('click', swallow, { capture: true, once: true });
            setTimeout(() => window.removeEventListener('click', swallow, { capture: true }), 60);
            commit(visual());
        };
        const onDown = (e) => {
            if (e.button !== 0 || e.pointerType === 'touch') return;
            const box = boxOf(e.target);
            if (!box || !fromHandle(e.target, box)) return;
            drag = { box, x: e.clientX, y: e.clientY, active: false };
            window.addEventListener('pointermove', onMove);
            window.addEventListener('pointerup', onUp);
            window.addEventListener('pointercancel', onUp);
        };
        const onKey = (e) => {
            if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
            const box = boxOf(e.target);
            if (!box || !e.target.closest('[data-sort-handle]')) return;
            e.preventDefault();
            const list = visual();
            const i = list.findIndex((it) => it.el === box);
            const j = e.key === 'ArrowUp' ? i - 1 : i + 1;
            if (i < 0 || j < 0 || j >= list.length) return;
            [list[i], list[j]] = [list[j], list[i]];
            commit(list);
            e.target.focus();
        };

        container.addEventListener('pointerdown', onDown);
        container.addEventListener('keydown', onKey);
        return () => {
            container.removeEventListener('pointerdown', onDown);
            container.removeEventListener('keydown', onKey);
            onUp();
        };
    }, [screen, column]);

    return createElement(as, { ref, className, 'data-sort-screen': screen, 'data-sort-column': column, ...rest }, children);
}

/* ------------------------------------------------------------------ Open / closed boxes */

const collapsedCache = {};

/** Remembers which boxes each user closed on a screen: wrap the screen in <BoxStateProvider screen="…">. */
export function BoxStateProvider({ screen, children }) {
    const page = usePage();
    if (!collapsedCache[screen]) collapsedCache[screen] = new Set(page.props.viewOptions?.[screen]?.collapsed || []);
    return createElement(BoxStateContext.Provider, { value: screen }, children);
}

/** [open, toggle] for a box: closed boxes stay closed next time. */
export function useBoxOpen(id, defaultOpen = true) {
    const screen = useContext(BoxStateContext);
    const set = screen && id ? collapsedCache[screen] : null;
    const initial = set ? (set.has(id) ? false : defaultOpen) : defaultOpen;
    return [initial, (open) => {
        if (!set) return;
        const had = set.has(id);
        if (open) set.delete(id);
        else set.add(id);
        if (had !== set.has(id)) saveViewOptions(screen, { collapsed: [...set] }).catch(() => {});
    }];
}

/** "Reset box layout" for the View Options tab. */
export function ResetBoxes({ screen }) {
    const reset = () => {
        delete collapsedCache[screen];
        saveViewOptions(screen, { order: null, collapsed: [] }).then(() => router.reload({ preserveScroll: true }));
    };
    return createElement(
        'div',
        { className: 'text-sm' },
        createElement('p', { className: 'mb-1 text-xs text-slate-500' }, __('Drag a box by its title to move it. Alt + ↑ / ↓ moves the box whose title has focus.')),
        createElement('button', { type: 'button', onClick: reset, className: 'text-brand-600 hover:underline' }, __('Reset box layout')),
    );
}
