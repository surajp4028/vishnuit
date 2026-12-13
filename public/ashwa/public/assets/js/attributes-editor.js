/**
 * Exact port of Vishnuit AttributesManager + ValuesEditor
 * (src/components/seller/attributes.tsx) — same chips, colour swatch pickers, presets.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-attributes-manager]');
  if (!root || !window.AshwaColors) return;
  var C = window.AshwaColors;
  var listEl = root.querySelector('[data-attr-list]');
  var form = root.querySelector('[data-attr-form]');
  var payload = root.querySelector('[data-attr-payload]');
  var msg = root.querySelector('[data-attr-msg]');
  var card = 'rounded-[1.6rem] border border-border bg-card';
  var input = 'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';

  var list = [];
  try { list = JSON.parse(root.getAttribute('data-initial') || '[]'); } catch (e) { list = []; }
  if (!Array.isArray(list)) list = [];
  list = list.map(normalize);

  function normalize(a) {
    return {
      name: String((a && a.name) || ''),
      values: Array.isArray(a && a.values) ? a.values.slice() : [],
      swatches: Object.assign({}, (a && a.swatches) || {})
    };
  }
  function esc(s) {
    return String(s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  /** ValuesEditor */
  function renderValues(attr, ai) {
    var colour = C.isColourOption(attr.name);
    var chips = attr.values.map(function (val, vi) {
      var hex = C.hexFor(val, attr.swatches);
      var ring = colour && C.isLight(hex) ? ' ring-1 ring-black/15' : '';
      var swatch = colour
        ? '<label class="relative size-6 cursor-pointer overflow-hidden rounded-full' + ring + '" style="background:' + esc(hex) + '" title="Pick colour">' +
            '<input type="color" data-swatch-ai="' + ai + '" data-swatch-val="' + esc(val) + '" value="' + esc(hex) + '" class="absolute inset-0 cursor-pointer opacity-0" />' +
          '</label>'
        : '';
      return '<span class="inline-flex items-center gap-1.5 rounded-full border border-border bg-background py-1 pr-1.5 pl-1.5 text-[13px] font-semibold">' +
        swatch +
        '<input data-edit-val="' + ai + '" data-edit-i="' + vi + '" value="' + esc(val) + '" title="Edit value — updates every product using this attribute" class="max-w-28 bg-transparent outline-none ' + (colour ? 'min-w-10' : 'min-w-12 pl-1.5') + '" />' +
        '<button type="button" data-rm-val="' + ai + '" data-rm-i="' + vi + '" aria-label="Remove ' + esc(val) + '" class="grid size-5 place-items-center rounded-full text-muted hover:bg-foreground/10">' +
          '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-3"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>' +
        '</button></span>';
    }).join('');
    var ph = attr.values.length ? 'Add value…' : 'Type a value, press Enter';
    return '<div class="flex flex-wrap items-center gap-2" data-values="' + ai + '">' + chips +
      '<input data-add-val="' + ai + '" placeholder="' + esc(ph) + '" class="min-w-28 flex-1 rounded-full border border-dashed border-border bg-transparent px-3 py-1.5 text-[13px] outline-none focus:border-foreground/40" />' +
      '</div>';
  }

  function paint() {
    if (!listEl) return;
    listEl.innerHTML = list.map(function (a, i) {
      var colourHint = C.isColourOption(a.name) ? ' · tap a circle to set the exact colour' : '';
      var n = a.values.length;
      return '<div class="' + card + ' space-y-3 p-4 sm:p-5" data-attr-card="' + i + '">' +
        '<div class="flex items-center gap-2">' +
          '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4 shrink-0 text-muted"><path d="M13.172 2a2 2 0 0 1 1.414.586l6.71 6.71a2.4 2.4 0 0 1 0 3.408l-4.592 4.592a2.4 2.4 0 0 1-3.408 0l-6.71-6.71A2 2 0 0 1 6 9.172V3a1 1 0 0 1 1-1z"/><path d="M2 7v6.172a2 2 0 0 0 .586 1.414l6.71 6.71a2.4 2.4 0 0 0 3.191.193"/><circle cx="10.5" cy="6.5" r=".5" fill="currentColor"/></svg>' +
          '<input data-name="' + i + '" value="' + esc(a.name) + '" placeholder="Attribute name, e.g. Size" class="' + input + ' py-2 font-semibold" />' +
          '<button type="button" data-rm-attr="' + i + '" aria-label="Delete attribute" class="grid size-10 shrink-0 place-items-center rounded-full text-red-500 hover:bg-red-500/10">' +
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="size-4"><path d="M10 11v6"/><path d="M14 11v6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6"/><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/></svg>' +
          '</button>' +
        '</div>' +
        renderValues(a, i) +
        '<p class="text-xs text-muted">' + n + ' value' + (n === 1 ? '' : 's') + colourHint + '</p>' +
      '</div>';
    }).join('');

    // Hide used presets
    root.querySelectorAll('[data-preset]').forEach(function (btn) {
      try {
        var p = JSON.parse(btn.getAttribute('data-preset') || '{}');
        var used = list.some(function (a) { return a.name.toLowerCase() === String(p.name || '').toLowerCase(); });
        btn.hidden = used;
      } catch (e) {}
    });
    var wrap = root.querySelector('[data-attr-presets]');
    if (wrap) {
      var any = [...wrap.querySelectorAll('[data-preset]')].some(function (b) { return !b.hidden; });
      wrap.style.display = any ? '' : 'none';
    }
  }

  function addValues(ai, raw) {
    var attr = list[ai];
    if (!attr) return;
    var vals = String(raw || '').split(',').map(function (x) { return x.trim(); }).filter(Boolean)
      .filter(function (x) { return !attr.values.some(function (y) { return y.toLowerCase() === x.toLowerCase(); }); });
    if (!vals.length) return;
    attr.values = attr.values.concat(vals);
    paint();
    var inp = listEl.querySelector('[data-add-val="' + ai + '"]');
    if (inp) inp.focus();
  }

  listEl.addEventListener('click', function (e) {
    var rmA = e.target.closest('[data-rm-attr]');
    if (rmA) {
      list.splice(Number(rmA.getAttribute('data-rm-attr')), 1);
      paint();
      return;
    }
    var rmV = e.target.closest('[data-rm-val]');
    if (rmV) {
      var ai = Number(rmV.getAttribute('data-rm-val'));
      var vi = Number(rmV.getAttribute('data-rm-i'));
      var removed = list[ai].values[vi];
      list[ai].values.splice(vi, 1);
      if (list[ai].swatches && removed) delete list[ai].swatches[removed];
      paint();
    }
  });
  listEl.addEventListener('input', function (e) {
    var name = e.target.getAttribute('data-name');
    if (name != null) {
      list[Number(name)].name = e.target.value;
      return;
    }
    var editAi = e.target.getAttribute('data-edit-val');
    if (editAi != null) {
      var eai = Number(editAi);
      var evi = Number(e.target.getAttribute('data-edit-i'));
      var prev = list[eai].values[evi];
      var next = e.target.value;
      list[eai].values[evi] = next;
      if (list[eai].swatches && prev && prev !== next && list[eai].swatches[prev]) {
        list[eai].swatches[next] = list[eai].swatches[prev];
        delete list[eai].swatches[prev];
      }
      return;
    }
    var sw = e.target.getAttribute('data-swatch-ai');
    if (sw != null) {
      var ai = Number(sw);
      var val = e.target.getAttribute('data-swatch-val');
      list[ai].swatches = list[ai].swatches || {};
      list[ai].swatches[val] = e.target.value;
      var lab = e.target.closest('label');
      if (lab) {
        lab.style.background = e.target.value;
        lab.classList.toggle('ring-1', C.isLight(e.target.value));
        lab.classList.toggle('ring-black/15', C.isLight(e.target.value));
      }
    }
  });
  listEl.addEventListener('change', function (e) {
    if (e.target.getAttribute('data-name') != null) paint();
  });
  listEl.addEventListener('keydown', function (e) {
    var add = e.target.getAttribute('data-add-val');
    if (add == null) return;
    if (e.key === 'Enter' || e.key === ',') {
      e.preventDefault();
      addValues(Number(add), e.target.value);
      e.target.value = '';
    }
  });
  listEl.addEventListener('blur', function (e) {
    var add = e.target.getAttribute && e.target.getAttribute('data-add-val');
    if (add == null) return;
    if (e.target.value.trim()) {
      addValues(Number(add), e.target.value);
      e.target.value = '';
    }
  }, true);

  root.querySelector('[data-attr-new]')?.addEventListener('click', function () {
    list.push({ name: '', values: [], swatches: {} });
    paint();
  });
  root.querySelectorAll('[data-preset]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      try {
        var p = JSON.parse(btn.getAttribute('data-preset') || '{}');
        list.push({ name: p.name || '', values: (p.values || []).slice(), swatches: {} });
        paint();
      } catch (e) {}
    });
  });

  form?.addEventListener('submit', function () {
    if (payload) payload.value = JSON.stringify(list.filter(function (a) { return a.name.trim(); }));
  });

  paint();
})();
