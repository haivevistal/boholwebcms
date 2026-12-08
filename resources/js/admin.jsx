/*!
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import '../css/admin.css';
import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { createRuntime, } from './shared/runtime';
import { waitFor } from './shared/registry';
import * as UI from './admin/Components/ui';
import Icon, { ICONS } from './admin/Components/Icon';
import AdminLayout from './admin/Layouts/AdminLayout';
import HtmlContent from './shared/HtmlContent';
import FieldRenderer from './admin/Components/FieldRenderer';
import ViewOptions, { saveViewOptions, useViewSetting } from './admin/Components/ViewOptions';
import SortableBoxes, { BoxStateProvider, useBoxOpen } from './admin/Components/SortableBoxes';
import MediaPicker from './admin/Components/MediaPicker';
import { installBoholwebAi } from './admin/ai/index.jsx';

/*
 * window.CMS in the admin also exposes the admin UI kit so extension screens
 * look native without bundling anything:
 *
 *   const { React, components: { AdminLayout, Card, Button } } = CMS;
 *   CMS.registerAdminComponent('my-extension/Report', (props) => React.createElement(Card, { title: 'Report' }, '…'));
 */
const CMS = createRuntime('admin', {
    components: { ...UI, Icon, AdminLayout, HtmlContent, FieldRenderer, MediaPicker, ViewOptions, SortableBoxes, BoxStateProvider },
    saveViewOptions,
    copyText: UI.copyText,
    useViewSetting,
    useBoxOpen,
    icons: { ...ICONS },
    registerIcon: (name, Component) => {
        CMS.icons[name] = Component;
    },
});

// BoholwebAI: Configuration → BoholwebAI and the floating AI chat.
installBoholwebAi(CMS);

const pages = import.meta.glob('./admin/Pages/**/*.jsx');

// The language changed (Profile → Language, Configuration → General): reload so the
// new translations are loaded.
router.on('navigate', (event) => {
    const locale = event.detail.page.props?.locale;
    if (locale && window.cmsI18n && locale !== window.cmsI18n.locale) window.location.reload();
});

// The server sends a plain <title> (valid HTML); hand it to Inertia's head
// manager so page titles keep updating on navigation.
document.querySelectorAll('head > title:not([inertia])').forEach((t) => t.setAttribute('inertia', ''));

createInertiaApp({
    title: (title) => title,
    resolve: async (name) => {
        // Full pages provided by extensions: Inertia::render('extension:vendor/Page') ('plugin:' still works)
        const custom = name.match(/^(?:extension|plugin):(.+)$/);
        if (custom) {
            const key = custom[1];
            return waitFor(CMS.registries.adminPages, key).catch(() => {
                return () => (
                    <AdminLayout title="Missing component">
                        <UI.Notice type="error">
                            The admin page component <code>{key}</code> was not registered. Make sure the extension enqueues its admin script and calls{' '}
                            <code>CMS.registerAdminPage('{key}', Component)</code>.
                        </UI.Notice>
                    </AdminLayout>
                );
            });
        }

        const loader = pages[`./admin/Pages/${name}.jsx`];
        if (!loader) throw new Error(`Admin page not found: ${name}`);
        const module = await loader();
        return module.default;
    },
    setup({ el, App, props }) {
        CMS.Hook.trigger('admin:ready', props);
        createRoot(el).render(<App {...props} />);
    },
    progress: { color: '#6366f1' },
});
