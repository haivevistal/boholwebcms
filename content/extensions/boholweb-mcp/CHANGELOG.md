# Changelog

## 1.1.1 — 2026-12-31

Fixed: the **Connect** link on the Extensions screen showed as "[object Object]".
Fixed: reading a page for Claude also works on BoholwebCMS 2.24.2 and newer, which writes the page data more compactly.

## 1.1.0 — 2026-12-18

Security: **"Build the site and fix code" is locked until the server allows it.** It lets an app write PHP that runs on the server, so besides choosing it on the Boholweb MCP screen, add `BOHOLWEB_MCP_CODE=true` to the site's `.env` file. Without that line apps get at most "Build the site", and apps already approved for code access are limited to it. The site's limit now starts at "Build the site".
New: **BoholwebAI's tools through the connector.** Everything the BoholwebAI chat can do — make and update its pages, plan menus and widgets, set the front page, site audits, and tools that extensions add to BoholwebAI — is offered to the connected app too, with BoholwebAI's own rules and the same access levels.
Improved: **One page converter.** On BoholwebCMS 2.24 or newer, pages built from HTML use the core's converter, so pages from the BoholwebAI chat and from a connected Claude come out the same.
Improved: **Make the file** (for servers that answer /.well-known/ themselves, like CloudPanel) also writes the sign-in resource documents, for apps that look there before asking the connector.
New for developers: modifier `boholweb-mcp:ai_tool_level` ($level, $name).

## 1.0.0 — 2026-12-18

First release.

New: **Connect Claude to your site.** Add the connector address in Claude, sign in, and choose what it may do: look only, build the site, or build the site and fix code.
New: **Build by asking.** Pages, entries, media, menus, content blocks, design options, settings, and FlexiBuild pages the owner can keep editing.
New: **Fix extensions and templates by asking.** Claude reads the errors, finds the cause and changes the code. The site is opened after every change, and everything is put back if the change broke it.
New: Connected apps, limits, a pause switch and a 90-day list of changes in Configuration → Boholweb MCP.
New for developers: add tools with the `boholweb-mcp:tools` modifier.
