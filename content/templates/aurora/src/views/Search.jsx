/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Pagination, SearchForm } from '@boholwebcms/template';
import { PageHeader, EntryGrid, WithSidebar } from '../components';

export default function Search({ view }) {
    return (
        <>
            <PageHeader kicker="Search" title={view.title} description={`${view.pagination?.total ?? 0} result(s)`} />
            <WithSidebar>
                <div className="search-again">
                    <SearchForm />
                </div>
                <EntryGrid entries={view.entries} />
                <Pagination pagination={view.pagination} />
            </WithSidebar>
        </>
    );
}
