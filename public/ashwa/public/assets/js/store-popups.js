/**
 * Storefront promotional popups.
 *
 * Markup is class-based (.ashwa-pop*) and styled in ashwa-extras.css through CSS variables
 * (--pop-bg, --pop-fg, --pop-accent, --pop-radius), so a theme restyles popups with plain CSS.
 * Corners follow the theme's radius tokens: "soft"/"round" become 0 on a sharp theme.
 */
(function () {
  'use strict';
  var node = document.getElementById('ashwa-popups');
  if (!node) return;
  var data = { items: [], home: false };
  try {
    data = JSON.parse(node.textContent || '{}');
  } catch (e) {
    return;
  }
  var items = Array.isArray(data.items) ? data.items : [];
  if (!items.length) return;
  var inPreview = window.self !== window.top;
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function seenKey(id) {
    return 'ashwa-popup-' + id;
  }
  function readCount(id) {
    try {
      return Number(localStorage.getItem(seenKey(id)) || '0') || 0;
    } catch (e) {
      return 0;
    }
  }
  function bump(id) {
    try {
      localStorage.setItem(seenKey(id), String(readCount(id) + 1));
    } catch (e) {}
  }
  function allowed(p) {
    if (p.pages === 'home' && !data.home) return false;
    if (inPreview || p.frequency === 'always') return true;
    var n = readCount(p.id);
    if (p.frequency === 'once') return n < 1;
    if (p.frequency === 'times') return n < Math.max(1, Number(p.frequencyCount) || 1);
    return true;
  }
  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }
  function hex(v, fb) {
    return /^#[0-9a-f]{6}$/i.test(String(v || '')) ? String(v) : fb;
  }
  /** Readable text on the accent button: dark text on light accents (gold, yellow), white otherwise. */
  function onAccent(h) {
    var n = parseInt(h.slice(1), 16);
    var r = (n >> 16) & 255, g = (n >> 8) & 255, b = n & 255;
    return (0.299 * r + 0.587 * g + 0.114 * b) > 165 ? '#111111' : '#ffffff';
  }
  function choicesOf(p) {
    return Array.isArray(p.choices) ? p.choices.filter(Boolean).slice(0, 4) : [];
  }

  var X_ICON = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>';
  var ARROW = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
  var CHECK = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>';

  function closeBtn(p) {
    return p.closeButton === false ? '' : '<button type="button" class="ashwa-pop-x" data-close aria-label="Close">' + X_ICON + '</button>';
  }

  /** Eyebrow, title, body, choices, email form or CTA, success state and dismiss link. */
  function content(p, compact) {
    var h = '';
    if (p.eyebrow) h += '<p class="ashwa-pop-eyebrow">' + esc(p.eyebrow) + '</p>';
    if (p.title) h += '<h2 class="ashwa-pop-title" id="ashwa-pop-title">' + esc(p.title) + '</h2>';
    if (p.body) h += '<p class="ashwa-pop-text">' + esc(p.body) + '</p>';
    if (p.collectEmail) {
      var chips = choicesOf(p);
      h += '<div class="ashwa-pop-flow">';
      if (chips.length) {
        if (p.choiceLabel) h += '<p class="ashwa-pop-label">' + esc(p.choiceLabel) + '</p>';
        h += '<div class="ashwa-pop-chips" data-choices role="group">';
        chips.forEach(function (c) {
          h += '<button type="button" class="ashwa-pop-chip" data-choice="' + esc(c) + '" aria-pressed="false">' + esc(c) + '</button>';
        });
        h += '</div>';
      }
      h += '<form class="ashwa-pop-form' + (compact ? ' is-stacked' : '') + '" data-sub novalidate>';
      h += '<input class="ashwa-pop-input" data-email type="email" required autocomplete="email" inputmode="email" aria-label="Email address" placeholder="' + esc(p.emailPlaceholder || 'Email address') + '">';
      h += '<button type="submit" class="ashwa-pop-btn">' + esc(p.cta || 'Subscribe') + '</button>';
      h += '</form>';
      h += '<p class="ashwa-pop-err" data-err role="alert" hidden></p>';
      h += '<p class="ashwa-pop-fine">No spam. Unsubscribe anytime.</p>';
      h += '</div>';
      h += '<div class="ashwa-pop-ok" data-ok hidden><span class="ashwa-pop-ok-icon">' + CHECK + '</span><p>' + esc(p.successText || "You're on the list.") + '</p>';
      if (p.link) h += '<a class="ashwa-pop-btn is-inline" href="' + esc(p.link) + '">Start shopping ' + ARROW + '</a>';
      h += '</div>';
    } else if (p.cta) {
      h += '<a class="ashwa-pop-btn is-inline" href="' + esc(p.link || '#') + '">' + esc(p.cta) + ' ' + ARROW + '</a>';
    }
    if (p.dismissText) h += '<button type="button" class="ashwa-pop-dismiss" data-close>' + esc(p.dismissText) + '</button>';
    return h;
  }

  function show(p) {
    if (document.querySelector('.ashwa-pop-root')) return;
    var layout = p.layout === 'split' || p.layout === 'bar' ? p.layout : 'stack';
    var pos = /^(t|m|b)(l|c|r)$/.test(p.position || '') ? p.position : 'mc';
    var modal = layout === 'split' || (layout === 'stack' && pos === 'mc');
    var src = p.imageUrl || (layout === 'split' ? data.fallback || '' : '');
    var accent = hex(p.accent, '#111111');

    var root = document.createElement('div');
    root.className = 'ashwa-pop-root' + (modal ? ' is-modal' : ' is-floating');
    root.setAttribute('data-pos', modal ? 'mc' : pos);

    var card = document.createElement('div');
    card.className = 'ashwa-pop is-' + layout + ' anim-' + (reduceMotion ? 'none' : (p.animation || 'fade')) +
      ' corners-' + (p.corners || 'soft') + ' shadow-' + (p.shadow || 'strong') + (src ? ' has-media' : '');
    card.setAttribute('role', modal ? 'dialog' : 'region');
    if (modal) card.setAttribute('aria-modal', 'true');
    if (p.title) card.setAttribute('aria-labelledby', 'ashwa-pop-title');
    else card.setAttribute('aria-label', p.name || 'Offer');
    card.style.setProperty('--pop-bg', hex(p.bg, '#ffffff'));
    card.style.setProperty('--pop-fg', hex(p.color, '#111111'));
    card.style.setProperty('--pop-accent', accent);
    card.style.setProperty('--pop-on-accent', onAccent(accent));

    var html = '';
    if (layout === 'bar') {
      html += '<div class="ashwa-pop-bar">';
      html += '<div class="ashwa-pop-bar-copy">';
      if (p.title) html += '<p class="ashwa-pop-bar-title" id="ashwa-pop-title">' + esc(p.title) + '</p>';
      if (p.body) html += '<p class="ashwa-pop-bar-text">' + esc(p.body) + '</p>';
      html += '</div>';
      if (p.cta) html += '<a class="ashwa-pop-btn is-inline is-small" href="' + esc(p.link || '#') + '">' + esc(p.cta) + ' ' + ARROW + '</a>';
      html += closeBtn(p);
      html += '</div>';
    } else {
      if (src) {
        html += '<div class="ashwa-pop-media"><img src="' + esc(src) + '" alt="" decoding="async"></div>';
      }
      html += '<div class="ashwa-pop-body">' + content(p, layout === 'stack') + '</div>';
      html += closeBtn(p);
    }
    card.innerHTML = html;
    root.appendChild(card);

    var lastFocus = document.activeElement;
    var chosen = '';
    var prevOverflow = document.documentElement.style.overflow;
    function close() {
      root.classList.remove('is-open');
      document.removeEventListener('keydown', onKey);
      if (modal) document.documentElement.style.overflow = prevOverflow;
      setTimeout(function () { root.remove(); }, reduceMotion ? 0 : 220);
      if (lastFocus && lastFocus.focus) {
        try { lastFocus.focus({ preventScroll: true }); } catch (e) {}
      }
    }
    function onKey(e) {
      if (e.key === 'Escape') close();
      if (e.key === 'Tab' && modal) {
        var f = card.querySelectorAll('a[href],button:not([disabled]),input:not([disabled])');
        var list = Array.prototype.filter.call(f, function (el) { return el.offsetParent !== null; });
        if (!list.length) return;
        var first = list[0], last = list[list.length - 1];
        if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
        else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
      }
    }
    root.addEventListener('click', function (e) {
      if (e.target === root && modal) close();
    });
    card.addEventListener('click', function (e) {
      var t = e.target && e.target.closest ? e.target.closest('[data-close],[data-choice]') : null;
      if (!t) return;
      if (t.hasAttribute('data-close')) {
        close();
        return;
      }
      chosen = t.getAttribute('data-choice') || '';
      card.querySelectorAll('[data-choice]').forEach(function (b) {
        b.setAttribute('aria-pressed', b === t ? 'true' : 'false');
      });
    });

    var form = card.querySelector('[data-sub]');
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var input = form.querySelector('[data-email]');
        var err = card.querySelector('[data-err]');
        var btn = form.querySelector('button[type="submit"]');
        var email = input ? String(input.value || '').trim() : '';
        function fail(msg) {
          if (err) {
            err.hidden = false;
            err.textContent = msg;
          }
          if (input) input.setAttribute('aria-invalid', 'true');
        }
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          fail('Enter a valid email address.');
          if (input) input.focus();
          return;
        }
        if (err) err.hidden = true;
        if (btn) {
          btn.disabled = true;
          btn.classList.add('is-busy');
        }
        fetch(data.subscribe || '/api/popup-subscribe', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ email: email, choice: chosen, popup: p.id }),
        })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok) {
              fail((res.j && res.j.error) || 'Could not subscribe. Try again.');
              return;
            }
            var flow = card.querySelector('.ashwa-pop-flow');
            if (flow) flow.hidden = true;
            var ok = card.querySelector('[data-ok]');
            if (ok) ok.hidden = false;
            card.classList.add('is-done');
          })
          .catch(function () { fail('Could not subscribe. Check your connection and try again.'); })
          .then(function () {
            if (btn) {
              btn.disabled = false;
              btn.classList.remove('is-busy');
            }
          });
      });
    }

    document.addEventListener('keydown', onKey);
    document.body.appendChild(root);
    if (modal) document.documentElement.style.overflow = 'hidden';
    // Next frame so the enter transition runs.
    requestAnimationFrame(function () {
      requestAnimationFrame(function () {
        root.classList.add('is-open');
        if (modal) {
          var focusEl = card.querySelector('[data-email]') || card.querySelector('.ashwa-pop-btn') || card.querySelector('[data-close]');
          if (focusEl && window.matchMedia('(min-width: 640px)').matches) {
            try { focusEl.focus({ preventScroll: true }); } catch (e) {}
          }
        }
      });
    });
    if (!inPreview) bump(p.id);
    var secs = Number(p.autoClose) || 0;
    if (secs > 0) setTimeout(close, secs * 1000);
  }

  function arm(p) {
    var delay = Math.max(0, Number(p.delay) || 0) * 1000;
    var fired = false;
    function go() {
      if (fired) return;
      fired = true;
      setTimeout(function () { show(p); }, delay);
    }
    if (p.trigger === 'scroll') {
      var need = Math.max(1, Math.min(100, Number(p.scrollPercent) || 40));
      var onScroll = function () {
        var doc = document.documentElement;
        var max = Math.max(1, doc.scrollHeight - window.innerHeight);
        if ((window.scrollY / max) * 100 >= need) {
          window.removeEventListener('scroll', onScroll);
          go();
        }
      };
      window.addEventListener('scroll', onScroll, { passive: true });
      onScroll();
      return;
    }
    if (p.trigger === 'delay') {
      setTimeout(function () { show(p); }, delay);
      return;
    }
    if (document.readyState === 'complete') go();
    else window.addEventListener('load', go);
  }

  var next = items.find(allowed);
  if (next) arm(next);
})();
