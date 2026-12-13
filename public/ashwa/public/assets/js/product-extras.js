/**
 * Product video picker + related products — Vishnuit ProductEditor parity.
 */
(function () {
  'use strict';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function rupee(n) {
    try { return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n); }
    catch (e) { return '₹' + Math.round(n); }
  }

  /* ---- GST chips (store default | class | fixed %) ---- */
  (function () {
    var input = document.getElementById('prod-gst-rate');
    var classInput = document.getElementById('prod-gst-class');
    var wrap = document.querySelector('[data-gst-chips]');
    if (!input || !wrap) return;
    wrap.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-gst]');
      if (!btn) return;
      input.value = btn.getAttribute('data-gst') || '';
      if (classInput) classInput.value = btn.getAttribute('data-gst-class') || '';
      wrap.querySelectorAll('[data-gst]').forEach(function (b) {
        var on = b === btn;
        b.className = 'rounded-full border px-3.5 py-2 text-[13px] font-semibold ' +
          (on ? 'border-foreground bg-foreground text-background' : 'border-border text-muted');
      });
    });
  })();

  /* ---- Video pick ---- */
  (function () {
    var root = document.querySelector('[data-video-pick]');
    var hidden = document.getElementById('prod-video');
    if (!root || !hidden) return;
    var uploadUrl = root.getAttribute('data-upload') || '';
    var csrf = root.getAttribute('data-csrf') || '';
    var base = root.getAttribute('data-base') || '';
    var pct = null;
    var err = '';
    var libOpen = false;
    var libItems = null;
    var libEl = null;

    function urlOf(key) {
      if (!key) return '';
      if (/^https?:\/\//i.test(key)) return key;
      return base.replace(/\/$/, '') + '/' + String(key).replace(/^\/+/, '');
    }

    function onLibClick(e) {
      var t = e.target.closest('[data-lib-close],[data-lib-bg],[data-lib-pick]');
      if (!t || !libEl || !libEl.contains(t)) return;
      if (t.hasAttribute('data-lib-close') || (t.hasAttribute('data-lib-bg') && t === e.target)) {
        libOpen = false;
        paint();
        return;
      }
      if (t.hasAttribute('data-lib-pick')) {
        hidden.value = t.getAttribute('data-lib-pick') || '';
        libOpen = false;
        paint();
      }
    }

    function syncLib() {
      if (!libOpen) {
        if (libEl) {
          libEl.removeEventListener('click', onLibClick);
          libEl.remove();
          libEl = null;
        }
        document.body.style.overflow = '';
        return;
      }
      if (!libEl) {
        libEl = document.createElement('div');
        libEl.className = 'ashwa-mlib-root';
        libEl.setAttribute('data-lib-bg', '');
        document.body.appendChild(libEl);
        libEl.addEventListener('click', onLibClick);
      }
      var body = '';
      if (!libItems) body = '<p class="text-sm text-muted">Loading…</p>';
      else if (!libItems.length) body = '<p class="text-sm text-muted">No videos yet — upload one above.</p>';
      else {
        body = '<div class="ashwa-mlib-grid ashwa-mlib-grid-video">';
        libItems.forEach(function (it) {
          body += '<button type="button" data-lib-pick="' + esc(it.key || it.path) + '" class="overflow-hidden rounded-2xl border border-border bg-black">' +
            '<video src="' + esc(it.url) + '" muted class="aspect-[3/4] w-full object-cover"></video></button>';
        });
        body += '</div>';
      }
      libEl.innerHTML =
        '<div class="ashwa-mlib-panel" data-lib-panel>' +
          '<div class="ashwa-mlib-head">' +
            '<p class="font-display text-lg font-bold">Video library</p>' +
            '<button type="button" data-lib-close class="grid size-9 shrink-0 place-items-center rounded-full hover:bg-foreground/5" aria-label="Close">✕</button>' +
          '</div>' +
          '<div class="ashwa-mlib-body">' + body + '</div>' +
        '</div>';
      document.body.style.overflow = 'hidden';
    }

    function paint() {
      var key = hidden.value || '';
      var html = '';
      if (key && pct == null) {
        html += '<div class="relative w-40 overflow-hidden rounded-2xl bg-black">' +
          '<video src="' + esc(urlOf(key)) + '" muted playsinline loop autoplay class="aspect-[3/4] w-full object-cover"></video>' +
          '<button type="button" data-vid-rm aria-label="Remove video" class="absolute top-2 right-2 grid size-8 place-items-center rounded-full bg-black/60 text-white">✕</button></div>';
      }
      if (pct != null) {
        html += '<div class="flex items-center gap-3 rounded-2xl border border-border p-3">' +
          '<span class="grid size-10 place-items-center rounded-full border-2 border-foreground text-xs font-bold">' + pct + '%</span>' +
          '<span class="text-sm font-semibold">Uploading video… ' + pct + '%</span></div>';
      }
      html += '<div class="flex flex-wrap items-center gap-3">' +
        '<label class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-border px-4 py-2.5 text-sm font-semibold hover:border-foreground/40' + (pct != null ? ' pointer-events-none opacity-50' : '') + '">' +
        '🎬 ' + (key ? 'Replace video' : 'Add video') +
        '<input type="file" accept="video/mp4,video/webm,video/quicktime" class="hidden" data-vid-file></label>' +
        '<button type="button" data-vid-lib class="inline-flex items-center gap-2 rounded-full border border-border px-4 py-2.5 text-sm font-semibold hover:border-foreground/40' + (pct != null ? ' opacity-50' : '') + '" ' + (pct != null ? 'disabled' : '') + '>Choose from library</button>' +
        (key && pct == null ? '<button type="button" data-vid-rm class="text-sm font-semibold text-red-600">Remove</button>' : '') +
        '</div>';
      if (err) html += '<p class="rounded-2xl bg-red-500/10 px-4 py-2.5 text-sm text-red-600">' + esc(err) + '</p>';
      root.innerHTML = html;
      syncLib();
    }

    async function upload(file) {
      if (!file) return;
      err = '';
      if (file.size > 50 * 1024 * 1024) { err = 'Video must be under 50 MB.'; paint(); return; }
      pct = 0;
      paint();
      try {
        var fd = new FormData();
        fd.append('file', file);
        fd.append('kind', 'video');
        fd.append('_csrf', csrf);
        // XHR for progress
        await new Promise(function (resolve, reject) {
          var xhr = new XMLHttpRequest();
          xhr.open('POST', uploadUrl);
          xhr.upload.onprogress = function (ev) {
            if (ev.lengthComputable) { pct = Math.round((ev.loaded / ev.total) * 100); paint(); }
          };
          xhr.onload = function () {
            try {
              var j = JSON.parse(xhr.responseText || '{}');
              if (!j.ok) return reject(new Error(j.error || 'Upload failed'));
              hidden.value = j.path || j.key || '';
              resolve();
            } catch (e) { reject(e); }
          };
          xhr.onerror = function () { reject(new Error('Upload failed')); };
          xhr.send(fd);
        });
      } catch (e) {
        err = e.message || 'Upload failed';
      } finally {
        pct = null;
        paint();
      }
    }

    async function openLib() {
      libOpen = true;
      libItems = null;
      paint();
      try {
        var mediaUrl = uploadUrl.replace(/\/upload\/?$/, '/media').replace(/upload$/, 'media');
        var r = await fetch(mediaUrl + (mediaUrl.indexOf('?') >= 0 ? '&' : '?') + 'kind=video', { credentials: 'same-origin' });
        var j = await r.json();
        libItems = (j && j.items) || [];
      } catch (e) {
        libItems = [];
      }
      paint();
    }

    root.addEventListener('change', function (e) {
      if (e.target && e.target.hasAttribute('data-vid-file')) {
        upload(e.target.files && e.target.files[0]);
        e.target.value = '';
      }
    });
    root.addEventListener('click', function (e) {
      var t = e.target.closest('[data-vid-rm],[data-vid-lib]');
      if (!t || !root.contains(t)) return;
      if (t.hasAttribute('data-vid-rm')) { hidden.value = ''; paint(); return; }
      if (t.hasAttribute('data-vid-lib')) { openLib(); }
    });

    paint();
  })();

  /* ---- Related picker (in-flow suggestions — not clipped by panel overflow) ---- */
  (function () {
    var root = document.querySelector('[data-related-pick]');
    var hidden = document.getElementById('prod-related-json');
    if (!root || !hidden) return;
    var inputCls = root.getAttribute('data-input') || '';
    var all = [];
    var value = [];
    try { all = JSON.parse(root.getAttribute('data-all') || '[]') || []; } catch (e) {}
    try { value = JSON.parse(root.getAttribute('data-value') || '[]') || []; } catch (e) {}
    if (!Array.isArray(all)) all = [];
    if (!Array.isArray(value)) value = [];
    var q = '';
    var open = false;

    function sync() {
      hidden.value = JSON.stringify(value);
    }
    function available() {
      return all.filter(function (p) { return value.indexOf(p.id) < 0; });
    }
    function hits() {
      var pool = available();
      var needle = q.trim().toLowerCase();
      if (!needle) return pool.slice(0, 8);
      return pool.filter(function (p) {
        return (p.name + ' ' + (p.sku || '')).toLowerCase().indexOf(needle) >= 0;
      }).slice(0, 8);
    }
    function rowBtn(p, attr) {
      return '<button type="button" ' + attr + '="' + p.id + '" class="flex w-full items-center gap-2.5 px-2.5 py-2 text-left hover:bg-foreground/5">' +
        (p.thumb ? '<img src="' + esc(p.thumb) + '" alt="" class="size-10 shrink-0 rounded-none object-cover">' : '<span class="size-10 shrink-0 rounded-none bg-foreground/5"></span>') +
        '<span class="min-w-0 flex-1 truncate text-[13px] font-semibold">' + esc(p.name) + '</span>' +
        '<span class="shrink-0 text-xs text-muted">' + esc(rupee(p.price)) + '</span>' +
        '<span class="shrink-0 text-muted">+</span></button>';
    }
    function paint() {
      sync();
      var picked = value.map(function (id) {
        return all.find(function (p) { return p.id === id; });
      }).filter(Boolean);
      var list = hits();
      var showList = open && value.length < 12 && all.length > 0;
      var html = '';
      if (picked.length) {
        html += '<div class="grid gap-2 sm:grid-cols-2">';
        picked.forEach(function (p) {
          html += '<div class="flex items-center gap-2.5 rounded-xl border border-border p-1.5 pr-2">' +
            (p.thumb ? '<img src="' + esc(p.thumb) + '" alt="" class="size-10 shrink-0 rounded-none object-cover">' : '<span class="size-10 shrink-0 rounded-none bg-foreground/5"></span>') +
            '<span class="min-w-0 flex-1"><span class="block truncate text-[13px] font-semibold">' + esc(p.name) + '</span><span class="text-[11px] text-muted">' + esc(rupee(p.price)) + '</span></span>' +
            '<button type="button" data-rel-rm="' + p.id + '" aria-label="Remove ' + esc(p.name) + '" class="grid size-8 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-foreground">✕</button></div>';
        });
        html += '</div>';
      }
      if (value.length < 12) {
        html += '<div>' +
          '<div class="relative">' +
          '<span class="pointer-events-none absolute top-1/2 left-3.5 -translate-y-1/2 text-muted">⌕</span>' +
          '<input data-rel-q autocomplete="off" value="' + esc(q) + '" placeholder="' + (all.length ? 'Search your products to add…' : 'Add more products first') + '" ' + (!all.length ? 'disabled' : '') + ' class="' + inputCls + ' pl-10">' +
          '</div>';
        if (showList && list.length) {
          html += '<div class="mt-1.5 max-h-56 overflow-y-auto rounded-xl border border-border bg-background shadow-sm" role="listbox">' +
            (q.trim() ? '' : '<p class="border-b border-border px-3 py-1.5 text-[11px] font-semibold tracking-wide text-muted uppercase">Suggestions</p>') +
            list.map(function (p) { return rowBtn(p, 'data-rel-add'); }).join('') +
            '</div>';
        } else if (showList && q.trim() && !list.length) {
          html += '<p class="mt-1.5 text-xs text-muted">No product matches “' + esc(q) + '”.</p>';
        } else if (!all.length) {
          html += '<p class="mt-1.5 text-xs text-muted">Save this product, then add others — suggestions appear here.</p>';
        }
        html += '</div>';
      }
      var keepFocus = document.activeElement && document.activeElement.hasAttribute && document.activeElement.hasAttribute('data-rel-q');
      root.innerHTML = html;
      var qEl = root.querySelector('[data-rel-q]');
      if (qEl && keepFocus) {
        qEl.focus({ preventScroll: true });
        try { qEl.setSelectionRange(q.length, q.length); } catch (e) {}
      }
    }

    root.addEventListener('input', function (e) {
      if (e.target && e.target.hasAttribute('data-rel-q')) {
        q = e.target.value;
        open = true;
        paint();
      }
    });
    root.addEventListener('focusin', function (e) {
      if (e.target && e.target.hasAttribute('data-rel-q')) {
        open = true;
        paint();
      }
    });
    root.addEventListener('click', function (e) {
      var rm = e.target.closest('[data-rel-rm]');
      if (rm) {
        var id = Number(rm.getAttribute('data-rel-rm'));
        value = value.filter(function (x) { return x !== id; });
        paint();
        return;
      }
      var add = e.target.closest('[data-rel-add]');
      if (add) {
        var aid = Number(add.getAttribute('data-rel-add'));
        if (value.indexOf(aid) < 0 && value.length < 12) value.push(aid);
        q = '';
        open = true;
        paint();
      }
    });
    document.addEventListener('click', function (e) {
      if (!root.contains(e.target) && open) {
        open = false;
        paint();
      }
    });

    paint();
  })();
})();
