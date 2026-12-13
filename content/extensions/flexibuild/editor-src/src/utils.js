/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */

export const uid = () => {
  const a = 'abcdefghijklmnopqrstuvwxyz';
  let s = a[Math.floor(Math.random() * 26)];
  for (let i = 0; i < 6; i++) s += (a + '0123456789')[Math.floor(Math.random() * 36)];
  return s;
};

/** A plain object, or {} — PHP sends empty objects back as [] and properties set on an array are lost in JSON. */
export const obj = (v) => (v && typeof v === 'object' && !Array.isArray(v) ? v : {});

/** Turn PHP's empty-object [] back into {} for content / style / advanced (and style targets / breakpoints), in place. */
export function normalizeTree(nodes) {
  if (!Array.isArray(nodes)) return [];
  const fix = (n) => {
    if (!n || typeof n !== 'object') return;
    n.content = obj(n.content);
    n.advanced = obj(n.advanced);
    const st = obj(n.style);
    for (const t of Object.keys(st)) {
      st[t] = obj(st[t]);
      for (const bp of Object.keys(st[t])) st[t][bp] = obj(st[t][bp]);
    }
    n.style = st;
    if (n.children !== undefined) {
      if (!Array.isArray(n.children)) n.children = [];
      n.children.forEach(fix);
    }
  };
  nodes.forEach(fix);
  return nodes;
}

export const clone = (v) => (v === undefined ? v : JSON.parse(JSON.stringify(v)));

export const esc = (s) =>
  String(s ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

/** Escape for attributes but keep {{ tokens }} intact (they contain no special chars). */
export const attr = esc;

export const safeUrl = (u) => {
  const s = String(u ?? '').trim();
  if (!s) return '';
  if (/^\s*(javascript|vbscript|data):/i.test(s) && !/^data:image\//i.test(s)) return '#';
  return esc(s);
};

export const cls = (...parts) => parts.flat().filter(Boolean).join(' ');

export const isEmpty = (v) => v === undefined || v === null || v === '' || (typeof v === 'object' && !Array.isArray(v) && Object.keys(v).length === 0);

export const debounce = (fn, ms) => {
  let t;
  const d = (...a) => {
    clearTimeout(t);
    t = setTimeout(() => fn(...a), ms);
  };
  d.cancel = () => clearTimeout(t);
  return d;
};

export const hash = (str) => {
  let h = 5381;
  for (let i = 0; i < str.length; i++) h = ((h << 5) + h + str.charCodeAt(i)) | 0;
  return (h >>> 0).toString(36);
};

export const b64 = (str) => {
  const bytes = new TextEncoder().encode(str);
  let bin = '';
  bytes.forEach((b) => (bin += String.fromCharCode(b)));
  return btoa(bin);
};

// ------------------------------------------------------------------ tree helpers
// A node: { id, type, label?, content: {}, style: { [target]: { [bp]: { prop: value } } }, advanced: {}, children: [] }

export function walk(nodes, fn, parent = null) {
  for (let i = 0; i < nodes.length; i++) {
    const n = nodes[i];
    if (fn(n, parent, i) === false) return false;
    if (n.children && walk(n.children, fn, n) === false) return false;
  }
  return true;
}

export function findNode(nodes, id) {
  let found = null;
  walk(nodes, (n) => {
    if (n.id === id) {
      found = n;
      return false;
    }
  });
  return found;
}

/** Returns { parent (node|null), list (array), index } */
export function locate(nodes, id, parent = null) {
  for (let i = 0; i < nodes.length; i++) {
    if (nodes[i].id === id) return { parent, list: nodes, index: i };
    if (nodes[i].children) {
      const r = locate(nodes[i].children, id, nodes[i]);
      if (r) return r;
    }
  }
  return null;
}

export function pathTo(nodes, id) {
  const path = [];
  const rec = (list) => {
    for (const n of list) {
      path.push(n);
      if (n.id === id) return true;
      if (n.children && rec(n.children)) return true;
      path.pop();
    }
    return false;
  };
  rec(nodes);
  return path;
}

export function isDescendant(nodes, ancestorId, id) {
  const a = findNode(nodes, ancestorId);
  return !!(a && a.children && findNode(a.children, id));
}

/** Immutable update helpers: they deep-clone the tree (pages are small enough). */
export function updateNode(tree, id, fn) {
  const t = clone(tree);
  const n = findNode(t, id);
  if (n) fn(n);
  return t;
}

export function removeNode(tree, id) {
  const t = clone(tree);
  const loc = locate(t, id);
  if (loc) loc.list.splice(loc.index, 1);
  return t;
}

export function insertNode(tree, node, parentId, index) {
  const t = clone(tree);
  const list = parentId ? findNode(t, parentId)?.children : t;
  if (!list) return t;
  const i = index === undefined || index < 0 || index > list.length ? list.length : index;
  list.splice(i, 0, node);
  return t;
}

export function moveNode(tree, id, parentId, index) {
  if (id === parentId || (parentId && isDescendant(tree, id, parentId))) return tree;
  const t = clone(tree);
  const loc = locate(t, id);
  if (!loc) return tree;
  const [node] = loc.list.splice(loc.index, 1);
  const list = parentId ? findNode(t, parentId)?.children : t;
  if (!list) return tree;
  let i = index;
  if (loc.list === list && loc.index < index) i -= 1;
  list.splice(Math.max(0, Math.min(i, list.length)), 0, node);
  return t;
}

/** Deep copy with new ids. */
export function reId(node) {
  const n = clone(node);
  const rec = (x) => {
    x.id = uid();
    (x.children || []).forEach(rec);
  };
  rec(n);
  return n;
}

export const plural = (n, s) => `${n} ${s}${n === 1 ? '' : 's'}`;

export function timeAgo(iso) {
  const d = new Date(String(iso).replace(' ', 'T'));
  const s = (Date.now() - d.getTime()) / 1000;
  if (isNaN(s)) return iso;
  if (s < 60) return 'just now';
  if (s < 3600) return plural(Math.floor(s / 60), 'minute') + ' ago';
  if (s < 86400) return plural(Math.floor(s / 3600), 'hour') + ' ago';
  return d.toLocaleString();
}
