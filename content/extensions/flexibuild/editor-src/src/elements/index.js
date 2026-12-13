/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import layout from './layout.js';
import basic from './basic.js';
import advanced from './advanced.js';
import dynamic from './dynamic.js';
import form from './form.js';
import sliders from './sliders.js';
import loops from './loops.js';
import { Hook } from '../hooks.js';
import { uid, clone } from '../utils.js';

const registry = {};
[...layout, ...basic, ...advanced, ...sliders, ...dynamic, ...loops, ...form].forEach((d) => (registry[d.type] = d));

export const CATEGORIES = ['Layout', 'Basic', 'Media', 'Interactive', 'Forms', 'Site', 'Dynamic', 'Advanced', 'Extensions'];

/** Register (or replace) an element from JavaScript. */
export function registerElement(def) {
  if (!def || !def.type || typeof def.render !== 'function') throw new Error('FlexiBuild.registerElement: type and render() are required');
  registry[def.type] = { category: 'Extensions', icon: 'puzzle', controls: [], ...def };
}

export function unregisterElement(type) {
  delete registry[type];
}

/** Elements registered in PHP (rendered on the server). */
export function addServerElements(list) {
  for (const d of list || []) {
    if (registry[d.type] && !registry[d.type].server) continue;
    registry[d.type] = {
      ...d,
      server: true,
      controls: (d.controls || []).map(normalizeControl),
      defaults: () => ({ content: clone(d.defaults || {}), children: d.container ? [] : undefined }),
      render: () => '',
    };
  }
}

/** Options as a list of {value,label}: accepts arrays of strings/objects and PHP's ['value' => 'Label'] maps. */
export function normalizeOptions(o) {
  if (!o) return [];
  if (Array.isArray(o)) return o.map((x) => (x && typeof x === 'object' ? x : { value: x, label: x }));
  if (typeof o === 'object') return Object.entries(o).map(([value, label]) => (label && typeof label === 'object' ? { value, ...label } : { value, label: String(label) }));
  return [];
}

function normalizeControl(c) {
  if (c && c.options !== undefined && !Array.isArray(c.options)) c = { ...c, options: normalizeOptions(c.options) };
  if (c.show && typeof c.show === 'object') {
    const cond = c.show;
    return { ...c, show: (v) => Object.entries(cond).every(([k, val]) => (Array.isArray(val) ? val.includes(v[k]) : v[k] === val)) };
  }
  if (c.fields) return { ...c, fields: c.fields.map(normalizeControl) };
  return c;
}

export function getDefs() {
  return Hook.process('elements', registry);
}

/** Create a fresh node of a type. */
export function makeNode(type, defs = getDefs()) {
  const def = defs[type];
  if (!def) throw new Error('Unknown element ' + type);
  const d = def.defaults ? def.defaults() : {};
  const n = {
    id: uid(),
    type,
    content: d.content || {},
    style: d.style || {},
    advanced: d.advanced || {},
  };
  if (def.container) n.children = d.children || [];
  return Hook.process('node:created', n, def);
}

export function canContain(parentDef, childType, defs) {
  const child = defs[childType];
  if (!child) return false;
  if (!parentDef) return !(child.parents && child.parents.length);
  if (!parentDef.container) return false;
  if (parentDef.accepts) return parentDef.accepts.includes(childType);
  if (child.parents && child.parents.length) return child.parents.includes(parentDef.type);
  return true;
}
