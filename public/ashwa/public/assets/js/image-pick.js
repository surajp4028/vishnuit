/**
 * Vishnuit ImagePick + ProgressRing (store/ui.tsx) for seller settings/forms.
 * Mount: <div data-image-pick data-input="logo" data-kind="logo" data-aspect="aspect-square" data-label="Logo" data-value="…" data-upload="…" data-media="…" data-csrf="…" data-base="…" data-crop="1:1"></div>
 * data-crop="1:1" forces a square crop modal; the cropped PNG is uploaded as a new file.
 * Writes to <input type="hidden" name="…" id="…"> matching data-input.
 */
(function () {
  'use strict';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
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

  function urlOf(base, key) {
    if (!key) return '';
    if (/^https?:\/\//i.test(key)) return key;
    return (base || '').replace(/\/$/, '') + '/' + String(key).replace(/^\/+/, '');
  }

  function needsCrop(slot) {
    return String(slot.getAttribute('data-crop') || '') === '1:1';
  }

  function mount(slot) {
    if (slot.getAttribute('data-mounted')) return;
    slot.setAttribute('data-mounted', '1');

    var inputId = slot.getAttribute('data-input') || '';
    var hidden = inputId ? document.getElementById(inputId) : null;
    var kind = slot.getAttribute('data-kind') || 'product';
    var aspect = slot.getAttribute('data-aspect') || 'aspect-square';
    var label = slot.getAttribute('data-label') || 'Image';
    var uploadUrl = slot.getAttribute('data-upload') || '';
    var mediaUrl = slot.getAttribute('data-media') || '';
    var csrf = slot.getAttribute('data-csrf') || '';
    var base = slot.getAttribute('data-base') || '';
    var crop = needsCrop(slot);
    var value = (hidden && hidden.value) || slot.getAttribute('data-value') || '';
    var pct = null;
    var err = '';
    var libOpen = false;
    var libItems = null;
    var libEl = null;

    function setValue(v) {
      value = v || '';
      if (hidden) hidden.value = value;
      slot.setAttribute('data-value', value);
      paint();
    }

    function onLibClick(e) {
      var t = e.target.closest('[data-ip-lib-close],[data-ip-lib-bg],[data-ip-lib-pick]');
      if (!t || !libEl || !libEl.contains(t)) return;
      if (t.hasAttribute('data-ip-lib-close') || (t.hasAttribute('data-ip-lib-bg') && t === e.target)) {
        libOpen = false;
        paint();
        return;
      }
      if (t.hasAttribute('data-ip-lib-pick')) {
        acceptLibraryKey(t.getAttribute('data-ip-lib-pick') || '');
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
        libEl.setAttribute('data-ip-lib-bg', '');
        document.body.appendChild(libEl);
        libEl.addEventListener('click', onLibClick);
      }
      var body = '';
      if (!libItems) body = '<p class="text-sm text-muted">Loading…</p>';
      else if (!libItems.length) body = '<p class="text-sm text-muted">No photos yet — upload above, or run demo seed / open Media to sync uploads.</p>';
      else {
        body = '<div class="ashwa-mlib-grid">';
        libItems.forEach(function (it) {
          var key = it.key || it.path;
          body += '<button type="button" data-ip-lib-pick="' + esc(key) + '" class="aspect-square overflow-hidden rounded-2xl border border-border">' +
            '<img src="' + esc(it.thumb || it.url || urlOf(base, key)) + '" alt="" class="size-full object-cover"></button>';
        });
        body += '</div>';
      }
      libEl.innerHTML =
        '<div class="ashwa-mlib-panel" data-ip-lib-panel>' +
          '<div class="ashwa-mlib-head">' +
            '<div><p class="font-display text-lg font-bold">Media library</p>' +
            (crop ? '<p class="text-xs text-muted">Pick a photo — you&apos;ll crop it to 1:1 next</p>' : '') +
            '</div>' +
            '<button type="button" data-ip-lib-close class="grid size-9 shrink-0 place-items-center rounded-full hover:bg-foreground/5" aria-label="Close">✕</button>' +
          '</div>' +
          '<div class="ashwa-mlib-body">' + body + '</div>' +
        '</div>';
      document.body.style.overflow = 'hidden';
    }

    function paint() {
      var url = urlOf(base, value);
      var html = '<div><span class="mb-1.5 block text-[13px] font-semibold">' + esc(label) + '</span>' +
        '<button type="button" data-ip-tap class="relative grid w-full place-items-center overflow-hidden rounded-2xl border border-dashed border-border bg-background ' + aspect + '">' +
        (url && pct == null ? '<img src="' + esc(url) + '" alt="" class="absolute inset-0 size-full object-contain p-2">' : '') +
        (!url && pct == null ? '<span class="flex flex-col items-center gap-1.5 text-xs text-muted">⬆ Tap to upload' + (crop ? '<span class="text-[10px]">1:1 crop required</span>' : '') + '</span>' : '') +
        (pct != null ? '<span class="absolute inset-0 z-10 grid place-items-center bg-background/80"><span class="flex flex-col items-center gap-1.5">' + ring(pct) + '<span class="text-[11px] font-semibold text-muted">' + (pct >= 100 ? 'Processing…' : 'Uploading…') + '</span></span></span>' : '') +
        '</button>' +
        '<div class="mt-1.5 flex items-center gap-3 text-xs font-medium">' +
        '<button type="button" data-ip-lib class="text-accent">Choose from library</button>' +
        (value ? '<button type="button" data-ip-rm class="text-red-500">Remove</button>' : '') +
        '</div>' +
        '<input type="file" accept="image/*" hidden data-ip-file>' +
        (err ? '<p class="mt-1 text-xs text-red-500">' + esc(err) + '</p>' : '') +
        '</div>';
      slot.innerHTML = html;
      syncLib();
    }

    function uploadBlob(blob, filename) {
      err = '';
      pct = 0;
      paint();
      var fd = new FormData();
      fd.append('file', blob, filename || ('crop-' + Date.now() + '.png'));
      fd.append('kind', kind);
      fd.append('_csrf', csrf);
      var xhr = new XMLHttpRequest();
      xhr.open('POST', uploadUrl);
      xhr.upload.onprogress = function (ev) {
        if (!ev.lengthComputable) return;
        pct = Math.min(99, Math.round((ev.loaded / ev.total) * 100));
        paint();
      };
      xhr.onload = function () {
        try {
          var j = JSON.parse(xhr.responseText || '{}');
          if (!j.ok) throw new Error(j.error || 'Upload failed');
          pct = null;
          setValue(j.path || j.key || '');
        } catch (ex) {
          err = ex.message || 'Upload failed';
          pct = null;
          paint();
        }
      };
      xhr.onerror = function () { err = 'Upload failed'; pct = null; paint(); };
      xhr.send(fd);
    }

    function runCrop(source) {
      if (typeof window.ashwaOpenCrop !== 'function') {
        err = 'Cropper failed to load. Refresh the page.';
        paint();
        return;
      }
      window.ashwaOpenCrop(source, { ratio: '1:1', size: 512, title: label || 'Crop to 1:1' }, function (blob) {
        uploadBlob(blob, 'favicon-crop.png');
      });
    }

    function acceptFile(file) {
      if (!file) return;
      if (crop) {
        runCrop(file);
        return;
      }
      uploadBlob(file, file.name || 'upload.jpg');
    }

    function acceptLibraryKey(key) {
      if (!key) return;
      if (crop) {
        libOpen = false;
        paint();
        runCrop(urlOf(base, key));
        return;
      }
      setValue(key);
      libOpen = false;
      paint();
    }

    function openLibrary() {
      libOpen = true;
      libItems = null;
      paint();
      // Image pickers share the whole image pool (API maps logo/banner/product → all images).
      var q = mediaUrl + (mediaUrl.indexOf('?') >= 0 ? '&' : '?') + 'kind=' + encodeURIComponent(kind || 'product');
      fetch(q, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          var items = (j && j.items) || [];
          libItems = items.filter(function (it) {
            var mime = String(it.mime || '');
            var k = String(it.kind || '');
            if (k.indexOf('video') >= 0 || mime.indexOf('video/') === 0) return false;
            if (k === 'document') return false;
            return true;
          });
          paint();
        })
        .catch(function () { libItems = []; paint(); });
    }

    slot.addEventListener('click', function (e) {
      var t = e.target.closest('[data-ip-tap],[data-ip-lib],[data-ip-rm]');
      if (!t || !slot.contains(t)) return;
      if (t.hasAttribute('data-ip-tap')) {
        var inp = slot.querySelector('[data-ip-file]');
        if (inp) inp.click();
        return;
      }
      if (t.hasAttribute('data-ip-rm')) { setValue(''); return; }
      if (t.hasAttribute('data-ip-lib')) {
        openLibrary();
      }
    });

    slot.addEventListener('change', function (e) {
      if (!e.target || !e.target.hasAttribute('data-ip-file')) return;
      var f = e.target.files && e.target.files[0];
      e.target.value = '';
      if (!f) return;
      err = '';
      acceptFile(f);
    });

    paint();
  }

  function boot() {
    document.querySelectorAll('[data-image-pick]').forEach(mount);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
