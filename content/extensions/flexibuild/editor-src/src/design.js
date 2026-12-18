/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Design (style) controls shared by every element, and the CSS compiler.
import { Hook } from './hooks.js';

export const BREAKPOINTS = [
  { key: 'desktop', label: 'Desktop', icon: 'monitor', width: null, media: null },
  { key: 'tablet', label: 'Tablet', icon: 'tablet', width: 820, media: '@media (max-width: 1024px)' },
  { key: 'mobile', label: 'Mobile', icon: 'smartphone', width: 390, media: '@media (max-width: 767px)' },
];

const opt = (...vals) => vals.map((v) => (Array.isArray(v) ? { value: v[0], label: v[1] } : { value: v, label: v }));
const flexOnly = (v) => ['flex', 'inline-flex'].includes(v.display);
const gridOnly = (v) => v.display === 'grid';

export const GROUPS = [
  {
    key: 'layout',
    label: 'Layout',
    icon: 'layout-dashboard',
    fields: [
      { prop: 'display', label: 'Display', type: 'select', options: opt(['', 'Default'], 'block', 'flex', 'grid', 'inline-block', 'inline-flex', 'inline', 'none') },
      { prop: 'flexDirection', label: 'Direction', type: 'buttons', show: flexOnly, options: [{ value: 'row', icon: 'arrow-right', label: 'Row' }, { value: 'column', icon: 'arrow-down', label: 'Column' }, { value: 'row-reverse', icon: 'arrow-left', label: 'Row reverse' }, { value: 'column-reverse', icon: 'arrow-up', label: 'Column reverse' }] },
      { prop: 'justifyContent', label: 'Justify', type: 'select', show: (v) => flexOnly(v) || gridOnly(v), options: opt(['', 'Default'], 'flex-start', 'center', 'flex-end', 'space-between', 'space-around', 'space-evenly', 'stretch') },
      { prop: 'alignItems', label: 'Align items', type: 'select', show: (v) => flexOnly(v) || gridOnly(v), options: opt(['', 'Default'], 'stretch', 'flex-start', 'center', 'flex-end', 'baseline') },
      { prop: 'flexWrap', label: 'Wrap', type: 'buttons', show: flexOnly, options: [{ value: 'nowrap', label: 'No' }, { value: 'wrap', label: 'Wrap' }] },
      { prop: 'gridColumns', label: 'Columns', type: 'number', show: gridOnly, min: 1, max: 12 },
      { prop: 'gridTemplateColumns', label: 'Template columns', type: 'text', show: gridOnly, placeholder: '1fr 2fr' },
      { prop: 'gap', label: 'Gap', type: 'unit', show: (v) => flexOnly(v) || gridOnly(v) },
      { prop: 'rowGap', label: 'Row gap', type: 'unit', show: (v) => flexOnly(v) || gridOnly(v) },
      { prop: 'alignSelf', label: 'Align self', type: 'select', options: opt(['', 'Default'], 'auto', 'flex-start', 'center', 'flex-end', 'stretch') },
      { prop: 'flexGrow', label: 'Grow', type: 'number', min: 0 },
      { prop: 'flexShrink', label: 'Shrink', type: 'number', min: 0 },
      { prop: 'flexBasis', label: 'Basis', type: 'unit' },
      { prop: 'order', label: 'Order', type: 'number' },
    ],
  },
  {
    key: 'size',
    label: 'Size',
    icon: 'ruler',
    fields: [
      { prop: 'width', label: 'Width', type: 'unit', half: true },
      { prop: 'height', label: 'Height', type: 'unit', half: true },
      { prop: 'minWidth', label: 'Min W', type: 'unit', half: true },
      { prop: 'minHeight', label: 'Min H', type: 'unit', half: true },
      { prop: 'maxWidth', label: 'Max W', type: 'unit', half: true },
      { prop: 'maxHeight', label: 'Max H', type: 'unit', half: true },
      { prop: 'aspectRatio', label: 'Aspect ratio', type: 'select', options: opt(['', 'Auto'], ['1 / 1', '1:1'], ['4 / 3', '4:3'], ['3 / 2', '3:2'], ['16 / 9', '16:9'], ['21 / 9', '21:9'], ['3 / 4', '3:4'], ['9 / 16', '9:16']) },
      { prop: 'objectFit', label: 'Object fit', type: 'select', options: opt(['', 'Default'], 'cover', 'contain', 'fill', 'none') },
      { prop: 'overflow', label: 'Overflow', type: 'select', options: opt(['', 'Default'], 'visible', 'hidden', 'auto', 'clip') },
    ],
  },
  {
    key: 'spacing',
    label: 'Spacing',
    icon: 'move',
    fields: [
      { prop: 'margin', label: 'Margin', type: 'box', allowAuto: true },
      { prop: 'padding', label: 'Padding', type: 'box' },
    ],
  },
  {
    key: 'typography',
    label: 'Typography',
    icon: 'type',
    fields: [
      { prop: 'fontFamily', label: 'Font', type: 'font' },
      { prop: 'fontSize', label: 'Size', type: 'unit', half: true },
      { prop: 'fontWeight', label: 'Weight', type: 'select', half: true, options: opt(['', 'Default'], ['300', 'Light'], ['400', 'Regular'], ['500', 'Medium'], ['600', 'Semibold'], ['700', 'Bold'], ['800', 'Extra bold'], ['900', 'Black']) },
      { prop: 'lineHeight', label: 'Line height', type: 'text', half: true, placeholder: '1.5' },
      { prop: 'letterSpacing', label: 'Letter sp.', type: 'unit', half: true },
      { prop: 'color', label: 'Color', type: 'color' },
      { prop: 'textAlign', label: 'Align', type: 'buttons', options: [{ value: 'left', icon: 'align-left', label: 'Left' }, { value: 'center', icon: 'align-center', label: 'Center' }, { value: 'right', icon: 'align-right', label: 'Right' }, { value: 'justify', icon: 'align-justify', label: 'Justify' }] },
      { prop: 'textTransform', label: 'Transform', type: 'select', half: true, options: opt(['', 'Default'], 'none', 'uppercase', 'lowercase', 'capitalize') },
      { prop: 'fontStyle', label: 'Style', type: 'select', half: true, options: opt(['', 'Default'], 'normal', 'italic') },
      { prop: 'textDecoration', label: 'Decoration', type: 'select', options: opt(['', 'Default'], 'none', 'underline', 'line-through', 'overline') },
      { prop: 'textShadow', label: 'Text shadow', type: 'text', placeholder: '0 2px 8px rgba(0,0,0,.3)' },
      { prop: 'whiteSpace', label: 'White space', type: 'select', options: opt(['', 'Default'], 'normal', 'nowrap', 'pre-line') },
    ],
  },
  {
    key: 'background',
    label: 'Background',
    icon: 'paintbrush',
    fields: [
      { prop: 'backgroundColor', label: 'Color', type: 'color' },
      { prop: 'backgroundGradient', label: 'Gradient', type: 'gradient' },
      { prop: 'backgroundImage', label: 'Image', type: 'image' },
      { prop: 'backgroundSize', label: 'Size', type: 'select', half: true, show: (v) => !!v.backgroundImage, options: opt(['', 'Cover (default)'], 'contain', ['auto', 'Original size'], ['100% auto', 'Full width'], ['auto 100%', 'Full height']) },
      { prop: 'backgroundPosition', label: 'Position', type: 'select', half: true, show: (v) => !!v.backgroundImage, options: opt(['', 'Center (default)'], 'top center', 'bottom center', 'left center', 'right center', 'top left', 'top right', 'bottom left', 'bottom right') },
      { prop: 'backgroundRepeat', label: 'Repeat', type: 'select', half: true, show: (v) => !!v.backgroundImage, options: opt(['', 'No repeat (default)'], 'repeat', 'repeat-x', 'repeat-y') },
      { prop: 'backgroundAttachment', label: 'Attachment', type: 'select', half: true, show: (v) => !!v.backgroundImage, options: opt(['', 'Default'], 'scroll', 'fixed') },
      { prop: 'overlayColor', label: 'Overlay', type: 'color', help: 'A colour layer above the background image.' },
      { prop: 'backdropFilter', label: 'Backdrop blur', type: 'unit', placeholder: '8px' },
    ],
  },
  {
    key: 'border',
    label: 'Borders',
    icon: 'square-dashed',
    fields: [
      { prop: 'borderWidth', label: 'Width', type: 'box' },
      { prop: 'borderStyle', label: 'Style', type: 'select', half: true, options: opt(['', 'Default'], 'none', 'solid', 'dashed', 'dotted', 'double') },
      { prop: 'borderColor', label: 'Color', type: 'color' },
      { prop: 'borderRadius', label: 'Radius', type: 'radius' },
    ],
  },
  {
    key: 'effects',
    label: 'Effects',
    icon: 'sparkles',
    fields: [
      { prop: 'boxShadow', label: 'Shadow', type: 'shadow' },
      { prop: 'opacity', label: 'Opacity', type: 'range', min: 0, max: 1, step: 0.05 },
      { prop: 'translateY', label: 'Move Y', type: 'unit', half: true },
      { prop: 'translateX', label: 'Move X', type: 'unit', half: true },
      { prop: 'scale', label: 'Scale', type: 'text', half: true, placeholder: '1' },
      { prop: 'rotate', label: 'Rotate', type: 'text', half: true, placeholder: '0deg' },
      { prop: 'transition', label: 'Transition (s)', type: 'text', placeholder: '0.3' },
      { prop: 'filter', label: 'Filter', type: 'text', placeholder: 'grayscale(1) blur(2px)' },
      { prop: 'mixBlendMode', label: 'Blend mode', type: 'select', options: opt(['', 'Normal'], 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'difference') },
      { prop: 'cursor', label: 'Cursor', type: 'select', options: opt(['', 'Default'], 'pointer', 'default', 'move', 'text', 'not-allowed') },
    ],
  },
  {
    key: 'position',
    label: 'Position',
    icon: 'move',
    fields: [
      { prop: 'position', label: 'Position', type: 'select', options: opt(['', 'Default'], 'static', 'relative', 'absolute', 'fixed', 'sticky') },
      { prop: 'top', label: 'Top', type: 'unit', half: true, show: (v) => v.position && v.position !== 'static' },
      { prop: 'right', label: 'Right', type: 'unit', half: true, show: (v) => v.position && v.position !== 'static' },
      { prop: 'bottom', label: 'Bottom', type: 'unit', half: true, show: (v) => v.position && v.position !== 'static' },
      { prop: 'left', label: 'Left', type: 'unit', half: true, show: (v) => v.position && v.position !== 'static' },
      { prop: 'zIndex', label: 'Z-index', type: 'number' },
    ],
  },
];

