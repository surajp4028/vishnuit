/**
 * Options & variants editor — port of Vishnuit ProductEditor options section.
 * Keys use "Name:Value / Name:Value" to match storefront product.php.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-prod-variants]');
  if (!root) return;

  var inputCls = root.getAttribute('data-input') || '';
  var attrs = [];
  try { attrs = JSON.parse(root.getAttribute('data-attributes') || '[]'); } catch (e) {}
  var options = [];
  var variantsMap = {};
  try { options = JSON.parse(root.getAttribute('data-options') || '[]'); } catch (e) { options = []; }
  try {
    (JSON.parse(root.getAttribute('data-variants') || '[]') || []).forEach(function (v) {
      if (v && v.key) variantsMap[v.key] = { price: v.price == null ? '' : String(v.price), stock: v.stock == null ? '' : String(v.stock), sku: v.sku || '' };
    });
  } catch (e) {}

  var optsIn = document.getElementById('prod-options-json');
  var varsIn = document.getElementById('prod-variants-json');
  var stockRow = document.getElementById('prod-stock-row');
  var bulkStock = '';

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  function cartesian(opts) {
    var lists = opts.filter(function (o) { return o.name && o.values && o.values.length; });
    if (!lists.length) return [];
    return lists.reduce(function (acc, o) {
      var vals = o.values;
      if (!acc.length) {
        return vals.map(function (v) { return o.name + ':' + v; });
      }
      return acc.flatMap(function (a) {
        return vals.map(function (v) { return a + ' / ' + o.name + ':' + v; });
      });
    }, []);
  }

  function syncHidden() {
    var clean = options.map(function (o) {
      var row = { name: String(o.name || '').trim(), values: (o.values || []).filter(Boolean) };
      if (o.swatches && Object.keys(o.swatches).length) row.swatches = o.swatches;
      return row;
    }).filter(function (o) { return o.name && o.values.length; });
    var keys = cartesian(clean);
    var list = keys.map(function (k) {
      var cur = variantsMap[k] || { price: '', stock: '', sku: '' };
      return {
        key: k,
        price: cur.price === '' ? null : Number(cur.price),
        stock: cur.stock === '' ? null : Number(cur.stock),
        sku: cur.sku || null
      };
    });
    if (optsIn) optsIn.value = JSON.stringify(clean);
    if (varsIn) varsIn.value = JSON.stringify(list);
    if (stockRow) stockRow.classList.toggle('hidden', keys.length > 0);
  }

  function paint() {
    syncHidden();
    var clean = options.map(function (o) {
      return { name: String(o.name || '').trim(), values: (o.values || []).slice(), swatches: o.swatches || {} };
    });
    var keys = cartesian(clean.filter(function (o) { return o.name && o.values.length; }));
    var unused = attrs.filter(function (a) {
      return !options.some(function (o) { return String(o.name || '').trim().toLowerCase() === String(a.name || '').toLowerCase(); });
    });

    var html = '';
    options.forEach(function (o, i) {
      var lib = attrs.find(function (a) { return String(a.name || '').toLowerCase() === String(o.name || '').trim().toLowerCase(); });
      var suggestions = lib ? (lib.values || []).filter(function (v) { return (o.values || []).indexOf(v) < 0; }) : [];
      html += '<div class="space-y-2.5 rounded-2xl bg-foreground/[.025] p-3" data-opt-i="' + i + '">' +
        '<div class="flex items-center gap-2">' +
        '<input data-opt-name value="' + esc(o.name) + '" list="attr-names" placeholder="Option name, e.g. Size" class="' + inputCls + ' py-2 font-semibold">' +
        '<button type="button" data-opt-rm aria-label="Remove option" class="grid size-10 shrink-0 place-items-center rounded-full text-muted hover:bg-foreground/10">✕</button>' +
        '</div>' +
        '<div class="flex flex-wrap gap-1.5" data-vals>' +
        (o.values || []).map(function (v) {
          return '<span class="inline-flex items-center gap-1 rounded-full border border-border bg-background px-2.5 py-1 text-xs font-semibold">' +
            esc(v) + ' <button type="button" data-val-rm="' + esc(v) + '" class="text-muted hover:text-foreground">×</button></span>';
        }).join('') +
        '</div>' +
        '<div class="flex gap-2"><input data-val-add placeholder="Add value + Enter" class="' + inputCls + ' py-2 text-sm"><button type="button" data-val-add-btn class="rounded-full border border-border px-3 text-xs font-bold">Add</button></div>' +
        (suggestions.length ? '<div class="flex flex-wrap items-center gap-1.5 text-xs"><span class="text-muted">From library:</span>' +
          suggestions.map(function (v) {
            return '<button type="button" data-sug="' + esc(v) + '" class="rounded-full border border-dashed border-border px-2.5 py-1 font-semibold text-muted hover:border-foreground/40 hover:text-foreground">+ ' + esc(v) + '</button>';
          }).join('') + '</div>' : '') +
        '</div>';
    });

    html += '<datalist id="attr-names">' + attrs.map(function (a) { return '<option value="' + esc(a.name) + '">'; }).join('') + '</datalist>';

    if (options.length < 3) {
      html += '<div class="flex flex-wrap items-center gap-2">';
      unused.slice(0, 6).forEach(function (a) {
        html += '<button type="button" data-add-attr="' + esc(a.name) + '" class="rounded-full bg-foreground px-3.5 py-2 text-xs font-bold text-background">+ ' + esc(a.name) + '</button>';
      });
      html += '<button type="button" data-add-custom class="rounded-full border border-border px-3.5 py-2 text-xs font-bold">+ Custom option</button></div>';
    }

    if (keys.length) {
      var total = null;
      var tracked = false;
      keys.forEach(function (k) {
        var s = (variantsMap[k] || {}).stock;
        if (s !== '' && s != null) { tracked = true; total = (total || 0) + Number(s); }
      });
      html += '<div class="overflow-hidden rounded-2xl border border-border">' +
        '<div class="flex flex-wrap items-center gap-2 border-b border-border bg-foreground/[.03] px-3 py-2">' +
        '<span class="text-xs font-semibold text-muted">' + keys.length + ' variants' + (tracked ? (' · ' + total + ' in stock') : '') + '</span>' +
        '<span class="ml-auto flex items-center gap-1.5 text-xs">' +
        '<input data-bulk value="' + esc(bulkStock) + '" inputmode="numeric" placeholder="Stock" class="w-16 rounded-lg border border-border bg-background px-2 py-1.5 text-xs outline-none">' +
        '<button type="button" data-bulk-set class="rounded-lg bg-foreground px-2.5 py-1.5 font-bold text-background">Set all</button></span></div>' +
        '<div class="hidden grid-cols-[1fr_88px_76px_110px] gap-2 px-3 py-2 text-[10.5px] font-bold tracking-wider text-muted uppercase sm:grid"><span>Variant</span><span>Price ₹</span><span>Stock</span><span>SKU</span></div>';
      keys.forEach(function (k) {
        var v = variantsMap[k] || { price: '', stock: '', sku: '' };
        var sold = v.stock === '0';
        html += '<div class="grid grid-cols-[1fr_76px_64px] items-center gap-2 border-t border-border px-3 py-2 sm:grid-cols-[1fr_88px_76px_110px]' + (sold ? ' bg-red-500/[.03]' : '') + '" data-vk="' + esc(k) + '">' +
          '<span class="truncate text-sm font-medium">' + esc(k) + (sold ? ' <span class="ml-1.5 text-[10px] font-bold text-red-500">SOLD OUT</span>' : '') + '</span>' +
          '<input data-vp="price" value="' + esc(v.price) + '" inputmode="decimal" placeholder="—" class="rounded-xl border border-border bg-background px-2.5 py-2 text-sm outline-none">' +
          '<input data-vp="stock" value="' + esc(v.stock) + '" inputmode="numeric" placeholder="∞" class="rounded-xl border border-border bg-background px-2.5 py-2 text-sm outline-none">' +
          '<input data-vp="sku" value="' + esc(v.sku) + '" placeholder="SKU" class="col-span-3 rounded-xl border border-border bg-background px-2.5 py-2 text-sm outline-none sm:col-span-1">' +
          '</div>';
      });
      html += '</div>';
    }

    root.innerHTML = html;
  }

  root.addEventListener('click', function (e) {
    var t = e.target.closest('[data-opt-rm],[data-val-rm],[data-val-add-btn],[data-sug],[data-add-attr],[data-add-custom],[data-bulk-set]');
    if (!t) return;
    var box = t.closest('[data-opt-i]');
    var i = box ? Number(box.getAttribute('data-opt-i')) : -1;
    if (t.hasAttribute('data-opt-rm') && i >= 0) { options.splice(i, 1); paint(); return; }
    if (t.hasAttribute('data-val-rm') && i >= 0) {
      var rm = t.getAttribute('data-val-rm');
      options[i].values = (options[i].values || []).filter(function (v) { return v !== rm; });
      paint(); return;
    }
    if (t.hasAttribute('data-val-add-btn') && i >= 0) {
      var inp = box.querySelector('[data-val-add]');
      var val = (inp && inp.value || '').trim();
      if (val && (options[i].values || []).indexOf(val) < 0) {
        options[i].values = (options[i].values || []).concat([val]);
      }
      paint(); return;
    }
    if (t.hasAttribute('data-sug') && i >= 0) {
      var sv = t.getAttribute('data-sug');
      if ((options[i].values || []).indexOf(sv) < 0) options[i].values = (options[i].values || []).concat([sv]);
      paint(); return;
    }
    if (t.hasAttribute('data-add-attr')) {
      var an = t.getAttribute('data-add-attr');
      var a = attrs.find(function (x) { return x.name === an; });
      if (a) options.push({ name: a.name, values: (a.values || []).slice(), swatches: Object.assign({}, a.swatches || {}) });
      paint(); return;
    }
    if (t.hasAttribute('data-add-custom')) {
      options.push({ name: '', values: [], swatches: {} });
      paint(); return;
    }
    if (t.hasAttribute('data-bulk-set')) {
      var b = root.querySelector('[data-bulk]');
      bulkStock = b ? b.value.replace(/\D/g, '') : '';
      if (bulkStock === '') return;
      Object.keys(variantsMap).forEach(function (k) { variantsMap[k].stock = bulkStock; });
      // also set for current keys not yet in map
      paint();
      cartesian(options.filter(function (o) { return o.name && o.values && o.values.length; })).forEach(function (k) {
        variantsMap[k] = variantsMap[k] || { price: '', stock: '', sku: '' };
        variantsMap[k].stock = bulkStock;
      });
      paint();
    }
  });

  root.addEventListener('change', function (e) {
    var el = e.target;
    var box = el.closest('[data-opt-i]');
    if (el.hasAttribute('data-opt-name') && box) {
      options[Number(box.getAttribute('data-opt-i'))].name = el.value;
      syncHidden();
      return;
    }
    var row = el.closest('[data-vk]');
    if (row && el.hasAttribute('data-vp')) {
      var k = row.getAttribute('data-vk');
      variantsMap[k] = variantsMap[k] || { price: '', stock: '', sku: '' };
      var field = el.getAttribute('data-vp');
      var val = el.value;
      if (field === 'price') val = val.replace(/[^\d.]/g, '');
      if (field === 'stock') val = val.replace(/\D/g, '');
      variantsMap[k][field] = val;
      syncHidden();
    }
  });

  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter') return;
    var el = e.target;
    if (!el.hasAttribute('data-val-add')) return;
    e.preventDefault();
    var box = el.closest('[data-opt-i]');
    if (!box) return;
    var btn = box.querySelector('[data-val-add-btn]');
    if (btn) btn.click();
  });

  // Keep maps for keys that leave and return
  var form = document.getElementById('prod-form');
  form && form.addEventListener('submit', function () { syncHidden(); });

  paint();
})();
