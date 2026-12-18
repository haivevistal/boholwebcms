/*!
 * BoholwebCMS — BoholwebAI. Copyright (c) 2026 BoholwebWP. Licensed under the MIT License. https://boholwebcms.com
 */

import { useEffect, useState } from 'react';
import { Badge, Button, Card, Checkbox, FormRow, Input, Notice, PageHeader, Spinner, Textarea, cx } from '../Components/ui';
import { __, call } from './api';

const STATUS_COLOR = { active: 'green', awaiting_approval: 'amber', testing: 'amber', failed: 'red', rolled_back: 'red', draft: 'slate', discarded: 'slate', superseded: 'slate' };

/** Model dropdown: the provider's live list (free models first), the saved value, and "Other…" to type any id. */
function ModelPicker({ id, p, value, onChange, state, onLoad, canLoad }) {
    const list = state?.list || [];
    const [freeOnly, setFreeOnly] = useState(p.id === 'openrouter');
    const [custom, setCustom] = useState(false);
    const hasFree = list.some((m) => m.free);
    const shown = freeOnly && hasFree ? list.filter((m) => m.free || m.id === value) : list;
    const known = list.some((m) => m.id === value);
    const typing = custom || (value !== '' && list.length > 0 && !known);

    return (
        <div>
            <div className="mb-1 flex items-center justify-between gap-2">
                <label htmlFor={`${id}-model`} className="block text-xs font-medium text-slate-600">{__('Model')}</label>
                <div className="flex items-center gap-3 text-xs">
                    {hasFree && p.id === 'openrouter' ? (
                        <label className="inline-flex items-center gap-1 text-slate-600">
                            <input type="checkbox" className="size-3.5" checked={freeOnly} onChange={(e) => setFreeOnly(e.target.checked)} /> {__('Free models only')}
                        </label>
                    ) : null}
                    <button type="button" className="text-brand-600 hover:underline disabled:opacity-40" disabled={!canLoad || state?.loading} onClick={onLoad}>
                        {state?.loading ? __('Loading…') : list.length ? __('Refresh list') : __('Load models')}
                    </button>
                </div>
            </div>
            {typing ? (
                <div className="flex gap-2">
                    <Input id={`${id}-model`} value={value} placeholder={__('Type a model id')} onChange={(e) => onChange(e.target.value)} />
                    {list.length ? <Button variant="secondary" size="sm" onClick={() => { setCustom(false); if (!known) onChange(''); }}>{__('List')}</Button> : null}
                </div>
            ) : (
                <select id={`${id}-model`} value={known || value === '' ? value : ''} onChange={(e) => (e.target.value === '__other' ? setCustom(true) : onChange(e.target.value))}
                    className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                    {!value ? <option value="">{list.length ? __('— Choose a model —') : canLoad ? __('— Load the models to choose —') : __('— Add a key first —')}</option> : null}
                    {value && !list.length ? <option value={value}>{value}</option> : null}
                    {hasFree && !freeOnly ? (<>
                        <optgroup label={__('Free')}>{shown.filter((m) => m.free).map((m) => <option key={m.id} value={m.id}>{m.label}</option>)}</optgroup>
                        <optgroup label={__('Paid')}>{shown.filter((m) => !m.free).map((m) => <option key={m.id} value={m.id}>{m.label}</option>)}</optgroup>
                    </>) : shown.map((m) => <option key={m.id} value={m.id}>{m.label}{m.free && p.id !== 'ollama' ? ` — ${__('free')}` : ''}</option>)}
                    <option value="__other">{__('Other (type a model id)…')}</option>
                </select>
            )}
            {state?.error ? <p className="mt-1 text-xs text-red-600">{state.error}</p> : null}
            {list.length ? <p className="mt-1 text-xs text-slate-500">{shown.length} {__('of')} {list.length} {__('models shown')}{p.id === 'openrouter' ? ' · ' + __('only models that can use tools are listed') : ''}</p> : null}
        </div>
    );
}

