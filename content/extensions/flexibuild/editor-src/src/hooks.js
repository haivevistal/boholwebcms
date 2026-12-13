/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Events and modifiers for editor add-ons — same style as the CMS's CMS.Hook:
//   FlexiBuild.Hook.on('editor:ready', fn)          listen to an event
//   FlexiBuild.Hook.trigger('my:event', ...args)    run every listener
//   FlexiBuild.Hook.modify('elements', fn)          change a value
//   FlexiBuild.Hook.process('elements', value, ...) run a value through every modifier
// Options: { priority: 10, owner: 'my-extension' } (lower priority runs first).
const modifiers = {};
const events = {};
const add = (store, name, fn, opts) => {
  const o = typeof opts === 'number' ? { priority: opts } : opts || {};
  (store[name] ||= []).push({ fn, priority: o.priority ?? 10, owner: o.owner || '' });
  store[name].sort((a, b) => a.priority - b.priority);
};
const remove = (store, name, fnOrOwner) => {
  store[name] = (store[name] || []).filter((h) => h.fn !== fnOrOwner && h.owner !== fnOrOwner);
};
const fired = {};

export const Hook = {
  on: (name, fn, opts) => add(events, name, fn, opts),
  modify: (name, fn, opts) => add(modifiers, name, fn, opts),
  off(name, fnOrOwner) {
    remove(events, name, fnOrOwner);
    remove(modifiers, name, fnOrOwner);
  },
  trigger(name, ...args) {
    fired[name] = (fired[name] || 0) + 1;
    for (const h of events[name] || []) {
      try {
        h.fn(...args);
      } catch (e) {
        console.error('[FlexiBuild] event', name, e);
      }
    }
  },
  process(name, value, ...args) {
    for (const h of modifiers[name] || []) {
      try {
        value = h.fn(value, ...args);
      } catch (e) {
        console.error('[FlexiBuild] modifier', name, e);
      }
    }
    return value;
  },
  has: (name) => !!((events[name] || []).length || (modifiers[name] || []).length),
  triggered: (name) => fired[name] || 0,
};
