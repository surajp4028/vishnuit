(function () {
  'use strict';

  var root = document.querySelector('[data-storefront-editor]');
  var host = root && root.querySelector('[data-popups-root]');
  if (!root || !host) return;

  var uploadBase = (root.getAttribute('data-upload-base') || '').replace(/\/$/, '');
  var mediaUrl = root.getAttribute('data-media') || '';
  var initial = {};
  try {
    initial = JSON.parse(root.getAttribute('data-initial') || '{}');
  } catch (e) {
    initial = {};
  }

  var fallbackImage = initial.popupDefaultImage || '';
  var popups = Array.isArray(initial.popups) ? initial.popups.slice() : [];
  var selected = popups[0] ? popups[0].id : null;
  var POS = [
    ['tl', 'Top left'], ['tc', 'Top'], ['tr', 'Top right'],
    ['ml', 'Left'], ['mc', 'Center'], ['mr', 'Right'],
    ['bl', 'Bottom left'], ['bc', 'Bottom'], ['br', 'Bottom right'],
  ];

  window.ashwaGetPopups = function () {
    return popups;
  };
  window.ashwaPopupCount = function () {
    return popups.length;
  };

  function imgUrl(key) {
    if (!key) return fallbackImage;
    if (/^https?:\/\//i.test(key) || key.charAt(0) === '/') return key;
    return uploadBase + '/' + String(key).replace(/^\/+/, '');
  }

  function uid() {
    return 'p' + Date.now().toString(36) + Math.random().toString(36).slice(2, 5);
  }

  function esc(s) {
    return String(s == null ? '' : s)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/"/g, '&quot;');
  }

  function basePopup() {
    return {
      id: uid(),
      name: 'Newsletter',
      status: 'draft',
      template: 'newsletter',
      layout: 'split',
      image: '',
      eyebrow: 'Members only',
      title: 'Get 10% off your first order',
      body: 'Join the list for new arrivals, early access, and a welcome code.',
      cta: 'Subscribe',
      link: '',
      bg: '#ffffff',
      color: '#1a1a1a',
      accent: '#111111',
      position: 'mc',
      delay: 1,
      autoClose: 0,
      closeButton: true,
      animation: 'fade',
      corners: 'soft',
      shadow: 'strong',
      trigger: 'load',
      scrollPercent: 40,
      frequency: 'once',
      frequencyCount: 3,
      pages: 'all',
      collectEmail: true,
      emailPlaceholder: 'Email address',
      choices: ['Women', 'Men', 'Everyone'],
      choiceLabel: "I'm shopping for",
      successText: "You're on the list. Watch your inbox for the welcome code.",
      dismissText: 'No thanks',
    };
  }

  var TEMPLATES = [
    {
      id: 'newsletter',
      name: 'Newsletter',
      hint: 'Photo, email, choices',
      make: function () {
        return basePopup();
      },
    },
    {
      id: 'welcome',
      name: 'Welcome offer',
      hint: 'Split photo and shop button',
      make: function () {
        var p = basePopup();
        p.name = 'Welcome offer';
        p.template = 'welcome';
        p.eyebrow = 'Welcome';
        p.title = 'A little something for you';
        p.body = 'Take 10% off your first order. The code is waiting in the shop.';
        p.cta = 'Shop the offer';
        p.link = '/shop';
        p.collectEmail = false;
        p.choices = [];
        p.dismissText = 'Maybe later';
        p.accent = '#1d4ed8';
        return p;
      },
    },
    {
      id: 'sale',
      name: 'Season sale',
      hint: 'Bold split promotion',
      make: function () {
        var p = basePopup();
        p.name = 'Season sale';
        p.template = 'sale';
        p.eyebrow = 'This week only';
        p.title = 'Season sale, up to 40% off';
        p.body = 'Selected pieces, limited sizes. Ends Sunday night.';
        p.cta = 'Shop the sale';
        p.link = '/shop';
        p.collectEmail = false;
        p.choices = [];
        p.bg = '#111111';
        p.color = '#ffffff';
        p.accent = '#f5c518';
        p.dismissText = 'Not now';
        return p;
      },
    },
    {
      id: 'arrival',
      name: 'New arrival',
      hint: 'Compact card',
      make: function () {
        var p = basePopup();
        p.name = 'New arrival';
        p.template = 'arrival';
        p.layout = 'stack';
        p.eyebrow = 'Just in';
        p.title = 'The new collection is here';
        p.body = 'Fresh cuts, made to be worn every day.';
        p.cta = 'See what is new';
        p.link = '/shop';
        p.collectEmail = false;
        p.choices = [];
        p.position = 'br';
        p.accent = '#1d4ed8';
        p.dismissText = '';
        p.shadow = 'soft';
        return p;
      },
    },
    {
      id: 'shipping',
      name: 'Free shipping',
      hint: 'Slim bottom bar',
      make: function () {
        var p = basePopup();
        p.name = 'Free shipping';
        p.template = 'shipping';
        p.layout = 'bar';
        p.eyebrow = '';
        p.title = 'Free shipping over ₹1,500';
        p.body = 'Add a little more and delivery is on us.';
        p.cta = 'Continue shopping';
        p.link = '/shop';
        p.collectEmail = false;
        p.choices = [];
        p.position = 'bc';
        p.accent = '#111111';
        p.dismissText = '';
        p.corners = 'round';
        return p;
      },
    },
  ];

  if (!popups.length) {
    popups = [basePopup()];
    popups[0].id = 'default-newsletter';
    selected = popups[0].id;
  }

  function current() {
    return popups.find(function (p) {
      return p.id === selected;
    }) || null;
  }

  function radius(c) {
    return c === 'sharp' ? '0px' : c === 'round' ? '18px' : '12px';
  }

  function shadow(s) {
    if (s === 'none') return 'none';
    if (s === 'strong') return '0 28px 70px -18px rgba(10,15,31,.55)';
    return '0 16px 40px -18px rgba(10,15,31,.35)';
  }

  function choicesOf(p) {
    if (Array.isArray(p.choices)) return p.choices.filter(Boolean);
    if (typeof p.choices === 'string') return p.choices.split(',').map(function (s) { return s.trim(); }).filter(Boolean);
    return [];
  }

  function photo(p) {
    return p.image ? imgUrl(p.image) : fallbackImage;
  }

  function mini(p) {
    var src = photo(p);
    if (p.layout === 'bar') {
      return (
        '<div style="display:flex;align-items:center;gap:6px;background:' + esc(p.bg) + ';color:' + esc(p.color) + ';border-radius:999px;padding:6px 8px;width:92%;">' +
        '<span style="flex:1;font-size:8px;font-weight:700;line-height:1.2;">' + esc(p.title || 'Title') + '</span>' +
        '<span style="background:' + esc(p.accent) + ';color:#fff;border-radius:999px;padding:3px 6px;font-size:7px;font-weight:700;">' + esc(p.cta || 'Go') + '</span></div>'
      );
    }
    if (p.layout === 'stack') {
      return (
        '<div style="width:78px;overflow:hidden;background:' + esc(p.bg) + ';color:' + esc(p.color) + ';border-radius:8px;box-shadow:0 8px 18px rgba(0,0,0,.25);">' +
        (src ? '<img src="' + esc(src) + '" alt="" style="display:block;width:100%;height:28px;object-fit:cover;" />' : '') +
        '<div style="padding:5px 6px 6px;"><div style="font-size:8px;font-weight:800;line-height:1.15;">' + esc(p.title || 'Title') + '</div>' +
        '<span style="display:inline-block;margin-top:4px;background:' + esc(p.accent) + ';color:#fff;border-radius:999px;padding:2px 5px;font-size:6px;font-weight:700;">' + esc(p.cta || 'Shop') + '</span></div></div>'
      );
    }
    return (
      '<div style="display:flex;width:118px;height:62px;overflow:hidden;background:' + esc(p.bg) + ';color:' + esc(p.color) + ';border-radius:7px;box-shadow:0 8px 18px rgba(0,0,0,.28);">' +
      '<div style="width:46%;background:#ddd center/cover no-repeat;' + (src ? 'background-image:url(\'' + esc(src).replace(/'/g, '') + '\');' : '') + '"></div>' +
      '<div style="flex:1;padding:6px 6px 5px;position:relative;">' +
      '<span style="position:absolute;top:3px;right:4px;font-size:8px;opacity:.5;">×</span>' +
      '<div style="font-size:7px;font-weight:800;line-height:1.15;padding-right:8px;">' + esc(p.title || 'Title') + '</div>' +
      (p.collectEmail ? '<div style="margin-top:4px;height:8px;border:1px solid rgba(0,0,0,.12);border-radius:2px;background:#fff;"></div>' : '') +
      '<div style="margin-top:3px;height:8px;border-radius:2px;background:' + esc(p.accent) + ';"></div>' +
      '</div></div>'
    );
  }

  function previewCard(p) {
    var src = photo(p);
    var r = radius(p.corners);
    var sh = shadow(p.shadow);
    if (p.layout === 'bar') {
      return (
        '<div style="display:flex;align-items:center;gap:10px;width:min(340px,92%);background:' + esc(p.bg) + ';color:' + esc(p.color) + ';border-radius:' + r + ';box-shadow:' + sh + ';padding:10px 12px;">' +
        '<div style="flex:1;min-width:0;"><p style="margin:0;font-size:12px;font-weight:800;">' + esc(p.title || 'Title') + '</p>' +
        (p.body ? '<p style="margin:2px 0 0;font-size:10px;opacity:.75;">' + esc(p.body) + '</p>' : '') + '</div>' +
        (p.cta ? '<span style="flex:none;background:' + esc(p.accent) + ';color:#fff;border-radius:999px;padding:6px 10px;font-size:10px;font-weight:700;">' + esc(p.cta) + '</span>' : '') +
        (p.closeButton !== false ? '<span style="opacity:.55;font-size:14px;">×</span>' : '') +
        '</div>'
      );
    }
    if (p.layout === 'stack') {
      return (
        '<div style="width:168px;overflow:hidden;background:' + esc(p.bg) + ';color:' + esc(p.color) + ';border-radius:' + r + ';box-shadow:' + sh + ';position:relative;">' +
        (src && p.image ? '<img src="' + esc(src) + '" alt="" style="display:block;width:100%;height:72px;object-fit:cover;" />' : '') +
        '<div style="position:relative;padding:12px 12px 12px;">' +
        (p.closeButton !== false ? '<span style="position:absolute;top:6px;right:7px;font-size:13px;opacity:.55;">×</span>' : '') +
        (p.eyebrow ? '<p style="margin:0 0 3px;padding-right:16px;font-size:8px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;opacity:.65;">' + esc(p.eyebrow) + '</p>' : '') +
        '<p style="margin:0;padding-right:16px;font-size:13px;font-weight:800;line-height:1.2;">' + esc(p.title || 'Title') + '</p>' +
        (p.body ? '<p style="margin:5px 0 0;font-size:10px;line-height:1.35;opacity:.8;">' + esc(p.body) + '</p>' : '') +
        (p.cta ? '<span style="display:inline-block;margin-top:8px;background:' + esc(p.accent) + ';color:#fff;border-radius:999px;padding:5px 9px;font-size:9px;font-weight:700;">' + esc(p.cta) + '</span>' : '') +
        '</div></div>'
      );
    }
    var chips = choicesOf(p).map(function (c, i) {
      return '<span style="display:inline-block;margin:0 4px 0 0;padding:3px 7px;border-radius:999px;border:1px solid ' + (i === 0 ? esc(p.accent) : 'rgba(0,0,0,.12)') + ';font-size:8px;font-weight:700;">' + esc(c) + '</span>';
    }).join('');
    return (
      '<div style="display:flex;width:min(360px,94%);min-height:196px;overflow:hidden;background:' + esc(p.bg || '#fff') + ';color:' + esc(p.color) + ';border-radius:' + r + ';box-shadow:' + sh + ';">' +
      '<div style="width:42%;background:#e8e4de center/cover no-repeat;' + (src ? 'background-image:url(\'' + esc(src).replace(/'/g, '') + '\');' : '') + '"></div>' +
      '<div style="position:relative;flex:1;padding:16px 14px 12px;background:' + esc(p.bg || '#fff') + ';">' +
      (p.closeButton !== false ? '<span style="position:absolute;top:8px;right:9px;width:18px;height:18px;border-radius:999px;display:grid;place-items:center;font-size:13px;opacity:.55;">×</span>' : '') +
      (p.eyebrow ? '<p style="margin:0 0 4px;padding-right:16px;font-size:8px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;opacity:.6;">' + esc(p.eyebrow) + '</p>' : '') +
      '<p style="margin:0;padding-right:16px;font-size:15px;font-weight:800;line-height:1.15;letter-spacing:-.02em;">' + esc(p.title || 'Title') + '</p>' +
      (p.body ? '<p style="margin:6px 0 0;font-size:10px;line-height:1.4;opacity:.72;">' + esc(p.body) + '</p>' : '') +
      (p.collectEmail && p.choiceLabel && chips ? '<p style="margin:8px 0 4px;font-size:8px;font-weight:700;opacity:.7;">' + esc(p.choiceLabel) + '</p>' : '') +
      (p.collectEmail && chips ? '<div style="margin-top:4px;">' + chips + '</div>' : '') +
      (p.collectEmail ? '<div style="margin-top:8px;border:1px solid rgba(0,0,0,.14);border-radius:6px;padding:6px 8px;font-size:10px;opacity:.55;background:#fff;">' + esc(p.emailPlaceholder || 'Email address') + '</div>' : '') +
      (p.cta ? '<div style="margin-top:7px;background:' + esc(p.accent) + ';color:#fff;border-radius:6px;padding:7px 8px;text-align:center;font-size:10px;font-weight:800;">' + esc(p.cta) + '</div>' : '') +
      (p.dismissText ? '<p style="margin:6px 0 0;text-align:center;font-size:9px;opacity:.55;">' + esc(p.dismissText) + '</p>' : '') +
      '</div></div>'
    );
  }

  function placePreview(pos) {
    var map = {
      tl: 'top:10px;left:10px;',
      tc: 'top:10px;left:50%;transform:translateX(-50%);',
      tr: 'top:10px;right:10px;',
      ml: 'top:50%;left:10px;transform:translateY(-50%);',
      mc: 'top:50%;left:50%;transform:translate(-50%,-50%);',
      mr: 'top:50%;right:10px;transform:translateY(-50%);',
      bl: 'bottom:10px;left:10px;',
      bc: 'bottom:10px;left:50%;transform:translateX(-50%);',
      br: 'bottom:10px;right:10px;',
    };
    return map[pos] || map.mc;
  }

  var inputCls = 'w-full rounded-lg border border-border bg-background px-2.5 py-1.5 text-[12px] outline-none focus:border-foreground/40';

  function field(label, html) {
    return '<label class="block min-w-0"><span class="mb-0.5 block text-[10px] font-semibold tracking-wide text-muted uppercase">' + label + '</span>' + html + '</label>';
  }

  function render() {
    var p = current();
    var tpls = TEMPLATES.map(function (t) {
      var sample = t.make();
      var on = p && p.template === t.id;
      return (
        '<button type="button" data-tpl="' + t.id + '" class="min-w-[132px] flex-1 rounded-xl border p-1.5 text-left transition ' +
        (on ? 'border-foreground bg-foreground/[.03]' : 'border-border hover:border-foreground/30') + '">' +
        '<span class="relative flex h-[74px] items-center justify-center overflow-hidden rounded-lg bg-[#2a2d36]">' + mini(sample) + '</span>' +
        '<span class="mt-1.5 block text-[12px] font-semibold leading-tight">' + esc(t.name) + '</span>' +
        '<span class="block text-[10px] text-muted">' + esc(t.hint) + '</span></button>'
      );
    }).join('');

    var list = popups.map(function (item) {
      var on = item.id === selected;
      return (
        '<button type="button" data-pick="' + esc(item.id) + '" class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-[12px] font-semibold ' +
        (on ? 'border-foreground bg-foreground text-background' : 'border-border text-foreground') + '">' +
        esc(item.name || 'Popup') +
        '<span class="text-[10px] font-medium ' + (on ? 'opacity-70' : 'text-muted') + '">' + (item.status === 'published' ? 'Live' : 'Draft') + '</span></button>'
      );
    }).join('');

    var editor = '';
    if (p) {
      var posBtns = POS.map(function (pair) {
        var on = p.position === pair[0];
        return (
          '<button type="button" data-pos="' + pair[0] + '" title="' + pair[1] + '" aria-label="' + pair[1] + '" class="grid size-6 place-items-center rounded-md border ' +
          (on ? 'border-foreground bg-foreground' : 'border-border') + '"><span class="size-1 rounded-full ' + (on ? 'bg-background' : 'bg-foreground/35') + '"></span></button>'
        );
      }).join('');

      editor =
        '<div class="grid gap-3 lg:grid-cols-[minmax(0,1fr)_minmax(280px,360px)]">' +
        '<div class="space-y-2.5">' +
        '<div class="flex flex-wrap items-center gap-1.5">' +
        '<input data-k="name" maxlength="60" value="' + esc(p.name) + '" class="' + inputCls + ' max-w-[160px]" />' +
        '<button type="button" data-status class="rounded-full px-2.5 py-1 text-[11px] font-bold ' +
        (p.status === 'published' ? 'bg-emerald-500/10 text-emerald-700' : 'bg-foreground/5 text-muted') + '">' +
        (p.status === 'published' ? 'Published' : 'Draft') + '</button>' +
        '<button type="button" data-dup class="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold">Duplicate</button>' +
        '<button type="button" data-del class="ml-auto rounded-full px-2.5 py-1 text-[11px] font-semibold text-red-600 hover:bg-red-500/10">Delete</button>' +
        '</div>' +
        '<div class="flex flex-wrap gap-1">' +
        [['split', 'Split'], ['stack', 'Card'], ['bar', 'Bar']].map(function (pair) {
          var on = (p.layout || 'split') === pair[0];
          return '<button type="button" data-layout="' + pair[0] + '" class="rounded-full px-2.5 py-1 text-[11px] font-semibold ' + (on ? 'bg-foreground text-background' : 'border border-border') + '">' + pair[1] + '</button>';
        }).join('') +
        '</div>' +
        '<div class="grid gap-2 sm:grid-cols-2">' +
        field('Eyebrow', '<input data-k="eyebrow" maxlength="40" value="' + esc(p.eyebrow || '') + '" class="' + inputCls + '" />') +
        field('Heading', '<input data-k="title" maxlength="80" value="' + esc(p.title || '') + '" class="' + inputCls + '" />') +
        '</div>' +
        field('Short text', '<textarea data-k="body" maxlength="280" rows="2" class="' + inputCls + ' resize-y">' + esc(p.body || '') + '</textarea>') +
        '<div class="grid gap-2 sm:grid-cols-2">' +
        field('Button text', '<input data-k="cta" maxlength="30" value="' + esc(p.cta || '') + '" class="' + inputCls + '" />') +
        field(p.collectEmail ? 'Email placeholder' : 'Button link', p.collectEmail
          ? '<input data-k="emailPlaceholder" maxlength="40" value="' + esc(p.emailPlaceholder || '') + '" class="' + inputCls + '" />'
          : '<input data-k="link" maxlength="300" value="' + esc(p.link || '') + '" placeholder="/shop or https://" class="' + inputCls + '" />') +
        '</div>' +
        '<label class="flex items-center justify-between rounded-lg border border-border px-2.5 py-1.5 text-[12px] font-semibold"><span>Collect email</span><input data-k="collectEmail" type="checkbox"' + (p.collectEmail ? ' checked' : '') + ' /></label>' +
        (p.collectEmail
          ? '<div class="grid gap-2 sm:grid-cols-2">' +
            field('Choice label', '<input data-k="choiceLabel" maxlength="40" value="' + esc(p.choiceLabel || '') + '" class="' + inputCls + '" />') +
            field('Optional choices', '<input data-k="choices" maxlength="120" value="' + esc(choicesOf(p).join(', ')) + '" placeholder="Women, Men, Everyone" class="' + inputCls + '" />') +
            '</div>' +
            field('Success message', '<input data-k="successText" maxlength="160" value="' + esc(p.successText || '') + '" class="' + inputCls + '" />')
          : '') +
        field('Dismiss text', '<input data-k="dismissText" maxlength="30" value="' + esc(p.dismissText || '') + '" placeholder="No thanks" class="' + inputCls + '" />') +
        '<div class="flex flex-wrap items-center gap-2">' +
        (p.image
          ? '<img src="' + esc(imgUrl(p.image)) + '" alt="" class="h-10 w-8 rounded-md object-cover" />'
          : '<img src="' + esc(fallbackImage) + '" alt="" class="h-10 w-8 rounded-md object-cover" />') +
        '<button type="button" data-img class="rounded-full border border-border px-2.5 py-1 text-[11px] font-semibold">Choose photo</button>' +
        (p.image ? '<button type="button" data-img-clear class="text-[11px] font-semibold text-red-500">Use default</button>' : '<span class="text-[11px] text-muted">Default photo</span>') +
        '</div>' +
        '<div class="grid grid-cols-3 gap-2">' +
        field('Panel', '<input data-k="bg" type="color" value="' + esc(p.bg || '#ffffff') + '" class="h-8 w-full rounded-md border border-border bg-background" />') +
        field('Text', '<input data-k="color" type="color" value="' + esc(p.color || '#1a1a1a') + '" class="h-8 w-full rounded-md border border-border bg-background" />') +
        field('Button', '<input data-k="accent" type="color" value="' + esc(p.accent || '#111111') + '" class="h-8 w-full rounded-md border border-border bg-background" />') +
        '</div>' +
        '<details class="rounded-xl border border-border px-3 py-2">' +
        '<summary class="cursor-pointer text-[12px] font-semibold">Timing and display</summary>' +
        '<div class="mt-2 space-y-2">' +
        '<div><p class="mb-1 text-[10px] font-semibold tracking-wide text-muted uppercase">Position</p><div class="grid w-[84px] grid-cols-3 gap-1">' + posBtns + '</div></div>' +
        '<div class="grid gap-2 sm:grid-cols-3">' +
        field('Trigger', '<select data-k="trigger" class="' + inputCls + '"><option value="load"' + (p.trigger === 'load' ? ' selected' : '') + '>On page load</option><option value="scroll"' + (p.trigger === 'scroll' ? ' selected' : '') + '>After scroll</option><option value="delay"' + (p.trigger === 'delay' ? ' selected' : '') + '>After a delay</option></select>') +
        field('Delay (seconds)', '<input data-k="delay" type="number" min="0" max="60" value="' + Number(p.delay || 0) + '" class="' + inputCls + '" />') +
        field('Scroll %', '<input data-k="scrollPercent" type="number" min="1" max="100" value="' + Number(p.scrollPercent || 40) + '" class="' + inputCls + '" />') +
        '</div>' +
        '<div class="grid gap-2 sm:grid-cols-3">' +
        field('Auto-close (0 = off)', '<input data-k="autoClose" type="number" min="0" max="120" value="' + Number(p.autoClose || 0) + '" class="' + inputCls + '" />') +
        field('Animation', '<select data-k="animation" class="' + inputCls + '"><option value="fade"' + (p.animation === 'fade' ? ' selected' : '') + '>Fade</option><option value="slide"' + (p.animation === 'slide' ? ' selected' : '') + '>Slide up</option><option value="zoom"' + (p.animation === 'zoom' ? ' selected' : '') + '>Zoom</option><option value="none"' + (p.animation === 'none' ? ' selected' : '') + '>None</option></select>') +
        field('Corners', '<select data-k="corners" class="' + inputCls + '"><option value="sharp"' + (p.corners === 'sharp' ? ' selected' : '') + '>Sharp</option><option value="soft"' + (p.corners === 'soft' ? ' selected' : '') + '>Soft</option><option value="round"' + (p.corners === 'round' ? ' selected' : '') + '>Round</option></select>') +
        '</div>' +
        '<div class="grid gap-2 sm:grid-cols-3">' +
        field('Shadow', '<select data-k="shadow" class="' + inputCls + '"><option value="none"' + (p.shadow === 'none' ? ' selected' : '') + '>None</option><option value="soft"' + (p.shadow === 'soft' ? ' selected' : '') + '>Soft</option><option value="strong"' + (p.shadow === 'strong' ? ' selected' : '') + '>Strong</option></select>') +
        field('Frequency', '<select data-k="frequency" class="' + inputCls + '"><option value="once"' + (p.frequency === 'once' ? ' selected' : '') + '>Once</option><option value="times"' + (p.frequency === 'times' ? ' selected' : '') + '>A number of times</option><option value="always"' + (p.frequency === 'always' ? ' selected' : '') + '>Every visit</option></select>') +
        field('Times to show', '<input data-k="frequencyCount" type="number" min="1" max="20" value="' + Number(p.frequencyCount || 3) + '" class="' + inputCls + '" />') +
        '</div>' +
        '<div class="grid gap-2 sm:grid-cols-2">' +
        field('Show on', '<select data-k="pages" class="' + inputCls + '"><option value="all"' + (p.pages !== 'home' ? ' selected' : '') + '>Every page</option><option value="home"' + (p.pages === 'home' ? ' selected' : '') + '>Home page only</option></select>') +
        '<label class="flex items-center justify-between rounded-lg border border-border px-2.5 py-1.5 text-[12px] font-semibold"><span>Close button</span><input data-k="closeButton" type="checkbox"' + (p.closeButton !== false ? ' checked' : '') + ' /></label>' +
        '</div></div></details>' +
        '<p class="text-[11px] text-muted">Drafts stay hidden from shoppers. Publish, then save storefront.</p>' +
        '</div>' +
        '<div class="lg:sticky lg:top-24">' +
        '<p class="mb-1.5 text-[10px] font-bold tracking-[1.6px] text-muted">LIVE PREVIEW</p>' +
        '<div class="relative h-[320px] overflow-hidden rounded-2xl border border-border bg-[#eceae6]">' +
        '<div class="absolute inset-0 bg-[#0a0f1f]/45"></div>' +
        '<div class="absolute flex items-center justify-center" style="' + (p.layout === 'split' || p.position === 'mc' ? 'inset:0;' : placePreview(p.position || 'mc') + 'position:absolute;') + '">' +
        previewCard(p) +
        '</div></div>' +
        '<p class="mt-1.5 text-[11px] text-muted">' + esc(p.layout || 'split') + ' · ' + esc(p.animation || 'fade') + ' · ' + esc(p.trigger || 'load') + ' · ' + Number(p.delay || 0) + 's</p>' +
        '</div></div>';
    } else {
      editor = '<p class="rounded-2xl border border-dashed border-border px-4 py-8 text-center text-sm text-muted">No popups yet. Pick a template to start.</p>';
    }

    host.innerHTML =
      '<div class="space-y-3">' +
      '<div><p class="mb-1.5 text-[10px] font-bold tracking-[1.6px] text-muted">READY-MADE TEMPLATES</p>' +
      '<div class="flex gap-2 overflow-x-auto pb-1">' + tpls + '</div></div>' +
      '<div class="flex flex-wrap items-center gap-1.5">' + list +
      (popups.length < 8
        ? '<button type="button" data-add class="rounded-full border border-dashed border-border px-2.5 py-1 text-[12px] font-semibold text-muted hover:text-foreground">Add popup</button>'
        : '<span class="text-[11px] text-muted">8 popups is the maximum.</span>') +
      '</div>' +
      editor +
      '</div>';

    bind();
  }

  function applyTemplate(id) {
    var t = TEMPLATES.find(function (x) { return x.id === id; });
    if (!t) return;
    var p = current();
    if (!p) {
      if (popups.length >= 8) return;
      p = basePopup();
      popups.push(p);
      selected = p.id;
    }
    var keepId = p.id;
    var keepStatus = p.status;
    var keepImage = p.image;
    var next = t.make();
    Object.keys(next).forEach(function (k) { p[k] = next[k]; });
    p.id = keepId;
    p.status = keepStatus;
    if (keepImage) p.image = keepImage;
    p.template = t.id;
    render();
  }

  function bind() {
    host.querySelectorAll('[data-tpl]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        applyTemplate(btn.getAttribute('data-tpl'));
      });
    });
    host.querySelectorAll('[data-pick]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        selected = btn.getAttribute('data-pick');
        render();
      });
    });
    var add = host.querySelector('[data-add]');
    if (add) {
      add.addEventListener('click', function () {
        if (popups.length >= 8) return;
        var n = basePopup();
        n.name = 'Newsletter';
        popups.push(n);
        selected = n.id;
        render();
      });
    }
    var p = current();
    if (!p) return;
    host.querySelectorAll('[data-k]').forEach(function (el) {
      var key = el.getAttribute('data-k');
      var ev = el.tagName === 'SELECT' || el.type === 'checkbox' || el.type === 'color' || el.type === 'number' ? 'change' : 'input';
      el.addEventListener(ev, function () {
        if (el.type === 'checkbox') p[key] = el.checked;
        else if (el.type === 'number') p[key] = Number(el.value);
        else if (key === 'choices') p.choices = el.value.split(',').map(function (s) { return s.trim(); }).filter(Boolean).slice(0, 4);
        else p[key] = el.value;
        if (key === 'name' || key === 'collectEmail') {
          render();
          var again = host.querySelector('[data-k="' + key + '"]');
          if (again && again.focus) again.focus();
          return;
        }
        refreshPreviewOnly();
      });
    });
    host.querySelectorAll('[data-pos]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        p.position = btn.getAttribute('data-pos');
        render();
      });
    });
    host.querySelectorAll('[data-layout]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        p.layout = btn.getAttribute('data-layout');
        render();
      });
    });
    var st = host.querySelector('[data-status]');
    if (st) {
      st.addEventListener('click', function () {
        p.status = p.status === 'published' ? 'draft' : 'published';
        render();
      });
    }
    var dup = host.querySelector('[data-dup]');
    if (dup) {
      dup.addEventListener('click', function () {
        if (popups.length >= 8) return;
        var copy = JSON.parse(JSON.stringify(p));
        copy.id = uid();
        copy.name = (p.name || 'Popup') + ' copy';
        copy.status = 'draft';
        popups.push(copy);
        selected = copy.id;
        render();
      });
    }
    var del = host.querySelector('[data-del]');
    if (del) {
      del.addEventListener('click', function () {
        if (!confirm('Delete this popup?')) return;
        popups = popups.filter(function (x) { return x.id !== p.id; });
        selected = popups[0] ? popups[0].id : null;
        render();
      });
    }
    var clear = host.querySelector('[data-img-clear]');
    if (clear) {
      clear.addEventListener('click', function () {
        p.image = '';
        render();
      });
    }
    var img = host.querySelector('[data-img]');
    if (img) {
      img.addEventListener('click', function () {
        openPicker(function (key) {
          p.image = key;
          render();
        });
      });
    }
  }

  function refreshPreviewOnly() {
    var active = document.activeElement;
    var focusKey = active && active.getAttribute && host.contains(active) ? active.getAttribute('data-k') : null;
    var start = active && typeof active.selectionStart === 'number' ? active.selectionStart : null;
    var end = active && typeof active.selectionEnd === 'number' ? active.selectionEnd : null;
    render();
    if (focusKey) {
      var el = host.querySelector('[data-k="' + focusKey + '"]');
      if (el) {
        el.focus();
        if (el.setSelectionRange && start != null) {
          try { el.setSelectionRange(start, end == null ? start : end); } catch (e) {}
        }
      }
    }
  }

  function openPicker(onPick) {
    var modal = document.createElement('div');
    modal.className = 'fixed inset-0 z-[96] flex items-center justify-center bg-black/50 p-4';
    modal.innerHTML =
      '<div class="flex max-h-[80vh] w-full max-w-lg flex-col overflow-hidden rounded-2xl bg-background shadow-xl"><div class="flex items-center justify-between border-b border-border px-4 py-3"><p class="font-display font-bold">Choose photo</p><button type="button" data-x class="text-sm font-semibold">Close</button></div><div data-grid class="grid grid-cols-3 gap-2 overflow-y-auto p-3 sm:grid-cols-4"></div></div>';
    document.body.appendChild(modal);
    modal.addEventListener('click', function (e) {
      if (e.target === modal || (e.target && e.target.getAttribute && e.target.getAttribute('data-x') != null)) modal.remove();
    });
    fetch(mediaUrl + '?kind=banner', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var grid = modal.querySelector('[data-grid]');
        var items = j.items || [];
        if (!items.length) {
          grid.innerHTML = '<p class="col-span-full py-8 text-center text-sm text-muted">No photos in the library yet.</p>';
          return;
        }
        items.forEach(function (m) {
          var b = document.createElement('button');
          b.type = 'button';
          b.className = 'aspect-square overflow-hidden rounded-xl bg-foreground/5';
          b.innerHTML = '<img src="' + esc(m.url || imgUrl(m.key)) + '" alt="" class="size-full object-cover" />';
          b.addEventListener('click', function () {
            onPick(m.key);
            modal.remove();
          });
          grid.appendChild(b);
        });
      })
      .catch(function () {
        var grid = modal.querySelector('[data-grid]');
        if (grid) grid.innerHTML = '<p class="col-span-full py-8 text-center text-sm text-muted">Could not load the media library.</p>';
      });
  }

  render();
})();
