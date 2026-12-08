/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import { Link } from '@inertiajs/react';
import { ArrowRight, Code, ExternalLink, Globe, Heart, History, Lock, PartyPopper, Puzzle, Rocket, Scale, ShieldCheck, Sparkles, Users, Wrench, Zap } from 'lucide-react';
import { useState } from 'react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Badge, Button, Card, cx } from '../../Components/ui';
import HtmlContent from '../../../shared/HtmlContent';
import { __ } from '../../../shared/i18n';

const KIND = {
    new: { label: 'New', color: 'green' },
    improved: { label: 'Improved', color: 'blue' },
    changed: { label: 'Changed', color: 'amber' },
    fixed: { label: 'Fixed', color: 'slate' },
    security: { label: 'Security', color: 'red' },
    removed: { label: 'Removed', color: 'red' },
    deprecated: { label: 'Deprecated', color: 'amber' },
    developers: { label: 'Developers', color: 'brand' },
    other: { label: 'Other', color: 'slate' },
};
const FEATURE_ICONS = [Sparkles, Rocket, Zap, Puzzle, ShieldCheck, Globe];

const tabHref = (key) => (key === 'whats-new' ? '/admin/about' : `/admin/about?tab=${key}`);

export function KindBadge({ kind }) {
    const k = KIND[kind] ?? KIND.other;
    return (
        <Badge color={k.color} className="shrink-0">
            {__(k.label)}
        </Badge>
    );
}

/** One "- Kind: text" line of the release notes. */
function ChangeItem({ item }) {
    return (
        <li className="flex items-start gap-3 py-2">
            <KindBadge kind={item.kind} />
            <span className="cms-notes min-w-0 text-sm leading-6 text-slate-700">
                {item.title && (
                    <>
                        <strong className="text-slate-900" dangerouslySetInnerHTML={{ __html: item.title }} />{' '}
                    </>
                )}
                <span dangerouslySetInnerHTML={{ __html: item.html }} />
            </span>
        </li>
    );
}

function Hero({ version, line, credits, tabs, tab }) {
    return (
        <div className="cms-bleed-top -mx-4 -mt-4 mb-8 sm:-mx-6 sm:-mt-6 lg:-mx-8 lg:-mt-8">
            <div className="relative overflow-hidden bg-gradient-to-br from-slate-950 via-brand-700 to-brand-500 px-6 pb-16 pt-12 text-white sm:px-10">
                <div aria-hidden="true" className="pointer-events-none absolute -right-24 -top-24 size-96 rounded-full bg-white/10 blur-2xl" />
                <div aria-hidden="true" className="pointer-events-none absolute -bottom-32 left-1/3 size-80 rounded-full bg-brand-500/40 blur-3xl" />
                <div className="relative mx-auto flex max-w-5xl flex-col gap-6 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <p className="text-sm font-medium uppercase tracking-[0.2em] text-brand-100">{credits.name}</p>
                        <h1 className="mt-2 text-6xl font-black leading-none tracking-tight sm:text-8xl">
                            {line}
                            <span className="sr-only"> ({version})</span>
                        </h1>
                        <p className="mt-4 max-w-xl text-lg text-brand-50/90">{__('Thanks for keeping your site up to date. Here is what this version brings.')}</p>
                    </div>
                    <div className="flex flex-col items-start gap-1 rounded-xl bg-white/10 px-5 py-4 text-sm backdrop-blur sm:items-end">
                        <span className="text-brand-100">{__('Installed version')}</span>
                        <span className="font-mono text-2xl font-semibold">{version}</span>
                        <a href={credits.company_url} target="_blank" rel="noopener noreferrer" className="text-brand-100 hover:text-white hover:underline">
                            {__('by')} {credits.company}
                        </a>
                    </div>
                </div>
            </div>
            <nav aria-label={__('About sections')} className="relative mx-auto -mt-7 flex max-w-5xl gap-1 overflow-x-auto rounded-xl border border-slate-200 bg-white p-1.5 shadow-sm">
                {tabs.map((t) => (
                    <Link
                        key={t.key}
                        href={tabHref(t.key)}
                        preserveScroll
                        aria-current={t.key === tab ? 'page' : undefined}
                        className={cx(
                            'whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium transition',
                            t.key === tab ? 'bg-brand-600 text-white shadow' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                        )}
                    >
                        {t.label}
                    </Link>
                ))}
            </nav>
        </div>
    );
}

