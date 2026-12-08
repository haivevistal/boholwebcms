/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { router } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Download, ExternalLink, KeyRound, LayoutTemplate, Plug, RefreshCw, Search, ShoppingCart, Star } from 'lucide-react';
import { Badge, Button, cx, EmptyState, Input, Modal, Notice, Select, Spinner } from './ui';
import { __ } from '../../shared/i18n';

const formatSize = (bytes) => (bytes > 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : bytes > 0 ? `${Math.max(1, Math.round(bytes / 1024))} KB` : '');

/** "View details" for an available update or a directory package: version, requirements and release notes. */
export function UpdateDetails({ open, onClose, title, info, footer }) {
    if (!open || !info) return null;
    return (
        <Modal open onClose={onClose} title={title} size="lg" footer={footer}>
            <dl className="mb-4 grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1.5 text-sm">
                {info.current ? (<><dt className="text-slate-500">{__('Installed')}</dt><dd>{info.current}</dd></>) : null}
                <dt className="text-slate-500">{__('Version')}</dt><dd className="font-medium">{info.version}</dd>
                {info.released ? (<><dt className="text-slate-500">{__('Released')}</dt><dd>{info.released}</dd></>) : null}
                {info.requires ? (<><dt className="text-slate-500">{__('Requires BoholwebCMS')}</dt><dd>{info.requires}+</dd></>) : null}
                {info.requires_php ? (<><dt className="text-slate-500">{__('Requires PHP')}</dt><dd>{info.requires_php}+</dd></>) : null}
                {info.size ? (<><dt className="text-slate-500">{__('Download size')}</dt><dd>{formatSize(info.size)}</dd></>) : null}
                {info.official ? (<><dt className="text-slate-500">{__('Source')}</dt><dd>{__('Official directory · signed')}</dd></>) : null}
            </dl>
            {info.problems?.length ? <Notice type="warning" className="mb-4">{info.problems.join(' ')}</Notice> : null}
            <h3 className="mb-2 text-sm font-semibold text-slate-800">{__('What’s new')}</h3>
            {info.changelog
                ? <pre className="max-h-80 overflow-auto whitespace-pre-wrap rounded-md bg-slate-50 p-3 font-sans text-sm leading-relaxed text-slate-700">{info.changelog}</pre>
                : <p className="text-sm text-slate-500">{__('No release notes were published for this version.')}</p>}
            {info.info_url || info.website ? (
                <p className="mt-3 text-sm">
                    <a href={info.info_url || info.website} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-brand-600 hover:underline">
                        {__('More information')} <ExternalLink className="size-3.5" />
                    </a>
                </p>
            ) : null}
        </Modal>
    );
}
/**
 * The yellow notice shown under an installed package that has a newer version:
 *   "There is a new version of X available. View version 2.6.8 details or update now."
 * Paid packages without a valid key get:
 *   "… Automatic update is unavailable for this extension. Enter valid license key for automatic updates."
 */
export function UpdateNotice({ name, update, type = 'extension', canUpdate = true, licensed = true, updating = false, onDetails, onUpdate, onLicense, className }) {
    if (!update) return null;
    const needsLicense = !!update.paid && !licensed;
    const otherProblems = needsLicense ? [] : update.problems || [];
    const blocked = needsLicense || otherProblems.length > 0;
    const link = 'text-brand-700 underline underline-offset-2 hover:text-brand-900';
    return (
        <div className={cx('flex items-start gap-2 border-l-4 border-amber-400 bg-amber-50 px-3 py-2.5 text-[13px] text-slate-700', className)} role="status">
            <RefreshCw className={cx('mt-0.5 size-4 shrink-0 text-red-600', updating && 'animate-spin')} aria-hidden />
            <p className="leading-relaxed">
                {updating ? (
                    <>{__('Updating')} {name}…</>
                ) : (
                    <>
                        {__('There is a new version of')} {name} {__('available.')}{' '}
                        <button type="button" className={link} onClick={onDetails}>
                            {__('View version')} {update.version} {__('details')}
                        </button>
                        {canUpdate && !blocked ? (
                            <>
                                {' '}{__('or')}{' '}
                                <button type="button" className={link} onClick={onUpdate}>{__('update now')}</button>.
                            </>
                        ) : '.'}
                        {needsLicense ? (
                            <>
                                {' '}<em>{type === 'template' ? __('Automatic update is unavailable for this template.') : __('Automatic update is unavailable for this extension.')}</em>{' '}
                                {canUpdate ? (
                                    <button type="button" className={cx(link, 'font-semibold')} onClick={onLicense}>{__('Enter valid license key for automatic updates.')}</button>
                                ) : null}
                                {update.buy_url ? (
                                    <>{' '}<a href={update.buy_url} target="_blank" rel="noreferrer" className={link}>{__('Get a license')}</a>.</>
                                ) : null}
                            </>
                        ) : null}
                        {otherProblems.length ? <> <em>{__('Automatic update is unavailable:')}</em> {otherProblems.join(' ')}</> : null}
                    </>
                )}
            </p>
        </div>
    );
}

