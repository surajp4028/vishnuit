<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_appearance_ensure_seeded();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$select = ashwa_ui_select();
$label = ashwa_ui_label();
$store = ashwa_store_settings();
$menus = ashwa_appearance_menus();

if (!ashwa_theme_supports('appearance_screens')) {
    $ashwaThemeScreen = 'header';
    require ASHWA_ROOT . '/templates/partials/theme-owned-screen.php';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    if (ashwa_str($_POST['action'] ?? '', 20) === 'reset') {
        ashwa_appearance_reset_header();
        ashwa_flash('ok', 'Header reset to defaults.');
        ashwa_redirect(ashwa_url('seller/appearance-header.php'));
    }

    $layout = ashwa_str($_POST['layout'] ?? 'logo_left', 40);
    if (!in_array($layout, ashwa_appearance_header_layout_keys(), true)) {
        $layout = 'logo_left';
    }
    // Transparent is on/off + where it applies; layout stays whatever was picked above.
    $transparentOn = !empty($_POST['transparent']);
    $tDesign = $transparentOn ? 'classic' : 'off';
    $tScope = ashwa_str($_POST['transparent_scope'] ?? 'home', 20);
    if (!in_array($tScope, ['home', 'all'], true)) {
        $tScope = 'home';
    }
    $catAlign = ashwa_str($_POST['cat_bar_align'] ?? 'default', 20);
    if (!in_array($catAlign, ['default', 'left', 'center'], true)) {
        $catAlign = 'default';
    }
    $search = ashwa_str($_POST['search'] ?? 'expanded', 20);
    if (!in_array($search, ['icon', 'expanded', 'hidden'], true)) {
        $search = 'expanded';
    }
    if (empty($_POST['show_search'])) {
        $search = 'hidden';
    } elseif ($search === 'hidden') {
        $search = 'expanded';
    }

    $builder = ['left' => ['logo'], 'center' => [], 'right' => []];
    if ($layout === 'logo_center' || $layout === 'split_center') {
        if ($layout === 'logo_center') {
            $builder['center'][] = 'menu';
        } else {
            $builder['left'][] = 'menu';
        }
    } elseif ($layout === 'logo_left_nav_center') {
        $builder['center'][] = 'menu';
    } else {
        $builder['left'][] = 'menu';
    }
    if ($search !== 'hidden') {
        $builder['right'][] = 'search';
    }
    if (!empty($_POST['show_account'])) {
        $builder['right'][] = 'account';
    }
    if (!empty($_POST['show_wishlist'])) {
        $builder['right'][] = 'wishlist';
    }
    if (!empty($_POST['show_cart'])) {
        $builder['right'][] = 'cart';
    }

    ashwa_appearance_save_header([
        'builder' => $builder,
        'layout' => $layout,
        'transparent_design' => $tDesign,
        'logo_width' => (int)($_POST['logo_width'] ?? 130),
        'sticky' => !empty($_POST['sticky']),
        'transparent' => $transparentOn,
        'transparent_scope' => $tScope,
        'cat_bar' => [
            'on' => !empty($_POST['cat_bar_on']),
            'align' => $catAlign,
        ],
        'blur' => true,
        'border' => true,
        'bg' => '',
        'padding_y' => $layout === 'compact' ? 10 : 14,
        'search' => $search,
        'show_account' => !empty($_POST['show_account']),
        'show_wishlist' => !empty($_POST['show_wishlist']),
        'show_cart' => !empty($_POST['show_cart']),
        'cart_style' => $_POST['cart_style'] ?? 'bag',
        'cart_show_count' => !empty($_POST['cart_show_count']),
        'cart_show_label' => !empty($_POST['cart_show_label']),
        'wishlist_show_count' => !empty($_POST['wishlist_show_count']),
        'wishlist_show_label' => !empty($_POST['wishlist_show_label']),
        'mobile' => [
            'show_search' => !empty($_POST['mob_search']),
            'show_account' => !empty($_POST['mob_account']),
            'show_wishlist' => !empty($_POST['mob_wishlist']),
            'show_cart' => !empty($_POST['mob_cart']),
        ],
        'icons' => [
            'search' => $_POST['icon_search'] ?? 'search',
            'account' => $_POST['icon_account'] ?? 'user-round',
            'wishlist' => $_POST['icon_wishlist'] ?? 'heart',
            'cart' => $_POST['icon_cart'] ?? 'shopping-bag',
        ],
    ]);
    $locs = ashwa_appearance_locations();
    $locs['primary'] = ashwa_str($_POST['loc_primary'] ?? '', 40) ?: null;
    $locs['mobile'] = $locs['primary'];
    ashwa_appearance_save_locations($locs);
    ashwa_flash('ok', 'Header saved — live on your store.');
    ashwa_redirect(ashwa_url('seller/appearance-header.php'));
}

