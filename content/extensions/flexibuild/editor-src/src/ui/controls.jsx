/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { normalizeOptions } from '../elements/index.js';
import React, { useEffect, useRef, useState } from 'react';
import Icon from './Icon.jsx';
import { useStore, openModal, getState } from '../store.js';
import { GOOGLE_FONTS, SYSTEM_FONTS, SHADOW_PRESETS } from '../design.js';
import { Hook } from '../hooks.js';
import { uid, clone } from '../utils.js';
import { isPro, proInfo } from '../pro.js';

/** Inline "this needs Pro" box. */
export function ProNotice({ feature, children }) {
  const p = proInfo();
  return (
    <div className="flx-pro-note">
      <div className="flx-pro-note__head"><em className="flx-pro-tag">PRO</em> {feature} {/s$/.test(feature) ? 'are' : 'is'} part of FlexiBuild Pro</div>
      {children && <p>{children}</p>}
      <div className="flx-pro-note__actions">
        <a className="flx-btn-ui flx-btn-ui--primary" href={p.buyUrl} target="_blank" rel="noopener">Get Pro</a>
        <a className="flx-btn-ui" href={p.licenseUrl} target="_blank" rel="noopener">Enter license key</a>
      </div>
    </div>
  );
}

const custom = {};
/** Register a custom control type: FlexiBuild.registerControl('my-type', Component) */
export function registerControl(type, Component) {
  custom[type] = Component;
}

const cfg = () => window.FLX_CONFIG || {};

export function Field({ label, children, help, actions, inline, className = '' }) {
  return (
    <div className={`flx-field ${inline ? 'flx-field--inline' : ''} ${className}`}>
      {(label || actions) && (
        <div className="flx-field__head">
          {label && <label className="flx-field__label">{label}</label>}
          {actions && <div className="flx-field__actions">{actions}</div>}
        </div>
      )}
      <div className="flx-field__body">{children}</div>
      {help && <div className="flx-field__help">{help}</div>}
    </div>
  );
}

/** Text input that keeps local state while typing. */
/**
 * ↑/↓ on a size field: change the number and keep the unit ("16px" → "17px").
 * Shift = ×10, Alt = ÷10. Unit-less decimals (line height 1.65) and em/rem step by 0.1, font weights by 100.
 * An empty field starts from its placeholder. Returns null when the value isn't a number.
 */
export function stepValue(current, placeholder, dir, e) {
  const re = /^(-?(?:\d+(?:\.\d+)?|\.\d+))\s*([a-z%]*)$/i;
  const cur = String(current ?? '').trim();
  const m = re.exec(cur) || (cur === '' ? re.exec(String(placeholder ?? '').trim()) || ['', '0', ''] : null);
  if (!m) return null;
  const num = parseFloat(m[1]);
  const unit = m[2] || '';
  let step = 1;
  if (!unit && /^\d{3}$/.test(m[1]) && num % 100 === 0 && num >= 100 && num <= 900) step = 100;
  else if ((!unit && m[1].includes('.')) || unit === 'em' || unit === 'rem') step = 0.1;
  if (e.shiftKey) step *= 10;
  if (e.altKey) step /= 10;
  let next = Math.round((num + dir * step) * 1000) / 1000;
  if (step === 100) next = Math.min(900, Math.max(100, next));
  return String(next) + unit;
}

export function TextInput({ value, onChange, placeholder, type = 'text', className = '', multiline, rows = 3, mono, onBlur, onKeyDown, ...rest }) {
  const [v, setV] = useState(value ?? '');
  const focused = useRef(false);
  useEffect(() => {
    if (!focused.current) setV(value ?? '');
  }, [value]);
  const props = {
    className: `flx-input ${mono ? 'flx-input--mono' : ''} ${className}`,
    value: v,
    placeholder,
    onFocus: () => (focused.current = true),
    onBlur: (e) => {
      focused.current = false;
      onBlur?.(e);
    },
    onChange: (e) => {
      setV(e.target.value);
      onChange(e.target.value);
    },
    onKeyDown: (e) => {
      onKeyDown?.(e);
      if (e.defaultPrevented || multiline || type !== 'text' || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return;
      const next = stepValue(e.currentTarget.value, placeholder, e.key === 'ArrowUp' ? 1 : -1, e);
      if (next === null) return;
      e.preventDefault();
      setV(next);
      onChange(next);
    },
    spellCheck: mono ? false : undefined,
    ...rest,
  };

  return multiline ? <textarea rows={rows} {...props} /> : <input type={type} {...props} />;
}

// ------------------------------------------------------------------ dynamic data

/** A value that is nothing but one dynamic-data token, e.g. "{{entryfield.subtitle|Untitled}}". */
const PURE_TOKEN = /^\s*\{\{\s*([a-z][a-z0-9_]*(?:\.[A-Za-z0-9_\-]+)*)(?:\s*:\s*([^|}]+?))?(?:\s*\|\s*([^}]*?))?\s*\}\}\s*$/;
export const isPureToken = (v) => typeof v === 'string' && PURE_TOKEN.test(v);
const buildToken = (key, arg, fb) => `{{${key}${arg ? ':' + arg : ''}${fb ? '|' + fb : ''}}}`;
/** Control types that can take their value from dynamic data. */
const DYNAMIC_TYPES = ['text', 'textarea', 'richtext', 'image', 'link', 'date', 'datetime', undefined, ''];