const LICENSE_LABEL = { active: 'Active', expired: 'Expired', revoked: 'Revoked', invalid: 'Not valid', limit: 'Site limit reached', inactive: 'Removed from this site' };

/** Small badge for a package's license state. */
export function LicenseBadge({ info }) {
    if (!info) return null;
    const l = info.license;
    if (l?.valid) return <Badge color="green">{__('Licensed')}</Badge>;
    if (l) return <Badge color="red">{__(LICENSE_LABEL[l.status] || 'Not valid')}</Badge>;
    return info.paid ? <Badge color="amber">{__('License needed')}</Badge> : null;
}

/**
 * The License window: enter a key, re-check it, or remove it from this site (frees the site slot).
 * Posts to /admin/extensions/license or /admin/templates/license.
 */
export function LicenseModal({ open, onClose, type, slug, name, info }) {
    const [key, setKey] = useState('');
    const [busy, setBusy] = useState(false);
    if (!open) return null;
    const base = type === 'template' ? '/admin/templates' : '/admin/extensions';
    const l = info?.license;
    const post = (action) => {
        setBusy(true);
        router.post(`${base}/license`, { slug, action, key }, { preserveScroll: true, onFinish: () => setBusy(false), onSuccess: () => { setKey(''); if (action !== 'check') onClose(); } });
    };

    return (
        <Modal open onClose={onClose} title={`${name} — ${__('License')}`} footer={
            <>
                {l ? <Button variant="danger-ghost" className="mr-auto" disabled={busy} onClick={() => window.confirm(__('Remove the license from this site? You can then use the key on another site. Updates stop until a key is entered again.')) && post('deactivate')}>{__('Remove from this site')}</Button> : null}
                {l ? <Button variant="secondary" disabled={busy} onClick={() => post('check')}>{__('Check again')}</Button> : null}
                <Button disabled={busy || key.trim().length < 12} loading={busy} onClick={() => post('activate')}>{l ? __('Replace key') : __('Activate')}</Button>
            </>
        }>
            {l ? (
                <dl className="mb-4 grid grid-cols-[max-content_1fr] gap-x-4 gap-y-1.5 text-sm">
                    <dt className="text-slate-500">{__('Status')}</dt><dd><LicenseBadge info={info} /></dd>
                    <dt className="text-slate-500">{__('Key')}</dt><dd><code>{l.hint}</code></dd>
                    {l.customer ? (<><dt className="text-slate-500">{__('Licensed to')}</dt><dd>{l.customer}</dd></>) : null}
                    <dt className="text-slate-500">{__('Expires')}</dt><dd>{l.expires_at ? new Date(l.expires_at).toLocaleDateString() : __('Never')}</dd>
                    {l.sites ? (<><dt className="text-slate-500">{__('Sites')}</dt><dd>{l.sites.used} {__('of')} {l.sites.max || '∞'} {__('used')}</dd></>) : null}
                    {l.checked_at ? (<><dt className="text-slate-500">{__('Last checked')}</dt><dd>{new Date(l.checked_at).toLocaleString()}</dd></>) : null}
                </dl>
            ) : (
                <p className="mb-4 text-sm text-slate-600">
                    {info?.paid ? __('This is a paid package. Enter the license key from your purchase email to install updates.') : __('Enter a license key for this package.')}
                    {info?.buy_url ? <> {' '}<a href={info.buy_url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">{__('Buy a license')}{info.price ? ` (${info.price})` : ''}</a></> : null}
                </p>
            )}
            {l?.message ? <Notice type="warning" className="mb-4">{l.message}</Notice> : null}
            <label htmlFor="license-key" className="mb-1 block text-sm font-medium text-slate-700">{l ? __('New license key') : __('License key')}</label>
            <Input id="license-key" value={key} autoComplete="off" spellCheck={false} placeholder="BWCMS-XXXX-XXXX-XXXX-XXXX" onChange={(e) => setKey(e.target.value)} />
            <p className="mt-2 text-xs text-slate-500">{__('The key is checked with boholwebcms.com and stored encrypted on this site. Each key works on a limited number of sites.')}</p>
        </Modal>
    );
}

/**
 * Browse and install packages from the official directory.
 *
 * @param type      'extension' | 'template'
 * @param directory { items, error, page, checked_at } from PackageDirectory::forScreen()
 */
export default function PackageDirectoryBrowser({ type, directory, canActivate = true, canUpdate = true, refreshUrl }) {
    const [query, setQuery] = useState('');
    const [tag, setTag] = useState('');
    const [busy, setBusy] = useState(null);
    const [details, setDetails] = useState(null);
    const [keyFor, setKeyFor] = useState(null);
    const [licenseKey, setLicenseKey] = useState('');
    const isTemplate = type === 'template';
    const base = isTemplate ? '/admin/templates' : '/admin/extensions';
    const items = directory?.items || [];

    // Searching asks boholwebcms.com (all published packages); the server falls back to the downloaded list.
    const [price, setPrice] = useState('');
    const [sort, setSort] = useState('relevance');
    const [results, setResults] = useState(null);
    const [searching, setSearching] = useState(false);
    const [round, setRound] = useState(0);
    const seq = useRef(0);
    const filtering = query.trim() !== '' || tag !== '' || price !== '' || sort !== 'relevance';

    const fetchPage = (page, append) => {
        const id = ++seq.current;
        setSearching(true);
        return axios.get(`/admin/directory/${type}/search`, { params: { q: query.trim() || undefined, tag: tag || undefined, price: price || undefined, sort, page } })
            .then((r) => {
                if (id !== seq.current) return;
                setResults((prev) => (append && prev ? { ...r.data, items: [...prev.items, ...r.data.items] } : r.data));
            })
            .catch(() => id === seq.current && setResults({ items: [], total: 0, pages: 1, page: 1, tags: [], error: __('The search failed. Try again.') }))
            .finally(() => id === seq.current && setSearching(false));
    };

    useEffect(() => {
        if (!filtering) {
            seq.current++;
            setResults(null);
            setSearching(false);
            return undefined;
        }
        const t = setTimeout(() => fetchPage(1, false), query ? 300 : 0);
        return () => clearTimeout(t);
    }, [query, tag, price, sort, round]); // eslint-disable-line react-hooks/exhaustive-deps

    const tags = useMemo(() => [...new Set([...items.flatMap((i) => i.tags || []), ...(results?.tags || [])])].sort().slice(0, 24), [items, results]);
    const visible = results ? results.items : items;

    const done = () => { setBusy(null); setKeyFor(null); setLicenseKey(''); if (filtering) setRound((n) => n + 1); };
    const install = (item, activate, key = '') => {
        setBusy(item.slug);
        router.post(`${base}/install`, { slug: item.slug, activate, license_key: key || undefined }, { preserveScroll: true, onFinish: done });
    };
    const update = (item) => {
        setBusy(item.slug);
        router.post(`${base}/update`, isTemplate ? { templates: [item.slug] } : { extensions: [item.slug] }, { preserveScroll: true, onFinish: done });
    };

    if (!directory) {
        return <Notice type="info">{__('The directory is turned off on this site (CMS_DIRECTORY_ENABLED).')}</Notice>;
    }

    const Fallback = isTemplate ? LayoutTemplate : Plug;

    return (
        <div>
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <div className="relative w-full max-w-sm">
                    <Search className="pointer-events-none absolute left-3 top-1/2 size-4 -translate-y-1/2 text-slate-400" />
                    <label htmlFor={`dir-search-${type}`} className="sr-only">{isTemplate ? __('Search templates') : __('Search extensions')}</label>
                    <Input id={`dir-search-${type}`} type="search" className="pl-9" value={query} onChange={(e) => setQuery(e.target.value)}
                        placeholder={isTemplate ? __('Search all templates on boholwebcms.com…') : __('Search all extensions on boholwebcms.com…')} />
                    {searching ? <Spinner className="absolute right-3 top-1/2 size-4 -translate-y-1/2" /> : null}
                </div>
                <label className="sr-only" htmlFor={`dir-price-${type}`}>{__('Price')}</label>
                <Select id={`dir-price-${type}`} value={price} onChange={(e) => setPrice(e.target.value)} className="w-36"
                    options={[{ value: '', label: __('Free & paid') }, { value: 'free', label: __('Free') }, { value: 'paid', label: __('Paid') }]} />
                <label className="sr-only" htmlFor={`dir-sort-${type}`}>{__('Sort by')}</label>
                <Select id={`dir-sort-${type}`} value={sort} onChange={(e) => setSort(e.target.value)} className="w-40"
                    options={[{ value: 'relevance', label: __('Best match') }, { value: 'popular', label: __('Most installed') }, { value: 'newest', label: __('Newest') }, { value: 'updated', label: __('Recently updated') }, { value: 'name', label: __('Name') }]} /> 
                <div className="w-full" />
                {tags.length ? (
                    <div className="flex flex-wrap gap-1.5" role="group" aria-label={__('Filter by tag')}>
                        {tags.map((t) => (
                            <button key={t} type="button" aria-pressed={tag === t} onClick={() => setTag(tag === t ? '' : t)}
                                className={cx('rounded-full border px-2.5 py-0.5 text-xs', tag === t ? 'border-brand-500 bg-brand-50 text-brand-700' : 'border-slate-200 text-slate-600 hover:bg-slate-50')}>
                                {t}
                            </button>
                        ))}
                    </div>
                ) : null}
                <div className="ml-auto flex items-center gap-3 text-xs text-slate-500">
                    {directory.checked_at ? <span>{__('Updated')} {new Date(directory.checked_at).toLocaleString()}</span> : null}
                    <button type="button" className="inline-flex items-center gap-1 text-brand-600 hover:underline" onClick={() => router.get(refreshUrl, { refresh: 1 }, { preserveScroll: true, preserveState: true, only: isTemplate ? ['directory'] : undefined })}>
                        <RefreshCw className="size-3.5" /> {__('Refresh')}
                    </button>
                    {directory.page ? <a href={directory.page} target="_blank" rel="noreferrer" className="inline-flex items-center gap-1 text-brand-600 hover:underline">{__('Open the directory')} <ExternalLink className="size-3.5" /></a> : null}
                </div>
            </div>

            {directory.error ? <Notice type="warning" className="mb-4">{directory.error}</Notice> : null}
            {results?.error ? <Notice type="warning" className="mb-4">{results.error}</Notice> : null}
            {results ? (
                <p className="mb-3 text-sm text-slate-600" aria-live="polite">
                    {results.total === 1 ? __('1 result') : __(':n results').replace(':n', results.total)}
                    {results.source === 'directory' ? <span className="text-slate-400"> · {__('from boholwebcms.com')}</span> : null}
                </p>
            ) : null}

            {!visible.length ? (
                searching && !results ? <div className="flex justify-center py-16"><Spinner /></div> : (
                <EmptyState icon={Fallback} title={results || items.length ? __('Nothing matches your search.') : __('The directory has no packages yet.')}>
                    {results || items.length ? null : __('Packages published to the directory will appear here.')}
                </EmptyState>)
            ) : (
                <ul className={cx('grid gap-4', isTemplate ? 'sm:grid-cols-2 xl:grid-cols-3' : 'lg:grid-cols-2')}>
                    {visible.map((item) => {
                        const blocked = item.problems?.length > 0;
                        return (
                            <li key={item.slug} className="flex flex-col overflow-hidden rounded-lg border border-slate-200 bg-white shadow-sm">
                                {isTemplate ? (
                                    <div className="aspect-[4/3] bg-slate-100">
                                        {item.image ? <img src={item.image} alt="" loading="lazy" className="size-full object-cover object-top" />
                                            : <span className="grid size-full place-items-center text-slate-300"><Fallback className="size-12" /></span>}
                                    </div>
                                ) : null}
                                <div className="flex flex-1 gap-3 p-4">
                                    {!isTemplate ? (
                                        <div className="size-14 shrink-0 overflow-hidden rounded-lg bg-slate-100">
                                            {item.image ? <img src={item.image} alt="" loading="lazy" className="size-full object-cover" />
                                                : <span className="grid size-full place-items-center text-slate-400"><Fallback className="size-6" /></span>}
                                        </div>
                                    ) : null}
                                    <div className="min-w-0 flex-1">
                                        <h3 className="flex flex-wrap items-center gap-2 font-semibold text-slate-900">
                                            {item.name}
                                            {item.state === 'installed' ? <Badge color="green">{item.active ? __('Active') : __('Installed')}</Badge> : null}
                                            {item.state === 'update' ? <Badge color="amber">{__('Update available')}</Badge> : null}
                                            {item.paid ? <Badge color="brand">{item.price || __('Paid')}</Badge> : <Badge>{__('Free')}</Badge>}
                                        </h3>
                                        <p className="text-xs text-slate-500">
                                            {__('Version')} {item.version}
                                            {item.author ? <> · {__('By')} {item.author_website ? <a href={item.author_website} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">{item.author}</a> : item.author}</> : null}
                                            {item.requires ? <> · BoholwebCMS {item.requires}+</> : null}
                                        </p>
                                        {item.rating || item.downloads ? (
                                            <p className="mt-0.5 flex items-center gap-3 text-xs text-slate-500">
                                                {item.rating ? <span className="inline-flex items-center gap-1"><Star className="size-3.5 fill-amber-400 text-amber-400" aria-hidden="true" />{item.rating}<span className="sr-only"> {__('out of 5')}</span></span> : null}
                                                {item.downloads ? <span className="inline-flex items-center gap-1"><Download className="size-3.5" aria-hidden="true" />{Number(item.downloads).toLocaleString()} {__('downloads')}</span> : null}
                                            </p>
                                        ) : null}
                                        <p className="mt-2 line-clamp-3 text-sm text-slate-700">{item.description}</p>
                                        {item.requires_extensions?.length ? <p className="mt-1 text-xs text-slate-500">{__('Needs:')} {item.requires_extensions.join(', ')}</p> : null}
                                        {item.state === 'conflict' ? <p className="mt-2 text-xs text-amber-700">{__('A different package with the folder name')} “{item.slug}” {__('is installed, so this one can’t be installed or update it.')}</p> : null}
                                        {blocked ? <p className="mt-2 text-xs text-red-600">{item.problems.join(' ')}</p> : null}
                                    </div>
                                </div>
                                <div className="flex flex-wrap items-center gap-2 border-t border-slate-100 bg-slate-50 px-4 py-2.5">
                                    {item.state === 'available' && item.paid && !item.license?.valid ? (<>
                                        {item.buy_url ? <Button size="sm" icon={ShoppingCart} href={item.buy_url} external target="_blank" rel="noreferrer">{__('Buy')}{item.price ? ` ${item.price}` : ''}</Button> : null}
                                        <Button size="sm" variant="secondary" icon={KeyRound} disabled={blocked || busy !== null} onClick={() => setKeyFor(item)}>{__('I have a license key')}</Button>
                                    </>) : null}
                                    {item.state === 'available' && (!item.paid || item.license?.valid) ? (<>
                                        <Button size="sm" disabled={blocked || busy !== null} loading={busy === item.slug} onClick={() => install(item, false)}>{__('Install Now')}</Button>
                                        {canActivate ? <Button size="sm" variant="secondary" disabled={blocked || busy !== null} onClick={() => install(item, true)}>{__('Install & Activate')}</Button> : null}
                                    </>) : null}
                                    {item.state === 'update' && canUpdate ? (
                                        <Button size="sm" disabled={blocked || busy !== null} loading={busy === item.slug} onClick={() => update(item)}>
                                            {__('Update to')} {item.version}
                                        </Button>
                                    ) : null}
                                    {item.state === 'installed' ? <span className="text-xs text-slate-500">{__('Installed version')} {item.installed_version}</span> : null}
                                    <button type="button" className="ml-auto text-xs text-brand-600 hover:underline" onClick={() => setDetails(item)}>{__('More details')}</button>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            {results && results.page < results.pages ? (
                <div className="mt-5 flex justify-center">
                    <Button variant="secondary" loading={searching} onClick={() => fetchPage(results.page + 1, true)}>{__('Load more')}</Button>
                </div>
            ) : null}

            {keyFor ? (
                <Modal open onClose={() => setKeyFor(null)} title={`${__('Install')} ${keyFor.name}`} footer={
                    <>
                        <Button variant="secondary" disabled={licenseKey.trim().length < 12 || busy !== null} onClick={() => install(keyFor, false, licenseKey)}>{__('Activate key & Install')}</Button>
                        {canActivate ? <Button disabled={licenseKey.trim().length < 12 || busy !== null} loading={busy === keyFor.slug} onClick={() => install(keyFor, true, licenseKey)}>{__('Install & Activate')}</Button> : null}
                    </>
                }>
                    <p className="mb-3 text-sm text-slate-600">
                        {__('Enter the license key from your purchase email. It is checked with boholwebcms.com and then the package is downloaded and verified.')}
                        {keyFor.buy_url ? <> {' '}<a href={keyFor.buy_url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">{__('Don’t have one yet? Buy a license')}{keyFor.price ? ` (${keyFor.price})` : ''}</a></> : null}
                    </p>
                    <label htmlFor="install-license-key" className="mb-1 block text-sm font-medium text-slate-700">{__('License key')}</label>
                    <Input id="install-license-key" value={licenseKey} autoComplete="off" spellCheck={false} placeholder="BWCMS-XXXX-XXXX-XXXX-XXXX" onChange={(e) => setLicenseKey(e.target.value)} />
                </Modal>
            ) : null}

            <UpdateDetails open={!!details} onClose={() => setDetails(null)} title={details?.name} info={details ? { ...details, current: details.installed_version, official: true } : null} />
        </div>
    );
}