function ProviderCard({ p, selected, onSelect, keyValue, onKey, model, onModel, models, onClear, onLoad, onTest, busy, test, clearing, baseUrl, onBaseUrl, context, onContext, region, onRegion }) {
    const id = `bwai-${p.id}`;
    const hasKey = (p.key_set && !clearing) || keyValue !== '' || !p.needs_key;
    const saved = p.key_set && !clearing;

    return (
        <section className={cx('rounded-lg border bg-white p-4 shadow-sm', selected ? 'border-brand-500 ring-2 ring-brand-100' : 'border-slate-200')} aria-labelledby={`${id}-title`}>
            <div className="flex items-start justify-between gap-3">
                <div>
                    <h3 id={`${id}-title`} className="flex flex-wrap items-center gap-2 text-sm font-semibold text-slate-800">
                        {p.label}
                        {!p.needs_key ? <Badge color="green">{__('No key needed')}</Badge>
                            : p.key_source === 'env' ? <Badge color="blue">{__('Key in .env')}</Badge>
                            : saved ? <Badge color="green">{__('Key saved')}</Badge>
                                : clearing ? <Badge color="red">{__('Removed on save')}</Badge>
                                    : <Badge>{__('No key')}</Badge>}
                    </h3>
                    {p.key_url ? <a className="mt-0.5 inline-block text-xs text-brand-600 hover:underline" href={p.key_url} target="_blank" rel="noopener noreferrer">{p.needs_key ? __('Get a key') : __('Download Ollama')}</a> : null}
                    {p.note ? <p className="mt-1 max-w-md text-xs text-slate-500">{p.note}</p> : null}
                </div>
                <label className="inline-flex items-center gap-1.5 text-xs font-medium text-slate-700">
                    <input type="radio" name="bwai-provider" className="size-4 text-brand-600" checked={selected} onChange={onSelect} />
                    {selected ? __('Used by the chat') : __('Use this')}
                </label>
            </div>

            <div className="mt-3 space-y-3">
                {p.base_url !== null && p.base_url !== undefined ? (
                    <div className="grid gap-3 sm:grid-cols-[1fr_9rem]">
                        <div>
                            <label htmlFor={`${id}-url`} className="mb-1 block text-xs font-medium text-slate-600">{__('Server address')}</label>
                            <Input id={`${id}-url`} value={baseUrl} disabled={p.base_url_from_env} placeholder="http://localhost:11434" onChange={(e) => onBaseUrl(e.target.value)} />
                        </div>
                        <div>
                            <label htmlFor={`${id}-ctx`} className="mb-1 block text-xs font-medium text-slate-600">{__('Context (tokens)')}</label>
                            <Input id={`${id}-ctx`} type="number" min={4096} step={4096} value={context} onChange={(e) => onContext(+e.target.value)} />
                        </div>
                        <p className="text-xs text-slate-500 sm:col-span-2">{__('The address of the machine running Ollama, as seen from this web server. 32k+ context is recommended — templates are long.')}</p>
                    </div>
                ) : null}
                {p.regions ? (
                    <div>
                        <label htmlFor={`${id}-region`} className="mb-1 block text-xs font-medium text-slate-600">{__('Region')}</label>
                        <select id={`${id}-region`} value={region || p.regions[0].url} onChange={(e) => onRegion(e.target.value)}
                            className="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/20">
                            {p.regions.map((r) => <option key={r.url} value={r.url}>{r.label}</option>)}
                        </select>
                    </div>
                ) : null}
                <div>
                    <label htmlFor={`${id}-key`} className="mb-1 block text-xs font-medium text-slate-600">{!p.needs_key ? __('API key (optional — only if your server needs one)') : saved ? __('API key (type a new one to replace it)') : __('API key')}</label>
                    <Input id={`${id}-key`} type="password" autoComplete="off" spellCheck={false} value={keyValue} disabled={p.key_source === 'env'}
                        placeholder={p.key_source === 'env' ? __('Managed in .env') : saved ? `•••••••••••••••• ${p.key_hint.replace(/•/g, '')} — ${__('saved')}` : __('Paste your API key')}
                        onChange={(e) => onKey(e.target.value)} />
                    {keyValue !== '' && p.needs_key ? <p className="mt-1 text-xs text-amber-700">{__('Not saved yet — click Save Changes, or Test connection to check and save it.')}</p> : null}
                </div>
                <ModelPicker id={id} p={p} value={model} onChange={onModel} state={models} onLoad={onLoad} canLoad={hasKey && !busy} />
                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="secondary" size="sm" disabled={busy || !hasKey} onClick={onTest}>{keyValue !== '' && p.needs_key ? __('Test & save key') : __('Test connection')}</Button>
                    {saved && p.key_source === 'saved' ? <Button variant="danger-ghost" size="sm" onClick={onClear}>{__('Remove key')}</Button> : null}
                </div>
                {test ? <p role="status" className={cx('text-xs', test.ok ? 'text-emerald-700' : 'text-red-600')}>{test.message}</p> : null}
            </div>
        </section>
    );
}

