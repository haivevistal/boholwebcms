/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, Card, Checkbox, FieldError, PageHeader } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

export default function Import({ importers }) {
    const form = useForm({ file: null, import_settings: false });

    return (
        <AdminLayout title={__("Import")}>
            <PageHeader title={__("Import")} description={__("Bring content in from another site. Pick the system you are moving from.")} />
            <Card className="mb-6 max-w-5xl" bodyClassName="p-0">
                <table className="w-full text-sm">
                    <tbody className="divide-y divide-slate-100">
                        <tr>
                            <td className="w-56 px-5 py-4 align-top font-semibold text-slate-900">{__("WordPress")}</td>
                            <td className="px-3 py-4 text-slate-600">
                                {__("Import posts (as entries), pages, products, custom post types, media, comments, custom fields, categories, tags and menus from a WordPress export file (WordPress → Tools → Export → All content).")}
                                <div className="mt-1.5">
                                    <Link href="/admin/tools/import/wordpress" className="font-medium text-brand-600 hover:underline">
                                        {__("Run Importer")}
                                    </Link>
                                </div>
                            </td>
                        </tr>
                        {Object.entries(importers || {}).map(([key, imp]) => (
                            <tr key={key}>
                                <td className="w-56 px-5 py-4 align-top font-semibold text-slate-900">{imp.title}</td>
                                <td className="px-3 py-4 text-slate-600">
                                    {imp.description}
                                    <div className="mt-1.5">
                                        <Link href={imp.url} className="font-medium text-brand-600 hover:underline">
                                            {__("Run Importer")}
                                        </Link>
                                    </div>
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </Card>
            <div className="grid max-w-5xl gap-6 lg:grid-cols-2">
                <Card title={__("BoholwebCMS export (JSON)")}>
                    <p className="mb-3 text-sm text-slate-600">{__("From another BoholwebCMS site (Tools → Export). Items whose slug already exists are skipped.")}</p>
                    <form
                        className="space-y-4"
                        onSubmit={(e) => {
                            e.preventDefault();
                            form.post('/admin/tools/import', { forceFormData: true });
                        }}
                    >
                        <input type="file" accept=".json,application/json" onChange={(e) => form.setData('file', e.target.files[0])} className="text-sm file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-3 file:py-2" />
                        <FieldError message={form.errors.file} />
                        <Checkbox label={__("Also import settings (overwrites current options)")} checked={form.data.import_settings} onChange={(e) => form.setData('import_settings', e.target.checked)} />
                        <Button type="submit" disabled={!form.data.file} loading={form.processing}>
                            {__("Upload and import")}
                        </Button>
                    </form>
                </Card>
            </div>
        </AdminLayout>
    );
}
