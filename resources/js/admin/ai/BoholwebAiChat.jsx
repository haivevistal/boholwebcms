/*!
 * BoholwebCMS — BoholwebAI. Copyright (c) 2026 BoholwebWP. Licensed under the MIT License. https://boholwebcms.com
 */

import React, { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { __, call, findUrls, markdown } from './api';
import { compileFlexiBuild, runRenderTest } from './runner';
import { buildTemplateInBrowser } from './browserBuild';
import { collectAuditPages } from '../Pages/Tools/auditCollector';

/** site_audit in the chat: load the pages here (as a visitor), run the audit on the server, give the AI the text. */
async function runAudit(action, onProgress) {
  const live = await collectAuditPages(action.targets || {}, (p) => onProgress(p));
  onProgress(__('checking everything else'));
  const token = document.querySelector('meta[name="csrf-token"]')?.content;
  const res = await fetch('/admin/tools/site-audit/run', {
    method: 'POST', credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', ...(token ? { 'X-CSRF-TOKEN': token } : {}),
      ...(!token && document.cookie.includes('XSRF-TOKEN=') ? { 'X-XSRF-TOKEN': decodeURIComponent(document.cookie.split('XSRF-TOKEN=')[1].split(';')[0]) } : {}) },
    body: JSON.stringify(live),
  });
  const body = await res.json().catch(() => ({}));
  if (!res.ok) throw new Error(body.message || `HTTP ${res.status}`);
  return body.text || JSON.stringify(body).slice(0, 14000);
}

/** build_template when the server can't build: bundle here, then save the result on the server. */
async function runBrowserBuild(action, onProgress) {
  const built = await buildTemplateInBrowser({ slug: action.slug, files: action.files || {} }, onProgress);
  const warnings = [...(action.warnings || []), ...(built.warnings || [])];
  if (!built.ok) {
    return { ok: false, content: { ok: false, errors: built.errors, warnings, output: '', bundle_bytes: 0, template: action.slug, built_in: 'browser', ...(built.setup ? { setup_problem: true } : {}) } };
  }
  onProgress(__('saving'));
  try {
    const saved = await call('bwai_build_store', { conversation_id: action.conversation_id, slug: action.slug, js: built.js, css: built.css });
    return { ok: !!saved.ok, content: { ...saved, warnings: [...warnings, ...(saved.warnings || [])].filter((w, i, a) => a.indexOf(w) === i), built_in: 'browser' } };
  } catch (e) {
    return { ok: false, content: { ok: false, errors: [`The browser built the template, but saving it failed: ${e.message}`], warnings, bundle_bytes: 0, template: action.slug, built_in: 'browser', setup_problem: true } };
  }
}
import './chat.css';

const store = {
  get(k, d) { try { const v = window.localStorage.getItem('bwai:' + k); return v === null ? d : JSON.parse(v); } catch { return d; } },
  set(k, v) { try { window.localStorage.setItem('bwai:' + k, JSON.stringify(v)); } catch { /* storage blocked */ } },
};

const STATUS_LABEL = {
  draft: __('Draft'),
  awaiting_approval: __('Waiting for your approval'),
  activating: __('Activating…'),
  testing: __('Live — checking'),
  active: __('Live'),
  rolled_back: __('Rolled back'),
  discarded: __('Discarded'),
  failed: __('Activation failed'),
  superseded: __('Replaced by a newer build'),
};

function Icon({ name, size = 16 }) {
  const paths = {
    spark: 'M12 3l1.8 4.7L18.5 9.5l-4.7 1.8L12 16l-1.8-4.7L5.5 9.5l4.7-1.8z M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9z',
    close: 'M6 6l12 12M18 6L6 18',
    plus: 'M12 5v14M5 12h14',
    send: 'M4 12l16-8-6 16-2.5-6.5z',
    stop: 'M7 7h10v10H7z',
    history: 'M4 12a8 8 0 1 0 2.3-5.6M4 4v4h4 M12 8v4l3 2',
    gear: 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z',
    check: 'M5 12.5l4.5 4.5L19 7',
    alert: 'M12 8v5M12 16.5v.5 M10.3 3.9L2.2 18a2 2 0 0 0 1.7 3h16.2a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z',
    dot: 'M12 12m-3 0a3 3 0 1 0 6 0a3 3 0 1 0-6 0',
    trash: 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13',
    undo: 'M9 14L4 9l5-5 M4 9h10a6 6 0 0 1 0 12h-3',
    link: 'M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1 M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1',
  };
  return (
    <svg width={size} height={size} viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8"
      strokeLinecap="round" strokeLinejoin="round" aria-hidden="true" focusable="false">
      <path d={paths[name]} />
    </svg>
  );
}

