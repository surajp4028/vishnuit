(function () {
  const cfg = window.ASHWA_CHECKOUT;
  if (!cfg) return;

  const GSTIN_RE = /^\d{2}[A-Z]{5}\d{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/;
  const ICON = {
    minus: '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-3.5" aria-hidden="true"><path d="M5 12h14"/></svg>',
    plus: '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-3.5" aria-hidden="true"><path d="M5 12h14"/><path d="M12 5v14"/></svg>',
    trash: '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-3.5" aria-hidden="true"><path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>',
    lock: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 shrink-0" aria-hidden="true"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
    spin: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 shrink-0 animate-spin" aria-hidden="true"><path d="M21 12a9 9 0 1 1-6.219-8.56"/></svg>',
  };

  function rupee(n) {
    n = Number(n) || 0;
    try {
      return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: n % 1 ? 2 : 0 }).format(n);
    } catch {
      return '₹' + Math.round(n);
    }
  }

  function esc(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  }

  const emptyEl = document.getElementById('cart-empty');
  const loginEl = document.getElementById('cart-login');
  const form = document.getElementById('checkout');
  if (!emptyEl || !form) return;
  const guestOk = cfg.guestCheckout !== false;
  const loggedIn = !!cfg.loggedIn;

  let method = cfg.defaultMethod || 'cod';
  let couponCode = '';
  let coupon = null;
  let couponErr = '';
  let quoting = false;
  let busy = false;
  let placed = false;
  let sq = null;
  let sqErr = '';
  let offers = cfg.offers || [];
  let gstOpen = false;

  const el = {
    lines: document.getElementById('cart-lines'),
    itemsJson: document.getElementById('items_json'),
    titleCount: document.getElementById('checkout-title-count'),
    payMethods: document.getElementById('pay-methods'),
    upiBox: document.getElementById('upi-box'),
    utr: document.getElementById('utr'),
    upiAmount: document.getElementById('upi-amount'),
    upiQr: document.getElementById('upi-qr'),
    upiQrSkel: document.getElementById('upi-qr-skel'),
    upiDeep: document.getElementById('upi-deep-link'),
    couponApplied: document.getElementById('coupon-applied'),
    couponAppliedCode: document.getElementById('coupon-applied-code'),
    couponAppliedSummary: document.getElementById('coupon-applied-summary'),
    couponForm: document.getElementById('coupon-form'),
    couponInput: document.getElementById('coupon-input'),
    couponApply: document.getElementById('coupon-apply'),
    couponRemove: document.getElementById('coupon-remove'),
    couponErr: document.getElementById('coupon-err'),
    couponOffers: document.getElementById('coupon-offers'),
    couponHidden: document.getElementById('coupon_applied'),
    priceItemsLabel: document.getElementById('price-items-label'),
    priceItems: document.getElementById('price-items'),
    priceDiscountRow: document.getElementById('price-discount-row'),
    priceDiscountLabel: document.getElementById('price-discount-label'),
    priceDiscount: document.getElementById('price-discount'),
    priceTaxableRow: document.getElementById('price-taxable-row'),
    priceTaxable: document.getElementById('price-taxable'),
    priceCgstRow: document.getElementById('price-cgst-row'),
    priceCgstLabel: document.getElementById('price-cgst-label'),
    priceCgst: document.getElementById('price-cgst'),
    priceSgstRow: document.getElementById('price-sgst-row'),
    priceSgstLabel: document.getElementById('price-sgst-label'),
    priceSgst: document.getElementById('price-sgst'),
    priceIgstRow: document.getElementById('price-igst-row'),
    priceIgstLabel: document.getElementById('price-igst-label'),
    priceIgst: document.getElementById('price-igst'),
    priceGstRow: document.getElementById('price-gst-row'),
    priceGstLabel: document.getElementById('price-gst-label'),
    priceGst: document.getElementById('price-gst'),
    priceGstNote: document.getElementById('price-gst-note'),
    priceShipLabel: document.getElementById('price-ship-label'),
    priceShipping: document.getElementById('price-shipping'),
    priceGrand: document.getElementById('price-grand'),
    bannerFree: document.getElementById('banner-free-delivery'),
    bannerMin: document.getElementById('banner-min-order'),
    bannerClosed: document.getElementById('banner-closed'),
    bannerErr: document.getElementById('banner-err'),
    stickyErr: document.getElementById('sticky-err'),
    stickyMeta: document.getElementById('sticky-meta'),
    stickyGrand: document.getElementById('sticky-grand'),
    ctaDesktop: document.getElementById('cta-desktop'),
    ctaMobile: document.getElementById('cta-mobile'),
    ctaDesktopInner: document.getElementById('cta-desktop-inner'),
    ctaMobileInner: document.getElementById('cta-mobile-inner'),
    gstOpen: document.getElementById('gst-open'),
    gstPanel: document.getElementById('gst-panel'),
    gstClose: document.getElementById('gst-close'),
    gstin: document.getElementById('gstin'),
    gstHint: document.getElementById('gst-hint'),
    stateSel: document.getElementById('state_sel'),
  };

  function lines() {
    return window.AshwaCart && AshwaCart.lines ? AshwaCart.lines() : [];
  }

  function syncVisibility() {
    if (placed) return;
    const ls = lines();
    const has = ls.length > 0;
    const needLogin = has && !guestOk && !loggedIn;
    emptyEl.hidden = has;
    if (loginEl) loginEl.hidden = !needLogin;
    form.hidden = !has || needLogin;
    if (!has || needLogin) return;
    const count = ls.reduce((n, l) => n + (Number(l.qty) || 0), 0);
    if (el.titleCount) el.titleCount.textContent = '· ' + count + ' item' + (count === 1 ? '' : 's');
  }

  function isDigitalOnly() {
    const ls = lines();
    // Mixed bags (physical + digital) always need a shipping address.
    return ls.length > 0 && ls.every((l) => !!l.digital);
  }

  function paintLines() {
    const ls = lines();
    const base = (window.ASHWA_BASE || '').replace(/\/$/, '');
    if (!el.lines) return;
    el.lines.innerHTML = ls.map((l, i) => {
      const href = l.slug ? `${base}/p/${encodeURIComponent(l.slug)}` : `${base}/shop`;
      const thumb = l.image ? `<img src="${esc(l.image)}" alt="" class="size-full object-cover">` : '';
      const qtyCtrl = l.digital
        ? `<span class="rounded-lg border border-border px-2.5 py-1.5 text-[11px] font-semibold text-muted">Digital · qty 1</span>`
        : `<div class="flex items-center rounded-lg border border-border">
              <button type="button" data-qty-down aria-label="Less" class="grid size-8 place-items-center">${ICON.minus}</button>
              <span class="w-6 text-center text-sm font-bold">${l.qty}</span>
              <button type="button" data-qty-up aria-label="More" class="grid size-8 place-items-center">${ICON.plus}</button>
            </div>`;
      return `<div class="flex gap-3 py-3 first:pt-1 last:pb-0" data-line="${i}">
        <a href="${href}" class="h-[72px] w-14 shrink-0 overflow-hidden rounded-lg bg-foreground/5">${thumb}</a>
        <div class="flex min-w-0 flex-1 flex-col">
          <div class="flex items-start justify-between gap-2"><p class="line-clamp-1 text-[14px] font-semibold">${esc(l.name || '')}</p><b class="shrink-0 text-[14px]">${rupee(l.price * l.qty)}</b></div>
          <p class="text-xs text-muted">${l.digital ? 'Instant download · ' : (l.variant ? esc(l.variant) + ' · ' : '')}${rupee(l.price)}${l.digital ? '' : ' each'}</p>
          <div class="mt-auto flex items-center justify-between pt-1.5">
            ${qtyCtrl}
            <button type="button" data-remove class="inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-red-500">${ICON.trash} Remove</button>
          </div>
        </div>
      </div>`;
    }).join('');
    if (el.itemsJson) el.itemsJson.value = JSON.stringify(ls);
    syncShipFields();
  }

  function syncShipFields() {
    // Trust the bag contents — never hide address because of a stale quote.
    const dig = isDigitalOnly();
    if (sq && sq.digitalOnly && !dig) sq.digitalOnly = false;
    const box = document.getElementById('address');
    const title = box?.querySelector('[data-address-title]');
    if (title) title.textContent = dig ? 'Your details' : 'Delivery address';
    const hint = document.querySelector('[data-digital-hint]');
    if (hint) hint.classList.toggle('hidden', !dig);
    document.querySelectorAll('[data-ship-field]').forEach((node) => {
      node.classList.toggle('hidden', dig);
      const inputs = node.matches('input,select,textarea') ? [node] : Array.from(node.querySelectorAll('input,select,textarea'));
      inputs.forEach((inp) => {
        if (dig) {
          if (inp.dataset.wasRequired === undefined) inp.dataset.wasRequired = inp.required ? '1' : '0';
          inp.required = false;
          if (inp.name === 'line1' && !inp.value) inp.value = 'Digital delivery';
          if (inp.name === 'city' && !inp.value) inp.value = '—';
          if (inp.name === 'pincode' && !inp.value) inp.value = '000000';
        } else {
          if (inp.dataset.wasRequired === '1') inp.required = true;
          // Clear digital placeholders so physical checkout asks for a real address.
          if (inp.name === 'line1' && inp.value === 'Digital delivery') inp.value = '';
          if (inp.name === 'city' && (inp.value === '—' || inp.value === '-')) inp.value = '';
          if (inp.name === 'pincode' && inp.value === '000000') inp.value = '';
          if (inp.name === 'state' && (inp.value === '—' || inp.value === '-')) inp.value = '';
        }
      });
    });
  }

  function total() {
    return window.AshwaCart ? AshwaCart.total() : 0;
  }

  function qtyAll() {
    return lines().reduce((n, l) => n + (Number(l.qty) || 0), 0);
  }

  function disc() {
    return sq?.discount ?? (coupon?.discount ?? 0);
  }

  function rateFor(m) {
    if (isDigitalOnly()) return 0;
    const rules = cfg.rules;
    const t = total();
    const d = disc();
    if (coupon?.freeShipping || (rules.freeAbove > 0 && t - d >= rules.freeAbove)) return 0;
    const rate = rules[m] || 0;
    const physicalQty = lines().reduce((n, l) => n + (l.digital ? 0 : (Number(l.qty) || 0)), 0);
    return rate * (rules.perItem === false ? 1 : Math.max(1, physicalQty || qtyAll()));
  }

  function gstExtra() {
    if (sq) return sq.inclusive ? 0 : (sq.gst || 0);
    const rules = cfg.rules;
    if (rules.gstOn && !rules.inclusive) {
      return Math.round(lines().reduce((n, l) => n + l.price * l.qty * ((l.gst != null ? l.gst : rules.gstRate) || 0), 0)) / 100;
    }
    return 0;
  }

  function grand() {
    // Ignore stale quote totals (e.g. digital-only ₹50 left after adding a physical item).
    if (sq && Math.abs(Number(sq.items || 0) - total()) < 0.51) return Number(sq.total) || 0;
    const shipping = rateFor(method);
    return Math.round((total() - disc() + gstExtra() + shipping) * 100) / 100;
  }

  function paintPayMethods() {
    document.querySelectorAll('.pay-method').forEach((lab) => {
      const m = lab.getAttribute('data-method');
      const on = m === method;
      lab.classList.toggle('border-foreground', on);
      lab.classList.toggle('bg-foreground/[.03]', on);
      lab.classList.toggle('ring-1', on);
      lab.classList.toggle('ring-foreground', on);
      lab.classList.toggle('border-border', !on);
    });
    document.querySelectorAll('.pay-delivery-tag').forEach((tag) => {
      const m = tag.getAttribute('data-method');
      const r = rateFor(m);
      const ids = cfg.methodIds || ['cod', 'upi'];
      const any = ids.some((id) => Number(cfg.rules[id] || 0) > 0);
      if (!any) {
        tag.textContent = '';
        return;
      }
      if (r) {
        tag.textContent = '+' + rupee(r) + ' delivery';
        tag.className = 'pay-delivery-tag shrink-0 text-[11px] font-bold text-muted';
      } else {
        tag.textContent = 'FREE delivery';
        tag.className = 'pay-delivery-tag shrink-0 text-[11px] font-bold text-emerald-600';
      }
    });
    if (el.upiBox) {
      el.upiBox.classList.toggle('hidden', method !== 'upi');
    }
    if (el.utr) {
      el.utr.required = method === 'upi';
    }
    paintUpi();
  }

  function upiLink() {
    const vpa = cfg.pay.vpa;
    if (!vpa) return null;
    const g = grand().toFixed(2);
    return 'upi://pay?pa=' + encodeURIComponent(vpa) + '&pn=' + encodeURIComponent(cfg.storeName) + '&am=' + g + '&cu=INR';
  }

  function paintUpi() {
    if (method !== 'upi') return;
    const g = grand();
    if (el.upiAmount) el.upiAmount.textContent = rupee(g);
    const link = upiLink();
    if (el.upiDeep && link) {
      el.upiDeep.href = link;
      el.upiDeep.classList.remove('hidden');
    }
    if (cfg.pay.qr || !link || typeof QRCode === 'undefined') {
      // No generator (seller QR image, no VPA, or the library was blocked): don't leave the loader spinning.
      if (el.upiQrSkel) el.upiQrSkel.classList.add('hidden');
      return;
    }
    if (el.upiQrSkel) el.upiQrSkel.classList.remove('hidden');
    QRCode.toDataURL(link, { width: 160, margin: 1, errorCorrectionLevel: 'M' })
      .then((url) => {
        if (!el.upiQr) return;
        el.upiQr.src = url;
        el.upiQr.classList.remove('hidden');
        if (el.upiQrSkel) el.upiQrSkel.classList.add('hidden');
      })
      .catch(() => {
        if (el.upiQrSkel) el.upiQrSkel.classList.add('hidden');
      });
  }

  function paintCoupons() {
    const has = !!coupon;
    if (el.couponApplied) {
      el.couponApplied.classList.toggle('hidden', !has);
      el.couponApplied.classList.toggle('flex', has);
    }
    if (el.couponForm) el.couponForm.classList.toggle('hidden', has);
    if (has && el.couponAppliedCode) el.couponAppliedCode.textContent = coupon.code;
    if (has && el.couponAppliedSummary) {
      const parts = [];
      if (coupon.discount > 0) parts.push('You save ' + rupee(coupon.discount));
      if (coupon.freeShipping) parts.push('Free delivery');
      el.couponAppliedSummary.textContent = parts.join(coupon.discount > 0 && coupon.freeShipping ? ' + ' : '');
    }
    if (el.couponHidden) el.couponHidden.value = has ? coupon.code : couponCode;
    if (el.couponErr) {
      const show = couponErr && !has;
      el.couponErr.classList.toggle('hidden', !show);
      el.couponErr.textContent = show ? couponErr : '';
    }
    if (el.couponOffers && !has) {
      el.couponOffers.innerHTML = (offers || []).map((o) => `<div class="flex items-center gap-3 rounded-xl border border-border px-3 py-2.5">
        <div class="min-w-0 flex-1"><p class="font-mono text-[13px] font-bold tracking-wide">${esc(o.code)}</p><p class="text-xs text-muted">${esc(o.summary)}${o.firstOrder ? ' · First order' : ''}</p></div>
        <button type="button" data-offer="${esc(o.code)}" class="shrink-0 text-xs font-extrabold tracking-wide text-[#ff3f6c] uppercase">Apply</button>
      </div>`).join('');
    } else if (el.couponOffers) {
      el.couponOffers.innerHTML = '';
    }
    if (el.couponApply) {
      el.couponApply.disabled = !el.couponInput?.value || (quoting && !!couponCode);
      el.couponApply.innerHTML = quoting && couponCode ? ICON.spin : 'Apply';
    }
  }

  function quoteFresh() {
    return !!(sq && Math.abs(Number(sq.items || 0) - total()) < 0.51);
  }

  function paintPrices() {
    const rules = cfg.rules;
    const count = qtyAll();
    const t = total();
    const shipping = quoteFresh() ? Number(sq.shipping || 0) : rateFor(method);
    const d = disc();
    const g = grand();
    if (el.priceItemsLabel) el.priceItemsLabel.textContent = 'Items (' + count + ')';
    if (el.priceItems) el.priceItems.textContent = rupee(t);
    if (el.priceDiscountRow) {
      const show = d > 0;
      el.priceDiscountRow.classList.toggle('hidden', !show);
      el.priceDiscountRow.classList.toggle('flex', show);
      if (show) {
        el.priceDiscountLabel.textContent = 'Coupon (' + (coupon?.code || sq?.coupon || '') + ')';
        el.priceDiscount.textContent = '− ' + rupee(d);
      }
    }
    const gExtra = gstExtra();
    const taxOn = quoteFresh() && sq && Number(sq.gst || 0) > 0 && cfg.rules.hasGstin;
    const toggleRow = (row, on) => {
      if (!row) return;
      row.classList.toggle('hidden', !on);
      row.classList.toggle('flex', !!on);
    };
    if (taxOn) {
      const incl = !!sq.inclusive;
      const igst = !!sq.igst;
      const gstAmt = Number(sq.gst || 0);
      const cgst = Number(sq.cgst || 0);
      const sgst = Number(sq.sgst || 0);
      const taxable = Number(sq.taxable || 0);
      toggleRow(el.priceTaxableRow, taxable > 0);
      if (el.priceTaxable) el.priceTaxable.textContent = rupee(taxable);
      toggleRow(el.priceCgstRow, !igst && cgst > 0);
      toggleRow(el.priceSgstRow, !igst && sgst > 0);
      toggleRow(el.priceIgstRow, igst && gstAmt > 0);
      toggleRow(el.priceGstRow, false);
      if (el.priceCgstLabel) el.priceCgstLabel.textContent = 'CGST' + (incl ? ' (incl.)' : '');
      if (el.priceSgstLabel) el.priceSgstLabel.textContent = 'SGST' + (incl ? ' (incl.)' : '');
      if (el.priceIgstLabel) el.priceIgstLabel.textContent = 'IGST' + (incl ? ' (incl.)' : '');
      if (el.priceCgst) el.priceCgst.textContent = rupee(cgst);
      if (el.priceSgst) el.priceSgst.textContent = rupee(sgst);
      if (el.priceIgst) el.priceIgst.textContent = rupee(gstAmt);
      if (el.priceGstNote) {
        el.priceGstNote.classList.remove('hidden');
        el.priceGstNote.textContent = incl
          ? (igst ? 'Prices include IGST (other state).' : 'Prices include CGST + SGST (same state).')
          : (igst ? 'IGST added for delivery outside your GSTIN state.' : 'CGST + SGST for delivery in your GSTIN state.');
      }
    } else {
      toggleRow(el.priceTaxableRow, false);
      toggleRow(el.priceCgstRow, false);
      toggleRow(el.priceSgstRow, false);
      toggleRow(el.priceIgstRow, false);
      toggleRow(el.priceGstRow, gExtra > 0);
      if (el.priceGstLabel) el.priceGstLabel.textContent = 'GST';
      if (el.priceGst) el.priceGst.textContent = rupee(gExtra);
      if (el.priceGstNote) {
        const showNote = !!(cfg.rules.hasGstin && cfg.rules.inclusive && cfg.rules.gstRate > 0);
        el.priceGstNote.classList.toggle('hidden', !showNote);
        el.priceGstNote.textContent = showNote
          ? 'Enter delivery state to see CGST/SGST or IGST on this order.'
          : '';
      }
    }
    if (el.priceShipLabel) {
      const rate = rules[method] || 0;
      const mult = shipping && rules.perItem !== false && count > 1 ? ` (${rupee(rate)} × ${count})` : '';
      el.priceShipLabel.innerHTML = 'Shipping' + mult;
    }
    if (el.priceShipping) {
      if (shipping) {
        el.priceShipping.textContent = rupee(shipping);
        el.priceShipping.className = '';
      } else {
        el.priceShipping.textContent = 'FREE';
        el.priceShipping.className = 'font-semibold text-emerald-600';
      }
    }
    if (el.priceGrand) el.priceGrand.textContent = rupee(g);
    if (el.stickyGrand) el.stickyGrand.textContent = rupee(g);
    if (el.stickyMeta) {
      el.stickyMeta.textContent = count + ' item' + (count === 1 ? '' : 's') + (shipping ? ' + shipping' : '');
    }

    const toFree = !coupon?.freeShipping && rules.freeAbove > 0 && t - d < rules.freeAbove
      ? rules.freeAbove - (t - d) : 0;
    if (el.bannerFree) {
      el.bannerFree.classList.toggle('hidden', !(toFree > 0));
      el.bannerFree.textContent = toFree > 0 ? 'Add ' + rupee(toFree) + ' for FREE delivery' : '';
    }
    const short = rules.minOrder > 0 && t < rules.minOrder ? rules.minOrder - t : 0;
    if (el.bannerMin) {
      el.bannerMin.classList.toggle('hidden', !(short > 0));
      el.bannerMin.textContent = short > 0 ? 'Minimum order is ' + rupee(rules.minOrder) + '.' : '';
    }
    if (el.bannerClosed) {
      el.bannerClosed.classList.toggle('hidden', !rules.closed);
      el.bannerClosed.textContent = rules.closed || '';
    }
    const errMsg = sqErr;
    [el.bannerErr, el.stickyErr].forEach((node) => {
      if (!node) return;
      node.classList.toggle('hidden', !errMsg);
      node.textContent = errMsg || '';
    });

    const blocked = !!rules.closed || short > 0;
    const payLabel = (cfg.cta && cfg.cta[method]) || 'Place order';
    let ctaHtml = '';
    if (busy) ctaHtml = ICON.spin;
    else if (rules.closed) ctaHtml = '<span>Store is closed</span>';
    else if (short > 0) ctaHtml = '<span>Add ' + rupee(short) + ' more</span>';
    else ctaHtml = ICON.lock + '<span>' + payLabel + ' · ' + rupee(g) + '</span>';
    if (el.ctaDesktopInner) el.ctaDesktopInner.innerHTML = ctaHtml;
    if (el.ctaMobileInner) el.ctaMobileInner.innerHTML = ctaHtml;
    if (el.ctaDesktop) el.ctaDesktop.disabled = busy || blocked;
    if (el.ctaMobile) el.ctaMobile.disabled = busy || blocked;
  }

  function paintAll() {
    syncVisibility();
    if (!lines().length) return;
    paintLines();
    paintPayMethods();
    paintCoupons();
    paintPrices();
  }

  let quoteTimer = 0;
  function scheduleQuote() {
    clearTimeout(quoteTimer);
    quoteTimer = setTimeout(runQuote, 250);
  }

  function destFields() {
    const pinEl = form.querySelector('[name="pincode"]');
    const cityEl = form.querySelector('[name="city"]');
    const stateEl = el.stateSel || form.querySelector('[name="state"]');
    return {
      pincode: pinEl ? String(pinEl.value || '').replace(/\D/g, '').slice(0, 6) : '',
      city: cityEl ? String(cityEl.value || '').trim() : '',
      state: stateEl ? String(stateEl.value || '').trim().slice(0, 2) : '',
    };
  }

  function runQuote() {
    const ls = lines();
    if (!ls.length) return;
    quoting = true;
    paintCoupons();
    const fd = new FormData();
    fd.set('action', 'quote');
    fd.set('items_json', JSON.stringify(ls));
    fd.set('pay_method', method);
    if (couponCode) fd.set('coupon', couponCode);
    const dest = destFields();
    if (dest.pincode) fd.set('pincode', dest.pincode);
    if (dest.city) fd.set('city', dest.city);
    if (dest.state) fd.set('state', dest.state);
    fetch(cfg.cartUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
      .then((r) => r.json())
      .then((j) => {
        quoting = false;
        if (j.quote) {
          sq = j.quote;
          if (j.digitalOnly != null) sq.digitalOnly = !!j.digitalOnly;
          if (j.hasDigital != null) sq.hasDigital = !!j.hasDigital;
          // Mixed bag wins over a wrong/stale digitalOnly flag from the server.
          if (!isDigitalOnly()) sq.digitalOnly = false;
          sqErr = '';
          coupon = j.coupon ?? null;
          if (couponCode && j.couponError) {
            couponErr = j.couponError;
            couponCode = '';
            coupon = null;
          } else if (j.coupon) {
            couponErr = '';
          }
          if (j.offers) offers = j.offers;
        } else {
          sq = null;
          sqErr = j.error || '';
        }
        paintAll();
        syncShipFields();
      })
      .catch(() => {
        quoting = false;
        paintCoupons();
      });
  }

  function onCartChange() {
    paintAll();
    scheduleQuote();
  }

  el.lines?.addEventListener('click', (e) => {
    const row = e.target.closest('[data-line]');
    if (!row || !window.AshwaCart) return;
    const i = Number(row.getAttribute('data-line'));
    const ls = lines();
    const l = ls[i];
    if (!l) return;
    if (e.target.closest('[data-remove]')) return AshwaCart.remove(i);
    if (e.target.closest('[data-qty-down]')) {
      if (l.digital) return AshwaCart.remove(i);
      return l.qty > 1 ? AshwaCart.setQty(i, l.qty - 1) : AshwaCart.remove(i);
    }
    if (e.target.closest('[data-qty-up]')) {
      if (l.digital) return;
      return AshwaCart.setQty(i, l.qty + 1);
    }
  });

  el.payMethods?.addEventListener('change', (e) => {
    const t = e.target;
    if (t.name !== 'pay_method') return;
    method = t.value;
    paintPayMethods();
    scheduleQuote();
  });

  el.couponInput?.addEventListener('input', () => {
    el.couponInput.value = el.couponInput.value.toUpperCase().replace(/\s+/g, '');
    couponErr = '';
    if (el.couponApply) el.couponApply.disabled = !el.couponInput.value;
    paintCoupons();
  });
  el.couponInput?.addEventListener('keydown', (e) => {
    if (e.key === 'Enter') {
      e.preventDefault();
      if (el.couponInput.value) {
        couponCode = el.couponInput.value;
        scheduleQuote();
      }
    }
  });
  el.couponApply?.addEventListener('click', () => {
    if (!el.couponInput?.value) return;
    couponCode = el.couponInput.value;
    scheduleQuote();
  });
  el.couponRemove?.addEventListener('click', () => {
    couponCode = '';
    coupon = null;
    couponErr = '';
    if (el.couponInput) el.couponInput.value = '';
    scheduleQuote();
  });
  el.couponOffers?.addEventListener('click', (e) => {
    const b = e.target.closest('[data-offer]');
    if (!b) return;
    const code = b.getAttribute('data-offer');
    if (el.couponInput) el.couponInput.value = code;
    couponCode = code;
    scheduleQuote();
  });

  el.gstOpen?.addEventListener('click', () => {
    gstOpen = true;
    el.gstOpen.classList.add('hidden');
    el.gstPanel?.classList.remove('hidden');
    el.gstPanel?.classList.add('grid');
  });
  el.gstClose?.addEventListener('click', () => {
    gstOpen = false;
    if (el.gstin) el.gstin.value = '';
    el.gstOpen?.classList.remove('hidden');
    el.gstPanel?.classList.add('hidden');
    el.gstPanel?.classList.remove('grid');
    paintGstHint();
  });
  el.gstin?.addEventListener('input', () => {
    let v = el.gstin.value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 15);
    el.gstin.value = v;
    if (GSTIN_RE.test(v) && el.stateSel && !el.stateSel.value) {
      el.stateSel.value = v.slice(0, 2);
    }
    paintGstHint();
  });

  function paintGstHint() {
    if (!el.gstHint || !el.gstin) return;
    const v = el.gstin.value;
    const ok = GSTIN_RE.test(v);
    el.gstHint.className = 'text-[11.5px] sm:col-span-2' + (v && !ok ? ' text-[#ff3f6c]' : ' text-muted');
    if (v && !ok) el.gstHint.textContent = 'GSTIN has 15 characters — check it, or clear it to skip.';
    else if (ok) el.gstHint.textContent = '✓ Your GSTIN and business name will be printed on the tax invoice.';
    else el.gstHint.textContent = 'Your GSTIN and business name will be printed on the tax invoice.';
  }

  document.querySelectorAll('[data-pincode]').forEach((inp) => {
    inp.addEventListener('input', () => {
      inp.value = inp.value.replace(/\D/g, '').slice(0, 6);
      scheduleQuote();
    });
  });
  const cityInp = form.querySelector('[name="city"]');
  if (cityInp) cityInp.addEventListener('input', scheduleQuote);
  if (el.stateSel) el.stateSel.addEventListener('change', scheduleQuote);

  function showDone(orderNo, total, method, extra) {
    placed = true;
    const payNote = method === 'upi' ? ' after checking your UPI payment' : '';
    const downloads = Array.isArray(extra?.downloads) ? extra.downloads : [];
    const pending = !!extra?.downloadsPending;
    let dlHtml = '';
    if (downloads.length) {
      dlHtml = `<div class="mt-6 rounded-2xl border border-border bg-card p-4 text-left">
        <p class="text-sm font-bold">Your downloads</p>
        <ul class="mt-2 space-y-2">${downloads.map((d) =>
          `<li><a class="inline-flex items-center gap-2 text-sm font-semibold text-accent underline underline-offset-2" href="${esc(d.url)}" rel="noopener">${esc(d.name || 'Download')}</a>
           <span class="block text-[11px] text-muted">${esc(d.product || '')}</span></li>`
        ).join('')}</ul>
      </div>`;
    } else if (pending) {
      const pendingMsg = method === 'cod'
        ? 'Digital downloads stay locked while the order is processing — they unlock after payment is confirmed (COD collected).'
        : (method === 'upi'
          ? 'Digital downloads unlock after your UPI payment is verified.'
          : 'Digital downloads unlock when payment is confirmed.');
      dlHtml = `<p class="mt-5 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800">${pendingMsg}</p>`;
    }
    const doneHtml = `<section class="mx-auto max-w-md px-5 py-16 text-center" data-order-done>
      <div class="mx-auto grid size-20 place-items-center rounded-full bg-emerald-500/10 text-emerald-500"><svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-10"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg></div>
      <h1 class="mt-6 font-display text-3xl font-extrabold">Order placed!</h1>
      <p class="mt-2 text-muted">Order <b class="text-foreground">#${esc(orderNo)}</b> · ${rupee(total)}</p>
      <p class="mt-4 text-sm text-muted">${esc(cfg.storeName)} will confirm your order shortly${payNote}. Keep your phone handy.</p>
      ${dlHtml}
      <a href="${esc(cfg.shopUrl)}" class="mt-8 inline-block rounded-pill bg-foreground px-7 py-3.5 text-sm font-bold text-background">Continue shopping</a>
    </section>`;
    document.querySelector('[data-cart-sticky]')?.remove();
    const root = document.getElementById('cart-root');
    if (root) root.innerHTML = doneHtml;
    else {
      emptyEl.hidden = true;
      form.outerHTML = doneHtml;
    }
    try { AshwaCart.clear(); } catch (_) {}
    window.scrollTo({ top: 0 });
  }

  const createCb = form.querySelector('[data-create-account]');
  const createFields = form.querySelector('[data-create-account-fields]');
  function syncCreateAccount() {
    if (!createCb || !createFields) return;
    const on = !!createCb.checked;
    createFields.classList.toggle('hidden', !on);
    createFields.querySelectorAll('input').forEach((inp) => {
      if (on) inp.setAttribute('required', 'required');
      else inp.removeAttribute('required');
    });
  }
  if (createCb) {
    createCb.addEventListener('change', syncCreateAccount);
    syncCreateAccount();
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (busy) return;

    const emailInp = form.querySelector('[name=email]');
    const emailVal = String(emailInp?.value || '').trim();
    if (!emailVal || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailVal)) {
      const msg = 'Enter a valid email — you’ll use it to log in and track orders.';
      if (el.bannerErr) { el.bannerErr.textContent = msg; el.bannerErr.classList.remove('hidden'); }
      if (el.stickyErr) { el.stickyErr.textContent = msg; el.stickyErr.classList.remove('hidden'); }
      emailInp?.focus();
      return;
    }
    if (createCb && createCb.checked) {
      const p1 = String(form.querySelector('[name=password]')?.value || '');
      const p2 = String(form.querySelector('[name=password2]')?.value || '');
      if (p1.length < 8) {
        const msg = 'Choose a password of at least 8 characters to create your account.';
        if (el.bannerErr) { el.bannerErr.textContent = msg; el.bannerErr.classList.remove('hidden'); }
        if (el.stickyErr) { el.stickyErr.textContent = msg; el.stickyErr.classList.remove('hidden'); }
        return;
      }
      if (p1 !== p2) {
        const msg = 'Passwords do not match.';
        if (el.bannerErr) { el.bannerErr.textContent = msg; el.bannerErr.classList.remove('hidden'); }
        if (el.stickyErr) { el.stickyErr.textContent = msg; el.stickyErr.classList.remove('hidden'); }
        return;
      }
    }

    busy = true;
    paintPrices();
    if (el.itemsJson) el.itemsJson.value = JSON.stringify(lines());
    if (el.couponHidden) el.couponHidden.value = coupon?.code || couponCode || '';

    const fd = new FormData(form);
    fd.set('ajax', '1');
    fd.set('items_json', JSON.stringify(lines()));
    fd.set('coupon', coupon?.code || couponCode || '');
    fd.set('pay_method', method);

    try {
      const r = await fetch(cfg.cartUrl, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
      });
      const j = await r.json().catch(() => ({}));
      if (!r.ok) {
        busy = false;
        paintPrices();
        if (j.login && cfg.loginUrl) {
          window.location.href = cfg.loginUrl;
          return;
        }
        if (j.coupon) {
          couponCode = '';
          coupon = null;
          couponErr = j.error || "This coupon can't be used.";
          scheduleQuote();
        }
        const msg = j.error || 'Could not place the order.';
        if (el.bannerErr) { el.bannerErr.textContent = msg; el.bannerErr.classList.remove('hidden'); }
        if (el.stickyErr) { el.stickyErr.textContent = msg; el.stickyErr.classList.remove('hidden'); }
        return;
      }
      if (j.gateway && typeof window.AshwaGateway === 'function') {
        window.AshwaGateway({
          gateway: j.gateway,
          orderNo: j.orderNo,
          total: j.subtotal || j.total,
          method,
          form,
          storeName: cfg.storeName,
          showDone: (orderNo, total, payMethod, extra) => {
            busy = false;
            showDone(orderNo, total, payMethod, extra);
          },
          fail: (msg) => {
            busy = false;
            paintPrices();
            if (el.bannerErr) { el.bannerErr.textContent = msg; el.bannerErr.classList.remove('hidden'); }
            if (el.stickyErr) { el.stickyErr.textContent = msg; el.stickyErr.classList.remove('hidden'); }
          },
        });
        return;
      }
      busy = false;
      showDone(j.orderNo, j.subtotal || j.total, method, {
        downloads: j.downloads || [],
        downloadsPending: !!j.downloadsPending,
      });
    } catch (_) {
      busy = false;
      paintPrices();
      if (el.bannerErr) {
        el.bannerErr.textContent = 'Network error. Please try again.';
        el.bannerErr.classList.remove('hidden');
      }
    }
  });

  function init() {
    if (document.querySelector('input[name=pay_method]:checked')) {
      method = document.querySelector('input[name=pay_method]:checked').value;
    }
    syncVisibility();
    if (!lines().length) return;
    paintAll();
    scheduleQuote();
    const title = document.querySelector('[data-cart-title]');
    const hash = window.location.hash;
    if (hash === '#address') {
      if (title) title.childNodes[0].textContent = 'Checkout ';
      setTimeout(() => document.getElementById('address')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 150);
    } else {
      if (title) title.childNodes[0].textContent = 'Your bag ';
      if (hash === '#bag') {
        setTimeout(() => document.getElementById('bag')?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 150);
      }
    }
  }

  window.addEventListener('ashwa-cart', onCartChange);

  function boot() {
    if (!window.AshwaCart) {
      window.setTimeout(boot, 20);
      return;
    }
    init();
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();