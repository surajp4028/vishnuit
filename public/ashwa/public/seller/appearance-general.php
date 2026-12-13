<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_appearance_ensure_seeded();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$select = ashwa_ui_select();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$store = ashwa_store_settings();

if (!ashwa_theme_supports('appearance_screens')) {
    $ashwaThemeScreen = 'general';
    require ASHWA_ROOT . '/templates/partials/theme-owned-screen.php';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    if (ashwa_str($_POST['action'] ?? '', 20) === 'reset') {
        ashwa_appearance_reset_general();
        $sf = (array)ashwa_option('store_storefront', []);
        $sf['look'] = 'sharp';
        ashwa_option_set('store_storefront', $sf);
        ashwa_flash('ok', 'General reset to defaults.');
        ashwa_redirect(ashwa_url('seller/appearance-general.php'));
    }

    $type = [];
    foreach (['h1', 'h2', 'h3', 'h4', 'p', 'small', 'button'] as $k) {
        $type[$k] = [
            'size' => (int)($_POST['type'][$k]['size'] ?? 16),
            'weight' => (int)($_POST['type'][$k]['weight'] ?? 400),
            'lh' => (float)($_POST['type'][$k]['lh'] ?? 1.4),
            'font' => $_POST['type'][$k]['font'] ?? 'display',
        ];
    }
    $look = ashwa_str($_POST['look'] ?? 'sharp', 20);
    if (!in_array($look, ['sharp', 'minimal', 'soft'], true)) {
        $look = 'sharp';
    }
    ashwa_appearance_save_general([
        'colors' => [
            'primary' => $_POST['color_primary'] ?? '',
            'secondary' => $_POST['color_secondary'] ?? '',
            'tertiary' => $_POST['color_tertiary'] ?? '',
            'background' => $_POST['color_background'] ?? '',
            'foreground' => $_POST['color_foreground'] ?? '',
            'muted' => $_POST['color_muted'] ?? '',
            'border' => $_POST['color_border'] ?? '',
            'card' => $_POST['color_card'] ?? '',
            'success' => $_POST['color_success'] ?? '',
            'danger' => $_POST['color_danger'] ?? '',
        ],
        'fonts' => [
            'display' => $_POST['font_display'] ?? 'jakarta',
            'body' => $_POST['font_body'] ?? 'inter',
        ],
        'type' => $type,
        'look' => $look,
        'button_radius' => $_POST['button_radius'] ?? 'auto',
        'link_underline' => !empty($_POST['link_underline']),
        'content_width' => (int)($_POST['content_width'] ?? 1280),
    ]);
    $sf = (array)ashwa_option('store_storefront', []);
    $sf['look'] = $look;
    ashwa_option_set('store_storefront', $sf);

    ashwa_flash('ok', 'General theme saved — live on your store.');
    ashwa_redirect(ashwa_url('seller/appearance-general.php'));
}

$g = ashwa_appearance_general();
$c = $g['colors'];
$activeLook = in_array((string)($g['look'] ?? ''), ['sharp', 'minimal', 'soft'], true) ? (string)$g['look'] : 'sharp';

$looks = [
    ['k' => 'sharp', 'name' => 'Sharp', 'like' => 'Bold · Snitch / Zara', 'r' => '0px', 'pill' => '0px'],
    ['k' => 'minimal', 'name' => 'Minimal', 'like' => 'Clean · Myntra', 'r' => '4px', 'pill' => '4px'],
    ['k' => 'soft', 'name' => 'Soft', 'like' => 'Rounded · gifts', 'r' => '14px', 'pill' => '999px'],
];

$brandColors = [
    'primary' => 'Primary',
    'secondary' => 'Secondary',
    'tertiary' => 'Tertiary',
];
$surfaceColors = [
    'background' => 'Background',
    'foreground' => 'Text',
    'muted' => 'Muted',
    'border' => 'Border',
    'card' => 'Card',
    'success' => 'Success',
    'danger' => 'Danger',
];

$fontChoices = [
    'display' => 'Heading default',
    'body' => 'Body default',
    'jakarta' => 'Plus Jakarta',
    'inter' => 'Inter',
    'serif' => 'Instrument Serif',
];

