/*!
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import '../css/front.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot, hydrateRoot } from 'react-dom/client';
import { createRuntime } from './shared/runtime';
import { waitFor } from './shared/registry';
import * as templateApi from './front/template-api';
import Template from './front/Template';

/*
 * Front-end runtime. Template bundles (content/templates/x/dist/template.js) and
 * extension scripts load after this file and register themselves:
 *   CMS.registerTemplate('aurora', { Layout, views: { index, single, page, '404': NotFound } })
 */
const CMS = createRuntime('front', {
    name: document.querySelector('meta[property="og:site_name"]')?.content,
    template: templateApi, // `import { Content, Menu } from '@boholwebcms/template'` in templates
    components: templateApi,
});

// The server sends a plain <title> (valid HTML); hand it to Inertia's head
// manager so page titles keep updating on navigation.
document.querySelectorAll('head > title:not([inertia])').forEach((t) => t.setAttribute('inertia', ''));

createInertiaApp({
    title: (title) => title,
    resolve: async (name) => {
        if (name === 'Front/Template' || name === 'Front/Theme') return Template;
        // Full-page components from extensions: Inertia::render('extension:shop/Cart') ('plugin:' still works)
        const page = name.match(/^(?:extension|plugin):(.+)$/);
        if (page) return waitFor(CMS.registries.adminPages, page[1]);
        throw new Error(`Unknown front-end page: ${name}`);
    },
    setup({ el, App, props }) {
        CMS.Hook.trigger('front:ready', props);
        if (!el.hasChildNodes()) {
            createRoot(el).render(<App {...props} />);
            return;
        }
        // Server-rendered (SSR): hydrate once the template bundles are registered, so the first browser
        // render matches the HTML. They normally already are (footer scripts run before this module).
        const stack = props.initialPage?.props?.template?.stack || [];
        Promise.all(stack.map((slug) => waitFor(CMS.registries.templates, slug, 3000)))
            .catch(() => {})
            .then(() => hydrateRoot(el, <App {...props} />));
    },
    progress: { color: '#6366f1', delay: 150 },
});
