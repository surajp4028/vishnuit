/**
 * Exact port of Vishnuit CouponsManager + CouponForm
 * (src/components/seller/coupons.tsx) — list cards, form sections, pickers.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-coupons-manager]');
  if (!root) return;

  var card = 'rounded-[1.6rem] border border-border bg-card';
  var input = 'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';
  var btnDark = 'inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-2.5 text-sm font-semibold text-background transition hover:opacity-90 disabled:opacity-50';
  var btnLight = 'inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-2.5 text-sm font-semibold transition hover:bg-foreground/5';
  var lbl = 'mb-1.5 block text-[13px] font-semibold';
  var hint = 'mt-1 block text-[11.5px] text-muted';
  var TYPES = [
    { k: 'percent', t: 'Percentage', d: 'e.g. 10% off' },
    { k: 'fixed_cart', t: 'Fixed amount', d: 'e.g. ₹200 off the order' },
    { k: 'fixed_item', t: 'Fixed per item', d: 'e.g. ₹50 off each item' }
  ];
  var csrf = root.getAttribute('data-csrf') || '';
  var apiBase = root.getAttribute('data-api') || '';
  var categories = [];
  var products = [];
  try { categories = JSON.parse(root.getAttribute('data-categories') || '[]'); } catch (e) {}
  try { products = JSON.parse(root.getAttribute('data-products') || '[]'); } catch (e) {}

  var list = [];
  try { list = JSON.parse(root.getAttribute('data-initial') || '[]'); } catch (e) { list = []; }
  var edit = null; // { id, f }
  var busy = false;
  var err = '';
  var copied = null;
  var moreRules = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function inr(n) { return '₹' + Number(n || 0).toLocaleString('en-IN'); }
  function dbDate(s) { return s ? new Date(String(s).replace(' ', 'T') + 'Z') : null; }
  function nice(s) {
    var d = dbDate(s);
    return d ? d.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' }) : '';
  }
  function summary(c) {
    var v = c.type === 'percent' ? (c.value + '% off') : c.type === 'fixed_item' ? (inr(c.value) + ' off each item') : (inr(c.value) + ' off');
    return [c.value ? v : null, c.free_shipping ? 'Free delivery' : null, c.max_discount ? ('up to ' + inr(c.max_discount)) : null, c.min_order ? ('min order ' + inr(c.min_order)) : null].filter(Boolean).join(' · ');
  }
  function status(c) {
    var now = new Date();
    if (!c.active) return { t: 'Off', cls: 'bg-foreground/10 text-muted' };
    if (c.ends_at && dbDate(c.ends_at) < now) return { t: 'Expired', cls: 'bg-red-500/10 text-red-600' };
    if (c.usage_limit != null && c.used >= c.usage_limit) return { t: 'Used up', cls: 'bg-amber-500/15 text-amber-700' };
    if (c.starts_at && dbDate(c.starts_at) > now) return { t: 'Scheduled', cls: 'bg-blue-500/10 text-blue-600' };
    return { t: 'Active', cls: 'bg-emerald-500/10 text-emerald-600' };
  }
  function blank() {
    return {
      code: '', description: '', type: 'percent', value: '', max_discount: '', min_order: '', max_order: '', free_shipping: false,
      rules: { categories: [], excludeCategories: [], products: [], excludeProducts: [], excludeSale: false },
      starts_at: '', ends_at: '', usage_limit: '', per_customer: '', first_order: false, show_on_store: false, active: true
    };
  }
  function istDay(s) {
    if (!s) return '';
    var d = dbDate(s);
    return d ? d.toLocaleDateString('en-CA', { timeZone: 'Asia/Kolkata' }) : '';
  }
  function fromCoupon(c) {
    var s = function (n) { return n == null ? '' : String(n); };
    return {
      code: c.code, description: c.description || '', type: c.type === 'fixed' ? 'fixed_cart' : c.type, value: s(c.value),
      max_discount: s(c.max_discount), min_order: s(c.min_order), max_order: s(c.max_order), free_shipping: !!c.free_shipping,
      rules: Object.assign({ categories: [], excludeCategories: [], products: [], excludeProducts: [], excludeSale: false }, c.rules || {}),
      starts_at: c.starts_at_day || istDay(c.starts_at), ends_at: c.ends_at_day || istDay(c.ends_at),
      usage_limit: s(c.usage_limit), per_customer: s(c.per_customer),
      first_order: !!c.first_order, show_on_store: !!c.show_on_store, active: !!c.active
    };
  }
  function randomCode() {
    var a = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    var out = 'SAVE';
    for (var i = 0; i < 5; i++) out += a[Math.floor(Math.random() * a.length)];
    return out;
  }

  async function run(url, method, body) {
    busy = true; err = ''; paint();
    try {
      var r = await fetch(url, {
        method: method,
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: body != null ? JSON.stringify(Object.assign({}, body, { csrf: csrf })) : undefined
      });
      var j = await r.json().catch(function () { return {}; });
      busy = false;
      if (r.ok && j.coupons) { list = j.coupons; return true; }
      err = j.error || 'Something went wrong.';
      paint();
      return false;
    } catch (e) {
      busy = false;
      err = 'Network error.';
      paint();
      return false;
    }
  }

  function icon(name, cls) {
    var paths = {
      plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
      ticket: '<path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"/><path d="M13 5v2"/><path d="M13 17v2"/><path d="M13 11v2"/>',
      copy: '<rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/>',
      check: '<path d="M20 6 9 17l-5-5"/>',
      pencil: '<path d="M21.174 6.812a1 1 0 0 0-3.986-3.987L3.842 16.174a2 2 0 0 0-.5.83l-1.321 4.352a.5.5 0 0 0 .623.622l4.353-1.32a2 2 0 0 0 .83-.497z"/><path d="m15 5 4 4"/>',
      trash: '<path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/>',
      x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
      shuffle: '<path d="m18 14 4 4-4 4"/><path d="m18 2 4 4-4 4"/><path d="M2 18h1.826a4 4 0 0 0 3.42-1.94l1.508-2.12A4 4 0 0 1 12.174 12H14"/><path d="M2 6h1.826a4 4 0 0 1 3.42 1.94l1.508 2.12A4 4 0 0 0 12.174 12H20"/>',
      search: '<circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/>',
      chevron: '<path d="m6 9 6 6 6-6"/>',
      loader: '<path d="M21 12a9 9 0 1 1-6.219-8.56"/>'
    };
    return '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="' + (cls || 'size-4') + '">' + (paths[name] || '') + '</svg>';
  }

  function moneyField(v, onAttr, ph, prefix) {
    return '<div class="flex items-center rounded-2xl border border-border bg-background pl-4 focus-within:border-foreground/40">' +
      '<span class="text-muted">' + esc(prefix) + '</span>' +
      '<input inputmode="decimal" data-f="' + onAttr + '" value="' + esc(v) + '" placeholder="' + esc(ph || '') + '" class="w-full bg-transparent px-2 py-3 text-[15px] outline-none" />' +
      '</div>';
  }
  function check2(on, attr, label, sub) {
    return '<label class="flex cursor-pointer items-start gap-3">' +
      '<input type="checkbox" data-f="' + attr + '" ' + (on ? 'checked' : '') + ' class="mt-0.5 size-5 shrink-0 accent-foreground" />' +
      '<span><span class="block text-sm font-semibold">' + esc(label) + '</span>' + (sub ? '<span class="block text-xs text-muted">' + esc(sub) + '</span>' : '') + '</span></label>';
  }
  function picker(label, sub, opts, value, ruleKey, empty) {
    var picked = opts.filter(function (o) { return value.indexOf(o.id) >= 0; });
    var chips = picked.map(function (o) {
      return '<span class="inline-flex items-center gap-1 rounded-full bg-foreground/5 py-1 pr-1.5 pl-3 text-xs font-semibold">' + esc(o.label) +
        '<button type="button" data-rm-pick="' + ruleKey + '" data-id="' + o.id + '" aria-label="Remove ' + esc(o.label) + '" class="grid size-5 place-items-center rounded-full hover:bg-foreground/10">' + icon('x', 'size-3') + '</button></span>';
    }).join('');
    var open = !!root._pickerOpen && root._pickerOpen[ruleKey];
    var q = (root._pickerQ && root._pickerQ[ruleKey]) || '';
    var shown = opts.filter(function (o) { return o.label.toLowerCase().indexOf(q.toLowerCase()) >= 0; }).slice(0, 100);
    var body = !opts.length
      ? '<p class="px-2 py-3 text-sm text-muted">' + esc(empty) + '</p>'
      : ((opts.length > 8 ? '<div class="mb-1 flex items-center gap-2 rounded-xl bg-foreground/5 px-3">' + icon('search', 'size-4 text-muted') + '<input data-pick-q="' + ruleKey + '" value="' + esc(q) + '" placeholder="Search" class="w-full bg-transparent py-2 text-sm outline-none" /></div>' : '') +
        '<div class="max-h-56 overflow-y-auto">' + shown.map(function (o) {
          return '<label class="flex cursor-pointer items-center gap-2.5 rounded-xl px-2 py-2 text-sm hover:bg-foreground/5">' +
            '<input type="checkbox" data-pick="' + ruleKey + '" data-id="' + o.id + '" ' + (value.indexOf(o.id) >= 0 ? 'checked' : '') + ' class="size-4 accent-foreground" />' + esc(o.label) + '</label>';
        }).join('') + '</div>');
    return '<div><span class="' + lbl + '">' + esc(label) + '</span>' +
      '<div class="flex flex-wrap gap-1.5">' + chips +
      '<button type="button" data-toggle-pick="' + ruleKey + '" class="inline-flex items-center gap-1 rounded-full border border-border px-3 py-1 text-xs font-semibold">' + (open ? 'Done' : (picked.length ? 'Change' : 'Choose')) + ' ' + icon('chevron', 'size-3.5 transition' + (open ? ' rotate-180' : '')) + '</button></div>' +
      (sub ? '<span class="' + hint + '">' + esc(sub) + '</span>' : '') +
      (open ? '<div class="mt-2 rounded-2xl border border-border p-2">' + body + '</div>' : '') +
      '</div>';
  }

  function paintList() {
    var html = '<button type="button" data-add class="' + btnDark + '">' + icon('plus') + ' Add coupon</button>';
    if (err) html += '<p class="rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600">' + esc(err) + '</p>';
    if (!list.length) {
      html += '<div class="' + card + ' px-6 py-12 text-center">' + icon('ticket', 'mx-auto size-10 text-muted') +
        '<p class="mt-3 font-display text-lg font-bold">No coupons yet</p>' +
        '<p class="mx-auto mt-1 max-w-sm text-sm text-muted">Create a code like WELCOME10 for first orders, or FESTIVE200 for ₹200 off. Customers type it at checkout.</p></div>';
    }
    html += '<div class="grid gap-3 md:grid-cols-2">';
    list.forEach(function (c) {
      var st = status(c);
      var scope = [
        c.rules.categories.length && (c.rules.categories.length + ' categor' + (c.rules.categories.length > 1 ? 'ies' : 'y')),
        c.rules.products.length && (c.rules.products.length + ' product' + (c.rules.products.length > 1 ? 's' : ''))
      ].filter(Boolean).join(' + ');
      html += '<div class="' + card + ' p-4" data-id="' + c.id + '">' +
        '<div class="flex items-start gap-3"><div class="min-w-0 flex-1">' +
        '<div class="flex flex-wrap items-center gap-2">' +
        '<button type="button" data-copy="' + c.id + '" class="inline-flex items-center gap-1.5 rounded-lg border border-dashed border-foreground/30 px-2.5 py-1 font-mono text-[15px] font-bold tracking-wide" title="Copy code">' +
        esc(c.code) + (copied === c.id ? icon('check', 'size-3.5 text-emerald-600') : icon('copy', 'size-3.5 text-muted')) + '</button>' +
        '<span class="rounded-full px-2 py-0.5 text-[11px] font-bold ' + st.cls + '">' + st.t + '</span></div>' +
        '<p class="mt-2 text-sm font-semibold">' + esc(summary(c)) + '</p>' +
        '<p class="mt-0.5 text-xs text-muted">' + esc(scope ? ('Only on ' + scope) : 'All products') + (c.first_order ? ' · First order only' : '') + (c.rules.excludeSale ? ' · Not on sale items' : '') + '</p>' +
        ((c.starts_at || c.ends_at) ? '<p class="text-xs text-muted">' + (c.starts_at ? ('From ' + nice(c.starts_at)) : '') + (c.starts_at && c.ends_at ? ' ' : '') + (c.ends_at ? ('till ' + nice(c.ends_at)) : '') + '</p>' : '') +
        '<p class="mt-2 text-xs text-muted"><b class="text-foreground">' + c.used + '</b>' + (c.usage_limit != null ? (' / ' + c.usage_limit) : '') + ' used' + (c.given > 0 ? (' · ' + inr(c.given) + ' discount given') : '') + '</p>' +
        '</div>' +
        '<button type="button" role="switch" aria-checked="' + !!c.active + '" data-toggle="' + c.id + '" class="relative h-6 w-11 shrink-0 rounded-full transition ' + (c.active ? 'bg-emerald-500' : 'bg-foreground/20') + '">' +
        '<span class="absolute top-0.5 size-5 rounded-full bg-white shadow transition-all ' + (c.active ? 'left-[22px]' : 'left-0.5') + '"></span></button></div>' +
        '<div class="mt-3 flex gap-2 border-t border-border pt-3">' +
        '<button type="button" data-edit="' + c.id + '" class="inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold hover:bg-foreground/5">' + icon('pencil', 'size-3.5') + ' Edit</button>' +
        '<button type="button" data-del="' + c.id + '" class="ml-auto inline-flex items-center gap-1 rounded-full px-3 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-500/10">' + icon('trash', 'size-3.5') + ' Delete</button>' +
        '</div></div>';
    });
    html += '</div>';
    return '<div class="space-y-4">' + html + '</div>';
  }

  function paintForm() {
    var f = edit.f;
    var isNew = !edit.id;
    var v = Number(f.value) || 0;
    var preview = summary({ type: f.type, value: v, max_discount: Number(f.max_discount) || null, min_order: Number(f.min_order) || null, free_shipping: f.free_shipping });
    moreRules = moreRules || !!(f.rules.excludeCategories.length || f.rules.excludeProducts.length || f.max_order);
    var types = TYPES.map(function (t) {
      return '<button type="button" data-type="' + t.k + '" class="rounded-2xl border px-4 py-3 text-left transition ' + (f.type === t.k ? 'border-foreground bg-foreground/[.04] ring-2 ring-foreground/10' : 'border-border') + '">' +
        '<span class="block text-sm font-bold">' + t.t + '</span><span class="block text-xs text-muted">' + t.d + '</span></button>';
    }).join('');
    return '<form data-coupon-form class="space-y-4 pb-20">' +
      '<div class="flex items-center gap-3"><button type="button" data-cancel class="grid size-10 place-items-center rounded-full border border-border" aria-label="Back">' + icon('x') + '</button>' +
      '<h2 class="font-display text-xl font-bold">' + (isNew ? 'New coupon' : ('Edit ' + esc(f.code))) + '</h2></div>' +

      '<section class="' + card + ' space-y-4 p-4 sm:p-5"><h2 class="font-display text-base font-bold">Coupon code</h2>' +
      '<div><label class="' + lbl + '" for="cp-code">Code customers type</label><div class="flex gap-2">' +
      '<input id="cp-code" data-f="code" value="' + esc(f.code) + '" placeholder="WELCOME10" maxlength="30" class="' + input + ' font-mono font-bold tracking-wide uppercase" />' +
      '<button type="button" data-gen class="' + btnLight + ' shrink-0 px-4" title="Make a random code">' + icon('shuffle') + '<span class="hidden sm:inline">Generate</span></button></div>' +
      '<span class="' + hint + '">3–30 letters or numbers. Not case-sensitive for customers.</span></div>' +
      '<div><label class="' + lbl + '" for="cp-desc">Note for you (optional)</label>' +
      '<input id="cp-desc" data-f="description" value="' + esc(f.description) + '" placeholder="e.g. Instagram launch offer" maxlength="200" class="' + input + '" /></div></section>' +

      '<section class="' + card + ' space-y-4 p-4 sm:p-5"><h2 class="font-display text-base font-bold">Discount</h2>' +
      '<div class="grid gap-2 sm:grid-cols-3">' + types + '</div>' +
      '<div class="grid gap-3 sm:grid-cols-2"><div><span class="' + lbl + '">' + (f.type === 'percent' ? 'Percentage off' : f.type === 'fixed_item' ? 'Amount off each item' : 'Amount off the order') + '</span>' +
      moneyField(f.value, 'value', f.type === 'percent' ? '10' : '200', f.type === 'percent' ? '%' : '₹') + '</div>' +
      (f.type === 'percent' ? '<div><span class="' + lbl + '">Maximum discount (optional)</span>' + moneyField(f.max_discount, 'max_discount', 'No limit', '₹') + '<span class="' + hint + '">e.g. 20% off, up to ₹300.</span></div>' : '') +
      '</div>' +
      check2(f.free_shipping, 'free_shipping', 'Free delivery', 'No delivery charge on orders that use this code (can be the only benefit — leave the amount 0).') +
      (preview ? '<p class="rounded-xl bg-emerald-500/10 px-3 py-2 text-[13px] font-semibold text-emerald-700">Customers get: ' + esc(preview) + '</p>' : '') +
      '</section>' +

      '<section class="' + card + ' space-y-4 p-4 sm:p-5"><h2 class="font-display text-base font-bold">Where it works</h2>' +
      picker('Only these categories', 'Leave empty for all. Sub-categories are included automatically.', categories, f.rules.categories, 'categories', 'No categories yet.') +
      picker('Only these products', "Works together with categories: a product counts if it's in either list.", products, f.rules.products, 'products', 'No products yet.') +
      check2(f.rules.excludeSale, 'rules.excludeSale', 'Not on items already on sale', 'Skips products that have a crossed-out (MRP) price.') +
      '<div class="grid gap-3 sm:grid-cols-2"><div><span class="' + lbl + '">Minimum order value (optional)</span>' + moneyField(f.min_order, 'min_order', 'No minimum', '₹') + '</div>' +
      (moreRules ? '<div><span class="' + lbl + '">Maximum order value (optional)</span>' + moneyField(f.max_order, 'max_order', 'No maximum', '₹') + '</div>' : '') + '</div>' +
      (moreRules
        ? picker('Never on these categories', '', categories, f.rules.excludeCategories, 'excludeCategories', 'No categories yet.') +
          picker('Never on these products', '', products, f.rules.excludeProducts, 'excludeProducts', 'No products yet.')
        : '<button type="button" data-more-rules class="text-[13px] font-semibold text-accent">+ More rules (exclude categories / products, maximum order)</button>') +
      '</section>' +

      '<section class="' + card + ' space-y-4 p-4 sm:p-5"><h2 class="font-display text-base font-bold">Limits &amp; dates</h2>' +
      '<div class="grid gap-3 sm:grid-cols-2">' +
      '<div><span class="' + lbl + '">Total uses (optional)</span><input inputmode="numeric" data-f="usage_limit" value="' + esc(f.usage_limit) + '" placeholder="Unlimited" class="' + input + '" /><span class="' + hint + '">e.g. first 100 orders only.</span></div>' +
      '<div><span class="' + lbl + '">Uses per customer (optional)</span><input inputmode="numeric" data-f="per_customer" value="' + esc(f.per_customer) + '" placeholder="Unlimited" class="' + input + '" /><span class="' + hint + '">Counted by mobile number.</span></div>' +
      '<div><label class="' + lbl + '" for="cp-from">Starts on (optional)</label><input id="cp-from" type="date" data-f="starts_at" value="' + esc(f.starts_at) + '" class="' + input + '" /></div>' +
      '<div><label class="' + lbl + '" for="cp-to">Ends on (optional)</label><input id="cp-to" type="date" data-f="ends_at" value="' + esc(f.ends_at) + '" ' + (f.starts_at ? 'min="' + esc(f.starts_at) + '"' : '') + ' class="' + input + '" /><span class="' + hint + '">Works till 11:59 PM that day.</span></div>' +
      '</div>' +
      check2(f.first_order, 'first_order', 'First order only', "Only for customers who haven't ordered from your store before (by mobile number).") +
      '</section>' +

      '<section class="' + card + ' space-y-4 p-4 sm:p-5"><h2 class="font-display text-base font-bold">Visibility</h2>' +
      check2(f.show_on_store, 'show_on_store', 'Show this offer at checkout', 'Customers see the code as an offer and can apply it with one tap. Off = secret code (share it yourself on Instagram / WhatsApp).') +
      check2(f.active, 'active', 'Coupon is on') +
      '</section>' +

      (err ? '<p class="rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600">' + esc(err) + '</p>' : '') +
      '<div class="sticky bottom-20 z-10 flex gap-2 lg:bottom-4">' +
      '<button type="button" data-cancel class="' + btnLight + '">Cancel</button>' +
      '<button type="submit" ' + (busy ? 'disabled' : '') + ' class="' + btnDark + ' flex-1 sm:flex-none">' + (busy ? icon('loader', 'size-4 animate-spin') : icon('check')) + ' ' + (isNew ? 'Create coupon' : 'Save changes') + '</button>' +
      '</div></form>';
  }

  function paint() {
    root.innerHTML = edit ? paintForm() : paintList();
  }

  function setF(key, val) {
    if (!edit) return;
    if (key.indexOf('rules.') === 0) {
      var rk = key.slice(6);
      edit.f.rules[rk] = val;
    } else {
      edit.f[key] = val;
    }
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-add],[data-edit],[data-del],[data-toggle],[data-copy],[data-cancel],[data-gen],[data-type],[data-more-rules],[data-toggle-pick],[data-rm-pick]');
    if (!t) return;
    if (t.hasAttribute('data-add')) { edit = { id: null, f: blank() }; moreRules = false; err = ''; root._pickerOpen = {}; paint(); return; }
    if (t.hasAttribute('data-edit')) {
      var c = list.find(function (x) { return x.id === Number(t.getAttribute('data-edit')); });
      if (c) { edit = { id: c.id, f: fromCoupon(c) }; moreRules = false; err = ''; root._pickerOpen = {}; paint(); }
      return;
    }
    if (t.hasAttribute('data-del')) {
      var id = Number(t.getAttribute('data-del'));
      var cp = list.find(function (x) { return x.id === id; });
      if (cp && confirm('Delete coupon ' + cp.code + '? Orders that already used it keep their discount.')) {
        run(apiBase + '/' + id, 'DELETE').then(function () { paint(); });
      }
      return;
    }
    if (t.hasAttribute('data-toggle')) {
      var tid = Number(t.getAttribute('data-toggle'));
      var cur = list.find(function (x) { return x.id === tid; });
      if (cur) run(apiBase + '/' + tid, 'PATCH', { active: !cur.active }).then(function () { paint(); });
      return;
    }
    if (t.hasAttribute('data-copy')) {
      var cid = Number(t.getAttribute('data-copy'));
      var cc = list.find(function (x) { return x.id === cid; });
      if (cc) {
        navigator.clipboard && navigator.clipboard.writeText(cc.code);
        copied = cid; paint();
        setTimeout(function () { copied = null; paint(); }, 1500);
      }
      return;
    }
    if (t.hasAttribute('data-cancel')) { edit = null; err = ''; paint(); return; }
    if (t.hasAttribute('data-gen')) { setF('code', randomCode()); paint(); return; }
    if (t.hasAttribute('data-type')) { setF('type', t.getAttribute('data-type')); paint(); return; }
    if (t.hasAttribute('data-more-rules')) { moreRules = true; paint(); return; }
    if (t.hasAttribute('data-toggle-pick')) {
      var pk = t.getAttribute('data-toggle-pick');
      root._pickerOpen = root._pickerOpen || {};
      root._pickerOpen[pk] = !root._pickerOpen[pk];
      paint();
      return;
    }
    if (t.hasAttribute('data-rm-pick')) {
      var rk = t.getAttribute('data-rm-pick');
      var rid = Number(t.getAttribute('data-id'));
      edit.f.rules[rk] = edit.f.rules[rk].filter(function (x) { return x !== rid; });
      paint();
    }
  });

  root.addEventListener('input', function (e) {
    var el = e.target;
    if (el.hasAttribute('data-f')) {
      var key = el.getAttribute('data-f');
      var val = el.type === 'checkbox' ? el.checked : el.value;
      if (key === 'code') val = String(val).toUpperCase().replace(/\s+/g, '');
      if (key === 'value' || key === 'max_discount' || key === 'min_order' || key === 'max_order') val = String(val).replace(/[^\d.]/g, '');
      if (key === 'usage_limit' || key === 'per_customer') val = String(val).replace(/\D/g, '');
      setF(key, val);
      if (key === 'type' || key === 'free_shipping' || key === 'value' || key === 'max_discount' || key === 'min_order') {
        // live preview — soft re-paint only for checkboxes/types handled elsewhere
      }
      return;
    }
    if (el.hasAttribute('data-pick-q')) {
      root._pickerQ = root._pickerQ || {};
      root._pickerQ[el.getAttribute('data-pick-q')] = el.value;
      paint();
      var focus = root.querySelector('[data-pick-q="' + el.getAttribute('data-pick-q') + '"]');
      if (focus) { focus.focus(); focus.selectionStart = focus.selectionEnd = focus.value.length; }
    }
  });
  root.addEventListener('change', function (e) {
    var el = e.target;
    if (el.hasAttribute('data-f') && el.type === 'checkbox') {
      setF(el.getAttribute('data-f'), el.checked);
      paint();
      return;
    }
    if (el.hasAttribute('data-pick')) {
      var rk = el.getAttribute('data-pick');
      var id = Number(el.getAttribute('data-id'));
      var arr = edit.f.rules[rk].slice();
      if (el.checked) { if (arr.indexOf(id) < 0) arr.push(id); }
      else arr = arr.filter(function (x) { return x !== id; });
      edit.f.rules[rk] = arr;
      paint();
    }
  });
  root.addEventListener('submit', function (e) {
    if (!e.target.matches('[data-coupon-form]')) return;
    e.preventDefault();
    if (!edit) return;
    var url = edit.id ? (apiBase + '/' + edit.id) : apiBase;
    var method = edit.id ? 'PATCH' : 'POST';
    run(url, method, edit.f).then(function (ok) {
      if (ok) { edit = null; paint(); }
    });
  });

  paint();
})();
