/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { Content, Pagination, SmartLink, useTemplateMedia, useTemplateSetting, __ } from '@boholwebcms/template';
import { EntryGrid } from '../components';

export default function FrontPage({ view }) {
    const heroEnabled = useTemplateSetting('hero_enabled', true);
    const title = useTemplateSetting('hero_title', 'Ideas worth sharing');
    const text = useTemplateSetting('hero_text', '');
    const buttonText = useTemplateSetting('hero_button_text', '');
    const buttonUrl = useTemplateSetting('hero_button_url', '#latest');
    const image = useTemplateMedia(useTemplateSetting('hero_image'));

    const hero = heroEnabled && view.pagination?.current !== 2 && (
        <section className={`hero ${image ? 'hero--image' : ''}`} style={image ? { backgroundImage: `linear-gradient(rgb(15 23 42 / .55), rgb(15 23 42 / .55)), url(${image})` } : undefined}>
            <div className="container hero__inner">
                <h1 className="hero__title">{title}</h1>
                {text && <p className="hero__text">{text}</p>}
                {buttonText &&
                    (buttonUrl.startsWith('#') ? (
                        <a href={buttonUrl} className="button button--light">
                            {buttonText}
                        </a>
                    ) : (
                        <SmartLink href={buttonUrl} className="button button--light">
                            {buttonText}
                        </SmartLink>
                    ))}
            </div>
        </section>
    );

    // A static page was chosen as the homepage (Configuration → Reading).
    if (view.entry) {
        return (
            <>
                {hero}
                <div className="container narrow page-body">
                    <Content html={view.entry.content} />
                </div>
            </>
        );
    }

    return (
        <>
            {hero}
            <section id="latest" className="container section">
                <div className="section__header">
                    <h2>{__("Latest entries", "aurora")}</h2>
                    {view.pagination?.next_url && <Link href={view.pagination.next_url}>{__("Older entries →", "aurora")}</Link>}
                </div>
                <EntryGrid entries={view.entries} />
                <Pagination pagination={view.pagination} />
            </section>
        </>
    );
}
