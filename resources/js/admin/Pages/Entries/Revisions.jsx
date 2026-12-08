/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { ArrowLeft, ExternalLink, History, RotateCcw } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, EmptyState, Modal, Notice, PageHeader, Spinner, cx } from '../../Components/ui';
import { __ } from '../../../shared/i18n';
import { Comparison } from '../../Components/RevisionDiff';

export default function Revisions({ entryType, entry, revisions, keep, enabled, urls, selected: initialSelected }) {
    const [selected, setSelected] = useState(initialSelected && revisions.some((r) => r.id === initialSelected) ? initialSelected : revisions[0]?.id);
    const [against, setAgainst] = useState('previous'); // previous | current
    const [data, setData] = useState(null);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [confirming, setConfirming] = useState(false);
    const [restoring, setRestoring] = useState(false);

    const index = revisions.findIndex((r) => r.id === selected);
    const rev = revisions[index];
    const current = revisions[0];
    const isCurrent = rev?.current;

    useEffect(() => {
        if (!rev) return;
        setLoading(true);
        setError('');
        const params = against === 'current' && !isCurrent ? { from: rev.id, to: current.id } : { to: rev.id };
        axios.get(urls.compare, { params })
            .then((r) => setData(r.data))
            .catch(() => setError(__('Could not load the comparison.')))
            .finally(() => setLoading(false));
    }, [selected, against]);

    const restore = () => {
        setRestoring(true);
        router.post(urls.restore.replace('__ID__', rev.id), {}, { onFinish: () => setRestoring(false) });
    };

    const step = (d) => {
        const next = revisions[index + d];
        if (next) setSelected(next.id);
    };

    const heading = against === 'current' && !isCurrent
        ? __('From this revision to the current version')
        : index === revisions.length - 1 ? __('The first revision') : __('What changed in this save');

    return (
        <AdminLayout title={__('Revisions')}>
            <PageHeader
                title={<>{__('Revisions')}: <span className="font-normal">{entry.title || __('(no title)')}</span></>}
                description={revisions.length === 1 ? __('1 revision') : __(':count revisions').replace(':count', revisions.length)}
                actions={<>
                    {entry.permalink && entry.status === 'publish' && <Button variant="secondary" href={entry.permalink} external icon={ExternalLink}>{__('View')}</Button>}
                    <Button variant="secondary" href={entry.edit_url} icon={ArrowLeft}>{__('Back to the editor')}</Button>
                </>}
            />

            {!enabled && <Notice type="warning" className="mb-4">{__('New revisions are not being kept (Configuration → Writing → Revisions to keep is 0).')} <a className="underline" href={urls.settings}>{__('Change')}</a></Notice>}

            {revisions.length === 0 ? (
                <EmptyState icon={History} title={__('No revisions yet')}>{__('A revision is kept every time you save a change.')}</EmptyState>
            ) : (
                <div className="grid gap-5 lg:grid-cols-[300px_minmax(0,1fr)]">
                    <Card title={__('History')} bodyClassName="p-0">
                        <ol className="max-h-[70vh] divide-y divide-slate-100 overflow-y-auto" aria-label={__('Revisions, newest first')}>
                            {revisions.map((r) => (
                                <li key={r.id}>
                                    <button
                                        type="button"
                                        onClick={() => setSelected(r.id)}
                                        aria-current={r.id === selected ? 'true' : undefined}
                                        className={cx('flex w-full items-start gap-2.5 px-4 py-2.5 text-left hover:bg-slate-50', r.id === selected && 'bg-blue-50 hover:bg-blue-50')}
                                    >
                                        {r.author?.avatar ? <img src={r.author.avatar} alt="" className="mt-0.5 h-7 w-7 rounded-full" /> : <span className="mt-0.5 h-7 w-7 shrink-0 rounded-full bg-slate-200" />}
                                        <span className="min-w-0 flex-1">
                                            <span className={cx('block truncate text-sm', r.id === selected ? 'font-semibold text-blue-800' : 'text-slate-800')}>{r.date}</span>
                                            <span className="flex items-center gap-1.5 text-xs text-slate-500">
                                                <span className="truncate">{[r.author?.name, r.ago].filter(Boolean).join(' · ')}</span>
                                                {r.current && <Badge color="green" className="shrink-0">{__('Current')}</Badge>}
                                            </span>
                                            {r.note && <span className="mt-0.5 block truncate text-xs text-slate-600">{r.note}</span>}
                                        </span>
                                    </button>
                                </li>
                            ))}
                        </ol>
                        <p className="border-t border-slate-100 px-4 py-2 text-xs text-slate-500">{__('The newest :keep are kept.').replace(':keep', keep)}</p>
                    </Card>

                    <Card>
                        <div className="-mx-4 -mt-4 mb-4 flex flex-wrap items-center justify-between gap-x-3 gap-y-2 border-b border-slate-200 px-4 py-3">
                            <h2 className="text-sm font-semibold text-slate-800">
                                {rev?.date}{rev?.author ? <span className="font-normal text-slate-500"> · {rev.author.name}</span> : null}
                            </h2>
                            <div className="flex flex-wrap items-center gap-2">
                                <Button variant="secondary" size="sm" onClick={() => step(1)} disabled={index >= revisions.length - 1} aria-label={__('Older revision')}>{__('Older')}</Button>
                                <Button variant="secondary" size="sm" onClick={() => step(-1)} disabled={index <= 0} aria-label={__('Newer revision')}>{__('Newer')}</Button>
                                {!isCurrent && <Button size="sm" icon={RotateCcw} onClick={() => setConfirming(true)}>{__('Restore this revision')}</Button>}
                            </div>
                        </div>
                        <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <h3 className="text-sm font-medium text-slate-700">{heading}</h3>
                            {!isCurrent && (
                                <div className="inline-flex rounded-md border border-slate-300 p-0.5 text-xs" role="group" aria-label={__('Compare with')}>
                                    {[['previous', __('Previous revision')], ['current', __('Current version')]].map(([v, l]) => (
                                        <button key={v} type="button" onClick={() => setAgainst(v)} aria-pressed={against === v}
                                            className={cx('rounded px-2.5 py-1', against === v ? 'bg-slate-800 text-white' : 'text-slate-600 hover:bg-slate-100')}>
                                            {l}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>
                        {isCurrent && <p className="mb-4 text-sm text-slate-600">{__('This is how the :type is now. Pick an older revision to see what changed and restore it.').replace(':type', entryType.singular.toLowerCase())}</p>}
                        {error && <Notice type="error">{error}</Notice>}
                        {loading && !data ? <div className="flex justify-center py-10"><Spinner /></div> : data && <div className={cx(loading && 'opacity-60')}><Comparison data={data} /></div>}
                    </Card>
                </div>
            )}

            <Modal
                open={confirming}
                onClose={() => setConfirming(false)}
                title={__('Restore this revision?')}
                size="sm"
                footer={<>
                    <Button variant="secondary" onClick={() => setConfirming(false)}>{__('Cancel')}</Button>
                    <Button icon={RotateCcw} loading={restoring} onClick={restore}>{__('Restore')}</Button>
                </>}
            >
                <p className="text-sm text-slate-700">
                    {__('The title, content, excerpt and saved fields go back to how they were on :date.').replace(':date', rev?.date || '')}
                </p>
                <p className="mt-2 text-sm text-slate-700">
                    {entry.status === 'publish' ? __('The :type is published, so visitors see the change right away.').replace(':type', entryType.singular.toLowerCase()) : __('The status stays as it is.')}
                    {' '}{__('Today’s version stays in the history, so you can undo this.')}
                </p>
            </Modal>
        </AdminLayout>
    );
}
