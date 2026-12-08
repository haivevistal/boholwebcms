/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { Comments, Content, PasswordForm, useTemplateSetting, __ } from '@boholwebcms/template';
import { PageHeader } from '../components';

export default function Page({ view, fullWidth = false, landing = false, narrow = false }) {
    const entry = view.entry;
    // "Width of pages" in Customize → Layout; the Full Width / Reading width layouts override it.
    const pageWidth = useTemplateSetting('page_width', 'wide');
    const widthClass = fullWidth ? 'container--full' : narrow || pageWidth === 'narrow' ? 'narrow' : '';
    return (
        <>
            {!landing && <PageHeader title={entry.title} />}
            {entry.featured_image && !landing && (
                <div className="container">
                    <img className="page-hero-image" src={entry.featured_image.sizes?.large || entry.featured_image.url} alt={entry.featured_image.alt || ''} />
                </div>
            )}
            <div className={`container page-body ${widthClass}`}>
                {entry.password_required ? <PasswordForm entry={entry} /> : <Content html={entry.content} />}
                {entry.children?.length > 0 && (
                    <nav className="child-pages">
                        <h2>{__("In this section", "aurora")}</h2>
                        <ul>
                            {entry.children.map((c) => (
                                <li key={c.url}>
                                    <Link href={c.url}>{c.title}</Link>
                                </li>
                            ))}
                        </ul>
                    </nav>
                )}
                <Comments />
            </div>
        </>
    );
}
