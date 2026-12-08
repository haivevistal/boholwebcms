/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ArrowLeft, Download, FileCode, RotateCcw, Save, Trash2 } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, Modal, PageHeader } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

const size = (b) => (b >= 1048576 ? `${(b / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(b / 1024))} KB`);

/**
 * Extensions / Templates → History: saved versions of the whole package (restore, download) and its edited files.
 */
export default function History({ package: pkg, snapshots, files, keep, can, settingsUrl }) {
    const [confirm, setConfirm] = useState(null);
    const [busy, setBusy] = useState(false);
    const kind = pkg.type === 'template' ? __('template') : __('extension');

    const restore = () => {
        setBusy(true);
        router.post(`/admin/package-history/snapshots/${confirm.id}/restore`, {}, { preserveScroll: true, onFinish: () => { setBusy(false); setConfirm(null); } });
    };

    return (
        <AdminLayout title={__('History')}>
            <PageHeader
                title={<>{__('History')}: <span className="font-normal">{pkg.name}</span></>}
                description={__('Version :version installed now.').replace(':version', pkg.version || '?')}
                actions={<>
                    {can.restore && (
                        <Button variant="secondary" icon={Save} onClick={() => router.post(`/admin/package-history/${pkg.type}/${pkg.slug}`, {}, { preserveScroll: true })}>
                            {__('Save a copy now')}
                        </Button>
                    )}
                    <Button variant="secondary" href={pkg.back} icon={ArrowLeft}>{pkg.type === 'template' ? __('Templates') : __('Extensions')}</Button>
                </>}
            />

            <div className="grid gap-5 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
                <Card title={__('Saved versions')} bodyClassName="p-0">
                    <p className="border-b border-slate-100 px-4 py-3 text-sm text-slate-600">
                        {__('A copy of every file is saved before the :kind is updated, replaced by an upload, or restored. The newest :n are kept.').replace(':kind', kind).replace(':n', keep.snapshots)}
                        {keep.snapshots === 0 && <> {__('Saved versions are turned off.')} <a href={settingsUrl} className="text-brand-600 underline">{__('Configuration → Writing')}</a></>}
                    </p>
                    {snapshots.length === 0 ? (
                        <p className="px-4 py-6 text-center text-sm text-slate-500">{__('No saved versions yet.')}</p>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {snapshots.map((s) => (
                                <li key={s.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-medium text-slate-900">{__('Version :v').replace(':v', s.version || '?')}</span>
                                            {s.version === pkg.version && <Badge>{__('same as installed')}</Badge>}
                                            <span className="text-xs text-slate-500">{size(s.size)}</span>
                                        </div>
                                        <div className="text-xs text-slate-500" title={s.date}>{[s.note, s.ago, s.author?.name].filter(Boolean).join(' · ')}</div>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Button variant="secondary" size="sm" href={s.download} external icon={Download} aria-label={__('Download version :v').replace(':v', s.version || '')}>{__('Download')}</Button>
                                        {can.restore && <Button size="sm" icon={RotateCcw} onClick={() => setConfirm(s)}>{__('Restore')}</Button>}
                                        {can.restore && (
                                            <button type="button" className="rounded p-1.5 text-slate-400 hover:bg-red-50 hover:text-red-600" aria-label={__('Delete this saved version')}
                                                onClick={() => window.confirm(__('Delete this saved version?')) && router.delete(`/admin/package-history/snapshots/${s.id}`, { preserveScroll: true })}>
                                                <Trash2 className="size-4" />
                                            </button>
                                        )}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>

                <Card title={__('Edited files')} bodyClassName="p-0">
                    <p className="border-b border-slate-100 px-4 py-3 text-sm text-slate-600">
                        {__('Files changed in the :kind file editor. Open one to compare its revisions and restore one (the newest :n of each file are kept).').replace(':kind', kind).replace(':n', keep.files)}
                    </p>
                    {files.length === 0 ? (
                        <p className="px-4 py-6 text-center text-sm text-slate-500">{__('No files have been edited.')}</p>
                    ) : (
                        <ul className="divide-y divide-slate-100">
                            {files.map((f) => (
                                <li key={f.path} className="px-4 py-2.5">
                                    {can.edit ? (
                                        <Link href={f.edit_url} className="flex items-center gap-2 font-mono text-xs text-brand-700 hover:underline"><FileCode className="size-3.5 shrink-0" />{f.path}</Link>
                                    ) : (
                                        <span className="flex items-center gap-2 font-mono text-xs"><FileCode className="size-3.5 shrink-0" />{f.path}</span>
                                    )}
                                    <div className="mt-0.5 text-xs text-slate-500">
                                        {(f.count === 1 ? __('1 revision') : __(':n revisions').replace(':n', f.count))} · {__('last :when').replace(':when', f.ago || '')}{f.author ? ` · ${f.author.name}` : ''}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            <Modal
                open={!!confirm}
                onClose={() => setConfirm(null)}
                size="sm"
                title={__('Restore version :v?').replace(':v', confirm?.version || '?')}
                footer={<>
                    <Button variant="secondary" onClick={() => setConfirm(null)}>{__('Cancel')}</Button>
                    <Button icon={RotateCcw} loading={busy} onClick={restore}>{__('Restore')}</Button>
                </>}
            >
                <p className="text-sm text-slate-700">{__('All files of :name go back to how they were on :date.').replace(':name', pkg.name).replace(':date', confirm?.date || '')}</p>
                <p className="mt-2 text-sm text-slate-700">{__('The files there now are saved first, so you can undo this.')}</p>
                {pkg.type === 'extension' && (
                    <p className="mt-2 text-sm text-amber-800">{__('Only files change: the extension’s data and database tables stay as they are. If the newer version changed them, check that the older one still works with them.')}</p>
                )}
            </Modal>
        </AdminLayout>
    );
}
