/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Basic Slider (Free) and Advanced Slider (Pro): image/hero sliders built from a list of slides.
// (The container "Slider / Carousel", where each slide holds any elements, is in advanced.js.)
import { esc, safeUrl, iconSvg, linkAttrs, inlineHtml } from './shared.js';
import { PLACEHOLDER_IMG } from '../render.js';

const SAMPLE = [
  { image: '', title: 'Welcome to our site', text: 'Tell visitors what you do in one clear sentence.', button: 'Learn more', link: { url: '#' } },
  { image: '', title: 'Quality you can trust', text: 'Show your best work, offers or news on each slide.', button: 'See our work', link: { url: '#' } },
  { image: '', title: 'Ready to start?', text: 'Add a call to action that takes visitors to the next step.', button: 'Contact us', link: { url: '#' } },
];

const px = (v, d) => {
  const n = parseInt(v, 10);
  return Number.isFinite(n) && n >= 0 ? n : d;
};
const btnVariant = [
  { value: 'primary', label: 'Primary' },
  { value: 'secondary', label: 'Secondary' },
  { value: 'outline', label: 'Outline' },
  { value: 'light', label: 'White' },
  { value: 'ghost', label: 'White outline' },
];
const arrowSvg = (dir) => iconSvg(dir === 'prev' ? 'chevron-left' : 'chevron-right');
const arrows = (cls) => `<button type="button" class="${cls}__arrow ${cls}__arrow--prev" aria-label="Previous slide">${arrowSvg('prev')}</button><button type="button" class="${cls}__arrow ${cls}__arrow--next" aria-label="Next slide">${arrowSvg('next')}</button>`;
const heightCss = (base, c, varName, d) =>
  `${base}{${varName}:${px(c.height, d)}px}@media (max-width:1024px){${base}{${varName}:${px(c.heightTablet, px(c.height, d))}px}}@media (max-width:767px){${base}{${varName}:${px(c.heightMobile, Math.min(px(c.height, d), 420))}px}}`;

