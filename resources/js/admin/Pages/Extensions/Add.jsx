/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { FilePlus2, PackageCheck, Store, UploadCloud } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, Card, Checkbox, FieldError, FormRow, Input, PageHeader, Textarea } from '../../Components/ui';
import { __ } from '../../../shared/i18n';
import PackageDirectoryBrowser from '../../Components/PackageDirectory';

export default function AddExtension({ maxUploadMb, directory = null, canActivate = true }) {
    const [tab, setTab] = useState(directory ? 'browse' : 'upload');
    const upload = useForm({ package: null, overwrite: false, activate: true });
    const create = useForm({ name: '', description: '', author: '' });
    const held = usePage().props.flash?.requirements;

    return (
        <AdminLayout title={__("Add Extension")}>
            <PageHeader title={__("Add Extensions")} description={__("Extensions add features to your site. Install one from the BoholwebCMS directory, upload an extension packaged as a .zip, or generate a starter extension and build your own.")} />

            <div role="tablist" aria-label={__("Ways to add an extension")} className="mb-5 flex gap-1 border-b border-slate-200">
                {[['browse', __("Browse the directory"), Store], ['upload', __("Upload or create"), UploadCloud]].map(([key, label, Icon]) => (
                    <button key={key} type="button" role="tab" aria-selected={tab === key} onClick={() => setTab(key)}
                        className={'-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2 text-sm font-medium ' + (tab === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-600 hover:text-slate-900')}>
                        <Icon className="size-4" /> {label}
                    </button>
                ))}
            </div>

            {held ? <DependencyCard held={held} /> : null}

            {tab === 'browse' ? (
                <PackageDirectoryBrowser type="extension" directory={directory} canActivate={canActivate} refreshUrl="/admin/extensions/add" />
            ) : (
            <div className="grid gap-6 xl:grid-cols-2">
                <Card title={<span className="flex items-center gap-2"><UploadCloud className="size-4" /> {__("Upload Extension")}</span>}>
                    <p className="mb-4 text-sm text-slate-600">{__("Upload an extension packaged as a .zip file. Tick “Replace” to update an extension you already have.")}</p>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            upload.post('/admin/extensions/upload', { forceFormData: true });
                        }}
                        className="space-y-4"
                    >
                        <label
                            className="flex cursor-pointer flex-col items-center gap-2 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-4 py-8 text-center hover:bg-slate-100"
                            onDragOver={(e) => e.preventDefault()}
                            onDrop={(e) => {
                                e.preventDefault();
                                upload.setData('package', e.dataTransfer.files[0]);
                            }}
                        >
                            <UploadCloud className="size-8 text-slate-400" />
                            <span className="text-sm text-slate-600">{upload.data.package ? upload.data.package.name : 'Drop a .zip here or click to choose'}</span>
                            <span className="text-xs text-slate-400">{__("Max")} {maxUploadMb} MB</span>
                            <input type="file" accept=".zip" className="hidden" onChange={(e) => upload.setData('package', e.target.files[0])} />
                        </label>
                        <FieldError message={upload.errors.package} />
                        <div className="flex flex-col gap-2">
                            <Checkbox label={__("Activate after installing")} checked={upload.data.activate} onChange={(e) => upload.setData('activate', e.target.checked)} />
                            <Checkbox label={__("Replace the current version if this extension is already installed")} checked={upload.data.overwrite} onChange={(e) => upload.setData('overwrite', e.target.checked)} />
                        </div>
                        {upload.progress && (
                            <div className="h-2 overflow-hidden rounded bg-slate-100">
                                <div className="h-full bg-brand-600" style={{ width: `${upload.progress.percentage}%` }} />
                            </div>
                        )}
                        <Button type="submit" disabled={!upload.data.package} loading={upload.processing}>
                            {__("Install Now")}
                        </Button>
                    </form>
                </Card>

                <Card title={<span className="flex items-center gap-2"><FilePlus2 className="size-4" /> {__("Create a New Extension")}</span>}>
                    <p className="mb-2 text-sm text-slate-600">
                        {__("Generates")} <code className="rounded bg-slate-100 px-1">content/extensions/your-extension/your-extension.php</code> {__("with a header, an activation hook, an example shortcode and an admin page — then opens it in the Extension File Editor.")}
                    </p>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            create.post('/admin/extensions/create');
                        }}
                    >
                        <FormRow label={__("Extension name")} error={create.errors.name}>
                            <Input value={create.data.name} onChange={(e) => create.setData('name', e.target.value)} placeholder={__("My Awesome Extension")} />
                        </FormRow>
                        <FormRow label={__("Description")}>
                            <Textarea rows={2} value={create.data.description} onChange={(e) => create.setData('description', e.target.value)} />
                        </FormRow>
                        <FormRow label={__("Author")}>
                            <Input value={create.data.author} onChange={(e) => create.setData('author', e.target.value)} />
                        </FormRow>
                        <div className="pt-3">
                            <Button type="submit" variant="secondary" loading={create.processing}>
                                {__("Create Extension")}
                            </Button>
                        </div>
                    </form>
                </Card>
            </div>
            )}
        </AdminLayout>
    );
}

/**
 * Install → check the manifest → it needs other extensions → are they installed?
 * No: show what is needed, and offer to install them from the directory first (or install anyway).
 */
function DependencyCard({ held }) {
    const [busy, setBusy] = useState(null);
    const go = (mode) => {
        setBusy(mode);
        router.post('/admin/extensions/install-pending', { token: held.token, mode }, { preserveScroll: true, onFinish: () => setBusy(null) });
    };
    const fromDirectory = held.missing.filter((m) => m.in_directory && !m.installed);
    return (
        <section className="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-4" aria-labelledby="dep-title">
            <h2 id="dep-title" className="flex items-center gap-2 text-sm font-semibold text-amber-900">
                <PackageCheck className="size-4" /> {held.name}{held.version ? ` ${held.version}` : ''} {__('needs other extensions')}
            </h2>
            <ul className="mt-2 space-y-1 text-sm text-slate-800">
                {held.missing.map((m) => (
                    <li key={m.slug} className="flex flex-wrap items-baseline gap-x-2">
                        <span className="font-medium">{m.name}</span>
                        <span className="text-slate-600">{m.wants}</span>
                        <span className="text-xs text-slate-500">
                            {m.installed ? `${__('installed:')} ${m.installed} — ${__('update it first')}`
                                : m.in_directory ? `${__('available in the directory:')} ${m.directory_version}`
                                    : m.directory_version ? `${__('the directory has')} ${m.directory_version}, ${__('which doesn’t fit')}`
                                        : __('not in the directory — upload it first')}
                        </span>
                    </li>
                ))}
            </ul>
            <div className="mt-3 flex flex-wrap items-center gap-2">
                {held.can_resolve ? (
                    <Button size="sm" loading={busy === 'dependencies'} disabled={!!busy} onClick={() => go('dependencies')}>
                        {__('Install')} {fromDirectory.map((m) => m.name).join(', ')} {__('and')} {held.name}
                    </Button>
                ) : null}
                <Button size="sm" variant="secondary" loading={busy === 'anyway'} disabled={!!busy} onClick={() => go('anyway')}>
                    {__('Install anyway')}
                </Button>
                <Button size="sm" variant="ghost" disabled={!!busy} onClick={() => go('cancel')}>{__('Cancel')}</Button>
                <span className="text-xs text-slate-600">{__('“Install anyway” adds the files, but it can’t be activated until what it needs is installed.')}</span>
            </div>
        </section>
    );
}
