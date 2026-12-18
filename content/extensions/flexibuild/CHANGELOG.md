# Changelog

## 2.11.11

Fixed: YouTube videos in the Video element showed “Error 153 – Video player configuration error” on sites that send a strict Referrer-Policy header. The video now tells YouTube which site it is on, as YouTube requires.
Changed: build tool update (esbuild).

## 2.11.10
Security: hardening from a code scan. Size fields, numbers and `{{ dynamic }}` tokens are read with patterns that stay fast on any input (a crafted value could slow down the editor). Text taken from slide and list titles has every `<` and `>` removed. Links in the front-end FlexiBuild toolbar only open http(s) addresses. Icon class names are cleaned, and design style keys like `__proto__` are ignored.
Fixed: the editor showed “Your browser is using old FlexiBuild files” on 2.11.9 (its script and stylesheet were still the 2.11.8 build).

## 2.11.9
Fixed: the Menu element didn't highlight the page being viewed on sites whose menus don't mark the current item. FlexiBuild now works it out from the address: the item for the current page is marked `is-active` (and so is its parent); a post or other page under an item's address (e.g. `/journal/a-post` under `/journal`) highlights that item; Home only highlights on the home page; links to other sites are ignored. Menus that already mark an item are left as they are. Developers: `flexibuild:menu:current_path` (string $path).

## 2.11.8
New: **FlexiBuild styles come first.** On pages with FlexiBuild designs, the template's stylesheets are loaded into a lower CSS cascade layer (`flx-site`), so FlexiBuild's own CSS — the front-end styles, Global Styles and every design's CSS — always wins over template rules (underlined links, heading colours and margins in `.entry-content` …), whatever their specificity. Template-only parts of the page look the same. On by default: FlexiBuild → Settings → *Style priority*. Developers: `flexibuild:css_priority` (bool, $html) and `flexibuild:css_priority:skip` (bool, $href).

## 2.11.7
Fixed: a Div used as a link (a whole card that links somewhere) showed its text underlined on templates that underline links in page content (e.g. Aurora's `.entry-content a`). Link boxes now never get the underline.

## 2.11.6
Fixed: in the editor, headings and paragraphs had the browser's default margins (the front end removes them), so spacing in the builder didn't match the live page. The margin reset and base heading styles now apply in the editor canvas too.
Fixed: the editor showed “Your browser is using old FlexiBuild files” after updating (its script was still the 2.11.3 build).

## 2.11.5
Fixed: a sticky header with *Shrink on scroll* could jump up and down near the top of the page — shrinking made the page shorter, which scrolled it back above the trigger, so it grew again. The space the header gives up is now kept below it (and animates with it), so the page doesn't move.

## 2.11.4
Fixed: pages with an Entry Loop that shows categories or tags (blog/journal pages) could print "FlexiBuild: Object of class App\Models\Entry could not be converted to int" instead of the list. FlexiBuild compared the entry object with its id while looking up the entry's terms; it no longer does.

## 2.11.3
- Fixed: the FlexiBuild badge in the page lists linked to a wrong address (`/flexibuild/edit/entry12` instead of `/flexibuild/edit/entry/12`), because the site's URL helper drops the trailing slash.

## 2.11.2
- Fixed: pages that once had a FlexiBuild design but were later edited in the normal editor still got the FlexiBuild badge and "Edit with FlexiBuild". An "Inside the template" page only shows its design while its content holds the FlexiBuild marker; without it visitors see the normal content, so it no longer counts as a FlexiBuild page (badge, row action, FlexiBuild → Pages). Canvas and Blank pages are unchanged.

## 2.11.1
- Fixed: the FlexiBuild badge in the page lists could appear on pages that don't use FlexiBuild. Each row on screen is now checked on the site the same way the front end decides (switched on and has a saved design), and the badge is only added when the row's title matches that entry.
- Fixed: a FlexiBuild on/off value saved as text ("false", "0", "off") no longer counts as on. The row action says "Edit with FlexiBuild" only for pages that have a saved design.
- New for developers: `Storage::usesBuilder($id)` and the `flexibuild:uses_builder` modifier.

## 2.11.0
- New **Entry List** (free, Dynamic): latest entries as cards, a grid, a list with the image on the side or compact titles; filter by type and taxonomy; image, date, author, categories, excerpt and "Read more".
- New **Term Loop** (Pro): repeat a design for each category, tag or other term — all terms, the entry's terms or child terms — with `{{term.name}}`, `url`, `count`, `description`, `image`, `meta.KEY`.
- New **Repeater Field** (Pro): repeat a design for each row of an EntryField repeater (from the entry, an options page, or the current row for nested repeaters) with `{{row.SUBFIELD}}`, `{{row.index}}`, `{{row.parent.SUBFIELD}}`.
- New **Flexible Content** (Pro): one **Layout** design per layout of an EntryField flexible content field; each row is shown with its layout's design, in order.
- New **Author Box** (Pro) and `{{author.name}}`, `bio`, `avatar`, `url`, `website` tokens.
- New **Adjacent Entries** (Pro): previous / next entry links with titles and optional images, optionally within the same category.
- The field pickers list EntryField's repeater and flexible content fields (with their sub fields and layouts); the dynamic data picker has Author, Term and Row groups.
- New for developers: `Compat::terms()`, `Compat::author()`, `Compat::adjacent()`, `Fields::loopFields()`, modifiers `flexibuild:entry_list:query`, `flexibuild:entry_list:html`, `flexibuild:term_loop:terms`, `flexibuild:field_rows`, `flexibuild:terms`, `flexibuild:author`, `flexibuild:adjacent`, `flexibuild:loop_fields`, `flexibuild:taxonomies`; element definitions may have `onChange(content, key)`.

## 2.10.1
- New: a **FlexiBuild** badge next to the title of every page or entry built with FlexiBuild in the admin's Pages, Entries and other entry lists (after the core's own badges such as Front Page or Draft). Clicking it opens the builder. Turn it off with `Hook::modify('flexibuild:show_state', fn () => false)`; rename it with `flexibuild:state_label`.
- New for developers: `Storage::builderIds()`, the `/flexibuild/builder-ids` address (signed-in editors) and the `flexibuild:builder_ids` modifier.

