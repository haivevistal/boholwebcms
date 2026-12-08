/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { Link, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { FileCode, Folder, History, RotateCcw } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, cx, Modal, Notice, Select, Spinner } from '../../Components/ui';
import { Comparison } from '../../Components/RevisionDiff';
import { tabIndent } from '../../Components/FieldRenderer';
import { __ } from '../../../shared/i18n';

/**
 * Template File Editor & Extension File Editor.
 */
export default function FileEditor({ kind, title, packages, package: pkg, packageName, isActive, files, file, contents, saveUrl, notice, history }) {
    const form = useForm({ package: pkg, file, contents });
    const gutter = useRef(null);
    const area = useRef(null);
    const param = kind === 'template' ? 'template' : 'extension';
    const base = kind === 'template' ? '/admin/template-editor' : '/admin/extension-editor';

    useEffect(() => {
        form.setData({ package: pkg, file, contents });
    }, [pkg, file, contents]); // eslint-disable-line react-hooks/exhaustive-deps

    const lines = useMemo(() => (form.data.contents || '').split('\n').length, [form.data.contents]);
    const tree = useMemo(() => buildTree(files), [files]);

    const open = (path) => {
        if (form.isDirty && !window.confirm(__("You have unsaved changes. Discard them?"))) return;
        router.get(base, { [param]: pkg, file: path }, { preserveScroll: true });
    };

    const save = () => form.post(saveUrl, { preserveScroll: true, preserveState: true });

    useEffect(() => {
        const onKey = (e) => {
            if ((e.ctrlKey || e.metaKey) && e.key === 's') {
                e.preventDefault();
                save();
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    });

    return (
        <AdminLayout title={title} wide>
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div className="flex items-center gap-3">
                    <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                    {isActive && <Badge color="green">{__("Active")}</Badge>}
                </div>
                <label className="flex items-center gap-2 text-sm text-slate-600">
                    {__("Select")} {kind} {__("to edit:")}
                    <Select value={pkg} onChange={(e) => router.get(base, { [param]: e.target.value })} options={packages} className="w-64" />
                </label>
            </div>

            <Notice type="warning" className="mb-4">
                {notice}
            </Notice>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_280px]">
                <Card
                    title={
                        <span className="flex items-center gap-2">
                            {packageName}: <code className="font-mono text-xs text-slate-600">{form.data.file}</code>
                            {form.isDirty && <span className="text-xs font-normal text-amber-600">{__("● unsaved")}</span>}
                        </span>
                    }
                    bodyClassName="p-0"
                    footer={
                        <div className="flex items-center justify-between">
                            <span className="text-xs text-slate-500">{lines} {__("lines · Ctrl/⌘ + S to save")}</span>
                            <Button onClick={save} loading={form.processing} disabled={!form.data.file}>
                                {__("Update File")}
                            </Button>
                        </div>
                    }
                >
                    <div className="flex h-[65vh] overflow-hidden bg-slate-950 font-mono text-[13px] leading-6">
                        <div ref={gutter} className="select-none overflow-hidden px-3 py-3 text-right text-slate-600">
                            {Array.from({ length: lines }, (_, i) => (
                                <div key={i}>{i + 1}</div>
                            ))}
                        </div>
                        <textarea
                            ref={area}
                            value={form.data.contents}
                            onChange={(e) => form.setData('contents', e.target.value)}
                            onScroll={(e) => gutter.current && (gutter.current.scrollTop = e.target.scrollTop)}
                            onKeyDown={tabIndent}
                            spellCheck={false}
                            wrap="off"
                            className="flex-1 resize-none border-0 bg-transparent px-3 py-3 text-slate-100 caret-white focus:outline-none focus:ring-0"
                        />
                    </div>
                </Card>

                <div className="space-y-4">
                    <Card title={__("Files")} bodyClassName="p-2 max-h-[50vh] overflow-y-auto">
                        <Tree node={tree} current={form.data.file} onOpen={open} />
                    </Card>
                    {history && <FileRevisions history={history} file={form.data.file} dirty={form.isDirty} />}
                </div>
            </div>
        </AdminLayout>
    );
}

/** Revisions of the open file: compare with the save before or with the file now, and restore. */
function FileRevisions({ history, file, dirty }) {
    const [open, setOpen] = useState(null);
    const [against, setAgainst] = useState('previous');
    const [data, setData] = useState(null);
    const [busy, setBusy] = useState(false);
    const [restoring, setRestoring] = useState(false);
    const list = history.revisions || [];

    useEffect(() => {
        if (!open) return;
        setBusy(true);
        axios.get(history.compareUrl.replace('__ID__', open.id), { params: { against } })
            .then((r) => setData(r.data))
            .catch(() => setData({ heading: __('Could not load the comparison.'), fields: [], unchanged: [] }))
            .finally(() => setBusy(false));
    }, [open, against]); // eslint-disable-line react-hooks/exhaustive-deps

    const restore = () => {
        setRestoring(true);
        router.post(history.restoreUrl.replace('__ID__', open.id), {}, { preserveScroll: true, onSuccess: () => setOpen(null), onFinish: () => setRestoring(false) });
    };

    return (
        <Card
            title={<span className="inline-flex items-center gap-1.5"><History className="size-4 text-slate-500" aria-hidden="true" />{__('Revisions')}</span>}
            bodyClassName="p-0"
            footer={history.packageUrl && <Link href={history.packageUrl} className="text-xs font-medium text-brand-600 hover:underline">{__('Saved versions of the whole package →')}</Link>}
        >
            {list.length === 0 ? (
                <p className="px-4 py-3 text-xs text-slate-500">{__('Each time you save this file, the earlier text is kept here.')}</p>
            ) : (
                <ol className="max-h-64 divide-y divide-slate-100 overflow-y-auto">
                    {list.map((r) => (
                        <li key={r.id}>
                            <button type="button" onClick={() => { setAgainst(r.current ? 'previous' : 'current'); setData(null); setOpen(r); }} className="w-full px-4 py-2 text-left hover:bg-slate-50">
                                <span className="flex items-center gap-1.5 text-xs text-slate-800">
                                    <span className="truncate">{r.date}</span>
                                    {r.current && <Badge color="green" className="shrink-0">{__('Current')}</Badge>}
                                </span>
                                <span className="block truncate text-[11px] text-slate-500">{[r.author?.name, r.note].filter(Boolean).join(' · ')}</span>
                            </button>
                        </li>
                    ))}
                </ol>
            )}
            {dirty && list.length > 0 && <p className="border-t border-slate-100 px-4 py-2 text-[11px] text-amber-700">{__('Unsaved changes are not in the revisions until you save.')}</p>}

            <Modal
                open={!!open}
                onClose={() => setOpen(null)}
                size="xl"
                title={open ? `${file} · ${open.date}` : ''}
                footer={open && <>
                    <Button variant="secondary" onClick={() => setOpen(null)}>{__('Close')}</Button>
                    {!open.current && <Button icon={RotateCcw} loading={restoring} onClick={restore}>{__('Restore this revision')}</Button>}
                </>}
            >
                {open && (
                    <>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <p className="text-sm font-medium text-slate-700">{data?.heading || ' '}</p>
                            {!open.current && (
                                <div className="inline-flex rounded-md border border-slate-300 p-0.5 text-xs" role="group" aria-label={__('Compare with')}>
                                    {[['previous', __('Save before it')], ['current', __('The file now')]].map(([v, l]) => (
                                        <button key={v} type="button" onClick={() => setAgainst(v)} aria-pressed={against === v}
                                            className={cx('rounded px-2.5 py-1', against === v ? 'bg-slate-800 text-white' : 'text-slate-600 hover:bg-slate-100')}>{l}</button>
                                    ))}
                                </div>
                            )}
                        </div>
                        {!open.current && <p className="mb-3 text-xs text-slate-500">{__('Restoring saves this text to the file (PHP is syntax-checked first). The text it replaces stays in the revisions.')}</p>}
                        {busy && !data ? <div className="flex justify-center py-10"><Spinner /></div> : data && <Comparison data={data} monoKeys={['file']} emptyText={against === 'current' ? __('This revision is the same as the file now.') : __('Nothing changed in this save.')} />}
                    </>
                )}
            </Modal>
        </Card>
    );
}

function Tree({ node, current, onOpen, depth = 0 }) {
    return (
        <ul>
            {Object.entries(node.dirs)
                .sort()
                .map(([name, child]) => (
                    <li key={name}>
                        <div className="flex items-center gap-1.5 px-2 py-1 text-xs font-medium text-slate-500" style={{ paddingLeft: depth * 12 + 8 }}>
                            <Folder className="size-3.5" /> {name}
                        </div>
                        <Tree node={child} current={current} onOpen={onOpen} depth={depth + 1} />
                    </li>
                ))}
            {node.files.map((f) => (
                <li key={f.path}>
                    <button
                        type="button"
                        onClick={() => onOpen(f.path)}
                        className={cx('flex w-full items-center gap-1.5 rounded px-2 py-1 text-left text-xs', current === f.path ? 'bg-brand-50 font-semibold text-brand-700' : 'text-slate-700 hover:bg-slate-50')}
                        style={{ paddingLeft: depth * 12 + 8 }}
                    >
                        <FileCode className="size-3.5 shrink-0 text-slate-400" />
                        <span className="truncate">{f.path.split('/').pop()}</span>
                    </button>
                </li>
            ))}
        </ul>
    );
}

function buildTree(files) {
    const root = { dirs: {}, files: [] };
    for (const f of files) {
        const parts = f.path.split('/');
        let node = root;
        for (const dir of parts.slice(0, -1)) node = node.dirs[dir] ||= { dirs: {}, files: [] };
        node.files.push(f);
    }
    return root;
}
