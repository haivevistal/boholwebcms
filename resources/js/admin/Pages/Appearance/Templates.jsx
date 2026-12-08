/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { AlertTriangle, LayoutTemplate, RefreshCw, Upload } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, Checkbox, cx, Modal } from '../../Components/ui';
import { __ } from '../../../shared/i18n';
import PackageDirectoryBrowser, { LicenseBadge, LicenseModal, UpdateDetails, UpdateNotice } from '../../Components/PackageDirectory';

export default function Templates({ templates, can, updateMeta = {}, directory, licenses = {} }) {
    const [licenseFor, setLicenseFor] = useState(null);
    const [showUpload, setShowUpload] = useState(false);
    const [addTab, setAddTab] = useState('browse');
    const [details, setDetails] = useState(null);
    const [notes, setNotes] = useState(null);
    const [updating, setUpdating] = useState(null);
    const withUpdates = templates.filter((t) => t.update);

    // The directory is loaded only when "Add New Template → Browse" is open.
    useEffect(() => {
        if (showUpload && addTab === 'browse' && directory === undefined) router.reload({ only: ['directory'] });
    }, [showUpload, addTab, directory]);

    const updateNow = (slugs) => {
        setUpdating(slugs.join(','));
        router.post('/admin/templates/update', { templates: slugs }, { preserveScroll: true, onFinish: () => setUpdating(null) });
    };
    const active = templates.find((t) => t.active);
    const sorted = [...templates].sort((a, b) => (b.active ? 1 : 0) - (a.active ? 1 : 0));

    return (
        <AdminLayout title={__("Templates")}>
            <div className="mb-6 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{__("Templates")}</h1>
                <Badge>{templates.length}</Badge>
                {can.install && (
                    <Button variant="secondary" size="sm" icon={Upload} onClick={() => setShowUpload((s) => !s)} aria-expanded={showUpload}>
                        {__("Add New Template")}
                    </Button>
                )}
                {can.update && (
                    <div className="ml-auto flex items-center gap-3 text-xs text-slate-500">
                        {updateMeta.checked_at ? <span>{__("Last checked")} {new Date(updateMeta.checked_at).toLocaleString()}</span> : null}
                        <Button variant="secondary" size="sm" icon={RefreshCw} onClick={() => router.post('/admin/templates/check-updates', {}, { preserveScroll: true })}>
                            {__("Check for updates")}
                        </Button>
                        {withUpdates.length > 1 && (
                            <Button size="sm" loading={updating === withUpdates.map((t) => t.slug).join(',')} onClick={() => updateNow(withUpdates.map((t) => t.slug))}>
                                {__("Update all")} ({withUpdates.length})
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {showUpload && (
                <Card className="mb-6">
                    <div role="tablist" aria-label={__("Ways to add a template")} className="mb-4 flex gap-1 border-b border-slate-200">
                        {[['browse', __("Browse the directory")], ['upload', __("Upload a .zip")]].map(([key, label]) => (
                            <button key={key} type="button" role="tab" aria-selected={addTab === key} onClick={() => setAddTab(key)}
                                className={'-mb-px border-b-2 px-3 py-2 text-sm font-medium ' + (addTab === key ? 'border-brand-600 text-brand-700' : 'border-transparent text-slate-600 hover:text-slate-900')}>
                                {label}
                            </button>
                        ))}
                    </div>
                    {addTab === 'browse'
                        ? (directory === undefined ? <p className="text-sm text-slate-500">{__("Loading the directory…")}</p>
                            : <PackageDirectoryBrowser type="template" directory={directory} canActivate={can.switch} canUpdate={can.update} refreshUrl="/admin/templates" />)
                        : <UploadBox />}
                </Card>
            )}

            <div className="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
                {sorted.map((template) => (
                    <article key={template.slug} className={cx('group overflow-hidden rounded-xl border bg-white shadow-sm', template.active ? 'border-brand-500 ring-2 ring-brand-500/30' : 'border-slate-200')}>
                        <button type="button" onClick={() => setDetails(template)} className="relative block aspect-[4/3] w-full overflow-hidden bg-slate-100">
                            {template.screenshot ? (
                                <img src={template.screenshot} alt="" className="size-full object-cover object-top transition-transform duration-500 group-hover:scale-[1.02]" />
                            ) : (
                                <span className="grid size-full place-items-center text-slate-300">
                                    <LayoutTemplate className="size-12" />
                                </span>
                            )}
                            <span className="absolute inset-0 grid place-items-center bg-slate-900/50 text-sm font-medium text-white opacity-0 transition group-hover:opacity-100">{__("Template Details")}</span>
                        </button>
                        <div className={cx('flex items-center justify-between gap-2 px-4 py-3', template.active && 'bg-slate-900 text-white')}>
                            <div className="min-w-0">
                                <h2 className="truncate font-semibold">
                                    {template.active && <span className="font-normal opacity-70">{__("Active:")} </span>}
                                    {template.name}
                                </h2>
                                <LicenseBadge info={licenses[template.slug]} />
                                {!template.built && (
                                    <p className="flex items-center gap-1 text-xs text-amber-600">
                                        <AlertTriangle className="size-3" /> {__("Bundle not built")}
                                    </p>
                                )}
                            </div>
                            {template.active ? (
                                can.customize && (
                                    <Button size="sm" href="/admin/customize">
                                        {__("Site Designer")}
                                    </Button>
                                )
                            ) : (
                                <div className="flex gap-2">
                                    <Button size="sm" variant="secondary" onClick={() => router.post(`/admin/templates/${template.slug}/activate`, {}, { preserveScroll: true })}>
                                        {__("Activate")}
                                    </Button>
                                </div>
                            )}
                        </div>
                        {template.update && (
                            <UpdateNotice
                                className="border-t border-amber-200"
                                name={template.name}
                                update={template.update}
                                type="template"
                                canUpdate={!!can.update}
                                licensed={!template.update.paid || !!licenses[template.slug]?.license?.valid}
                                updating={(updating ?? '').split(',').includes(template.slug)}
                                onDetails={() => setNotes(template)}
                                onUpdate={() => updating === null && updateNow([template.slug])}
                                onLicense={() => setLicenseFor(template)}
                            />
                        )}
                    </article>
                ))}
            </div>

            {details && (
                <Modal
                    open
                    onClose={() => setDetails(null)}
                    size="lg"
                    title={details.name}
                    footer={
                        <>
                            {!details.active && can.delete && (
                                <Button
                                    variant="danger-ghost"
                                    className="mr-auto"
                                    onClick={() => window.confirm(`Delete the ${details.name} template? This removes its files.`) && router.delete(`/admin/templates/${details.slug}`, { onSuccess: () => setDetails(null) })}
                                >
                                    {__("Delete")}
                                </Button>
                            )}
                            {can.history && (
                                <Button variant="secondary" href={`/admin/package-history/template/${encodeURIComponent(details.slug)}`}>{__("History")}</Button>
                            )}
                            {details.active ? (
                                <Button href="/admin/customize">{__("Site Designer")}</Button>
                            ) : (
                                <Button onClick={() => router.post(`/admin/templates/${details.slug}/activate`, {}, { onSuccess: () => setDetails(null) })}>{__("Activate")}</Button>
                            )}
                        </>
                    }
                >
                    <div className="grid gap-6 md:grid-cols-2">
                        <div className="overflow-hidden rounded-lg border border-slate-200 bg-slate-100">{details.screenshot && <img src={details.screenshot} alt="" className="w-full" />}</div>
                        <div className="space-y-3 text-sm">
                            <p className="text-slate-500">
                                {__("Version")} {details.version || '—'}
                                {details.update && (
                                    <>
                                        {' '}
                                        ·{' '}
                                        <button type="button" className="font-medium text-amber-700 hover:underline" onClick={() => { setNotes(details); setDetails(null); }}>
                                            {__("New version")} {details.update.version} {__("available")}
                                        </button>
                                    </>
                                )}
                                {details.author && (
                                    <>
                                        {' '}
                                        {__("· By")}{' '}
                                        {details.author_uri ? (
                                            <a href={details.author_uri} className="text-brand-600 hover:underline" target="_blank" rel="noreferrer">
                                                {details.author}
                                            </a>
                                        ) : (
                                            details.author
                                        )}
                                    </>
                                )}
                            </p>
                            {licenses[details.slug] && can.update && (
                                <p className="flex items-center gap-2">
                                    <LicenseBadge info={licenses[details.slug]} />
                                    <button type="button" className="text-brand-600 hover:underline" onClick={() => { setLicenseFor(details); setDetails(null); }}>{__("Manage license")}</button>
                                </p>
                            )}
                            {details.parent && <p className="rounded bg-sky-50 px-3 py-2 text-sky-800">{__("Child template, built on")} <strong>{details.parent}</strong>.</p>}
                            <p className="leading-relaxed text-slate-700">{details.description}</p>
                            {details.tags?.length > 0 && (
                                <div className="flex flex-wrap gap-1.5">
                                    {details.tags.map((t) => (
                                        <Badge key={t}>{t}</Badge>
                                    ))}
                                </div>
                            )}
                            {!details.built && (
                                <p className="rounded bg-amber-50 px-3 py-2 text-amber-800">
                                    {__("The template’s JavaScript bundle is missing. Build it with")} <code>npm run build:templates</code> {__("— the site falls back to a basic built-in template meanwhile.")}
                                </p>
                            )}
                        </div>
                    </div>
                </Modal>
            )}
            <LicenseModal open={!!licenseFor} onClose={() => setLicenseFor(null)} type="template" slug={licenseFor?.slug} name={licenseFor?.name} info={licenseFor ? licenses[licenseFor.slug] : null} />

            <UpdateDetails
                open={!!notes}
                onClose={() => setNotes(null)}
                title={notes ? `${notes.name} ${notes.update?.version ?? ''}` : ''}
                info={notes?.update}
                footer={notes && can.update && !notes.update?.problems?.length ? (
                    <Button loading={updating === notes.slug} onClick={() => { const slug = notes.slug; setNotes(null); updateNow([slug]); }}>{__("Update now")}</Button>
                ) : null}
            />
            {active && <span className="sr-only">{__("Active template:")} {active.name}</span>}
        </AdminLayout>
    );
}

function UploadBox() {
    const form = useForm({ package: null, overwrite: false });
    return (
        <Card className="mb-6" title={__("Upload Template")}>
            <p className="mb-3 text-sm text-slate-600">{__("Upload a template packaged as a .zip file to add it to your site.")}</p>
            <form
                className="flex flex-wrap items-center gap-3"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/admin/templates/upload', { forceFormData: true, onSuccess: () => form.reset() });
                }}
            >
                <input type="file" accept=".zip" onChange={(e) => form.setData('package', e.target.files[0])} className="text-sm file:mr-3 file:rounded file:border-0 file:bg-slate-100 file:px-3 file:py-2 file:text-sm" />
                <Checkbox label={__("Replace if it already exists")} checked={form.data.overwrite} onChange={(e) => form.setData('overwrite', e.target.checked)} />
                <Button type="submit" disabled={!form.data.package} loading={form.processing}>
                    {__("Install Now")}
                </Button>
            </form>
            {form.errors.package && <p className="mt-2 text-xs text-red-600">{form.errors.package}</p>}
        </Card>
    );
}
