/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import React, { useEffect, useRef } from 'react';
import morphdom from 'morphdom';
import * as S from '../store.js';
import { useStore, getState, subscribe } from '../store.js';
import { getDefs, canContain } from '../elements/index.js';
import { renderTree } from '../render.js';
import { compileCss, compileGlobals, BREAKPOINTS } from '../design.js';
import { findNode, locate, isDescendant, debounce, esc } from '../utils.js';
import { iconSvg } from '../icons.js';
import { Hook } from '../hooks.js';

/** Shared canvas handle so other parts (Add panel drag, structure) can talk to the iframe. */
export const canvas = { win: null, doc: null, root: null, iframe: null, ui: null, editing: null, scale: 1 };

const DESKTOP_MIN = 1200; // render "desktop" at least this wide (scaled down to fit) so desktop styles apply

export default function Canvas() {
  const bp = useStore((s) => s.bp);
  const iframeRef = useRef(null);
  const wrapRef = useRef(null);
  const [box, setBox] = React.useState({ w: 1200, h: 800 });
  const width = BREAKPOINTS.find((b) => b.key === bp)?.width;
  useEffect(() => {
    const ro = new ResizeObserver(([e]) => setBox({ w: e.contentRect.width, h: e.contentRect.height }));
    ro.observe(wrapRef.current);
    return () => ro.disconnect();
  }, []);
  const scale = !width && box.w < DESKTOP_MIN ? box.w / DESKTOP_MIN : 1;
  canvas.scale = scale;
  const frameStyle = width
    ? { width: width + 'px' }
    : scale < 1
    ? { width: DESKTOP_MIN + 'px', height: box.h / scale + 'px', transform: `scale(${scale})`, transformOrigin: '0 0', position: 'absolute', left: 0, top: 0, maxWidth: 'none' }
    : { width: '100%' };

  useEffect(() => {
    const iframe = iframeRef.current;
    const onLoad = () => setup(iframe);
    iframe.addEventListener('load', onLoad);
    return () => iframe.removeEventListener('load', onLoad);
  }, []);

  useEffect(() => {
    const t = setTimeout(drawOverlays, 320);
    return () => clearTimeout(t);
  }, [bp, scale]);

  return (
    <div ref={wrapRef} className="flx-canvas-wrap" onClick={(e) => e.target === e.currentTarget && S.select(null)}>
      {scale < 1 && <div className="flx-scale-note">{Math.round(scale * 100)}%</div>}
      <div className={`flx-canvas-frame flx-canvas-frame--${bp}`} style={frameStyle}>
        <iframe ref={iframeRef} title="Canvas" src={S.config().urls.canvas} className="flx-iframe" />
      </div>
      <div className="flx-drag-overlay" id="flx-drag-overlay" />
    </div>
  );
}

// ------------------------------------------------------------------ setup & rendering

function setup(iframe) {
  const win = iframe.contentWindow;
  const doc = iframe.contentDocument;
  const root = doc.getElementById('flx-canvas-root');
  if (!root) {
    S.toast('The canvas could not load. Check that the FlexiBuild routes are reachable.', 'error', 8000);
    return;
  }
  Object.assign(canvas, { win, doc, root, iframe });
  const ui = doc.createElement('div');
  ui.id = 'flx-ui';
  ui.innerHTML = '<div class="flxui-hover"><span class="flxui-label"></span></div><div class="flxui-sel"><div class="flxui-bar"></div></div><div class="flxui-drop"></div><div class="flxui-inline-bar"></div>';
  doc.body.appendChild(ui);
  canvas.ui = ui;
  bindEvents(doc, win);
  render(true);
  let last = {};
  subscribe((s) => {
    const changed = s.tree !== last.tree || s.serverVersion !== last.serverVersion || s.previewValues !== last.previewValues || s.globals !== last.globals;
    const selChanged = s.selected !== last.selected || s.hovered !== last.hovered || s.bp !== last.bp;
    last = s;
    if (changed) render();
    else if (selChanged) drawOverlays();
  });
  win.addEventListener('scroll', drawOverlays, { passive: true });
  win.addEventListener('resize', debounce(drawOverlays, 50));
  new win.ResizeObserver(debounce(drawOverlays, 30)).observe(doc.body);
  Hook.trigger('canvas:ready', canvas);
}

