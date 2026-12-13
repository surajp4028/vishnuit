<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_appearance_ensure_seeded();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$select = ashwa_ui_select();
$label = ashwa_ui_label();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$store = ashwa_store_settings();
$menus = ashwa_appearance_menus();

if (!ashwa_theme_supports('appearance_screens')) {
    $ashwaThemeScreen = 'footer';
    require ASHWA_ROOT . '/templates/partials/theme-owned-screen.php';
    exit;
}
$logo = ashwa_media_url($store['logo'] ?? null) ?: '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    if (ashwa_str($_POST['action'] ?? '', 20) === 'reset') {
        ashwa_appearance_reset_footer();
        ashwa_flash('ok', 'Footer reset to defaults.');
        ashwa_redirect(ashwa_url('seller/appearance-footer.php'));
    }
    $showNl = !empty($_POST['nl_on']);
    ashwa_appearance_save_footer([
        'layout' => $showNl ? 'newsletter' : '4col',
        'bg' => $_POST['bg'] ?? '#06070b',
        'heading_color' => 'rgba(255,255,255,.35)',
        'link_color' => 'rgba(255,255,255,.65)',
        'link_hover' => $_POST['link_hover'] ?? '#ffffff',
        'divider' => 'gradient',
        'columns' => [
            ['type' => 'menu', 'title' => ashwa_str($_POST['col1_title'] ?? 'Shop', 40), 'menu_location' => 'footer_1'],
            ['type' => 'menu', 'title' => ashwa_str($_POST['col2_title'] ?? 'Help', 40), 'menu_location' => 'footer_2'],
            ['type' => 'contact', 'title' => 'Contact', 'menu_location' => 'footer_1'],
            ['type' => 'payments', 'title' => 'We accept', 'menu_location' => 'footer_2'],
        ],
        'brand' => [
            'show_logo' => !empty($_POST['brand_logo']),
            'bio' => $_POST['brand_bio'] ?? '',
            'social' => !empty($_POST['brand_social']),
        ],
        'newsletter' => [
            'on' => $showNl,
            'heading' => $_POST['nl_heading'] ?? 'Join the list',
            'sub' => $_POST['nl_sub'] ?? '',
            'placeholder' => $_POST['nl_placeholder'] ?? 'Email address',
            'button' => $_POST['nl_button'] ?? 'Subscribe',
        ],
        'bottom' => [
            'copyright' => $_POST['copyright'] ?? '',
            'payments' => [
                'cod' => !empty($_POST['pay_cod']),
                'upi' => !empty($_POST['pay_upi']),
                'cards' => !empty($_POST['pay_cards']),
            ],
            'legal_menu' => '',
        ],
    ]);
    $locs = ashwa_appearance_locations();
    $locs['footer_1'] = ashwa_str($_POST['menu_footer_1'] ?? '', 40) ?: null;
    $locs['footer_2'] = ashwa_str($_POST['menu_footer_2'] ?? '', 40) ?: null;
    ashwa_appearance_save_locations($locs);
    ashwa_flash('ok', 'Footer saved — live on your store.');
    ashwa_redirect(ashwa_url('seller/appearance-footer.php'));
}

$f = ashwa_appearance_footer();
$locs = ashwa_appearance_locations();
$bioDefault = (string)($store['tagline'] ?: 'Thoughtfully made. Delivered to you.');
$bg = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($f['bg'] ?? '')) ? $f['bg'] : '#06070b';
$hover = preg_match('/^#[0-9a-fA-F]{6}$/', (string)($f['link_hover'] ?? '')) ? $f['link_hover'] : '#ffffff';
$col1Title = (string)($f['columns'][0]['title'] ?? 'Shop');
$col2Title = (string)($f['columns'][1]['title'] ?? 'Help');

$menuLabels = [];
foreach ($menus as $m) {
    $menuLabels[$m['id']] = array_values(array_map(static fn($it) => (string)$it['label'], array_slice($m['items'] ?? [], 0, 4)));
}

