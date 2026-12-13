/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { esc, safeUrl, iconSvg, linkAttrs, node, inlineHtml } from './shared.js';
import { buttonAction } from './basic.js';

const rich = (html) => html || '';

export default [
  // ---------------------------------------------------------------- tabs
  {
    type: 'tabs',
    name: 'Tabs',
    category: 'Interactive',
    icon: 'panel-top',
    keywords: 'tabbed panels',
    container: true,
    accepts: ['tab'],
    defaults: () => ({
      content: { layout: 'horizontal', style: 'underline' },
      children: [
        node('tab', { title: 'First tab' }, [node('text', { html: '<p>Content of the first tab. Drop any elements in here.</p>' })]),
        node('tab', { title: 'Second tab' }, [node('text', { html: '<p>Content of the second tab.</p>' })]),
        node('tab', { title: 'Third tab' }, [node('text', { html: '<p>Content of the third tab.</p>' })]),
      ],
    }),
    controls: [
      { name: 'layout', label: 'Layout', type: 'buttons', options: [{ value: 'horizontal', label: 'Horizontal' }, { value: 'vertical', label: 'Vertical' }] },
      { name: 'style', label: 'Tab style', type: 'buttons', options: [{ value: 'underline', label: 'Underline' }, { value: 'pills', label: 'Pills' }, { value: 'boxed', label: 'Boxed' }] },
      { type: 'notice', text: 'Add or rename tabs in the Structure panel, or select a tab and edit its title.' },
    ],
    childTemplate: () => node('tab', { title: 'New tab' }, []),
    childName: 'tab',
    targets: [
      { key: 'nav', label: 'Tab buttons', selector: '.flx-tabs__btn' },
      { key: 'active', label: 'Active tab', selector: '.flx-tabs__btn.is-active' },
      { key: 'panel', label: 'Panels', selector: '.flx-tabs__panels' },
    ],
    render(n, h) {
      const tabs = n.children || [];
      const btns = tabs.map((t, i) => `<button type="button" role="tab" class="flx-tabs__btn${i === 0 ? ' is-active' : ''}" aria-selected="${i === 0}" data-flx-tab="${i}">${t.content?.icon ? iconSvg(t.content.icon) : ''}<span>${esc(t.content?.title || 'Tab ' + (i + 1))}</span></button>`).join('');
      return h.root('div', `flx-tabs--${n.content.layout || 'horizontal'} flx-tabs--${n.content.style || 'underline'}`, `<div class="flx-tabs__nav" role="tablist">${btns}</div><div class="flx-tabs__panels">${h.children()}</div>`, 'data-flx-tabs');
    },
  },
  {
    type: 'tab',
    name: 'Tab',
    category: 'Interactive',
    icon: 'panel-top',
    container: true,
    hidden: true,
    parents: ['tabs'],
    defaults: () => ({ content: { title: 'Tab' }, children: [] }),
    controls: [
      { name: 'title', label: 'Tab title', type: 'text' },
      { name: 'icon', label: 'Icon', type: 'icon' },
    ],
    render: (n, h) => h.root('div', 'flx-tabs__panel', h.children() + h.emptyHint(), 'role="tabpanel"'),
  },
  // ---------------------------------------------------------------- accordion
  {
    type: 'accordion',
    name: 'Accordion',
    category: 'Interactive',
    icon: 'list',
    keywords: 'faq toggle collapse',
    container: true,
    accepts: ['accordion-item'],
    defaults: () => ({
      content: { multiple: false, firstOpen: true, icon: 'plus', faqSchema: true },
      children: [
        node('accordion-item', { title: 'What is included?' }, [node('text', { html: '<p>Answer the question clearly in a couple of sentences.</p>' })]),
        node('accordion-item', { title: 'How long does it take?' }, [node('text', { html: '<p>Most projects are delivered within two to four weeks.</p>' })]),
        node('accordion-item', { title: 'Can I make changes later?' }, [node('text', { html: '<p>Yes — everything is editable visually with FlexiBuild.</p>' })]),
      ],
    }),
    controls: [
      { name: 'multiple', label: 'Allow several open at once', type: 'toggle' },
      { name: 'firstOpen', label: 'First item open', type: 'toggle' },
      { name: 'icon', label: 'Toggle icon', type: 'buttons', options: [{ value: 'plus', label: '+' }, { value: 'chevron', label: '⌄' }, { value: 'none', label: 'None' }] },
      { name: 'faqSchema', label: 'Add FAQ schema (SEO)', type: 'toggle' },
    ],
    childTemplate: () => node('accordion-item', { title: 'New question' }, []),
    childName: 'item',
    targets: [
      { key: 'item', label: 'Item', selector: '.flx-accordion-item' },
      { key: 'title', label: 'Title', selector: '.flx-accordion__title' },
      { key: 'body', label: 'Content', selector: '.flx-accordion__body' },
    ],
    render(n, h) {
      const c = n.content;
      let schema = '';
      if (c.faqSchema && h.save) {
        const qa = (n.children || []).map((it) => ({ '@type': 'Question', name: it.content?.title || '', acceptedAnswer: { '@type': 'Answer', text: textOf(it) } }));
        schema = `<script type="application/ld+json">${JSON.stringify({ '@context': 'https://schema.org', '@type': 'FAQPage', mainEntity: qa }).replace(/</g, '\\u003c')}</script>`;
      }
      return h.root('div', `flx-accordion--icon-${c.icon || 'plus'}`, h.children() + schema, `data-flx-accordion="${c.multiple ? 'multi' : 'single'}"${c.firstOpen ? ' data-flx-first-open' : ''}`);
    },
  },
  {
    type: 'accordion-item',
    name: 'Accordion Item',
    category: 'Interactive',
    icon: 'list',
    container: true,
    hidden: true,
    parents: ['accordion'],
    defaults: () => ({ content: { title: 'Question' }, children: [] }),
    controls: [{ name: 'title', label: 'Title', type: 'text' }],
    render(n, h) {
      return h.root('div', '', `<button type="button" class="flx-accordion__title" aria-expanded="false"><span${h.inline('title')}>${inlineHtml(n.content.title)}</span><span class="flx-accordion__icon" aria-hidden="true"></span></button><div class="flx-accordion__body"><div class="flx-accordion__inner">${h.children()}${h.emptyHint()}</div></div>`);
    },
  },
  // ---------------------------------------------------------------- slider
  {
    type: 'slider',
    name: 'Slider / Carousel',
    category: 'Interactive',
    icon: 'gallery-horizontal',
    keywords: 'carousel slideshow swiper hero',
    container: true,
    accepts: ['slide'],
    defaults: () => ({
      content: { perView: 1, perViewTablet: 1, perViewMobile: 1, gap: 24, autoplay: false, interval: 5, loop: true, arrows: true, dots: true },
      children: [1, 2, 3].map((i) =>
        node('slide', {}, [node('heading', { text: 'Slide ' + i, tag: 'h2' }), node('text', { html: '<p>Drop anything into a slide.</p>' })], { root: { desktop: { padding: { top: '64px', bottom: '64px', left: '40px', right: '40px' }, backgroundColor: 'var(--flx-color-light)', borderRadius: '16px' } } })
      ),
    }),
    controls: [
      { name: 'perView', label: 'Slides per view', type: 'range', min: 1, max: 6 },
      { name: 'perViewTablet', label: 'Per view (tablet)', type: 'range', min: 1, max: 4 },
      { name: 'perViewMobile', label: 'Per view (mobile)', type: 'range', min: 1, max: 3 },
      { name: 'gap', label: 'Gap (px)', type: 'number' },
      { name: 'autoplay', label: 'Autoplay', type: 'toggle' },
      { name: 'interval', label: 'Seconds per slide', type: 'number', show: (c) => c.autoplay },
      { name: 'loop', label: 'Loop', type: 'toggle' },
      { name: 'arrows', label: 'Arrows', type: 'toggle' },
      { name: 'dots', label: 'Dots', type: 'toggle' },
    ],
    childTemplate: () => node('slide', {}, []),
    childName: 'slide',
    targets: [
      { key: 'arrows', label: 'Arrows', selector: '.flx-slider__arrow' },
      { key: 'dots', label: 'Dots', selector: '.flx-slider__dot' },
    ],
    css: (n, base) => {
      const c = n.content;
      return `${base}{--flx-per:${c.perView || 1};--flx-gap:${parseInt(c.gap, 10) || 0}px}@media (max-width:1024px){${base}{--flx-per:${c.perViewTablet || 1}}}@media (max-width:767px){${base}{--flx-per:${c.perViewMobile || 1}}}`;
    },
    render(n, h) {
      const c = n.content;
      const cfg = { autoplay: !!c.autoplay, interval: Number(c.interval) || 5, loop: c.loop !== false };
      const arrows = c.arrows ? `<button type="button" class="flx-slider__arrow flx-slider__arrow--prev" aria-label="Previous">${iconSvg('chevron-left')}</button><button type="button" class="flx-slider__arrow flx-slider__arrow--next" aria-label="Next">${iconSvg('chevron-right')}</button>` : '';
      return h.root('div', '', `<div class="flx-slider__track">${h.children()}</div>${arrows}${c.dots ? '<div class="flx-slider__dots"></div>' : ''}`, `data-flx-slider="${esc(JSON.stringify(cfg))}"`);
    },
  },
  {
    type: 'slide',
    name: 'Slide',
    category: 'Interactive',
    icon: 'rectangle-horizontal',
    container: true,
    hidden: true,
    parents: ['slider'],
    defaults: () => ({ content: {}, children: [] }),
    controls: [{ name: 'link', label: 'Link (whole slide)', type: 'link' }],
    render(n, h) {
      if (n.content.link?.url) return h.root('a', 'flx-slider__slide', h.children() + h.emptyHint(), linkAttrs(n.content.link));
      return h.root('div', 'flx-slider__slide', h.children() + h.emptyHint());
    },
  },
  // ---------------------------------------------------------------- numbers
  {
    type: 'counter',
    name: 'Counter',
    category: 'Interactive',
    icon: 'tally-5',
    keywords: 'number stats count up',
    defaults: () => ({ content: { start: 0, end: 250, duration: 2, prefix: '', suffix: '+', label: 'Happy clients', separator: true } }),
    controls: [
      { name: 'start', label: 'Start', type: 'number' },
      { name: 'end', label: 'End', type: 'number' },
      { name: 'duration', label: 'Duration (s)', type: 'number', step: 0.1 },
      { name: 'prefix', label: 'Prefix', type: 'text' },
      { name: 'suffix', label: 'Suffix', type: 'text' },
      { name: 'label', label: 'Label', type: 'text' },
      { name: 'separator', label: 'Thousands separator', type: 'toggle' },
    ],
    targets: [
      { key: 'number', label: 'Number', selector: '.flx-counter__number' },
      { key: 'label', label: 'Label', selector: '.flx-counter__label' },
    ],
    render(n, h) {
      const c = n.content;
      const end = Number(c.end) || 0;
      const shown = c.separator ? end.toLocaleString('en-US') : String(end);
      return h.root('div', '', `<div class="flx-counter__number">${esc(c.prefix || '')}<span data-flx-count="${end}" data-flx-from="${Number(c.start) || 0}" data-flx-duration="${Number(c.duration) || 2}"${c.separator ? ' data-flx-sep' : ''}>${shown}</span>${esc(c.suffix || '')}</div>${c.label ? `<div class="flx-counter__label">${esc(c.label)}</div>` : ''}`);
    },
  },
  {
    type: 'progress',
    name: 'Progress Bar',
    category: 'Interactive',
    icon: 'chart-bar',
    keywords: 'skill bar percent',
    defaults: () => ({ content: { label: 'Web design', percent: 85, showPercent: true, color: 'var(--flx-color-primary)' } }),
    controls: [
      { name: 'label', label: 'Label', type: 'text' },
      { name: 'percent', label: 'Percent', type: 'range', min: 0, max: 100 },
      { name: 'showPercent', label: 'Show percent', type: 'toggle' },
      { name: 'color', label: 'Bar colour', type: 'color' },
      { name: 'height', label: 'Bar height (px)', type: 'number' },
    ],
    render(n, h) {
      const c = n.content;
      const p = Math.max(0, Math.min(100, Number(c.percent) || 0));
      return h.root('div', '', `<div class="flx-progress__head"><span>${esc(c.label || '')}</span>${c.showPercent ? `<span>${p}%</span>` : ''}</div><div class="flx-progress__track" style="height:${parseInt(c.height, 10) || 10}px" role="progressbar" aria-valuenow="${p}" aria-valuemin="0" aria-valuemax="100"><div class="flx-progress__bar" style="--flx-p:${p}%;background:${esc(c.color || 'var(--flx-color-primary)')}"></div></div>`);
    },
  },
  {
    type: 'countdown',
    name: 'Countdown',
    category: 'Interactive',
    icon: 'timer',
    keywords: 'timer launch sale deadline',
    defaults: () => ({ content: { date: new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 16), expired: 'This offer has ended.', labels: true } }),
    controls: [
      { name: 'date', label: 'Ends at', type: 'datetime' },
      { name: 'labels', label: 'Show labels', type: 'toggle' },
      { name: 'expired', label: 'Message after it ends', type: 'text' },
    ],
    targets: [
      { key: 'box', label: 'Boxes', selector: '.flx-countdown__unit' },
      { key: 'num', label: 'Numbers', selector: '.flx-countdown__num' },
      { key: 'label', label: 'Labels', selector: '.flx-countdown__label' },
    ],
    render(n, h) {
      const c = n.content;
      const units = ['Days', 'Hours', 'Minutes', 'Seconds'].map((u) => `<div class="flx-countdown__unit"><span class="flx-countdown__num" data-u="${u[0].toLowerCase()}">00</span>${c.labels !== false ? `<span class="flx-countdown__label">${u}</span>` : ''}</div>`).join('');
      return h.root('div', '', units, `data-flx-countdown="${esc(c.date || '')}" data-flx-expired="${esc(c.expired || '')}"`);
    },
  },
  // ---------------------------------------------------------------- pricing
  {
    type: 'pricing',
    name: 'Pricing Table',
    category: 'Basic',
    icon: 'badge-dollar-sign',
    keywords: 'plan price package',
    defaults: () => ({
      content: { title: 'Business', description: 'For growing teams', currency: '₱', price: '2,499', period: '/month', features: 'Unlimited pages\nCustom domain\nPriority support\n-White-label reports', buttonText: 'Choose plan', link: { url: '#' }, badge: 'Popular', featured: true },
    }),
    controls: [
      { name: 'title', label: 'Plan name', type: 'text' },
      { name: 'description', label: 'Description', type: 'text' },
      { name: 'currency', label: 'Currency', type: 'text' },
      { name: 'price', label: 'Price', type: 'text', dynamic: true },
      { name: 'oldPrice', label: 'Old price (strikethrough)', type: 'text' },
      { name: 'period', label: 'Period', type: 'text' },
      { name: 'features', label: 'Features (one per line, start with - for “not included”)', type: 'textarea', rows: 6 },
      { name: 'buttonText', label: 'Button text', type: 'text' },
      { name: 'action', label: 'On click', type: 'select', options: [{ value: 'link', label: 'Open link' }, { value: 'popup', label: 'Open popup' }] },
      { name: 'link', label: 'Button link', type: 'link', show: (c) => c.action !== 'popup' },
      { name: 'popup', label: 'Popup', type: 'popup', show: (c) => c.action === 'popup' },
      { name: 'badge', label: 'Ribbon text', type: 'text' },
      { name: 'featured', label: 'Highlight this plan', type: 'toggle' },
    ],
    targets: [
      { key: 'title', label: 'Plan name', selector: '.flx-pricing__title' },
      { key: 'price', label: 'Price', selector: '.flx-pricing__amount' },
      { key: 'features', label: 'Features', selector: '.flx-pricing__features li' },
      { key: 'button', label: 'Button', selector: '.flx-btn' },
    ],
    render(n, h) {
      const c = n.content;
      const feats = String(c.features || '')
        .split('\n')
        .filter((l) => l.trim())
        .map((l) => {
          const off = l.trim().startsWith('-');
          return `<li class="${off ? 'is-off' : ''}">${iconSvg(off ? 'x' : 'check')}<span>${esc(l.trim().replace(/^-\s*/, ''))}</span></li>`;
        })
        .join('');
      return h.root(
        'div',
        c.featured ? 'is-featured' : '',
        `${c.badge ? `<span class="flx-pricing__badge">${esc(c.badge)}</span>` : ''}<div class="flx-pricing__head"><h3 class="flx-pricing__title">${esc(c.title)}</h3>${c.description ? `<p class="flx-pricing__desc">${esc(c.description)}</p>` : ''}</div>` +
          `<div class="flx-pricing__price">${c.oldPrice ? `<del>${esc(c.currency)}${esc(c.oldPrice)}</del>` : ''}<span class="flx-pricing__currency">${esc(c.currency)}</span><span class="flx-pricing__amount">${esc(c.price)}</span><span class="flx-pricing__period">${esc(c.period)}</span></div>` +
          `<ul class="flx-pricing__features">${feats}</ul>${c.buttonText ? `<a class="flx-btn flx-btn--${c.featured ? 'primary' : 'secondary'} flx-btn--md flx-pricing__btn"${buttonAction(c)}>${esc(c.buttonText)}</a>` : ''}`
      );
    },
  },
  // ---------------------------------------------------------------- site parts
  {
    type: 'menu',
    name: 'Menu',
    category: 'Site',
    icon: 'menu',
    keywords: 'navigation nav header links',
    defaults: () => ({ content: { location: 'primary', layout: 'horizontal', mobileOn: 'tablet', align: 'flex-end', mobileStyle: 'dropdown' } }),
    controls: [
      { name: 'location', label: 'Menu location', type: 'menu' },
      { name: 'layout', label: 'Layout', type: 'buttons', options: [{ value: 'horizontal', label: 'Horizontal' }, { value: 'vertical', label: 'Vertical' }] },
      { name: 'align', label: 'Align', type: 'buttons', options: [{ value: 'flex-start', icon: 'align-left' }, { value: 'center', icon: 'align-center' }, { value: 'flex-end', icon: 'align-right' }] },
      { name: 'mobileOn', label: 'Hamburger menu on', type: 'buttons', options: [{ value: 'tablet', label: 'Tablet' }, { value: 'mobile', label: 'Mobile' }, { value: 'never', label: 'Never' }] },
      { name: 'mobileStyle', label: 'Mobile menu', type: 'buttons', options: [{ value: 'dropdown', label: 'Dropdown' }, { value: 'offcanvas', label: 'Off-canvas' }, { value: 'fullscreen', label: 'Full screen' }] },
    ],
    targets: [
      { key: 'link', label: 'Links', selector: '.flx-menu__link' },
      { key: 'active', label: 'Active link', selector: '.is-active > .flx-menu__link' },
      { key: 'sub', label: 'Dropdowns', selector: '.flx-menu__sub' },
      { key: 'toggle', label: 'Hamburger', selector: '.flx-menu__toggle' },
      { key: 'panel', label: 'Mobile panel', selector: '.flx-menu__panel' },
    ],
    forwardRoot: { to: 'link', props: ['color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'fontStyle', 'textDecoration', 'textShadow'] }, // text settings on the whole Menu style its links
    render(n, h) {
      const c = n.content;
      const ph = h.placeholder({ kind: 'menu', location: c.location || 'primary' });
      const cls = `flx-menu--${c.layout || 'horizontal'} flx-menu--mobile-${c.mobileOn || 'tablet'} flx-menu--m-${c.mobileStyle || 'dropdown'}`;
      const inner = `<button type="button" class="flx-menu__toggle" aria-label="Menu" aria-expanded="false"><span></span><span></span><span></span></button><nav class="flx-menu__panel" style="--flx-menu-align:${esc(c.align || 'flex-end')}">${h.dynamic(ph)}</nav>`;
      return h.root('div', cls, inner, 'data-flx-menu');
    },
  },
  {
    type: 'site-logo',
    name: 'Site Logo',
    category: 'Site',
    icon: 'gem',
    keywords: 'brand logo header',
    defaults: () => ({ content: { src: '', text: '{{site.title}}', link: { url: '{{site.url}}' } } }),
    controls: [
      { name: 'src', label: 'Logo image (empty = site title)', type: 'image', dynamic: true },
      { name: 'text', label: 'Text (when no image)', type: 'text', dynamic: true },
      { name: 'link', label: 'Link', type: 'link' },
    ],
    targets: [
      { key: 'img', label: 'Image', selector: 'img' },
      { key: 'text', label: 'Text', selector: '.flx-site-logo__text' },
    ],
    forwardRoot: { to: 'text', props: ['color', 'fontFamily', 'fontSize', 'fontWeight', 'lineHeight', 'letterSpacing', 'textTransform', 'fontStyle', 'textDecoration', 'textShadow'] },
    render(n, h) {
      const c = n.content;
      const inner = c.src ? `<img src="${safeUrl(c.src)}" alt="${esc(c.text || '')}">` : `<span class="flx-site-logo__text">${esc(c.text || '{{site.title}}')}</span>`;
      return h.root('div', '', c.link?.url ? `<a class="flx-site-logo__link"${linkAttrs(c.link)}>${inner}</a>` : inner);
    },
  },
  {
    type: 'search-form',
    name: 'Search Form',
    category: 'Site',
    icon: 'search',
    keywords: 'find',
    defaults: () => ({ content: { placeholder: 'Search…', button: 'Search', showButton: true, iconButton: true } }),
    controls: [
      { name: 'placeholder', label: 'Placeholder', type: 'text' },
      { name: 'showButton', label: 'Show button', type: 'toggle' },
      { name: 'iconButton', label: 'Icon button', type: 'toggle', show: (c) => c.showButton },
      { name: 'button', label: 'Button text', type: 'text', show: (c) => c.showButton && !c.iconButton },
    ],
    targets: [
      { key: 'input', label: 'Input', selector: '.flx-search-form__input' },
      { key: 'button', label: 'Button', selector: '.flx-search-form__btn' },
    ],
    forwardRoot: { to: 'input', props: ['color', 'fontFamily', 'fontSize', 'fontWeight', 'letterSpacing', 'fontStyle', 'textTransform'] }, // text settings on the whole form style the typed text
    render(n, h) {
      const c = n.content;
      const btn = c.showButton ? `<button type="submit" class="flx-search-form__btn" aria-label="Search">${c.iconButton ? iconSvg('search') : esc(c.button)}</button>` : '';
      return h.root('form', '', `<input class="flx-search-form__input" type="search" name="s" placeholder="${esc(c.placeholder || '')}" value="{{search}}" aria-label="Search">${btn}`, `role="search" method="get" action="{{site.url}}"`);
    },
  },
  {
    type: 'global-block',
    name: 'Global Block',
    category: 'Site',
    icon: 'component',
    keywords: 'reusable symbol template part',
    defaults: () => ({ content: { block: '' } }),
    controls: [
      { name: 'block', label: 'Global block', type: 'block' },
      { type: 'notice', text: 'Edit the block itself under FlexiBuild → Global Blocks; changes appear everywhere it is used.' },
    ],
    render(n, h) {
      const id = parseInt(n.content.block, 10) || 0;
      if (!id) return h.editor ? h.root('div', 'flx-empty-ph', 'Choose a global block on the left.') : '';
      const ph = h.placeholder({ kind: 'block', id });
      return h.editor ? h.serverPreview(ph) : h.root('div', '', ph);
    },
  },
  {
    type: 'widget-area',
    name: 'Block Area',
    category: 'Site',
    icon: 'panel-right',
    keywords: 'sidebar widgets region content blocks area',
    defaults: () => ({ content: { name: 'sidebar' } }),
    controls: [{ name: 'name', label: 'Content block area', type: 'area' }],
    render(n, h) {
      const ph = h.placeholder({ kind: 'region', name: n.content.name || 'sidebar' });
      return h.editor ? h.serverPreview(ph) : h.root('div', '', ph);
    },
  },
];

function textOf(n) {
  let s = '';
  const rec = (x) => {
    const c = x.content || {};
    for (const k of ['text', 'html', 'title']) if (typeof c[k] === 'string' && x !== n) s += ' ' + c[k];
    (x.children || []).forEach(rec);
  };
  rec(n);
  return s.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
}
