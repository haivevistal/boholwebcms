/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import React, { useState } from 'react';
import Icon from './Icon.jsx';
import * as S from '../store.js';
import { useStore } from '../store.js';
import { getDefs } from '../elements/index.js';
import { groups as designGroups, BREAKPOINTS } from '../design.js';
import { UnitField } from './controls.jsx';
import { Control, Field, TextInput, ColorInput, BoxInput, FontInput, ShadowInput, GradientInput, ImageInput } from './controls.jsx';
import { findNode, pathTo } from '../utils.js';
import { canvas } from './Canvas.jsx';
import { Hook } from '../hooks.js';
import { isLocked, isPro } from '../pro.js';
import { ProNotice } from './controls.jsx';

const HOVER_ANIMS = [['none', 'None'], ['grow', 'Grow'], ['shrink', 'Shrink'], ['float', 'Float up'], ['sink', 'Sink'], ['rotate', 'Rotate'], ['tilt', 'Tilt (3D)'], ['shadow', 'Lift with shadow'], ['glow', 'Glow'], ['brighten', 'Brighten'], ['grayscale', 'Colour on hover'], ['pulse', 'Pulse'], ['wobble', 'Wobble']];
const LOOP_ANIMS = [['none', 'None'], ['pulse', 'Pulse'], ['bounce', 'Bounce'], ['float', 'Float'], ['shake', 'Shake'], ['wobble', 'Wobble'], ['swing', 'Swing'], ['heartbeat', 'Heartbeat'], ['flash', 'Flash'], ['spin', 'Spin']];
const SCROLL_FX = [['none', 'None'], ['parallax', 'Parallax (moves up)'], ['parallax-down', 'Parallax (moves down)'], ['fade', 'Fade in / out'], ['scale', 'Zoom in / out'], ['rotate', 'Rotate'], ['slide-left', 'Slide from right'], ['slide-right', 'Slide from left'], ['blur', 'Blur in / out']];
const ANIMATIONS = ['none', 'fade-in', 'fade-up', 'fade-down', 'fade-left', 'fade-right', 'zoom-in', 'zoom-out', 'flip-up', 'slide-up'];

export default function Inspector() {
  const selected = useStore((s) => s.selected);
  const tree = useStore((s) => s.tree);
  const tab = useStore((s) => s.inspectorTab);
  const node = selected ? findNode(tree, selected) : null;
  if (!node) return null;
  const defs = getDefs();
  const def = defs[node.type] || { name: node.type, controls: [] };
  const path = pathTo(tree, node.id);

  return (
    <aside className="flx-inspector" onKeyDown={(e) => e.stopPropagation()}>
      <div className="flx-inspector__head">
        <div className="flx-inspector__crumbs">
          {path.slice(0, -1).map((p) => (
            <button type="button" key={p.id} onClick={() => S.select(p.id)}>
              {p.label || defs[p.type]?.name || p.type}
            </button>
          ))}
        </div>
        <div className="flx-inspector__title">
          <span className="flx-inspector__icon">
            <Icon name={def.icon || 'square'} size={16} />
          </span>
          <input className="flx-inspector__name" value={node.label ?? ''} placeholder={def.name} onChange={(e) => S.setLabel(node.id, e.target.value)} title="Rename (shown in Structure)" />
          <button type="button" className="flx-mini" title="Close" onClick={() => S.select(null)}>
            <Icon name="x" size={14} />
          </button>
        </div>
        <div className="flx-tabs-ui">
          {['content', 'design', 'advanced'].map((t) => (
            <button type="button" key={t} className={tab === t ? 'is-active' : ''} onClick={() => S.setState({ inspectorTab: t })}>
              {t[0].toUpperCase() + t.slice(1)}
            </button>
          ))}
        </div>
      </div>
      <div className="flx-inspector__body">
        {isLocked(node.type) ? (
          <div className="flx-pad">
            <ProNotice feature={(def.name || node.type) + ' element'}>
              Without a Pro license this element is not shown on your site. Activate Pro to edit it, or delete it (Del).
            </ProNotice>
          </div>
        ) : (
          <>
            {tab === 'content' && <ContentTab node={node} def={def} />}
            {tab === 'design' && <DesignTab node={node} def={def} />}
            {tab === 'advanced' && <AdvancedTab node={node} def={def} />}
          </>
        )}
      </div>
    </aside>
  );
}