let fontLinks = new Set();

export function render(first) {
  const { doc, root, win } = canvas;
  if (!root) return;
  const s = getState();
  const defs = getDefs();
  const c = S.config();
  const html = renderTree(s.tree, {
    mode: 'editor',
    defs,
    doc: { kind: c.doc.kind, id: c.doc.id },
    values: s.previewValues,
    server: S.serverRenderer,
    previewEntry: s.previewEntry?.id || 0,
    formAction: c.urls.api.replace(/\/api$/, '/form'),
  });
  const empty = !s.tree.length ? `<div class="flx-canvas-empty" data-flx-empty><div>${iconSvg('mouse-pointer-2')}<h2>Start building</h2><p>Drag an element from the left panel, or pick a ready-made section from the Library.</p></div></div>` : '';
  morphdom(root, `<div id="flx-canvas-root">${html}${empty}</div>`, {
    onBeforeElUpdated(from, to) {
      if (canvas.editing && from === canvas.editing.el) return false;
      if (from.isEqualNode(to)) return false;
      // keep iframes (videos, maps) when their src didn't change
      if (from.tagName === 'IFRAME' && from.getAttribute('src') === to.getAttribute('src')) return false;
      return true;
    },
  });
  const { css, fonts } = compileCss(s.tree, defs);
  const g = compileGlobals(s.globals);
  doc.getElementById('flx-page-css').textContent = css;
  doc.getElementById('flx-global-css').textContent = g.css;
  if (c.settings?.googleFonts !== false) {
    for (const f of [...fonts, ...g.fonts]) {
      if (fontLinks.has(f)) continue;
      fontLinks.add(f);
      const l = doc.createElement('link');
      l.rel = 'stylesheet';
      l.href = `https://fonts.googleapis.com/css2?family=${encodeURIComponent(f).replace(/%20/g, '+')}:ital,wght@0,300;0,400;0,500;0,600;0,700;0,800;1,400&display=swap`;
      doc.head.appendChild(l);
    }
  }
  try {
    win.FlexiBuildRuntime?.init(root);
  } catch (e) {
    console.warn(e);
  }
  drawOverlays();
  if (first) Hook.trigger('canvas:rendered', canvas);
}

// ------------------------------------------------------------------ overlays

const elOf = (id) => canvas.doc?.querySelector(`[data-flx-id="${id}"]`);

export function drawOverlays() {
  const { doc, ui, win } = canvas;
  if (!ui) return;
  const s = getState();
  const defs = getDefs();
  const hov = ui.querySelector('.flxui-hover');
  const sel = ui.querySelector('.flxui-sel');
  const place = (box, el) => {
    if (!el) return (box.style.display = 'none');
    const r = el.getBoundingClientRect();
    if (!r.width && !r.height) return (box.style.display = 'none');
    box.style.display = 'block';
    box.style.transform = `translate(${r.left + win.scrollX}px,${r.top + win.scrollY}px)`;
    box.style.width = r.width + 'px';
    box.style.height = r.height + 'px';
    box.classList.toggle('is-top', r.top < 30);
  };
  const hovEl = s.hovered && s.hovered !== s.selected ? elOf(s.hovered) : null;
  place(hov, hovEl);
  if (hovEl) {
    const n = findNode(s.tree, s.hovered);
    hov.querySelector('.flxui-label').textContent = n ? n.label || defs[n.type]?.name || n.type : '';
  }
  const selEl = s.selected ? elOf(s.selected) : null;
  place(sel, selEl);
  if (selEl) {
    const n = findNode(s.tree, s.selected);
    const bar = sel.querySelector('.flxui-bar');
    const key = s.selected + ':' + (n?.label || '') + (canvas.editing ? 'e' : '');
    if (bar.dataset.key !== key) {
      bar.dataset.key = key;
      const name = n ? n.label || defs[n.type]?.name || n.type : '';
      bar.innerHTML =
        `<span class="flxui-drag" data-act="drag" title="Drag to move">${iconSvg('grip-vertical')}<b>${esc(name)}</b></span>` +
        `<button data-act="parent" title="Select parent">${iconSvg('corner-left-up')}</button>` +
        `<button data-act="up" title="Move up">${iconSvg('arrow-up')}</button>` +
        `<button data-act="down" title="Move down">${iconSvg('arrow-down')}</button>` +
        `<button data-act="duplicate" title="Duplicate (Ctrl+D)">${iconSvg('copy')}</button>` +
        `<button data-act="save" title="Save as section / global block">${iconSvg('save')}</button>` +
        `<button data-act="delete" title="Delete (Del)">${iconSvg('trash-2')}</button>`;
    }
  }
  if (canvas.editing) positionInlineBar();
}