function ToolLine({ item }) {
  const [open, setOpen] = useState(false);
  const icon = item.status === 'ok' ? 'check' : item.status === 'error' ? 'alert' : 'dot';
  return (
    <li className={`bwai-tool is-${item.status}`}>
      <button type="button" className="bwai-tool-head" aria-expanded={open} onClick={() => setOpen(!open)} disabled={!item.result}>
        <span className="bwai-tool-icon"><Icon name={icon} size={14} /></span>
        <span className="bwai-tool-label">{item.label}</span>
        {item.detail ? <span className="bwai-tool-detail">{item.detail}</span> : null}
      </button>
      {open && item.result ? <p className="bwai-tool-result">{item.result}</p> : null}
    </li>
  );
}

function Message({ item }) {
  if (item.type === 'tool') return <ToolLine item={item} />;
  return (
    <li className={`bwai-msg is-${item.role}`}>
      <div className="bwai-bubble" dangerouslySetInnerHTML={{ __html: markdown(item.text) }} />
    </li>
  );
}

function Changes({ changes }) {
  if (!changes) return null;
  return (
    <dl className="bwai-changes">
      <dt>{__('Template')}</dt>
      <dd>{changes.template.from || '—'} → <strong>{changes.template.name || changes.template.to}</strong>{changes.template.name ? <small> ({changes.template.to})</small> : null}</dd>
      {changes.pages?.length ? (<>
        <dt>{__('Pages to publish')}</dt>
        <dd>{changes.pages.map((p) => `${p.title}${p.editor === 'flexibuild' ? ' (FlexiBuild)' : ''}`).join(', ')}</dd>
      </>) : null}
      {changes.menus?.length ? (<>
        <dt>{__('Navigation')}</dt>
        <dd>{changes.menus.map((m) => `${m.location}: ${m.name} (${m.items})`).join(' · ')}</dd>
      </>) : null}
      {changes.widgets?.length ? (<>
        <dt>{__('Content Blocks')}</dt>
        <dd>{changes.widgets.map((w) => `${w.area}: ${w.count}`).join(' · ')}</dd>
      </>) : null}
      {changes.reading ? (<>
        <dt>{__('Front page')}</dt>
        <dd>{changes.reading.mode === 'page' ? __('a static page') : __('latest entries')}</dd>
      </>) : null}
    </dl>
  );
}

function ApprovalCard({ action, canActivate, busy, onApprove, onDecline }) {
  const [reason, setReason] = useState('');
  const [declining, setDeclining] = useState(false);
  return (
    <section className="bwai-card is-approval" aria-labelledby="bwai-approve-title">
      <h2 id="bwai-approve-title" className="bwai-card-title">{__('Ready to go live?')}</h2>
      <div className="bwai-card-text" dangerouslySetInnerHTML={{ __html: markdown(action.summary || '') }} />
      <Changes changes={action.changes} />
      <p className="bwai-note">{__('If the live check fails, the site switches back automatically. You can also roll back later.')}</p>
      {!canActivate ? <p className="bwai-note is-warn">{__('Only users who can switch templates can activate.')}</p> : null}
      {declining ? (
        <div className="bwai-row">
          <label className="bwai-sr" htmlFor="bwai-decline-reason">{__('What should change?')}</label>
          <input id="bwai-decline-reason" className="bwai-input" value={reason} placeholder={__('What should change? (optional)')}
            onChange={(e) => setReason(e.target.value)} />
          <button type="button" className="bwai-btn" disabled={busy} onClick={() => onDecline(reason)}>{__('Send')}</button>
        </div>
      ) : (
        <div className="bwai-row">
          <button type="button" className="bwai-btn is-primary" disabled={busy || !canActivate} onClick={() => onApprove(action)}>
            {__('Activate')}
          </button>
          <button type="button" className="bwai-btn" disabled={busy} onClick={() => setDeclining(true)}>{__('Not yet')}</button>
        </div>
      )}
    </section>
  );
}

