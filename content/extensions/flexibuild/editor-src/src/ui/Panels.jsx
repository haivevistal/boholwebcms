/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import React, { useEffect, useMemo, useState } from 'react';
import Icon from './Icon.jsx';
import * as S from '../store.js';
import { useStore } from '../store.js';
import { getDefs, CATEGORIES, canContain } from '../elements/index.js';
import { startDrag, scrollToNode } from './Canvas.jsx';
import { Control, Field, TextInput, ColorInput, FontInput, ProNotice } from './controls.jsx';
import { RuleList } from './Inspector.jsx';
import { findNode, locate, reId, uid, timeAgo, clone, pathTo } from '../utils.js';
import { api, uploadFont } from '../api.js';
import { librarySections } from '../library.js';
import { Hook } from '../hooks.js';
import { isLocked, isPro } from '../pro.js';

export default function LeftPanel() {
  const panel = useStore((s) => s.panel);
  if (!panel) return null;
  const P = { add: AddPanel, structure: StructurePanel, library: LibraryPanel, settings: SettingsPanel, globals: GlobalsPanel, revisions: RevisionsPanel }[panel] || Hook.process('editor:panels', {})[panel];
  return <aside className="flx-left">{P ? <P /> : null}</aside>;
}

function PanelHead({ title, children }) {
  return (
    <div className="flx-panel-head">
      <h3>{title}</h3>
      {children}
      <button type="button" className="flx-mini" onClick={() => S.setState({ panel: null })} title="Close">
        <Icon name="x" size={14} />
      </button>
    </div>
  );
}

// ------------------------------------------------------------------ Add

function AddPanel() {
  const [q, setQ] = useState('');
  const defs = getDefs();
  const kind = S.config().doc.kind;
  const list = Object.values(defs).filter((d) => !d.hidden);
  const ql = q.toLowerCase();
  const filtered = list.filter((d) => !ql || (d.name + ' ' + (d.keywords || '') + ' ' + d.type).toLowerCase().includes(ql));
  const cats = [...new Set([...CATEGORIES, ...filtered.map((d) => d.category || 'Extensions')])];
  return (
    <>
      <PanelHead title="Add element" />
      <div className="flx-pad flx-pad--tight">
        <div className="flx-search">
          <Icon name="search" size={14} />
          <input autoFocus placeholder="Search elements…" value={q} onChange={(e) => setQ(e.target.value)} />
        </div>
      </div>
      <div className="flx-scroll">
        {cats.map((cat) => {
          const items = filtered.filter((d) => (d.category || 'Extensions') === cat);
          if (!items.length) return null;
          return (
            <div key={cat} className="flx-add-cat">
              <div className="flx-add-cat__title">{cat}</div>
              <div className="flx-add-grid">
                {items.map((d) => (
                  <button
                    type="button"
                    key={d.type}
                    className={`flx-add-item ${isLocked(d.type) ? 'is-locked' : ''}`}
                    title={isLocked(d.type) ? d.name + ' — FlexiBuild Pro' : d.description || d.name}
                    onPointerDown={(e) => {
                      if (e.button !== 0 || isLocked(d.type)) return;
                      startDrag({ kind: 'new', type: d.type }, e, 'parent');
                    }}
                    onClick={() => {
                      const p = S.defaultInsertPoint(d.type);
                      S.addElement(d.type, p.parentId, p.index);
                      setTimeout(() => scrollToNode(S.getState().selected), 80);
                    }}
                  >
                    <Icon name={d.icon || 'square'} size={20} />
                    <span>{d.name}</span>
                    {isLocked(d.type) && <em className="flx-pro-tag">PRO</em>}
                  </button>
                ))}
              </div>
            </div>
          );
        })}
        <div className="flx-panel-foot">Drag onto the page, or click to add after the selected element.</div>
      </div>
    </>
  );
}

// ------------------------------------------------------------------ Structure

/** Why a header / footer / layout / popup isn't showing yet, with one-click fixes. */
function LiveStatus({ doc, type, label }) {
  const off = doc.status !== 'publish';
  const nowhere = !(doc.conditions?.include || []).length;
  if (!off && !nowhere) return null;
  const what = (label || 'This template').toLowerCase();
  return (
    <div className="flx-notice flx-notice--warn">
      <b>This {what} isn’t showing on the site.</b>
      <ul>
        {off && <li>It is switched off (Active on the site).</li>}
        {nowhere && <li>It has no display conditions — it isn’t assigned to any page.</li>}
      </ul>
      <button
        type="button"
        className="flx-btn-ui flx-btn-ui--primary"
        onClick={() => S.setDoc({ status: 'publish', conditions: nowhere ? { include: [{ type: 'everywhere' }], exclude: doc.conditions?.exclude || [] } : doc.conditions })}
      >
        {nowhere ? 'Show it on the entire site' : 'Turn it on'}
      </button>
      <div className="flx-field__help">Then press Save.{type === 'popup' ? ' Popups also follow their trigger and “How often” settings below.' : ''}</div>
    </div>
  );
}

