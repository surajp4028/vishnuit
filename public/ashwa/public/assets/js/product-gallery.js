/**
 * Vishnuit Gallery + ProgressRing (store/ui.tsx) — premium photo upload.
 * Grid tiles, COVER / Make cover, live % ring, library pick.
 */
(function () {
  'use strict';

  var root = document.querySelector('[data-gallery]');
  var hidden = document.getElementById('images');
  if (!root || !hidden) return;

  var uploadUrl = root.getAttribute('data-upload') || '';
  var mediaUrl = root.getAttribute('data-media') || '';
  var csrf = root.getAttribute('data-csrf') || '';
  var base = (root.getAttribute('data-base') || '').replace(/\/$/, '');
  var ups = []; // {id, pct, preview}
  var err = '';
  var libOpen = false;
  var libItems = null;
  var libEl = null;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function paths() {
    return (hidden.value || '').split(',').map(function (s) { return s.trim(); }).filter(Boolean);
  }
  function setPaths(arr) {
    hidden.value = arr.slice(0, 10).join(',');
  }
  function urlOf(key) {
    if (!key) return '';
    if (/^https?:\/\//i.test(key)) return key;
    return base + '/' + String(key).replace(/^\/+/, '');
  }

  function ring(pct) {
    var r = 18, c = 2 * Math.PI * r;
    var off = c - (c * Math.min(100, Math.max(0, pct))) / 100;
    var mid = pct >= 100
      ? '<span class="text-[11px] font-bold">…</span>'
      : '<span class="text-[11px] font-bold">' + pct + '%</span>';
    return '<span class="relative grid size-14 place-items-center">' +
      '<svg viewBox="0 0 44 44" class="absolute inset-0 -rotate-90" aria-hidden="true">' +
      '<circle cx="22" cy="22" r="' + r + '" fill="none" stroke="currentColor" stroke-opacity=".12" stroke-width="4"></circle>' +
      '<circle cx="22" cy="22" r="' + r + '" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-dasharray="' + c + '" stroke-dashoffset="' + off + '" style="transition:stroke-dashoffset .2s"></circle>' +
      '</svg>' + mid + '</span>';
  }

  function onLibClick(e) {
    var t = e.target.closest('[data-g-lib-close],[data-g-lib-bg],[data-g-lib-pick]');
    if (!t || !libEl || !libEl.contains(t)) return;
    if (t.hasAttribute('data-g-lib-close') || (t.hasAttribute('data-g-lib-bg') && t === e.target)) {
      libOpen = false;
      paint();
      return;
    }
    if (t.hasAttribute('data-g-lib-pick')) {
      var key = t.getAttribute('data-g-lib-pick');
      var cur = paths();
      if (key && cur.indexOf(key) < 0 && cur.length < 10) setPaths(cur.concat([key]));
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
      libEl.setAttribute('data-g-lib-bg', '');
      document.body.appendChild(libEl);
      libEl.addEventListener('click', onLibClick);
    }
    var body = '';
    if (!libItems) body = '<p class="text-sm text-muted">Loading…</p>';
    else if (!libItems.length) body = '<p class="text-sm text-muted">No photos yet — upload above.</p>';
    else {
      body = '<div class="ashwa-mlib-grid">';
      libItems.forEach(function (it) {
        var key = it.key || it.path;
        body += '<button type="button" data-g-lib-pick="' + esc(key) + '" class="aspect-square overflow-hidden rounded-none border border-border">' +
          '<img src="' + esc(it.url) + '" alt="" class="size-full object-cover"></button>';
      });
      body += '</div>';
    }
    libEl.innerHTML =
      '<div class="ashwa-mlib-panel" data-g-lib-panel>' +
        '<div class="ashwa-mlib-head">' +
          '<div><p class="font-display text-lg font-bold">Media library</p>' +
          '<p class="text-xs text-muted">Choose photos you\'ve uploaded before, or upload new ones.</p></div>' +
          '<button type="button" data-g-lib-close class="grid size-9 shrink-0 place-items-center rounded-full hover:bg-foreground/5" aria-label="Close">✕</button>' +
        '</div>' +
        '<div class="ashwa-mlib-body">' + body + '</div>' +
      '</div>';
    document.body.style.overflow = 'hidden';
  }

  function paint() {
    var value = paths();
    var room = 10 - value.length - ups.length;
    var html = '<div class="mb-2 flex items-center justify-between"><span class="text-[13px] font-semibold">Photos <span class="font-normal text-muted">· ' + value.length + '/10 · first one is the cover</span></span></div>';
    html += '<div class="grid grid-cols-3 gap-2.5 sm:grid-cols-4">';
    value.forEach(function (k, i) {
      html += '<div class="group relative aspect-square overflow-hidden rounded-none border border-border bg-background" data-g-key="' + esc(k) + '">' +
        '<img src="' + esc(urlOf(k)) + '" alt="" class="size-full object-cover">' +
        '<button type="button" data-g-rm="' + esc(k) + '" aria-label="Remove photo" class="absolute top-1.5 right-1.5 grid size-7 place-items-center rounded-full bg-black/60 text-white">✕</button>' +
        (i === 0
          ? '<span class="absolute bottom-1.5 left-1.5 rounded-full bg-black/60 px-2 py-0.5 text-[10px] font-bold text-white">COVER</span>'
          : '<button type="button" data-g-cover="' + esc(k) + '" class="absolute bottom-1.5 left-1.5 rounded-full bg-white/90 px-2 py-0.5 text-[10px] font-bold text-black">Make cover</button>') +
        '</div>';
    });
    ups.forEach(function (u) {
      html += '<div class="relative aspect-square overflow-hidden rounded-none border border-border">' +
        '<img src="' + esc(u.preview) + '" alt="" class="size-full object-cover opacity-40 blur-[1px]">' +
        '<span class="absolute inset-0 grid place-items-center"><span class="flex flex-col items-center gap-1">' + ring(u.pct) + '<span class="text-[10px] font-semibold text-muted">' + (u.pct >= 100 ? 'Processing…' : 'Uploading…') + '</span></span></span></div>';
    });
    if (room > 0) {
      html += '<button type="button" data-g-upload class="grid aspect-square place-items-center rounded-none border-2 border-dashed border-border bg-background text-muted transition hover:border-foreground/40 hover:text-foreground">' +
        '<span class="flex flex-col items-center gap-1 text-xs font-semibold">⬆ Upload</span></button>';
      html += '<button type="button" data-g-lib class="grid aspect-square place-items-center rounded-none border-2 border-dashed border-border bg-background text-muted transition hover:border-foreground/40 hover:text-foreground">' +
        '<span class="flex flex-col items-center gap-1 text-xs font-semibold">🖼 Library</span></button>';
    }
    html += '</div>';
    html += '<input type="file" accept="image/*" multiple hidden data-g-file>';
    if (err) html += '<p class="mt-2 text-xs text-red-500">' + esc(err) + '</p>';
    root.innerHTML = html;
    syncLib();
  }

  function uploadFiles(files) {
    err = '';
    var value = paths();
    var room = 10 - value.length - ups.length;
    var list = Array.prototype.slice.call(files || [], 0, room);
    list.forEach(function (f) {
      var id = Math.random().toString(36).slice(2);
      var preview = URL.createObjectURL(f);
      ups.push({ id: id, pct: 0, preview: preview });
      paint();
      var fd = new FormData();
      fd.append('file', f);
      fd.append('kind', 'product');
      fd.append('_csrf', csrf);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', uploadUrl);
      xhr.upload.onprogress = function (ev) {
        if (!ev.lengthComputable) return;
        var pct = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
        ups = ups.map(function (u) { return u.id === id ? Object.assign({}, u, { pct: pct }) : u; });
        paint();
      };
      xhr.onload = function () {
        try {
          var j = JSON.parse(xhr.responseText || '{}');
          if (!j.ok) throw new Error(j.error || 'Upload failed');
          setPaths(paths().concat([j.path || j.key]));
        } catch (e) {
          err = e.message || 'Upload failed';
        }
        ups = ups.filter(function (u) { return u.id !== id; });
        try { URL.revokeObjectURL(preview); } catch (e2) {}
        paint();
      };
      xhr.onerror = function () {
        err = 'Upload failed';
        ups = ups.filter(function (u) { return u.id !== id; });
        paint();
      };
      xhr.send(fd);
    });
  }

  async function openLib() {
    libOpen = true;
    libItems = null;
    paint();
    try {
      var r = await fetch(mediaUrl + (mediaUrl.indexOf('?') >= 0 ? '&' : '?') + 'kind=product', { credentials: 'same-origin' });
      var j = await r.json();
      libItems = ((j && j.items) || []).filter(function (it) {
        return !String(it.kind || '').includes('video');
      });
    } catch (e) {
      libItems = [];
    }
    paint();
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-g-upload],[data-g-lib],[data-g-rm],[data-g-cover]');
    if (!t || !root.contains(t)) return;
    if (t.hasAttribute('data-g-upload')) {
      var inp = root.querySelector('[data-g-file]');
      if (inp) inp.click();
      return;
    }
    if (t.hasAttribute('data-g-lib')) { openLib(); return; }
    if (t.hasAttribute('data-g-rm')) {
      var rm = t.getAttribute('data-g-rm');
      setPaths(paths().filter(function (p) { return p !== rm; }));
      paint();
      return;
    }
    if (t.hasAttribute('data-g-cover')) {
      var c = t.getAttribute('data-g-cover');
      setPaths([c].concat(paths().filter(function (p) { return p !== c; })));
      paint();
    }
  });

  root.addEventListener('change', function (e) {
    if (e.target && e.target.hasAttribute('data-g-file')) {
      uploadFiles(e.target.files);
      e.target.value = '';
    }
  });

  paint();
})();
