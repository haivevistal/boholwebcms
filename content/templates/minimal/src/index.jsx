/*!
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import './style.css';
import { Link } from '@inertiajs/react';
import { Comments, Content, Menu, Pagination, PasswordForm, Region, SearchForm, useTemplate, useTemplateSetting, __ } from '@boholwebcms/template';

function Layout({ children }) {
    const { site, view, template } = useTemplate();
    // The site title is the page's h1 only on the home page; elsewhere the entry title is.
    const TitleTag = view?.is_front_page || view?.kind === 'home' ? 'h1' : 'p';
    const accent = useTemplateSetting('accent_color', '#b45309');
    const scheme = useTemplateSetting('color_scheme', 'light');
    const width = Number(template?.layout?.width) || 760;
    return (
        <div className={`mj mj--${scheme}`} style={{ '--accent': accent, '--width': `${width}px` }}>
            <a className="mj-skip" href="#content">
                {__('Skip to content', 'minimal')}
            </a>
            <header className="mj-header">
                <TitleTag className="mj-site-title">
                    <Link href={site.url} className="mj-title">
                        {site.logo ? <img src={site.logo.url} alt={site.logo.alt} /> : site.name}
                    </Link>
                </TitleTag>
                {site.description && <p className="mj-tagline">{site.description}</p>}
                <nav aria-label={__('Primary', 'minimal')}>
                    <Menu location="primary" className="mj-menu" depth={1} />
                </nav>
            </header>
            <main id="content" className="mj-main">
                {children}
            </main>
            <footer className="mj-footer">
                <Region name="footer" />
                <p>
                    © {new Date().getFullYear()} {site.name}
                </p>
            </footer>
        </div>
    );
}

function List({ view }) {
    const excerpts = useTemplateSetting('show_excerpts', true);
    return (
        <>
            {!view.is_home && <h1 className="mj-archive-title">{view.title}</h1>}
            {view.entries?.length ? (
                view.entries.map((p) => (
                    <article key={p.id} className="mj-item">
                        <time dateTime={p.date}>{p.date_formatted}</time>
                        <h2>
                            <Link href={p.permalink}>{p.title || '(no title)'}</Link>
                        </h2>
                        {excerpts && p.excerpt && <p>{p.excerpt}</p>}
                    </article>
                ))
            ) : (
                <p>{__("Nothing here yet.", "minimal")}</p>
            )}
            <Pagination pagination={view.pagination} prevLabel={__("← Newer", "minimal")} nextLabel={__("Older →", "minimal")} />
        </>
    );
}

function Single({ view }) {
    const entry = view.entry;
    return (
        <article className="mj-entry">
            {entry.type !== 'page' && <time dateTime={entry.date}>{entry.date_formatted}</time>}
            <h1>{entry.title}</h1>
            {entry.featured_image && <img className="mj-feature" src={entry.featured_image.sizes?.large || entry.featured_image.url} alt={entry.featured_image.alt || ''} />}
            {entry.password_required ? <PasswordForm entry={entry} /> : <Content html={entry.content} />}
            {entry.terms?.entry_tag?.length > 0 && (
                <p className="mj-tags">
                    {entry.terms.entry_tag.map((t) => (
                        <Link key={t.id} href={t.link}>
                            #{t.name}
                        </Link>
                    ))}
                </p>
            )}
            <Comments />
        </article>
    );
}

function NotFound() {
    return (
        <div className="mj-entry">
            <h1>{__("Not found", "minimal")}</h1>
            <p>{__("Sorry, that page doesn’t exist. Try a search:", "minimal")}</p>
            <SearchForm />
        </div>
    );
}

export default {
    Layout,
    views: { index: List, home: List, archive: List, search: List, single: Single, page: Single, 404: NotFound },
};
