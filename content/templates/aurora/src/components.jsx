/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { Region, Slot, useTemplate, useTemplateSetting, __ } from '@boholwebcms/template';

export function EntryMeta({ entry }) {
    const cats = entry.terms?.category || [];
    return (
        <div className="entry-meta">
            {entry.author && (
                <Link href={entry.author.url} className="entry-meta__author">
                    {entry.author.avatar && <img src={entry.author.avatar} alt="" />}
                    {entry.author.name}
                </Link>
            )}
            <time dateTime={entry.date}>{entry.date_formatted}</time>
            {cats.length > 0 && (
                <span className="entry-meta__cats">
                    {cats.map((c, i) => (
                        <span key={c.id}>
                            {i > 0 && ', '}
                            <Link href={c.link}>{c.name}</Link>
                        </span>
                    ))}
                </span>
            )}
            {entry.comment_status === 'open' || entry.comment_count > 0 ? (
                <a href={`${entry.permalink}#comments`}>
                    {entry.comment_count} {entry.comment_count === 1 ? 'comment' : 'comments'}
                </a>
            ) : null}
        </div>
    );
}

export function EntryCard({ entry, layout = 'grid' }) {
    const cat = entry.terms?.category?.[0];
    return (
        <article className={`card card--${layout}`}>
            <Link href={entry.permalink} className="card__media" tabIndex={-1} aria-hidden="true">
                {entry.featured_image ? (
                    <img src={entry.featured_image.sizes?.['aurora-card'] || entry.featured_image.sizes?.large || entry.featured_image.url} alt={entry.featured_image.alt || ''} loading="lazy" />
                ) : (
                    <span className="card__placeholder">{(entry.title || '•')[0]}</span>
                )}
            </Link>
            <div className="card__body">
                {cat && (
                    <Link href={cat.link} className="card__kicker">
                        {cat.name}
                    </Link>
                )}
                <h2 className="card__title">
                    <Link href={entry.permalink}>{entry.title || '(no title)'}</Link>
                </h2>
                {entry.excerpt && <p className="card__excerpt">{entry.excerpt}</p>}
                <div className="card__footer">
                    <time dateTime={entry.date}>{entry.date_formatted}</time>
                    <Link href={entry.permalink} className="card__more">
                        {__("Read more →", "aurora")}
                    </Link>
                </div>
            </div>
        </article>
    );
}

export function EntryGrid({ entries }) {
    const layout = useTemplateSetting('blog_layout', 'grid');
    if (!entries?.length) return <p className="empty">{__("Nothing found here yet.", "aurora")}</p>;
    return (
        <div className={layout === 'list' ? 'entry-list' : 'entry-grid'}>
            {entries.map((p) => (
                <EntryCard key={p.id} entry={p} layout={layout} />
            ))}
        </div>
    );
}

export function Sidebar() {
    return (
        <aside className="sidebar">
            {/* Search, recent entries, categories… are widgets now (Design and Branding → Content Blocks). */}
            <Slot name="sidebar_top" />
            <Region name="sidebar" />
        </aside>
    );
}

export function WithSidebar({ children }) {
    const show = useTemplateSetting('show_sidebar', true);
    return (
        <div className={`container layout ${show ? 'layout--sidebar' : ''}`}>
            <div className="layout__main">{children}</div>
            {show && <Sidebar />}
        </div>
    );
}

export function PageHeader({ kicker, title, description }) {
    return (
        <header className="page-header">
            <div className="container">
                {kicker && <p className="page-header__kicker">{kicker}</p>}
                <h1 className="page-header__title">{title}</h1>
                {description && <p className="page-header__description">{description}</p>}
            </div>
        </header>
    );
}

export function useSiteName() {
    return useTemplate().site.name;
}
