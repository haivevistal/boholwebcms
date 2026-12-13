# FlexiBuild

A visual drag & drop page builder for **BoholwebCMS** — design pages, headers, footers, site layouts, global blocks,
popups and forms right on the page, with responsive controls, global styles, dynamic data and display conditions.
Built as a BoholwebCMS **Extension**.

- Version 2.7.0 · **Free + Pro** · Requires **BoholwebCMS 2.0+** (the `App\Sdk` developer API; tested up to 2.8) and PHP 8.2+ — see `extension.json`
- Copyright (c) 2026 [BoholwebWP](https://boholwebwp.com) · MIT License

---

## Install

1. **Extensions → Add Extension → Upload** `flexibuild.zip`, then **Activate**.
   (Or copy the folder to `content/extensions/flexibuild` and run `php artisan cms:extension activate flexibuild`.)
2. Activation creates three tables (`flx_templates`, `flx_revisions`, `flx_form_submissions`). If migrations didn't run,
   the extension creates them on first use.
3. A **FlexiBuild** menu appears in the admin. **FlexiBuild → Documentation** has the full user guide and developer reference.

The built editor (`assets/editor.js`) is included — no Node needed on the server.


## Free and Pro

FlexiBuild is one extension with two editions. **Free** works out of the box; a **FlexiBuild Pro** license key
unlocks the rest. The key belongs to the small **FlexiBuild Pro** extension (`flexibuild-pro`) sold on the Marketplace:
customers install it with **Extensions → Add New Extension → I have a license key**, and FlexiBuild checks
`License::valid('flexibuild-pro')` (or `'flexibuild'`).

| | Free | Pro |
|---|---|---|
| Elements | Section, Div, Columns, Spacer, Divider, Heading, Text, Button, Button Group, Image, Icon, Icon Box, Icon List, Social Icons, Star Rating, Alert, Testimonial, Video, Gallery, Google Map, Basic Slider, Entry List, Tabs, Accordion, Counter, Progress Bar, Code/HTML, Shortcode, Block Area | + Pricing Table, Advanced Slider, Slider/Carousel, Countdown, Form, Menu, Site Logo, Search Form, Global Block, Entry Title/Content/Excerpt/Meta/Terms, Featured Image, Archive Title, Breadcrumbs, Entry Loop, Term Loop, Repeater Field, Flexible Content, Author Box, Adjacent Entries |
| Editor | responsive editing, Design/Advanced tabs, custom CSS, animations, undo/redo, revisions, library sections, saved sections, global colours & fonts, Inside template / Canvas / Blank pages, import & export | + display conditions on elements, dynamic data (`{{tokens}}`), custom font uploads |
| Theme builder | — | Headers, Footers, Site Layouts, Global Blocks, Popups, Form submissions |

**Without a valid license, Pro features stop entirely:** Pro elements are removed from pages, headers/footers/layouts/
global blocks/popups are not applied, `{{tokens}}` show their fallback, element display conditions are ignored,
uploaded fonts aren't loaded and forms refuse submissions. Pro designs are kept and come back as soon as a license is active.
In the editor, Pro elements show a **PRO** tag and open an upgrade window; Pro admin screens show an upgrade card.

Hooks: `flexibuild:pro` (bool — e.g. force Pro on a dev site), `flexibuild:license_slug`, `flexibuild:pro_elements`,
`flexibuild:pro_kinds`, `flexibuild:pro_url`, `flexibuild:license_url`. PHP: `FlexiBuild\Pro::active()`. JS: `FlexiBuild.isPro()`.


### Which style wins

From lowest to highest priority: the active Template's CSS → FlexiBuild's base styles → **Global styles** → an element's
own **Design** settings (per device, then hover) → its **custom CSS**. Element rules are written as
`.flx-n-{id}.flx-n-{id}` so they beat the global heading and text rules (`.flx-doc h2`).

### Edit from the front end

Signed-in users who can use FlexiBuild see **Edit with FlexiBuild** (or **Use FlexiBuild**) next to *Edit Page* in the
site's toolbar; with Pro, hovering it lists the header, footer, site layout and popups used on the page. The links come
from `window.FLX_TOOLBAR` on the first load and the `flexibuild_toolbar` page prop on every Inertia navigation; if a
navigation brings no links, the entry id is taken from the toolbar's *Edit Page* link. Change them with
`flexibuild:toolbar:links` or hide them with `flexibuild:toolbar:show`. Canvas and Blank pages (no template toolbar)
keep the floating **F** button.

## Using it

| Where | What |
|---|---|
| **FlexiBuild → Pages** | Pick any page/entry → *Edit with FlexiBuild*, or create a new page directly in the builder. Also available as a row action in entry lists and as a meta box in the entry editor. |
| **Headers / Footers** | Site-wide headers and footers with display conditions (the most specific match wins). Headers can be sticky, overlay (transparent), shrink and hide-on-scroll. |
| **Site Layouts** | Designs for single entries, archives, search and 404 pages. Use *Entry Title*, *Entry Content*, *Featured Image*, *Entry Meta* and *Entry Loop (current page)*. |
| **Global Blocks** | Reusable designs placed with the *Global Block* element or `[flexibuild_block id="12"]` — edit once, updates everywhere. |
| **Popups** | Triggers: page load, delay, scroll %, exit intent, inactivity, click (buttons, `#flx-popup-ID` links or any CSS selector). Frequency: always, once per visit, every X days, once ever. 8 positions, overlay colour, animations. |
| **Saved Sections** | Sections saved from the editor's toolbar, inserted as copies from the Library. |
| **Form Submissions** | Everything sent through Form elements. View, delete, export CSV. |
| **Global Styles** | Colour palette (`var(--flx-color-*)`), **uploaded custom fonts** (WOFF2/WOFF/TTF/OTF), body/heading fonts and sizes, container width, section spacing, buttons, links, global CSS. |
| **Settings** | Which content types use the builder, template override, Google Fonts, shortcodes. |
| **Import & Export** | All templates + global styles as one JSON file. |

### Page layout modes (per page)

- **Inside template** — the builder design replaces the content area; the active Template keeps its header and footer. By default the design breaks out to the full page width (*Content width → Full page width*); choose *Template width* to stay inside the template's content column (e.g. with a sidebar).
- **Canvas** — full-width page with FlexiBuild headers/footers (the Template is bypassed).
- **Blank** — nothing but your design (landing pages).

**Which header, and where.** A header's **display conditions** choose *which* header a page gets (e.g. one for the shop, one for everything else). The **Headers** screen's “Where headers replace the Template's header” — and, separately, the **Footers** screen's setting for footers — choose *on which pages* the Template's own one is swapped for it: *On every page* (default; on pages the Template draws, such as shop, cart and blog, the Template keeps its layout and only its header/footer is swapped in the browser), *Only on pages built with FlexiBuild*, or *Only on Canvas pages and Site Layouts*. If the Template's header/footer isn't found, set its CSS selector in Settings or mark it with `data-flx-swap="header"`/`"footer"`. To let FlexiBuild draw whole pages, use a Site Layout.

### The editor

- **Add** panel (drag onto the page or click to insert), **Structure** tree (drag to reorder, right-click menu),
  **Library** (16 ready-made sections + your saved sections and global blocks), **Global styles**, **Settings**
  (layout mode, display conditions, popup/header behaviour, preview entry, JSON import/export), **Revisions** (last 30 saves).
- **Desktop / Tablet (≤1024px) / Mobile (≤767px)** — every Design value can differ per device; empty fields inherit.
  On small screens the desktop view is scaled down so desktop styles always apply.
- **Content / Design / Advanced** tabs for the selected element. Design has Layout (flex/grid), Size, Spacing, Typography,
  Background (colour, gradient, image, overlay, blur), Borders, Effects (shadow, opacity, transforms, filters) and
  Position — for the element *and* its parts (e.g. a button's icon, a card's title), in **Normal** and **Hover** states.
- Advanced: CSS ID & classes, hide per device, entrance animations, display conditions, HTML attributes, custom CSS (`%%SELECTOR%%`).
- Double-click text to edit it on the page. Undo/redo, copy/paste (also between pages), copy/paste style, duplicate,
  wrap in Div, save as section/global block, keyboard shortcuts (Ctrl+S, Ctrl+Z, Ctrl+D, Ctrl+C/V, Del, Esc).
- Unsaved changes are backed up in the browser and offered back after a crash or expired session.

### Elements (48)

**Layout** Section, Div (also a link box), Columns (11 presets) / Column, Spacer, Divider ·
**Basic** Heading, Text (rich text), Button, Button Group, Image, Icon, Icon Box, Icon List, Social Icons, Star Rating, Alert, Testimonial, Pricing Table ·
**Media** Video (YouTube, Vimeo, file, cover image), Gallery (lightbox), Google Map ·
**Interactive** Tabs, Accordion (FAQ schema), Slider/Carousel, Counter, Progress Bar, Countdown ·
**Forms** Form (12 field types, widths, validation, honeypot, email notification, storage, redirect) ·
**Site** Menu (dropdowns; hamburger as dropdown/off-canvas/full-screen), Site Logo, Search Form, Global Block, Block Area (a Content Blocks area) ·
**Dynamic** Entry Title, Entry Content, Featured Image, Entry Excerpt, Entry Meta, Entry Terms, Archive Title, Breadcrumbs, Entry Loop (query builder, columns per device, pagination) ·
**Advanced** Code/HTML, Shortcode.

### Dynamic data

Any text, link or image field accepts tokens (pick them with the database icon):
`{{entry.title}}`, `{{entry.url}}`, `{{entry.excerpt:20}}`, `{{entry.date:F j, Y}}`, `{{entry.author}}`,
`{{entry.featured_image}}`, `{{entry.meta.price}}`, `{{entry.terms.category}}`, `{{site.title}}`, `{{site.url}}`,
`{{archive.title}}`, `{{search}}`, `{{user.name}}`, `{{date.year}}`, `{{loop.index}}`, `{{request.param.ref}}`.
Add a fallback with `|`: `{{entry.meta.price|Ask us}}`. Values are HTML-escaped.


**Dynamic data on any field.** Every text, link, image, date and rich-text field — including the
fields inside lists — has the dynamic-data button. Picking a source turns the field into a chip showing the source, with a
fallback for empty values, a button to change the source and × to type again. Mix text and data by typing tokens:
`From {{entry.meta.price}}`. `{{token:url}}` URL-encodes the value.

**Your own fields.** With **EntryField** active, the picker lists every field group (`{{entryfield.subtitle}}`,
`{{entryfield.hero.url}}`, `{{entryfield.cta.title}}`, `{{entryfield.group.sub}}`, options pages `{{entryfield.option.phone}}`).
Plain custom fields (entry meta) in use are listed under *Custom fields* (`{{entry.meta.price}}`). Use them in any text,
heading, button, link or image field — e.g. set an Image's source to `{{entryfield.hero.url}}` in a Site Layout so each entry
shows its own picture. Dynamic data is a Pro feature.
### Display conditions

Entire site, front page, blog, singular, single of type, specific IDs, children of, entry meta, archive of type,
term archive, search, 404, logged in/out, user role, URL path (wildcards), query parameter, referrer, day of week,
time of day, date range — each with *is / is not*. Templates use include + exclude lists and a priority;
elements use match all / any.

---

## How it works

The editor compiles each design in the browser to **static HTML + CSS** and saves them with the JSON tree:

- entries: entry meta `_flx_data`, `_flx_html`, `_flx_css`, `_flx_fonts`, `_flx_settings`, `_flx_enabled`; the entry's
  `content` gets a marker plus a static copy (search, excerpts and feeds keep working, and the page still shows
  something if the extension is deactivated);
- templates: the `flx_templates` table.

Request-dependent parts are stored as placeholders `<!--flx:dyn:{id}:{base64 json}-->…<!--/flx:dyn:{id}-->` and
resolved on the server (loops, menus, entry content, shortcodes, widget areas, global blocks, conditions,
breadcrumbs, terms, PHP elements), then `{{tokens}}` are replaced for the current context.

Front-end: an `entry:content` modifier swaps the marker for the rendered design (inside-template mode); a
`front:before_render` listener renders full documents (canvas/blank pages, matching Site Layouts, header/footer override). Inertia navigations are
answered with a 409 + `X-Inertia-Location` so the browser does a full visit. `assets/frontend.js` (14 KB, no
dependencies) powers tabs, accordions, sliders, menus, counters, countdowns, forms, popups, lightbox, animations
and sticky headers, and re-initialises when Template React code renders new content.

**Security:** editing requires the `html.unfiltered` permission plus `entry.edit` for that entry (pages) or
`templates.customize` / `settings.manage` (headers, footers, layouts …).
All API calls need the CSRF token. Form settings are read from the saved design (never from the browser),
with honeypot + minimum fill time, server validation, rate limiting (10/min/IP) and CSV-injection-safe export.
Uploads: images/MP4/WebM only, content checked, executable types refused.

---

## Extending FlexiBuild

FlexiBuild uses the BoholwebCMS 2.0 conventions: `Hook::on()` / `Hook::modify()` with `subject:event` names, all
starting with `flexibuild:`. Callbacks receive as many arguments as their signature asks for.

### PHP — server-rendered elements (`FlexiBuild::`)

```php
use App\Sdk\{Content, Hook};

Hook::on('flexibuild:elements:register', function () {
    FlexiBuild::element('price-tag', [
        'name' => 'Price Tag', 'category' => 'Shop', 'icon' => 'tag',      // icon = any Lucide name in the bundle
        'controls' => [
            ['name' => 'prefix', 'label' => 'Prefix', 'type' => 'text', 'default' => 'Only '],
            ['name' => 'show_old', 'label' => 'Show old price', 'type' => 'toggle'],
            ['name' => 'old', 'label' => 'Old price', 'type' => 'text', 'show' => ['show_old' => true]],
        ],
        'targets' => [['key' => 'amount', 'label' => 'Amount', 'selector' => '.amount']],   // extra Design targets
        'container' => false,                       // true = accepts child elements ($inner)
        'render' => fn (array $c, array $ctx, string $inner) =>
            e($c['prefix']).'<span class="amount">'.e(Content::meta($ctx['entry']['id'] ?? 0, 'price')).'</span>',
    ]);
});
```

Control types: `text`, `textarea`, `richtext`, `number`, `range`, `select`, `buttons`, `toggle`, `color`, `image`,
`icon`, `link`, `repeater` (`fields`, `titleField`), `code`, `date`, `datetime`, `entryType`, `menu`, `area`, `popup`,
`block`, `heading`, `notice`.

**`FlexiBuild::` API:** `element()`, `removeElement()`, `usedOn($entryId)`, `editorUrl($id, 'entry'|'template')`,
`render($templateId)`, `renderEntry($entryId)`, `dynamic($text)` (resolve `{{tokens}}`), `globals()`,
`createTemplate($kind, $title, $args)`, `templates($kind)`.

### JavaScript — `FlexiBuild.Hook`, elements, controls

Load a script after the editor with the `flexibuild:editor:scripts` modifier:

```php
Hook::modify('flexibuild:editor:scripts', fn (array $scripts) => [...$scripts, Extension::url(__FILE__, 'assets/flexibuild-addon.js')]);
```

```js
const { Hook, registerElement, registerControl, iconSvg } = window.FlexiBuild;

registerElement({
  type: 'notice-bar', name: 'Notice Bar', category: 'Extensions', icon: 'megaphone',
  defaults: () => ({ content: { text: 'Free shipping this week!' } }),
  controls: [{ name: 'text', label: 'Text', type: 'text', dynamic: true }],
  targets: [{ key: 'text', label: 'Text', selector: '.notice-bar__text' }],
  render: (node, h) => h.root('div', '', `${iconSvg('megaphone')}<span class="notice-bar__text"${h.inline('text')}>${h.esc(node.content.text)}</span>`),
});

Hook.modify('library:sections', (list) => [...list, { id: 'my-hero', name: 'My hero', category: 'Hero', thumb: '<svg …/>', build: () => [/* nodes */] }], { owner: 'my-extension' });
Hook.on('document:saved', (state) => console.log('saved', state.tree));
```

`FlexiBuild.Hook` has the same methods as `CMS.Hook`: `on`, `trigger`, `modify`, `process`, `off`, `has`, `triggered`
(options `{ priority, owner }`).
JS modifiers: `elements`, `design:groups`, `fonts`, `library:sections`, `render:node`, `render:node:{type}`,
`css:compiled`, `css:globals`, `save:payload`, `inspector:controls`, `topbar:buttons`, `editor:panels`, `editor:modals`,
`root:allowed`, `node:created`. JS events: `editor:init`, `editor:ready`, `canvas:ready`, `canvas:rendered`,
`node:selected`, `tree:changed`, `document:saved`. Front end: `window.FlexiBuildRuntime.openPopup(id)`, DOM events
`flx:form-sent`, `flx:popup-open`.

### PHP hooks

| Area | Events (`Hook::on`) | Modifiers (`Hook::modify`) |
|---|---|---|
| Boot & elements | `flexibuild:init`, `flexibuild:elements:register` | `flexibuild:elements`, `flexibuild:template_kinds`, `flexibuild:entry_types` |
| Editor | `flexibuild:editor:footer` (print scripts/HTML) | `flexibuild:can_edit`, `flexibuild:editor:config`, `flexibuild:editor:head`, `flexibuild:editor:scripts`, `flexibuild:editor:exit_url`, `flexibuild:canvas:head`, `flexibuild:allow_type`, `flexibuild:preview:context` |
| Saving | `flexibuild:saved`, `flexibuild:template:created`, `flexibuild:template:deleted`, `flexibuild:globals:saved` | `flexibuild:before_save`, `flexibuild:revisions_to_keep`, `flexibuild:globals` |
| Rendering | | `flexibuild:render:html`, `flexibuild:render:dynamic:before`, `flexibuild:render:dynamic:{kind}`, `flexibuild:loop:query`, `flexibuild:loop:items`, `flexibuild:menu:items`, `flexibuild:breadcrumbs`, `flexibuild:archive_pagination`, `flexibuild:full_width` |
| Dynamic data | | `flexibuild:token` (`$value, $key, $arg, $context`), `flexibuild:tokens`, `flexibuild:setting_tokens` |
| Conditions | | `flexibuild:conditions:types`, `flexibuild:condition:{type}`, `flexibuild:condition`, `flexibuild:pick:{kind}`, `flexibuild:context` |
| Full pages | `flexibuild:page:before`, `flexibuild:page:after` | `flexibuild:page:plan`, `flexibuild:page:head`, `flexibuild:page:html`, `flexibuild:page:body_class` |
| Forms | `flexibuild:form:submitted` (`$values, $settings, $formName, $doc, $request`) | `flexibuild:form:validate`, `flexibuild:form:email`, `flexibuild:form:rate_limit` |
| Media & API | `flexibuild:media:uploaded`, `flexibuild:fonts:uploaded` | `flexibuild:media:items`, `flexibuild:media:upload`, `flexibuild:media:allowed_types`, `flexibuild:media:max_kb`, `flexibuild:fonts:allowed_types`, `flexibuild:fonts:max_kb`, `flexibuild:api:{action}` (add your own editor endpoints) |
| Admin | `flexibuild:admin:menu` (add pages with `Panel::submenu('flexibuild', …)`) | `flexibuild:admin:page_url` |

### CMS hooks FlexiBuild uses

`front:resolve`, `front:views`, `entry:content`, `entry:title`, `front:before_render`, `front:assets`, `front:head`,
`front:footer`, `front:title`, `routes:register`, `cms:init`, `admin:menu`, `admin:ready`, `admin:entries:row_actions`,
`admin:form:flx_*`, `navigation:locations`, `content_blocks:areas`, `revisions:meta_keys`, `revisions:meta_labels`,
`revision:restored`, `boholwebai:flexibuild:saved`. SDK classes: `Hook`, `Setting`, `Account`, `Panel` (`menu`, `submenu`,
`editorPanel`, `tool`, `notice`, `url`, `pageUrl`), `Content`, `Template`, `Extension`, `Asset`, `Shortcode`,
`ContentBlock`, `Navigation`, `Respond`, `Site` — all calls go through `src/Compat.php`.

**Valid HTML:** the CSS and Google Fonts of the page's design and its popups are added to `<head>` with
`Asset::inlineStyle()` / `Asset::style()`, so pages pass the W3C checker (no `<style>` inside `<body>`).
**Revisions:** the core keeps the `_flx_*` meta with every save, so *Compare & restore* brings a design back too;
FlexiBuild's own editor revisions (last 30 saves) work as before.

---

## Developing the editor

```bash
cd content/extensions/flexibuild/editor-src
npm install
npm run build      # → assets/editor.js and assets/frontend.js
npm run watch      # rebuild on change
node gen-icons.mjs # regenerate the bundled Lucide icon set (edit the list inside)
```

```
flexibuild.php            extension header + bootstrap
src/                        PHP: Plugin, Api (routes), Editor, Renderer, Frontend, Conditions, Context,
                            Storage, Globals, Forms, Elements, Admin, Compat (CMS 2.0 SDK adapter),
                            Guard (error safety net), Cache, FlexiBuild (public API)
migrations/                 tables
assets/                     editor.js/css, canvas.css, frontend.js/css (built)
editor-src/src/             React editor: elements/*, design.js (style controls + CSS compiler),
                            render.js (HTML compiler), store.js, ui/*, library.js, runtime/frontend.js
```

## Notes for this release

- 2.0 targets the BoholwebCMS 2.0 developer API only (`App\Sdk`); use FlexiBuild 1.0.x on CMS 1.x sites.
- Every hook FlexiBuild adds is wrapped: if a callback throws, the error is logged to `storage/logs/laravel.log` and
  shown as an admin notice instead of breaking the page.
- Media: the picker lists the CMS media library (`App\Models\Media`, when present) plus files uploaded from the builder
  (`storage/app/public/flexibuild`).
- Breakpoints are fixed at 1024px and 767px.
- Element markup changes in future versions apply the next time a design is saved.