export const groups = () => Hook.process('design:groups', GROUPS);

const UNITLESS = new Set(['fontWeight', 'lineHeight', 'opacity', 'zIndex', 'flexGrow', 'flexShrink', 'order', 'gridColumns', 'scale']);
const kebab = (s) => s.replace(/[A-Z]/g, (m) => '-' + m.toLowerCase());

export function unit(v, prop) {
  if (v === undefined || v === null || v === '') return '';
  const s = String(v).trim();
  if (UNITLESS.has(prop)) return s;
  return /^-?(?:\d+(?:\.\d+)?|\.\d+)$/.test(s) ? s + 'px' : s;
}

const box = (prefix, v, allowAuto) => {
  if (!v || typeof v !== 'object') return '';
  let out = '';
  for (const side of ['top', 'right', 'bottom', 'left']) {
    if (v[side] !== undefined && v[side] !== '') out += `${prefix}-${side}:${unit(v[side])};`;
  }
  return out;
};

const SHADOWS = {
  sm: '0 1px 2px rgba(15,23,42,.08)',
  md: '0 6px 16px -4px rgba(15,23,42,.14)',
  lg: '0 18px 40px -12px rgba(15,23,42,.22)',
  xl: '0 30px 60px -18px rgba(15,23,42,.32)',
  inner: 'inset 0 2px 6px rgba(15,23,42,.12)',
  none: 'none',
};
export const SHADOW_PRESETS = SHADOWS;

