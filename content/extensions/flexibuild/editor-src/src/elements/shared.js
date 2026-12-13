/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import { esc, safeUrl, uid } from '../utils.js';
import { iconSvg } from '../icons.js';

export { esc, safeUrl, iconSvg };

/** Opening + closing tags for an optional link. */
export function linkWrap(link, inner, className = '', extra = '') {
  const url = link && typeof link === 'object' ? link.url : link;
  if (!url) return inner;
  const rel = [link?.newTab && 'noopener', link?.nofollow && 'nofollow'].filter(Boolean).join(' ');
  return `<a href="${safeUrl(url)}"${className ? ` class="${className}"` : ''}${link?.newTab ? ' target="_blank"' : ''}${rel ? ` rel="${rel}"` : ''}${extra}>${inner}</a>`;
}

export function linkAttrs(link) {
  const url = link && typeof link === 'object' ? link.url : link;
  if (!url) return '';
  const rel = [link?.newTab && 'noopener', link?.nofollow && 'nofollow'].filter(Boolean).join(' ');
  return ` href="${safeUrl(url)}"${link?.newTab ? ' target="_blank"' : ''}${rel ? ` rel="${rel}"` : ''}`;
}

export const tagOptions = (list) => list.map((t) => ({ value: t, label: t.toUpperCase() }));

export const node = (type, content = {}, children, style) => ({
  id: uid(),
  type,
  content,
  style: style || {},
  advanced: {},
  ...(children ? { children } : {}),
});

export const st = (desktop, tablet, mobile, hover) => {
  const s = {};
  if (desktop) s.desktop = desktop;
  if (tablet) s.tablet = tablet;
  if (mobile) s.mobile = mobile;
  if (hover) s.hover = hover;
  return s;
};

/** Allow a limited, trusted set of inline HTML in short text fields. */
export const inlineHtml = (s) => String(s ?? '');

export const linkControl = (name = 'link', label = 'Link') => ({ name, label, type: 'link' });
