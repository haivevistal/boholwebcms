/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Ready-made sections for the Library panel. Extend with FlexiBuild.Hook.modify('library:sections', list => [...list, {...}]).
import { node as rawNode, st } from './elements/shared.js';
import { uid } from './utils.js';
import { getDefs } from './elements/index.js';

/** Like node(), but starts from the element's defaults (content + children). */
const n = (type, content = {}, children, style) => {
  const def = getDefs()[type];
  const d = def?.defaults ? def.defaults() : {};
  const node = rawNode(type, { ...(d.content || {}), ...content }, children ?? (def?.container ? d.children || [] : undefined), style || d.style);
  return node;
};

const P = 'var(--flx-color-primary)';
const thumb = (body) => `<svg viewBox="0 0 120 70" xmlns="http://www.w3.org/2000/svg"><rect width="120" height="70" rx="4" fill="#f4f5fa"/>${body}</svg>`;
const bar = (x, y, w, h = 4, c = '#c9cde0', r = 2) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${c}"/>`;
const box = (x, y, w, h, c = '#e2e5f0', r = 3) => `<rect x="${x}" y="${y}" width="${w}" height="${h}" rx="${r}" fill="${c}"/>`;

const section = (children, style = {}, content = {}) => n('section', { tag: 'section', width: 'boxed', ...content }, children, { root: st(style.root || null, style.rootT || null, style.rootM || null), ...(style.inner ? { inner: st(style.inner, style.innerT || null, style.innerM || null) } : {}) });
const div = (children, desktop, tablet, mobile) => n('div', { tag: 'div' }, children, { root: st(desktop, tablet, mobile) });
const h = (text, tag = 'h2', d) => n('heading', { text, tag }, undefined, d ? { root: st(d) } : {});
const p = (html, d) => n('text', { html: `<p>${html}</p>` }, undefined, d ? { root: st(d) } : {});
const kicker = (text) => n('heading', { text, tag: 'p' }, undefined, { root: st({ fontSize: '13px', fontWeight: '700', letterSpacing: '0.12em', textTransform: 'uppercase', color: P, margin: { bottom: '10px' } }) });
const btn = (text, variant = 'primary', icon) => n('button', { text, variant, size: 'lg', action: 'link', link: { url: '#' }, icon, iconPosition: 'after' });
const cols = (preset, children, gap = '32px', templ) =>
  n('columns', { preset, stackOn: 'mobile' }, children.map((c) => n('column', {}, c)), { root: st({ gridTemplateColumns: templ, gap, alignItems: 'center' }, null, { gridTemplateColumns: '1fr' }) });
const center = { textAlign: 'center' };

