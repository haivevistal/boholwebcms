/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
import ICONS from './icons.generated.js';

export const iconNames = () => Object.keys(ICONS).sort();

export function iconSvg(name, extraClass = '') {
  const body = Object.prototype.hasOwnProperty.call(ICONS, name) ? ICONS[name] : '';
  if (!body || typeof body !== 'string') return '';
  const cls = String(extraClass || '').replace(/[^\w -]/g, '').trim();
  return `<svg class="flx-svg${cls ? ' ' + cls : ''}" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${body}</svg>`;
}

export function registerIcon(name, svgInner) {
  ICONS[name] = svgInner;
}
