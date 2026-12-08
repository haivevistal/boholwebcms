/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { Link } from '@inertiajs/react';
import { Check, ChevronDown, ClipboardCopy } from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, copyText, cx } from '../../Components/ui';
import HtmlContent from '../../../shared/HtmlContent';
import { __ } from '../../../shared/i18n';

/** Overall score: good when there are no critical issues and few recommendations. */
export function healthScore(results) {
    const total = Math.max(1, results.length);
    const critical = results.filter((r) => r.status === 'critical').length;
    const recommended = results.filter((r) => r.status === 'recommended').length;
    const score = Math.round(((total - critical * 1.5 - recommended * 0.5) / total) * 100);
    return { score: Math.max(0, Math.min(100, score)), label: critical === 0 && score >= 80 ? 'Good' : 'Should be improved', good: critical === 0 && score >= 80 };
}

export function HealthCircle({ results, loading, size = 'lg' }) {
    const { score, label, good } = healthScore(results);
    const r = size === 'lg' ? 26 : 18;
    const c = 2 * Math.PI * r;
    const box = (r + 6) * 2;
    return (
        <div className="flex flex-col items-center gap-1.5">
            <svg width={box} height={box} viewBox={`0 0 ${box} ${box}`} className={loading ? 'animate-pulse' : ''} aria-hidden="true">
                <circle cx={box / 2} cy={box / 2} r={r} fill="none" stroke="#e2e8f0" strokeWidth="4" />
                {!loading && (
                    <circle
                        cx={box / 2}
                        cy={box / 2}
                        r={r}
                        fill="none"
                        stroke={good ? '#059669' : '#d97706'}
                        strokeWidth="4"
                        strokeLinecap="round"
                        strokeDasharray={`${(score / 100) * c} ${c}`}
                        transform={`rotate(-90 ${box / 2} ${box / 2})`}
                    />
                )}
            </svg>
            <span className="text-sm font-medium text-slate-700">{loading ? 'Results are still loading…' : label}</span>
        </div>
    );
}

export default function SystemStatus({ tab, results: direct = [], asyncTests = [], info }) {
    const [asyncResults, setAsyncResults] = useState([]);
    const [pending, setPending] = useState(tab === 'status' ? asyncTests.length : 0);

    useEffect(() => {
        if (tab !== 'status') return;
        asyncTests.forEach((t) => {
            axios
                .post(`/admin/tools/system-status/test/${t.id}`, {}, { headers: { Accept: 'application/json' } })
                .then(({ data }) => setAsyncResults((r) => [...r, data]))
                .catch(() => setAsyncResults((r) => [...r, { id: t.id, label: `${t.label} could not be checked`, status: 'recommended', badge: { label: __("General") }, description: __("The test did not finish."), actions: [] }]))
                .finally(() => setPending((n) => n - 1));
        });
    }, [tab]);

    const results = useMemo(() => [...direct, ...asyncResults], [direct, asyncResults]);

    return (
        <AdminLayout title={__("System Status")}>
            <div className="cms-bleed-top -mx-4 -mt-4 mb-8 border-b border-slate-200 bg-white sm:-mx-6 sm:-mt-6 lg:-mx-8 lg:-mt-8">
                <div className="flex flex-col items-center gap-3 px-4 pt-6">
                    <h1 className="text-2xl font-semibold tracking-tight">{__("System Status")}</h1>
                    {tab === 'status' && <HealthCircle results={results} loading={pending > 0} />}
                    <nav className="mt-1 flex gap-6 text-sm">
                        {[
                            ['status', 'Status', '/admin/tools/system-status'],
                            ['info', 'Info', '/admin/tools/system-status?tab=info'],
                        ].map(([key, label, href]) => (
                            <Link key={key} href={href} className={cx('border-b-4 px-3 pb-3 pt-1', tab === key ? 'border-brand-600 font-semibold text-slate-900' : 'border-transparent text-slate-600 hover:text-slate-900')}>
                                {label}
                            </Link>
                        ))}
                    </nav>
                </div>
            </div>
            <div className="mx-auto max-w-4xl">{tab === 'status' ? <Status results={results} /> : <Info info={info} />}</div>
        </AdminLayout>
    );
}

function Status({ results }) {
    const critical = results.filter((r) => r.status === 'critical');
    const recommended = results.filter((r) => r.status === 'recommended');
    const good = results.filter((r) => r.status === 'good');
    const [showPassed, setShowPassed] = useState(false);

    return (
        <div data-system-status="status">
            <h2 className="text-lg font-semibold text-slate-900">{__("System Status")}</h2>
            <p className="mt-1 text-sm text-slate-600">{__("The system status check shows information about your BoholwebCMS configuration and items that may need your attention.")}</p>

            {critical.length === 0 && recommended.length === 0 && <p className="mt-6 text-sm text-emerald-700">{__("Great job! Everything is running smoothly here.")}</p>}
            {critical.length > 0 && (
                <Group title={`${critical.length} critical issue${critical.length > 1 ? 's' : ''}`} text="Critical issues are items that may have a high impact on your site’s performance or security. Resolving these issues should be prioritized." items={critical} />
            )}
            {recommended.length > 0 && (
                <Group
                    title={`${recommended.length} recommended improvement${recommended.length > 1 ? 's' : ''}`}
                    text="Recommended items are considered beneficial to your site, although not as important to prioritize as a critical issue. They may include improvements in areas such as security, performance, and user experience."
                    items={recommended}
                />
            )}

            <div className="mt-8 flex justify-center">
                <Button variant="secondary" onClick={() => setShowPassed((s) => !s)}>
                    {__("Passed tests")} <ChevronDown className={cx('ml-1 size-4 transition', showPassed && 'rotate-180')} />
                </Button>
            </div>
            {showPassed && <Group title={`${good.length} items with no issues detected`} items={good} />}
        </div>
    );
}

