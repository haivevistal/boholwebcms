/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Pagination, __ } from '@boholwebcms/template';
import { PageHeader, EntryGrid, WithSidebar } from '../components';

export default function Index({ view, site }) {
    const isHome = view.is_home && view.kind !== 'entries_page';
    return (
        <>
            {!isHome && <PageHeader kicker="Blog" title={view.title} />}
            {isHome && <PageHeader kicker={site.name} title={__("Latest entries", "aurora")} />}
            <WithSidebar>
                <EntryGrid entries={view.entries} />
                <Pagination pagination={view.pagination} />
            </WithSidebar>
        </>
    );
}
