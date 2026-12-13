/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { useSyncExternalStore, useRef, useCallback } from 'react';
import * as T from './utils.js';
import { getDefs, makeNode, canContain } from './elements/index.js';
import { Hook } from './hooks.js';
import { api } from './api.js';
import { setCustomFonts } from './design.js';
import { lockedIn } from './pro.js';

const cfg = () => window.FLX_CONFIG || {};

let state = null;
const listeners = new Set();

export function initStore(config) {
  const doc = config.doc || {};
  setCustomFonts(config.globals?.customFonts);
  state = {
    tree: Array.isArray(doc.data) ? T.normalizeTree(doc.data) : [],
    doc: {
      title: doc.title || '',
      status: doc.status || 'publish',
      settings: doc.settings && !Array.isArray(doc.settings) ? doc.settings : {},
      conditions: doc.conditions && !Array.isArray(doc.conditions) ? doc.conditions : { include: [], exclude: [] },
      priority: doc.priority ?? 10,
    },
    globals: config.globals,
    selected: null,
    hovered: null,
    bp: 'desktop',
    panel: doc.kind === 'global' ? 'globals' : (doc.data || []).length ? 'structure' : 'add',
    inspectorTab: 'content',
    designTarget: 'root',
    designState: 'normal',
    dirty: false,
    globalsDirty: false,
    saving: false,
    lastSaved: null,
    past: [],
    future: [],
    serverVersion: 0,
    previewEntry: config.previewEntry,
    previewValues: config.previewValues || {},
    toasts: [],
    modal: null,
    contextMenu: null,
    zoom: 1,
  };
}

export const getState = () => state;

export function setState(patch) {
  state = { ...state, ...(typeof patch === 'function' ? patch(state) : patch) };
  listeners.forEach((l) => l(state));
}

export function subscribe(fn) {
  listeners.add(fn);
  return () => listeners.delete(fn);
}

export function useStore(selector = (s) => s) {
  const sel = useRef(selector);
  sel.current = selector;
  return useSyncExternalStore(subscribe, () => sel.current(state));
}

// ------------------------------------------------------------------ history

let lastMerge = { key: null, at: 0 };

function commit(next, { mergeKey } = {}) {
  const now = Date.now();
  const merge = mergeKey && lastMerge.key === mergeKey && now - lastMerge.at < 1200;
  lastMerge = { key: mergeKey || null, at: now };
  const snapshot = { tree: state.tree, doc: state.doc };
  const past = merge ? state.past : [...state.past, snapshot].slice(-150);
  setState({ ...next, past, future: [], dirty: true });
  Hook.trigger('tree:changed', state.tree);
}

export function undo() {
  if (!state.past.length) return;
  const prev = state.past[state.past.length - 1];
  lastMerge = { key: null, at: 0 };
  setState({ tree: prev.tree, doc: prev.doc, past: state.past.slice(0, -1), future: [{ tree: state.tree, doc: state.doc }, ...state.future], dirty: true });
  if (state.selected && !T.findNode(state.tree, state.selected)) setState({ selected: null });
}

export function redo() {
  if (!state.future.length) return;
  const next = state.future[0];
  lastMerge = { key: null, at: 0 };
  setState({ tree: next.tree, doc: next.doc, future: state.future.slice(1), past: [...state.past, { tree: state.tree, doc: state.doc }], dirty: true });
}

// ------------------------------------------------------------------ tree actions

export const select = (id) => {
  if (state.selected === id) return;
  const n = id && T.findNode(state.tree, id);
  setState({ selected: id || null, designTarget: 'root', designState: 'normal', inspectorTab: n && state.selected && T.findNode(state.tree, state.selected)?.type === n.type ? state.inspectorTab : 'content' });
  Hook.trigger('node:selected', id);
};
export const hover = (id) => state.hovered !== id && setState({ hovered: id || null });

export function updateNode(id, fn, mergeKey) {
  commit({ tree: T.updateNode(state.tree, id, fn) }, { mergeKey });
}

export function setContent(id, key, value, mergeKey) {
  const defs = getDefs();
  commit(
    {
      tree: T.updateNode(state.tree, id, (n) => {
        n.content = { ...(n.content || {}), [key]: value };
        const def = defs[n.type];
        if (def?.onContentChange) def.onContentChange(n, key, value, (t) => makeNode(t, defs));
      }),
    },
    { mergeKey: mergeKey ?? `c:${id}:${key}` }
  );
}

