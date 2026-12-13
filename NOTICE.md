# BoholwebCMS — Copyright & Third-Party Notices

**BoholwebCMS** — Copyright (c) 2026 **[BoholwebWP](https://boholwebwp.com)**, https://boholwebcms.com
Licensed under the MIT License — see [LICENSE](LICENSE).

This includes the BoholwebCMS core (`app/`, `routes/`, `config/cms.php`, `bootstrap/preinstall.php`,
`database/migrations/`), the admin and front-end React code (`resources/js/`), the template kit, the bundled
templates (Aurora, Minimal Journal, Aurora Child) and the FlexiBuild page builder extension (its own LICENSE,
NOTICE.md and THIRD-PARTY-LICENSES.md are in content/extensions/flexibuild/).

When you redistribute BoholwebCMS or a modified version, keep the LICENSE file and this notice.

## Trademarks

“BoholwebCMS” and “BoholwebWP” are names of BoholwebWP (https://boholwebwp.com). The MIT License covers the code,
not these names: forks should use a different name unless you have permission.

WordPress® is a registered trademark of the WordPress Foundation. BoholwebCMS is an independent project. It is
not affiliated with or endorsed by the WordPress Foundation, and it contains no WordPress source code. Since 2.0 its
developer API has its own names (`Hook::on`, `Hook::modify`, `Setting::get`, `Panel::menu`, `entry:saved` …). The
name "WordPress" appears only where BoholwebCMS refers to it: the importer for WordPress export files.

## Third-party software

BoholwebCMS is built on the following open-source software. Their licenses apply to those components, and the
full license texts ship with each package (`vendor/*/LICENSE` after `composer install`, `node_modules/*/LICENSE`
after `npm install`).

### Server side (installed by Composer)

| Component | License | Copyright |
|---|---|---|
| Laravel Framework (`laravel/framework`), Laravel Tinker | MIT | © Taylor Otwell |
| Laravel application skeleton (`artisan`, `public/index.php`, `bootstrap/app.php`, `config/database.php`, base migrations), modified | MIT | © Taylor Otwell |
| Inertia.js Laravel adapter (`inertiajs/inertia-laravel`) | MIT | © Jonathan Reinink |
| Symfony components (via Laravel) | MIT | © Fabien Potencier |
| PHPUnit (development only) | BSD-3-Clause | © Sebastian Bergmann |
| Other Composer dependencies | see `composer licenses` | respective authors |

Run `composer licenses` for the complete list.

### Browser side (compiled into `public/build` and the template bundles)

| Component | License | Copyright |
|---|---|---|
| React, React DOM | MIT | © Meta Platforms, Inc. and affiliates |
| Inertia.js (`@inertiajs/react`, `@inertiajs/core`) | MIT | © Jonathan Reinink |
| Tiptap editor (`@tiptap/*`) | MIT | © überdosis GbR |
| ProseMirror (`prosemirror-*`) | MIT | © Marijn Haverbeke and others |
| Lucide icons (`lucide-react`) | ISC | © Lucide Contributors; portions © Cole Bemis (Feather, MIT) |
| Axios | MIT | © Matt Zabriskie & Collaborators |
| qs | BSD-3-Clause | © Nathan LaFreniere and other contributors |
| Tailwind CSS (build tool; generated CSS) | MIT | © Tailwind Labs, Inc. |
| Vite, @vitejs/plugin-react, laravel-vite-plugin (build tools) | MIT | © VoidZero Inc. and Vite contributors; © Taylor Otwell |

All other MIT-licensed runtime packages: @inertiajs/core, @inertiajs/react, @tiptap/core, @tiptap/extension-blockquote, @tiptap/extension-bold, @tiptap/extension-bullet-list, @tiptap/extension-code, @tiptap/extension-code-block, @tiptap/extension-document, @tiptap/extension-dropcursor, @tiptap/extension-gapcursor, @tiptap/extension-hard-break, @tiptap/extension-heading, @tiptap/extension-horizontal-rule, @tiptap/extension-image, @tiptap/extension-italic, @tiptap/extension-link, @tiptap/extension-list, @tiptap/extension-list-item, @tiptap/extension-list-keymap, @tiptap/extension-ordered-list, @tiptap/extension-paragraph, @tiptap/extension-placeholder, @tiptap/extension-strike, @tiptap/extension-text, @tiptap/extension-text-align, @tiptap/extension-underline, @tiptap/extensions, @tiptap/pm, @tiptap/react, @tiptap/starter-kit, agent-base, asynckit, axios, call-bind-apply-helpers, call-bound, combined-stream, debug, delayed-stream, dunder-proto, es-define-property, es-errors, es-object-atoms, es-set-tostringtag, fast-equals, follow-redirects, form-data, function-bind, get-intrinsic, get-proto, gopd, has-symbols, has-tostringtag, hasown, https-proxy-agent, laravel-precognition, linkifyjs, lodash-es, math-intrinsics, mime-db, mime-types, ms, object-inspect, orderedmap, prosemirror-changeset, prosemirror-commands, prosemirror-dropcursor, prosemirror-gapcursor, prosemirror-history, prosemirror-inputrules, prosemirror-keymap, prosemirror-model, prosemirror-schema-list, prosemirror-state, prosemirror-tables, prosemirror-transform, prosemirror-view, proxy-from-env, react, react-dom, rope-sequence, scheduler, side-channel, side-channel-list, side-channel-map, side-channel-weakmap, use-sync-external-store, w3c-keyname.

Run `npx license-checker --production --summary` for the complete list.

### Fonts & services

- Admin font **Inter** (SIL Open Font License 1.1, © The Inter Project Authors), loaded from fonts.bunny.net.
- Avatars come from **Gravatar** (gravatar.com) by email hash. Filter `get_avatar_url` to change or turn this off.
