/**
 * Theme / plugin search suggestions after 3 characters.
 * Mark the input with data-mp-suggest and pass items via
 * data-mp-items='[{"label":"Roar","slug":"vega","hint":"Ashwa"}]'
 * or window[data-mp-source] (global array name).
 */
(function () {
  var MIN = 3;
  var MAX = 8;

  function parseItems(input) {
    var raw = input.getAttribute('data-mp-items') || '';
    if (raw) {
      try {
        var parsed = JSON.parse(raw);
        return Array.isArray(parsed) ? parsed : [];
      } catch (e) {
        return [];
      }
    }
    var source = input.getAttribute('data-mp-source') || '';
    if (source && window[source] && Array.isArray(window[source])) {
      return window[source];
    }
    return [];
  }

  function norm(s) {
    return String(s || '')
      .toLowerCase()
      .replace(/\s+/g, ' ')
      .trim();
  }

  function matchScore(item, q) {
    var label = norm(item.label || item.name || '');
    var slug = norm(item.slug || '');
    var cat = norm(item.category || '');
    var hint = norm(item.hint || item.author || '');
    if (!label && !slug) return -1;
    if (label.indexOf(q) === 0 || slug.indexOf(q) === 0) return 0;
    if (label.indexOf(q) >= 0 || slug.indexOf(q) >= 0) return 1;
    if (cat.indexOf(q) >= 0 || hint.indexOf(q) >= 0) return 2;
    var words = (label + ' ' + slug + ' ' + cat + ' ' + hint).split(' ');
    for (var i = 0; i < words.length; i++) {
      if (words[i].indexOf(q) === 0) return 1;
    }
    return -1;
  }

  function filterItems(items, q) {
    var needle = norm(q);
    if (needle.length < MIN) return [];
    var scored = [];
    for (var i = 0; i < items.length; i++) {
      var score = matchScore(items[i], needle);
      if (score < 0) continue;
      scored.push({ score: score, item: items[i], i: i });
    }
    scored.sort(function (a, b) {
      if (a.score !== b.score) return a.score - b.score;
      return a.i - b.i;
    });
    return scored.slice(0, MAX).map(function (row) {
      return row.item;
    });
  }

  function ensureWrap(input) {
    var wrap = input.closest('[data-mp-suggest-wrap]');
    if (wrap) return wrap;
    wrap = document.createElement('div');
    wrap.className = 'ashwa-mp-suggest';
    wrap.setAttribute('data-mp-suggest-wrap', '');
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);
    var list = document.createElement('ul');
    list.className = 'ashwa-mp-suggest-list';
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    wrap.appendChild(list);
    return wrap;
  }

  function bind(input) {
    if (!input || input.dataset.mpBound === '1') return;
    input.dataset.mpBound = '1';
    input.setAttribute('autocomplete', 'off');
    input.setAttribute('aria-autocomplete', 'list');

    var items = parseItems(input);
    var wrap = ensureWrap(input);
    var list = wrap.querySelector('.ashwa-mp-suggest-list');
    var active = -1;

    function hide() {
      list.hidden = true;
      list.innerHTML = '';
      active = -1;
      input.removeAttribute('aria-activedescendant');
    }

    function apply(item) {
      var value = String(item.label || item.name || item.slug || '');
      input.value = value;
      hide();
      var form = input.form;
      if (form) {
        if (typeof form.requestSubmit === 'function') form.requestSubmit();
        else form.submit();
      }
    }

    function render(matches) {
      list.innerHTML = '';
      active = -1;
      if (!matches.length) {
        hide();
        return;
      }
      matches.forEach(function (item, idx) {
        var li = document.createElement('li');
        li.className = 'ashwa-mp-suggest-item';
        li.id = (input.id || 'mp-q') + '-opt-' + idx;
        li.setAttribute('role', 'option');
        var title = document.createElement('span');
        title.className = 'ashwa-mp-suggest-title';
        title.textContent = item.label || item.name || item.slug || '';
        li.appendChild(title);
        var meta = [item.category, item.hint || item.author].filter(Boolean).join(' · ');
        if (meta) {
          var sub = document.createElement('span');
          sub.className = 'ashwa-mp-suggest-meta';
          sub.textContent = meta;
          li.appendChild(sub);
        }
        li.addEventListener('mousedown', function (e) {
          e.preventDefault();
          apply(item);
        });
        list.appendChild(li);
      });
      list.hidden = false;
    }

    function refresh() {
      render(filterItems(items, input.value));
    }

    function move(delta) {
      var opts = list.querySelectorAll('.ashwa-mp-suggest-item');
      if (!opts.length || list.hidden) return;
      active = (active + delta + opts.length) % opts.length;
      opts.forEach(function (el, i) {
        el.classList.toggle('is-on', i === active);
      });
      var on = opts[active];
      if (on) input.setAttribute('aria-activedescendant', on.id);
    }

    input.addEventListener('input', refresh);
    input.addEventListener('focus', refresh);
    input.addEventListener('keydown', function (e) {
      if (list.hidden) return;
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        move(1);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        move(-1);
      } else if (e.key === 'Enter' && active >= 0) {
        var opts = list.querySelectorAll('.ashwa-mp-suggest-item');
        if (opts[active]) {
          e.preventDefault();
          opts[active].dispatchEvent(new MouseEvent('mousedown'));
        }
      } else if (e.key === 'Escape') {
        hide();
      }
    });
    input.addEventListener('blur', function () {
      window.setTimeout(hide, 120);
    });
  }

  function boot() {
    document.querySelectorAll('[data-mp-suggest]').forEach(bind);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