## 2.10.0
- New **Basic Slider** element (free, Media): slides with an image, title, text and a button; height per device, text position, image overlay, arrows, dots, autoplay and loop. Swipe works through native scrolling.
- New **Advanced Slider** element (**Pro**, Media): fade, slide (horizontal/vertical), zoom in, zoom out and flip transitions; Ken Burns slow zoom; video backgrounds; small title, title, text and two buttons per slide; per-slide overlay, text position (9 positions) and whole-slide link; animated text (fade up, fade, slide, zoom, blur); full-screen height; autoplay with pause on hover and a progress bar; pagination as dots, lines or numbers; a 2 / 5 counter; thumbnails; keyboard arrows and swipe/drag; "Slide shown in the editor". Videos pause when off screen; respects reduced motion.
- New button styles for buttons on images: **White** and **White outline**.
- The Pro container slider is now listed as "Slider / Carousel" in the docs, next to the two new sliders.

## 2.9.7
- The editor's media picker (every image field: Image, backgrounds, gallery, logo, avatars, video covers …) now lists the site's whole **Media Library** — all images and videos, newest first — not only files uploaded from FlexiBuild. 60 per page with **Load more**; search by title, file name or alt text (only on the columns the media table has, so a search can no longer empty the list); small sizes used as thumbnails; titles on hover.
- Library rows without a stored URL get their address from the file path; rows without a mime type are recognised by their extension.
- Modifier `flexibuild:media:per_page`.

## 2.9.6
- Fixed: on sites with cached routes (`php artisan optimize` / `route:cache`, e.g. Boholweb Playground sites) or a catch-all page route, FlexiBuild's addresses fell through to the site's page router: the editor gave "500 Server Error" and `/flexibuild/ping` a 404. FlexiBuild now registers its routes when the cache left them out and puts them ahead of the page router (new `Routes` class, a global middleware that only acts on `/flexibuild/…`).

## 2.9.5
- The editor and canvas addresses now show the real error even when it happens outside FlexiBuild's own code (a middleware, another extension's hook, a PHP fatal error): FlexiBuild registers its own error screen with Laravel's exception handler for `/flexibuild/edit/…` and `/flexibuild/canvas/…`.
- New `/flexibuild/ping` address shows which FlexiBuild version a site is running.

## 2.9.4
- Fixed: the editor could still end in "500 Server Error" on some sites (e.g. new Playground sites). Loading an entry can no longer loop (an entry hook that loads entries, or the featured-image lookup), and the editor gets up to 512 MB memory and 120 s while it opens.
- Errors PHP can't catch (memory/time limits, a missing class on a newer core) are now shown to administrators on the page and written to `storage/logs/flexibuild.log`.
- The "could not open" screen is sent with status 200, so server or proxy error pages can't replace it.
- The editor and canvas routes accept their parameters loosely (no strict int typing on the route closure).

## 2.9.3
- Fixed: opening FlexiBuild from the Pages list could end in a bare "500 Server Error". Each part of the editor setup is now fault-tolerant, so one failing piece (a hook, a template list, the preview entry, the featured image or permalink lookup) no longer stops the editor from opening.
- If the editor still can't open, a readable screen now shows the real error (message, file and line) to administrators and writes it to `storage/logs/laravel.log`.

