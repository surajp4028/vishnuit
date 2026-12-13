/**
 * Premium media editor — custom crop selection, ratio frames, effects.
 * Free = drag/resize selection on full image (no black letterbox).
 * Ratio/frames = cover crop with pan/zoom (image always fills the frame).
 */
(function (global) {
  'use strict';

  var RATIOS = [
    { id: 'free', label: 'Custom', w: 0, h: 0 },
    { id: '1:1', label: '1:1', w: 1, h: 1 },
    { id: '4:5', label: '4:5', w: 4, h: 5 },
    { id: '3:4', label: '3:4', w: 3, h: 4 },
    { id: '4:3', label: '4:3', w: 4, h: 3 },
    { id: '16:9', label: '16:9', w: 16, h: 9 },
    { id: '9:16', label: '9:16', w: 9, h: 16 },
    { id: '2:1', label: '2:1', w: 2, h: 1 },
    { id: 'orig', label: 'Original', w: -1, h: -1 },
  ];

  var FRAMES = [
    { id: 'product', label: 'Product', ratio: '3:4', size: 1600, hint: 'Catalog cover' },
    { id: 'square', label: 'Square', ratio: '1:1', size: 1200, hint: 'Instagram / thumb' },
    { id: 'story', label: 'Story', ratio: '9:16', size: 1080, hint: 'Reels / stories' },
    { id: 'banner', label: 'Banner', ratio: '16:9', size: 2000, hint: 'Home banner' },
    { id: 'wide', label: 'Wide', ratio: '2:1', size: 1800, hint: 'Hero strip' },
    { id: 'portrait', label: 'Portrait', ratio: '4:5', size: 1440, hint: 'Feed post' },
    { id: 'favicon', label: 'Favicon', ratio: '1:1', size: 512, hint: 'Browser icon' },
    { id: 'logo', label: 'Logo', ratio: '1:1', size: 800, hint: 'Store mark' },
  ];

  var FX0 = { brightness: 100, contrast: 100, saturate: 100, warmth: 0, vignette: 0, blur: 0, grayscale: 0, sharpen: 0 };
  var HANDLES = ['nw', 'n', 'ne', 'e', 'se', 's', 'sw', 'w'];

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function clamp(n, a, b) { return Math.max(a, Math.min(b, n)); }

  function ashwaOpenMediaEditor(opts) {
    opts = opts || {};
    if (!opts.url) return;
    var editUrl = opts.editUrl || '';
    var csrf = opts.csrf || '';
    var mediaId = opts.id || 0;
    var kind = opts.kind || 'product';
    var outMime = /png/i.test(opts.mime || '') ? 'image/png' : (/webp/i.test(opts.mime || '') ? 'image/webp' : 'image/jpeg');
    var outExt = outMime === 'image/png' ? 'png' : (outMime === 'image/webp' ? 'webp' : 'jpg');

    var state = {
      tab: 'crop',
      ratio: 'free',
      frame: null,
      exportSize: 1600,
      zoom: 1,
      ox: 0,
      oy: 0,
      rot: 0,
      flipH: 1,
      flipV: 1,
      fx: Object.assign({}, FX0),
      // Custom crop box in image-space normalized 0–1 (relative to unrotated image bounds as drawn in contain mode)
      box: { x: 0.08, y: 0.08, w: 0.84, h: 0.84 },
      drag: null, // { type:'pan'|'box'|'handle', handle?, lx, ly, startBox }
      saving: false,
      imgFit: null, // { x,y,w,h } of image on canvas in contain mode
    };

    var wrap = document.createElement('div');
    wrap.className = 'ame';
    wrap.setAttribute('data-ashwa-media-editor', '1');
    wrap.setAttribute('role', 'dialog');
    wrap.setAttribute('aria-modal', 'true');
    wrap.innerHTML =
      '<header class="ame-head">' +
      '<button type="button" data-me-close class="ame-icon-btn" aria-label="Close">✕</button>' +
      '<div style="min-width:0;flex:1"><p class="ame-kicker">Studio</p>' +
      '<p class="ame-title">' + esc(opts.name || 'Edit image') + '</p></div>' +
      '<div class="ame-tabs" data-me-tabs>' +
      '<button type="button" data-me-tab="crop" class="ame-tab is-on">Crop</button>' +
      '<button type="button" data-me-tab="adjust" class="ame-tab">Adjust</button>' +
      '<button type="button" data-me-tab="effects" class="ame-tab">Effects</button>' +
      '</div></header>' +
      '<div class="ame-body">' +
      '<div class="ame-stage-wrap">' +
      '<div class="ame-stage" data-me-stage>' +
      '<canvas data-me-canvas></canvas>' +
      '<div class="ame-ring" data-me-frame-ring hidden></div>' +
      '<div class="ame-sel" data-me-sel hidden>' +
      '<div class="ame-sel-box" data-me-sel-box></div>' +
      HANDLES.map(function (h) { return '<span class="ame-h ame-h-' + h + '" data-me-h="' + h + '"></span>'; }).join('') +
      '</div></div></div>' +
      '<aside class="ame-side">' +
      '<div class="ame-tabs-m">' +
      '<button type="button" data-me-tab="crop" class="ame-tab is-on">Crop</button>' +
      '<button type="button" data-me-tab="adjust" class="ame-tab">Adjust</button>' +
      '<button type="button" data-me-tab="effects" class="ame-tab">Effects</button></div>' +
      '<div class="ame-panel" data-me-panel></div>' +
      '<div class="ame-foot">' +
      '<p class="ame-hint" data-me-hint>Custom: drag corners to select · Ratios: pan &amp; zoom</p>' +
      '<div class="ame-actions">' +
      '<button type="button" data-me-save-orig class="ame-btn ame-btn-ghost">Save original</button>' +
      '<button type="button" data-me-save-new class="ame-btn ame-btn-solid">Save as new</button>' +
      '</div></div></aside></div>';

    document.body.appendChild(wrap);
    document.body.style.overflow = 'hidden';

    var canvas = wrap.querySelector('[data-me-canvas]');
    var ctx = canvas.getContext('2d');
    var stage = wrap.querySelector('[data-me-stage]');
    var ring = wrap.querySelector('[data-me-frame-ring]');
    var sel = wrap.querySelector('[data-me-sel]');
    var selBox = wrap.querySelector('[data-me-sel-box]');
    var panel = wrap.querySelector('[data-me-panel]');
    var img = new Image();
    img.crossOrigin = 'anonymous';

    function close() { wrap.remove(); document.body.style.overflow = ''; }
    function isFree() { return state.ratio === 'free'; }

    function ratioWH() {
      if (state.ratio === 'free') return null;
      if (state.ratio === 'orig' && img.naturalWidth) return { w: img.naturalWidth, h: img.naturalHeight };
      var r = RATIOS.find(function (x) { return x.id === state.ratio; });
      return r && r.w > 0 ? { w: r.w, h: r.h } : null;
    }

    function setStageAspect() {
      var r = ratioWH();
      if (!r) {
        // Custom: stage matches image so selection is natural
        if (img.naturalWidth) stage.style.aspectRatio = img.naturalWidth + ' / ' + img.naturalHeight;
        else stage.style.aspectRatio = '1';
      } else {
        stage.style.aspectRatio = r.w + ' / ' + r.h;
      }
      layout();
      syncChrome();
    }

    function syncChrome() {
      if (isFree()) {
        ring.hidden = true;
        sel.hidden = false;
        placeSel();
      } else {
        ring.hidden = false;
        sel.hidden = true;
      }
    }

    function layout() {
      var rect = stage.getBoundingClientRect();
      var dpr = Math.min(2, window.devicePixelRatio || 1);
      canvas.width = Math.max(1, Math.round(rect.width * dpr));
      canvas.height = Math.max(1, Math.round(rect.height * dpr));
      canvas.style.width = rect.width + 'px';
      canvas.style.height = rect.height + 'px';
      ensureCoverZoom();
      draw();
      placeSel();
    }

    function filters() {
      return [
        'brightness(' + state.fx.brightness + '%)',
        'contrast(' + state.fx.contrast + '%)',
        'saturate(' + state.fx.saturate + '%)',
        'grayscale(' + state.fx.grayscale + '%)',
        // blur only on export lightly — preview blur creates dark edge artifacts
      ].filter(Boolean).join(' ');
    }

    function drawImageCover(targetCtx, tw, th, panScale) {
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var rot = ((state.rot % 360) + 360) % 360;
      var swap = rot === 90 || rot === 270;
      var sw0 = swap ? ih : iw;
      var sh0 = swap ? iw : ih;
      var base = Math.max(tw / sw0, th / sh0); // COVER — never letterbox
      var zoom = Math.max(state.zoom, 1);
      var sw = sw0 * base * zoom;
      var sh = sh0 * base * zoom;
      var ox = state.ox * (panScale || 1);
      var oy = state.oy * (panScale || 1);
      // Keep fully covering
      if (sw >= tw) ox = clamp(ox, (tw - sw) / 2, (sw - tw) / 2); else ox = 0;
      if (sh >= th) oy = clamp(oy, (th - sh) / 2, (sh - th) / 2); else oy = 0;
      var x = (tw - sw) / 2 + ox;
      var y = (th - sh) / 2 + oy;

      targetCtx.save();
      targetCtx.filter = filters();
      targetCtx.translate(x + sw / 2, y + sh / 2);
      targetCtx.rotate((rot * Math.PI) / 180);
      targetCtx.scale(state.flipH, state.flipV);
      var dw = swap ? sh : sw;
      var dh = swap ? sw : sh;
      targetCtx.drawImage(img, -dw / 2, -dh / 2, dw, dh);
      targetCtx.restore();
      return { x: x, y: y, sw: sw, sh: sh };
    }

    function drawImageContain(targetCtx, tw, th) {
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var rot = ((state.rot % 360) + 360) % 360;
      var swap = rot === 90 || rot === 270;
      var sw0 = swap ? ih : iw;
      var sh0 = swap ? iw : ih;
      var base = Math.min(tw / sw0, th / sh0); // CONTAIN — full image visible for custom crop
      var zoom = Math.max(state.zoom, 1);
      var sw = sw0 * base * zoom;
      var sh = sh0 * base * zoom;
      var x = (tw - sw) / 2 + state.ox;
      var y = (th - sh) / 2 + state.oy;
      // Keep image inside stage
      if (sw <= tw) state.ox = 0, x = (tw - sw) / 2;
      else state.ox = clamp(state.ox, (tw - sw) / 2, (sw - tw) / 2), x = (tw - sw) / 2 + state.ox;
      if (sh <= th) state.oy = 0, y = (th - sh) / 2;
      else state.oy = clamp(state.oy, (th - sh) / 2, (sh - th) / 2), y = (th - sh) / 2 + state.oy;

      targetCtx.save();
      targetCtx.filter = filters();
      targetCtx.translate(x + sw / 2, y + sh / 2);
      targetCtx.rotate((rot * Math.PI) / 180);
      targetCtx.scale(state.flipH, state.flipV);
      var dw = swap ? sh : sw;
      var dh = swap ? sw : sh;
      targetCtx.drawImage(img, -dw / 2, -dh / 2, dw, dh);
      targetCtx.restore();
      state.imgFit = { x: x, y: y, w: sw, h: sh };
      return state.imgFit;
    }

    function applyOverlays(targetCtx, tw, th) {
      if (state.fx.warmth !== 0) {
        targetCtx.save();
        targetCtx.globalCompositeOperation = state.fx.warmth > 0 ? 'soft-light' : 'multiply';
        targetCtx.fillStyle = state.fx.warmth > 0
          ? ('rgba(255,170,80,' + (Math.abs(state.fx.warmth) / 200) + ')')
          : ('rgba(80,140,255,' + (Math.abs(state.fx.warmth) / 220) + ')');
        targetCtx.fillRect(0, 0, tw, th);
        targetCtx.restore();
      }
      if (state.fx.vignette > 0) {
        var g = targetCtx.createRadialGradient(tw / 2, th / 2, Math.min(tw, th) * 0.25, tw / 2, th / 2, Math.max(tw, th) * 0.72);
        g.addColorStop(0, 'rgba(0,0,0,0)');
        g.addColorStop(1, 'rgba(0,0,0,' + (state.fx.vignette / 120) + ')');
        targetCtx.fillStyle = g;
        targetCtx.fillRect(0, 0, tw, th);
      }
    }

    function drawChecker(tw, th) {
      // Soft studio matte — never pure black letterbox bars
      var s = Math.max(14, Math.round(Math.min(tw, th) / 26));
      for (var y = 0; y < th; y += s) {
        for (var x = 0; x < tw; x += s) {
          ctx.fillStyle = ((x / s + y / s) & 1) ? '#232836' : '#1b1f2c';
          ctx.fillRect(x, y, s, s);
        }
      }
    }

    function ensureCoverZoom() {
      if (isFree() || !img.naturalWidth) return;
      // zoom already min 1 with cover base — nothing else
      state.zoom = Math.max(1, state.zoom);
    }

    function clampPan() {
      if (!img.naturalWidth) return;
      var w = canvas.width, h = canvas.height;
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var rot = ((state.rot % 360) + 360) % 360;
      var swap = rot === 90 || rot === 270;
      var sw0 = swap ? ih : iw;
      var sh0 = swap ? iw : ih;
      var base = isFree() ? Math.min(w / sw0, h / sh0) : Math.max(w / sw0, h / sh0);
      var sw = sw0 * base * Math.max(state.zoom, 1);
      var sh = sh0 * base * Math.max(state.zoom, 1);
      if (isFree()) {
        if (sw <= w) state.ox = 0; else state.ox = clamp(state.ox, (w - sw) / 2, (sw - w) / 2);
        if (sh <= h) state.oy = 0; else state.oy = clamp(state.oy, (h - sh) / 2, (sh - h) / 2);
      } else {
        // Cover: never reveal empty edges
        if (sw >= w) state.ox = clamp(state.ox, (w - sw) / 2, (sw - w) / 2); else state.ox = 0;
        if (sh >= h) state.oy = clamp(state.oy, (h - sh) / 2, (sh - h) / 2); else state.oy = 0;
      }
    }

    function draw() {
      var w = canvas.width, h = canvas.height;
      ctx.clearRect(0, 0, w, h);
      if (!img.naturalWidth) return;
      // Checker instead of solid black — no “black tukde”
      drawChecker(w, h);
      if (isFree()) drawImageContain(ctx, w, h);
      else drawImageCover(ctx, w, h, 1);
      applyOverlays(ctx, w, h);

      // Soft veil outside custom selection (not harsh black chunks)
      if (isFree() && state.imgFit) {
        var r = boxToCanvas();
        ctx.save();
        ctx.fillStyle = 'rgba(7,8,12,.32)';
        ctx.beginPath();
        ctx.rect(0, 0, w, h);
        ctx.rect(r.x, r.y, r.w, r.h);
        ctx.fill('evenodd');
        ctx.restore();
      }
    }

    function boxToCanvas() {
      var f = state.imgFit;
      if (!f) return { x: 0, y: 0, w: canvas.width, h: canvas.height };
      return {
        x: f.x + state.box.x * f.w,
        y: f.y + state.box.y * f.h,
        w: state.box.w * f.w,
        h: state.box.h * f.h,
      };
    }

    function placeSel() {
      if (!isFree() || !state.imgFit) return;
      var stageRect = stage.getBoundingClientRect();
      var dpr = canvas.width / Math.max(1, stageRect.width);
      var r = boxToCanvas();
      var css = {
        left: (r.x / dpr) + 'px',
        top: (r.y / dpr) + 'px',
        width: (r.w / dpr) + 'px',
        height: (r.h / dpr) + 'px',
      };
      Object.assign(selBox.style, css);
      HANDLES.forEach(function (h) {
        var el = sel.querySelector('[data-me-h="' + h + '"]');
        if (!el) return;
        var hx = r.x / dpr, hy = r.y / dpr, hw = r.w / dpr, hh = r.h / dpr;
        var px = hx + (h.indexOf('w') >= 0 ? 0 : h.indexOf('e') >= 0 ? hw : hw / 2);
        var py = hy + (h.indexOf('n') >= 0 ? 0 : h.indexOf('s') >= 0 ? hh : hh / 2);
        el.style.left = px + 'px';
        el.style.top = py + 'px';
      });
    }

    function paintTabs() {
      wrap.querySelectorAll('[data-me-tab]').forEach(function (btn) {
        btn.className = 'ame-tab' + (btn.getAttribute('data-me-tab') === state.tab ? ' is-on' : '');
      });
    }

    function slider(key, label, min, max) {
      var v = state.fx[key];
      return '<label class="ame-slider"><div class="ame-slider-row"><span>' + esc(label) + '</span><span>' + v + '</span></div>' +
        '<input type="range" min="' + min + '" max="' + max + '" value="' + v + '" data-me-fx="' + key + '"></label>';
    }

    function paintPanel() {
      var html = '';
      if (state.tab === 'crop') {
        html += '<div><p class="ame-sec-label">Crop mode</p><div class="ame-chips">' + RATIOS.map(function (r) {
          return '<button type="button" data-me-ratio="' + r.id + '" class="ame-chip' + (state.ratio === r.id ? ' is-on' : '') + '">' + r.label + '</button>';
        }).join('') + '</div>' +
          '<p class="ame-hint" style="margin-top:.55rem">' + (isFree()
            ? 'Custom: drag the frame or its corners to choose exactly what to keep.'
            : 'Ratio locked: drag to reframe · scroll to zoom — image always fills the frame.') + '</p></div>';
        html += '<div><p class="ame-sec-label">Predefined frames</p><div class="ame-frames">' + FRAMES.map(function (f) {
          return '<button type="button" data-me-frame="' + f.id + '" class="ame-frame' + (state.frame === f.id ? ' is-on' : '') + '">' +
            '<strong>' + esc(f.label) + '</strong><span>' + esc(f.hint) + ' · ' + f.ratio + '</span></button>';
        }).join('') + '</div></div>';
        html += '<div><p class="ame-sec-label">Transform</p><div class="ame-tools">' +
          '<button type="button" data-me-rot class="ame-tool">Rotate 90°</button>' +
          '<button type="button" data-me-flip="h" class="ame-tool">Flip H</button>' +
          '<button type="button" data-me-flip="v" class="ame-tool">Flip V</button>' +
          '<button type="button" data-me-reset class="ame-tool">Reset all</button></div></div>';
        html += '<label class="ame-slider"><div class="ame-slider-row"><span>Zoom</span><span>' + Math.round(state.zoom * 100) + '%</span></div>' +
          '<input type="range" min="100" max="350" value="' + Math.round(state.zoom * 100) + '" data-me-zoom"></label>';
        html += '<label class="ame-slider"><div class="ame-slider-row"><span>Export long side</span><span>' + state.exportSize + 'px</span></div>' +
          '<input type="range" min="512" max="2400" step="16" value="' + state.exportSize + '" data-me-size"></label>';
      } else if (state.tab === 'adjust') {
        html += slider('brightness', 'Brightness', 50, 150);
        html += slider('contrast', 'Contrast', 50, 150);
        html += slider('saturate', 'Saturation', 0, 200);
        html += slider('warmth', 'Warmth', -50, 50);
        html += '<button type="button" data-me-fx-reset class="ame-tool" style="width:100%">Reset adjust</button>';
      } else {
        html += slider('vignette', 'Vignette', 0, 100);
        html += slider('grayscale', 'B&W', 0, 100);
        html += slider('sharpen', 'Clarity', 0, 100);
        html += '<div><p class="ame-sec-label">Looks</p><div class="ame-chips">' +
          [['clean', 'Clean'], ['warm', 'Warm'], ['cool', 'Cool'], ['moody', 'Moody'], ['fade', 'Fade']].map(function (p) {
            return '<button type="button" data-me-preset="' + p[0] + '" class="ame-chip">' + p[1] + '</button>';
          }).join('') + '</div></div>';
      }
      panel.innerHTML = html;
      paintTabs();
      wrap.querySelector('[data-me-hint]').textContent = isFree()
        ? 'Custom crop: drag box / corners to select'
        : 'Drag to reposition · scroll to zoom';
    }

    function applyPreset(id) {
      state.fx = Object.assign({}, FX0);
      if (id === 'warm') { state.fx.warmth = 28; state.fx.saturate = 115; state.fx.contrast = 105; }
      if (id === 'cool') { state.fx.warmth = -24; state.fx.saturate = 95; state.fx.brightness = 102; }
      if (id === 'moody') { state.fx.contrast = 120; state.fx.vignette = 55; state.fx.saturate = 80; state.fx.brightness = 92; }
      if (id === 'fade') { state.fx.contrast = 85; state.fx.brightness = 110; state.fx.saturate = 70; state.fx.vignette = 20; }
      if (id === 'clean') { state.fx.sharpen = 35; state.fx.contrast = 108; state.fx.saturate = 105; }
      paintPanel(); draw();
    }

    function exportBlob(done) {
      if (!img.naturalWidth) return done(null);
      var long = state.exportSize;
      var outW, outH;

      if (isFree()) {
        // Export only the selected box — map box to source pixels via contain fit
        draw(); // ensure imgFit
        var f = state.imgFit;
        if (!f) return done(null);
        var aspect = (state.box.w * f.w) / Math.max(1, state.box.h * f.h);
        if (aspect >= 1) { outW = long; outH = Math.max(1, Math.round(long / aspect)); }
        else { outH = long; outW = Math.max(1, Math.round(long * aspect)); }

        // Render full stage-sized buffer with contain, then crop the box
        var buf = document.createElement('canvas');
        buf.width = canvas.width; buf.height = canvas.height;
        var bctx = buf.getContext('2d');
        // Transparent / white underlay — never black letterbox in output
        bctx.fillStyle = '#ffffff';
        bctx.fillRect(0, 0, buf.width, buf.height);
        drawImageContain(bctx, buf.width, buf.height);
        applyOverlays(bctx, buf.width, buf.height);
        var r = boxToCanvas();
        var out = document.createElement('canvas');
        out.width = outW; out.height = outH;
        var octx = out.getContext('2d');
        octx.imageSmoothingEnabled = true;
        octx.imageSmoothingQuality = 'high';
        octx.drawImage(buf, r.x, r.y, r.w, r.h, 0, 0, outW, outH);
        out.toBlob(function (blob) { done(blob); }, outMime, outMime === 'image/jpeg' ? 0.92 : 0.95);
        return;
      }

      var rw = ratioWH();
      if (!rw) { outW = long; outH = long; }
      else if (rw.w >= rw.h) { outW = long; outH = Math.max(1, Math.round(long * (rw.h / rw.w))); }
      else { outH = long; outW = Math.max(1, Math.round(long * (rw.w / rw.h))); }

      var out = document.createElement('canvas');
      out.width = outW; out.height = outH;
      var octx = out.getContext('2d');
      octx.imageSmoothingEnabled = true;
      octx.imageSmoothingQuality = 'high';
      // Cover draw into exact output size — no empty black edges
      var scalePan = outW / canvas.width;
      // Temporarily scale pan into export by using drawImageCover with panScale
      drawImageCover(octx, outW, outH, scalePan);
      applyOverlays(octx, outW, outH);
      out.toBlob(function (blob) { done(blob); }, outMime, outMime === 'image/jpeg' ? 0.92 : 0.95);
    }

    function setSaving(on) {
      state.saving = on;
      wrap.querySelectorAll('[data-me-save-orig],[data-me-save-new]').forEach(function (b) { b.disabled = on; });
    }

    function save(mode) {
      if (state.saving) return;
      if (mode === 'replace' && !mediaId) { alert('This file isn’t in the library yet — use Save as new.'); return; }
      if (!editUrl) { alert('Editor save URL missing.'); return; }
      setSaving(true);
      exportBlob(function (blob) {
        if (!blob) { setSaving(false); alert('Could not export image.'); return; }
        var fd = new FormData();
        fd.append('file', blob, (opts.name || 'edit').replace(/\.[^.]+$/, '') + '-edit.' + outExt);
        fd.append('_csrf', csrf);
        fd.append('mode', mode === 'replace' ? 'replace' : 'new');
        fd.append('kind', kind);
        if (mode === 'replace') fd.append('id', String(mediaId));
        fetch(editUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            setSaving(false);
            if (!j || !j.ok) throw new Error((j && j.error) || 'Save failed');
            close();
            if (typeof opts.onSaved === 'function') opts.onSaved(j);
            else location.reload();
          })
          .catch(function (e) { setSaving(false); alert(e.message || 'Save failed'); });
      });
    }

    function hitHandle(clientX, clientY) {
      if (!isFree()) return null;
      var stageRect = stage.getBoundingClientRect();
      var x = clientX - stageRect.left, y = clientY - stageRect.top;
      var el = document.elementFromPoint(clientX, clientY);
      if (el && el.getAttribute && el.getAttribute('data-me-h')) return el.getAttribute('data-me-h');
      // fallback distance check
      var dpr = canvas.width / Math.max(1, stageRect.width);
      var r = boxToCanvas();
      var pts = {
        nw: [r.x, r.y], n: [r.x + r.w / 2, r.y], ne: [r.x + r.w, r.y],
        e: [r.x + r.w, r.y + r.h / 2], se: [r.x + r.w, r.y + r.h], s: [r.x + r.w / 2, r.y + r.h],
        sw: [r.x, r.y + r.h], w: [r.x, r.y + r.h / 2],
      };
      var best = null, bestD = 18 * dpr;
      Object.keys(pts).forEach(function (k) {
        var dx = pts[k][0] / dpr - x, dy = pts[k][1] / dpr - y;
        var d = Math.sqrt(dx * dx + dy * dy);
        if (d < bestD) { bestD = d; best = k; }
      });
      return best;
    }

    function inBox(clientX, clientY) {
      if (!isFree() || !state.imgFit) return false;
      var stageRect = stage.getBoundingClientRect();
      var dpr = canvas.width / Math.max(1, stageRect.width);
      var r = boxToCanvas();
      var x = (clientX - stageRect.left) * dpr;
      var y = (clientY - stageRect.top) * dpr;
      return x >= r.x && x <= r.x + r.w && y >= r.y && y <= r.y + r.h;
    }

    function resizeBox(handle, dx, dy) {
      // dx/dy in normalized image space
      var b = Object.assign({}, state.drag.startBox);
      var min = 0.08;
      if (handle.indexOf('w') >= 0) { var nx = clamp(b.x + dx, 0, b.x + b.w - min); b.w += b.x - nx; b.x = nx; }
      if (handle.indexOf('e') >= 0) { b.w = clamp(b.w + dx, min, 1 - b.x); }
      if (handle.indexOf('n') >= 0) { var ny = clamp(b.y + dy, 0, b.y + b.h - min); b.h += b.y - ny; b.y = ny; }
      if (handle.indexOf('s') >= 0) { b.h = clamp(b.h + dy, min, 1 - b.y); }
      state.box = b;
    }

    // Events
    wrap.querySelector('[data-me-close]').addEventListener('click', close);
    wrap.querySelector('[data-me-save-orig]').addEventListener('click', function () { save('replace'); });
    wrap.querySelector('[data-me-save-new]').addEventListener('click', function () { save('new'); });
    if (!mediaId) wrap.querySelector('[data-me-save-orig]').disabled = true;

    wrap.addEventListener('click', function (e) {
      var t = e.target.closest('[data-me-tab],[data-me-ratio],[data-me-frame],[data-me-rot],[data-me-flip],[data-me-reset],[data-me-fx-reset],[data-me-preset]');
      if (!t) return;
      if (t.hasAttribute('data-me-tab')) { state.tab = t.getAttribute('data-me-tab'); paintPanel(); return; }
      if (t.hasAttribute('data-me-ratio')) {
        state.ratio = t.getAttribute('data-me-ratio');
        state.frame = null;
        state.ox = 0; state.oy = 0; state.zoom = 1;
        if (state.ratio === 'free') state.box = { x: 0.08, y: 0.08, w: 0.84, h: 0.84 };
        setStageAspect(); paintPanel(); return;
      }
      if (t.hasAttribute('data-me-frame')) {
        var fr = FRAMES.find(function (f) { return f.id === t.getAttribute('data-me-frame'); });
        if (!fr) return;
        state.frame = fr.id; state.ratio = fr.ratio; state.exportSize = fr.size;
        state.ox = 0; state.oy = 0; state.zoom = 1;
        setStageAspect(); paintPanel(); return;
      }
      if (t.hasAttribute('data-me-rot')) { state.rot = (state.rot + 90) % 360; clampPan(); draw(); placeSel(); return; }
      if (t.hasAttribute('data-me-flip')) {
        if (t.getAttribute('data-me-flip') === 'h') state.flipH *= -1; else state.flipV *= -1;
        draw(); return;
      }
      if (t.hasAttribute('data-me-reset')) {
        state.zoom = 1; state.ox = 0; state.oy = 0; state.rot = 0; state.flipH = 1; state.flipV = 1;
        state.ratio = 'free'; state.frame = null; state.fx = Object.assign({}, FX0);
        state.box = { x: 0.08, y: 0.08, w: 0.84, h: 0.84 };
        setStageAspect(); paintPanel(); return;
      }
      if (t.hasAttribute('data-me-fx-reset')) { state.fx = Object.assign({}, FX0); paintPanel(); draw(); return; }
      if (t.hasAttribute('data-me-preset')) applyPreset(t.getAttribute('data-me-preset'));
    });

    panel.addEventListener('input', function (e) {
      var t = e.target;
      if (t.hasAttribute('data-me-zoom')) {
        state.zoom = Number(t.value) / 100; clampPan(); draw(); placeSel();
        var lab = t.previousElementSibling && t.previousElementSibling.querySelector('span:last-child');
        if (lab) lab.textContent = Math.round(state.zoom * 100) + '%';
        return;
      }
      if (t.hasAttribute('data-me-size')) {
        state.exportSize = Number(t.value);
        var lab2 = t.previousElementSibling && t.previousElementSibling.querySelector('span:last-child');
        if (lab2) lab2.textContent = state.exportSize + 'px';
        return;
      }
      if (t.hasAttribute('data-me-fx')) {
        state.fx[t.getAttribute('data-me-fx')] = Number(t.value);
        var lab3 = t.previousElementSibling && t.previousElementSibling.querySelector('span:last-child');
        if (lab3) lab3.textContent = String(Number(t.value));
        draw();
      }
    });

    stage.addEventListener('pointerdown', function (e) {
      var handle = hitHandle(e.clientX, e.clientY);
      if (handle) {
        state.drag = { type: 'handle', handle: handle, lx: e.clientX, ly: e.clientY, startBox: Object.assign({}, state.box) };
      } else if (isFree() && inBox(e.clientX, e.clientY)) {
        state.drag = { type: 'box', lx: e.clientX, ly: e.clientY, startBox: Object.assign({}, state.box) };
      } else {
        state.drag = { type: 'pan', lx: e.clientX, ly: e.clientY };
      }
      stage.setPointerCapture(e.pointerId);
    });
    stage.addEventListener('pointermove', function (e) {
      if (!state.drag || !state.imgFit && isFree() && state.drag.type !== 'pan') {
        if (!state.drag) return;
      }
      var dpr = canvas.width / stage.getBoundingClientRect().width;
      var dx = (e.clientX - state.drag.lx) * dpr;
      var dy = (e.clientY - state.drag.ly) * dpr;
      if (state.drag.type === 'pan') {
        state.ox += dx; state.oy += dy;
        state.drag.lx = e.clientX; state.drag.ly = e.clientY;
        clampPan(); draw(); placeSel();
      } else if (state.drag.type === 'box' && state.imgFit) {
        var ndx = dx / state.imgFit.w, ndy = dy / state.imgFit.h;
        state.box = {
          x: clamp(state.drag.startBox.x + ndx, 0, 1 - state.drag.startBox.w),
          y: clamp(state.drag.startBox.y + ndy, 0, 1 - state.drag.startBox.h),
          w: state.drag.startBox.w,
          h: state.drag.startBox.h,
        };
        draw(); placeSel();
      } else if (state.drag.type === 'handle' && state.imgFit) {
        if (state.drag.sx == null) { state.drag.sx = state.drag.lx; state.drag.sy = state.drag.ly; }
        var adx = (e.clientX - state.drag.sx) * dpr / state.imgFit.w;
        var ady = (e.clientY - state.drag.sy) * dpr / state.imgFit.h;
        resizeBox(state.drag.handle, adx, ady);
        draw(); placeSel();
      }
    });
    stage.addEventListener('pointerup', function () { state.drag = null; });
    stage.addEventListener('pointercancel', function () { state.drag = null; });
    stage.addEventListener('wheel', function (e) {
      e.preventDefault();
      state.zoom = clamp(state.zoom + (e.deltaY > 0 ? -0.08 : 0.08), 1, 3.5);
      clampPan(); draw(); placeSel();
      var z = panel.querySelector('[data-me-zoom]');
      if (z) z.value = String(Math.round(state.zoom * 100));
    }, { passive: false });

    window.addEventListener('resize', layout);
    img.onload = function () {
      state.box = { x: 0.08, y: 0.08, w: 0.84, h: 0.84 };
      setStageAspect();
      paintPanel();
    };
    img.onerror = function () { close(); alert('Could not load image.'); };
    img.src = opts.url + (opts.url.indexOf('?') >= 0 ? '&' : '?') + 'me=' + Date.now();
  }

  global.ashwaOpenMediaEditor = ashwaOpenMediaEditor;
})(window);
