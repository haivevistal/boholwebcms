/*!
 * BoholwebCMS — BoholwebAI. Copyright (c) 2026 BoholwebWP. Licensed under the MIT License. https://boholwebcms.com
 */

/**
 * Browser-side test runner: renders pages in hidden, same-origin iframes at desktop and mobile widths and
 * collects what the probe script (injected into signed preview/probe pages) reports.
 */

const PROBE_TIMEOUT = 30000;

function stage() {
  let el = document.getElementById('bwai-stage');
  if (!el) {
    el = document.createElement('div');
    el.id = 'bwai-stage';
    el.setAttribute('aria-hidden', 'true');
    el.style.cssText = 'position:fixed;left:-10000px;top:0;width:0;height:0;overflow:hidden;pointer-events:none;';
    document.body.appendChild(el);
  }
  return el;
}

function frame(url, width, height, type, timeout) {
  return new Promise((resolve) => {
    const iframe = document.createElement('iframe');
    iframe.title = 'BoholwebAI test';
    iframe.style.cssText = `width:${width}px;height:${height}px;border:0;`;
    let finished = false;
    const done = (result) => {
      if (finished) return;
      finished = true;
      window.removeEventListener('message', onMessage);
      clearTimeout(timer);
      iframe.remove();
      resolve(result);
    };
    const onMessage = (e) => {
      if (e.origin !== window.location.origin || e.source !== iframe.contentWindow || e.data?.type !== type) return;
      done(e.data);
    };
    const timer = setTimeout(() => done(null), timeout);
    window.addEventListener('message', onMessage);
    iframe.src = url;
    stage().appendChild(iframe);
  });
}

async function status(url) {
  try {
    const r = await fetch(url, { credentials: 'same-origin', redirect: 'follow', headers: { Accept: 'text/html' } });
    const text = r.ok ? '' : (await r.text()).slice(0, 4000);
    const php = text.match(/(Fatal error|ParseError|ErrorException|Whoops|Exception)[^<]{0,300}/);
    return { code: r.status, error: php ? php[0] : null };
  } catch (e) {
    return { code: 0, error: String(e.message || e) };
  }
}

/** Judge one probe result. Returns a list of problems (strings). */
function problems(page, viewport, s, probe, { draft }) {
  const out = [];
  const notFound = /bwai-not-found-/.test(page.path);
  if (notFound) {
    if (s.code !== 404) out.push(`expected HTTP 404 for a missing page, got ${s.code}`);
  } else if (s.code >= 400 || s.code === 0) {
    if (draft && s.code === 404) return [`draft page — hidden from previews until activation (not an error)`];
    out.push(`HTTP ${s.code}${s.error ? ': ' + s.error : ''}`);
  }
  if (!probe) {
    out.push('page did not finish rendering within 30 s (no probe report — a JavaScript crash or an endless load)');
    return out;
  }
  for (const e of probe.errors || []) out.push(`${e.type}: ${e.message}${e.source ? ' @ ' + e.source : ''}`);
  if (!probe.landmarks?.main) out.push('no <main> landmark');
  if (!probe.landmarks?.header) out.push('no <header>');
  if (!probe.landmarks?.footer) out.push('no <footer>');
  if (!notFound && probe.h1 !== 1) out.push(`${probe.h1} <h1> elements (need exactly 1)`);
  if (probe.skippedHeadingLevels) out.push(`${probe.skippedHeadingLevels} skipped heading level(s)`);
  if (probe.imagesWithoutAlt) out.push(`${probe.imagesWithoutAlt} image(s) without alt`);
  if (probe.overflowX > 2) out.push(`horizontal overflow of ${probe.overflowX}px at ${viewport.width}px wide`);
  if ((probe.brokenImages || []).length) out.push(`broken images: ${probe.brokenImages.join(', ')}`);
  if (probe.textLength < 20 && !notFound) out.push('page renders almost no text');
  if (viewport.name === 'mobile' && !probe.mobileMenuToggle) out.push('no menu toggle (aria-expanded) on mobile');
  return out;
}

/**
 * @param {{pages:{path:string,url:string}[], viewports:{name:string,width:number,height:number}[], draft_paths?:string[]}} action
 * @param {(msg:string)=>void} onProgress
 */
export async function runRenderTest(action, onProgress = () => {}) {
  const drafts = new Set(action.draft_paths || []);
  const report = [];
  let failures = 0;
  let n = 0;
  const total = action.pages.length * action.viewports.length;

  for (const page of action.pages) {
    const s = await status(page.url);
    for (const vp of action.viewports) {
      n++;
      onProgress(`${n}/${total} · ${page.path} · ${vp.name}`);
      const probe = s.code === 404 && drafts.has(page.path) ? null : await frame(page.url, vp.width, vp.height, 'bwai:probe', PROBE_TIMEOUT);
      const list = problems(page, vp, s, probe, { draft: drafts.has(page.path) });
      const real = list.filter((p) => !p.startsWith('draft page'));
      failures += real.length;
      report.push({ path: page.path, viewport: vp.name, http: s.code, problems: list, title: probe?.title ?? null, render_ms: probe?.ms ?? null });
    }
  }
  const ok = failures === 0;
  const lines = report.map((r) => `${r.path} [${r.viewport}] HTTP ${r.http}: ${r.problems.length ? r.problems.join('; ') : 'OK'}`);
  return {
    ok,
    report,
    text: (ok ? 'All pages rendered without problems.\n' : `${failures} problem(s) found:\n`) + lines.join('\n'),
  };
}

/** Let FlexiBuild compile the new pages: open each in the editor (hidden) and wait for its save. */
export async function compileFlexiBuild(items, onProgress = () => {}) {
  const results = [];
  let i = 0;
  for (const item of items) {
    i++;
    onProgress(`FlexiBuild ${i}/${items.length} · ${item.title}`);
    const res = await frame(item.url, 1440, 900, 'bwai:flx-compiled', 60000);
    results.push({ id: item.id, title: item.title, ok: !!res?.ok, message: res?.message || (res ? '' : 'timed out') });
  }
  return results;
}