/** A Full / Wide section inside another element can only be as wide as that element: say so, and offer to move it out. */
function NestedWidthNotice({ node }) {
  const tree = useStore((s) => s.tree);
  const width = node.content?.width || 'boxed';
  if (width === 'boxed') return null;
  const path = pathTo(tree, node.id);
  if (path.length < 2) return null;
  const top = path[0];
  const topIndex = tree.findIndex((n) => n.id === top.id);
  const defs = getDefs();
  const parent = path[path.length - 2];
  const pname = parent.label || defs[parent.type]?.name || parent.type;
  return (
    <div className="flx-notice flx-notice--warn">
      This section is inside a <strong>{pname}</strong>, so it can only be as wide as that {pname}'s container. To go edge to edge,
      move it to the top level of the page (or drag it there in Structure).
      <div style={{ marginTop: 8 }}>
        <button type="button" className="flx-btn-ui" onClick={() => S.move(node.id, null, topIndex + 1)}>
          Move to top level
        </button>
      </div>
    </div>
  );
}

function ContentTab({ node, def }) {
  const c = node.content || {};
  const controls = Hook.process('inspector:controls', def.controls || [], node);
  return (
    <div className="flx-pad">
      {node.type === 'section' && <NestedWidthNotice node={node} />}
      {controls.map((ctl, i) => (ctl.show && !ctl.show(c) ? null : <Control key={(ctl.name || 'x') + i} control={ctl} value={c[ctl.name]} values={c} onChange={(v) => {
              S.setContent(node.id, ctl.name, v);
              if (typeof def.onChange === 'function') {
                const before = { ...c, [ctl.name]: v };
                const after = def.onChange(before, ctl.name) || before;
                Object.keys(after).forEach((k) => after[k] !== before[k] && S.setContent(node.id, k, after[k]));
              }
            }} />))}
      {def.childTemplate && (
        <button
          type="button"
          className="flx-add-btn"
          onClick={() => {
            const child = def.childTemplate();
            S.insert(child, node.id, (node.children || []).length);
          }}
        >
          <Icon name="plus" size={13} /> Add {def.childName || 'item'}
        </button>
      )}
      {!controls.length && !def.childTemplate && <div className="flx-notice">This element has no content settings. Style it in the Design tab.</div>}
    </div>
  );
}