// ------------------------------------------------------------------ events

function idFromEvent(e) {
  const el = e.target.closest?.('[data-flx-id]');
  return el ? el.getAttribute('data-flx-id') : null;
}

function bindEvents(doc, win) {
  doc.addEventListener('mouseover', (e) => {
    if (dragging) return;
    S.hover(idFromEvent(e));
  });
  doc.addEventListener('mouseleave', () => S.hover(null));
  doc.addEventListener(
    'click',
    (e) => {
      const bar = e.target.closest('.flxui-bar button, .flxui-inline-bar button');
      if (bar) {
        e.preventDefault();
        return toolbarAction(bar.dataset.act, bar);
      }
      if (canvas.editing && canvas.editing.el.contains(e.target)) return;
      const a = e.target.closest('a, button, input[type=submit], summary, label');
      if (a) e.preventDefault();
      // let the runtime handle tabs/accordion/slider clicks too
      const id = idFromEvent(e);
      if (canvas.editing) stopInline();
      S.select(id);
    },
    true
  );
  doc.addEventListener('submit', (e) => e.preventDefault(), true);
  doc.addEventListener('dblclick', (e) => {
    const t = e.target.closest('[data-flx-inline]');
    if (t) startInline(t);
  });
  doc.addEventListener('contextmenu', (e) => {
    const id = idFromEvent(e);
    if (!id) return;
    e.preventDefault();
    S.select(id);
    const r = canvas.iframe.getBoundingClientRect();
    S.setState({ contextMenu: { x: r.left + e.clientX * canvas.scale, y: r.top + e.clientY * canvas.scale, id } });
  });
  doc.addEventListener('keydown', (e) => {
    if (canvas.editing) {
      if (e.key === 'Escape') {
        e.preventDefault();
        stopInline();
      }
      return;
    }
    window.__flxKeydown?.(e);
  });
  doc.addEventListener('pointerdown', (e) => {
    const h = e.target.closest('[data-act="drag"]');
    if (h) {
      e.preventDefault();
      startDrag({ kind: 'move', id: getState().selected }, e, 'iframe');
      return;
    }
    // Press and drag any element on the page to move it (the drag starts after a few pixels, so a click still selects).
    if (e.button !== 0 || canvas.editing || e.shiftKey || e.altKey || e.ctrlKey || e.metaKey) return;
    if (e.target.closest('.flxui-bar, .flxui-inline-bar, [contenteditable="true"], input, textarea, select')) return;
    const el = e.target.closest('[data-flx-id]');
    if (!el) return;
    const id = el.getAttribute('data-flx-id');
    if (findNode(getState().tree, id)) startDrag({ kind: 'move', id }, e, 'iframe');
  });
  // No native browser dragging of images and links in the canvas: it hides FlexiBuild's drop targets.
  doc.addEventListener('dragstart', (e) => e.preventDefault());
  doc.addEventListener('pointerdown', () => S.setState({ contextMenu: null }));
}

function toolbarAction(act) {
  const id = getState().selected;
  if (!id) return;
  switch (act) {
    case 'parent': {
      const loc = locate(getState().tree, id);
      if (loc?.parent) S.select(loc.parent.id);
      break;
    }
    case 'up':
      S.moveBy(id, -1);
      break;
    case 'down':
      S.moveBy(id, 1);
      break;
    case 'duplicate':
      S.duplicate(id);
      break;
    case 'delete':
      S.remove(id);
      break;
    case 'save':
      S.openModal({ type: 'saveAs', id });
      break;
    case 'bold':
    case 'italic':
    case 'underline':
      canvas.doc.execCommand(act);
      break;
    case 'link': {
      const sel = canvas.win.getSelection();
      const n = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : null;
      const a = n && n.closest ? n.closest('a') : null;
      const url = prompt(a ? 'Link address (leave empty to remove the link)' : 'Link address', a ? a.getAttribute('href') || '' : 'https://');
      if (url === null) break;
      if (a) {
        if (url.trim() === '') a.replaceWith(...a.childNodes);
        else a.setAttribute('href', url.trim());
      } else if (url.trim()) canvas.doc.execCommand('createLink', false, url.trim());
      break;
    }
    case 'unlink': {
      const sel = canvas.win.getSelection();
      const n = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : null;
      const a = n && n.closest ? n.closest('a') : null;
      if (sel && sel.isCollapsed && a) a.replaceWith(...a.childNodes);
      else canvas.doc.execCommand('unlink');
      break;
    }
    case 'done':
      stopInline();
      break;
  }
}