export function librarySections() {
  return [
    {
      id: 'hero-center',
      name: 'Hero — centered',
      category: 'Hero',
      thumb: thumb(bar(40, 18, 40, 3, '#a5a0f5') + bar(22, 26, 76, 6, '#8b8fa8') + bar(30, 36, 60, 3) + box(38, 46, 20, 8, '#6d5dfc') + box(62, 46, 20, 8, '#d7d9e6')),
      build: () => [
        section(
          [
            div(
              [
                kicker('FlexiBuild'),
                h('Build beautiful websites without writing code', 'h1', { maxWidth: '820px', margin: { left: 'auto', right: 'auto' } }),
                p('Drag, drop and publish. Every page, header and footer of your site — designed visually, fast on every device.', { fontSize: '19px', color: 'var(--flx-color-muted)', maxWidth: '640px', margin: { left: 'auto', right: 'auto', top: '18px' } }),
                n('button-group', { items: [{ text: 'Get started', variant: 'primary', link: { url: '#' } }, { text: 'See examples', variant: 'secondary', link: { url: '#' } }], size: 'lg', align: 'center' }, undefined, { root: st({ margin: { top: '32px' } }) }),
              ],
              { ...center, alignItems: 'center' }
            ),
          ],
          { root: { padding: { top: '140px', bottom: '140px' }, backgroundGradient: 'linear-gradient(180deg,#f8fafc,#eef2ff)' }, rootM: { padding: { top: '80px', bottom: '80px' } } }
        ),
      ],
    },
    {
      id: 'hero-split',
      name: 'Hero — text & image',
      category: 'Hero',
      thumb: thumb(bar(8, 20, 46, 6, '#8b8fa8') + bar(8, 30, 40) + bar(8, 36, 36) + box(8, 46, 18, 7, '#6d5dfc') + box(64, 10, 48, 50, '#d7d9e6', 5)),
      build: () => [
        section(
          [
            cols('50-50', [
              [kicker('New'), h('Grow your business online', 'h1'), p('A modern website that brings you customers — built with FlexiBuild in hours, not weeks.', { fontSize: '18px', color: 'var(--flx-color-muted)', margin: { top: '16px', bottom: '28px' } }), btn('Start your project', 'primary', 'arrow-right')],
              [n('image', { src: '', alt: '' }, undefined, { img: st({ width: '100%', borderRadius: '20px', boxShadow: 'xl' }) })],
            ], '64px', '1fr 1fr'),
          ],
          { root: { padding: { top: '110px', bottom: '110px' } } }
        ),
      ],
    },
    {
      id: 'features-3',
      name: 'Features — 3 columns',
      category: 'Features',
      thumb: thumb(bar(40, 10, 40, 5, '#8b8fa8') + [12, 46, 80].map((x) => box(x, 26, 28, 34, '#fff') + box(x + 4, 30, 8, 8, '#a5a0f5') + bar(x + 4, 42, 18) + bar(x + 4, 48, 20, 3)).join('')),
      build: () => [
        section([
          div([kicker('Why us'), h('Everything you need to launch'), p('Tools that save you time, built right into your site.', { color: 'var(--flx-color-muted)', margin: { top: '12px' } })], { ...center, alignItems: 'center', margin: { bottom: '56px' } }),
          cols(
            '33-33-33',
            [
              [iconBox('zap', 'Lightning fast', 'Pages load in a blink on every device, which keeps visitors and search engines happy.')],
              [iconBox('smartphone', 'Mobile first', 'Every design adapts to tablets and phones — fine-tune each screen size visually.')],
              [iconBox('shield-check', 'Secure & reliable', 'Built on Laravel with automatic updates, backups and best-practice security.')],
            ],
            '28px',
            '1fr 1fr 1fr'
          ),
        ]),
      ],
    },
    {
      id: 'stats',
      name: 'Stats counters',
      category: 'Features',
      thumb: thumb(box(0, 14, 120, 42, '#1e1b4b', 0) + [10, 38, 66, 94].map((x) => bar(x, 26, 16, 7, '#a5a0f5') + bar(x, 38, 16, 3, '#6b6b9a')).join('')),
      build: () => [
        section(
          [
            cols(
              '25x4',
              [
                [counter(250, '+', 'Websites launched')],
                [counter(98, '%', 'Happy clients')],
                [counter(12, 'yrs', 'Experience')],
                [counter(24, '/7', 'Support')],
              ],
              '24px',
              'repeat(4,1fr)'
            ),
          ],
          { root: { backgroundColor: 'var(--flx-color-secondary)', padding: { top: '72px', bottom: '72px' } } }
        ),
      ],
    },
    {
      id: 'cta',
      name: 'Call to action banner',
      category: 'Call to action',
      thumb: thumb(box(10, 14, 100, 42, '#6d5dfc', 6) + bar(20, 26, 50, 6, '#fff') + bar(20, 36, 40, 3, '#d6d1ff') + box(84, 28, 18, 10, '#fff')),
      build: () => [
        section([
          div(
            [
              cols(
                '67-33',
                [[h('Ready to build your next website?', 'h2', { color: '#fff' }), p('Start for free — no credit card needed.', { color: 'rgba(255,255,255,.8)', margin: { top: '10px' } })], [n('button', { text: 'Get started', variant: 'custom', size: 'lg', action: 'link', link: { url: '#' }, icon: 'arrow-right', iconPosition: 'after' }, undefined, { button: st({ backgroundColor: '#fff', color: P, borderRadius: '10px' }, null, null, { transform: 'none', translateY: '-2px' }), root: st({ textAlign: 'right' }, null, { textAlign: 'left' }) })]],
                '24px',
                '2fr 1fr'
              ),
            ],
            { padding: { top: '56px', bottom: '56px', left: '56px', right: '56px' }, borderRadius: '24px', backgroundGradient: 'linear-gradient(135deg,#6d5dfc 0%,#a855f7 100%)' },
            null,
            { padding: { top: '36px', bottom: '36px', left: '24px', right: '24px' } }
          ),
        ]),
      ],
    },
    {
      id: 'testimonials',
      name: 'Testimonials',
      category: 'Social proof',
      thumb: thumb(bar(40, 10, 40, 5, '#8b8fa8') + [8, 44, 80].map((x) => box(x, 24, 32, 36, '#fff') + bar(x + 4, 30, 24, 3) + bar(x + 4, 36, 20, 3) + `<circle cx="${x + 8}" cy="52" r="4" fill="#c9cde0"/>`).join('')),
      build: () => [
        section(
          [
            div([kicker('Testimonials'), h('Loved by business owners')], { ...center, alignItems: 'center', margin: { bottom: '48px' } }),
            cols(
              '33-33-33',
              [
                [quote('Our bookings doubled after the redesign. Changing things ourselves is now a breeze.', 'Ana Reyes', 'Resort owner')],
                [quote('The fastest website we ever had. Our customers noticed right away.', 'Mark Lim', 'Café owner')],
                [quote('Clear process, great support and a site we are proud of.', 'Joy Dela Cruz', 'Clinic manager')],
              ],
              '24px',
              '1fr 1fr 1fr'
            ),
          ],
          { root: { backgroundColor: 'var(--flx-color-light)' } }
        ),
      ],
    },
    {
      id: 'pricing',
      name: 'Pricing — 3 plans',
      category: 'Pricing',
      thumb: thumb([10, 44, 78].map((x, i) => box(x, 12, 32, 48, i === 1 ? '#6d5dfc' : '#fff') + bar(x + 6, 20, 14, 3, i === 1 ? '#fff' : '#c9cde0') + bar(x + 6, 28, 18, 6, i === 1 ? '#fff' : '#8b8fa8')).join('')),
      build: () => [
        section([
          div([kicker('Pricing'), h('Simple, honest pricing')], { ...center, alignItems: 'center', margin: { bottom: '48px' } }),
          cols(
            '33-33-33',
            [
              [n('pricing', { title: 'Starter', description: 'For a simple online presence', currency: '₱', price: '999', period: '/month', features: '5 pages\nFree SSL\nEmail support\n-Online store', buttonText: 'Choose Starter', link: { url: '#' }, badge: '', featured: false })],
              [n('pricing', { title: 'Business', description: 'For growing teams', currency: '₱', price: '2,499', period: '/month', features: 'Unlimited pages\nFree SSL\nPriority support\nOnline store', buttonText: 'Choose Business', link: { url: '#' }, badge: 'Popular', featured: true })],
              [n('pricing', { title: 'Enterprise', description: 'Custom needs', currency: '₱', price: '6,999', period: '/month', features: 'Everything in Business\nDedicated manager\nCustom integrations\nSLA', buttonText: 'Contact us', link: { url: '#' }, badge: '', featured: false })],
            ],
            '24px',
            '1fr 1fr 1fr'
          ),
        ]),
      ],
    },
    {
      id: 'faq',
      name: 'FAQ',
      category: 'FAQ',
      thumb: thumb(bar(30, 8, 60, 5, '#8b8fa8') + [20, 32, 44, 56].map((y) => box(20, y, 80, 9, '#fff') + bar(24, y + 3, 40, 3)).join('')),
      build: () => [faqSection()],
    },
    {
      id: 'contact',
      name: 'Contact — form & details',
      category: 'Contact',
      thumb: thumb(bar(8, 14, 40, 6, '#8b8fa8') + bar(8, 26, 34) + bar(8, 34, 30) + bar(8, 42, 36) + box(62, 10, 50, 50, '#fff') + box(66, 16, 42, 7) + box(66, 27, 42, 7) + box(66, 38, 42, 12) + box(66, 53, 18, 5, '#6d5dfc')),
      build: () => [
        section([
          cols(
            '33-67',
            [
              [
                kicker('Contact'),
                h('Let’s talk about your project'),
                p('Tell us a bit about what you need and we’ll reply within one business day.', { color: 'var(--flx-color-muted)', margin: { top: '12px', bottom: '24px' } }),
                n('icon-list', { icon: 'check', layout: 'vertical', items: [{ text: 'hello@example.com', icon: 'mail' }, { text: '+63 900 000 0000', icon: 'phone' }, { text: 'Tagbilaran City, Bohol', icon: 'map-pin' }] }),
              ],
              [n('form', {}, undefined, { root: st({ padding: { top: '32px', right: '32px', bottom: '32px', left: '32px' }, backgroundColor: '#fff', borderRadius: '18px', boxShadow: 'lg' }) })],
            ],
            '56px',
            '1fr 1.4fr'
          ),
        ]),
      ],
    },
    {
      id: 'blog-grid',
      name: 'Latest entries grid',
      category: 'Blog',
      thumb: thumb(bar(8, 8, 40, 5, '#8b8fa8') + [8, 46, 84].map((x) => box(x, 20, 28, 18, '#d7d9e6') + bar(x, 42, 24, 3, '#8b8fa8') + bar(x, 48, 28, 3)).join('')),
      build: () => [blogSection()],
    },
    {
      id: 'team',
      name: 'Team',
      category: 'About',
      thumb: thumb(bar(40, 8, 40, 5, '#8b8fa8') + [10, 38, 66, 94].map((x) => `<circle cx="${x + 8}" cy="34" r="9" fill="#d7d9e6"/>` + bar(x, 48, 16, 3, '#8b8fa8')).join('')),
      build: () => [
        section([
          div([kicker('Our team'), h('The people behind the work')], { ...center, alignItems: 'center', margin: { bottom: '48px' } }),
          cols(
            '25x4',
            ['FlexiBuild', 'Bea', 'Carlo', 'Dana'].map((name) => [
              n('image', { src: '', alt: name }, undefined, { img: st({ width: '100%', aspectRatio: '1 / 1', objectFit: 'cover', borderRadius: '999px' }) }),
              h(name + ' Santos', 'h3', { fontSize: '19px', textAlign: 'center', margin: { top: '16px' } }),
              p('Role title', { textAlign: 'center', color: 'var(--flx-color-muted)' }),
            ]),
            '28px',
            'repeat(4,1fr)'
          ),
        ]),
      ],
    },
    {
      id: 'header-simple',
      name: 'Header — logo, menu, button',
      category: 'Header',
      thumb: thumb(box(0, 0, 120, 16, '#fff', 0) + bar(8, 6, 18, 4, '#6d5dfc') + bar(50, 7, 10, 2) + bar(64, 7, 10, 2) + bar(78, 7, 10, 2) + box(96, 4, 18, 8, '#6d5dfc')),
      build: () => [
        n(
          'section',
          { tag: 'div', width: 'wide' },
          [
            div(
              [
                n('site-logo', { text: '{{site.title}}', link: { url: '{{site.url}}' } }, undefined, { text: st({ fontSize: '22px', fontWeight: '800', color: 'var(--flx-color-heading)' }) }),
                n('menu', { location: 'primary', layout: 'horizontal', mobileOn: 'tablet', align: 'flex-end', mobileStyle: 'dropdown' }, undefined, { root: st({ flexGrow: '1' }) }),
                n('button', { text: 'Get a quote', variant: 'primary', size: 'sm', action: 'link', link: { url: '#' } }, undefined, { root: st(null, null, { display: 'none' }) }),
              ],
              { display: 'flex', flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', gap: '32px' }
            ),
          ],
          { root: st({ padding: { top: '16px', bottom: '16px' }, backgroundColor: '#fff', borderWidth: { bottom: '1px' }, borderColor: 'var(--flx-color-border)' }) }
        ),
      ],
    },
    {
      id: 'footer-cols',
      name: 'Footer — 4 columns',
      category: 'Footer',
      thumb: thumb(box(0, 0, 120, 70, '#111827', 0) + [10, 38, 66, 94].map((x) => bar(x, 14, 16, 4, '#9ca3af') + bar(x, 24, 18, 2, '#4b5563') + bar(x, 30, 14, 2, '#4b5563')).join('') + bar(10, 58, 100, 1, '#374151')),
      build: () => [
        n(
          'section',
          { tag: 'footer', width: 'boxed' },
          [
            cols(
              '25x4',
              [
                [n('site-logo', { text: '{{site.title}}', link: { url: '{{site.url}}' } }, undefined, { text: st({ fontSize: '22px', fontWeight: '800', color: '#fff' }) }), p('{{site.tagline}}', { color: '#9ca3af', margin: { top: '12px' } }), n('social-icons', { items: [{ icon: 'facebook', url: '#', label: 'Facebook' }, { icon: 'instagram', url: '#', label: 'Instagram' }, { icon: 'youtube', url: '#', label: 'YouTube' }], view: 'framed', shape: 'circle' }, undefined, { root: st({ margin: { top: '16px' } }), icon: st({ color: '#d1d5db', borderColor: '#374151' }) })],
                [footerCol('Company', ['About', 'Services', 'Careers', 'Contact'])],
                [footerCol('Resources', ['Blog', 'Guides', 'Support', 'FAQ'])],
                [h('Newsletter', 'h4', { color: '#fff', fontSize: '16px', margin: { bottom: '12px' } }), p('Tips and news once a month.', { color: '#9ca3af', fontSize: '14px' })],
              ],
              '32px',
              '1.4fr 1fr 1fr 1.2fr'
            ),
            n('divider', { lineStyle: 'solid', weight: '1', width: '100', color: '#1f2937' }, undefined, { root: st({ margin: { top: '48px', bottom: '24px' } }) }),
            p('© {{date.year}} {{site.title}}. All rights reserved.', { color: '#6b7280', fontSize: '14px' }),
          ],
          { root: st({ backgroundColor: '#0b1020', padding: { top: '72px', bottom: '32px' } }) }
        ),
      ],
    },
    {
      id: 'newsletter',
      name: 'Newsletter signup',
      category: 'Call to action',
      thumb: thumb(bar(30, 16, 60, 6, '#8b8fa8') + bar(36, 26, 48, 3) + box(26, 36, 50, 9, '#fff') + box(78, 36, 16, 9, '#6d5dfc')),
      build: () => [
        section([
          div(
            [
              h('Join our newsletter', 'h2'),
              p('Get practical tips to grow your business. No spam, unsubscribe anytime.', { color: 'var(--flx-color-muted)', margin: { top: '8px', bottom: '20px' } }),
              n('form', {
                formName: 'Newsletter',
                fields: [{ id: uid(), type: 'email', label: '', name: 'email', placeholder: 'you@example.com', required: true, width: '100' }], buttonFull: true,
                submitText: 'Subscribe',
                successMessage: 'You’re in! Check your inbox.',
                email: true,
                store: true,
                honeypot: true,
                buttonVariant: 'primary',
              }),
            ],
            { ...center, alignItems: 'center', maxWidth: '640px', margin: { left: 'auto', right: 'auto' } }
          ),
        ]),
      ],
    },
    {
      id: 'layout-single',
      name: 'Single entry layout',
      category: 'Layouts',
      thumb: thumb(bar(30, 8, 60, 6, '#8b8fa8') + bar(46, 18, 28, 3) + box(20, 26, 80, 22, '#d7d9e6') + bar(26, 54, 68, 3) + bar(26, 60, 60, 3)),
      build: () => [
        section(
          [
            div(
              [
                n('breadcrumbs', {}, undefined, { root: st({ fontSize: '14px', color: 'var(--flx-color-muted)', margin: { bottom: '16px' } }) }),
                n('entry-title', { tag: 'h1' }),
                n('entry-meta', { items: [{ kind: 'date' }, { kind: 'author' }, { kind: 'terms' }], separator: '•', icons: true }, undefined, { root: st({ color: 'var(--flx-color-muted)', margin: { top: '14px', bottom: '28px' }, fontSize: '14px' }) }),
                n('featured-image', {}, undefined, { img: st({ width: '100%', borderRadius: '16px', margin: { bottom: '32px' } }) }),
                n('entry-content', {}, undefined, { root: st({ fontSize: '18px' }) }),
              ],
              { maxWidth: '760px', margin: { left: 'auto', right: 'auto' } }
            ),
          ],
          { root: { padding: { top: '72px', bottom: '96px' } } }
        ),
      ],
    },
    {
      id: 'layout-archive',
      name: 'Archive / search layout',
      category: 'Layouts',
      thumb: thumb(bar(8, 8, 50, 6, '#8b8fa8') + [8, 46, 84].map((x) => box(x, 22, 28, 18, '#d7d9e6') + bar(x, 44, 24, 3)).join('')),
      build: () => [archiveSection()],
    },
  ];
}

function iconBox(icon, title, text) {
  return n('icon-box', { media: 'icon', icon, title, text, titleTag: 'h3', position: 'top', align: 'left' }, undefined, {
    root: st({ padding: { top: '32px', right: '28px', bottom: '32px', left: '28px' }, backgroundColor: '#fff', borderRadius: '18px', borderWidth: { top: '1px', right: '1px', bottom: '1px', left: '1px' }, borderColor: 'var(--flx-color-border)', transition: '0.3' }, null, null, { boxShadow: 'lg', translateY: '-4px' }),
    icon: st({ color: P, fontSize: '26px', backgroundColor: '#eef0ff', padding: { top: '12px', right: '12px', bottom: '12px', left: '12px' }, borderRadius: '12px' }),
  });
}

function counter(end, suffix, label) {
  return n('counter', { start: 0, end, duration: 2, suffix, label, separator: true }, undefined, {
    root: st({ textAlign: 'center' }),
    number: st({ fontSize: '48px', fontWeight: '800', color: '#fff' }),
    label: st({ color: '#a5b4fc' }),
  });
}

function quote(q, name, role) {
  return n('testimonial', { quote: q, name, role, rating: 5, align: 'left' }, undefined, { root: st({ padding: { top: '28px', right: '28px', bottom: '28px', left: '28px' }, backgroundColor: '#fff', borderRadius: '18px', boxShadow: 'md', height: '100%' }) });
}

function footerCol(title, links) {
  return n('div', { tag: 'div' }, [
    h(title, 'h4', { color: '#fff', fontSize: '16px', margin: { bottom: '12px' } }),
    n('icon-list', { icon: 'chevron-right', layout: 'vertical', items: links.map((t) => ({ text: t, link: { url: '#' } })) }, undefined, { text: st({ color: '#9ca3af' }), icon: st({ display: 'none' }), item: st({ padding: { top: '4px', bottom: '4px' } }) }),
  ]);
}

function faqSection() {
  const acc = n(
    'accordion',
    { multiple: false, firstOpen: true, icon: 'plus', faqSchema: true },
    [
      ['How long does a website take?', 'Most websites are ready in two to four weeks, depending on the number of pages and features.'],
      ['Can I edit the website myself?', 'Yes. Every page is built with FlexiBuild, so you can change text, images and layouts visually.'],
      ['Do you offer hosting?', 'We host on fast, secure servers with daily backups and free SSL.'],
      ['What does it cost?', 'See our pricing plans above, or contact us for a custom quote.'],
    ].map(([q, a]) => n('accordion-item', { title: q }, [n('text', { html: `<p>${a}</p>` })]))
  );
  return section([div([kicker('FAQ'), h('Frequently asked questions', 'h2', { margin: { bottom: '32px' } }), acc], { maxWidth: '780px', margin: { left: 'auto', right: 'auto' } })]);
}

function blogSection() {
  const loop = n('entry-loop', { source: 'query', type: 'entry', number: 3, orderby: 'date', order: 'desc', columns: 3, columnsTablet: 2, columnsMobile: 1, gap: 28, empty: 'No entries yet.' }, [
    n('featured-image', { link: true }, undefined, { img: st({ width: '100%', aspectRatio: '16 / 10', objectFit: 'cover', borderRadius: '14px' }) }),
    n('entry-meta', { items: [{ kind: 'date' }], icons: false }, undefined, { root: st({ fontSize: '13px', color: 'var(--flx-color-muted)', margin: { top: '16px' } }) }),
    n('entry-title', { tag: 'h3', link: true }, undefined, { root: st({ fontSize: '21px', margin: { top: '6px', bottom: '8px' } }) }),
    n('entry-excerpt', { words: 20 }, undefined, { root: st({ color: 'var(--flx-color-muted)' }) }),
  ]);
  return section([h('From the blog', 'h2', { margin: { bottom: '32px' } }), loop]);
}

function archiveSection() {
  const loop = n('entry-loop', { source: 'main', number: 12, columns: 3, columnsTablet: 2, columnsMobile: 1, gap: 28, empty: 'Nothing found. Try another search.' }, [
    n('featured-image', { link: true }, undefined, { img: st({ width: '100%', aspectRatio: '16 / 10', objectFit: 'cover', borderRadius: '14px' }) }),
    n('entry-title', { tag: 'h2', link: true }, undefined, { root: st({ fontSize: '21px', margin: { top: '14px', bottom: '8px' } }) }),
    n('entry-excerpt', { words: 20 }, undefined, { root: st({ color: 'var(--flx-color-muted)' }) }),
  ]);
  return section([n('archive-title', { tag: 'h1' }, undefined, { root: st({ margin: { bottom: '40px' } }) }), loop], { root: { padding: { top: '72px', bottom: '96px' } } });
}