ob_start();
?>
<div class="ashwa-appear space-y-3" data-ft
  data-logo="<?= e($logo) ?>"
  data-store="<?= e($store['name']) ?>"
  data-bio-default="<?= e($bioDefault) ?>"
  data-menus="<?= e(json_encode($menuLabels, JSON_UNESCAPED_UNICODE)) ?>">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">Footer</h1>
      <p class="mt-0.5 text-[13px] text-muted">Brand, columns, newsletter and bottom bar.</p>
    </div>
    <form method="post" onsubmit="return confirm('Reset footer to defaults?');">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="action" value="reset">
      <button type="submit" class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]"><?= ashwa_icon('rotate-ccw', 'size-3.5') ?> Reset</button>
    </form>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="post" class="ashwa-appear-split ashwa-appear-split--preview" data-ft-form>
    <?= ashwa_csrf_field() ?>

    <div class="min-w-0 space-y-2.5">
      <section class="<?= e($card) ?> p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('store', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Brand strip</h2>
            <p class="text-[12px] text-muted">Logo, tagline and shop / chat CTAs.</p>
          </div>
        </div>
        <div class="space-y-3">
          <div class="grid gap-2 grid-cols-2">
            <?= ashwa_ui_toggle(['name'=>'brand_logo','checked'=>!empty($f['brand']['show_logo']),'label'=>'Show logo','sub'=>'Store mark in the footer','icon'=>'image','attrs'=>'data-live','compact'=>true]) ?>
            <?= ashwa_ui_toggle(['name'=>'brand_social','checked'=>!empty($f['brand']['social']),'label'=>'Shop / Chat buttons','sub'=>'CTA row under the bio','icon'=>'sparkles','attrs'=>'data-live','compact'=>true]) ?>
          </div>
          <label class="block">
            <span class="<?= e($label) ?>">Tagline</span>
            <textarea name="brand_bio" rows="3" class="<?= e($input) ?>" placeholder="<?= e($bioDefault) ?>" data-live><?= e((string)($f['brand']['bio'] ?? '')) ?></textarea>
          </label>
        </div>
      </section>

      <section class="<?= e($card) ?> p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('menu', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Link columns</h2>
            <p class="text-[12px] text-muted">Menus under the brand — same idea as header menu pick.</p>
          </div>
        </div>
        <div class="mb-2">
          <a href="<?= e(ashwa_url('seller/appearance-menus.php')) ?>" class="inline-flex text-sm font-semibold text-muted hover:text-foreground hover:underline">Edit menu links →</a>
        </div>
        <div class="grid gap-2 sm:grid-cols-2">
          <div class="space-y-2.5 rounded-xl border border-border p-3">
            <label class="block">
              <span class="<?= e($label) ?>">Column 1 title</span>
              <input name="col1_title" value="<?= e($col1Title) ?>" class="<?= e($input) ?>" data-live>
            </label>
            <label class="block">
              <span class="<?= e($label) ?>">Menu</span>
              <div class="ashwa-select">
                <select name="menu_footer_1" class="<?= e($select) ?>" data-live>
                  <option value="">Auto (categories)</option>
                  <?php foreach ($menus as $m): ?>
                    <option value="<?= e($m['id']) ?>" <?= ($locs['footer_1'] ?? '') === $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
              </div>
            </label>
          </div>
          <div class="space-y-2.5 rounded-xl border border-border p-3">
            <label class="block">
              <span class="<?= e($label) ?>">Column 2 title</span>
              <input name="col2_title" value="<?= e($col2Title) ?>" class="<?= e($input) ?>" data-live>
            </label>
            <label class="block">
              <span class="<?= e($label) ?>">Menu</span>
              <div class="ashwa-select">
                <select name="menu_footer_2" class="<?= e($select) ?>" data-live>
                  <option value="">Default help links</option>
                  <?php foreach ($menus as $m): ?>
                    <option value="<?= e($m['id']) ?>" <?= ($locs['footer_2'] ?? '') === $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
              </div>
            </label>
          </div>
        </div>
      </section>

      <section class="<?= e($card) ?> p-3.5 sm:p-4">
        <div class="ashwa-panel-hd" style="margin-bottom:0;padding:0;border:0">
          <div class="ashwa-sec" style="margin-bottom:0">
            <span class="ashwa-sec-ico"><?= ashwa_icon('mail', 'size-4') ?></span>
            <div>
              <h2 class="font-display text-[15px] font-bold">Newsletter</h2>
              <p class="text-[12px] text-muted">Optional email strip above the columns.</p>
            </div>
          </div>
          <?= ashwa_ui_toggle(['name'=>'nl_on','checked'=>!empty($f['newsletter']['on']),'label'=>'','attrs'=>'data-live','compact'=>true]) ?>
        </div>
        <div class="mt-3 space-y-2.5" data-nl-fields>
          <label class="block">
            <span class="<?= e($label) ?>">Heading</span>
            <input name="nl_heading" value="<?= e((string)($f['newsletter']['heading'] ?? '')) ?>" placeholder="Join the list" class="<?= e($input) ?>" data-live>
          </label>
          <label class="block">
            <span class="<?= e($label) ?>">Subtext</span>
            <input name="nl_sub" value="<?= e((string)($f['newsletter']['sub'] ?? '')) ?>" placeholder="Offers & drops in your inbox" class="<?= e($input) ?>" data-live>
          </label>
          <div class="grid gap-2 sm:grid-cols-2">
            <label class="block">
              <span class="<?= e($label) ?>">Email placeholder</span>
              <input name="nl_placeholder" value="<?= e((string)($f['newsletter']['placeholder'] ?? '')) ?>" placeholder="Email address" class="<?= e($input) ?>">
            </label>
            <label class="block">
              <span class="<?= e($label) ?>">Button label</span>
              <input name="nl_button" value="<?= e((string)($f['newsletter']['button'] ?? '')) ?>" placeholder="Subscribe" class="<?= e($input) ?>" data-live>
            </label>
          </div>
        </div>
      </section>

      <section class="<?= e($card) ?> space-y-3 p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('palette', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Style &amp; bottom</h2>
            <p class="text-[12px] text-muted">Colors, copyright and payment badges.</p>
          </div>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div class="ashwa-row rounded-xl border border-border px-2.5">
            <label class="ashwa-swatch ashwa-swatch--md" style="--swatch:<?= e($bg) ?>" data-swatch-wrap="bg">
              <input type="color" name="bg" value="<?= e($bg) ?>" data-live>
            </label>
            <div class="ashwa-v">
              <p class="text-[13px] font-bold">Background</p>
              <input type="text" value="<?= e(strtoupper($bg)) ?>" maxlength="7" data-hex-for="bg" class="w-full border-0 bg-transparent p-0 font-mono text-[12px] text-muted outline-none">
            </div>
          </div>
          <div class="ashwa-row rounded-xl border border-border px-2.5">
            <label class="ashwa-swatch ashwa-swatch--md" style="--swatch:<?= e($hover) ?>" data-swatch-wrap="link_hover">
              <input type="color" name="link_hover" value="<?= e($hover) ?>" data-live>
            </label>
            <div class="ashwa-v">
              <p class="text-[13px] font-bold">Link hover</p>
              <input type="text" value="<?= e(strtoupper($hover)) ?>" maxlength="7" data-hex-for="link_hover" class="w-full border-0 bg-transparent p-0 font-mono text-[12px] text-muted outline-none">
            </div>
          </div>
        </div>
        <label class="block">
          <span class="<?= e($label) ?>">Copyright · use {year} and {store_name}</span>
          <input name="copyright" value="<?= e((string)($f['bottom']['copyright'] ?? '')) ?>" class="<?= e($input) ?>" data-live>
        </label>
        <div class="grid gap-2 grid-cols-3">
          <?= ashwa_ui_toggle(['name'=>'pay_cod','checked'=>!empty($f['bottom']['payments']['cod']),'label'=>'COD','attrs'=>'data-live','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'pay_upi','checked'=>!empty($f['bottom']['payments']['upi']),'label'=>'UPI','attrs'=>'data-live','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'pay_cards','checked'=>!empty($f['bottom']['payments']['cards']),'label'=>'Cards','attrs'=>'data-live','compact'=>true]) ?>
        </div>
      </section>

      <button type="submit" class="<?= e($btnDark) ?> w-full"><?= ashwa_icon('check', 'size-3.5') ?> Save footer</button>
    </div>

    <aside class="<?= e($card) ?> sticky top-20 self-start overflow-hidden">
      <div class="flex items-center justify-between border-b border-border px-3 py-2.5">
        <div>
          <p class="text-[13px] font-bold">Preview</p>
          <p class="text-[11px] text-muted">Desk / Phone</p>
        </div>
        <div class="inline-flex rounded-lg border border-border p-0.5 text-[11px] font-bold">
          <button type="button" data-vp="desk" class="rounded-md bg-foreground px-2 py-0.5 text-background">Desk</button>
          <button type="button" data-vp="mob" class="rounded-md px-2 py-0.5 text-muted">Phone</button>
        </div>
      </div>
      <div class="bg-foreground/5 p-3">
        <div data-frame class="mx-auto overflow-hidden rounded-xl border border-border text-white shadow-lg transition-all" style="max-width:100%;background:<?= e($bg) ?>">
          <div class="flex h-6 items-center gap-1 border-b border-white/10 bg-black/20 px-2.5">
            <span class="size-1.5 rounded-full bg-red-500"></span>
            <span class="size-1.5 rounded-full bg-amber-400"></span>
            <span class="size-1.5 rounded-full bg-emerald-500"></span>
          </div>
          <div class="border-b border-white/10 px-3 py-4">
            <div data-pv-logo class="mb-2 hidden"></div>
            <p data-pv-bio class="font-display text-[13px] font-extrabold leading-snug"></p>
            <p data-pv-by class="mt-1 text-[9px] text-white/40"></p>
            <div data-pv-ctas class="mt-3 flex flex-wrap gap-1.5"></div>
          </div>
          <div data-pv-nl class="hidden border-b border-white/10 px-3 py-3"></div>
          <div data-pv-cols class="grid grid-cols-2 gap-2 px-3 py-4 text-[9px] sm:grid-cols-4"></div>
          <div data-pv-copy class="border-t border-white/10 px-3 py-2.5 text-[8px] text-white/40"></div>
        </div>
      </div>
      <div class="border-t border-border px-3 py-2.5">
        <a href="<?= e(ashwa_url()) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> w-full !py-1.5 text-[12px]"><?= ashwa_icon('external-link', 'size-3.5') ?> Open store</a>
      </div>
    </aside>
  </form>
