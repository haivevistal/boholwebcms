/**
 * BoholwebCMS — Copyright (c) 2026 BoholwebWP
 * Licensed under the MIT License. https://boholwebcms.com
 */

import axios from 'axios';
import { useEffect, useMemo, useState } from 'react';
import { BookOpen, Play } from 'lucide-react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Button, Card, CopyButton, Notice, PageHeader, cx } from '../../Components/ui';
import { __ } from '../../../shared/i18n';

const INTROSPECTION = `query Schema {
  __schema {
    queryType { name } mutationType { name }
    types { name kind description fields { name description args { name type { ...T } } type { ...T } } inputFields { name type { ...T } } enumValues { name } }
  }
}
fragment T on __Type { kind name ofType { kind name ofType { kind name ofType { kind name } } } }`;

function examples(entryTypes) {
    const list = [
        {
            label: __('Site and menus'),
            query: `{
  site { title tagline url language }
  menuLocations { name description items { title url } }
}`,
        },
        {
            label: __('Latest entries'),
            query: `query Latest($perPage: Int = 5) {
  entries(perPage: $perPage) {
    total
    nodes { id title slug url publishedAt author { name } image { url } }
  }
}`,
            variables: '{\n  "perPage": 5\n}',
        },
        {
            label: __('One entry by slug'),
            query: `query One($slug: String!) {
  entry(slug: $slug) {
    title
    seo { description noindex }
    content
    terms(taxonomy: "category") { name slug }
    comments { nodes { authorName content } }
  }
}`,
            variables: '{\n  "slug": "hello-world"\n}',
        },
        {
            label: __('Search'),
            query: `{
  search(query: "hello") { nodes { id title type url } }
}`,
        },
        {
            label: __('Create a draft (mutation)'),
            query: `mutation Draft($input: EntryInput!) {
  createEntry(type: "post", input: $input) { id title status }
}`,
            variables: '{\n  "input": { "title": "Written over GraphQL", "content": "<p>Hello!</p>", "status": "draft" }\n}',
        },
    ];
    const extra = entryTypes.filter((t) => !['post', 'page'].includes(t));
    if (extra.length) {
        list.splice(2, 0, {
            label: __('Custom entry type: %s').replace('%s', extra[0]),
            query: `{
  entries(type: "${extra[0]}", perPage: 10) { nodes { id title url meta } }
}`,
        });
    }
    return list;
}

function typeName(t) {
    if (!t) return '';
    if (t.kind === 'NON_NULL') return `${typeName(t.ofType)}!`;
    if (t.kind === 'LIST') return `[${typeName(t.ofType)}]`;
    return t.name;
}

