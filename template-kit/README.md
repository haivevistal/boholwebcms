# BoholwebCMS Template Kit

Templates are the site designs of BoholwebCMS, and they are React. A template is a folder in
`content/templates/{slug}`:

```
content/templates/my-template/
├── template.json      ← manifest (name, regions, menus, page layouts, customizer)
├── functions.php      ← optional, loaded on every request while active (hooks, shortcodes…)
├── screenshot.png     ← shown in Design and Branding → Templates
├── src/index.jsx      ← React source (export default { Layout, views })
└── dist/template.js   ← built bundle (+ dist/template.css) — this is what the site loads
```

Build with `npm run build:templates` (all) or `npm run build:templates -- my-template`.
Add `--watch` while developing: `node template-kit/build-all.mjs my-template --watch`.

## Entry point

```jsx
import { Content, Menu, Region, Comments, Pagination, useTemplate, useTemplateSetting } from '@boholwebcms/template';
import { Link } from '@inertiajs/react';
import './style.css';

function Layout({ site, children }) {
    return (<><header><Link href={site.url}>{site.name}</Link><Menu location="primary" /></header>
             <main>{children}</main>
             <footer><Region name="footer" /></footer></>);
}

const Single = ({ view }) => (<article><h1>{view.entry.title}</h1><Content html={view.entry.content} /><Comments /></article>);
const Index  = ({ view }) => view.entries.map((p) => <h2 key={p.id}><Link href={p.permalink}>{p.title}</Link></h2>);

export default { Layout, views: { index: Index, single: Single, page: Single } };
```

The server sends a **view hierarchy** in `view.templates`, most specific first, and the first view
your template (or an extension, via `CMS.registerView()`) implements is used:

| Page | Hierarchy |
|---|---|
| Static front page | `front-page`, `layout-{name}`, `page-{slug}`, `page-{id}`, `page`, `singular`, `index` |
| Blog home | `front-page`, `home`, `index` |
| Single entry / CPT | `layout-{name}`, `single-{type}-{slug}`, `single-{type}`, `single`, `singular`, `index` |
| Page | `layout-{name}`, `page-{slug}`, `page-{id}`, `page`, `singular`, `index` |
| Category / Tag | `category-{slug}`, `category`, `archive`, `index` (tag: `tag-…`) |
| Custom taxonomy | `taxonomy-{tax}-{term}`, `taxonomy-{tax}`, `taxonomy`, `archive`, `index` |
| Entry type archive | `archive-{type}`, `archive`, `index` |
| Author / Date | `author-{username}`, `author`, `archive`, `index` / `date`, `archive`, `index` |
| Search / 404 | `search`, `index` / `404`, `index` |

`layout-{name}` comes from the **Layout** chosen when editing a page (`page_layouts` in template.json).

## Props every view receives

`site` · `template` (`slug`, `stack`, `settings` = Customizer values, `media` = URLs for image controls,
`page_layouts`) · `view` (`kind`, `templates`, `title`, `entry`, `entries`, `pagination`, `archive`, `search_query`) ·
`viewName` (the view being rendered) · `menus` · `regions` · `comments` · `toolbar` · `privacy` · `meta`.

## Helpers from `@boholwebcms/template`

`useTemplate()`, `useTemplateSetting(name, fallback)`, `useTemplateMedia(id)`, `useTemplateLayout()`, `layoutVars(layout)`, `Content`, `Menu`, `Region`,
`Slot`, `Pagination`, `SearchForm`, `Comments`, `CommentForm`, `PasswordForm`, `SmartLink`, `Toolbar`, `formatDate`,
`process(name, value, …)` (run JS modifiers), `trigger(name, …)` (JS events), the translation helpers `__`, `plural`,
`context`, `format`, plus `Head`, `Link`, `router`, `useForm`, `usePage` from Inertia.

Extensions add React nodes to slots and regions with `CMS.Hook.modify('template:slot:after_entry', (nodes, props) => [...nodes, <Share />])`.

## Customizer settings

Controls in template.json (`"customizer": [{"id": "colors", "title": "Colors", "controls": [{"id": "accent_color", "type": "color", "default": "#4f46e5"}]}]`)
are stored per template; read them with `useTemplateSetting('accent_color')` in React or `Template::get('accent_color')`
in PHP. Add `"store": "site"` to a control to save it as a site setting instead (like the site title).

## Layout widths (Site Designer → Layout)

Add `"layout": true` to template.json — or your own defaults, `"layout": {"width": 1280, "header": "full"}` — and
Site Designer gets a **Layout** section: the site width (px), and for the header, the content and the footer either the
site width or the full window width (the content can also have a custom width). Child templates inherit the parent's
setting. The defaults are `width` 1200, `header`/`content`/`footer` `"contained"`, `content_width` 820.

The core prints the result as CSS variables on `:root`, so most templates only need CSS:

```css
.site-header .container { max-width: var(--cms-header-width, 1200px); }
.site-main .container   { max-width: var(--cms-content-width, 1200px); }
.site-footer .container { max-width: var(--cms-footer-width, 1200px); }
/* --cms-site-width is the site width itself */
```

The values are also in the props as `template.layout` (`{width, header, footer, content, content_width}`, or `null`
when the template didn't opt in): `useTemplateLayout()` in React, `Template::layout()` in PHP, and
`layoutVars(layout)` turns them into the same CSS variables for an inline `style`. The preview updates live.
Extensions can change them with the `template:layout` modifier (`$layout, $slug`). Keep full-width page layouts
(such as a landing page) full width whatever the setting is.

## Content block areas

Every region in template.json (`"regions": {"sidebar": "Sidebar", "footer": "Footer"}`) is a block area
in **Design and Branding → Content Blocks**. Place `<Region name="sidebar" className="…" />` where it should appear; it receives the
blocks' HTML (each a `<section class="cms-block cms-block-{type}">` with an `<h2 class="cms-block-title">`) followed by
anything printed by listeners of the `template:region:sidebar` event. Style `.cms-block` and `.cms-block-title` in your template CSS.

## Child templates

Set `"parent": "aurora"` in template.json. The parent bundle loads first; the child bundle's views
override the parent's by name, and its `functions.php` runs before the parent's.

## template.json fields

`name`, `description`, `version`, `author`, `author_website`, `website`, `requires` (CMS version), `requires_php`,
`parent`, `translation_domain`, `translations_folder`, `update_feed`, `tags`, `screenshot`, `script`, `style`,
`regions`, `menus`, `page_layouts`, `customizer`, `layout`.
