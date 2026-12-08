/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, Card, PageHeader } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

export default function ClearCache() {
    return (
        <AdminLayout title={__("Clear Cache")}>
            <PageHeader title={__("Clear Cache")} />
            <Card className="max-w-xl">
                <p className="mb-4 text-sm text-slate-600">{__("Clears the application cache plus compiled views, routes and configuration. Extensions can hook")} <code>cms_cache_cleared</code> {__("to flush their own caches.")}</p>
                <Button onClick={() => router.post('/admin/tools/clear-cache')}>{__("Clear all caches")}</Button>
            </Card>
        </AdminLayout>
    );
}
