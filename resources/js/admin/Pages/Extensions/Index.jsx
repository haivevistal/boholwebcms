/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router } from '@inertiajs/react';
import { Fragment, useState } from 'react';
import { Plug, RefreshCw } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, Card, cx, EmptyState, Notice, SearchBox, Select, StatusTabs } from '../../Components/ui';
import HtmlContent from '../../../shared/HtmlContent';
import { LicenseBadge, LicenseModal, UpdateDetails, UpdateNotice } from '../../Components/PackageDirectory';
import { __ } from '../../../shared/i18n';

export default function ExtensionsIndex({ extensions, counts, filters, can, updates = {}, updateMeta = {}, licenses = {}, directorySlugs = [] }) {
    const [licenseFor, setLicenseFor] = useState(null);
    const [selected, setSelected] = useState([]);
    const [details, setDetails] = useState(null);
    const [updating, setUpdating] = useState(null);
    const [bulk, setBulk] = useState('');
    const query = new URLSearchParams(typeof window !== 'undefined' ? window.location.search : '');

    const tabs = [
        { key: 'all', label: __("All"), count: counts.all },
        { key: 'active', label: __("Active"), count: counts.active },
        { key: 'inactive', label: __("Inactive"), count: counts.inactive },
        ...(counts.updates ? [{ key: 'updates', label: __("Update Available"), count: counts.updates }] : []),
    ];

    const updateNow = (slugs) => {
        setUpdating(slugs.join(','));
        router.post('/admin/extensions/update', { extensions: slugs }, { preserveScroll: true, onFinish: () => setUpdating(null) });
    };

    const act = (url, key, confirmMsg, extra = {}) => {
        if (confirmMsg && !window.confirm(confirmMsg)) return;
        router.post(url, { extension: key, ...extra }, { preserveScroll: true });
    };
    const nameOf = (slug) => extensions.find((e) => e.slug === slug)?.name || slug;
    const installed = (slug) => extensions.some((e) => e.slug === slug);

    return (
        <AdminLayout title={__("Extensions")}>
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <h1 className="text-2xl font-semibold tracking-tight">{__("Extensions")}</h1>
                {can.install && (
                    <Button href="/admin/extensions/add" variant="secondary" size="sm">
                        {__("Add New Extension")}
                    </Button>
                )}
                {can.update && (
                    <div className="ml-auto flex items-center gap-3 text-xs text-slate-500">
                        {updateMeta.checked_at ? <span>{__("Last checked")} {new Date(updateMeta.checked_at).toLocaleString()}</span> : null}
                        <Button variant="secondary" size="sm" icon={RefreshCw} onClick={() => router.post('/admin/extensions/check-updates', {}, { preserveScroll: true })}>
                            {__("Check for updates")}
                        </Button>
                        {Object.keys(updates).length > 1 && (
                            <Button size="sm" loading={updating === Object.keys(updates).join(',')} onClick={() => updateNow(Object.keys(updates))}>
                                {__("Update all")} ({Object.keys(updates).length})
                            </Button>
                        )}
                    </div>
                )}
            </div>

            {query.get('activated') && <Notice type="success" className="mb-4">{__("Extension activated.")}</Notice>}
            {query.get('deactivated') && <Notice type="success" className="mb-4">{__("Extension deactivated.")}</Notice>}

            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <StatusTabs tabs={tabs} active={filters.status || 'all'} buildHref={(key) => `/admin/extensions?status=${key}`} />
                <SearchBox value={filters.s} onSearch={(s) => router.get('/admin/extensions', { ...filters, s }, { preserveState: true })} placeholder={__("Search installed extensions")} />
            </div>

            <div className="mb-3 flex items-center gap-2">
                <Select value={bulk} onChange={(e) => setBulk(e.target.value)} className="w-44" placeholder={__("Bulk actions")} options={{ activate: __('Activate'), deactivate: __('Deactivate'), ...(can.update ? { update: __('Update') } : {}), ...(can.delete ? { delete: __('Delete') } : {}) }} />
                <Button
                    variant="secondary"
                    disabled={!bulk || !selected.length}
                    onClick={() => (bulk !== 'delete' || window.confirm(__("Delete the selected extensions and their data?"))) && router.post('/admin/extensions/bulk', { action: bulk, extensions: selected })}
                >
                    {__("Apply")}
                </Button>
            </div>

            <Card bodyClassName="p-0">
                <table className="w-full text-sm" data-view-columns="">
                    <thead className="border-b border-slate-200 bg-slate-50 text-left text-slate-600">
                        <tr>
                            <th className="w-10 px-4 py-2.5">
                                <input type="checkbox" className="rounded border-slate-300" checked={extensions.length > 0 && selected.length === extensions.length} onChange={(e) => setSelected(e.target.checked ? extensions.map((p) => p.key) : [])} />
                            </th>
                            <th className="w-72 px-3 py-2.5 font-medium">{__("Extension")}</th>
                            <th className="px-3 py-2.5 font-medium">{__("Description")}</th>
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-slate-100">
                        {extensions.map((p) => (
                            <Fragment key={p.key}>
                            <tr className={cx('align-top', p.active ? 'bg-brand-50/40' : '', updates[p.slug] && 'border-b-0 [&>td]:pb-2')}>
                                <td className={cx('px-4 py-3', p.active && 'border-l-4 border-brand-500 pl-3')}>
                                    <input type="checkbox" className="rounded border-slate-300" checked={selected.includes(p.key)} onChange={(e) => setSelected((s) => (e.target.checked ? [...s, p.key] : s.filter((x) => x !== p.key)))} />
                                </td>
                                <td className="px-3 py-3">
                                    <p className="flex flex-wrap items-center gap-2 font-semibold text-slate-900">{p.name} <LicenseBadge info={licenses[p.slug]} /></p>
                                    <div className="mt-1 flex flex-wrap gap-x-2 text-xs">
                                        {p.active ? (
                                            <button className="text-brand-600 hover:underline" onClick={() => act('/admin/extensions/deactivate', p.key)}>
                                                {__("Deactivate")}
                                            </button>
                                        ) : (p.problems || []).some((x) => x.code !== 'inactive') ? (
                                            <span className="text-slate-400" title={(p.problems || []).map((x) => x.message).join(' ')}>{__("Can't be activated")}</span>
                                        ) : (
                                            <button className="font-medium text-brand-600 hover:underline"
                                                onClick={() => act('/admin/extensions/activate', p.key, null, (p.problems || []).length ? { with_dependencies: true } : {})}>
                                                {__("Activate")}
                                            </button>
                                        )}
                                        {can.edit && (
                                            <>
                                                <span className="text-slate-300">|</span>
                                                <Link href={`/admin/extension-editor?extension=${encodeURIComponent(p.key)}`} className="text-brand-600 hover:underline">
                                                    {__("Edit")}
                                                </Link>
                                            </>
                                        )}
                                        {can.history && (
                                            <>
                                                <span className="text-slate-300">|</span>
                                                <Link href={`/admin/package-history/extension/${encodeURIComponent(p.slug)}`} className="text-brand-600 hover:underline">
                                                    {__("History")}
                                                </Link>
                                            </>
                                        )}
                                        {!p.active && can.delete && (
                                            <>
                                                <span className="text-slate-300">|</span>
                                                <button className="text-red-600 hover:underline" onClick={() => act('/admin/extensions/delete', p.key, `Delete ${p.name}? Its files and (if it has an uninstall routine) its data will be removed.`)}>
                                                    {__("Delete")}
                                                </button>
                                            </>
                                        )}
                                        {licenses[p.slug] && can.update && (
                                            <>
                                                <span className="text-slate-300">|</span>
                                                <button className="text-brand-600 hover:underline" onClick={() => setLicenseFor(p)}>
                                                    {__("License")}
                                                </button>
                                            </>
                                        )}
                                        {Object.entries(p.action_links || {}).map(([k, html]) => (
                                            <span key={k} className="flex gap-2">
                                                <span className="text-slate-300">|</span>
                                                <HtmlContent as="span" html={html} className="pm-html" />
                                            </span>
                                        ))}
                                    </div>
                                </td>
                                <td className="px-3 py-3 text-slate-700">
                                    <p>{p.description}</p>
                                    <p className="mt-1.5 text-xs text-slate-500">
                                        {__("Version")} {p.version || '—'}
                                        {p.author && (
                                            <>
                                                {' '}
                                                {__("| By")} {p.author_uri ? <a href={p.author_uri} className="text-brand-600 hover:underline" target="_blank" rel="noreferrer">{p.author}</a> : p.author}
                                            </>
                                        )}
                                        {updates[p.slug] && (
                                            <>
                                                {' '}
                                                | <button type="button" className="text-brand-600 hover:underline" onClick={() => setDetails(p)}>{__("View details")}</button>
                                            </>
                                        )}
                                        {p.uri && (
                                            <>
                                                {' '}
                                                | <a href={p.uri} className="text-brand-600 hover:underline" target="_blank" rel="noreferrer">{__("Visit extension site")}</a>
                                            </>
                                        )}
                                        {p.cms_range ? <> {__('| Works with')} {p.cms_range}</> : null}
                                    </p>
                                    <Requirements p={p} nameOf={nameOf} installed={installed} directorySlugs={directorySlugs} can={can} act={act} />
                                </td>
                            </tr>
                            {updates[p.slug] && (
                                <tr className={cx(p.active ? 'bg-brand-50/40' : '')}>
                                    <td className={cx(p.active && 'border-l-4 border-brand-500')} />
                                    <td colSpan={2} className="px-3 pb-3">
                                        <UpdateNotice
                                            name={p.name}
                                            update={updates[p.slug]}
                                            type="extension"
                                            canUpdate={!!can.update}
                                            licensed={!updates[p.slug].paid || !!licenses[p.slug]?.license?.valid}
                                            updating={updating === p.slug || (updating ?? '').split(',').includes(p.slug)}
                                            onDetails={() => setDetails(p)}
                                            onUpdate={() => updating === null && updateNow([p.slug])}
                                            onLicense={() => setLicenseFor(p)}
                                        />
                                    </td>
                                </tr>
                            )}
                            </Fragment>
                        ))}
                    </tbody>
                </table>
                {!extensions.length && (
                    <EmptyState icon={Plug} title={__("No extensions found.")}>
                        {__("Upload an extension .zip from")} <Link href="/admin/extensions/add" className="text-brand-600 hover:underline">{__("Add New Extension")}</Link>.
                    </EmptyState>
                )}
            </Card>

            <LicenseModal open={!!licenseFor} onClose={() => setLicenseFor(null)} type="extension" slug={licenseFor?.slug} name={licenseFor?.name} info={licenseFor ? licenses[licenseFor.slug] : null} />

            <UpdateDetails
                open={!!details}
                onClose={() => setDetails(null)}
                title={details ? `${details.name} ${updates[details.slug]?.version ?? ''}` : ''}
                info={details ? updates[details.slug] : null}
                footer={details && can.update && !updates[details.slug]?.problems?.length ? (
                    <Button loading={updating === details.slug} onClick={() => { const slug = details.slug; setDetails(null); updateNow([slug]); }}>{__("Update now")}</Button>
                ) : null}
            />
        </AdminLayout>
    );
}