// ------------------------------------------------------------------ inline editing

function startInline(el) {
  if (canvas.editing) stopInline();
  const id = el.getAttribute('data-flx-node');
  const field = el.getAttribute('data-flx-inline');
  S.select(id);
  el.contentEditable = 'true';
  el.classList.add('flxui-editing');
  el.focus();
  const range = canvas.doc.createRange();
  range.selectNodeContents(el);
  range.collapse(false);
  const sel = canvas.win.getSelection();
  sel.removeAllRanges();
  sel.addRange(range);
  const onInput = debounce(() => S.setContent(id, field, clean(el.innerHTML), `inline:${id}:${field}`), 250);
  el.addEventListener('input', onInput);
  el.addEventListener('blur', onBlur);
  canvas.editing = { el, id, field, onInput };
  const bar = canvas.ui.querySelector('.flxui-inline-bar');
  bar.innerHTML = ['bold', 'italic', 'underline', 'link', 'unlink'].map((a) => `<button data-act="${a}" title="${a}">${iconSvg(a)}</button>`).join('') + `<button data-act="done" class="flxui-done">Done</button>`;
  bar.style.display = 'flex';
  bar.addEventListener('mousedown', (e) => e.preventDefault());
  positionInlineBar();
}

function onBlur() {
  setTimeout(() => {
    if (canvas.editing && canvas.doc.activeElement !== canvas.editing.el) stopInline();
  }, 120);
}

function clean(html) {
  return html.replace(/<br>$/, '').replace(/&nbsp;/g, ' ');
}

export function stopInline() {
  const e = canvas.editing;
  if (!e) return;
  e.onInput.cancel?.();
  e.el.removeEventListener('blur', onBlur);
  e.el.contentEditable = 'false';
  e.el.removeAttribute('contenteditable');
  e.el.classList.remove('flxui-editing');
  const html = clean(e.el.innerHTML);
  canvas.editing = null;
  canvas.ui.querySelector('.flxui-inline-bar').style.display = 'none';
  const n = findNode(getState().tree, e.id);
  if (n && n.content?.[e.field] !== html) S.setContent(e.id, e.field, html, `inline:${e.id}:${e.field}`);
  else render();
}

function positionInlineBar() {
  const e = canvas.editing;
  if (!e) return;
  const r = e.el.getBoundingClientRect();
  const bar = canvas.ui.querySelector('.flxui-inline-bar');
  bar.style.transform = `translate(${r.left + canvas.win.scrollX}px,${Math.max(0, r.top + canvas.win.scrollY - 40)}px)`;
}

// ------------------------------------------------------------------ drag & drop

let dragging = null;

/**
 * @param {{kind:'new', type:string} | {kind:'move', id:string}} what
 * @param {PointerEvent} e
 * @param {'parent'|'iframe'} space where the pointer event came from
 */