function Docs({ schema, onPick }) {
    const [filter, setFilter] = useState('');
    const [open, setOpen] = useState('Query');
    if (!schema) return <p className="text-sm text-slate-500">{__('Loading the schema…')}</p>;
    const types = schema.types.filter((t) => !t.name.startsWith('__') && ['OBJECT', 'INPUT_OBJECT', 'ENUM', 'SCALAR'].includes(t.kind));
    const roots = [schema.queryType?.name, schema.mutationType?.name].filter(Boolean);
    const shown = types
        .filter((t) => !filter || t.name.toLowerCase().includes(filter.toLowerCase()) || (t.fields || []).some((f) => f.name.toLowerCase().includes(filter.toLowerCase())))
        .sort((a, b) => (roots.includes(b.name) - roots.includes(a.name)) || a.name.localeCompare(b.name));
    const current = types.find((t) => t.name === open);

    return (
        <div className="space-y-3 text-sm">
            <input value={filter} onChange={(e) => setFilter(e.target.value)} placeholder={__('Find a type or field…')}
                className="w-full rounded-md border border-slate-300 px-2 py-1.5 text-sm" />
            <div className="flex max-h-28 flex-wrap gap-1 overflow-auto">
                {shown.map((t) => (
                    <button key={t.name} type="button" onClick={() => setOpen(t.name)}
                        className={cx('rounded px-2 py-0.5 font-mono text-xs', t.name === open ? 'bg-blue-600 text-white' : roots.includes(t.name) ? 'bg-blue-50 text-blue-700' : 'bg-slate-100 text-slate-700')}>
                        {t.name}
                    </button>
                ))}
            </div>
            {current && (
                <div className="max-h-[420px] overflow-auto rounded-md border border-slate-200">
                    <div className="border-b border-slate-200 bg-slate-50 px-3 py-2 font-mono font-semibold">{current.name}</div>
                    {current.description && <p className="px-3 pt-2 text-slate-600">{current.description}</p>}
                    <ul className="divide-y divide-slate-100">
                        {(current.fields || current.inputFields || []).map((f) => (
                            <li key={f.name} className="px-3 py-1.5">
                                <button type="button" className="font-mono text-blue-700 hover:underline" onClick={() => onPick(current.name, f)}>{f.name}</button>
                                {f.args?.length > 0 && <span className="font-mono text-slate-500">({f.args.map((a) => `${a.name}: ${typeName(a.type)}`).join(', ')})</span>}
                                <span className="font-mono text-slate-500">: </span>
                                <button type="button" className="font-mono text-emerald-700 hover:underline" onClick={() => setOpen(typeName(f.type).replace(/[[\]!]/g, ''))}>{typeName(f.type)}</button>
                                {f.description && <div className="text-xs text-slate-500">{f.description}</div>}
                            </li>
                        ))}
                        {(current.enumValues || []).map((v) => <li key={v.name} className="px-3 py-1.5 font-mono">{v.name}</li>)}
                    </ul>
                </div>
            )}
        </div>
    );
}