function DesignTab({ node, def }) {
  const bp = useStore((s) => s.bp);
  const target = useStore((s) => s.designTarget);
  const st = useStore((s) => s.designState);
  const [open, setOpen] = useState(() => {
    try {
      return JSON.parse(localStorage.getItem('flx-open-groups') || '["layout","spacing","typography"]');
    } catch {
      return ['layout'];
    }
  });
  const toggle = (k) => {
    const n = open.includes(k) ? open.filter((x) => x !== k) : [...open, k];
    setOpen(n);
    try {
      localStorage.setItem('flx-open-groups', JSON.stringify(n));
    } catch {}
  };
  const targets = [{ key: 'root', label: def.name || 'Element' }, ...(def.targets || [])];
  const tk = targets.some((t) => t.key === target) ? target : 'root';
  const tStyle = node.style?.[tk] || {};
  const key = st === 'hover' ? 'hover' : bp;
  const vals = tStyle[key] || {};
  const inherited = st === 'hover' ? { ...(tStyle.desktop || {}) } : bp === 'desktop' ? {} : bp === 'tablet' ? { ...(tStyle.desktop || {}) } : { ...(tStyle.desktop || {}), ...(tStyle.tablet || {}) };
  const effective = { ...inherited, ...vals };
  const tgtGroups = targets.find((t) => t.key === tk)?.groups;
  const groups = designGroups().filter((g) => !tgtGroups || tgtGroups.includes(g.key));
  const bpInfo = BREAKPOINTS.find((b) => b.key === bp);
  const set = (prop, v) => S.setStyle(node.id, tk, key, prop, v);
  const countSet = (g) => g.fields.filter((f) => vals[f.prop] !== undefined && !(g.key === 'size' && QUICK_PROPS.includes(f.prop))).length;

  return (
    <div>
      <div className="flx-design-bar">
        {targets.length > 1 ? (
          <select className="flx-input" value={tk} onChange={(e) => S.setState({ designTarget: e.target.value })}>
            {targets.map((t) => (
              <option key={t.key} value={t.key}>
                {t.key === 'root' ? `◆ ${t.label} (whole element)` : t.label}
              </option>
            ))}
          </select>
        ) : (
          <div className="flx-design-bar__name">{def.name}</div>
        )}
        <div className="flx-seg flx-seg--sm">
          <button type="button" className={st === 'normal' ? 'is-active' : ''} onClick={() => S.setState({ designState: 'normal' })}>
            Normal
          </button>
          <button type="button" className={st === 'hover' ? 'is-active' : ''} onClick={() => S.setState({ designState: 'hover' })}>
            Hover
          </button>
        </div>
      </div>
      <div className="flx-design-note">
        <Icon name={st === 'hover' ? 'mouse-pointer-2' : bpInfo.icon} size={13} />
        {st === 'hover' ? 'Editing the hover state' : bp === 'desktop' ? 'Editing all devices (desktop & up)' : `Editing ${bpInfo.label.toLowerCase()} only — empty fields inherit`}
      </div>
      <QuickSize node={node} def={def} tk={tk} styleKey={key} />
      {groups.map((g) => (
        <div key={g.key} className={`flx-group ${open.includes(g.key) ? 'is-open' : ''}`}>
          <button type="button" className="flx-group__head" onClick={() => toggle(g.key)}>
            <Icon name={g.icon} size={14} />
            <span className="flx-group__label">{g.label}</span>
            {countSet(g) > 0 && <span className="flx-dot" title="Has values" />}
            <Icon name={open.includes(g.key) ? 'chevron-up' : 'chevron-down'} size={14} />
          </button>
          {open.includes(g.key) && (
            <div className="flx-group__body">
              {g.fields.map((f) => {
                if (f.show && !f.show(effective)) return null;
                if (g.key === 'size' && QUICK_PROPS.includes(f.prop)) return null; // shown in the bar at the top
                return (
                  <DesignField
                    key={f.prop}
                    f={f}
                    value={vals[f.prop]}
                    placeholder={inherited[f.prop]}
                    onChange={(v) => set(f.prop, v)}
                    responsive={bp !== 'desktop' && st !== 'hover' && vals[f.prop] !== undefined}
                  />
                );
              })}
            </div>
          )}
        </div>
      ))}
    </div>
  );
}

/**
 * Width, height, max width and alignment at the top of every element's Design tab (the same values as
 * Design → Size / Spacing). Elements can point them at a part with `sizeTarget` (the Image element sizes its <img>).
 */
const QUICK_PROPS = ['width', 'height', 'maxWidth'];

