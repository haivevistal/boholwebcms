/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import React, { useEffect, useMemo, useRef, useState } from 'react';
import Icon, { Btn } from './Icon.jsx';
import * as S from '../store.js';
import { useStore } from '../store.js';
import Canvas, { stopInline, canvas } from './Canvas.jsx';
import LeftPanel from './Panels.jsx';
import Inspector from './Inspector.jsx';
import { save, saveAs, backup, readBackup, clearBackup } from '../save.js';
import { BREAKPOINTS } from '../design.js';
import { iconNames } from '../icons.js';
import { api, upload } from '../api.js';
import { getDefs, canContain } from '../elements/index.js';
import { findNode, debounce } from '../utils.js';
import { Hook } from '../hooks.js';
import { proInfo } from '../pro.js';

export default function App() {
  const selected = useStore((s) => s.selected);
  const panel = useStore((s) => s.panel);

  useEffect(() => {
    const onKey = (e) => handleKey(e);
    window.__flxKeydown = onKey;
    window.addEventListener('keydown', onKey);
    const beforeUnload = (e) => {
      if (S.getState().dirty) {
        e.preventDefault();
        e.returnValue = '';
      }
    };
    window.addEventListener('beforeunload', beforeUnload);
    const bk = debounce(backup, 1500);
    const unsub = S.subscribe(bk);
    // Offer to restore an unsaved local backup.
    const b = readBackup();
    if (b && JSON.stringify(b.tree) !== JSON.stringify(S.getState().tree)) S.openModal({ type: 'restore', backup: b });
    else clearBackup();
    Hook.trigger('editor:ready', S);
    // The editor page itself may come from a page cache or CDN (an old copy of the design). Fetch the saved
    // design directly and use it when it differs, so a reload always shows what was last saved.
    const kind = S.config().doc?.kind;
    if (kind === 'entry' || kind === 'template') {
      api('load')
        .then((res) => {
          const d = res && res.doc;
          const st = S.getState();
          if (!d || !Array.isArray(d.data) || st.dirty || st.modal || st.past.length) return;
          normalizeTree(d.data);
          if (JSON.stringify(d.data) === JSON.stringify(st.tree)) return;
          console.warn('[FlexiBuild] the editor page was served from a cache; loaded the latest saved design instead.');
          const settings = d.settings && !Array.isArray(d.settings) ? d.settings : st.doc.settings;
          const conditions = d.conditions && !Array.isArray(d.conditions) ? d.conditions : st.doc.conditions;
          S.setState({ tree: d.data, selected: null, doc: { ...st.doc, settings, conditions, title: d.title || st.doc.title, status: d.status || st.doc.status } });
          S.toast('Loaded your latest saved version — this editor page came from a cache. Exclude /flexibuild/ from your page cache or CDN.', 'warn', 10000);
        })
        .catch(() => {});
    }
    // Old files served by the browser or a CDN cache? Say so instead of showing a half-updated editor.
    const want = S.config().version;
    const cssBuild = getComputedStyle(document.documentElement).getPropertyValue('--flx-build').replace(/["'\s]/g, '');
    if (want && (__FLX_BUILD__ !== want || (cssBuild && cssBuild !== want) || !cssBuild)) {
      console.warn('[FlexiBuild] version mismatch', { server: want, js: __FLX_BUILD__, css: cssBuild || '(old)' });
      S.toast(`Your browser is using old FlexiBuild files (site has ${want}, browser has ${__FLX_BUILD__ !== want ? __FLX_BUILD__ || 'an older version' : cssBuild || 'an older stylesheet'}). Press Ctrl+F5 to reload; if this stays, purge your CDN/page cache.`, 'warn', 15000);
    }
    return () => {
      window.removeEventListener('keydown', onKey);
      window.removeEventListener('beforeunload', beforeUnload);
      unsub();
    };
  }, []);

  return (
    <div className={`flx-app ${panel ? 'has-left' : ''} ${selected ? 'has-right' : ''}`} onClick={() => S.getState().contextMenu && S.setState({ contextMenu: null })}>
      <Topbar />
      <div className="flx-main">
        <Safe name="panel">
          <LeftPanel />
        </Safe>
        <Canvas />
        <Safe name="settings" resetOn="selected">
          <Inspector />
        </Safe>
      </div>
      <ContextMenu />
      <Modals />
      <Toasts />
    </div>
  );
}

function isTyping(e) {
  const t = e.target;
  return t && (t.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName));
}

function handleKey(e) {
  const mod = e.ctrlKey || e.metaKey;
  const k = e.key.toLowerCase();
  if (mod && k === 's') {
    e.preventDefault();
    stopInline();
    return save();
  }
  if (isTyping(e)) return;
  const id = S.getState().selected;
  if (mod && k === 'z' && !e.shiftKey) return e.preventDefault(), S.undo();
  if ((mod && k === 'y') || (mod && e.shiftKey && k === 'z')) return e.preventDefault(), S.redo();
  if (!id) {
    if (mod && k === 'v') S.paste(null);
    return;
  }
  if (k === 'delete' || k === 'backspace') return e.preventDefault(), S.remove(id);
  if (mod && k === 'd') return e.preventDefault(), S.duplicate(id);
  if (mod && k === 'c') return S.copy(id);
  if (mod && k === 'v') return e.preventDefault(), S.paste(id, e.shiftKey);
  if (k === 'escape') {
    const st = S.getState();
    const path = [];
    const n = findNode(st.tree, id);
    return S.select(null);
  }
}

// ------------------------------------------------------------------ top bar

function Topbar() {
  const bp = useStore((s) => s.bp);
  const panel = useStore((s) => s.panel);
  const dirty = useStore((s) => s.dirty);
  const saving = useStore((s) => s.saving);
  const canUndo = useStore((s) => s.past.length > 0);
  const canRedo = useStore((s) => s.future.length > 0);
  const title = useStore((s) => s.doc.title);
  const cfg = S.config();
  const [menu, setMenu] = useState(false);
  const isGlobal = cfg.doc.kind === 'global';
  const panelBtn = (key, icon, label, kbd) => <Btn key={key} icon={icon} title={label} className="flx-top-btn" active={panel === key} onClick={() => S.setState({ panel: panel === key ? null : key })} />;
  const extra = Hook.process('topbar:buttons', []);

  return (
    <header className="flx-top">
      <div className="flx-top__left">
        <div className="flx-logo-wrap">
          <button type="button" className="flx-logo" onClick={() => setMenu(!menu)} title="FlexiBuild menu">
            <span>F</span>
          </button>
          {menu && (
            <div className="flx-pop flx-logo-menu" onMouseLeave={() => setMenu(false)}>
              <a
                className="flx-pop__item"
                href={cfg.urls.exit}
                onClick={(e) => {
                  // Navigate explicitly (and fall back to the admin home) so nothing in the editor can swallow the click.
                  e.preventDefault();
                  setMenu(false);
                  window.location.assign(cfg.urls.exit || cfg.urls.admin || '/admin');
                }}
              >
                <Icon name="log-out" size={14} /> Exit to dashboard
              </a>
              {!isGlobal && (
                <a className="flx-pop__item" href={cfg.urls.view} target="_blank" rel="noopener">
                  <Icon name="external-link" size={14} /> View page
                </a>
              )}
              <a className="flx-pop__item" href={cfg.urls.admin} target="_blank" rel="noopener">
                <Icon name="layout-dashboard" size={14} /> Admin
              </a>
              <button type="button" className="flx-pop__item" onClick={() => (S.setState({ panel: 'globals' }), setMenu(false))}>
                <Icon name="palette" size={14} /> Global styles
              </button>
              <button type="button" className="flx-pop__item" onClick={() => (S.openModal({ type: 'shortcuts' }), setMenu(false))}>
                <Icon name="keyboard" size={14} /> Keyboard shortcuts
              </button>
              <div className="flx-pop__group">FlexiBuild {cfg.version} · BoholwebWP</div>
            </div>
          )}
        </div>
        {!isGlobal && (
          <>
            <button type="button" className={`flx-add-main ${panel === 'add' ? 'is-active' : ''}`} onClick={() => S.setState({ panel: panel === 'add' ? null : 'add' })}>
              <Icon name="plus" size={16} /> Add
            </button>
            {panelBtn('structure', 'list-tree', 'Structure')}
            {panelBtn('library', 'library', 'Library')}
          </>
        )}
        {panelBtn('globals', 'palette', 'Global styles')}
        {!isGlobal && panelBtn('settings', 'settings', `${cfg.kindLabel} settings`)}
        {!isGlobal && panelBtn('revisions', 'history', 'Revisions')}
        {extra.map((b, i) => (
          <Btn key={i} icon={b.icon} title={b.label} className="flx-top-btn" onClick={b.onClick} />
        ))}
      </div>
      <div className="flx-top__center">
        <div className="flx-devices">
          {BREAKPOINTS.map((b) => (
            <button type="button" key={b.key} className={bp === b.key ? 'is-active' : ''} title={`${b.label}${b.width ? ` (${b.width}px)` : ''}`} onClick={() => S.setState({ bp: b.key })}>
              <Icon name={b.icon} size={16} />
            </button>
          ))}
        </div>
        <div className="flx-doc-title" title={title}>
          <small>{cfg.kindLabel}</small>
          {title || 'Untitled'}
        </div>
      </div>
      <div className="flx-top__right">
        <Btn icon="undo-2" title="Undo (Ctrl+Z)" className="flx-top-btn" disabled={!canUndo} onClick={S.undo} />
        <Btn icon="redo-2" title="Redo (Ctrl+Shift+Z)" className="flx-top-btn" disabled={!canRedo} onClick={S.redo} />
        {!isGlobal && (
          <a className="flx-top-btn flx-btn-ui" href={cfg.urls.view} target="_blank" rel="noopener" title="Preview (save first)">
            <Icon name="eye" />
          </a>
        )}
        <button type="button" className={`flx-save ${dirty ? 'is-dirty' : ''}`} disabled={saving} onClick={() => (stopInline(), save())}>
          {saving ? <span className="flx-spin" /> : <Icon name={dirty ? 'save' : 'check'} size={15} />}
          {saving ? 'Saving…' : dirty ? 'Save' : 'Saved'}
        </button>
      </div>
    </header>
  );
}

// ------------------------------------------------------------------ context menu

function ContextMenu() {
  const cm = useStore((s) => s.contextMenu);
  if (!cm) return null;
  const tree = S.getState().tree;
  const node = findNode(tree, cm.id);
  if (!node) return null;
  const defs = getDefs();
  const clip = S.clipboard();
  const canInside = clip?.node && defs[node.type]?.container && canContain(defs[node.type], clip.node.type, defs);
  const item = (icon, label, fn, kbd) => (
    <button
      type="button"
      className="flx-pop__item"
      onClick={(e) => {
        e.stopPropagation();
        S.setState({ contextMenu: null });
        fn();
      }}
    >
      <Icon name={icon} size={14} /> {label}
      {kbd && <kbd>{kbd}</kbd>}
    </button>
  );
  const x = Math.min(cm.x, window.innerWidth - 230);
  const y = Math.min(cm.y, window.innerHeight - 380);
  return (
    <div className="flx-pop flx-context" style={{ left: x, top: y }} onClick={(e) => e.stopPropagation()}>
      <div className="flx-pop__group">{node.label || defs[node.type]?.name}</div>
      {item('copy-plus', 'Duplicate', () => S.duplicate(node.id), 'Ctrl+D')}
      {item('copy', 'Copy', () => S.copy(node.id), 'Ctrl+C')}
      {clip?.node && item('clipboard-paste', 'Paste after', () => S.paste(node.id), 'Ctrl+V')}
      {canInside && item('clipboard-paste', 'Paste inside', () => S.paste(node.id, true), 'Ctrl+⇧+V')}
      {item('paintbrush', 'Copy style', () => S.copyStyle(node.id))}
      {item('paintbrush', 'Paste style', () => S.pasteStyle(node.id))}
      {item('square-dashed', 'Wrap in Div', () => S.wrap(node.id, 'div'))}
      {item('save', 'Save as section / global block…', () => S.openModal({ type: 'saveAs', id: node.id }))}
      {item('trash-2', 'Delete', () => S.remove(node.id), 'Del')}
    </div>
  );
}

// ------------------------------------------------------------------ toasts

function Toasts() {
  const toasts = useStore((s) => s.toasts);
  return (
    <div className="flx-toasts">
      {toasts.map((t) => (
        <div key={t.id} className={`flx-toast flx-toast--${t.type}`}>
          <Icon name={t.type === 'error' ? 'circle-x' : t.type === 'warn' ? 'info' : 'circle-check'} size={15} />
          {t.text}
        </div>
      ))}
    </div>
  );
}

// ------------------------------------------------------------------ modals

function Modals() {
  const m = useStore((s) => s.modal);
  if (!m) return null;
  const M = { media: MediaModal, icon: IconModal, entry: EntryModal, saveAs: SaveAsModal, shortcuts: ShortcutsModal, restore: RestoreModal, pro: ProModal }[m.type] || Hook.process('editor:modals', {})[m.type];
  if (!M) return null;
  return (
    <div className="flx-modal-bg" onMouseDown={(e) => e.target === e.currentTarget && S.closeModal()}>
      <M m={m} />
    </div>
  );
}

function ProModal({ m }) {
  const p = proInfo();
  return (
    <ModalShell
      title="FlexiBuild Pro"
      footer={
        <>
          <a className="flx-btn-ui" href={p.licenseUrl} target="_blank" rel="noopener">I have a license key</a>
          <a className="flx-btn-ui flx-btn-ui--primary" href={p.buyUrl} target="_blank" rel="noopener">Get FlexiBuild Pro</a>
        </>
      }
    >
      <div className="flx-pro-modal">
        <p><strong>{m.feature || 'This feature'}</strong> {/s$/.test(m.feature || '') ? 'are' : 'is'} part of FlexiBuild Pro. Pro unlocks:</p>
        <ul>{(p.features || []).map((f) => <li key={f}>{f}</li>)}</ul>
      </div>
    </ModalShell>
  );
}

function ModalShell({ title, children, wide, footer }) {
  return (
    <div className={`flx-modal ${wide ? 'flx-modal--wide' : ''}`} role="dialog" aria-label={title}>
      <div className="flx-modal__head">
        <h3>{title}</h3>
        <button type="button" className="flx-mini" onClick={S.closeModal} aria-label="Close">
          <Icon name="x" size={16} />
        </button>
      </div>
      <div className="flx-modal__body">{children}</div>
      {footer && <div className="flx-modal__foot">{footer}</div>}
    </div>
  );
}

function MediaModal({ m }) {
  const [items, setItems] = useState(null);
  const [q, setQ] = useState('');
  const [busy, setBusy] = useState(false);
  const [url, setUrl] = useState('');
  const [page, setPage] = useState(1);
  const [more, setMore] = useState(false);
  const [loadingMore, setLoadingMore] = useState(false);
  const seq = useRef(0);
  const timer = useRef(null);
  // The site's whole Media Library (images and videos), newest first.
  const load = (search = '', p = 1) => {
    const n = ++seq.current;
    if (p > 1) setLoadingMore(true);
    return api('media', { search, page: p })
      .then((r) => {
        if (n !== seq.current) return;
        const list = Array.isArray(r.items) ? r.items : Object.values(r.items || {});
        setItems((prev) => (p > 1 ? [...(prev || []), ...list.filter((it) => !(prev || []).some((o) => o.url === it.url))] : list));
        setMore(!!r.more);
        setPage(p);
      })
      .catch((e) => (S.toast(e.message, 'error'), p === 1 && setItems([])))
      .finally(() => setLoadingMore(false));
  };
  useEffect(() => {
    load();
    return () => clearTimeout(timer.current);
  }, []);
  const onSearch = (v) => {
    setQ(v);
    clearTimeout(timer.current);
    timer.current = setTimeout(() => load(v, 1), 250);
  };
  const doUpload = async (files) => {
    setBusy(true);
    try {
      let last;
      for (const f of files) last = await upload(f);
      await load(q, 1);
      if (last && files.length === 1) {
        m.onPick(last);
        S.closeModal();
      }
    } catch (e) {
      S.toast(e.message, 'error');
    }
    setBusy(false);
  };
  return (
    <ModalShell title="Media Library" wide>
      <div
        className="flx-media"
        onDragOver={(e) => e.preventDefault()}
        onDrop={(e) => {
          e.preventDefault();
          doUpload([...e.dataTransfer.files]);
        }}
      >
        <div className="flx-media__bar">
          <div className="flx-search">
            <Icon name="search" size={14} />
            <input placeholder="Search the Media Library…" value={q} onChange={(e) => onSearch(e.target.value)} />
          </div>
          <label className="flx-btn-ui flx-btn-ui--primary">
            <Icon name="upload" size={14} /> {busy ? 'Uploading…' : 'Upload'}
            <input type="file" accept="image/*,video/mp4,video/webm" multiple hidden onChange={(e) => doUpload([...e.target.files])} />
          </label>
        </div>
        <div className="flx-media__url">
          <input className="flx-input" placeholder="…or paste an image URL" value={url} onChange={(e) => setUrl(e.target.value)} />
          <button type="button" className="flx-btn-ui" disabled={!url} onClick={() => (m.onPick({ url }), S.closeModal())}>
            Use URL
          </button>
        </div>
        <div className="flx-media__grid">
          {items === null && <div className="flx-muted-small">Loading…</div>}
          {items && !items.length && <div className="flx-empty-note">{q ? 'Nothing in the Media Library matches that search.' : 'The Media Library has no images yet. Drop files here to upload.'}</div>}
          {(items || []).map((it, i) => (
            <button type="button" key={it.url + i} className="flx-media__item" onClick={() => (m.onPick(it), S.closeModal())} title={it.title || ''}>
              {String(it.mime).startsWith('video') ? <video src={it.url} muted preload="metadata" /> : <img src={it.thumb || it.url} alt={it.alt || ''} loading="lazy" />}
              {it.title && <span className="flx-media__name">{it.title}</span>}
            </button>
          ))}
        </div>
        {more && (
          <div className="flx-media__more">
            <button type="button" className="flx-btn-ui" disabled={loadingMore} onClick={() => load(q, page + 1)}>
              {loadingMore ? 'Loading…' : 'Load more'}
            </button>
          </div>
        )}
      </div>
    </ModalShell>
  );
}

function IconModal({ m }) {
  const [q, setQ] = useState('');
  const names = useMemo(() => iconNames(), []);
  const list = names.filter((n) => !q || n.includes(q.toLowerCase()));
  return (
    <ModalShell title="Choose an icon" wide>
      <div className="flx-search" style={{ marginBottom: 12 }}>
        <Icon name="search" size={14} />
        <input autoFocus placeholder={`Search ${names.length} icons…`} value={q} onChange={(e) => setQ(e.target.value)} />
      </div>
      <div className="flx-icon-grid">
        {list.map((n) => (
          <button type="button" key={n} className={m.value === n ? 'is-active' : ''} title={n} onClick={() => (m.onPick(n), S.closeModal())}>
            <Icon name={n} size={22} />
            <span>{n}</span>
          </button>
        ))}
      </div>
    </ModalShell>
  );
}

function EntryModal({ m }) {
  const [q, setQ] = useState('');
  const [items, setItems] = useState(null);
  const load = useMemo(
    () =>
      debounce((search) =>
        api('entries', { search })
          .then((r) => setItems(r.items))
          .catch(() => setItems([])), 250),
    []
  );
  useEffect(() => load(''), []);
  const types = S.config().entryTypes || {};
  return (
    <ModalShell title="Choose content">
      <div className="flx-search" style={{ marginBottom: 12 }}>
        <Icon name="search" size={14} />
        <input autoFocus placeholder="Search by title or ID…" value={q} onChange={(e) => (setQ(e.target.value), load(e.target.value))} />
      </div>
      <div className="flx-entry-list">
        {items === null && <div className="flx-muted-small">Loading…</div>}
        {items && !items.length && <div className="flx-empty-note">Nothing found.</div>}
        {(items || []).map((e) => (
          <button type="button" key={e.type + e.id} className="flx-saved" onClick={() => (m.onPick(e), S.closeModal())}>
            <Icon name="file-text" />
            <span>
              {e.title}
              <small>
                {types[e.type] || e.type} · #{e.id}
              </small>
            </span>
          </button>
        ))}
      </div>
    </ModalShell>
  );
}

function SaveAsModal({ m }) {
  const node = findNode(S.getState().tree, m.id);
  const defs = getDefs();
  const [title, setTitle] = useState(node?.label || defs[node?.type]?.name || 'Section');
  const [kind, setKind] = useState('section');
  const [busy, setBusy] = useState(false);
  const go = async () => {
    setBusy(true);
    try {
      const r = await saveAs(m.id, kind, title);
      if (kind === 'block' && confirm('Saved as a global block. Replace this element with the global block so it stays in sync?')) {
        const loc = S.getState();
        const n = { id: node.id + 'g', type: 'global-block', content: { block: String(r.id) }, style: {}, advanced: {} };
        const { locate } = await import('../utils.js');
        const l = locate(loc.tree, m.id);
        S.remove(m.id);
        S.insert(n, l.parent?.id || null, l.index);
      }
      S.toast(kind === 'block' ? 'Global block created' : 'Saved to the Library');
      S.closeModal();
    } catch (e) {
      S.toast(e.message, 'error');
      setBusy(false);
    }
  };
  return (
    <ModalShell
      title="Save for later"
      footer={
        <>
          <button type="button" className="flx-btn-ui" onClick={S.closeModal}>
            Cancel
          </button>
          <button type="button" className="flx-btn-ui flx-btn-ui--primary" disabled={busy || !title.trim()} onClick={go}>
            {busy ? 'Saving…' : 'Save'}
          </button>
        </>
      }
    >
      <div className="flx-field">
        <label className="flx-field__label">Name</label>
        <input className="flx-input" autoFocus value={title} onChange={(e) => setTitle(e.target.value)} />
      </div>
      <div className="flx-mode">
        <button type="button" className={kind === 'section' ? 'is-active' : ''} onClick={() => setKind('section')}>
          <Icon name="bookmark" size={18} />
          <b>Saved section</b>
          <small>Insert copies from the Library</small>
        </button>
        <button type="button" className={kind === 'block' ? 'is-active' : ''} onClick={() => setKind('block')}>
          <Icon name="component" size={18} />
          <b>Global block</b>
          <small>One design, used everywhere, edited once</small>
        </button>
      </div>
    </ModalShell>
  );
}

function ShortcutsModal() {
  const rows = [
    ['Ctrl + S', 'Save'],
    ['Ctrl + Z / Ctrl + Shift + Z', 'Undo / redo'],
    ['Ctrl + D', 'Duplicate selected'],
    ['Ctrl + C / Ctrl + V', 'Copy / paste (works across pages)'],
    ['Ctrl + Shift + V', 'Paste inside the selected container'],
    ['Delete', 'Delete selected'],
    ['Esc', 'Deselect / stop text editing'],
    ['Double-click text', 'Edit text on the page'],
    ['Right-click', 'Context menu'],
    ['↑ / ↓ in size fields', 'Change value (Shift = 10)'],
  ];
  return (
    <ModalShell title="Keyboard shortcuts">
      <table className="flx-keys">
        <tbody>
          {rows.map(([k, d]) => (
            <tr key={k}>
              <td>
                <kbd>{k}</kbd>
              </td>
              <td>{d}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </ModalShell>
  );
}

function RestoreModal({ m }) {
  return (
    <ModalShell
      title="Restore unsaved changes?"
      footer={
        <>
          <button type="button" className="flx-btn-ui" onClick={() => (clearBackup(), S.closeModal())}>
            Discard
          </button>
          <button
            type="button"
            className="flx-btn-ui flx-btn-ui--primary"
            onClick={() => {
              S.replaceTree(m.backup.tree, 'Unsaved changes restored');
              if (m.backup.doc) S.setDoc(m.backup.doc);
              S.closeModal();
            }}
          >
            Restore
          </button>
        </>
      }
    >
      <p>
        We found changes from {new Date(m.backup.at).toLocaleString()} that were never saved (for example because the browser closed or the session expired).
      </p>
    </ModalShell>
  );
}


/** Keeps one broken panel from blanking the whole editor: shows the error and a way back instead. */
class SafeInner extends React.Component {
  constructor(p) {
    super(p);
    this.state = { error: null, key: p.resetKey };
  }
  static getDerivedStateFromError(error) {
    return { error };
  }
  static getDerivedStateFromProps(p, st) {
    return p.resetKey !== st.key ? { error: null, key: p.resetKey } : null;
  }
  componentDidCatch(error, info) {
    console.error('[FlexiBuild] the ' + this.props.name + ' panel failed', error, info?.componentStack);
  }
  render() {
    if (!this.state.error) return this.props.children;
    return (
      <aside className="flx-panel-error">
        <strong>This panel ran into a problem.</strong>
        <p>{String(this.state.error?.message || this.state.error)}</p>
        <p>Your page is safe. Select another element, or press Save and reload.</p>
        <button type="button" className="flx-btn-ui" onClick={() => (S.select(null), this.setState({ error: null }))}>
          Close
        </button>
      </aside>
    );
  }
}

function Safe({ name, resetOn, children }) {
  const resetKey = useStore((s) => (resetOn ? s[resetOn] : null));
  return (
    <SafeInner name={name} resetKey={resetKey}>
      {children}
    </SafeInner>
  );
}
