/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { esc, safeUrl, linkAttrs, node, st } from './shared.js';

const COLUMN_PRESETS = {
  '1': ['1fr'],
  '50-50': ['1fr', '1fr'],
  '33-67': ['1fr', '2fr'],
  '67-33': ['2fr', '1fr'],
  '25-75': ['1fr', '3fr'],
  '75-25': ['3fr', '1fr'],
  '33-33-33': ['1fr', '1fr', '1fr'],
  '25-50-25': ['1fr', '2fr', '1fr'],
  '25x4': ['1fr', '1fr', '1fr', '1fr'],
  '20x5': ['1fr', '1fr', '1fr', '1fr', '1fr'],
  '16x6': ['1fr', '1fr', '1fr', '1fr', '1fr', '1fr'],
};

export default [
  {
    type: 'section',
    name: 'Section',
    category: 'Layout',
    icon: 'rectangle-horizontal',
    keywords: 'row wrapper band',
    container: true,
    defaults: () => ({ content: { tag: 'section', width: 'boxed' }, children: [] }),
    controls: [
      { name: 'tag', label: 'HTML tag', type: 'select', options: ['section', 'div', 'header', 'footer', 'article', 'aside', 'nav', 'main'].map((v) => ({ value: v, label: v })) },
      { name: 'width', label: 'Content width', type: 'buttons', options: [{ value: 'boxed', label: 'Boxed' }, { value: 'wide', label: 'Wide' }, { value: 'full', label: 'Full' }] },
      { name: 'minHeight', label: 'Height', type: 'select', options: [{ value: '', label: 'Fit content' }, { value: 'screen', label: 'Fill screen (100vh)' }, { value: 'half', label: 'Half screen' }] },
      { name: 'bgVideo', label: 'Background video URL (.mp4)', type: 'text', placeholder: 'https://…/video.mp4' },
      { name: 'divider', label: 'Bottom shape divider', type: 'select', options: [{ value: '', label: 'None' }, { value: 'wave', label: 'Wave' }, { value: 'tilt', label: 'Tilt' }, { value: 'curve', label: 'Curve' }, { value: 'triangle', label: 'Triangle' }] },
      { name: 'dividerColor', label: 'Divider colour', type: 'color', show: (c) => !!c.divider },
    ],
    targets: [{ key: 'inner', label: 'Container', selector: '> .flx-section__inner' }],
    render(n, h) {
      const c = n.content;
      const tag = c.tag || 'section';
      const video = c.bgVideo ? `<video class="flx-section__video" src="${safeUrl(c.bgVideo)}" autoplay muted loop playsinline></video>` : '';
      const divider = c.divider ? `<div class="flx-section__divider" style="color:${esc(c.dividerColor || '#fff')}">${DIVIDERS[c.divider] || ''}</div>` : '';
      return h.root(
        tag,
        `flx-section--${c.width || 'boxed'}${c.minHeight ? ' flx-section--h-' + c.minHeight : ''}${video ? ' flx-has-video' : ''}`,
        `${video}<div class="flx-section__inner">${h.children()}${h.emptyHint('Drop elements into this section')}</div>${divider}`
      );
    },
  },
  {
    type: 'div',
    name: 'Div',
    category: 'Layout',
    icon: 'square-dashed',
    keywords: 'container box flex group wrapper link block',
    container: true,
    defaults: () => ({ content: { tag: 'div' }, children: [] }),
    controls: [
      { name: 'tag', label: 'HTML tag', type: 'select', options: ['div', 'section', 'article', 'aside', 'header', 'footer', 'nav', 'ul', 'li', 'figure'].map((v) => ({ value: v, label: v })) },
      { name: 'link', label: 'Make the whole box a link', type: 'link' },
    ],
    render(n, h) {
      const c = n.content;
      if (c.link?.url) return h.root('a', 'flx-div--link', h.children() + h.emptyHint(), linkAttrs(c.link));
      return h.root(c.tag || 'div', '', h.children() + h.emptyHint());
    },
  },
  {
    type: 'columns',
    name: 'Columns',
    category: 'Layout',
    icon: 'columns-3',
    keywords: 'grid row cols',
    container: true,
    accepts: ['column'],
    defaults: () => ({
      content: { preset: '50-50', stackOn: 'mobile' },
      style: { root: st({ gridTemplateColumns: '1fr 1fr' }) },
      children: [node('column', {}, []), node('column', {}, [])],
    }),
    controls: [
      { name: 'preset', label: 'Layout', type: 'columns', options: Object.keys(COLUMN_PRESETS) },
      { name: 'stackOn', label: 'Stack columns on', type: 'buttons', options: [{ value: 'tablet', label: 'Tablet' }, { value: 'mobile', label: 'Mobile' }, { value: 'never', label: 'Never' }] },
      { type: 'notice', text: 'Set the gap and column widths per device under Design → Layout.' },
    ],
    onContentChange(n, key, value, make) {
      if (key !== 'preset') return n;
      const cols = COLUMN_PRESETS[value] || ['1fr', '1fr'];
      const isObj = (v) => v && typeof v === 'object' && !Array.isArray(v);
      n.style = isObj(n.style) ? n.style : {};
      n.style.root = isObj(n.style.root) ? n.style.root : {};
      n.style.root.desktop = { ...(isObj(n.style.root.desktop) ? n.style.root.desktop : {}), gridTemplateColumns: cols.join(' ') };
      n.children = n.children || [];
      while (n.children.length < cols.length) n.children.push(make('column'));
      if (n.children.length > cols.length) {
        const extra = n.children.splice(cols.length);
        const last = n.children[n.children.length - 1];
        extra.forEach((x) => (last.children = [...(last.children || []), ...(x.children || [])]));
      }
      return n;
    },
    render(n, h) {
      return h.root('div', `flx-columns--stack-${n.content.stackOn || 'mobile'}`, h.children());
    },
  },
  {
    type: 'column',
    name: 'Column',
    category: 'Layout',
    icon: 'panel-left',
    container: true,
    hidden: true,
    parents: ['columns'],
    defaults: () => ({ content: {}, children: [] }),
    controls: [{ name: 'link', label: 'Link (whole column)', type: 'link' }],
    render(n, h) {
      if (n.content.link?.url) return h.root('a', 'flx-div--link', h.children() + h.emptyHint(), linkAttrs(n.content.link));
      return h.root('div', '', h.children() + h.emptyHint());
    },
  },
  {
    type: 'spacer',
    name: 'Spacer',
    category: 'Layout',
    icon: 'move-vertical',
    keywords: 'space gap empty',
    defaults: () => ({ content: {}, style: { root: st({ height: '48px' }) } }),
    controls: [{ type: 'notice', text: 'Change the height per device under Design → Size.' }],
    render: (n, h) => h.root('div', '', ''),
  },
  {
    type: 'divider',
    name: 'Divider',
    category: 'Layout',
    icon: 'separator-horizontal',
    keywords: 'line hr separator',
    defaults: () => ({ content: { lineStyle: 'solid', weight: '1', width: '100', align: 'center', color: 'var(--flx-color-border)', text: '' } }),
    controls: [
      { name: 'lineStyle', label: 'Style', type: 'buttons', options: ['solid', 'dashed', 'dotted', 'double'].map((v) => ({ value: v, label: v })) },
      { name: 'weight', label: 'Weight (px)', type: 'range', min: 1, max: 12 },
      { name: 'width', label: 'Width (%)', type: 'range', min: 5, max: 100 },
      { name: 'align', label: 'Align', type: 'buttons', options: [{ value: 'left', icon: 'align-left' }, { value: 'center', icon: 'align-center' }, { value: 'right', icon: 'align-right' }] },
      { name: 'color', label: 'Colour', type: 'color' },
      { name: 'text', label: 'Text in the middle', type: 'text' },
    ],
    targets: [{ key: 'text', label: 'Text', selector: '.flx-divider__text' }],
    render(n, h) {
      const c = n.content;
      const vars = `--flx-div-style:${esc(c.lineStyle || 'solid')};--flx-div-weight:${parseInt(c.weight, 10) || 1}px;--flx-div-width:${parseInt(c.width, 10) || 100}%;--flx-div-color:${esc(c.color || 'currentColor')}`;
      const inner = c.text ? `<span class="flx-divider__line"></span><span class="flx-divider__text">${esc(c.text)}</span><span class="flx-divider__line"></span>` : '<span class="flx-divider__line"></span>';
      return h.root('div', `flx-divider--${c.align || 'center'}${c.text ? ' flx-divider--text' : ''}`, `<div class="flx-divider__wrap" style="${vars}">${inner}</div>`);
    },
  },
];

const DIVIDERS = {
  wave: '<svg viewBox="0 0 1440 100" preserveAspectRatio="none"><path fill="currentColor" d="M0 60c120 25 240 40 360 30S600 30 720 30s240 40 360 45 240-10 360-35v70H0z"/></svg>',
  tilt: '<svg viewBox="0 0 1440 100" preserveAspectRatio="none"><path fill="currentColor" d="M0 100 1440 0v100z"/></svg>',
  curve: '<svg viewBox="0 0 1440 100" preserveAspectRatio="none"><path fill="currentColor" d="M0 100C480 0 960 0 1440 100z"/></svg>',
  triangle: '<svg viewBox="0 0 1440 100" preserveAspectRatio="none"><path fill="currentColor" d="M0 100h660l60-60 60 60h660z"/></svg>',
};