// ====================================================================== Basic Slider (Free)
const basicSlider = {
  type: 'image-slider',
  name: 'Basic Slider',
  category: 'Media',
  icon: 'gallery-horizontal',
  keywords: 'slider slideshow carousel hero banner images',
  defaults: () => ({
    content: { slides: SAMPLE.map((s) => ({ ...s })), height: 480, heightMobile: 360, align: 'center', overlay: 'rgba(15,23,42,.45)', titleTag: 'h2', variant: 'primary', arrows: true, dots: true, autoplay: true, interval: 5, loop: true },
  }),
  controls: [
    {
      name: 'slides',
      label: 'Slides',
      type: 'repeater',
      titleField: 'title',
      fields: [
        { name: 'image', label: 'Image', type: 'image' },
        { name: 'alt', label: 'Alt text', type: 'text' },
        { name: 'title', label: 'Title', type: 'text', dynamic: true },
        { name: 'text', label: 'Text', type: 'textarea', dynamic: true },
        { name: 'button', label: 'Button text (empty = no button)', type: 'text' },
        { name: 'link', label: 'Link', type: 'link' },
      ],
      newItem: () => ({ title: 'New slide', text: '', button: '', image: '' }),
    },
    { type: 'heading', label: 'Layout' },
    { name: 'height', label: 'Height (px)', type: 'range', min: 160, max: 1000, step: 10 },
    { name: 'heightTablet', label: 'Height on tablet (px)', type: 'number', placeholder: 'same' },
    { name: 'heightMobile', label: 'Height on mobile (px)', type: 'number' },
    { name: 'align', label: 'Text position', type: 'buttons', options: [{ value: 'left', label: 'Left' }, { value: 'center', label: 'Center' }, { value: 'right', label: 'Right' }] },
    { name: 'overlay', label: 'Image overlay', type: 'color' },
    { name: 'titleTag', label: 'Title tag', type: 'select', options: ['h1', 'h2', 'h3', 'h4', 'p'].map((t) => ({ value: t, label: t.toUpperCase() })) },
    { name: 'variant', label: 'Button style', type: 'select', options: btnVariant },
    { type: 'heading', label: 'Navigation' },
    { name: 'arrows', label: 'Arrows', type: 'toggle' },
    { name: 'dots', label: 'Dots', type: 'toggle' },
    { name: 'autoplay', label: 'Autoplay', type: 'toggle' },
    { name: 'interval', label: 'Seconds per slide', type: 'number', show: (c) => c.autoplay },
    { name: 'loop', label: 'Loop', type: 'toggle' },
    { type: 'notice', text: 'Need fade or Ken Burns effects, video backgrounds, two buttons, thumbnails or a progress bar? Use the Advanced Slider (FlexiBuild Pro).' },
  ],
  targets: [
    { key: 'title', label: 'Titles', selector: '.flx-bslider__title' },
    { key: 'text', label: 'Text', selector: '.flx-bslider__text' },
    { key: 'button', label: 'Buttons', selector: '.flx-bslider__button' },
    { key: 'arrows', label: 'Arrows', selector: '.flx-slider__arrow' },
    { key: 'dots', label: 'Dots', selector: '.flx-slider__dot' },
  ],
  css: (n, base) => {
    const c = n.content;
    return `${base}{--flx-per:1;--flx-gap:0px;--flx-bs-overlay:${esc(c.overlay || 'transparent')}}` + heightCss(base, c, '--flx-bs-h', 480);
  },
  render(n, h) {
    const c = n.content;
    const list = (c.slides || []).length ? c.slides : h.editor ? SAMPLE : [];
    const tag = ['h1', 'h2', 'h3', 'h4', 'p'].includes(c.titleTag) ? c.titleTag : 'h2';
    const slides = list
      .map((s, i) => {
        const src = s.image || (h.editor ? PLACEHOLDER_IMG : '');
        const img = src ? `<img class="flx-bslider__img" src="${safeUrl(src)}" alt="${esc(s.alt || '')}"${i ? ' loading="lazy"' : ''}>` : '';
        const btn = s.button ? `<a class="flx-bslider__button flx-btn flx-btn--${esc(c.variant || 'primary')} flx-btn--md"${linkAttrs(s.link) || ' href="#"'}>${esc(s.button)}</a>` : '';
        const body = `${s.title ? `<${tag} class="flx-bslider__title">${inlineHtml(s.title)}</${tag}>` : ''}${s.text ? `<div class="flx-bslider__text">${inlineHtml(s.text)}</div>` : ''}${btn}`;
        return `<div class="flx-slider__slide flx-bslider__slide" role="group" aria-roledescription="slide" aria-label="${i + 1} / ${list.length}">${img}<div class="flx-bslider__overlay"></div><div class="flx-bslider__content flx-bslider__content--${esc(c.align || 'center')}"><div class="flx-bslider__inner">${body}</div></div></div>`;
      })
      .join('');
    const cfg = { autoplay: !!c.autoplay, interval: Number(c.interval) || 5, loop: c.loop !== false };
    return h.root(
      'div',
      'flx-slider',
      `<div class="flx-slider__track">${slides}</div>${c.arrows !== false && list.length > 1 ? arrows('flx-slider') : ''}${c.dots !== false && list.length > 1 ? '<div class="flx-slider__dots"></div>' : ''}`,
      `data-flx-slider="${esc(JSON.stringify(cfg))}" role="region" aria-roledescription="carousel"`
    );
  },
};

// ====================================================================== Advanced Slider (Pro)
const POSITIONS = [
  ['top-left', 'Top left'], ['top-center', 'Top center'], ['top-right', 'Top right'],
  ['middle-left', 'Middle left'], ['middle-center', 'Center'], ['middle-right', 'Middle right'],
  ['bottom-left', 'Bottom left'], ['bottom-center', 'Bottom center'], ['bottom-right', 'Bottom right'],
].map(([value, label]) => ({ value, label }));

const ADV_SAMPLE = [
  { eyebrow: 'New collection', title: 'Make a bold first impression', text: 'Full-width slides with fade, slide or Ken Burns effects, video backgrounds and animated text.', button: 'Get started', link: { url: '#' }, button2: 'Learn more', link2: { url: '#' } },
  { eyebrow: 'Why choose us', title: 'Everything in one place', text: 'Each slide can have its own image or video, overlay, text position and buttons.', button: 'See features', link: { url: '#' } },
  { eyebrow: 'Limited offer', title: 'Your next big announcement', text: 'Thumbnails, progress bar, counter, keyboard and swipe navigation built in.', button: 'Shop now', link: { url: '#' } },
];

