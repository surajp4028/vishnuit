/**
 * Exact port of Vishnuit AnnounceBar (src/components/catalog/announce-bar.tsx).
 * All messages stay in the DOM; only className swaps:
 *   active → translate-y-0 opacity-100
 *   above  → -translate-y-full opacity-0
 *   below  → translate-y-full opacity-0
 * + transition-all duration-500. Auto-advance 4s; pause on hover.
 */
(function () {
  'use strict';

  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  /** Outer slide shell — text lives in an inner truncated span (mobile overflow-safe). */
  function clsFor(k, i) {
    var base = 'absolute inset-0 flex min-w-0 items-center justify-center overflow-hidden px-1 transition-all duration-500';
    if (k === i) return base + ' translate-y-0 opacity-100';
    if (k < i) return base + ' -translate-y-full opacity-0';
    return base + ' translate-y-full opacity-0';
  }

  function itemHtml(t, k, i) {
    return '<span data-announce-item="' + k + '" aria-hidden="' + (k !== i ? 'true' : 'false') + '" class="' + clsFor(k, i) + '">'
      + '<span class="block w-full truncate text-center text-[10px] font-semibold tracking-[0.8px] uppercase sm:text-[11px] sm:tracking-[1.5px]">' + esc(t) + '</span>'
      + '</span>';
  }

  function init(root) {
    var items = [];
    try { items = JSON.parse(root.getAttribute('data-items') || '[]'); } catch (e) { items = []; }
    items = (items || []).map(function (t) {
      return String(t || '').trim()
        .replace(/\\u20b9/gi, '\u20B9')
        .replace(/&#0*8377;/gi, '\u20B9')
        .replace(/(^|[^A-Za-z0-9])[uU]20[bB]9/g, function (_m, lead) { return lead + '\u20B9'; });
    }).filter(Boolean);
    if (!items.length) { root.hidden = true; return; }

    var n = items.length;
    var i = 0;
    var paused = false;
    var timer = null;
    var stage = root.querySelector('[data-announce-stage]');
    var prev = root.querySelector('[data-announce-prev]');
    var next = root.querySelector('[data-announce-next]');
    if (!stage) return;

    // Prefer SSR nodes if count matches; else rebuild.
    var existing = stage.querySelectorAll('[data-announce-item]');
    if (existing.length !== n) {
      stage.innerHTML = items.map(function (t, k) { return itemHtml(t, k, 0); }).join('');
    } else {
      existing.forEach(function (el, k) {
        el.className = clsFor(k, 0);
        el.setAttribute('aria-hidden', k !== 0 ? 'true' : 'false');
      });
    }

    if (prev) prev.hidden = n < 2;
    if (next) next.hidden = n < 2;
    if (n < 2) return;

    function paint() {
      stage.querySelectorAll('[data-announce-item]').forEach(function (el, k) {
        // Class swap only — no inline styles (so transition-all can animate).
        el.className = clsFor(k, i);
        el.setAttribute('aria-hidden', k !== i ? 'true' : 'false');
      });
    }

    function go(delta) {
      i = (i + delta + n) % n;
      paint();
      arm();
    }

    function arm() {
      clearInterval(timer);
      if (paused || n < 2) return;
      timer = window.setInterval(function () { go(1); }, 4000);
    }

    root.addEventListener('mouseenter', function () { paused = true; clearInterval(timer); });
    root.addEventListener('mouseleave', function () { paused = false; arm(); });
    root.addEventListener('touchstart', function () { paused = true; clearInterval(timer); }, { passive: true });
    root.addEventListener('touchend', function () { paused = false; setTimeout(arm, 2500); }, { passive: true });

    prev && prev.addEventListener('click', function (e) { e.preventDefault(); go(-1); });
    next && next.addEventListener('click', function (e) { e.preventDefault(); go(1); });

    // First paint then arm — ensures initial classes are consistent before first tick.
    paint();
    arm();
  }

  function boot() {
    document.querySelectorAll('[data-announce-bar]').forEach(init);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