function QuickSize({ node, def, tk, styleKey }) {
  const target = tk === 'root' && def.sizeTarget ? def.sizeTarget : tk;
  const tStyle = node.style?.[target] || {};
  const bp = styleKey;
  const inherited = bp === 'hover' ? { ...(tStyle.desktop || {}) } : bp === 'desktop' ? {} : bp === 'tablet' ? { ...(tStyle.desktop || {}) } : { ...(tStyle.desktop || {}), ...(tStyle.tablet || {}) };
  const vals = tStyle[bp] || {};
  const eff = { ...inherited, ...vals };
  const set = (prop, v) => S.setStyle(node.id, target, bp, prop, v);
  const setHeight = (v) => {
    set('height', v);
    if (v && target === 'img' && !eff.objectFit) set('objectFit', 'cover'); // a fixed-height photo is cropped, not squashed
  };
  // Align: elements whose visible part sits inside a wrapper (Button) are placed with flex on the wrapper;
  // others with auto margins. "Full" makes the sized part fill the width.
  const contentMode = def.alignMode === 'content' && tk === 'root';
  const rootStyle = node.style?.root || {};
  const rootEff = bp === 'hover' ? { ...(rootStyle.desktop || {}) } : { ...(rootStyle.desktop || {}), ...(bp !== 'desktop' ? rootStyle.tablet || {} : {}), ...(bp === 'mobile' ? rootStyle.mobile || {} : {}) };
  const fullToggle = def.fullProp && tk === 'root' && !!node.content?.[def.fullProp]; // e.g. Button → Content → Full width
  const full = eff.width === '100%' || fullToggle;
  const m = eff.margin && typeof eff.margin === 'object' ? eff.margin : {};
  const align = full
    ? 'full'
    : contentMode
      ? { 'flex-start': 'left', center: 'center', 'flex-end': 'right' }[rootEff.display === 'flex' ? rootEff.justifyContent : ''] || ''
      : target === tk && ['left', 'center', 'right'].includes(eff.textAlign)
        ? eff.textAlign
        : m.left === 'auto' && m.right === 'auto' ? 'center' : m.left === 'auto' ? 'right' : m.right === 'auto' ? 'left' : '';
  const setAlign = (a) => {
    if (fullToggle && a !== 'full') S.setContent(node.id, def.fullProp, false);
    if (a === 'full' || eff.width === '100%') set('width', a === 'full' ? '100%' : '');
    if (a === 'full') return;
    if (contentMode) {
      S.setStyle(node.id, 'root', bp, 'display', a ? 'flex' : '');
      S.setStyle(node.id, 'root', bp, 'justifyContent', a ? { left: 'flex-start', center: 'center', right: 'flex-end' }[a] : '');
      S.setStyle(node.id, 'root', bp, 'flexDirection', a ? 'row' : ''); // a column direction would stretch the button
      return;
    }
    const cur = vals.margin && typeof vals.margin === 'object' ? vals.margin : {};
    const placeBox = (v) => {
      const sides = v === 'center' ? { left: 'auto', right: 'auto' } : v === 'right' ? { left: 'auto', right: '0' } : v === 'left' ? { left: '0', right: 'auto' } : { left: '', right: '' };
      set('margin', { ...cur, ...sides });
    };
    if (target === tk) {
      // Most elements: align their content (text, icons, stars, items — see --flx-align), and when the element
      // has its own width, also place the element itself.
      set('textAlign', a || '');
      const boxed = (eff.width && !['100%', 'auto'].includes(String(eff.width))) || eff.maxWidth;
      if (boxed || cur.left === 'auto' || cur.right === 'auto') placeBox(a);
      return;
    }
    const sides = a === 'center' ? { left: 'auto', right: 'auto' } : a === 'right' ? { left: 'auto', right: '0' } : a === 'left' ? { left: '0', right: 'auto' } : { left: '', right: '' };
    set('margin', { ...cur, ...sides });
    if (target === 'img' && a && eff.display !== 'block') set('display', 'block');
  };
  const field = (label, prop, onChange = (v) => set(prop, v)) => (
    <label className="flx-qs__f">
      <span>{label}</span>
      <UnitInput value={vals[prop]} onChange={onChange} placeholder={inherited[prop] !== undefined ? String(inherited[prop]) : 'auto'} unit />
    </label>
  );
  return (
    <div className="flx-qs">
      <div className="flx-qs__row">
        {field('Width', 'width')}
        {field('Height', 'height', setHeight)}
        {field('Max width', 'maxWidth')}
      </div>
      <div className="flx-qs__row flx-qs__row--align">
        <span className="flx-qs__lbl">Align</span>
        <div className="flx-seg flx-seg--sm">
          {[['left', 'align-left', 'Left'], ['center', 'align-center', 'Center'], ['right', 'align-right', 'Right'], ['full', 'align-justify', 'Full width']].map(([a, ic, t]) => (
            <button key={a} type="button" title={t} className={align === a ? 'is-active' : ''} onClick={() => setAlign(align === a ? '' : a)}>
              <Icon name={ic} size={13} />
            </button>
          ))}
        </div>
        <span className="flx-qs__hint">{target !== tk ? 'Sizes the ' + (def.sizeLabel || 'inner part') : 'e.g. 100%, 480px, 50vw'}</span>
      </div>
    </div>
  );
}

