/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Entry List (free) and the Pro loop builders: Term Loop, Repeater Loop, Flexible Content (+ layouts),
// Author Box and Adjacent Entries. The loops are rendered on the server; tokens: {{term.*}}, {{row.*}}, {{author.*}}.
import { esc, node, st, tagOptions } from './shared.js';
import { renderTree } from '../render.js';

const cfg = () => window.FLX_CONFIG || {};
const loopFields = (type) => (cfg().loopFields || []).filter((f) => f.type === type);
const fieldOptions = (type) => () => {
  const list = loopFields(type).map((f) => ({ value: f.name, label: `${f.label} (${f.name})${f.options ? ' — options page' : ''}${f.nested ? ' — nested' : ''}` }));
  return [{ value: '', label: list.length ? 'Choose a field…' : 'Type the field name below' }, ...list];
};
const taxonomyOptions = () => Object.entries(cfg().taxonomies || { category: 'Categories', tag: 'Tags' }).map(([value, label]) => ({ value, label }));

const gridControls = [
  { type: 'heading', label: 'Layout' },
  { name: 'columns', label: 'Columns', type: 'range', min: 1, max: 6 },
  { name: 'columnsTablet', label: 'Columns (tablet)', type: 'range', min: 1, max: 4 },
  { name: 'columnsMobile', label: 'Columns (mobile)', type: 'range', min: 1, max: 3 },
  { name: 'gap', label: 'Gap (px)', type: 'number' },
];
const gridCss = (n, base, sel = ' .flx-loop__items') => {
  const c = n.content;
  const g = `${parseInt(c.gap, 10) || 0}px`;
  return `${base}${sel}{display:grid;grid-template-columns:repeat(${c.columns || 1},minmax(0,1fr));gap:${g}}@media (max-width:1024px){${base}${sel}{grid-template-columns:repeat(${c.columnsTablet || c.columns || 1},minmax(0,1fr))}}@media (max-width:767px){${base}${sel}{grid-template-columns:repeat(${c.columnsMobile || 1},minmax(0,1fr))}}`;
};

/** Editor body of a loop container: the editable first item, then greyed copies. */
function loopPreview(n, h, count, hint) {
  let items = `<div class="flx-loop__item">${h.children()}${h.emptyHint(hint)}</div>`;
  for (let i = 1; i < count; i++) items += `<div class="flx-loop__item flx-loop__item--clone">${renderTree(n.children || [], { ...h.opts, clone: true, inner: true })}</div>`;
  return `<div class="flx-loop__items">${items}</div>`;
}