## 2.9.2 — 2026-11-16
Fixed: **Entry Terms** (and `{{entry.terms.category}}` / `{{entry.terms.tag}}`) showed nothing. FlexiBuild asked the CMS for terms with the page data instead of the entry, didn't read term lists returned as collections, and only accepted the exact taxonomy name. It now asks by entry, reads any list shape (flat, with a taxonomy on each term, or grouped by taxonomy), tries the usual spellings (`tag` / `tags` / `post_tag`, `category` / `categories`), and falls back to the entry's terms relation or the terms in the page data. Term links use the URL the CMS gives each term.

## 2.9.1 — 2026-11-16
Fixed: the **Featured Image** element (and `{{entry.featured_image}}`) showed nothing — FlexiBuild only looked for the image under a few names. It now finds it however the CMS stores it: a media ID (`image_id`, `featured_image_id` …), a media object or its sizes, a relation on the entry, the core's own helper, or — when the page data doesn't include it — the entry row and its meta.
Fixed: **images uploaded in the builder didn't appear in the Media Library**, so they couldn't be picked as a featured image. New uploads are stored like the Media Library's own (public disk, year/month) and added to it as media items, with sizes made by the core. Images uploaded with FlexiBuild 2.9 and earlier are added to the Media Library automatically, a few on each admin page, until all are in.

## 2.9.0 — 2026-11-13
New: **FlexiBuild → Settings → Blog / entries page** — pick the page that lists your latest entries (e.g. News). FlexiBuild treats it as an archive, so a Site Layout set to **Archive of type** (or **Blog / entries index**) applies there; before, only a *Specific entries / pages* rule with its ID worked when the CMS's Reading setting couldn't be read. *Automatic* reads Configuration → Reading under more setting names.
Fixed: a page whose Template views include `home` (the blog index) is detected as the blog archive even when the CMS also lists the page's own views.

## 2.8.9 — 2026-11-13
Fixed: FlexiBuild's admin screens still stopped short of the right edge — the admin's own page container keeps extension screens at a fixed width. That limit is now lifted on FlexiBuild screens only, so they use the whole width.

## 2.8.8 — 2026-11-13
Improved: every FlexiBuild admin screen (Pages, Headers, Footers, Site Layouts, Global Blocks, Popups, Saved Sections, Forms, Global Styles, Settings, Import & Export, Documentation) now uses the full width of the admin instead of stopping at 1200px. Documentation paragraphs keep a readable line length.

## 2.8.7 — 2026-11-13
Fixed: **Site Layouts for archives didn't apply on newer BoholwebCMS versions** — FlexiBuild didn't recognise the page type the CMS now reports (`view.kind` and `view.templates`), so blog, category, tag, author, date, entry-type archives, search and 404 pages counted as unknown and the Template's own layout showed. It now reads them, also from the `front:context` and `front:query` hooks. Checked shapes: archive (with entry type), blog index (home), category/term, search, 404 and single.

## 2.8.6 — 2026-11-13
New: **Remove link** in the Text element's toolbar and in the on-page text toolbar — removes the link at the cursor, or every link in the selection. The link button now edits an existing link (it shows its address; clear it to remove the link).
Checked: the HTML (source) view of the Text element keeps the text when you switch back, including changes made in the HTML (fixed in 2.8.5).

## 2.8.5 — 2026-11-13
Fixed: in the **Text** element, opening the HTML (source code) view and switching back emptied the visual editor — the text looked deleted. The text now comes back, including anything typed just before switching.
Fixed: **frontend.css / editor files answered 404 on nginx servers** (CloudPanel, Forge …), where `/content/extensions/…` addresses are served straight from `public/`. FlexiBuild now makes sure its files are copied to `public/content/extensions/flexibuild/` and kept current; when `public/` can't be written, it loads them through its own address (`/flexibuild/asset/…`) instead, so styles always load.

## 2.8.4 — 2026-11-13
Fixed: the page chosen as the **entries page** under Configuration → Reading (e.g. News or Blog) was treated as an ordinary single page, so a Site Layout set to **Archive of type** didn't apply there and the Template's own listing showed. That page is now the blog index — an archive of entries — for display conditions: **Archive of type** (Any type or Entry) and **Blog / entries index** both match it. `?flx_debug=1` shows it as *archive*. Modifier `flexibuild:entries_page_id` for sites that store that setting under another name.

## 2.8.3 — 2026-11-13
Fixed: **I have a license key** (on the Pro screens, in Settings and in the editor) opened a page that doesn't exist (404). It now opens **Extensions** (`/admin/extensions`), where you add the key under Add New Extension → I have a license key. Change it with the `flexibuild:license_url` modifier.

