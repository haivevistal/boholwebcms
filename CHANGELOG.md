# Changelog

All notable changes to BoholwebCMS. Each release's section is shown to site
owners on **Dashboard → Updates** before they update, and on the **About**
screen after they update.

Format: `## x.y.z — YYYY-MM-DD`, an optional lead paragraph, then one line per
change starting with `New:`, `Improved:`, `Changed:`, `Fixed:`, `Security:`,
`Removed:` or `New for developers:`. A bold opening phrase in a `New:` line of an x.y.0 release becomes
a feature card on What's New.

## 2.24.2 — 2026-12-26

- Fixed: **Site Audit stopped with a server error** (“Undefined array key "title"”) when an active extension named its section with `label`. The section now shows under that name, and an incomplete section from an extension can no longer stop the audit.
- Changed: IslandWebStack, the new name of BoholwebWP, counts as the same author, so renamed extensions and templates keep getting their updates.
- Fixed: **an updated extension or template could keep running its old code** until PHP restarted, when the new files carried the same date as the old ones. PHP's code cache is now refreshed for every package that is installed or updated.
- Fixed: **stray bullets and extra indent in lists on extension screens.** The admin's list style was stronger than the extensions' own; it now only applies to lists an extension hasn't styled.
- Fixed: **an extension that listened to the admin notices the wrong way took down every admin page** with error 500. The notices now stay as they were and the admin keeps working.
- Improved: **lighter pages.** The page data every page carries for the browser is written without HTML escaping (in single quotes, with its own `'` and `&` written `\u0027` and `\u0026`), and without `\/` and `\uXXXX`. That makes it about a quarter smaller: on islandwebstack.com's home page, 352 KB became 264 KB. It's still the `data-page` attribute on `#app`, so code that reads it keeps working. Server-rendered pages get the same.
- Fixed: when a link that an extension adds to its row on the Extensions screen was given as `['label' => …, 'url' => …]`, it showed as "[object Object]". Those links now work too.
- Fixed: when an extension or template zip carried file times in the future (made in a timezone ahead of the server's), its CSS and JavaScript were copied to `public/content` again on every page view, and the joined stylesheet got a new name each time — so browsers downloaded it again on every page and critical CSS never stayed valid. Copies now keep their source file's time.
- Updated: Boholweb MCP 1.1.1.

## 2.24.1 — 2026-12-18

- Fixed: **AI → BoholwebAI** showed a blank page (React error #310) after updating to 2.24.0. The new Connect Claude button set up its state after the page's loading check; it is now set up with the rest.

## 2.24.0 — 2026-12-18

Connect Claude to your site: the Boholweb MCP extension now comes with BoholwebCMS (switched off), and pages BoholwebAI builds open correctly in FlexiBuild.

New: **Connect Claude.** Boholweb MCP ships in `content/extensions/boholweb-mcp`, off until you turn it on — in the installer (“Let Claude connect to this site”), under Extensions, or with the new **Connect Claude** panel in BoholwebAI’s settings. Add the site to Claude (claude.ai, the Claude apps or Claude Code) as a connector, sign in and choose what it may do. A connected Claude gets BoholwebAI’s own tools too.
Security: **Changing code through a connector is locked.** “Build the site and fix code” lets a connected app write PHP on the server, so it also needs `BOHOLWEB_MCP_CODE=true` in `.env` (read into `config('cms.mcp_code')`).
Fixed: **Pages BoholwebAI made as FlexiBuild designs lost their text, buttons and shortcodes** once FlexiBuild redrew them: it wrote field names FlexiBuild doesn’t read. The converter now uses FlexiBuild’s own names and saves through FlexiBuild’s storage, and is shared with Boholweb MCP.
Fixed: the bundled FlexiBuild is 2.11.11: YouTube videos no longer show “Error 153”, plus security hardening from a code scan.
Fixed: **Updating a published entry or page could move it back to Draft** (and its address then showed “Page not found”). After you clicked Publish, Schedule or Submit for Review, the editor kept its old status; the next Update sent “draft”. The editor now takes the saved status and publish date after every save, so Update keeps the page published unless you change the status yourself.
Fixed: content images marked `fetchpriority="high"` (a hero image) are no longer given `loading="lazy"`, which made the first screen load late on phones (PageSpeed “Largest Contentful Paint”).
New for developers: `HtmlToFlexiBuild::build($html, $css)` returns the element tree, the saved markup and the CSS; `CoreBridge::saveFlexiBuild()` takes the CSS as a 4th argument; `cms:install --mcp`.

## 2.23.0 — 2026-12-13

FlexiBuild, the visual page builder, now comes with BoholwebCMS and is switched on in every new site.

New: **FlexiBuild included.** The drag & drop page builder ships in `content/extensions/flexibuild` and is switched on by the installer, so new sites can design pages, headers, footers and popups straight away. Untick “Switch on the FlexiBuild page builder” in the installer, or run `php artisan cms:install --no-flexibuild`, to leave it off. FlexiBuild updates keep coming from the Marketplace, and FlexiBuild Pro stays a separate add-on.
New for developers: `Installer::DEFAULT_EXTENSIONS` lists the extensions every new site starts with; change it with the modifier `install:default_extensions` (`$extensions, $site`).
Removed: The Simple Shop example extension and the installer’s “Install the Simple Shop demo” option (`cms:install --demo`). Sites that already have Simple Shop keep it. Use ShopCore from the Marketplace for a full store.
Changed: Existing sites are not changed by this update: FlexiBuild is only installed on new sites. Install it from Extensions → Add Extension if you don’t have it yet.

## 2.22.1 — 2026-12-09

Fixed: Updating from the admin now also installs the server-side rendering bundle (`bootstrap/ssr`), so SSR works on sites updated from 2.21.x.
Fixed: Templates can read `window.location` (pathname, origin, search …) while the page is rendered on the server, e.g. to highlight the active menu item.

## 2.22.0 — 2026-12-09

The public site can now be rendered on the server, so search engines and AI crawlers read your page text straight from the HTML.

New: **Server-side rendering for the public site.** Set `INERTIA_SSR_ENABLED=true` in `.env` and keep `php artisan inertia:start-ssr` running (Supervisor, pm2 or systemd; needs Node.js 18+). Off by default. If the SSR service is down or slow, pages render in the browser as before. The admin and sign-in pages are never server-rendered.
New for developers: `npm run build` now also builds the SSR bundle (`bootstrap/ssr/ssr.js`); `npm run build:ssr` builds it alone. Templates' `dist/template.js` bundles are loaded by the SSR service, with only `window.CMS` available, so they must not use `document` or other browser APIs while the module loads.
Improved: README with screenshots, quick start and a video tour.
Changed: npm dependency security updates (Dependabot).

## 2.21.1 — 2026-12-08

Security release. Install on every site.

- **Fixed (high): taking over an administrator account.** A role with `users.edit` could change an administrator's email or password, reset their two-factor, or make an API key for them, then sign in as them. `users.delete` could delete administrators, and `users.promote` could hand out any role except "administrator", including roles with more power than its own. Now nobody can edit, delete, reset two-factor for, or make API keys for an account that can do more than they can, and nobody can give out a role with permissions they don't have. This covers the Users screens, bulk actions and the REST API.
- **Fixed (high): BoholwebAI could run code for users who aren't trusted with code.** Anyone with `ai.use` could have BoholwebAI write a template and preview it, which runs that template's PHP on the server. A web page the AI reads could also steer it. Template building and previews now need `templates.install`. Creating or changing pages needs `pages.edit`; menus and widgets need `templates.customize`; the front page needs `settings.reading`; images need `media.upload`. The template code check also refuses the site's data classes (`App\Models\User::…`), the framework, reflection, and functions given a quoted function name (`array_map('system', …)`).
- **Fixed (medium): BoholwebAI showed drafts and private entries** to users who can't edit them. It now sees only published entries unless its user may edit others' entries.
- **New: safety net for extension admin handlers.** Every registered account (customers too) can open the admin profile. Accounts with no permission beyond `site.read` can now only run an extension's admin form or AJAX handler that appeared on an admin page they were allowed to open. Extensions can list others with the filter `admin:subscriber_handlers`; the final say is the filter `admin:handler_allowed`.
- **New: brute-force limits per account.** After 20 wrong passwords in an hour for one account, from any number of addresses, that account's login pauses. Two-factor codes: 15 wrong codes an hour per account.
- **New: sign-ups can't become administrators by mistake.** If *Role for new accounts* is set to a role that can manage users, extensions, templates, settings or unfiltered HTML, new accounts get Subscriber instead.
- **Hardened: the installer stays shut** when the "installed" marker file is missing (for example after a restore) but the database already has accounts, or `.env` shows an installed site. The installer now writes `CMS_INSTALLED_AT` to `.env`.
- **Hardened:** SVG files served from extension and template folders can't run scripts when opened directly. "Dismiss" on a template error needs `templates.switch`.

## 2.21.0 — 2026-12-07

Real email addresses on sign-up.

- New: **sign-ups confirm their email.** After registering, the account gets a link by email and can log in only after opening it (the link works 72 hours, then logging in sends a new one). Opening the link confirms the email and logs the person in. Resetting the password also confirms it. Setting: Configuration → General → *Confirm new accounts* (on by default). Accounts that existed before, and accounts an administrator or an extension creates, are not affected. If the site can't send email, the account is let in as before so nobody is locked out.
- New: **email check on sign-up**: refuses malformed addresses, suggests the fix for typos in big providers (“Did you mean ana@gmail.com?” for *gmial.com*, *gmail.con* …), refuses throwaway inboxes (Mailinator, YOPmail, 10 Minute Mail and ~120 more) and domains with no mail server. Settings: *Throwaway emails*, *Check email domains*, *Blocked email domains*. The domain check is skipped on servers that can't look up domains.
- New: Users → Edit shows “This account hasn't confirmed its email yet” with **Confirm now** and **Send the link again**.
- New: an account still waiting for confirmation is signed out if it got in through another login form (a template's or an extension's).
- For developers: `Account::emailProblem($email)` (null or a sentence), validation rule `cms_email`, `Account::requireEmailConfirmation($user)` for extensions with their own sign-up form, `Account::emailConfirmed($user)`; filter `email:check` ($problem, $email), filter `email:confirmation_message`, events `email:confirmation_sent`, `email:confirmed`.

## 2.20.12 — 2026-12-05

- Fixed: extensions that list their permissions as `[group => ['label' => …, 'permissions' => [...]]]` (for example Boholweb Overwatch) showed two meaningless boxes, "label" and "permissions", on the Roles screen. Their real permissions (`overwatch.view`, `overwatch.manage`, `overwatch.settings`) now show under the extension's name.

## 2.20.11 — 2026-12-05

Finer permissions on the Roles screen.

- New: each Configuration page has its own permission, in a new **Configuration** group on the Roles screen: `settings.general`, `settings.email`, `settings.writing`, `settings.reading`, `settings.discussion`, `settings.media`, `settings.permalinks`, `settings.performance`, `settings.api`, `settings.privacy` and one for each page an extension adds. A role sees only the pages it is allowed, and the Configuration menu hides when it has none.
- New: `tools.clear_cache`, `tools.site_audit` and `tools.system_status` control the Clear Cache and Site Audit buttons in the top bar, the System Status badge, those Tools screens and the System Status dashboard card.
- Changed: `settings.manage` still opens all of the above, so existing roles keep the access they had. To limit a role, untick `settings.manage` and tick only the pages and tools it should have.
- Fixed: BoholwebAI now follows its own permissions. Before, any role with `settings.manage` could use the BoholwebAI chat and open Configuration → BoholwebAI, even with `ai.use` and `ai.manage` unticked. Now the chat needs `ai.use` (or `ai.manage`), and the settings page needs `ai.manage`. Administrators keep full access.
- Fixed: the Tools menu showed only for roles with `entries.edit`. It now appears whenever the role can open at least one of its screens.
- Fixed: Configuration (`/admin/settings`) opens the first page the user may see instead of always General.

## 2.20.10 — 2026-12-04

- Fixed: the × on an admin notice added by an extension (for example "FlexiBuild caught an error in …") now hides it for good. Before, the notice came back on the next page. A dismissed message stays hidden for that user for 30 days; a different message still shows.
- Fixed: with two or more notices on screen, the × could hide the wrong one.

## 2.20.9 — 2026-12-02

Activating a broken extension no longer takes the whole site down.

- New: after an extension is activated, the site opens its home page and dashboard once. If either fails (a 500 error or a crash), the extension is switched off again straight away and the Extensions screen says why. Turn off with `CMS_ACTIVATION_CHECK=false`.
- New: if the site also fails with the extension switched off, it was already broken and the extension is left active (no false blame).
- New: if activating an extension makes another active extension crash (for example both declare the same class), the new one is switched off and the other one is switched back on.
- Improved: for 15 minutes after activation, any server error the extension causes — not only PHP errors — switches it off, for visitors as well as administrators.
- Improved: an extension that causes server errors on 3 different pages within 10 minutes is switched off automatically, even when no administrator is around.
- New: hook `extension:activation_failed` (key, reason) and filter `extensions:health_check_urls` (urls, key).

## 2.20.8 — 2026-12-01

- Fixed: Saving **Configuration → Permalinks** removed the `{ }` around the tags, so the "Entry name" structure `/{slug}` was stored as `/slug/{slug}` and new entries got addresses like `/slug/my-entry`. Tags now keep their braces, and a structure damaged by an earlier save is repaired automatically (for example `/slug/{slug}` → `/{slug}`, `/year/month/slug/{slug}` → `/{year}/{month}/{slug}`).
- Improved: When the permalink structure changes, addresses in the old structure redirect (301) to the entry's new address, so links already shared keep working.

## 2.20.7 — 2026-11-30

Content block settings save again.

- Fixed: Design and Branding → Content Blocks didn't save block settings: titles, text and options went back to their defaults after **Save content blocks**, and each block got a new id. Blocks now keep their settings.
- Fixed: On phones, the admin bar shown to signed-in users at the top of the site was wider than the screen, so the whole site slid sideways with an empty strip on the right. The bar now fits the screen (it scrolls sideways itself if needed) and hides the "Hi, name" greeting on small screens.
- Fixed: Content block fields that list their choices as `options` (like the editor panels and settings pages do), such as Boholweb Forum's "Show" and "Forum" choices on the Forum Topics block, showed an empty dropdown. Both `options` and `choices` work now.
- Fixed: A Pro add-on could load before the free extension it needs (the active list is sorted by folder name, and "name-pro/" sorts before "name/"), so it reported the free extension as missing — for example "Boholweb Forum Pro needs Boholweb Forum 1.1.0 or newer" with Boholweb Forum 1.1.1 active. Extensions now load after the extensions they require.
- Fixed: Forms inside page content that post to an extension endpoint answering with JSON, such as Boholweb Forum's **Start a discussion** and reply forms, showed "All Inertia requests must receive a valid Inertia response, however a plain JSON response was received." even though the post worked. The site now shows the message and goes to the page the endpoint names (or back).

## 2.20.6 — 2026-11-26

The admin works on phones: every admin screen now fits the screen width.

- Fixed: Users, Categories, Tags, Comments, Dashboard, Hooks Inspector, Updates and Permalinks were wider than a phone screen, so the whole page slid sideways and parts were cut off.
- Improved: On phones, the Entries, Pages, Users, Comments, Categories and Tags lists show each row as a card with every column labelled, instead of a table you have to scroll sideways. Row actions (Edit, Delete, …) are always visible on phones.
- Improved: Extension screens fit phones too. Tables made with `pm-table` scroll sideways inside the page, and `pm-form-table` settings put each label above its field. This fixes the Marketplace screens and any extension using the core's admin styles, without updating them.
- Improved: Card headers wrap their buttons; long words, paths and addresses wrap instead of widening the page; fields never get wider than the screen.
- New for developers: add `class="cms-list"` to a list table to get the phone card layout; each cell is labelled with its column heading automatically.

## 2.20.5 — 2026-11-26

- Fixed: Saving a copy of a media item failed with "Unknown column 'url'" when an extension set its address (for example Boholweb Image Watermark creating watermarked versions). A media item's address and image flag are worked out from its file and are never written to the database.
- Fixed: Uploaded images answered 404 on servers that serve `/storage` themselves (many nginx and local dev setups) when `public/storage` was missing or pointed to another computer's folder. BoholwebCMS now recreates the link by itself when you open the Media Library or Dashboard, or run Site Audit.
- Improved: When the link can't be created, the Media Library and Dashboard show a warning with the command to run.

## 2.20.4 — 2026-11-25

Uploaded images no longer show as broken on local installs.

- Fixed: Uploaded media showed as broken images when `public/storage` wasn't linked — common on local installs (Windows, Laragon, XAMPP) and on sites copied or unzipped from another computer. BoholwebCMS now sends the file itself when the web server can't; existing uploads appear again without uploading them again.
- Fixed: Media links on a local site follow the address you are using, so a site installed at `http://localhost` or `127.0.0.1:8000` and opened at `https://mysite.test` shows its images. A site moved from http to https gets https media links. Live sites keep using APP_URL.
- Fixed: Laravel's private-file route took over `/storage`, so a missing upload answered "403 Forbidden" instead of "404 Not Found". Private signed links now use `/storage-private`.
- Improved: The installer replaces a `public/storage` link that leads nowhere, and finishes even when it can't create the link.
- Improved: Site Audit shows when `public/storage` is missing or points to the wrong folder, and when APP_URL doesn't match the address you are using, with the exact line to put in `.env`.
- New for developers: `media:base_url` modifier (`$url, $request, $appUrl`) to choose the address media links use.

## 2.20.3 — 2026-11-25

- Fixed: extensions that call `Panel::submenu($parent, [...options])` or `Panel::menu([...options])` with the slug inside the options — the WordPress habit — were deactivated with “Argument #2 ($slug) must be of type string, array given” (seen with Import Export Entries). Both forms now work: the slug is `slug` (or `menu_slug` / `id`), else made from the title, and `page_title`, `capability` and `callback` are understood as `title`, `permission` and `render`. The usual `Panel::submenu('tools', 'my-page', [...])` is unchanged.

## 2.20.2 — 2026-11-24

- Faster on Apache: `public/.htaccess` turns on gzip for pages, CSS, JS, JSON, SVG and fonts, and lets browsers keep `build/` and `cache/front/` files (their names change when they change) for a year. nginx settings for the same are in the README (“Speed: compression on nginx”).

## 2.20.1 — 2026-11-24

- Faster: images in a srcset (the logo, images picked in the Customizer) get 400, 600 and 800 pixel wide copies, made once as WebP the first time they’re used. A phone now downloads a 600px logo of a few KB instead of the 1024px PNG. Filter `media:srcset_widths`; the copies are deleted with the image and remade when it’s replaced.
- Fixed: deleting or replacing an image never passes an empty path to the storage disk.

## 2.20.0 — 2026-11-24

Faster pages, and tested on every database.

- New: **Settings → Performance**, on by default for every site and template:
  - **One stylesheet instead of many.** The site’s own CSS files in `<head>` (core, template, extensions) are joined and minified into one file under `public/cache/front/`, made again only when a part changes. Relative `url()`s keep working; print-only stylesheets, other sites’ files and files with `@import` stay separate. Filter `front:combine_css` keeps a file out; `front:optimize` turns it all off for a page.
  - **Google Fonts from your own site.** The fonts are downloaded once (in the background, after the first visit), their CSS goes straight into the page with `font-display: swap`, the Latin fonts are preloaded and the links and preconnects to Google are removed. No render-blocking requests to Google, and better for privacy laws.
  - Clear Cache also clears these files; ones nobody loaded for 30 days are deleted daily.
- New: **smaller images where templates ask for them.** `site.logo.srcset` and `template.media_info[id]` (width, height, srcset) let templates offer the browser the logo and Customizer images in each saved size, so a 1540px logo shown at 300px isn’t downloaded at full size. `Media::srcset()` for extensions.
- New: **search works the same on every database.** Searches ignore upper and lower case for every letter (É and é, not only A–Z) on MySQL, MariaDB, PostgreSQL, SQLite and SQL Server, and `%` or `_` typed in a search box are plain characters, not wildcards. Before, PostgreSQL searches were case-sensitive, SQLite missed accented capitals and “%” matched everything. Every core search uses it; extensions can too: `$query->whereSearch(['title', 'content'], $term)`.
- New: **database test** — `php tests/database/run.php --wipe` installs the site on the configured database and checks installation, content (emoji, 170 KB entries, meta, revisions, sticky, dates), terms, comments, users, media folders, settings, transactions, site audit, personal data, front pages, search and every admin screen. Passes on MySQL 8.0, MariaDB 10.11, PostgreSQL 16 and SQLite. Run it in a copy of a site against an empty test database: it deletes every table.

## 2.19.0 — 2026-11-23

Arrange the editor your way.

- New: drag the boxes in the entry editor into your own order, in the main column and in the sidebar, for every content type (entries, pages, products and any type an extension adds). Drag a box by its title, or focus its title and press Alt+↑ / Alt+↓. Boxes from extensions move too. Publish, the title and the content editor stay where they are.
- New: the editor remembers which boxes you closed.
- New: the order and closed boxes are saved for each user and each content type. *Reset box layout* in the View Options tab puts everything back.
- New: `CMS.components.SortableBoxes` and `CMS.useBoxOpen` let extension screens offer the same, and the JS event `admin:boxes:ordered` fires after a box is moved.
- Fixed: the *Add* button next to the Tags field was cut off in the sidebar.

## 2.18.2 — 2026-11-22

New: **Quick actions in the admin top bar** — **Clear Cache** (one click, no page change) and **Site Audit**, next to the site name, for people who manage settings.
New: **System Status in the top bar when it found problems** — with the number of issues, red when one is critical and amber for recommended improvements. It uses the last check (the dashboard card and Tools → System Status refresh it), so the top bar stays fast.
Fixed: The **+ New** menu in the admin top bar (Entry, Page, Media, User) never showed, because it looked for a permission name that doesn't exist.
New for developers: the `admin:toolbar` modifier now shows in the top bar. Add an item with `$items['my-key'] = ['title' => …, 'href' => …, 'icon' => …, 'method' => 'post', 'badge' => 3, 'badge_color' => 'red', 'order' => 40, 'children' => […]]`, or remove the core ones with `unset($items['clear-cache'])`, `['site-audit']` or `['system-status']`.

## 2.18.1 — 2026-11-18

Fixed: Template and extension files (CSS, JavaScript, JSON, SVG and text) are now sent as UTF-8, so characters like "—", "©" and "₱" no longer show as "â€”" or "Â©" when a file such as template.css is opened directly. Apache sites get the same for files in public/ through .htaccess.

## 2.18.0 — 2026-11-17

Faster editing for teams, a tidier Media Library, and the privacy tools that data protection laws expect.

New: **Bulk Edit** — tick several entries or pages, choose Bulk actions → Edit, and change their categories and tags (add, remove or replace), author, status, comments, sticky, parent and layout in one go.
New: **Autosave** — the editor saves your work every 30 seconds while you type, and keeps a backup in your browser every 10 seconds. After a crash, a lost connection or an expired login, it offers to restore what you wrote, even for new entries that were never saved.
New: **Editing lock** — when someone is already editing an entry, others see who it is (also in the list) and can go back, preview, or take over. Whoever is taken over from can't overwrite the newer work; their changes are kept as an autosave.
New: **Sticky entries** — “Stick to the top of the blog” in the editor, Quick Edit and Bulk Edit keeps important news first on the blog. Entries lists get a Sticky tab, and sticky entries imported from WordPress stay sticky.
New: **Embeds** — paste a YouTube, Vimeo, Facebook, Instagram, TikTok, X, Spotify, SoundCloud, Dailymotion, Loom, Canva, CodePen or Google Maps embed link on a line of its own and it becomes the player, or use [embed]link[/embed]. Nothing is fetched from those sites when the page is saved, and YouTube uses its privacy-friendly address.
New: **Replace file** — upload a new version of any file in the Media Library. The same kind of file keeps its address, so every page using it updates at once; a different file type gets a new name and links in your entries are updated for you.
New: **Media folders** — group the Media Library into folders and sub-folders, drag files onto a folder or use Bulk select → Move to folder, and upload straight into the folder you're viewing. Addresses never change. Folders switch themselves off when Boholweb MediaSpark, which has its own, is active.
New: **Uploaded to and Used in** — files uploaded in an entry's editor (and featured images) belong to that entry. Attachment details show where a file was uploaded to and where it's used, with Attach and Detach. Filter the library, and the media picker, by attached, unattached or “uploaded to this item”.
New: **Export and erase personal data** — Tools → Personal Data handles requests from people who want a copy of their data or want it erased (Data Privacy Act, GDPR). The person confirms by email, then you download or email them a zip (a readable page plus JSON) or erase their data: comments are anonymised and profile details cleared.
New: **Sessions** — your profile lists every device and browser you're signed in on, with Log out for each and Log out everywhere else, which also cancels “Remember me” on other devices. Administrators can log other users out everywhere from their profile.
Improved: Quick Edit has a “Make this sticky” option, and the Quick Edit link is hidden while someone else is editing the entry.
Improved: Thumbnails in the admin show a replaced or edited image straight away instead of an old copy from the browser cache.
Fixed: The core self-test no longer reports Eloquent's own fromDateTime() as a missing method.
New for developers: Embeds — `embed:providers`, `embed:html` and `embed:enabled` modifiers, plus `Embeds::iframe()`.
New for developers: Sticky — `Entry::stickyIds()`, `$entry->isSticky()`, `$entry->setSticky()`, `Content::entries(['sticky' => 'first|only|exclude'])`, `[recent_entries sticky="first"]`; `entry:sticky_types` and `front:sticky_kinds` modifiers; `entry:stuck` / `entry:unstuck` events.
New for developers: Bulk Edit — `entry:bulk_edit_data` modifier, `entry:bulk_edited` event (`entry:saved` also fires, with the request attribute `bulk_edit`), and `CMS.Hook.modify('admin:entries:bulk_edit:fields', …)` for React fields; simple PHP fields come from `admin:entries:quick_edit` → `fields`.
New for developers: Editing — `editor:lock_window`, `editor:autosave_data` and `editor:heartbeat` modifiers; `editor:lock_taken_over` and `editor:autosaved` events; `admin:editor:autosave_data` and `admin:editor:heartbeat` browser hooks.
New for developers: Media — `media:query`, `media:usage` and `media:folders_enabled` modifiers; `media:replacing`, `media:replaced`, `media:attached`, `media:detached`, `media:moved` and `media:folder_*` events. `<MediaPicker entryId>` or `MediaUploadContext` attaches uploads to an entry.
New for developers: Privacy — add your extension's data with the `privacy:exporters` and `privacy:erasers` modifiers; events `privacy:request_created`, `privacy:request_confirmed`, `privacy:exported` and `privacy:erased`. New permission `privacy.manage`.
New for developers: Sessions — `user:session_started` and `user:sessions_revoked` events, `user:session_device` and `user:session_ip` modifiers.

## 2.17.4 — 2026-11-14

New: **Quick Edit** in the entries, pages and custom content lists, like WordPress. Hover a row and click Quick Edit to change the title, slug, date, author, password, status, categories, tags and comments, and the parent and order of pages, without leaving the list. Enter saves, Escape cancels.
Improved: In Quick Edit, a future date with the status Published schedules the item, and people without the publish permission can only choose Draft or Pending Review.
New for developers: The `admin:entries:quick_edit` and `admin:entries:quick_edit:{type}` modifiers change the Quick Edit form, and their `fields` list adds simple text, number, select or checkbox fields. `entry:quick_edit_values` sets each row's starting values, `entry:quick_edit_data` changes what's saved, and `entry:quick_edited` fires afterwards. In the browser, `CMS.Hook.modify('admin:entries:quick_edit:fields', …)` adds React components. `entry:saved` also fires; the request has the attribute `quick_edit`, so only act on inputs the request has.

## 2.17.3 — 2026-11-14

- Fixed: **shortcodes written as examples ran.** A shortcode inside `<code>`, `<pre>`, `<kbd>` or `<samp>`, such as an article explaining `[recent_entries]`, was run and drew its output into the text. It now shows as written, and shortcodes everywhere else still run.
  - To show a shortcode as text outside a code tag, write it with double brackets: `[[recent_entries]]` shows `[recent_entries]`.
- For developers: the `shortcodes:literal_tags` modifier changes which tags keep shortcodes as text (default `code`, `pre`, `kbd`, `samp`).

## 2.17.2 — 2026-11-14

- Fixed: **news cards were squeezed and their titles were huge** in templates with a narrow text column and large article headings.
  - The cards now span the site's width from Site Designer → Layout, centred on the page, even when the shortcode sits in a narrow column. Add `width="content"` to keep them in the column.
  - Card titles, dates and summaries now have their own sizes and spacing, so a template's large heading styles for articles no longer take over the cards.

## 2.17.1 — 2026-11-14

- Fixed: **imported entries could be scheduled hours later than their date.** A date with a time-zone offset, such as `2026-11-13T21:00:00+08:00` from Tools → Import or the REST API, kept its clock time and lost the offset. A published entry could therefore become *Scheduled* and stay hidden for hours. Such dates are now converted correctly.
- Improved: when `[recent_entries]` finds nothing to show, people who can edit entries see a short note saying why: no published entries in that category, how many are scheduled, and a reminder to check the category's slug. Visitors still see nothing.

## 2.17.0 — 2026-11-14

News, the way you'd expect.

- New: **a category at its own address.** A "News" category is now shown at `/news` as well as `/category/news`, using the template's category archive with page links. The same works for any category: `/offers`, `/press` and so on. A page or entry at that address always comes first. Turn this off with `Hook::modify('front:category_at_root', fn () => false)`.
- New: **news cards.** `[recent_entries]` has a card layout with the featured image, date, title and a short summary, for a "Latest news" section anywhere:
  `[recent_entries category="news" layout="cards" columns="3" count="3" more="All news"]`
  - New attributes: `layout` (`list` or `cards`), `columns` (1–4), `image`, `date`, `words` (summary length), `offset` (skip the first few), `more` (a link to the category, labelled as you like) and `more_url`.
  - The cards have readable default styles that templates can restyle; the defaults use `:where()`.
- For developers: the new `front:category_at_root` modifier (`true, $slug`).

## 2.16.9 — 2026-11-13

- Changed: media fields on extension admin pages (`<input data-cms-media="image">`) now work like WordPress.
  - One **Select image** button opens the Media Library window. Pick an image there, or upload a new one in its *Upload Files* tab. Every upload goes into the Media Library.
  - Once an image is chosen, the button reads *Change image*. Clicking the preview opens the window too, and *Remove* clears it.
- Improved: when the Media Library window refuses an upload, it shows the reason, for example a file type that isn't allowed.

## 2.16.8 — 2026-11-13

- New: Media fields on extension admin pages (`<input data-cms-media="image">`) now have an **Upload** button beside *Choose from Media Library*. Pick a file from your computer and it goes into the Media Library, with its address filled in. It shows progress while uploading, and the reason if the file is refused.

## 2.16.7 — 2026-11-13

- New for extensions: **Media Library picker on extension admin pages.** Any `<input data-cms-media="image">` on a page made with `Panel::menu()` or `Panel::submenu()` gets a *Choose from Media Library* button, a preview and *Remove*.
  - The chosen file's address goes into the input, and the form posts as before.
  - Use `"video"` for videos, or an empty value for any file.
  - Without JavaScript, or on older cores, it stays an ordinary text box.
  - The Marketplace's Showcase and Tutorials screens use it.

## 2.16.6 — 2026-11-13

- New: **Edit Image in the Media Library.** Open an image's details and click **Edit Image**. It works for JPEG, PNG, GIF and WebP images only; videos, documents and SVG files don't get the button.
  - **Rotate** left or right, and **flip** horizontally or vertically.
  - **Crop**: drag on the image to choose the area to keep, then move the box or drag its corners. Choose a ratio (Free, Original, 1:1, 4:3, 3:2, 16:9 or portrait) or type the width and height. Arrow keys nudge the box.
  - **Scale**: make the image smaller. The height follows the width, so it is never stretched.
  - **Save** replaces the image and makes new thumbnails. The original upload is kept, and **Restore original image** puts it back.
  - **Save as copy** adds the edited image as a new file named "… (edited)" and leaves this one as it is.
  - Each edit is saved under a new file name, so pages that still use the old address don't break.
  - **Undo all** clears the changes before you save.
- Improved: the Attachment details window says when an image has been edited.
- Fixed: deleting an edited image also deletes its original file.
- New for developers:
  - `App\Cms\Support\ImageEditor`, and the `media.original` column (migration `2026_11_13_000000`).
  - Modifiers: `media:edit_image_operations` (`$ops, $media`), and `media:edit_image_gd` (`$image, $ops, $media`) to draw on the result, for example a watermark.
  - Events: `media:image_edited` (`$media, $ops, $mode`) and `media:image_restored` (`$media`).
  - Routes: `POST /admin/media/{id}/edit-image` and `/restore-image`.

## 2.16.5 — 2026-11-13

- New: **Drag files onto the Media Library to upload them.** Drop them anywhere on the page; no need to click Add Media File first. A "Drop files to upload" overlay shows while you drag, and the upload starts as soon as you let go.
- Improved: Files larger than the upload limit are flagged straight away instead of being sent first. Upload errors show the real reason and can be dismissed.
- Fixed: Dropping a file outside the upload box no longer makes the browser open the file and leave the admin.
- Fixed: Choosing the same file again with Select Files now uploads it again.

## 2.16.4 — 2026-11-13

- New: **Media Library can be shown as a grid or a list.** Use the Grid | List switch beside the filters, or View Options → Display. The choice is saved for each user.
  - The list shows a preview, the title and file name, the type, size and dimensions, who uploaded it and when.
  - Each row has Copy URL and Details buttons.
  - Hide any of these columns in View Options. Bulk select works in the list too, with a "select all" box.
  - Thumbnail size and file names still apply to the grid.

## 2.16.3 — 2026-11-11

- Fixed: **unticking permissions on a role sometimes did nothing.** A role made with "Copy permissions from: Administrator" got Administrator's hidden "every permission" (`*`). That kept every permission whatever boxes were ticked, so its users could still open every screen.
  - New roles copied from Administrator now get each permission written out one by one.
  - Saving a role never keeps `*`. Only Administrator has it.
  - An existing role that had `*` shows a warning on the Roles screen, with every box ticked. Untick what it shouldn't have and click Save Role.
- Fixed: the Dashboard showed things a role isn't allowed to see. Site Overview now counts only entry types the person can edit, and only shows comments to people who moderate them. Activity lists only those entry types, and shows recent comments only to people with `comments.moderate`.
- New: each permission group on the Roles screen has **none** next to **all**.
- For developers:
  - `CMS.useViewSetting(key, fallback)` is now available to extensions.
  - New `Permissions::flat()` returns every known permission.
  - New `Permissions::explicit($caps, $roleSlug)` writes `*` out as the list of permissions.

## 2.16.2 — 2026-11-09

- New: **View Options on every admin screen.** The tab at the top right now appears everywhere, with the choices that make sense for that screen. They're saved for each user.
  - **Entry and page editor:** show or hide boxes (Featured Image, Page Attributes, categories and tags, Excerpt, Custom Fields, Discussion, Revisions, extension panels). Publish always stays.
  - **Comments and Users:** hide columns, and set items per page.
  - **Categories and Tags, Installed Extensions:** hide columns.
  - **Media Library:** small, medium or large thumbnails, file names under images, and items per page.
  - **Settings and other screens:** hide boxes when a screen has two or more, and hide help text and descriptions.
- Fixed: the comment form and comment list looked broken in templates that don't style them (label beside the box, names running into dates, plain buttons). Core now ships readable defaults for comments, replies and the comment form.
- Fixed: Content Blocks touched each other with no space between them, and the Search block's box and button were unstyled. Blocks now have space between them and a styled search box. Templates can still restyle all of this; the defaults use `:where()`.
- Fixed: the Save Changes bar on Configuration → BoholwebAI was wider than the boxes above it.
- Fixed: Media Library's "Bulk select" could be clicked when the library was empty.
- Improved: plain white buttons (Add Media File, Select Files, Search, Bulk select …) now get a visible grey background on hover.
- For developers:
  - Any admin screen can offer boxes to hide with `data-view-box="id" data-view-label="Label"`, list columns with `<table data-view-columns>`, and help text with `class="pm-help"` or `data-view-help`. That includes HTML screens from extensions.
  - React screens: `<AdminLayout viewOptions={{ screen, perPage, extra }}>` (or `false` for no tab), `useViewSetting(key, fallback)` for your own choices, and the `admin:view_options:panel` JS modifier.
  - `ViewOptions::get()` now also returns `settings`, and all of a user's choices are shared with the admin as the `viewOptions` prop.

## 2.16.1 — 2026-11-09

- Improved: **Copy buttons now say so.** After you click Copy (the file address in Media Library, the API command in the GraphQL Explorer, the two-factor key and recovery codes) the button turns green and reads "Copied", a small "File URL copied" bubble appears above it, and screen readers announce it. If the browser can't copy, it tells you to press Ctrl+C (⌘C on a Mac) instead of doing nothing.
- Fixed: Copy buttons did nothing on sites served over plain `http://` and in some browsers. They now copy everywhere.
- Fixed: Tools → System Status → "Copy site info to clipboard" now says when copying failed.
- Fixed: `php tools/release.php build` (and `package`/`publish` for extensions and templates) put the repo's `.github/workflows` folder into the zip. Version-control, CI and editor files (`.github`, `.gitlab`, `.gitlab-ci.yml`, `.gitattributes`, `.circleci`, `.husky`, `.editorconfig`, `.idea`, `.vscode` …) are now left out at any depth. `tools/bundle-packages.php` too.
- New for developers: `CMS.components.CopyButton` (`text`, `label`, `message`, `iconOnly`, `onCopied`) and `CMS.copyText(text)` (resolves `true` once copied, with the same fallback), so extension screens can have the same Copy button.

## 2.16.0 — 2026-11-01

- New: **a visual editor for extension screens.** Any `<textarea data-cms-editor="rich">` on an admin page an extension or template draws becomes the same Visual / Code editor the entry screen uses — headings, bold, lists, quotes, code, links, images from the Media Library. The textarea stays in the form and always holds the HTML, so forms post as before; on older cores it is an ordinary textarea. `data-cms-editor-mode="code"` opens it in Code mode.
- Changed: the admin's styles for extension screens (fields, buttons, lists, headings) no longer reach inside that editor, so its toolbar looks the same everywhere.

## 2.15.1 — 2026-10-25

A security release, after the October 2026 PHP and Laravel security advisories and a review of the code.

- Security: **System Status and Site Audit check your server for the October 2026 PHP security holes** (CVE-2026-109618, CVE-2026-109619 — remote code execution, fixed in PHP 8.2.35, 8.3.36, 8.4.27 and 8.5.12) and for the Laravel ones (CVE-2026-114509, CVE-2026-114508, fixed in Laravel 12.68.0 and 13.29.0). They say what to update and which server settings lower the risk until you can (`session.upload_progress.enabled`, `fatal_error_backtraces`, `post_max_size`, PHP as an Apache module).
- Security: new installs require a Laravel version with those fixes (`^12.68|^13.29`).
- Security: images declaring more than 40 megapixels are refused before they are stored (a 100 KB file can claim 30000 × 30000 pixels and use gigabytes of memory when processed — the kind of crash the PHP security holes need). Change the limit with the `media:max_pixels` modifier.
- Security: after logging in you're only sent on to addresses on this site (`return_to` accepted look-alikes such as `https://yoursite.com.example.net`).
- Security: **Duplicate** copies only entries you're allowed to edit (a contributor could copy, and so read, someone else's private or password-protected entry).
- Security: links in shortcodes such as `[button]` can no longer hide `javascript:` behind tabs, new lines or character codes; only http(s), mailto, tel, sms, ftp and site-relative links are kept.
- Security: changing your own email address or password now asks for your current password.
- Security: in the Media Library you can edit the title, alt text and caption only of your own files, unless you may edit others' content (as in the REST API).
- Updated: the build tools (Vite, concurrently) to versions without known security holes. They only run on your computer while developing, never on the site.

## 2.15.0 — 2026-10-24

Fields on categories and tags.

- New: **extensions can add fields to categories, tags and other taxonomies.** They appear in the Add form and in the Edit popup, and are saved with the category — a colour, a banner image, an icon, a sort order … Image fields show the chosen picture, and every value is checked by its type before it is saved.
- New for developers: term meta — the `term_meta` table, `$term->getMeta()` / `setMeta()`, `Content::termMeta()`, `setTermMeta()`, `forgetTermMeta()`; the `admin:term_fields` modifier (`$fields, $taxonomy, $term`, alongside `admin:term_fields:{taxonomy}`), `term_field:clean:{name}` and `term:public_meta` (what templates and the API get as `term.meta`); the `term:meta_saved` event. A term's fields are deleted with it.
- Fixed: fields an extension added with `admin:term_fields:{taxonomy}` were never shown on the categories screen.

## 2.14.3 — 2026-10-24

- Fixed: on About (What's New) and Tools → System Status, the coloured header at the top slid underneath the admin notices (“New versions are available …”), cutting them off. With notices shown, the header now starts below them, lined up with them.

## 2.14.2 — 2026-10-24

- Fixed: uploading to the Media Library failed with “Path must not be empty” on some Windows installs (Laragon, XAMPP), where PHP can't work out the full path of its temporary upload folder. Uploads are now saved from the temporary file PHP gives, without needing that path — in the Media Library, the REST API, extension and template uploads, the WordPress importer and settings import.
- Improved: a failed upload says why instead of showing an error from deep inside the framework — for example “photo.jpg is larger than this server allows (upload_max_filesize = 2M). Raise upload_max_filesize and post_max_size in php.ini …”, or that upload_tmp_dir is missing or not writable.
- Improved: the Media Library's “Largest file you can upload” shows the real limit — PHP's upload_max_filesize or post_max_size when they are lower than the CMS setting.
- New for developers: `App\Cms\Support\Uploads` (`check()`, `path()`, `store()`, `maxBytes()`); `media:upload_error` modifier.

## 2.14.1 — 2026-10-24

- Fixed: Users → Roles showed a blank page (“d.map is not a function”) when an extension added its permissions as a list with labels (`['timespark.manage' => 'Manage bookings']`) instead of a plain list. Every shape is now accepted — a plain list, permission => label, label => permission, a single name or nested lists — and anything unusable is left out instead of breaking the screen.

## 2.14.0 — 2026-10-19

A broken extension or template no longer takes your site down.

- New: **broken extensions and templates are not activated.** Before activating, every PHP file is checked for syntax errors (also files it loads later), and an error while loading — even a fatal one such as running out of memory — leaves it inactive with the error shown.
- New: **switched off when they break.** An extension or template with a code error (an undefined function or class, a wrong argument type, a missing database table …) is deactivated when the error happens while the site starts up or on a page an administrator opens; the page reloads without it and the error is shown at the top of the admin. A template is replaced by the default one. When a visitor meets the error, it stays on and administrators are told instead, so visitors can't switch your extensions off.
- Improved: the message names the extension, what went wrong and the file and line, and says what to do — for a missing table: deactivate and activate it again.
- New for developers: `App\Cms\Extensions\Recovery`; the `recovery:is_code_error` modifier and the `recovery:deactivated` and `recovery:recorded` events.

## 2.13.3 — 2026-10-18

- Changed: your account menu (Edit Profile, About, Log Out) is back at the top right of the admin on every screen size, instead of at the foot of the sidebar.

## 2.13.2 — 2026-10-18

- Fixed: the admin sidebar printed its heading (General, Apps, Administration) above every single menu instead of once per group.
- Fixed: an extension failing while it changes the list of Dashboard cards no longer breaks the Dashboard.

## 2.13.1 — 2026-10-18

- Fixed: one extension's Dashboard card failing (for example because its database table is missing) took down the whole Dashboard with a “500 Server Error”. That card now says it couldn’t load and why, the error goes to the log, and the rest of the Dashboard works.
- Fixed: the same for an extension's links on the Extensions screen — a failing one is logged and the list still opens.

## 2.13.0 — 2026-10-18

Two-factor authentication and basic SEO, built in.

- New: **two-factor authentication for every user.** In Profile, scan a QR code with an authenticator app (Google Authenticator, Microsoft Authenticator, Authy, 1Password, Bitwarden …), confirm with a code and save your recovery codes. From then on, logging in asks for the 6-digit code after the password; a recovery code works once if you lose your phone.
- New: **require two-factor authentication for roles** (Configuration → General → Security). Users with those roles set it up before they can use the rest of the admin. Administrators can reset it for a user who lost their phone (Users → Edit), and Site Audit lists administrators without it.
- New: **SEO title, social image and canonical URL** in every entry's Search engines box, next to the meta description and “Hide from search engines”. The SEO title has a character counter; the social image is what Facebook, X, LinkedIn and Messenger show (falling back to the featured image).
- New: **site-wide SEO settings** in Configuration → Reading → Search engines: title separator, default social image, X (Twitter) username, and Google Search Console and Bing Webmaster Tools verification.
- Improved: every page now has full Open Graph and X (Twitter) card tags — `og:locale`, `twitter:card`, `twitter:title`, `twitter:description`, `twitter:image`, image alt text, and published / modified times on entries.
- Improved: image fields in editor boxes show the chosen picture when you open the editor again; text fields can show a character counter.
- New for developers: `App\Cms\Auth\TwoFactor` and `App\Cms\Auth\Totp`; the `auth:two_factor_required` and `auth:two_factor_issuer` modifiers and `auth:two_factor_*` events; REST `seo.title`, `seo.canonical`, `seo.image_id` and GraphQL `Seo.title`, `Seo.canonical`, `Seo.imageId` (read and write); `front:meta` carries `image_alt`, `locale`, `published_time`, `modified_time`, `twitter_site` and `verification`.
- Changed: the login checks the password before signing in, so extensions listening for `auth:login` hear it only after the two-factor code, when it is on.

## 2.12.0 — 2026-10-18

A tidier admin sidebar.

- New: **the admin menu is grouped under headings.** General (Dashboard, Entries, Pages and other entry types, Media Library, Comments), Apps (the menus extensions add) and Administration (Design and Branding, Extensions, Users, Tools, Configuration). Menus with more pages open and close with an arrow, the current page is highlighted, and the sidebar is a little wider so long names fit.
- New: **your account at the foot of the sidebar** — name, email and picture (or initials), with Edit Profile, About and Log Out. On phones it stays in the top bar.
- New for developers: `Panel::group('marketing', ['title' => 'Marketing', 'order' => 60])` adds a heading; menus pick theirs with `'group' => …` (`general`, `apps` — the default for extension menus —, `administration`); entry types with `'menu_group' => …`; the `admin:menu:groups` modifier changes the headings. Each item sent to the admin carries `group` and `group_title`.

## 2.11.1 — 2026-10-13

- Fixed: admin notifications ("Saved.", "Found problems to fix" …) appeared underneath the BoholwebAI button in the bottom-right corner. They now sit above it.
- Fixed: links in page content to `/api/…` or `/download/…` addresses (file downloads, such as the Marketplace's Download buttons) did nothing, because the site tried to open them as pages. They now download.
- New for developers: floating buttons can keep admin notifications clear of them by setting the CSS variable `--cms-toast-bottom`.

## 2.11.0 — 2026-10-11

Choose how wide your site is, part by part.

- New: **Layout settings in Site Designer.** A new Layout section sets the site width and lets the header, the content and the footer each be the site width or the full width of the window; the content can also have its own width. Changes show in the preview straight away. Aurora and Minimal Journal support it (Aurora's “Site width” and “Use the full browser width”, and Minimal's “Content width”, moved there and keep what you had chosen).
- Changed: Aurora 2.2.0 and Minimal Journal 2.1.0 are included.
- New for developers: a template opts in with `"layout": true` in template.json, or with its own defaults (`"layout": {"width": 1280, "header": "full"}`); child templates inherit them. The widths are printed as the CSS variables `--cms-site-width`, `--cms-header-width`, `--cms-content-width` and `--cms-footer-width`, and given to templates as `template.layout` (`useTemplateLayout()`, `layoutVars()` from `@boholwebcms/template`, `Template::layout()` in PHP). The `template:layout` modifier (`$layout, $slug`) changes them.

## 2.10.3 — 2026-10-11

- Fixed: one-click updates of extensions and templates (Updates screen, the Update link on Extensions and Templates) failed with "Undefined variable $update" since 2.7 — the previous version was put back each time, so nothing broke, but nothing updated either. Update BoholwebCMS first, then update the extensions.

- New for developers: `tests/standalone/closures.php` checks that every closure is given the variables it reads (pass folders as arguments to check an extension).

## 2.10.2 — 2026-10-11

- Security: an API key can no longer change an account's password or email address (over the REST API or GraphQL). Someone who got hold of a key could otherwise have taken over the account; these changes now need a signed-in session, like creating keys already did.
- Changed: accounts that can only sign in and edit their own profile (Subscriber) no longer have API keys: the API Keys section is hidden on their profile and keys they made earlier stop working.
- New for developers: the `api_keys:allowed` modifier (`$allowed, $user`) decides which accounts may have API keys; `App\Cms\Api\ApiKeys::allowedFor($user)`.

## 2.10.1 — 2026-10-11

- Fixed: a copy of a template or extension saved automatically before an update (with nobody signed in) could fail with a database error, so it was missing from History. The update itself was not affected.
- Fixed: links in page content (and menu links) to the dashboard, sign-in, registration or password pages did nothing when clicked on the site; they now open the page normally.
- New for developers: entry relations name their columns (`entry_id`, `term_id`), so classes that extend `Entry` (such as pages that exist only for one request) load their terms, meta and comments correctly.

## 2.10.0 — 2026-10-09

**Our own names, our own words.** The developer API, admin screens and interface text now use BoholwebCMS's own names for content blocks, dashboard cards,
editor panels, System Status and View Options. Extensions and templates that use the old names must be updated: they stop with a message that says
exactly what to change.

- Changed: `Widget::register()`, `::unregister()`, `::area()`, `::filled()` and `::render()` are now `ContentBlock::register()` and so on.
- Changed: `Panel::dashboardWidget()` is now `Panel::dashboardCard()`, and `Panel::removeDashboardWidget()` is `Panel::removeDashboardCard()`.
- Changed: `Panel::metaBox()` is now `Panel::editorPanel()`, `Panel::removeMetaBox()` is `Panel::removeEditorPanel()`, and HTML inputs in editor panels are named `editor_panel[…]` (was `meta_box[…]`).
- Changed: hooks `widgets:register`, `widgets:types`, `widgets:areas`, `widgets:area_html`, `widgets:saved`, `widget:display`, `widget:title`, `widget:title_tag` and `widget:html` are now `content_blocks:register`, `content_blocks:types`, `content_blocks:areas`, `content_blocks:area_html`, `content_blocks:saved`, `content_block:display`, `content_block:title`, `content_block:title_tag` and `content_block:html`; `dashboard:widgets` is `dashboard:cards`; `admin:meta_boxes` is `admin:editor_panels`.
- Improved: an extension or template that still uses an old name is switched off with a message naming the new one (“Panel::metaBox() was renamed to Panel::editorPanel() …”), and listening on an old hook name says which hook to use instead.
- Changed: Simple Shop 2.1.0 uses the new names.
- Changed: **Interface text written in our own words.** Settings labels, System Status checks, permission errors, sign-in, comment and media messages that read like other systems' have been rewritten.
- Changed: Site Health is now **System Status** (Tools → System Status; the old address redirects), At a Glance is **Site Overview**, Quick Draft is **Quick Entry**, and Screen Options are **View Options**. Saved view choices carry over.
- Changed: new sites start with a **General** category and an **About** page.
- Changed: content blocks print `class="cms-block cms-block-{type}"`, `cms-block-title` and `cms-block-text` (were `widget …`, `widget-title`, `textwidget`). Aurora and Aurora Child 2.1.0 use the new classes; style your own templates' `.cms-block` and `.cms-block-title`.
- Changed: admin HTML pages use `pm-btn`, `pm-btn-primary`, `pm-table`, `pm-striped`, `pm-form-table`, `pm-help`, `pm-notice-*`, `pm-card` and `pm-sr-only` (the `button`, `widefat`, `form-table`, `description`, `notice` and `screen-reader-text` classes are no longer styled).
- New for developers: hooks `site_health:tests` / `site_health:info` are now `system_status:tests` / `system_status:info`, and `admin:screen_options*` are `admin:view_options*`; `App\Cms\Admin\SystemStatus` and `App\Cms\Admin\ViewOptions`; in JavaScript `CMS.components.ViewOptions` and `CMS.saveViewOptions`.
- Unchanged: admin URLs other than System Status, menu slugs and the `{category}` link fallback for entries without a category.

## 2.9.0 — 2026-10-09

**Clearer menu names.** Several admin menus have new names that say what they're for. Everything is where it was, and
extensions that add pages to these menus keep working.

- New: **Clearer menu names.** Appearance is now **Design and Branding**, with **Site Designer** (was Customize), **Content Blocks** (was Widgets) and **Navigation** (was Menus). Settings is now **Configuration**, Media is **Media Library**, and Dashboard → Updates is **System Updates**.
- Changed: Help text, notices, Site Health, Site Audit, the toolbar on the site and the Roles screen use the new names.
- New for developers: menu slugs are unchanged (`appearance`, `settings`, `media`, `updates`, `customize`, `widgets`, `nav-menus`), so `Panel::submenu('settings', …)` still adds a page under Configuration. Admin URLs are unchanged too.

## 2.8.0 — 2026-10-09

**Search the whole directory.** Extensions → Add New and Templates → Add New now search everything submitted to
boholwebcms.com, and packages from the new Marketplace install and update like official ones.

- New: **Directory search.** Search extensions and templates by name, description, tag or author; filter free or paid; sort by relevance, popularity, newest, recently updated or name; load more results. Each result shows its downloads, rating and developer.
- New: Packages signed by the boholwebcms.com Marketplace are trusted through a directory key that the release key vouches for (`directory-keys.json`). Directory keys can never sign core updates.
- Improved: If the search service can't be reached, the downloaded directory list is searched instead; a missing package is looked up again once before giving up.
- New for developers: `php tools/release.php directory-key <key>` writes and verifies `directory-keys.json`. Config `cms.directory.search_url`, `keys_url`, `public_keys` (`CMS_DIRECTORY_SEARCH_URL`, `CMS_DIRECTORY_KEYS_URL`, `CMS_DIRECTORY_PUBLIC_KEYS`).

## 2.7.0 — 2026-10-08

**Templates and extensions can go back too.** Every save in the file editors is kept as a revision, and a copy of the
whole template or extension is saved before it is updated or replaced — restore either in one click.

- New: **File revisions.** The Template and Extension File Editors keep every save (and the original before the first edit). A **Revisions** panel beside the editor shows what changed in each save or since, and restores it — PHP is syntax-checked first and nothing is lost.
- New: **Saved versions.** Before an extension or template is updated, replaced by an upload, refreshed or restored, a copy of all its files is saved with its version and the reason (“Before updating to 2.1.0”).
- New: **History** for each extension (on its row) and template (in its details): restore a saved version, download it as a zip, or save a copy by hand before experimenting. Restores can be undone; an extension's data and database tables are never touched.
- New: Settings → Writing → **Template and extension versions to keep** (3 each by default; 0 turns them off). File revisions follow *Revisions to keep*.
- Improved: The file editors no longer pile up unlimited `.bak` copies in storage/app/file-editor-backups; revisions replace them (old backups are left where they are).
- New for developers: `App\Cms\Extensions\PackageHistory` (`snapshot()`, `restoreSnapshot()`, `recordFile()`), the `package:replacing` event fired by the zip installer, `package_history:*` hooks, and a shared `Components/RevisionDiff` for comparisons in the admin.

## 2.6.0 — 2026-10-08

**Every change can be undone.** Entries, pages and custom entries keep a revision each time they are saved — compare
any of them with what came before or with today's version, and restore it in one click.

- New: **Revisions.** Each save that changes the title, content, excerpt, the editor's fields (price, SKU …), the meta description or a FlexiBuild design keeps a copy, whoever made it: you, a colleague, the REST API, GraphQL, an import or BoholwebAI.
- New: **Compare & restore.** A Revisions box in the editor sidebar, and a Revisions screen listing every save with its date and author, showing what changed line by line with the changed words marked — against the previous save or the current version.
- New: **Restore** puts a revision back and saves. Nothing is lost: the state before the restore stays in the history, so a restore can be undone too. Stock levels and other data outside the editor are never rolled back.
- New: Settings → Writing → **Revisions to keep** (25 per entry by default; 0 stops keeping new ones).
- New for developers: `revisions` on entry types (`false` to opt out); REST `/v1/{type}/{id}/revisions` (list, show, compare, restore); GraphQL `Entry.revisions` and `restoreRevision`; hooks `revisions:meta_keys`, `revisions:meta_labels`, `revisions:keep`, `revisions:should_save`, `revisions:compare`, `revision:created`, `revision:restoring`, `revision:restored`; `$entry->revisions()`.

## 2.5.0 — 2026-10-08

**Found by search engines, described your way.** Every page gets a meta description you can write yourself, the site
publishes an XML sitemap, and robots.txt points search engines to it — no SEO extension needed.

- New: **Meta descriptions.** A **Search engines** box below the editor of every entry, page and public custom type, with a character counter. Leave it empty and the excerpt or the start of the content is used — and for page-builder pages, the text visitors actually see.
- New: **Hide from search engines** per entry or page: adds “noindex” and leaves it out of the sitemap.
- New: **XML sitemap** at `/sitemap.xml` — every public entry type and taxonomy, 1,000 URLs per file, readable in a browser. On by default; Settings → Reading → XML sitemap.
- New: **robots.txt is generated**: keeps search engines out of the admin, lists the sitemap, and takes your own rules from Settings → Reading. A real `public/robots.txt` still wins (delete it to switch).
- Improved: Category, tag and author pages use their description or bio, and other lists a sentence naming them, instead of all sharing the tagline; page 2, 3 … of a list get their own. Search results are marked “noindex”.
- Improved: BoholwebAI writes a meta description for every page it builds.
- Improved: Site Audit's SEO advice points to the Search engines box and the sitemap setting, and says when a robots.txt file doesn't list the sitemap.
- Security: The meta description of a password-protected entry no longer quotes its content.
- New for developers: `seo` in REST entries (read and write) and GraphQL (`Entry.seo`, `EntryInput.seo`); `'sitemap' => false` for entry types and taxonomies; hooks `seo:description`, `seo:entry_description`, `seo:noindex`, `sitemap:providers` (add your own sitemaps), `sitemap:enabled`, `sitemap:entries_query`, `robots:txt` and more; meta boxes can target types with a callback; textarea fields take a `counter`.

## 2.4.0 — 2026-10-08

**GraphQL, built in.** Turn on a GraphQL API with one checkbox in Settings → API. Apps and headless front ends can ask
for exactly the data they need in one request, with the same accounts, API keys and permissions as the REST API.

- New: **GraphQL API** at `/graphql`, off until you tick **Settings → API → GraphQL API**. Queries for the site, entries of every type, pages, terms, media, comments, users, menus, settings and search; mutations to create, update and delete them. Custom entry types and taxonomies get their own fields automatically.
- New: **GraphQL Explorer** (Tools → GraphQL Explorer): example queries, a schema browser, and a ready curl command for your app.
- New: **Settings → API**, with the REST endpoint, the GraphQL switch, and a schema-introspection option.
- New: Site Health checks GraphQL (enabled without its library is critical).
- Security: GraphQL has depth, complexity, batch and size limits; mutations need POST; read-only API keys can query but not change anything; visitors' writes are rate-limited.
- New for developers: `App\Sdk\GraphQL` — `query()`, `mutation()`, `field()`, `type()`, `rest()`, `restWrite()` — and the hooks `graphql:register`, `graphql:query`, `graphql:mutation`, `graphql:types`, `graphql:fields:{Type}` and `graphql:response`. Every field is answered by the matching REST route, so anything an extension adds to REST can be exposed in a line.
- Changed: `composer.json` now requires `webonyx/graphql-php`. Run `composer install` after updating.

## 2.3.0 — 2026-10-08

**Know where your site stands, and keep extensions working together.** A Site Audit reports on updates, security,
SEO, speed, the template and extensions in one place, and extensions now declare what they need in `extension.json`,
so nothing gets installed, activated or updated into a broken state.

- New: **Site Audit** (Tools → Site Audit). One report, scored per section: updates needed, security, SEO (titles, descriptions, headings, alt text, sitemap, robots.txt), speed (load times, page weight, compression, caching, large images), template problems, extensions, and the server details. Your pages are loaded as a visitor sees them. Download or print it.
- New: **BoholwebAI audits your site.** Ask it to “audit my site” (or click **Ask BoholwebAI** on the Site Audit screen): it runs the audit, writes a plan — what to fix first, why, and where — and saves it next to the findings.
- New: **Extension manifests.** Extensions can ship an `extension.json` with their version, the BoholwebCMS versions they work with (`"cms": {"min": "2.2.0", "max": "3.x"}`) and the extensions they need (`"dependencies": {"entry-fields": "^1.5"}`).
- New: **Dependencies are checked everywhere.** Uploading an extension that needs others lists what's missing and offers **Install Entry Fields and FlexiBuild** from the directory (or install anyway); directory installs bring their dependencies along; **Activate with Entry Fields** turns dependencies on first; an extension other active extensions need can't be deactivated; updates that would break another extension, or don't fit this BoholwebCMS version, wait and say why.
- New: **Requires / Required by** on the Extensions screen, with the BoholwebCMS versions each extension works with and the fix for anything that stops it from being activated.
- New: **Eight more AI providers for BoholwebAI**: DeepSeek, Mistral AI, Grok (xAI), Groq, Cerebras, Together AI, Qwen (Alibaba Cloud, with region) and Kimi (Moonshot, with region). Settings → BoholwebAI shows every provider as a tile — grouped into popular, free tiers, more, and your own server — with its key status.
- New: **Update notices on every admin screen**, like WordPress: “BoholwebCMS 2.3.0 is available! Please update now.” and a line for extensions and templates with updates; the Extensions and Templates menu items show how many have updates.
- Improved: templates can declare `cms`, `php` and `dependencies` in `template.json`; they are checked when the template is activated.
- New for developers: `App\Cms\Extensions\Manifest`, `Requirements`, `App\Cms\Support\VersionConstraint` (`^`, `~`, `x`, ranges, `||`), `php tools/release.php manifest content/extensions/<slug>` (writes `extension.json` from the file header), `package`/`publish` validate manifests and publish `cms` and `dependencies` in the feeds; hooks `site_audit:sections` and `site_audit:report`; any OpenAI-compatible AI provider is one config entry (`'api' => 'chat'`).

## 2.2.5 — 2026-10-06

- Fixed: `npm run build` failed with **Rollup failed to resolve import "esbuild-wasm"** when the new package wasn't installed yet. The admin now builds anyway, with a warning to run `npm install`; until then BoholwebAI says that the in-browser builder is missing instead of building in the browser.

## 2.2.4 — 2026-10-06

- Improved: **BoholwebAI builds templates without anything installed on the server.** When the server has no Node.js, or the template kit's packages were never installed with `npm ci`, the template is now built right in your browser while you chat — the same bundle the template kit makes. Servers with Node.js and `npm ci` keep building on the server. Settings → BoholwebAI and Site Health say which one is used; `CMS_AI_BUILD_MODE=auto|server|browser` chooses.
- Fixed: BoholwebAI **kept retrying** when a build couldn't run because of the server setup. It now stops and tells you what is missing.
- Changed: `.htaccess` serves `.wasm` files as `application/wasm`.

## 2.2.3 — 2026-10-06

- Fixed: **BoholwebAI stopped with “foreach() argument must be of type array|object, string given”** and wouldn't continue. Some models (often through OpenRouter, Gemini or Ollama) send a tool's list — like the files to write — as text instead of a list. BoholwebAI now reads both, and conversations that already hit the error continue when you send a message or click **Try again**.
- Improved: errors in the BoholwebAI chat have a **Try again** button.
- Fixed: BoholwebAI's “List template files” and “Read template file” use the template being built when no template is named.

## 2.2.2 — 2026-10-06

- Improved: **BoholwebAI asks what to call your template.** Before it builds, the chat shows a **Name your template** card with a few name ideas — pick one, type your own, or click **You choose**. The name appears under Appearance → Templates, in the chat and on the approval card, and the template's folder is made from it (a free folder name is used when it's taken). If you name the template in your first message, BoholwebAI uses that name and doesn't ask.
- New for developers: the `ask_template_name` tool (a browser card in the chat; MCP clients ask in their own chat), and `create_template` takes `name` (required) with an optional `slug`.

## 2.2.1 — 2026-10-06

- Improved: **update notices under each extension.** On **Extensions**, every extension with a newer version gets a yellow notice right under its row — “There is a new version of Redirection available. View version 5.10.1 details or update now.” — and shows “Updating…” while it runs. Template cards on **Appearance → Templates** get the same notice.
- Improved: **paid extensions and templates without a key** say “Automatic update is unavailable for this extension. Enter valid license key for automatic updates.” — the link opens the License window, next to a **Get a license** link.
- Improved: a **View details** link next to the version and author of each extension with an update opens its release notes.

## 2.2.0 — 2026-10-06

**BoholwebAI builds a new design for your site from a chat.** Describe the site you want, or paste the address of
one whose look you like, and BoholwebAI builds a template for it — with its pages, menus, header, footer, sidebar and
widgets — tests it, and asks before anything goes live.

- New: **The BoholwebAI chat on every admin screen.** Works with Claude, ChatGPT, Codex or Gemini — add a key in **Settings → BoholwebAI**. It writes the template, builds it with the template kit, fixes its own build errors, and creates every page as a draft.
- New: **Mimic a site you like.** Paste a URL and BoholwebAI follows its layout, colours, fonts and spacing — with original text and its own placeholder images, never the other site's content.
- New: **Tested before you approve.** Every draft is rendered in your browser at desktop and mobile sizes and checked for script errors, missing landmarks, broken images and overflow; the live site isn't touched until you click **Activate**.
- New: **Automatic switch-back.** Activating publishes the pages and assigns the menus and widgets, then checks the live site; if that check fails, the previous template, menus, widgets and front page come back on their own. **Roll back** stays available in the chat.
- New: **Pages for FlexiBuild.** With FlexiBuild active, new pages are saved as editable FlexiBuild designs; otherwise they use the standard editor.
- New: **An MCP server for desktop AI tools.** Enable it in Settings → BoholwebAI to let Claude Desktop, Claude Code, Codex or Gemini CLI build too, with an API key from Profile → API Keys. Activation still needs your click.
- New: **Install extensions and templates from the BoholwebCMS directory.** Extensions → Add New Extension and Appearance → Templates → Add New Template have a **Browse** tab with everything published at boholwebcms.com/extensions/ and /templates/ — search, filter by tag, read the release notes, then **Install** or **Install & Activate**.
- New: **Update extensions and templates where you manage them.** The Extensions and Templates screens show “new version available” with **View details** and **Update now**, an **Update Available** filter, an **Update** bulk action, **Update all** and **Check for updates**.
- Improved: extensions and templates listed in the directory get updates even without an `Update Feed` header, when the folder name and Author match (`Update Feed: false` turns this off). Every directory package is signed and checked before it is installed, like core updates.
- New: **Paid extensions and templates.** Packages published with `--paid` have no public download: the directory shows the price and a **Buy** button, and sites install and update them with a license key (**I have a license key**, and a **License** window on the Extensions and Templates screens — activate, check again, or remove from this site to move the key). Keys are stored encrypted and re-checked daily; downloads come from the License Manager on boholwebcms.com as links that work for 10 minutes and are still checked against the release signature.
- New for developers: `License::valid('my-extension')` and `License::status()` let paid extensions switch their paid features on and off; config `cms.licenses.server` (`CMS_LICENSE_SERVER`); `php tools/release.php publish … --paid --price="$49" --buy-url=…` (or the headers `License Type: Paid`, `Price:`, `Buy URL:`).
- New: **BoholwebAI works with free models.** Add **OpenRouter** (one key, many models — the free ones are listed first) or **Ollama** (open models on your own computer or server, no key, with its server address and context size in the settings).
- Improved: **choose models from a dropdown** in Settings → BoholwebAI. The list loads by itself, OpenRouter can show free models only, and “Other…” still lets you type any model id.
- Fixed: publishing the same files twice now always gives the same zip (folder dates were included), so republishing an unchanged version is no longer refused.
- Improved: extension and template updates are checked in the background every 12 hours, never slowing a page down.
- New for developers: `php tools/release.php publish content/extensions/<slug>` (or a template folder) adds a signed package to the directory and writes its download pages; optional extension headers `Tags:` and `Tested up to:`; modifiers `directory:url`, `directory:entries`, `directory:matches` and the `directory:installed` event; config `cms.directory` (`CMS_DIRECTORY_ENABLED`, `CMS_DIRECTORY_EXTENSIONS_URL`, `CMS_DIRECTORY_TEMPLATES_URL`).
- New: a **BoholwebAI** check in Tools → Site Health (provider key, Node.js 20+ and the template kit's packages).
- Security: the AI can only write the template folder it created, from an allow-list of file types; its `functions.php` is checked for shell, file, network and database calls; page HTML is cleaned; reading reference sites is limited to public addresses; API keys are encrypted and never sent back to the browser.
- New for developers: `App\Cms\Ai\Tools\Tool` and the `boholwebai:tools` modifier (add tools), `boholwebai:system_prompt`, `boholwebai:providers` / `boholwebai:provider:make` (add providers), `boholwebai:template:check`, `boholwebai:page:data`, `boholwebai:flexibuild:node`, `boholwebai:flexibuild:tree`, events `boholwebai:activating`, `boholwebai:activated`, `boholwebai:live`, `boholwebai:rolled_back`, and the `ai.use` / `ai.manage` permissions. See “BoholwebAI” in README.md.

## 2.1.1 — 2026-10-06

- Fixed: the release notes on **Dashboard → Updates** show bold text and `code` properly, and lines that wrap in CHANGELOG.md no longer split into separate paragraphs.
- Fixed: **updating by replacing the files** (FTP, a new zip) now updates the database too — the new migrations run automatically on the first request, as the one-click updater already did.
- Improved: a **“checksum mismatch”** while updating now says why (an incomplete or text-mode upload on the update server, a zip from another build, or a web page — firewall, bot protection, redirect — instead of the zip), and the site re-reads the release information and tries once more when the release was rebuilt. Publishers can check what is online with `php tools/release.php verify --url=https://boholwebcms.com/versions/latest.json`.
- Fixed: Aurora 2.0.1, Aurora Child 2.0.1 and Simple Shop 2.0.1 stop with a clear message on a 1.x site (instead of `Class "App\Sdk\Hook" not found`).
- Changed: `php tools/release.php build` refuses to build a version that was already built with different contents (sites may have its release information cached and would report a checksum mismatch) — bump the version instead, or pass `--force`.

## 2.1.0 — 2026-10-06

**A new About screen shows what changed after every update.** Open it any time from your name in the top bar, the
version number at the bottom of the menu, or Dashboard → Updates.

- New: **What’s New after an update.** When an update finishes you land on the About screen, with the highlights of the new version, a list of its maintenance and security updates, and every change since the version you came from.
- New: **Release History.** Every release with its notes, filterable by new features, fixes and security fixes.
- New: **Credits, Your Rights, Privacy and Community tabs.** Who makes BoholwebCMS, the open-source software it is built with, what the MIT License lets you do, and exactly what the site sends to other servers (only update checks and, when enabled, avatars).
- New: other admins see a “See what’s new” notice once after the site moves to a new version (also when the files were updated by hand).
- New for developers: modifiers `admin:about:tabs` (add a tab with `'render' => fn () => '<p>…</p>'`), `admin:about:releases`, `admin:about:credits`, `admin:about:links`, `admin:about:announce`, `admin:about:redirect`, the `admin:about:viewed` event and `CMS.Hook.modify('admin:about:features', …)` in JavaScript. Release notes lines can start with `Security:` so the About screen can count security fixes.
- Fixed: **after updating to 2.x, Aurora, Minimal Journal or Simple Shop could stay at their 1.x versions** (“Call to undefined function add_action()” in Aurora's functions.php, Simple Shop switched off), because core updates never touch `content/`. Every release now carries the official extensions and templates in `resources/bundled/`, and an older installed copy is replaced automatically — after a one-click update, after files were replaced by hand, or right before the old copy would be loaded. The previous folder is kept in `storage/app/updates/package-backups/`, and an extension the old version had switched off is switched back on.
- Fixed: an extension or template made for 1.x (“Requires CMS: 1.7”) is no longer loaded on 2.x. Instead of a fatal error, the admin explains that it needs its 2.x version; activating or switching to one is refused with the same message.
- New for developers: `php tools/bundle-packages.php` (run by `tools/release.php build`), the `bundled:refresh` modifier and the `bundled:refreshed` event.
- Changed: the top bar greets you with “Hi,”.

## 2.0.0

**A new developer API with BoholwebCMS's own names.** This is a breaking release for custom extension and template
code; the site's data is converted automatically. **Back up the site before updating**, and update any extension or
template you wrote yourself (see "Moving code from 1.x to 2.0" in the README).

- New: the **App\Sdk** classes — `Hook`, `Setting`, `Account`, `Panel`, `Content`, `Template`, `Extension`, `Asset`, `Shortcode`, `Widget`, `Navigation`, `Rest`, `Cron`, `I18n`, `Safe`, `Site`, `Respond` — replace the 1.x global functions (`add_action`, `get_option`, `current_user_can`, `add_menu_page` …), which are removed together with the plugin/theme/post aliases.
- New: **events and modifiers** — `Hook::on()` / `Hook::trigger()` and `Hook::modify()` / `Hook::process()`. Callbacks get as many arguments as they ask for (no argument count). Hook names are now `subject:event`: `entry:saved`, `entry:content`, `extensions:ready`, `template:booted`, `admin:menu`, `front:assets` … In JavaScript: `CMS.Hook.on / trigger / modify / process`.
- Changed: options arrays instead of long positional parameter lists (`Panel::menu('shop', ['title' => …, 'permission' => …, 'render' => …])`, `Asset::script($handle, $src, ['deps' => …, 'version' => …])`, `Cron::at($time, $event, $args, ['group' => …])`, `Rest::get($path, $handler, ['can' => …, 'params' => …])`) and new option keys for entry types, taxonomies, meta boxes and dashboard widgets (`features`, `archive`, `url`, `icon`, `in_api`, `api_path`, `column`, `order`, `render` …).
- Changed: **permissions** are named `area.action` (`settings.manage`, `entries.edit`, `templates.customize`, `products.edit` …); Users → Roles is now "Roles & Permissions". Role data is converted automatically.
- Changed: **settings** have new names (`site_title`, `site_tagline`, `owner_email`, `allow_registration`, `home_shows`, `home_page`, `entries_page`, `url_structure` …) and URL structure tags are `{year}/{slug}`. Stored settings are converted automatically.
- Changed: **REST API** responses (`title`, `content.html`, `excerpt.text`, `image_id`, `terms`, `links`, `expand`, `view=edit`, `fields`), errors (`{"error": {"code", "message", "status"}}`) and list headers (`X-Total-Count`, `X-Total-Pages`). Application Passwords are now **API Keys** (existing keys keep working).
- Changed: Tools → Scheduled Actions is now **Scheduled Tasks**; pending tasks are converted.
- Changed: extension headers `Translation Domain`, `Translations Folder`, `Update Feed`, `Website`, `Author Website`; template.json keys `translation_domain`, `translations_folder`, `update_feed`, `website`, `author_website`; Customizer controls use `"store": "site"`.
- Removed: old admin URLs (`/admin/plugins`, `/admin/themes`, `/admin/content/post`), the `[recent_posts]` shortcode (use `[recent_entries]`), `theme.json` / `dist/theme.js` support and the `cms:plugin` / `cms:theme` commands.
- Simple Shop, Aurora and Minimal Journal 2.0.0 use the new API and need BoholwebCMS 2.0.

## 1.7.0

- New: **the interface can be translated.** Choose the site language in Settings → General and your own admin language in Profile → Language. A starter Filipino translation is included; add more as `lang/{locale}.json` or `.po` files. Extensions and templates translate their own text (`__('Text', 'my-domain')`, `_n()`, `_x()` in PHP and JavaScript). New `php tools/make-pot.php` makes translation templates.
- New: **REST API** at `/api/v1` — entries, pages, products and every entry type, categories, tags and other taxonomies, media uploads, comments, users, menus, settings and search, with an OpenAPI description at `/api/v1/openapi.json`. Extensions add endpoints with `register_rest_route()`.
- New: **Application Passwords** in Profile — API keys for apps and scripts (read-only or full access), revocable at any time.
- Improved: **valid, semantic HTML** in the admin and the bundled templates (checked with the W3C validator): skip links, labelled landmarks, proper heading levels, `aria-current` on menus, no styles in the page body, and schema.org JSON-LD for search engines.
- Changed: widget titles are now `<h2>` (they were `<h3>`); widgets without a title are no longer wrapped in `<section>`.
- Simple Shop 1.2.0, Aurora 1.3.0 and Minimal Journal 1.2.0 are translatable (with Filipino translations) and need BoholwebCMS 1.7.

## 1.6.1

- Fixed: templates looked narrow on desktop. Aurora pages now use the full site width (1280px by default), and the site width can go up to 1920px or the whole screen.
- New in Customize → Layout (Aurora): “Use the full browser width”, “Width of pages” (site width or reading width), “Reading width” and “Sidebar width”. The Full Width page layout now spans the whole screen, and there is a new “Reading width” layout.
- New in Customize (Minimal Journal): “Content width”.

## 1.6.0

- New: **Screen Options** on the Dashboard, Entries, Pages (and every entry type) and Scheduled Actions — show or hide dashboard boxes and list columns, choose items per page; dashboard boxes can be dragged, reordered with arrows and collapsed. Saved per user.
- New: **Dashboard → Updates lists extension and template updates** (select several and update them at once, or one by one), with backup and automatic restore. The Extensions and Templates screens show when a new version is available.
- New: **Tools → Import → WordPress** — import posts, pages, WooCommerce products, custom post types, media, comments, custom fields, categories, tags and menus from a WordPress export file.
- New: **Tools → Site Health** with Status (critical issues, recommended improvements, passed tests) and Info tabs, plus a Site Health Status box on the Dashboard.
- New: **Tools → Scheduled Actions** — background tasks that extensions schedule (like WooCommerce's Action Scheduler), with run/cancel, logs and past-due warnings. They run from the cron job, or after page visits when there is none.
- New: Tools menu now has Import, Export, Site Health and Scheduled Actions entries.
- Changed: the copyright now reads “© BoholwebWP”, linked to boholwebwp.com.
- Simple Shop 1.1.0 and Aurora 1.1.0 can be updated from boholwebcms.com from now on.
- New for developers: `cms_schedule_single_action()`, `cms_schedule_recurring_action()`, `cms_enqueue_async_action()` (and the `as_*` names), `site_health_tests` filter, `Update URI` header / `update_uri`, `package_updates` filter, `php tools/release.php package`.

## 1.5.0

- New: **Appearance → Widgets** — add Text, Custom HTML, Image, Search, Recent Entries, Categories, Tags, Pages, Archives, Recent Comments, Navigation Menu and Shortcode widgets to your template's sidebar, footer and other areas with drag & drop.
- New: every widget can be shown everywhere, only on the front page, only on entries, pages or lists; keep unused widgets in "Inactive widgets".
- Your current sidebar (Search, Recent Entries, Categories) becomes editable widgets automatically.
- Simple Shop adds Products and Cart widgets.
- New for developers: `register_widget()`, `register_widget_area()`, `has_widgets()`, `render_widget_area()` and the `widgets_init` hook.

## 1.4.2

- Fixed: extensions written before 1.4 (type hints such as `Post $post`) caused a server error; old class names are now always available.

## 1.4.1

- Fixed: every page returned a server error after updating to 1.4.0 (entry permalinks).

## 1.4.0

- Renamed: Posts are now **Entries** — the admin menu (Entries → All Entries, Add Entry, Categories, Tags), screens, settings, sample content and the whole content engine (`Entry` model, `entries` tables, `register_entry_type()`, `get_entries()`, `save_entry`, `edit_entries`, `view.entry` in templates…).
- Your existing content, menus, settings, permalinks, extensions and templates keep working: the update renames the database tables and stored names automatically, and every old name (`get_posts()`, `save_post`, `edit_posts`, `view.post`, `[recent_posts]`, …) is still understood.
- Please back up your database before updating.

## 1.3.0

- Renamed: Plugins are now **Extensions** and Themes are now **Templates** — in the admin (Extensions menu, Appearance → Templates), folders (`content/extensions`, `content/templates`), file headers, functions, hooks, capabilities and the JavaScript API.
- Your existing plugins, themes, settings and custom code keep working: every old name is still understood, and the update moves your content folders and settings to the new names automatically.
- Page "templates" are now called page **Layouts** when editing a page.
- New for developers: `CMS.registerView()` for extension front-end views; `template.json`, `@boholwebcms/template`, `useTemplate()` / `useTemplateMod()`; see "Names: Extensions & Templates" in the README for the full list.

## 1.2.0

- New: Appearance → Menus — build navigation menus from pages, posts, products, categories, tags and custom links, nest them with drag & drop, and assign them to the theme's menu locations.
- New: menu items can open in a new tab and carry CSS classes; deleted or unpublished content is hidden automatically.
- New for developers: `register_nav_menu()`, `has_nav_menu()`, `get_nav_menu_items()` and menu hooks.
- Fixed: single posts and pages returned a server error; sidebar widgets printed above the page; plugin/theme CSS & JS 404s on nginx servers.

## 1.1.1

- Updating the releases.

## 1.1.0

- New: one-click core updates (Dashboard → Updates) from boholwebcms.com, with signed release packages, automatic backup and rollback.
- New: `php artisan cms:update` (`--check`, `--rollback`) for updating from the command line.
- New: release tool `php tools/release.php` (keygen, build, verify) for publishing versions.
- New: copyright and license credits in the admin footer, login screens, installer and site `<meta name="generator">`.
- New: password reset by email and Settings → Email (SMTP).
- Improved: security hardening — upload type checks, login lockout, rate limits, security headers.

## 1.0.0

- First release: posts, pages, media, comments, users & roles, plugins, themes, hooks, shortcodes and the web installer.
