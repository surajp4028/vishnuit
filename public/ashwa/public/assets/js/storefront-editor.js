(function () {
  'use strict';

  var root = document.querySelector('[data-storefront-editor]');
  if (!root) return;

  var uploadUrl = root.getAttribute('data-upload') || '';
  var mediaUrl = root.getAttribute('data-media') || '';
  var csrf = root.getAttribute('data-csrf') || '';
  var uploadBase = (root.getAttribute('data-upload-base') || '').replace(/\/$/, '');
  var address = root.getAttribute('data-address') || '';
  var handle = root.getAttribute('data-handle') || '';
  var previewUrl = root.getAttribute('data-preview') || '';
  var previewFrame = root.querySelector('[data-store-preview]');
  var previewReload = root.querySelector('[data-preview-reload]');

  var initial = {};
  try {
    initial = JSON.parse(root.getAttribute('data-initial') || '{}');
  } catch (e) {
    initial = {};
  }

  var TAB_KEYS = ['banners', 'offers', 'popup', 'reviews', 'design', 'about', 'more'];
  var openBanner = null;
  var openReview = null;
  var currentTab = 'banners';

  var state = clone(initial);
  if (!state.bar) state.bar = { on: false, items: [] };
  if (!state.marquee) state.marquee = { on: true, items: [] };
  if (!state.marquee.items) state.marquee.items = [];
  if (!state.highlights) state.highlights = [];
  while (state.highlights.length < 4) {
    state.highlights.push({ icon: 'badge', title: '', sub: '', on: false });
  }
  if (!state.banners) state.banners = [];
  if (!state.about) state.about = { images: [], heading: '', home: true };
  if (!state.about.images) state.about.images = [];
  if (!state.reviews) state.reviews = { on: false, items: [] };
  if (!state.reviews.items) state.reviews.items = [];
  if (!state.closed) state.closed = { on: false, message: '' };
  if (!state.map) state.map = { on: false, query: '', zoom: 15 };
  if (!state.pixels) state.pixels = { meta: '', ga: '' };
  if (!state.wa) state.wa = { on: true, number: '' };

  var mediaModal = null;

  function clone(o) {
    return JSON.parse(JSON.stringify(o));
  }

  function imgUrl(key) {
    if (!key) return '';
    if (/^https?:\/\//i.test(key)) return key;
    return uploadBase + '/' + String(key).replace(/^\/+/, '');
  }

  function uid(prefix) {
    return prefix + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
  }

  function getPath(obj, path) {
    return path.split('.').reduce(function (o, k) {
      return o != null ? o[k] : undefined;
    }, obj);
  }

  function setPath(obj, path, val) {
    var parts = path.split('.');
    var o = obj;
    for (var i = 0; i < parts.length - 1; i++) {
      var k = parts[i];
      if (o[k] == null || typeof o[k] !== 'object') o[k] = {};
      o = o[k];
    }
    o[parts[parts.length - 1]] = val;
  }

  function pickTab(t) {
    if (TAB_KEYS.indexOf(t) < 0) return;
    currentTab = t;
    try {
      localStorage.setItem('vit-storefront-tab', t);
    } catch (e) {}
    renderTabs();
    renderPanels();
    var tabField = root.querySelector('[data-tab-field]');
    if (tabField) tabField.value = t;
  }

  function initTab() {
    var fromServer = root.getAttribute('data-tab') || '';
    if (fromServer && TAB_KEYS.indexOf(fromServer) >= 0) {
      pickTab(fromServer);
      return;
    }
    try {
      var stored = localStorage.getItem('vit-storefront-tab');
      if (stored && TAB_KEYS.indexOf(stored) >= 0) pickTab(stored);
      else pickTab('banners');
    } catch (e) {
      pickTab('banners');
    }
  }

  function renderTabs() {
    var bannerN = (state.banners || []).length;
    var reviewN = (state.reviews.items || []).length;
    root.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
      var k = btn.getAttribute('data-tab-btn');
      var on = k === currentTab;
      btn.className =
        'inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[13px] font-semibold transition ' +
        (on ? 'bg-foreground text-background' : 'text-muted hover:bg-foreground/5 hover:text-foreground');
      var count = btn.querySelector('[data-tab-count]');
      if (count) {
        var popupN = typeof window.ashwaPopupCount === 'function' ? window.ashwaPopupCount() : ((state.popups || []).length);
        var n = k === 'banners' ? bannerN : k === 'reviews' ? reviewN : k === 'popup' ? popupN : 0;
        if (n > 0) {
          count.textContent = String(n);
          count.className =
            'rounded-full px-1.5 text-[10px] ' + (on ? 'bg-background/20' : 'bg-foreground/10');
          count.classList.remove('hidden');
        } else {
          count.classList.add('hidden');
        }
      }
      if (on) {
        try {
          btn.scrollIntoView({ block: 'nearest', inline: 'nearest' });
        } catch (e) {}
      }
    });
  }

  function renderPanels() {
    root.querySelectorAll('[data-panel]').forEach(function (p) {
      var show = p.getAttribute('data-panel') === currentTab;
      p.classList.toggle('hidden', !show);
    });
  }

  function renderLooks() {
    root.querySelectorAll('[data-look]').forEach(function (btn) {
      var k = btn.getAttribute('data-look');
      var sel = state.look === k;
      btn.className =
        'relative rounded-2xl border-2 p-3 text-left transition ' +
        (sel ? 'border-foreground' : 'border-border hover:border-foreground/30');
      var check = btn.querySelector('[data-look-check]');
      if (check) check.classList.toggle('hidden', !sel);
      if (check) check.classList.toggle('grid', sel);
    });
  }

  function bindFields() {
    root.querySelectorAll('[data-f]').forEach(function (el) {
      var path = el.getAttribute('data-f');
      if (path === 'store_open') {
        el.checked = !state.closed.on;
        el.addEventListener('change', function () {
          state.closed.on = !el.checked;
          renderClosed();
        });
        return;
      }
      var val = getPath(state, path);
      if (el.type === 'checkbox') {
        el.checked = !!val;
        el.addEventListener('change', function () {
          setPath(state, path, el.checked);
          syncDerived(path);
        });
      } else if (el.type === 'range') {
        el.value = val != null ? String(val) : el.value;
        el.addEventListener('input', function () {
          var n = Number(el.value);
          setPath(state, path, isNaN(n) ? el.value : n);
          syncDerived(path);
        });
      } else {
        el.value = val != null ? val : '';
        el.addEventListener('input', function () {
          setPath(state, path, el.value);
          syncDerived(path);
        });
      }
    });
  }

  function syncDerived(path) {
    if (path === 'story') state.story = root.querySelector('[data-f="story"]')?.value || '';
    if (path && path.indexOf('interval') >= 0) renderInterval();
    if (path && path.indexOf('map.') === 0) renderMap();
    if (path === 'bar.on' || (path && path.indexOf('bar') === 0)) renderBar();
    if (path === 'marquee.on') renderMarquee();
    if (path === 'wa.on' || path === 'wa.number') renderWa();
    if (path === 'closed.on' || path === 'closed.message') renderClosed();
    if (path === 'reviews.on') renderReviews();
    if (path === 'about.home') renderAboutHome();
    renderTabs();
  }

  function renderInterval() {
    var wrap = root.querySelector('[data-interval-wrap]');
    var label = root.querySelector('[data-interval-label]');
    var n = state.banners.length;
    if (wrap) wrap.classList.toggle('hidden', n <= 1);
    if (label) label.textContent = String(state.interval || 5);
  }

  function renderWa() {
    var sub = root.querySelector('[data-wa-sub]');
    var fields = root.querySelector('[data-wa-fields]');
    var on = state.wa.on !== false;
    if (sub) sub.textContent = on ? 'Shoppers can message you from any page' : 'Hidden on your store';
    if (fields) fields.classList.toggle('hidden', !on);
  }

  function renderClosed() {
    var label = root.querySelector('[data-closed-label]');
    var sub = root.querySelector('[data-closed-sub]');
    var msg = root.querySelector('[data-f="closed.message"]');
    if (label) label.textContent = state.closed.on ? 'Store is CLOSED' : 'Store is open for orders';
    if (sub)
      sub.textContent = state.closed.on
        ? 'A notice shows on every page and checkout is paused'
        : 'Shoppers can place orders';
    if (msg) msg.classList.toggle('hidden', !state.closed.on);
  }

  function renderAboutHome() {
    var sub = root.querySelector('[data-about-home-sub]');
    if (sub)
      sub.textContent =
        state.about.home !== false
          ? 'On — shoppers see it near the bottom of your home page'
          : 'Off — it stays only on your About page';
  }

  function renderReviewsSub() {
    var sub = root.querySelector('[data-reviews-sub]');
    if (!sub) return;
    if (!state.reviews.on) sub.textContent = 'Off — the section is hidden from shoppers';
    else
      sub.textContent =
        (state.reviews.items || []).filter(function (t) {
          return t.on;
        }).length + ' visible on your home page';
  }

  function renderBar() {
    var sub = root.querySelector('[data-bar-sub]');
    if (sub) sub.textContent = state.bar.on ? 'Visible on every page' : 'Hidden';
    var host = root.querySelector('[data-bar-items]');
    if (!host) return;
    host.innerHTML = '';
    var inputCls =
      'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';
    state.bar.items.forEach(function (t, i) {
      var row = document.createElement('div');
      row.className = 'flex gap-2';
      var inp = document.createElement('input');
      inp.className = inputCls;
      inp.maxLength = 120;
      inp.value = t;
      inp.placeholder = ['Free delivery on orders above ₹999', 'Use code FIRST10 for 10% off', 'COD available across India'][i % 3];
      inp.addEventListener('input', function () {
        state.bar.items[i] = inp.value;
      });
      var rm = document.createElement('button');
      rm.type = 'button';
      rm.setAttribute('aria-label', 'Remove message');
      rm.className = 'grid size-12 shrink-0 place-items-center rounded-2xl text-red-500 hover:bg-red-500/10';
      rm.innerHTML =
        '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></svg>';
      rm.addEventListener('click', function () {
        state.bar.items.splice(i, 1);
        renderBar();
      });
      row.appendChild(inp);
      row.appendChild(rm);
      host.appendChild(row);
    });
  }

  function renderMarquee() {
    var sub = root.querySelector('[data-marquee-sub]');
    if (sub) sub.textContent = state.marquee.on ? 'Visible under the home banner' : 'Hidden';
    var host = root.querySelector('[data-marquee-items]');
    if (!host) return;
    host.innerHTML = '';
    var inputCls =
      'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';
    state.marquee.items.forEach(function (t, i) {
      var row = document.createElement('div');
      row.className = 'flex gap-2';
      var inp = document.createElement('input');
      inp.className = inputCls;
      inp.maxLength = 80;
      inp.value = t;
      inp.placeholder = 'e.g. Free delivery on orders above ₹999';
      inp.addEventListener('input', function () {
        state.marquee.items[i] = inp.value;
      });
      var rm = document.createElement('button');
      rm.type = 'button';
      rm.setAttribute('aria-label', 'Remove line');
      rm.className = 'grid size-12 shrink-0 place-items-center rounded-2xl text-red-500 hover:bg-red-500/10';
      rm.textContent = '×';
      rm.addEventListener('click', function () {
        state.marquee.items.splice(i, 1);
        renderMarquee();
      });
      row.appendChild(inp);
      row.appendChild(rm);
      host.appendChild(row);
    });
  }

  function renderHighlights() {
    root.querySelectorAll('[data-hl]').forEach(function (card) {
      var i = Number(card.getAttribute('data-hl'));
      var h = state.highlights[i] || { icon: 'badge', title: '', sub: '', on: false };
      card.classList.toggle('opacity-60', !h.on);
      var vis = card.querySelector('[data-hl-vis]');
      if (vis) {
        vis.textContent = h.on ? 'Visible' : 'Hidden';
        vis.className =
          'rounded-full px-3 py-1 text-xs font-bold ' +
          (h.on ? 'bg-emerald-500/10 text-emerald-600' : 'bg-foreground/5 text-muted');
        vis.onclick = function () {
          h.on = !h.on;
          state.highlights[i] = h;
          renderHighlights();
        };
      }
      card.querySelectorAll('[data-hl-icon]').forEach(function (btn) {
        var k = btn.getAttribute('data-hl-icon');
        var sel = h.icon === k;
        btn.className =
          'grid size-8 place-items-center rounded-lg border ' +
          (sel ? 'border-foreground bg-foreground text-background' : 'border-border text-muted');
        btn.onclick = function () {
          h.icon = k;
          state.highlights[i] = h;
          renderHighlights();
        };
      });
      var ti = card.querySelector('[data-hl-title]');
      var su = card.querySelector('[data-hl-sub]');
      if (ti) {
        ti.value = h.title || '';
        ti.oninput = function () {
          h.title = ti.value;
          state.highlights[i] = h;
        };
      }
      if (su) {
        su.value = h.sub || '';
        su.oninput = function () {
          h.sub = su.value;
          state.highlights[i] = h;
        };
      }
    });
  }

  function chevronSvg(open) {
    return (
      '<svg class="size-4 transition' +
      (open ? ' rotate-180' : '') +
      '" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>'
    );
  }

  function renderBanners() {
    var host = root.querySelector('[data-banners]');
    if (!host) return;
    host.querySelectorAll('[data-image-pick]').forEach(function (s) {
      s.removeAttribute('data-mounted');
    });
    host.innerHTML = '';
    var inputCls =
      'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';
    state.banners.forEach(function (b, i) {
      var open = openBanner === b.id;
      var wrap = document.createElement('div');
      wrap.className =
        'rounded-2xl border transition ' + (open ? 'border-foreground/30 shadow-sm' : 'border-border');
      var row = document.createElement('div');
      row.className = 'flex items-center gap-3 p-2 sm:p-2.5';
      var headBtn = document.createElement('button');
      headBtn.type = 'button';
      headBtn.className = 'flex min-w-0 flex-1 items-center gap-3 text-left';
      headBtn.innerHTML =
        bannerThumb(b) +
        '<span class="min-w-0"><span class="block text-[10.5px] font-bold tracking-[2px] text-muted">SLIDE ' +
        (i + 1) +
        '</span><span class="block truncate text-sm font-semibold">' +
        (b.title ? escapeHtml(b.title) : '<span class="font-normal text-muted">No heading</span>') +
        '</span><span class="block truncate text-xs text-muted">' +
        (b.cta ? escapeHtml(b.cta) + ' → ' + escapeHtml(b.link || 'Shop') : 'No button') +
        '</span></span>';
      headBtn.addEventListener('click', function () {
        openBanner = open ? null : b.id;
        renderBanners();
      });
      row.appendChild(headBtn);
      var actions = document.createElement('div');
      actions.className = 'flex shrink-0 items-center';
      var up = mkIconBtn('Move up', i === 0, 'hidden size-8 place-items-center rounded-full hover:bg-foreground/5 disabled:opacity-25 sm:grid');
      up.innerHTML =
        '<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m18 15-6-6-6 6"/></svg>';
      up.addEventListener('click', function () {
        moveBanner(i, -1);
      });
      var dn = mkIconBtn('Move down', i === state.banners.length - 1, 'hidden size-8 place-items-center rounded-full hover:bg-foreground/5 disabled:opacity-25 sm:grid');
      dn.innerHTML =
        '<svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>';
      dn.addEventListener('click', function () {
        moveBanner(i, 1);
      });
      var chev = mkIconBtn(open ? 'Close' : 'Edit slide', false, 'grid size-8 place-items-center rounded-full hover:bg-foreground/5');
      chev.innerHTML = chevronSvg(open);
      chev.addEventListener('click', function () {
        openBanner = open ? null : b.id;
        renderBanners();
      });
      actions.appendChild(up);
      actions.appendChild(dn);
      actions.appendChild(chev);
      row.appendChild(actions);
      wrap.appendChild(row);
      if (open) {
        var body = document.createElement('div');
        body.className = 'space-y-3 border-t border-border p-3 sm:p-4';
        body.appendChild(bannerMediaControls(b, function (key, media) {
          b.key = key;
          b.media = media;
          renderBanners();
        }));
        var grid = document.createElement('div');
        grid.className = 'grid gap-3 sm:grid-cols-2';
        [['title', 'Heading (optional)'], ['subtitle', 'Sub-heading (optional)'], ['cta', 'Button text e.g. Shop now'], ['link', 'Link e.g. /shop']].forEach(function (pair) {
          var inp = document.createElement('input');
          inp.className = inputCls;
          inp.value = b[pair[0]] || '';
          inp.placeholder = pair[0] === 'link' ? 'Link e.g. /shop' : pair[1];
          inp.addEventListener('input', function () {
            b[pair[0]] = inp.value;
          });
          grid.appendChild(inp);
        });
        body.appendChild(grid);
        var footer = document.createElement('div');
        footer.className = 'flex flex-wrap items-center gap-2 pt-1';
        var del = document.createElement('button');
        del.type = 'button';
        del.className =
          'ml-auto inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-500/10';
        del.textContent = 'Delete slide';
        del.addEventListener('click', function () {
          if (confirm('Delete slide ' + (i + 1) + '?')) {
            state.banners = state.banners.filter(function (x) {
              return x.id !== b.id;
            });
            openBanner = null;
            renderBanners();
            renderInterval();
            renderTabs();
          }
        });
        footer.appendChild(del);
        body.appendChild(footer);
        wrap.appendChild(body);
      }
      host.appendChild(wrap);
    });
    mountNewBanner();
    mountImagePicks();
    renderInterval();
  }

  function bannerIsVideo(b) {
    var key = String((b && b.key) || '');
    if (b && b.media === 'video') return true;
    return /\.(mp4|webm|mov|m4v|ogv)(\?|#|$)/i.test(key) || /youtube\.com|youtu\.be|vimeo\.com/i.test(key) || /\/video\//.test(key);
  }

  function bannerMediaOf(key, fileType) {
    if (fileType && String(fileType).indexOf('video/') === 0) return 'video';
    return bannerIsVideo({ key: key }) ? 'video' : 'image';
  }

  function bannerThumb(b) {
    var src = imgUrl(b.key);
    if (bannerIsVideo(b) && !/youtube\.com|youtu\.be|vimeo\.com/i.test(String(b.key || ''))) {
      return '<video src="' + escapeHtml(src) + '" muted playsinline class="aspect-[21/9] w-24 shrink-0 rounded-lg bg-black object-cover sm:w-32"></video>';
    }
    if (bannerIsVideo(b)) {
      return '<span class="grid aspect-[21/9] w-24 shrink-0 place-items-center rounded-lg bg-black text-[10px] font-bold tracking-wide text-white sm:w-32">VIDEO</span>';
    }
    return '<img src="' + escapeHtml(src) + '" alt="" class="aspect-[21/9] w-24 shrink-0 rounded-lg bg-foreground/5 object-cover sm:w-32" />';
  }

  function uploadBannerFile(file, done, fail) {
    var fd = new FormData();
    fd.append('file', file);
    fd.append('kind', file.type.indexOf('video/') === 0 ? 'video' : 'banner');
    fd.append('_csrf', csrf);
    fetch(uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        if (!j.ok) throw new Error(j.error || 'Upload failed');
        done(j.key || j.path, bannerMediaOf(j.key || j.path, file.type));
      })
      .catch(function (e) { fail(e.message || 'Upload failed'); });
  }

  function bannerMediaControls(b, onSet) {
    var box = document.createElement('div');
    box.className = 'space-y-2';
    var preview = document.createElement('div');
    preview.className = 'overflow-hidden rounded-2xl border border-border bg-foreground/[.04]';
    preview.innerHTML = bannerIsVideo(b) && !/youtube|youtu\.be|vimeo/i.test(String(b.key || ''))
      ? '<video src="' + escapeHtml(imgUrl(b.key)) + '" muted playsinline controls class="aspect-[21/9] w-full bg-black object-cover"></video>'
      : bannerIsVideo(b)
        ? '<p class="px-4 py-8 text-center text-sm text-muted">Video link · ' + escapeHtml(String(b.key || '')) + '</p>'
        : b.key
          ? '<img src="' + escapeHtml(imgUrl(b.key)) + '" alt="" class="aspect-[21/9] w-full object-cover" />'
          : '<div class="grid aspect-[21/9] w-full place-items-center text-sm text-muted">No image yet — upload or pick one below</div>';
    box.appendChild(preview);

    var row = document.createElement('div');
    row.className = 'flex flex-wrap items-center gap-2';
    var file = document.createElement('input');
    file.type = 'file';
    file.accept = 'image/*,video/mp4,video/webm,video/quicktime';
    file.hidden = true;
    var up = document.createElement('button');
    up.type = 'button';
    up.className = 'rounded-full border border-border px-3 py-1.5 text-xs font-semibold';
    up.textContent = 'Upload photo or video';
    up.addEventListener('click', function () { file.click(); });
    file.addEventListener('change', function () {
      var f = file.files && file.files[0];
      file.value = '';
      if (!f) return;
      up.textContent = 'Uploading…';
      uploadBannerFile(f, function (key, media) { onSet(key, media); }, function (msg) {
        up.textContent = 'Upload photo or video';
        alert(msg);
      });
    });
    var lib = document.createElement('button');
    lib.type = 'button';
    lib.className = 'rounded-full border border-border px-3 py-1.5 text-xs font-semibold';
    lib.textContent = 'Choose from library';
    lib.addEventListener('click', function () {
      openMedia('banner-media', false, function (keys) {
        var key = keys && keys[0];
        if (!key) return;
        onSet(key, bannerMediaOf(key));
      });
    });
    row.appendChild(up);
    row.appendChild(lib);
    row.appendChild(file);
    box.appendChild(row);

    var linkRow = document.createElement('div');
    linkRow.className = 'flex gap-2';
    var link = document.createElement('input');
    link.className = 'w-full rounded-2xl border border-border bg-background px-4 py-2.5 text-[14px] outline-none';
    link.placeholder = 'Or paste an image or video link';
    link.value = /^https?:\/\//i.test(String(b.key || '')) ? b.key : '';
    var use = document.createElement('button');
    use.type = 'button';
    use.className = 'shrink-0 rounded-full bg-foreground px-3 py-1.5 text-xs font-semibold text-background';
    use.textContent = 'Use link';
    use.addEventListener('click', function () {
      var v = (link.value || '').trim();
      if (!/^https?:\/\/\S+/i.test(v)) {
        alert('Paste a link that starts with http:// or https://');
        return;
      }
      onSet(v, bannerMediaOf(v));
    });
    linkRow.appendChild(link);
    linkRow.appendChild(use);
    box.appendChild(linkRow);
    return box;
  }

  function mountNewBanner() {
    var host = root.querySelector('[data-new-banner]');
    if (!host || state.banners.length >= 10) {
      if (host) host.innerHTML = state.banners.length >= 10 ? '<p class="text-center text-xs text-muted">10 slides is the maximum.</p>' : '';
      return;
    }
    host.innerHTML = '';
    var label = document.createElement('p');
    label.className = 'mb-2 text-[13px] font-semibold';
    label.textContent = 'Add a slide';
    host.appendChild(label);
    host.appendChild(bannerMediaControls({ key: '', media: 'image' }, function (key, media) {
      if (!key || state.banners.length >= 10) return;
      var idb = uid('b');
      state.banners.push({ id: idb, key: key, media: media, title: '', subtitle: '', cta: 'Shop now', link: '' });
      openBanner = idb;
      renderBanners();
      renderTabs();
    }));
  }

  function mkIconBtn(label, disabled, cls) {
    var b = document.createElement('button');
    b.type = 'button';
    b.setAttribute('aria-label', label);
    b.className = cls;
    b.disabled = !!disabled;
    return b;
  }

  function moveBanner(i, d) {
    var j = i + d;
    if (j < 0 || j >= state.banners.length) return;
    var b = state.banners.slice();
    var t = b[i];
    b[i] = b[j];
    b[j] = t;
    state.banners = b;
    renderBanners();
  }

  function renderReviews() {
    var host = root.querySelector('[data-reviews]');
    if (!host) return;
    host.innerHTML = '';
    renderReviewsSub();
    var inputCls =
      'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';
    state.reviews.items.forEach(function (t, i) {
      var open = openReview === t.id;
      var wrap = document.createElement('div');
      wrap.className =
        'rounded-2xl border transition ' +
        (open ? 'border-foreground/30 shadow-sm' : 'border-border') +
        (!t.on && !open ? ' opacity-60' : '');
      var row = document.createElement('div');
      row.className = 'flex items-center gap-3 p-2.5 sm:p-3';
      var initials = (t.name || '?')
        .split(/\s+/)
        .map(function (w) {
          return w[0] || '';
        })
        .slice(0, 2)
        .join('')
        .toUpperCase();
      var head = document.createElement('button');
      head.type = 'button';
      head.className = 'flex min-w-0 flex-1 items-center gap-3 text-left';
      head.innerHTML =
        '<span class="grid size-10 shrink-0 place-items-center rounded-full bg-foreground text-[12px] font-bold text-background">' +
        escapeHtml(initials) +
        '</span><span class="min-w-0"><span class="block truncate text-sm font-semibold">' +
        (t.name ? escapeHtml(t.name) : '<span class="font-normal text-muted">Review ' + (i + 1) + '</span>') +
        (t.place ? '<span class="font-normal text-muted"> · ' + escapeHtml(t.place) + '</span>' : '') +
        '</span><span class="block truncate text-xs text-muted">' +
        escapeHtml(t.text || 'No text yet') +
        '</span></span>';
      head.addEventListener('click', function () {
        openReview = open ? null : t.id;
        renderReviews();
      });
      var vis = document.createElement('button');
      vis.type = 'button';
      vis.className =
        'shrink-0 rounded-full px-2.5 py-1 text-[11px] font-bold ' +
        (t.on ? 'bg-emerald-500/10 text-emerald-600' : 'bg-foreground/5 text-muted');
      vis.textContent = t.on ? 'Visible' : 'Hidden';
      vis.addEventListener('click', function () {
        t.on = !t.on;
        renderReviews();
      });
      var chev = mkIconBtn(open ? 'Close' : 'Edit review', false, 'grid size-8 shrink-0 place-items-center rounded-full hover:bg-foreground/5');
      chev.innerHTML = chevronSvg(open);
      chev.addEventListener('click', function () {
        openReview = open ? null : t.id;
        renderReviews();
      });
      row.appendChild(head);
      row.appendChild(vis);
      row.appendChild(chev);
      wrap.appendChild(row);
      if (open) {
        var body = document.createElement('div');
        body.className = 'space-y-3 border-t border-border p-3 sm:p-4';
        var grid = document.createElement('div');
        grid.className = 'grid gap-3 sm:grid-cols-2';
        [['name', 'Customer name'], ['place', 'City (optional)']].forEach(function (pair) {
          var inp = document.createElement('input');
          inp.className = inputCls;
          inp.value = t[pair[0]] || '';
          inp.placeholder = pair[1];
          inp.addEventListener('input', function () {
            t[pair[0]] = inp.value;
          });
          grid.appendChild(inp);
        });
        body.appendChild(grid);
        var ta = document.createElement('textarea');
        ta.className = inputCls + ' resize-y text-sm';
        ta.rows = 3;
        ta.placeholder = 'What did they say?';
        ta.value = t.text || '';
        ta.addEventListener('input', function () {
          t.text = ta.value;
        });
        body.appendChild(ta);
        var foot = document.createElement('div');
        foot.className = 'flex flex-wrap items-center gap-2';
        var starRow = document.createElement('span');
        starRow.className = 'flex items-center';
        foot.appendChild(starRow);
        for (var n = 1; n <= 5; n++) {
          (function (rating) {
            var sb = document.createElement('button');
            sb.type = 'button';
            sb.setAttribute('aria-label', rating + ' stars');
            sb.className = 'p-1';
            sb.innerHTML =
              '<svg class="size-5 ' +
              (rating <= (t.rating || 5) ? 'fill-amber-400 text-amber-400' : 'text-foreground/20') +
              '" viewBox="0 0 24 24" stroke="currentColor" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87L18.18 22 12 18.27 5.82 22 7 14.14l-5-4.87 6.91-1.01z"/></svg>';
            sb.addEventListener('click', function () {
              t.rating = rating;
              renderReviews();
            });
            starRow.appendChild(sb);
          })(n);
        }
        var del = document.createElement('button');
        del.type = 'button';
        del.className =
          'ml-auto inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-500/10';
        del.textContent = 'Delete';
        del.addEventListener('click', function () {
          if (confirm('Delete this review?')) {
            state.reviews.items = state.reviews.items.filter(function (x) {
              return x.id !== t.id;
            });
            openReview = null;
            renderReviews();
            renderTabs();
          }
        });
        foot.appendChild(del);
        body.appendChild(foot);
        wrap.appendChild(body);
      }
      host.appendChild(wrap);
    });
  }

  function escapeHtml(s) {
    return String(s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/"/g, '&quot;');
  }

  function imagePickBinding(id) {
    if (id === 'favicon') return { get: function () { return state.favicon; }, set: function (k) { state.favicon = k; } };
    if (id === 'share_image') return { get: function () { return state.share_image; }, set: function (k) { state.share_image = k; } };
    if (id === 'about0') return { get: function () { return state.about.images[0] || null; }, set: setAboutImage(0) };
    if (id === 'about1') return { get: function () { return state.about.images[1] || null; }, set: setAboutImage(1) };
    if (id === 'new-banner')
      return {
        get: function () {
          return null;
        },
        set: function (k) {
          if (!k || state.banners.length >= 10) return;
          var idb = uid('b');
          state.banners.push({ id: idb, key: k, title: '', subtitle: '', cta: 'Shop now', link: '' });
          openBanner = idb;
          renderBanners();
          renderTabs();
        },
      };
    if (id.indexOf('banner-') === 0) {
      var bid = id.slice(7);
      return {
        get: function () {
          var b = state.banners.find(function (x) {
            return x.id === bid;
          });
          return b ? b.key : null;
        },
        set: function (k) {
          state.banners.forEach(function (b) {
            if (b.id === bid && k) b.key = k;
          });
          renderBanners();
        },
      };
    }
    return null;
  }

  function setAboutImage(n) {
    return function (k) {
      var imgs = (state.about.images || []).slice();
      if (k) imgs[n] = k;
      else imgs.splice(n, 1);
      state.about.images = imgs.filter(Boolean).slice(0, 2);
      mountImagePicks();
    };
  }

  function applyCropped(source, kind, slot, bind, aspect, label, id) {
    if (typeof window.ashwaOpenCrop !== 'function') {
      var errEl = slot.querySelector('[data-ip-err]');
      if (errEl) {
        errEl.textContent = 'Cropper failed to load. Refresh the page.';
        errEl.classList.remove('hidden');
      }
      return;
    }
    window.ashwaOpenCrop(source, { ratio: '1:1', size: 512, title: label || 'Crop to 1:1' }, function (blob) {
      window.ashwaUploadBlob(blob, {
        uploadUrl: uploadUrl,
        csrf: csrf,
        kind: kind || 'logo',
        filename: 'favicon-crop.png',
      })
        .then(function (j) {
          bind.set(j.key || j.path);
          remountSlot(slot, bind, kind, aspect, label);
          if (id === 'new-banner') slot.removeAttribute('data-mounted');
        })
        .catch(function (e) {
          var errEl = slot.querySelector('[data-ip-err]');
          if (errEl) {
            errEl.textContent = (e && e.message) || 'Upload failed';
            errEl.classList.remove('hidden');
          }
        });
    });
  }

  function mountImagePicks() {
    root.querySelectorAll('[data-image-pick]').forEach(function (slot) {
      if (slot.getAttribute('data-mounted')) return;
      var id = slot.getAttribute('data-image-pick');
      var bind = imagePickBinding(id);
      if (!bind && id && id.indexOf('banner-') === 0) bind = imagePickBinding(id);
      if (!bind) bind = imagePickBinding(id || '');
      if (!bind) return;
      slot.setAttribute('data-mounted', '1');
      var kind = slot.getAttribute('data-kind') || 'banner';
      var aspect = slot.getAttribute('data-aspect') || 'aspect-square';
      var label = slot.getAttribute('data-label') || 'Image';
      var crop = slot.getAttribute('data-crop') === '1:1';
      var value = bind.get();
      slot.innerHTML =
        '<div><span class="mb-1.5 block text-[13px] font-semibold">' +
        escapeHtml(label) +
        '</span><button type="button" data-ip-tap class="relative grid w-full place-items-center overflow-hidden rounded-2xl border border-dashed border-border bg-background ' +
        aspect +
        '">' +
        (value
          ? '<img src="' + imgUrl(value) + '" alt="" class="absolute inset-0 size-full object-contain p-2" />'
          : '<span class="flex flex-col items-center gap-1.5 text-xs text-muted">Tap to upload' +
            (crop ? '<span class="text-[10px]">1:1 crop required</span>' : '') +
            '</span>') +
        '</button><div class="mt-1.5 flex items-center gap-3 text-xs font-medium"><button type="button" data-ip-lib class="text-accent">Choose from library</button>' +
        (value ? '<button type="button" data-ip-rm class="text-red-500">Remove</button>' : '') +
        '</div><input type="file" accept="image/*" hidden data-ip-file /><p class="mt-1 hidden text-xs text-red-500" data-ip-err></p></div>';
      var tap = slot.querySelector('[data-ip-tap]');
      var file = slot.querySelector('[data-ip-file]');
      var lib = slot.querySelector('[data-ip-lib]');
      var rm = slot.querySelector('[data-ip-rm]');
      tap.addEventListener('click', function () {
        file.click();
      });
      if (lib)
        lib.addEventListener('click', function () {
          openMedia(kind, false, function (keys) {
            if (!keys[0]) return;
            if (crop) {
              applyCropped(imgUrl(keys[0]), kind, slot, bind, aspect, label, id);
              return;
            }
            bind.set(keys[0]);
            remountSlot(slot, bind, kind, aspect, label);
          });
        });
      if (rm)
        rm.addEventListener('click', function () {
          bind.set(null);
          remountSlot(slot, bind, kind, aspect, label);
        });
      file.addEventListener('change', function () {
        var f = file.files && file.files[0];
        file.value = '';
        if (!f) return;
        if (crop) {
          applyCropped(f, kind, slot, bind, aspect, label, id);
          return;
        }
        uploadFile(f, kind, slot, function (key) {
          bind.set(key);
          remountSlot(slot, bind, kind, aspect, label);
          if (id === 'new-banner') slot.removeAttribute('data-mounted');
        });
      });
    });
  }

  function remountSlot(slot, bind, kind, aspect, label) {
    slot.removeAttribute('data-mounted');
    slot.innerHTML = '';
    mountImagePicks();
  }

  function progressRing(pct) {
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

  function setUploadOverlay(slot, pct) {
    if (!slot) return;
    var tap = slot.querySelector('[data-ip-tap]') || slot.querySelector('[data-media-inner]') || slot.querySelector('[data-media-grid]') || slot;
    var ov = slot.querySelector('[data-ip-uploading]');
    if (pct == null) {
      if (ov) ov.remove();
      return;
    }
    if (!ov) {
      ov = document.createElement('span');
      ov.setAttribute('data-ip-uploading', '1');
      ov.className = 'absolute inset-0 z-10 grid place-items-center bg-background/80';
      if (tap && tap.style) {
        if (getComputedStyle(tap).position === 'static') tap.style.position = 'relative';
        tap.appendChild(ov);
      } else {
        slot.appendChild(ov);
      }
    }
    ov.innerHTML = '<span class="flex flex-col items-center gap-1.5 text-foreground">' +
      progressRing(pct) +
      '<span class="text-[11px] font-semibold text-muted">' + (pct >= 100 ? 'Processing…' : 'Uploading…') + '</span>' +
      '</span>';
  }

  function uploadFile(file, kind, slot, done) {
    var errEl = slot.querySelector('[data-ip-err]');
    if (errEl) {
      errEl.textContent = '';
      errEl.classList.add('hidden');
    }
    setUploadOverlay(slot, 0);
    var fd = new FormData();
    fd.append('file', file);
    fd.append('kind', kind);
    fd.append('_csrf', csrf);
    var xhr = new XMLHttpRequest();
    xhr.open('POST', uploadUrl);
    xhr.upload.onprogress = function (ev) {
      if (!ev.lengthComputable) return;
      setUploadOverlay(slot, Math.min(99, Math.round((ev.loaded / ev.total) * 100)));
    };
    xhr.onload = function () {
      try {
        var j = JSON.parse(xhr.responseText || '{}');
        if (!j.ok) throw new Error(j.error || 'Upload failed');
        setUploadOverlay(slot, 100);
        done(j.key || j.path);
      } catch (e) {
        setUploadOverlay(slot, null);
        if (errEl) {
          errEl.textContent = e.message || 'Upload failed';
          errEl.classList.remove('hidden');
        } else {
          alert(e.message || 'Upload failed');
        }
      }
    };
    xhr.onerror = function () {
      setUploadOverlay(slot, null);
      if (errEl) {
        errEl.textContent = 'Upload failed';
        errEl.classList.remove('hidden');
      } else {
        alert('Upload failed');
      }
    };
    xhr.send(fd);
  }

  function openMedia(kind, multiple, onPick) {
    closeMedia();
    mediaModal = document.createElement('div');
    mediaModal.className =
      'fixed inset-0 z-[95] flex flex-col bg-background sm:items-center sm:justify-center sm:bg-black/50 sm:p-6';
    mediaModal.innerHTML =
      '<div class="flex h-full w-full flex-col bg-background sm:h-[85dvh] sm:max-w-3xl sm:rounded-[2rem] sm:border sm:border-border" data-media-inner><header class="flex items-center gap-3 border-b border-border px-4 py-3"><button type="button" data-media-close aria-label="Close" class="grid size-10 place-items-center rounded-full hover:bg-foreground/5">×</button><div class="flex-1"><p class="font-display text-lg font-bold">Media library</p><p class="text-xs text-muted">Choose photos you&apos;ve uploaded before, or upload new ones.</p></div><button type="button" data-media-upload class="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-sm font-semibold">Upload</button></header><div class="flex-1 overflow-y-auto p-3 sm:p-4"><div data-media-grid class="grid grid-cols-3 gap-2 sm:grid-cols-5"></div><p class="hidden py-10 text-center text-sm text-muted" data-media-loading>Loading…</p><p class="hidden py-14 text-center text-sm text-muted" data-media-empty>No photos yet — tap Upload to add some.</p></div><footer class="flex items-center gap-3 border-t border-border p-3"><p class="flex-1 text-sm text-muted" data-media-sel>Tap photos to select</p><button type="button" disabled data-media-use class="inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-2.5 text-sm font-semibold text-background transition disabled:opacity-50">Use photo</button></footer><input type="file" accept="' + (kind === 'banner-media' ? 'image/*,video/mp4,video/webm,video/quicktime' : 'image/*') + '" hidden data-media-file /></div>';
    document.body.appendChild(mediaModal);
    var sel = [];
    var grid = mediaModal.querySelector('[data-media-grid]');
    var loading = mediaModal.querySelector('[data-media-loading]');
    var empty = mediaModal.querySelector('[data-media-empty]');
    var useBtn = mediaModal.querySelector('[data-media-use]');
    var selLbl = mediaModal.querySelector('[data-media-sel]');
    var fileInp = mediaModal.querySelector('[data-media-file]');

    function refreshSel() {
      useBtn.disabled = !sel.length;
      selLbl.textContent = sel.length ? sel.length + ' selected' : 'Tap photos to select';
    }

    function load() {
      loading.classList.remove('hidden');
      grid.innerHTML = '';
      fetch(mediaUrl + '?kind=' + encodeURIComponent(kind || 'product'), {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      })
        .then(function (r) {
          return r.json();
        })
        .then(function (j) {
          loading.classList.add('hidden');
          var allowVideo = kind === 'banner-media';
          var items = (j.items || []).filter(function (m) {
            var mime = String(m.mime || '');
            var k = String(m.kind || '');
            if (k === 'document') return false;
            if (allowVideo) return true;
            return k.indexOf('video') < 0 && mime.indexOf('video/') !== 0;
          });
          if (!items.length) {
            empty.classList.remove('hidden');
            empty.textContent = 'No photos yet — tap Upload, or open Media to sync files from uploads/.';
            return;
          }
          empty.classList.add('hidden');
          items.forEach(function (m) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className =
              'relative block aspect-square w-full overflow-hidden rounded-xl bg-foreground/5 ring-offset-2 ring-offset-background transition hover:opacity-90';
            var isVid = String(m.kind || '').indexOf('video') === 0 || String(m.mime || '').indexOf('video/') === 0;
            btn.innerHTML = isVid
              ? '<video src="' + escapeHtml(m.url || imgUrl(m.key)) + '" muted playsinline preload="metadata" class="size-full bg-black object-cover"></video>'
              : '<img src="' + escapeHtml(m.url || imgUrl(m.key)) + '" alt="" class="size-full object-cover" loading="lazy" />';
            btn.addEventListener('click', function () {
              if (multiple) {
                if (sel.indexOf(m.key) >= 0) sel = sel.filter(function (x) { return x !== m.key; });
                else sel.push(m.key);
              } else sel = [m.key];
              grid.querySelectorAll('button').forEach(function (b) {
                b.classList.remove('ring-2', 'ring-foreground');
              });
              if (sel.indexOf(m.key) >= 0) btn.classList.add('ring-2', 'ring-foreground');
              refreshSel();
            });
            grid.appendChild(btn);
          });
        })
        .catch(function () {
          loading.classList.add('hidden');
          empty.classList.remove('hidden');
        });
    }

    mediaModal.querySelector('[data-media-close]').addEventListener('click', closeMedia);
    mediaModal.addEventListener('click', function (e) {
      if (e.target === mediaModal) closeMedia();
    });
    mediaModal.querySelector('[data-media-inner]').addEventListener('click', function (e) {
      e.stopPropagation();
    });
    useBtn.addEventListener('click', function () {
      if (sel.length) onPick(sel);
      closeMedia();
    });
    mediaModal.querySelector('[data-media-upload]').addEventListener('click', function () {
      fileInp.click();
    });
    fileInp.addEventListener('change', function () {
      var f = fileInp.files && fileInp.files[0];
      fileInp.value = '';
      if (!f) return;
      uploadFile(f, kind, mediaModal, function (key) {
        sel = [key];
        onPick(sel);
        closeMedia();
      });
    });
    load();
    refreshSel();
  }

  function closeMedia() {
    if (mediaModal) {
      mediaModal.remove();
      mediaModal = null;
    }
  }

  function renderMap() {
    var fields = root.querySelector('[data-map-fields]');
    var zoomLbl = root.querySelector('[data-map-zoom-label]');
    var prev = root.querySelector('[data-map-preview]');
    if (fields) fields.classList.toggle('hidden', !state.map.on);
    if (zoomLbl) zoomLbl.textContent = String(state.map.zoom || 15);
    if (!prev) return;
    var q = state.map.query || address;
    if (!state.map.on || !q) {
      prev.innerHTML = state.map.on
        ? '<p class="rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-700">Add a location to show the map.</p>'
        : '';
      return;
    }
    prev.innerHTML =
      '<iframe title="Map preview" src="https://www.google.com/maps?q=' +
      encodeURIComponent(q) +
      '&z=' +
      encodeURIComponent(state.map.zoom || 15) +
      '&output=embed" class="aspect-[16/9] w-full rounded-2xl border border-border" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>';
  }

  function renderStoryLen() {
    var el = root.querySelector('[data-story-len]');
    var ta = root.querySelector('[data-f="story"]');
    if (el && ta) el.textContent = String((ta.value || '').length);
  }

  function buildPayload() {
    var storyEl = root.querySelector('[data-f="story"]');
    return {
      look: state.look,
      favicon: state.favicon || null,
      share_image: state.share_image || null,
      interval: state.interval,
      banners: state.banners,
      bar: state.bar,
      marquee: state.marquee,
      highlights: state.highlights,
      about: state.about,
      map: state.map,
      wa: state.wa,
      closed: state.closed,
      pixels: state.pixels,
      story: storyEl ? storyEl.value : state.story || '',
      reviews: state.reviews,
      popups: typeof window.ashwaGetPopups === 'function' ? window.ashwaGetPopups() : state.popups || [],
    };
  }

  function refreshPreview() {
    if (!previewFrame) return;
    try {
      previewFrame.src = previewUrl + (previewUrl.indexOf('?') >= 0 ? '&' : '?') + '_pv=' + Date.now();
    } catch (e) {}
  }

  root.querySelectorAll('[data-tab-btn]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      pickTab(btn.getAttribute('data-tab-btn'));
    });
  });

  root.querySelectorAll('[data-look]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      state.look = btn.getAttribute('data-look');
      renderLooks();
    });
  });

  var barAdd = root.querySelector('[data-bar-add]');
  if (barAdd) {
    barAdd.addEventListener('click', function () {
      if (state.bar.items.length >= 6) return;
      state.bar.on = true;
      state.bar.items.push('');
      var chk = root.querySelector('[data-f="bar.on"]');
      if (chk) chk.checked = true;
      renderBar();
    });
  }

  var marqueeAdd = root.querySelector('[data-marquee-add]');
  if (marqueeAdd) {
    marqueeAdd.addEventListener('click', function () {
      if (state.marquee.items.length >= 12) return;
      state.marquee.on = true;
      state.marquee.items.push('');
      var chk = root.querySelector('[data-f="marquee.on"]');
      if (chk) chk.checked = true;
      renderMarquee();
    });
  }

  var reviewAdd = root.querySelector('[data-review-add]');
  if (reviewAdd) {
    reviewAdd.addEventListener('click', function () {
      if (state.reviews.items.length >= 30) return;
      var id = uid('t');
      state.reviews.items.push({ id: id, name: '', place: '', text: '', rating: 5, on: true });
      openReview = id;
      renderReviews();
      renderTabs();
    });
  }

  var form = root.querySelector('[data-sf-form]');
  if (form) {
    form.addEventListener('submit', function () {
      var payload = root.querySelector('[data-payload]');
      if (payload) payload.value = JSON.stringify(buildPayload());
      setTimeout(refreshPreview, 300);
    });
  }

  if (previewReload) previewReload.addEventListener('click', refreshPreview);

  bindFields();
  renderLooks();
  renderWa();
  renderClosed();
  renderAboutHome();
  renderBar();
  renderMarquee();
  renderHighlights();
  renderBanners();
  renderReviews();
  renderMap();
  renderStoryLen();
  root.querySelector('[data-f="story"]')?.addEventListener('input', renderStoryLen);
  mountImagePicks();
  initTab();
})();