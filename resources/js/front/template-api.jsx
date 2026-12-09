/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { createContext, useContext, useEffect, useState } from 'react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import HtmlContent from '../shared/HtmlContent';
import { getCMS } from '../shared/runtime';
import { __, plural, format, getLocale } from '../shared/i18n';

/*
 * `@boholwebcms/template` — helpers every template can import (the template-kit maps the
 * import to window.CMS.template). Using them keeps templates small and makes
 * extensions & core features (comments, menus, regions, admin bar) work in
 * every template automatically.
 */

export const TemplateContext = createContext(null);

/** All template props: site, template (slug, settings, …), view, viewName, menus, regions, comments, ... */
export function useTemplate() {
    return useContext(TemplateContext);
}

/** The active template's info (slug, stack, settings, media). */
const templateInfo = (ctx) => (ctx?.template && typeof ctx.template === 'object' ? ctx.template : null) || {};

/** A Customizer setting of the template, with live-preview support. */
export function useTemplateSetting(name, fallback) {
    const ctx = useTemplate();
    const value = templateInfo(ctx).settings?.[name];
    return value === undefined || value === null || value === '' ? fallback : value;
}

/**
 * Site Designer → Layout widths: { width, header, footer, content, content_width }, or null when the
 * template doesn't opt in with "layout" in template.json. The same values are also on the page as CSS
 * custom properties (--cms-site-width, --cms-header-width, --cms-content-width, --cms-footer-width).
 */
export function useTemplateLayout() {
    return templateInfo(useTemplate()).layout ?? null;
}

/** The CSS custom properties for a layout (the same ones the server prints). */
export function layoutVars(layout) {
    if (!layout) return {};
    const site = `${layout.width}px`;
    const content = layout.content === 'full' ? '100%' : layout.content === 'custom' ? `${layout.content_width}px` : site;
    return {
        '--cms-site-width': site,
        '--cms-header-width': layout.header === 'full' ? '100%' : site,
        '--cms-footer-width': layout.footer === 'full' ? '100%' : site,
        '--cms-content-width': content,
    };
}

/** URL of an image chosen in a Customizer "media" control: useTemplateMedia(useTemplateSetting('hero_image')) */
export function useTemplateMedia(id) {
    const ctx = useTemplate();
    return id ? templateInfo(ctx).media?.[id] ?? null : null;
}

/** Run a value through the modifiers extensions added with CMS.Hook.modify(name, fn). */
export function process(name, value, ...args) {
    return getCMS().Hook.process(name, value, ...args);
}

/** Trigger an event for listeners added with CMS.Hook.on(name, fn). */
export function trigger(name, ...args) {
    getCMS().Hook.trigger(name, ...args);
}

/** Entry content / any server HTML (shortcodes already rendered on the server). */
export function Content({ html, className = 'entry-content', as = 'div' }) {
    return <HtmlContent html={html} className={className} as={as} />;
}

/**
 * A template region (sidebar, footer, ...) declared in template.json. Extensions fill it
 * from PHP (Hook::on('template:region:sidebar', fn () => print '...')) or from JS
 * (CMS.Hook.modify('template:region:sidebar', (items) => [...items, <Comp/>])).
 * `children` render when nothing else is hooked in.
 */
export function Region({ name, className, children, as = 'div' }) {
    const ctx = useTemplate();
    const html = ctx?.regions?.[name];
    const extra = process(`template:region:${name}`, [], ctx);
    if (!html && !extra.length && !children) return null;
    const Tag = as;
    return (
        <Tag className={className} data-region={name}>
            {html ? <HtmlContent html={html} /> : !extra.length ? children : null}
            {extra.map((node, i) => (
                <div key={i}>{node}</div>
            ))}
        </Tag>
    );
}

/**
 * Named insertion point for extension React components:
 *   <Slot name="after_entry" entry={entry} />
 *   CMS.Hook.modify('template:slot:after_entry', (nodes, props) => [...nodes, <Share {...props} />], { owner: 'my-extension' });
 */
export function Slot({ name, ...props }) {
    const nodes = process(`template:slot:${name}`, [], props, useTemplate());
    return nodes.length ? nodes.map((n, i) => <span key={i} style={{ display: 'contents' }}>{n}</span>) : null;
}

/**
 * Navigation menu for a location from template.json "menus". Items come from
 * Design and Branding → Navigation (or the automatic page menu when none is assigned):
 * { id, title, url, target, classes, active, children }.
 */