function Group({ title, text, items }) {
    return (
        <section className="mt-8">
            <h3 className="text-base font-semibold text-slate-900">{title}</h3>
            {text && <p className="mt-1 text-sm text-slate-600">{text}</p>}
            <div className="mt-3 divide-y divide-slate-200 border border-slate-200 bg-white">
                {items.map((r) => (
                    <Item key={r.id} item={r} />
                ))}
            </div>
        </section>
    );
}

function Item({ item }) {
    const [open, setOpen] = useState(false);
    const color = item.status === 'critical' ? 'border-red-600 text-red-700' : item.status === 'good' ? 'border-emerald-600 text-emerald-700' : 'border-brand-600 text-brand-700';
    return (
        <div data-test={item.id}>
            <button type="button" onClick={() => setOpen((o) => !o)} aria-expanded={open} className="flex w-full items-center gap-3 px-4 py-3.5 text-left text-sm hover:bg-slate-50">
                <span className="flex-1 font-medium text-slate-800">{item.label}</span>
                <span className={cx('rounded border px-2 py-0.5 text-xs font-medium', color)}>{item.badge?.label}</span>
                <ChevronDown className={cx('size-5 text-slate-500 transition', open && 'rotate-180')} />
            </button>
            {open && (
                <div className="px-4 pb-4 text-sm text-slate-700">
                    <HtmlContent html={item.description} className="pm-html [&_code]:rounded [&_code]:bg-slate-100 [&_code]:px-1 [&_code]:text-xs" />
                    {item.actions?.length > 0 && (
                        <p className="mt-3 flex flex-wrap gap-4">
                            {item.actions.map((a) => (
                                <a key={a.url} href={a.url} className="font-medium text-brand-600 hover:underline">
                                    {a.label}
                                </a>
                            ))}
                        </p>
                    )}
                </div>
            )}
        </div>
    );
}

function Info({ info }) {
    const [copied, setCopied] = useState(false);
    const [open, setOpen] = useState({ boholwebcms: true });
    const sections = Object.entries(info || {});

    const copy = () => {
        const text = sections
            .filter(([, s]) => !s.private)
            .map(([, s]) => `### ${s.label} ###\n\n${Object.entries(s.fields || {}).map(([k, v]) => `${k}: ${v}`).join('\n')}`)
            .join('\n\n');
        copyText('`\n' + text + '\n`').then((ok) => {
            setCopied(ok ? 'ok' : 'fail');
            setTimeout(() => setCopied(false), 2500);
        });
    };

    return (
        <div data-system-status="info">
            <h2 className="text-lg font-semibold text-slate-900">{__("System Status Info")}</h2>
            <p className="mt-1 text-sm text-slate-600">{__("This page shows details about the configuration of your BoholwebCMS site. If someone is helping you fix a problem, copy this information and send it to them.")}</p>
            <div className="mt-4">
                <Button variant="secondary" icon={copied === 'ok' ? Check : ClipboardCopy} aria-live="polite" onClick={copy}>
                    {copied === 'ok' ? __('Copied! Paste it into your support request.') : copied === 'fail' ? __('Couldn’t copy. Select the text below and press Ctrl+C.') : __('Copy site info to clipboard')}
                </Button>
            </div>
            <div className="mt-6 divide-y divide-slate-200 border border-slate-200 bg-white">
                {sections.map(([key, s]) => (
                    <div key={key}>
                        <button type="button" onClick={() => setOpen((o) => ({ ...o, [key]: !o[key] }))} aria-expanded={!!open[key]} className="flex w-full items-center gap-3 px-4 py-3.5 text-left text-sm hover:bg-slate-50">
                            <span className="flex-1 font-semibold text-slate-800">
                                {s.label} {key.startsWith('extensions_') || key === 'templates_inactive' ? `(${Object.keys(s.fields || {}).filter((k) => k !== '—').length})` : ''}
                            </span>
                            <ChevronDown className={cx('size-5 text-slate-500 transition', open[key] && 'rotate-180')} />
                        </button>
                        {open[key] && (
                            <div className="px-4 pb-4">
                                {s.description && <p className="mb-2 text-xs text-slate-500">{s.description}</p>}
                                <table className="w-full text-sm">
                                    <tbody className="divide-y divide-slate-100">
                                        {Object.entries(s.fields || {}).map(([k, v]) => (
                                            <tr key={k}>
                                                <th className="w-2/5 py-2 pr-4 text-left align-top font-medium text-slate-600">{k}</th>
                                                <td className="break-all py-2 text-slate-800">{String(v)}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}
