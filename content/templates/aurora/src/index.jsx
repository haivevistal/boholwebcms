/*!
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import './style.css';
import Layout from './Layout';
import Index from './views/Index';
import FrontPage from './views/FrontPage';
import Single from './views/Single';
import Page from './views/Page';
import Archive from './views/Archive';
import Search from './views/Search';
import NotFound from './views/NotFound';

/**
 * Aurora — template map. Keys are view names from the view hierarchy.
 * Page templates chosen in the editor arrive as "template-{name}".
 */
export default {
    Layout,
    views: {
        index: Index,
        home: Index,
        'front-page': FrontPage,
        single: Single,
        page: Page,
        'layout-full-width': (props) => <Page {...props} fullWidth />,
        'layout-landing': (props) => <Page {...props} fullWidth landing />,
        'layout-narrow': (props) => <Page {...props} narrow />,
        archive: Archive,
        search: Search,
        404: NotFound,
    },
};
