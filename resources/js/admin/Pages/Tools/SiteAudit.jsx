/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { useMemo, useState } from 'react';
import { AlertTriangle, CheckCircle2, ChevronDown, Download, Info, Printer, RefreshCw, Sparkles, XCircle } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, Card, Notice, PageHeader, cx } from '../../Components/ui';
import { __ } from '../../../shared/i18n';
import { markdown } from '../../ai/api';
import { collectAuditPages } from './auditCollector';

const STATUS = {
    critical: { icon: XCircle, color: 'text-red-600', label: __('Critical') },
    recommended: { icon: AlertTriangle, color: 'text-amber-600', label: __('Recommended') },
    info: { icon: Info, color: 'text-slate-500', label: __('Note') },
    good: { icon: CheckCircle2, color: 'text-emerald-600', label: __('Passed') },
};

function scoreColor(score) {
    if (score === null || score === undefined) return 'text-slate-400';
    return score >= 85 ? 'text-emerald-600' : score >= 60 ? 'text-amber-600' : 'text-red-600';
}

function Ring({ score, size = 72 }) {
    const r = size / 2 - 6;
    const c = 2 * Math.PI * r;
    const value = score ?? 0;
    return (
        <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img" aria-label={score === null ? __('Not scored') : `${score} / 100`} className={scoreColor(score)}>
            <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="currentColor" strokeOpacity="0.15" strokeWidth="6" />
            <circle cx={size / 2} cy={size / 2} r={r} fill="none" stroke="currentColor" strokeWidth="6" strokeLinecap="round"
                strokeDasharray={`${(value / 100) * c} ${c}`} transform={`rotate(-90 ${size / 2} ${size / 2})`} />
            <text x="50%" y="50%" dominantBaseline="central" textAnchor="middle" className="fill-slate-900 text-base font-semibold">{score ?? '–'}</text>
        </svg>
    );
}

function Item({ item }) {
    const s = STATUS[item.status] || STATUS.info;
    const Icon = s.icon;
    return (
        <li className="flex gap-3 py-2.5">
            <Icon className={cx('mt-0.5 size-4 shrink-0', s.color)} aria-label={s.label} />
            <div className="min-w-0 text-sm">
                <p className="font-medium text-slate-900">{item.title}</p>
                {item.detail ? <p className="mt-0.5 text-slate-600">{item.detail}</p> : null}
                {item.fix || item.url ? (
                    <p className="mt-0.5 text-slate-600">
                        {item.fix ? <><span className="font-medium text-slate-700">{__('Fix:')}</span> {item.fix} </> : null}
                        {item.url ? <a href={item.url} className="text-brand-600 hover:underline">{__('Open')} →</a> : null}
                    </p>
                ) : null}
            </div>
        </li>
    );
}

function Section({ section }) {
    const [showPassed, setShowPassed] = useState(false);
    const issues = section.items.filter((i) => i.status !== 'good');
    const passed = section.items.filter((i) => i.status === 'good');
    return (
        <Card className="break-inside-avoid" title={
            <span id={`audit-${section.id}`} className="flex items-center gap-3">
                {section.title}
                <span className={cx('text-sm font-semibold', scoreColor(section.score))}>{section.score ?? '–'}/100</span>
                <span className="text-xs font-normal text-slate-500">
                    {section.critical ? `${section.critical} ${__('critical')} · ` : ''}{section.recommended ? `${section.recommended} ${__('recommended')} · ` : ''}{passed.length} {__('passed')}
                </span>
            </span>
        }>
            {issues.length ? <ul className="divide-y divide-slate-100">{issues.map((i, k) => <Item key={k} item={i} />)}</ul>
                : <p className="text-sm text-emerald-700">{__('No problems found.')}</p>}
            {passed.length ? (
                <div className="mt-2 border-t border-slate-100 pt-2">
                    <button type="button" className="inline-flex items-center gap-1 text-xs font-medium text-slate-600 hover:text-slate-900" aria-expanded={showPassed} onClick={() => setShowPassed(!showPassed)}>
                        <ChevronDown className={cx('size-3.5 transition', showPassed && 'rotate-180')} /> {passed.length} {passed.length === 1 ? __('passed check') : __('passed checks')}
                    </button>
                    {showPassed ? <ul className="divide-y divide-slate-100">{passed.map((i, k) => <Item key={k} item={i} />)}</ul> : null}
                </div>
            ) : null}
        </Card>
    );
}