$sel = static function (string $name, string $class, array $opts, string $cur, string $extra = ''): string {
    $html = '<div class="ashwa-select"><select name="' . e($name) . '" class="' . e($class) . '" ' . $extra . '>';
    foreach ($opts as $val => $lab) {
        $html .= '<option value="' . e((string)$val) . '"' . ((string)$cur === (string)$val ? ' selected' : '') . '>' . e($lab) . '</option>';
    }
    return $html . '</select><span data-sel-chevron>' . ashwa_icon('chevron-down', 'size-3.5') . '</span></div>';
};

ob_start();
?>
<div class="ashwa-appear space-y-3" data-gen>
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">General</h1>
      <p class="mt-0.5 text-[13px] text-muted">Style, colors, fonts and type scale. Homepage, blog page, timezone and permalinks are in <a href="<?= e(ashwa_url('seller/appearance-site.php')) ?>" class="font-semibold text-foreground underline-offset-2 hover:underline">Overview</a>.</p>
    </div>
    <form method="post" onsubmit="return confirm('Reset General to defaults?');">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="action" value="reset">
      <button type="submit" class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[11px]"><?= ashwa_icon('rotate-ccw', 'size-3') ?> Reset</button>
    </form>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="post" class="ashwa-appear-split ashwa-appear-split--preview" data-gen-form>
    <?= ashwa_csrf_field() ?>

    <div class="space-y-2.5 min-w-0">
      <section class="<?= e($card) ?> overflow-hidden">
        <div class="ashwa-panel-hd">
          <div>
            <p class="text-[13px] font-bold">Design style</p>
            <p class="text-[11px] text-muted">Corners for images, cards &amp; buttons</p>
          </div>
        </div>
        <div class="ashwa-panel-bd grid gap-2 sm:grid-cols-3" data-looks>
          <?php foreach ($looks as $l):
            $on = $activeLook === $l['k'];
          ?>
            <label class="relative cursor-pointer rounded-xl border p-2.5 transition <?= $on ? 'border-foreground bg-foreground/[.03]' : 'border-border hover:border-foreground/25' ?>" data-look-card>
              <input type="radio" name="look" value="<?= e($l['k']) ?>" class="sr-only" data-live <?= $on ? 'checked' : '' ?>>
              <span data-look-check class="absolute top-2 right-2 grid size-5 place-items-center rounded-full bg-foreground text-background <?= $on ? '' : 'hidden' ?>"><?= ashwa_icon('check', 'size-3') ?></span>
              <div class="flex gap-1.5 rounded-lg bg-foreground/[.04] p-2">
                <div class="h-14 flex-1 bg-gradient-to-br from-amber-200 to-rose-300" style="border-radius:<?= e($l['r']) ?>"></div>
                <div class="flex flex-1 flex-col justify-between py-0.5">
                  <div class="h-1.5 w-[85%] rounded-full bg-foreground/25"></div>
                  <div class="h-1.5 w-1/2 rounded-full bg-foreground/12"></div>
                  <div class="grid h-5 place-items-center bg-foreground text-[7px] font-bold text-background" style="border-radius:<?= e($l['pill']) ?>">BAG</div>
                </div>
              </div>
              <p class="mt-2 text-[13px] font-bold"><?= e($l['name']) ?></p>
              <p class="text-[10px] text-muted"><?= e($l['like']) ?></p>
            </label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="<?= e($card) ?> overflow-hidden">
        <div class="ashwa-panel-hd">
          <div>
            <p class="text-[13px] font-bold">Colors</p>
            <p class="text-[11px] text-muted">Filled circles · hex syncs live</p>
          </div>
        </div>
        <div class="ashwa-panel-bd space-y-2">
          <div class="grid gap-1.5 sm:grid-cols-3">
            <?php foreach ($brandColors as $key => $title):
              $val = $c[$key] ?? '#000000';
            ?>
              <div class="ashwa-row rounded-xl border border-border px-2.5">
                <label class="ashwa-swatch ashwa-swatch--md" style="--swatch:<?= e($val) ?>" data-swatch-wrap="<?= e($key) ?>">
                  <input type="color" name="color_<?= e($key) ?>" value="<?= e($val) ?>" data-live data-color="<?= e($key) ?>">
                </label>
                <div class="ashwa-v">
                  <p class="text-[12px] font-bold"><?= e($title) ?></p>
                  <input type="text" value="<?= e(strtoupper($val)) ?>" maxlength="7" data-hex-input="<?= e($key) ?>" class="w-full border-0 bg-transparent p-0 font-mono text-[11px] font-semibold outline-none">
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-4">
            <?php foreach ($surfaceColors as $key => $title):
              $val = $c[$key] ?? '#000000';
            ?>
              <div class="ashwa-row rounded-xl border border-border px-2">
                <label class="ashwa-swatch" style="--swatch:<?= e($val) ?>" data-swatch-wrap="<?= e($key) ?>">
                  <input type="color" name="color_<?= e($key) ?>" value="<?= e($val) ?>" data-live data-color="<?= e($key) ?>">
                </label>
                <div class="ashwa-v min-w-0">
                  <p class="truncate text-[11px] font-bold"><?= e($title) ?></p>
                  <input type="text" value="<?= e(strtoupper($val)) ?>" maxlength="7" data-hex-input="<?= e($key) ?>" class="w-full border-0 bg-transparent p-0 font-mono text-[10px] text-muted outline-none">
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <section class="<?= e($card) ?> overflow-hidden">
        <div class="ashwa-panel-hd">
          <p class="text-[13px] font-bold">Fonts</p>
        </div>
        <div class="ashwa-panel-bd grid gap-2 sm:grid-cols-2">
          <label class="block">
            <span class="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Heading</span>
            <?= $sel('font_display', $select, ['jakarta' => 'Plus Jakarta Sans', 'inter' => 'Inter', 'serif' => 'Instrument Serif'], (string)$g['fonts']['display'], 'data-live') ?>
          </label>
          <label class="block">
            <span class="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Body</span>
            <?= $sel('font_body', $select, ['inter' => 'Inter', 'jakarta' => 'Plus Jakarta Sans'], (string)$g['fonts']['body'], 'data-live') ?>
          </label>
        </div>
      </section>

      <section class="<?= e($card) ?> overflow-hidden">
        <div class="ashwa-panel-hd">
          <div>
            <p class="text-[13px] font-bold">Text styles</p>
            <p class="text-[11px] text-muted">Size · weight · line · font</p>
          </div>
        </div>
        <div class="divide-y divide-border">
          <?php foreach ([
            'h1' => 'H1',
            'h2' => 'H2',
            'h3' => 'H3',
            'h4' => 'H4',
            'p' => 'Paragraph',
            'small' => 'Small',
            'button' => 'Button',
          ] as $key => $title):
            $row = $g['type'][$key];
          ?>
            <div class="ashwa-type-row items-center gap-1.5 px-3 py-2">
              <p class="text-[12px] font-bold"><?= e($title) ?></p>
              <?= $sel('type[' . $key . '][font]', $select . ' !text-[12px]', $fontChoices, (string)($row['font'] ?? 'display'), 'data-live') ?>
              <input type="number" name="type[<?= e($key) ?>][size]" min="10" max="72" value="<?= (int)$row['size'] ?>" title="Size" class="<?= e($input) ?> !px-2 !py-1.5 text-center" data-live>
              <?= $sel('type[' . $key . '][weight]', $select . ' !text-[12px]', [400 => '400', 500 => '500', 600 => '600', 700 => '700', 800 => '800'], (string)(int)$row['weight'], 'data-live') ?>
              <input type="number" name="type[<?= e($key) ?>][lh]" min="1" max="2.2" step="0.05" value="<?= e((string)$row['lh']) ?>" title="Line height" class="<?= e($input) ?> !px-2 !py-1.5 text-center" data-live>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="border-t border-border px-3 py-1.5 text-[10px] text-muted">Font · Size · Weight · Line</div>
      </section>

      <section class="<?= e($card) ?> overflow-hidden">
        <div class="ashwa-panel-hd">
          <p class="text-[13px] font-bold">More</p>
        </div>
        <div class="ashwa-panel-bd space-y-2.5">
          <label class="block max-w-sm">
            <span class="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Button corners</span>
            <?= $sel('button_radius', $select, ['auto' => 'Follow design style', 'pill' => 'Pill', 'soft' => 'Soft', 'sharp' => 'Sharp'], (string)($g['button_radius'] ?? 'auto'), 'data-live') ?>
          </label>
          <label class="block max-w-sm">
            <span class="mb-1 block text-[10px] font-bold tracking-wide text-muted uppercase">Content width — <span data-cw><?= (int)($g['content_width'] ?? 1280) ?>px</span></span>
            <input type="range" name="content_width" min="960" max="1440" step="20" value="<?= (int)($g['content_width'] ?? 1280) ?>" class="mt-1 w-full" data-live>
          </label>
          <div class="flex items-center justify-between gap-3 rounded-xl border border-border px-3 py-2">
            <span class="text-[12px] font-semibold">Underline links on hover</span>
            <?= ashwa_ui_switch(['name' => 'link_underline', 'checked' => !empty($g['link_underline']), 'attrs' => 'data-live']) ?>
          </div>
        </div>
      </section>

      <button type="submit" class="<?= e($btnDark) ?> w-full !py-2.5 text-[13px]"><?= ashwa_icon('check', 'size-3.5') ?> Save general</button>
    </div>

    <aside class="<?= e($card) ?> sticky top-20 self-start overflow-hidden">
      <div class="border-b border-border px-3 py-2">
        <p class="text-[13px] font-bold">Preview</p>
        <p class="text-[10px] text-muted">Live as you edit</p>
      </div>
      <div class="bg-foreground/5 p-3">
        <div data-pv class="overflow-hidden rounded-xl border p-3.5 shadow-lg" style="background:<?= e($c['card']) ?>;color:<?= e($c['foreground']) ?>;border-color:<?= e($c['border']) ?>">
          <p data-pv-eyebrow class="text-[9px] font-bold tracking-[1.5px] uppercase" style="color:<?= e($c['muted']) ?>">Brand kit</p>
          <h1 data-pv-h1 class="mt-1.5" style="font-size:<?= (int)$g['type']['h1']['size'] ?>px;font-weight:<?= (int)$g['type']['h1']['weight'] ?>;line-height:<?= e((string)$g['type']['h1']['lh']) ?>"><?= e($store['name']) ?></h1>
          <h2 data-pv-h2 class="mt-2" style="font-size:<?= (int)$g['type']['h2']['size'] ?>px;font-weight:<?= (int)$g['type']['h2']['weight'] ?>;line-height:<?= e((string)$g['type']['h2']['lh']) ?>">New season</h2>
          <h3 data-pv-h3 class="mt-1.5" style="font-size:<?= (int)$g['type']['h3']['size'] ?>px;font-weight:<?= (int)$g['type']['h3']['weight'] ?>;line-height:<?= e((string)$g['type']['h3']['lh']) ?>">Featured drops</h3>
          <p data-pv-p class="mt-2" style="font-size:<?= (int)$g['type']['p']['size'] ?>px;font-weight:<?= (int)$g['type']['p']['weight'] ?>;line-height:<?= e((string)$g['type']['p']['lh']) ?>;color:<?= e($c['muted']) ?>">Body text uses your paragraph style.</p>
          <div class="mt-3 flex flex-wrap gap-1.5">
            <span data-pv-btn class="inline-flex rounded-full px-2.5 py-1.5 text-white" style="background:<?= e($c['primary']) ?>;font-size:<?= (int)$g['type']['button']['size'] ?>px;font-weight:<?= (int)$g['type']['button']['weight'] ?>">Shop now</span>
            <span data-pv-btn2 class="inline-flex rounded-full border px-2.5 py-1.5" style="border-color:<?= e($c['border']) ?>;font-size:<?= (int)$g['type']['button']['size'] ?>px;font-weight:<?= (int)$g['type']['button']['weight'] ?>">Learn more</span>
          </div>
          <div class="mt-3 flex gap-1.5">
            <?php foreach (['primary', 'secondary', 'tertiary', 'success', 'danger'] as $sw): ?>
              <i data-dot="<?= e($sw) ?>" class="size-5 rounded-full border border-black/10" style="background:<?= e($c[$sw]) ?>"></i>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
      <div class="border-t border-border px-3 py-2">
        <a href="<?= e(ashwa_url()) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> w-full !py-1.5 text-[11px]"><?= ashwa_icon('external-link', 'size-3') ?> View store</a>
      </div>
    </aside>
  </form>