function NameCard({ action, busy, onSubmit }) {
  const suggestions = action.suggestions || [];
  const [name, setName] = useState(suggestions[0] || '');
  const clean = name.trim().replace(/\s+/g, ' ');
  const valid = clean.length >= 2 && clean.length <= 60;
  const submit = (e) => { e.preventDefault(); if (valid && !busy) onSubmit({ name: clean, chosen_by: 'owner' }); };
  return (
    <section className="bwai-card is-name" aria-labelledby="bwai-name-title">
      <h2 id="bwai-name-title" className="bwai-card-title">{__('Name your template')}</h2>
      <p className="bwai-card-text">{action.note || __('What should the new template be called? It appears under Design and Branding → Templates.')}</p>
      <form className="bwai-name-form" onSubmit={submit}>
        <label className="bwai-sr" htmlFor="bwai-name-input">{__('Template name')}</label>
        <input id="bwai-name-input" className="bwai-input" value={name} maxLength={60} autoFocus autoComplete="off"
          placeholder={__('e.g. Harbor')} onChange={(e) => setName(e.target.value)} />
        {suggestions.length ? (
          <ul className="bwai-suggestions is-inline" aria-label={__('Suggestions')}>
            {suggestions.map((s) => (
              <li key={s}>
                <button type="button" className={`bwai-chip${s === clean ? ' is-selected' : ''}`} aria-pressed={s === clean} onClick={() => setName(s)}>{s}</button>
              </li>
            ))}
          </ul>
        ) : null}
        <div className="bwai-row">
          <button type="submit" className="bwai-btn is-primary" disabled={busy || !valid}>{__('Use this name')}</button>
          <button type="button" className="bwai-btn" disabled={busy} onClick={() => onSubmit({ name: null, chosen_by: 'ai' })}>{__('You choose')}</button>
        </div>
      </form>
    </section>
  );
}

function BuildBar({ build, busy, onRollback, onDiscard }) {
  if (!build || (!build.template && !build.pages?.length)) return null;
  const live = ['active', 'testing'].includes(build.status);
  return (
    <div className="bwai-buildbar">
      <span className={`bwai-pill is-${build.status}`}>{STATUS_LABEL[build.status] || build.status}</span>
      <span className="bwai-buildbar-text">
        {build.template_name || build.template ? <strong>{build.template_name || build.template}</strong> : null}
        {build.pages?.length ? ` · ${build.pages.length} ${__('pages')}` : ''}
        {build.last_build_ok ? ` · ${__('built')}` : ''}
        {build.last_preview_ok ? ` · ${__('tested')}` : ''}
      </span>
      {live ? (
        <button type="button" className="bwai-icon-btn" title={__('Roll back')} aria-label={__('Roll back')} disabled={busy} onClick={onRollback}>
          <Icon name="undo" />
        </button>
      ) : ['draft', 'awaiting_approval', 'rolled_back', 'failed'].includes(build.status) ? (
        <button type="button" className="bwai-icon-btn" title={__('Discard this draft')} aria-label={__('Discard this draft')} disabled={busy} onClick={onDiscard}>
          <Icon name="trash" />
        </button>
      ) : null}
    </div>
  );
}

