/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, Checkbox, EmptyState, Input, PageHeader, Pagination } from '../../Components/ui';
import { ShieldCheck } from 'lucide-react';
import { __ } from '../../../shared/i18n';

const STATUS = { pending: ['Waiting for confirmation', 'amber'], confirmed: ['Confirmed', 'blue'], completed: ['Completed', 'green'], failed: ['Failed', 'red'] };

/** Tools → Personal Data (2.18.0): export and erase requests, like privacy laws require. */
export default function PersonalData({ type, requests, counts = {}, sources = [] }) {
    const form = useForm({ type, email: '', confirmed: false });
    const [open, setOpen] = useState(null);
    const act = (id, action, confirmText) => (!confirmText || window.confirm(confirmText)) && router.post(`/admin/tools/personal-data/${id}`, { action }, { preserveScroll: true });
    const isExport = type === 'export';

    return (
        <AdminLayout title={__('Personal Data')}>
            <PageHeader title={__('Personal Data')} description={__('Handle requests from people who want a copy of the personal data your site holds about them, or want it erased. Each request is confirmed by email first, so only the owner of the address can ask.')} />

            <div className="mb-4 flex gap-1 border-b border-slate-200">
                {[['export', __('Export Personal Data')], ['erase', __('Erase Personal Data')]].map(([key, label]) => (
                    <Link key={key} href={`/admin/tools/personal-data?type=${key}`} className={`-mb-px border-b-2 px-3 pb-2 text-sm font-medium ${type === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-500 hover:text-slate-700'}`}>
                        {label} <span className="text-slate-400">({counts[key] || 0})</span>
                    </Link>
                ))}
            </div>

            <Card className="mb-5 max-w-3xl" title={isExport ? __('Add an export request') : __('Add an erasure request')}>
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        form.post('/admin/tools/personal-data', { preserveScroll: true, onSuccess: () => form.reset('email', 'confirmed') });
                    }}
                    className="space-y-3"
                >
                    <div className="flex flex-wrap items-start gap-2">
                        <Input type="email" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} placeholder={__('Email address')} className="w-80" error={form.errors.email} />
                        <Button type="submit" loading={form.processing}>
                            {__('Send request')}
                        </Button>
                    </div>
                    {form.errors.email && <p className="text-xs text-red-600">{form.errors.email}</p>}
                    <Checkbox label={__('Confirmation not needed: I have already confirmed this person’s identity')} checked={form.data.confirmed} onChange={(e) => form.setData('confirmed', e.target.checked)} />
                    <p className="text-xs text-slate-500">
                        {isExport ? __('Included in the export:') : __('What gets erased or anonymised:')} {sources.join(', ')}. {__('Extensions can add their own data.')}
                    </p>
                </form>
            </Card>

            <Card bodyClassName="p-0">
                {requests.data.length ? (
                    <div className="overflow-x-auto">
                        <table className="w-full text-sm">
                            <thead className="border-b border-slate-200 bg-slate-50 text-left text-slate-600">
                                <tr>
                                    <th className="px-4 py-2.5 font-medium">{__('Email')}</th>
                                    <th className="px-3 py-2.5 font-medium">{__('Status')}</th>
                                    <th className="px-3 py-2.5 font-medium">{__('Requested')}</th>
                                    <th className="px-3 py-2.5 font-medium">{__('Next step')}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-100">
                                {requests.data.map((r) => {
                                    const [label, color] = STATUS[r.status] || [r.status, 'slate'];
                                    return (
                                        <tr key={r.id} className="group align-top">
                                            <td className="px-4 py-3">
                                                <div className="font-medium text-slate-800">{r.email}</div>
                                                <div className="text-xs text-slate-500">{r.has_account ? __('Has a user account') : __('No user account')}</div>
                                                <div className="mt-1 flex flex-wrap gap-x-2 text-xs">
                                                    <button type="button" className="text-brand-600 hover:underline" onClick={() => setOpen(open === r.id ? null : r.id)}>
                                                        {open === r.id ? __('Hide history') : __('History')}
                                                    </button>
                                                    {r.status === 'pending' && (
                                                        <button type="button" className="text-brand-600 hover:underline" onClick={() => act(r.id, 'resend')}>
                                                            {__('Resend email')}
                                                        </button>
                                                    )}
                                                    {r.status !== 'completed' && (
                                                        <button type="button" className="text-brand-600 hover:underline" onClick={() => act(r.id, 'complete')}>
                                                            {__('Mark completed')}
                                                        </button>
                                                    )}
                                                    <button type="button" className="text-red-600 hover:underline" onClick={() => act(r.id, 'delete', __('Delete this request?'))}>
                                                        {__('Delete')}
                                                    </button>
                                                </div>
                                                {open === r.id && (
                                                    <ul className="mt-2 space-y-0.5 text-xs text-slate-600">
                                                        {r.log.map((l, i) => (
                                                            <li key={i}>
                                                                <span className="text-slate-400">{new Date(l.time).toLocaleString()}</span> {l.message}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                )}
                                            </td>
                                            <td className="px-3 py-3">
                                                <Badge color={color}>{__(label)}</Badge>
                                            </td>
                                            <td className="whitespace-nowrap px-3 py-3 text-slate-600">{r.requested}</td>
                                            <td className="px-3 py-3">
                                                <div className="flex flex-wrap gap-2">
                                                    {r.status === 'pending' && (
                                                        <Button size="sm" variant="secondary" onClick={() => act(r.id, 'confirm', __('Mark as confirmed without the person clicking the email link?'))}>
                                                            {__('Confirm manually')}
                                                        </Button>
                                                    )}
                                                    {isExport && r.status !== 'pending' && (
                                                        <>
                                                            <Button size="sm" variant="secondary" href={`/admin/tools/personal-data/${r.id}/download`} external>
                                                                {__('Download')}
                                                            </Button>
                                                            <Button size="sm" onClick={() => act(r.id, 'send', __('Email this person a link to download their data?'))}>
                                                                {r.status === 'completed' ? __('Send again') : __('Send export')}
                                                            </Button>
                                                        </>
                                                    )}
                                                    {!isExport && r.status === 'confirmed' && (
                                                        <Button size="sm" variant="danger" onClick={() => act(r.id, 'erase', __('Erase this person’s personal data? This can’t be undone.'))}>
                                                            {__('Erase personal data')}
                                                        </Button>
                                                    )}
                                                    {r.status === 'pending' && <span className="text-xs text-slate-500">{__('Waiting for them to click the link in the email.')}</span>}
                                                </div>
                                            </td>
                                        </tr>
                                    );
                                })}
                            </tbody>
                        </table>
                    </div>
                ) : (
                    <EmptyState icon={ShieldCheck} title={isExport ? __('No export requests yet.') : __('No erasure requests yet.')} />
                )}
            </Card>
            <div className="mt-4">
                <Pagination meta={requests} />
            </div>
        </AdminLayout>
    );
}
