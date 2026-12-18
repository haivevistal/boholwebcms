/*! Boholweb MCP — Copyright (c) 2026 BoholwebWP. MIT License. */
(() => {
  const say = (el, ok, text) => {
    el.className = 'bwmcp-state ' + (ok === null ? '' : ok ? 'is-ok' : 'is-bad');
    el.textContent = text;
  };
  // The checks run in the owner's browser: they see what the web server answers from outside, which PHP can't.
  const run = async (box) => {
    if (box.dataset.done) return;
    box.dataset.done = '1';
    const t = JSON.parse(box.dataset.text);
    const base = box.dataset.base;
    const q = (n) => box.querySelector(`[data-check="${n}"]`);
    const https = base.startsWith('https://');
    const host = new URL(base).hostname;
    const local = /^(localhost|127\.|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|\[?::1)/.test(host) || /\.(test|local|localhost)$/.test(host);
    say(q('address'), https && !local, local ? t.local : https ? t.ok : t.http);
    try {
      const r = await fetch(base + '/mcp', { method: 'POST', credentials: 'omit', headers: { 'Content-Type': 'application/json' }, body: '{"jsonrpc":"2.0","id":1,"method":"ping"}' });
      const h = r.headers.get('WWW-Authenticate') || '';
      say(q('endpoint'), r.status === 401 && h.includes('resource_metadata'), r.status === 401 && h.includes('resource_metadata') ? t.ok : t.endpoint.replace(':n', r.status));
    } catch { say(q('endpoint'), false, t.endpoint.replace(':n', '0')); }
    let found = false;
    try {
      const r = await fetch(base + '/.well-known/oauth-authorization-server', { credentials: 'omit', cache: 'no-store' });
      found = r.ok && JSON.parse(await r.text()).issuer === base;
    } catch { /* shown below */ }
    say(q('discovery'), found, found ? t.ok : t.discovery);
    const fix = box.querySelector('[data-fix]');
    if (fix) fix.hidden = found;
  };
  const start = () => document.querySelectorAll('.bwmcp[data-base]').forEach(run);
  document.addEventListener('click', async (e) => {
    const b = e.target.closest('[data-bwmcp-copy]');
    if (!b) return;
    const input = document.getElementById(b.dataset.bwmcpCopy);
    const old = b.textContent;
    try { await navigator.clipboard.writeText(input.value); } catch { input.select(); document.execCommand('copy'); }
    b.textContent = b.dataset.done;
    setTimeout(() => { b.textContent = old; }, 1600);
  });
  document.addEventListener('cms:content', start);
  start();
})();
