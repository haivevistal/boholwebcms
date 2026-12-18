# Boholweb MCP

Connect a BoholwebCMS site to Claude as a connector. Then ask Claude to build pages, change the design, or find and fix a problem in an extension. Needs BoholwebCMS 2.21.1 or newer and PHP 8.2 or newer. MIT License, © 2026 BoholwebWP.

## Connect

1. Activate the extension and open **Configuration → Boholweb MCP**. The connection check should show three times *Ready*.
2. In Claude: **Settings → Connectors → Add custom connector**. Paste `https://your-site.com/mcp`. No client ID or secret.
3. Choose **Connect**, sign in to your site and choose the access.

Claude Code: `claude mcp add --transport http my-site https://your-site.com/mcp`

| Access | What it adds |
|---|---|
| Look only | Read content, media, menus, design options and settings |
| Build the site | Create and change content, media, menus, blocks, design, settings, FlexiBuild pages |
| Build the site and fix code | Read and change extension and template code, read errors, open admin screens, install, update and switch extensions, make new templates |

**Fix code is locked by default.** It also needs this line in the site's `.env` file on the server: `BOHOLWEB_MCP_CODE=true`. Then choose it under *Limits* on the Boholweb MCP screen.

With BoholwebAI turned on, the connected app also gets BoholwebAI's own tools (marked *(BoholwebAI)*): pages it keeps track of, menu and widget plans, the front page, site audits and new templates.

An app acts as the person who connected it and never gets more than that person's role allows. The permission `mcp.connect` (Users → Roles) decides who may connect apps; administrators have it.

## What the tools don't do

Changing who can register or which role they get, the email server or the site address; deleting an extension; reading user lists, passwords or keys; running SQL; changing this extension itself.

This is a firm limit for *Look only* and *Build the site*. With *fix code*, Claude writes PHP that runs on the server, and PHP can do anything: give that access only where you would give someone FTP access.

## When code is changed

1. All edits are checked first (paths, PHP syntax, JSON). One mistake and nothing is written.
2. The old text goes into the file history; once a day per extension a full copy too.
3. The home page, the dashboard and any pages Claude names are opened. If the change broke them, every file is put back and Claude gets the error.

If the server can't open its own address, step 3 can't run and Claude is told so.

## If it doesn't connect

- **Sign-in can't be found:** the web server answers `/.well-known/` itself (usual on CloudPanel). Press **Make the file** on the Boholweb MCP screen.
- **Firewall or Cloudflare:** let `160.79.104.0/21` (Claude) reach `/mcp`, `/boholweb-mcp/*` and `/.well-known/oauth-*` without a bot check. Code in a request can look like an attack to a firewall.
- The site must be public and use https.

## For developers

```php
Hook::modify('boholweb-mcp:tools', fn (array $tools) => [...$tools, new \BoholwebMcp\Tool(
    'list_bookings', 'List bookings', 'Latest bookings with guest, date and status.',
    ['limit' => ['type' => 'integer', 'default' => 20, 'maximum' => 100]],
    fn (array $in) => Bookings::latest($in['limit']),
    level: 'read', // read | build | code; add changes: true when it changes something
)]);
```

Check permissions in the handler with `\BoholwebMcp\Server::need('shop.manage')`; refuse with `\BoholwebMcp\ToolError`.

Modifiers: `boholweb-mcp:tools` (`$tools, $connection`), `boholweb-mcp:instructions` (`$text, $access`), `boholweb-mcp:redirects` (addresses a sign-in may be sent to, for other apps), `boholweb-mcp:protected_setting` (`$bool, $name`). Events: `boholweb-mcp:approved` (`$connectionId, $access, $user`), `boholweb-mcp:tool_used` (`$name, $input, $ok, $connection`).

Sign-in: OAuth 2.1 code flow with PKCE (S256), dynamic client registration, access tokens for 1 hour, refresh tokens for 60 days that change on every use. Only keyed hashes are stored.
