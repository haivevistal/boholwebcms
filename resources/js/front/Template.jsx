/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { useEffect, useMemo, useState } from 'react';
import { useRegistry } from '../shared/registry';
import { getCMS } from '../shared/runtime';
import { Comments, Content, CookieNotice, DocumentHead, Flash, Menu, Pagination, PasswordForm, SearchForm, SmartLink, TemplateContext, Toolbar, layoutVars } from './template-api';
import { __ } from '../shared/i18n';

/**
 * The single Inertia page for the whole front end. It merges the active
 * template's view map (parent → child), then picks the first view in the
 * server-provided hierarchy (e.g. ["single-product", "single", "singular", "index"]).
 * Views registered by extensions (CMS.registerView) are used when the
 * template lacks them.
 */
export default function Template(props) {
    const CMS = getCMS();
    const designs = useRegistry(CMS.registries.templates);
    const extensionViews = useRegistry(CMS.registries.views);
    const [preview, setPreview] = useState(null);
    const [gaveUp, setGaveUp] = useState(false);

    const stack = props.template.stack;
    const missing = stack.filter((slug) => !designs[slug]);

    useEffect(() => {
        if (!missing.length) return;
        const t = setTimeout(() => setGaveUp(true), 2500);
        return () => clearTimeout(t);
    }, [missing.length]);

    // Live Customizer preview (postMessage from /admin/customize).
    useEffect(() => {
        if (!props.customizePreview || window.parent === window) return;
        const onMessage = (e) => {
            if (e.origin === window.location.origin && e.data?.type === 'cms:customize') setPreview(e.data);
        };
        window.addEventListener('message', onMessage);
        window.parent.postMessage({ type: 'cms:customize-ready' }, window.location.origin);
        return () => window.removeEventListener('message', onMessage);
    }, [props.customizePreview]);

    const ctx = useMemo(() => CMS.Hook.process('template:props', withPreview(props, preview)), [props, preview]); // eslint-disable-line react-hooks/exhaustive-deps

    useEffect(() => {
        CMS.Hook.trigger('template:rendered', ctx);
    }, [ctx]); // eslint-disable-line react-hooks/exhaustive-deps

    // Accent colour & custom CSS from the customizer preview.
    useEffect(() => {
        if (!preview) return;
        let el = document.getElementById('cms-preview-css');
        if (!el) {
            el = document.createElement('style');
            el.id = 'cms-preview-css';
            document.head.appendChild(el);
        }
        const layout = ctx.template.layout;
        const vars = Object.entries(layoutVars(layout)).map(([k, v]) => `${k}:${v}`).join(';');
        el.textContent = (vars ? `:root{${vars}}\n` : '') + (preview.settings?.custom_css || '');
    }, [preview]); // eslint-disable-line react-hooks/exhaustive-deps

    if (missing.length && !gaveUp) return null;

    const merged = stack.reduce(
        (acc, slug) => {
            const def = designs[slug];
            if (!def) return acc;
            return { views: { ...acc.views, ...(def.views || {}) }, Layout: def.Layout || acc.Layout };
        },
        { views: {}, Layout: null },
    );

    const views = CMS.Hook.process('template:views', merged.views, ctx);
    const name = ctx.view.templates.find((t) => views[t]) ?? ctx.view.templates.find((t) => extensionViews[t]);
    const View = (name && (views[name] || extensionViews[name])) || FallbackView;
    const Layout = merged.Layout;

    const value = { ...ctx, viewName: name || 'fallback' };

    return (
        <TemplateContext.Provider value={value}>
            <DocumentHead />
            <Toolbar />
            {Layout ? (
                <Layout {...value}>
                    <View {...value} />
                </Layout>
            ) : (
                <View {...value} />
            )}
            <Flash />
            <CookieNotice />
        </TemplateContext.Provider>
    );
}

function withPreview(props, preview) {
    if (!preview) return props;
    const info = props.template;
    const settings = { ...info.settings, ...(preview.settings || {}) };
    const o = preview.options || {};
    const site = { ...props.site };
    if (o.site_title !== undefined) site.name = o.site_title;
    if (o.site_tagline !== undefined) site.description = o.site_tagline;
    if (settings.display_header_text !== undefined) site.show_title = !!settings.display_header_text;
    if (preview.settings && 'custom_logo' in preview.settings) {
        const url = preview.media?.[preview.settings.custom_logo];
        site.logo = preview.settings.custom_logo && url ? { url, alt: site.name } : null;
    }
    const media = { ...(info.media || {}), ...(preview.media || {}) };
    // Site Designer → Layout: the layout_* controls, applied live.
    let layout = info.layout ?? null;
    if (layout) {
        layout = { ...layout };
        for (const key of ['width', 'header', 'footer', 'content', 'content_width']) {
            const v = settings[`layout_${key}`];
            if (v === undefined || v === null || v === '') continue;
            layout[key] = key === 'width' || key === 'content_width' ? Math.max(320, Math.min(3840, Number(v) || layout[key])) : v;
        }
    }
    return { ...props, site, template: { ...info, settings, media, layout } };
}

/**
 * Used when the template bundle is missing (not built yet) or implements no
 * matching view — keeps the site readable.
 */
function FallbackView(ctx) {
    const { site, view } = ctx;
    const entries = view.entries || [];
    return (
        <div className="cms-template-missing">
            <header style={{ display: 'flex', flexWrap: 'wrap', alignItems: 'center', justifyContent: 'space-between', gap: 16, borderBottom: '1px solid #e2e8f0', paddingBottom: 16 }}>
                <div>
                    <SmartLink href={site.url} style={{ fontSize: 24, fontWeight: 700, color: 'inherit', textDecoration: 'none' }}>
                        {site.name}
                    </SmartLink>
                    <div style={{ opacity: 0.7 }}>{site.description}</div>
                </div>
                <nav>
                    <Menu location="primary" className="fallback-menu" />
                </nav>
            </header>
            <p className="cms-notice" style={{ marginTop: 16 }}>
                {__("The active template’s bundle isn’t loaded (or has no view for")} <code>{view.templates[0]}</code>{__("). Run")} <code>npm run build:templates</code>.
            </p>
            <main style={{ marginTop: 24 }}>
                {view.kind === '404' ? (
                    <>
                        <h1>{__("Page not found")}</h1>
                        <SearchForm />
                    </>
                ) : view.entry ? (
                    <article>
                        <h1>{view.entry.title}</h1>
                        {view.entry.password_required ? <PasswordForm entry={view.entry} /> : <Content html={view.entry.content} />}
                        <Comments />
                    </article>
                ) : (
                    <>
                        <h1>{view.title}</h1>
                        {entries.map((p) => (
                            <article key={p.id} style={{ margin: '24px 0' }}>
                                <h2>
                                    <SmartLink href={p.permalink}>{p.title}</SmartLink>
                                </h2>
                                <small>{p.date_formatted}</small>
                                <p>{p.excerpt}</p>
                            </article>
                        ))}
                        <Pagination pagination={view.pagination} />
                    </>
                )}
            </main>
        </div>
    );
}