function StructurePanel() {
  const tree = useStore((s) => s.tree);
  const selected = useStore((s) => s.selected);
  const [collapsed, setCollapsed] = useState({});
  const [drag, setDrag] = useState(null);
  const listRef = React.useRef(null);
  // Element picked on the canvas (or anywhere else): open its parents and scroll its row into view.
  const pending = React.useRef(null);
  useEffect(() => {
    if (!selected) return;
    pending.current = selected;
    const path = pathTo(S.getState().tree, selected) || [];
    const closed = path.filter((n) => n.id !== selected && collapsed[n.id]);
    if (closed.length) {
      const next = { ...collapsed };
      closed.forEach((n) => delete next[n.id]);
      setCollapsed(next);
    }
  }, [selected]);
  useEffect(() => {
    const id = pending.current;
    if (!id) return;
    const raf = requestAnimationFrame(() => {
      const box = listRef.current;
      const row = box && box.querySelector(`[data-tree-id="${id}"]`);
      if (!row) return;
      pending.current = null;
      const b = box.getBoundingClientRect();
      const r = row.getBoundingClientRect();
      if (r.top < b.top + 4 || r.bottom > b.bottom - 4) {
        box.scrollTo({ top: box.scrollTop + (r.top - b.top) - b.height / 2 + r.height / 2, behavior: 'smooth' });
      }
    });
    return () => cancelAnimationFrame(raf);
  }, [selected, collapsed]);
  return (
    <>
      <PanelHead title="Structure">
        <button type="button" className="flx-mini" title="Collapse all" onClick={() => {
          const c = {};
          const rec = (l) => l.forEach((n) => n.children && ((c[n.id] = true), rec(n.children)));
          rec(tree);
          setCollapsed(c);
        }}>
          <Icon name="minimize-2" size={13} />
        </button>
      </PanelHead>
      <div className="flx-scroll flx-tree" ref={listRef} onDragOver={(e) => e.preventDefault()}>
        {!tree.length && <div className="flx-empty-note">The page is empty. Add elements from the <a onClick={() => S.setState({ panel: 'add' })}>Add panel</a>.</div>}
        {tree.map((n) => (
          <TreeNode key={n.id} node={n} depth={0} collapsed={collapsed} setCollapsed={setCollapsed} drag={drag} setDrag={setDrag} />
        ))}
      </div>
    </>
  );
}

function TreeNode({ node, depth, collapsed, setCollapsed, drag, setDrag }) {
  const selected = useStore((s) => s.selected);
  const hovered = useStore((s) => s.hovered);
  const defs = getDefs();
  const def = defs[node.type] || {};
  const has = node.children && node.children.length;
  const isCol = collapsed[node.id];
  const [over, setOver] = useState(null);
  const hidden = node.advanced?.hideOn && Object.values(node.advanced.hideOn).some(Boolean);
  const conds = node.advanced?.conditions?.rules?.length;

  const onDrop = (e) => {
    e.preventDefault();
    e.stopPropagation();
    setOver(null);
    const id = drag;
    setDrag(null);
    if (!id || id === node.id) return;
    const loc = locate(S.getState().tree, node.id);
    if (over === 'inside') S.move(id, node.id, (node.children || []).length);
    else S.move(id, loc.parent?.id || null, over === 'before' ? loc.index : loc.index + 1);
  };
  return (
    <div className="flx-tree__node">
      <div
        data-tree-id={node.id}
        className={`flx-tree__row ${selected === node.id ? 'is-selected' : ''} ${hovered === node.id ? 'is-hovered' : ''} ${over ? 'is-over-' + over : ''}`}
        style={{ paddingLeft: 8 + depth * 14 }}
        draggable
        onDragStart={(e) => {
          e.dataTransfer.effectAllowed = 'move';
          e.dataTransfer.setData('text/plain', node.id);
          setDrag(node.id);
        }}
        onDragEnd={() => setDrag(null)}
        onDragOver={(e) => {
          e.preventDefault();
          e.stopPropagation();
          if (!drag || drag === node.id) return;
          const r = e.currentTarget.getBoundingClientRect();
          const y = e.clientY - r.top;
          const dragType = findNode(S.getState().tree, drag)?.type;
          const inside = def.container && canContain(def, dragType, defs);
          setOver(inside && y > r.height * 0.3 && y < r.height * 0.7 ? 'inside' : y < r.height / 2 ? 'before' : 'after');
        }}
        onDragLeave={() => setOver(null)}
        onDrop={onDrop}
        onClick={() => {
          S.select(node.id);
          scrollToNode(node.id);
        }}
        onMouseEnter={() => S.hover(node.id)}
        onMouseLeave={() => S.hover(null)}
        onContextMenu={(e) => {
          e.preventDefault();
          S.select(node.id);
          S.setState({ contextMenu: { x: e.clientX, y: e.clientY, id: node.id } });
        }}
      >
        <span className="flx-tree__caret" onClick={(e) => (e.stopPropagation(), setCollapsed({ ...collapsed, [node.id]: !isCol }))}>
          {has ? <Icon name={isCol ? 'chevron-right' : 'chevron-down'} size={12} /> : null}
        </span>
        <Icon name={def.icon || 'square'} size={14} />
        <span className="flx-tree__name">{node.label || (node.type === 'tab' || node.type === 'accordion-item' ? node.content?.title : null) || def.name || node.type}</span>
        {hidden && <Icon name="eye-off" size={12} className="flx-tree__flag" title="Hidden on some devices" />}
        {conds ? <Icon name="filter" size={12} className="flx-tree__flag" title="Has display conditions" /> : null}
        {isLocked(node.type) ? <em className="flx-pro-tag" title="Needs FlexiBuild Pro — not shown on the site">PRO</em> : null}
      </div>
      {has && !isCol ? node.children.map((c) => <TreeNode key={c.id} node={c} depth={depth + 1} collapsed={collapsed} setCollapsed={setCollapsed} drag={drag} setDrag={setDrag} />) : null}
    </div>
  );
}