export default function SiteAudit({ report: initial, targets, ai = false }) {
    const [report, setReport] = useState(initial);
    const [busy, setBusy] = useState(false);
    const [progress, setProgress] = useState('');
    const [error, setError] = useState('');

    const run = async () => {
        setBusy(true);
        setError('');
        try {
            setProgress(__('Loading your pages as a visitor…'));
            const live = await collectAuditPages(targets, (p) => setProgress(`${__('Loading pages')} ${p}`));
            setProgress(__('Checking updates, security, SEO, speed, template and extensions…'));
            const res = await axios.post('/admin/tools/site-audit/run', live, { headers: { Accept: 'application/json' } });
            setReport(res.data);
        } catch (e) {
            setError(e.response?.data?.message || e.message);
        }
        setProgress('');
        setBusy(false);
    };

    const askAi = () => window.dispatchEvent(new CustomEvent('bwai:prompt', {
        detail: { text: __('Audit my site and write a report: what to fix first, why it matters, and exactly how to fix each issue. Save the report to Tools → Site Audit.') },
    }));

    const when = useMemo(() => (report?.generated_at ? new Date(report.generated_at).toLocaleString() : null), [report]);

    return (
        <AdminLayout title={__('Site Audit')}>
            <PageHeader
                title={__('Site Audit')}
                description={__('One report on updates, security, SEO, speed, your template and extensions, with the server details. Your pages are loaded the way visitors see them.')}
                actions={
                    <div className="flex flex-wrap gap-2 print:hidden">
                        {ai ? <Button variant="secondary" icon={Sparkles} onClick={askAi} disabled={busy}>{__('Ask BoholwebAI')}</Button> : null}
                        {report ? <Button variant="secondary" icon={Download} href="/admin/tools/site-audit/download" external>{__('Download')}</Button> : null}
                        {report ? <Button variant="secondary" icon={Printer} onClick={() => window.print()}>{__('Print')}</Button> : null}
                        <Button icon={RefreshCw} loading={busy} onClick={run}>{report ? __('Run again') : __('Run the audit')}</Button>
                    </div>
                }
            />
            {error ? <Notice type="error" className="mb-4">{error}</Notice> : null}
            {busy ? <p className="mb-4 flex items-center gap-2 text-sm text-slate-600" role="status"><RefreshCw className="size-4 animate-spin" /> {progress}</p> : null}

            {!report ? (
                <Card>
                    <div className="py-8 text-center">
                        <p className="text-base font-medium text-slate-900">{__('No audit yet.')}</p>
                        <p className="mx-auto mt-1 max-w-lg text-sm text-slate-600">{__('It takes a few seconds: it loads your home page and recent pages, then checks everything else on the server.')}</p>
                        <Button className="mt-4" icon={RefreshCw} loading={busy} onClick={run}>{__('Run the audit')}</Button>
                    </div>
                </Card>
            ) : (
                <div className="space-y-6">
                    <Card>
                        <div className="flex flex-wrap items-center gap-6">
                            <div className="flex items-center gap-4">
                                <Ring score={report.score} size={96} />
                                <div>
                                    <p className="text-lg font-semibold text-slate-900">{report.site.name || report.site.url}</p>
                                    <p className="text-sm text-slate-600">{__('Checked')} {when} · BoholwebCMS {report.site.cms} · PHP {report.site.php}</p>
                                    <p className="mt-1 text-sm">
                                        <span className="font-medium text-red-700">{report.counts.critical} {__('critical')}</span> ·{' '}
                                        <span className="font-medium text-amber-700">{report.counts.recommended} {__('recommended')}</span> ·{' '}
                                        <span className="text-emerald-700">{report.counts.good} {__('passed')}</span>
                                    </p>
                                </div>
                            </div>
                            <nav aria-label={__('Sections')} className="ml-auto grid grid-cols-3 gap-2 sm:grid-cols-6">
                                {report.sections.map((s) => (
                                    <a key={s.id} href={`#audit-${s.id}`} className="flex flex-col items-center rounded-md border border-slate-200 px-2 py-1.5 text-xs text-slate-700 hover:border-brand-300 hover:bg-brand-50">
                                        <Ring score={s.score} size={44} />
                                        <span className="mt-0.5 font-medium">{s.title}</span>
                                    </a>
                                ))}
                            </nav>
                        </div>
                    </Card>

                    {report.ai_summary ? (
                        <Card title={<span className="flex items-center gap-2"><Sparkles className="size-4 text-brand-600" /> {__('BoholwebAI’s report')}</span>}>
                            <div className="prose-sm max-w-none text-sm text-slate-800 [&_li]:ml-5 [&_li]:list-disc [&_ol>li]:list-decimal [&_p]:my-1.5 [&_.bwai-h]:mt-3 [&_.bwai-h]:font-semibold"
                                dangerouslySetInnerHTML={{ __html: markdown(report.ai_summary.text) }} />
                            <p className="mt-2 text-xs text-slate-500">{new Date(report.ai_summary.at).toLocaleString()}</p>
                        </Card>
                    ) : ai ? (
                        <Notice type="info" className="print:hidden">
                            {__('BoholwebAI can turn this into a plan: what to fix first and how.')}{' '}
                            <button type="button" className="font-medium text-brand-700 underline" onClick={askAi}>{__('Ask BoholwebAI')}</button>
                        </Notice>
                    ) : null}

                    <div className="grid gap-6 xl:grid-cols-2">
                        {report.sections.map((s) => <Section key={s.id} section={s} />)}
                    </div>

                    {report.pages?.length ? (
                        <Card title={__('Pages checked')} bodyClassName="p-0">
                            <div className="overflow-x-auto">
                                <table className="w-full text-sm">
                                    <thead className="bg-slate-50 text-left text-xs text-slate-600">
                                        <tr>{[__('Page'), __('Status'), __('Load'), __('HTML'), __('CSS + JS'), __('Title'), __('H1'), __('Images without alt')].map((h) => <th key={h} className="px-3 py-2 font-medium">{h}</th>)}</tr>
                                    </thead>
                                    <tbody className="divide-y divide-slate-100">
                                        {report.pages.map((p) => (
                                            <tr key={p.url}>
                                                <td className="max-w-[16rem] truncate px-3 py-2"><a href={p.url} target="_blank" rel="noreferrer" className="text-brand-600 hover:underline">{new URL(p.url).pathname}</a></td>
                                                <td className={cx('px-3 py-2', p.status >= 400 || !p.status ? 'text-red-700' : '')}>{p.status || '—'}</td>
                                                <td className={cx('px-3 py-2', p.ms > 800 ? 'text-amber-700' : '')}>{p.ms} ms</td>
                                                <td className="px-3 py-2">{p.kb} KB</td>
                                                <td className="px-3 py-2">{p.asset_kb} KB</td>
                                                <td className="max-w-[18rem] truncate px-3 py-2" title={p.title}>{p.title || <span className="text-red-700">{__('missing')}</span>}</td>
                                                <td className={cx('px-3 py-2', p.h1 !== 1 ? 'text-amber-700' : '')}>{p.h1}</td>
                                                <td className={cx('px-3 py-2', p.images_no_alt ? 'text-amber-700' : '')}>{p.images_no_alt} / {p.images}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    ) : null}

                    <Card title={__('Extensions')} bodyClassName="p-0">
                        <div className="overflow-x-auto">
                            <table className="w-full text-sm">
                                <thead className="bg-slate-50 text-left text-xs text-slate-600">
                                    <tr>{[__('Extension'), __('Version'), __('Status'), __('Update'), __('Works with'), __('Requires'), __('Problems')].map((h) => <th key={h} className="px-3 py-2 font-medium">{h}</th>)}</tr>
                                </thead>
                                <tbody className="divide-y divide-slate-100">
                                    {report.extensions.map((e) => (
                                        <tr key={e.slug}>
                                            <td className="px-3 py-2 font-medium text-slate-900">{e.name}</td>
                                            <td className="px-3 py-2">{e.version || '—'}</td>
                                            <td className="px-3 py-2">{e.active ? __('Active') : <span className="text-slate-500">{__('Inactive')}</span>}</td>
                                            <td className="px-3 py-2">{e.update ? <span className="font-medium text-amber-700">{e.update}</span> : '—'}</td>
                                            <td className="px-3 py-2">{e.cms || '—'}</td>
                                            <td className="px-3 py-2">{e.requires?.length ? e.requires.join(', ') : '—'}</td>
                                            <td className="px-3 py-2 text-red-700">{e.problems?.join(' ') || ''}</td>
                                        </tr>
                                    ))}
                                    {!report.extensions.length ? <tr><td colSpan={7} className="px-3 py-3 text-slate-500">{__('No extensions installed.')}</td></tr> : null}
                                </tbody>
                            </table>
                        </div>
                    </Card>

                    <Card title={__('Server and site details')}>
                        <div className="space-y-2">
                            {report.server.map((s) => (
                                <details key={s.id} className="rounded-md border border-slate-200 open:bg-slate-50/50">
                                    <summary className="cursor-pointer px-3 py-2 text-sm font-medium text-slate-800">{s.label}</summary>
                                    <dl className="grid grid-cols-1 gap-x-6 px-3 pb-3 text-sm sm:grid-cols-[minmax(12rem,auto)_1fr]">
                                        {s.fields.map((f, i) => (
                                            <div key={i} className="contents">
                                                <dt className="pt-1.5 text-slate-500">{f.label}</dt>
                                                <dd className="break-all pt-1.5 text-slate-900">{f.value}</dd>
                                            </div>
                                        ))}
                                    </dl>
                                </details>
                            ))}
                        </div>
                    </Card>
                </div>
            )}
        </AdminLayout>
    );
}