export function startDrag(what, e, space = 'parent') {
  if (!canvas.doc) return;
  const defs = getDefs();
  const type = what.kind === 'new' ? what.type : findNode(getState().tree, what.id)?.type;
  if (!type) return;
  const startX = e.clientX;
  const startY = e.clientY;
  let started = false;
  let drop = null;
  const ghost = document.createElement('div');
  ghost.className = 'flx-ghost';
  ghost.innerHTML = `${iconSvg(defs[type]?.icon || 'square')}<span>${esc(defs[type]?.name || type)}</span>`;
  const overlay = document.getElementById('flx-drag-overlay');

  const toIframe = (x, y, sp) => {
    if (sp === 'iframe') return { x, y };
    const r = canvas.iframe.getBoundingClientRect();
    const k = canvas.scale || 1;
    return { x: (x - r.left) / k, y: (y - r.top) / k, outside: x < r.left || x > r.right || y < r.top || y > r.bottom };
  };
  const toParent = (x, y, sp) => {
    if (sp === 'parent') return { x, y };
    const r = canvas.iframe.getBoundingClientRect();
    const k = canvas.scale || 1;
    return { x: x * k + r.left, y: y * k + r.top };
  };

  const move = (ev, sp) => {
    if (!started) {
      if (Math.abs(ev.clientX - startX) + Math.abs(ev.clientY - startY) < 5) return;
      started = true;
      dragging = what;
      document.body.appendChild(ghost);
      document.body.classList.add('flx-is-dragging');
      canvas.ui.classList.add('is-dragging');
      canvas.doc.body.classList.add('is-moving');
      canvas.win.getSelection()?.removeAllRanges();
      overlay.style.display = 'block';
      S.hover(null);
    }
    const p = toParent(ev.clientX, ev.clientY, sp);
    ghost.style.transform = `translate(${p.x + 12}px,${p.y + 12}px)`;
    const ip = toIframe(ev.clientX, ev.clientY, sp);
    // auto-scroll the canvas near its edges
    const h = canvas.win.innerHeight;
    if (ip.y < 40) canvas.win.scrollBy(0, -14);
    else if (ip.y > h - 40) canvas.win.scrollBy(0, 14);
    drop = ip.outside ? null : computeDrop(ip.x, ip.y, type, what.kind === 'move' ? what.id : null, defs);
    showDrop(drop);
  };
  const up = () => {
    cleanup();
    if (!started) return;
    if (drop) {
      if (what.kind === 'new') S.addElement(type, drop.parentId, drop.index);
      else S.move(what.id, drop.parentId, drop.index);
    }
  };
  const pm = (ev) => move(ev, 'parent');
  const im = (ev) => move(ev, 'iframe');
  const cleanup = () => {
    dragging = null;
    ghost.remove();
    document.body.classList.remove('flx-is-dragging');
    canvas.ui.classList.remove('is-dragging');
    canvas.doc.body.classList.remove('is-moving');
    overlay.style.display = 'none';
    showDrop(null);
    window.removeEventListener('pointermove', pm);
    window.removeEventListener('pointerup', up);
    canvas.doc.removeEventListener('pointermove', im);
    canvas.doc.removeEventListener('pointerup', up);
  };
  window.addEventListener('pointermove', pm);
  window.addEventListener('pointerup', up);
  canvas.doc.addEventListener('pointermove', im);
  canvas.doc.addEventListener('pointerup', up);
}

function axisOf(el) {
  if (!el) return 'y';
  const cs = canvas.win.getComputedStyle(el);
  if ((cs.display.includes('flex') && cs.flexDirection.startsWith('row')) || (cs.display.includes('grid') && cs.gridTemplateColumns.split(' ').length > 1)) return 'x';
  return 'y';
}