export default function BoholwebAiChat() {
  const [boot, setBoot] = useState(null);
  const [open, setOpen] = useState(() => store.get('open', false));
  const [convId, setConvId] = useState(() => store.get('conversation', null));
  const [items, setItems] = useState([]);
  const [build, setBuild] = useState(null);
  const [approval, setApproval] = useState(null);
  const [busy, setBusy] = useState(false);
  const [progress, setProgress] = useState('');
  const [error, setError] = useState('');
  const [input, setInput] = useState('');
  const [showHistory, setShowHistory] = useState(false);
  const stopRef = useRef(false);
  const partialRef = useRef([]); // results of client tools already run while waiting for the owner
  const listRef = useRef(null);
  const inputRef = useRef(null);

  const refreshBoot = useCallback(() => call('bwai_bootstrap').then(setBoot).catch((e) => setBoot(e.status === 403 || e.status === 404 ? false : { error: e.message })), []);
  useEffect(() => { refreshBoot(); }, [refreshBoot]);
  useEffect(() => { store.set('open', open); if (open) setTimeout(() => inputRef.current?.focus(), 50); }, [open]);
  useEffect(() => { store.set('conversation', convId); }, [convId]);
  useEffect(() => { listRef.current?.scrollTo({ top: listRef.current.scrollHeight, behavior: 'smooth' }); }, [items, approval, progress]);
  useEffect(() => {
    const onKey = (e) => { if (e.key === 'Escape' && open) setOpen(false); };
    window.addEventListener('keydown', onKey);
    return () => window.removeEventListener('keydown', onKey);
  }, [open]);

  const apply = useCallback((res) => {
    if (!res) return;
    if (res.transcript) setItems(res.transcript);
    if ('build' in res) setBuild(res.build);
    if (res.status === 'error' && res.message) setError(res.message);
  }, []);

  /** Run client tools. Returns results, or null when we must wait for the owner. */
  const handleActions = useCallback(async (actions) => {
    const results = [...partialRef.current];
    partialRef.current = [];
    let waiting = null;
    for (const a of actions) {
      if (results.some((r) => r.tool_use_id === a.tool_use_id)) continue;
      if (a.type === 'preview_test') {
        setProgress(__('Testing the preview…'));
        const r = await runRenderTest(a, (p) => setProgress(__('Testing the preview') + ' · ' + p));
        results.push({ tool_use_id: a.tool_use_id, ok: r.ok, content: r.text });
      } else if (a.type === 'site_audit') {
        setProgress(__('Auditing the site…'));
        try {
          const text = await runAudit(a, (p) => setProgress(__('Auditing the site') + ' · ' + p));
          results.push({ tool_use_id: a.tool_use_id, ok: true, content: text });
        } catch (e) {
          results.push({ tool_use_id: a.tool_use_id, ok: false, content: `The audit could not run: ${e.message}` });
        }
      } else if (a.type === 'template_build') {
        setProgress(__('Building the template in your browser…'));
        const r = await runBrowserBuild(a, (p) => setProgress(__('Building the template in your browser') + ' · ' + p));
        results.push({ tool_use_id: a.tool_use_id, ok: r.ok, content: r.content });
      } else if (a.type === 'activation_request' || a.type === 'name_request') {
        waiting = a;
      } else {
        results.push({ tool_use_id: a.tool_use_id, ok: false, content: `Unknown browser action ${a.type}.` });
      }
    }
    setProgress('');
    if (waiting) {
      partialRef.current = results;
      setApproval(waiting);
      return null;
    }
    return results;
  }, []);

  const run = useCallback(async (id, payload) => {
    setBusy(true);
    setError('');
    stopRef.current = false;
    try {
      let res = await call('bwai_step', { conversation_id: id, ...payload });
      for (;;) {
        apply(res);
        if (res.status === 'continue' && !stopRef.current) {
          setProgress(__('Working…'));
          res = await call('bwai_step', { conversation_id: id });
          continue;
        }
        if (res.status === 'client_action') {
          const results = await handleActions(res.actions || []);
          if (results === null || stopRef.current) break;
          res = await call('bwai_step', { conversation_id: id, results });
          continue;
        }
        break;
      }
    } catch (e) {
      setError(e.message);
    } finally {
      setProgress('');
      setBusy(false);
    }
  }, [apply, handleActions]);

  const load = useCallback(async (id) => {
    setError('');
    setApproval(null);
    partialRef.current = [];
    try {
      const res = await call('bwai_load', { conversation_id: id });
      setConvId(id);
      apply(res);
      if (res.actions?.length) {
        const results = await handleActions(res.actions);
        if (results) run(id, { results });
      }
    } catch (e) {
      setConvId(null);
      setItems([]);
      setBuild(null);
      if (e.status !== 404) setError(e.message);
    }
  }, [apply, handleActions, run]);

  useEffect(() => { if (open && boot && boot.configured && convId && !items.length) load(convId); }, [open, boot]); // eslint-disable-line react-hooks/exhaustive-deps

  const newChat = async () => {
    setShowHistory(false);
    setApproval(null);
    partialRef.current = [];
    try {
      const res = await call('bwai_new');
      setConvId(res.conversation_id);
      apply(res);
      refreshBoot();
      return res.conversation_id;
    } catch (e) {
      setError(e.message);
      return null;
    }
  };

  const send = async (e) => {
    e?.preventDefault();
    const text = input.trim();
    if (!text || busy) return;
    if (approval?.type === 'name_request' && !text.includes('\n') && text.length <= 60 && !findUrls(text).length) {
      setInput('');
      answerName({ name: text.replace(/^["'“]+|["'”.!]+$/g, '').trim() || text, chosen_by: 'owner' });
      return;
    }
    const id = convId || (await newChat());
    if (!id) return;
    setInput('');
    setApproval(null);
    setItems((list) => [...list, { key: 'tmp' + Date.now(), role: 'user', type: 'text', text }]);
    run(id, { message: text });
  };

  const liveTest = async (buildId) => {
    const live = await call('bwai_activate', { build_id: buildId });
    let compileNote = '';
    if (live.compile?.length) {
      const compiled = await compileFlexiBuild(live.compile, (p) => setProgress(p));
      const failed = compiled.filter((c) => !c.ok);
      compileNote = failed.length
        ? `\nFlexiBuild could not compile: ${failed.map((f) => `${f.title} (${f.message})`).join(', ')} — those pages show their static copy until opened in FlexiBuild and saved.`
        : `\nFlexiBuild compiled ${compiled.length} page(s).`;
    }
    setProgress(__('Checking the live site…'));
    const test = await runRenderTest(live, (p) => setProgress(__('Checking the live site') + ' · ' + p));
    const fin = await call('bwai_activation_result', { build_id: buildId, ok: test.ok, report: test.report });
    if (fin.build) setBuild(fin.build);
    return { ok: fin.status === 'active', text: test.text + compileNote, status: fin.status };
  };

  const approve = async (action) => {
    setBusy(true);
    setError('');
    let content;
    let ok = false;
    try {
      const r = await liveTest(action.build_id);
      ok = r.ok;
      content = r.ok
        ? `The owner approved. The template is live and the live check passed.\n${r.text}`
        : `The owner approved, but the live check failed, so the site was switched back to the previous template automatically.\n${r.text}`;
    } catch (e) {
      content = `The owner approved, but activation failed: ${e.message}`;
      setError(e.message);
    }
    setApproval(null);
    setProgress('');
    refreshBoot();
    const results = [...partialRef.current, { tool_use_id: action.tool_use_id, ok, content }];
    partialRef.current = [];
    if (action.tool_use_id && convId) run(convId, { results });
    else setBusy(false);
  };

  const answerName = (answer) => {
    const action = approval;
    if (!action || !convId) return;
    setApproval(null);
    const content = answer.chosen_by === 'owner'
      ? { name: answer.name, chosen_by: 'owner', message: `The owner named the template "${answer.name}". Use exactly this name.` }
      : { name: null, chosen_by: 'ai', message: 'The owner asked you to choose the name: pick one of your suggestions and pass owner_named: true to create_template.' };
    setItems((list) => [...list, { key: 'tmp' + Date.now(), role: 'user', type: 'text', text: answer.chosen_by === 'owner' ? answer.name : __('You choose') }]);
    const results = [...partialRef.current, { tool_use_id: action.tool_use_id, ok: true, content }];
    partialRef.current = [];
    run(convId, { results });
  };

  const decline = async (reason) => {
    const action = approval;
    setApproval(null);
    try { await call('bwai_decline', { build_id: action.build_id, reason }); } catch { /* still tell the AI */ }
    const results = [...partialRef.current, { tool_use_id: action.tool_use_id, ok: false, content: `The owner did not activate yet.${reason ? ' They said: ' + reason : ''}` }];
    partialRef.current = [];
    run(convId, { results });
  };

  const rollback = async (buildId = build?.id) => {
    if (!buildId || !window.confirm(__('Switch the site back to how it was before this build went live?'))) return;
    setBusy(true);
    try { const r = await call('bwai_rollback', { build_id: buildId }); setBuild(r.build); refreshBoot(); } catch (e) { setError(e.message); }
    setBusy(false);
  };

  const discard = async () => {
    if (!build?.id || !window.confirm(__('Delete this draft template and its draft pages?'))) return;
    setBusy(true);
    try { const r = await call('bwai_discard', { build_id: build.id }); setBuild(r.build); } catch (e) { setError(e.message); }
    setBusy(false);
  };

  const deleteConversation = async (id) => {
    if (!window.confirm(__('Delete this conversation? Its build is kept.'))) return;
    await call('bwai_delete', { conversation_id: id }).catch((e) => setError(e.message));
    if (id === convId) { setConvId(null); setItems([]); setBuild(null); }
    refreshBoot();
  };

  // Other screens (e.g. Tools → Site Audit → Ask BoholwebAI) open the chat with a request.
  const promptRef = useRef(null);
  useEffect(() => {
    const onPrompt = (e) => { promptRef.current = String(e.detail?.text || ''); setOpen(true); setShowHistory(false); };
    window.addEventListener('bwai:prompt', onPrompt);
    return () => window.removeEventListener('bwai:prompt', onPrompt);
  }, []);
  useEffect(() => {
    if (!open || !boot?.configured || busy || !promptRef.current) return;
    const text = promptRef.current;
    promptRef.current = null;
    (async () => {
      const id = await newChat();
      if (!id) return;
      setItems((list) => [...list, { key: 'tmp' + Date.now(), role: 'user', type: 'text', text }]);
      run(id, { message: text });
    })();
  }); // eslint-disable-line react-hooks/exhaustive-deps

  const urls = useMemo(() => findUrls(input), [input]);
  const otherPending = (boot?.pending || []).filter((p) => p.conversation_id !== convId && p.status === 'awaiting_approval');

  if (!boot || boot.error || boot.chat_enabled === false) return null;

  return (
    <div className="bwai-root">
      {open ? (
        <section className="bwai-panel" role="dialog" aria-modal="false" aria-labelledby="bwai-title">
          <header className="bwai-head">
            <span className="bwai-logo"><Icon name="spark" size={18} /></span>
            <div className="bwai-head-text">
              <h2 id="bwai-title" className="bwai-title">BoholwebAI</h2>
              <p className="bwai-sub">{boot.configured ? `${boot.provider.label} · ${boot.provider.model}` : __('Not set up yet')}</p>
            </div>
            <button type="button" className="bwai-icon-btn" aria-label={__('Conversations')} aria-expanded={showHistory} onClick={() => setShowHistory(!showHistory)}><Icon name="history" /></button>
            <button type="button" className="bwai-icon-btn" aria-label={__('New conversation')} disabled={busy || !boot.configured} onClick={newChat}><Icon name="plus" /></button>
            {boot.can_manage ? <a className="bwai-icon-btn" href={boot.settings_url} aria-label={__('BoholwebAI settings')}><Icon name="gear" /></a> : null}
            <button type="button" className="bwai-icon-btn" aria-label={__('Close')} onClick={() => setOpen(false)}><Icon name="close" /></button>
          </header>

          {showHistory ? (
            <nav className="bwai-history" aria-label={__('Conversations')}>
              {boot.conversations?.length ? (
                <ul>
                  {boot.conversations.map((c) => (
                    <li key={c.id} className={c.id === convId ? 'is-current' : ''}>
                      <button type="button" className="bwai-history-item" onClick={() => { setShowHistory(false); setItems([]); load(c.id); }}>
                        {c.title || __('Untitled')} <small>{String(c.updated_at).slice(0, 16)}</small>
                      </button>
                      <button type="button" className="bwai-icon-btn" aria-label={__('Delete conversation')} onClick={() => deleteConversation(c.id)}><Icon name="trash" size={14} /></button>
                    </li>
                  ))}
                </ul>
              ) : <p className="bwai-note">{__('No conversations yet.')}</p>}
            </nav>
          ) : null}

          <BuildBar build={build} busy={busy} onRollback={() => rollback()} onDiscard={discard} />

          <div className="bwai-body" ref={listRef}>
            {!boot.configured ? (
              <div className="bwai-empty">
                <p>{__('Connect an AI provider — Claude, ChatGPT, Gemini, DeepSeek, Groq and more — to start building.')}</p>
                {boot.can_manage ? <a className="bwai-btn is-primary" href={boot.settings_url}>{__('Open BoholwebAI settings')}</a>
                  : <p className="bwai-note">{__('Ask an administrator to add an API key.')}</p>}
              </div>
            ) : !items.length ? (
              <div className="bwai-empty">
                <p className="bwai-empty-title">{__('Describe the site you want.')}</p>
                <p>{__('Paste the address of a site whose look you like, and I\'ll build a template in that style — with pages, menus, header, footer, sidebar and widgets — then ask you before anything goes live.')}</p>
                {!boot.requirements?.ok ? <p className="bwai-note is-warn">{boot.requirements?.message}</p> : null}
                <ul className="bwai-suggestions">
                  {[__('A clean site for a dive shop in Bohol, like https://example.com'), __('Restyle my site: dark, modern, big hero, services grid')].map((s) => (
                    <li key={s}><button type="button" className="bwai-chip" onClick={() => setInput(s)}>{s}</button></li>
                  ))}
                </ul>
              </div>
            ) : (
              <ol className="bwai-list">{items.map((it) => <Message key={it.key} item={it} />)}</ol>
            )}

            {otherPending.map((p) => (
              <section key={p.id} className="bwai-card">
                <h2 className="bwai-card-title">{__('A build is waiting for approval')}</h2>
                <p className="bwai-card-text"><strong>{p.template}</strong> · {p.pages.length} {__('pages')}{p.conversation_id ? '' : ' · ' + __('from an MCP client')}</p>
                {p.summary ? <div className="bwai-card-text" dangerouslySetInnerHTML={{ __html: markdown(p.summary) }} /> : null}
                <div className="bwai-row">
                  <button type="button" className="bwai-btn is-primary" disabled={busy || !boot.can_activate}
                    onClick={async () => { setBusy(true); try { const r = await liveTest(p.id); if (!r.ok) setError(__('The live check failed; the site was switched back.')); } catch (e) { setError(e.message); } setProgress(''); setBusy(false); refreshBoot(); }}>
                    {__('Activate')}
                  </button>
                  {p.conversation_id ? <button type="button" className="bwai-btn" onClick={() => load(p.conversation_id)}>{__('Open conversation')}</button> : null}
                </div>
              </section>
            ))}

            {approval?.type === 'name_request' ? <NameCard key={approval.tool_use_id} action={approval} busy={busy} onSubmit={answerName} />
              : approval ? <ApprovalCard action={approval} canActivate={boot.can_activate} busy={busy} onApprove={approve} onDecline={decline} /> : null}
            {progress ? <p className="bwai-progress" role="status"><span className="bwai-spinner" aria-hidden="true" />{progress}</p>
              : busy ? <p className="bwai-progress" role="status"><span className="bwai-spinner" aria-hidden="true" />{__('Thinking…')}</p> : null}
            {error ? (
              <div className="bwai-error" role="alert">
                <p><Icon name="alert" /> {error}</p>
                {convId && !busy ? <button type="button" className="bwai-btn" onClick={() => run(convId, {})}>{__('Try again')}</button> : null}
              </div>
            ) : null}
          </div>

          <form className="bwai-composer" onSubmit={send}>
            {urls.length ? <p className="bwai-hint"><Icon name="link" size={14} /> {__('Reference site')}: {urls.join(', ')}</p> : null}
            <label className="bwai-sr" htmlFor="bwai-input">{__('Message BoholwebAI')}</label>
            <textarea id="bwai-input" ref={inputRef} className="bwai-textarea" rows={2} value={input} disabled={!boot.configured}
              placeholder={approval?.type === 'name_request' ? __('Or type the template name…') : approval ? __('Or tell me what to change…') : __('Describe the site, or paste a URL to mimic…')}
              onChange={(e) => setInput(e.target.value)}
              onKeyDown={(e) => { if (e.key === 'Enter' && !e.shiftKey && !e.nativeEvent.isComposing) send(e); }} />
            {busy && !approval ? (
              <button type="button" className="bwai-send" aria-label={__('Stop after this step')} onClick={() => { stopRef.current = true; setProgress(__('Stopping after this step…')); }}>
                <Icon name="stop" />
              </button>
            ) : (
              <button type="submit" className="bwai-send" aria-label={__('Send')} disabled={!input.trim() || !boot.configured || busy}><Icon name="send" /></button>
            )}
          </form>
        </section>
      ) : null}

      <button type="button" className={`bwai-fab${busy ? ' is-busy' : ''}`} aria-label={open ? __('Close BoholwebAI') : __('Open BoholwebAI')}
        aria-expanded={open} onClick={() => setOpen(!open)}>
        <Icon name={open ? 'close' : 'spark'} size={22} />
        {!open && (boot.pending?.some((p) => p.status === 'awaiting_approval') || approval) ? <span className="bwai-badge" aria-hidden="true" /> : null}
      </button>
    </div>
  );
}
