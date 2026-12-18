/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { esc, safeUrl, iconSvg, linkWrap, linkAttrs, tagOptions, inlineHtml } from './shared.js';
import { PLACEHOLDER_IMG } from '../render.js';

const btnVariants = [
  { value: 'primary', label: 'Primary' },
  { value: 'secondary', label: 'Secondary' },
  { value: 'outline', label: 'Outline' },
  { value: 'text', label: 'Text link' },
  { value: 'custom', label: 'Custom (Design tab)' },
];

function buttonHtml(c, h, cls = 'flx-button') {
  const icon = c.icon ? `<span class="${cls}__icon">${iconSvg(c.icon)}</span>` : '';
  const text = `<span class="${cls}__text"${h ? h.inline('text') : ''}>${inlineHtml(c.text)}</span>`;
  return c.iconPosition === 'after' ? text + icon : icon + text;
}

export function buttonAction(c) {
  if (c.action === 'popup' && c.popup) return ` href="#flx-popup-${parseInt(c.popup, 10)}" data-flx-open-popup="${parseInt(c.popup, 10)}"`;
  if (c.action === 'close-popup') return ' href="#" data-flx-popup-close';
  if (c.action === 'scroll' && c.anchor) return ` href="#${esc(String(c.anchor).replace(/^#/, ''))}" data-flx-scroll`;
  return linkAttrs(c.link) || ' href="#"';
}

const actionControls = [
  { name: 'action', label: 'On click', type: 'select', options: [{ value: 'link', label: 'Open link' }, { value: 'popup', label: 'Open popup' }, { value: 'close-popup', label: 'Close popup' }, { value: 'scroll', label: 'Scroll to section' }] },
  { name: 'link', label: 'Link', type: 'link', show: (c) => !c.action || c.action === 'link' },
  { name: 'popup', label: 'Popup', type: 'popup', show: (c) => c.action === 'popup' },
  { name: 'anchor', label: 'Section CSS ID', type: 'text', placeholder: 'contact', show: (c) => c.action === 'scroll' },
];

