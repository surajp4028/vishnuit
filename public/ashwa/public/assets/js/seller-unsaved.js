/**
 * Seller panel: warn before leaving a page with unsaved form changes (back, reload, link, close).
 * A form counts as changed only after the seller typed or picked something in it AND its values
 * differ from when the page finished loading, so scripts that fill hidden fields don't trigger it.
 * Opt out with data-no-unsaved-guard on a form (or on <body> for a whole page).
 */
(function () {
  if (document.body.hasAttribute('data-no-unsaved-guard')) return;
  var snaps = new WeakMap();
  var touched = new WeakSet();
  var leaving = false;

  function guarded(form) {
    if (!form || form.tagName !== 'FORM') return false;
    if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') return false;
    if (form.hasAttribute('data-no-unsaved-guard')) return false;
    // Forms that are only a button (delete, logout, activate) have nothing to lose.
    return !!form.querySelector('input:not([type=hidden]):not([type=submit]):not([type=button]), textarea, select');
  }
  function serial(form) {
    var parts = [];
    try {
      new FormData(form).forEach(function (v, k) {
        if (k === '_csrf') return;
        parts.push(k + '=' + (typeof v === 'string' ? v : (v && v.name ? 'file:' + v.name + ':' + v.size : '')));
      });
    } catch (e) {}
    return parts.join('&');
  }
  function snapAll() {
    document.querySelectorAll('form').forEach(function (f) {
      if (guarded(f) && !snaps.has(f)) snaps.set(f, serial(f));
    });
  }
  function dirtyForms() {
    var out = [];
    document.querySelectorAll('form').forEach(function (f) {
      if (!guarded(f) || !touched.has(f) || !snaps.has(f)) return;
      if (serial(f) !== snaps.get(f)) out.push(f);
    });
    return out;
  }

  window.addEventListener('load', function () { setTimeout(snapAll, 400); });
  if (document.readyState === 'complete') setTimeout(snapAll, 400);

  function mark(e) {
    if (!e.isTrusted) return;
    var f = e.target && e.target.form ? e.target.form : (e.target.closest ? e.target.closest('form') : null);
    if (!f || !guarded(f)) return;
    if (!snaps.has(f)) snaps.set(f, serial(f)); // form added after load: take its state before this edit
    touched.add(f);
  }
  document.addEventListener('keydown', mark, true);
  document.addEventListener('input', mark, true);
  document.addEventListener('change', mark, true);
  document.addEventListener('pointerdown', mark, true);

  // Submitting saves, so it never prompts.
  document.addEventListener('submit', function () { leaving = true; setTimeout(function () { leaving = false; }, 4000); });

  window.addEventListener('beforeunload', function (e) {
    if (leaving || !dirtyForms().length) return;
    e.preventDefault();
    e.returnValue = '';
  });

  // A page can call this after saving over fetch so the current values count as saved.
  window.ashwaMarkSaved = function (form) {
    (form ? [form] : document.querySelectorAll('form')).forEach(function (f) {
      if (guarded(f)) { snaps.set(f, serial(f)); touched.delete(f); }
    });
  };
})();
