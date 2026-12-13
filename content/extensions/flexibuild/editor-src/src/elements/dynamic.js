/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { esc, iconSvg, node, tagOptions, st } from './shared.js';
import { renderTree } from '../render.js';

export default [
  {
    type: 'entry-title',
    name: 'Entry Title',
    category: 'Dynamic',
    icon: 'heading',
    keywords: 'post page title dynamic',
    defaults: () => ({ content: { tag: 'h1', link: false } }),
    controls: [
      { name: 'tag', label: 'HTML tag', type: 'buttons', options: tagOptions(['h1', 'h2', 'h3', 'h4', 'p']) },
      { name: 'link', label: 'Link to the entry', type: 'toggle' },
    ],
    render(n, h) {
      const tag = /^(h[1-6]|p)$/.test(n.content.tag) ? n.content.tag : 'h1';
      const t = n.content.link ? '<a href="{{entry.url}}">{{entry.title}}</a>' : '{{entry.title}}';
      return h.root(tag, '', t);
    },
  },
  {
    type: 'entry-content',
    name: 'Entry Content',
    category: 'Dynamic',
    icon: 'file-text',
    keywords: 'post body the_content',
    defaults: () => ({ content: {} }),
    controls: [{ type: 'notice', text: 'Shows the content of the entry being viewed. Use it in Site Layouts.' }],
    targets: [
      { key: 'headings', label: 'Headings', selector: ':is(h2,h3,h4)' },
      { key: 'links', label: 'Links', selector: 'a' },
      { key: 'images', label: 'Images', selector: 'img' },
    ],
    render(n, h) {
      const ph = h.placeholder({ kind: 'entry_content' });
      return h.root('div', 'flx-prose', h.dynamic(ph));
    },
  },
  {
    type: 'featured-image',
    name: 'Featured Image',
    category: 'Dynamic',
    icon: 'image',
    keywords: 'thumbnail post image',
    defaults: () => ({ content: { link: false, fallback: '' } }),
    controls: [
      { name: 'link', label: 'Link to the entry', type: 'toggle' },
      { name: 'fallback', label: 'Fallback image', type: 'image' },
    ],
    targets: [{ key: 'img', label: 'Image', selector: 'img' }],
    render(n, h) {
      const fb = n.content.fallback ? `|${n.content.fallback}` : '';
      const img = `<img src="{{entry.featured_image${fb}}}" alt="{{entry.title}}" loading="lazy">`;
      return h.root('figure', '', n.content.link ? `<a href="{{entry.url}}">${img}</a>` : img);
    },
  },
  {
    type: 'entry-excerpt',
    name: 'Entry Excerpt',
    category: 'Dynamic',
    icon: 'align-left',
    keywords: 'summary',
    defaults: () => ({ content: { words: 25 } }),
    controls: [{ name: 'words', label: 'Words', type: 'number' }],
    render: (n, h) => h.root('p', '', `{{entry.excerpt:${parseInt(n.content.words, 10) || 25}}}`),
  },
  {
    type: 'entry-meta',
    name: 'Entry Meta',
    category: 'Dynamic',
    icon: 'calendar',
    keywords: 'date author category info',
    defaults: () => ({ content: { items: [{ kind: 'date' }, { kind: 'author' }], separator: '•', icons: true } }),
    controls: [
      {
        name: 'items',
        label: 'Items',
        type: 'repeater',
        titleField: 'kind',
        fields: [
          { name: 'kind', label: 'Show', type: 'select', options: [{ value: 'date', label: 'Date' }, { value: 'modified', label: 'Updated date' }, { value: 'author', label: 'Author' }, { value: 'terms', label: 'Categories' }, { value: 'custom', label: 'Custom text / field' }] },
          { name: 'format', label: 'Date format (PHP)', type: 'text', placeholder: 'F j, Y', show: (c) => c.kind === 'date' || c.kind === 'modified' },
          { name: 'text', label: 'Text', type: 'text', dynamic: true, show: (c) => c.kind === 'custom' },
        ],
        newItem: () => ({ kind: 'date' }),
      },
      { name: 'separator', label: 'Separator', type: 'text' },
      { name: 'icons', label: 'Icons', type: 'toggle' },
    ],
    render(n, h) {
      const c = n.content;
      const icon = { date: 'calendar', modified: 'history', author: 'user', terms: 'folder', custom: 'tag' };
      const val = (it) =>
        ({
          date: `{{entry.date${it.format ? ':' + it.format : ''}}}`,
          modified: `{{entry.modified${it.format ? ':' + it.format : ''}}}`,
          author: '{{entry.author}}',
          terms: '{{entry.terms.category}}',
          custom: esc(it.text || ''),
        })[it.kind] || '';
      const parts = (c.items || []).map((it) => `<span class="flx-entry-meta__item">${c.icons ? iconSvg(icon[it.kind] || 'tag') : ''}${val(it)}</span>`);
      return h.root('div', '', parts.join(c.separator ? `<span class="flx-entry-meta__sep">${esc(c.separator)}</span>` : ''));
    },
  },
  {
    type: 'entry-terms',
    name: 'Entry Terms',
    category: 'Dynamic',
    icon: 'tags',
    keywords: 'categories tags taxonomy',
    defaults: () => ({ content: { taxonomy: 'category', separator: ', ', link: true } }),
    controls: [
      { name: 'taxonomy', label: 'Taxonomy', type: 'text', placeholder: 'category' },
      { name: 'separator', label: 'Separator', type: 'text' },
      { name: 'link', label: 'Link terms', type: 'toggle' },
    ],
    render(n, h) {
      const ph = h.placeholder({ kind: 'terms', taxonomy: n.content.taxonomy || 'category', separator: n.content.separator ?? ', ', link: !!n.content.link });
      return h.root('div', '', h.dynamic(ph));
    },
  },
  {
    type: 'archive-title',
    name: 'Archive Title',
    category: 'Dynamic',
    icon: 'heading',
    keywords: 'category title search results',
    defaults: () => ({ content: { tag: 'h1' } }),
    controls: [{ name: 'tag', label: 'HTML tag', type: 'buttons', options: tagOptions(['h1', 'h2', 'h3', 'p']) }],
    render: (n, h) => h.root(/^(h[1-6]|p)$/.test(n.content.tag) ? n.content.tag : 'h1', '', '{{archive.title}}'),
  },
  {
    type: 'breadcrumbs',
    name: 'Breadcrumbs',
    category: 'Dynamic',
    icon: 'chevrons-right',
    keywords: 'navigation path trail',
    defaults: () => ({ content: { home: 'Home', separator: '/' } }),
    controls: [
      { name: 'home', label: 'Home label', type: 'text' },
      { name: 'separator', label: 'Separator', type: 'text' },
    ],
    targets: [
      { key: 'link', label: 'Links', selector: 'a' },
      { key: 'sep', label: 'Separator', selector: '.flx-breadcrumbs__sep' },
    ],
    render(n, h) {
      const ph = h.placeholder({ kind: 'breadcrumbs', home: n.content.home || 'Home', separator: n.content.separator || '/' });
      return h.root('div', '', h.dynamic(ph));
    },
  },
  {
    type: 'entry-loop',
    name: 'Entry Loop',
    category: 'Dynamic',
    icon: 'layout-grid',
    keywords: 'posts query list grid blog recent products archive',
    container: true,
    defaults: () => ({
      content: { source: 'query', type: 'entry', number: 6, orderby: 'date', order: 'desc', columns: 3, columnsTablet: 2, columnsMobile: 1, gap: 24, empty: 'Nothing found.' },
      children: [
        node('featured-image', { link: true }, undefined, { img: st({ width: '100%', aspectRatio: '16 / 10', objectFit: 'cover', borderRadius: '12px' }) }),
        node('entry-meta', { items: [{ kind: 'date' }], icons: false }, undefined, { root: st({ fontSize: '13px', color: 'var(--flx-color-muted)', margin: { top: '14px' } }) }),
        node('entry-title', { tag: 'h3', link: true }, undefined, { root: st({ fontSize: '20px', margin: { top: '6px', bottom: '8px' } }) }),
        node('entry-excerpt', { words: 18 }),
        node('button', { text: 'Read more', variant: 'text', size: 'sm', action: 'link', link: { url: '{{entry.url}}' }, icon: 'arrow-right', iconPosition: 'after' }),
      ],
    }),
    controls: [
      { type: 'heading', label: 'Query' },
      { name: 'source', label: 'Source', type: 'select', options: [{ value: 'query', label: 'Custom query' }, { value: 'main', label: 'Current page (archive / search results)' }, { value: 'related', label: 'Related (same type as current entry)' }] },
      { name: 'type', label: 'Entry type', type: 'entryType', show: (c) => c.source === 'query' },
      { name: 'number', label: 'How many', type: 'number', min: 1, max: 100 },
      { name: 'orderby', label: 'Order by', type: 'select', show: (c) => c.source !== 'main', options: [{ value: 'date', label: 'Date' }, { value: 'modified', label: 'Last modified' }, { value: 'title', label: 'Title' }, { value: 'menu_order', label: 'Menu order' }, { value: 'rand', label: 'Random' }] },
      { name: 'order', label: 'Order', type: 'buttons', show: (c) => c.source !== 'main', options: [{ value: 'desc', label: 'Desc' }, { value: 'asc', label: 'Asc' }] },
      { name: 'taxonomy', label: 'Filter by taxonomy', type: 'text', placeholder: 'category', show: (c) => c.source === 'query' },
      { name: 'terms', label: 'Term slugs (comma separated)', type: 'text', show: (c) => c.source === 'query' && c.taxonomy },
      { name: 'ids', label: 'Only these IDs (comma separated)', type: 'text', show: (c) => c.source === 'query' },
      { name: 'offset', label: 'Skip first', type: 'number', show: (c) => c.source === 'query' },
      { name: 'exclude_current', label: 'Exclude the current entry', type: 'toggle', show: (c) => c.source === 'query' },
      { name: 'pagination', label: 'Previous / next links', type: 'toggle', show: (c) => c.source === 'query' },
      { name: 'empty', label: 'Text when nothing is found', type: 'text' },
      { type: 'heading', label: 'Layout' },
      { name: 'columns', label: 'Columns', type: 'range', min: 1, max: 6 },
      { name: 'columnsTablet', label: 'Columns (tablet)', type: 'range', min: 1, max: 4 },
      { name: 'columnsMobile', label: 'Columns (mobile)', type: 'range', min: 1, max: 3 },
      { name: 'gap', label: 'Gap (px)', type: 'number' },
      { type: 'notice', text: 'The elements inside the loop are the card template — style the first card, the others follow. Use dynamic data like {{entry.title}} anywhere.' },
    ],
    targets: [
      { key: 'item', label: 'Card', selector: '.flx-loop__item' },
      { key: 'pagination', label: 'Pagination', selector: '.flx-loop__pagination a' },
    ],
    css: (n, base) => {
      const c = n.content;
      const g = `${parseInt(c.gap, 10) || 0}px`;
      return `${base} .flx-loop__items{grid-template-columns:repeat(${c.columns || 3},minmax(0,1fr));gap:${g}}@media (max-width:1024px){${base} .flx-loop__items{grid-template-columns:repeat(${c.columnsTablet || 2},minmax(0,1fr))}}@media (max-width:767px){${base} .flx-loop__items{grid-template-columns:repeat(${c.columnsMobile || 1},minmax(0,1fr))}}`;
    },
    render(n, h) {
      const c = n.content;
      const settings = { kind: 'loop', source: c.source, type: c.type, number: c.number, orderby: c.orderby, order: c.order, taxonomy: c.taxonomy, terms: c.terms, ids: c.ids, offset: c.offset, exclude_current: !!c.exclude_current, pagination: !!c.pagination, empty: c.empty };
      if (h.save) {
        const item = `<div class="flx-loop__item">${h.children()}</div>`;
        return h.root('div', '', h.placeholder(settings, item));
      }
      const count = Math.max(1, Math.min(6, parseInt(c.number, 10) || 3));
      let items = `<div class="flx-loop__item">${h.children()}${h.emptyHint('Drop the elements of one card here')}</div>`;
      for (let i = 1; i < count; i++) items += `<div class="flx-loop__item flx-loop__item--clone">${renderTree(n.children || [], { ...h.opts, clone: true, inner: true })}</div>`;
      return h.root('div', '', `<div class="flx-loop__items">${items}</div>`);
    },
  },
];