## 2.8.2 — 2026-11-02
Fixed: **Align at the top of the Design tab** only moved an element that had its own width, so on most elements it did nothing. It now aligns the element's content — text, icons, stars, buttons, list items, images, meta, breadcrumbs — the same as Typography → Align, and also places the element itself when it has a width or max width. Checked on every element: Div, Heading, Text, Button, Button Group, Image, Icon, Icon Box, Icon List, Gallery*, Social Icons, Star Rating, Alert, Testimonial, Counter, Countdown, Pricing Table, Site Logo, Search Form*, Entry Title, Featured Image, Entry Excerpt, Entry Meta, Entry Terms, Archive Title, Breadcrumbs and elements added by other extensions (*full-width elements: give them a Width, then Align places them).
Improved: a Div or Column with Align lines up its children; the Pricing Table badge follows the alignment; an Alert's close button stays in the corner.

## 2.8.1 — 2026-11-02
Fixed: **Typography → Align** did nothing on elements that lay out their items side by side — Social Icons, Star Rating, Icon (all views), Button Group, Icon List (both layouts), Icon Box (its icon) and Image. Left, centre, right and justify now place the icons, stars, buttons, list items and image. On Button Group, Align in the Design tab overrides the Content tab's Align.

## 2.8.0 — 2026-11-02
New: **more animations** in the Advanced tab, besides the entrance animation:
- **Hover animation** — Grow, Shrink, Float up, Sink, Rotate, Tilt (3D), Lift with shadow, Glow, Brighten, Colour on hover, Pulse, Wobble, with a speed.
- **Loop animation** — Pulse, Bounce, Float, Shake, Wobble, Swing, Heartbeat, Flash, Spin, repeating forever at the speed you set.
- **Scroll effect** — Parallax up or down, Fade, Zoom, Rotate, Slide from left/right, Blur, tied to the scroll position, strength 1–10.
Visitors whose device asks for reduced motion don't get loop or scroll effects.
Fixed: entrance animations that move or zoom (Fade up/down/left/right, Zoom, Flip, Slide) only faded on elements that were already on screen when the page loaded; they now move too. Elements jumped past (anchor links, fast scrolling, reloading half-way down) no longer stay invisible.
Fixed: **colour and size on the whole element now reach icons and stars** — Star Rating (colour and size of the stars), Icon Box and Icon List (icon colour), Social Icons (colour and size), and the Filled view of Icon and Social Icons uses the colour for the circle with a white icon.

## 2.7.15 — 2026-11-02
Checked: Advanced → Hide on (Desktop, Tablet, Mobile and combinations) on the site at 1400, 1025, 1024, 800, 768, 767 and 390px — each element hides exactly on its devices.
Improved: in the editor, an element hidden on the device you are previewing is now faded with a dashed, striped outline instead of disappearing, so it can still be selected and edited.

## 2.7.14 — 2026-11-02
Checked: every display condition (34 rules, "is" and "is not", logged in / guest, with a query parameter and a referrer) on a live page.
Fixed: "Entry has meta (key=value)" on a field that stores a list (checkboxes, multi-select) now matches when the list contains the value, instead of raising a PHP notice.

## 2.7.13 — 2026-11-02
Fixed: elements with an **entrance animation** (Advanced → Entrance animation) were invisible in the editor — only an empty selection box showed, while the site was fine. They now always show while you edit, and choosing an animation plays a short preview.

## 2.7.12 — 2026-11-02
Fixed: **text and colour settings on the whole element now reach the part you see** — Menu (font weight, size, font, colour of the links: "Extra bold" showed as 500), Button Group (each button), Site Logo (the text) and Search Form (the typed text). Settings on the part itself still win.
Fixed: **form fields on dark Templates** — the Search Form showed white typed text on a white box, and Templates that style every input, select, textarea or button changed FlexiBuild's fields and buttons. Inputs, the search box, form buttons, menu links, breadcrumbs, terms, social icons and other FlexiBuild links now keep their own colours, borders and sizes; your Design settings still win.
Fixed: the Search Form showed "[search]" inside the box in the editor; it shows the placeholder now.

## 2.7.11 — 2026-11-02
New: **unit dropdowns** (px, %, em, rem, vw, vh) beside size fields — Width, Height, Max width, font size, letter spacing, gap, radius and the rest — and one dropdown for all four sides of Margin, Padding and Border width. Type just the number; changing the unit converts every side. Keywords such as `auto` and `calc(…)` can still be typed.

## 2.7.10 — 2026-11-02
Fixed: on the Button element, colours, text, background, borders and shadows set on "Button (whole element)" — including **Hover** — styled the invisible box around the button, so e.g. a hover text colour did nothing. They now style the button itself. Values set on the "Button" part still take priority. Re-save pages to apply it to existing buttons.