export function Menu({ location = 'primary', className, itemClassName, activeClassName = 'is-active', depth = 2, renderItem }) {
    const ctx = useTemplate();
    const items = ctx?.menus?.[location] || [];
    const render = (list, level) => (
        <ul className={level === 0 ? className : 'sub-menu'}>
            {list.map((item) => (
                <li key={item.id ?? item.url} className={[itemClassName, item.classes, item.active && activeClassName, item.children?.length && 'has-children'].filter(Boolean).join(' ')}>
                    {renderItem ? (
                        renderItem(item)
                    ) : item.target === '_blank' ? (
                        <a href={item.url} target="_blank" rel="noopener noreferrer">
                            {item.title}
                        </a>
                    ) : (
                        <SmartLink href={item.url} aria-current={item.active && !item.children?.some((c) => c.active) ? 'page' : undefined}>
                            {item.title}
                        </SmartLink>
                    )}
                    {item.children?.length > 0 && level + 1 < depth && render(item.children, level + 1)}
                </li>
            ))}
        </ul>
    );
    return items.length ? render(items, 0) : null;
}

/** Inertia <Link> for internal URLs, plain <a> for external ones. */
export function SmartLink({ href, children, ...props }) {
    const page = usePage();
    let internal = false;
    try {
        // In the browser: this page's address. During SSR: the site address the server sent.
        const here = typeof window !== 'undefined' ? window.location.href : new URL(page.url || '/', page.props?.site?.url || 'http://localhost').href;
        const url = new URL(href, here);
        internal = url.host === new URL(here).host && !/^\/(admin|login|logout|register|forgot-password|reset-password|install|storage|content)(\/|$)/.test(url.pathname);
    } catch {
        internal = false;
    }
    return internal ? (
        <Link href={href} {...props}>
            {children}
        </Link>
    ) : (
        <a href={href} {...props}>
            {children}
        </a>
    );
}

export function Pagination({ pagination, className = 'pagination', prevLabel = __("← Newer"), nextLabel = __("Older →") }) {
    if (!pagination || pagination.last <= 1) return null;
    return (
        <nav className={className} aria-label={__("Pagination")}>
            {pagination.prev_url ? <Link href={pagination.prev_url} className="pagination__prev">{prevLabel}</Link> : <span />}
            <span className="pagination__pages">
                {pagination.pages.map((p) =>
                    p.current ? (
                        <span key={p.number} aria-current="page" className="pagination__page is-current">
                            {p.number}
                        </span>
                    ) : (
                        <Link key={p.number} href={p.url} className="pagination__page">
                            {p.number}
                        </Link>
                    ),
                )}
            </span>
            {pagination.next_url ? <Link href={pagination.next_url} className="pagination__next">{nextLabel}</Link> : <span />}
        </nav>
    );
}

export function SearchForm({ className = 'search-form', placeholder = __("Search…"), buttonLabel = __("Search") }) {
    const ctx = useTemplate();
    const [q, setQ] = useState(ctx?.view?.search_query || '');
    return (
        <form
            role="search"
            className={className}
            onSubmit={(e) => {
                e.preventDefault();
                router.get(ctx?.site?.search_url || '/', { s: q });
            }}
        >
            <input type="search" name="s" value={q} onChange={(e) => setQ(e.target.value)} placeholder={placeholder} aria-label={__("Search")} />
            <button type="submit">{buttonLabel}</button>
        </form>
    );
}

