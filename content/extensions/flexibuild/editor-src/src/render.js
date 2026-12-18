/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Turns the element tree into HTML. Two modes:
//  - "save":   static HTML with <!--flx:dyn--> placeholders for server-side parts (stored in the DB)
//  - "editor": the same markup with data-flx-id hooks, preview values for {{tokens}} and
//              server-rendered previews for dynamic parts.
import { esc, b64, hash, cls } from './utils.js';
import { Hook } from './hooks.js';

// No overlapping spaces between parts (fast on any input): the argument and fallback keep their spaces and are trimmed by whoever reads them.
export const TOKEN_RE = /\{\{\s*([a-z][a-z0-9_]*(?:\.[A-Za-z0-9_\-]+)*)\s*(?::([^|}]*))?(?:\|([^}]*))?\}\}/g;

export function placeholder(id, settings, inner = '') {
  return `<!--flx:dyn:${id}:${b64(JSON.stringify(settings))}-->${inner}<!--/flx:dyn:${id}-->`;
}

const PLACEHOLDER_IMG =
  'data:image/svg+xml;utf8,' +
  encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="800" height="500" viewBox="0 0 800 500"><rect width="800" height="500" fill="#eef0f6"/><g fill="none" stroke="#a5adc4" stroke-width="14" stroke-linecap="round" stroke-linejoin="round"><rect x="300" y="170" width="200" height="160" rx="14"/><circle cx="350" cy="220" r="16"/><path d="m490 300-60-60-120 90"/></g></svg>');
export { PLACEHOLDER_IMG };

/** Replace tokens with preview values (editor only). */
export function previewTokens(html, values) {
  return html.replace(TOKEN_RE, (m, key, arg, fb) => {
    arg = arg === undefined ? undefined : arg.trim();
    fb = fb === undefined ? undefined : fb.trim();
    let v = values?.[key];
    if (v === undefined || v === null || v === '') {
      if (fb !== undefined && fb !== '') return fb;
      if (/image|logo/.test(key)) return PLACEHOLDER_IMG;
      if (/url$/.test(key)) return '#';
      if (key === 'search') return ''; // the search box shows its placeholder in the editor
      return esc(`[${key.split('.').slice(-1)[0].replace(/_/g, ' ')}]`);
    }
    return esc(v);
  });
}

/**
 * @param {Array} nodes
 * @param {{mode:'save'|'editor', defs:Object, doc:{kind:string,id:number}, values?:Object,
 *          server?:{get:(html:string)=>string|undefined}, clone?:boolean}} opts
 */
export function renderTree(nodes, opts) {
  let html = (nodes || []).map((n) => renderNode(n, opts)).join('');
  if (opts.mode === 'editor' && !opts.inner) html = previewTokens(html, opts.values || {});
  return html;
}

export function renderNode(node, opts) {
  const def = opts.defs[node.type];
  const editor = opts.mode === 'editor';
  if (!def) {
    return editor ? `<div class="flx-el flx-unknown" data-flx-id="${node.id}">Unknown element “${esc(node.type)}”</div>` : '';
  }
  const adv = node.advanced || {};
  const h = helpers(node, def, opts);

  let html;
  try {
    if (def.server) {
      html = renderServerElement(node, def, h, opts);
    } else {
      html = def.render(node, h) || '';
    }
  } catch (e) {
    console.error('[FlexiBuild] render', node.type, e);
    html = editor ? `<div class="flx-el flx-error" data-flx-id="${node.id}">Error rendering ${esc(def.name)}: ${esc(e.message)}</div>` : '';
  }
  html = Hook.process('render:node', html, node, opts);
  html = Hook.process('render:node:' + node.type, html, node, opts);

  const conds = adv.conditions;
  if (!editor && conds && Array.isArray(conds.rules) && conds.rules.length) {
    html = placeholder(node.id + 'c', { kind: 'cond', conditions: conds }, html);
  }
  return html;
}

function renderServerElement(node, def, h, opts) {
  const content = node.content || {};
  const childrenSave = def.container ? renderTree(node.children || [], { ...opts, mode: 'save', inner: true }) : '';
  const ph = placeholder(node.id, { kind: 'element', type: node.type, content }, childrenSave);
  if (opts.mode !== 'editor') return h.root('div', 'flx-server', ph);
  return serverPreview(h, ph, opts, 'flx-server');
}

