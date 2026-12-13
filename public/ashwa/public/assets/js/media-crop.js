/**
 * Square (1:1) image cropper — used for favicon and any [data-crop="1:1"] picker.
 * Exports a PNG blob via callback; caller uploads it as a new media file.
 */
(function (global) {
  'use strict';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  /**
   * @param {File|Blob|string} source file/blob or image URL
   * @param {{ratio?: string, size?: number, title?: string}} opts
   * @param {(blob: Blob) => void} onDone
   * @param {() => void} [onCancel]
   */
  function ashwaOpenCrop(source, opts, onDone, onCancel) {
    opts = opts || {};
    var outSize = Math.max(64, Math.min(1024, opts.size || 512));
    var title = opts.title || 'Crop to square (1:1)';

    var wrap = document.createElement('div');
    wrap.className = 'fixed inset-0 z-[120] grid place-items-center bg-black/60 p-4';
    wrap.setAttribute('data-ashwa-crop', '1');
    wrap.innerHTML =
      '<div class="w-full max-w-md overflow-hidden rounded-[1.6rem] border border-border bg-background shadow-2xl" role="dialog" aria-modal="true">' +
      '<div class="flex items-center justify-between border-b border-border px-4 py-3">' +
      '<div><p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase">Crop</p>' +
      '<p class="font-display text-lg font-extrabold tracking-tight">' + esc(title) + '</p></div>' +
      '<button type="button" data-crop-cancel class="grid size-9 place-items-center rounded-full hover:bg-foreground/5" aria-label="Cancel">✕</button></div>' +
      '<div class="relative mx-auto mt-4 aspect-square w-[min(100%,320px)] overflow-hidden rounded-2xl bg-[#0b0d12] touch-none" data-crop-stage>' +
      '<canvas data-crop-canvas class="absolute inset-0 size-full"></canvas>' +
      '<div class="pointer-events-none absolute inset-3 rounded-xl ring-2 ring-white/90 shadow-[0_0_0_9999px_rgba(0,0,0,.45)]"></div></div>' +
      '<p class="mt-3 px-4 text-center text-xs text-muted">Drag to reposition · scroll / pinch to zoom · saves a new square image</p>' +
      '<div class="mt-2 px-4"><input type="range" min="100" max="300" value="100" data-crop-zoom class="w-full accent-foreground"></div>' +
      '<div class="mt-4 grid grid-cols-2 gap-2 border-t border-border p-4">' +
      '<button type="button" data-crop-cancel class="rounded-full border border-border px-4 py-2.5 text-sm font-semibold">Cancel</button>' +
      '<button type="button" data-crop-save class="rounded-full bg-foreground px-4 py-2.5 text-sm font-bold text-background">Crop &amp; save</button>' +
      '</div></div>';
    document.body.appendChild(wrap);
    document.body.style.overflow = 'hidden';

    var canvas = wrap.querySelector('[data-crop-canvas]');
    var ctx = canvas.getContext('2d');
    var stage = wrap.querySelector('[data-crop-stage]');
    var zoomEl = wrap.querySelector('[data-crop-zoom]');
    var img = new Image();
    img.crossOrigin = 'anonymous';
    var state = { scale: 1, minScale: 1, ox: 0, oy: 0, dragging: false, lx: 0, ly: 0 };

    function close() {
      wrap.remove();
      document.body.style.overflow = '';
    }

    function layout() {
      var rect = stage.getBoundingClientRect();
      var dpr = Math.min(2, window.devicePixelRatio || 1);
      canvas.width = Math.round(rect.width * dpr);
      canvas.height = Math.round(rect.height * dpr);
      canvas.style.width = rect.width + 'px';
      canvas.style.height = rect.height + 'px';
      draw();
    }

    function draw() {
      var w = canvas.width, h = canvas.height;
      ctx.clearRect(0, 0, w, h);
      if (!img.naturalWidth) return;
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var dw = iw * state.scale, dh = ih * state.scale;
      // Cover the square with the scaled image, then apply pan.
      var base = Math.max(w / iw, h / ih);
      var sw = iw * base * state.scale;
      var sh = ih * base * state.scale;
      var x = (w - sw) / 2 + state.ox;
      var y = (h - sh) / 2 + state.oy;
      ctx.imageSmoothingEnabled = true;
      ctx.imageSmoothingQuality = 'high';
      ctx.drawImage(img, x, y, sw, sh);
      state._draw = { x: x, y: y, sw: sw, sh: sh, w: w, h: h };
    }

    function clampPan() {
      if (!state._draw) return;
      var d = state._draw;
      // Keep square covered: image edges can't leave canvas interior empty.
      var minOx = d.w - d.sw - ((d.w - d.sw) / 2);
      var maxOx = -((d.w - d.sw) / 2);
      // Recompute using base formula instead — simpler clamp after draw:
      var w = canvas.width, h = canvas.height;
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var base = Math.max(w / iw, h / ih);
      var sw = iw * base * state.scale;
      var sh = ih * base * state.scale;
      var minX = w - sw; // when ox is such that right edge aligns
      var maxX = 0;
      // ox is added to centered position: x = (w-sw)/2 + ox
      // require x <= 0 and x+sw >= w  =>  ox between (w-sw)/2*(-1)? 
      var oxMin = (w - sw) / 2 * -1 + (w - sw); // = (w-sw)/2
      // x >= w-sw  => (w-sw)/2 + ox >= w-sw => ox >= (w-sw)/2
      // x <= 0     => (w-sw)/2 + ox <= 0 => ox <= (sw-w)/2
      if (sw >= w) {
        state.ox = Math.min((sw - w) / 2, Math.max((w - sw) / 2, state.ox));
      } else {
        state.ox = 0;
      }
      if (sh >= h) {
        state.oy = Math.min((sh - h) / 2, Math.max((h - sh) / 2, state.oy));
      } else {
        state.oy = 0;
      }
    }

    function onPointerDown(e) {
      state.dragging = true;
      state.lx = e.clientX;
      state.ly = e.clientY;
      stage.setPointerCapture(e.pointerId);
    }
    function onPointerMove(e) {
      if (!state.dragging) return;
      var dpr = canvas.width / stage.getBoundingClientRect().width;
      state.ox += (e.clientX - state.lx) * dpr;
      state.oy += (e.clientY - state.ly) * dpr;
      state.lx = e.clientX;
      state.ly = e.clientY;
      clampPan();
      draw();
      clampPan();
      draw();
    }
    function onPointerUp() {
      state.dragging = false;
    }

    stage.addEventListener('pointerdown', onPointerDown);
    stage.addEventListener('pointermove', onPointerMove);
    stage.addEventListener('pointerup', onPointerUp);
    stage.addEventListener('pointercancel', onPointerUp);
    stage.addEventListener('wheel', function (e) {
      e.preventDefault();
      var next = Number(zoomEl.value) + (e.deltaY > 0 ? -8 : 8);
      zoomEl.value = String(Math.max(100, Math.min(300, next)));
      state.scale = Number(zoomEl.value) / 100;
      clampPan();
      draw();
    }, { passive: false });
    zoomEl.addEventListener('input', function () {
      state.scale = Number(zoomEl.value) / 100;
      clampPan();
      draw();
    });

    wrap.querySelectorAll('[data-crop-cancel]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        close();
        if (onCancel) onCancel();
      });
    });
    wrap.addEventListener('click', function (e) {
      if (e.target === wrap) {
        close();
        if (onCancel) onCancel();
      }
    });

    wrap.querySelector('[data-crop-save]').addEventListener('click', function () {
      if (!img.naturalWidth) return;
      var out = document.createElement('canvas');
      out.width = outSize;
      out.height = outSize;
      var octx = out.getContext('2d');
      var w = canvas.width, h = canvas.height;
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var base = Math.max(w / iw, h / ih);
      var sw = iw * base * state.scale;
      var sh = ih * base * state.scale;
      var x = (w - sw) / 2 + state.ox;
      var y = (h - sh) / 2 + state.oy;
      // Map visible square back to source pixels
      var sx = (-x) / sw * iw;
      var sy = (-y) / sh * ih;
      var sSize = w / sw * iw;
      octx.imageSmoothingEnabled = true;
      octx.imageSmoothingQuality = 'high';
      octx.drawImage(img, sx, sy, sSize, sSize, 0, 0, outSize, outSize);
      out.toBlob(function (blob) {
        if (!blob) return;
        close();
        onDone(blob);
      }, 'image/png', 0.95);
    });

    function startWithUrl(url) {
      img.onload = function () {
        state.scale = 1;
        state.ox = 0;
        state.oy = 0;
        zoomEl.value = '100';
        layout();
      };
      img.onerror = function () {
        close();
        if (onCancel) onCancel();
        alert('Could not load image for cropping.');
      };
      img.src = url;
    }

    if (typeof source === 'string') {
      startWithUrl(source);
    } else if (source instanceof Blob) {
      var obj = URL.createObjectURL(source);
      img.onload = function () {
        URL.revokeObjectURL(obj);
        state.scale = 1;
        state.ox = 0;
        state.oy = 0;
        layout();
      };
      img.onerror = function () {
        URL.revokeObjectURL(obj);
        close();
        if (onCancel) onCancel();
      };
      img.src = obj;
    } else {
      close();
      if (onCancel) onCancel();
    }
  }

  /**
   * Upload a cropped blob through the existing media upload endpoint.
   */
  function ashwaUploadBlob(blob, opts) {
    opts = opts || {};
    var fd = new FormData();
    var name = opts.filename || ('crop-' + Date.now() + '.png');
    fd.append('file', blob, name);
    fd.append('kind', opts.kind || 'logo');
    fd.append('_csrf', opts.csrf || '');
    return fetch(opts.uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j || !j.ok) throw new Error((j && j.error) || 'Upload failed');
        return j;
      });
  }

  global.ashwaOpenCrop = ashwaOpenCrop;
  global.ashwaUploadBlob = ashwaUploadBlob;
})(window);