// ------------------------------------------------------------------ Library

function LibraryPanel() {
  const [tab, setTab] = useState('sections');
  const [saved, setSaved] = useState(null);
  const [cat, setCat] = useState('All');
  useEffect(() => {
    if (tab === 'saved' && saved === null)
      api('library', { kinds: ['section', 'block'] })
        .then((r) => setSaved(r.items))
        .catch((e) => (S.toast(e.message, 'error'), setSaved([])));
  }, [tab]);
  const sections = Hook.process('library:sections', librarySections());
  const cats = ['All', ...new Set(sections.map((s) => s.category))];
  const insertTree = (nodes) => {
    const st = S.getState();
    const sel = st.selected && locate(st.tree, st.selected);
    // after the selected top-level section, else at the end
    let index = st.tree.length;
    if (sel) {
      let top = st.selected;
      let l = sel;
      while (l.parent) {
        top = l.parent.id;
        l = locate(st.tree, top);
      }
      index = l.index + 1;
    }
    nodes.forEach((n, i) => S.insert(reId(n), null, index + i));
    setTimeout(() => scrollToNode(S.getState().selected), 120);
  };
  const insertSaved = async (item) => {
    if (item.kind === 'block') {
      const n = { id: uid(), type: 'global-block', content: { block: String(item.id) }, style: {}, advanced: {} };
      return S.insert(n, null, S.getState().tree.length);
    }
    try {
      const r = await api('library_get', { template: item.id });
      insertTree(r.item.data || []);
    } catch (e) {
      S.toast(e.message, 'error');
    }
  };
  return (
    <>
      <PanelHead title="Library" />
      <div className="flx-tabs-ui flx-tabs-ui--panel">
        <button type="button" className={tab === 'sections' ? 'is-active' : ''} onClick={() => setTab('sections')}>
          Sections
        </button>
        <button type="button" className={tab === 'saved' ? 'is-active' : ''} onClick={() => setTab('saved')}>
          Saved & global
        </button>
      </div>
      {tab === 'sections' ? (
        <>
          <div className="flx-chips">
            {cats.map((c) => (
              <button type="button" key={c} className={cat === c ? 'is-active' : ''} onClick={() => setCat(c)}>
                {c}
              </button>
            ))}
          </div>
          <div className="flx-scroll flx-lib">
            {sections
              .filter((s) => cat === 'All' || s.category === cat)
              .map((s) => (
                <button type="button" key={s.id} className="flx-lib__item" onClick={() => insertTree(s.build())}>
                  <span className="flx-lib__thumb" dangerouslySetInnerHTML={{ __html: s.thumb }} />
                  <span className="flx-lib__name">
                    {s.name}
                    <small>{s.category}</small>
                  </span>
                </button>
              ))}
          </div>
        </>
      ) : (
        <div className="flx-scroll flx-pad">
          {saved === null && <div className="flx-muted-small">Loading…</div>}
          {saved && !saved.length && <div className="flx-empty-note">Nothing saved yet. Select a section and click the save icon in its toolbar.</div>}
          {(saved || []).map((it) => (
            <button type="button" key={it.id} className="flx-saved" onClick={() => insertSaved(it)}>
              <Icon name={it.kind === 'block' ? 'component' : 'bookmark'} />
              <span>
                {it.title}
                <small>{it.kind === 'block' ? 'Global block — stays in sync' : 'Saved section — inserts a copy'}</small>
              </span>
            </button>
          ))}
        </div>
      )}
    </>
  );
}

// ------------------------------------------------------------------ Document settings