function DesignField({ f, value, placeholder, onChange, responsive }) {
  const ph = typeof placeholder === 'object' ? placeholder : placeholder !== undefined ? String(placeholder) : f.placeholder || '';
  let input;
  switch (f.type) {
    case 'color':
      input = <ColorInput value={value} onChange={onChange} placeholder={typeof ph === 'string' ? ph : ''} />;
      break;
    case 'box':
      input = <BoxInput value={value} onChange={onChange} placeholder={ph} />;
      break;
    case 'font':
      input = <FontInput value={value} onChange={onChange} placeholder={ph} />;
      break;
    case 'shadow':
      input = <ShadowInput value={value} onChange={onChange} />;
      break;
    case 'gradient':
      input = <GradientInput value={value} onChange={onChange} />;
      break;
    case 'image':
      input = <ImageInput value={value} onChange={onChange} dynamic />;
      break;
    case 'select':
      input = (
        <select className="flx-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
          {f.options.map((o) => (
            <option key={o.value} value={o.value}>
              {o.value === '' && ph ? `${o.label} (${ph})` : o.label}
            </option>
          ))}
        </select>
      );
      break;
    case 'buttons':
      input = (
        <div className="flx-seg">
          {f.options.map((o) => (
            <button type="button" key={o.value} title={o.label} className={value === o.value ? 'is-active' : !value && ph === o.value ? 'is-inherited' : ''} onClick={() => onChange(value === o.value ? '' : o.value)}>
              {o.icon ? <Icon name={o.icon} size={14} /> : o.label}
            </button>
          ))}
        </div>
      );
      break;
    case 'range':
      input = (
        <div className="flx-range">
          <input type="range" min={f.min} max={f.max} step={f.step} value={value ?? ph ?? f.max} onChange={(e) => onChange(e.target.value)} />
          <TextInput value={value} onChange={onChange} placeholder={ph} className="flx-range__num" />
        </div>
      );
      break;
    case 'radius':
      input = <UnitField value={value} onChange={onChange} placeholder={ph || '8'} />;
      break;
    case 'number':
      input = <TextInput type="number" value={value} onChange={onChange} placeholder={ph} min={f.min} max={f.max} />;
      break;
    default:
      input = <UnitInput value={value} onChange={onChange} placeholder={ph} unit={f.type === 'unit'} />;
  }
  return (
    <Field
      className={f.half ? 'flx-field--half' : ''}
      label={
        <>
          {f.label}
          {responsive && <span className="flx-resp-dot" title="Set for this device" />}
        </>
      }
      help={f.help}
      actions={
        value !== undefined && value !== '' ? (
          <button type="button" className="flx-mini flx-reset" title="Reset" onClick={() => onChange('')}>
            <Icon name="rotate-ccw" size={11} />
          </button>
        ) : null
      }
    >
      {input}
    </Field>
  );
}

/** Text input with ↑/↓ arrow key stepping for numbers with units. */
function UnitInput({ value, onChange, placeholder, unit }) {
  if (!unit) return <TextInput value={value} onChange={onChange} placeholder={placeholder} />;
  return <UnitField value={value} onChange={onChange} placeholder={placeholder} />;
}