/** Comments list (threaded) + form, wired to Discussion settings. */
export function Comments({ className = 'comments', title }) {
    const ctx = useTemplate();
    const comments = ctx?.comments;
    const [replyTo, setReplyTo] = useState(null);
    if (!comments) return null;
    if (!comments.open && !comments.items.length) return null;

    const children = (parentId) => comments.items.filter((c) => (c.parent_id ?? null) === parentId);
    const renderList = (parentId, depth) => {
        const list = children(parentId);
        if (!list.length) return null;
        return (
            <ol className={depth === 1 ? 'comment-list' : 'children'}>
                {list.map((c) => (
                    <li key={c.id} id={`comment-${c.id}`} className={`comment depth-${depth}${c.status !== 'approved' ? ' is-pending' : ''}`}>
                        <article className="comment-body">
                            <header className="comment-meta">
                                {comments.avatars_enabled && c.avatar && <img className="avatar" src={c.avatar} alt="" width="40" height="40" loading="lazy" />}
                                <span className="comment-author">{c.author_url ? <a href={c.author_url} rel="nofollow ugc noreferrer" target="_blank">{c.author}</a> : c.author}</span>
                                <time className="comment-date" dateTime={c.date}>{c.date_formatted}</time>
                            </header>
                            {c.status !== 'approved' && <p className="comment-awaiting-moderation">{__("Thanks! Your comment will appear once it’s approved.")}</p>}
                            <div className="comment-content" dangerouslySetInnerHTML={{ __html: c.content }} />
                            {comments.open && comments.threaded && depth < comments.max_depth && (
                                <button type="button" className="comment-reply-link" onClick={() => setReplyTo(c)}>
                                    {__("Reply")}
                                </button>
                            )}
                        </article>
                        {replyTo?.id === c.id && <CommentForm parent={c} onCancel={() => setReplyTo(null)} />}
                        {renderList(c.id, depth + 1)}
                    </li>
                ))}
            </ol>
        );
    };

    return (
        <section className={className} id="comments">
            {comments.count > 0 && <h2 className="comments-title">{title ?? format(plural('%d Comment', '%d Comments', comments.count), comments.count)}</h2>}
            {renderList(null, 1)}
            {comments.open ? !replyTo && <CommentForm /> : <p className="no-comments">{__("Comments are closed.")}</p>}
        </section>
    );
}

export function CommentForm({ parent = null, onCancel }) {
    const ctx = useTemplate();
    const { url: pageUrl } = usePage();
    const c = ctx.comments;
    const form = useForm({ entry_id: c.entry_id, parent_id: parent?.id ?? null, content: '', author_name: '', author_email: '', author_url: '', website: '' });

    if (c.registration_required && !c.logged_in) {
        return (
            <p className="must-log-in">
                {__("You must be")} <a href={`${ctx.site.login_url}?return_to=${encodeURIComponent(String(pageUrl || '/').split('?')[0])}`}>{__("logged in")}</a> {__("to post a comment.")}
            </p>
        );
    }

    return (
        <form
            className="comment-form"
            onSubmit={(e) => {
                e.preventDefault();
                form.post(c.action, { preserveScroll: true, onSuccess: () => (form.reset('content'), onCancel?.()) });
            }}
        >
            <h2 className="comment-reply-title">
                {parent ? format(__('Reply to %s'), parent.author) : __('Leave a Reply')}{' '}
                {onCancel && (
                    <button type="button" className="cancel-reply" onClick={onCancel}>
                        {__("Cancel")}
                    </button>
                )}
            </h2>
            {ctx.site.user ? (
                <p className="logged-in-as">
                    {__("Logged in as")} {ctx.site.user.name}. {ctx.site.logout_url && <a href={ctx.site.logout_url}>{__("Log out?")}</a>}
                </p>
            ) : (
                <div className="comment-form-author-fields">
                    <p>
                        <label>
                            {__("Name")}{c.comments_require_name_email && ' *'}
                            <input type="text" value={form.data.author_name} onChange={(e) => form.setData('author_name', e.target.value)} required={c.comments_require_name_email} autoComplete="name" />
                        </label>
                        {form.errors.author_name && <span className="error">{form.errors.author_name}</span>}
                    </p>
                    <p>
                        <label>
                            {__("Email")}{c.comments_require_name_email && ' *'}
                            <input type="email" value={form.data.author_email} onChange={(e) => form.setData('author_email', e.target.value)} required={c.comments_require_name_email} autoComplete="email" />
                        </label>
                        {form.errors.author_email && <span className="error">{form.errors.author_email}</span>}
                    </p>
                    <p>
                        <label>
                            {__("Website")}
                            <input type="url" value={form.data.author_url} onChange={(e) => form.setData('author_url', e.target.value)} autoComplete="url" />
                        </label>
                    </p>
                </div>
            )}
            <p>
                <label>
                    {__("Comment *")}
                    <textarea rows={6} value={form.data.content} onChange={(e) => form.setData('content', e.target.value)} required />
                </label>
                {form.errors.content && <span className="error">{form.errors.content}</span>}
            </p>
            {/* honeypot */}
            <input type="text" name="website" value={form.data.website} onChange={(e) => form.setData('website', e.target.value)} tabIndex={-1} autoComplete="off" style={{ position: 'absolute', left: '-9999px' }} aria-hidden="true" />
            <p className="form-submit">
                <button type="submit" disabled={form.processing}>
                    {form.processing ? __('Posting…') : __('Post Comment')}
                </button>
            </p>
        </form>
    );
}

