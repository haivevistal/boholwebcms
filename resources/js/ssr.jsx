/*!
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

/*
 * Server-side rendering (SSR) of the public site, so search engines and AI crawlers get the page text in the
 * HTML. Built into bootstrap/ssr/ssr.mjs by `npm run build` and started with `php artisan inertia:start-ssr`
 * (keep it running with Supervisor, pm2 or systemd). Laravel only sends front-end pages here
 * (App\Cms\Frontend\SsrGateway); the admin is always rendered in the browser.
 *
 * Template bundles (content/templates/x/dist/template.js) are browser scripts that register themselves on
 * window.CMS. The server loads the same files (Laravel sends their paths under page._ssr) and runs them with a
 * small `window` that only has CMS on it, so a template renders here exactly as it does in the browser.
 * If anything fails, the server answers with no body and Laravel sends the page as before (browser-rendered).
 */

import fs from 'node:fs';
import http from 'node:http';
import vm from 'node:vm';
import { createInertiaApp } from '@inertiajs/react';
import { renderToString } from 'react-dom/server';
import { createRuntime } from './shared/runtime';
import { setI18nData } from './shared/i18n';
import * as templateApi from './front/template-api';
import Template from './front/Template';

const CMS = createRuntime('front', {
    template: templateApi,
    components: templateApi,
    ssr: true,
});

/* ------------------------------------------------------------ template bundles */

// A stand-in `window` for template bundles: CMS, React and `location` (set for each page, so templates can
// read window.location.pathname / origin while rendering, e.g. to mark the active menu item). No DOM.
const sandboxWindow = { CMS, React: CMS.React, __cmsPendingTemplates: [], location: new URL('http://localhost/') };

/** The page's address as a read-only Location-like object (href, origin, pathname, search, hash, host …). */
function pageLocation(page) {
    let url;
    try {
        url = new URL(page.url || '/', page.props?.site?.url || 'http://localhost/');
    } catch {
        url = new URL('http://localhost/');
    }
    const { href, origin, protocol, host, hostname, port, pathname, search, hash } = url;
    return Object.freeze({ href, origin, protocol, host, hostname, port, pathname, search, hash, toString: () => href });
}
const loaded = new Map(); // file => mtime

function loadScript({ slug, file }) {
    if (typeof file !== 'string' || !/\.m?js$/.test(file)) return;
    let mtime;
    try {
        mtime = fs.statSync(file).mtimeMs;
    } catch {
        return;
    }
    if (loaded.get(file) === mtime && CMS.registries.templates.has(slug)) return;
    const code = fs.readFileSync(file, 'utf8');
    const run = vm.runInThisContext(`(function (window, CMS, self) {${code}\n})`, { filename: file });
    run.call(sandboxWindow, sandboxWindow, CMS, sandboxWindow);
    loaded.set(file, mtime);
}

/* ------------------------------------------------------------------- render */

// <title> and the meta description are already printed by Laravel (with the SEO extension's values), so the
// copies from <DocumentHead> are left out to avoid duplicate tags. Anything else a template puts in <Head> stays.
const keepHeadTag = (tag) => !/^<title[\s>]/i.test(tag) && !/\binertia="description"/.test(tag);

async function render(page) {
    const { _ssr: ssr = {}, ...clean } = page || {};
    for (const script of ssr.scripts || []) {
        try {
            loadScript(script);
        } catch (e) {
            console.error(`[SSR] could not load ${script?.file}:`, e?.message || e);
        }
    }

    CMS.name = clean.props?.site?.name;
    const location = pageLocation(clean);

    const result = await createInertiaApp({
        page: clean,
        title: (title) => title,
        resolve: async (name) => {
            if (name === 'Front/Template' || name === 'Front/Theme') return Template;
            throw new Error(`SSR renders the front-end template only, not ${name}`);
        },
        setup: ({ App, props }) => <App {...props} />,
        // Runs synchronously with renderToString, so concurrent requests can't swap the language or location in between.
        render: (element) => {
            setI18nData(ssr.i18n);
            sandboxWindow.location = location;
            return renderToString(element);
        },
    });

    return { head: (result.head || []).filter(keepHeadTag), body: result.body };
}

/* ------------------------------------------------------------------- server */

// Like @inertiajs/react/server, but listening on 127.0.0.1 only (the default would accept requests from the
// internet on a server without a firewall rule for the port).
const port = Number(process.env.INERTIA_SSR_PORT || 13714);
const host = process.env.INERTIA_SSR_HOST || '127.0.0.1';
const MAX_BODY = 16 * 1024 * 1024;

const readBody = (req) =>
    new Promise((resolve, reject) => {
        let data = '';
        req.setEncoding('utf8');
        req.on('data', (chunk) => {
            data += chunk;
            if (data.length > MAX_BODY) reject(new Error('Request too large'));
        });
        req.on('end', () => resolve(data));
        req.on('error', reject);
    });

http.createServer(async (req, res) => {
    const send = (status, body) => {
        res.writeHead(status, { 'Content-Type': 'application/json', Server: 'BoholwebCMS SSR' });
        res.end(JSON.stringify(body));
    };
    try {
        if (req.url === '/health') return send(200, { status: 'OK', timestamp: Date.now() });
        if (req.url === '/shutdown') {
            send(200, { status: 'OK' });
            return process.exit(0);
        }
        if (req.url === '/render' && req.method === 'POST') return send(200, await render(JSON.parse(await readBody(req))));
        return send(404, { status: 'NOT_FOUND' });
    } catch (e) {
        console.error('[SSR] render failed:', e?.stack || e);
        return send(500, { error: 'SSR failed' });
    }
}).listen(port, host, () => console.log(`BoholwebCMS SSR server listening on http://${host}:${port}`));
