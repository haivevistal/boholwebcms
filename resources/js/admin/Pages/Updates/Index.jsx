/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link, router, usePage } from '@inertiajs/react';
import { CircleCheck, CloudDownload, Loader2, Palette, Plug, RefreshCw, ShieldCheck, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, Modal, Notice, PageHeader } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

const fmtDate = (iso) => (iso ? new Date(iso).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : 'never');
const fmtSize = (bytes) => (bytes ? `${(bytes / 1048576).toFixed(1)} MB` : null);

const esc = (t) => t.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

/** **bold**, *italic*, `code` and [links](https://…) as safe HTML. */
export function inlineMarkdown(text) {
    const codes = [];
    let html = esc(text.replace(/`([^`]+)`/g, (_, c) => `\u0001${codes.push(c) - 1}\u0001`));
    html = html
        .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
        .replace(/(^|[^\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/g, '$1<em>$2</em>')
        .replace(/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    return html.replace(/\u0001(\d+)\u0001/g, (_, i) => `<code>${esc(codes[+i])}</code>`);
}

/** Changelog text: "- item" lines become a list, the rest paragraphs; wrapped lines are joined. */
function Changelog({ text }) {
    if (!text) return <p className="text-sm text-slate-500">{__("No release notes were published for this version.")}</p>;
    const blocks = [];
    let blank = true;
    text.split('\n').forEach((raw) => {
        const line = raw.trim();
        if (!line) {
            blank = true;
            return;
        }
        const item = line.match(/^[-*]\s+(.*)$/);
        const last = blocks[blocks.length - 1];
        if (item) {
            last?.type === 'ul' ? last.items.push(item[1]) : blocks.push({ type: 'ul', items: [item[1]] });
        } else if (/^#{1,6}\s/.test(line)) {
            blocks.push({ type: 'h', text: line.replace(/^#+\s*/, '') });
        } else if (!blank && last?.type === 'ul' && /^\s/.test(raw)) {
            last.items[last.items.length - 1] += ' ' + line; // wrapped list item
        } else if (!blank && last?.type === 'p') {
            last.text += ' ' + line; // wrapped paragraph
        } else {
            blocks.push({ type: 'p', text: line });
        }
        blank = false;
    });
    return (
        <div className="space-y-2 text-sm text-slate-700">
            {blocks.map((b, i) =>
                b.type === 'ul' ? (
                    <ul key={i} className="list-disc space-y-1 pl-5">
                        {b.items.map((it, j) => (
                            <li key={j} className="cms-notes" dangerouslySetInnerHTML={{ __html: inlineMarkdown(it) }} />
                        ))}
                    </ul>
                ) : b.type === 'h' ? (
                    <h4 key={i} className="pt-1 font-semibold text-slate-900">
                        <span dangerouslySetInnerHTML={{ __html: inlineMarkdown(b.text) }} />
                    </h4>
                ) : (
                    <p key={i} className="cms-notes" dangerouslySetInnerHTML={{ __html: inlineMarkdown(b.text) }} />
                ),
            )}
        </div>
    );
}

export default function UpdatesIndex({ current, available, latest, checkedAt, error, problems = [], enabled, feedUrl, pending, last, php, extensions = [], templates = [], packageErrors = [], packageCounts = {}, packageLast }) {
    const { cms } = usePage().props;
    const [checking, setChecking] = useState(false);
    const [confirm, setConfirm] = useState(false);
    const [installing, setInstalling] = useState(false);

    const check = () => router.post('/admin/updates/check', {}, { preserveScroll: true, onStart: () => setChecking(true), onFinish: () => setChecking(false) });
    const install = () => {
        setConfirm(false);
        router.post('/admin/updates/install', {}, { onStart: () => setInstalling(true), onFinish: () => setInstalling(false) });
    };

    return (
        <AdminLayout title={__("System Updates")}>
            <PageHeader
                title={__("System Updates")}
                description={`Last checked: ${fmtDate(checkedAt)}.`}
                actions={
                    enabled && (
                        <Button variant="secondary" size="sm" icon={RefreshCw} loading={checking} onClick={check}>
                            {__("Check again")}
                        </Button>
                    )
                }
            />

            <div className="max-w-3xl space-y-4">
                {pending && (
                    <Notice type="warning">
                        <p className="mb-2">
                            {__("The files for version")} <strong>{pending.to}</strong> {__("are in place, but the last step (database updates and cache clearing) hasn’t run yet.")}
                        </p>
                        <Button size="sm" onClick={() => router.post('/admin/updates/finish')}>
                            {__("Finish the update")}
                        </Button>
                    </Notice>
                )}

                {!enabled && <Notice type="info">{__("Automatic updates are turned off for this site. Update by uploading a new version manually.")}</Notice>}
                {error && <Notice type="error">{error}</Notice>}

                {available ? (
                    <section className="rounded-lg border border-slate-200 bg-white shadow-sm">
                        <div className="flex items-start gap-4 border-b border-slate-200 p-5">
                            <span className="grid size-11 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-600">
                                <CloudDownload className="size-5" />
                            </span>
                            <div className="flex-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-lg font-semibold text-slate-900">
                                        {available.name} {available.version} {__("is available")}
                                    </h2>
                                    <Badge color="brand">{__("New")}</Badge>
                                </div>
                                <p className="mt-0.5 text-sm text-slate-500">
                                    {__("You have")} {current}.{available.released && ` Released ${available.released}.`}
                                    {fmtSize(available.size) && ` Download size ${fmtSize(available.size)}.`}
                                </p>
                            </div>
                        </div>

                        <div className="p-5">
                            <h3 className="mb-2 text-sm font-semibold text-slate-900">{__("What’s new")}</h3>
                            <Changelog text={available.changelog} />
                        </div>

                        {problems.length > 0 && (
                            <div className="px-5 pb-5">
                                <Notice type="error">
                                    <p className="mb-1 font-medium">{__("This update can’t be installed yet:")}</p>
                                    <ul className="list-disc space-y-0.5 pl-5">
                                        {problems.map((p) => (
                                            <li key={p}>{p}</li>
                                        ))}
                                    </ul>
                                </Notice>
                            </div>
                        )}

                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-b-lg border-t border-slate-200 bg-slate-50 px-5 py-4">
                            <p className="flex items-center gap-1.5 text-xs text-slate-500">
                                <ShieldCheck className="size-4 text-emerald-600" /> {__("Signed release — verified before anything is installed.")}
                            </p>
                            <Button icon={CloudDownload} disabled={problems.length > 0 || installing} loading={installing} onClick={() => setConfirm(true)}>
                                {__("Update to")} {available.version}
                            </Button>
                        </div>
                    </section>
                ) : (
                    !error && (
                        <Card>
                            <div className="flex items-center gap-4">
                                <span className="grid size-11 shrink-0 place-items-center rounded-full bg-emerald-50 text-emerald-600">
                                    <CircleCheck className="size-5" />
                                </span>
                                <div>
                                    <p className="font-semibold text-slate-900">{__("You have the latest version of")} {cms?.name}.</p>
                                    <p className="text-sm text-slate-500">
                                        {__("Version")} {current}
                                        {latest && latest !== current ? ` (latest published: ${latest})` : ''}
                                    </p>
                                </div>
                            </div>
                        </Card>
                    )
                )}

                {packageErrors.length > 0 && (
                    <Notice type="warning">
                        <ul className="list-disc space-y-0.5 pl-5">
                            {packageErrors.map((e) => (
                                <li key={e}>{e}</li>
                            ))}
                        </ul>
                    </Notice>
                )}
                <PackageUpdates kind="Extensions" items={extensions} total={packageCounts.extensions} enabled={enabled} />
                <PackageUpdates kind="Templates" items={templates} total={packageCounts.templates} enabled={enabled} />
                {packageLast && !packageLast.ok && (
                    <Notice type="error">
                        {__("The last update of")} {packageLast.name} ({packageLast.from} → {packageLast.to}{__(") failed:")} {packageLast.error}{__(". The previous version was kept.")}
                    </Notice>
                )}

                <Card title={__("About this site")}>
                    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[10rem_1fr]">
                        <dt className="text-slate-500">{__("Installed version")}</dt>
                        <dd className="text-slate-900">
                            {current}{' '}
                            <Link href="/admin/about" className="ml-2 font-medium text-brand-700 hover:underline">
                                {__("What’s new in this version")}
                            </Link>
                        </dd>
                        <dt className="text-slate-500">{__("PHP version")}</dt>
                        <dd className="text-slate-900">{php}</dd>
                        <dt className="text-slate-500">{__("Update source")}</dt>
                        <dd className="break-all text-slate-900">{feedUrl}</dd>
                        {last && (
                            <>
                                <dt className="text-slate-500">{__("Last update")}</dt>
                                <dd className="text-slate-900">
                                    {last.from} → {last.to} on {fmtDate(new Date(last.at * 1000).toISOString())}
                                </dd>
                            </>
                        )}
                    </dl>
                </Card>
            </div>

            <Modal
                open={confirm}
                onClose={() => setConfirm(false)}
                title={`Update to ${available?.version}?`}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setConfirm(false)}>
                            {__("Cancel")}
                        </Button>
                        <Button icon={CloudDownload} onClick={install}>
                            {__("Update now")}
                        </Button>
                    </>
                }
            >
                <div className="space-y-3 text-sm text-slate-600">
                    <p className="flex gap-2">
                        <TriangleAlert className="mt-0.5 size-4 shrink-0 text-amber-500" />
                        <span>
                            <strong className="text-slate-800">{__("Back up your database first.")}</strong> {__("Your files are backed up automatically and restored if something goes wrong, but database changes can’t be undone.")}
                        </span>
                    </p>
                    <p>{__("Visitors will see a short “updating” message for the minute or so it takes. Your extensions, templates, uploads and settings are kept.")}</p>
                </div>
            </Modal>

            {installing && (
                <div className="fixed inset-0 z-50 grid place-items-center bg-slate-900/60 p-4">
                    <div className="w-full max-w-sm rounded-xl bg-white p-6 text-center shadow-2xl">
                        <Loader2 className="mx-auto size-8 animate-spin text-brand-600" />
                        <p className="mt-3 font-semibold text-slate-900">{__("Updating to")} {available?.version}…</p>
                        <p className="mt-1 text-sm text-slate-500">{__("Downloading, verifying and installing. Please keep this page open.")}</p>
                    </div>
                </div>
            )}
        </AdminLayout>
    );
}

/** "Extensions" / "Templates" section: updates for installed packages. */
function PackageUpdates({ kind, items, total = 0, enabled }) {
    const updatable = items.filter((i) => i.can && !i.problems.length);
    const [selected, setSelected] = useState([]);
    const [open, setOpen] = useState(null);
    const [busy, setBusy] = useState(false);
    const Icon = kind === 'Extensions' ? Plug : Palette;
    const singular = kind === 'Extensions' ? 'extension' : 'template';

    const update = (ids) =>
        router.post('/admin/updates/packages', { ids }, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => (setBusy(false), setSelected([])) });

    return (
        <section className="rounded-lg border border-slate-200 bg-white shadow-sm" data-updates={singular}>
            <header className="flex flex-wrap items-center gap-3 border-b border-slate-200 px-5 py-3">
                <h2 className="flex-1 text-base font-semibold text-slate-900">
                    {kind} ({items.length})
                </h2>
                {items.length > 0 && enabled && (
                    <Button size="sm" variant="secondary" icon={CloudDownload} disabled={!selected.length || busy} loading={busy} onClick={() => update(selected)}>
                        {__("Update")} {kind}
                    </Button>
                )}
            </header>
            {items.length === 0 ? (
                <p className="flex items-center gap-2 px-5 py-4 text-sm text-slate-600">
                    <CircleCheck className="size-4 text-emerald-600" />
                    {__("Your")} {kind.toLowerCase()} {__("are all up to date")}{total ? ` (${total} installed)` : ''}.
                </p>
            ) : (
                <>
                    <p className="px-5 pt-3 text-sm text-slate-600">{__("The following")} {kind.toLowerCase()} {__("have new versions available. Check the ones you want to update and then click “Update")} {kind}”.</p>
                    <div className="mt-3 border-t border-slate-100">
                        <label className="flex items-center gap-3 border-b border-slate-100 px-5 py-2.5 text-sm font-medium text-slate-700">
                            <input
                                type="checkbox"
                                className="rounded border-slate-300"
                                checked={updatable.length > 0 && selected.length === updatable.length}
                                onChange={(e) => setSelected(e.target.checked ? updatable.map((i) => i.id) : [])}
                                disabled={!updatable.length}
                            />
                            {__("Select All")}
                        </label>
                        <ul className="divide-y divide-slate-100">
                            {items.map((item) => {
                                const blocked = !item.can || item.problems.length > 0;
                                return (
                                    <li key={item.id} className="px-5 py-3" data-package={item.id}>
                                        <div className="flex items-start gap-3">
                                            <input
                                                type="checkbox"
                                                className="mt-3 rounded border-slate-300"
                                                aria-label={`Select ${item.name}`}
                                                disabled={blocked}
                                                checked={selected.includes(item.id)}
                                                onChange={(e) => setSelected((s) => (e.target.checked ? [...s, item.id] : s.filter((x) => x !== item.id)))}
                                            />
                                            <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-slate-100 text-slate-500">
                                                <Icon className="size-5" />
                                            </span>
                                            <div className="min-w-0 flex-1 text-sm">
                                                <p className="font-semibold text-slate-900">
                                                    {item.name} {item.active && <Badge color="green">{__("Active")}</Badge>} {item.official && <Badge color="brand">{__("Official")}</Badge>}
                                                </p>
                                                <p className="text-slate-600">
                                                    {__("You have version")} {item.current || '—'} {__("installed. Update to")} {item.version}.{' '}
                                                    <button type="button" className="text-brand-600 hover:underline" onClick={() => setOpen(open === item.id ? null : item.id)}>
                                                        {open === item.id ? 'Hide' : 'View'} version {item.version} details
                                                    </button>
                                                </p>
                                                <p className="text-xs text-slate-500">
                                                    {item.requires ? `Requires BoholwebCMS ${item.requires}` : 'Compatibility with your version: not stated'}
                                                    {item.tested ? ` · Tested up to ${item.tested}` : ''}
                                                    {item.requires_php ? ` · PHP ${item.requires_php}+` : ''}
                                                </p>
                                                {item.problems.map((p) => (
                                                    <p key={p} className="mt-1 text-xs text-red-600">
                                                        {p}
                                                    </p>
                                                ))}
                                                {open === item.id && (
                                                    <div className="mt-3 rounded-md border border-slate-200 bg-slate-50 p-3">
                                                        <Changelog text={item.changelog} />
                                                        {item.info_url && (
                                                            <a href={item.info_url} target="_blank" rel="noopener noreferrer" className="mt-2 inline-block text-xs text-brand-600 hover:underline">
                                                                {__("More information")}
                                                            </a>
                                                        )}
                                                    </div>
                                                )}
                                            </div>
                                            {enabled && (
                                                <Button size="sm" variant="ghost" disabled={blocked || busy} onClick={() => update([item.id])}>
                                                    {__("Update now")}
                                                </Button>
                                            )}
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    </div>
                </>
            )}
        </section>
    );
}
