# FlexiBuild documentation

FlexiBuild is a visual drag & drop page builder for BoholwebCMS. Design pages, headers, footers, site layouts, popups and forms right on the page — with live responsive editing, global styles, dynamic data and display conditions.

## Getting started

1. Go to **Extensions → Add Extension → Upload**, choose `flexibuild.zip` and click **Activate**.
2. Open **FlexiBuild → Pages**.
3. Type a page title, choose the content type and a layout mode, then click **Create & open builder** — or click **Edit with FlexiBuild** next to an existing page.
4. Add elements from the **Add** panel (drag them onto the page or click to insert), style them, and press **Save** (Ctrl+S).
5. Click **View** to see the page on your site.

You can also open the builder from:

- the **FlexiBuild** box beside the entry editor,
- the **Edit with FlexiBuild** row action in entry lists,
- the **Edit with FlexiBuild** link in the site toolbar while you browse your site.

## Page layout modes

Each page chooses how it sits in your site (editor → **Settings** → *Page layout*):

| Mode | What you get |
|---|---|
| **Inside template** | Your design replaces the page content; the Template keeps its header, footer and sidebar. *Content width*: **Full page width** (sections can span the whole screen) or **Template width** (stays in the Template's content column). |
| **Canvas** | A full-width page with your FlexiBuild header and footer. |
| **Blank** | Nothing but your design — for landing pages. |

## The editor

| Area | What it does |
|---|---|
| **Add** | All elements, searchable. Drag onto the page or click to add after the selected element. |
| **Structure** | The page as a tree. Drag to reorder, right-click for more. Clicking an element on the page opens and scrolls to it here. |
| **Library** | Ready-made sections (hero, features, pricing, FAQ, contact …), your saved sections and global blocks. |
| **Global styles** | Colours, typography, fonts, layout, buttons and CSS used by every design. |
| **Settings** | Page layout mode, display conditions, header/popup behaviour, preview entry, import / export JSON. |
| **Revisions** | The last 30 saves — preview and restore. |
| **Devices** | Desktop, Tablet (≤1024px) and Mobile (≤767px). Every Design value can differ per device; empty values inherit. |

Select an element to edit it in the right panel:

- **Content** — text, images, links, items and options.
- **Design** — at the top, **Width**, **Height**, **Max width** and **Align** for the element (on an Image they size the picture); below, layout (flex / grid), size, spacing, typography, background (colour, gradient, image, overlay, blur), borders, effects and position — for the element and its parts (e.g. a button's icon), in **Normal** and **Hover** states.
- On **Button**, **Button Group**, **Menu**, **Site Logo** and **Search Form**, text and colour settings on the whole element style the button, links or text inside it; pick a part in the dropdown to style it separately.
- **Advanced** — CSS ID and classes, hide on devices, animations (**entrance**: once when it scrolls into view; **hover**; **loop**: repeats forever; **scroll effect**: parallax, fade, zoom, rotate, slide, blur), display conditions, HTML attributes, custom CSS (`%%SELECTOR%%` is the element).

**Tips**

- Drag any element on the page to move it (or use the ⠿ handle on its toolbar, or drag rows in Structure). Double-click any text on the page to edit it in place.
- In size fields, type the number and pick the unit (px, %, em, rem, vw, vh) from the dropdown beside it; Margin, Padding and Border width have one unit dropdown for all four sides. **↑ / ↓** change the number (Shift steps by 10, Alt by 0.1). `auto` and `calc(…)` can be typed too.
- Keyboard: **Ctrl+S** save, **Ctrl+Z / Ctrl+Shift+Z** undo / redo, **Ctrl+D** duplicate, **Ctrl+C / Ctrl+V** copy / paste (also between pages), **Del** delete, **Esc** deselect.
- Unsaved changes are backed up in your browser and offered back after a crash or an expired session.

## Elements

| Group | Elements |
|---|---|
| Layout | Section, Div (also a link box), Columns (11 presets) / Column, Spacer, Divider |
| Basic | Heading, Text, Button, Button Group, Image, Icon, Icon Box, Icon List, Social Icons, Star Rating, Alert, Testimonial, Pricing Table *(Pro)* |
| Media | Video (YouTube, Vimeo, file, cover image), Gallery with lightbox, Google Map, Basic Slider, Advanced Slider *(Pro)* |
| Interactive | Tabs, Accordion (FAQ schema), Counter, Progress Bar, Slider / Carousel *(Pro)*, Countdown *(Pro)* |
| Forms | Form *(Pro)* — 12 field types, validation, spam protection, email notification, stored submissions, redirect |
| Site | Menu, Site Logo, Search Form, Global Block *(Pro)*, Block Area (free) |
| Dynamic | Entry List (free); *(Pro)* Entry Title, Entry Content, Featured Image, Entry Excerpt, Entry Meta, Entry Terms, Archive Title, Breadcrumbs, Author Box, Adjacent Entries, and the loop builders Entry Loop, Term Loop, Repeater Field, Flexible Content |
| Advanced | Code / HTML, Shortcode |

### Loop builders *(Pro)*

| Element | Repeats its elements for | Tokens |
|---|---|---|
| Entry Loop | each entry of a query, the current archive or related entries | `{{entry.*}}`, `{{loop.index}}` |
| Term Loop | each term: all terms of a taxonomy, the entry's terms, or child terms of the current category | `{{term.name}}`, `url`, `slug`, `count`, `description`, `image`, `meta.KEY` |
| Repeater Field | each row of an EntryField repeater (entry, options page, or the current row when nested) | `{{row.SUBFIELD}}`, `{{row.SUBFIELD.url}}`, `{{row.index}}`, `{{row.parent.SUBFIELD}}` |
| Flexible Content | each row of a flexible content field, with the **Layout** whose name matches the row's layout | `{{row.SUBFIELD}}`, `{{row.layout}}` |

Design the first item; the others follow. Loops can be nested (a Repeater Field inside a Term Loop or another
repeater, with *Read it from: the current row*).

### Sliders

- **Basic Slider** (free, Media): a list of slides, each with an image, title, text and one button. Height for desktop,
  tablet and mobile, text position, image overlay, arrows, dots, autoplay and loop.
- **Advanced Slider** *(Pro, Media)*: full-width hero slides with **fade, slide (horizontal or vertical), zoom in,
  zoom out and flip** transitions, **Ken Burns** slow zoom, **video backgrounds**, a small title, title, text and **two
  buttons** per slide, per-slide overlay and text position (9 positions), **animated text** (fade up, fade, slide, zoom,
  blur), full-screen height, autoplay with **pause on hover** and a **progress bar**, pagination as dots, lines or
  numbers, a **2 / 5 counter**, **thumbnails**, **keyboard** arrows and **swipe/drag**, and a link on the whole slide.
  *Slide shown in the editor* picks which slide you see while editing.
- **Slider / Carousel** *(Pro, Interactive)*: each slide is a container you fill with any elements; several slides per
  view for carousels.

**Section width:** select a Section → **Content → Content width**: *Boxed* (the container width from Global styles), *Wide* (1600px) or *Full* (edge to edge).

## Global styles

**FlexiBuild → Global Styles** or the palette icon in the editor.

- **Colors** — your palette, used everywhere as `var(--flx-color-primary)` etc.
- **Typography** — body and heading fonts, base size, line height, heading sizes (desktop and mobile).
- **Fonts** *(Pro)* — upload WOFF2, WOFF, TTF or OTF files; they appear under *Uploaded fonts* in every font picker.
- **Layout** — container width, gutter, gap, section spacing.
- **Buttons** — radius, sizes and colours of primary and secondary buttons.
- **CSS** — site-wide custom CSS.

**Which style wins** (lowest to highest): the Template → FlexiBuild defaults → Global styles → the element's Design settings → its custom CSS.

## Theme builder (Pro)

### Headers and footers

1. **FlexiBuild → Headers → Add new header**, design it, then open **Settings** in the editor.
2. Make sure **Active on the site** is on, and under **Display conditions → Include** choose where it shows (e.g. *Entire site*).
3. Headers can be **sticky**, **overlay** (transparent over the first section), **shrink** and **hide when scrolling down**.

**Where headers replace the Template's header** (on the Headers screen; footers have their own setting on the Footers screen):

- **On every page** (default) — pages the Template draws (shop, cart, blog …) keep their layout; only the header is swapped.
- **Only on pages built with FlexiBuild**.
- **Only on Canvas pages and Site Layouts**.

If the Template's header or footer isn't found, enter its CSS selector in **FlexiBuild → Settings**.

### Site layouts

Designs for single entries, archives, search results and the 404 page. Build them with *Entry Title*, *Entry Content*, *Featured Image*, *Entry Meta* and *Entry Loop (current page)*, and choose where they apply with display conditions — e.g. **is → Archive of type → Any type** for all category, tag and blog archives.

### Global blocks

Reusable designs placed with the *Global Block* element or the shortcode `[flexibuild_block id="12"]`. Edit once — every page updates.

## Popups (Pro)

1. **FlexiBuild → Popups → Add new popup.** New popups are active on the entire site, open after 3 seconds, once per visit.
2. In the editor's **Settings**: trigger (page load, delay, scroll %, exit intent, inactivity, click on a button or any CSS selector), frequency (every time, once per visit, every X days, once ever), position, width, overlay and animation.
3. Click **Preview on the site** to see it immediately.

Open a popup from any button (*Action → Open popup*) or link to `#flx-popup-ID`.

## Forms (Pro)

Add a **Form** element, set its fields, email notification, success message and redirect. Submissions are stored in **FlexiBuild → Forms**, where you can view, delete and export them as CSV. Spam protection (honeypot and minimum fill time) and rate limiting are built in.

## Dynamic data (Pro)

Every text, link, image, date and rich-text field has the **database** button. Pick a source and the field becomes a chip that shows where the value comes from. On the chip:

- **Fallback** — shown when the value is empty,
- **⇄** — choose another source,
- **×** — go back to typing.

To mix text and data, type tokens into the text: `From ₱{{entry.meta.price}}`.

| Source | Examples |
|---|---|
| Entry | `{{entry.title}}`, `{{entry.url}}`, `{{entry.excerpt:20}}`, `{{entry.date:F j, Y}}`, `{{entry.author}}`, `{{entry.featured_image}}`, `{{entry.terms.category}}` |
| Entry Fields | `{{entryfield.subtitle}}`, `{{entryfield.hero.url}}`, `{{entryfield.cta.title}}`, options pages `{{entryfield.option.phone}}` |
| Custom fields | `{{entry.meta.price}}` |
| Site & more | `{{site.title}}`, `{{archive.title}}`, `{{search}}`, `{{user.name}}`, `{{date.year}}`, `{{request.param.ref}}` |

Add a fallback inside a token with `|`: `{{entry.meta.price|Ask us}}`.

## Display conditions

Used by headers, footers, site layouts and popups (Settings → Display conditions) and by single elements (Advanced → Display conditions, Pro).

- **Include** — the page must match any **is** rule and none of the **not** rules. A list with only **not** rules means "everywhere except …".
- **Exclude** — pages that match are never used.
- **Priority** — when several match, the most specific wins; ties go to the lowest number.

Conditions: entire site, front page, blog, all singular, single of type, specific entries, children of, entry meta, archive of type, term archive, search, 404, logged in / out, user role, URL path, query parameter, referrer, day of week, time of day, date range.

**Not applying?** Open the page with `?flx_debug=1` at the end of its address (while signed in). A panel shows what FlexiBuild detects on that page and which layouts, headers, footers and popups match.

## Settings

**FlexiBuild → Settings**

- **Edition** — Free or Pro, with a link to enter your license key.
- **Use FlexiBuild for** — the content types that can be built with FlexiBuild.
- **Headers / Footers** — where they replace the Template's, plus the Template's header/footer CSS selectors.
- **Blog / entries page** — the page that lists your latest entries (News, Blog …). FlexiBuild treats it as an archive, so Site Layouts set to *Archive of type* or *Blog / entries index* apply there. *Automatic* reads Configuration → Reading.
- **Google Fonts** — load the Google fonts chosen in the builder.
- **Shortcodes** — run shortcodes inside builder text.

**Import & Export** moves all templates (headers, footers, layouts, blocks, popups, sections) and global styles between sites as one JSON file. Imported items are added switched off so you can review them first.

## Free and Pro

| | Free | Pro |
|---|---|---|
| Elements | Layout, basic, media and interactive elements, Code, Shortcode, Block Area | + Pricing Table, Advanced Slider, Slider / Carousel, Countdown, Form, Menu, Site Logo, Search Form, Global Block and all dynamic elements |
| Editor | Responsive editing, styling, custom CSS, animations, revisions, library, saved sections, global colours and fonts, all page modes, import / export | + display conditions on elements, dynamic data, custom font uploads |
| Theme builder | — | Headers, Footers, Site Layouts, Global Blocks, Popups, Form submissions |

Pro needs the **FlexiBuild Pro** extension with a valid license key: buy it on the Marketplace, then **Extensions → Add New Extension → I have a license key**. Without a valid key, Pro features stop working on the site; your designs are kept and return when a key is active.

## Troubleshooting

**The editor looks old or a fix doesn't show.** Press Ctrl+F5 in the editor. If the editor warns about old files, purge your CDN or page cache.

**My header, footer, layout or popup doesn't show.** In the editor's Settings check that **Active on the site** is on and that it has an **Include** condition. Then use `?flx_debug=1` on the page.

**A background image doesn't show on an empty Div.** Give the Div a height (Design → Size → Min height) — an empty element has no height on the site.

**The design is narrower than the screen.** Select the Section → Content width → *Full*, and for Inside-template pages set Settings → Content width → *Full page width*. A Full section only fills its parent: if it sits inside another Section or Div (check Structure), drag it to the top level or click **Move to top level** in its settings.

**"Edit with FlexiBuild" is missing from the site toolbar.** Sign in as a user who can edit content and reload. It sits next to *Edit Page*; on Canvas and Blank pages use the floating **F** button instead.

## For developers

FlexiBuild has a full PHP and JavaScript API — custom elements (`FlexiBuild::element()`), hooks for rendering, saving, conditions, tokens, forms and the admin (`flexibuild:*`), and `window.FlexiBuild` in the editor. See the **Developers** tab of this page for the complete reference.