## 2.7.9 — 2026-11-02
Fixed: Align on a Button did nothing when the button was stretched by Content → Full width or by a column direction in Layout. Align now turns Full width off and lays the button out in a row; the Full width toggle also shows as Align → Full width.

## 2.7.8 — 2026-11-02
Fixed: button text took the Template's link colour on the site (e.g. teal instead of white) because Templates that colour every link (".content a") outranked the button styles. Button colours now win over the Template, while an element's own Design colours still win over them.

## 2.7.7 — 2026-11-02
Fixed: on the Button element, Width / Height at the top of the Design tab changed the invisible wrapper, so 100% did nothing. They now size the button itself, and **Align** places it left, centred or right in its column.
New: a **Full width** option next to Align (sets Width to 100%).
Improved: Width, Height and Max width now appear only in the bar at the top of the Design tab, no longer a second time under Size.

## 2.7.6 — 2026-11-02
Fixed: the editor went blank ("(e.options || []).map is not a function") when an element added by another extension in PHP had select/button options written as `['value' => 'Label']`. Those options now work as a list.
Improved: if one panel ever fails, only that panel shows an error (with a Close button) — the rest of the editor and your unsaved work stay usable.

## 2.7.5 — 2026-11-02
New: **Width, Height, Max width and Align** at the top of every element's Design tab — per device and for hover, and for the part chosen in the dropdown. On the Image element they size the picture itself; a fixed height crops the photo (object-fit: cover) instead of squashing it. Align sets the left/right margins to place the element left, centred or right.