export function computeDrop(x, y, type, dragId, defs = getDefs()) {
  const { doc } = canvas;
  const tree = getState().tree;
  const skip = (id) => dragId && (id === dragId || isDescendant(tree, dragId, id));
  let el = doc.elementFromPoint(x, y);
  let target = el?.closest?.('[data-flx-id]');
  while (target && skip(target.getAttribute('data-flx-id'))) target = target.parentElement?.closest('[data-flx-id]');

  // Climb until we find a valid spot.
  let guard = 0;
  while (target && guard++ < 40) {
    const id = target.getAttribute('data-flx-id');
    const node = findNode(tree, id);
    const def = node && defs[node.type];
    if (!node) break;
    const r = target.getBoundingClientRect();
    const loc = locate(tree, id);
    const parentDef = loc.parent ? defs[loc.parent.type] : null;
    const parentOk = loc.parent ? canContain(parentDef, type, defs) : rootAccepts(type, defs);
    const insideOk = def.container && canContain(def, type, defs);
    const edge = Math.min(12, r.height / 4);
    const nearEdge = y < r.top + edge || y > r.bottom - edge;

    if (insideOk && (!nearEdge || !parentOk)) {
      const kids = (node.children || []).filter((k) => !skip(k.id));
      if (!kids.length) return { parentId: id, index: 0, box: rectOf(target.querySelector('.flx-drop-hint') || target), mode: 'inside' };
      const firstEl = elOf(kids[0].id);
      const axis = axisOf(firstEl?.parentElement);
      let index = (node.children || []).length;
      let line = null;
      for (let i = 0; i < node.children.length; i++) {
        const k = node.children[i];
        if (skip(k.id)) continue;
        const kr = elOf(k.id)?.getBoundingClientRect();
        if (!kr) continue;
        const mid = axis === 'x' ? kr.left + kr.width / 2 : kr.top + kr.height / 2;
        const p = axis === 'x' ? x : y;
        // for wrapped rows only compare items on the same line
        if (axis === 'x' && (y < kr.top || y > kr.bottom)) {
          if (y < kr.top) {
            index = i;
            line = lineFor(kr, 'x', 'before');
            break;
          }
          continue;
        }
        if (p < mid) {
          index = i;
          line = lineFor(kr, axis, 'before');
          break;
        }
        line = lineFor(kr, axis, 'after');
      }
      return { parentId: id, index, line, box: rectOf(target), mode: 'inside' };
    }
    if (parentOk) {
      const axis = axisOf(target.parentElement);
      const before = axis === 'x' ? x < r.left + r.width / 2 : y < r.top + r.height / 2;
      return { parentId: loc.parent?.id || null, index: before ? loc.index : loc.index + 1, line: lineFor(r, axis, before ? 'before' : 'after'), mode: 'sibling' };
    }
    target = target.parentElement?.closest('[data-flx-id]');
    while (target && skip(target.getAttribute('data-flx-id'))) target = target.parentElement?.closest('[data-flx-id]');
  }
  // Root level.
  if (!rootAccepts(type, defs) && !['section'].includes(type) && defs[type]?.parents?.length) return null;
  const tops = tree.filter((n) => !skip(n.id));
  let index = tree.length;
  let line = null;
  for (let i = 0; i < tree.length; i++) {
    if (skip(tree[i].id)) continue;
    const r = elOf(tree[i].id)?.getBoundingClientRect();
    if (!r) continue;
    if (y < r.top + r.height / 2) {
      index = i;
      line = lineFor(r, 'y', 'before');
      break;
    }
    line = lineFor(r, 'y', 'after');
  }
  if (!tops.length) {
    const emptyEl = doc.querySelector('[data-flx-empty]');
    return { parentId: null, index: 0, box: emptyEl ? rectOf(emptyEl) : null, mode: 'inside' };
  }
  return { parentId: null, index, line, mode: 'root' };
}

function rootAccepts(type, defs) {
  return !(defs[type]?.parents || []).length;
}

const rectOf = (el) => {
  const r = el.getBoundingClientRect();
  return { left: r.left, top: r.top, width: r.width, height: r.height };
};

function lineFor(r, axis, where) {
  if (axis === 'x') return { left: where === 'before' ? r.left - 2 : r.right - 2, top: r.top, width: 4, height: r.height };
  return { left: r.left, top: where === 'before' ? r.top - 2 : r.bottom - 2, width: r.width, height: 4 };
}

function showDrop(drop) {
  const box = canvas.ui?.querySelector('.flxui-drop');
  if (!box) return;
  if (!drop) {
    box.style.display = 'none';
    return;
  }
  const r = drop.line || drop.box;
  if (!r) {
    box.style.display = 'none';
    return;
  }
  const { win } = canvas;
  box.style.display = 'block';
  box.className = 'flxui-drop ' + (drop.line ? 'is-line' : 'is-box');
  box.style.transform = `translate(${r.left + win.scrollX}px,${r.top + win.scrollY}px)`;
  box.style.width = r.width + 'px';
  box.style.height = r.height + 'px';
}

export function scrollToNode(id) {
  const el = elOf(id);
  if (!el) return;
  const r = el.getBoundingClientRect();
  const h = canvas.win.innerHeight;
  if (r.top < 0 || r.bottom > h) el.scrollIntoView({ behavior: 'smooth', block: r.height > h ? 'start' : 'center' });
}