</div>
<script>
(function () {
  var form = document.querySelector('[data-gen-form]');
  if (!form) return;
  var stacks = {
    jakarta: '"Plus Jakarta Sans", system-ui, sans-serif',
    inter: 'Inter, system-ui, sans-serif',
    serif: '"Instrument Serif", Georgia, serif',
    display: null,
    body: null
  };
  function val(name) {
    var el = form.querySelector('[name="' + name + '"]');
    if (!el) return '';
    if (el.type === 'radio') {
      var c = form.querySelector('[name="' + name + '"]:checked');
      return c ? c.value : '';
    }
    if (el.type === 'checkbox') return el.checked ? '1' : '';
    return el.value;
  }
  function typeVal(key, field) {
    var el = form.querySelector('[name="type[' + key + '][' + field + ']"]');
    return el ? el.value : '';
  }
  function fontFor(key) {
    stacks.display = stacks[val('font_display')] || stacks.jakarta;
    stacks.body = stacks[val('font_body')] || stacks.inter;
    var f = typeVal(key, 'font') || 'display';
    if (f === 'display') return stacks.display;
    if (f === 'body') return stacks.body;
    return stacks[f] || stacks.display;
  }
  function setColor(key, hex) {
    if (!/^#[0-9a-fA-F]{6}$/.test(hex)) return;
    var colorEl = form.querySelector('[name="color_' + key + '"]');
    var hexEl = form.querySelector('[data-hex-input="' + key + '"]');
    var wrap = form.querySelector('[data-swatch-wrap="' + key + '"]');
    if (colorEl) colorEl.value = hex;
    if (hexEl) hexEl.value = hex.toUpperCase();
    if (wrap) wrap.style.setProperty('--swatch', hex);
  }
  function paintLooks() {
    form.querySelectorAll('[data-look-card]').forEach(function (card) {
      var r = card.querySelector('input[type=radio]');
      var on = !!(r && r.checked);
      card.className = 'relative cursor-pointer rounded-xl border p-2.5 transition ' + (on ? 'border-foreground bg-foreground/[.03]' : 'border-border hover:border-foreground/25');
      var chk = card.querySelector('[data-look-check]');
      if (chk) chk.classList.toggle('hidden', !on);
    });
  }
  function paint() {
    paintLooks();
    var cw = form.querySelector('[data-cw]');
    if (cw) cw.textContent = (val('content_width') || '1280') + 'px';
    ['primary','secondary','tertiary','background','foreground','muted','border','card','success','danger'].forEach(function (k) {
      var v = val('color_' + k);
      var wrap = form.querySelector('[data-swatch-wrap="' + k + '"]');
      if (wrap) wrap.style.setProperty('--swatch', v);
      var hexEl = form.querySelector('[data-hex-input="' + k + '"]');
      if (hexEl && document.activeElement !== hexEl) hexEl.value = String(v || '').toUpperCase();
      var dot = document.querySelector('[data-dot="' + k + '"]');
      if (dot) dot.style.background = v;
    });
    var pv = document.querySelector('[data-pv]');
    if (!pv) return;
    pv.style.background = val('color_card');
    pv.style.color = val('color_foreground');
    pv.style.borderColor = val('color_border');
    var eye = document.querySelector('[data-pv-eyebrow]');
    if (eye) eye.style.color = val('color_muted');
    ['h1','h2','h3'].forEach(function (k) {
      var el = document.querySelector('[data-pv-' + k + ']');
      if (!el) return;
      el.style.fontFamily = fontFor(k);
      el.style.fontSize = typeVal(k, 'size') + 'px';
      el.style.fontWeight = typeVal(k, 'weight');
      el.style.lineHeight = typeVal(k, 'lh');
    });
    var p = document.querySelector('[data-pv-p]');
    if (p) {
      p.style.fontFamily = fontFor('p');
      p.style.fontSize = typeVal('p', 'size') + 'px';
      p.style.fontWeight = typeVal('p', 'weight');
      p.style.lineHeight = typeVal('p', 'lh');
      p.style.color = val('color_muted');
    }
    var btn = document.querySelector('[data-pv-btn]');
    if (btn) {
      btn.style.background = val('color_primary');
      btn.style.fontFamily = fontFor('button');
      btn.style.fontSize = typeVal('button', 'size') + 'px';
      btn.style.fontWeight = typeVal('button', 'weight');
    }
    var btn2 = document.querySelector('[data-pv-btn2]');
    if (btn2) {
      btn2.style.borderColor = val('color_border');
      btn2.style.fontFamily = fontFor('button');
      btn2.style.fontSize = typeVal('button', 'size') + 'px';
      btn2.style.fontWeight = typeVal('button', 'weight');
    }
  }
  form.querySelectorAll('[data-hex-input]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var key = inp.getAttribute('data-hex-input');
      var v = inp.value.trim();
      if (v[0] !== '#') v = '#' + v;
      setColor(key, v);
      paint();
    });
  });
  form.addEventListener('input', paint);
  form.addEventListener('change', paint);
  paint();
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'General';
require ASHWA_ROOT . '/templates/layouts/seller.php';