function SettingsPanel() {
  const doc = useStore((s) => s.doc);
  const cfg = S.config();
  const kind = cfg.doc.kind;
  const type = cfg.doc.type;
  const s = doc.settings || {};
  const set = S.setDocSetting;
  const [preview, setPreview] = useState(cfg.previewEntry);
  const exportJson = () => {
    const blob = new Blob([JSON.stringify({ generator: 'FlexiBuild', type, data: S.getState().tree }, null, 2)], { type: 'application/json' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `flexibuild-${type}-${cfg.doc.id}.json`;
    a.click();
  };
  const importJson = () => {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.accept = 'application/json,.json';
    inp.onchange = async () => {
      try {
        const j = JSON.parse(await inp.files[0].text());
        const data = Array.isArray(j) ? j : j.data;
        if (!Array.isArray(data)) throw new Error('Not a FlexiBuild export');
        S.replaceTree(data.map(reId), 'Imported');
      } catch (e) {
        S.toast(e.message, 'error');
      }
    };
    inp.click();
  };
  const pickPreview = () =>
    S.openModal({
      type: 'entry',
      onPick: async (e) => {
        try {
          const r = await api('preview_values', { entry: e.id });
          S.setState({ previewValues: r.values, previewEntry: r.entry });
          setPreview(r.entry);
          set('previewEntry', e.id);
          S.serverRenderer.clear();
        } catch (err) {
          S.toast(err.message, 'error');
        }
      },
    });

  return (
    <>
      <PanelHead title={`${cfg.kindLabel} settings`} />
      <div className="flx-scroll flx-pad">
        {kind === 'template' && (
          <>
            <Field label="Name">
              <TextInput value={doc.title} onChange={(v) => S.setDoc({ title: v }, 'doc:title')} />
            </Field>
            <label className="flx-toggle">
              <input type="checkbox" checked={doc.status === 'publish'} onChange={(e) => S.setDoc({ status: e.target.checked ? 'publish' : 'draft' })} />
              <span className="flx-toggle__ui" />
              <span>Active on the site</span>
            </label>
            {cfg.hasConditions && <LiveStatus doc={doc} type={type} label={cfg.kindLabel} />}
            {type === 'popup' && (
              <button
                type="button"
                className="flx-btn-ui flx-btn-ui--ghost"
                style={{ marginBottom: 12 }}
                onClick={() => {
                  if (S.getState().dirty) S.toast('Save first, then preview.', 'warn');
                  else window.open((cfg.urls.home || '/') + (String(cfg.urls.home || '/').includes('?') ? '&' : '?') + 'flx_popup=' + cfg.doc.id, '_blank');
                }}
              >
                <Icon name="external-link" size={14} /> Preview on the site
              </button>
            )}
          </>
        )}
        {kind === 'entry' && (
          <>
            <Field label="Page layout" help="Inside template keeps the active Template's header, footer and sidebar.">
              <div className="flx-mode">
                {[
                  ['template', 'layout-template', 'Inside template', 'Builder replaces the content area'],
                  ['canvas', 'app-window', 'Canvas', 'Full width + FlexiBuild header & footer'],
                  ['blank', 'square-dashed', 'Blank', 'Nothing but your design'],
                ].map(([v, icon, label, desc]) => (
                  <button type="button" key={v} className={(s.mode || 'template') === v ? 'is-active' : ''} onClick={() => set('mode', v)}>
                    <Icon name={icon} size={18} />
                    <b>{label}</b>
                    <small>{desc}</small>
                  </button>
                ))}
              </div>
            </Field>
            {(s.mode || 'template') === 'template' && (
              <Control
                control={{
                  type: 'buttons',
                  label: 'Content width',
                  help: 'Full width lets sections span the whole page (their content still follows the container width from Global Styles). Template width keeps the design inside the template’s content column — use it if the template has a sidebar.',
                  options: [
                    { value: 'full', label: 'Full page width' },
                    { value: 'contained', label: 'Template width' },
                  ],
                }}
                value={s.width || 'full'}
                onChange={(v) => set('width', v)}
              />
            )}
          </>
        )}
        {cfg.hasConditions && (
          <>
            <div className="flx-ctl-heading">Display conditions</div>
            <div className="flx-field__help" style={{ marginBottom: 8 }}>
              {type === 'popup'
                ? 'Pages where this popup can appear.'
                : `Which pages use this ${cfg.kindLabel.toLowerCase()}. The most specific match wins; ties go to the lowest priority number.${['header', 'footer'].includes(type) ? ' How it replaces the Template’s own is set in FlexiBuild → Headers.' : ''}`}
            </div>
            <div className="flx-sub">Include</div>
            <div className="flx-field__help" style={{ marginBottom: 6 }}>Used on pages that match any <b>is</b> rule and none of the <b>not</b> rules. Only <b>not</b> rules = everywhere except those.</div>
            <RuleList rules={doc.conditions?.include} onChange={(include) => S.setDoc({ conditions: { ...doc.conditions, include } })} addLabel="Add location" defaultType="everywhere" />
            <div className="flx-sub">Exclude</div>
            <RuleList rules={doc.conditions?.exclude} onChange={(exclude) => S.setDoc({ conditions: { ...doc.conditions, exclude } })} addLabel="Add exception" defaultType="entry" />
            <Field label="Priority (lower wins)">
              <TextInput type="number" value={doc.priority} onChange={(v) => S.setDoc({ priority: parseInt(v, 10) || 10 }, 'doc:priority')} />
            </Field>
          </>
        )}
        {type === 'header' && (
          <>
            <div className="flx-ctl-heading">Header behaviour</div>
            <Control control={{ type: 'toggle', label: 'Sticky (stays on top while scrolling)' }} value={s.sticky} onChange={(v) => set('sticky', v)} />
            <Control control={{ type: 'toggle', label: 'Overlay — transparent over the first section' }} value={s.overlay} onChange={(v) => set('overlay', v)} />
            {s.sticky && (
              <>
                <Field label="Background after scrolling">
                  <ColorInput value={s.stickyBg} onChange={(v) => set('stickyBg', v)} />
                </Field>
                <Control control={{ type: 'toggle', label: 'Shrink after scrolling' }} value={s.shrink} onChange={(v) => set('shrink', v)} />
                <Control control={{ type: 'toggle', label: 'Hide when scrolling down, show when scrolling up' }} value={s.hideOnScroll} onChange={(v) => set('hideOnScroll', v)} />
              </>
            )}
          </>
        )}
        {type === 'popup' && <PopupSettings s={s} set={set} />}
        {kind === 'template' && ['layout', 'header', 'footer', 'block', 'popup'].includes(type) && (
          <>
            <div className="flx-ctl-heading">Preview with</div>
            <button type="button" className="flx-input flx-input--btn" onClick={pickPreview}>
              <Icon name="eye" size={13} /> {preview ? `${preview.title} (#${preview.id})` : 'Choose an entry…'}
            </button>
            <div className="flx-field__help">Dynamic data in the builder uses this entry.</div>
          </>
        )}
        <div className="flx-ctl-heading">Import / export</div>
        <div className="flx-row">
          <button type="button" className="flx-btn-ui flx-btn-ui--ghost" onClick={exportJson}>
            <Icon name="download" size={14} /> Export JSON
          </button>
          <button type="button" className="flx-btn-ui flx-btn-ui--ghost" onClick={importJson}>
            <Icon name="upload" size={14} /> Import JSON
          </button>
        </div>
        {kind === 'entry' && cfg.doc.enabled && (
          <>
            <div className="flx-ctl-heading">Stop using FlexiBuild</div>
            <button
              type="button"
              className="flx-btn-ui flx-btn-ui--danger"
              onClick={async () => {
                if (!confirm('Switch this page back to the normal editor? Your design is kept and comes back when you open FlexiBuild again.')) return;
                try {
                  await api('disable');
                  window.location.href = cfg.urls.exit;
                } catch (e) {
                  S.toast(e.message, 'error');
                }
              }}
            >
              Back to normal editor
            </button>
          </>
        )}
      </div>
    </>
  );
}

function PopupSettings({ s, set }) {
  const triggers = [
    { value: 'load', label: 'On page load' },
    { value: 'delay', label: 'After a delay' },
    { value: 'scroll', label: 'After scrolling' },
    { value: 'exit', label: 'Exit intent' },
    { value: 'inactivity', label: 'After inactivity' },
    { value: 'click', label: 'Click only (buttons / links)' },
  ];
  return (
    <>
      <div className="flx-ctl-heading">Popup</div>
      <Control control={{ type: 'select', label: 'Open', options: triggers }} value={s.trigger || 'delay'} onChange={(v) => set('trigger', v)} />
      {s.trigger === 'delay' && <Control control={{ type: 'number', label: 'Seconds' }} value={s.delay ?? 3} onChange={(v) => set('delay', v)} />}
      {s.trigger === 'scroll' && <Control control={{ type: 'range', label: 'Scrolled (%)', min: 5, max: 100 }} value={s.scroll ?? 50} onChange={(v) => set('scroll', v)} />}
      {s.trigger === 'inactivity' && <Control control={{ type: 'number', label: 'Seconds of inactivity' }} value={s.inactivity ?? 30} onChange={(v) => set('inactivity', v)} />}
      <Control control={{ type: 'text', label: 'Also open on click of (CSS selector)', placeholder: '.open-newsletter' }} value={s.selector} onChange={(v) => set('selector', v)} />
      <Control
        control={{ type: 'select', label: 'Show', options: [{ value: 'always', label: 'Every time' }, { value: 'session', label: 'Once per visit' }, { value: 'days', label: 'Once every X days' }, { value: 'once', label: 'Only once ever' }] }}
        value={s.frequency || 'session'}
        onChange={(v) => set('frequency', v)}
      />
      {s.frequency === 'days' && <Control control={{ type: 'number', label: 'Days' }} value={s.days ?? 7} onChange={(v) => set('days', v)} />}
      <Control
        control={{ type: 'select', label: 'Position', options: ['center', 'top', 'bottom', 'left', 'right', 'bottom-right', 'bottom-left', 'fullscreen'].map((v) => ({ value: v, label: v })) }}
        value={s.position || 'center'}
        onChange={(v) => set('position', v)}
      />
      <Control control={{ type: 'text', label: 'Width', placeholder: '560px' }} value={s.width} onChange={(v) => set('width', v)} />
      <Field label="Overlay colour">
        <ColorInput value={s.overlay} onChange={(v) => set('overlay', v)} placeholder="rgba(15,23,42,.6)" />
      </Field>
      <Control control={{ type: 'select', label: 'Animation', options: ['fade', 'zoom', 'slide-up', 'slide-down', 'none'].map((v) => ({ value: v, label: v })) }} value={s.animation || 'fade'} onChange={(v) => set('animation', v)} />
      <Control control={{ type: 'toggle', label: 'Close button' }} value={s.closeButton !== false} onChange={(v) => set('closeButton', v)} />
      <Control control={{ type: 'toggle', label: 'Close on overlay click' }} value={s.overlayClose !== false} onChange={(v) => set('overlayClose', v)} />
      <div className="flx-field__help">Open it from any button with “On click → Open popup”, or link to #flx-popup-{S.config().doc.id}.</div>
    </>
  );
}

// ------------------------------------------------------------------ Global styles

function GlobalsPanel() {
  const g = useStore((s) => s.globals);
  const [tab, setTab] = useState('colors');
  const set = (path, v) => {
    const n = clone(g);
    const parts = path.split('.');
    let o = n;
    while (parts.length > 1) o = o[parts.shift()] ||= {};
    o[parts[0]] = v;
    S.setGlobals(n);
  };
  const T = g.typography || {};
  const L = g.layout || {};
  const B = g.buttons || {};
  return (
    <>
      <PanelHead title="Global styles" />
      <div className="flx-tabs-ui flx-tabs-ui--panel flx-tabs-ui--wrap">
        {['colors', 'typography', 'fonts', 'layout', 'buttons', 'css'].map((t) => (
          <button type="button" key={t} className={tab === t ? 'is-active' : ''} onClick={() => setTab(t)}>
            {t === 'css' ? 'CSS' : t[0].toUpperCase() + t.slice(1)}
          </button>
        ))}
      </div>
      <div className="flx-scroll flx-pad">
        <div className="flx-notice">Global styles apply to every FlexiBuild page, header and footer. They are saved with the next Save.</div>
        {tab === 'colors' && (
          <>
            {(g.colors || []).map((c, i) => (
              <div className="flx-gcolor" key={c.id + i}>
                <ColorInput value={c.value} onChange={(v) => set('colors', g.colors.map((x, j) => (j === i ? { ...x, value: v } : x)))} />
                <input className="flx-input" value={c.name} onChange={(e) => set('colors', g.colors.map((x, j) => (j === i ? { ...x, name: e.target.value } : x)))} />
                <code title="CSS variable">--flx-color-{c.id}</code>
                <button type="button" className="flx-mini" title="Remove" onClick={() => set('colors', g.colors.filter((_, j) => j !== i))}>
                  <Icon name="trash-2" size={12} />
                </button>
              </div>
            ))}
            <button
              type="button"
              className="flx-add-btn"
              onClick={() => {
                const name = prompt('Colour name', 'Brand');
                if (!name) return;
                const id = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'c' + Date.now();
                set('colors', [...(g.colors || []), { id, name, value: '#5b4cf0' }]);
              }}
            >
              <Icon name="plus" size={13} /> Add colour
            </button>
          </>
        )}
        {tab === 'fonts' && <FontsManager fonts={g.customFonts || []} onChange={(v) => set('customFonts', v)} />}
        {tab === 'typography' && (
          <>
            <Field label="Body font">
              <FontInput value={T.bodyFont} onChange={(v) => set('typography.bodyFont', v || 'Inter')} />
            </Field>
            <Field label="Heading font">
              <FontInput value={T.headingFont} onChange={(v) => set('typography.headingFont', v || 'Inter')} />
            </Field>
            <div className="flx-grid2">
              {[
                ['baseSize', 'Base size'],
                ['lineHeight', 'Line height'],
                ['headingWeight', 'Heading weight'],
                ['headingLineHeight', 'Heading line h.'],
                ['h1', 'H1'],
                ['h1Mobile', 'H1 mobile'],
                ['h2', 'H2'],
                ['h2Mobile', 'H2 mobile'],
                ['h3', 'H3'],
                ['h3Mobile', 'H3 mobile'],
                ['h4', 'H4'],
                ['h5', 'H5'],
                ['h6', 'H6'],
                ['headingLetterSpacing', 'Heading spacing'],
              ].map(([k, l]) => (
                <Field key={k} label={l}>
                  <TextInput value={T[k]} onChange={(v) => set('typography.' + k, v)} />
                </Field>
              ))}
            </div>
          </>
        )}
        {tab === 'layout' && (
          <div className="flx-grid2">
            {[
              ['containerWidth', 'Container width'],
              ['gutter', 'Side padding'],
              ['sectionPaddingY', 'Section padding'],
              ['sectionPaddingYMobile', 'Section padding (mobile)'],
              ['gap', 'Default gap'],
            ].map(([k, l]) => (
              <Field key={k} label={l}>
                <TextInput value={L[k]} onChange={(v) => set('layout.' + k, v)} />
              </Field>
            ))}
          </div>
        )}
        {tab === 'buttons' && (
          <>
            <div className="flx-grid2">
              {[
                ['radius', 'Radius'],
                ['fontSize', 'Font size'],
                ['paddingY', 'Padding Y'],
                ['paddingX', 'Padding X'],
                ['fontWeight', 'Weight'],
              ].map(([k, l]) => (
                <Field key={k} label={l}>
                  <TextInput value={B[k]} onChange={(v) => set('buttons.' + k, v)} />
                </Field>
              ))}
            </div>
            {[
              ['primaryBg', 'Primary background'],
              ['primaryColor', 'Primary text'],
              ['primaryHoverBg', 'Primary hover'],
              ['secondaryBg', 'Secondary background'],
              ['secondaryColor', 'Secondary text'],
              ['secondaryBorder', 'Secondary border'],
            ].map(([k, l]) => (
              <Field key={k} label={l}>
                <ColorInput value={B[k]} onChange={(v) => set('buttons.' + k, v)} />
              </Field>
            ))}
            <Field label="Link colour">
              <ColorInput value={g.links?.color} onChange={(v) => set('links.color', v)} />
            </Field>
            <Field label="Link hover">
              <ColorInput value={g.links?.hoverColor} onChange={(v) => set('links.hoverColor', v)} />
            </Field>
          </>
        )}
        {tab === 'css' && (
          <Field label="Global custom CSS" help="Loaded on every page that uses FlexiBuild.">
            <TextInput multiline mono rows={16} value={g.customCss} onChange={(v) => set('customCss', v)} />
          </Field>
        )}
        <button
          type="button"
          className="flx-btn-ui flx-btn-ui--ghost"
          style={{ marginTop: 16 }}
          onClick={() => confirm('Reset all global styles to the defaults?') && S.setGlobals(clone(S.config().globalDefaults))}
        >
          <Icon name="rotate-ccw" size={13} /> Reset to defaults
        </button>
      </div>
    </>
  );
}

// ------------------------------------------------------------------ Uploaded fonts

const WEIGHTS = [
  ['100', 'Thin'],
  ['200', 'Extra light'],
  ['300', 'Light'],
  ['400', 'Regular'],
  ['500', 'Medium'],
  ['600', 'Semibold'],
  ['700', 'Bold'],
  ['800', 'Extra bold'],
  ['900', 'Black'],
];

/** Guess weight & style from a file name like "Gilroy-SemiBoldItalic.woff2". */
function guessFace(name) {
  const n = name.toLowerCase().replace(/[-_ ]/g, '');
  const weight =
    [['extralight', '200'], ['ultralight', '200'], ['thin', '100'], ['hairline', '100'], ['light', '300'], ['semibold', '600'], ['demibold', '600'], ['extrabold', '800'], ['ultrabold', '800'], ['bold', '700'], ['medium', '500'], ['black', '900'], ['heavy', '900']].find(([k]) => n.includes(k))?.[1] || '400';
  return { weight, style: /italic|oblique/.test(n) ? 'italic' : 'normal' };
}

function familyFromFile(name) {
  return name
    .replace(/\.(woff2?|ttf|otf)$/i, '')
    .replace(/[-_ ]?(thin|hairline|extra ?light|ultra ?light|light|regular|book|medium|semi ?bold|demi ?bold|extra ?bold|ultra ?bold|bold|black|heavy|italic|oblique|variable|vf)+$/gi, '')
    .replace(/[-_]+/g, ' ')
    .trim();
}

function FontsManager(props) {
  if (!isPro()) return <ProNotice feature="Custom font uploads">Upload WOFF2, WOFF, TTF or OTF files and use them anywhere.</ProNotice>;
  return <FontsManagerPro {...props} />;
}

function FontsManagerPro({ fonts, onChange }) {
  const [busy, setBusy] = useState(false);
  const [name, setName] = useState('');
  const update = (i, f) => onChange(fonts.map((x, j) => (j === i ? f : x)));

  const addFiles = async (files, index = -1) => {
    setBusy(true);
    let list = clone(fonts);
    try {
      for (const file of files) {
        const uploaded = await uploadFont(file);
        const face = { url: uploaded.url, name: uploaded.name, ...guessFace(file.name) };
        let i = index;
        if (i < 0) {
          const fam = (name.trim() || familyFromFile(file.name) || 'Custom font').replace(/["<>\\]/g, '');
          i = list.findIndex((f) => f.family.toLowerCase() === fam.toLowerCase());
          if (i < 0) {
            list.push({ id: uid(), family: fam, files: [] });
            i = list.length - 1;
          }
        }
        list[i].files.push(face);
      }
      onChange(list);
      setName('');
      S.toast(files.length > 1 ? `${files.length} font files uploaded` : 'Font uploaded');
    } catch (e) {
      S.toast(e.message, 'error', 6000);
      onChange(list);
    }
    setBusy(false);
  };

  const removeFile = async (i, k) => {
    const f = fonts[i].files[k];
    update(i, { ...fonts[i], files: fonts[i].files.filter((_, j) => j !== k) });
    api('font_delete', { url: f.url }).catch(() => {});
  };

  const removeFamily = (i) => {
    if (!confirm(`Remove the font “${fonts[i].family}”? Text using it falls back to the next font.`)) return;
    fonts[i].files.forEach((f) => api('font_delete', { url: f.url }).catch(() => {}));
    onChange(fonts.filter((_, j) => j !== i));
  };

  const picker = (onFiles) => {
    const inp = document.createElement('input');
    inp.type = 'file';
    inp.multiple = true;
    inp.accept = '.woff2,.woff,.ttf,.otf';
    inp.onchange = () => inp.files.length && onFiles([...inp.files]);
    inp.click();
  };

  return (
    <div className="flx-fonts">
      <div className="flx-field__help" style={{ marginBottom: 12 }}>
        Upload your own font files (<b>WOFF2</b> recommended; WOFF, TTF and OTF also work). Upload one file per weight/style — e.g. Regular,
        Bold and Italic. Then pick the font under <b>Typography</b> or in any element's <b>Design → Typography → Font</b>.
      </div>
      <Field label="Font family name (optional)" help="Leave empty to use the name from the file.">
        <div className="flx-row">
          <TextInput value={name} onChange={setName} placeholder="e.g. Gilroy" />
          <button type="button" className="flx-btn-ui flx-btn-ui--primary" disabled={busy} onClick={() => picker((files) => addFiles(files))}>
            <Icon name="upload" size={14} /> {busy ? 'Uploading…' : 'Upload'}
          </button>
        </div>
      </Field>
      {!fonts.length && <div className="flx-empty-note">No uploaded fonts yet.</div>}
      {fonts.map((font, i) => (
        <div className="flx-font-card" key={font.id || font.family}>
          <div className="flx-font-card__head">
            <input
              className="flx-input flx-font-card__name"
              value={font.family}
              title="Family name used in CSS"
              onChange={(e) => update(i, { ...font, family: e.target.value.replace(/["<>\\]/g, '') })}
            />
            <button type="button" className="flx-mini" title="Add files to this family" disabled={busy} onClick={() => picker((files) => addFiles(files, i))}>
              <Icon name="plus" size={14} />
            </button>
            <button type="button" className="flx-mini" title="Remove font" onClick={() => removeFamily(i)}>
              <Icon name="trash-2" size={13} />
            </button>
          </div>
          <div className="flx-font-card__sample" style={{ fontFamily: `"${font.family}", system-ui` }}>
            The quick brown fox jumps over the lazy dog
          </div>
          {font.files.map((f, k) => (
            <div className="flx-font-file" key={f.url}>
              <span className="flx-font-file__name" title={f.name || f.url} style={{ fontFamily: `"${font.family}"`, fontWeight: f.weight, fontStyle: f.style }}>
                Aa
              </span>
              <select className="flx-input" value={f.weight} onChange={(e) => update(i, { ...font, files: font.files.map((x, j) => (j === k ? { ...x, weight: e.target.value } : x)) })}>
                {WEIGHTS.map(([v, l]) => (
                  <option key={v} value={v}>
                    {v} {l}
                  </option>
                ))}
              </select>
              <select className="flx-input" value={f.style} onChange={(e) => update(i, { ...font, files: font.files.map((x, j) => (j === k ? { ...x, style: e.target.value } : x)) })}>
                <option value="normal">Normal</option>
                <option value="italic">Italic</option>
              </select>
              <button type="button" className="flx-mini" title="Remove file" onClick={() => removeFile(i, k)}>
                <Icon name="x" size={12} />
              </button>
            </div>
          ))}
        </div>
      ))}
    </div>
  );
}

// ------------------------------------------------------------------ Revisions

function RevisionsPanel() {
  const [list, setList] = useState(null);
  const [loading, setLoading] = useState(false);
  useEffect(() => {
    api('revisions')
      .then((r) => setList(r.revisions))
      .catch((e) => (S.toast(e.message, 'error'), setList([])));
  }, []);
  const restore = async (rev) => {
    if (!confirm('Load this revision? You can undo, and nothing is saved until you click Save.')) return;
    setLoading(true);
    try {
      const r = await api('revision', { revision: rev.id });
      if (r.revision) S.replaceTree(r.revision.data, 'Revision loaded — click Save to keep it');
    } catch (e) {
      S.toast(e.message, 'error');
    }
    setLoading(false);
  };
  return (
    <>
      <PanelHead title="Revisions" />
      <div className="flx-scroll flx-pad">
        <div className="flx-field__help">A copy is kept every time you save (last 30).</div>
        {list === null && <div className="flx-muted-small">Loading…</div>}
        {list && !list.length && <div className="flx-empty-note">No revisions yet.</div>}
        {(list || []).map((r) => (
          <button type="button" key={r.id} className="flx-saved" disabled={loading} onClick={() => restore(r)}>
            <Icon name="history" />
            <span>
              {r.created_at}
              <small>Revision #{r.id}</small>
            </span>
          </button>
        ))}
      </div>
    </>
  );
}