/** Requires / Required by, and what stops activation, with the fix next to it (from extension.json dependencies). */
function Requirements({ p, nameOf, installed, directorySlugs, can, act }) {
    const deps = Object.entries(p.dependencies || {});
    const problems = p.problems || [];
    const onlyInactive = problems.length > 0 && problems.every((x) => x.code === 'inactive');
    const missing = problems.filter((x) => x.code === 'missing' && x.slug);
    if (!deps.length && !p.required_by?.length && !problems.length) return null;
    return (
        <div className="mt-1.5 space-y-1.5 text-xs">
            {deps.length ? (
                <p className="text-slate-600">
                    <span className="font-medium text-slate-700">{__('Requires:')}</span>{' '}
                    {deps.map(([slug, c], i) => (
                        <span key={slug}>
                            {i ? ', ' : ''}
                            <span className={installed(slug) ? '' : 'text-red-700'}>{nameOf(slug)}</span>
                            {c && c !== '*' ? <span className="text-slate-500"> {c}</span> : null}
                        </span>
                    ))}
                </p>
            ) : null}
            {p.required_by?.length ? (
                <p className="text-slate-600"><span className="font-medium text-slate-700">{__('Required by:')}</span> {p.required_by.join(', ')}</p>
            ) : null}
            {problems.length ? (
                <div className="rounded-md border-l-4 border-red-500 bg-red-50 px-3 py-2 text-red-900" role="note">
                    {problems.map((x, i) => <p key={i}>{x.message}</p>)}
                    <div className="mt-1.5 flex flex-wrap gap-2">
                        {!p.active && onlyInactive ? (
                            <button type="button" className="font-medium text-brand-700 underline" onClick={() => act('/admin/extensions/activate', p.key, null, { with_dependencies: true })}>
                                {__('Activate with')} {problems.map((x) => nameOf(x.slug)).join(', ')}
                            </button>
                        ) : null}
                        {can.install && missing.filter((x) => directorySlugs.includes(x.slug)).map((x) => (
                            <button key={x.slug} type="button" className="font-medium text-brand-700 underline"
                                onClick={() => router.post('/admin/extensions/install', { slug: x.slug }, { preserveScroll: true })}>
                                {__('Install')} {x.slug} {__('from the directory')}
                            </button>
                        ))}
                    </div>
                </div>
            ) : null}
        </div>
    );
}
