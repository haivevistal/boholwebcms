/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Free / Pro. window.FLX_CONFIG.pro = { active, elements, kinds, features, buyUrl, licenseUrl }.
const pro = () => (window.FLX_CONFIG || {}).pro || { active: true, elements: [] };

export const isPro = () => !!pro().active;
export const proInfo = pro;
export const isProType = (type) => (pro().elements || []).includes(type);
/** A Pro element while no Pro license is active. */
export const isLocked = (type) => !isPro() && isProType(type);

/** First locked element type inside these nodes, or null. */
export function lockedIn(nodes) {
  for (const n of [].concat(nodes || [])) {
    if (!n) continue;
    if (isLocked(n.type)) return n.type;
    const inner = lockedIn(n.children);
    if (inner) return inner;
  }
  return null;
}
