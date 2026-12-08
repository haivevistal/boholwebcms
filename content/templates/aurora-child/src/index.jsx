/*!
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { process, useTemplate, useTemplateSetting } from '@boholwebcms/template';

/**
 * Only what differs from the parent: templates listed here override Aurora's
 * by name; everything else (Layout, single, page, ...) is inherited.
 */
function NotFound() {
    const { site } = useTemplate();
    return (
        <section style={{ textAlign: 'center', padding: '120px 24px' }}>
            <p style={{ fontSize: 72, margin: 0 }}>🧭</p>
            <h1>Lost? (child template 404)</h1>
            <p>This template is overridden by the Aurora Child template.</p>
            <Link className="button" href={site.url}>
                Take me home
            </Link>
        </section>
    );
}

// Inject a promo banner above the content of every page via a JS filter.
window.CMS.Hook.modify('template:region:before_content', (nodes) => [...nodes, <Promo key="promo" />], { owner: 'aurora-child' });

function Promo() {
    const text = useTemplateSetting('promo_text', '');
    if (!text) return null;
    return <div style={{ margin: '16px 0 0', padding: '12px 18px', borderRadius: 12, background: 'var(--accent-soft)', color: 'var(--accent-dark)', fontWeight: 600 }}>{process('aurora-child:promo_text', text)}</div>;
}

export default { views: { 404: NotFound } };