## 2.7.4 — 2026-11-02
Improved: press and drag any element on the page to move it — into a column, another section or anywhere else (before, only the ⠿ handle on the element's toolbar moved it). A click still selects.
Fixed: dragging an image or link on the page started the browser's own drag (a see-through copy of the image) and nothing could be dropped.
Fixed: the Design tab's group titles (Layout, Size, Spacing …) were centred and the "has values" dot stretched into a bar; they're left-aligned again.

## 2.7.3 — 2026-11-02
Fixed: styles added to an element that had been saved with no styles yet (for example a background on a Section) showed in the editor and on the site, but were gone from the editor after a reload — and the next save removed them from the site too. PHP stored the element's empty style list as `[]` instead of `{}`, and new values set on it were dropped when the design was saved. The editor now repairs these on load, and designs are stored with proper objects. Same fix for changing a Columns preset on a reloaded page.
Improved: the editor always loads the latest saved design, even if a page cache or CDN served an old copy of the editor page (it warns when that happens), and editor pages send stronger no-cache headers.

## 2.7.2 — 2026-11-02
Improved: designs are sent and stored base64-encoded (`flx64:`) so input or meta filters on a site can't alter them; older saves still load. After saving, the editor warns if the stored design differs from what was sent.

## 2.7.1 — 2026-11-01
Improved: a Section set to **Full** or **Wide** that sits inside another Section (or Div) now shows a note in its settings — it can only be as wide as its parent — with a **Move to top level** button.

## 2.7.0 — 2026-11-01
New: **FlexiBuild → Documentation** — the user guide (getting started, page modes, the editor, elements, global styles, theme builder, popups, forms, dynamic data, display conditions, settings, Free and Pro, troubleshooting) and the developer reference, inside the admin with an “On this page” list. Modifier `flexibuild:docs:markdown` (`$markdown, $tab`) changes or extends it.
Fixed: The Library panel's section previews were squashed to thin bars; each section now shows its picture and name.

## 2.6.0 — 2026-10-24
Every field can take its value from dynamic data.

New: **Dynamic data on any field** — text, text areas, headings, buttons, links, images, dates, rich text, and the fields inside lists (icon lists, tabs, accordions, sliders …) all have the dynamic-data button. Pick a source and the field shows it as a chip (source and field name) instead of the input; the chip has a **fallback** for entries where the value is empty, a button to change the source, and × to go back to typing. Images preview the value of the preview entry. To mix text and data, type tokens into the text (e.g. `From {{entry.meta.price}}`).
New: Videos (YouTube, Vimeo) and Google Maps can take their address from dynamic data; the embed is built on the server.
New for developers: `{{token:url}}` gives the value URL-encoded; controls opt out with `'dynamic' => false`.

## 2.5.0 — 2026-10-19
Dynamic data from your own fields.

New: **Entry Fields in dynamic data** — every EntryField field group appears in the dynamic-data picker (the database icon next to text, image and link fields) with its real field names: `{{entryfield.subtitle}}`, image fields as `{{entryfield.hero.url}}` / `.alt`, link fields as `.url` / `.title`, Group sub fields as `{{entryfield.group.sub}}`, and options-page fields (EntryField Pro) as `{{entryfield.option.phone}}`. Rich-text fields print as HTML (cleaned); other values are escaped.
New: **Custom fields** — plain entry custom fields (meta) in use on the site are listed too (`{{entry.meta.price}}`); *Other custom field…* still lets you type any name.
New: The dynamic-data picker has a search box, and image fields list image values first.
Improved: “Edit with FlexiBuild” in the site toolbar is found more reliably (Dashboard links like `/admin/dashboard`, the link data embedded in the page when the Template doesn't print `<head>` hooks, and a copy printed in the footer).
New for developers: `FlexiBuild\Fields`, modifiers `flexibuild:entryfield_groups`, `flexibuild:meta_keys`; tokens carry a `kind` (`text` | `image` | `url`).

## 2.4.10 — 2026-10-12
Fixed: Category, tag and other term archives are recognised more reliably (a term passed as the page's queried object, an `archive` prop, Template views named `term…`/`list…`, and the URLs `/category/…`, `/tag/…`, `/author/…`, `/2026/10`), so *Archive of type: Any type* and *Term archive* conditions match them.
New: **`?flx_debug=1`** — add it to any page address (as someone who can edit FlexiBuild templates) to see what FlexiBuild detects there (page type, entry, archive, Template views) and which site layout, header, footer and popups match or don't, and why.
New for developers: modifier `flexibuild:taxonomy_bases` (URL base → taxonomy).

## 2.4.9 — 2026-10-12
Fixed: **“not” rules in a template's Include list** were treated as one more way to match, so e.g. *is All singular* + *not Archive* + *not Search results* matched every category page (it isn't a search page). A page is now included when it matches **any “is” rule and none of the “not” rules**; an Include list with only “not” rules means “everywhere except …”. Exclude works as before. Applies to headers, footers, site layouts and popups; the editor explains it under *Include*.

## 2.4.8 — 2026-10-12
Fixed: **A header set to *Entire site* now shows on every page** — also on pages the Template draws itself, such as the shop, cart, checkout and blog. The Template keeps its page layout there and only its header (and footer) is swapped for the FlexiBuild one, by `frontend.js` (also after Inertia visits). Pages built with FlexiBuild inside the Template work the same way; Canvas/Blank pages and Site Layouts are drawn by FlexiBuild as before.
Changed: **Headers and footers each have their own setting** — “Where headers replace the Template's header” on the Headers screen and “Where footers replace the Template's footer” on the Footers screen (both also in Settings): *On every page* (default), *Only on pages built with FlexiBuild*, or *Only on Canvas pages and Site Layouts*. Changing one no longer changes the other. The screens explain the difference from a header's display conditions (which header a page gets).
Removed: “Replace the Template completely” (FlexiBuild drawing every page). Use a Site Layout set to *Entire site* for that. Sites that had it are moved to *On every page*.
New: If the Template's header or footer isn't found, enter its CSS selector in Settings → Headers & footers; Templates can mark them with `data-flx-swap="header"` / `"footer"`.
New for developers: settings `flexibuild_header_scope`, `flexibuild_footer_scope` (`swap` | `builder` | `canvas`), `flexibuild_swap_header`, `flexibuild_swap_footer`; modifiers `flexibuild:header_scope`, `flexibuild:footer_scope`, `flexibuild:swap_selectors`; page prop `flexibuild_swap`.

## 2.4.7 — 2026-10-12
Fixed: **Popups didn't show.** New popups were created switched off and without display conditions, and nothing said so. New popups are now active on the entire site (open after 3 seconds, once per visit); change that in the popup's Settings.
New: The editor's Settings panel warns when a header, footer, site layout or popup isn't showing on the site (switched off / no display conditions) with a one-click fix, and Save says so too.
New: **Preview on the site** for popups — opens the site with the popup shown (`?flx_popup={id}`, editors only; works for popups that are still switched off).
Fixed: Popups now also appear after moving between pages without a full reload (Inertia visits); they come in the `flexibuild_popups` page prop.

## 2.4.6 — 2026-10-12
Fixed: **Headers and footers didn't show on pages inside the Template.** They only replaced the Template's header on Canvas pages and Site Layouts unless *Template override* was on, so a header set to *Entire site* seemed to do nothing. New setting **Where headers & footers show** (on the Headers and Footers screens and in Settings): *On pages built with FlexiBuild* (new default), *On every page* (the old Template override), or *Only on Canvas pages and Site Layouts*.
New for developers: setting `flexibuild_header_scope` (`builder` | `everywhere` | `canvas`) and modifier `flexibuild:header_scope`.

## 2.4.5 — 2026-10-12
Fixed: **An element's own Design settings now always beat Global styles.** A heading's font size, weight, colour, line height or margin set in its Design tab could be overridden by Global styles → Typography (e.g. `.flx-doc h2`) and by FlexiBuild's base styles, because those rules were more specific. The order is now: Template → FlexiBuild defaults → Global styles → the element's Design settings → its custom CSS. Pages saved before are corrected when they are shown; re-saving isn't needed.

## 2.4.4 — 2026-10-12
New: **Arrow keys change sizes** — in any size field (font size, line height, padding, radius, width …) press ↑ / ↓ to raise or lower the number and keep its unit (16px → 17px). Shift steps by 10, Alt by 0.1; unit-less decimals such as line height and em/rem values step by 0.1, font weights by 100. An empty field starts from the value shown in grey.

## 2.4.3 — 2026-10-12
Fixed: **Background images** were shown at their original size from the top-left corner, so on most elements you only saw an empty corner of the picture (it looked like the image wasn't applied). An image now covers the element, centred and not tiled, unless you choose another Size, Position or Repeat. The menus say so: “Cover (default)”, “Center (default)”, “No repeat (default)”; Size adds *Original size*, *Full width* and *Full height*. Re-save a page to update designs made before.
Fixed: **Structure panel follows the canvas** — clicking an element on the page opens its parents in the Structure tree and scrolls its row into view.

## 2.4.2 — 2026-10-12
Fixed: The Global styles tabs stay in two rows of three even when the browser or a CDN still serves the old editor stylesheet (the layout is now also printed in the editor page itself).
New: The editor warns when the browser is using older FlexiBuild files than the site has (“press Ctrl+F5; if this stays, purge your CDN/page cache”).

## 2.4.1 — 2026-10-12
Fixed: Global styles — the six tabs (Colors, Typography, Fonts, Layout, Buttons, CSS) didn't fit the panel, so “CSS” was cut off. They now sit in two rows of three.

## 2.4.0 — 2026-10-12
New: **Edit with FlexiBuild in the front-end toolbar** — signed-in editors get an “Edit with FlexiBuild” link (or “Use FlexiBuild” on pages not built with it yet) next to *Edit Page* in the site's toolbar. With Pro, a menu on it lists the header, footer, site layout and popups used on that page.
New for developers: modifiers `flexibuild:toolbar:links` (`$links, $ctx`) and `flexibuild:toolbar:show`; the links are also in the `flexibuild_toolbar` page prop (`front:props`); `FlexiBuildRuntime.refreshToolbar()`.

## 2.3.0 — 2026-10-11
FlexiBuild now comes in two editions: Free and Pro.

New: **FlexiBuild Free and Pro** — Free has the elements and features other builders give away; a Pro license key (the FlexiBuild Pro add-on from the Marketplace) unlocks the theme builder (headers, footers, site layouts), global blocks, popups, forms, dynamic data, display conditions, custom fonts and the Pricing, Slider, Countdown, Menu, Site Logo, Search Form and dynamic elements. Without a valid key, Pro features stop working on the site; designs are kept.
New: PRO tags and an upgrade window in the editor; upgrade cards on Pro admin screens; edition shown in FlexiBuild → Settings.
Fixed: FlexiBuild admin tables and buttons were unstyled on BoholwebCMS (cells without padding, “Edit” as a bare highlighted link). The screens now have their own styles and use the CMS's `pm-*` classes.
Fixed: The page title was shown twice on FlexiBuild admin screens.
Changed: IP clean-up — product text no longer names other page builders; full third-party license texts ship in `THIRD-PARTY-LICENSES.md` and the bundle keeps the React/morphdom/Lucide license headers.
Improved: Canvas and Blank pages also keep all design CSS and font links in `<head>`.
New for developers: `flexibuild:pro`, `flexibuild:license_slug`, `flexibuild:pro_elements`, `flexibuild:pro_kinds`, `flexibuild:pro_url`, `flexibuild:license_url`; `FlexiBuild.isPro()` in JS.

## 2.2.0 — 2026-10-10
Updated for the latest BoholwebCMS 2.x core.

New: **Extension manifest** — ships `extension.json` (slug, version, `cms` 2.0–3.x, `php` >=8.2) and `icon.svg`, so the Extensions screen and the directory can check requirements before installing, activating and updating.
New: **Core revisions** — FlexiBuild designs (`_flx_*`) are part of every entry revision; *Compare & restore* shows the design's HTML and restores the whole design.
New: **Tools → Available Tools** has a *FlexiBuild Import & Export* card (`Panel::tool()`).
Changed: The FlexiBuild box beside the entry editor uses `Panel::editorPanel()` (falls back to `Panel::metaBox()` on older cores).
Changed: Widget areas are now **Content Blocks**: the *Widget Area* element is called **Block Area**, renders with `ContentBlock::render()` and lists areas from `content_blocks:areas`. Existing designs keep working.
Changed: The front page is read from Configuration → Reading (`home_shows`, `home_page`).
Improved: A page's design CSS, its popups' CSS and their Google Fonts go to `<head>` (`Asset::inlineStyle()` / `Asset::style()`) — no `<style>` inside `<body>`, so pages stay valid HTML.
Improved: Caches are cleared after a revision is restored and when BoholwebAI saves a FlexiBuild page (`boholwebai:flexibuild:saved`).
New for developers: header fields `Tags` and `Tested up to: 2.8`.

## 2.1.0 — 2026-10-07
New: **Upload custom fonts** — Global Styles → **Fonts**: upload WOFF2, WOFF, TTF or OTF files (one per weight/style),
  name the family, set each file's weight and style, preview it, and use it anywhere fonts are chosen (Typography,
  and every element's Design → Typography → Font, under “Uploaded fonts”). Fonts are served from your own site
  (`storage/app/public/flexibuild/fonts`) with `font-display: swap` and are never requested from Google Fonts.
Changed: Uploads are checked by extension *and* file signature, limited to 8 MB (`flexibuild:fonts:max_kb`), allowed types via
  `flexibuild:fonts:allowed_types`; event `flexibuild:fonts:uploaded`.

## 2.0.1 — 2026-10-06
Fixed: “Exit to dashboard” used a hard-coded `/admin/flexibuild` address. It now uses the CMS's own admin page URL
  (`Panel::pageUrl()`) and returns to the admin screen the editor was opened from (e.g. Headers, Pages).

## 2.0.0 — 2026-10-06
New: **Renamed Flexi Builder → FlexiBuild**: folder/slug `flexibuild`, hooks `flexibuild:*`, PHP class `FlexiBuild::`,
  namespace `FlexiBuild\`, JS `window.FlexiBuild`, shortcode `[flexibuild_block id="…"]`, admin pages `/admin/flexibuild*`,
  editor URLs `/flexibuild/edit/…`, settings `flexibuild_*`.
New: **Requires BoholwebCMS 2.0.** Moved to the new developer API (`Hook`, `Setting`, `Account`, `Panel`, `Content`,
  `Template`, `Extension`, `Asset`, `Shortcode`, `Widget`, `Navigation`, `Respond`, `Site`); no 1.x functions are used.
Changed: CMS hooks: `entry:content`, `entry:title`, `front:resolve`, `front:views`, `front:before_render`, `front:assets`,
  `front:head`, `front:footer`, `front:title`, `routes:register`, `cms:init`, `admin:menu`, `admin:ready`,
  `admin:entries:row_actions`; admin forms post to `Panel::url('form')` with a `handler` field (`admin:form:{handler}`).
Changed: Permissions: `html.unfiltered`, `entry.edit` (per entry), `entries.edit`, `templates.customize`, `settings.manage`.
Changed: Admin menus via `Panel::menu()` / `Panel::submenu()`, meta box via `Panel::metaBox()`, notices via `Panel::notice()`.
New: **Renamed FlexiBuild's own hooks** to the same style: `flexibuild_register_elements` → `flexibuild:elements:register`,
  `flexibuild_saved` → `flexibuild:saved`, `flexibuild_dynamic_token` → `flexibuild:token` … (full list in README).
Changed: Public PHP API is now the `FlexiBuild::` class (`FlexiBuild::element()`, `FlexiBuild::render()` …) instead of `flx_*()` functions.
Changed: Editor JS API: `FlexiBuild.Hook.on / trigger / modify / process` with `subject:event` names (was `hooks.addFilter` …).
Changed: Extension header uses `Website`, `Author Website`, `Translation Domain`, `Requires CMS: 2.0`.

## 1.0.3 — 2026-10-04
Changed: Pages in “Inside template” mode now span the full page width by default, so sections line up with the
  page instead of the template's narrow content column. New per-page setting **Content width: Full page
  width / Template width** (Settings panel). Filter: `flexibuild_full_width`.

## 1.0.2 — 2026-10-04
Fixed: the “FlexiBuild” meta box used WordPress' argument order for `add_meta_box()`. It now reads the
  CMS function's parameter names and passes id, title, screens, callback, context and priority by name,
  so it works with BoholwebCMS' `add_meta_box($id, $title, $screens, $callback, …)`.
Changed: Old error notices are cleared after updating.

## 1.0.1 — 2026-10-04
Fixed: 500 error on some installs when activating — the main file is now safe to load twice, and every hook the
  extension adds is wrapped so an error (e.g. a CMS function with a different signature) is logged to
  storage/logs/laravel.log and shown as an admin notice instead of breaking the admin.

## 1.0.0 — 2026-10-04
Changed: First release: visual editor with 48 elements, responsive & hover design controls, global styles,
  headers, footers, site layouts, global blocks, popups, forms with submissions, dynamic data,
  display conditions, revisions, library with 16 ready-made sections, PHP & JS extension APIs.