/** Values for one breakpoint → CSS declarations. */
export function declarations(vals) {
  let css = '';
  const v = vals || {};
  const transform = [];
  for (const [prop, raw] of Object.entries(v)) {
    if (raw === undefined || raw === null || raw === '') continue;
    switch (prop) {
      case 'margin':
      case 'padding':
        css += box(prop, raw);
        break;
      case 'borderWidth':
        if (typeof raw === 'object') {
          for (const s of ['top', 'right', 'bottom', 'left']) css += `border-${s}-width:${raw[s] !== undefined && raw[s] !== '' ? unit(raw[s]) : 0};`;
          if (!v.borderStyle) css += 'border-style:solid;';
        } else css += `border-width:${unit(raw)};`;
        break;
      case 'borderRadius':
        css += `border-radius:${String(raw).split(/\s+/).map((x) => unit(x)).join(' ')};`;
        break;
      case 'gridColumns':
        css += `grid-template-columns:repeat(${parseInt(raw, 10) || 1},minmax(0,1fr));`;
        break;
      case 'backgroundImage':
      case 'backgroundGradient':
        break; // combined below
      case 'overlayColor':
        break; // handled by the overlay rule
      case 'boxShadow':
        css += `box-shadow:${SHADOWS[raw] || raw};`;
        break;
      case 'translateX':
      case 'translateY':
        transform.push(`${prop}(${unit(raw)})`);
        break;
      case 'scale':
        transform.push(`scale(${raw})`);
        break;
      case 'rotate':
        transform.push(`rotate(${/^-?\d*\.?\d+$/.test(String(raw)) ? raw + 'deg' : raw})`);
        break;
      case 'transition':
        css += `transition:all ${/^\d*\.?\d+$/.test(String(raw)) ? raw + 's' : raw} ease;`;
        break;
      case 'backdropFilter':
        css += `backdrop-filter:blur(${unit(raw)});-webkit-backdrop-filter:blur(${unit(raw)});`;
        break;
      case 'fontFamily':
        css += `font-family:${fontStack(raw)};`;
        break;
      case 'textAlign':
        // Also tells flex-based elements (icons, stars, social icons, button groups, lists, images) where to place their items.
        css += `text-align:${raw};--flx-align:${{ left: 'flex-start', center: 'center', right: 'flex-end', justify: 'space-between' }[raw] || 'flex-start'};--flx-align-p:${{ center: 0.5, right: 1 }[raw] || 0};`;
        break;
      default:
        if (typeof raw === 'object') break;
        css += `${kebab(prop)}:${unit(raw, prop)};`;
    }
  }
  const layers = [];
  if (v.backgroundGradient) layers.push(v.backgroundGradient);
  if (v.backgroundImage) layers.push(`url("${String(v.backgroundImage).replace(/"/g, '%22')}")`);
  if (layers.length) css += `background-image:${layers.join(',')};`;
  // A background image fills the element unless told otherwise (cover, centred, no tiling).
  if (v.backgroundImage) {
    const tiled = v.backgroundRepeat && v.backgroundRepeat !== 'no-repeat';
    if (!v.backgroundSize && !tiled) css += 'background-size:cover;';
    if (!v.backgroundPosition) css += 'background-position:center center;';
    if (!v.backgroundRepeat) css += 'background-repeat:no-repeat;';
  }
  if (transform.length) css += `transform:${transform.join(' ')};`;
  return css;
}