$h = ashwa_appearance_header();
$locs = ashwa_appearance_locations();
$logo = ashwa_media_url($store['logo'] ?? null) ?: '';
$primaryMenu = ashwa_appearance_menu_for_location('primary');
$navLabels = array_values(array_map(static fn($it) => (string)$it['label'], $primaryMenu['items'] ?? []));
if (!$navLabels) {
    $navLabels = ['Home', 'Shop', 'News'];
}
$cartStyle = (string)($h['cart_style'] ?? 'bag');
$searchMode = (string)($h['search'] ?? 'expanded');
$layoutOpts = ashwa_appearance_header_layout_options();
$layoutUi = in_array((string)($h['layout'] ?? ''), ashwa_appearance_header_layout_keys(), true)
    ? (string)$h['layout']
    : 'logo_left';
if (($h['layout'] ?? '') === 'builder') {
    $b = ashwa_appearance_clean_builder($h['builder'] ?? null);
    $layoutUi = in_array('menu', $b['center'], true) ? 'logo_center' : 'logo_left';
}
$mob = $h['mobile'] ?? ['show_search' => true, 'show_account' => true, 'show_wishlist' => false, 'show_cart' => true];

$iconOpts = ashwa_appearance_header_icon_options();
$icons = ashwa_appearance_clean_header_icons($h['icons'] ?? null);