export function PasswordForm({ entry: entryProp, className = 'entry-password-form' }) {
    const entry = entryProp;
    const form = useForm({ password: '' });
    return (
        <form
            className={className}
            onSubmit={(e) => {
                e.preventDefault();
                form.post(entry.password_form_action);
            }}
        >
            <p>{__("This page is protected. Enter the password to read it.")}</p>
            <p>
                <label>
                    {__("Password:")} <input type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                </label>{' '}
                <button type="submit">{__("Enter")}</button>
            </p>
            {form.errors.password && <p className="error">{form.errors.password}</p>}
        </form>
    );
}

/** <title>/meta for client-side navigations (the first load is server-rendered). */
export function DocumentHead() {
    const ctx = useTemplate();
    const meta = ctx?.meta || {};
    return (
        <Head>
            <title>{meta.title || ctx?.site?.name}</title>
            {meta.description && <meta name="description" content={meta.description} head-key="description" />}
        </Head>
    );
}

/** Shows server flash messages (e.g. "Thanks for your comment!"). */
export function Flash() {
    const { flash } = usePage().props;
    const [msg, setMsg] = useState(null);
    useEffect(() => {
        const m = flash?.error || flash?.success || flash?.info;
        if (!m) return;
        setMsg({ text: m, error: !!flash?.error });
        const t = setTimeout(() => setMsg(null), 6000);
        return () => clearTimeout(t);
    }, [flash]);
    return msg ? (
        <div className={`cms-flash${msg.error ? ' cms-flash--error' : ''}`} role="status" onClick={() => setMsg(null)}>
            {msg.text}
        </div>
    ) : null;
}

export function CookieNotice() {
    const ctx = useTemplate();
    // Hidden until mounted: the server can't read localStorage, and the first browser render must match it.
    const [hidden, setHidden] = useState(true);
    useEffect(() => {
        try {
            setHidden(localStorage.getItem('cms_cookie_ok') === '1');
        } catch {
            setHidden(false);
        }
    }, []);
    if (!ctx?.privacy?.cookie_notice || hidden) return null;
    return (
        <div className="cms-cookie-notice" role="dialog" aria-live="polite">
            <div>{ctx.privacy.cookie_notice_text}</div>
            {ctx.privacy.policy_url && <SmartLink href={ctx.privacy.policy_url}>{__("Privacy Policy")}</SmartLink>}
            <div>
                <button
                    type="button"
                    className="cms-button"
                    onClick={() => {
                        try {
                            localStorage.setItem('cms_cookie_ok', '1');
                        } catch {}
                        setHidden(true);
                    }}
                >
                    OK
                </button>
            </div>
        </div>
    );
}

export function Toolbar() {
    const ctx = useTemplate();
    if (!ctx?.toolbar || ctx.customizePreview) return null;
    return (
        <div className="cms-admin-bar">
            <a href="/admin" className="cms-admin-bar__logo">{(getCMS()?.name || ctx.site?.name || 'P')[0]}</a>
            {ctx.toolbar.items.map((item) => (
                <a key={item.id} href={item.url}>
                    {item.title}
                </a>
            ))}
            <span className="cms-admin-bar__spacer" />
            {ctx.site.user && <span className="cms-admin-bar__greeting" style={{ opacity: 0.8, flex: 'none' }}>{__("Hi,")} {ctx.site.user.name}</span>}
            {ctx.site.logout_url && <a href={ctx.site.logout_url}>{__("Log Out")}</a>}
        </div>
    );
}

export function formatDate(iso, options = { year: 'numeric', month: 'long', day: 'numeric' }) {
    if (!iso) return '';
    const lang = typeof document !== 'undefined' ? document.documentElement.lang : getLocale().replace('_', '-');
    return new Date(iso).toLocaleDateString(lang || undefined, options);
}

export { Head, Link, router, useForm, usePage, HtmlContent };
/** Translations for templates: import { __, plural, context, format } from '@boholwebcms/template' */
export { __, context, plural, pluralContext, format, getLocale, isRTL } from '../shared/i18n';

