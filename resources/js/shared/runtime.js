/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import * as React from 'react';
import * as ReactDOMClient from 'react-dom/client';
import * as jsxRuntime from 'react/jsx-runtime';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import axios from 'axios';
import { createHooks } from './hooks';
import { createRegistry, useRegistry, waitFor } from './registry';
import i18n from './i18n';

/**
 * window.CMS — the public JavaScript API shared by the admin and the front end.
 *
 * Template bundles and extension scripts don't bundle React; they use the
 * copies exposed here (the template-kit maps `react`, `react/jsx-runtime`,
 * `@inertiajs/react` and `@boholwebcms/template` to these globals).
 */

/** True while rendering on the server (SSR): there is no window or document. */
export const isServer = typeof window === 'undefined';

/** The global object the runtime lives on: window in the browser, globalThis during SSR. */
const host = () => (typeof window !== 'undefined' ? window : globalThis);

/** window.CMS in the browser, the SSR runtime on the server. */
export function getCMS() {
    return host().CMS;
}

export function createRuntime(context, extra = {}) {
    const g = host();
    if (g.CMS?.__ready) return g.CMS;

    const templates = createRegistry(); // designs: slug => { Layout, views }
    const views = createRegistry(); // single views provided by extensions
    const adminComponents = createRegistry();
    const adminPages = createRegistry();
    const fields = createRegistry();
    const csrf = () => (typeof document !== 'undefined' ? document.querySelector('meta[name="csrf-token"]')?.content : undefined);

    const registerDesign = (slug, definition) => {
        const def = definition?.default ?? definition;
        return templates.set(slug, { ...def, views: { ...(def?.views || {}) } });
    };

    const CMS = {
        __ready: true,
        context, // "admin" | "front"
        React,
        ReactDOM: ReactDOMClient,
        jsxRuntime,
        Inertia: { Head, Link, router, useForm, usePage },
        axios,
        /** Events and modifiers: CMS.Hook.on / trigger / modify / process */
        Hook: createHooks(),
        /** Translations: CMS.i18n.__('Text', 'my-domain'), plural(), context(), format() */
        i18n,

        // --- registries -------------------------------------------------
        registries: { templates, views, adminComponents, adminPages, fields },
        useRegistry,
        waitFor,

        /** Templates (designs): CMS.registerTemplate('aurora', { Layout, views: { index, single, page, ... } }) */
        registerTemplate: (slug, definition) => registerDesign(slug, definition),
        /** Extensions can ship front-end views, used when the template lacks them: CMS.registerView('single-product', Comp) */
        registerView: (name, Component) => views.set(name, Component),
        /** Admin page bodies returned as ['component' => 'vendor/Name'] or dashboard cards */
        registerAdminComponent: (name, Component) => adminComponents.set(name, Component),
        /** Full Inertia pages rendered by extension controllers: Inertia::render('extension:vendor/Page') */
        registerAdminPage: (name, Component) => adminPages.set(name, Component),
        /** Custom field types for settings pages, editor panels and the customizer */
        registerField: (type, Component) => fields.set(type, Component),

        // --- AJAX helpers -------------------------------------------------
        /** POST /cms-ajax — triggers the "ajax:{handler}" (signed in) or "ajax:guest:{handler}" event */
        ajax: (handler, data = {}) =>
            axios.post('/cms-ajax', { ...data, handler }, { headers: { 'X-CSRF-TOKEN': csrf() } }).then((r) => r.data),
        /** POST /admin/ajax — triggers the "admin:ajax:{handler}" event */
        adminAjax: (handler, data = {}) =>
            axios.post('/admin/ajax', { ...data, handler }, { headers: { 'X-CSRF-TOKEN': csrf() } }).then((r) => r.data),

        components: {},
        ...extra,
    };

    // Flush registrations queued before the runtime existed.
    for (const [slug, def] of g.__cmsPendingTemplates || []) CMS.registerTemplate(slug, def);

    g.CMS = CMS;
    g.React ??= React;
    return CMS;
}
