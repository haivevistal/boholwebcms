/*!
 * BoholwebCMS — BoholwebAI. Copyright (c) 2026 BoholwebWP. Licensed under the MIT License. https://boholwebcms.com
 */

export const __ = (text, ...args) => {
  const t = window.CMS?.i18n?.__ ? window.CMS.i18n.__(text) : text;
  return args.length && window.CMS?.i18n?.format ? window.CMS.i18n.format(t, ...args) : t;
};

/** CMS.adminAjax wrapper: resolves with `data`, rejects with an Error carrying the server message. */
export async function call(handler, data = {}) {
  let res;
  try {
    res = await window.CMS.adminAjax(handler, data);
  } catch (err) {
    const body = err?.response?.data ?? err?.data ?? null;
    const message = (typeof body?.data === 'string' ? body.data : body?.data?.message) ?? body?.error?.message ?? body?.message ?? err?.message ?? 'Request failed';
    const e = new Error(message);
    e.status = err?.response?.status ?? err?.status;
    throw e;
  }
  // Respond::json() → {ok, data}; some transports hand back the axios response.
  const body = res && typeof res === 'object' && 'data' in res && 'status' in res && 'headers' in res ? res.data : res;
  if (body && body.ok === false) {
    const e = new Error((typeof body?.data === 'string' ? body.data : body?.data?.message) ?? body?.error?.message ?? 'Request failed');
    e.status = body?.error?.status;
    throw e;
  }
  return body && typeof body === 'object' && 'data' in body && 'ok' in body ? body.data : body;
}

/** Very small, safe Markdown → HTML (escape first, then a handful of patterns). */
export function markdown(src = '') {
  const esc = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  const blocks = [];
  let text = String(src).replace(/```(\w*)\n?([\s\S]*?)```/g, (_, lang, code) => {
    blocks.push(`<pre class="bwai-code"><code>${esc(code.replace(/\n$/, ''))}</code></pre>`);
    return `\u0000${blocks.length - 1}\u0000`;
  });
  text = esc(text)
    .replace(/`([^`\n]+)`/g, '<code>$1</code>')
    .replace(/\*\*([^*\n]+)\*\*/g, '<strong>$1</strong>')
    .replace(/(^|[\s(])\*([^*\n]+)\*(?=[\s).,!?]|$)/g, '$1<em>$2</em>')
    .replace(/\[([^\]\n]+)\]\((https?:\/\/[^)\s]+|\/[^)\s]*)\)/g, '<a href="$2" target="_blank" rel="noopener">$1</a>')
    .replace(/(^|\s)(https?:\/\/[^\s<]+[^\s<.,;:!?)])/g, '$1<a href="$2" target="_blank" rel="noopener">$2</a>');

  const out = [];
  let list = null;
  for (const line of text.split('\n')) {
    const li = line.match(/^\s*(?:[-*•]|\d+\.)\s+(.*)$/);
    const h = line.match(/^#{1,4}\s+(.*)$/);
    if (li) {
      const ordered = /^\s*\d+\./.test(line);
      if (!list || list.ordered !== ordered) {
        if (list) out.push(list.ordered ? '</ol>' : '</ul>');
        list = { ordered };
        out.push(ordered ? '<ol>' : '<ul>');
      }
      out.push(`<li>${li[1]}</li>`);
      continue;
    }
    if (list) { out.push(list.ordered ? '</ol>' : '</ul>'); list = null; }
    if (/^\u0000\d+\u0000$/.test(line.trim())) out.push(line.trim());
    else if (h) out.push(`<p class="bwai-h">${h[1]}</p>`);
    else if (line.trim() === '') out.push('');
    else out.push(`<p>${line}</p>`);
  }
  if (list) out.push(list.ordered ? '</ol>' : '</ul>');
  return out.join('\n').replace(/\u0000(\d+)\u0000/g, (_, i) => blocks[+i]);
}

export const findUrls = (text) => (String(text).match(/https?:\/\/[^\s<>"')]+/g) || []).slice(0, 3);
