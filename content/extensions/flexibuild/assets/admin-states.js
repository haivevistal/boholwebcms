/*! FlexiBuild — Copyright (c) 2026 BoholwebWP (https://boholwebwp.com). MIT License. */
// Adds a "FlexiBuild" badge next to the title of every entry built with FlexiBuild in the admin's entry lists
// (Pages, Entries and other entry types), like the core's "Front Page" / "Draft" badges.
(function () {
  'use strict';
  if (window.FlexiBuildStates) return;
  var script = document.currentScript;
  var src = (script && script.src) || '';
  var base = src.split('/content/extensions/')[0].split('/flexibuild/asset/')[0] || location.origin;
  var state = { known: {}, titles: {}, label: 'FlexiBuild', edit: base + '/flexibuild/edit/entry/', loading: null, at: 0, asked: '' };

  function onList() {
    // Entry lists only (Pages, Entries, Products …), not their editors or other admin tables.
    return /\/admin\/(content|entries|pages)(\/|$)/.test(location.pathname) && !/\/(edit|create|new)(\/|$)/.test(location.pathname) && !!document.querySelector('table tbody tr');
  }

  /** Ask the site about the rows on screen: which of them are shown with a FlexiBuild design. */
  function load(force) {
    var ids = [];
    var rows = document.querySelectorAll('table tbody tr');
    for (var i = 0; i < rows.length; i++) {
      var id = rowId(rows[i]);
      if (id && ids.indexOf(id) < 0) ids.push(id);
    }
    var key = ids.join(',');
    if (!ids.length) return Promise.resolve();
    if (state.loading) return state.loading;
    if (!force && key === state.asked && Date.now() - state.at < 15000) return Promise.resolve();
    state.asked = key;
    state.loading = fetch(base + '/flexibuild/builder-ids?ids=' + encodeURIComponent(key), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        return r.ok ? r.json() : null;
      })
      .then(function (d) {
        state.loading = null;
        state.at = Date.now();
        if (!d) return;
        var items = d.items || {};
        ids.forEach(function (id) {
          state.known[id] = Object.prototype.hasOwnProperty.call(items, String(id));
          if (state.known[id]) state.titles[id] = String(items[String(id)] || '');
        });
        if (d.label) state.label = d.label;
        if (d.edit) state.edit = String(d.edit).replace(/\/+$/, '') + '/';
      })
      .catch(function () {
        state.loading = null;
      });
    return state.loading;
  }

  var norm = function (t) {
    return String(t || '').replace(/\s+/g, ' ').trim().toLowerCase();
  };

  function rowId(tr) {
    var box = tr.querySelector('input[type="checkbox"][value]');
    if (box && /^\d+$/.test(box.value)) return Number(box.value);
    var d = tr.getAttribute('data-id') || tr.getAttribute('data-entry-id');
    if (d && /^\d+$/.test(d)) return Number(d);
    var links = tr.querySelectorAll('a[href]');
    for (var i = 0; i < links.length; i++) {
      var h = links[i].getAttribute('href') || '';
      var m = h.match(/\/flexibuild\/edit\/entry\/(\d+)/) || h.match(/\/(\d+)\/edit(?:[/?#]|$)/) || h.match(/[?&](?:id|entry|post)=(\d+)/);
      if (m) return Number(m[1]);
    }
    if (box && box.id) {
      var m2 = box.id.match(/(\d+)$/);
      if (m2) return Number(m2[1]);
    }
    return 0;
  }

  /** The title link of a row: the first link with text that isn't a row action. */
  function titleOf(tr) {
    var links = tr.querySelectorAll('td a[href], th a[href]');
    for (var i = 0; i < links.length; i++) {
      var a = links[i];
      var t = (a.textContent || '').trim();
      if (!t || a.classList.contains('flx-state')) continue;
      var row = a.closest('[class*="row-action"], [class*="rowAction"], [class*="actions"]');
      if (row && row !== tr) continue;
      if (/^(edit|quick edit|duplicate|trash|view|delete|restore|preview|flexibuild|edit with flexibuild)$/i.test(t)) continue;
      return a;
    }
    return null;
  }

  function badge(id) {
    var b = document.createElement('a');
    b.className = 'flx-state';
    b.href = state.edit + id;
    b.title = 'Built with FlexiBuild: open the builder';
    b.textContent = state.label;
    return b;
  }

  function decorate() {
    var rows = document.querySelectorAll('table tbody tr');
    for (var i = 0; i < rows.length; i++) {
      var tr = rows[i];
      var id = rowId(tr);
      var has = tr.querySelector('.flx-state');
      var title = titleOf(tr);
      // Only when the site said this entry uses FlexiBuild, and the row's title is that entry's title.
      var ok = id && state.known[id] === true && title && (!state.titles[id] || norm(title.textContent) === norm(state.titles[id]));
      if (!ok) {
        if (has) has.remove();
        continue;
      }
      if (has && has.getAttribute('href') === state.edit + id) continue;
      if (has) has.remove();
      // After the title and the core's own badges (Draft, Front Page …).
      var after = title;
      while (after.nextElementSibling && after.nextElementSibling.tagName === 'SPAN') after = after.nextElementSibling;
      after.insertAdjacentElement('afterend', badge(id));
    }
  }

  var timer = null;
  function schedule(force) {
    clearTimeout(timer);
    timer = setTimeout(function () {
      if (!onList()) return;
      load(force).then(decorate);
    }, 60);
  }

  var css = document.createElement('style');
  css.textContent =
    'a.flx-state{display:inline-flex;align-items:center;margin:0 0 0 8px;padding:1px 9px;border-radius:999px;font-size:12px;font-weight:600;line-height:1.7;' +
    'background:#ede9fe;color:#5b21b6;text-decoration:none;vertical-align:middle;white-space:nowrap}' +
    'a.flx-state:hover{background:#ddd6fe;color:#4c1d95}' +
    'a.flx-state::before{content:"";width:6px;height:6px;border-radius:50%;background:#7c3aed;margin-right:6px}';
  document.head.appendChild(css);

  // The admin is a single-page app: watch for lists being (re)rendered and for page changes.
  new MutationObserver(function (muts) {
    for (var i = 0; i < muts.length; i++) {
      var n = muts[i].target;
      if (n && n.nodeType === 1 && (n.closest ? !n.closest('.flx-state') : true)) return schedule(false);
    }
  }).observe(document.body, { childList: true, subtree: true });
  document.addEventListener('inertia:navigate', function () {
    schedule(true);
  });
  window.addEventListener('focus', function () {
    schedule(true);
  });
  schedule(true);

  window.FlexiBuildStates = { refresh: function () { schedule(true); } };
})();