/** Shown instead of the input when a field gets its value from dynamic data. */
export function DynamicChip({ value, onChange, kind }) {
  const m = PURE_TOKEN.exec(value || '') || [];
  const [, key = '', arg = '', fb = ''] = m;
  const t = (cfg().tokens || []).find((x) => x.token === key);
  const name = t ? t.label : key.split('.').slice(-1)[0].replace(/_/g, ' ');
  const group = t ? t.group : key.split('.')[0];
  return (
    <div className="flx-dynchip" title={value}>
      <div className="flx-dynchip__main">
        <span className="flx-dynchip__icon"><Icon name="database" size={13} /></span>
        <span className="flx-dynchip__text">
          <small>{group}</small>
          <b>{name}</b>
        </span>
        <DynamicButton kind={kind} replace onPick={onChange} />
        <button type="button" className="flx-mini" title="Stop using dynamic data" onClick={() => onChange('')}>
          <Icon name="x" size={13} />
        </button>
      </div>
      <input className="flx-dynchip__fb" placeholder="Fallback when empty" value={fb} onChange={(e) => onChange(buildToken(key, arg, e.target.value.replace(/[{}|]/g, '')))} />
    </div>
  );
}

function DynamicButton({ onPick, kind, replace }) {
  const all = cfg().tokens || [];
  const [open, setOpen] = useState(false);
  const [q, setQ] = useState('');
  // Image fields offer image tokens first; everything else can still be picked.
  const tokens = kind === 'image' ? [...all.filter((t) => t.kind === 'image' || /image|logo/.test(t.token)), ...all.filter((t) => !(t.kind === 'image' || /image|logo/.test(t.token)))] : all;
  const ql = q.trim().toLowerCase();
  const groups = {};
  tokens.filter((t) => !ql || (t.label + ' ' + t.token + ' ' + t.group).toLowerCase().includes(ql)).forEach((t) => (groups[t.group] ||= []).push(t));
  return (
    <span className="flx-dyn">
      <button type="button" className="flx-mini" title={isPro() ? 'Insert dynamic data' : 'Dynamic data — FlexiBuild Pro'} onClick={() => (isPro() ? setOpen(!open) : openModal({ type: 'pro', feature: 'Dynamic data' }))}>
        <Icon name={replace ? 'repeat' : 'database'} size={13} />
      </button>
      {open && (
        <div className="flx-pop flx-dyn__menu" onMouseLeave={() => setOpen(false)}>
          <div className="flx-dyn__search">
            <input autoFocus placeholder="Search fields…" value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => e.key === 'Escape' && setOpen(false)} />
          </div>
          {!Object.keys(groups).length && <div className="flx-pop__group">No matching fields</div>}
          {Object.entries(groups).map(([g, list]) => (
            <div key={g}>
              <div className="flx-pop__group">{g}</div>
              {list.map((t) => (
                <button
                  type="button"
                  key={t.token}
                  className="flx-pop__item"
                  onClick={() => {
                    let tok = t.token;
                    if (tok.includes('KEY')) {
                      const k = prompt('Field name / key', '');
                      if (!k) return;
                      tok = tok.replace('KEY', k.replace(/[^\w-]/g, ''));
                    }
                    onPick(`{{${tok}}}`);
                    setOpen(false);
                    setQ('');
                  }}
                >
                  {t.label}
                  <code>{t.token}</code>
                </button>
              ))}
            </div>
          ))}
        </div>
      )}
    </span>
  );
}

// ------------------------------------------------------------------ colour