export function setStyle(id, target, bp, prop, value) {
  commit(
    {
      tree: T.updateNode(state.tree, id, (n) => {
        n.style = T.obj(n.style);
        const t = (n.style[target] = T.obj(n.style[target]));
        const b = (t[bp] = { ...T.obj(t[bp]) });
        if (value === '' || value === undefined || value === null || (typeof value === 'object' && !Object.values(value).some((v) => v !== '' && v !== undefined))) delete b[prop];
        else b[prop] = value;
        if (!Object.keys(b).length) delete t[bp];
        if (!Object.keys(t).length) delete n.style[target];
      }),
    },
    { mergeKey: `s:${id}:${target}:${bp}:${prop}` }
  );
}

export function setAdvanced(id, key, value) {
  commit({ tree: T.updateNode(state.tree, id, (n) => (n.advanced = { ...(n.advanced || {}), [key]: value })) }, { mergeKey: `a:${id}:${key}` });
}

export function setLabel(id, label) {
  commit({ tree: T.updateNode(state.tree, id, (n) => (n.label = label || undefined)) }, { mergeKey: `l:${id}` });
}

/** Where to put a new element when it is clicked (not dragged) in the Add panel. */
export function defaultInsertPoint(type) {
  const defs = getDefs();
  const sel = state.selected && T.findNode(state.tree, state.selected);
  if (sel) {
    const sdef = defs[sel.type];
    if (sdef?.container && canContain(sdef, type, defs)) return { parentId: sel.id, index: (sel.children || []).length };
    const loc = T.locate(state.tree, sel.id);
    const pdef = loc.parent ? defs[loc.parent.type] : null;
    if (canContain(pdef, type, defs) || (!loc.parent && type === 'section')) return { parentId: loc.parent?.id || null, index: loc.index + 1 };
    // climb
    const path = T.pathTo(state.tree, sel.id);
    for (let i = path.length - 2; i >= 0; i--) {
      if (canContain(defs[path[i].type], type, defs)) return { parentId: path[i].id, index: (path[i].children || []).length };
    }
  }
  return { parentId: null, index: state.tree.length };
}

export function addElement(type, parentId, index) {
  const defs = getDefs();
  let node = makeNode(type, defs);
  return insert(node, parentId, index);
}

/** Insert a node; wraps non-sections in a section at root level. */
export function insert(node, parentId, index) {
  const defs = getDefs();
  const locked = lockedIn(node);
  if (locked) {
    openModal({ type: 'pro', feature: (defs[locked]?.name || locked) + ' element' });
    return null;
  }
  T.normalizeTree([node]);
  let toInsert = node;
  const wrapTypes = Hook.process('root:allowed', ['section', 'global-block', 'code', 'shortcode', 'div']);
  if (!parentId && !wrapTypes.includes(node.type)) {
    const section = makeNode('section', defs);
    section.children = [node];
    toInsert = section;
  }
  if (parentId) {
    const p = T.findNode(state.tree, parentId);
    if (!p || !canContain(defs[p.type], node.type, defs)) return null;
  }
  commit({ tree: T.insertNode(state.tree, toInsert, parentId, index) });
  select(node.id);
  return node.id;
}

export function move(id, parentId, index) {
  const defs = getDefs();
  const n = T.findNode(state.tree, id);
  if (!n) return;
  if (parentId) {
    const p = T.findNode(state.tree, parentId);
    if (!p || !canContain(defs[p.type], n.type, defs)) return;
  } else if (defs[n.type]?.parents?.length) return;
  commit({ tree: T.moveNode(state.tree, id, parentId, index) });
}

export function remove(id) {
  const loc = T.locate(state.tree, id);
  if (!loc) return;
  commit({ tree: T.removeNode(state.tree, id) });
  const next = loc.list[loc.index + 1] || loc.list[loc.index - 1] || loc.parent;
  setState({ selected: next ? next.id : null });
}

export function duplicate(id) {
  const loc = T.locate(state.tree, id);
  if (!loc) return;
  const copy = T.reId(loc.list[loc.index]);
  commit({ tree: T.insertNode(state.tree, copy, loc.parent?.id || null, loc.index + 1) });
  select(copy.id);
}

export function moveBy(id, delta) {
  const loc = T.locate(state.tree, id);
  if (!loc) return;
  const to = loc.index + delta;
  if (to < 0 || to >= loc.list.length) return;
  move(id, loc.parent?.id || null, delta > 0 ? to + 1 : to);
}

