/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { SearchForm, useTemplate, __ } from '@boholwebcms/template';

export default function NotFound() {
    const { site } = useTemplate();
    return (
        <section className="container not-found">
            <p className="not-found__code">404</p>
            <h1>{__("We couldn’t find that page", "aurora")}</h1>
            <p>{__("It may have moved, or the link might be broken. Try searching instead.", "aurora")}</p>
            <SearchForm />
            <p>
                <Link href={site.url} className="button">
                    {__("Back to the homepage", "aurora")}
                </Link>
            </p>
        </section>
    );
}