export function fontStack(f) {
  const s = String(f);
  if (s.startsWith('var(') || s.includes(',')) return s;
  const generic = { serif: 'serif', monospace: 'monospace', 'system-ui': 'system-ui' };
  if (generic[s]) return s;
  if (s === 'inherit') return 'inherit';
  return `"${s.replace(/"/g, '')}",system-ui,sans-serif`;
}

/**
 * Compile all CSS for a tree. `defs` = element definitions by type.
 *
 * Priority (low → high): the Template's CSS → FlexiBuild defaults → Global styles → an element's own
 * Design settings → its custom CSS. Element rules use the class twice (.flx-n-x.flx-n-x, specificity
 * 0,2,0) so they always beat the global/default rules such as `.flx-doc h2` (0,1,1).
 * The marker tells the server this CSS already uses that format.
 */
export const CSS_FORMAT = '/*flx:2*/';

/**
 * Some elements are a wrapper around the part people see (Button: a box around the <a>). Colours, text,
 * background and borders set on the "whole element" are moved to that part (def.forwardRoot = {to, props}),
 * so e.g. a hover colour on the whole Button changes the button. Values set on the part itself win.
 */
const FORWARD_DEFAULT = ['color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'fontStyle', 'textDecoration', 'textShadow', 'backgroundColor', 'backgroundGradient', 'backgroundImage', 'backgroundSize', 'backgroundPosition', 'backgroundRepeat', 'borderWidth', 'borderStyle', 'borderColor', 'borderRadius', 'boxShadow'];
/** Keys that would reach Object.prototype are never used as property names. */
const safeKey = (k) => typeof k === 'string' && k !== '__proto__' && k !== 'constructor' && k !== 'prototype';
function forwardRoot(node, def) {
  const style = node.style && typeof node.style === 'object' && !Array.isArray(node.style) ? node.style : {};
  const fw = def.forwardRoot;
  if (!fw || !style.root || !safeKey(fw.to)) return style;
  const props = fw.props || FORWARD_DEFAULT;
  const out = { ...style, root: {}, [fw.to]: { ...(style[fw.to] || {}) } };
  for (const [bp, vals] of Object.entries(style.root)) {
    if (!safeKey(bp) || !vals || typeof vals !== 'object') continue;
    const keep = {};
    const move = {};
    for (const [k, v] of Object.entries(vals)) if (safeKey(k)) (props.includes(k) ? move : keep)[k] = v;
    out.root[bp] = fw.copy ? vals : keep; // copy: the value also stays on the whole element
    if (Object.keys(move).length) out[fw.to][bp] = { ...move, ...(out[fw.to][bp] || {}) };
  }
  return out;
}
export function compileCss(tree, defs) {
  const buckets = { desktop: '', hover: '', tablet: '', mobile: '' };
  const fonts = new Set();
  const rec = (node) => {
    const def = defs[node.type] || {};
    const base = `.flx-n-${node.id}.flx-n-${node.id}`;
    const targets = { root: { selector: '' }, ...Object.fromEntries((def.targets || []).map((t) => [t.key, t])) };
    for (const [tk, byBp] of Object.entries(forwardRoot(node, def))) {
      const target = targets[tk];
      if (!target || !byBp) continue;
      const sel = target.selector ? (target.selector.startsWith('&') ? base + target.selector.slice(1) : `${base} ${target.selector}`) : base;
      for (const bp of ['desktop', 'hover', 'tablet', 'mobile']) {
        const vals = byBp[bp];
        if (!vals) continue;
        if (vals.fontFamily && !String(vals.fontFamily).startsWith('var(')) fonts.add(vals.fontFamily);
        const d = declarations(vals);
        let selector = sel;
        if (bp === 'hover') {
          selector = target.hoverSelector ? (target.hoverSelector.startsWith('&') ? base + target.hoverSelector.slice(1) : `${base} ${target.hoverSelector}`) : tk === 'root' ? `${base}:hover` : `${base}:hover ${target.selector.replace(/^&/, '')}`.replace(/\s+/g, ' ');
          if (tk !== 'root' && target.selector.startsWith('&')) selector = `${base}:hover${target.selector.slice(1)}`;
        }
        if (d) buckets[bp] += `${selector}{${d}}`;
        if (vals.overlayColor) buckets[bp] += `${sel}::before{content:"";position:absolute;inset:0;background:${vals.overlayColor};pointer-events:none;border-radius:inherit;z-index:0}`;
      }
    }
    const adv = node.advanced || {};
    const ms = (v) => (/^\d+(\.\d+)?$/.test(String(v || '')) ? `${v}ms` : '');
    let motion = '';
    if (adv.loopAnim && adv.loopAnim !== 'none' && ms(adv.loopDuration)) motion += `--flx-loop-dur:${ms(adv.loopDuration)};`;
    if (adv.hoverAnim && adv.hoverAnim !== 'none' && ms(adv.hoverDuration)) motion += `--flx-hover-dur:${ms(adv.hoverDuration)};`;
    if (motion) buckets.desktop += `${base}{${motion}}`;
    const custom = node.advanced?.customCss;
    if (custom) buckets.desktop += String(custom).replace(/%%SELECTOR%%|%%selector%%|&\s*(?=\{|:|\.|\[|\s)/g, base);
    const extra = def.css ? def.css(node, base) : '';
    if (extra) buckets.desktop += extra;
    (node.children || []).forEach(rec);
  };
  tree.forEach(rec);
  let css = buckets.desktop + buckets.hover;
  if (buckets.tablet) css += `@media (max-width:1024px){${buckets.tablet}}`;
  if (buckets.mobile) css += `@media (max-width:767px){${buckets.mobile}}`;
  css = CSS_FORMAT + Hook.process('css:compiled', css, tree);
  return { css, fonts: [...fonts].filter(isLoadable) };
}

/** Families uploaded under Global Styles → Fonts (never loaded from Google Fonts). */
let customFamilies = [];
export function setCustomFonts(list) {
  customFamilies = (list || []).map((f) => f.family).filter(Boolean);
}
export const customFontFamilies = () => customFamilies;
const isLoadable = (f) => f && !SYSTEM_FONTS.includes(f) && !customFamilies.includes(f);

/** @font-face rules for uploaded fonts. */
export function fontFaceCss(list) {
  const fmt = { woff2: 'woff2', woff: 'woff', ttf: 'truetype', otf: 'opentype' };
  let css = '';
  for (const font of list || []) {
    if (!font.family) continue;
    const fam = String(font.family).replace(/["\\<>]/g, '');
    for (const f of font.files || []) {
      if (!f.url) continue;
      const ext = String(f.url).split('?')[0].split('.').pop().toLowerCase();
      css += `@font-face{font-family:"${fam}";src:url("${String(f.url).replace(/["\\]/g, '')}") format("${fmt[ext] || 'woff2'}");font-weight:${String(f.weight || '400').replace(/[^0-9 ]/g, '') || 400};font-style:${f.style === 'italic' ? 'italic' : 'normal'};font-display:swap}`;
    }
  }
  return css;
}

export const SYSTEM_FONTS = ['inherit', 'system-ui', 'Arial', 'Helvetica', 'Georgia', 'Times New Roman', 'Verdana', 'Tahoma', 'Trebuchet MS', 'Courier New', 'monospace', 'serif', 'sans-serif'];

export const GOOGLE_FONTS = [
  'Inter', 'Roboto', 'Open Sans', 'Lato', 'Montserrat', 'Poppins', 'Raleway', 'Nunito', 'Nunito Sans', 'Work Sans', 'Rubik', 'Manrope', 'DM Sans', 'Plus Jakarta Sans', 'Outfit', 'Urbanist', 'Sora', 'Lexend', 'Figtree', 'Space Grotesk', 'Archivo', 'Barlow', 'Mulish', 'Kanit', 'Quicksand', 'Josefin Sans', 'Karla', 'Cabin', 'Heebo', 'IBM Plex Sans', 'Source Sans 3', 'Fira Sans', 'Oswald', 'Bebas Neue', 'Anton', 'Playfair Display', 'Merriweather', 'Lora', 'PT Serif', 'Libre Baskerville', 'Cormorant Garamond', 'EB Garamond', 'DM Serif Display', 'Fraunces', 'Crimson Pro', 'Bitter', 'Roboto Slab', 'Abril Fatface', 'Pacifico', 'Dancing Script', 'Caveat', 'Great Vibes', 'Lobster', 'Satisfy', 'JetBrains Mono', 'Fira Code', 'Roboto Mono', 'Space Mono', 'Inconsolata',
];

/** Compile Global Styles to CSS. */
export function compileGlobals(g) {
  const t = g.typography || {};
  const l = g.layout || {};
  const b = g.buttons || {};
  const k = g.links || {};
  let vars = '';
  for (const c of g.colors || []) vars += `--flx-color-${c.id}:${c.value};`;
  vars += `--flx-font-body:${fontStack(t.bodyFont || 'inherit')};--flx-font-heading:${fontStack(t.headingFont || 'inherit')};`;
  vars += `--flx-container:${unit(l.containerWidth || '1200px')};--flx-gutter:${unit(l.gutter || '24px')};--flx-gap:${unit(l.gap || '24px')};`;
  vars += `--flx-section-py:${unit(l.sectionPaddingY || '96px')};`;
  vars += `--flx-btn-radius:${unit(b.radius)};--flx-btn-py:${unit(b.paddingY)};--flx-btn-px:${unit(b.paddingX)};--flx-btn-size:${unit(b.fontSize)};--flx-btn-weight:${b.fontWeight};`;
  vars += `--flx-btn-primary-bg:${b.primaryBg};--flx-btn-primary-color:${b.primaryColor};--flx-btn-primary-hover:${b.primaryHoverBg};`;
  vars += `--flx-btn-secondary-bg:${b.secondaryBg};--flx-btn-secondary-color:${b.secondaryColor};--flx-btn-secondary-border:${b.secondaryBorder};`;
  vars += `--flx-link:${k.color};--flx-link-hover:${k.hoverColor};`;
  setCustomFonts(g.customFonts);
  let css = fontFaceCss(g.customFonts) + `:root{${vars}}`;
  css += `.flx-doc,.flx-canvas{font-family:var(--flx-font-body);font-size:${unit(t.baseSize || '16px')};line-height:${t.lineHeight || 1.6};color:var(--flx-color-text)}`;
  css += `.flx-doc :is(h1,h2,h3,h4,h5,h6),.flx-canvas :is(h1,h2,h3,h4,h5,h6){font-family:var(--flx-font-heading);font-weight:${t.headingWeight || 700};line-height:${t.headingLineHeight || 1.2};letter-spacing:${t.headingLetterSpacing || 'normal'};color:var(--flx-color-heading)}`;
  for (const h of ['h1', 'h2', 'h3', 'h4', 'h5', 'h6']) if (t[h]) css += `.flx-doc ${h},.flx-canvas ${h}{font-size:${unit(t[h])}}`;
  let mob = '';
  for (const h of ['h1', 'h2', 'h3']) if (t[h + 'Mobile']) mob += `.flx-doc ${h},.flx-canvas ${h}{font-size:${unit(t[h + 'Mobile'])}}`;
  if (l.sectionPaddingYMobile) mob += `:root{--flx-section-py:${unit(l.sectionPaddingYMobile)}}`;
  if (mob) css += `@media (max-width:767px){${mob}}`;
  if (g.customCss) css += String(g.customCss);
  const fonts = [t.bodyFont, t.headingFont].filter(isLoadable);
  return { css: Hook.process('css:globals', css, g), fonts: [...new Set(fonts)] };
}