export function wrap(id, type = 'div') {
  const loc = T.locate(state.tree, id);
  if (!loc) return;
  const w = makeNode(type);
  w.children = [T.clone(loc.list[loc.index])];
  let tree = T.removeNode(state.tree, id);
  tree = T.insertNode(tree, w, loc.parent?.id || null, loc.index);
  commit({ tree });
  select(w.id);
}

// clipboard (shared between tabs/pages through localStorage)
const CLIP = 'flexibuild-clipboard';
export function copy(id) {
  const n = T.findNode(state.tree, id);
  if (!n) return;
  try {
    localStorage.setItem(CLIP, JSON.stringify({ kind: 'node', node: n }));
  } catch {}
  toast('Copied');
}
export function copyStyle(id) {
  const n = T.findNode(state.tree, id);
  if (!n) return;
  try {
    localStorage.setItem(CLIP + '-style', JSON.stringify({ type: n.type, style: n.style || {} }));
  } catch {}
  toast('Style copied');
}
export function pasteStyle(id) {
  let s;
  try {
    s = JSON.parse(localStorage.getItem(CLIP + '-style') || 'null');
  } catch {}
  if (!s) return toast('Nothing to paste', 'warn');
  updateNode(id, (n) => (n.style = n.type === s.type ? T.obj(T.clone(s.style)) : { root: T.obj(T.clone(s.style.root)) }));
}
export function clipboard() {
  try {
    return JSON.parse(localStorage.getItem(CLIP) || 'null');
  } catch {
    return null;
  }
}
export function paste(targetId, inside = false) {
  const c = clipboard();
  if (!c?.node) return toast('Nothing to paste', 'warn');
  const node = T.reId(c.node);
  if (!targetId) return insert(node, null, state.tree.length);
  const defs = getDefs();
  const t = T.findNode(state.tree, targetId);
  if (inside && t && canContain(defs[t.type], node.type, defs)) return insert(node, t.id, (t.children || []).length);
  const loc = T.locate(state.tree, targetId);
  if (!insert(node, loc.parent?.id || null, loc.index + 1)) toast('Can’t paste that here', 'warn');
}

export function replaceTree(tree, label = 'Restored') {
  commit({ tree: T.normalizeTree(T.clone(tree)) });
  setState({ selected: null });
  toast(label);
}

export function setDoc(patch, mergeKey) {
  commit({ doc: { ...state.doc, ...patch } }, { mergeKey });
}
export function setDocSetting(key, value) {
  commit({ doc: { ...state.doc, settings: { ...state.doc.settings, [key]: value } } }, { mergeKey: 'doc:' + key });
}

export function setGlobals(next) {
  setCustomFonts(next?.customFonts);
  setState({ globals: next, globalsDirty: true, dirty: true });
}

// ------------------------------------------------------------------ ui helpers

let toastId = 0;
export function toast(text, type = 'ok', ms = 2600) {
  const id = ++toastId;
  setState({ toasts: [...state.toasts, { id, text, type }] });
  setTimeout(() => setState({ toasts: state.toasts.filter((t) => t.id !== id) }), ms);
}

export const openModal = (modal) => setState({ modal });
export const closeModal = () => setState({ modal: null });

// ------------------------------------------------------------------ server-rendered previews

const serverCache = new Map();
let queue = {};
let timer = null;

export const serverRenderer = {
  get(key, html) {
    if (serverCache.has(key)) return serverCache.get(key);
    if (!(key in queue)) {
      queue[key] = html;
      clearTimeout(timer);
      timer = setTimeout(flushServer, 220);
    }
    return undefined;
  },
  clear() {
    serverCache.clear();
    setState({ serverVersion: state.serverVersion + 1 });
  },
};

async function flushServer() {
  const items = queue;
  queue = {};
  if (!Object.keys(items).length) return;
  try {
    const res = await api('render', { items, preview_entry: state.previewEntry?.id || 0 });
    for (const k of Object.keys(items)) serverCache.set(k, res.items?.[k] ?? '');
  } catch (e) {
    for (const k of Object.keys(items)) serverCache.set(k, `<div class="flx-empty-ph">Preview unavailable: ${T.esc(e.message)}</div>`);
  }
  setState({ serverVersion: state.serverVersion + 1 });
}

export const config = cfg;
