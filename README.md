<h1 align="center">BoholwebCMS</h1>

<p align="center"><strong>A free, open-source CMS built on Laravel, React and Inertia.js: the WordPress way of working, on a modern stack.</strong></p>

<p align="center">
  <a href="LICENSE"><img alt="MIT License" src="https://img.shields.io/github/license/haivevistal/boholwebcms?color=blue"></a>
  <a href="https://github.com/haivevistal/boholwebcms/releases/latest"><img alt="Latest release" src="https://img.shields.io/github/v/release/haivevistal/boholwebcms"></a>
  <a href="https://packagist.org/packages/boholweb/boholwebcms"><img alt="Packagist" src="https://img.shields.io/packagist/v/boholweb/boholwebcms?label=packagist"></a>
  <img alt="PHP 8.2+" src="https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white">
  <img alt="Laravel 12 / 13" src="https://img.shields.io/badge/Laravel-12%20%7C%2013-FF2D20?logo=laravel&logoColor=white">
  <img alt="React" src="https://img.shields.io/badge/React-Inertia.js-61DAFB?logo=react&logoColor=black">
  <a href="https://github.com/haivevistal/boholwebcms/stargazers"><img alt="GitHub stars" src="https://img.shields.io/github/stars/haivevistal/boholwebcms?style=social"></a>
</p>

<p align="center">
  <a href="https://boholwebcms.com">Website</a> ·
  <a href="https://boholwebcms.com/boholwebcms-quick-start-guide"><strong>Quick-start guide</strong></a> ·
  <a href="https://www.youtube.com/watch?v=doPhFFylMxM">Video tour</a> ·
  <a href="https://boholwebcms.com/marketplace">Marketplace</a> ·
  <a href="https://forum.boholwebcms.com">Forum</a> ·
  <a href="SECURITY.md">Security</a> ·
  <a href="CONTRIBUTING.md">Contributing</a>
</p>

<p align="center">
  <img src="content/templates/aurora/screenshot.png" alt="A BoholwebCMS site using the Aurora template" width="49%">
  <img src=".github/assets/admin-dashboard.webp" alt="The BoholwebCMS admin dashboard" width="49%">
</p>

## Why BoholwebCMS

