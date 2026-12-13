/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import * as S from './store.js';
import { getDefs } from './elements/index.js';
import { renderTree } from './render.js';
import { compileCss, compileGlobals } from './design.js';
import { api } from './api.js';
import { Hook } from './hooks.js';
import { findNode } from './utils.js';

export function compile(tree, doc) {
  const defs = getDefs();
  const cfg = S.config();
  const html = renderTree(tree, { mode: 'save', defs, doc, formAction: cfg.urls.api.replace(/\/api$/, '/form') });
  const { css, fonts } = compileCss(tree, defs);
  return { html, css, fonts };
}

export async function save() {
  const s = S.getState();
  const cfg = S.config();
  if (s.saving) return;
  S.setState({ saving: true });
  try {
    const g = compileGlobals(s.globals);
    if (cfg.doc.kind === 'global') {
      await api('global_save', { globals: s.globals, globals_css: g.css, globals_fonts: g.fonts });
    } else {
      const out = compile(s.tree, { kind: cfg.doc.kind, id: cfg.doc.id });
      let payload = {
        data: s.tree,
        html: out.html,
        css: out.css,
        fonts: out.fonts,
        settings: s.doc.settings,
        conditions: s.doc.conditions,
        priority: s.doc.priority,
        title: s.doc.title,
        status: s.doc.status,
      };
      if (s.globalsDirty || !cfg.globalsSaved) Object.assign(payload, { globals: s.globals, globals_css: g.css, globals_fonts: g.fonts });
      payload = Hook.process('save:payload', payload, s);
      const res = await api('save', payload);
      if (res && res.intact === false) S.toast('Saved, but your site changed the design data while storing it, so the editor may show it differently after a reload. Please tell FlexiBuild support.', 'warn', 12000);
      cfg.doc.enabled = true;
      cfg.globalsSaved = true;
    }
    S.setState({ saving: false, dirty: false, globalsDirty: false, lastSaved: new Date() });
    clearBackup();
    const d = S.getState().doc;
    const cfgNow = S.config();
    if (cfgNow.doc?.kind === 'template' && cfgNow.hasConditions && (d.status !== 'publish' || !(d.conditions?.include || []).length)) {
      S.toast('Saved — but it isn’t showing on the site yet: ' + (d.status !== 'publish' ? 'it is switched off' : 'it has no display conditions') + '. See Settings.', 'warn', 8000);
    } else S.toast('Saved');
    Hook.trigger('document:saved', S.getState());
  } catch (e) {
    S.setState({ saving: false });
    S.toast('Save failed: ' + e.message, 'error', 7000);
  }
}

/** Save a node as a reusable section or a global block. */
export async function saveAs(id, kind, title) {
  const s = S.getState();
  const node = findNode(s.tree, id);
  if (!node) return;
  const tree = [node];
  const res = await api('library_save', { template_kind: kind, title, data: tree, ...compile(tree, { kind: 'template', id: 0 }) });
  // A global block must be compiled with its own id so forms inside it work.
  if (kind === 'block') {
    const out = compile(tree, { kind: 'template', id: res.id });
    await api('save', { kind: 'template', id: res.id, data: tree, ...out, settings: {}, conditions: {}, priority: 10, status: 'publish' });
    S.config().globalBlocks = [...(S.config().globalBlocks || []), { id: res.id, title }];
  }
  return res;
}

// ------------------------------------------------------------------ local backup (protects against crashes / expired sessions)

const key = () => `flx-backup-${S.config().doc.kind}-${S.config().doc.id}`;

export function backup() {
  const s = S.getState();
  if (!s.dirty) return;
  try {
    localStorage.setItem(key(), JSON.stringify({ at: Date.now(), tree: s.tree, doc: s.doc }));
  } catch {}
}

export function readBackup() {
  try {
    return JSON.parse(localStorage.getItem(key()) || 'null');
  } catch {
    return null;
  }
}

export function clearBackup() {
  try {
    localStorage.removeItem(key());
  } catch {}
}