export function resolveColor(v) {
  const m = String(v || '').match(/^var\(--flx-color-([\w-]+)\)$/);
  if (!m) return v;
  return (getState().globals.colors || []).find((c) => c.id === m[1])?.value || '#000';
}

export function ColorInput({ value, onChange, placeholder }) {
  const colors = useStore((s) => s.globals.colors) || [];
  const [open, setOpen] = useState(false);
  const shown = resolveColor(value || placeholder);
  const isVar = /^var\(--flx-color-/.test(value || '');
  const varName = isVar && colors.find((c) => `var(--flx-color-${c.id})` === value)?.name;
  const hex = /^#[0-9a-f]{6}$/i.test(shown) ? shown : '#000000';
  return (
    <div className="flx-color">
      <button type="button" className="flx-color__swatch" style={{ '--c': shown || 'transparent' }} onClick={() => setOpen(!open)} title="Pick colour" />
      {isVar ? (
        <div className="flx-input flx-color__var" onClick={() => setOpen(true)}>
          <Icon name="palette" size={12} /> {varName || value}
        </div>
      ) : (
        <TextInput value={value} onChange={onChange} placeholder={placeholder || 'none'} />
      )}
      {value ? (
        <button type="button" className="flx-mini" onClick={() => onChange('')} title="Clear">
          <Icon name="x" size={12} />
        </button>
      ) : null}
      {open && (
        <div className="flx-pop flx-color__pop" onMouseLeave={() => setOpen(false)}>
          <div className="flx-pop__group">Global colours</div>
          <div className="flx-color__grid">
            {colors.map((c) => (
              <button type="button" key={c.id} title={c.name} className={`flx-color__chip ${value === `var(--flx-color-${c.id})` ? 'is-active' : ''}`} style={{ '--c': c.value }} onClick={() => (onChange(`var(--flx-color-${c.id})`), setOpen(false))} />
            ))}
          </div>
          <div className="flx-pop__group">Custom</div>
          <div className="flx-color__custom">
            <input type="color" value={hex} onChange={(e) => onChange(e.target.value)} />
            <TextInput value={isVar ? '' : value} onChange={onChange} placeholder="#hex, rgba(), transparent" />
          </div>
          <div className="flx-color__quick">
            {['transparent', '#ffffff', '#000000', 'rgba(0,0,0,.5)', 'rgba(255,255,255,.8)'].map((q) => (
              <button type="button" key={q} className="flx-color__chip" style={{ '--c': q }} title={q} onClick={() => onChange(q)} />
            ))}
          </div>
        </div>
      )}
    </div>
  );
}

// ------------------------------------------------------------------ media / icon / link

export function ImageInput({ value, onChange, dynamic }) {
  const isToken = /\{\{/.test(value || '');
  return (
    <div className="flx-image-input">
      <div className="flx-image-input__preview" onClick={() => openModal({ type: 'media', onPick: (item) => onChange(item.url) })} style={value && !isToken ? { backgroundImage: `url("${value}")` } : (cfg().previewValues || {})[(PURE_TOKEN.exec(value || '') || [])[1]] ? { backgroundImage: `url("${cfg().previewValues[PURE_TOKEN.exec(value)[1]]}")` } : {}}>
        {!value && (
          <span>
            <Icon name="image" /> Choose image
          </span>
        )}
        {isToken && <code>{value}</code>}
      </div>
      {isPureToken(value) ? (
        <DynamicChip value={value} onChange={onChange} kind="image" />
      ) : (
      <div className="flx-row">
        <TextInput value={value} onChange={onChange} placeholder="https://… or pick" />
        {dynamic && <DynamicButton kind="image" onPick={(t) => onChange(t)} />}
        {value && (
          <button type="button" className="flx-mini" onClick={() => onChange('')} title="Remove">
            <Icon name="trash-2" size={13} />
          </button>
        )}
      </div>
      )}
    </div>
  );
}

export function IconInput({ value, onChange }) {
  return (
    <div className="flx-row">
      <button type="button" className="flx-icon-input" onClick={() => openModal({ type: 'icon', onPick: onChange, value })}>
        {value ? <Icon name={value} size={18} /> : <Icon name="plus" />}
        <span>{value || 'Choose icon'}</span>
      </button>
      {value && (
        <button type="button" className="flx-mini" onClick={() => onChange('')} title="Remove icon">
          <Icon name="x" size={12} />
        </button>
      )}
    </div>
  );
}

export function LinkInput({ value, onChange, dynamic = true }) {
  const v = value && typeof value === 'object' ? value : { url: value || '' };
  const set = (k, x) => onChange({ ...v, [k]: x });
  return (
    <div className="flx-link">
      {isPureToken(v.url) ? (
        <DynamicChip value={v.url} onChange={(x) => set('url', x)} kind="url" />
      ) : (
      <div className="flx-row">
        <TextInput value={v.url} onChange={(x) => set('url', x)} placeholder="https:// or /page or #id" />
        {dynamic && <DynamicButton kind="url" onPick={(t) => set('url', t)} />}
        <button type="button" className="flx-mini" title="Link to a page" onClick={() => openModal({ type: 'entry', onPick: (e) => set('url', e.url) })}>
          <Icon name="file-text" size={13} />
        </button>
      </div>
      )}
      {v.url ? (
        <div className="flx-row flx-row--checks">
          <label>
            <input type="checkbox" checked={!!v.newTab} onChange={(e) => set('newTab', e.target.checked)} /> New tab
          </label>
          <label>
            <input type="checkbox" checked={!!v.nofollow} onChange={(e) => set('nofollow', e.target.checked)} /> nofollow
          </label>
        </div>
      ) : null}
    </div>
  );
}

// ------------------------------------------------------------------ rich text

const RT_BUTTONS = [
  ['bold', 'bold', 'Bold'],
  ['italic', 'italic', 'Italic'],
  ['underline', 'underline', 'Underline'],
  ['insertUnorderedList', 'list', 'Bullets'],
  ['insertOrderedList', 'list-ordered', 'Numbers'],
  ['link', 'link', 'Add or edit link'],
  ['unlink', 'unlink', 'Remove link'],
  ['h3', 'heading', 'Subheading'],
  ['p', 'type', 'Paragraph'],
  ['removeFormat', 'eraser', 'Clear formatting'],
];

export function RichText({ value, onChange, dynamic }) {
  const ref = useRef(null);
  const focused = useRef(false);
  const [code, setCode] = useState(false);
  // Fill the editable area from the value — also when it reappears after the HTML (source) view, since it
  // mounts empty then and the value itself hasn't changed.
  useEffect(() => {
    if (ref.current && !focused.current && ref.current.innerHTML !== (value || '')) ref.current.innerHTML = value || '';
  }, [value, code]);
  const toggleCode = () => {
    if (!code && ref.current) onChange(ref.current.innerHTML); // keep anything typed but not yet saved
    focused.current = false; // the area unmounts without a blur event
    setCode(!code);
  };
  const exec = (cmd) => {
    ref.current.focus();
    if (cmd === 'link') {
      // Inside an existing link: edit its address (empty removes it). Otherwise link the selected text.
      const sel = window.getSelection();
      const node = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : null;
      const a = node && node.closest ? node.closest('a') : null;
      const inside = a && ref.current.contains(a);
      const url = prompt(inside ? 'Link address (leave empty to remove the link)' : 'Link address', inside ? a.getAttribute('href') || '' : 'https://');
      if (url === null) return;
      if (inside) {
        if (url.trim() === '') a.replaceWith(...a.childNodes);
        else a.setAttribute('href', url.trim());
      } else if (url.trim()) document.execCommand('createLink', false, url.trim());
    } else if (cmd === 'unlink') {
      // Remove the link at the cursor, or every link in the selection.
      const sel = window.getSelection();
      const node = sel && sel.anchorNode ? (sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentElement) : null;
      const a = node && node.closest ? node.closest('a') : null;
      if (sel && sel.isCollapsed && a && ref.current.contains(a)) a.replaceWith(...a.childNodes);
      else document.execCommand('unlink', false, null);
    } else if (cmd === 'h3' || cmd === 'p') document.execCommand('formatBlock', false, cmd);
    else document.execCommand(cmd, false, null);
    onChange(ref.current.innerHTML);
  };
  return (
    <div className="flx-rt">
      <div className="flx-rt__bar">
        {RT_BUTTONS.map(([cmd, icon, label]) => (
          <button type="button" key={cmd} className="flx-mini" title={label} onMouseDown={(e) => e.preventDefault()} onClick={() => exec(cmd)} disabled={code}>
            <Icon name={icon === 'eraser' ? 'x' : icon} size={13} />
          </button>
        ))}
        <span className="flx-rt__sp" />
        {dynamic && <DynamicButton onPick={(t) => (code ? onChange((value || '') + t) : (ref.current.focus(), document.execCommand('insertText', false, t), onChange(ref.current.innerHTML)))} />}
        <button type="button" className={`flx-mini ${code ? 'is-active' : ''}`} title={code ? 'Back to the visual editor' : 'Edit the HTML'} onMouseDown={(e) => e.preventDefault()} onClick={toggleCode}>
          <Icon name="code" size={13} />
        </button>
      </div>
      {code ? (
        <TextInput multiline rows={8} mono value={value} onChange={onChange} />
      ) : (
        <div
          ref={ref}
          className="flx-rt__area"
          contentEditable
          suppressContentEditableWarning
          onFocus={() => (focused.current = true)}
          onBlur={() => {
            focused.current = false;
            onChange(ref.current.innerHTML);
          }}
          onInput={() => onChange(ref.current.innerHTML)}
        />
      )}
    </div>
  );
}

// ------------------------------------------------------------------ repeater

function Repeater({ control, value, onChange }) {
  const items = Array.isArray(value) ? value : [];
  const [open, setOpen] = useState(null);
  const set = (i, item) => onChange(items.map((x, j) => (j === i ? item : x)));
  const move = (i, d) => {
    const a = [...items];
    const [x] = a.splice(i, 1);
    a.splice(i + d, 0, x);
    onChange(a);
    setOpen(i + d);
  };
  const title = (it, i) => {
    const t = it[control.titleField || 'title'] || it.label || it.text || it.title;
    return (t ? String(t).replace(/<[^>]*>/g, '').replace(/[<>]/g, '') : '') || `Item ${i + 1}`;
  };
  return (
    <div className="flx-rep">
      {items.map((it, i) => (
        <div className={`flx-rep__item ${open === i ? 'is-open' : ''}`} key={it.id || i}>
          <div className="flx-rep__head" onClick={() => setOpen(open === i ? null : i)}>
            <Icon name={open === i ? 'chevron-down' : 'chevron-right'} size={13} />
            <span className="flx-rep__title">{title(it, i)}</span>
            <span className="flx-rep__tools" onClick={(e) => e.stopPropagation()}>
              <button type="button" className="flx-mini" disabled={i === 0} onClick={() => move(i, -1)} title="Up">
                <Icon name="arrow-up" size={12} />
              </button>
              <button type="button" className="flx-mini" disabled={i === items.length - 1} onClick={() => move(i, 1)} title="Down">
                <Icon name="arrow-down" size={12} />
              </button>
              <button type="button" className="flx-mini" onClick={() => onChange([...items.slice(0, i + 1), { ...clone(it), id: uid() }, ...items.slice(i + 1)])} title="Duplicate">
                <Icon name="copy" size={12} />
              </button>
              <button type="button" className="flx-mini" onClick={() => onChange(items.filter((_, j) => j !== i))} title="Remove">
                <Icon name="trash-2" size={12} />
              </button>
            </span>
          </div>
          {open === i && (
            <div className="flx-rep__body">
              {control.fields.map((f, k) =>
                f.show && !f.show(it) ? null : <Control key={f.name || k} control={f} value={it[f.name]} values={it} onChange={(v) => set(i, { ...it, [f.name]: v })} />
              )}
            </div>
          )}
        </div>
      ))}
      <button type="button" className="flx-add-btn" onClick={() => (onChange([...items, control.newItem ? control.newItem() : { id: uid() }]), setOpen(items.length))}>
        <Icon name="plus" size={13} /> Add item
      </button>
    </div>
  );
}

// ------------------------------------------------------------------ main dispatcher

export function Control({ control: c, value, onChange, values = {} }) {
  if (c.type === 'heading') return <div className="flx-ctl-heading">{c.label}</div>;
  if (c.type === 'notice') return <div className="flx-notice">{c.text}</div>;
  if (custom[c.type]) {
    const C = custom[c.type];
    return (
      <Field label={c.label} help={c.help}>
        <C control={c} value={value} onChange={onChange} values={values} />
      </Field>
    );
  }
  const canDyn = c.dynamic !== false && (c.dynamic || DYNAMIC_TYPES.includes(c.type));
  // Picking dynamic data makes the field come from it. To mix text and data, type {{tokens}} into the text.
  const dyn = canDyn && c.type !== 'image' && c.type !== 'link' && c.type !== 'richtext' ? <DynamicButton onPick={(t) => onChange(t)} /> : null;
  if (canDyn && ['text', 'textarea', 'date', 'datetime', undefined, ''].includes(c.type) && isPureToken(value)) {
    return (
      <Field label={c.label} help={c.help}>
        <DynamicChip value={value} onChange={onChange} />
      </Field>
    );
  }
  const options = normalizeOptions(typeof c.options === 'function' ? c.options(values) : c.options);
  let input;
  switch (c.type) {
    case 'text':
    case 'unit':
      input = <TextInput value={value} onChange={onChange} placeholder={c.placeholder} />;
      break;
    case 'textarea':
      input = <TextInput multiline rows={c.rows || 3} value={value} onChange={onChange} placeholder={c.placeholder} />;
      break;
    case 'code':
      input = <TextInput multiline rows={c.rows || 10} mono value={value} onChange={onChange} placeholder={c.placeholder} />;
      break;
    case 'richtext':
      return (
        <Field label={c.label} help={c.help}>
          <RichText value={value} onChange={onChange} dynamic={canDyn} />
        </Field>
      );
    case 'number':
      input = <TextInput type="number" value={value} onChange={(v) => onChange(v === '' ? '' : Number(v))} min={c.min} max={c.max} step={c.step} placeholder={c.placeholder} />;
      break;
    case 'range':
      input = (
        <div className="flx-range">
          <input type="range" min={c.min ?? 0} max={c.max ?? 100} step={c.step ?? 1} value={value ?? c.min ?? 0} onChange={(e) => onChange(Number(e.target.value))} />
          <TextInput type="number" value={value} onChange={(v) => onChange(v === '' ? '' : Number(v))} className="flx-range__num" />
        </div>
      );
      break;
    case 'select':
      input = (
        <select className="flx-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
          {!options.some((o) => o.value === '') && value === undefined && <option value="">—</option>}
          {options.map((o) => (
            <option key={o.value} value={o.value}>
              {o.label}
            </option>
          ))}
        </select>
      );
      break;
    case 'buttons':
      input = (
        <div className="flx-seg">
          {options.map((o) => (
            <button type="button" key={o.value} title={o.label} className={String(value) === String(o.value) ? 'is-active' : ''} onClick={() => onChange(String(value) === String(o.value) && c.allowEmpty !== false && c.toggleOff ? '' : o.value)}>
              {o.icon ? <Icon name={o.icon} size={14} /> : o.label}
            </button>
          ))}
        </div>
      );
      break;
    case 'toggle':
      return (
        <label className="flx-toggle">
          <input type="checkbox" checked={!!value} onChange={(e) => onChange(e.target.checked)} />
          <span className="flx-toggle__ui" />
          <span>{c.label}</span>
        </label>
      );
    case 'color':
      input = <ColorInput value={value} onChange={onChange} />;
      break;
    case 'image':
      input = <ImageInput value={value} onChange={onChange} dynamic={canDyn} />;
      return (
        <Field label={c.label} help={c.help}>
          {input}
        </Field>
      );
    case 'icon':
      input = <IconInput value={value} onChange={onChange} />;
      break;
    case 'link':
      input = <LinkInput value={value} onChange={onChange} dynamic={canDyn} />;
      break;
    case 'repeater':
      input = <Repeater control={c} value={value} onChange={onChange} />;
      break;
    case 'date':
    case 'datetime':
      input = <TextInput type={c.type === 'date' ? 'date' : 'datetime-local'} value={value} onChange={onChange} />;
      break;
    case 'entryType':
      input = (
        <select className="flx-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
          {Object.entries(cfg().entryTypes || {}).map(([k, l]) => (
            <option key={k} value={k}>
              {l}
            </option>
          ))}
        </select>
      );
      break;
    case 'menu':
    case 'area': {
      const list = c.type === 'menu' ? cfg().menuLocations : cfg().widgetAreas;
      input = (
        <select className="flx-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
          {Object.entries(list || {}).map(([k, l]) => (
            <option key={k} value={k}>
              {l}
            </option>
          ))}
        </select>
      );
      break;
    }
    case 'popup':
    case 'block': {
      const list = c.type === 'popup' ? cfg().popups : cfg().globalBlocks;
      input = (
        <select className="flx-input" value={value ?? ''} onChange={(e) => onChange(e.target.value)}>
          <option value="">— Choose —</option>
          {(list || []).map((b) => (
            <option key={b.id} value={b.id}>
              {b.title} (#{b.id})
            </option>
          ))}
        </select>
      );
      break;
    }
    case 'columns':
      input = (
        <div className="flx-colpresets">
          {normalizeOptions(c.options).map((o) => o.value).map((p) => (
            <button type="button" key={p} className={value === p ? 'is-active' : ''} onClick={() => onChange(p)} title={p}>
              {colPreview(p)}
            </button>
          ))}
        </div>
      );
      break;
    case 'entry':
      input = (
        <button type="button" className="flx-input flx-input--btn" onClick={() => openModal({ type: 'entry', onPick: (e) => onChange(e.id) })}>
          {value ? `#${value}` : 'Choose…'}
        </button>
      );
      break;
    default:
      input = <TextInput value={value} onChange={onChange} placeholder={c.placeholder} />;
  }
  return (
    <Field label={c.label} help={c.help} actions={dyn}>
      {input}
    </Field>
  );
}

function colPreview(p) {
  const parts = { '1': [1], '50-50': [1, 1], '33-67': [1, 2], '67-33': [2, 1], '25-75': [1, 3], '75-25': [3, 1], '33-33-33': [1, 1, 1], '25-50-25': [1, 2, 1], '25x4': [1, 1, 1, 1], '20x5': [1, 1, 1, 1, 1], '16x6': [1, 1, 1, 1, 1, 1] }[p] || [1, 1];
  return (
    <span className="flx-colprev">
      {parts.map((f, i) => (
        <i key={i} style={{ flex: f }} />
      ))}
    </span>
  );
}

// ------------------------------------------------------------------ design inputs

export const UNITS = ['px', '%', 'em', 'rem', 'vw', 'vh'];
const NUM_RE = /^\s*(-?\d*\.?\d+)\s*([a-z%]*)\s*$/i;

/** "12px" → {num:'12', unit:'px'}; "auto", "calc(…)", "8px 0" → {raw}. A bare number counts as px. */
export function splitUnit(v) {
  const s = String(v ?? '').trim();
  if (s === '') return { num: '', unit: '' };
  const m = NUM_RE.exec(s);
  if (!m) return { raw: s };
  const u = (m[2] || 'px').toLowerCase();
  return UNITS.includes(u) ? { num: m[1], unit: u } : { raw: s };
}

/** What a typed value becomes with the chosen unit: "12" → "12px"; "2em", "auto", "calc(…)" stay as typed. */
const withUnit = (typed, unit) => {
  const s = String(typed ?? '').trim();
  if (s === '') return '';
  return /^-?(?:\d+(?:\.\d+)?|\.\d+)$/.test(s) ? s + (unit || 'px') : s;
};

function UnitSelect({ unit, onChange, title = 'Unit' }) {
  return (
    <select className="flx-unit__sel" value={unit} title={title} onChange={(e) => onChange(e.target.value)}>
      {!UNITS.includes(unit) && <option value={unit}>{unit || '—'}</option>}
      {UNITS.map((u) => (
        <option key={u} value={u}>
          {u}
        </option>
      ))}
    </select>
  );
}

/** One size: a number box with a unit dropdown beside it. Keywords (auto) and calc()/var() can still be typed. */
export function UnitField({ value, onChange, placeholder, defaultUnit = 'px' }) {
  const parts = splitUnit(value);
  const ph = splitUnit(placeholder);
  const [pref, setPref] = useState(parts.unit || ph.unit || defaultUnit);
  const unit = parts.unit || pref;
  const shown = parts.raw !== undefined ? parts.raw : parts.num;
  const phShown = ph.raw !== undefined ? ph.raw : ph.num !== '' && ph.unit !== unit ? ph.num + ph.unit : ph.num || (typeof placeholder === 'string' ? placeholder : '');
  return (
    <div className="flx-unit">
      <TextInput value={shown} onChange={(x) => onChange(withUnit(x, unit))} placeholder={phShown} inputMode="decimal" />
      <UnitSelect
        unit={parts.raw !== undefined ? 'px' : unit}
        onChange={(u) => {
          setPref(u);
          if (parts.num !== '') onChange(parts.num + u);
        }}
      />
    </div>
  );
}

/** Four sides with one unit dropdown for all of them, and a link button to type one value for every side. */
export function BoxInput({ value, onChange, placeholder }) {
  const v = value && typeof value === 'object' ? value : {};
  const ph = placeholder && typeof placeholder === 'object' ? placeholder : {};
  const sides = ['top', 'right', 'bottom', 'left'];
  const firstUnit = sides.map((s) => splitUnit(v[s]).unit || splitUnit(ph[s]).unit).find(Boolean);
  const [pref, setPref] = useState(firstUnit || 'px');
  const unit = firstUnit || pref;
  const [linked, setLinked] = useState(false);
  const set = (side, typed) => {
    const x = withUnit(typed, unit);
    onChange(linked ? { top: x, right: x, bottom: x, left: x } : { ...v, [side]: x });
  };
  const changeUnit = (u) => {
    setPref(u);
    const next = { ...v };
    let changed = false;
    for (const s of sides) {
      const p = splitUnit(v[s]);
      if (p.num !== '' && p.raw === undefined) {
        next[s] = p.num + u;
        changed = true;
      }
    }
    if (changed) onChange(next);
  };
  const show = (x) => {
    const p = splitUnit(x);
    return p.raw !== undefined ? p.raw : p.num !== '' && p.unit !== unit ? p.num + p.unit : p.num;
  };
  return (
    <div className="flx-box">
      {sides.map((s) => (
        <div key={s} className="flx-box__side">
          <TextInput value={show(v[s])} onChange={(x) => set(s, x)} placeholder={show(ph[s]) ?? ''} inputMode="decimal" />
          <span>{s[0].toUpperCase()}</span>
        </div>
      ))}
      <UnitSelect unit={unit} onChange={changeUnit} title="Unit for all sides" />
      <button type="button" className={`flx-mini ${linked ? 'is-active' : ''}`} title="Link all sides" onClick={() => setLinked(!linked)}>
        <Icon name="link" size={12} />
      </button>
    </div>
  );
}

export function FontInput({ value, onChange, placeholder }) {
  const fonts = Hook.process('fonts', [...GOOGLE_FONTS]);
  const custom = (useStore((s) => s.globals.customFonts) || []).filter((f) => f.family);
  return (
    <select className="flx-input" value={value || ''} onChange={(e) => onChange(e.target.value)}>
      <option value="">{placeholder ? `Inherit (${placeholder})` : 'Default'}</option>
      <optgroup label="Global">
        <option value="var(--flx-font-body)">Body font</option>
        <option value="var(--flx-font-heading)">Heading font</option>
      </optgroup>
      {custom.length > 0 && (
        <optgroup label="Uploaded fonts">
          {custom.map((f) => (
            <option key={f.family} value={f.family}>
              {f.family}
            </option>
          ))}
        </optgroup>
      )}
      <optgroup label="System">
        {SYSTEM_FONTS.map((f) => (
          <option key={f}>{f}</option>
        ))}
      </optgroup>
      <optgroup label="Google Fonts">
        {fonts.map((f) => (
          <option key={f}>{f}</option>
        ))}
      </optgroup>
    </select>
  );
}

export function ShadowInput({ value, onChange }) {
  const presets = Object.keys(SHADOW_PRESETS);
  const isPreset = !value || presets.includes(value);
  return (
    <div>
      <div className="flx-seg flx-seg--wrap">
        {['', ...presets].map((p) => (
          <button type="button" key={p || 'none'} className={(value || '') === p ? 'is-active' : ''} onClick={() => onChange(p)}>
            {p || 'Off'}
          </button>
        ))}
      </div>
      <TextInput value={isPreset ? '' : value} onChange={onChange} placeholder="Custom: 0 10px 30px rgba(0,0,0,.2)" />
    </div>
  );
}

export function GradientInput({ value, onChange }) {
  const presets = [
    'linear-gradient(135deg,var(--flx-color-primary),var(--flx-color-accent))',
    'linear-gradient(180deg,rgba(15,23,42,0) 0%,rgba(15,23,42,.85) 100%)',
    'linear-gradient(135deg,#6d5dfc 0%,#a855f7 50%,#ec4899 100%)',
    'linear-gradient(120deg,#0ea5e9,#22c55e)',
    'radial-gradient(circle at 30% 20%,#fde68a,#f97316)',
    'linear-gradient(180deg,#f8fafc,#eef2ff)',
  ];
  return (
    <div>
      <div className="flx-grads">
        {presets.map((p) => (
          <button type="button" key={p} className={value === p ? 'is-active' : ''} style={{ background: p.replace(/var\(--flx-color-(\w+)\)/g, (m) => resolveColor(m)) }} onClick={() => onChange(value === p ? '' : p)} />
        ))}
      </div>
      <TextInput value={value} onChange={onChange} placeholder="linear-gradient(…)" mono />
    </div>
  );
}
