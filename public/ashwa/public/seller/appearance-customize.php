<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

/*
 * Appearance → Customize: the active theme's own settings (theme.json "settings"), with a live preview.
 * Colours/fonts shared by every theme stay in General; this screen is only what the theme declares.
 */

$slug = ashwa_active_theme();
$meta = ashwa_theme_metadata($slug) ?? [];
$themeName = (string)($meta['name'] ?? $slug);
$schema = ashwa_theme_settings_schema($slug);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? 'save', 20);
    if ($action === 'reset') {
        ashwa_theme_settings_reset($slug);
        ashwa_flash('ok', $themeName . ' settings are back to the theme defaults.');
    } else {
        ashwa_theme_settings_save($slug, (array)($_POST['s'] ?? []));
        ashwa_flash('ok', $themeName . ' settings saved.');
    }
    ashwa_redirect(ashwa_url('seller/appearance-customize.php'));
}

$values = ashwa_theme_settings($slug);
$defaults = [];
$fieldsJs = [];
foreach ($schema as $group) {
    foreach ($group['settings'] as $f) {
        $defaults[$f['id']] = $f['default'];
        $fieldsJs[$f['id']] = [
            'type' => $f['type'],
            'css_var' => $f['css_var'],
            'body_attr' => $f['body_attr'] ? 'data-theme-' . str_replace('_', '-', $f['id']) : '',
            'unit' => $f['unit'] ?? '',
        ];
    }
}
$previewPages = [
    ['label' => 'Home', 'url' => ashwa_url()],
    ['label' => 'Shop', 'url' => ashwa_url('shop')],
];
try {
    $firstProduct = ashwa_fetch("SELECT slug FROM `" . ashwa_table('products') . "` WHERE status='active' AND trashed_at IS NULL ORDER BY id DESC LIMIT 1");
    if ($firstProduct) {
        $previewPages[] = ['label' => 'Product', 'url' => ashwa_url('p/' . $firstProduct['slug'])];
    }
} catch (Throwable) {
}
$jsonFlags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;

