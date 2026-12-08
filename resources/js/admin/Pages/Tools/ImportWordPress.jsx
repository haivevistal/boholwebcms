/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { Link, router, useForm } from '@inertiajs/react';
import { CircleCheck, FileUp, Loader2, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, Checkbox, FieldError, Notice, PageHeader, Select } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

const PHASES = {
    ready: 'Ready',
    authors: 'Creating authors',
    terms: 'Importing categories & tags',
    attachments: 'Downloading media',
    items: 'Importing content',
    menus: 'Importing menus',
    finish: 'Fixing links, images and parents',
    done: 'Done',
    error: 'Stopped',
};

const fmtBytes = (n) => (n >= 1048576 ? `${Math.round(n / 1048576)} MB` : `${Math.round(n / 1024)} KB`);

export default function ImportWordPress({ summary, maxUpload }) {
    return (
        <AdminLayout title={__("Import WordPress")}>
            <PageHeader
                title={__("Import WordPress")}
                description={__("Moves posts (as entries), pages, products, custom post types, media, comments, custom fields, categories, tags and menus from a WordPress site.")}
                actions={
                    <Link href="/admin/tools/import" className="text-sm text-brand-600 hover:underline">
                        {__("← All importers")}
                    </Link>
                }
            />
            <div className="max-w-4xl">{summary ? <Mapping summary={summary} /> : <Upload maxUpload={maxUpload} />}</div>
        </AdminLayout>
    );
}

function Upload({ maxUpload }) {
    const form = useForm({ file: null });
    return (
        <Card title={__("1. Upload your WordPress export file")}>
            <ol className="mb-4 list-decimal space-y-1 pl-5 text-sm text-slate-600">
                <li>
                    {__("In your WordPress admin go to")} <strong>{__("Tools → Export")}</strong>{__(", choose")} <strong>{__("All content")}</strong> {__("and click")} <strong>{__("Download Export File")}</strong>.
                </li>
                <li>{__("Upload that .xml file here. Nothing is imported until you confirm on the next screen.")}</li>
            </ol>
            <form
                className="space-y-4"
                onSubmit={(e) => {
                    e.preventDefault();
                    form.post('/admin/tools/import/wordpress', { forceFormData: true });
                }}
            >
                <label className="flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed border-slate-300 bg-slate-50 px-6 py-10 text-center hover:border-brand-400">
                    <FileUp className="size-8 text-slate-400" />
                    <span className="text-sm font-medium text-slate-700">{form.data.file ? form.data.file.name : 'Choose a WordPress export file (.xml)'}</span>
                    <span className="text-xs text-slate-500">{__("Maximum size:")} {fmtBytes(maxUpload)}</span>
                    <input type="file" accept=".xml,text/xml,application/xml" className="sr-only" onChange={(e) => form.setData('file', e.target.files[0])} />
                </label>
                {form.data.file && form.data.file.size > maxUpload && (
                    <Notice type="warning">{__("This file is larger than the server allows. Split the export in WordPress (export each post type separately) or raise upload_max_filesize.")}</Notice>
                )}
                <FieldError message={form.errors.file} />
                <Button type="submit" disabled={!form.data.file} loading={form.processing} icon={FileUp}>
                    {__("Upload file and continue")}
                </Button>
            </form>
        </Card>
    );
}