const advSlider = {
  type: 'adv-slider',
  name: 'Advanced Slider',
  category: 'Media',
  icon: 'gallery-horizontal-end',
  keywords: 'slider hero revolution slideshow ken burns fade video banner carousel',
  defaults: () => ({
    content: {
      slides: ADV_SAMPLE.map((s) => ({ ...s })),
      effect: 'fade',
      direction: 'horizontal',
      speed: 800,
      kenburns: true,
      height: 620,
      heightMobile: 480,
      fullscreen: false,
      position: 'middle-left',
      contentWidth: 640,
      textAnim: 'fade-up',
      overlay: 'rgba(15,23,42,.5)',
      titleTag: 'h2',
      variant: 'primary',
      variant2: 'ghost',
      autoplay: true,
      interval: 6,
      pause: true,
      loop: true,
      arrows: true,
      arrowStyle: 'circle',
      nav: 'lines',
      progress: true,
      counter: false,
      thumbs: false,
      keyboard: true,
      swipe: true,
      previewSlide: 1,
    },
  }),
  controls: [
    {
      name: 'slides',
      label: 'Slides',
      type: 'repeater',
      titleField: 'title',
      fields: [
        { type: 'heading', label: 'Background' },
        { name: 'image', label: 'Background image', type: 'image', dynamic: true },
        { name: 'video', label: 'Background video (MP4 / WebM URL, optional)', type: 'text' },
        { name: 'bgPosition', label: 'Image focus', type: 'select', options: [{ value: '', label: 'Center' }, { value: 'top', label: 'Top' }, { value: 'bottom', label: 'Bottom' }, { value: 'left', label: 'Left' }, { value: 'right', label: 'Right' }] },
        { name: 'overlay', label: 'Overlay (empty = slider default)', type: 'color' },
        { type: 'heading', label: 'Content' },
        { name: 'eyebrow', label: 'Small title above', type: 'text', dynamic: true },
        { name: 'title', label: 'Title', type: 'text', dynamic: true },
        { name: 'text', label: 'Text', type: 'textarea', dynamic: true },
        { name: 'button', label: 'Button 1 text', type: 'text' },
        { name: 'link', label: 'Button 1 link', type: 'link' },
        { name: 'button2', label: 'Button 2 text', type: 'text' },
        { name: 'link2', label: 'Button 2 link', type: 'link' },
        { name: 'position', label: 'Text position (empty = slider default)', type: 'select', options: [{ value: '', label: 'Default' }, ...POSITIONS] },
        { name: 'slideLink', label: 'Link the whole slide', type: 'link' },
      ],
      newItem: () => ({ title: 'New slide', text: '', button: '' }),
    },
    { name: 'previewSlide', label: 'Slide shown in the editor', type: 'number', help: 'Only changes what you see while editing.' },
    { type: 'heading', label: 'Effect' },
    { name: 'effect', label: 'Transition', type: 'select', options: [{ value: 'fade', label: 'Fade' }, { value: 'slide', label: 'Slide' }, { value: 'zoom', label: 'Zoom in' }, { value: 'zoom-out', label: 'Zoom out' }, { value: 'flip', label: 'Flip' }] },
    { name: 'direction', label: 'Slide direction', type: 'buttons', options: [{ value: 'horizontal', label: 'Horizontal' }, { value: 'vertical', label: 'Vertical' }], show: (c) => c.effect === 'slide' },
    { name: 'speed', label: 'Transition speed (ms)', type: 'range', min: 200, max: 2000, step: 50 },
    { name: 'kenburns', label: 'Ken Burns (slow zoom on the image)', type: 'toggle' },
    { name: 'textAnim', label: 'Text animation', type: 'select', options: [{ value: 'fade-up', label: 'Fade up' }, { value: 'fade', label: 'Fade' }, { value: 'slide-left', label: 'Slide from the side' }, { value: 'zoom', label: 'Zoom' }, { value: 'blur', label: 'Blur in' }, { value: 'none', label: 'None' }] },
    { type: 'heading', label: 'Layout' },
    { name: 'fullscreen', label: 'Full screen height', type: 'toggle' },
    { name: 'height', label: 'Height (px)', type: 'range', min: 200, max: 1200, step: 10, show: (c) => !c.fullscreen },
    { name: 'heightTablet', label: 'Height on tablet (px)', type: 'number', placeholder: 'same', show: (c) => !c.fullscreen },
    { name: 'heightMobile', label: 'Height on mobile (px)', type: 'number', show: (c) => !c.fullscreen },
    { name: 'position', label: 'Text position', type: 'select', options: POSITIONS },
    { name: 'contentWidth', label: 'Text box max width (px)', type: 'number' },
    { name: 'overlay', label: 'Overlay', type: 'color' },
    { name: 'titleTag', label: 'Title tag', type: 'select', options: ['h1', 'h2', 'h3', 'h4', 'p'].map((t) => ({ value: t, label: t.toUpperCase() })) },
    { name: 'variant', label: 'Button 1 style', type: 'select', options: btnVariant },
    { name: 'variant2', label: 'Button 2 style', type: 'select', options: btnVariant },
    { type: 'heading', label: 'Autoplay' },
    { name: 'autoplay', label: 'Autoplay', type: 'toggle' },
    { name: 'interval', label: 'Seconds per slide', type: 'number', show: (c) => c.autoplay },
    { name: 'pause', label: 'Pause on hover', type: 'toggle', show: (c) => c.autoplay },
    { name: 'progress', label: 'Progress bar', type: 'toggle', show: (c) => c.autoplay },
    { name: 'loop', label: 'Loop', type: 'toggle' },
    { type: 'heading', label: 'Navigation' },
    { name: 'arrows', label: 'Arrows', type: 'toggle' },
    { name: 'arrowStyle', label: 'Arrow style', type: 'select', options: [{ value: 'circle', label: 'Round' }, { value: 'square', label: 'Square' }, { value: 'minimal', label: 'Minimal' }, { value: 'corner', label: 'Bottom right pair' }], show: (c) => c.arrows },
    { name: 'nav', label: 'Pagination', type: 'select', options: [{ value: 'lines', label: 'Lines' }, { value: 'dots', label: 'Dots' }, { value: 'numbers', label: 'Numbers' }, { value: 'none', label: 'None' }] },
    { name: 'counter', label: 'Counter (2 / 5)', type: 'toggle' },
    { name: 'thumbs', label: 'Thumbnails below', type: 'toggle' },
    { name: 'keyboard', label: 'Keyboard arrows', type: 'toggle' },
    { name: 'swipe', label: 'Swipe / drag', type: 'toggle' },
  ],
  targets: [
    { key: 'content', label: 'Text box', selector: '.flx-aslider__inner' },
    { key: 'eyebrow', label: 'Small titles', selector: '.flx-aslider__eyebrow' },
    { key: 'title', label: 'Titles', selector: '.flx-aslider__title' },
    { key: 'text', label: 'Text', selector: '.flx-aslider__text' },
    { key: 'button', label: 'Button 1', selector: '.flx-aslider__btn1' },
    { key: 'button2', label: 'Button 2', selector: '.flx-aslider__btn2' },
    { key: 'arrows', label: 'Arrows', selector: '.flx-aslider__arrow' },
    { key: 'nav', label: 'Pagination', selector: '.flx-aslider__dot' },
    { key: 'progress', label: 'Progress bar', selector: '.flx-aslider__progress span' },
    { key: 'thumbs', label: 'Thumbnails', selector: '.flx-aslider__thumb' },
  ],
  css: (n, base) => {
    const c = n.content;
    const vars = `--flx-as-speed:${px(c.speed, 800)}ms;--flx-as-overlay:${esc(c.overlay || 'transparent')};--flx-as-cw:${px(c.contentWidth, 640)}px;--flx-as-interval:${Math.max(1.5, Number(c.interval) || 6)}s`;
    return `${base}{${vars}}` + (c.fullscreen ? `${base}{--flx-as-h:100vh}@supports (height:100svh){${base}{--flx-as-h:100svh}}` : heightCss(base, c, '--flx-as-h', 620));
  },
  render(n, h) {
    const c = n.content;
    const list = (c.slides || []).length ? c.slides : h.editor ? ADV_SAMPLE : [];
    const count = list.length;
    const tag = ['h1', 'h2', 'h3', 'h4', 'p'].includes(c.titleTag) ? c.titleTag : 'h2';
    const active = h.editor ? Math.min(Math.max(1, parseInt(c.previewSlide, 10) || 1), Math.max(1, count)) - 1 : 0;
    const slides = list
      .map((s, i) => {
        const src = s.image || (h.editor && !s.video ? PLACEHOLDER_IMG : '');
        const pos = s.bgPosition ? ` style="object-position:${esc(s.bgPosition)}"` : '';
        let bg = src ? `<img src="${safeUrl(src)}" alt=""${i ? ' loading="lazy"' : ''}${pos}>` : '';
        if (s.video) bg = `<video src="${safeUrl(s.video)}"${src ? ` poster="${safeUrl(src)}"` : ''} muted loop playsinline preload="${i ? 'none' : 'metadata'}"${pos}></video>`;
        const b1 = s.button ? `<a class="flx-aslider__btn1 flx-btn flx-btn--${esc(c.variant || 'primary')} flx-btn--lg"${linkAttrs(s.link) || ' href="#"'}>${esc(s.button)}</a>` : '';
        const b2 = s.button2 ? `<a class="flx-aslider__btn2 flx-btn flx-btn--${esc(c.variant2 || 'ghost')} flx-btn--lg"${linkAttrs(s.link2) || ' href="#"'}>${esc(s.button2)}</a>` : '';
        const inner =
          (s.eyebrow ? `<div class="flx-aslider__eyebrow">${inlineHtml(s.eyebrow)}</div>` : '') +
          (s.title ? `<${tag} class="flx-aslider__title">${inlineHtml(s.title)}</${tag}>` : '') +
          (s.text ? `<div class="flx-aslider__text">${inlineHtml(s.text)}</div>` : '') +
          (b1 || b2 ? `<div class="flx-aslider__buttons">${b1}${b2}</div>` : '');
        const position = (s.position || c.position || 'middle-left').replace(/[^a-z-]/g, '');
        const overlay = s.overlay ? ` style="background:${esc(s.overlay)}"` : '';
        const cover = s.slideLink?.url && !h.editor ? `<a class="flx-aslider__cover"${linkAttrs(s.slideLink)} aria-label="${esc(String(s.title || 'Slide ' + (i + 1)).replace(/<[^>]*>/g, '').replace(/[<>]/g, ''))}"></a>` : '';
        return `<div class="flx-aslider__slide${i === active ? ' is-active' : ''}" role="group" aria-roledescription="slide" aria-label="${i + 1} / ${count}"${i === active ? '' : ' aria-hidden="true"'} data-video="${s.video ? 1 : 0}"><div class="flx-aslider__bg">${bg}</div><div class="flx-aslider__overlay"${overlay}></div>${cover}<div class="flx-aslider__content flx-aslider__content--${position}"><div class="flx-aslider__inner">${inner}</div></div></div>`;
      })
      .join('');
    const many = count > 1;
    const nav = c.nav || 'lines';
    let pager = '';
    if (many && nav !== 'none') {
      pager = `<div class="flx-aslider__dots flx-aslider__dots--${esc(nav)}">${list.map((s, i) => `<button type="button" class="flx-aslider__dot${i === active ? ' is-active' : ''}" aria-label="Go to slide ${i + 1}">${nav === 'numbers' ? String(i + 1).padStart(2, '0') : ''}</button>`).join('')}</div>`;
    }
    const counter = many && c.counter ? `<div class="flx-aslider__counter"><span class="flx-aslider__current">${active + 1}</span> / ${count}</div>` : '';
    const progress = many && c.autoplay ? `<div class="flx-aslider__progress${c.progress ? '' : ' is-hidden'}"><span></span></div>` : '';
    const thumbs = many && c.thumbs ? `<div class="flx-aslider__thumbs">${list.map((s, i) => `<button type="button" class="flx-aslider__thumb${i === active ? ' is-active' : ''}" aria-label="Go to slide ${i + 1}">${s.image || h.editor ? `<img src="${safeUrl(s.image || PLACEHOLDER_IMG)}" alt="" loading="lazy">` : `<span>${i + 1}</span>`}</button>`).join('')}</div>` : '';
    const cfg = {
      effect: c.effect || 'fade',
      dir: c.direction === 'vertical' ? 'v' : 'h',
      autoplay: !!c.autoplay,
      pause: c.pause !== false,
      loop: c.loop !== false,
      keyboard: c.keyboard !== false,
      swipe: c.swipe !== false,
    };
    const cls = ['flx-aslider', `flx-aslider--${(cfg.effect || 'fade').replace(/[^a-z-]/g, '')}`, `flx-aslider--anim-${String(c.textAnim || 'fade-up').replace(/[^a-z-]/g, '')}`, `flx-aslider--arrows-${String(c.arrowStyle || 'circle').replace(/[^a-z-]/g, '')}`, c.kenburns ? 'flx-aslider--kenburns' : '', c.thumbs ? 'flx-aslider--has-thumbs' : ''].filter(Boolean).join(' ');
    return h.root(
      'div',
      cls,
      `<div class="flx-aslider__stage"><div class="flx-aslider__viewport">${slides}</div>${many && c.arrows !== false ? arrows('flx-aslider') : ''}${pager}${counter}${progress}</div>${thumbs}`,
      `data-flx-aslider="${esc(JSON.stringify(cfg))}" role="region" aria-roledescription="carousel" tabindex="0"`
    );
  },
};

export default [basicSlider, advSlider];