export default [
  {
    type: 'heading',
    name: 'Heading',
    category: 'Basic',
    icon: 'heading',
    keywords: 'title h1 h2 h3',
    defaults: () => ({ content: { text: 'Add your heading here', tag: 'h2' } }),
    controls: [
      { name: 'text', label: 'Text', type: 'textarea', dynamic: true, rows: 2 },
      { name: 'tag', label: 'HTML tag', type: 'buttons', options: tagOptions(['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div']) },
      { name: 'link', label: 'Link', type: 'link' },
    ],
    render(n, h) {
      const c = n.content;
      const tag = /^(h[1-6]|p|div|span)$/.test(c.tag) ? c.tag : 'h2';
      const text = inlineHtml(c.text);
      return h.root(tag, '', c.link?.url ? linkWrap(c.link, `<span${h.inline('text')}>${text}</span>`, 'flx-heading__link') : `<span${h.inline('text')}>${text}</span>`);
    },
  },
  {
    type: 'text',
    name: 'Text',
    category: 'Basic',
    icon: 'text',
    keywords: 'paragraph rich editor content',
    defaults: () => ({ content: { html: '<p>Start writing here. Double-click to edit the text right on the page, or use the editor on the left.</p>' } }),
    controls: [{ name: 'html', label: 'Text', type: 'richtext', dynamic: true }],
    targets: [{ key: 'links', label: 'Links', selector: 'a' }],
    render(n, h) {
      return h.root('div', '', `<div class="flx-text__inner"${h.inline('html')}>${n.content.html || ''}</div>`);
    },
  },
  {
    type: 'button',
    name: 'Button',
    category: 'Basic',
    icon: 'mouse-pointer-2',
    keywords: 'link cta call to action',
    sizeTarget: 'button', // Width / Height size the button itself; Align places it in its column
    sizeLabel: 'button',
    alignMode: 'content',
    fullProp: 'full', // the Content → Full width toggle counts as Align → Full width
    forwardRoot: { to: 'button' }, // colours, text, background and borders on the whole element style the button
    defaults: () => ({ content: { text: 'Click here', variant: 'primary', size: 'md', action: 'link', link: { url: '#' }, iconPosition: 'after' } }),
    controls: [
      { name: 'text', label: 'Text', type: 'text', dynamic: true },
      ...actionControls,
      { name: 'variant', label: 'Style', type: 'select', options: btnVariants },
      { name: 'size', label: 'Size', type: 'buttons', options: [{ value: 'sm', label: 'S' }, { value: 'md', label: 'M' }, { value: 'lg', label: 'L' }, { value: 'xl', label: 'XL' }] },
      { name: 'icon', label: 'Icon', type: 'icon' },
      { name: 'iconPosition', label: 'Icon position', type: 'buttons', show: (c) => !!c.icon, options: [{ value: 'before', label: 'Before' }, { value: 'after', label: 'After' }] },
      { name: 'full', label: 'Full width', type: 'toggle' },
    ],
    targets: [
      { key: 'button', label: 'Button', selector: '.flx-button__btn' },
      { key: 'icon', label: 'Icon', selector: '.flx-button__icon' },
    ],
    render(n, h) {
      const c = n.content;
      return h.root(
        'div',
        c.full ? 'flx-button--full' : '',
        `<a class="flx-button__btn flx-btn flx-btn--${esc(c.variant || 'primary')} flx-btn--${esc(c.size || 'md')}"${buttonAction(c)}>${buttonHtml(c, h, 'flx-button')}</a>`
      );
    },
  },
  {
    type: 'button-group',
    name: 'Button Group',
    category: 'Basic',
    icon: 'rectangle-horizontal',
    keywords: 'buttons ctas',
    defaults: () => ({
      content: {
        items: [
          { text: 'Get started', variant: 'primary', link: { url: '#' } },
          { text: 'Learn more', variant: 'secondary', link: { url: '#' } },
        ],
        size: 'md',
        align: 'flex-start',
      },
    }),
    controls: [
      { name: 'items', label: 'Buttons', type: 'repeater', titleField: 'text', fields: [{ name: 'text', label: 'Text', type: 'text' }, ...actionControls, { name: 'variant', label: 'Style', type: 'select', options: btnVariants }, { name: 'icon', label: 'Icon', type: 'icon' }], newItem: () => ({ text: 'Button', variant: 'primary', link: { url: '#' } }) },
      { name: 'size', label: 'Size', type: 'buttons', options: [{ value: 'sm', label: 'S' }, { value: 'md', label: 'M' }, { value: 'lg', label: 'L' }] },
      { name: 'align', label: 'Align', type: 'buttons', options: [{ value: 'flex-start', icon: 'align-left' }, { value: 'center', icon: 'align-center' }, { value: 'flex-end', icon: 'align-right' }] },
    ],
    targets: [{ key: 'buttons', label: 'Buttons', selector: '.flx-btn' }],
    forwardRoot: { to: 'buttons' }, // colours, text, background and borders on the whole group style each button
    render(n, h) {
      const c = n.content;
      const items = (c.items || []).map((b) => `<a class="flx-btn flx-btn--${esc(b.variant || 'primary')} flx-btn--${esc(c.size || 'md')}"${buttonAction(b)}>${buttonHtml({ ...b, iconPosition: 'after' }, null, 'flx-btn')}</a>`).join('');
      return h.root('div', '', items, c.align ? `style="justify-content:var(--flx-align,${esc(c.align)})"` : '');
    },
  },
  {
    type: 'image',
    name: 'Image',
    category: 'Basic',
    icon: 'image',
    keywords: 'photo picture img',
    sizeTarget: 'img', // Width / Height at the top of the Design tab size the picture
    sizeLabel: 'image',
    defaults: () => ({ content: { src: '', alt: '', lazy: true } }),
    controls: [
      { name: 'src', label: 'Image', type: 'image', dynamic: true },
      { name: 'alt', label: 'Alt text', type: 'text', dynamic: true },
      { name: 'caption', label: 'Caption', type: 'text', dynamic: true },
      { name: 'link', label: 'Link', type: 'link' },
      { name: 'lightbox', label: 'Open in lightbox on click', type: 'toggle', show: (c) => !c.link?.url },
      { name: 'lazy', label: 'Lazy load', type: 'toggle' },
    ],
    targets: [
      { key: 'img', label: 'Image', selector: 'img' },
      { key: 'caption', label: 'Caption', selector: 'figcaption' },
    ],
    render(n, h) {
      const c = n.content;
      const src = c.src || (h.editor ? PLACEHOLDER_IMG : '');
      if (!src) return '';
      let img = `<img class="flx-image__img" src="${safeUrl(src)}" alt="${esc(c.alt || '')}"${c.lazy !== false ? ' loading="lazy"' : ''} decoding="async">`;
      if (c.link?.url) img = linkWrap(c.link, img);
      else if (c.lightbox) img = `<a href="${safeUrl(src)}" data-flx-lightbox>${img}</a>`;
      return h.root('figure', '', img + (c.caption ? `<figcaption class="flx-image__caption">${esc(c.caption)}</figcaption>` : ''));
    },
  },
  {
    type: 'icon',
    name: 'Icon',
    category: 'Basic',
    icon: 'star',
    keywords: 'svg symbol',
    defaults: () => ({ content: { icon: 'star', view: 'default', link: {} } }),
    controls: [
      { name: 'icon', label: 'Icon', type: 'icon' },
      { name: 'view', label: 'View', type: 'buttons', options: [{ value: 'default', label: 'Plain' }, { value: 'stacked', label: 'Filled' }, { value: 'framed', label: 'Framed' }] },
      { name: 'shape', label: 'Shape', type: 'buttons', show: (c) => c.view !== 'default', options: [{ value: 'circle', label: 'Circle' }, { value: 'square', label: 'Square' }] },
      { name: 'link', label: 'Link', type: 'link' },
      { type: 'notice', text: 'Icon size = Design → Typography → Size. Colour = Typography → Color.' },
    ],
    render(n, h) {
      const c = n.content;
      const inner = `<span class="flx-icon__wrap flx-icon--${esc(c.view || 'default')} flx-icon--${esc(c.shape || 'circle')}">${iconSvg(c.icon || 'star')}</span>`;
      return h.root('div', '', linkWrap(c.link, inner));
    },
  },
  {
    type: 'icon-box',
    name: 'Icon Box',
    category: 'Basic',
    icon: 'square-check',
    keywords: 'feature card service image box',
    defaults: () => ({ content: { media: 'icon', icon: 'zap', title: 'Fast & reliable', text: 'Describe the feature in a sentence or two so visitors understand the benefit.', titleTag: 'h3', position: 'top', align: 'left' } }),
    controls: [
      { name: 'media', label: 'Media', type: 'buttons', options: [{ value: 'icon', label: 'Icon' }, { value: 'image', label: 'Image' }, { value: 'none', label: 'None' }] },
      { name: 'icon', label: 'Icon', type: 'icon', show: (c) => (c.media || 'icon') === 'icon' },
      { name: 'image', label: 'Image', type: 'image', show: (c) => c.media === 'image' },
      { name: 'title', label: 'Title', type: 'text', dynamic: true },
      { name: 'titleTag', label: 'Title tag', type: 'buttons', options: tagOptions(['h2', 'h3', 'h4', 'h5', 'p']) },
      { name: 'text', label: 'Description', type: 'textarea', dynamic: true },
      { name: 'link', label: 'Link', type: 'link' },
      { name: 'linkText', label: 'Link text', type: 'text', show: (c) => !!c.link?.url },
      { name: 'position', label: 'Media position', type: 'buttons', options: [{ value: 'top', label: 'Top' }, { value: 'left', label: 'Left' }, { value: 'right', label: 'Right' }] },
      { name: 'align', label: 'Align', type: 'buttons', options: [{ value: 'left', icon: 'align-left' }, { value: 'center', icon: 'align-center' }, { value: 'right', icon: 'align-right' }] },
    ],
    targets: [
      { key: 'icon', label: 'Icon', selector: '.flx-icon-box__media' },
      { key: 'title', label: 'Title', selector: '.flx-icon-box__title' },
      { key: 'text', label: 'Description', selector: '.flx-icon-box__text' },
      { key: 'more', label: 'Link', selector: '.flx-icon-box__more' },
    ],
    forwardRoot: { to: 'icon', props: ['color'], copy: true }, // a colour on the whole element also colours the icon
    render(n, h) {
      const c = n.content;
      const tag = /^(h[1-6]|p)$/.test(c.titleTag) ? c.titleTag : 'h3';
      const media = c.media === 'none' ? '' : c.media === 'image' ? `<div class="flx-icon-box__media flx-icon-box__media--img"><img src="${safeUrl(c.image || (h.editor ? PLACEHOLDER_IMG : ''))}" alt="" loading="lazy"></div>` : `<div class="flx-icon-box__media">${iconSvg(c.icon || 'zap')}</div>`;
      const title = c.title ? `<${tag} class="flx-icon-box__title"><span${h.inline('title')}>${c.link?.url && !c.linkText ? linkWrap(c.link, inlineHtml(c.title)) : inlineHtml(c.title)}</span></${tag}>` : '';
      const text = c.text ? `<div class="flx-icon-box__text"${h.inline('text')}>${inlineHtml(c.text)}</div>` : '';
      const more = c.link?.url && c.linkText ? `<a class="flx-icon-box__more"${linkAttrs(c.link)}>${esc(c.linkText)} ${iconSvg('arrow-right')}</a>` : '';
      return h.root('div', `flx-icon-box--${c.position || 'top'} flx-align-${c.align || 'left'}`, `${media}<div class="flx-icon-box__body">${title}${text}${more}</div>`);
    },
  },
  {
    type: 'icon-list',
    name: 'Icon List',
    category: 'Basic',
    icon: 'list-checks',
    keywords: 'bullets features checklist',
    defaults: () => ({ content: { icon: 'check', layout: 'vertical', items: [{ text: 'First benefit' }, { text: 'Second benefit' }, { text: 'Third benefit' }] } }),
    controls: [
      { name: 'items', label: 'Items', type: 'repeater', titleField: 'text', fields: [{ name: 'text', label: 'Text', type: 'text', dynamic: true }, { name: 'icon', label: 'Icon (optional)', type: 'icon' }, { name: 'link', label: 'Link', type: 'link' }], newItem: () => ({ text: 'List item' }) },
      { name: 'icon', label: 'Default icon', type: 'icon' },
      { name: 'layout', label: 'Layout', type: 'buttons', options: [{ value: 'vertical', label: 'Vertical' }, { value: 'inline', label: 'Inline' }] },
      { name: 'divider', label: 'Dividers between items', type: 'toggle' },
    ],
    targets: [
      { key: 'item', label: 'Item', selector: '.flx-icon-list__item' },
      { key: 'icon', label: 'Icon', selector: '.flx-icon-list__icon' },
      { key: 'text', label: 'Text', selector: '.flx-icon-list__text' },
    ],
    forwardRoot: { to: 'icon', props: ['color'], copy: true },
    render(n, h) {
      const c = n.content;
      const items = (c.items || [])
        .map((it) => {
          const inner = `<span class="flx-icon-list__icon">${iconSvg(it.icon || c.icon || 'check')}</span><span class="flx-icon-list__text">${inlineHtml(it.text)}</span>`;
          return `<li class="flx-icon-list__item">${linkWrap(it.link, inner, 'flx-icon-list__link')}</li>`;
        })
        .join('');
      return h.root('ul', `flx-icon-list--${c.layout || 'vertical'}${c.divider ? ' flx-icon-list--divider' : ''}`, items);
    },
  },
  {
    type: 'video',
    name: 'Video',
    category: 'Media',
    icon: 'circle-play',
    keywords: 'youtube vimeo mp4 embed',
    defaults: () => ({ content: { source: 'youtube', url: 'https://www.youtube.com/watch?v=aqz-KE-bpKQ', controls: true, ratio: '16 / 9' } }),
    controls: [
      { name: 'source', label: 'Source', type: 'buttons', options: [{ value: 'youtube', label: 'YouTube' }, { value: 'vimeo', label: 'Vimeo' }, { value: 'file', label: 'File / URL' }] },
      { name: 'url', label: 'Video URL', type: 'text', dynamic: true },
      { name: 'poster', label: 'Cover image (click to play)', type: 'image' },
      { name: 'ratio', label: 'Aspect ratio', type: 'select', options: ['16 / 9', '4 / 3', '1 / 1', '9 / 16', '21 / 9'].map((v) => ({ value: v, label: v.replace(/ /g, '') })) },
      { name: 'autoplay', label: 'Autoplay (muted)', type: 'toggle' },
      { name: 'loop', label: 'Loop', type: 'toggle' },
      { name: 'controls', label: 'Show controls', type: 'toggle' },
    ],
    render(n, h) {
      const c = n.content;
      const style = `aspect-ratio:${esc(c.ratio || '16 / 9')}`;
      // YouTube/Vimeo address from dynamic data: the embed is built on the server once the value is known.
      if (c.source !== 'file' && /\{\{/.test(String(c.url || ''))) {
        const ph = h.placeholder({ kind: 'video_embed', source: c.source, url: c.url, autoplay: !!c.autoplay, loop: !!c.loop, controls: c.controls !== false });
        const media = h.editor ? `<div class="flx-editor-shield"></div><div class="flx-empty-ph">Video from dynamic data: ${esc(c.url)}</div>` : ph;
        return h.root('div', '', `<div class="flx-video__frame" style="${style}">${media}</div>`);
      }
      const src = videoEmbed(c);
      let media;
      if (c.source === 'file') {
        media = `<video class="flx-video__media" src="${safeUrl(c.url)}"${c.poster ? ` poster="${safeUrl(c.poster)}"` : ''}${c.controls !== false ? ' controls' : ''}${c.autoplay ? ' autoplay muted playsinline' : ''}${c.loop ? ' loop' : ''} preload="metadata"></video>`;
      } else if (c.poster && !c.autoplay) {
        media = `<button type="button" class="flx-video__cover" data-flx-video-src="${esc(src + (src.includes('?') ? '&' : '?') + 'autoplay=1')}" style="background-image:url('${safeUrl(c.poster)}')" aria-label="Play video"><span class="flx-video__play">${iconSvg('play')}</span></button>`;
      } else {
        media = src ? `<iframe class="flx-video__media" src="${esc(src)}" title="Video" loading="lazy" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; fullscreen" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen></iframe>` : '';
      }
      if (h.editor && c.source !== 'file') media = `<div class="flx-editor-shield"></div>` + media;
      return h.root('div', '', `<div class="flx-video__frame" style="${style}">${media}</div>`);
    },
  },
  {
    type: 'gallery',
    name: 'Gallery',
    category: 'Media',
    icon: 'images',
    keywords: 'images grid photos lightbox',
    defaults: () => ({ content: { images: [], columns: 3, lightbox: true, ratio: '1 / 1', captions: false } }),
    controls: [
      { name: 'images', label: 'Images', type: 'repeater', titleField: 'caption', fields: [{ name: 'src', label: 'Image', type: 'image' }, { name: 'alt', label: 'Alt text', type: 'text' }, { name: 'caption', label: 'Caption', type: 'text' }], newItem: () => ({ src: '' }) },
      { name: 'columns', label: 'Columns', type: 'range', min: 1, max: 8 },
      { name: 'columnsMobile', label: 'Columns on mobile', type: 'range', min: 1, max: 4 },
      { name: 'ratio', label: 'Image ratio', type: 'select', options: [{ value: '', label: 'Original' }, { value: '1 / 1', label: 'Square' }, { value: '4 / 3', label: '4:3' }, { value: '3 / 2', label: '3:2' }, { value: '16 / 9', label: '16:9' }, { value: '3 / 4', label: 'Portrait' }] },
      { name: 'lightbox', label: 'Lightbox', type: 'toggle' },
      { name: 'captions', label: 'Show captions', type: 'toggle' },
    ],
    targets: [{ key: 'img', label: 'Images', selector: 'img' }],
    css: (n, base) => `${base}{--flx-gal-cols:${parseInt(n.content.columns, 10) || 3}}@media (max-width:767px){${base}{--flx-gal-cols:${parseInt(n.content.columnsMobile, 10) || 2}}}`,
    render(n, h) {
      const c = n.content;
      let imgs = c.images || [];
      if (!imgs.length && h.editor) imgs = [{ src: PLACEHOLDER_IMG }, { src: PLACEHOLDER_IMG }, { src: PLACEHOLDER_IMG }];
      const ratio = c.ratio ? ` style="aspect-ratio:${esc(c.ratio)}"` : '';
      const items = imgs
        .filter((i) => i.src)
        .map((i) => {
          const img = `<img src="${safeUrl(i.src)}" alt="${esc(i.alt || '')}" loading="lazy"${ratio}>`;
          const inner = c.lightbox ? `<a href="${safeUrl(i.src)}" data-flx-lightbox="g-${n.id}"${i.caption ? ` data-caption="${esc(i.caption)}"` : ''}>${img}</a>` : img;
          return `<figure class="flx-gallery__item">${inner}${c.captions && i.caption ? `<figcaption>${esc(i.caption)}</figcaption>` : ''}</figure>`;
        })
        .join('');
      return h.root('div', '', items);
    },
  },
  {
    type: 'code',
    name: 'Code / HTML',
    category: 'Advanced',
    icon: 'code',
    keywords: 'html embed script custom',
    defaults: () => ({ content: { code: '<div style="padding:24px;border:1px dashed #94a3b8;text-align:center">Custom HTML</div>' } }),
    controls: [
      { name: 'code', label: 'HTML', type: 'code', lang: 'html' },
      { type: 'notice', text: 'Scripts run on the live site only, not inside the builder.' },
    ],
    render: (n, h) => h.root('div', '', n.content.code || ''),
  },
  {
    type: 'shortcode',
    name: 'Shortcode',
    category: 'Advanced',
    icon: 'braces',
    keywords: 'extension plugin embed',
    defaults: () => ({ content: { code: '[recent_entries number="3"]' } }),
    controls: [{ name: 'code', label: 'Shortcode', type: 'textarea', rows: 3 }],
    render(n, h) {
      const ph = h.placeholder({ kind: 'shortcode', code: n.content.code || '' });
      return h.editor ? h.serverPreview(ph) : h.root('div', '', ph);
    },
  },
  {
    type: 'map',
    name: 'Google Map',
    category: 'Media',
    icon: 'map-pin',
    keywords: 'location address embed',
    defaults: () => ({ content: { address: 'Tagbilaran City, Bohol', zoom: 14, height: '400' } }),
    controls: [
      { name: 'address', label: 'Address or coordinates', type: 'text', dynamic: true },
      { name: 'zoom', label: 'Zoom', type: 'range', min: 1, max: 20 },
      { name: 'height', label: 'Height (px)', type: 'number' },
      { name: 'grayscale', label: 'Grayscale', type: 'toggle' },
    ],
    render(n, h) {
      const c = n.content;
      // Keep {{dynamic data}} intact so the server can fill it in (and URL-encode it).
      const q = String(c.address || '').split(/(\{\{[^}]*\}\})/).map((p, i) => (i % 2 ? p.replace('}}', ':url}}').replace(':url:url', ':url') : encodeURIComponent(p))).join('');
      const src = `https://maps.google.com/maps?q=${q}&z=${parseInt(c.zoom, 10) || 14}&output=embed`;
      return h.root('div', c.grayscale ? 'flx-map--gray' : '', `${h.editor ? '<div class="flx-editor-shield"></div>' : ''}<iframe src="${esc(src)}" style="height:${parseInt(c.height, 10) || 400}px" loading="lazy" title="Map" referrerpolicy="no-referrer-when-downgrade"></iframe>`);
    },
  },
  {
    type: 'social-icons',
    name: 'Social Icons',
    category: 'Basic',
    icon: 'share-2',
    keywords: 'facebook instagram twitter youtube linkedin follow',
    defaults: () => ({
      content: {
        items: [
          { icon: 'facebook', url: 'https://facebook.com/', label: 'Facebook' },
          { icon: 'instagram', url: 'https://instagram.com/', label: 'Instagram' },
          { icon: 'youtube', url: 'https://youtube.com/', label: 'YouTube' },
          { icon: 'linkedin', url: 'https://linkedin.com/', label: 'LinkedIn' },
        ],
        shape: 'circle',
        view: 'stacked',
        brandColors: true,
      },
    }),
    controls: [
      { name: 'items', label: 'Profiles', type: 'repeater', titleField: 'label', fields: [{ name: 'icon', label: 'Icon', type: 'icon' }, { name: 'label', label: 'Name', type: 'text' }, { name: 'url', label: 'URL', type: 'text' }], newItem: () => ({ icon: 'globe', url: 'https://', label: 'Website' }) },
      { name: 'view', label: 'View', type: 'buttons', options: [{ value: 'plain', label: 'Plain' }, { value: 'stacked', label: 'Filled' }, { value: 'framed', label: 'Framed' }] },
      { name: 'shape', label: 'Shape', type: 'buttons', options: [{ value: 'circle', label: 'Circle' }, { value: 'rounded', label: 'Rounded' }, { value: 'square', label: 'Square' }] },
      { name: 'brandColors', label: 'Brand colours', type: 'toggle' },
    ],
    targets: [{ key: 'icon', label: 'Icons', selector: '.flx-social__link' }],
    forwardRoot: { to: 'icon', props: ['color', 'fontSize'] }, // colour and size on the whole element style the icons
    render(n, h) {
      const c = n.content;
      const items = (c.items || []).map((i) => `<a class="flx-social__link flx-social--${esc(i.icon)}" href="${safeUrl(i.url)}" target="_blank" rel="noopener" aria-label="${esc(i.label || i.icon)}">${iconSvg(i.icon || 'globe')}</a>`).join('');
      return h.root('div', `flx-social--${c.view || 'stacked'} flx-social--${c.shape || 'circle'}${c.brandColors ? ' flx-social--brand' : ''}`, items);
    },
  },
  {
    type: 'star-rating',
    name: 'Star Rating',
    category: 'Basic',
    icon: 'star',
    keywords: 'review score',
    defaults: () => ({ content: { rating: 4.5, max: 5, label: '' } }),
    controls: [
      { name: 'rating', label: 'Rating', type: 'number', step: 0.1, min: 0 },
      { name: 'max', label: 'Out of', type: 'number', min: 1, max: 10 },
      { name: 'label', label: 'Label', type: 'text' },
      { name: 'color', label: 'Star colour', type: 'color' },
    ],
    targets: [
      { key: 'stars', label: 'Stars', selector: '.flx-star-rating__stars' },
      { key: 'label', label: 'Label', selector: '.flx-star-rating__label' },
    ],
    forwardRoot: { to: 'stars', props: ['color', 'fontSize'] }, // colour and size on the whole element style the stars
    render(n, h) {
      const c = n.content;
      const max = Math.min(10, parseInt(c.max, 10) || 5);
      const r = Math.max(0, Math.min(max, parseFloat(c.rating) || 0));
      let stars = '';
      for (let i = 1; i <= max; i++) {
        const fill = Math.max(0, Math.min(1, r - (i - 1)));
        stars += `<span class="flx-star" style="--fill:${Math.round(fill * 100)}%">★</span>`;
      }
      return h.root('div', '', `<span class="flx-star-rating__stars" role="img" aria-label="Rated ${r} out of ${max}"${c.color ? ` style="--flx-star:${esc(c.color)}"` : ''}>${stars}</span>${c.label ? `<span class="flx-star-rating__label">${esc(c.label)}</span>` : ''}`);
    },
  },
  {
    type: 'alert',
    name: 'Alert',
    category: 'Basic',
    icon: 'info',
    keywords: 'notice message callout',
    defaults: () => ({ content: { kind: 'info', title: 'Heads up!', text: 'This is an important message for your visitors.', dismissible: false } }),
    controls: [
      { name: 'kind', label: 'Type', type: 'buttons', options: [{ value: 'info', label: 'Info' }, { value: 'success', label: 'Success' }, { value: 'warning', label: 'Warning' }, { value: 'danger', label: 'Danger' }] },
      { name: 'title', label: 'Title', type: 'text' },
      { name: 'text', label: 'Text', type: 'textarea' },
      { name: 'dismissible', label: 'Can be closed', type: 'toggle' },
    ],
    render(n, h) {
      const c = n.content;
      const icon = { info: 'info', success: 'circle-check', warning: 'triangle-alert', danger: 'circle-x' }[c.kind] || 'info';
      return h.root('div', `flx-alert--${esc(c.kind || 'info')}`, `<span class="flx-alert__icon">${iconSvg(icon) || iconSvg('info')}</span><div class="flx-alert__body">${c.title ? `<strong class="flx-alert__title">${esc(c.title)}</strong>` : ''}<div class="flx-alert__text">${inlineHtml(c.text)}</div></div>${c.dismissible ? '<button type="button" class="flx-alert__close" data-flx-dismiss aria-label="Close">×</button>' : ''}`, 'role="alert"');
    },
  },
  {
    type: 'testimonial',
    name: 'Testimonial',
    category: 'Basic',
    icon: 'quote',
    keywords: 'review quote customer',
    defaults: () => ({ content: { quote: 'Working with this team was the best decision we made this year. Our new site loads fast and our customers love it.', name: 'Maria Santos', role: 'Owner, Bohol Coffee Co.', avatar: '', rating: 5, align: 'left' } }),
    controls: [
      { name: 'quote', label: 'Quote', type: 'textarea', rows: 4 },
      { name: 'name', label: 'Name', type: 'text' },
      { name: 'role', label: 'Role / company', type: 'text' },
      { name: 'avatar', label: 'Photo', type: 'image' },
      { name: 'rating', label: 'Stars (0 = hide)', type: 'range', min: 0, max: 5 },
      { name: 'align', label: 'Align', type: 'buttons', options: [{ value: 'left', icon: 'align-left' }, { value: 'center', icon: 'align-center' }] },
    ],
    targets: [
      { key: 'quote', label: 'Quote', selector: '.flx-testimonial__quote' },
      { key: 'name', label: 'Name', selector: '.flx-testimonial__name' },
      { key: 'avatar', label: 'Photo', selector: '.flx-testimonial__avatar' },
    ],
    render(n, h) {
      const c = n.content;
      const stars = parseInt(c.rating, 10) ? `<div class="flx-testimonial__stars">${'★'.repeat(parseInt(c.rating, 10))}</div>` : '';
      const avatar = c.avatar ? `<img class="flx-testimonial__avatar" src="${safeUrl(c.avatar)}" alt="${esc(c.name)}" loading="lazy">` : `<span class="flx-testimonial__avatar flx-testimonial__avatar--initial">${esc(String(c.name || '?').charAt(0))}</span>`;
      return h.root('figure', `flx-align-${c.align || 'left'}`, `${stars}<blockquote class="flx-testimonial__quote"${h.inline('quote')}>${inlineHtml(c.quote)}</blockquote><figcaption class="flx-testimonial__author">${avatar}<span><strong class="flx-testimonial__name">${esc(c.name)}</strong><span class="flx-testimonial__role">${esc(c.role)}</span></span></figcaption>`);
    },
  },
];

export function videoEmbed(c) {
  const url = String(c.url || '');
  const params = [];
  if (c.autoplay) params.push('autoplay=1', 'mute=1', 'muted=1');
  if (c.loop) params.push('loop=1');
  if (c.controls === false) params.push('controls=0');
  if (c.source === 'youtube') {
    const m = url.match(/(?:youtu\.be\/|v=|embed\/|shorts\/)([\w-]{6,})/);
    if (!m) return '';
    if (c.loop) params.push('playlist=' + m[1]);
    return `https://www.youtube-nocookie.com/embed/${m[1]}?rel=0&${params.join('&')}`;
  }
  if (c.source === 'vimeo') {
    const m = url.match(/vimeo\.com\/(?:video\/)?(\d+)/);
    return m ? `https://player.vimeo.com/video/${m[1]}?${params.join('&')}` : '';
  }
  return url;
}