function Mapping({ summary }) {
    const [types, setTypes] = useState(() => Object.fromEntries(summary.types.map((t) => [t.type, t.suggest || ''])));
    const [taxonomies, setTaxonomies] = useState(() => Object.fromEntries(summary.taxonomies.map((t) => [t.taxonomy, t.suggest || ''])));
    const [authors, setAuthors] = useState(() => Object.fromEntries(summary.authors.map((a) => [a.login, a.suggest])));
    const [options, setOptions] = useState({ attachments: true, comments: true, menus: true, skip_existing: true, strip_blocks: true, rewrite_links: true });
    const [progress, setProgress] = useState(null);
    const [error, setError] = useState(null);
    const running = useRef(false);

    const set = (key) => (e) => setOptions((o) => ({ ...o, [key]: e.target.checked }));
    const base = `/admin/tools/import/wordpress/${summary.token}`;

    const loop = async () => {
        while (running.current) {
            try {
                const { data } = await axios.post(`${base}/step`, {}, { headers: { Accept: 'application/json' } });
                setProgress(data);
                if (data.finished) break;
            } catch (e) {
                // A slow host may time out a step; wait and carry on where it stopped.
                if (e.response?.status === 422) {
                    setError(e.response.data.error);
                    break;
                }
                await new Promise((r) => setTimeout(r, 3000));
            }
        }
        running.current = false;
    };

    const start = async () => {
        setError(null);
        try {
            const { data } = await axios.post(`${base}/start`, { types, taxonomies, authors, ...options }, { headers: { Accept: 'application/json' } });
            setProgress(data);
            running.current = true;
            loop();
        } catch (e) {
            setError(e.response?.data?.error || e.response?.data?.message || e.message);
        }
    };

    useEffect(() => {
        const warn = (e) => {
            if (running.current) {
                e.preventDefault();
                e.returnValue = '';
            }
        };
        window.addEventListener('beforeunload', warn);
        return () => {
            running.current = false;
            window.removeEventListener('beforeunload', warn);
        };
    }, []);

    if (progress) return <Progress progress={progress} error={error} />;

    const c = summary.counts;
    const typeOptions = [{ value: '', label: __("— Don’t import —") }, ...summary.cmsTypes];
    const taxOptions = [{ value: '', label: __("— Don’t import —") }, ...summary.cmsTaxonomies];
    const userOptions = [{ value: 'new', label: __("Create a new user") }, ...summary.users];

    return (
        <div className="space-y-6">
            <Card>
                <p className="text-sm text-slate-600">
                    <strong className="text-slate-900">{summary.site.title || 'WordPress site'}</strong>{' '}
                    {summary.site.url && <span className="text-slate-500">({summary.site.url})</span>} — {summary.file}
                </p>
                <div className="mt-3 flex flex-wrap gap-2 text-xs">
                    <Badge>{c.items} items</Badge>
                    <Badge>{c.attachments} {__("media files")}</Badge>
                    <Badge>{c.comments} comments</Badge>
                    <Badge>{c.menus} {__("menu items")}</Badge>
                    <Badge>{summary.authors.length} authors</Badge>
                </div>
            </Card>

            <Card title={__("2. Content types")}>
                <p className="mb-3 text-sm text-slate-600">{__("Choose what each WordPress post type becomes here. Products need an extension that adds them (such as Simple Shop) to be active.")}</p>
                <table className="w-full text-sm">
                    <tbody className="divide-y divide-slate-100">
                        {summary.types.map((t) => (
                            <tr key={t.type} data-wp-type={t.type}>
                                <td className="py-2 pr-3">
                                    <code className="text-slate-800">{t.type}</code> <span className="text-slate-500">({t.count})</span>
                                </td>
                                <td className="py-2 text-right">
                                    <Select value={types[t.type]} onChange={(e) => setTypes((x) => ({ ...x, [t.type]: e.target.value }))} options={typeOptions} className="ml-auto max-w-64" aria-label={`Import ${t.type} as`} />
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {summary.taxonomies.length > 0 && (
                    <>
                        <h3 className="mb-2 mt-5 text-sm font-semibold text-slate-900">{__("Categories, tags and other taxonomies")}</h3>
                        <table className="w-full text-sm">
                            <tbody className="divide-y divide-slate-100">
                                {summary.taxonomies.map((t) => (
                                    <tr key={t.taxonomy}>
                                        <td className="py-2 pr-3">
                                            <code className="text-slate-800">{t.taxonomy}</code> {t.count > 0 && <span className="text-slate-500">({t.count})</span>}
                                        </td>
                                        <td className="py-2 text-right">
                                            <Select value={taxonomies[t.taxonomy]} onChange={(e) => setTaxonomies((x) => ({ ...x, [t.taxonomy]: e.target.value }))} options={taxOptions} className="ml-auto max-w-64" aria-label={`Import ${t.taxonomy} as`} />
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </>
                )}
            </Card>

            {summary.authors.length > 0 && (
                <Card title={__("3. Assign authors")}>
                    <p className="mb-3 text-sm text-slate-600">
                        {__("Create a user for each WordPress author (they can set a password with “Lost your password?”), or give their content to an existing user.")}
                    </p>
                    <table className="w-full text-sm">
                        <tbody className="divide-y divide-slate-100">
                            {summary.authors.map((a) => (
                                <tr key={a.login}>
                                    <td className="py-2 pr-3">
                                        <span className="font-medium text-slate-900">{a.display_name}</span> <span className="text-slate-500">({a.login})</span>
                                    </td>
                                    <td className="py-2 text-right">
                                        <Select value={authors[a.login]} onChange={(e) => setAuthors((x) => ({ ...x, [a.login]: e.target.value }))} options={userOptions} className="ml-auto max-w-64" aria-label={`Author ${a.login}`} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            )}

            <Card title={__("4. Options")}>
                <div className="flex flex-col items-start gap-2.5">
                    <Checkbox label={__("Download and import file attachments (images, PDFs…) into the media library")} checked={options.attachments} onChange={set('attachments')} />
                    <Checkbox label={__("Import comments")} checked={options.comments} onChange={set('comments')} />
                    <Checkbox label={`Import navigation menus${summary.menus.length ? ` (${summary.menus.join(', ')})` : ''}`} checked={options.menus} onChange={set('menus')} disabled={!c.menus} />
                    <Checkbox label={__("Skip items that already exist here (same type and slug)")} checked={options.skip_existing} onChange={set('skip_existing')} />
                    <Checkbox label={__("Remove block editor markup (the “wp:” comments around blocks); the HTML is kept")} checked={options.strip_blocks} onChange={set('strip_blocks')} />
                    <Checkbox label={__("Point links and images in the content to this site")} checked={options.rewrite_links} onChange={set('rewrite_links')} />
                </div>
            </Card>

            {error && <Notice type="error">{error}</Notice>}
            <div className="flex flex-wrap items-center gap-3">
                <Button onClick={start}>{__("Run the import")}</Button>
                <Button variant="ghost" onClick={() => router.delete(`/admin/tools/import/wordpress/${summary.token}`)}>
                    {__("Cancel")}
                </Button>
                <p className="text-xs text-slate-500">{__("Large sites take a while — keep this page open until it says Done.")}</p>
            </div>
        </div>
    );
}

function Progress({ progress, error }) {
    const s = progress.stats || {};
    const done = progress.phase === 'done';
    const failed = progress.phase === 'error' || error;
    return (
        <div className="space-y-6">
            <Card>
                <div className="flex items-center gap-3">
                    {done ? <CircleCheck className="size-6 text-emerald-600" /> : failed ? <TriangleAlert className="size-6 text-red-600" /> : <Loader2 className="size-6 animate-spin text-brand-600" />}
                    <div className="flex-1">
                        <p className="font-semibold text-slate-900">{done ? 'All done. Have fun!' : PHASES[progress.phase] || progress.phase}</p>
                        <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-100">
                            <div className={`h-full rounded-full transition-all ${failed ? 'bg-red-500' : 'bg-brand-600'}`} style={{ width: `${progress.percent}%` }} />
                        </div>
                    </div>
                    <span className="text-sm tabular-nums text-slate-500">{progress.percent}%</span>
                </div>
                <dl className="mt-5 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                    {[
                        ['Entries & pages', s.entries],
                        ['Media files', s.media],
                        ['Comments', s.comments],
                        ['Terms', s.terms],
                        ['Users created', s.authors],
                        ['Menus', s.menus],
                        ['Skipped (existing)', s.skipped],
                        ['Problems', s.failed],
                    ].map(([label, value]) => (
                        <div key={label} className="rounded-lg border border-slate-200 p-3">
                            <dt className="text-xs text-slate-500">{label}</dt>
                            <dd className="text-lg font-semibold text-slate-900">{value ?? 0}</dd>
                        </div>
                    ))}
                </dl>
            </Card>
            {(error || progress.error) && <Notice type="error">{__("The import stopped:")} {error || progress.error}</Notice>}
            {progress.log?.length > 0 && (
                <Card title={__("Log")}>
                    <ul className="max-h-72 space-y-1 overflow-y-auto text-xs">
                        {progress.log.map((l, i) => (
                            <li key={i} className={l.level === 'error' ? 'text-red-700' : l.level === 'warning' ? 'text-amber-700' : 'text-slate-600'}>
                                {l.message}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
            {done && (
                <div className="flex flex-wrap gap-3">
                    <Button href="/admin/content/entry">{__("View entries")}</Button>
                    <Button href="/admin/content/page" variant="secondary">
                        {__("View pages")}
                    </Button>
                    <Button href="/admin/media" variant="secondary">
                        {__("Media library")}
                    </Button>
                </div>
            )}
        </div>
    );
}