function WhatsNew({ data, line, justUpdated }) {
    const { release, features = [], more = [], patches = [], update, skipped = [], packages = [] } = data;
    const shown = window.CMS?.Hook ? window.CMS.Hook.process('admin:about:features', features, data) : features;

    return (
        <div className="space-y-10">
            {update && (justUpdated || skipped.length > 0) && (
                <div className="flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-emerald-900">
                    <PartyPopper className="mt-0.5 size-5 shrink-0" aria-hidden="true" />
                    <p className="text-sm">
                        {__('Your site was updated from')} <strong>{update.from}</strong> {__('to')} <strong>{update.to}</strong>.{' '}
                        {skipped.length > 0 && __('You also received the changes of the versions in between — see them below.')}
                        {packages.length > 0 && (
                            <span className="mt-1 block">
                                {__('Updated to match:')} {packages.map((p) => `${p.name} ${p.from} → ${p.to}`).join(', ')}.
                            </span>
                        )}
                    </p>
                </div>
            )}

            {patches.length > 0 && (
                <section aria-labelledby="about-patches" className="rounded-xl border border-slate-200 bg-white">
                    <h2 id="about-patches" className="flex items-center gap-2 border-b border-slate-200 px-5 py-3 text-base font-semibold">
                        <ShieldCheck className="size-5 text-brand-600" aria-hidden="true" /> {__('Maintenance and security updates')}
                    </h2>
                    <ul className="divide-y divide-slate-100">
                        {patches.map((p) => (
                            <li key={p.version} className="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                                <span>
                                    <strong>{p.summary}</strong>
                                    {p.date && <span className="ml-2 text-slate-500">{p.date}</span>}
                                </span>
                                <Link href={`/admin/about?tab=history#v${p.version}`} className="inline-flex items-center gap-1 font-medium text-brand-700 hover:underline">
                                    {__('Release notes')} <ArrowRight className="size-3.5" aria-hidden="true" />
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            {release ? (
                <section aria-labelledby="about-welcome">
                    <h2 id="about-welcome" className="text-3xl font-bold tracking-tight text-slate-900">
                        {__('Welcome to version')} {line}
                    </h2>
                    {release.intro && <div className="cms-notes mt-3 max-w-3xl space-y-3 text-base leading-7 text-slate-700" dangerouslySetInnerHTML={{ __html: release.intro }} />}

                    {shown.length > 0 && (
                        <div className="mt-8 grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                            {shown.map((f, i) => {
                                const FeatureIcon = FEATURE_ICONS[i % FEATURE_ICONS.length];
                                return (
                                    <article key={i} className="rounded-xl border border-slate-200 bg-white p-5 shadow-sm">
                                        <span className="grid size-10 place-items-center rounded-lg bg-brand-50 text-brand-700">
                                            <FeatureIcon className="size-5" aria-hidden="true" />
                                        </span>
                                        <h3 className="mt-4 text-base font-semibold text-slate-900" dangerouslySetInnerHTML={{ __html: f.title }} />
                                        <p className="cms-notes mt-2 text-sm leading-6 text-slate-600" dangerouslySetInnerHTML={{ __html: f.html }} />
                                    </article>
                                );
                            })}
                        </div>
                    )}

                    {more.length > 0 && (
                        <Card title={__('Also in this release')} className="mt-8">
                            <ul className="divide-y divide-slate-100">
                                {more.map((item, i) => (
                                    <ChangeItem key={i} item={item} />
                                ))}
                            </ul>
                        </Card>
                    )}
                </section>
            ) : (
                <p className="text-sm text-slate-600">{__('No release notes were found for this version.')}</p>
            )}

            {skipped.length > 0 && (
                <section aria-labelledby="about-skipped">
                    <h2 id="about-skipped" className="mb-3 text-xl font-semibold">
                        {__('Since')} {update.from}
                    </h2>
                    <div className="space-y-2">
                        {skipped.map((s) => (
                            <details key={s.version} className="group rounded-xl border border-slate-200 bg-white">
                                <summary className="flex cursor-pointer list-none items-center justify-between gap-3 px-5 py-3 text-sm">
                                    <span>
                                        <strong className="font-mono">{s.version}</strong> <span className="text-slate-600">— {s.summary}</span>
                                    </span>
                                    <span className="text-xs text-brand-700 group-open:hidden">{__('Show')}</span>
                                </summary>
                                <ul className="divide-y divide-slate-100 border-t border-slate-100 px-5">
                                    {s.items.map((item, i) => (
                                        <ChangeItem key={i} item={item} />
                                    ))}
                                </ul>
                            </details>
                        ))}
                    </div>
                </section>
            )}
        </div>
    );
}

function HistoryTab({ releases }) {
    const [filter, setFilter] = useState('all');
    const kinds = ['all', 'new', 'fixed', 'security'];
    return (
        <div className="space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 className="flex items-center gap-2 text-2xl font-bold tracking-tight">
                    <History className="size-6 text-brand-600" aria-hidden="true" /> {__('Release History')}
                </h2>
                <div className="flex gap-1 rounded-lg bg-slate-200/60 p-1 text-sm" role="group" aria-label={__('Show changes')}>
                    {kinds.map((k) => (
                        <button
                            key={k}
                            type="button"
                            aria-pressed={filter === k}
                            onClick={() => setFilter(k)}
                            className={cx('rounded-md px-3 py-1', filter === k ? 'bg-white font-medium shadow-sm' : 'text-slate-600 hover:text-slate-900')}
                        >
                            {k === 'all' ? __('All') : __(KIND[k].label)}
                        </button>
                    ))}
                </div>
            </div>
            <ol className="relative space-y-6 border-l-2 border-slate-200 pl-6">
                {releases.map((r) => {
                    const items = filter === 'all' ? r.items : r.items.filter((i) => i.kind === filter);
                    if (filter !== 'all' && items.length === 0) return null;
                    return (
                        <li key={r.version} id={`v${r.version}`} className="relative scroll-mt-20">
                            <span aria-hidden="true" className={cx('absolute -left-[33px] top-1.5 size-4 rounded-full border-4 border-slate-100', r.patch ? 'bg-slate-400' : 'bg-brand-600')} />
                            <div className="rounded-xl border border-slate-200 bg-white p-5">
                                <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                    <h3 className="font-mono text-lg font-semibold">{r.version}</h3>
                                    {r.date && <span className="text-sm text-slate-500">{r.date}</span>}
                                    <Badge color={r.patch ? 'slate' : 'blue'}>{r.patch ? __('Maintenance') : __('Feature release')}</Badge>
                                </div>
                                <p className="mt-1 text-sm text-slate-600">{r.summary}</p>
                                {filter === 'all' && r.intro && <div className="cms-notes mt-3 space-y-2 text-sm leading-6 text-slate-700" dangerouslySetInnerHTML={{ __html: r.intro }} />}
                                {items.length > 0 && (
                                    <ul className="mt-2 divide-y divide-slate-100">
                                        {items.map((item, i) => (
                                            <ChangeItem key={i} item={item} />
                                        ))}
                                    </ul>
                                )}
                            </div>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}

function CreditsTab({ data, credits }) {
    const { makers = [], software = [], extensions = [] } = data;
    return (
        <div className="space-y-10">
            <section aria-labelledby="credits-makers">
                <h2 id="credits-makers" className="text-2xl font-bold tracking-tight">
                    {__('Made by')}
                </h2>
                <div className="mt-4 grid gap-4 sm:grid-cols-2">
                    {makers.map((m) => (
                        <a key={m.name} href={m.url} target="_blank" rel="noopener noreferrer" className="group flex items-center gap-4 rounded-xl border border-slate-200 bg-white p-5 hover:border-brand-500">
                            <span className="grid size-12 shrink-0 place-items-center rounded-full bg-brand-600 text-lg font-bold text-white">{m.name[0]}</span>
                            <span>
                                <span className="block font-semibold text-slate-900 group-hover:text-brand-700">{m.name}</span>
                                <span className="block text-sm text-slate-600">{m.role}</span>
                            </span>
                        </a>
                    ))}
                </div>
                <p className="mt-4 text-sm text-slate-600">
                    {credits.copyright}. {__('Released under the')} {credits.license} {__('License.')}
                </p>
            </section>

            {extensions.length > 0 && (
                <section aria-labelledby="credits-ext">
                    <h2 id="credits-ext" className="text-xl font-semibold">
                        {__('Extensions and templates on this site')}
                    </h2>
                    <ul className="mt-3 grid gap-2 sm:grid-cols-2">
                        {extensions.map((e, i) => (
                            <li key={i} className="rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm">
                                {e.url ? (
                                    <a href={e.url} target="_blank" rel="noopener noreferrer" className="font-medium text-brand-700 hover:underline">
                                        {e.name}
                                    </a>
                                ) : (
                                    <span className="font-medium">{e.name}</span>
                                )}
                                {e.role && <span className="text-slate-600"> — {e.role}</span>}
                            </li>
                        ))}
                    </ul>
                </section>
            )}

            <section aria-labelledby="credits-software">
                <h2 id="credits-software" className="flex items-center gap-2 text-xl font-semibold">
                    <Heart className="size-5 text-rose-500" aria-hidden="true" /> {__('Built with open-source software')}
                </h2>
                <p className="mt-1 text-sm text-slate-600">{__('Thank you to the people who make and maintain these projects.')}</p>
                <ul className="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {software.map((s) => (
                        <li key={s.name} className="rounded-lg border border-slate-200 bg-white px-4 py-3">
                            <a href={s.url} target="_blank" rel="noopener noreferrer" className="inline-flex items-center gap-1 font-medium text-slate-900 hover:text-brand-700 hover:underline">
                                {s.name} <ExternalLink className="size-3 opacity-50" aria-hidden="true" />
                            </a>
                            <span className="block text-sm text-slate-600">
                                {s.role} · {s.license}
                            </span>
                        </li>
                    ))}
                </ul>
            </section>
        </div>
    );
}

function LicenseTab({ data, credits }) {
    const rights = [
        [Rocket, __('Use it'), __('Run it for any website and any purpose — personal, business or for clients.')],
        [Code, __('Study and change it'), __('Read every line of the code and adapt it to your needs.')],
        [Users, __('Share it'), __('Give copies to others, with or without your changes.')],
        [Wrench, __('Build on it'), __('Make and sell extensions, templates and sites built with it.')],
    ];
    return (
        <div className="space-y-8">
            <div>
                <h2 className="flex items-center gap-2 text-2xl font-bold tracking-tight">
                    <Scale className="size-6 text-brand-600" aria-hidden="true" /> {__('Your rights')}
                </h2>
                <p className="mt-2 max-w-3xl text-slate-700">
                    {credits.name} {__('is free and open-source software under the')} <strong>{data.name} {__('License')}</strong>. {__('In plain words, you may:')}
                </p>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                {rights.map(([RightIcon, title, text]) => (
                    <div key={title} className="flex gap-4 rounded-xl border border-slate-200 bg-white p-5">
                        <span className="grid size-10 shrink-0 place-items-center rounded-lg bg-emerald-50 text-emerald-700">
                            <RightIcon className="size-5" aria-hidden="true" />
                        </span>
                        <span>
                            <span className="block font-semibold text-slate-900">{title}</span>
                            <span className="block text-sm text-slate-600">{text}</span>
                        </span>
                    </div>
                ))}
            </div>
            <div className="rounded-xl border border-amber-200 bg-amber-50 px-5 py-4 text-sm text-amber-900">
                <strong>{__('The one condition:')}</strong> {__('keep the copyright notice and the license text in copies of the software.')}{' '}
                {__('The software comes without warranty. Extensions and templates by other authors may use their own licenses.')}
            </div>
            {data.text && (
                <details className="rounded-xl border border-slate-200 bg-white">
                    <summary className="cursor-pointer px-5 py-3 text-sm font-medium">{__('Read the full license text')}</summary>
                    <pre className="overflow-x-auto whitespace-pre-wrap border-t border-slate-100 px-5 py-4 text-xs leading-5 text-slate-700">{data.text}</pre>
                </details>
            )}
        </div>
    );
}

function PrivacyTab({ data, credits }) {
    return (
        <div className="max-w-3xl space-y-6">
            <h2 className="flex items-center gap-2 text-2xl font-bold tracking-tight">
                <Lock className="size-6 text-brand-600" aria-hidden="true" /> {__('Privacy')}
            </h2>
            <p className="text-slate-700">
                {__('Your content, users and settings stay on your own server.')} {credits.name} {__('has no tracking, no analytics and no advertising. It only contacts other servers for the things listed here.')}
            </p>
            <Card title={__('Update checks')}>
                {data.updates_enabled ? (
                    <div className="space-y-3 text-sm text-slate-700">
                        <p>
                            {__('About every')} {data.check_hours} {__('hours, the site asks')} <strong>{data.update_host}</strong> {__('whether a new version exists, and downloads it when you click Update. Extensions and templates with an update address are checked the same way.')}
                        </p>
                        <p>{__('Each request identifies the site like this — nothing else about your site, your visitors or your content is sent:')}</p>
                        <code className="block overflow-x-auto rounded-lg bg-slate-100 px-3 py-2 text-xs">User-Agent: {data.user_agent}</code>
                    </div>
                ) : (
                    <p className="text-sm text-slate-700">{__('Update checks are turned off on this site, so it does not contact the update server.')}</p>
                )}
            </Card>
            <Card title={__('Avatars')}>
                <p className="text-sm text-slate-700">
                    {data.avatars
                        ? __('Avatars are on: the browsers of people viewing comments and user lists load profile pictures from Gravatar, using a hash of the email address.')
                        : __('Avatars are off, so no profile pictures are loaded from other servers.')}
                </p>
            </Card>
            <Card title={__('Your privacy policy')}>
                <p className="text-sm text-slate-700">
                    {data.privacy_page ? __('Your site has a privacy policy page.') : __('Your site has no privacy policy page yet.')}{' '}
                    {__('Extensions you install may collect or send other data — check their descriptions.')}
                </p>
                {data.can_manage && (
                    <div className="mt-3">
                        <Button href="/admin/settings/privacy" variant="secondary" size="sm">
                            {__('Privacy settings')}
                        </Button>
                    </div>
                )}
            </Card>
        </div>
    );
}

function CommunityTab({ links }) {
    const developer = [
        [Puzzle, __('Write an extension'), __('Add features with events and modifiers: Hook::on(), Hook::modify(), Panel::menu() and more.')],
        [Sparkles, __('Design a template'), __('Build a site design with React and the template kit.')],
        [Globe, __('Translate'), __('Make a translation template with php tools/make-pot.php and add lang/{locale}.json.')],
    ];
    return (
        <div className="space-y-10">
            <section aria-labelledby="community-links">
                <h2 id="community-links" className="text-2xl font-bold tracking-tight">
                    {__('Community')}
                </h2>
                <div className="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {links.map((l) => (
                        <a key={l.key ?? l.url} href={l.url} target="_blank" rel="noopener noreferrer" className="group rounded-xl border border-slate-200 bg-white p-5 hover:border-brand-500">
                            <span className="flex items-center justify-between font-semibold text-slate-900 group-hover:text-brand-700">
                                {l.title} <ExternalLink className="size-4 opacity-50" aria-hidden="true" />
                            </span>
                            <span className="mt-1 block text-sm text-slate-600">{l.description}</span>
                        </a>
                    ))}
                </div>
            </section>
            <section aria-labelledby="community-build">
                <h2 id="community-build" className="text-xl font-semibold">
                    {__('Build with us')}
                </h2>
                <div className="mt-4 grid gap-4 md:grid-cols-3">
                    {developer.map(([DevIcon, title, text]) => (
                        <div key={title} className="rounded-xl bg-slate-900 p-5 text-slate-200">
                            <DevIcon className="size-6 text-brand-500" aria-hidden="true" />
                            <h3 className="mt-3 font-semibold text-white">{title}</h3>
                            <p className="mt-1 text-sm text-slate-400">{text}</p>
                        </div>
                    ))}
                </div>
                <p className="mt-4 text-sm text-slate-600">
                    {__('Every hook registered on this site is listed in')}{' '}
                    <Link href="/admin/tools/hooks" className="font-medium text-brand-700 hover:underline">
                        {__('Tools → Hooks')}
                    </Link>
                    .
                </p>
            </section>
        </div>
    );
}

export default function About({ tab, tabs, version, line, credits, justUpdated, data }) {
    return (
        <AdminLayout title={`${__('About')} ${credits.name}`}>
            <Hero version={version} line={line} credits={credits} tabs={tabs} tab={tab} />
            <div className="mx-auto max-w-5xl">
                {tab === 'whats-new' && <WhatsNew data={data} line={line} justUpdated={justUpdated} />}
                {tab === 'history' && <HistoryTab releases={data.releases ?? []} />}
                {tab === 'credits' && <CreditsTab data={data} credits={credits} />}
                {tab === 'license' && <LicenseTab data={data} credits={credits} />}
                {tab === 'privacy' && <PrivacyTab data={data} credits={credits} />}
                {tab === 'community' && <CommunityTab links={data.links ?? []} />}
                {!['whats-new', 'history', 'credits', 'license', 'privacy', 'community'].includes(tab) && <HtmlContent html={data.html ?? ''} className="pm-html" />}
            </div>
        </AdminLayout>
    );
}