ob_start();
?>
<style>
  .ac-wrap { display: grid; gap: 16px; }
  .ac-top { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; }
  .ac-title { display: flex; align-items: center; gap: 12px; }
  .ac-title img { width: 44px; height: 44px; border-radius: 12px; object-fit: cover; box-shadow: 0 0 0 1px var(--border); }
  .ac-title h1 { margin: 0; font-size: 20px; line-height: 1.2; }
  .ac-title p { margin: 2px 0 0; font-size: 13px; color: var(--muted); }
  .ac-actions { display: flex; align-items: center; gap: 8px; }
  .ac-btn { display: inline-flex; align-items: center; gap: 6px; border-radius: 999px; padding: 9px 16px; font-size: 13px; font-weight: 700; cursor: pointer; border: 1px solid var(--border); background: #fff; color: var(--foreground); text-decoration: none; transition: background .15s, opacity .15s; }
  .ac-btn:hover { background: color-mix(in oklab, var(--foreground) 4%, #fff); }
  .ac-btn--dark { background: var(--foreground); color: #fff; border-color: var(--foreground); }
  .ac-btn--dark:hover { background: color-mix(in oklab, var(--foreground) 88%, #fff); }
  .ac-btn[disabled] { opacity: .45; cursor: default; }
  .ac-split { display: grid; gap: 16px; align-items: start; }
  @media (min-width: 1100px) { .ac-split { grid-template-columns: 360px minmax(0, 1fr); } }
  .ac-panel { border: 1px solid var(--border); border-radius: 16px; background: #fff; overflow: hidden; }
  .ac-group { border-top: 1px solid var(--border); }
  .ac-group:first-child { border-top: 0; }
  .ac-group > summary { list-style: none; display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 14px 16px; cursor: pointer; font-weight: 800; font-size: 14px; }
  .ac-group > summary::-webkit-details-marker { display: none; }
  .ac-group > summary .ac-chev { transition: transform .2s; color: var(--muted); }
  .ac-group[open] > summary .ac-chev { transform: rotate(180deg); }
  .ac-group-body { padding: 0 16px 16px; display: grid; gap: 14px; }
  .ac-group-desc { margin: -6px 0 2px; font-size: 12px; color: var(--muted); line-height: 1.45; }
  .ac-field label.ac-label { display: block; font-size: 12px; font-weight: 700; margin-bottom: 6px; }
  .ac-info { margin: 5px 0 0; font-size: 11.5px; color: var(--muted); }
  .ac-select, .ac-text { width: 100%; border: 1px solid var(--border); border-radius: 10px; padding: 9px 11px; font-size: 13px; background: #fff; color: var(--foreground); }
  .ac-select:focus, .ac-text:focus, .ac-hex:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--ring); }
  .ac-seg { display: grid; grid-auto-flow: column; grid-auto-columns: 1fr; gap: 4px; padding: 4px; border-radius: 12px; background: color-mix(in oklab, var(--foreground) 5%, #fff); }
  .ac-seg input { position: absolute; opacity: 0; pointer-events: none; }
  .ac-seg span { display: block; text-align: center; padding: 7px 6px; border-radius: 9px; font-size: 12.5px; font-weight: 700; color: var(--muted); cursor: pointer; transition: background .15s, color .15s; }
  .ac-seg input:checked + span { background: #fff; color: var(--foreground); box-shadow: 0 1px 2px rgba(10,15,31,.12); }
  .ac-seg input:focus-visible + span { outline: 2px solid var(--accent); outline-offset: 1px; }
  .ac-switch { display: flex; align-items: center; justify-content: space-between; gap: 12px; cursor: pointer; }
  .ac-switch span.ac-switch-label { font-size: 13px; font-weight: 600; }
  .ac-switch input { position: absolute; opacity: 0; pointer-events: none; }
  .ac-track { position: relative; flex: none; width: 40px; height: 24px; border-radius: 999px; background: color-mix(in oklab, var(--foreground) 18%, #fff); transition: background .2s; }
  .ac-track::after { content: ""; position: absolute; top: 4px; left: 4px; width: 16px; height: 16px; border-radius: 999px; background: #fff; box-shadow: 0 1px 2px rgba(0,0,0,.25); transition: transform .2s; }
  .ac-switch input:checked + .ac-track { background: var(--accent); }
  .ac-switch input:checked + .ac-track::after { transform: translateX(16px); }
  .ac-switch input:focus-visible + .ac-track { outline: 2px solid var(--accent); outline-offset: 2px; }
  .ac-range { display: flex; align-items: center; gap: 10px; }
  .ac-range input[type=range] { flex: 1; accent-color: var(--accent); }
  .ac-range output { min-width: 48px; text-align: right; font-size: 12px; font-weight: 700; font-variant-numeric: tabular-nums; }
  .ac-color { display: flex; align-items: center; gap: 8px; }
  .ac-color input[type=color] { width: 38px; height: 38px; padding: 0; border: 1px solid var(--border); border-radius: 10px; background: none; cursor: pointer; }
  .ac-hex { flex: 1; border: 1px solid var(--border); border-radius: 10px; padding: 9px 11px; font: 600 13px/1 ui-monospace, Menlo, monospace; text-transform: lowercase; }
  .ac-foot { display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 12px 16px; border-top: 1px solid var(--border); background: color-mix(in oklab, var(--foreground) 2%, #fff); font-size: 12px; color: var(--muted); }
  .ac-foot a { color: var(--foreground); font-weight: 700; }
  .ac-preview { border: 1px solid var(--border); border-radius: 16px; background: color-mix(in oklab, var(--foreground) 4%, #fff); overflow: hidden; position: sticky; top: 76px; }
  .ac-preview-bar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding: 10px 12px; background: #fff; border-bottom: 1px solid var(--border); }
  .ac-preview-bar .ac-seg { grid-auto-columns: auto; }
  .ac-preview-bar .ac-seg span { padding: 6px 12px; }
  .ac-stage { position: relative; overflow: hidden; padding: 16px; height: min(78vh, 900px); }
  /* The frame renders at the real device width and is scaled to fit, so desktop breakpoints apply. */
  .ac-frame { display: block; border: 0; border-radius: 10px; background: #fff; box-shadow: 0 12px 40px -24px rgba(10,15,31,.5); transform-origin: top left; }
  .ac-scale { position: absolute; right: 14px; bottom: 12px; padding: 3px 8px; border-radius: 999px; background: rgba(11,13,18,.7); color: #fff; font-size: 11px; font-weight: 700; }
  .ac-dirty { display: none; align-items: center; gap: 6px; font-size: 12px; font-weight: 700; color: #b45309; }
  .ac-dirty::before { content: ""; width: 7px; height: 7px; border-radius: 999px; background: #f59e0b; }
  .ac-wrap.is-dirty .ac-dirty { display: inline-flex; }
  .ac-empty { padding: 28px; text-align: center; }
  .ac-empty h2 { margin: 0 0 6px; font-size: 16px; }
  .ac-empty p { margin: 0 auto; max-width: 520px; font-size: 13px; color: var(--muted); line-height: 1.55; }
  .ac-empty pre { margin: 16px auto 0; max-width: 560px; text-align: left; font-size: 11.5px; line-height: 1.5; background: #0b0d12; color: #e5e7eb; padding: 14px; border-radius: 12px; overflow: auto; }
</style>

<div class="ashwa-appear space-y-3">
  <?php $here = 'appearance-customize.php'; require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <?= ashwa_seller_flash() ?>

  <form method="post" class="ac-wrap" data-ac-form>
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save" data-ac-action>
    <div class="ac-top">
      <div class="ac-title">
        <img src="<?= e(ashwa_theme_icon_url($meta + ['slug' => $slug])) ?>" alt="">
        <div>
          <h1 class="font-display font-extrabold tracking-tight">Customize <?= e($themeName) ?></h1>
          <p>Settings come from the theme. Changes show in the preview right away and go live when you save.</p>
        </div>
      </div>
      <div class="ac-actions">
        <span class="ac-dirty">Unsaved changes</span>
        <?php if ($schema): ?>
          <button type="button" class="ac-btn" data-ac-reset>Reset to theme defaults</button>
          <button type="submit" class="ac-btn ac-btn--dark" data-ac-save disabled>Save</button>
        <?php endif; ?>
      </div>
    </div>

    <?php if (!$schema): ?>
      <div class="ac-panel ac-empty">
        <h2><?= e($themeName) ?> has no theme settings</h2>
        <p>Colours, fonts and button style for every theme are in <a href="<?= e(ashwa_url('seller/appearance-general.php')) ?>" class="font-semibold underline">General</a>. Theme authors add their own options to <code>theme.json</code>, and they appear here:</p>
        <pre>"settings": [
  { "id": "cards", "label": "Product cards", "settings": [
    { "id": "card_radius", "type": "range", "label": "Corners",
      "min": 0, "max": 28, "unit": "px", "default": 16,
      "css_var": "--my-card-radius" }
  ] }
]</pre>
      </div>
    <?php else: ?>
    <div class="ac-split">
      <div class="ac-panel">
        <?php foreach ($schema as $gi => $group): ?>
          <details class="ac-group"<?= $gi === 0 ? ' open' : '' ?>>
            <summary><?= e($group['label']) ?><svg class="ac-chev" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></summary>
            <div class="ac-group-body">
              <?php if ($group['description'] !== ''): ?><p class="ac-group-desc"><?= e($group['description']) ?></p><?php endif; ?>
              <?php foreach ($group['settings'] as $f):
                $id = $f['id'];
                $name = 's[' . $id . ']';
                $val = $values[$id];
                $domId = 'ac_' . $id;
              ?>
                <div class="ac-field" data-ac-field="<?= e($id) ?>">
                  <?php if ($f['type'] === 'checkbox'): ?>
                    <label class="ac-switch" for="<?= e($domId) ?>">
                      <span class="ac-switch-label"><?= e($f['label']) ?></span>
                      <input type="checkbox" id="<?= e($domId) ?>" name="<?= e($name) ?>" value="1"<?= $val ? ' checked' : '' ?>>
                      <span class="ac-track" aria-hidden="true"></span>
                    </label>
                  <?php elseif ($f['type'] === 'radio'): ?>
                    <span class="ac-label" style="display:block;font-size:12px;font-weight:700;margin-bottom:6px" id="<?= e($domId) ?>_l"><?= e($f['label']) ?></span>
                    <div class="ac-seg" role="radiogroup" aria-labelledby="<?= e($domId) ?>_l">
                      <?php foreach ($f['options'] as $o): ?>
                        <label><input type="radio" name="<?= e($name) ?>" value="<?= e($o['value']) ?>"<?= (string)$val === $o['value'] ? ' checked' : '' ?>><span><?= e($o['label']) ?></span></label>
                      <?php endforeach; ?>
                    </div>
                  <?php elseif ($f['type'] === 'select'): ?>
                    <label class="ac-label" for="<?= e($domId) ?>"><?= e($f['label']) ?></label>
                    <select class="ac-select" id="<?= e($domId) ?>" name="<?= e($name) ?>">
                      <?php foreach ($f['options'] as $o): ?>
                        <option value="<?= e($o['value']) ?>"<?= (string)$val === $o['value'] ? ' selected' : '' ?>><?= e($o['label']) ?></option>
                      <?php endforeach; ?>
                    </select>
                  <?php elseif ($f['type'] === 'range'): ?>
                    <label class="ac-label" for="<?= e($domId) ?>"><?= e($f['label']) ?></label>
                    <div class="ac-range">
                      <input type="range" id="<?= e($domId) ?>" name="<?= e($name) ?>" min="<?= e((string)$f['min']) ?>" max="<?= e((string)$f['max']) ?>" step="<?= e((string)$f['step']) ?>" value="<?= e((string)$val) ?>">
                      <output for="<?= e($domId) ?>" data-ac-out><?= e((string)$val . $f['unit']) ?></output>
                    </div>
                  <?php elseif ($f['type'] === 'color'): ?>
                    <label class="ac-label" for="<?= e($domId) ?>"><?= e($f['label']) ?></label>
                    <div class="ac-color">
                      <input type="color" id="<?= e($domId) ?>" name="<?= e($name) ?>" value="<?= e((string)$val) ?>">
                      <input type="text" class="ac-hex" value="<?= e((string)$val) ?>" maxlength="7" aria-label="<?= e($f['label']) ?> hex" data-ac-hex>
                    </div>
                  <?php elseif ($f['type'] === 'textarea'): ?>
                    <label class="ac-label" for="<?= e($domId) ?>"><?= e($f['label']) ?></label>
                    <textarea class="ac-text" id="<?= e($domId) ?>" name="<?= e($name) ?>" rows="3" maxlength="<?= (int)$f['max_length'] ?>"><?= e((string)$val) ?></textarea>
                  <?php else: ?>
                    <label class="ac-label" for="<?= e($domId) ?>"><?= e($f['label']) ?></label>
                    <input class="ac-text" id="<?= e($domId) ?>" name="<?= e($name) ?>" value="<?= e((string)$val) ?>" maxlength="<?= (int)$f['max_length'] ?>">
                  <?php endif; ?>
                  <?php if ($f['info'] !== ''): ?><p class="ac-info"><?= e($f['info']) ?></p><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </details>
        <?php endforeach; ?>
        <div class="ac-foot">
          <span>Colours and fonts for every theme</span>
          <a href="<?= e(ashwa_url('seller/appearance-general.php')) ?>">General →</a>
        </div>
      </div>

      <div class="ac-preview">
        <div class="ac-preview-bar">
          <div class="ac-seg" role="radiogroup" aria-label="Preview page">
            <?php foreach ($previewPages as $i => $pg): ?>
              <label><input type="radio" name="_ac_page" value="<?= e($pg['url']) ?>"<?= $i === 0 ? ' checked' : '' ?> data-ac-page><span><?= e($pg['label']) ?></span></label>
            <?php endforeach; ?>
          </div>
          <div class="ac-seg" role="radiogroup" aria-label="Preview size">
            <label><input type="radio" name="_ac_device" value="desktop" checked data-ac-device><span>Desktop</span></label>
            <label><input type="radio" name="_ac_device" value="tablet" data-ac-device><span>Tablet</span></label>
            <label><input type="radio" name="_ac_device" value="mobile" data-ac-device><span>Mobile</span></label>
          </div>
        </div>
        <div class="ac-stage" data-ac-stage data-device="desktop">
          <iframe class="ac-frame" src="<?= e($previewPages[0]['url']) ?>" title="Store preview" data-ac-frame></iframe>
          <span class="ac-scale" data-ac-scale hidden></span>
        </div>
      </div>
    </div>
    <?php endif; ?>
  </form>
</div>

<?php if ($schema): ?>
<script>
(function () {
  var fields = <?= json_encode($fieldsJs, $jsonFlags) ?>;
  var defaults = <?= json_encode($defaults, $jsonFlags) ?>;
  var form = document.querySelector('[data-ac-form]');
  var wrap = form;
  var frame = document.querySelector('[data-ac-frame]');
  var stage = document.querySelector('[data-ac-stage]');
  var saveBtn = document.querySelector('[data-ac-save]');
  var initial = null;

  function current() {
    var out = {};
    Object.keys(fields).forEach(function (id) {
      var f = fields[id];
      var els = form.querySelectorAll('[name="s[' + id + ']"]');
      if (!els.length) return;
      if (f.type === 'checkbox') out[id] = els[0].checked;
      else if (f.type === 'radio') {
        var on = form.querySelector('[name="s[' + id + ']"]:checked');
        out[id] = on ? on.value : defaults[id];
      } else out[id] = els[0].value;
    });
    return out;
  }

  // Apply values to the preview the same way the store does: :root CSS vars + <body data-theme-*>.
  function paint() {
    var doc;
    try { doc = frame.contentDocument; } catch (e) { return; }
    if (!doc || !doc.body) return;
    var vals = current();
    Object.keys(fields).forEach(function (id) {
      var f = fields[id];
      var v = vals[id];
      if (f.css_var) {
        var cssVal = f.type === 'checkbox' ? (v ? '1' : '0') : (f.type === 'range' ? v + f.unit : v);
        doc.documentElement.style.setProperty(f.css_var, cssVal);
      }
      if (f.body_attr) doc.body.setAttribute(f.body_attr, f.type === 'checkbox' ? (v ? '1' : '0') : String(v));
    });
    var dirty = JSON.stringify(vals) !== initial;
    wrap.classList.toggle('is-dirty', dirty);
    if (saveBtn) saveBtn.disabled = !dirty;
  }

  form.addEventListener('input', function (e) {
    var t = e.target;
    if (t.type === 'range') {
      var out = t.parentNode.querySelector('[data-ac-out]');
      var f = fields[(t.name.match(/^s\[(.+)\]$/) || [])[1]];
      if (out && f) out.textContent = t.value + f.unit;
    }
    if (t.type === 'color') {
      var hex = t.parentNode.querySelector('[data-ac-hex]');
      if (hex) hex.value = t.value;
    }
    if (t.hasAttribute('data-ac-hex')) {
      var v = t.value.trim();
      if (v && v[0] !== '#') v = '#' + v;
      if (/^#[0-9a-f]{6}$/i.test(v)) t.parentNode.querySelector('input[type=color]').value = v.toLowerCase();
    }
    paint();
  });
  form.addEventListener('change', paint);

  frame.addEventListener('load', function () {
    // Keep the preview on the store: links inside it stay in the frame, but never leave for another site.
    try {
      var doc = frame.contentDocument;
      doc.addEventListener('click', function (e) {
        var a = e.target.closest && e.target.closest('a[href]');
        if (a && a.origin !== window.location.origin) e.preventDefault();
      }, true);
    } catch (e) {}
    paint();
  });

  document.querySelectorAll('[data-ac-page]').forEach(function (r) {
    r.addEventListener('change', function () { if (r.checked) frame.src = r.value; });
  });
  var widths = { desktop: 1280, tablet: 820, mobile: 390 };
  var scaleTag = document.querySelector('[data-ac-scale]');
  function fit() {
    var target = widths[stage.getAttribute('data-device')] || 1280;
    var availW = stage.clientWidth - 32;
    var availH = stage.clientHeight - 32;
    var scale = Math.min(1, availW / target);
    frame.style.width = target + 'px';
    frame.style.height = Math.round(availH / scale) + 'px';
    frame.style.transform = 'scale(' + scale + ')';
    frame.style.marginLeft = Math.max(0, Math.round((availW - target * scale) / 2)) + 'px';
    scaleTag.hidden = scale >= 0.999;
    scaleTag.textContent = target + 'px · ' + Math.round(scale * 100) + '%';
  }
  document.querySelectorAll('[data-ac-device]').forEach(function (r) {
    r.addEventListener('change', function () { if (r.checked) { stage.setAttribute('data-device', r.value); fit(); } });
  });
  window.addEventListener('resize', fit);
  fit();

  document.querySelector('[data-ac-reset]').addEventListener('click', function () {
    if (!confirm(<?= json_encode('Put every ' . $themeName . ' setting back to the theme default?', $jsonFlags) ?>)) return;
    form.querySelector('[data-ac-action]').value = 'reset';
    form.submit();
  });

  window.addEventListener('beforeunload', function (e) {
    if (wrap.classList.contains('is-dirty') && !form.dataset.submitting) { e.preventDefault(); e.returnValue = ''; }
  });
  form.addEventListener('submit', function () { form.dataset.submitting = '1'; });

  initial = JSON.stringify(current());
  paint();
})();
</script>
<?php endif; ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Customize';
require ASHWA_ROOT . '/templates/layouts/seller.php';