export default function GraphQLExplorer({ endpoint, available = true, entryTypes = [], settingsUrl }) {
    const samples = useMemo(() => examples(entryTypes), [entryTypes]);
    const [query, setQuery] = useState(samples[0].query);
    const [variables, setVariables] = useState('');
    const [result, setResult] = useState('');
    const [status, setStatus] = useState(null);
    const [busy, setBusy] = useState(false);
    const [schema, setSchema] = useState(null);
    const [schemaError, setSchemaError] = useState('');

    const post = (body) => axios.post(endpoint, body, { headers: { Accept: 'application/json' }, validateStatus: () => true });

    useEffect(() => {
        if (!available) return;
        post({ query: INTROSPECTION }).then((r) => {
            if (r.data?.data?.__schema) setSchema(r.data.data.__schema);
            else setSchemaError(r.data?.errors?.[0]?.message || r.data?.error?.message || __('Could not load the schema.'));
        }).catch(() => setSchemaError(__('Could not load the schema.')));
    }, []);

    const run = async () => {
        let vars = null;
        if (variables.trim()) {
            try {
                vars = JSON.parse(variables);
            } catch {
                setStatus(400);
                setResult(__('The variables are not valid JSON.'));
                return;
            }
        }
        setBusy(true);
        const started = performance.now();
        try {
            const r = await post({ query, variables: vars });
            setStatus(`${r.status} · ${Math.round(performance.now() - started)} ms`);
            setResult(JSON.stringify(r.data, null, 2));
        } catch (e) {
            setStatus(0);
            setResult(String(e?.message || e));
        } finally {
            setBusy(false);
        }
    };

    const onKey = (e) => {
        if ((e.ctrlKey || e.metaKey) && e.key === 'Enter') {
            e.preventDefault();
            run();
        }
    };

    const curl = useMemo(() => {
        let vars = null;
        try { vars = variables.trim() ? JSON.parse(variables) : null; } catch { /* sent as typed */ }
        const body = JSON.stringify(vars ? { query, variables: vars } : { query });
        return `curl -X POST '${endpoint}' \\\n  -H 'Content-Type: application/json' \\\n  -H 'Authorization: Bearer YOUR_API_KEY' \\\n  --data '${body.replace(/'/g, "'\\''")}'`;
    }, [query, variables, endpoint]);


    const pick = (typeName_, field) => {
        if (typeName_ !== schema?.queryType?.name && typeName_ !== schema?.mutationType?.name) return;
        const kind = typeName_ === schema?.mutationType?.name ? 'mutation ' : '';
        const args = (field.args || []).filter((a) => a.type.kind === 'NON_NULL').map((a) => `${a.name}: $${a.name}`).join(', ');
        const decl = (field.args || []).filter((a) => a.type.kind === 'NON_NULL').map((a) => `$${a.name}: ${typeName(a.type)}`).join(', ');
        setQuery(`${kind}${decl ? `${kind ? '' : 'query '}Q(${decl}) ` : ''}{\n  ${field.name}${args ? `(${args})` : ''} {\n    __typename\n  }\n}`);
    };

    return (
        <AdminLayout title={__('GraphQL Explorer')}>
            <PageHeader title={__('GraphQL Explorer')} description={<>{__('Endpoint:')} <code>{endpoint}</code> — {__('runs as you, with your permissions.')} <a href={settingsUrl} className="text-blue-700 hover:underline">{__('Configuration → API')}</a></>} />

            {!available && <Notice type="error" className="mb-4">{__('The GraphQL library is not installed. Run "composer install" in the site folder.')}</Notice>}

            <div className="mb-3 flex flex-wrap gap-2">
                {samples.map((s) => (
                    <Button key={s.label} variant="secondary" size="sm" onClick={() => { setQuery(s.query); setVariables(s.variables || ''); }}>{s.label}</Button>
                ))}
            </div>

            <div className="grid gap-4 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_320px]">
                <Card title={__('Query')} actions={<Button size="sm" icon={Play} loading={busy} onClick={run} disabled={!available}>{__('Run')} <span className="ml-1 hidden text-xs opacity-70 sm:inline">Ctrl+↵</span></Button>}>
                    <textarea value={query} onChange={(e) => setQuery(e.target.value)} onKeyDown={onKey} spellCheck={false} aria-label={__('Query')}
                        className="h-80 w-full resize-y rounded-md border border-slate-300 p-2 font-mono text-xs leading-5" />
                    <label className="mt-3 block text-xs font-medium text-slate-600">{__('Variables (JSON)')}</label>
                    <textarea value={variables} onChange={(e) => setVariables(e.target.value)} onKeyDown={onKey} spellCheck={false} aria-label={__('Variables (JSON)')}
                        className="h-24 w-full resize-y rounded-md border border-slate-300 p-2 font-mono text-xs leading-5" placeholder="{}" />
                </Card>
                <Card title={__('Result')} actions={status !== null && <span className="text-xs text-slate-500">{status}</span>}>
                    <pre className="h-[27rem] overflow-auto whitespace-pre-wrap break-words rounded-md bg-slate-900 p-3 font-mono text-xs leading-5 text-slate-100">{result || __('Press Run to see the answer.')}</pre>
                </Card>
                <Card title={<span className="inline-flex items-center gap-1.5"><BookOpen className="h-4 w-4" />{__('Schema')}</span>}>
                    {schemaError ? <Notice type="warning">{schemaError}</Notice> : <Docs schema={schema} onPick={pick} />}
                </Card>
            </div>

            <Card title={__('From your app')} className="mt-4" actions={<CopyButton text={curl} message={__('Command copied')} />}>
                <p className="mb-2 text-sm text-slate-600">{__('Create an API key on your profile (Users → Profile → API keys) and send it as a Bearer token. Read-only keys can run queries but not mutations.')}</p>
                <pre className="overflow-auto rounded-md bg-slate-100 p-3 font-mono text-xs">{curl}</pre>
            </Card>
        </AdminLayout>
    );
}