</div>
<script>
(function () {
  var root = document.querySelector('[data-ft]');
  var form = document.querySelector('[data-ft-form]');
  if (!root || !form) return;
  var logo = root.getAttribute('data-logo') || '';
  var storeName = root.getAttribute('data-store') || 'Store';
  var bioDefault = root.getAttribute('data-bio-default') || '';
  var labelsById = {};
  try { labelsById = JSON.parse(root.getAttribute('data-menus') || '{}'); } catch (e) {}
  var frame = root.querySelector('[data-frame]');

  function val(name) {
    var el = form.querySelector('[name="' + name + '"]');
    if (!el) return '';
    if (el.type === 'checkbox') return el.checked ? '1' : '';
    return el.value;
  }
  function checked(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return !!(el && el.checked);
  }
  function esc(s) { return String(s || '').replace(/</g, '&lt;'); }

  function paint() {
    var nlFields = form.querySelector('[data-nl-fields]');
    if (nlFields) {
      nlFields.style.opacity = checked('nl_on') ? '1' : '.4';
      nlFields.style.pointerEvents = checked('nl_on') ? '' : 'none';
    }
    frame.style.background = val('bg') || '#06070b';
    var bgWrap = form.querySelector('[data-swatch-wrap="bg"]');
    if (bgWrap) bgWrap.style.setProperty('--swatch', val('bg') || '#06070b');
    var hvWrap = form.querySelector('[data-swatch-wrap="link_hover"]');
    if (hvWrap) hvWrap.style.setProperty('--swatch', val('link_hover') || '#ffffff');

    var logoBox = root.querySelector('[data-pv-logo]');
    if (checked('brand_logo') && logo) {
      logoBox.classList.remove('hidden');
      logoBox.innerHTML = '<img src="' + logo.replace(/"/g, '&quot;') + '" alt="" class="h-7 w-auto max-w-[110px] rounded-lg bg-white p-1 object-contain">';
    } else {
      logoBox.classList.add('hidden');
      logoBox.innerHTML = '';
    }

    root.querySelector('[data-pv-bio]').textContent = (val('brand_bio') || '').trim() || bioDefault;
    root.querySelector('[data-pv-by]').textContent = '— ' + storeName;
    root.querySelector('[data-pv-ctas]').innerHTML = checked('brand_social')
      ? '<span class="rounded-full bg-white px-2.5 py-1 text-[8px] font-bold tracking-wide text-black uppercase">Shop now</span><span class="rounded-full border border-white/20 px-2.5 py-1 text-[8px] font-bold uppercase">Chat</span>'
      : '';

    var nl = root.querySelector('[data-pv-nl]');
    if (checked('nl_on')) {
      nl.classList.remove('hidden');
      nl.innerHTML = '<p class="text-[11px] font-bold">' + esc(val('nl_heading') || 'Join the list') + '</p>' +
        '<p class="mt-0.5 text-[9px] text-white/45">' + esc(val('nl_sub')) + '</p>' +
        '<div class="mt-2 flex gap-1"><span class="h-6 flex-1 rounded-full bg-white/10"></span><span class="rounded-full bg-white px-2 py-1 text-[8px] font-bold text-black">' + esc(val('nl_button') || 'Subscribe') + '</span></div>';
    } else {
      nl.classList.add('hidden');
      nl.innerHTML = '';
    }

    var colEl = root.querySelector('[data-pv-cols]');
    colEl.className = 'grid grid-cols-2 gap-2 px-3 py-4 text-[9px] sm:grid-cols-4';
    var m1 = labelsById[val('menu_footer_1')] || ['All products', 'Offers', 'News'];
    var m2 = labelsById[val('menu_footer_2')] || ['Our story', 'Contact', 'Track order'];
    var blocks = [
      { t: val('col1_title') || 'Shop', links: m1 },
      { t: val('col2_title') || 'Help', links: m2 },
      { t: 'Contact', links: ['Phone', 'Email', 'Address'] },
      { t: 'We accept', links: [].concat(checked('pay_cod') ? ['COD'] : [], checked('pay_upi') ? ['UPI'] : [], checked('pay_cards') ? ['Cards'] : []) }
    ];
    colEl.innerHTML = blocks.map(function (b) {
      return '<div><p class="text-[7px] font-bold tracking-[1.2px] text-white/35 uppercase">' + esc(b.t) + '</p><ul class="mt-1.5 space-y-0.5 text-white/65">' +
        (b.links.length ? b.links : ['—']).map(function (l) { return '<li>' + esc(l) + '</li>'; }).join('') + '</ul></div>';
    }).join('');

    root.querySelector('[data-pv-copy]').textContent = (val('copyright') || '© {year} {store_name}. All rights reserved.')
      .replace('{year}', String(new Date().getFullYear()))
      .replace('{store_name}', storeName);
  }

  form.querySelectorAll('[data-hex-for]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var name = inp.getAttribute('data-hex-for');
      var v = inp.value.trim();
      if (v[0] !== '#') v = '#' + v;
      if (!/^#[0-9a-fA-F]{6}$/.test(v)) return;
      var color = form.querySelector('[name="' + name + '"]');
      if (color) color.value = v;
      inp.value = v.toUpperCase();
      var wrap = form.querySelector('[data-swatch-wrap="' + name + '"]');
      if (wrap) wrap.style.setProperty('--swatch', v);
      paint();
    });
  });
  form.addEventListener('input', function () {
    form.querySelectorAll('[data-hex-for]').forEach(function (inp) {
      var name = inp.getAttribute('data-hex-for');
      var color = form.querySelector('[name="' + name + '"]');
      if (color && document.activeElement !== inp) inp.value = String(color.value || '').toUpperCase();
    });
    paint();
  });
  form.addEventListener('change', paint);
  root.querySelectorAll('[data-vp]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      root.querySelectorAll('[data-vp]').forEach(function (b) {
        b.className = 'rounded-md px-2 py-0.5 text-muted';
      });
      btn.className = 'rounded-md bg-foreground px-2 py-0.5 text-background';
      frame.style.maxWidth = btn.getAttribute('data-vp') === 'mob' ? '300px' : '100%';
    });
  });
  paint();
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Footer';
require ASHWA_ROOT . '/templates/layouts/seller.php';