- **Familiar if you know WordPress**: entries, pages, media, comments, menus, users and roles, with extensions and templates you install from a `.zip`.
- **Modern stack**: Laravel 12 or 13 on the back end, React and Inertia.js in the admin and templates. No legacy PHP templates to fight.
- **Up and running in minutes**: a 4-step web installer, or `composer create-project`. MySQL, MariaDB, PostgreSQL, SQL Server or SQLite.
- **Connect Claude**: the bundled Boholweb MCP extension (off until you turn it on) lets you add your site to Claude as a connector and ask it to build pages, change the design or fix extensions — after you sign in and approve. Changing code also needs `BOHOLWEB_MCP_CODE=true` in `.env`.
- **Visual page builder included**: FlexiBuild comes with every site and is switched on from the start. Design pages, headers, footers and popups with drag & drop and live responsive editing.
- **Built-in essentials**: SEO basics (titles, meta, sitemap, robots.txt), REST and GraphQL APIs, translations and in-admin updates. Add more, like FlexiBuild Pro or the ShopCore store, from the [Marketplace](https://boholwebcms.com/marketplace).
- **Free and MIT-licensed**: self-host it anywhere, on any PHP host.

## Quick start

```bash
composer create-project boholweb/boholwebcms my-site
cd my-site
php artisan serve        # open http://localhost:8000 and follow the installer
```

New to BoholwebCMS? The **[quick-start guide](https://boholwebcms.com/boholwebcms-quick-start-guide)** takes you from download to a live site in about 10 minutes.

## Video tour

<a href="https://www.youtube.com/watch?v=doPhFFylMxM"><img src="https://img.youtube.com/vi/doPhFFylMxM/hqdefault.jpg" alt="Watch the BoholwebCMS video tour on YouTube" width="480"></a>

<p>
  <img src=".github/assets/page-builder.webp" alt="The FlexiBuild page builder extension" width="70%">
</p>

## How it works
A CMS built on **Laravel 12 or 13 + Inertia.js + React**. Add features with **Extensions**, change the look with **Templates** (both installable from `.zip` files), extend everything with **events, modifiers and shortcodes**, and add your own admin menus and pages through a small developer API (`Hook`, `Panel`, `Content`, `Setting` …).

- **Extensions** live in `content/extensions/{slug}`. They have a header comment (`Extension Name: …`), activation/deactivation/uninstall hooks, their own migrations, and they load on every request while active.
- **Templates** live in `content/templates/{slug}`. They're React bundles described by `template.json`, with a `functions.php`, a Customizer, page layouts, regions (blockget areas), menus and child-template support.
- **Every feature is hookable**: content (`entry:content`, `entry:title`, …), queries, permalinks, admin menus, list tables, editors, settings, dashboard, auth, comments, users, media, and the front end (PHP *and* JS hooks).

---

## Requirements

PHP 8.2+ (ext: `pdo_sqlite` or `pdo_mysql`, `zip`, `gd`, `mbstring`), Composer 2, Node 20+.

## Installation

### Quick install with Composer

```bash
composer create-project boholweb/boholwebcms my-site
cd my-site
php artisan serve        # then open http://localhost:8000 and follow the installer
```

On a server, point the web root at `my-site/public` and open the site in a browser to run the installer.
Front-end assets come prebuilt, so Node isn't needed.

### Download

Get the latest zip from https://boholwebcms.com or from the
[GitHub releases](https://github.com/haivevistal/boholwebcms/releases), unzip it on your server and follow
"Web installer" below.

### Web installer

1. Upload the files to your server and point the web root (document root) at the **`public/`** folder.
2. Run `composer install --no-dev --optimize-autoloader` in the site folder (the page tells you if you forgot).
3. Open your site in the browser — you are sent to **`/install`**, a 4-step wizard:
   - **Server check** — PHP version, extensions, database drivers and writable folders.
   - **Database** — choose **MySQL, MariaDB, PostgreSQL, SQL Server or SQLite**, enter host, port, database name, username, password and a **table prefix** (e.g. `bw_`, so several sites can share one database). *Test connection* checks the credentials, shows the server version, warns if the prefix is already in use, and offers to **create the database** if it doesn’t exist.
   - **Site information** — site title, tagline, site URL, timezone, administrator username / email / password (with generator and strength meter), starting template, sample content, the FlexiBuild page builder (on by default), search-engine visibility and production mode.
   - **Install** — saves everything to `.env`, creates the tables, roles, admin account, settings and sample content, links `public/storage`, and shows a step-by-step log, then a **Log In** button.

On a fresh server the installer creates `.env` from `.env.example` and generates the `APP_KEY` automatically (`bootstrap/preinstall.php`). The site folder (or at least `.env`), `storage/`, `bootstrap/cache/` and `content/` must be writable by the web server. Once installed, `/install` is locked; to reinstall, delete `storage/app/.cms-installed` and the database tables.

### Command line

```bash
composer install
cp .env.example .env               # set DB_CONNECTION / DB_* (SQLite works out of the box)
php artisan key:generate
php artisan cms:install            # --title= --username= --email= --password= --template= --no-flexibuild --no-sample --fresh --force
php artisan serve                  # http://localhost:8000  —  admin at /admin
```

Front-end assets are prebuilt; run `npm install && npm run build:all` only after changing the React sources or templates.

**Extension & template assets on nginx (CloudPanel, Forge, …):** these servers usually answer `.css/.js/.png` URLs straight
from disk, so files under `content/` would 404. BoholwebCMS therefore copies extension/template CSS, JS, images and fonts
into `public/content/` the first time they're used (never PHP files) and refreshes them when they change. `public/`
must be writable by PHP for this. Alternatives: `CMS_PUBLISH_ASSETS=false` plus a `public/content → ../content` symlink.

Production: run `php artisan storage:link` if the installer couldn’t, add the scheduler (`* * * * * php artisan schedule:run`) so the `cron:tick` event fires (scheduled entries and tasks), and set `CMS_DISALLOW_FILE_EDIT=true`.

Useful commands:

```bash
php artisan cms:extension list | activate flexibuild | deactivate flexibuild | delete my-extension | make "My Extension"
php artisan cms:template list | activate minimal
npm run build:templates -- aurora           # rebuild one template   (node template-kit/build-all.mjs aurora --watch)
php artisan test                         # PHPUnit suite
php tests/standalone/run.php             # framework-free core smoke tests
php tests/standalone/optimizer.php       # joined stylesheets, local Google Fonts, search patterns
php tests/database/run.php --wipe        # install + full check on the .env database (MySQL, MariaDB, PostgreSQL, SQLite); WIPES it
php tests/standalone/install.php         # installer pieces (.env writer, DB probe, requirements)
php tests/standalone/update.php          # release build → sign → verify → install → rollback
php tests/standalone/closures.php        # every closure is given the variables it reads
php tests/standalone/assets.php          # public asset mirroring
php tests/standalone/ai.php              # BoholwebAI: file guard, validator, providers, MCP
php tests/standalone/manifest.php        # extension.json, version constraints, dependencies
php tests/standalone/audit.php           # Site Audit: page analysis, scoring, text report
php tests/standalone/graphql.php         # GraphQL schema, auth, limits (needs composer install)
php tests/standalone/seo.php             # meta descriptions, SEO titles, robots.txt, sitemap XML
php tests/standalone/twofactor.php       # two-factor: TOTP test vectors, replay, recovery codes, required roles
php tests/standalone/recovery.php        # broken extensions/templates: not activated, switched off, reported
php tests/standalone/revisions.php       # revisions: what is kept, the diff
php tests/standalone/package-history.php # extension/template history: snapshots, restore, file revisions
php tests/standalone/directory.php       # directory search, directory keys
```

---

## Admin

| Menu | Screens |
|---|---|
| Dashboard | Home (Welcome, Site Overview, Activity, System Status, Quick Entry + extension cards — arrange, collapse and hide them with **View Options**), System Updates (core, extensions, templates) |
| Entries | All Entries, Add Entry (with revisions), Categories, Tags |
| Comments | Moderation queue, approve/spam/trash, reply, edit, bulk actions |
| Media Library | Library grid, drag & drop upload, auto image sizes, details |
| Pages | All Pages, Add Page (hierarchy, templates, order) |
| Design and Branding | Templates (upload/activate/delete, History), Site Designer (live preview, Layout widths), Content Blocks, Navigation (menus), Template File Editor (with revisions) |
| Extensions | Installed Extensions (with History), Add Extension (zip upload or scaffold), Extension File Editor (with revisions) |
| Users | All Users, Add User, Roles (permission editor), Profile (with Language and API Keys) |
| Tools | Available Tools, Import (WordPress, BoholwebCMS JSON), Export, System Status (Status & Info), Site Audit, GraphQL Explorer (when GraphQL is on), Scheduled Tasks, Hooks Inspector, Clear Cache + extension tools |
| Configuration | General, Email, Writing (incl. revisions and versions to keep), Reading (incl. sitemap and robots.txt), Discussion, Media, Permalinks, API (GraphQL switch), Privacy + extension pages |

**Menu headings.** The sidebar is split into headings: **General** (Dashboard, Entries, Pages and other entry types,
Media Library, Comments), **Apps** (menus added by extensions) and **Administration** (Design and Branding,
Extensions, Users, Tools, Configuration). The account menu (profile, About, log out) is at the top
right. Put a menu under a heading with `Panel::menu('shop', ['group' => 'general', …])`, add a heading with
`Panel::group('marketing', ['title' => 'Marketing', 'order' => 60])` (General 10, Apps 50, Administration 90), give an
entry type one with `'menu_group' => 'marketing'`, or change them all with the `admin:menu:groups` modifier.

**Menu names and slugs.** The menu labels above are what people see; extensions address the menus by their slugs, which
haven't changed: `appearance` (Design and Branding: `templates`, `customize`, `widgets`, `nav-menus`, `template-editor`),
`settings` (Configuration), `media` (Media Library), `dashboard` → `updates` (System Updates). So
`Panel::submenu('settings', …)` still adds a page under Configuration and `Panel::submenu('appearance', …)` one under
Design and Branding. Content Blocks are built with `ContentBlock::register()`, Navigation with
`Navigation::location()`, the Site Designer from template.json's Customizer controls. Rename the menus again for one
site with the `admin:menu:items` modifier.

Custom entry types registered by extensions get their own menu, list table and editor automatically.

**View Options** (the tab at the top right of the Dashboard, every entry list and Scheduled Tasks) let each user
show or hide dashboard boxes and list columns and choose how many items a page lists; the dashboard boxes can also be
dragged, moved with the arrows and collapsed. Choices are saved per user (user meta `view_options`). Extension screens
can use the same component (`CMS.components.ViewOptions`, `CMS.saveViewOptions`) and
`app(App\Cms\Admin\ViewOptions::class)->get('my-screen')` on the server.

### Moving from WordPress

**Tools → Import → WordPress** reads the file from WordPress' *Tools → Export → All content* and imports posts (as
entries), pages, WooCommerce products (prices, sale prices, SKU, stock, gallery → product fields such as `_price`, `_sku`, `_stock`), any custom post type
(you choose what each becomes), media files (downloaded into the media library), comments with replies, custom
fields, categories, tags, custom taxonomies and navigation menus. Authors become users or are assigned to existing
ones. Block-editor markup is cleaned up, classic-editor text gets paragraphs, and links/images pointing at the old site
are rewritten. Big sites import in batches with a progress bar, so it works on shared hosting. Items whose slug already
exists are skipped, so a failed import can simply be run again.

Hooks: modifiers `importer:wordpress:entry_data`, `importer:wordpress:entry_meta`, `importer:wordpress:type_map`;
events `importer:wordpress:entry_imported`, `importer:wordpress:done`. Importers from other systems can add themselves
to the Import screen with the `tools:importers` modifier.

### System Status

**Tools → System Status** has a **Status** tab — tests marked critical, recommended or passed (PHP version and modules,
updates waiting, inactive extensions/templates, a default template, debug mode, HTTPS, file editors, writable folders,
storage link, GraphQL, the cron job, past-due scheduled tasks, persistent object cache, config cache, email, upload size,
search engine visibility, timezone, disk space, and a live check that boholwebcms.com is reachable) — and an **Info**
tab with everything about the site, server, database, extensions and templates, with *Copy site info to clipboard*.
A **System Status** box on the Dashboard summarizes it.

```php
Hook::modify('system_status:tests', function (array $tests) {
    $tests['direct']['shop_currency'] = ['label' => 'Shop currency', 'test' => fn () => [
        'status' => Setting::get('shop_currency') ? 'good' : 'recommended',
        'label' => Setting::get('shop_currency') ? 'Your shop currency is set' : 'Set your shop currency',
        'badge' => 'general', 'description' => 'Configuration → Shop.',
    ]];
    // $tests['async'][…] tests run in the browser after the page loads (good for slow remote checks).
    return $tests;
});
Hook::modify('system_status:info', fn ($info) => $info + ['shop' => ['label' => 'Simple Shop', 'fields' => ['Orders' => 42]]]);
```

### Site Audit

**Tools → Site Audit** puts everything in one report, scored 0–100 per section:

| Section | What it checks |
|---|---|
| Updates | BoholwebCMS, each extension and template with a newer version (and why one can't update yet), PHP version, whether update checks run |
| Security | the System Status security checks, open registration with a powerful default role, an administrator called “admin”, too many administrators |
| SEO | site title and tagline, search engine visibility, URL structure; on the live pages: titles, meta descriptions (missing, too long, shared), one `<h1>`, image alt text, `lang`, viewport, canonical, noindex; robots.txt and sitemap.xml; duplicate titles, thin content, Media images without alt |
| Speed | load time and HTML size of each page, CSS/JS weight, lazy images, compression, OPcache, caches, Media images over 500 KB |
| Template | active template present and built, template errors, its requirements, empty menu locations and block areas, template updates |
| Extensions | extensions switched off by errors, unmet requirements (manifest), missing `extension.json`, very many active extensions |

The pages are loaded **by your browser, as a logged-out visitor** (home plus recent pages), so the checks see what
visitors see and work on hosts that block a server from requesting itself; the server details come from System Status.
**Download** saves a text report; **Print** prints it. With BoholwebAI set up, **Ask BoholwebAI** opens the chat: it runs
`site_audit`, writes a prioritised plan (fix first / next / good) and saves it next to the findings with
`save_audit_report`. Desktop AI tools get the same tools over MCP (the server loads the pages then). Extend it with
`Hook::modify('site_audit:sections', fn ($sections, $audit) => …)` (a section: `title`, `items`; each item: `status` critical|recommended|good|info,
`title`, `detail`, `fix`, `url`) or `site_audit:report`; the last report is in the `site_audit_last` setting.

### Search engines: titles, descriptions, social sharing, sitemap, robots.txt

Basic SEO is built in — no extension needed. Every public entry type (entries, pages, products …) has a
**Search engines** box below the editor:

| Field | What it does |
|---|---|
| **SEO title** | The `<title>`, `og:title` and `twitter:title`, used exactly as typed (counter: aim for 50–60). Empty: “Title – Site name”. |
| **Meta description** | See the table below (counter: aim for 150–160). |
| **Social image** | `og:image` / `twitter:image` when the link is shared. Empty: the featured image, then the default social image. |
| **Canonical URL** | Only for content first published elsewhere; empty: the page's own address. |
| **Hide from search engines** | `noindex, follow`, and left out of the sitemap. |

Site-wide, in **Configuration → Reading → Search engines**: the **title separator** (– — \| · • » / ~), a **default
social image**, your **X (Twitter) username** (`twitter:site`) and the **Google Search Console** and **Bing Webmaster
Tools** verification codes (paste the code or the whole `<meta>` tag). Every page also gets `og:type`, `og:locale`,
`og:site_name`, `twitter:card` (`summary_large_image` with an image), `article:published_time` / `modified_time` on
entries, the image's alt text, a canonical link and JSON-LD. The home page is “Site name – Tagline”.

**Meta descriptions.** What each page gets in `<meta name="description">`, `og:description` and its JSON-LD:

| Page | Description |
|---|---|
| Entry or page | the Search engines box → the excerpt → the start of the content → for page-builder pages, the text visitors see (a password-protected entry never shows its content) |
| Entries page | that page's Search engines box or excerpt |
| Category, tag, taxonomy | the term's description, or “Entries in “Travel” on Site name.” |
| Author · entry type archive · date archive | the author's bio · the type's description · a sentence naming the list |
| Home showing latest entries, or a page with no text at all as the front page | the tagline |
| Page 2, 3 … of a list | the same, with “– Page 2” |

Hidden entries get `noindex, follow` and are left out of the sitemap; search results are always `noindex, follow`.
Meta keys: `_seo_title`, `_meta_description`, `_social_image`, `_canonical_url`, `_noindex` (`App\Cms\Seo\Seo::TITLE`,
`::DESCRIPTION`, `::IMAGE`, `::CANONICAL`, `::NOINDEX`). The REST API returns
`"seo": {"description", "noindex", "title", "canonical", "image_id"}` (plus `"written"` with `view=edit`) and accepts
`{"seo": {"title": "…", "description": "…", "canonical": "https://…", "image_id": 12, "noindex": true}}`;
GraphQL has `Entry.seo` (`imageId`) and `EntryInput.seo`. BoholwebAI writes a description for every page it creates.
Change any tag with the `front:meta` modifier (keys `title`, `description`, `canonical`, `image`, `image_alt`, `robots`,
`twitter_site`, `verification` …) or the title alone with `front:title`.

**XML sitemap.** `/sitemap.xml` lists one sitemap per entry type and taxonomy, 1,000 URLs each
(`/sitemap-type-page-1.xml`, `/sitemap-taxonomy-category-1.xml` …), with a readable view in browsers. It contains
published entries of public types (not private, scheduled, password-protected or hidden ones), the home page when it
lists your latest entries, and categories, tags and other public terms that have entries. Turn it off in
**Configuration → Reading → XML sitemap**; it is off while “Discourage search engines” is ticked. Leave a type or taxonomy
out with `'sitemap' => false` when registering it.

**robots.txt** is generated: it keeps search engines out of `/admin/` and `/install`, adds your own lines from
**Configuration → Reading → robots.txt rules**, and points to the sitemap. A real `public/robots.txt` file is served by the
web server instead (sites that had one keep it; Site Audit says when it doesn't list the sitemap).

```php
// Another sitemap
Hook::modify('sitemap:providers', fn (array $p) => $p + ['brands' => [
    'count' => fn () => Brand::count(),
    'urls'  => fn (int $page, int $perPage) => Brand::forPage($page, $perPage)->get()
        ->map(fn ($b) => ['loc' => url('/brands/'.$b->slug), 'lastmod' => $b->updated_at])->all(),
]]);
Hook::modify('seo:description', fn (string $d, array $context) => $d);      // any page
Hook::modify('seo:entry_description', fn (string $d, Entry $entry) => $d);  // entries
Hook::modify('robots:txt', fn (string $txt) => $txt."Disallow: /cart\n");
```

Also: `seo:noindex`, `sitemap:enabled`, `sitemap:per_page`, `sitemap:entries_query`, `sitemap:terms_query`,
`sitemap:index`, `sitemap:urls`. An SEO extension can replace the sitemap or robots.txt by registering the same routes
(`routes:register` comes after the core's), or switch the core's off with `sitemap:enabled`.

### Revisions

Every save that changes an entry, page or custom entry keeps a **revision**: its title, content, excerpt and the
revisioned meta — the editor's editor panel fields for that type (price, SKU …), the Search engines box, and a FlexiBuild
design (`_flx_*`). Saves that change nothing make no revision, and stock levels, counters and other meta are never
part of one, so restoring old content can't reset them. Changes from the editor, the REST API, GraphQL, imports and
BoholwebAI all count.

- **In the editor:** a **Revisions** box in the sidebar shows the latest saves; **Compare & restore** opens the history.
- **Revisions screen:** every revision with its date and author; for each one, *what changed in this save* or *from
  it to the current version*, line by line with changed words marked; **Older / Newer**; **Restore this revision**.
- **Restoring** puts the title, content, excerpt and revisioned meta back and saves. The status stays as it is (a
  published page changes for visitors at once). The state before the restore stays in the history and the restored
  one is noted “Restored from the revision of …”, so a restore can be undone too.
- **How many:** Configuration → Writing → *Revisions to keep* (default 25 per entry; 0 stops keeping new ones). An entry
  type opts out with `'revisions' => false`. Entries that existed before revisions get their first one when opened.
- Deleting an entry for good deletes its revisions.

```php
// Keep your own meta in revisions ("prefix*" works too)
Hook::modify('revisions:meta_keys', fn (array $keys, string $type) => $type === 'event' ? [...$keys, '_event_date', '_venue_*'] : $keys);
Hook::modify('revisions:meta_labels', fn (array $labels) => $labels + ['_event_date' => 'Event date', '_venue_map' => false]); // false: restored, not shown as text
Hook::modify('revisions:keep', fn (int $keep) => 50);
Hook::on('revision:restored', fn (Entry $entry, EntryRevision $revision) => Cache::forget("event:{$entry->id}"));
```

Also `revisions:should_save` (return false to skip one), `revisions:compare`, events `revision:created`,
`revision:restoring`. In PHP: `app(App\Cms\Content\Revisions::class)->record($entry)`, `->restore($entry, $revision)`,
`$entry->revisions()`.

### Extension and template history

Templates and extensions have a history too, at two levels:

- **File revisions.** Every save in the **Template File Editor** and **Extension File Editor** keeps the file's text —
  and on the first edit, the original. The editor's **Revisions** panel lists them for the open file; click one to see
  what changed in that save or from it to the file now, then **Restore this revision** (PHP is syntax-checked first,
  and the text it replaces is kept). A file changed by FTP or an update since its last revision is noted
  “Changed outside the editor” the next time it is saved. Kept: Configuration → Writing → *Revisions to keep* (per file).
- **Saved versions.** Before an extension or template folder is replaced — an update (one click, Update all, Dashboard
  → Updates), an uploaded zip with “replace”, a directory install, the bundled refresh, or a restore — all its files
  are zipped to `storage/app/package-history/` with the version and why (“Before updating to 2.1.0”). **Extensions →
  History** (on each row) and **Templates → (details) → History** list them: **Restore** puts every file back (the
  current files are saved first, so it can be undone), **Download** gives you the zip, and **Save a copy now** saves one
  by hand before you experiment. Kept: Configuration → Writing → *Template and extension versions to keep* (default 3 each;
  0 turns them off). `node_modules` and `.git` are left out; packages over 150 MB are skipped.

Restoring changes files only: an extension's settings, data and database tables stay as they are. Deleting an extension
or template deletes its history. Restoring needs `extensions.update` / `templates.update` (and is blocked by
`CMS_DISALLOW_FILE_MODS`); file revisions need `*.edit_files` (blocked by `CMS_DISALLOW_FILE_EDIT`).

```php
$history = app(App\Cms\Extensions\PackageHistory::class);
$history->snapshot('extension', 'simple-shop', 'Before my changes');   // returns null when nothing changed
$history->restoreSnapshot($history->snapshots('extension', 'simple-shop')->first());
```

Hooks: events `package:replacing` (`$path`, `$folder` — fired by the zip installer before it replaces a folder),
`package_history:snapshot`, `package_history:restored` (`$revision, $from, $to`), `package_history:file_recorded`;
modifiers `package_history:snapshots_keep`, `package_history:max_bytes`.

### Scheduled Tasks

A queue of events to trigger later. **Tools → Scheduled Tasks** lists pending, complete, failed, canceled and past-due
tasks with their arguments, group, recurrence and log; tasks can be run or canceled from there.

```php
Cron::at(time() + Cron::HOUR, 'shop:send_reminder', [$orderId], ['group' => 'simple-shop']);
Cron::every(Cron::DAY, 'shop:daily_report', [], ['group' => 'simple-shop', 'unique' => true]);
Cron::soon('shop:sync_stock', [$productId]);
Cron::cancelAll('shop:send_reminder', [$orderId]);
Cron::next('shop:daily_report');   // timestamp | true (running) | false
Hook::on('shop:send_reminder', fn (int $orderId) => /* … */ null);
```

They run every minute from the server cron job — add `* * * * * cd /path/to/site && php artisan schedule:run >> /dev/null 2>&1`
(CloudPanel: *Site → Cron Jobs*). Without a cron job they run after page requests instead (at most once a minute), and
System Status reminds you to add one. Finished tasks are deleted after 31 days (`cron:retention`).
Hooks: events `cron:task:starting`, `cron:task:done`, `cron:task:failed`; modifiers `cron:batch_size`, `cron:time_limit`, `cron:traffic_runner`.

---

## Languages (interface translation)

Every text in the admin, the core templates and FlexiBuild goes through `__()`, so the interface can be shown in any
language. **Configuration → General → Site Language** sets the language of the site and the default for the admin; each
user can pick their own admin language in **Profile → Language**. Dates follow the language too, and right-to-left
languages (Arabic, Hebrew, Persian …) get `dir="rtl"`. A starter **Filipino** translation is included.

Where translations live (JSON or gettext `.po` files):

| What | File |
|---|---|
| Core | `lang/{locale}.json` (or `lang/default-{locale}.po`) |
| Extensions | `{extension}/languages/{domain}-{locale}.json` or `.po` — picked up automatically from the `Translation Domain` / `Translations Folder` headers |
| Templates | `{template}/languages/{domain}-{locale}.json` or `.po` — `translation_domain` / `translations_folder` in template.json (default: the folder name) |
| Overrides / language packs | `storage/app/languages/{domain}-{locale}.json` or `.po` (loaded last, so they win) |

```json
{ "": { "plural-forms": "nplurals=2; plural=(n > 1);" },
  "Save Draft": "I-save ang Draft",
  "%d comment": ["%d komento", "%d mga komento"],
  "verb\u0004Post": "I-post" }
```

PHP: `__('Text', 'my-domain')` plus `I18n::context('Post', 'verb', 'my-domain')`, `I18n::plural('%d item', '%d items', $n, 'my-domain')`,
`I18n::pluralContext()`, `I18n::html()` / `I18n::attr()` (translated and escaped), `I18n::number()`, `I18n::locale()`,
`I18n::userLocale()`, `I18n::requestLocale()`, `I18n::switchTo()` / `I18n::restore()`, `I18n::rtl()`, `I18n::load()`,
`I18n::addPath()`, `I18n::languages()`. Laravel's own `__('validation.required')` keeps working.

JavaScript (admin, templates, extension scripts): `CMS.i18n.__('Text', 'my-domain')`, `plural()`, `context()`, `format()` —
templates can `import { __, plural, format } from '@boholwebcms/template'`. The translations of every loaded domain are sent with the page.

Make a translation template (`.pot`) for translators (Poedit, Loco Translate …):

```bash
php tools/make-pot.php                                    # core → lang/boholwebcms.pot
php tools/make-pot.php content/extensions/my-extension    # → languages/my-extension.pot
php tools/make-pot.php content/templates/aurora --json    # also a {"text": ""} JSON template
```

Hooks: modifiers `i18n:text`, `i18n:text_context`, `i18n:plural`, `i18n:locale`, `i18n:request_locale`; events `i18n:switched`, `i18n:locale_set`.
`node tools/i18n-wrap.mjs <files>` wraps the visible strings of React files in `__()` (used for the core; review the diff).

## REST API

A JSON API at **`/api/v1`** for apps, headless front ends and integrations. A description of every route (OpenAPI
3.1, for Postman, Insomnia or Swagger UI) is at **`/api/v1/openapi.json`**, and `/api/v1` lists the routes.

| Route | Methods | Notes |
|---|---|---|
| `/v1/{api_path}` — `/entries`, `/pages`, `/products`, any entry type | GET, POST | `search`, `status`, `author`, `parent`, `ids`, `exclude`, `slug`, `after`, `before`, `sort`, `direction`, `page`, `per_page` (≤100), `terms[categories]=3`, `view=edit`, `expand=author,image,terms`, `fields` |
| `/v1/{api_path}/{id}` | GET, PUT/PATCH, DELETE | DELETE moves to the trash; `?force=true` deletes |
| `/v1/{api_path}/{id}/revisions`, `…/revisions/{rid}`, `…/{rid}/compare`, `…/{rid}/restore` | GET (POST to restore) | needs permission to edit the entry; `?with=content` includes the fields; compare takes `?from=` |
| `/v1/categories`, `/v1/tags`, any taxonomy | GET, POST, PUT/PATCH, DELETE | `parent`, `non_empty`, `slug`, `sort`, `direction` |
| `/v1/media` | GET, POST (multipart `file`, or raw body + `Content-Disposition`), PATCH, DELETE | `kind`, `mime`; same file checks as the media library |
| `/v1/comments` | GET, POST, PATCH, DELETE | anyone can post when comments are open; moderation rules apply |
| `/v1/users`, `/v1/users/me` | GET, POST, PATCH, DELETE | visitors see authors only |
| `/v1/users/{id\|me}/api-keys` | GET, POST, DELETE | API keys |
| `/v1/menus`, `/v1/menu-locations` | GET (PUT for menus) | menu items with resolved URLs |
| `/v1/settings` | GET, PATCH | every setting on the Settings screens (`settings.manage`) |
| `/v1/types`, `/v1/taxonomies`, `/v1/search` | GET | |

An entry looks like this (with `?view=edit` it also has `content.source`, `excerpt.source` and `password`):

```json
{ "id": 12, "type": "entry", "slug": "hello", "status": "publish", "url": "https://example.com/hello",
  "published_at": "2026-10-05T09:00:00+00:00", "updated_at": "…", "title": "Hello",
  "content": { "html": "<p>Hi</p>", "locked": false }, "excerpt": { "text": "Hi" },
  "author_id": 1, "image_id": 7, "parent_id": null, "order": 0, "layout": "",
  "comments": { "status": "open", "count": 2 }, "seo": { "description": "Hi", "noindex": false },
  "terms": { "categories": [3], "tags": [8] },
  "meta": {}, "links": { "self": "…/api/v1/entries/12", "author": "…/api/v1/users/1" } }
```

**Authentication.** Public content needs none. To write (or read drafts), create an **API key** in
**Profile → API Keys** (full or read-only access) and send it as `Authorization: Bearer bwcms_…`, or with HTTP Basic
auth as `username:bwcms_…`. Keys are stored as HMACs, can be revoked any time, and act with the user's own
permissions — except that a key can't create more keys or change the account's password or email (those need a
signed-in session). Subscribers don't get keys; decide for other roles with the `api_keys:allowed` modifier. JavaScript in the signed-in admin can use the login cookie plus the `X-CSRF-TOKEN` header. Errors look
like `{"error": {"code": "forbidden", "message": "…", "status": 403}}`; lists send `X-Total-Count`, `X-Total-Pages`
and `Link` headers.

```bash
curl "https://example.com/api/v1/entries?per_page=5&fields=id,title,url"
curl -X POST https://example.com/api/v1/entries -H "Authorization: Bearer bwcms_…" \
     -H "Content-Type: application/json" -d '{"title":"Hello","content":"<p>Hi</p>","status":"publish","terms":{"tags":["news"]}}'
curl -X POST https://example.com/api/v1/media -H "Authorization: Bearer bwcms_…" -F file=@photo.jpg
```

Settings (`.env`): `CMS_API_ENABLED=false` turns the API off, `CMS_API_CORS_ORIGINS=https://app.example.com` (comma
separated, or `*`) allows browsers on other sites to call it, `CMS_API_RATE_LIMIT=300` requests per minute per user/IP.

Extensions add endpoints with `Rest`:

```php
Hook::on('api:routes', function () {
    Rest::get('simple-shop/v1/orders/{id:\d+}', fn (Illuminate\Http\Request $request, array $params) => ['id' => (int) $params['id']], [
        'can'    => 'shop.manage',                                   // a permission, a callable, or true for public
        'params' => ['expand' => ['type' => 'boolean', 'default' => false]],
    ]);
    Rest::meta('product', '_price', ['type' => 'number']);            // read/write it in /v1/products
});
// → GET /api/simple-shop/v1/orders/12
```

Param rules: `type`, `required`, `default`, `choices`, `check` (callable → bool), `clean` (callable → value). Entry types
and taxonomies take `'in_api' => false` and `'api_path' => 'products'` when registered. Hooks: `api:routes`,
`api:entry:response`, `api:term:response`, `api:media:response`, `api:comment:response`, `api:user:response`,
`api:entries:query`, `api:entry:saved`, `api:term:saved`, `api:comment:saved`, `api:entry:deleted`, `api:index`,
`api:openapi`, `api:cors_origins`, `api:settings:fields`, `api_key:authenticated`, `api_key:rejected`. In PHP:
`Rest::url()`, `Rest::isRequest()`, `Rest::error()`.

## GraphQL API

An optional GraphQL endpoint at **`/graphql`**, built into the core (no extension). It is **off by default**: tick
**Configuration → API → GraphQL API** and save. It needs the `webonyx/graphql-php` library, which `composer install`
adds; if it's missing, Configuration → API and System Status say so and `/graphql` answers `503 graphql_unavailable`.

Every GraphQL field is answered by the matching REST route, in the same request, so **accounts, API keys,
permissions, hooks and output are exactly those of the REST API** — anything an extension adds to REST shows up here.

```bash
curl -X POST https://example.com/graphql \
  -H 'Content-Type: application/json' \
  -H 'Authorization: Bearer bwcms_…' \
  --data '{"query":"{ site { title } entries(perPage: 3) { total nodes { title url author { name } } } }"}'
```

- **Requests:** `POST` with `{"query", "variables", "operationName"}` (or a list of them: a batch of up to 10),
  `POST` with `Content-Type: application/graphql`, or `GET /graphql?query=…` (queries only — mutations must be POST).
- **Auth:** an API key (`Bearer` or `Basic`) or the login cookie; with the cookie, send `X-CSRF-TOKEN` (or Laravel's
  `X-XSRF-TOKEN`) or you're treated as a visitor. Read-only keys can run queries; mutations answer `read_only_key`.
- **Queries:** `site`, `viewer`, `entries(type:)`/`entry`, a field pair per entry type and taxonomy (`pages`/`page`,
  `products`/`product`, `categories`/`category` …), `terms`/`term`, `media`/`mediaItem`, `comments`/`comment`,
  `users`/`user`, `menus`/`menu`, `menuLocations`/`menuLocation`, `contentTypes`, `taxonomies`, `settings`, `search`,
  and `rest(path:)` for any other GET route (extension routes included). Entries have `seo` and `revisions(first:, withContent:)`.
- **Mutations:** `createEntry`/`updateEntry`/`deleteEntry`, `restoreRevision`, `createTerm`/`updateTerm`/`deleteTerm`,
  `updateMediaItem`/`deleteMediaItem`, `createComment`/`updateComment`/`deleteComment`, `createUser`/`updateUser`/
  `deleteUser`, `updateMenu`, `updateSettings`, and `restCall(method:, path:, body:)`.
- **Errors:** `{"errors": [{"message", "extensions": {"code", "status"}}]}` with the REST error codes.
- **Limits:** depth 12, complexity 1000, batch 10, query 100 KB (`CMS_GRAPHQL_MAX_DEPTH`, `CMS_GRAPHQL_MAX_COMPLEXITY`,
  or `config/cms.php → graphql`). `CMS_GRAPHQL_ENABLED=false` forces it off whatever the setting says.
- **Introspection** is on (tools like GraphiQL, Apollo and codegen need it); untick **Schema introspection** in
  Configuration → API to allow it to administrators only.
- **Explorer:** Tools → **GraphQL Explorer** (while it's on) — example queries, a schema browser, and a ready curl command.

### Extending the schema

```php
use App\Sdk\GraphQL;
use App\Sdk\Hook;

Hook::on('graphql:register', function () {
    // A field backed by your REST route:
    GraphQL::query('bookings', [
        'type' => '[JSON]',
        'args' => ['status' => 'String'],
        'resolve' => fn ($root, array $args) => GraphQL::rest('shop/v1/bookings', $args),
    ]);
    // Add a field to an existing type:
    GraphQL::field('Entry', 'readingTime', [
        'type' => 'Int',
        'resolve' => fn (array $entry) => (int) ceil(str_word_count(strip_tags($entry['content']['html'] ?? '')) / 200),
    ]);
    // A mutation (permission checks come from the REST route; read-only keys are refused):
    GraphQL::mutation('cancelBooking', [
        'type' => 'JSON', 'args' => ['id' => 'ID!'],
        'resolve' => fn ($root, array $args) => GraphQL::restWrite('POST', "shop/v1/bookings/{$args['id']}/cancel"),
    ]);
});
```

Types are written as strings (`'Entry'`, `'[Entry!]!'`, `'JSON'`) or graphql-php types; `GraphQL::type('Booking', fn () => new ObjectType([...]))`
registers your own. Modifiers: `graphql:query`, `graphql:mutation`, `graphql:types`, `graphql:fields:{Type}` and
`graphql:response`.

## Valid, semantic HTML

The admin and the bundled templates are checked with the W3C Nu HTML Checker (`vnu`): the HTML the server sends and
the rendered pages of the dashboard, entry editor, lists, media, comments, menus, settings, profile, updates, tools and
login screens, and Aurora / Minimal Journal home, single, page, search and 404 views pass without errors. Along the way:
landmarks (`header`, `nav` with labels, `main`, `aside`, `footer`) and skip links on every screen, one `h1` per page and
no skipped heading levels (content block titles are `h2`; change with the `content_block:title_tag` modifier), headings for every
`section` (untitled boxes are plain `div`s), `aria-current="page"` on the current menu item, `aria-expanded` on toggles,
no `<style>` in `<body>` (inline styles are always printed in `<head>`), and schema.org **JSON-LD** (`WebSite`, `Article`,
`WebPage`; modifier `front:structured_data`) on every front-end page.

Check your own template or extension the same way:

```bash
npx vnu-jar https://example.com/            # or: java -jar vnu.jar --skip-non-html page.html
```

## Developer API (2.0)

BoholwebCMS 2.0 has its **own** developer API. Everything an extension or template needs lives in small static
classes under `App\Sdk` — available everywhere by their short names, or imported with `use App\Sdk\Hook;`:

| Class | For |
|---|---|
| `Hook` | events and modifiers (`on`, `trigger`, `modify`, `process`, `off`, `has`, `triggered`, `clear`, `capture`) |
| `Setting` | site settings (`get`, `set`, `add`, `forget`) |
| `Account` | the signed-in user and permissions (`user`, `id`, `loggedIn`, `can`, `allows`, `meta`, `setMeta`, `forgetMeta`) |
| `Panel` | the admin: `menu`, `submenu`, `page`, `removeMenu`, `removeSubmenu`, `settingsPage`, `settingsSection`, `settingsField`, `tool`, `dashboardCard`, `editorPanel`, `notice`, `url`, `pageUrl` |
| `Content` | entry types, taxonomies and entries (`registerType`, `registerTaxonomy`, `entries`, `entry`, `save`, `meta`, `setMeta`, `url`, `termUrl`, `archiveUrl`, `termsOf`, `terms`, `imageSize` …) |
| `Template` | the active template (`get`, `set`, `all` Customizer settings, `support`, `supports`, `slug`, `path`, `url`) |
| `Extension` | `onActivate`, `onDeactivate`, `onUninstall`, `active`, `url`, `path`, `key` |
| `Asset` | `script`, `style`, `data`, `inlineScript`, `inlineStyle`, `removeScript`, `removeStyle` |
| `Shortcode` | `add`, `remove`, `render`, `strip`, `attributes`, `usedIn`, `exists` |
| `ContentBlock` · `Navigation` | content blocks and block areas · menu locations |
| `Rest` | REST endpoints (`get`, `post`, `put`, `delete`, `route`, `meta`, `url`, `error`) |
| `GraphQL` | GraphQL schema (`query`, `mutation`, `field`, `type`, `rest`, `restWrite`) |
| `Cron` | background tasks (`at`, `every`, `soon`, `cancel`, `cancelAll`, `next`, `scheduled`; `Cron::HOUR` …) |
| `I18n` | translation helpers (`context`, `plural`, `html`, `locale`, `number` …); plain strings use Laravel's `__('Text', 'domain')` |
| `Safe` · `Site` · `Respond` | escaping & cleaning (`html`, `attr`, `url`, `text`, `richText` …) · site facts (`info`, `url`, `version`, `date`) · ending a request from a hook (`json`, `success`, `error`, `redirect`, `with`) |

### Events and modifiers

| | BoholwebCMS 2.0 | Purpose |
|---|---|---|
| Listen to an event | `Hook::on('entry:saved', $callback, priority: 10)` | run code when something happens |
| Trigger an event | `Hook::trigger('shop:order:created', $order)` | run every listener |
| Add a modifier | `Hook::modify('entry:content', $callback)` | change a value before it is shown or saved |
| Process a value | `$html = Hook::process('entry:content', $html, $entry)` | run a value through every modifier |

Hook names are `subject:event`; dynamic parts are added with more colons (`entry:saved:product`,
`setting:saved:site_title`, `template:region:sidebar`). Callbacks receive as many arguments as their signature asks
for — there is no argument count to pass. Lower priority runs first. **Tools → Hooks** lists what is attached.

```php
Hook::on('entry:saved', function (Entry $entry, bool $updated) { … });
Hook::modify('entry:content', fn (string $html, Entry $entry) => $html.'<p>Thanks for reading!</p>', 20);
Hook::on('extensions:ready', fn () => …);         // every extension has loaded
Hook::on('template:booted', fn () => …);          // the template's functions.php has run
```

### Writing an extension

```php
<?php
/**
 * Extension Name: Hello Banner
 * Description: Adds a banner, a shortcode, an admin page and a setting.
 * Version: 1.0.0
 * Author: You
 * Requires CMS: 2.0
 * Translation Domain: hello-banner
 */

defined('CMS_LOADED') || exit;

use App\Sdk\{Asset, Extension, Hook, Panel, Respond, Setting, Shortcode};

Extension::onActivate(__FILE__, fn () => Setting::add('hello_text', 'Hello world!'));

// Shortcode: [hello name="Ann"]
Shortcode::add('hello', function (array $attrs, ?string $content, string $tag) {
    $attrs = Shortcode::attributes(['name' => 'friend'], $attrs, $tag);
    return '<strong>Hello '.e($attrs['name']).'</strong>';
});

// Change every entry's content
Hook::modify('entry:content', fn (string $html) => '<div class="banner">'.e(Setting::get('hello_text')).'</div>'.$html);

// Admin: a top-level menu, plus pages under core menus
Hook::on('admin:menu', function () {
    Panel::menu('hello', ['title' => 'Hello', 'permission' => 'settings.manage', 'icon' => 'sparkles', 'order' => 30,
        'render' => fn () => '<p>Plain HTML page</p>']);
    Panel::submenu('tools', 'hello-tool', ['title' => 'Hello Tool', 'render' => fn ($request) => '<p>Under Tools</p>']);
    Panel::submenu('hello', 'hello-react', ['title' => 'React page', 'render' => fn () => ['component' => 'hello/Page', 'props' => ['x' => 1]]]);
    Panel::removeSubmenu('tools', 'available-tools'); // core items can be removed too
});

// A settings page under Configuration → Hello
Panel::settingsPage('hello', [
    'title' => 'Hello Settings',
    'sections' => [['id' => 'main', 'fields' => [
        ['name' => 'hello_text', 'label' => 'Banner text', 'type' => 'text'],
    ]]],
]);

// Front-end routes, AJAX and assets
Hook::on('routes:register', fn ($router) => $router->get('/hello', fn () => 'Hi!'));
Hook::on('ajax:guest:hello_ping', fn ($request) => Respond::json(['pong' => true]));   // CMS.ajax('hello_ping')
Hook::on('front:assets', fn () => Asset::script('hello', Extension::url(__FILE__, 'assets/hello.js'), ['version' => '1.0.0']));
```

Zip the folder and upload it in **Extensions → Add Extension**, or create it from there with **Create a New Extension**.

#### The manifest: `extension.json`

Every extension should ship an `extension.json` next to its main file. It is what sites check before installing,
activating and updating, and what the directory and update feeds publish:

```json
{
    "name": "FlexiBuild",
    "slug": "flexibuild",
    "version": "2.2.4",
    "description": "Visual page builder.",
    "author": "BoholWeb",
    "homepage": "https://boholwebcms.com/extensions/flexibuild/",
    "license": "MIT",
    "main": "flexibuild.php",
    "cms": { "min": "2.2.0", "max": "3.x" },
    "php": ">=8.2",
    "dependencies": { "entry-fields": "^1.5" }
}
```

| Key | Meaning |
|---|---|
| `slug` | must match the folder name |
| `version` | `1.2.3` (must match the file header's `Version`, when there is one) |
| `main` | the PHP file to load (default `{slug}.php`); with a manifest the file needs no header |
| `cms` | `{"min", "max"}` — max is inclusive (`"3.x"` = every 3.*, `"3.2"` = every 3.2.*) — or a constraint string (`">=2.2 <4"`) |
| `php` | constraint, e.g. `">=8.2"` |
| `dependencies` | extension slug → version constraint: `^1.5` (≥1.5 <2), `~2.1` (≥2.1 <2.2), `3.x`, `>=2.2 <3`, `^1 \|\| ^2`, `*` |

What the site does with it:

| When | Check |
|---|---|
| **Upload a .zip** | `cms` and `php` must fit, or nothing is installed. Missing or too-old dependencies: the upload is held and the screen lists them, with **Install Entry Fields and FlexiBuild** (from the directory, dependencies first) or **Install anyway** (it can't be activated until they're there). |
| **Install from the directory** | Missing dependencies the directory has (in a fitting version) are installed first, recursively; anything else is explained. |
| **Activate** | `cms`, `php`, and every dependency installed, in range and active. **Activate with Entry Fields** turns on inactive dependencies first. |
| **Deactivate / delete** | Refused while an active extension needs it (“Entry Fields can't be deactivated while FlexiBuild needs it”). Bulk actions run in dependency order. |
| **Update** | The new version's `cms`, `php` and dependencies must fit, and it must not break extensions that depend on it (“FlexiBuild needs Entry Fields 1.5 or newer (below 2.0); version 2.0.0 would break it”). |

The Extensions screen shows **Requires:** and **Required by:**, the CMS range, and what stops activation with the fix
next to it. Templates use the same keys in `template.json` (`cms`, `php`, `dependencies` on extensions), checked when
the template is activated. Create one for an existing extension with `php tools/release.php manifest content/extensions/<slug>`;
**Create a New Extension** writes one for you. In PHP: `App\Cms\Extensions\Manifest`, `Requirements`,
`App\Cms\Support\VersionConstraint::satisfies('2.2.6', '^2.2')`.

**Header fields** (still read, and used when there is no `extension.json`): `Extension Name`, `Description`, `Version`,
`Author`, `Author Website`, `Website`, `Requires CMS`, `Requires CMS Max`, `Requires PHP`, `Requires Extensions`
(slugs, optionally with constraints: `entry-fields:^1.5, seo`), `Translation Domain`, `Translations Folder`, `Update Feed`, `License`.
**Conventions:** `migrations/` (run on activation and by `php artisan migrate` while active) · `uninstall.php` (runs on delete; `CMS_UNINSTALL_EXTENSION` is defined) · `assets/` (served at `/content/extensions/{slug}/…`). An extension that throws while loading is deactivated automatically and the error is shown in the admin.

**Recovery from broken extensions and templates.** A *code error* — a PHP `Error` (undefined function or class, wrong
argument type, syntax error …), a fatal error PHP can't catch (memory, time limit) or a missing database table or column —
is traced to the extension or template whose code caused it (an extension's middleware that only passed the request on
is not blamed). Then:

| When | What happens |
|---|---|
| Activating | Every PHP file of the package must parse (also files loaded later). An error while loading or in its activation hook — even a fatal one — leaves it inactive, with the error shown. |
| Start-up (loading, `functions.php`, `extensions:ready`, `cms:init`, `cms:ready` …) | It would fail on every page: the extension is deactivated; a template is switched to the default template (or another installed one). |
| A page opened by someone who may manage extensions | The same, and the page reloads without it. |
| A page opened by anyone else | It stays on — a visitor must not be able to switch your extensions off with odd input — and administrators see the error at the top of the admin. |

The message is shown above the other notices, e.g. “The extension TimeSpark was deactivated because it caused an
error: its database table bw_timespark_bookings is missing (deactivate and activate it again to create it)
(Bookings.php:143)”. Exceptions thrown on purpose (validation, 404, permission) are not code errors. Hooks: modifier
`recovery:is_code_error` (`$bool, $e`); events `recovery:deactivated` and `recovery:recorded` (`$type, $key, $message`).

Start a new extension with `php artisan cms:extension make "My Extension"`. For a large real-world example, see **`content/extensions/flexibuild`** (the bundled FlexiBuild page builder: admin screens, a React editor, shortcodes, routes, migrations, settings and uninstall cleanup).

#### Admin pages may return

- an **HTML string** — rendered inside the admin layout (styled classes: `pm-btn` / `pm-btn-primary` / `pm-btn-danger`, `pm-table` with `pm-striped`, `pm-form-table`, `pm-help` for help text under a field, `pm-notice` with `pm-notice-success` / `-error` / `-warning` / `-info`, `pm-card`, `pm-sr-only` for screen-reader-only text); forms and links inside are routed through Inertia automatically,
- `['component' => 'vendor/Name', 'props' => [...]]` — a React component registered from an extension script with `CMS.registerAdminComponent('vendor/Name', Component)`,
- any **Response** (redirect, download, `Inertia::render('extension:vendor/Page')` …).

Form handlers: a form posted to `Panel::url('form')` with a hidden `handler=xyz` field triggers `admin:form:xyz`;
`CMS.adminAjax('xyz', data)` triggers `admin:ajax:xyz`. Reply from inside a hook with `Respond::with()`, `Respond::json()` or `Respond::redirect()`.

#### Option keys

| Call | Options |
|---|---|
| `Panel::menu($slug, …)` / `Panel::submenu($parent, $slug, …)` | `title`, `menu_title`, `permission` (default `settings.manage`), `render`, `icon`, `order`; menus also `group` (`general`, `apps` — the default —, `administration`, or one from `Panel::group()`) |
| `Panel::dashboardCard($id, …)` / `Panel::editorPanel($id, …)` | `title`, `render`, `column` (`main` / `side`), `order`, `permission`; editor panels also `types` (names, `'*'`, or `fn ($type, $args) => bool`) and `fields` (textareas take `'attributes' => ['counter' => 160]`) |
| `Panel::tool($slug, …)` | `title`, `description`, `icon`, `permission`, `render` or `url`, `action_label` |
| `Content::registerType($name, …)` | `label`, `labels` (`singular`, `plural`, `add`, `add_title`, `edit_title`, `all`, `menu`, `search`, `empty` …), `public`, `hierarchical`, `features`, `taxonomies`, `archive`, `url` (`['slug' => …]`), `icon`, `menu_order`, `admin_ui`, `in_menu`, `searchable`, `in_api`, `api_path`, `sitemap`, `revisions`, `permission_type`, `permissions` |
| `Content::registerTaxonomy($name, $entryTypes, …)` | `label`, `labels`, `hierarchical`, `public`, `url`, `admin_ui`, `in_menu`, `list_column`, `permission`, `in_api`, `api_path`, `sitemap` |
| `Content::entries([...])` | `type`, `status`, `limit`, `offset`, `sort`, `direction`, `include`, `exclude`, `author`, `parent`, `search`, `meta` (`['key' => …, 'value' => …, 'compare' => '=']`), `term`, `taxonomy` |
| `Asset::script($handle, $src, …)` | `deps`, `version`, `footer`, `attributes` |
| `Cron::at($time, $event, $args, …)` | `group`, `unique`, `priority` (`Cron::every()` also `start`) |

### Fields on categories, tags and other taxonomies

Extensions add fields to the **Add** form and the **Edit** popup of any taxonomy; the values are saved as term meta
(table `term_meta`) and deleted with the term.

```php
Hook::modify('admin:term_fields', function (array $fields, string $taxonomy, ?Term $term) {
    if ($taxonomy === 'category') {
        $fields[] = ['name' => 'color', 'label' => 'Colour', 'type' => 'color', 'default' => '#4f46e5'];
        $fields[] = ['name' => 'banner', 'label' => 'Banner image', 'type' => 'media', 'description' => 'Shown at the top of the category page.'];
    }
    return $fields;
});
Content::termMeta($termId, 'color');          // read (also setTermMeta, forgetTermMeta; $term->getMeta('color'))
Hook::modify('term:public_meta', fn ($meta, Term $term) => $meta + ['color' => $term->getMeta('color')]); // to templates and the API (term.meta)
```

Fields use the settings-page definitions — `name`, `label`, `type` (text, textarea, number, checkbox, toggle, select,
radio, checkboxes, multiselect, media, color, url, email, date, code, page, category, role, or a type registered with
`CMS.registerField`), `default`, `description`, `placeholder`, `choices` (array or callback), `attributes`, `sanitize`.
Values are cleaned by type (a colour must be a hex colour, a URL http(s), a choice one of the choices …). Also:
`admin:term_fields:{taxonomy}` (`$fields, $term`), modifier `term_field:clean:{name}`, event `term:meta_saved`
(`$term, $values, $taxonomy`).

### Permissions

Roles hold permissions named `area.action`. Check them with `Account::can('settings.manage')` or, for one item,
`Account::can('entry.edit', $entry)` (→ `entries.edit` for your own entries, `entries.edit_others` otherwise).

| Area | Permissions |
|---|---|
| General | `site.read` (enter the admin / profile) |
| Entries · Pages | `entries.edit`, `entries.edit_others`, `entries.edit_published`, `entries.publish`, `entries.delete`, `entries.delete_others`, `entries.delete_published`, `entries.read_private` (same for `pages.*`; custom types get `{plural}.*`, e.g. `products.edit`) |
| Content | `terms.manage`, `comments.moderate`, `media.upload`, `media.unfiltered_upload`, `html.unfiltered` |
| Design and Branding | `templates.switch`, `templates.customize`, `templates.edit_files`, `templates.install`, `templates.update`, `templates.delete` |
| Extensions | `extensions.activate`, `extensions.edit_files`, `extensions.install`, `extensions.update`, `extensions.delete` |
| Users | `users.list`, `users.create`, `users.edit`, `users.delete`, `users.promote`, `roles.manage` |
| Tools & Settings | `settings.manage`, `tools.import`, `tools.export`, `core.update` |
| Per item | `entry.edit`, `entry.delete`, `entry.publish`, `entry.read`, `user.edit`, `user.delete`, `comment.edit` |

Route middleware: `->middleware('permission:settings.manage')` (`a|b` = any of). Extensions add groups to the Roles
screen with the `access:permissions` modifier.

### Common hooks

| Area | Events (`Hook::on`) | Modifiers (`Hook::modify`) |
|---|---|---|
| Boot | `extensions:must_use_loaded`, `extensions:ready`, `template:booted`, `content_blocks:register`, `cms:init`, `cms:ready`, `routes:register`, `cron:tick`, `cron:hourly`, `cron:daily` | |
| Entries | `entry:saved`, `entry:saved:{type}`, `revision:created`, `revision:restored`, `entry:status_changed`, `entry:status:{status}:{type}`, `entry:deleting`, `entry:deleted`, `entry:trashed`, `entry:restored`, `entry:duplicated` | `entry:content`, `entry:title`, `entry:excerpt`, `entry:before_save`, `entry:data`, `entry:public_meta`, `entries:query`, `entry:reserved_slugs`, `revisions:meta_keys`, `revisions:keep` |
| Front end | `front:before_render`, `front:assets`, `front:head`, `front:footer`, `template:region:{name}` | `front:resolve`, `front:query`, `front:views`, `front:context`, `front:props`, `front:title`, `front:meta`, `seo:description`, `seo:entry_description`, `seo:noindex`, `sitemap:providers`, `robots:txt`, `front:structured_data`, `navigation:menu`, `link:entry`, `link:page`, `link:term`, `template:region_html:{name}`, `content_block:display`, `content_block:title`, `content_block:html` |
| Admin | `admin:ready`, `admin:menu`, `admin:assets`, `admin:head`, `admin:footer`, `admin:load:{slug}`, `admin:form:{handler}`, `admin:ajax:{handler}` | `admin:menu:items`, `admin:notices`, `admin:entries:columns:{type}`, `admin:entries:cell:{type}`, `admin:entries:row_actions`, `admin:entries:bulk_actions:{type}`, `admin:tools`, `admin:editor_panels`, `dashboard:cards`, `customizer:sections`, `settings_page:definition:{slug}` |
| Extensions & templates | `extension:activate:{key}`, `extension:activated`, `extension:deleted`, `template:switched`, `template:first_load` | `admin:extension_links:{key}`, `template:settings`, `template:setting:{name}`, `template:layout` |
| Users & sign-in | `auth:login`, `auth:logout`, `auth:login_failed`, `user:created`, `user:updated`, `user:role_changed`, `user:deleting` | `auth:attempt`, `auth:login_redirect`, `access:check`, `access:map`, `access:permissions`, `admin:profile_fields` |
| Comments | `comment:created`, `comment:status_changed`, `comment:updated` | `comment:before_save`, `comment:approval`, `comments:open`, `comment:content` |
| Settings | `setting:saving`, `setting:saved`, `setting:saved:{name}`, `setting:added`, `setting:deleted` | `setting:preload:{name}`, `setting:value:{name}`, `setting:default:{name}`, `setting:before_save:{name}`, `setting:clean:{name}` |
| Media · i18n · API | `media:added`, `media:deleted` · `i18n:switched` · `api:routes`, `api:entry:saved`, `api_key:created` | `media:allowed_types`, `media:image_sizes` · `i18n:locale`, `i18n:text` · `api:entry:response`, `api:index`, `api:openapi` |
| Shortcodes · content blocks · tasks | `content_blocks:saved` · `cron:task:done`, `cron:task:failed` | `shortcode:attributes:{tag}`, `shortcode:html` · `content_blocks:types`, `content_blocks:areas` · `cron:batch_size`, `cron:retention` |

### JavaScript (`window.CMS`)

`CMS.Hook.on / trigger / modify / process / off / triggered` · `CMS.registerTemplate` (template bundles) ·
`CMS.registerView` (extension front-end views) · `CMS.registerAdminComponent` · `CMS.registerAdminPage` ·
`CMS.registerField` (custom field types) · `CMS.ajax(handler, data)` · `CMS.adminAjax(handler, data)` ·
`CMS.i18n` (`__`, `plural`, `context`, `format`) · `CMS.React`, `CMS.Inertia`, `CMS.components`.

```js
CMS.Hook.modify('admin:editor:sidebar', (panels, { entry, entryType }) => [...panels, MyPanel], { owner: 'my-extension' });
CMS.Hook.on('template:rendered', (props) => console.log(props.view.kind));
```

JS hooks from the core: `admin:ready`, `front:ready`, `template:props`, `template:views`, `template:rendered`,
`template:region:{name}`, `template:slot:{name}`, `admin:editor:sidebar`, `admin:editor:main`, `content:rendered`,
`i18n:text`, `admin:boxes:ordered` (`{ screen, order }`, after someone drags editor boxes into a new order).
Extension scripts can bind to server HTML with `document.addEventListener('cms:content', e => …)`.

**Editor box order (2.19.0).** In the entry editor every box in the main column and in the sidebar can be dragged by
its title (or moved with Alt+↑ / Alt+↓ when its title has focus); Publish, the title and the content editor stay put.
The order and which boxes are closed are saved per user and entry type in View Options (`editor-{type}`:
`order.normal`, `order.side`, `collapsed`); *Reset box layout* in the View Options tab undoes it. Boxes added through
`admin:editor:main`, `admin:editor:sidebar` or editor panels move too: a box's id is its `data-sort-id`, else its
`data-view-box`, else its first heading's text, so give your box a stable `data-view-box="my-box"`. Its handle is its
first `h2` / `h3` / `header` (or an element with `data-sort-handle`); add `data-no-drag` to controls in it.
Your own screens can use the same column with `CMS.components.SortableBoxes`:

```js
const { SortableBoxes } = CMS.components;
h(SortableBoxes, { screen: 'my-screen', column: 'normal', className: 'flex flex-col gap-4' }, boxA, boxB);
```

### Moving code from 1.x to 2.0

2.0 removed every 1.x function name (`add_action`, `get_option`, `current_user_can`, `register_rest_route` …), the
pre-1.3/1.4 aliases (plugins, themes, posts) and the WordPress-style hook, setting, permission and REST names. Stored
data (settings, role permissions, pending tasks, URL structure) is converted by the 2.0 update; **code** has to be
updated. The most common changes:

| 1.x | 2.0 |
|---|---|
| `add_action('save_entry', $cb, 10, 2)` · `do_action()` | `Hook::on('entry:saved', $cb, 10)` · `Hook::trigger()` |
| `add_filter('the_content', $cb)` · `apply_filters()` | `Hook::modify('entry:content', $cb)` · `Hook::process()` |
| `extensions_loaded` · `after_setup_template` · `init` · `admin_menu` · `enqueue_scripts` | `extensions:ready` · `template:booted` · `cms:init` · `admin:menu` · `front:assets` |
| `get_option('blogname')` · `update_option()` | `Setting::get('site_title')` · `Setting::set()` |
| `current_user_can('manage_options')` · `current_user_can('edit_entry', $e)` | `Account::can('settings.manage')` · `Account::can('entry.edit', $e)` |
| `add_menu_page('Shop', 'Shop', 'manage_shop', 'shop', $cb, 'store', 26)` | `Panel::menu('shop', ['title' => 'Shop', 'permission' => 'shop.manage', 'render' => $cb, 'icon' => 'store', 'order' => 26])` |
| `add_submenu_page('tools', 'T', 'T', 'cap', 'slug', $cb)` · `add_management_page()` | `Panel::submenu('tools', 'slug', ['title' => 'T', 'permission' => 'cap', 'render' => $cb])` |
| `add_meta_box($id, $title, 'product', ['context' => 'side', 'callback' => $cb])` | `Panel::editorPanel($id, ['title' => $title, 'types' => 'product', 'column' => 'side', 'render' => $cb])` |
| `register_entry_type('product', ['supports' => …, 'has_archive' => true, 'rewrite' => …, 'menu_icon' => …, 'show_in_rest' => …, 'rest_base' => …])` | `Content::registerType('product', ['features' => …, 'archive' => true, 'url' => …, 'icon' => …, 'in_api' => …, 'api_path' => …])` |
| `get_entries(['orderby' => 'title', 'order' => 'asc', 'meta_key' => 'k'])` | `Content::entries(['sort' => 'title', 'direction' => 'asc', 'meta' => ['key' => 'k']])` |
| `enqueue_script('h', $src, ['dep'], '1.0')` · `localize_script()` | `Asset::script('h', $src, ['deps' => ['dep'], 'version' => '1.0'])` · `Asset::data()` |
| `register_activation_hook(__FILE__, $cb)` · `extension_url(__FILE__, 'a.js')` | `Extension::onActivate(__FILE__, $cb)` · `Extension::url(__FILE__, 'a.js')` |
| `get_template_mod('accent')` · `add_template_support('logo')` | `Template::get('accent')` · `Template::support('logo')` |
| `add_shortcode()` · `shortcode_atts()` · `do_shortcode()` | `Shortcode::add()` · `Shortcode::attributes()` · `Shortcode::render()` |
| `esc_html()` · `esc_url()` · `sanitize_text_field()` · `kses_entry()` | `Safe::html()` · `Safe::url()` · `Safe::text()` · `Safe::richText()` |
| `cms_send_json()` · `cms_redirect()` | `Respond::json()` (`{"ok": …, "data": …}`) · `Respond::redirect()` |
| `_x()` · `_n()` · `esc_html__()` · `get_locale()` | `I18n::context()` · `I18n::plural()` · `I18n::html()` · `I18n::locale()` |
| `cms_schedule_single_action(time() + HOUR_IN_SECONDS, 'hook', $args, 'group')` | `Cron::at(time() + Cron::HOUR, 'my-ext:hook', $args, ['group' => 'group'])` |
| `register_rest_route('shop/v1', '/orders/(?P<id>\d+)', ['methods' => 'GET', 'callback' => $cb, 'permission_callback' => $p, 'args' => …])` | `Rest::get('shop/v1/orders/{id:\d+}', $cb, ['can' => $p, 'params' => …])` |
| headers `Text Domain`, `Domain Path`, `Update URI`, `Extension URI`, `Author URI` | `Translation Domain`, `Translations Folder`, `Update Feed`, `Website`, `Author Website` |
| template.json `text_domain`, `domain_path`, `update_uri`, `uri`, `author_uri`; Customizer `"setting_type": "option"` | `translation_domain`, `translations_folder`, `update_feed`, `website`, `author_website`; `"store": "site"` |
| JS `CMS.hooks.addFilter(hook, ns, fn)` · `applyFilters` · `addAction` · `doAction` | `CMS.Hook.modify(hook, fn, { owner: ns })` · `process` · `on` · `trigger` |
| JS `useTemplateMod()` · `applyFilters()` · `_n()` · `_x()` · `sprintf()` · `<AdminBar>` | `useTemplateSetting()` · `process()` · `plural()` · `context()` · `format()` · `<Toolbar>` |
| permalink tags `%year%/%entryname%` | `{year}/{slug}` |
| AJAX field `action` · `/admin/admin-post` | `handler` · `/admin/form` |

---

## Writing a template

```
content/templates/my-template/
├── template.json        name, page_layouts, regions, menus, customizer controls, layout, parent
├── functions.php     optional — hooks & shortcodes (runs while active)
├── screenshot.png
├── src/index.jsx     export default { Layout, templates: { index, single, page, archive, search, 404 } }
└── dist/template.js     built with `npm run build:templates -- my-template`
```

The server resolves every URL (URL structure → query → **view hierarchy**) and the template renders the first **view** it implements from `view.templates`, e.g. `["single-product", "single", "singular", "index"]`. Content arrives with shortcodes already rendered. Templates import helpers from `@boholwebcms/template` (`Content`, `Menu`, `Region`, `Slot`, `Comments`, `Pagination`, `SearchForm`, `useTemplateSetting`, `process`, …) and `@inertiajs/react`. Full reference: **`template-kit/README.md`**.

Included templates: **Aurora** (default; hero, accent colour, grid/list, sidebar, Full Width & Landing page layouts), **Minimal Journal** (typographic, dark mode), **Aurora Child** (child-template example).

---

### Menus

Templates declare menu locations in `template.json` (`"menus": {"primary": "Primary Menu", "footer": "Footer Menu"}`);
extensions can add more with `Navigation::location('shop', 'Shop Menu')`. Site owners build menus in **Design and Branding → Navigation**
(pages, entries, any public entry type such as products, categories/tags, custom links; nesting by drag & drop or the
Move buttons) and assign them to locations. Render a location in a template with `<Menu location="primary" />` from
`@boholwebcms/template`; each item is `{ id, title, url, target, classes, active, children }`.

A location with no menu assigned falls back to the template default (the primary location lists published pages).
Titles and URLs are resolved when the page renders, so renamed pages or changed permalinks never break a menu, and
deleted or unpublished content is hidden automatically. Custom-link URLs are limited to http(s), mailto, tel and
relative links (no `javascript:`).

PHP: `Navigation::assigned('primary')`, `Navigation::items('primary')`. Hooks: modifiers `navigation:locations`,
`navigation:sources` (add a panel to "Add menu items"), `navigation:item`, `navigation:items`, `navigation:item_url`,
`navigation:menu`; events `navigation:saved`, `navigation:deleted`.

### Content Blocks

**Design and Branding → Content Blocks**: drag blocks from *Available blocks* into the template's areas
(or pick an area and click +), reorder with drag & drop or the arrows, click a block to edit its settings, and move
blocks you want to keep for later into *Inactive blocks*. Every block has a **Show on** setting (everywhere,
front page only, everywhere except the front page, single entries, pages, or lists such as the blog and archives).

Block **areas** are the template's regions (`"regions": {"sidebar": "Sidebar", "footer": "Footer"}` in
template.json) plus any registered with `ContentBlock::area('shop_top', 'Shop top')`. Templates show an area with
`<Region name="sidebar" />` — blocks are rendered on the server, so every template supports them without changes.
Placements are kept per area, so switching templates and back doesn't lose anything.

Core blocks: Text, Custom HTML, Image, Search, Recent Entries, Categories, Tags, Pages, Archives, Recent Comments,
Navigation Menu, Shortcode. Extensions add their own (ShopCore adds Products and Cart, for example).

```php
Hook::on('content_blocks:register', function () {
    ContentBlock::register('opening_hours', [
        'name'        => 'Opening Hours',
        'description' => 'When your shop is open.',
        'icon'        => 'clock',
        'fields'      => [   // same field types as settings pages: text, textarea, number, select, checkbox, media, …
            ['name' => 'title', 'label' => 'Title', 'type' => 'text', 'default' => 'Opening hours'],
            ['name' => 'hours', 'label' => 'Hours', 'type' => 'textarea', 'default' => "Mon–Fri 9–17"],
        ],
        'render'      => fn (array $settings, array $block, array $context) => '<p>'.nl2br(e($settings['hours'])).'</p>',
    ]);
});
```

`render` returns the block's body; the core wraps it in `<section class="cms-block cms-block-{type}" id="cms-block-{id}">` with the
title as `<h2 class="cms-block-title">`; a text block's body is `<div class="cms-block-text">`.
Return an empty string to hide the block. Settings are sanitized by field type
(and an optional `'sanitize' => fn ($settings, $raw) => $settings`). A block that throws is skipped for visitors and
shows an error box to admins instead of breaking the page.

PHP: `ContentBlock::register`, `ContentBlock::unregister`, `ContentBlock::area`, `ContentBlock::filled('sidebar')`, `ContentBlock::render('sidebar')`.
Hooks: events `content_blocks:register`, `content_blocks:saved`; modifiers `content_blocks:types`, `content_blocks:areas`, `content_block:display`
(`$show, $block, $area, $context`), `content_block:title`, `content_block:title_tag`, `content_block:html`, `content_blocks:area_html`.

---

## BoholwebAI (AI site builder)

A floating chat on every admin screen builds a new **template** for the site — with its pages, menus, header,
footer, sidebar and content blocks — from a description or from the address of a site the owner wants it to resemble.
Works with **Claude, ChatGPT, Codex, Gemini, DeepSeek, Mistral, Grok, Groq, Cerebras, Together AI, Qwen, Kimi,
OpenRouter or Ollama**, and the same tools are available as an **MCP server**. Nothing goes
live until the owner clicks **Activate**.

**Set up:** Configuration → BoholwebAI — pick the provider from the tiles:

| Group | Providers |
|---|---|
| Popular | Claude (Anthropic), ChatGPT and Codex (OpenAI), Gemini (Google) |
| Free tiers | **OpenRouter** (one key, free models listed first), **Groq**, **Cerebras** |
| More providers | **DeepSeek**, **Mistral AI**, **Grok (xAI)**, **Together AI**, **Qwen** (Alibaba Cloud — region: International, US or China), **Kimi** (Moonshot — International or China) |
| On your own server | **Ollama** (no key; set its server address and context size, 32k+ recommended) |

Paste the API key (encrypted with `APP_KEY`, never sent back to the browser; `.env` keys win:
`CMS_AI_<PROVIDER>_KEY`, e.g. `CMS_AI_ANTHROPIC_KEY`, `CMS_AI_DEEPSEEK_KEY`, `CMS_AI_GROQ_KEY`; Ollama: `CMS_AI_OLLAMA_URL`), pick the model from the dropdown (or “Other…” to type an id), then **Test connection**. Models must
support tool calling; larger models build much better templates than small free or local ones. Also: standing instructions, floating chat on/off, reading reference sites
on/off, the MCP endpoint. Permissions `ai.use` (chat, drafts) and `ai.manage` (settings), both implied by
`settings.manage`; activating also needs `templates.switch`.

**Adding a provider:** any OpenAI-compatible API is one entry in `config/boholwebai.php → providers` (or the
`boholwebai:providers` modifier) with `'api' => 'chat'`, `'endpoint'`, and optionally `'regions'` (label → URL; only
these can be chosen), `'max_tokens'` (output cap — on a "max_tokens must be ≤ N" error the request is retried once with N),
`'tokens_param'` (`max_completion_tokens`), `'tool_then_user'` and `'headers'`. Model lists keep chat models that can
call tools; thinking models' `reasoning_content` is sent back with their turn.

**Server:** nothing to install. When the server has **Node.js 20+**, the kit's packages (`npm ci` once in the site
folder) and `proc_open`, templates are built there with the real template kit (`CMS_AI_NODE_BINARY=/full/path/to/node`
when Node isn't on PHP's PATH — CloudPanel: `~/.nvm/versions/node/v22.x/bin/node`). Otherwise the **admin's browser
builds them**: `build_template` sends the template's files to the chat, which bundles them with esbuild (WebAssembly,
loaded only when a build runs) into the same `dist/template.js` + `dist/template.css` the kit makes — React, the JSX
runtime, Inertia and `@boholwebcms/template` mapped to the `window.CMS` globals, assets inlined, ending in
`CMS.registerTemplate(slug, …)` — and uploads it (`bwai_build_store`: only to that build's own template, at most 3 MB,
must register that slug, files re-checked). `CMS_AI_BUILD_MODE=auto|server|browser` (default `auto`). MCP clients
can't build in browser mode; they are told to have the owner say “build the template” in the admin chat. If a build
can't run for a setup reason, the AI is told to stop and explain instead of retrying. Tools → System Status has a
**BoholwebAI** check.

**What happens in a build**

1. `get_site_overview` (templates, pages, menu locations, block areas and types, Reading, FlexiBuild) and, for a URL,
   `fetch_reference_site` — structure, navigation, palette, CSS custom properties, fonts, type scale, breakpoints.
   Layout and style are mimicked; text, logos and photos never are.
2. **It asks what to call the template** (`ask_template_name`): the chat shows a **Name your template** card with a
   name field, 2–4 suggestions and **You choose**; typing a short answer in the message box works too. When the
   owner names it in their first message, it doesn't ask again. `create_template` refuses until a name is chosen,
   uses the owner's name exactly (the folder is made from it — “Coral Reef” → `coral-reef`, `-2` when taken) and
   `template.json`'s `"name"` is kept equal to it. MCP clients ask in their own chat and pass `owner_named: true`.
3. It reads `template-kit/README.md`, studies Aurora, then `create_template` + `write_template_files`
   (`template.json`, `src/index.jsx` exporting `{ Layout, views }`, CSS, optional `functions.php`).
4. `build_template` — file checks, then `node template-kit/build-all.mjs <slug>` and `node --check` on the bundle (or the same build in the admin's browser, see **Server**).
5. `create_page` for every page as a **draft** (a FlexiBuild design when FlexiBuild is active, otherwise standard
   content), `plan_menu`, `plan_widgets`, `set_front_page`.
6. `preview_template` — the owner's browser renders the draft at 1280 px and 390 px through signed preview links
   (`?bwai_preview=…`, bound to that admin, 30 minutes; draft pages with `?preview=1`) and reports script errors,
   HTTP status, landmarks, h1 count, skipped headings, alt text, broken images, overflow and the mobile menu toggle.
7. `request_activation` → an approval card. **Activate**: snapshot → `TemplateManager::switch()` → publish pages →
   menus (`NavMenus`) → content blocks (`ContentBlockManager`) → Reading (`home_shows`, `home_page`, `entries_page`) → FlexiBuild
   compiles the new pages in a hidden editor → live check. A failed check restores the snapshot automatically;
   **Roll back** and **Discard draft** stay in the chat.

**Limits:** the AI writes only inside the template folder it created (marked `.boholwebai.json`), only
`template.json`, `functions.php`, `README.md`, `screenshot.svg`, `src/**/*.{jsx,js,css,json}`,
`assets/**/*.{css,js,svg,json}`, `languages/*.json` — never `dist/`, other templates or symlinks. `functions.php`
needs the `CMS_LOADED` guard and may not use shell, file, network or `DB`/`Artisan`/`Http`/… calls, `eval`, includes or
variable function calls. Page HTML is cleaned. Reference fetching is public-address only (pinned IP, checked
redirects, 2 MB). It can only change pages it created and never activates anything itself.

**MCP:** `POST /api/boholwebai/v1/mcp` (Streamable HTTP, JSON; protocol `2025-06-18`, `2025-03-26`, `2024-11-05`).
Enable it in Configuration → BoholwebAI and authenticate with an API key:

```json
{ "mcpServers": { "boholwebai": { "type": "http", "url": "https://example.com/api/boholwebai/v1/mcp",
  "headers": { "Authorization": "Bearer bwcms_…" } } } }
```

`preview_template` returns signed preview links there; `request_activation` puts the build under **Pending approvals**
in the chat.

**Extending**

```php
use App\Cms\Ai\Tools\{Tool, ToolContext};

Hook::modify('boholwebai:tools', fn (array $tools) => [...$tools, new Tool(
    'list_products', 'List Simple Shop products (id, title, price) to feature on pages.',
    Tool::schema(['limit' => ['type' => 'integer']]),
    fn (array $in, ToolContext $ctx) => Content::entries(['type' => 'product', 'limit' => $in['limit'] ?? 12])->map->only(['id', 'title'])->all(),
    label: 'List products',
)]);
```

| | Events (`Hook::on`) | Modifiers (`Hook::modify`) |
|---|---|---|
| Setup & agent | `boholwebai:booted`, `boholwebai:settings:saved`, `boholwebai:turn`, `boholwebai:tool:ran` | `boholwebai:providers`, `boholwebai:provider:make`, `boholwebai:system_prompt`, `boholwebai:tools`, `boholwebai:tool:input`, `boholwebai:tool:result` |
| Content | `boholwebai:flexibuild:saved` | `boholwebai:reference:summary`, `boholwebai:page:data`, `boholwebai:flexibuild:node`, `boholwebai:flexibuild:tree` |
| Templates & going live | `boholwebai:template:built`, `boholwebai:activating`, `boholwebai:template:activated`, `boholwebai:activated`, `boholwebai:live`, `boholwebai:rolled_back`, `boholwebai:restored` | `boholwebai:template:check` |

Everything BoholwebAI changes in core goes through `App\Cms\Ai\Bridge\CoreBridge` (`config/boholwebai.php →
bridge`). FlexiBuild's storage lives in the FlexiBuild extension, so `DefaultCoreBridge::saveFlexiBuild()` and
`App\Cms\Ai\Content\HtmlToFlexiBuild` are where to match its meta keys and element format.

Limits and timeouts are in `config/boholwebai.php`. Tests: `php tests/standalone/ai.php`.

## Architecture

```
app/Sdk/*                              the developer API (Hook, Setting, Account, Panel, Content, Rest, Cron …)
app/Cms/Hooks/HookManager.php          events & modifiers (the engine behind App\Sdk\Hook)
app/Cms/Shortcodes/ShortcodeManager.php shortcode parser
app/Cms/Admin/*                        AdminMenu, SettingsRegistry, EditorPanelRegistry, DashboardCards, ToolsRegistry
app/Cms/Content/*                      EntryTypeRegistry, TaxonomyRegistry
app/Cms/Extensions/*                   ExtensionManager, TemplateManager, ZipInstaller, FileEditor
app/Cms/Frontend/*                     RequestResolver (URL structure + view hierarchy), TemplateData (template props)
app/Cms/Support/*                      Options, Permissions, Assets, Permalinks, ImageProcessor, HtmlSanitizer
app/Cms/Core/*                         default content types, shortcodes, admin menus, settings, tools, content blocks
app/Cms/Ai/*                           BoholwebAI: providers, agent loop, tools, template builder, MCP server, core bridge
app/Cms/helpers.php                    short class names for App\Sdk (Hook::, Setting:: …) and the __() fallback
resources/js/admin/*                   React admin (Inertia pages, layout, editor, media picker, field renderer)
resources/js/front/*                   template runtime + @boholwebcms/template helpers
resources/js/shared/*                  window.CMS runtime, JS hooks, registries, HtmlContent
template-kit/                          template bundler (React/Inertia are shared globals, not bundled)
```

Boot order (per request, `CmsServiceProvider`): core content & admin → active extensions → `extensions:ready` → template `functions.php` → `template:booted` → `cms:init` → `cms:ready` → routes (`routes:register`, then the front-end catch-all).

## Security

| Area | What BoholwebCMS does |
|---|---|
| **CSRF** | Every form, Inertia request and AJAX call (`/cms-ajax`, `/admin/ajax`, `/admin/form`) requires Laravel's CSRF token. Only `/cms-webhook/*` is exempt (for payment providers etc.). The logout link carries a token. |
| **XSS** | React escapes all output; Blade uses `{{ }}`. Entry content from users without `html.unfiltered` (authors, contributors) goes through an allow-list sanitizer (`Safe::richText()`). Comments are stored as plain text and escaped on output. User-supplied links (comment URL, user website) must be `http(s)://`. |
| **Uploads** | Size limit and an allow-list of types; the file name *and* the real content must both match an allowed type, and executable types (`.php`, `.phtml`, `.phar`, `.html`, `.js`, …) are always refused, even if an extension adds them. SVG uploads need `media.unfiltered_upload`. File names are slugified. `public/storage` ships an `.htaccess` that blocks script execution. |
| **Extensions & templates** | Zip uploads need `extensions.install` / `templates.install`; archives are checked for path traversal and zip bombs. File editors syntax-check PHP before saving and keep backups. Disable both with `CMS_DISALLOW_FILE_EDIT=true` and `CMS_DISALLOW_FILE_MODS=true`. |
| **Rate limiting** | Login 10/min per IP **plus** a 60-second lockout after 5 failed attempts for the same account; register 5/min; comments 10/min; password-protected entries 10/min; front-end AJAX 120/min; webhooks 60/min; media uploads 60/min; installer 5–20/min. |
| **Access control** | Every admin route checks a permission; entry edits (and Duplicate) use per-item permissions (own vs others' entries). Changing your own email or password needs your current password; redirects after login stay on the site. The installer locks itself after installation. |
| **Headers** | `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, HSTS on HTTPS in production, `no-store` on admin pages. Add a Content-Security-Policy with the `http:security_headers` modifier. |
| **Two-factor authentication** | Every user can turn it on in **Profile → Two-factor authentication**: scan the QR code with an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password, Bitwarden …), confirm with a code, and save 8 one-time **recovery codes** (stored only as hashes; new ones can be made with the password). After the password, the login asks for the 6-digit code (one step of clock drift allowed; a code can't be used twice; 5 wrong codes and the login starts over; 10 minutes to type it). **Configuration → General → Security → Require two-factor authentication** ticks the roles that must use it: until they set it up, the admin shows only their profile. An administrator can reset it for someone who lost their phone (Users → Edit). Site Audit points out administrators without it. Hooks: modifiers `auth:two_factor_required` (`$required, $user`), `auth:two_factor_issuer`; events `auth:two_factor_challenge`, `auth:two_factor_failed`, `auth:two_factor_enabled`, `auth:two_factor_disabled` (`$user, $by`), `auth:two_factor_recovery_used` (`$user, $left`). |
| **Server & framework advisories** | System Status and Site Audit compare the server's PHP and Laravel versions with known security advisories (`App\Cms\Security\Advisories`; add your own with the `security:advisories` modifier) and list the PHP settings that lower the risk. New installs require Laravel `^12.68|^13.29`. |
| **Memory** | Images over 40 megapixels (`media:max_pixels`) are refused before they're stored; uploads are checked against PHP's limits with clear messages. |
| **Sessions** | Session regenerated on login; secure cookies when installed on `https://`; bcrypt passwords. |
| **Password reset** | “Lost your password?” on the login screen (username or email). Single-use links that expire after 60 minutes, one email per minute per account, the same response whether or not the account exists, and “remember me” logins are signed out after a reset. Admins can send a reset link from Users. Hooks: events `auth:reset_requested`, `auth:reset_link_sent`, `auth:password_changing`, `auth:password_changed`; modifiers `auth:can_reset_password`, `auth:reset_email`. |
| **Email** | Configuration → Email: SMTP (host, port, TLS/SSL, login), Sendmail or log-only, sender name/address, and a “Send test email” button. Saved SMTP passwords are never sent back to the browser. |

**nginx:** block PHP inside the uploads folder (Apache uses the shipped `.htaccess`):

```nginx
location ~* ^/storage/.*\.(php\d?|phtml|phar)$ { deny all; }
```

**Not included yet:** CAPTCHA on comments/login (use the `auth:attempt` and `comment:before_save` modifiers to add one), and an activity/audit log. Extensions run with full PHP privileges — install only extensions you trust.

## Updates & releases

Sites update themselves from **https://boholwebcms.com/versions/** with one click
(**Dashboard → System Updates**), or with `php artisan cms:update`.

### How it works on a site

1. Every 12 hours (or on **Check again**) the site reads `versions/latest.json`.
   The check runs after the page is sent, so it never slows the admin down.
2. When a newer version is listed, admins see a notice and an **Updates** badge.
3. **Update now** downloads the zip, checks its SHA-256 **and its Ed25519 signature**
   against the public key(s) in `config/cms.php → updates.public_keys`, extracts it,
   and swaps the core folders. The old files go to `storage/app/updates/backup-<old version>/`;
   if anything fails, they are put back automatically.
4. A second request (now running the *new* code) runs database migrations, clears caches
   and triggers `core:updated`.
5. The official extensions and templates (Aurora, Aurora Child, Minimal Journal, FlexiBuild) are brought up to the
   versions shipped in the release. `content/` itself is never replaced, so every release carries copies in
   `resources/bundled/` (made by `php tools/bundle-packages.php`); an older installed copy by BoholwebWP is replaced
   (the old folder goes to `storage/app/updates/package-backups/`). This also happens when the files were updated by
   hand, and right before an outdated copy would be loaded. Keep a copy with
   `Hook::modify('bundled:refresh', fn ($go, $pkg) => $pkg['slug'] === 'aurora' ? false : $go)`.
   Extensions and templates by others that were made for an older major version (`Requires CMS: 1.7` on 2.x) are not
   loaded; the admin says they need their 2.x version.
6. The admin who updated lands on the **About** screen (`/admin/about`) — see below.

### The About screen (What's New)

`/admin/about` — also linked from your name in the top bar, the version under the menu, the footer and
Dashboard → System Updates — has six tabs:

| Tab | Shows |
|---|---|
| What's New | Big version number, the lead paragraph and `New:` highlights of the x.y.0 release as feature cards, a **Maintenance and security updates** box for x.y.1, x.y.2 … (“Version 2.1.2 fixed 1 security issue and 2 bugs.”), and every release since the version you updated from |
| Release History | All of CHANGELOG.md as a timeline, filterable by New / Fixed / Security |
| Credits | BoholwebWP and the open-source software BoholwebCMS is built with |
| Your Rights | The MIT License in plain words, plus the full text |
| Privacy | Exactly what the site sends elsewhere (update checks with its User-Agent; Gravatar when avatars are on) |
| Community | boholwebcms.com, releases, BoholwebWP, and how to build extensions, templates and translations |

Everything comes from `CHANGELOG.md`, so write each release as `## x.y.z — YYYY-MM-DD`, an optional lead
paragraph, then lines starting with `New:`, `Improved:`, `Changed:`, `Fixed:`, `Security:`, `Removed:` or
`New for developers:`. Start a `New:` line with a **bold phrase** to make it a feature card.

After an update to a new line (2.0 → 2.1, not 2.1.0 → 2.1.1) every admin sees a “See what’s new” notice once, for
30 days — also when the files were replaced by hand instead of with one click.

```php
// Add a tab
Hook::modify('admin:about:tabs', function (array $tabs) {
    $tabs['shop'] = ['label' => 'Simple Shop', 'order' => 25, 'render' => fn () => '<p>What’s new in the shop…</p>'];
    return $tabs;
});
Hook::modify('admin:about:credits', fn ($c) => [...$c, 'extensions' => [...$c['extensions'], ['name' => 'Simple Shop', 'role' => 'Shop', 'url' => 'https://…']]]);
Hook::modify('admin:about:redirect', fn (bool $go, array $update) => $go);   // false: stay on Updates after updating
Hook::modify('admin:about:announce', fn (bool $show, array $update) => $show); // the "See what's new" notice
```

Also: `admin:about:releases` (the parsed release notes), `admin:about:links` (Community cards), the
`admin:about:viewed` event, and `CMS.Hook.modify('admin:about:features', (cards, data) => cards)` in JavaScript.

**Updating by hand** (uploading the new files over the old ones, without one click): replace the core folders listed
below, then open the site. On the first request the new database migrations run automatically
(`App\Cms\Install\DatabaseUpgrade`) and the official extensions and templates are brought up to date.
Upload the core first: Aurora 2.x, FlexiBuild 2.x … stop with a “needs BoholwebCMS 2.0 or newer” message on a 1.x core.

**“Checksum mismatch”** means the zip on the update server is not the one `latest.json` describes — an incomplete
or text-mode (ASCII) FTP upload, or a zip from another `build` run. Check what is online with
`php tools/release.php verify --url=https://boholwebcms.com/versions/latest.json`; it tells you which.
Behind **Cloudflare**, never re-upload a zip under the same name (bump the version instead), and add a Cache Rule
that bypasses the cache for `/versions/latest.json` and `/versions/packages.json`, so sites always read the current
release information.

Kept untouched: `.env`, `storage/` (uploads, logs, sessions), `content/` (extensions & templates),
`public/storage`, `public/robots.txt` (delete it to use the generated one) and anything else that isn't core. Replaced: `app/`, `bootstrap/app.php`,
`config/`, `database/migrations`, `resources/`, `routes/`, `vendor/`, `public/build`, `public/index.php`, … (full list in
`App\Cms\Updates\CoreUpdater::CORE_PATHS`, changeable with the `core:update_paths` modifier).

While files are swapped, visitors get a short 503 "We’re updating the site" page; the admin keeps working.
It clears itself after 10 minutes even if something goes badly wrong.

CLI: `php artisan cms:update --check`, `php artisan cms:update`, and in an emergency
`php artisan cms:update --rollback` (restores the previous version's files; database changes are not reverted).

Turn updates off with `CMS_UPDATES_ENABLED=false` or `CMS_DISALLOW_FILE_MODS=true`. Use your own feed with
`CMS_UPDATE_FEED_URL`.

Hooks: modifiers `core:update_feed`, `core:update_manifest`, `core:update_paths`, `core:update_problems`,
`core:update_http`; events `core:updating`, `core:update_failed`, `core:updated ($from, $to)`.
Permission: `core.update` (administrators).

### Extension and template updates

**Dashboard → System Updates** also lists extensions and templates with new versions: tick them and click *Update Extensions* / *Update Templates*, or *Update now* on one. The old folder is kept
until the new one is in place and restored if anything fails, and a copy is kept in History so you can go back later; database migrations of active extensions run
automatically. The Extensions and Templates screens show "new version available" too.

A package says where its updates come from:

```php
/**
 * Extension Name: Acme Forms
 * Version: 2.0.1
 * Update Feed: https://acme.example/updates/acme-forms.json
 */
```

(templates: `"update_feed"` in template.json; `Update Feed: false` turns updates off). The JSON is one package
`{"version": "2.1.0", "download": "acme-forms-2.1.0.zip", "sha256": "…", "requires": "2.0", "requires_php": "8.2",
"tested": "2.0", "changelog": "- …", "info_url": "…"}` or a list `{"extensions": {"acme-forms": {…}}, "templates": {…}}`.
A sha256 checksum and an https download are required. Packages whose Update Feed points at **boholwebcms.com** (the
bundled FlexiBuild, Aurora, Minimal Journal) are updated from the official `versions/packages.json` and must also
be **signed** with the release key. Licensed/commercial extensions can supply updates from code with the
`package:updates` modifier. Other hooks: `package:update_problems`, `package:update_feed`, events `package:updated
($type, $slug, $from, $to)`, `package:update_failed`. Permissions: `extensions.update`, `templates.update`.

Publishing an official package update (bump its Version first; notes come from the package's CHANGELOG.md):

```bash
php tools/release.php package content/extensions/my-extension
php tools/release.php package content/templates/aurora
```

Then upload `release/versions/packages/<slug>-<version>.zip` and `release/versions/packages.json` to
`boholwebcms.com/versions/` (the server's `public/versions/` folder) — the zip first.

### The extension & template directory

Everything published at **https://boholwebcms.com/extensions/** and **https://boholwebcms.com/templates/** can be
installed from **Extensions → Add New Extension → Browse the directory** and **Design and Branding → Templates → Add New Template →
Browse the directory**, and installed copies are updated from there — on the Extensions and Templates screens
(**Update now**, **Update all**, the **Update** bulk action, **Check for updates**) and on Dashboard → System Updates.

A package listed in the directory updates from it when its `Update Feed` points at boholwebcms.com, **or** when it has
no `Update Feed` and its folder name and **Author** match the directory entry (so a private extension that happens to
share a folder name is never replaced). `Update Feed: false` turns updates off. Directory packages must be signed with
the release key and are checked (sha256 + Ed25519) before anything is installed.

Publish (bump the package's Version and add a `## x.y.z` section to its CHANGELOG.md first):

```bash
php tools/release.php publish content/extensions/flexibuild
php tools/release.php publish content/templates/aurora
```

This writes `release/extensions/` (or `release/templates/`): `<slug>/<slug>-<version>.zip`, the extension's icon
(`icon.svg` / `icon.png` in its folder) or the template's screenshot, a signed entry in `packages.json`, and static
`index.html` pages — a list and one page per package with a download button. Upload the folder to the site's
`public/extensions/` (or `public/templates/`): the zip and image first, then `packages.json` and the pages.
Publishing the same version with different files is refused (bump the version, or `--force`). Optional extension
headers: `Tags: shop, payments` and `Tested up to: 2.2`. Templates use `tags`, `tested` and `screenshot` in template.json.

```json
{ "extensions": { "flexibuild": { "name": "FlexiBuild", "version": "2.1.0", "description": "…", "author": "BoholwebWP",
  "icon": "flexibuild/icon.svg", "download": "flexibuild/flexibuild-2.1.0.zip", "sha256": "…", "signature": "…",
  "requires": "2.0", "requires_php": "8.2", "tags": ["page builder"], "changelog": "- New: …" } } }
```

**Paid packages.** Publish with `--paid` (and `--price="$49" --buy-url=https://…`, or the headers `License Type: Paid`,
`Price:`, `Buy URL:`; templates use `license_type`, `price`, `buy_url` in template.json). The zip goes to
`release/private/` instead of the public folder — upload it to the **License Manager** extension on boholwebcms.com
(Licenses → Paid Packages, stored in `storage/app/license-manager/`, outside `public/`). The directory shows the price
and a **Buy** button. Sites install with **I have a license key** and manage keys in the **License** window on the
Extensions / Templates screens (activate, check again, remove from this site). The site sends the key to
`cms.licenses.server` (`CMS_LICENSE_SERVER`, default `https://boholwebcms.com/api/license-manager/v1`): `activate`,
`deactivate`, `check` (daily, from `cron:daily`) and `download`, which returns a link valid for 10 minutes. The zip is
then checked against the release signature like any other package. Keys are stored encrypted (`package_licenses`).

Paid extensions can switch their paid features on and off:

```php
if (! License::valid('my-extension')) {
    Panel::notice('My Extension needs a license key: Extensions → My Extension → License.', 'warning');
    return;
}
```

Be clear with yourself about what this protects: paid zips can't be downloaded without a key, keys work on a limited
number of sites, and expired or revoked keys get no updates. Once installed, an extension's PHP is on the customer's
server and can be copied — the license check inside the extension is what keeps the paid features tied to a key.

**Searching the directory (2.8).** The Add New screens search everything submitted to boholwebcms.com — by name,
description, tag and author, filtered by free/paid and sorted by relevance, popularity, newest, recently updated or
name — through the Marketplace search API (`CMS_DIRECTORY_SEARCH_URL`, default
`https://boholwebcms.com/api/marketplace/v1/search`), 24 at a time with **Load more**. If the API can't be reached
the downloaded `packages.json` is searched instead. Each result shows its rating, downloads and developer.

**Directory keys (2.8).** Packages published by the **Marketplace** extension on boholwebcms.com are signed on the
server with a separate *directory key*, so the release key never leaves your computer. You vouch for the directory key
once, with the release key:

```bash
php tools/release.php directory-key <directory public key>[,<another>]   # → release/versions/directory-keys.json
```

Upload `directory-keys.json` to `boholwebcms.com/versions/`. Sites fetch it daily (`CMS_DIRECTORY_KEYS_URL`), check
its release-key signature and then accept directory packages signed by either key. Directory keys can only sign
extensions and templates — never core updates. `CMS_DIRECTORY_PUBLIC_KEYS` (comma separated) adds keys without the
file. Once the Marketplace runs the directory, publish official packages through it too, and stop uploading the
`packages.json` that `release.php publish` writes over the Marketplace's.

Settings: `CMS_DIRECTORY_ENABLED=false` hides the directory, `CMS_DIRECTORY_EXTENSIONS_URL` / `CMS_DIRECTORY_TEMPLATES_URL`
point at your own. Hooks: modifiers `directory:url`, `directory:entries`, `directory:matches` (`$match, $installed, $entry`),
event `directory:installed` (`$type, $slug, $version`).

### Publishing a new version (on your own computer)

One-time setup:

```bash
php tools/release.php keygen
```

This saves your **secret** signing key to `~/.boholwebcms/release.key` and prints your **public** key.
Paste the public key into `config/cms.php → 'updates' → 'public_keys'`. Back the secret key up somewhere safe and
never upload it or commit it — anyone who has it can push code to every site. If you lose it, sites can't verify
new releases until they get a new public key by a manual update.

Every release:

```bash
# 1. bump 'version' in config/cms.php and add a "## x.y.z" section to CHANGELOG.md
composer install --no-dev --optimize-autoloader
npm ci && npm run build:all
php tools/release.php build          # → release/versions/boholwebcms-x.y.z.zip, latest.json, releases.json
php tools/release.php verify         # same checks a site will do
```

Upload the files in `release/versions/` to `boholwebcms.com/versions/` — on the server that is the **`public/versions/`** folder of the site (the web root is `public/`) — **the zip first, then `latest.json`**
(so sites never see a version whose zip isn't there yet). Options: `--requires-from=1.2.0` (sites must be on at least
that version first), `--base-url=https://cdn.example.com/` (host zips elsewhere), `--key=/path/to/release.key`.
Download counting (Marketplace → BoholwebCMS Downloads) needs no build option: build without `--base-url`, and the
Marketplace counts `versions/` downloads (on nginx after adding the rule that screen shows). Don't point `--base-url`
at `…/download/` on nginx without that rule — nginx answers `.zip` addresses from disk and sites get HTTP 404.

The same zip doubles as the fresh-install download: it already contains `vendor/` and the built assets, so
upload → visit the site → web installer, no Composer needed.

`latest.json` looks like:

```json
{
  "name": "BoholwebCMS",
  "version": "1.2.0",
  "released": "2026-10-20",
  "download": "boholwebcms-1.2.0.zip",
  "size": 21400000,
  "sha256": "…",
  "signature": "…",
  "requires_php": "8.2",
  "requires_from": "",
  "changelog": "- New: …",
  "info_url": "https://boholwebcms.com"
}
```

Tests for the whole flow (build → sign → verify → swap → rollback): `php tests/standalone/update.php`.

## Copyright & License

BoholwebCMS — Copyright (c) 2026 **[BoholwebWP](https://boholwebwp.com)**, https://boholwebcms.com

Released under the [MIT License](LICENSE). You may use, copy, modify and distribute it,
including commercially, as long as the copyright notice and license text stay with the code.

- `LICENSE` — the license text.
- `NOTICE.md` — trademarks and third-party components (Laravel, Inertia, React, TipTap, Lucide, Tailwind …) with their own licenses.
- Every first-party source file carries a short copyright header; the built JS/CSS bundles keep a `/*! … */` banner.
- The credit appears in the admin footer, on the login/password screens, in the installer, and on the public site as
  `<meta name="generator">` plus an HTML comment.

Extending: change the admin footer with the `admin:footer_text` modifier, or hide/change the generator tag with
`front:generator` (return an empty string to remove it). The copyright notice in source files and `LICENSE` must stay.

“WordPress” is a trademark of the WordPress Foundation. BoholwebCMS is an independent project, not affiliated with or
endorsed by it, and contains no WordPress source code.

## Speed: compression on nginx

Apache sites get gzip from `public/.htaccess`. On nginx (CloudPanel, Forge, Ploi …) turn it on in the site's vhost,
inside `server { … }`:

```nginx
gzip on;
gzip_vary on;
gzip_comp_level 5;
gzip_min_length 1024;
gzip_proxied any;
gzip_types text/plain text/css text/xml text/javascript application/javascript application/json application/xml
           application/rss+xml application/atom+xml image/svg+xml font/ttf font/otf application/vnd.ms-fontobject;

location ~* ^/(build|cache/front)/ {
    expires 1y;
    add_header Cache-Control "public, max-age=31536000, immutable";
    try_files $uri =404;
}
```

Check it with `curl -sI -H "Accept-Encoding: gzip" https://your-site/ | grep -i content-encoding` (it should say
`gzip` or `br`). Behind Cloudflare with the orange cloud on, visitors get Brotli from Cloudflare anyway.