/** In the editor: show a server-rendered preview of a placeholder (fetched + cached). */
export function serverHtml(saveInnerHtml, opts) {
  const key = hash(saveInnerHtml + '|' + (opts.previewEntry || ''));
  const cached = opts.server?.get(key, saveInnerHtml);
  return cached === undefined ? '<div class="flx-loading-ph"><span></span><span></span><span></span></div>' : cached || '<div class="flx-empty-ph">Nothing to show here for the preview entry.</div>';
}

export function serverPreview(h, saveInnerHtml, opts, extraClass = '', tag = 'div') {
  return h.root(tag, extraClass, serverHtml(saveInnerHtml, opts));
}

function helpers(node, def, opts) {
  const editor = opts.mode === 'editor';
  const adv = node.advanced || {};
  const c = node.content || {};
  const style = node.style || {};
  const hasOverlay = Object.values(style.root || {}).some((v) => v && v.overlayColor);
  const hide = adv.hideOn || {};

  const rootClasses = (extra) =>
    cls(
      'flx-el',
      'flx-' + node.type,
      'flx-n-' + node.id,
      extra,
      hasOverlay && 'flx-has-overlay',
      // In the editor, hidden elements stay visible (faded) so they can still be selected and edited.
      hide.desktop && (editor ? 'flx-ed-hide-desktop' : 'flx-hide-desktop'),
      hide.tablet && (editor ? 'flx-ed-hide-tablet' : 'flx-hide-tablet'),
      hide.mobile && (editor ? 'flx-ed-hide-mobile' : 'flx-hide-mobile'),
      adv.animation && adv.animation !== 'none' && 'flx-anim',
      adv.hoverAnim && adv.hoverAnim !== 'none' && 'flx-hover--' + adv.hoverAnim,
      adv.loopAnim && adv.loopAnim !== 'none' && 'flx-loop flx-loop--' + adv.loopAnim,
      adv.cssClasses
    );

  const rootAttrs = (extraAttrs = '') => {
    let a = '';
    if (adv.cssId) a += ` id="${esc(adv.cssId)}"`;
    if (adv.animation && adv.animation !== 'none') {
      a += ` data-flx-anim="${esc(adv.animation)}"`;
      if (adv.animDuration) a += ` data-flx-anim-duration="${esc(adv.animDuration)}"`;
      if (adv.animDelay) a += ` data-flx-anim-delay="${esc(adv.animDelay)}"`;
    }
    if (adv.scrollFx && adv.scrollFx !== 'none') a += ` data-flx-scroll="${esc(adv.scrollFx)}" data-flx-scroll-speed="${esc(adv.scrollSpeed || '5')}"`;
    for (const at of adv.attributes || []) {
      const name = String(at.name || '').trim();
      if (/^[a-zA-Z_:][-a-zA-Z0-9_:.]*$/.test(name) && !/^on/i.test(name)) a += ` ${name}="${esc(at.value ?? '')}"`;
    }
    if (editor && !opts.clone) a += ` data-flx-id="${node.id}" data-flx-type="${esc(node.type)}"`;
    if (editor && opts.clone) a += ` data-flx-clone="1"`;
    return a + (extraAttrs ? ' ' + extraAttrs.trim() : '');
  };

  return {
    editor,
    save: !editor,
    opts,
    node,
    def,
    c,
    esc,
    /** Render the element root tag. */
    root(tag, extraClass, inner, extraAttrs = '') {
      const t = /^[a-z][a-z0-9-]*$/.test(tag) ? tag : 'div';
      return `<${t} class="${esc(rootClasses(extraClass))}"${rootAttrs(extraAttrs)}>${inner}</${t}>`;
    },
    children() {
      return renderTree(node.children || [], { ...opts, inner: true });
    },
    renderChild(child, extra = {}) {
      return renderNode(child, { ...opts, ...extra, inner: true });
    },
    /** Mark an element as inline-editable (double-click in the canvas). */
    inline(field) {
      return editor && !opts.clone ? ` data-flx-inline="${field}" data-flx-node="${node.id}"` : '';
    },
    emptyHint(text) {
      return editor && !(node.children || []).length ? `<div class="flx-drop-hint">${esc(text || 'Drop elements here')}</div>` : '';
    },
    placeholder: (settings, inner = '', suffix = '') => placeholder(node.id + suffix, settings, inner),
    serverPreview: (saveInner, extraClass, tag) => serverPreview(helpers(node, def, opts), saveInner, opts, extraClass, tag),
    serverHtml: (saveInner) => serverHtml(saveInner, opts),
    /** Server-side part: placeholder when saving, server preview in the editor. */
    dynamic: (saveInner) => (editor ? serverHtml(saveInner, opts) : saveInner),
    doc: opts.doc,
  };
}