function AdvancedTab({ node }) {
  const a = node.advanced || {};
  const set = (k, v) => S.setAdvanced(node.id, k, v);
  const hide = a.hideOn || {};
  return (
    <div className="flx-pad">
      <Field label="CSS ID" help="Used for anchor links (#id) and custom code.">
        <TextInput value={a.cssId} onChange={(v) => set('cssId', v.replace(/[^\w-]/g, ''))} placeholder="my-section" />
      </Field>
      <Field label="CSS classes">
        <TextInput value={a.cssClasses} onChange={(v) => set('cssClasses', v)} placeholder="class-one class-two" />
      </Field>
      <Field label="Hide on" help="Hidden on the site at those screen sizes (desktop ≥1025px, tablet 768–1024px, mobile ≤767px). In the editor it stays faded so you can still edit it.">
        <div className="flx-seg">
          {BREAKPOINTS.map((b) => (
            <button type="button" key={b.key} className={hide[b.key] ? 'is-active' : ''} title={b.label} onClick={() => set('hideOn', { ...hide, [b.key]: !hide[b.key] })}>
              <Icon name={b.icon} size={14} /> {b.label}
            </button>
          ))}
        </div>
      </Field>
      <div className="flx-ctl-heading">Entrance animation</div>
      <Field label="Animation">
        <select className="flx-input" value={a.animation || 'none'} onChange={(e) => {
            set('animation', e.target.value);
            if (e.target.value !== 'none')
              setTimeout(() => {
                const el = canvas.doc?.querySelector(`[data-flx-id="${node.id}"]`);
                if (!el) return;
                el.classList.add('is-previewing');
                setTimeout(() => el.classList.remove('is-previewing'), 800);
              }, 120);
          }}>
          {ANIMATIONS.map((x) => (
            <option key={x} value={x}>
              {x === 'none' ? 'None' : x.replace('-', ' ')}
            </option>
          ))}
        </select>
      </Field>
      {a.animation && a.animation !== 'none' && (
        <div className="flx-row">
          <Field label="Duration (ms)" className="flx-field--half">
            <TextInput type="number" value={a.animDuration} onChange={(v) => set('animDuration', v)} placeholder="700" />
          </Field>
          <Field label="Delay (ms)" className="flx-field--half">
            <TextInput type="number" value={a.animDelay} onChange={(v) => set('animDelay', v)} placeholder="0" />
          </Field>
        </div>
      )}
      <div className="flx-ctl-heading">Hover animation</div>
      <div className="flx-row">
        <Field label="On hover" className="flx-field--half">
          <select className="flx-input" value={a.hoverAnim || 'none'} onChange={(e) => set('hoverAnim', e.target.value)}>
            {HOVER_ANIMS.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </Field>
        {a.hoverAnim && a.hoverAnim !== 'none' && (
          <Field label="Speed (ms)" className="flx-field--half">
            <TextInput type="number" value={a.hoverDuration} onChange={(v) => set('hoverDuration', v)} placeholder="300" />
          </Field>
        )}
      </div>
      <div className="flx-ctl-heading">Loop animation</div>
      <div className="flx-row">
        <Field label="Repeat forever" className="flx-field--half">
          <select className="flx-input" value={a.loopAnim || 'none'} onChange={(e) => set('loopAnim', e.target.value)}>
            {LOOP_ANIMS.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </Field>
        {a.loopAnim && a.loopAnim !== 'none' && (
          <Field label="One cycle (ms)" className="flx-field--half">
            <TextInput type="number" value={a.loopDuration} onChange={(v) => set('loopDuration', v)} placeholder="2000" />
          </Field>
        )}
      </div>
      <div className="flx-ctl-heading">Scroll effect</div>
      <div className="flx-row">
        <Field label="While scrolling" className="flx-field--half">
          <select className="flx-input" value={a.scrollFx || 'none'} onChange={(e) => set('scrollFx', e.target.value)}>
            {SCROLL_FX.map(([v, l]) => (
              <option key={v} value={v}>
                {l}
              </option>
            ))}
          </select>
        </Field>
        {a.scrollFx && a.scrollFx !== 'none' && (
          <Field label="Strength (1–10)" className="flx-field--half">
            <TextInput type="number" value={a.scrollSpeed} onChange={(v) => set('scrollSpeed', v)} placeholder="5" min="1" max="10" />
          </Field>
        )}
      </div>
      {a.scrollFx && a.scrollFx !== 'none' && <div className="flx-muted-small">Scroll effects play on the live site. Visitors who ask their device for reduced motion don't get them.</div>}
      <div className="flx-ctl-heading">Display conditions</div>
      {isPro() ? <ElementConditions value={a.conditions} onChange={(v) => set('conditions', v)} /> : <ProNotice feature="Display conditions">Show or hide elements by page, user, date, device and more.</ProNotice>}
      <div className="flx-ctl-heading">HTML attributes</div>
      <Control
        control={{ type: 'repeater', titleField: 'name', fields: [{ name: 'name', label: 'Name', type: 'text' }, { name: 'value', label: 'Value', type: 'text', dynamic: true }], newItem: () => ({ name: 'data-x', value: '' }) }}
        value={a.attributes}
        onChange={(v) => set('attributes', v)}
      />
      <div className="flx-ctl-heading">Custom CSS</div>
      <Field help="Use %%SELECTOR%% (or &) for this element, e.g. %%SELECTOR%%:hover { … }">
        <TextInput multiline mono rows={6} value={a.customCss} onChange={(v) => set('customCss', v)} placeholder={'%%SELECTOR%% {\n  \n}'} />
      </Field>
      <div className="flx-muted-small">Element ID: flx-n-{node.id}</div>
    </div>
  );
}

export function ConditionRule({ rule, onChange, onRemove }) {
  const types = S.config().conditionTypes || {};
  const t = types[rule.type] || {};
  const groups = {};
  Object.entries(types).forEach(([k, v]) => (groups[v.group || 'Other'] ||= []).push([k, v]));
  return (
    <div className="flx-cond">
      <div className="flx-row">
        <select className="flx-input" value={rule.op || 'is'} onChange={(e) => onChange({ ...rule, op: e.target.value })} style={{ width: 70, flex: 'none' }}>
          <option value="is">is</option>
          <option value="not">not</option>
        </select>
        <select className="flx-input" value={rule.type} onChange={(e) => onChange({ ...rule, type: e.target.value, value: '' })}>
          {Object.entries(groups).map(([g, list]) => (
            <optgroup key={g} label={g}>
              {list.map(([k, v]) => (
                <option key={k} value={k}>
                  {v.label}
                </option>
              ))}
            </optgroup>
          ))}
        </select>
        <button type="button" className="flx-mini" onClick={onRemove} title="Remove">
          <Icon name="trash-2" size={12} />
        </button>
      </div>
      {t.value && t.value !== 'none' && (
        <div className="flx-row">
          {t.value === 'entry_type' || t.value === 'entry_type_any' ? (
            <select className="flx-input" value={rule.value || ''} onChange={(e) => onChange({ ...rule, value: e.target.value })}>
              {t.value === 'entry_type_any' && <option value="">Any type</option>}
              {Object.entries(S.config().entryTypes || {}).map(([k, l]) => (
                <option key={k} value={k}>
                  {l}
                </option>
              ))}
            </select>
          ) : (
            <>
              <TextInput value={rule.value} onChange={(v) => onChange({ ...rule, value: v })} placeholder={t.placeholder || 'Value'} />
              {t.value === 'entry' && (
                <button type="button" className="flx-mini" title="Pick" onClick={() => S.openModal({ type: 'entry', onPick: (e) => onChange({ ...rule, value: [rule.value, e.id].filter(Boolean).join(',') }) })}>
                  <Icon name="search" size={12} />
                </button>
              )}
            </>
          )}
        </div>
      )}
    </div>
  );
}

export function RuleList({ rules, onChange, addLabel = 'Add condition', defaultType = 'logged_in' }) {
  const list = rules || [];
  return (
    <div className="flx-conds">
      {list.map((r, i) => (
        <ConditionRule key={i} rule={r} onChange={(x) => onChange(list.map((y, j) => (j === i ? x : y)))} onRemove={() => onChange(list.filter((_, j) => j !== i))} />
      ))}
      <button type="button" className="flx-add-btn" onClick={() => onChange([...list, { type: defaultType, op: 'is', value: '' }])}>
        <Icon name="plus" size={13} /> {addLabel}
      </button>
    </div>
  );
}

function ElementConditions({ value, onChange }) {
  const v = value || { match: 'all', rules: [] };
  return (
    <div>
      {(v.rules || []).length > 1 && (
        <div className="flx-seg flx-seg--sm" style={{ marginBottom: 8 }}>
          <button type="button" className={v.match !== 'any' ? 'is-active' : ''} onClick={() => onChange({ ...v, match: 'all' })}>
            Match all
          </button>
          <button type="button" className={v.match === 'any' ? 'is-active' : ''} onClick={() => onChange({ ...v, match: 'any' })}>
            Match any
          </button>
        </div>
      )}
      <RuleList rules={v.rules} onChange={(rules) => onChange({ ...v, rules })} addLabel="Show only when…" />
      {(v.rules || []).length > 0 && <div className="flx-field__help">Conditions are checked on the live site; the builder always shows the element.</div>}
    </div>
  );
}
