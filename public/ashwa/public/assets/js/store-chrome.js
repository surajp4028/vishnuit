(function () {
  const KEY = 'ashwa_cart';
  function read() {
    try { return JSON.parse(localStorage.getItem(KEY) || '[]'); } catch { return []; }
  }
  function write(lines) {
    localStorage.setItem(KEY, JSON.stringify(lines));
    paintCount();
    paintDrawer();
    window.dispatchEvent(new Event('ashwa-cart'));
  }
  function count() {
    return read().reduce((s, l) => s + (Number(l.qty) || 0), 0);
  }
  function rupee(n) {
    n = Number(n) || 0;
    try {
      return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);
    } catch {
      return '₹' + Math.round(n);
    }
  }
  function paintCount() {
    const n = count();
    document.querySelectorAll('[data-cart-count]').forEach((el) => {
      el.hidden = n <= 0;
      el.textContent = String(n);
      el.classList.toggle('on', n > 0);
    });
  }
  let bagTab = 'bag';
  let wishCache = null;

  function paintTabs() {
    const n = count();
    const tabCount = document.querySelector('[data-bag-tab-count]');
    if (tabCount) tabCount.textContent = n > 0 ? `· ${n}` : '';
    document.querySelectorAll('[data-bag-tab]').forEach((btn) => {
      const on = btn.getAttribute('data-bag-tab') === bagTab;
      btn.className = on
        ? 'inline-flex items-center justify-center gap-1.5 rounded-full bg-foreground py-2.5 text-[12.5px] font-bold text-background shadow-sm'
        : 'inline-flex items-center justify-center gap-1.5 rounded-full py-2.5 text-[12.5px] font-bold text-muted hover:text-foreground';
    });
    document.querySelectorAll('[data-bag-pane]').forEach((pane) => {
      const show = pane.getAttribute('data-bag-pane') === bagTab;
      pane.classList.toggle('hidden', !show);
      pane.classList.toggle('flex', show);
    });
  }

  function paintDrawer() {
    paintTabs();
    const body = document.querySelector('[data-bag-lines]');
    const empty = document.querySelector('[data-bag-empty]');
    const footer = document.querySelector('[data-bag-footer]');
    const sub = document.querySelector('[data-bag-subtotal]');
    if (!body) return;
    const lines = read();
    if (!lines.length) {
      body.innerHTML = '';
      if (empty) empty.hidden = false;
      if (footer) footer.hidden = true;
    } else {
      if (empty) empty.hidden = true;
      if (footer) footer.hidden = false;
      const base = (window.ASHWA_BASE || '').replace(/\/$/, '');
      body.innerHTML = lines.map((l, i) => {
        const href = l.slug ? `${base}/p/${encodeURIComponent(l.slug)}` : `${base}/shop`;
        const thumb = l.image
          ? `<img src="${l.image}" alt="" class="h-24 w-[72px] rounded-xl object-cover">`
          : `<span class="block h-24 w-[72px] rounded-xl bg-foreground/5"></span>`;
        return `<div class="flex gap-3.5 py-4 bag-line" data-i="${i}">
          <a href="${href}" class="shrink-0">${thumb}</a>
          <div class="flex min-w-0 flex-1 flex-col">
            <a class="line-clamp-2 text-[13.5px] leading-snug font-semibold" href="${href}">${escapeHtml(l.name || '')}</a>
            ${l.variant ? `<p class="mt-0.5 text-xs text-muted">${escapeHtml(l.variant)}</p>` : ''}
            <div class="mt-auto flex items-center justify-between pt-2">
              <div class="flex items-center rounded-full border border-border">
                ${l.digital
                  ? '<span class="px-2 text-[11px] font-semibold text-muted">Digital · qty 1</span>'
                  : `<button type="button" data-qty="-1" aria-label="Less" class="grid size-8 place-items-center disabled:opacity-30">−</button>
                <span class="w-6 text-center text-[13px] font-bold">${l.qty}</span>
                <button type="button" data-qty="1" aria-label="More" class="grid size-8 place-items-center">+</button>`}
              </div>
              <div class="flex items-center gap-1">
                <span class="text-sm font-bold">${rupee(l.price * l.qty)}</span>
                <button type="button" data-remove aria-label="Remove" class="grid size-8 place-items-center rounded-full text-muted hover:bg-foreground/5 hover:text-red-500">✕</button>
              </div>
            </div>
          </div>
        </div>`;
      }).join('');
      if (sub) sub.textContent = rupee(lines.reduce((s, l) => s + Number(l.price) * Number(l.qty), 0));
    }
    if (bagTab === 'wish') paintWishPane();
  }

  function paintWishPane(products, err) {
    const empty = document.querySelector('[data-wish-empty]');
    const linesEl = document.querySelector('[data-wish-lines]');
    const footer = document.querySelector('[data-wish-footer]');
    const wishCount = document.querySelector('[data-wish-tab-count]');
    const title = document.querySelector('[data-wish-empty-title]');
    const sub = document.querySelector('[data-wish-empty-sub]');
    const cta = document.querySelector('[data-wish-empty-cta]');
    const list = products || wishCache || [];
    if (wishCount) wishCount.textContent = list.length ? `· ${list.length}` : '';
    if (err === 'login') {
      if (linesEl) { linesEl.innerHTML = ''; linesEl.classList.add('hidden'); }
      if (footer) footer.classList.add('hidden');
      if (empty) empty.hidden = false;
      if (title) title.textContent = 'Save what you love';
      if (sub) sub.textContent = 'Tap the heart on any product to save it here. Log in to keep the list on other devices.';
      if (cta) {
        cta.textContent = 'Log in';
        cta.href = ((window.ASHWA_BASE || '').replace(/\/$/, '') || '') + '/login?next=' + encodeURIComponent(((window.ASHWA_BASE || '').replace(/\/$/, '') || '') + '/account?tab=wishlist');
      }
      return;
    }
    if (!list.length) {
      if (linesEl) { linesEl.innerHTML = ''; linesEl.classList.add('hidden'); }
      if (footer) footer.classList.add('hidden');
      if (empty) empty.hidden = false;
      if (title) title.textContent = 'Wishlist is empty';
      if (sub) sub.textContent = 'Tap the heart on any product to save it here.';
      if (cta) {
        cta.textContent = 'Browse shop';
        cta.href = ((window.ASHWA_BASE || '').replace(/\/$/, '') || '') + '/shop';
      }
      return;
    }
    if (empty) empty.hidden = true;
    if (linesEl) linesEl.classList.remove('hidden');
    if (footer) footer.classList.remove('hidden');
    const base = (window.ASHWA_BASE || '').replace(/\/$/, '');
    if (linesEl) {
      linesEl.innerHTML = list.map((p) => {
        const href = `${base}/p/${encodeURIComponent(p.slug || '')}`;
        const thumb = p.image
          ? `<img src="${escapeHtml(p.image)}" alt="" class="h-24 w-[72px] rounded-xl object-cover">`
          : `<span class="block h-24 w-[72px] rounded-xl bg-foreground/5"></span>`;
        return `<div class="flex gap-3.5 py-4 wish-line" data-product-id="${p.id}">
          <a href="${href}" class="shrink-0">${thumb}</a>
          <div class="flex min-w-0 flex-1 flex-col">
            <a class="line-clamp-2 text-[13.5px] leading-snug font-semibold" href="${href}">${escapeHtml(p.name || '')}</a>
            <p class="mt-1 text-sm font-bold">${rupee(p.price)}</p>
            <div class="mt-auto flex items-center justify-between pt-2">
              <a href="${href}" class="rounded-full border border-border px-3.5 py-1.5 text-[11px] font-bold uppercase tracking-wide">View</a>
              <button type="button" data-wish-remove data-product-id="${p.id}" aria-label="Remove from wishlist" class="grid size-9 place-items-center rounded-full bg-foreground/[.06] text-foreground ring-1 ring-foreground/15"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-4" aria-hidden="true"><path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/></svg></button>
            </div>
          </div>
        </div>`;
      }).join('');
    }
  }

  function loadWish() {
    const base = (window.ASHWA_BASE || '').replace(/\/$/, '');
    const csrf = window.ASHWA_CSRF || '';
    const guest = window.AshwaWishlist && window.AshwaWishlist.guest && window.AshwaWishlist.guest();
    if (guest) {
      const local = (window.AshwaWishlist.items && window.AshwaWishlist.items()) || [];
      if (!local.length) { wishCache = []; paintWishPane([]); return; }
      const ids = local.map((p) => p.id).join(',');
      fetch(base + '/api/wishlist?ids=' + encodeURIComponent(ids), {
        credentials: 'same-origin',
        headers: { Accept: 'application/json' },
      }).then((r) => r.json().then((j) => ({ ok: r.ok, data: j })).catch(() => ({ ok: false, data: {} })))
        .then((r) => {
          wishCache = (r.ok && r.data && r.data.products && r.data.products.length) ? r.data.products : local;
          paintWishPane(wishCache);
        })
        .catch(() => { wishCache = local; paintWishPane(local); });
      return;
    }
    fetch(base + '/api/wishlist', {
      credentials: 'same-origin',
      headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
    }).then((r) => r.json().then((j) => ({ ok: r.ok, status: r.status, data: j })).catch(() => ({ ok: false, status: r.status, data: {} })))
      .then((r) => {
        if (r.status === 401) { wishCache = []; paintWishPane([], 'login'); return; }
        wishCache = (r.data && r.data.products) || [];
        paintWishPane(wishCache);
      })
      .catch(() => { wishCache = []; paintWishPane([]); });
  }

  function setBagTab(tab) {
    bagTab = tab === 'wish' ? 'wish' : 'bag';
    paintTabs();
    if (bagTab === 'wish') loadWish();
    else paintDrawer();
  }
  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }
  function openBag() {
    const root = document.querySelector('[data-bag-drawer]');
    if (!root) return;
    bagTab = 'bag';
    paintDrawer();
    root.hidden = false;
    document.body.style.overflow = 'hidden';
    requestAnimationFrame(() => root.classList.add('open'));
  }
  function closeBag() {
    const root = document.querySelector('[data-bag-drawer]');
    if (!root) return;
    root.classList.remove('open');
    setTimeout(() => { root.hidden = true; document.body.style.overflow = ''; }, 280);
  }

  window.AshwaCart = {
    lines: read,
    add(item) {
      const lines = read();
      const digital = !!(item.digital || item.product_type === 'digital');
      const i = lines.findIndex((l) => l.id === item.id && (l.variant || '') === (item.variant || ''));
      if (i >= 0) {
        // Digital products stay qty 1 (Woo / Shopify digital goods).
        if (lines[i].digital || digital) lines[i].qty = 1;
        else lines[i].qty += item.qty || 1;
        if (digital) lines[i].digital = true;
      } else {
        lines.push({
          id: item.id, name: item.name, price: item.price, image: item.image || null,
          variant: digital ? null : (item.variant || null), slug: item.slug || null,
          qty: digital ? 1 : (item.qty || 1),
          digital: digital || false,
          product_type: digital ? 'digital' : (item.product_type || null),
        });
      }
      write(lines);
      openBag();
    },
    setQty(i, qty) {
      const lines = read();
      if (!lines[i]) return;
      if (lines[i].digital) {
        lines[i].qty = 1;
        write(lines);
        return;
      }
      lines[i].qty = qty;
      write(lines.filter((l) => l.qty > 0));
    },
    remove(i) {
      const lines = read();
      lines.splice(i, 1);
      write(lines);
    },
    clear() { write([]); },
    total() { return read().reduce((s, l) => s + Number(l.price) * Number(l.qty), 0); },
    open: openBag,
    close: closeBag,
  };

  // Mega menu — exact Vishnuit CategoryBar pill contrast:
  // on → "bg-foreground text-background" (no hover:text-foreground — that was dark-on-dark)
  // off → "text-muted hover:text-foreground"
  function initMega() {
    const wrap = document.querySelector('[data-cat-bar-wrap]');
    const bar = document.querySelector('[data-cat-bar]');
    if (!bar) return;
    let timer = 0;
    const panel = document.querySelector('[data-mega]');
    const backdrop = document.querySelector('[data-mega-backdrop]');
    const pills = [...bar.querySelectorAll('[data-mega-key]')];
    const mq = window.matchMedia('(min-width: 768px)');
    const desktop = () => mq.matches;
    const basePill = 'relative shrink-0 rounded-pill px-3.5 py-1.5 text-[12.5px] font-semibold transition';
    const activeKey = (() => {
      const on = pills.find((p) => p.classList.contains('bg-foreground') && p.classList.contains('text-background'));
      return on ? on.getAttribute('data-mega-key') : null;
    })();
    function paintPill(p, on) {
      p.className = on
        ? basePill + ' bg-foreground text-background'
        : basePill + ' text-muted hover:text-foreground';
    }
    function openPanel(el) {
      if (!el || !desktop()) return;
      el.hidden = false;
      // Keep Tailwind `hidden md:block` intact on phone — stripping `hidden`
      // made the desktop mega paint full-bleed on mobile (broken layout).
      el.classList.remove('hidden');
      el.classList.add('md:block');
    }
    function closePanel(el) {
      if (!el) return;
      el.hidden = true;
      el.classList.add('hidden');
    }
    function show(key) {
      // Phone: category pills are plain links only — never open the desktop mega.
      if (!panel || !desktop()) return;
      openPanel(panel);
      openPanel(backdrop);
      panel.querySelectorAll('[data-mega-panel]').forEach((p) => {
        const match = p.getAttribute('data-mega-panel') === key;
        p.hidden = !match;
        p.classList.toggle('hidden', !match);
      });
      pills.forEach((p) => paintPill(p, p.getAttribute('data-mega-key') === key));
    }
    function hide() {
      closePanel(panel);
      closePanel(backdrop);
      pills.forEach((p) => {
        const routeOn = activeKey && p.getAttribute('data-mega-key') === activeKey;
        paintPill(p, !!routeOn);
      });
    }
    pills.forEach((p) => {
      p.addEventListener('mouseenter', () => {
        if (!desktop()) return;
        clearTimeout(timer);
        timer = window.setTimeout(() => show(p.getAttribute('data-mega-key')), 120);
      });
    });
    (wrap || bar).addEventListener('mouseleave', () => {
      clearTimeout(timer);
      timer = window.setTimeout(hide, 180);
    });
    panel?.addEventListener('mouseenter', () => clearTimeout(timer));
    panel?.addEventListener('mouseleave', () => { timer = window.setTimeout(hide, 120); });
    backdrop?.addEventListener('mouseenter', hide);
    const onMq = () => { if (!desktop()) hide(); };
    if (typeof mq.addEventListener === 'function') mq.addEventListener('change', onMq);
    else if (typeof mq.addListener === 'function') mq.addListener(onMq);
  }

  function initStuckHeader() {
    const header = document.querySelector('header');
    if (!header || getComputedStyle(header).position !== 'sticky') return;
    const mark = () => header.classList.toggle('is-stuck', window.scrollY > 8);
    mark();
    window.addEventListener('scroll', mark, { passive: true });
  }

  document.addEventListener('DOMContentLoaded', () => {
    paintCount();
    paintDrawer();
    initMega();
    initStuckHeader();
    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        closeBag();
        const menu = document.querySelector('[data-mobile-menu]');
        if (menu && !menu.hidden) {
          menu.classList.remove('open');
          setTimeout(() => { menu.hidden = true; document.body.style.overflow = ''; }, 250);
        }
      }
    });
    document.querySelectorAll('[data-open-bag]').forEach((el) => el.addEventListener('click', (e) => {
      e.preventDefault();
      openBag();
    }));
    document.querySelectorAll('[data-close-bag]').forEach((el) => el.addEventListener('click', closeBag));
    document.querySelector('[data-bag-tabs]')?.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-bag-tab]');
      if (!btn) return;
      setBagTab(btn.getAttribute('data-bag-tab'));
    });
    document.querySelector('[data-bag-lines]')?.addEventListener('click', (e) => {
      const line = e.target.closest('.bag-line');
      if (!line) return;
      const i = Number(line.getAttribute('data-i'));
      if (e.target.closest('[data-remove]')) return AshwaCart.remove(i);
      const q = e.target.closest('[data-qty]');
      if (q) {
        const lines = read();
        const next = (lines[i]?.qty || 1) + Number(q.getAttribute('data-qty'));
        AshwaCart.setQty(i, next);
      }
    });
    document.querySelector('[data-wish-lines]')?.addEventListener('click', (e) => {
      const rem = e.target.closest('[data-wish-remove]');
      if (!rem) return;
      e.preventDefault();
      e.stopPropagation();
      const id = Number(rem.getAttribute('data-product-id') || 0);
      if (!id) return;
      const prev = wishCache ? wishCache.slice() : [];
      wishCache = (wishCache || []).filter((p) => Number(p.id) !== id);
      paintWishPane(wishCache);
      window.dispatchEvent(new CustomEvent('ashwa-wishlist', { detail: { productId: id, on: false, source: 'bag' } }));
      const base = (window.ASHWA_BASE || '').replace(/\/$/, '');
      const csrf = window.ASHWA_CSRF || '';
      fetch(base + '/api/wishlist', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ product_id: id, csrf }),
      }).then((r) => r.json().then((j) => ({ ok: r.ok, data: j })).catch(() => ({ ok: false, data: {} })))
        .then((r) => {
          // Toggle API: if server says still on, restore; if failed, restore.
          if (!r.ok || r.data.on === true) {
            wishCache = prev;
            paintWishPane(wishCache);
            window.dispatchEvent(new CustomEvent('ashwa-wishlist', { detail: { productId: id, on: true, source: 'bag' } }));
          }
        })
        .catch(() => {
          wishCache = prev;
          paintWishPane(wishCache);
          window.dispatchEvent(new CustomEvent('ashwa-wishlist', { detail: { productId: id, on: true, source: 'bag' } }));
        });
    });
    window.addEventListener('ashwa-wishlist', (e) => {
      if (bagTab !== 'wish') return;
      const d = (e && e.detail) || {};
      // Optimistic remove/add from bag or heart: update cache locally — never refetch mid-toggle
      // (refetch raced the POST and put the item straight back).
      if (d.source === 'bag') return;
      if (d.productId != null && d.on === false) {
        wishCache = (wishCache || []).filter((p) => Number(p.id) !== Number(d.productId));
        paintWishPane(wishCache);
        return;
      }
      if (d.productId != null && d.on === true) {
        loadWish();
        return;
      }
      loadWish();
    });
    // Mobile menu
    const menu = document.querySelector('[data-mobile-menu]');
    document.querySelectorAll('[data-open-menu]').forEach((b) => b.addEventListener('click', () => {
      if (!menu) return;
      menu.hidden = false;
      menu.classList.remove('hidden');
      requestAnimationFrame(() => menu.classList.add('open'));
      document.body.style.overflow = 'hidden';
    }));
    document.querySelectorAll('[data-close-menu]').forEach((b) => b.addEventListener('click', () => {
      if (!menu) return;
      menu.classList.remove('open');
      setTimeout(() => { menu.hidden = true; menu.classList.add('hidden'); document.body.style.overflow = ''; }, 250);
    }));

    // Mobile search toggle — exact StoreHeader search button
    const mobileSearch = document.querySelector('[data-mobile-search]');
    const toggleSearch = document.querySelector('[data-toggle-search]');
    toggleSearch?.addEventListener('click', () => {
      if (!mobileSearch) return;
      const open = mobileSearch.hidden;
      mobileSearch.hidden = !open;
      mobileSearch.classList.toggle('hidden', !open);
      if (open) {
        toggleSearch.setAttribute('aria-label', 'Close search');
        toggleSearch.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';
        mobileSearch.querySelector('input')?.focus();
      } else {
        toggleSearch.setAttribute('aria-label', 'Search');
        toggleSearch.innerHTML = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="size-5" aria-hidden="true"><path d="m21 21-4.34-4.34"/><circle cx="11" cy="11" r="8"/></svg>';
      }
    });
  });
})();