ob_start();
?>
<div class="ashwa-appear space-y-3" data-hb
  data-logo="<?= e($logo) ?>"
  data-store="<?= e($store['name']) ?>"
  data-nav="<?= e(json_encode($navLabels, JSON_UNESCAPED_UNICODE)) ?>">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">Header</h1>
      <p class="mt-0.5 text-[13px] text-muted">Structure, icons, and clear-over-banner.</p>
    </div>
    <form method="post" onsubmit="return confirm('Reset header to defaults?');">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="action" value="reset">
      <button type="submit" class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]"><?= ashwa_icon('rotate-ccw', 'size-3.5') ?> Reset</button>
    </form>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="post" class="ashwa-appear-split ashwa-appear-split--preview" data-form>
    <?= ashwa_csrf_field() ?>

    <div class="min-w-0 space-y-2.5">
      <section class="<?= e($card) ?> p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('layout-grid', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Layout</h2>
            <p class="text-[12px] text-muted">Each card shows where logo, menu and icons sit.</p>
          </div>
        </div>
        <div class="grid gap-2.5 grid-cols-1 sm:grid-cols-2">
          <?php foreach ($layoutOpts as $k => $meta):
            $on = $layoutUi === $k;
          ?>
            <label class="ashwa-layout-card cursor-pointer overflow-hidden rounded-xl border-2 <?= $on ? 'border-foreground bg-foreground/5' : 'border-border hover:border-foreground/30' ?>">
              <input type="radio" name="layout" value="<?= e($k) ?>" class="sr-only" data-sync data-layout-pick <?= $on ? 'checked' : '' ?>>
              <span class="block overflow-hidden bg-[#111]">
                <img src="<?= e((string)$meta['thumb']) ?>" alt="" class="block h-auto w-full" loading="lazy" width="1200" height="200">
              </span>
              <span class="block p-2.5">
                <span class="flex items-center gap-1.5">
                  <span class="text-[13px] font-bold"><?= e((string)$meta['title']) ?></span>
                  <?php if ($k === 'logo_left'): ?><span class="rounded-full bg-foreground/10 px-1.5 py-0.5 text-[10px] font-bold uppercase tracking-wide text-muted">Default</span><?php endif; ?>
                </span>
                <span class="mt-0.5 block text-xs text-muted"><?= e((string)$meta['desc']) ?></span>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="<?= e($card) ?> p-3.5 sm:p-4">
        <div class="mb-2.5 flex flex-wrap items-start justify-between gap-2">
          <div class="ashwa-sec" style="margin-bottom:0">
            <span class="ashwa-sec-ico"><?= ashwa_icon('eye', 'size-4') ?></span>
            <div>
              <h2 class="font-display text-[15px] font-bold">Visible</h2>
              <p class="text-[12px] text-muted">Separate Desk vs Phone chrome.</p>
            </div>
          </div>
          <div class="inline-flex rounded-lg border border-border p-0.5 text-[11px] font-bold" data-el-tabs>
            <button type="button" data-el-tab="desk" class="rounded-md bg-foreground px-2.5 py-0.5 text-background">Desk</button>
            <button type="button" data-el-tab="phone" class="rounded-md px-2.5 py-0.5 text-muted">Phone</button>
          </div>
        </div>
        <div data-el-panel="desk" class="grid gap-2 grid-cols-2">
          <?= ashwa_ui_toggle(['name'=>'show_search','checked'=>$searchMode !== 'hidden','label'=>'Search','sub'=>'Find products','icon'=>'search','attrs'=>'data-sync','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'show_account','checked'=>!empty($h['show_account']),'label'=>'Account','sub'=>'Login / profile','icon'=>'user-round','attrs'=>'data-sync','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'show_wishlist','checked'=>!empty($h['show_wishlist']),'label'=>'Wishlist','sub'=>'Saved heart','icon'=>'heart','attrs'=>'data-sync','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'show_cart','checked'=>!isset($h['show_cart']) || !empty($h['show_cart']),'label'=>'Bag / Cart','sub'=>'Checkout drawer','icon'=>'shopping-bag','attrs'=>'data-sync','compact'=>true]) ?>
        </div>
        <div data-el-panel="phone" class="hidden space-y-3">
          <div class="grid gap-2 grid-cols-2">
            <?= ashwa_ui_toggle(['name'=>'mob_search','checked'=>!empty($mob['show_search']),'label'=>'Search','sub'=>'Mobile search','icon'=>'search','attrs'=>'data-sync','compact'=>true]) ?>
            <?= ashwa_ui_toggle(['name'=>'mob_account','checked'=>!empty($mob['show_account']),'label'=>'Account','sub'=>'Login icon','icon'=>'user-round','attrs'=>'data-sync','compact'=>true]) ?>
            <?= ashwa_ui_toggle(['name'=>'mob_wishlist','checked'=>!empty($mob['show_wishlist']),'label'=>'Wishlist','sub'=>'Heart icon','icon'=>'heart','attrs'=>'data-sync','compact'=>true]) ?>
            <?= ashwa_ui_toggle(['name'=>'mob_cart','checked'=>!empty($mob['show_cart']),'label'=>'Bag / Cart','sub'=>'Bag button','icon'=>'shopping-bag','attrs'=>'data-sync','compact'=>true]) ?>
          </div>
          <p class="text-[12px] text-muted">Hamburger always opens the drawer on phone.</p>
        </div>
        <input type="hidden" name="search" value="<?= e($searchMode === 'hidden' ? 'expanded' : $searchMode) ?>" data-search-val>
        <div class="mt-3 flex flex-wrap items-center gap-2" data-search-mode-wrap>
          <span class="text-[13px] font-semibold text-muted">Desk search</span>
          <?php foreach (['expanded' => 'Full bar', 'icon' => 'Icon only'] as $k => $lab): ?>
            <label class="inline-flex items-center gap-1.5 rounded-full border border-border px-3 py-1.5 text-[13px] font-semibold">
              <input type="radio" name="_search_style" value="<?= e($k) ?>" data-search-style <?= ($searchMode === $k || ($searchMode === 'hidden' && $k === 'expanded')) ? 'checked' : '' ?>> <?= e($lab) ?>
            </label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="<?= e($card) ?> space-y-3 p-3.5 sm:p-4" data-cart-panel>
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('sparkles', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Icons</h2>
            <p class="text-[12px] text-muted">Same picker style as Storefront highlights.</p>
          </div>
        </div>
        <div class="grid gap-2 grid-cols-1 sm:grid-cols-2">
          <?php
            $iconSlots = [
              'cart' => ['Bag / Cart', 'icon_cart', $icons['cart']],
              'wishlist' => ['Wishlist', 'icon_wishlist', $icons['wishlist']],
              'account' => ['Account', 'icon_account', $icons['account']],
              'search' => ['Search', 'icon_search', $icons['search']],
            ];
            foreach ($iconSlots as $slot => [$title, $iname, $cur]):
              $opts = $iconOpts[$slot] ?? [];
          ?>
            <div class="rounded-xl border border-border p-2.5" data-icon-slot="<?= e($slot) ?>">
              <p class="mb-2 text-[13px] font-bold"><?= e($title) ?></p>
              <input type="hidden" name="<?= e($iname) ?>" value="<?= e($cur) ?>" data-icon-val="<?= e($slot) ?>">
              <div class="flex flex-wrap gap-1.5">
                <?php foreach ($opts as $ic):
                  $on = $cur === $ic;
                ?>
                  <button type="button" data-pick-icon="<?= e($slot) ?>" data-icon="<?= e($ic) ?>" aria-label="<?= e($ic) ?>"
                    class="grid size-9 place-items-center rounded-xl border <?= $on ? 'border-foreground bg-foreground text-background' : 'border-border text-muted hover:border-foreground/30' ?>">
                    <?= ashwa_icon($ic, 'size-4') ?>
                  </button>
                <?php endforeach; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
        <input type="hidden" name="cart_style" value="<?= e(($icons['cart'] ?? '') === 'shopping-cart' ? 'cart' : 'bag') ?>" data-cart-style>
        <div class="grid gap-2 grid-cols-2">
          <?= ashwa_ui_toggle(['name'=>'cart_show_count','checked'=>!isset($h['cart_show_count']) || !empty($h['cart_show_count']),'label'=>'Cart count badge','attrs'=>'data-sync','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'cart_show_label','checked'=>!empty($h['cart_show_label']),'label'=>'“Cart” label','attrs'=>'data-sync','compact'=>true]) ?>
        </div>
      </section>

      <section class="<?= e($card) ?> p-3.5 sm:p-4" data-wish-panel>
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('heart', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Wishlist badges</h2>
            <p class="text-[12px] text-muted">Count and label next to the heart.</p>
          </div>
        </div>
        <div class="grid gap-2 grid-cols-2">
          <?= ashwa_ui_toggle(['name'=>'wishlist_show_count','checked'=>!isset($h['wishlist_show_count']) || !empty($h['wishlist_show_count']),'label'=>'Count badge','attrs'=>'data-sync','compact'=>true]) ?>
          <?= ashwa_ui_toggle(['name'=>'wishlist_show_label','checked'=>!empty($h['wishlist_show_label']),'label'=>'“Wishlist” label','attrs'=>'data-sync','compact'=>true]) ?>
        </div>
      </section>

      <section class="<?= e($card) ?> space-y-2.5 p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('menu', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Menu &amp; size</h2>
            <p class="text-[12px] text-muted">Which menu feeds the header, and logo width.</p>
          </div>
        </div>
        <label class="block">
          <span class="<?= e($label) ?>">Main menu</span>
          <div class="ashwa-select"><select name="loc_primary" class="<?= e($select) ?>" data-sync>
            <option value="">— None —</option>
            <?php foreach ($menus as $m): ?>
              <option value="<?= e($m['id']) ?>" <?= ($locs['primary'] ?? '') === $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
            <?php endforeach; ?>
          </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
        </label>
        <a href="<?= e(ashwa_url('seller/appearance-menus.php')) ?>" class="inline-flex text-sm font-semibold text-muted hover:text-foreground hover:underline">Edit menu links →</a>
        <label class="block">
          <span class="<?= e($label) ?>">Logo width — <span data-lw><?= (int)$h['logo_width'] ?>px</span></span>
          <input type="range" name="logo_width" min="90" max="180" value="<?= (int)$h['logo_width'] ?>" class="mt-1 w-full" data-sync>
        </label>
        <?= ashwa_ui_toggle(['name'=>'sticky','checked'=>!isset($h['sticky']) || !empty($h['sticky']),'label'=>'Sticky header','sub'=>'Scroll karte waqt header upar chipka rehta hai','compact'=>true]) ?>
        <?= ashwa_ui_toggle(['name'=>'transparent','checked'=>!empty($h['transparent']),'label'=>'Transparent header','sub'=>'Sits clear over the hero; turns solid after you scroll.','attrs'=>'data-sync data-transparent-toggle','compact'=>true]) ?>
        <?php
          $tScopeUi = in_array((string)($h['transparent_scope'] ?? 'home'), ['home', 'all'], true)
            ? (string)$h['transparent_scope']
            : 'home';
        ?>
        <div class="rounded-xl border border-border p-3 <?= empty($h['transparent']) ? 'opacity-45' : '' ?>" data-transparent-scope-wrap>
          <p class="text-[13px] font-bold">Transparent kahan lage</p>
          <p class="mt-0.5 text-[12px] text-muted">Home only is safer for white-on-white. All pages uses a light translucent bar on inner pages.</p>
          <div class="mt-2 flex flex-wrap gap-2">
            <?php foreach ([
              'home' => ['Home only', 'Sirf home hero ke upar'],
              'all' => ['All pages', 'Har page — shop, about, product…'],
            ] as $sk => [$st, $sd]): ?>
              <label class="cursor-pointer rounded-xl border px-3 py-2 <?= $tScopeUi === $sk ? 'border-foreground bg-foreground/5' : 'border-border' ?>">
                <input type="radio" name="transparent_scope" value="<?= e($sk) ?>" class="sr-only" data-sync <?= $tScopeUi === $sk ? 'checked' : '' ?>>
                <span class="block text-[13px] font-bold"><?= e($st) ?></span>
                <span class="block text-[11px] text-muted"><?= e($sd) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <?php
        $catBar = is_array($h['cat_bar'] ?? null) ? $h['cat_bar'] : ['on' => true, 'align' => 'default'];
        $catOn = !isset($catBar['on']) || !empty($catBar['on']);
        $catAlignUi = in_array((string)($catBar['align'] ?? 'default'), ['default', 'left', 'center'], true)
          ? (string)$catBar['align']
          : 'default';
      ?>
      <section class="<?= e($card) ?> space-y-2.5 p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('layout-grid', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Category bar</h2>
            <p class="text-[12px] text-muted">Category strip under the header (All / …) with mega menu.</p>
          </div>
        </div>
        <?= ashwa_ui_toggle(['name'=>'cat_bar_on','checked'=>$catOn,'label'=>'Show category bar','sub'=>'Off hides the secondary categories strip.','attrs'=>'data-sync','compact'=>true]) ?>
        <div class="<?= $catOn ? '' : 'opacity-45' ?>" data-cat-align-wrap>
          <p class="mb-1.5 text-[13px] font-semibold text-muted">Pills alignment</p>
          <div class="grid grid-cols-3 gap-2">
            <?php foreach ([
              'default' => 'Default',
              'left' => 'Left',
              'center' => 'Center',
            ] as $ak => $al): ?>
              <label class="cursor-pointer rounded-xl border-2 px-2 py-2.5 text-center <?= $catAlignUi === $ak ? 'border-foreground bg-foreground/5' : 'border-border hover:border-foreground/30' ?>">
                <input type="radio" name="cat_bar_align" value="<?= e($ak) ?>" class="sr-only" data-sync <?= $catAlignUi === $ak ? 'checked' : '' ?>>
                <span class="text-[13px] font-bold"><?= e($al) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <button type="submit" class="<?= e($btnDark) ?> w-full"><?= ashwa_icon('check', 'size-3.5') ?> Save header</button>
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
        <div data-frame class="mx-auto overflow-hidden rounded-xl border border-border bg-card shadow-lg transition-all" style="max-width:100%">
          <div class="flex h-6 items-center gap-1 border-b border-border bg-foreground/5 px-2.5">
            <span class="size-1.5 rounded-full bg-red-500"></span>
            <span class="size-1.5 rounded-full bg-amber-400"></span>
            <span class="size-1.5 rounded-full bg-emerald-500"></span>
          </div>
          <div data-pv class="border-b border-border bg-card px-2.5"></div>
          <div class="bg-foreground/5 p-3">
            <div class="mb-2 h-2 w-24 rounded bg-foreground/10"></div>
            <div class="grid grid-cols-2 gap-1.5">
              <div class="aspect-[3/4] rounded-xl bg-card shadow-sm"></div>
              <div class="aspect-[3/4] rounded-xl bg-card shadow-sm"></div>
            </div>
          </div>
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
  var root = document.querySelector('[data-hb]');
  var form = document.querySelector('[data-form]');
  if (!root || !form) return;
  var logo = root.getAttribute('data-logo') || '';
  var store = root.getAttribute('data-store') || 'Store';
  var navDefault = [];
  try { navDefault = JSON.parse(root.getAttribute('data-nav') || '[]'); } catch (e) {}
  var menus = <?= json_encode(array_map(static function ($m) {
      return ['id' => $m['id'], 'labels' => array_values(array_map(static fn($it) => (string)$it['label'], $m['items'] ?? []))];
  }, $menus), JSON_UNESCAPED_UNICODE) ?>;
  var frame = root.querySelector('[data-frame]');
  var pv = root.querySelector('[data-pv]');
  var searchVal = form.querySelector('[data-search-val]');
  var vp = 'desk';

  function checked(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return !!(el && el.type === 'checkbox' && el.checked);
  }
  function radio(name) {
    var el = form.querySelector('[name="' + name + '"]:checked');
    return el ? el.value : '';
  }
  function val(name) {
    var el = form.querySelector('[name="' + name + '"]');
    return el ? el.value : '';
  }

  function syncSearch() {
    if (!searchVal) return;
    if (!checked('show_search')) searchVal.value = 'hidden';
    else {
      var st = form.querySelector('[data-search-style]:checked');
      searchVal.value = st ? st.value : 'expanded';
    }
    var wrap = form.querySelector('[data-search-mode-wrap]');
    if (wrap) {
      wrap.style.opacity = checked('show_search') ? '1' : '.35';
      wrap.style.pointerEvents = checked('show_search') ? '' : 'none';
    }
  }

  function paintCards() {
    form.querySelectorAll('[name=layout]').forEach(function (r) {
      var lab = r.closest('label');
      if (!lab) return;
      lab.className = 'ashwa-layout-card cursor-pointer overflow-hidden rounded-xl border-2 ' + (r.checked ? 'border-foreground bg-foreground/5' : 'border-border hover:border-foreground/30');
    });
    form.querySelectorAll('[name=transparent_scope],[name=cat_bar_align]').forEach(function (r) {
      var lab = r.closest('label');
      if (!lab) return;
      var on = r.checked;
      lab.className = lab.className.replace(/border-foreground bg-foreground\/5|border-border hover:border-foreground\/30|border-border/g, '').trim();
      lab.className = (lab.className + ' ' + (on ? 'border-foreground bg-foreground/5' : 'border-border hover:border-foreground/30')).replace(/\s+/g, ' ').trim();
      if (!lab.className.includes('cursor-pointer')) lab.className = 'cursor-pointer rounded-xl border-2 px-2 py-2.5 text-center ' + (on ? 'border-foreground bg-foreground/5' : 'border-border hover:border-foreground/30');
    });
    var tOn = checked('transparent');
    var tWrap = form.querySelector('[data-transparent-scope-wrap]');
    if (tWrap) tWrap.style.opacity = tOn ? '1' : '.45';
    var cOn = checked('cat_bar_on');
    var cWrap = form.querySelector('[data-cat-align-wrap]');
    if (cWrap) cWrap.style.opacity = cOn ? '1' : '.45';
    var cartOn = checked('show_cart') || checked('mob_cart');
    var wishOn = checked('show_wishlist') || checked('mob_wishlist');
    var cp = form.querySelector('[data-cart-panel]');
    var wp = form.querySelector('[data-wish-panel]');
    if (cp) { cp.style.opacity = cartOn ? '1' : '.45'; }
    if (wp) { wp.style.opacity = wishOn ? '1' : '.45'; }
  }

  function iconBtn(glyph, badge, label) {
    return '<span class="inline-flex items-center gap-0.5">' +
      '<span class="relative grid size-7 place-items-center rounded-full text-[12px]">' + glyph +
      (badge ? '<i class="absolute -top-0.5 -right-0.5 grid h-3.5 min-w-3.5 place-items-center rounded-full bg-red-500 px-0.5 text-[8px] font-bold text-white">' + badge + '</i>' : '') +
      '</span>' +
      (label ? '<span class="hidden text-[9px] font-semibold sm:inline">' + label + '</span>' : '') +
      '</span>';
  }

  function paint() {
    syncSearch();
    paintCards();
    var lw = parseInt(val('logo_width') || '130', 10);
    var lwEl = root.querySelector('[data-lw]');
    if (lwEl) lwEl.textContent = lw + 'px';

    var layout = radio('layout') || 'logo_left';
    var search = searchVal ? searchVal.value : 'expanded';
    var cartIcon = (form.querySelector('[data-icon-val="cart"]') || {}).value || 'shopping-bag';
    var cartStyle = cartIcon === 'shopping-cart' ? 'cart' : 'bag';
    var menuId = val('loc_primary');
    var labels = navDefault.slice();
    menus.forEach(function (m) { if (m.id === menuId) labels = m.labels.length ? m.labels : labels; });
    if (!menuId) labels = [];

    var brand = logo
      ? '<img src="' + logo.replace(/"/g, '&quot;') + '" alt="" style="height:' + Math.max(20, Math.round(lw / 5.5)) + 'px;max-width:' + Math.round(lw / 1.8) + 'px" class="object-contain">'
      : '<span class="text-[12px] font-extrabold">' + store.replace(/</g, '&lt;') + '</span>';

    var nav = labels.slice(0, 4).map(function (l) {
      return '<span class="uppercase tracking-wide">' + String(l).replace(/</g, '&lt;') + '</span>';
    }).join('');

    var isPhone = vp === 'mob';
    var showSearch = isPhone ? checked('mob_search') : search !== 'hidden';
    var showAccount = isPhone ? checked('mob_account') : checked('show_account');
    var showWish = isPhone ? checked('mob_wishlist') : checked('show_wishlist');
    var showCart = isPhone ? checked('mob_cart') : checked('show_cart');

    var icons = '';
    if (!isPhone && search === 'icon' && showSearch) icons += iconBtn('⌕', '', '');
    if (isPhone && showSearch) icons += iconBtn('⌕', '', '');
    if (showAccount) icons += iconBtn('☺', '', '');
    if (showWish) icons += iconBtn('♡', checked('wishlist_show_count') ? '2' : '', !isPhone && checked('wishlist_show_label') ? 'Wish' : '');
    if (showCart) icons += iconBtn(cartStyle === 'cart' ? '🛒' : '👜', checked('cart_show_count') ? '3' : '', !isPhone && checked('cart_show_label') ? 'Cart' : '');

    var searchBar = (!isPhone && search === 'expanded' && showSearch)
      ? '<div class="mx-1 hidden h-7 max-w-[8rem] flex-1 items-center rounded-full bg-foreground/5 px-2.5 text-[9px] text-muted sm:flex">Search</div>'
      : '';

    if (isPhone) {
      pv.innerHTML =
        '<div class="flex items-center gap-1.5 py-2">' +
          '<span class="text-muted">☰</span>' +
          '<div class="min-w-0 flex-1 truncate">' + brand + '</div>' +
          '<div class="flex items-center gap-0.5">' + icons + '</div>' +
        '</div>';
    } else if (layout === 'logo_center') {
      pv.innerHTML =
        '<div class="flex flex-col items-center gap-1.5 py-2">' +
          '<div class="flex w-full items-center justify-between"><span class="invisible">☰</span><div>' + brand + '</div><div class="flex items-center gap-0.5">' + icons + '</div></div>' +
          '<div class="flex flex-wrap justify-center gap-3 text-[9px] font-bold text-muted">' + (nav || '<span class="opacity-50">Assign a menu</span>') + '</div>' +
        '</div>';
    } else if (layout === 'split_center') {
      pv.innerHTML =
        '<div class="relative flex items-center gap-1.5 py-2">' +
          '<div class="hidden max-w-[40%] flex-wrap gap-2 text-[9px] font-bold text-muted md:flex">' + (nav || '') + '</div>' +
          '<div class="absolute left-1/2 -translate-x-1/2">' + brand + '</div>' +
          '<div class="ml-auto flex items-center gap-0.5">' + icons + '</div>' +
        '</div>';
    } else if (layout === 'logo_left_nav_center') {
      pv.innerHTML =
        '<div class="flex items-center gap-1.5 py-2">' +
          '<div class="shrink-0">' + brand + '</div>' +
          '<div class="hidden flex-1 flex-wrap justify-center gap-3 text-[9px] font-bold text-muted md:flex">' + (nav || '<span class="opacity-50">Assign a menu</span>') + '</div>' +
          '<div class="ml-auto flex items-center gap-0.5">' + icons + '</div>' +
        '</div>';
    } else {
      pv.innerHTML =
        '<div class="flex items-center gap-1.5 ' + (layout === 'compact' ? 'py-1.5' : 'py-2') + '">' +
          '<div class="shrink-0">' + brand + '</div>' +
          '<div class="hidden gap-3 text-[9px] font-bold text-muted md:flex">' + nav + '</div>' +
          searchBar +
          '<div class="ml-auto flex items-center gap-0.5">' + icons + '</div>' +
        '</div>';
    }
  }

  form.querySelectorAll('[data-el-tab]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var tab = btn.getAttribute('data-el-tab');
      form.querySelectorAll('[data-el-tab]').forEach(function (b) {
        b.className = 'rounded-md px-2.5 py-0.5 text-muted';
      });
      btn.className = 'rounded-md bg-foreground px-2.5 py-0.5 text-background';
      form.querySelectorAll('[data-el-panel]').forEach(function (p) {
        p.classList.toggle('hidden', p.getAttribute('data-el-panel') !== tab);
      });
      if (tab === 'phone') {
        vp = 'mob';
        frame.style.maxWidth = '300px';
        root.querySelectorAll('[data-vp]').forEach(function (b) {
          b.className = b.getAttribute('data-vp') === 'mob'
            ? 'rounded-md bg-foreground px-2 py-0.5 text-background'
            : 'rounded-md px-2 py-0.5 text-muted';
        });
      }
      paint();
    });
  });

  form.addEventListener('input', paint);
  form.addEventListener('change', paint);
  form.querySelectorAll('[data-search-style]').forEach(function (r) {
    r.addEventListener('change', function () {
      var s = form.querySelector('[name="show_search"]');
      if (s) s.checked = true;
      paint();
    });
  });
  root.querySelectorAll('[data-vp]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      vp = btn.getAttribute('data-vp') === 'mob' ? 'mob' : 'desk';
      root.querySelectorAll('[data-vp]').forEach(function (b) {
        b.className = 'rounded-md px-2 py-0.5 text-muted';
      });
      btn.className = 'rounded-md bg-foreground px-2 py-0.5 text-background';
      frame.style.maxWidth = vp === 'mob' ? '300px' : '100%';
      paint();
    });
  });

  form.querySelectorAll('[data-pick-icon]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var slot = btn.getAttribute('data-pick-icon');
      var icon = btn.getAttribute('data-icon');
      var val = form.querySelector('[data-icon-val="' + slot + '"]');
      if (val) val.value = icon;
      form.querySelectorAll('[data-pick-icon="' + slot + '"]').forEach(function (b) {
        var on = b.getAttribute('data-icon') === icon;
        b.className = 'grid size-9 place-items-center rounded-lg border ' + (on ? 'border-foreground bg-foreground text-background' : 'border-border text-muted hover:border-foreground/30');
      });
      var cs = form.querySelector('[data-cart-style]');
      if (cs && slot === 'cart') cs.value = icon === 'shopping-cart' ? 'cart' : 'bag';
      paint();
    });
  });
  paint();
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Header';
require ASHWA_ROOT . '/templates/layouts/seller.php';
