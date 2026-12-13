/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
const cfg = () => window.FLX_CONFIG || {};

function csrf() {
  return document.querySelector('meta[name="csrf-token"]')?.content || cfg().csrf || '';
}

/** UTF-8 safe base64 of a value's JSON. */
export function b64json(v) {
  const bytes = new TextEncoder().encode(JSON.stringify(v));
  let bin = '';
  for (let i = 0; i < bytes.length; i += 0x8000) bin += String.fromCharCode.apply(null, bytes.subarray(i, i + 0x8000));
  return btoa(bin);
}

export async function api(action, data = {}) {
  const c = cfg();
  const body = { kind: c.doc?.kind, id: c.doc?.id, ...data };
  // Designs also travel base64-encoded, so site-wide input filters can't alter CSS values in them.
  for (const k of ['data', 'settings', 'conditions', 'globals']) if (body[k] && typeof body[k] === 'object') body[k + '_b64'] = b64json(body[k]);
  const res = await fetch(`${c.urls.api}/${action}`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf(), 'X-Requested-With': 'XMLHttpRequest' },
    body: JSON.stringify(body),
  });
  let json = null;
  try {
    json = await res.json();
  } catch {}
  if (!res.ok || !json || json.ok === false) {
    const msg = json?.error || json?.message || (res.status === 419 ? 'Your session expired — reload the page (your changes are kept in a local backup).' : `Request failed (${res.status})`);
    throw new Error(msg);
  }
  return json;
}

export async function uploadFont(file) {
  const c = cfg();
  const fd = new FormData();
  fd.append('file', file);
  fd.append('kind', c.doc?.kind);
  fd.append('id', c.doc?.id);
  const res = await fetch(`${c.urls.api}/font_upload`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: fd });
  const json = await res.json().catch(() => null);
  if (!res.ok || !json?.ok) throw new Error(json?.error || json?.message || 'Upload failed');
  return json.file;
}

export async function upload(file) {
  const c = cfg();
  const fd = new FormData();
  fd.append('file', file);
  fd.append('kind', c.doc?.kind);
  fd.append('id', c.doc?.id);
  const res = await fetch(`${c.urls.api}/media_upload`, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf() }, body: fd });
  const json = await res.json().catch(() => null);
  if (!res.ok || !json?.ok) throw new Error(json?.error || json?.message || 'Upload failed');
  return json.item;
}
