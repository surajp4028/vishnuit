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

  function radius(c) {
    return c === 'sharp' ? '0px' : c === 'round' ? '18px' : '12px';
  }

  function shadow(s) {
    if (s === 'none') return 'none';
    if (s === 'strong') return '0 28px 70px -18px rgba(10,15,31,.55)';
    return '0 16px 40px -18px rgba(10,15,31,.35)';
  }

  function place(el, pos, layout) {
    var s = el.style;
    s.position = 'fixed';
    s.zIndex = '80';
    if (layout === 'split') s.width = 'min(760px, calc(100vw - 28px))';
    else if (layout === 'bar') s.width = 'min(720px, calc(100vw - 24px))';
    else s.width = 'min(380px, calc(100vw - 24px))';
    s.maxHeight = 'min(86vh, 640px)';
    s.overflow = 'auto';
    var map = {
      tl: ['16px', 'auto', 'auto', '16px', ''],
      tc: ['16px', 'auto', 'auto', '50%', 'translateX(-50%)'],
      tr: ['16px', '16px', 'auto', 'auto', ''],
      ml: ['50%', 'auto', 'auto', '16px', 'translateY(-50%)'],
      mc: ['50%', 'auto', 'auto', '50%', 'translate(-50%,-50%)'],
      mr: ['50%', '16px', 'auto', 'auto', 'translateY(-50%)'],
      bl: ['auto', 'auto', '16px', '16px', ''],
      bc: ['auto', 'auto', '16px', '50%', 'translateX(-50%)'],
      br: ['auto', '16px', '16px', 'auto', ''],
    };
    var m = map[pos] || map.mc;
    s.top = m[0];
    s.right = m[1];
    s.bottom = m[2];
    s.left = m[3];
    s.transform = m[4] || 'none';
  }

  function animate(el, kind) {
    if (kind === 'none') {
      el.style.opacity = '1';
      return;
    }
    el.style.transition = 'opacity .28s ease, transform .28s ease';
    el.style.opacity = '0';
    var base = el.style.transform === 'none' ? '' : el.style.transform;
    if (kind === 'slide') el.style.transform = (base ? base + ' ' : '') + 'translateY(16px)';
    if (kind === 'zoom') el.style.transform = (base ? base + ' ' : '') + 'scale(.94)';
    requestAnimationFrame(function () {
      el.style.opacity = '1';
      el.style.transform = base || 'none';
      place(el, el.getAttribute('data-pos') || 'mc', el.getAttribute('data-layout') || 'stack');
      el.style.opacity = '1';
    });
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/"/g, '&quot;');
  }

  function choicesOf(p) {
    return Array.isArray(p.choices) ? p.choices.filter(Boolean).slice(0, 4) : [];
  }

  function closeBtn(p) {
    if (p.closeButton === false) return '';
    return '<button type="button" data-close aria-label="Close" style="position:absolute;top:10px;right:10px;z-index:2;width:30px;height:30px;border:0;border-radius:999px;background:rgba(10,15,31,.06);cursor:pointer;font-size:18px;line-height:1;color:inherit;">×</button>';
  }

  function show(p) {
    if (document.querySelector('[data-ashwa-popup]')) return;
    var layout = p.layout === 'split' || p.layout === 'bar' ? p.layout : 'stack';
    var scrim = document.createElement('div');
    scrim.setAttribute('data-ashwa-popup', '1');
    scrim.style.cssText = 'position:fixed;inset:0;z-index:79;background:rgba(10,15,31,.55);';

    var card = document.createElement('div');
    card.setAttribute('data-pos', p.position || 'mc');
    card.setAttribute('data-layout', layout);
    card.setAttribute('role', 'dialog');
    card.setAttribute('aria-modal', 'true');
    card.setAttribute('aria-label', p.title || p.name || 'Offer');
    card.style.background = p.bg || '#fff';
    card.style.color = p.color || '#1a1a1a';
    card.style.borderRadius = radius(p.corners);
    card.style.boxShadow = shadow(p.shadow);
    card.style.overflow = 'hidden';
    place(card, p.position || 'mc', layout);

    var src = p.imageUrl || (layout === 'split' ? data.fallback || '' : '');
    var html = '';
    if (layout === 'split') {
      html += '<div class="ashwa-popup-split" style="display:flex;min-height:420px;background:' + esc(p.bg || '#fff') + ';">';
      html += '<div style="width:42%;min-height:420px;background:#e8e4de center/cover no-repeat;' + (src ? 'background-image:url(\'' + String(src).replace(/'/g, '') + '\');' : '') + '"></div>';
      html += '<div style="position:relative;flex:1;padding:36px 32px 28px;background:' + esc(p.bg || '#fff') + ';">';
      html += closeBtn(p);
      if (p.eyebrow) html += '<p style="margin:0 0 8px;padding-right:28px;font-size:11px;font-weight:700;letter-spacing:.16em;text-transform:uppercase;opacity:.62;">' + esc(p.eyebrow) + '</p>';
      if (p.title) html += '<p style="margin:0;padding-right:28px;font-size:28px;font-weight:800;line-height:1.12;letter-spacing:-.03em;">' + esc(p.title) + '</p>';
      if (p.body) html += '<p style="margin:10px 0 0;font-size:14px;line-height:1.5;opacity:.74;">' + esc(p.body) + '</p>';
      if (p.collectEmail) {
        var chips = choicesOf(p);
        if (chips.length) {
          if (p.choiceLabel) html += '<p style="margin:16px 0 8px;font-size:12px;font-weight:700;opacity:.7;">' + esc(p.choiceLabel) + '</p>';
          html += '<div data-choices style="display:flex;flex-wrap:wrap;gap:6px;' + (p.choiceLabel ? '' : 'margin-top:16px;') + '">';
          chips.forEach(function (c) {
            html += '<button type="button" data-choice="' + esc(c) + '" style="border:1px solid rgba(10,15,31,.14);background:transparent;color:inherit;border-radius:999px;padding:6px 11px;font-size:12px;font-weight:700;cursor:pointer;">' + esc(c) + '</button>';
          });
          html += '</div>';
        }
        html += '<form data-sub style="margin-top:14px;">';
        html += '<input data-email type="email" required placeholder="' + esc(p.emailPlaceholder || 'Email address') + '" style="width:100%;box-sizing:border-box;border:1px solid rgba(10,15,31,.16);border-radius:8px;padding:11px 12px;font-size:14px;background:#fff;color:#1a1a1a;" />';
        html += '<button type="submit" style="display:block;width:100%;margin-top:8px;border:0;border-radius:8px;padding:12px 14px;font-size:14px;font-weight:800;color:#fff;cursor:pointer;background:' + esc(p.accent || '#111') + ';">' + esc(p.cta || 'Subscribe') + '</button>';
        html += '<p data-err style="display:none;margin:8px 0 0;font-size:12px;color:#b42318;"></p>';
        html += '</form>';
        html += '<p data-ok style="display:none;margin:16px 0 0;font-size:14px;line-height:1.45;">' + esc(p.successText || "You're on the list.") + '</p>';
      } else if (p.cta) {
        html += '<a href="' + esc(p.link || '#') + '" style="display:block;margin-top:18px;border-radius:8px;padding:12px 14px;text-align:center;font-size:14px;font-weight:800;color:#fff;text-decoration:none;background:' + esc(p.accent || '#111') + ';">' + esc(p.cta) + '</a>';
      }
      if (p.dismissText) html += '<button type="button" data-close style="display:block;width:100%;margin-top:10px;border:0;background:transparent;color:inherit;opacity:.55;font-size:13px;cursor:pointer;">' + esc(p.dismissText) + '</button>';
      html += '</div></div>';
    } else if (layout === 'bar') {
      html += '<div style="position:relative;display:flex;align-items:center;gap:14px;padding:14px 16px;">';
      html += '<div style="flex:1;min-width:0;">';
      if (p.title) html += '<p style="margin:0;font-size:15px;font-weight:800;">' + esc(p.title) + '</p>';
      if (p.body) html += '<p style="margin:2px 0 0;font-size:13px;opacity:.75;">' + esc(p.body) + '</p>';
      html += '</div>';
      if (p.cta) html += '<a href="' + esc(p.link || '#') + '" style="flex:none;border-radius:999px;padding:8px 12px;font-size:13px;font-weight:700;color:#fff;text-decoration:none;background:' + esc(p.accent || '#111') + ';">' + esc(p.cta) + '</a>';
      if (p.closeButton !== false) html += '<button type="button" data-close aria-label="Close" style="border:0;background:transparent;font-size:18px;cursor:pointer;color:inherit;opacity:.6;">×</button>';
      html += '</div>';
    } else {
      if (src) html += '<img src="' + String(src).replace(/"/g, '') + '" alt="" style="display:block;width:100%;height:150px;object-fit:cover;" />';
      html += '<div style="position:relative;padding:18px 18px 16px;">';
      html += closeBtn(p);
      if (p.eyebrow) html += '<p style="margin:0 0 4px;padding-right:28px;font-size:11px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;opacity:.7;">' + esc(p.eyebrow) + '</p>';
      if (p.title) html += '<p style="margin:0;font-size:20px;font-weight:800;line-height:1.2;padding-right:28px;">' + esc(p.title) + '</p>';
      if (p.body) html += '<p style="margin:8px 0 0;font-size:14px;line-height:1.45;opacity:.82;">' + esc(p.body) + '</p>';
      if (p.cta) html += '<a href="' + esc(p.link || '#') + '" style="display:inline-block;margin-top:14px;border-radius:999px;padding:9px 14px;font-size:13px;font-weight:700;color:#fff;text-decoration:none;background:' + esc(p.accent || '#1d4ed8') + ';">' + esc(p.cta) + '</a>';
      html += '</div>';
    }
    card.innerHTML = html;

    if (layout === 'split') {
      var style = document.createElement('style');
      style.textContent = '@media (max-width:640px){.ashwa-popup-split{flex-direction:column!important;min-height:0!important}.ashwa-popup-split>div:first-child{width:100%!important;min-height:168px!important;height:168px}}';
      card.appendChild(style);
    }

    var chosen = '';
    function close() {
      scrim.remove();
      card.remove();
    }
    scrim.addEventListener('click', close);
    card.addEventListener('click', function (e) {
      var t = e.target;
      if (t && t.getAttribute && t.getAttribute('data-close') != null) close();
      if (t && t.getAttribute && t.getAttribute('data-choice') != null) {
        chosen = t.getAttribute('data-choice') || '';
        card.querySelectorAll('[data-choice]').forEach(function (b) {
          var on = b.getAttribute('data-choice') === chosen;
          b.style.borderColor = on ? (p.accent || '#111') : 'rgba(10,15,31,.14)';
          b.style.background = on ? 'rgba(10,15,31,.05)' : 'transparent';
        });
      }
    });
    var form = card.querySelector('[data-sub]');
    if (form) {
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        var input = form.querySelector('[data-email]');
        var err = form.querySelector('[data-err]');
        var email = input ? String(input.value || '').trim() : '';
        fetch(data.subscribe || '/api/popup-subscribe', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
          body: JSON.stringify({ email: email, choice: chosen, popup: p.id }),
        })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (res) {
            if (!res.ok) {
              if (err) {
                err.style.display = 'block';
                err.textContent = (res.j && res.j.error) || 'Could not subscribe.';
              }
              return;
            }
            form.style.display = 'none';
            var choices = card.querySelector('[data-choices]');
            if (choices) choices.style.display = 'none';
            var ok = card.querySelector('[data-ok]');
            if (ok) ok.style.display = 'block';
          })
          .catch(function () {
            if (err) {
              err.style.display = 'block';
              err.textContent = 'Could not subscribe.';
            }
          });
      });
    }
    document.addEventListener('keydown', function onKey(e) {
      if (e.key === 'Escape') {
        close();
        document.removeEventListener('keydown', onKey);
      }
    });

    document.body.appendChild(scrim);
    document.body.appendChild(card);
    animate(card, p.animation || 'fade');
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
      function onScroll() {
        var doc = document.documentElement;
        var max = Math.max(1, doc.scrollHeight - window.innerHeight);
        var pct = (window.scrollY / max) * 100;
        if (pct >= need) {
          window.removeEventListener('scroll', onScroll);
          go();
        }
      }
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
