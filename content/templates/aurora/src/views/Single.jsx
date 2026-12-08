/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { Comments, Content, PasswordForm, Slot, useTemplateSetting, __ } from '@boholwebcms/template';
import { EntryMeta, WithSidebar } from '../components';

export default function Single({ view }) {
    const entry = view.entry;
    const showAuthor = useTemplateSetting('show_author_box', true);
    const tags = entry.terms?.entry_tag || [];

    return (
        <WithSidebar>
            <article className="entry">
                <header className="entry__header">
                    <h1 className="entry__title">{entry.title}</h1>
                    <EntryMeta entry={entry} />
                </header>
                {entry.featured_image && (
                    <figure className="entry__image">
                        <img src={entry.featured_image.sizes?.large || entry.featured_image.url} alt={entry.featured_image.alt || ''} />
                        {entry.featured_image.caption && <figcaption>{entry.featured_image.caption}</figcaption>}
                    </figure>
                )}
                <Slot name="before_entry_content" entry={entry} />
                {entry.password_required ? <PasswordForm entry={entry} /> : <Content html={entry.content} />}
                <Slot name="after_entry_content" entry={entry} />

                {tags.length > 0 && (
                    <div className="entry__tags">
                        {tags.map((t) => (
                            <Link key={t.id} href={t.link}>
                                #{t.name}
                            </Link>
                        ))}
                    </div>
                )}

                {showAuthor && entry.author && entry.type === 'entry' && (
                    <aside className="author-box">
                        {entry.author.avatar && <img src={entry.author.avatar} alt="" />}
                        <div>
                            <p className="author-box__label">{__("Written by", "aurora")}</p>
                            <Link href={entry.author.url} className="author-box__name">
                                {entry.author.name}
                            </Link>
                            {entry.author.bio && <p>{entry.author.bio}</p>}
                        </div>
                    </aside>
                )}

                {(entry.previous || entry.next) && (
                    <nav className="entry-nav">
                        {entry.previous ? (
                            <Link href={entry.previous.url} className="entry-nav__link">
                                <span>{__("← Previous", "aurora")}</span>
                                {entry.previous.title}
                            </Link>
                        ) : (
                            <span />
                        )}
                        {entry.next && (
                            <Link href={entry.next.url} className="entry-nav__link entry-nav__link--next">
                                <span>{__("Next →", "aurora")}</span>
                                {entry.next.title}
                            </Link>
                        )}
                    </nav>
                )}

                <Comments />
            </article>
        </WithSidebar>
    );
}
