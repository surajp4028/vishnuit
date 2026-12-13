(function () {
  var root = document.querySelector('[data-pages-admin].ashwa-page-editor') || document.querySelector('[data-pages-admin]');
  var form = document.querySelector('[data-page-edit]');
  if (!form || !root) return;

  var editor = form.querySelector('[data-rte-editor]');
  var htmlBox = form.querySelector('[data-rte-html]');
  var hidden = form.querySelector('[data-page-content]');
  var wordsEl = form.querySelector('[data-rte-words]');
  var modeBtns = form.querySelectorAll('[data-rte-mode]');
  var insertOpens = form.querySelectorAll('[data-pe-insert-open]');
  var insertMenu = form.querySelector('[data-pe-insert-menu]');
  var insertClose = form.querySelector('[data-pe-insert-close]');
  var selbar = form.querySelector('[data-pe-selbar]');
  var blockbar = form.querySelector('[data-pe-blockbar]');
  var leaveModal = form.querySelector('[data-pe-leave]');
  var mediaModal = form.querySelector('[data-pe-media]');
  var fieldModal = form.querySelector('[data-pe-field]');
  var uploadUrl = root.getAttribute('data-upload') || '';
  var mediaUrl = root.getAttribute('data-media') || '';
  var csrf = root.getAttribute('data-csrf') || '';
  var base = root.getAttribute('data-base') || '';
  var mode = 'visual';
  var activeBlock = null;
  var dirty = false;
  var allowLeave = false;
  var baseline = '';
  var leaveHref = '';
  var leaveBack = false;
  var mediaMode = 'insert'; // insert | replace | gallery
  var dragEl = null;
  var BLOCK_SEL = 'P,H1,H2,H3,H4,BLOCKQUOTE,PRE,UL,OL,TABLE,HR,FIGURE,.ashwa-embed,.ashwa-pe-img,.ashwa-pe-cols,.ashwa-pe-gallery,.ashwa-pe-spacer';

  form.querySelectorAll('[data-pe-panel-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (root.hasAttribute('data-panel-open')) root.removeAttribute('data-panel-open');
      else root.setAttribute('data-panel-open', '');
    });
  });

  var useTextBtn = form.querySelector('[data-pe-use-text]');
  var textWrap = form.querySelector('[data-pe-text-editor]');
  if (useTextBtn && textWrap) {
    useTextBtn.addEventListener('click', function () {
      textWrap.scrollIntoView({ behavior: 'smooth', block: 'start' });
      var title = form.querySelector('.ashwa-pe-title, [name="title"]');
      if (title && typeof title.focus === 'function') title.focus();
    });
  }

  // Ashwa Builder owns this page — keep settings/save, skip the text RTE.
  if (!editor) {
    return;
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }

  function urlOf(key) {
    if (!key) return '';
    if (/^https?:\/\//i.test(key)) return key;
    return (base || '').replace(/\/$/, '') + '/' + String(key).replace(/^\/+/, '');
  }

  function contentHtml() {
    if (mode === 'html' && htmlBox) return htmlBox.value;
    return editor ? editor.innerHTML : '';
  }

  function snapshot() {
    var fd = new FormData(form);
    var parts = [];
    fd.forEach(function (v, k) {
      if (k === 'content' || k === '_csrf' || k === 'action' || k === 'save_as') return;
      parts.push(k + '=' + String(v));
    });
    parts.push('content=' + contentHtml());
    return parts.join('&');
  }

  function markClean() {
    baseline = snapshot();
    dirty = false;
  }

  function checkDirty() {
    dirty = snapshot() !== baseline;
    return dirty;
  }

  function wordCount(html) {
    var t = String(html || '')
      .replace(/<[^>]+>/g, ' ')
      .replace(/&nbsp;/gi, ' ')
      .replace(/\s+/g, ' ')
      .trim();
    return t ? t.split(' ').length : 0;
  }

  function syncWords() {
    if (!wordsEl) return;
    wordsEl.textContent = wordCount(contentHtml()) + ' words';
  }

  function setMode(next) {
    if (!editor) return;
    mode = next === 'html' ? 'html' : 'visual';
    modeBtns.forEach(function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-rte-mode') === mode);
    });
    if (mode === 'html') {
      if (htmlBox) {
        htmlBox.value = editor.innerHTML;
        htmlBox.hidden = false;
      }
      editor.hidden = true;
      closeInsert();
      hideSelbar();
      clearBlock();
    } else {
      if (htmlBox) {
        editor.innerHTML = htmlBox.value;
        htmlBox.hidden = true;
      }
      editor.hidden = false;
      wrapLooseImages();
      enableBlockDrag();
    }
    syncWords();
  }

  form.addEventListener('submit', function () {
    if (hidden) hidden.value = contentHtml();
    allowLeave = true;
    dirty = false;
  });

  modeBtns.forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      setMode(btn.getAttribute('data-rte-mode') || 'visual');
    });
  });

  function closeInsert() {
    if (!insertMenu) return;
    insertMenu.hidden = true;
    insertOpens.forEach(function (b) { b.setAttribute('aria-expanded', 'false'); });
  }

  function openInsert() {
    if (!insertMenu) return;
    insertMenu.hidden = false;
    insertOpens.forEach(function (b) { b.setAttribute('aria-expanded', 'true'); });
    window.requestAnimationFrame(function () {
      var r = insertMenu.getBoundingClientRect();
      var topLimit = 128;
      var bottomLimit = window.innerHeight - 16;
      var delta = 0;
      if (r.bottom > bottomLimit) delta = r.bottom - bottomLimit + 12;
      if (r.top + delta < topLimit) delta = r.top - topLimit - 8;
      if (delta) window.scrollBy({ top: delta, behavior: 'smooth' });
    });
  }

  if (insertMenu && insertOpens.length) {
    insertOpens.forEach(function (btn) {
      btn.addEventListener('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (insertMenu.hidden) openInsert();
        else closeInsert();
      });
    });
    if (insertClose) {
      insertClose.addEventListener('click', function (e) {
        e.preventDefault();
        closeInsert();
      });
    }
    document.addEventListener('click', function (e) {
      if (!insertMenu || insertMenu.hidden) return;
      if (e.target.closest && (e.target.closest('[data-pe-insert-menu]') || e.target.closest('[data-pe-insert-open]'))) return;
      closeInsert();
    });
  }

  /** Always append at bottom of editor */
  function appendHtml(html) {
    if (!editor || mode === 'html') return;
    var wrap = document.createElement('div');
    wrap.innerHTML = html;
    while (wrap.firstChild) editor.appendChild(wrap.firstChild);
    wrapLooseImages();
    enableBlockDrag();
    syncWords();
    dirty = true;
    var last = editor.lastElementChild;
    if (last) {
      last.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      selectBlock(last.matches(BLOCK_SEL) ? last : findBlock(last) || last);
    }
  }

  function openField(title, placeholder, value, onOk) {
    if (!fieldModal) return;
    var titleEl = fieldModal.querySelector('[data-pe-field-title]');
    var input = fieldModal.querySelector('[data-pe-field-input]');
    var ok = fieldModal.querySelector('[data-pe-field-ok]');
    var cancel = fieldModal.querySelector('[data-pe-field-cancel]');
    if (titleEl) titleEl.textContent = title;
    if (input) {
      input.placeholder = placeholder || '';
      input.value = value || '';
    }
    fieldModal.hidden = false;
    document.body.style.overflow = 'hidden';
    if (input) setTimeout(function () { input.focus(); input.select(); }, 20);

    function close() {
      fieldModal.hidden = true;
      document.body.style.overflow = '';
      ok.removeEventListener('click', onConfirm);
      cancel.removeEventListener('click', close);
      fieldModal.removeEventListener('click', onBg);
    }
    function onConfirm() {
      var v = input ? input.value.trim() : '';
      close();
      if (v) onOk(v);
    }
    function onBg(e) {
      if (e.target === fieldModal) close();
    }
    ok.addEventListener('click', onConfirm);
    cancel.addEventListener('click', close);
    fieldModal.addEventListener('click', onBg);
  }

  function openMedia(modeName) {
    if (!mediaModal) return;
    mediaMode = modeName === 'replace' ? 'replace' : (modeName === 'gallery' ? 'gallery' : 'insert');
    var title = mediaModal.querySelector('#pe-media-title');
    var hint = mediaModal.querySelector('.ashwa-pe-modal-text');
    var go = mediaModal.querySelector('[data-pe-media-insert]');
    if (title) title.textContent = mediaMode === 'replace' ? 'Replace image' : (mediaMode === 'gallery' ? 'Insert gallery' : 'Insert image');
    if (hint) hint.textContent = mediaMode === 'gallery' ? 'Select one or more images, then insert.' : 'Upload or pick from library, then set width.';
    if (go) go.hidden = mediaMode !== 'gallery';
    mediaModal.hidden = false;
    document.body.style.overflow = 'hidden';
    loadMediaGrid();
  }

  function closeMedia() {
    if (!mediaModal) return;
    mediaModal.hidden = true;
    document.body.style.overflow = '';
  }

  function loadMediaGrid() {
    var grid = mediaModal.querySelector('[data-pe-media-grid]');
    if (!grid) return;
    grid.innerHTML = '<p class="text-sm text-muted">Loading…</p>';
    var q = mediaUrl + (mediaUrl.indexOf('?') >= 0 ? '&' : '?') + 'kind=banner';
    fetch(q, { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var items = ((j && j.items) || []).filter(function (it) {
          var mime = String(it.mime || '');
          var k = String(it.kind || '');
          if (k.indexOf('video') >= 0 || mime.indexOf('video/') === 0) return false;
          if (k === 'document') return false;
          return true;
        });
        if (!items.length) {
          grid.innerHTML = '<p class="text-sm text-muted">No images yet. Upload above.</p>';
          return;
        }
        grid.innerHTML = items
          .map(function (it) {
            var key = it.key || it.path;
            var u = it.url || urlOf(key);
            var thumb = it.thumb || u;
            return (
              '<button type="button" data-pe-media-pick="' +
              esc(key) +
              '" data-pe-media-url="' +
              esc(u) +
              '" class="ashwa-pe-media-item"><img src="' +
              esc(thumb) +
              '" alt="" draggable="false"></button>'
            );
          })
          .join('');
      })
      .catch(function () {
        grid.innerHTML = '<p class="text-sm text-muted">Could not load media.</p>';
      });
  }

  function mediaWidth() {
    var sel = mediaModal && mediaModal.querySelector('[data-pe-media-width]');
    return (sel && sel.value) || '100%';
  }

  function figureHtml(src, width) {
    width = width || '100%';
    return (
      '<figure class="ashwa-pe-img" contenteditable="false" style="width:' +
      esc(width) +
      ';max-width:100%;margin:1rem auto;text-align:center">' +
      '<img src="' +
      esc(src) +
      '" alt="" style="width:100%;max-width:100%;height:auto;border-radius:12px;display:block">' +
      '</figure>'
    );
  }

  function applyImage(src, width) {
    width = width || '100%';
    if (mediaMode === 'replace' && activeBlock && isImageBlock(activeBlock)) {
      var img = activeBlock.querySelector('img') || activeBlock;
      img.setAttribute('src', src);
      activeBlock.style.width = width;
      activeBlock.style.maxWidth = '100%';
      img.style.width = '100%';
      img.style.height = 'auto';
      dirty = true;
      placeBlockbar();
      syncWords();
      return;
    }
    appendHtml(figureHtml(src, width));
  }

  function insertGallery(urls) {
    if (!urls.length) return;
    var cells = urls.map(function (src) {
      return '<figure class="ashwa-pe-img" contenteditable="false"><img src="' + esc(src) + '" alt=""></figure>';
    }).join('');
    appendHtml('<div class="ashwa-pe-gallery" contenteditable="false">' + cells + '</div>');
  }

  if (mediaModal) {
    var mediaClose = mediaModal.querySelector('[data-pe-media-close]');
    if (mediaClose) mediaClose.addEventListener('click', closeMedia);
    mediaModal.addEventListener('click', function (e) {
      if (e.target === mediaModal) closeMedia();
      var pick = e.target.closest('[data-pe-media-pick]');
      if (pick) {
        if (mediaMode === 'gallery') {
          pick.classList.toggle('is-on');
          var go = mediaModal.querySelector('[data-pe-media-insert]');
          var n = mediaModal.querySelectorAll('[data-pe-media-pick].is-on').length;
          if (go) {
            go.hidden = false;
            go.textContent = n ? ('Insert ' + n) : 'Insert selected';
          }
          return;
        }
        applyImage(pick.getAttribute('data-pe-media-url') || urlOf(pick.getAttribute('data-pe-media-pick')), mediaWidth());
        closeMedia();
      }
    });
    var galleryGo = mediaModal.querySelector('[data-pe-media-insert]');
    if (galleryGo) {
      galleryGo.addEventListener('click', function () {
        var urls = [];
        mediaModal.querySelectorAll('[data-pe-media-pick].is-on').forEach(function (b) {
          urls.push(b.getAttribute('data-pe-media-url') || urlOf(b.getAttribute('data-pe-media-pick')));
        });
        insertGallery(urls);
        closeMedia();
      });
    }
    var upBtn = mediaModal.querySelector('[data-pe-media-upload]');
    var fileInp = mediaModal.querySelector('[data-pe-media-file]');
    if (upBtn && fileInp) {
      upBtn.addEventListener('click', function () { fileInp.click(); });
      fileInp.addEventListener('change', function () {
        var f = fileInp.files && fileInp.files[0];
        fileInp.value = '';
        if (!f) return;
        var fd = new FormData();
        fd.append('file', f);
        fd.append('kind', 'banner');
        fd.append('_csrf', csrf);
        upBtn.disabled = true;
        upBtn.textContent = 'Uploading…';
        fetch(uploadUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            upBtn.disabled = false;
            upBtn.textContent = 'Upload';
            if (!j || !j.ok) throw new Error((j && j.error) || 'Upload failed');
            var key = j.path || j.key || '';
            applyImage(urlOf(key), mediaWidth());
            closeMedia();
          })
          .catch(function () {
            upBtn.disabled = false;
            upBtn.textContent = 'Upload';
          });
      });
    }
  }

  var NUMBERED = { decimal: 1, 'lower-alpha': 1, 'upper-alpha': 1, 'lower-roman': 1, 'upper-roman': 1 };

  function applyListStyle(style) {
    if (!editor || !style) return;
    var numbered = !!NUMBERED[style];
    var sel = window.getSelection();
    var node = sel && sel.anchorNode;
    var el = node ? (node.nodeType === 1 ? node : node.parentElement) : null;
    var list = el && editor.contains(el) && el.closest ? el.closest('ul, ol') : null;
    if (!list || !editor.contains(list)) {
      appendHtml(numbered
        ? '<ol style="list-style-type:' + style + '"><li><br></li></ol>'
        : '<ul style="list-style-type:' + style + '"><li><br></li></ul>');
      return;
    }
    var next = list;
    if (numbered && list.tagName === 'UL') {
      next = document.createElement('ol');
      next.innerHTML = list.innerHTML;
      list.replaceWith(next);
    } else if (!numbered && list.tagName === 'OL') {
      next = document.createElement('ul');
      next.innerHTML = list.innerHTML;
      list.replaceWith(next);
    }
    next.style.listStyleType = style;
    dirty = true;
    selectBlock(next);
    syncWords();
  }

  form.querySelectorAll('[data-pe-list]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      applyListStyle(btn.getAttribute('data-pe-list') || 'disc');
    });
  });
  var listStyleSel = form.querySelector('[data-pe-list-style]');
  if (listStyleSel) {
    listStyleSel.addEventListener('change', function () {
      if (!listStyleSel.value) return;
      applyListStyle(listStyleSel.value);
      listStyleSel.value = '';
    });
  }
  var savedRange = null;
  var palette = form.querySelector('[data-pe-palette]');
  var paletteGrid = form.querySelector('[data-pe-palette-grid]');
  var paletteLabel = form.querySelector('[data-pe-palette-label]');
  var paletteKind = 'fore';
  var TEXT_COLORS = ['#18181b','#3f3f46','#71717a','#b91c1c','#c2410c','#a16207','#15803d','#1d4ed8','#6d28d9','#ffffff'];
  var BACK_COLORS = ['transparent','#fef08a','#bbf7d0','#bfdbfe','#fecaca','#e9d5ff','#fed7aa','#e4e4e7','#18181b'];

  function saveRange() {
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount || !editor) return;
    if (!editor.contains(sel.anchorNode)) return;
    savedRange = sel.getRangeAt(0).cloneRange();
  }

  function restoreRange() {
    if (!savedRange || !editor) return;
    editor.focus();
    var sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(savedRange);
  }

  function applyPaint(kind, hex) {
    restoreRange();
    try { document.execCommand('styleWithCSS', false, true); } catch (err) {}
    if (kind === 'fore') document.execCommand('foreColor', false, hex);
    else if (hex === 'transparent') {
      document.execCommand('hiliteColor', false, 'transparent');
      document.execCommand('backColor', false, 'transparent');
    } else {
      if (!document.execCommand('hiliteColor', false, hex)) document.execCommand('backColor', false, hex);
    }
    saveRange();
    dirty = true;
  }

  function closePalette() {
    if (palette) palette.hidden = true;
  }

  function openPalette(kind, anchor) {
    if (!palette || !paletteGrid) return;
    paletteKind = kind;
    if (paletteLabel) paletteLabel.textContent = kind === 'fore' ? 'Text color' : 'Background';
    var colors = kind === 'fore' ? TEXT_COLORS : BACK_COLORS;
    paletteGrid.innerHTML = colors.map(function (c) {
      var label = c === 'transparent' ? 'None' : '';
      return '<button type="button" class="ashwa-pe-dot" data-pe-swatch="' + c + '" style="background:' + (c === 'transparent' ? '#fff' : c) + '" title="' + c + '">' + label + '</button>';
    }).join('');
    palette.hidden = false;
    var r = anchor.getBoundingClientRect();
    palette.style.left = Math.max(8, Math.min(window.innerWidth - 220, r.left)) + 'px';
    palette.style.top = (r.bottom + 6) + 'px';
  }

  form.querySelectorAll('[data-pe-color-open]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) {
      e.preventDefault();
      saveRange();
    });
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var kind = btn.getAttribute('data-pe-color-open');
      if (palette && !palette.hidden && paletteKind === kind) closePalette();
      else openPalette(kind, btn);
    });
  });
  if (paletteGrid) {
    paletteGrid.addEventListener('mousedown', function (e) { e.preventDefault(); });
    paletteGrid.addEventListener('click', function (e) {
      var dot = e.target.closest('[data-pe-swatch]');
      if (!dot) return;
      e.preventDefault();
      applyPaint(paletteKind, dot.getAttribute('data-pe-swatch'));
    });
  }
  var customColor = form.querySelector('[data-pe-custom-color]');
  if (customColor) {
    customColor.addEventListener('input', function () {
      applyPaint(paletteKind, customColor.value);
    });
  }
  document.addEventListener('mousedown', function (e) {
    if (!palette || palette.hidden) return;
    if (palette.contains(e.target)) return;
    if (e.target.closest && e.target.closest('[data-pe-color-open]')) return;
    closePalette();
  });

  function toggleDropcap() {
    saveRange();
    var node = savedRange && savedRange.startContainer;
    var el = node ? (node.nodeType === 1 ? node : node.parentElement) : null;
    var block = el && el.closest ? el.closest('p,h1,h2,h3,h4,blockquote') : null;
    if ((!block || !editor.contains(block)) && activeBlock && activeBlock.matches('p,h1,h2,h3,h4,blockquote')) block = activeBlock;
    if (!block || !editor.contains(block)) block = editor.querySelector('p');
    if (!block) return;
    var letter = block.querySelector(':scope > .ashwa-dropcap-letter');
    if (letter) {
      letter.replaceWith(document.createTextNode(letter.textContent || ''));
      block.classList.remove('ashwa-dropcap');
      block.normalize();
      dirty = true;
      return;
    }
    var textNode = null;
    var walker = document.createTreeWalker(block, NodeFilter.SHOW_TEXT, null);
    var n;
    while ((n = walker.nextNode())) {
      if ((n.textContent || '').replace(/\u00a0/g, ' ').trim()) { textNode = n; break; }
    }
    if (!textNode) return;
    var raw = textNode.textContent || '';
    var i = 0;
    while (i < raw.length && /\s/.test(raw.charAt(i))) i++;
    if (i >= raw.length) return;
    var span = document.createElement('span');
    span.className = 'ashwa-dropcap-letter';
    span.textContent = raw.charAt(i);
    var after = raw.slice(i + 1);
    var before = raw.slice(0, i);
    var parent = textNode.parentNode;
    if (before) parent.insertBefore(document.createTextNode(before), textNode);
    parent.insertBefore(span, textNode);
    textNode.textContent = after;
    block.classList.add('ashwa-dropcap');
    dirty = true;
  }
  form.querySelectorAll('[data-pe-dropcap]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); saveRange(); });
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      toggleDropcap();
    });
  });

  var FORMAT_CMDS = {
    bold: 1, italic: 1, underline: 1, strikeThrough: 1,
    justifyLeft: 1, justifyCenter: 1, justifyRight: 1, justifyFull: 1,
    indent: 1, outdent: 1, undo: 1, redo: 1, removeFormat: 1, unlink: 1
  };

  function runCmd(cmd) {
    if (!editor || mode === 'html') return;

    if (cmd === 'justifyLeft' || cmd === 'justifyCenter' || cmd === 'justifyRight' || cmd === 'justifyFull') {
      alignText(cmd === 'justifyCenter' ? 'center' : cmd === 'justifyRight' ? 'right' : cmd === 'justifyFull' ? 'justify' : 'left');
      return;
    }

    if (FORMAT_CMDS[cmd]) {
      restoreRange();
      editor.focus();
      document.execCommand(cmd, false, null);
      dirty = true;
      syncWords();
      return;
    }

    if (cmd === 'createLink') {
      var hasSel = savedRange && !savedRange.collapsed && editor.contains(savedRange.startContainer);
      openField('Add link', 'https://', 'https://', function (url) {
        if (hasSel) {
          restoreRange();
          editor.focus();
          document.execCommand('createLink', false, url);
          dirty = true;
          syncWords();
        } else {
          appendHtml('<p><a href="' + esc(url) + '" target="_blank" rel="noopener">' + esc(url) + '</a></p>');
        }
      });
      return;
    }
    if (cmd === 'insertImage') {
      openMedia('insert');
      return;
    }
    if (cmd === 'insertGallery') {
      openMedia('gallery');
      return;
    }
    if (cmd === 'insertVideo') {
      openField('Video URL', 'YouTube / Vimeo URL', 'https://', function (v) {
        var embed = v;
        var yt = v.match(/(?:youtu\.be\/|youtube\.com\/(?:watch\?v=|embed\/))([\w-]{6,})/i);
        var vm = v.match(/vimeo\.com\/(\d+)/i);
        if (yt) embed = 'https://www.youtube.com/embed/' + yt[1];
        else if (vm) embed = 'https://player.vimeo.com/video/' + vm[1];
        appendHtml(
          '<div class="ashwa-embed" contenteditable="false" draggable="true" style="position:relative;padding-bottom:56.25%;height:0;overflow:hidden;border-radius:16px;margin:1rem 0">' +
            '<iframe src="' +
            esc(embed) +
            '" style="position:absolute;inset:0;width:100%;height:100%;border:0" allowfullscreen loading="lazy"></iframe>' +
            '</div>'
        );
      });
      return;
    }
    if (cmd === 'insertTable') {
      appendHtml(
        '<table><thead><tr><th>Heading</th><th>Heading</th></tr></thead>' +
          '<tbody><tr><td>Cell</td><td>Cell</td></tr><tr><td>Cell</td><td>Cell</td></tr></tbody></table>'
      );
      return;
    }
    if (cmd === 'insertColumns') {
      appendHtml(
        '<div class="ashwa-pe-cols">' +
          '<div class="ashwa-pe-col"><p>Column one</p></div>' +
          '<div class="ashwa-pe-col"><p>Column two</p></div>' +
        '</div>'
      );
      return;
    }
    if (cmd === 'insertHr') {
      appendHtml('<hr class="ashwa-pe-hr" contenteditable="false">');
      return;
    }
    if (cmd === 'insertSpacer') {
      appendHtml('<div class="ashwa-pe-spacer" contenteditable="false" style="height:2.5rem" aria-hidden="true"></div>');
      return;
    }
    if (cmd === 'insertButton') {
      openField('Button label', 'Shop now', 'Shop now', function (lab) {
        openField('Button URL', 'https://', 'https://', function (url) {
          appendHtml(
            '<p style="margin:1rem 0"><a href="' +
              esc(url) +
              '" style="display:inline-block;background:#111;color:#fff;padding:0.65rem 1.15rem;border-radius:999px;text-decoration:none;font-weight:700">' +
              esc(lab) +
              '</a></p>'
          );
        });
      });
      return;
    }
    if (cmd === 'insertShortcode') {
      openField('Shortcode', '[contact_cards]', '[contact_cards]', function (sc) {
        appendHtml('<p>' + esc(sc) + '</p>');
      });
      return;
    }
    if (cmd === 'insertHtml') {
      openField('Custom HTML', '<div>…</div>', '', function (html) {
        appendHtml(html);
      });
      return;
    }
    if (cmd === 'insertUnorderedList') {
      applyListStyle('disc');
      return;
    }
    if (cmd === 'insertOrderedList') {
      applyListStyle('decimal');
      return;
    }
    if (cmd.indexOf('formatBlock:') === 0) {
      var tag = cmd.split(':')[1];
      var samples = {
        p: '<p>New paragraph</p>',
        h1: '<h1>Heading 1</h1>',
        h2: '<h2>Heading 2</h2>',
        h3: '<h3>Heading 3</h3>',
        h4: '<h4>Heading 4</h4>',
        blockquote: '<blockquote>Quote</blockquote>',
        pre: '<pre>code block</pre>'
      };
      appendHtml(samples[tag] || ('<' + tag + '><br></' + tag + '>'));
      return;
    }
    editor.focus();
    document.execCommand(cmd, false, null);
    dirty = true;
    syncWords();
  }

  form.querySelectorAll('[data-rte-cmd], [data-pe-align], [data-pe-dropcap], [data-pe-color-open], [data-pe-case-btn]').forEach(function (btn) {
    btn.addEventListener('mousedown', function (e) {
      if ((e.target.tagName || '').toUpperCase() === 'SELECT') return;
      e.preventDefault();
      saveRange();
    });
  });
  form.querySelectorAll('[data-pe-block-style], [data-pe-lh]').forEach(function (sel) {
    sel.addEventListener('mousedown', function () { saveRange(); });
  });

  form.querySelectorAll('[data-rte-cmd]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      runCmd(btn.getAttribute('data-rte-cmd') || '');
      closeInsert();
    });
  });

  function blockForEdit() {
    var node = savedRange && savedRange.startContainer;
    var found = node ? findBlock(node) : null;
    if (found) return found;
    if (activeBlock && editor.contains(activeBlock)) return activeBlock;
    return null;
  }

  function alignText(align) {
    restoreRange();
    var block = blockForEdit();
    if (!block) return;
    if (isImageBlock(block)) {
      selectBlock(block);
      alignBlock(align === 'justify' ? 'center' : align);
      return;
    }
    if (block.matches('TABLE')) {
      block.querySelectorAll('td,th').forEach(function (cell) { cell.style.textAlign = align; });
    } else if (block.matches('UL,OL')) {
      block.style.textAlign = align;
      block.querySelectorAll('li').forEach(function (li) { li.style.textAlign = align; });
    } else {
      block.style.textAlign = align;
    }
    dirty = true;
    selectBlock(block);
  }

  form.querySelectorAll('[data-pe-align]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      alignText(btn.getAttribute('data-pe-align') || 'left');
    });
  });

  function applyCase(mode) {
    restoreRange();
    var sel = window.getSelection();
    if (!sel || !sel.rangeCount || sel.isCollapsed || !editor.contains(sel.anchorNode)) return;
    var text = sel.toString();
    var next = text;
    if (mode === 'upper') next = text.toLocaleUpperCase();
    else if (mode === 'lower') next = text.toLocaleLowerCase();
    else if (mode === 'cap') {
      next = text.toLocaleLowerCase().replace(/(^|\s)(\S)/g, function (m, a, b) { return a + b.toLocaleUpperCase(); });
    } else if (mode === 'sentence') {
      next = text.toLocaleLowerCase().replace(/(^\s*\S|[.!?]\s+\S)/g, function (m) { return m.toLocaleUpperCase(); });
    }
    editor.focus();
    document.execCommand('insertText', false, next);
    dirty = true;
    syncWords();
  }

  function applyBlockStyle(tag) {
    if (!tag) return;
    restoreRange();
    var block = blockForEdit();
    if (!block || !block.parentNode) {
      appendHtml('<' + tag + '>' + (tag === 'pre' ? 'Code' : 'Text') + '</' + tag + '>');
      return;
    }
    if (block.matches('TABLE,HR,FIGURE,UL,OL') || block.classList.contains('ashwa-pe-img') || block.classList.contains('ashwa-pe-cols')) return;
    var next = document.createElement(tag);
    next.innerHTML = block.innerHTML || '<br>';
    if (block.getAttribute('style')) next.setAttribute('style', block.getAttribute('style'));
    block.replaceWith(next);
    dirty = true;
    selectBlock(next);
    syncWords();
  }

  var styleSel = form.querySelector('[data-pe-block-style]');
  if (styleSel) {
    styleSel.addEventListener('change', function () {
      if (!styleSel.value) return;
      applyBlockStyle(styleSel.value);
      styleSel.value = '';
    });
  }
  form.querySelectorAll('[data-pe-case-btn]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      applyCase(btn.getAttribute('data-pe-case-btn') || 'upper');
    });
  });

  function applyLineHeight(value) {
    if (!value) return;
    restoreRange();
    var block = blockForEdit();
    if (!block) return;
    block.style.lineHeight = value;
    block.style.setProperty('--pe-lh', value);
    dirty = true;
  }
  form.querySelectorAll('[data-pe-lh]').forEach(function (sel) {
    sel.addEventListener('change', function () {
      if (!sel.value) return;
      applyLineHeight(sel.value);
      sel.value = '';
    });
  });

  function hideSelbar() {
    if (selbar) selbar.hidden = true;
  }

  function placeSelbar() {
    if (!selbar || !editor || mode === 'html') return;
    var sel = window.getSelection();
    if (!sel || sel.isCollapsed || !sel.rangeCount || !editor.contains(sel.anchorNode)) {
      hideSelbar();
      return;
    }
    hideBlockbar();
    var rect = sel.getRangeAt(0).getBoundingClientRect();
    if (!rect || (rect.width === 0 && rect.height === 0)) {
      hideSelbar();
      return;
    }
    selbar.hidden = false;
    var barW = selbar.offsetWidth || 220;
    selbar.style.left = Math.min(window.innerWidth - barW - 12, Math.max(12, rect.left + rect.width / 2 - barW / 2)) + 'px';
    selbar.style.top = Math.max(12, rect.top - 44) + 'px';
  }

  function wrapLooseImages() {
    if (!editor) return;
    Array.prototype.slice.call(editor.querySelectorAll('img')).forEach(function (img) {
      if (img.closest('figure.ashwa-pe-img')) return;
      var fig = document.createElement('figure');
      fig.className = 'ashwa-pe-img';
      fig.setAttribute('contenteditable', 'false');
      fig.setAttribute('draggable', 'true');
      fig.style.margin = '1rem 0';
      fig.style.textAlign = 'center';
      img.style.maxWidth = '100%';
      img.style.borderRadius = img.style.borderRadius || '12px';
      img.parentNode.insertBefore(fig, img);
      fig.appendChild(img);
    });
  }

  function isImageBlock(el) {
    return !!(el && (el.matches('figure.ashwa-pe-img') || (el.querySelector && el.querySelector(':scope > img'))));
  }

  function blockKind(el) {
    if (!el) return 'text';
    if (isImageBlock(el) || el.matches('IMG')) return 'image';
    if (el.matches('.ashwa-embed') || (el.querySelector && el.querySelector('iframe'))) return 'video';
    if (el.matches('TABLE')) return 'table';
    if (el.matches('.ashwa-pe-cols')) return 'columns';
    if (el.matches('UL,OL')) return 'list';
    if (el.matches('H1,H2,H3,H4')) return 'heading';
    if (el.matches('BLOCKQUOTE')) return 'quote';
    if (el.matches('HR')) return 'divider';
    return 'text';
  }

  function findBlock(node) {
    if (!editor || !node) return null;
    if (node === editor) return null;
    var el = node.nodeType === 1 ? node : node.parentElement;
    while (el && el !== editor) {
      if (el.matches && el.matches(BLOCK_SEL)) return el;
      if (el.matches && el.matches('IMG')) return el.closest('figure.ashwa-pe-img') || el.parentElement;
      el = el.parentElement;
    }
    return null;
  }

  function clearBlock() {
    if (activeBlock) activeBlock.classList.remove('is-pe-selected');
    activeBlock = null;
    hideBlockbar();
  }

  function hideBlockbar() {
    if (blockbar) blockbar.hidden = true;
  }

  function placeBlockbar() {
    if (!blockbar || !activeBlock || mode === 'html') {
      hideBlockbar();
      return;
    }
    var rect = activeBlock.getBoundingClientRect();
    if (!rect || rect.width === 0) {
      hideBlockbar();
      return;
    }
    var kind = blockKind(activeBlock);
    blockbar.setAttribute('data-kind', kind);
    var inCols = activeBlock.closest && activeBlock.closest('.ashwa-pe-cols');
    blockbar.querySelectorAll('[data-pe-for]').forEach(function (n) {
      var want = n.getAttribute('data-pe-for');
      n.hidden = !(want === kind || (want === 'columns' && inCols));
    });
    var size = blockbar.querySelector('[data-pe-img-size]');
    var alt = blockbar.querySelector('[data-pe-alt]');
    if (kind === 'image') {
      var img = activeBlock.querySelector('img');
      if (size && document.activeElement !== size) {
        var w = parseFloat(activeBlock.style.width);
        size.value = w && String(activeBlock.style.width).indexOf('%') >= 0 ? String(Math.round(w)) : '100';
      }
      if (alt && img && document.activeElement !== alt) alt.value = img.getAttribute('alt') || '';
    }
    if (kind === 'divider') syncDividerControls();
    blockbar.hidden = false;
    var barW = blockbar.offsetWidth || 320;
    blockbar.style.left = Math.min(window.innerWidth - barW - 12, Math.max(12, rect.left + rect.width / 2 - barW / 2)) + 'px';
    blockbar.style.top = Math.max(8, rect.top - 48) + 'px';
  }

  function selectBlock(el) {
    if (!el || !editor.contains(el)) {
      clearBlock();
      return;
    }
    if (activeBlock) activeBlock.classList.remove('is-pe-selected');
    activeBlock = el;
    activeBlock.classList.add('is-pe-selected');
    hideSelbar();
    placeBlockbar();
  }

  function moveBlock(dir) {
    if (!activeBlock || !activeBlock.parentNode) return;
    if (dir < 0 && activeBlock.previousElementSibling) {
      activeBlock.parentNode.insertBefore(activeBlock, activeBlock.previousElementSibling);
    } else if (dir > 0 && activeBlock.nextElementSibling) {
      activeBlock.parentNode.insertBefore(activeBlock.nextElementSibling, activeBlock);
    }
    dirty = true;
    placeBlockbar();
  }

  function alignBlock(align) {
    if (!activeBlock) return;
    if (isImageBlock(activeBlock)) {
      var fig = activeBlock;
      var img = fig.querySelector('img');
      fig.style.float = 'none';
      fig.style.display = 'block';
      fig.style.margin = '1rem auto';
      fig.style.textAlign = 'center';
      if (!fig.style.width) fig.style.width = '100%';
      if (align === 'left') {
        fig.style.float = 'left';
        fig.style.margin = '0.25rem 1rem 0.6rem 0';
        fig.style.textAlign = 'left';
        if (!fig.style.width || fig.style.width === '100%') fig.style.width = '46%';
      } else if (align === 'right') {
        fig.style.float = 'right';
        fig.style.margin = '0.25rem 0 0.6rem 1rem';
        fig.style.textAlign = 'right';
        if (!fig.style.width || fig.style.width === '100%') fig.style.width = '46%';
      }
      if (img) {
        img.style.width = '100%';
        img.style.height = 'auto';
        img.style.maxWidth = '100%';
        img.style.display = 'block';
      }
    } else {
      activeBlock.style.textAlign = align;
    }
    dirty = true;
    placeBlockbar();
  }

  function setBlockWidth(w) {
    if (!activeBlock || !isImageBlock(activeBlock)) return;
    var fig = activeBlock;
    var img = fig.querySelector('img') || fig;
    fig.style.width = w;
    fig.style.maxWidth = '100%';
    if (img && img !== fig) {
      img.style.width = '100%';
      img.style.maxWidth = '100%';
      img.style.height = 'auto';
    }
    dirty = true;
  }

  function hrEl() {
    if (!activeBlock) return null;
    return activeBlock.matches('HR') ? activeBlock : activeBlock.querySelector('hr');
  }

  function paintDivider() {
    var hr = hrEl();
    if (!hr) return;
    var color = (blockbar.querySelector('[data-pe-hr-color]') || {}).value || '#d4d4d8';
    var size = (blockbar.querySelector('[data-pe-hr-size]') || {}).value || '2';
    var style = (blockbar.querySelector('[data-pe-hr-style]') || {}).value || 'solid';
    var width = (blockbar.querySelector('[data-pe-hr-width]') || {}).value || '100%';
    hr.style.border = '0';
    hr.style.borderTop = size + 'px ' + style + ' ' + color;
    hr.style.width = width;
    hr.style.maxWidth = '100%';
    hr.style.height = '0';
    hr.style.padding = '10px 0';
    hr.style.boxSizing = 'content-box';
    hr.style.marginTop = '1.1rem';
    hr.style.marginBottom = '1.1rem';
    hr.style.marginLeft = width === '100%' ? '0' : 'auto';
    hr.style.marginRight = width === '100%' ? '0' : 'auto';
    dirty = true;
  }

  function syncDividerControls() {
    var hr = hrEl();
    if (!hr || !blockbar) return;
    var color = blockbar.querySelector('[data-pe-hr-color]');
    var size = blockbar.querySelector('[data-pe-hr-size]');
    var style = blockbar.querySelector('[data-pe-hr-style]');
    var width = blockbar.querySelector('[data-pe-hr-width]');
    var top = hr.style.borderTopWidth || '';
    var n = parseInt(top, 10);
    if (size && document.activeElement !== size && n) size.value = String(n);
    if (color && hr.style.borderTopColor) {
      var c = hr.style.borderTopColor;
      if (c.charAt(0) === '#') color.value = c;
    }
    if (style && hr.style.borderTopStyle) style.value = hr.style.borderTopStyle;
    if (width && hr.style.width) width.value = hr.style.width;
  }

  function tableCell() {
    var node = savedRange && savedRange.startContainer;
    var el = node ? (node.nodeType === 1 ? node : node.parentElement) : null;
    var cell = el && el.closest ? el.closest('td,th') : null;
    if (cell && activeBlock && activeBlock.contains(cell)) return cell;
    return activeBlock ? activeBlock.querySelector('td,th') : null;
  }

  function addTableRow() {
    if (!activeBlock || !activeBlock.matches('TABLE')) return;
    var body = activeBlock.querySelector('tbody') || activeBlock;
    var row = body.querySelector('tr') || activeBlock.querySelector('tr');
    var cols = row ? row.children.length : 2;
    var tr = document.createElement('tr');
    for (var i = 0; i < cols; i++) {
      var td = document.createElement('td');
      td.innerHTML = 'Cell';
      tr.appendChild(td);
    }
    body.appendChild(tr);
    dirty = true;
  }

  function delTableRow() {
    if (!activeBlock || !activeBlock.matches('TABLE')) return;
    var cell = tableCell();
    var tr = cell ? cell.parentElement : activeBlock.querySelector('tbody tr:last-child, tr:last-child');
    if (!tr || activeBlock.querySelectorAll('tr').length < 2) return;
    tr.parentNode.removeChild(tr);
    dirty = true;
  }

  function addTableCol() {
    if (!activeBlock || !activeBlock.matches('TABLE')) return;
    activeBlock.querySelectorAll('tr').forEach(function (tr) {
      var cell = document.createElement(tr.querySelector('th') && tr.children[0] && tr.children[0].tagName === 'TH' ? 'th' : 'td');
      cell.textContent = cell.tagName === 'TH' ? 'Heading' : 'Cell';
      tr.appendChild(cell);
    });
    dirty = true;
  }

  function delTableCol() {
    if (!activeBlock || !activeBlock.matches('TABLE')) return;
    var cell = tableCell();
    var index = 0;
    if (cell && cell.parentElement) index = Array.prototype.indexOf.call(cell.parentElement.children, cell);
    var rows = activeBlock.querySelectorAll('tr');
    if (!rows.length || rows[0].children.length < 2) return;
    rows.forEach(function (tr) {
      if (tr.children[index]) tr.removeChild(tr.children[index]);
    });
    dirty = true;
  }

  function columnsRoot() {
    if (!activeBlock) return null;
    if (activeBlock.classList.contains('ashwa-pe-cols')) return activeBlock;
    return activeBlock.closest ? activeBlock.closest('.ashwa-pe-cols') : null;
  }

  function addLayoutCol() {
    var box = columnsRoot();
    if (!box) return;
    var col = document.createElement('div');
    col.className = 'ashwa-pe-col';
    col.innerHTML = '<p>Column</p>';
    box.appendChild(col);
    dirty = true;
  }

  function delLayoutCol() {
    var box = columnsRoot();
    if (!box || box.children.length < 2) return;
    box.removeChild(box.lastElementChild);
    dirty = true;
  }

  function deleteBlock() {
    if (!activeBlock) return;
    var next = activeBlock.nextElementSibling || activeBlock.previousElementSibling;
    activeBlock.parentNode.removeChild(activeBlock);
    clearBlock();
    dirty = true;
    if (next && editor.contains(next)) selectBlock(next);
    else if (editor && !editor.innerHTML.trim()) editor.innerHTML = '<p><br></p>';
    syncWords();
  }

  function enableBlockDrag() {
    if (!editor) return;
    Array.prototype.slice.call(editor.querySelectorAll('[draggable="true"]')).forEach(function (child) {
      child.removeAttribute('draggable');
    });
  }

  var dropLine = null;
  function ensureDropLine() {
    if (dropLine) return dropLine;
    dropLine = document.createElement('div');
    dropLine.className = 'ashwa-pe-dropline';
    dropLine.hidden = true;
    dropLine.innerHTML = '<span>Insert here</span>';
    document.body.appendChild(dropLine);
    return dropLine;
  }

  if (blockbar) {
    blockbar.addEventListener('mousedown', function (e) {
      var tag = (e.target.tagName || '').toUpperCase();
      if (tag === 'INPUT' || tag === 'SELECT' || tag === 'TEXTAREA' || tag === 'OPTION' || tag === 'LABEL') return;
      if (e.target.closest('label, select, input')) return;
      if (e.target.closest('[data-pe-drag-handle]')) return;
      e.preventDefault();
    });
    var grip = blockbar.querySelector('[data-pe-drag-handle]');
    if (grip) {
      grip.addEventListener('pointerdown', function (e) {
        if (!activeBlock || !editor) return;
        e.preventDefault();
        e.stopPropagation();
        var moving = activeBlock;
        var line = ensureDropLine();
        var target = null;
        var before = true;
        moving.classList.add('is-pe-dragging');
        try { grip.setPointerCapture(e.pointerId); } catch (err) {}
        function place(clientY) {
          var kids = Array.prototype.filter.call(editor.children, function (c) {
            return c.nodeType === 1 && c !== moving;
          });
          var found = null;
          var putBefore = true;
          for (var i = 0; i < kids.length; i++) {
            var r = kids[i].getBoundingClientRect();
            if (clientY < r.top + r.height / 2) { found = kids[i]; putBefore = true; break; }
            found = kids[i];
            putBefore = false;
          }
          target = found;
          before = putBefore;
          var y = editor.getBoundingClientRect().bottom;
          if (found) {
            var rr = found.getBoundingClientRect();
            y = putBefore ? rr.top : rr.bottom;
          }
          var box = editor.getBoundingClientRect();
          line.hidden = false;
          line.style.top = y + 'px';
          line.style.left = box.left + 'px';
          line.style.width = box.width + 'px';
        }
        function move(ev) { place(ev.clientY); }
        function up() {
          document.removeEventListener('pointermove', move);
          document.removeEventListener('pointerup', up);
          line.hidden = true;
          moving.classList.remove('is-pe-dragging');
          if (target && target.parentNode === editor) {
            editor.insertBefore(moving, before ? target : target.nextSibling);
            moving.classList.add('is-pe-dropped');
            setTimeout(function () { moving.classList.remove('is-pe-dropped'); }, 480);
            dirty = true;
          }
          selectBlock(moving);
          moving.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
        document.addEventListener('pointermove', move);
        document.addEventListener('pointerup', up);
        place(e.clientY);
      });
    }
    var sizeInp = blockbar.querySelector('[data-pe-img-size]');
    if (sizeInp) {
      sizeInp.addEventListener('input', function () {
        setBlockWidth(sizeInp.value + '%');
      });
    }
    var altInp = blockbar.querySelector('[data-pe-alt]');
    if (altInp) {
      altInp.addEventListener('input', function () {
        if (!activeBlock) return;
        var img = activeBlock.querySelector('img');
        if (img) img.setAttribute('alt', altInp.value);
        dirty = true;
      });
    }
    ['[data-pe-hr-color]', '[data-pe-hr-size]', '[data-pe-hr-style]', '[data-pe-hr-width]'].forEach(function (sel) {
      var node = blockbar.querySelector(sel);
      if (!node) return;
      node.addEventListener('input', paintDivider);
      node.addEventListener('change', paintDivider);
    });
    blockbar.querySelectorAll('[data-pe-block-act]').forEach(function (btn) {
      var ev = btn.tagName === 'SELECT' ? 'change' : 'click';
      btn.addEventListener(ev, function (e) {
        e.preventDefault();
        e.stopPropagation();
        var act = btn.getAttribute('data-pe-block-act');
        if (act === 'move-up') moveBlock(-1);
        else if (act === 'move-down') moveBlock(1);
        else if (act === 'align-left') alignText('left');
        else if (act === 'align-center') alignText('center');
        else if (act === 'align-right') alignText('right');
        else if (act === 'replace') openMedia('replace');
        else if (act === 'delete') deleteBlock();
        else if (act === 'width') setBlockWidth(btn.value);
        else if (act === 'row-add') addTableRow();
        else if (act === 'row-del') delTableRow();
        else if (act === 'col-add') addTableCol();
        else if (act === 'col-del') delTableCol();
        else if (act === 'cols-add') addLayoutCol();
        else if (act === 'cols-del') delLayoutCol();
      });
    });
  }

  if (editor) {
    editor.addEventListener('click', function (e) {
      if (mode === 'html') return;
      var block = findBlock(e.target);
      if (block) {
        var kind = blockKind(block);
        if (kind === 'image' || kind === 'video' || kind === 'divider' || kind === 'columns' || (e.target && e.target.matches && (e.target.matches('IMG') || e.target.matches('HR')))) {
          e.preventDefault();
          selectBlock(block);
          return;
        }
        var sel = window.getSelection();
        if (!sel || sel.isCollapsed) selectBlock(block);
      } else clearBlock();
    });
    editor.addEventListener('input', function () {
      dirty = true;
      syncWords();
    });
    editor.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') {
        clearBlock();
        hideSelbar();
        closeInsert();
      }
      if (e.key === '/' && !e.metaKey && !e.ctrlKey && !e.altKey) {
        var sel = window.getSelection();
        if (!sel || !sel.rangeCount) return;
        var text = (sel.anchorNode && sel.anchorNode.textContent) || '';
        if ((sel.anchorOffset || 0) <= 1 && text.trim() === '') {
          e.preventDefault();
          openInsert();
        }
      }
    });
  }

  form.addEventListener('input', function () { dirty = true; });
  form.addEventListener('change', function () { dirty = true; });

  /* Leave warning */
  function openLeave(href, viaBack) {
    leaveHref = href || '';
    leaveBack = !!viaBack;
    if (!leaveModal) {
      if (leaveHref) window.location.href = leaveHref;
      return;
    }
    if (leaveModal.parentNode !== document.body) document.body.appendChild(leaveModal);
    leaveModal.hidden = false;
    document.body.style.overflow = 'hidden';
  }

  function closeLeave() {
    if (!leaveModal) return;
    leaveModal.hidden = true;
    document.body.style.overflow = '';
    leaveHref = '';
  }

  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href]') : null;
    if (!a) return;
    if (a.target === '_blank' || a.hasAttribute('download')) return;
    var href = a.getAttribute('href') || '';
    if (!href || href.charAt(0) === '#' || href.indexOf('javascript:') === 0) return;
    if (allowLeave) return;
    if (!checkDirty()) return;
    e.preventDefault();
    e.stopPropagation();
    openLeave(a.href);
  }, true);

  history.pushState({ ashwaPe: 1 }, '');
  window.addEventListener('popstate', function () {
    if (allowLeave) return;
    if (!checkDirty()) {
      allowLeave = true;
      history.back();
      return;
    }
    history.pushState({ ashwaPe: 1 }, '');
    openLeave(document.referrer || '', true);
  });

  if (leaveModal) {
    var leaveCancel = leaveModal.querySelector('[data-pe-leave-cancel]');
    var leaveDiscard = leaveModal.querySelector('[data-pe-leave-discard]');
    var leaveSave = leaveModal.querySelector('[data-pe-leave-save]');
    if (leaveCancel) leaveCancel.addEventListener('click', closeLeave);
    if (leaveDiscard) leaveDiscard.addEventListener('click', function () {
      allowLeave = true;
      dirty = false;
      var href = leaveHref;
      var viaBack = leaveBack;
      closeLeave();
      if (viaBack) history.go(-2);
      else if (href) window.location.href = href;
    });
    if (leaveSave) leaveSave.addEventListener('click', function () {
      var draftBtn = form.querySelector('button[name="save_as"][value="draft"]');
      closeLeave();
      if (draftBtn) draftBtn.click();
      else form.requestSubmit();
    });
    leaveModal.addEventListener('click', function (e) {
      if (e.target === leaveModal) closeLeave();
    });
  }

  /* In-app leaves use the Save draft / Cancel popup. No browser "Leave site?" sheet. */

  document.addEventListener('selectionchange', function () {
    var sel = window.getSelection();
    if (sel && sel.rangeCount && !sel.isCollapsed && editor && editor.contains(sel.anchorNode)) {
      savedRange = sel.getRangeAt(0).cloneRange();
    }
    window.requestAnimationFrame(placeSelbar);
  });
  window.addEventListener(
    'scroll',
    function () {
      if (selbar && !selbar.hidden) placeSelbar();
      if (blockbar && !blockbar.hidden) placeBlockbar();
    },
    true
  );
  window.addEventListener('resize', function () {
    if (blockbar && !blockbar.hidden) placeBlockbar();
  });

  document.addEventListener('click', function (e) {
    if (!editor) return;
    if (
      e.target.closest &&
      (e.target.closest('[data-pe-blockbar]') ||
        e.target.closest('[data-pe-selbar]') ||
        e.target.closest('[data-rte-editor]') ||
        e.target.closest('[data-pe-insert-menu]') ||
        e.target.closest('[data-pe-insert-open]') ||
        e.target.closest('[data-pe-media]') ||
        e.target.closest('[data-pe-leave]') ||
        e.target.closest('[data-pe-field]'))
    ) {
      return;
    }
    clearBlock();
  });

  if (htmlBox) htmlBox.addEventListener('input', function () { dirty = true; syncWords(); });
  function upgradeBlocks() {
    if (!editor) return;
    editor.querySelectorAll('hr').forEach(function (hr) {
      hr.classList.add('ashwa-pe-hr');
      hr.setAttribute('contenteditable', 'false');
    });
  }
  wrapLooseImages();
  upgradeBlocks();
  enableBlockDrag();
  syncWords();
  // Baseline after first paint so initial content isn't dirty
  setTimeout(markClean, 0);
})();
