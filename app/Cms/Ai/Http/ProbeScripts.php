<?php
/**
 * BoholwebCMS — BoholwebAI
 *
 * @copyright Copyright (c) 2026 BoholwebWP
 * @license   MIT — see LICENSE
 * @link      https://boholwebcms.com
 */

namespace App\Cms\Ai\Http;

/** Small scripts injected into previews (render probe) and into the FlexiBuild editor (auto-compile). */
final class ProbeScripts
{
    /** Printed in <head> of a signed preview / probe page. Reports to the admin chat that opened it. */
    public static function probe(): string
    {
        return <<<'JS'
(function () {
  if (window.parent === window) return;
  var errors = [], t0 = Date.now(), sent = false;
  function add(e) { if (errors.length < 30) errors.push(e); }
  window.addEventListener('error', function (e) {
    var t = e.target;
    if (t && t !== window && t.tagName) add({ type: 'resource', message: 'Failed to load ' + (t.currentSrc || t.src || t.href || t.tagName) });
    else add({ type: 'error', message: String(e.message || 'Script error'), source: (e.filename || '') + ':' + (e.lineno || 0) + ':' + (e.colno || 0) });
  }, true);
  window.addEventListener('unhandledrejection', function (e) {
    var r = e.reason; add({ type: 'promise', message: String((r && (r.stack || r.message)) || r).slice(0, 600) });
  });
  var ce = console.error;
  console.error = function () {
    try { add({ type: 'console', message: Array.prototype.map.call(arguments, function (a) { return a && a.stack ? a.stack : String(a); }).join(' ').slice(0, 600) }); } catch (_) {}
    return ce.apply(console, arguments);
  };
  function report() {
    if (sent) return; sent = true;
    var d = document, main = d.querySelector('main'), root = main || d.body;
    var broken = Array.prototype.filter.call(d.images, function (i) { return i.complete && i.naturalWidth === 0 && (i.currentSrc || i.src); })
      .map(function (i) { return i.currentSrc || i.src; }).slice(0, 10);
    var headings = Array.prototype.map.call(d.querySelectorAll('h1,h2,h3,h4,h5,h6'), function (h) { return +h.tagName[1]; });
    var skipped = 0; for (var i = 1; i < headings.length; i++) if (headings[i] > headings[i - 1] + 1) skipped++;
    var noAlt = d.querySelectorAll('img:not([alt])').length;
    var menuButton = d.querySelector('[aria-expanded]');
    parent.postMessage({
      type: 'bwai:probe',
      path: location.pathname + location.search.replace(/([?&])bwai_[^=&]+=[^&]*/g, '$1').replace(/[?&]+$/, ''),
      title: d.title,
      h1: d.querySelectorAll('h1').length,
      skippedHeadingLevels: skipped,
      imagesWithoutAlt: noAlt,
      landmarks: { header: !!d.querySelector('header'), nav: !!d.querySelector('nav'), main: !!main, footer: !!d.querySelector('footer'), skipLink: !!d.querySelector('a[href^="#"]') },
      mobileMenuToggle: !!menuButton,
      textLength: (root.innerText || '').trim().length,
      overflowX: Math.max(0, d.documentElement.scrollWidth - d.documentElement.clientWidth),
      brokenImages: broken,
      links: d.querySelectorAll('a[href]').length,
      errors: errors,
      viewport: window.innerWidth,
      ms: Date.now() - t0
    }, location.origin);
  }
  window.addEventListener('load', function () { setTimeout(report, 2500); });
  setTimeout(report, 15000);
})();
JS;
    }

    /** Loaded in the FlexiBuild editor when opened with ?bwai_compile=1: waits for the editor, saves once, tells the chat. */
    public static function flexibuildCompile(): string
    {
        return <<<'JS'
(function () {
  if (!/[?&]bwai_compile=1(&|$)/.test(location.search) || window.parent === window) return;
  var F = window.FlexiBuild, done = false, saving = false;
  function tell(ok, msg) { if (done) return; done = true; parent.postMessage({ type: 'bwai:flx-compiled', ok: ok, message: msg || '' }, location.origin); }
  function save() {
    if (saving) return; saving = true;
    document.dispatchEvent(new KeyboardEvent('keydown', { key: 's', code: 'KeyS', ctrlKey: true, metaKey: false, bubbles: true }));
    setTimeout(function () { tell(false, 'The editor did not confirm the save within 20 seconds.'); }, 20000);
  }
  if (F && F.Hook) {
    F.Hook.on('document:saved', function () { tell(true); }, { owner: 'boholwebai' });
    F.Hook.on('editor:ready', function () { setTimeout(save, 1200); }, { owner: 'boholwebai' });
    if (F.Hook.triggered && F.Hook.triggered('editor:ready')) setTimeout(save, 1200);
  }
  setTimeout(save, 8000);
  setTimeout(function () { tell(false, 'FlexiBuild editor did not load.'); }, 45000);
})();
JS;
    }
}
