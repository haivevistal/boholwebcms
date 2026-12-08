/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Pagination } from '@boholwebcms/template';
import { PageHeader, EntryGrid, WithSidebar } from '../components';

export default function Archive({ view }) {
    const a = view.archive || {};
    const kicker = a.type === 'author' ? 'Author' : a.label || 'Archive';
    const description = a.term?.description || a.author?.bio || a.description;
    return (
        <>
            <PageHeader kicker={kicker} title={view.title} description={description} />
            <WithSidebar>
                <EntryGrid entries={view.entries} />
                <Pagination pagination={view.pagination} />
            </WithSidebar>
        </>
    );
}