export default [
  // ==================================================================== Entry List (free)
  {
    type: 'entry-list',
    name: 'Entry List',
    category: 'Dynamic',
    icon: 'newspaper',
    keywords: 'posts list recent blog news latest articles grid',
    defaults: () => ({ content: { type: 'entry', number: 6, orderby: 'date', order: 'desc', layout: 'cards', columns: 3, columnsTablet: 2, columnsMobile: 1, gap: 24, image: true, date: true, excerpt: true, more: true, words: 20, moreText: 'Read more', titleTag: 'h3', empty: 'Nothing published yet.' } }),
    controls: [
      { type: 'heading', label: 'What to show' },
      { name: 'type', label: 'Entry type', type: 'entryType' },
      { name: 'number', label: 'How many', type: 'number', min: 1, max: 60 },
      { name: 'orderby', label: 'Order by', type: 'select', options: [{ value: 'date', label: 'Date' }, { value: 'modified', label: 'Last modified' }, { value: 'title', label: 'Title' }, { value: 'menu_order', label: 'Menu order' }, { value: 'rand', label: 'Random' }] },
      { name: 'order', label: 'Order', type: 'buttons', options: [{ value: 'desc', label: 'Newest first' }, { value: 'asc', label: 'Oldest first' }] },
      { name: 'taxonomy', label: 'Only from a taxonomy', type: 'select', options: () => [{ value: '', label: 'All' }, ...taxonomyOptions()] },
      { name: 'terms', label: 'Term slugs (comma separated)', type: 'text', show: (c) => c.taxonomy },
      { name: 'offset', label: 'Skip first', type: 'number' },
      { name: 'exclude_current', label: 'Leave out the entry being viewed', type: 'toggle' },
      { type: 'heading', label: 'Layout' },
      { name: 'layout', label: 'Style', type: 'select', options: [{ value: 'cards', label: 'Cards' }, { value: 'grid', label: 'Grid (no card)' }, { value: 'list', label: 'List with image on the side' }, { value: 'compact', label: 'Compact list (titles)' }] },
      { name: 'columns', label: 'Columns', type: 'range', min: 1, max: 6, show: (c) => c.layout === 'cards' || c.layout === 'grid' },
      { name: 'columnsTablet', label: 'Columns (tablet)', type: 'range', min: 1, max: 4, show: (c) => c.layout === 'cards' || c.layout === 'grid' },
      { name: 'columnsMobile', label: 'Columns (mobile)', type: 'range', min: 1, max: 3, show: (c) => c.layout === 'cards' || c.layout === 'grid' },
      { name: 'gap', label: 'Gap (px)', type: 'number' },
      { name: 'titleTag', label: 'Title tag', type: 'buttons', options: tagOptions(['h2', 'h3', 'h4', 'p']) },
      { type: 'heading', label: 'Parts' },
      { name: 'image', label: 'Featured image', type: 'toggle', show: (c) => c.layout !== 'compact' },
      { name: 'date', label: 'Date', type: 'toggle' },
      { name: 'author', label: 'Author', type: 'toggle' },
      { name: 'category', label: 'Categories', type: 'toggle' },
      { name: 'excerpt', label: 'Excerpt', type: 'toggle', show: (c) => c.layout !== 'compact' },
      { name: 'words', label: 'Excerpt words', type: 'number', show: (c) => c.excerpt && c.layout !== 'compact' },
      { name: 'more', label: '“Read more” link', type: 'toggle', show: (c) => c.layout !== 'compact' },
      { name: 'moreText', label: 'Link text', type: 'text', show: (c) => c.more && c.layout !== 'compact' },
      { name: 'empty', label: 'Text when nothing is found', type: 'text' },
      { type: 'notice', text: 'Need your own card design, pagination or custom queries? Use the Entry Loop (FlexiBuild Pro).' },
    ],
    targets: [
      { key: 'item', label: 'Item', selector: '.flx-elist__item' },
      { key: 'image', label: 'Image', selector: '.flx-elist__media img' },
      { key: 'title', label: 'Title', selector: '.flx-elist__title a' },
      { key: 'meta', label: 'Meta', selector: '.flx-elist__meta' },
      { key: 'excerpt', label: 'Excerpt', selector: '.flx-elist__excerpt' },
      { key: 'more', label: 'Read more', selector: '.flx-elist__more' },
    ],
    css: (n, base) => {
      const c = n.content;
      if (c.layout === 'cards' || c.layout === 'grid' || !c.layout) return gridCss(n, base, ' .flx-elist__items');
      return `${base} .flx-elist__items{display:grid;gap:${parseInt(c.gap, 10) || 0}px}`;
    },
    render(n, h) {
      const c = n.content;
      const keys = ['type', 'number', 'orderby', 'order', 'taxonomy', 'terms', 'offset', 'exclude_current', 'image', 'date', 'author', 'category', 'excerpt', 'words', 'more', 'moreText', 'titleTag', 'empty'];
      const settings = { kind: 'entry_list' };
      keys.forEach((k) => (settings[k] = c[k]));
      if (c.layout === 'compact') Object.assign(settings, { image: false, excerpt: false, more: false });
      return h.root('div', `flx-elist flx-elist--${esc(c.layout || 'cards')}`, h.dynamic(h.placeholder(settings)));
    },
  },

  // ==================================================================== Term Loop (Pro)
  {
    type: 'term-loop',
    name: 'Term Loop',
    category: 'Dynamic',
    icon: 'tags',
    keywords: 'categories tags taxonomy terms loop builder list grid',
    container: true,
    defaults: () => ({
      content: { taxonomy: 'category', source: 'all', number: 12, orderby: 'name', order: 'asc', hide_empty: true, columns: 3, columnsTablet: 2, columnsMobile: 1, gap: 20, empty: '' },
      children: [
        node('heading', { text: '<a href="{{term.url}}">{{term.name}}</a>', tag: 'h3' }, undefined, { root: st({ fontSize: '20px', margin: { bottom: '4px' } }) }),
        node('text', { html: '<p>{{term.count}} entries</p>' }, undefined, { root: st({ fontSize: '14px', color: 'var(--flx-color-muted)' }) }),
      ],
    }),
    controls: [
      { type: 'heading', label: 'Terms' },
      { name: 'taxonomy', label: 'Taxonomy', type: 'select', options: taxonomyOptions },
      { name: 'source', label: 'Which terms', type: 'select', options: [{ value: 'all', label: 'All terms of the taxonomy' }, { value: 'entry', label: 'Terms of the entry being viewed' }, { value: 'children', label: 'Child terms of the current category' }] },
      { name: 'top_level', label: 'Top level only', type: 'toggle', show: (c) => c.source === 'all' },
      { name: 'hide_empty', label: 'Hide terms with no entries', type: 'toggle', show: (c) => c.source !== 'entry' },
      { name: 'ids', label: 'Only these term IDs (comma separated)', type: 'text', show: (c) => c.source === 'all' },
      { name: 'number', label: 'How many', type: 'number' },
      { name: 'orderby', label: 'Order by', type: 'select', show: (c) => c.source !== 'entry', options: [{ value: 'name', label: 'Name' }, { value: 'count', label: 'Number of entries' }, { value: 'id', label: 'Date added' }, { value: 'slug', label: 'Slug' }] },
      { name: 'order', label: 'Order', type: 'buttons', show: (c) => c.source !== 'entry', options: [{ value: 'asc', label: 'Asc' }, { value: 'desc', label: 'Desc' }] },
      { name: 'empty', label: 'Text when nothing is found', type: 'text' },
      ...gridControls,
      { type: 'notice', text: 'The elements inside are repeated for each term. Use {{term.name}}, {{term.url}}, {{term.count}}, {{term.description}}, {{term.image}} or {{term.meta.KEY}} (Dynamic data → Term).' },
    ],
    targets: [{ key: 'item', label: 'Item', selector: '.flx-loop__item' }],
    css: (n, base) => gridCss(n, base),
    render(n, h) {
      const c = n.content;
      const settings = { kind: 'term_loop', taxonomy: c.taxonomy, source: c.source, top_level: !!c.top_level, hide_empty: !!c.hide_empty, ids: c.ids, number: c.number, orderby: c.orderby, order: c.order, empty: c.empty };
      if (h.save) return h.root('div', 'flx-loop', h.placeholder(settings, `<div class="flx-loop__item">${h.children()}</div>`));
      return h.root('div', 'flx-loop', loopPreview(n, h, Math.max(1, Math.min(6, parseInt(c.columns, 10) || 3)), 'Drop the elements of one term here'));
    },
  },

  // ==================================================================== Repeater Loop (Pro)
  {
    type: 'repeater-loop',
    name: 'Repeater Field',
    category: 'Dynamic',
    icon: 'list-ordered',
    keywords: 'repeater field loop rows entryfield acf custom fields list',
    container: true,
    defaults: () => ({
      content: { field: '', where: 'entry', columns: 1, columnsTablet: 1, columnsMobile: 1, gap: 16, empty: '' },
      children: [node('heading', { text: '{{row.title}}', tag: 'h3' }), node('text', { html: '<p>{{row.text}}</p>' })],
    }),
    controls: [
      { type: 'heading', label: 'Field' },
      { name: 'pick', label: 'Repeater field', type: 'select', options: fieldOptions('repeater'), help: 'Repeater fields from EntryField. Picking one fills in the name.' },
      { name: 'field', label: 'Field name', type: 'text', placeholder: 'team_members' },
      { name: 'where', label: 'Read it from', type: 'select', options: [{ value: 'entry', label: 'The entry being viewed' }, { value: 'option', label: 'An options page' }, { value: 'row', label: 'The current row (nested repeater)' }] },
      { name: 'number', label: 'Show at most (0 = all)', type: 'number' },
      { name: 'offset', label: 'Skip first', type: 'number' },
      { name: 'empty', label: 'Text when there are no rows', type: 'text' },
      ...gridControls,
      { type: 'notice', text: 'The elements inside are repeated for each row. Use {{row.SUBFIELD}} (e.g. {{row.name}}, {{row.photo}}, {{row.link.url}}), {{row.index}} and, in a nested loop, {{row.parent.SUBFIELD}}.' },
    ],
    onChange: (c, key) => (key === 'pick' && c.pick ? { ...c, field: c.pick, where: (loopFields('repeater').find((f) => f.name === c.pick) || {}).options ? 'option' : c.where } : c),
    targets: [{ key: 'item', label: 'Row', selector: '.flx-loop__item' }],
    css: (n, base) => gridCss(n, base),
    render(n, h) {
      const c = n.content;
      const settings = { kind: 'repeater', field: c.field || c.pick, where: c.where, number: c.number, offset: c.offset, empty: c.empty };
      if (h.save) return h.root('div', 'flx-loop', h.placeholder(settings, `<div class="flx-loop__item">${h.children()}</div>`));
      const f = loopFields('repeater').find((x) => x.name === (c.field || c.pick));
      const head = h.editor ? `<div class="flx-ed-loop-label">Repeater: ${esc(c.field || c.pick || 'choose a field')}${f && f.sub?.length ? ` · sub fields: ${f.sub.map((s) => `{{row.${esc(s)}}}`).join(' ')}` : ''}</div>` : '';
      return h.root('div', 'flx-loop', head + loopPreview(n, h, 2, 'Drop the elements of one row here'));
    },
  },

  // ==================================================================== Flexible Content (Pro)
  {
    type: 'flex-content',
    name: 'Flexible Content',
    category: 'Dynamic',
    icon: 'layers',
    keywords: 'flexible content layouts sections entryfield acf builder',
    container: true,
    accepts: ['flex-layout'],
    defaults: () => ({
      content: { field: '', where: 'entry', empty: '' },
      children: [node('flex-layout', { layout: 'hero' }, [node('heading', { text: '{{row.title}}', tag: 'h2' }), node('text', { html: '<p>{{row.text}}</p>' })]), node('flex-layout', { layout: 'text_block' }, [node('text', { html: '{{row.content}}' })])],
    }),
    controls: [
      { name: 'pick', label: 'Flexible Content field', type: 'select', options: fieldOptions('flexible_content'), help: 'Picking one fills in the name. Its layouts are listed on each Layout.' },
      { name: 'field', label: 'Field name', type: 'text', placeholder: 'page_sections' },
      { name: 'where', label: 'Read it from', type: 'select', options: [{ value: 'entry', label: 'The entry being viewed' }, { value: 'option', label: 'An options page' }, { value: 'row', label: 'The current row (nested)' }] },
      { name: 'empty', label: 'Text when there are no rows', type: 'text' },
      { type: 'notice', text: 'Add one Layout per layout name of the field and design it with {{row.SUBFIELD}} tokens. Each row of the field is shown with the design of its layout, in the order the editor arranged them.' },
    ],
    onChange: (c, key) => (key === 'pick' && c.pick ? { ...c, field: c.pick, where: (loopFields('flexible_content').find((f) => f.name === c.pick) || {}).options ? 'option' : c.where } : c),
    childTemplate: () => node('flex-layout', { layout: 'layout_name' }, []),
    childName: 'layout',
    render(n, h) {
      const c = n.content;
      const settings = { kind: 'flex', field: c.field || c.pick, where: c.where, empty: c.empty };
      if (h.save) return h.root('div', 'flx-flex', h.placeholder(settings, h.children()));
      return h.root('div', 'flx-flex', h.children() + h.emptyHint('Add a Layout for each layout of the field'));
    },
  },
  {
    type: 'flex-layout',
    name: 'Layout',
    category: 'Dynamic',
    icon: 'rectangle-horizontal',
    container: true,
    hidden: true,
    parents: ['flex-content'],
    defaults: () => ({ content: { layout: 'layout_name' }, children: [] }),
    controls: [
      { name: 'layout', label: 'Layout name (as in the field)', type: 'text' },
      { type: 'notice', text: 'Use the layout’s sub fields with {{row.SUBFIELD}}.' },
    ],
    render(n, h) {
      const name = String(n.content.layout || '').replace(/[^A-Za-z0-9_-]/g, '') || 'layout';
      if (h.save) return `<!--flx:layout:${name}-->${h.root('div', 'flx-flex__row', h.children())}<!--/flx:layout:${name}-->`;
      const f = loopFields('flexible_content').flatMap((x) => x.layouts || []).find((l) => l.name === name);
      const label = `<div class="flx-ed-loop-label">Layout: ${esc(name)}${f && f.sub?.length ? ` · ${f.sub.map((s) => `{{row.${esc(s)}}}`).join(' ')}` : ''}</div>`;
      return h.root('div', 'flx-flex__row', label + h.children() + h.emptyHint('Design this layout'));
    },
  },

  // ==================================================================== Author Box (Pro)
  {
    type: 'author-box',
    name: 'Author Box',
    category: 'Dynamic',
    icon: 'user-round',
    keywords: 'author bio about writer profile avatar',
    defaults: () => ({ content: { layout: 'side', avatar: true, bio: true, link: true, linkText: 'All entries by {{author.name}}', website: false, heading: 'About the author' } }),
    controls: [
      { name: 'heading', label: 'Small heading', type: 'text' },
      { name: 'layout', label: 'Layout', type: 'buttons', options: [{ value: 'side', label: 'Photo left' }, { value: 'top', label: 'Photo on top' }] },
      { name: 'avatar', label: 'Photo', type: 'toggle' },
      { name: 'bio', label: 'Bio', type: 'toggle' },
      { name: 'link', label: 'Link to their entries', type: 'toggle' },
      { name: 'linkText', label: 'Link text', type: 'text', show: (c) => c.link },
      { name: 'website', label: 'Website link', type: 'toggle' },
    ],
    targets: [
      { key: 'avatar', label: 'Photo', selector: '.flx-author__avatar' },
      { key: 'name', label: 'Name', selector: '.flx-author__name' },
      { key: 'bio', label: 'Bio', selector: '.flx-author__bio' },
      { key: 'link', label: 'Links', selector: '.flx-author__links a' },
    ],
    render(n, h) {
      const c = n.content;
      const links = [c.link ? `<a href="{{author.url}}">${esc(c.linkText || 'All entries')}</a>` : '', c.website ? '<a href="{{author.website}}" rel="noopener" target="_blank">Website</a>' : ''].filter(Boolean).join('');
      return h.root(
        'div',
        `flx-author--${c.layout === 'top' ? 'top' : 'side'}`,
        `${c.avatar ? '<img class="flx-author__avatar" src="{{author.avatar}}" alt="" loading="lazy" width="96" height="96">' : ''}<div class="flx-author__body">${c.heading ? `<div class="flx-author__heading">${esc(c.heading)}</div>` : ''}<div class="flx-author__name">{{author.name}}</div>${c.bio ? '<div class="flx-author__bio">{{author.bio}}</div>' : ''}${links ? `<div class="flx-author__links">${links}</div>` : ''}</div>`
      );
    },
  },

  // ==================================================================== Adjacent Entries (Pro)
  {
    type: 'adjacent-entries',
    name: 'Adjacent Entries',
    category: 'Dynamic',
    icon: 'arrow-left-right',
    keywords: 'previous next post navigation adjacent posts',
    defaults: () => ({ content: { prevLabel: 'Previous', nextLabel: 'Next', title: true, image: false, same_term: false, taxonomy: 'category' } }),
    controls: [
      { name: 'prevLabel', label: '“Previous” text', type: 'text' },
      { name: 'nextLabel', label: '“Next” text', type: 'text' },
      { name: 'title', label: 'Show the titles', type: 'toggle' },
      { name: 'image', label: 'Show the featured images', type: 'toggle' },
      { name: 'same_term', label: 'Only within the same category', type: 'toggle' },
      { name: 'taxonomy', label: 'Taxonomy', type: 'select', options: taxonomyOptions, show: (c) => c.same_term },
    ],
    targets: [
      { key: 'item', label: 'Links', selector: '.flx-adjacent__item' },
      { key: 'label', label: 'Labels', selector: '.flx-adjacent__label' },
      { key: 'title', label: 'Titles', selector: '.flx-adjacent__title' },
    ],
    render(n, h) {
      const c = n.content;
      return h.root('div', '', h.dynamic(h.placeholder({ kind: 'adjacent', prevLabel: c.prevLabel, nextLabel: c.nextLabel, title: c.title !== false, image: !!c.image, same_term: !!c.same_term, taxonomy: c.taxonomy })));
    },
  },
];