const GROUPS = [
    ['main', __('Popular')],
    ['free', __('Free tiers')],
    ['more', __('More providers')],
    ['local', __('On your own server')],
];

/** Every provider as a small tile: which one the chat uses, which have keys. Clicking a tile opens its settings. */
function ProviderTiles({ providers, viewing, onView, chosen, clear, keys }) {
    return (
        <div className="space-y-3">
            {GROUPS.map(([group, label]) => {
                const list = providers.filter((p) => (p.group || 'more') === group);
                if (!list.length) return null;
                return (
                    <div key={group}>
                        <p className="mb-1.5 text-xs font-semibold uppercase tracking-wide text-slate-500">{label}</p>
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
                            {list.map((p) => {
                                const hasKey = (p.key_set && !clear.includes(p.id)) || !!keys[p.id];
                                const state = p.id === chosen ? __('Used by the chat') : !p.needs_key ? __('No key needed') : hasKey ? __('Key saved') : __('No key');
                                return (
                                    <button key={p.id} type="button" aria-pressed={viewing === p.id} onClick={() => onView(p.id)}
                                        className={cx('rounded-md border px-3 py-2 text-left transition',
                                            viewing === p.id ? 'border-brand-500 bg-brand-50 ring-2 ring-brand-100' : 'border-slate-200 bg-white hover:border-slate-300')}>
                                        <span className="block truncate text-sm font-medium text-slate-800" title={p.label}>{p.label}</span>
                                        <span className={cx('mt-0.5 flex items-center gap-1 text-xs',
                                            p.id === chosen ? 'text-brand-700' : hasKey || !p.needs_key ? 'text-emerald-700' : 'text-slate-400')}>
                                            <span aria-hidden="true" className={cx('inline-block size-1.5 rounded-full', p.id === chosen ? 'bg-brand-600' : hasKey || !p.needs_key ? 'bg-emerald-500' : 'bg-slate-300')} />
                                            {state}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

function ConnectorCard({ c, onActivate, busy }) {
    if (!c) return null;
    return (
        <Card title={__('Connect Claude')}>
            <p className="mb-2 text-sm text-slate-600">
                {__('Add this site to Claude (claude.ai, the Claude apps or Claude Code) as a connector. You sign in and choose what Claude may do; it then works with BoholwebAI\'s tools and the site\'s content, design and settings. Uses the Boholweb MCP extension.')}
            </p>
            {c.state === 'active' ? (
                <FormRow label={__('Connector address')}>
                    <p className="pt-2"><code className="rounded bg-slate-100 px-1.5 py-0.5 text-xs">{c.url}</code></p>
                    <p className="mt-2 text-xs text-slate-500">{__('In Claude: Settings → Connectors → Add custom connector, paste this address, then Connect and sign in here.')}</p>
                    <p className="mt-2 text-xs text-slate-500">
                        {c.code_unlocked ? __('Code access is allowed on this server.') : __('Code access (changing extension and template code) is locked. It needs BOHOLWEB_MCP_CODE=true in the server\'s .env file.')}
                    </p>
                    <p className="mt-2"><a className="text-sm text-brand-600 hover:underline" href={c.manage_url}>{__('Connection check, connected apps and limits')} →</a></p>
                </FormRow>
            ) : c.state === 'inactive' ? (
                <FormRow label={__('Boholweb MCP')}>
                    <p className="pt-2 text-sm text-slate-600">{__('Off. Turn it on to connect Claude. Nothing can connect until you sign in and approve it.')}</p>
                    {c.can_activate ? (
                        <Button type="button" className="mt-2" loading={busy} onClick={onActivate}>{__('Turn on Boholweb MCP')}</Button>
                    ) : (
                        <p className="mt-2 text-xs text-slate-500">{__('Ask an administrator to turn it on under Extensions.')}</p>
                    )}
                </FormRow>
            ) : (
                <FormRow label={__('Boholweb MCP')}>
                    <p className="pt-2 text-sm text-slate-600">{__('Not installed.')} <a className="text-brand-600 hover:underline" href={`${c.extensions_url}/add?s=boholweb-mcp`}>{__('Add it from Extensions')}</a></p>
                </FormRow>
            )}
        </Card>
    );
}

export default function AiSettingsScreen({ handler = 'bwai_settings_get' }) {
    const [data, setData] = useState(null);
    const [form, setForm] = useState(null);
    const [keys, setKeys] = useState({});
    const [clear, setClear] = useState([]);
    const [models, setModels] = useState({});
    const [tests, setTests] = useState({});
    const [busy, setBusy] = useState(false);
    const [notice, setNotice] = useState(null);
    const [dirty, setDirty] = useState(false);
    const [savedAt, setSavedAt] = useState(null);
    const [viewing, setViewing] = useState(null);
    const [connecting, setConnecting] = useState(false);

    const take = (d) => {
        setData(d);
        const s = d.settings;
        setForm({
            provider: s.provider,
            models: Object.fromEntries(Object.values(s.providers).map((p) => [p.id, p.model])),
            base_urls: Object.fromEntries(Object.values(s.providers).filter((p) => p.base_url !== null && p.base_url !== undefined).map((p) => [p.id, p.base_url])),
            regions: Object.fromEntries(Object.values(s.providers).filter((p) => p.regions).map((p) => [p.id, p.region || p.regions[0].url])),
            ollama_context: s.ollama_context,
            chat_enabled: s.chat_enabled, mcp_enabled: s.mcp_enabled, reference_fetch: s.reference_fetch,
            instructions: s.instructions, max_output_tokens: s.max_output_tokens,
        });
        setKeys({});
        setClear([]);
        setDirty(false);
    };

    // Warn before leaving with unsaved changes.
    useEffect(() => {
        if (!dirty) return undefined;
        const warn = (e) => { e.preventDefault(); e.returnValue = ''; };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    useEffect(() => { call(handler).then(take).catch((e) => setNotice({ type: 'error', text: e.message })); }, [handler]);

    // When the screen opens, load the model lists of providers that are ready (a saved key, or none needed).
    useEffect(() => {
        if (!data) return;
        Object.values(data.settings.providers)
            .filter((p) => (p.key_set || !p.needs_key) && (p.id === data.settings.provider || p.id === viewing))
            .forEach((p) => {
                setModels((m) => (m[p.id] ? m : { ...m, [p.id]: { list: [], loading: true, error: null } }));
                call('bwai_models', { provider: p.id })
                    .then((r) => setModels((m) => ({ ...m, [p.id]: { list: r.models, loading: false, error: r.models.length ? null : __('No models found.') } })))
                    .catch((err) => setModels((m) => ({ ...m, [p.id]: { list: [], loading: false, error: err.message } })));
            });
    }, [data?.settings?.provider, !!data, viewing]); // eslint-disable-line react-hooks/exhaustive-deps

    if (!form) {
        return (<>
            <PageHeader title="BoholwebAI" />
            {notice ? <Notice type="error">{notice.text}</Notice> : <Spinner />}
        </>);
    }

    const providers = Object.values(data.settings.providers);
    const address = (p) => (p.regions ? form?.regions?.[p.id] || '' : form?.base_urls?.[p.id] || '');
    const open = data.settings.providers[viewing] ? viewing : form.provider;
    const set = (k, v) => { setForm((f) => ({ ...f, [k]: v })); setDirty(true); setSavedAt(null); };
    const setKey = (id, v) => { setKeys((k) => ({ ...k, [id]: v })); setDirty(true); setSavedAt(null); };

    const activateConnector = async () => {
        setConnecting(true);
        try {
            const d = await call('bwai_connector_activate');
            setData((old) => ({ ...old, connector: d.connector }));
        } catch (e) {
            setNotice({ type: 'error', text: e.message });
        } finally {
            setConnecting(false);
        }
    };

    /** Save only one provider's key (after a successful test), keeping every other unsaved edit on screen. */
    const saveKey = async (p) => {
        const d = await call('bwai_settings_save', { settings: { keys: { [p.id]: keys[p.id] } } });
        setData(d);
        setKeys((k) => { const n = { ...k }; delete n[p.id]; return n; });
        return d;
    };

    const save = async (e) => {
        e.preventDefault();
        setBusy(true);
        setNotice(null);
        try {
            take(await call('bwai_settings_save', { settings: { ...form, keys, clear_keys: clear } }));
            setSavedAt(new Date());
            setNotice(null);
        } catch (err) {
            setNotice({ type: 'error', text: err.message });
        }
        setBusy(false);
    };

    const loadModels = async (p, quiet = false) => {
        setModels((m) => ({ ...m, [p.id]: { ...(m[p.id] || {}), loading: true, error: null } }));
        try {
            const r = await call('bwai_models', { provider: p.id, key: keys[p.id] || '', base_url: address(p) });
            setModels((m) => ({ ...m, [p.id]: { list: r.models, loading: false, error: r.models.length ? null : __('No models found. ') + (p.id === 'ollama' ? __('Pull one first, e.g. “ollama pull qwen3”.') : '') } }));
            if (keys[p.id] && p.needs_key && !quiet) {
                await saveKey(p);
                setTests((t) => ({ ...t, [p.id]: { ok: true, message: __('Key saved.') } }));
            }
        } catch (err) {
            setModels((m) => ({ ...m, [p.id]: { list: m[p.id]?.list || [], loading: false, error: err.message } }));
        }
    };

    const test = async (p) => {
        setBusy(true);
        try {
            const r = await call('bwai_test', { provider: p.id, key: keys[p.id] || '', model: form.models[p.id] || '', base_url: address(p) });
            let message = `${__('Connected')} · ${r.model} · ${r.ms} ms`;
            if (keys[p.id] && p.needs_key) {
                await saveKey(p);
                message += ` · ${__('key saved')}`;
            }
            setTests((t) => ({ ...t, [p.id]: { ok: true, message } }));
        } catch (err) {
            setTests((t) => ({ ...t, [p.id]: { ok: false, message: err.message } }));
        }
        setBusy(false);
    };

    const mcpConfig = JSON.stringify({ mcpServers: { boholwebai: { type: 'http', url: data.mcp_url, headers: { Authorization: 'Bearer bwcms_…' } } } }, null, 2);
    const fb = data.flexibuild.state;
    const current = data.settings.providers[form.provider];
    const currentHasKey = !current?.needs_key || (current?.key_set && !clear.includes(form.provider)) || !!keys[form.provider];
    const withKey = providers.filter((p) => p.needs_key && p.key_set && !clear.includes(p.id));

    return (
        <form onSubmit={save} className="space-y-6">
            <PageHeader
                title="BoholwebAI"
                description={__('An AI assistant in the admin that builds a new template for this site — with its pages, menus, header, footer, sidebar and widgets — from a description or a site you want it to resemble. Nothing goes live until you click Activate.')}
                actions={<Button type="submit" loading={busy} disabled={!dirty}>{__('Save Changes')}</Button>}
            />
            {notice ? <Notice type={notice.type} onDismiss={() => setNotice(null)}>{notice.text}</Notice> : null}
            {!data.requirements.ok ? <Notice type="warning">{data.requirements.message}</Notice> : null}
            {!currentHasKey ? (
                <Notice type="warning">
                    {__('The chat uses')} <strong>{current?.label}</strong>{__(', which has no API key, so the chat can\'t start.')}{' '}
                    {withKey.length ? (<>
                        {__('Switch to a provider that has a key:')}{' '}
                        {withKey.map((p) => <Button key={p.id} variant="link" size="sm" onClick={() => set('provider', p.id)}>{__('Use')} {p.label}</Button>)}
                        {' '}{__('then Save Changes.')}
                    </>) : __('Paste a key below and click Save Changes.')}
                </Notice>
            ) : null}

            <Card title={__('AI provider')}>
                <ProviderTiles providers={providers} viewing={open} onView={setViewing} chosen={form.provider} clear={clear} keys={keys} />
                <div className="mt-4">
                    {providers.filter((p) => p.id === open).map((p) => (
                        <ProviderCard key={p.id} p={p} selected={form.provider === p.id} onSelect={() => set('provider', p.id)}
                            region={form.regions?.[p.id] ?? ''} onRegion={(v) => set('regions', { ...form.regions, [p.id]: v })}
                            keyValue={keys[p.id] || ''} onKey={(v) => setKey(p.id, v)} clearing={clear.includes(p.id)}
                            model={form.models[p.id] || ''} onModel={(v) => set('models', { ...form.models, [p.id]: v })}
                            models={models[p.id]} busy={busy} test={tests[p.id]}
                            baseUrl={form.base_urls?.[p.id] ?? ''} onBaseUrl={(v) => set('base_urls', { ...form.base_urls, [p.id]: v })}
                            context={form.ollama_context} onContext={(v) => set('ollama_context', v)}
                            onClear={() => { setClear((c) => [...c, p.id]); setDirty(true); }}
                            onLoad={() => loadModels(p)} onTest={() => test(p)} />
                    ))}
                </div>
                <p className="mt-3 text-xs text-slate-500">
                    {__('Keys are encrypted with the site\'s APP_KEY and never shown again. They can also be set in .env as CMS_AI_<PROVIDER>_KEY — for example CMS_AI_ANTHROPIC_KEY, CMS_AI_OPENAI_KEY, CMS_AI_GEMINI_KEY, CMS_AI_DEEPSEEK_KEY or CMS_AI_GROQ_KEY (Ollama: CMS_AI_OLLAMA_URL).')}
                    {' '}{__('Free and local models are fine for small changes; for building a whole template, larger models give much better results.')}
                </p>
            </Card>

            <Card title={__('Behaviour')}>
                <FormRow label={__('Floating chat')}>
                    <Checkbox checked={form.chat_enabled} onChange={(e) => set('chat_enabled', e.target.checked)} label={__('Show the BoholwebAI button on every admin screen')} />
                </FormRow>
                <FormRow label={__('Reference sites')}>
                    <Checkbox checked={form.reference_fetch} onChange={(e) => set('reference_fetch', e.target.checked)}
                        label={__('Let the AI read public web pages pasted into the chat')} description={__('It copies layout and style only — never text, logos or photos.')} />
                </FormRow>
                <FormRow label={__('Standing instructions')} htmlFor="bwai-instructions" description={__('Sent with every request, e.g. brand colours, tone, languages, things every site needs.')}>
                    <Textarea id="bwai-instructions" rows={4} value={form.instructions} onChange={(e) => set('instructions', e.target.value)}
                        placeholder={__('Our brand colours are #0e7490 and #f59e0b. Always add a WhatsApp button. Write in English.')} />
                </FormRow>
                <FormRow label={__('Max output per AI turn')} htmlFor="bwai-max" description={__('Tokens. Raise it if the AI says its replies are being cut off.')}>
                    <Input id="bwai-max" type="number" min={2000} max={128000} step={1000} className="w-32" value={form.max_output_tokens} onChange={(e) => set('max_output_tokens', +e.target.value)} />
                </FormRow>
                <FormRow label={__('Page builder')}>
                    <p className="pt-2 text-sm text-slate-700">
                        {fb === 'active' ? __('FlexiBuild is active — new pages are created as editable FlexiBuild designs.')
                            : fb === 'inactive' ? __('FlexiBuild is installed but inactive — new pages use the standard editor. Activate FlexiBuild to edit them visually.')
                                : __('FlexiBuild is not installed — new pages use the standard editor.')}
                    </p>
                </FormRow>
                <FormRow label={__('Template builds')}>
                    <p className={cx('pt-2 text-sm', data.requirements.ok ? 'text-emerald-700' : 'text-amber-700')}>{data.requirements.message}</p>
                </FormRow>
            </Card>

            <ConnectorCard c={data.connector} busy={connecting} onActivate={activateConnector} />

            <Card title={__('MCP server (API key)')}>
                <p className="mb-2 text-sm text-slate-600">{__('Lets Claude Desktop, Claude Code, Codex, Gemini CLI or any MCP client use this site\'s builder tools. They work on drafts; activation still needs your click in the chat.')}</p>
                <FormRow label={__('Endpoint')}>
                    <Checkbox checked={form.mcp_enabled} onChange={(e) => set('mcp_enabled', e.target.checked)} label={__('Enable the MCP endpoint')} />
                    <p className="mt-2"><code className="rounded bg-slate-100 px-1.5 py-0.5 text-xs">{data.mcp_url}</code></p>
                    <p className="mt-2 text-xs text-slate-500">
                        {__('Authenticate with a full-access API key from')} <a className="text-brand-600 hover:underline" href={data.api_keys_url}>{__('Profile → API Keys')}</a>. {__('Example client config:')}
                    </p>
                    <pre className="mt-2 max-w-full overflow-x-auto rounded-md bg-slate-900 p-3 text-xs text-slate-100">{mcpConfig}</pre>
                </FormRow>
            </Card>

            {data.builds.length ? (
                <Card title={__('Recent builds')} bodyClassName="p-0">
                    <table className="w-full text-left text-sm">
                        <thead className="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                            <tr><th scope="col" className="px-4 py-2">#</th><th scope="col" className="px-4 py-2">{__('Template')}</th><th scope="col" className="px-4 py-2">{__('Status')}</th><th scope="col" className="px-4 py-2">{__('Updated')}</th></tr>
                        </thead>
                        <tbody>
                            {data.builds.map((b) => (
                                <tr key={b.id} className="border-b border-slate-100 last:border-0">
                                    <td className="px-4 py-2 text-slate-500">{b.id}</td>
                                    <td className="px-4 py-2 font-medium">{b.template || '—'}</td>
                                    <td className="px-4 py-2"><Badge color={STATUS_COLOR[b.status] || 'slate'}>{b.status.replace(/_/g, ' ')}</Badge></td>
                                    <td className="px-4 py-2 text-slate-500">{b.updated_at}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </Card>
            ) : null}
            <div className="sticky bottom-4 z-10 flex flex-wrap items-center justify-end gap-3 rounded-lg border border-slate-200 bg-white/95 px-4 py-3 shadow-sm backdrop-blur">
                <p role="status" className={cx('text-sm', notice?.type === 'error' ? 'text-red-600' : dirty ? 'text-amber-700' : 'text-emerald-700')}>
                    {notice?.type === 'error' ? notice.text : dirty ? __('You have unsaved changes.') : savedAt ? `${__('Saved')} ✓ ${savedAt.toLocaleTimeString()}` : ''}
                </p>
                <Button type="submit" loading={busy} disabled={!dirty}>{__('Save Changes')}</Button>
            </div>
        </form>
    );
}
