<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$store = ashwa_store_settings();
$sf = $store['storefront'];
$tabQ = (string)($_GET['tab'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $payload = json_decode((string)($_POST['payload'] ?? ''), true);
    if (!is_array($payload)) {
        ashwa_flash('error', 'Could not save.');
        ashwa_redirect(ashwa_url('seller/storefront.php'));
    }

    $look = $payload['look'] ?? 'sharp';
    $sf['look'] = in_array($look, ['sharp', 'minimal', 'soft'], true) ? $look : 'sharp';
    $sf['favicon'] = ashwa_str((string)($payload['favicon'] ?? ''), 400) ?: null;
    $sf['share_image'] = ashwa_str((string)($payload['share_image'] ?? ''), 400) ?: null;
    $sf['interval'] = max(2, min(15, (int)($payload['interval'] ?? 5)));

    $banners = [];
    foreach ((array)($payload['banners'] ?? []) as $i => $b) {
        if (!is_array($b)) continue;
        $key = ashwa_str((string)($b['key'] ?? ''), 800);
        if (!preg_match('#^https?://#i', $key)) {
            $key = str_replace('\\', '/', $key);
            $key = preg_replace('#/+#', '/', $key) ?? $key;
        }
        if (!ashwa_banner_key_ok($key)) continue;
        $banners[] = [
            'id' => ashwa_str((string)($b['id'] ?? ('b' . $i)), 40) ?: ('b' . $i),
            'key' => $key,
            'media' => ashwa_banner_media($key, ashwa_str((string)($b['media'] ?? ''), 10)),
            'title' => ashwa_str((string)($b['title'] ?? ''), 80),
            'subtitle' => ashwa_str((string)($b['subtitle'] ?? ''), 160),
            'cta' => ashwa_str((string)($b['cta'] ?? ''), 30),
            'link' => ashwa_str((string)($b['link'] ?? ''), 300),
        ];
        if (count($banners) >= 10) break;
    }
    $sf['banners'] = $banners;

    $barItems = [];
    foreach ((array)($payload['bar']['items'] ?? []) as $it) {
        $t = ashwa_str((string)$it, 120);
        if ($t !== '') $barItems[] = $t;
        if (count($barItems) >= 6) break;
    }
    $sf['bar'] = ['on' => !empty($payload['bar']['on']), 'items' => $barItems];

    $mqItems = [];
    foreach ((array)($payload['marquee']['items'] ?? []) as $it) {
        $t = ashwa_str((string)$it, 80);
        if ($t !== '') $mqItems[] = $t;
        if (count($mqItems) >= 12) break;
    }
    $sf['marquee'] = ['on' => !empty($payload['marquee']['on']), 'items' => $mqItems];

    $hl = [];
    $iconsOk = ['truck','shield','rotate','message','gift','star','sparkles','leaf','badge','clock','package','heart','wallet'];
    foreach (array_slice((array)($payload['highlights'] ?? []), 0, 4) as $i => $h) {
        $h = is_array($h) ? $h : [];
        $icon = ashwa_str((string)($h['icon'] ?? 'badge'), 20);
        if (!in_array($icon, $iconsOk, true)) $icon = 'badge';
        $hl[] = [
            'icon' => $icon,
            'title' => ashwa_str((string)($h['title'] ?? ''), 40),
            'sub' => ashwa_str((string)($h['sub'] ?? ''), 60),
            'on' => !empty($h['on']),
        ];
    }
    while (count($hl) < 4) {
        $hl[] = ['icon' => 'badge', 'title' => '', 'sub' => '', 'on' => false];
    }
    $sf['highlights'] = $hl;

    $aboutImgs = [];
    foreach ((array)($payload['about']['images'] ?? []) as $img) {
        $p = ashwa_str((string)$img, 400);
        if ($p !== '') $aboutImgs[] = $p;
        if (count($aboutImgs) >= 2) break;
    }
    $sf['about'] = [
        'heading' => ashwa_str((string)($payload['about']['heading'] ?? ''), 120),
        'images' => $aboutImgs,
        'home' => !isset($payload['about']['home']) || !empty($payload['about']['home']),
    ];
    ashwa_option_set('store_about', ashwa_str((string)($payload['story'] ?? ''), 8000));

    $sf['map'] = [
        'on' => !empty($payload['map']['on']),
        'query' => ashwa_str((string)($payload['map']['query'] ?? ''), 300),
        'zoom' => max(5, min(19, (int)($payload['map']['zoom'] ?? 15))),
    ];
    $sf['wa'] = [
        'on' => !isset($payload['wa']['on']) || !empty($payload['wa']['on']),
        'number' => preg_replace('/\D/', '', (string)($payload['wa']['number'] ?? '')),
    ];
    $sf['closed'] = [
        'on' => !empty($payload['closed']['on']),
        'message' => ashwa_str((string)($payload['closed']['message'] ?? ''), 200),
    ];
    $sf['pixels'] = [
        'meta' => preg_replace('/\D/', '', ashwa_str((string)($payload['pixels']['meta'] ?? ''), 20)),
        'ga' => strtoupper(ashwa_str((string)($payload['pixels']['ga'] ?? ''), 20)),
    ];

    if (array_key_exists('popups', $payload)) {
        $sf['popups'] = ashwa_sanitize_popups($payload['popups']);
    } else {
        $sf['popups'] = ashwa_sanitize_popups($sf['popups'] ?? []);
    }

    ashwa_option_set('store_storefront', $sf);

    $reviews = ['on' => !empty($payload['reviews']['on']), 'items' => []];
    foreach ((array)($payload['reviews']['items'] ?? []) as $i => $r) {
        if (!is_array($r)) continue;
        $name = ashwa_str((string)($r['name'] ?? ''), 60);
        $text = ashwa_str((string)($r['text'] ?? ''), 600);
        if ($name === '' && $text === '') continue;
        $reviews['items'][] = [
            'id' => ashwa_str((string)($r['id'] ?? ('t' . $i)), 40) ?: ('t' . $i),
            'name' => $name,
            'place' => ashwa_str((string)($r['place'] ?? ''), 60),
            'text' => $text,
            'rating' => max(1, min(5, (int)($r['rating'] ?? 5))),
            'on' => !empty($r['on']),
        ];
        if (count($reviews['items']) >= 30) break;
    }
    ashwa_option_set('store_testimonials', $reviews);

    ashwa_flash('ok', 'Saved — your store is updated.');
    $ret = ashwa_str((string)($_POST['tab'] ?? 'banners'), 20);
    ashwa_redirect(ashwa_url('seller/storefront.php?tab=' . urlencode($ret)));
}

$store = ashwa_store_settings();
$sf = $store['storefront'];
$reviews = $store['testimonials'];
$address = (string)($store['contact']['address'] ?? '');
$handle = (string)$store['handle'];
$uploadBase = rtrim(ashwa_web_path('uploads'), '/');
$csrf = ashwa_csrf_token();
$uploadUrl = ashwa_web_path('api/upload');
$mediaUrl = ashwa_web_path('api/media');
$storePreviewUrl = ashwa_url();

$ownsLook = ashwa_theme_supports('design_style');
$themeName = (string)(ashwa_theme_metadata(ashwa_active_theme())['name'] ?? 'This theme');
$looks = [
  ['k' => 'sharp', 'name' => 'Sharp', 'like' => 'Bold & editorial — like Snitch, Zara', 'r' => '0px', 'pill' => '0px'],
  ['k' => 'minimal', 'name' => 'Minimal', 'like' => 'Clean & familiar — like Myntra', 'r' => '4px', 'pill' => '4px'],
  ['k' => 'soft', 'name' => 'Soft', 'like' => 'Friendly & rounded — gifts, plants, bakery', 'r' => '18px', 'pill' => '999px'],
];
$hlIcons = [
  'truck' => 'truck', 'shield' => 'shield-check', 'rotate' => 'rotate-ccw', 'message' => 'message-circle',
  'gift' => 'gift', 'star' => 'star', 'sparkles' => 'sparkles', 'leaf' => 'leaf',
  'badge' => 'badge-check', 'clock' => 'clock', 'package' => 'package', 'heart' => 'heart',
];
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();

$initial = [
  'banners' => $sf['banners'] ?? [],
  'interval' => (int)($sf['interval'] ?? 5),
  'bar' => $sf['bar'] ?? ['on' => false, 'items' => []],
  'marquee' => [
    'on' => !isset($sf['marquee']['on']) || !empty($sf['marquee']['on']),
    'items' => !empty($sf['marquee']['items']) ? array_values($sf['marquee']['items']) : ashwa_default_marquee_items(),
  ],
  'highlights' => $sf['highlights'] ?? [],
  'map' => $sf['map'] ?? ['on' => false, 'query' => '', 'zoom' => 15],
  'about' => $sf['about'] ?? ['images' => [], 'heading' => '', 'home' => true],
  'look' => $sf['look'] ?? 'sharp',
  'closed' => $sf['closed'] ?? ['on' => false, 'message' => ''],
  'pixels' => $sf['pixels'] ?? ['meta' => '', 'ga' => ''],
  'favicon' => $sf['favicon'] ?? null,
  'share_image' => $sf['share_image'] ?? null,
  'wa' => $sf['wa'] ?? ['on' => true, 'number' => ''],
  'story' => $store['about'] ?? '',
  'reviews' => $reviews,
  'popups' => ashwa_editor_popups($sf['popups'] ?? []),
  'popupDefaultImage' => ashwa_asset('img/popup-default.jpg'),
];

ob_start();
?>
<div class="ashwa-sf space-y-4" data-storefront-editor
  data-initial="<?= e(json_encode($initial, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>"
  data-address="<?= e($address) ?>"
  data-handle="<?= e($handle) ?>"
  data-upload="<?= e($uploadUrl) ?>"
  data-media="<?= e($mediaUrl) ?>"
  data-csrf="<?= e($csrf) ?>"
  data-upload-base="<?= e($uploadBase) ?>"
  data-tab="<?= e($tabQ) ?>"
  data-preview="<?= e($storePreviewUrl) ?>">

  <nav data-sf-tabs class="ashwa-sf-tabs" aria-label="Storefront sections">
    <?php
    $tabs = [
      ['banners', 'Banners', 'images'],
      ['offers', 'Offers & highlights', 'megaphone'],
      ['popup', 'Popup', 'app-window'],
      ['reviews', 'Reviews', 'star'],
      ['design', 'Design', 'palette'],
      ['about', 'Map', 'map-pin'],
      ['more', 'More', 'settings-2'],
    ];
    foreach ($tabs as [$k, $lab, $ic]): ?>
      <button type="button" data-tab-btn="<?= e($k) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-xl px-3.5 py-2 text-[13px] font-semibold transition text-muted hover:bg-foreground/5 hover:text-foreground">
        <?= ashwa_icon($ic, 'size-4') ?><?= e($lab) ?><span data-tab-count="<?= e($k) ?>" class="hidden rounded-full bg-foreground/10 px-1.5 text-[10px]"></span>
      </button>
    <?php endforeach; ?>
  </nav>

  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Storefront</h1>
      <p class="mt-1 max-w-xl text-sm text-muted">Banners, offers, popups, reviews, the map, WhatsApp, favicon, and pixels stay with the store. Every theme uses them.<?= $ownsLook ? ' Design style only changes ' . e($themeName) . '.' : ' Header, footer, and colors stay with ' . e($themeName) . ' under Appearance.' ?></p>
    </div>
    <a href="<?= e($storePreviewUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-sm font-semibold"><?= ashwa_icon('external-link', 'size-4') ?> View store</a>
  </div>
  <?= ashwa_seller_flash() ?>

  <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_320px]">
    <div class="min-w-0 space-y-4">
      <div data-panel="design" class="hidden space-y-4">
        <?php if ($ownsLook): ?>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('palette', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Design style</h2><p class="text-[13px] text-muted"><?= e($themeName) ?> corners only. Sharp, Minimal, and Soft do not restyle another theme. Banners, WhatsApp, and location on this page still do.</p></div>
          </div>
          <div class="grid gap-3 sm:grid-cols-3" data-looks>
            <?php foreach ($looks as $l): ?>
              <button type="button" data-look="<?= e($l['k']) ?>" class="relative rounded-2xl border-2 p-3 text-left transition border-border hover:border-foreground/30">
                <span data-look-check class="absolute top-2.5 right-2.5 hidden size-6 place-items-center rounded-full bg-foreground text-background"><?= ashwa_icon('check', 'size-3.5') ?></span>
                <div class="flex gap-2 rounded-xl bg-foreground/[.04] p-3">
                  <div class="h-20 flex-1 bg-gradient-to-br from-amber-200 to-rose-300" style="border-radius:<?= e($l['r']) ?>"></div>
                  <div class="flex flex-1 flex-col justify-between">
                    <div class="h-2 w-4/5 rounded-full bg-foreground/30"></div>
                    <div class="h-2 w-1/2 rounded-full bg-foreground/15"></div>
                    <div class="grid h-6 place-items-center bg-foreground text-[8px] font-bold tracking-wider text-background" style="border-radius:<?= e($l['pill']) ?>">ADD TO BAG</div>
                  </div>
                </div>
                <p class="mt-3 font-display font-bold"><?= e($l['name']) ?><?php if ($l['k'] === 'sharp'): ?><span class="ml-2 rounded-full bg-amber-400/20 px-2 py-0.5 text-[10px] font-bold text-amber-700">RECOMMENDED</span><?php endif; ?></p>
                <p class="text-xs text-muted"><?= e($l['like']) ?></p>
              </button>
            <?php endforeach; ?>
          </div>
        </section>
        <?php endif; ?>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('images', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Browser tab icon (favicon)</h2><p class="text-[13px] text-muted">The small square icon in the browser tab and bookmarks. Empty = your logo is used.</p></div>
          </div>
          <div class="w-28" data-image-pick="favicon" data-kind="logo" data-aspect="aspect-square" data-label="Square icon, 512×512" data-crop="1:1"></div>
        </section>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('share-2', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">WhatsApp / link preview image</h2><p class="text-[13px] text-muted">Shown when someone shares your store link. Use a wide JPG/PNG (about 1200×630). Empty = first banner or logo.</p></div>
          </div>
          <div class="w-full max-w-sm" data-image-pick="share_image" data-kind="banner" data-aspect="aspect-[1.91/1]" data-label="Share image 1200×630" data-crop="1.91:1"></div>
        </section>
      </div>

      <div data-panel="more" class="hidden space-y-4">
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('message-circle', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">WhatsApp button</h2><p class="text-[13px] text-muted">The green chat button at the bottom corner of your store.</p></div>
          </div>
          <div class="space-y-3">
            <label for="sf_wa_on" class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3.5 text-left">
              <input type="checkbox" id="sf_wa_on" class="peer sr-only" data-ashwa-toggle data-f="wa.on">
              <span class="min-w-0"><span class="block text-[15px] font-semibold" data-wa-label>Show the WhatsApp button</span><span class="mt-0.5 block text-xs text-muted" data-wa-sub></span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
            <div data-wa-fields>
              <label class="mb-1.5 block text-[12px] font-semibold text-muted">WhatsApp number for the button</label>
              <input data-f="wa.number" inputmode="tel" maxlength="10" placeholder="e.g. 9876543210" class="<?= e($input) ?>">
              <p class="mt-1 text-xs text-muted">Leave empty to use the WhatsApp number in Settings → Profile. 10-digit Indian mobile.</p>
            </div>
          </div>
        </section>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('moon', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Store open / closed</h2><p class="text-[13px] text-muted">Going on a break? Close the store — shoppers can browse but not order.</p></div>
          </div>
          <div class="space-y-3">
            <label for="sf_store_open" class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3.5 text-left">
              <input type="checkbox" id="sf_store_open" class="peer sr-only" data-ashwa-toggle data-f="store_open">
              <span class="min-w-0"><span class="block text-[15px] font-semibold" data-closed-label></span><span class="mt-0.5 block text-xs text-muted" data-closed-sub></span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
            <input data-f="closed.message" maxlength="200" placeholder="e.g. We're on a short break till 25 Nov — orders open soon!" class="<?= e($input) ?> hidden">
          </div>
        </section>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('bar-chart-3', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Tracking pixels</h2><p class="text-[13px] text-muted">Run Instagram/Facebook ads or see visitors in Google Analytics. Paste only the ID.</p></div>
          </div>
          <div class="grid gap-3 sm:grid-cols-2">
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Meta Pixel ID</label><input data-f="pixels.meta" inputmode="numeric" placeholder="e.g. 1234567890123456" class="<?= e($input) ?>"><p class="mt-1 text-xs text-muted">15–16 digits from Events Manager</p></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Google Analytics ID</label><input data-f="pixels.ga" placeholder="G-XXXXXXXXXX" class="<?= e($input) ?>"><p class="mt-1 text-xs text-muted">Looks like G-XXXXXXXXXX</p></div>
          </div>
        </section>
      </div>

      <div data-panel="offers" class="hidden space-y-4">
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('megaphone', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Announcement bar</h2><p class="text-[13px] text-muted">Black strip on top of your store that scrolls your offers — like “Free delivery above ₹999”.</p></div>
          </div>
          <div class="space-y-3" data-bar-root>
            <label for="sf_bar_on" class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3.5 text-left">
              <input type="checkbox" id="sf_bar_on" class="peer sr-only" data-ashwa-toggle data-f="bar.on">
              <span class="min-w-0"><span class="block text-[15px] font-semibold">Show announcement bar</span><span class="mt-0.5 block text-xs text-muted" data-bar-sub></span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
            <div data-bar-items class="space-y-2"></div>
            <button type="button" data-bar-add class="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-border py-3 text-sm font-semibold text-muted hover:text-foreground"><?= ashwa_icon('plus', 'size-4') ?> Add message</button>
            <p class="text-xs text-muted">Tip: only mention coupon codes that you actually honour for your customers.</p>
          </div>
        </section>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('sparkles', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Scrolling offers</h2><p class="text-[13px] text-muted">A continuous strip under the hero. Add, edit, or remove lines. They scroll on their own.</p></div>
          </div>
          <div class="space-y-3">
            <label for="sf_marquee_on" class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3.5 text-left">
              <input type="checkbox" id="sf_marquee_on" class="peer sr-only" data-ashwa-toggle data-f="marquee.on">
              <span class="min-w-0"><span class="block text-[15px] font-semibold">Show scrolling offers</span><span class="mt-0.5 block text-xs text-muted" data-marquee-sub></span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
            <div data-marquee-items class="space-y-2"></div>
            <button type="button" data-marquee-add class="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-border py-3 text-sm font-semibold text-muted hover:text-foreground"><?= ashwa_icon('plus', 'size-4') ?> Add line</button>
          </div>
        </section>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('sparkles', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Store highlights</h2><p class="text-[13px] text-muted">The 4 promise cards under your banner. Pick an icon and write your own words.</p></div>
          </div>
          <div class="grid gap-3 sm:grid-cols-2" data-highlights>
            <?php for ($i = 0; $i < 4; $i++): ?>
              <div class="space-y-2.5 rounded-2xl border border-border p-3" data-hl="<?= $i ?>">
                <div class="flex items-center justify-between"><p class="text-xs font-bold tracking-[2px] text-muted">CARD <?= $i + 1 ?></p><button type="button" data-hl-vis class="rounded-full px-3 py-1 text-xs font-bold bg-foreground/5 text-muted">Hidden</button></div>
                <div class="flex flex-wrap gap-1.5">
                  <?php foreach ($hlIcons as $key => $icName): ?>
                    <button type="button" data-hl-icon="<?= e($key) ?>" aria-label="<?= e($key) ?>" class="grid size-8 place-items-center rounded-lg border border-border text-muted"><?= ashwa_icon($icName, 'size-4') ?></button>
                  <?php endforeach; ?>
                </div>
                <input data-hl-title maxlength="40" placeholder="Title" class="<?= e($input) ?> py-2.5">
                <input data-hl-sub maxlength="60" placeholder="Short line" class="<?= e($input) ?> py-2.5">
              </div>
            <?php endfor; ?>
          </div>
        </section>
      </div>

      <div data-panel="banners" class="hidden space-y-4">
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('images', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Hero banners</h2><p class="text-[13px] text-muted">Up to 10 slides. Each slide can be a photo or a video, uploaded or pasted as a link. Tap a slide to edit it.</p></div>
          </div>
          <div class="space-y-3" data-banners></div>
          <div class="mt-3 rounded-2xl border-2 border-dashed border-border p-3" data-new-banner></div>
          <div class="mt-3 hidden" data-interval-wrap>
            <label class="mb-1.5 block text-[12px] font-semibold text-muted">Change slide every <span data-interval-label>5</span> seconds</label>
            <input type="range" min="2" max="15" data-f="interval" class="w-full accent-foreground">
          </div>
        </section>
      </div>

      <div data-panel="about" class="hidden space-y-4">
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('file', 'size-5') ?></span>
            <div>
              <h2 class="font-display text-lg font-bold">About page</h2>
              <p class="text-[13px] text-muted">Edit the story on <strong>Pages</strong>. This tab only controls the home teaser and contact map.</p>
            </div>
          </div>
          <div class="flex flex-wrap items-center gap-3">
            <a href="<?= e(ashwa_url('seller/pages.php')) ?>" class="<?= e($btnDark) ?> !py-2.5 text-[13px]"><?= ashwa_icon('file', 'size-3.5') ?> Open Pages</a>
            <label for="sf_about_home" class="flex min-w-[16rem] flex-1 cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3 text-left">
              <input type="checkbox" id="sf_about_home" class="peer sr-only" data-ashwa-toggle data-f="about.home">
              <span class="min-w-0"><span class="block text-[14px] font-semibold">Show “Our story” on home</span><span class="mt-0.5 block text-[11px] text-muted">Uses title &amp; text from your About page</span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
          </div>
          <p class="mt-3 text-[12px] text-muted">Optional photos for the home teaser:</p>
          <div class="mt-2 grid grid-cols-2 gap-3">
            <div data-image-pick="about0" data-kind="banner" data-aspect="aspect-[4/5]" data-label="Photo 1"></div>
            <div data-image-pick="about1" data-kind="banner" data-aspect="aspect-[4/5]" data-label="Photo 2 (optional)"></div>
          </div>
        </section>
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('map-pin', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Map on contact page</h2><p class="text-[13px] text-muted">Shows your shop location with a zoomable map.</p></div>
          </div>
          <div class="space-y-3">
            <label for="sf_map_on" class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3.5 text-left">
              <input type="checkbox" id="sf_map_on" class="peer sr-only" data-ashwa-toggle data-f="map.on">
              <span class="min-w-0"><span class="block text-[15px] font-semibold">Show map</span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
            <div data-map-fields class="space-y-3 hidden">
              <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Location to pin</label><input data-f="map.query" placeholder="<?= e($address ?: 'e.g. Gandhi Nagar, Delhi 110031') ?>" class="<?= e($input) ?>"></div>
              <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Zoom: <span data-map-zoom-label>15</span></label><input type="range" min="5" max="19" data-f="map.zoom" class="w-full accent-foreground"></div>
              <div data-map-preview></div>
            </div>
          </div>
        </section>
      </div>

      <div data-panel="popup" class="hidden space-y-4">
        <section class="<?= e($card) ?> p-4 sm:p-5">
          <div class="mb-3 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('app-window', 'size-5') ?></span>
            <div>
              <h2 class="font-display text-lg font-bold">Promotional popups</h2>
              <p class="text-[13px] text-muted">Pick a ready-made popup, adjust the copy, and preview it live. Drafts stay hidden until you publish and save.</p>
            </div>
          </div>
          <div data-popups-root></div>
        </section>
      </div>

      <div data-panel="reviews" class="hidden space-y-4">
        <section class="<?= e($card) ?> p-4 sm:p-6">
          <div class="mb-4 flex items-start gap-3">
            <span class="grid size-10 shrink-0 place-items-center rounded-2xl bg-accent/10 text-accent"><?= ashwa_icon('star', 'size-5') ?></span>
            <div><h2 class="font-display text-lg font-bold">Customer reviews</h2><p class="text-[13px] text-muted">Shown as scrolling cards on your home page. Turn single reviews on or off any time.</p></div>
          </div>
          <div class="space-y-3">
            <label for="sf_reviews_on" class="flex w-full cursor-pointer items-center justify-between gap-4 rounded-2xl border border-border bg-background px-4 py-3.5 text-left">
              <input type="checkbox" id="sf_reviews_on" class="peer sr-only" data-ashwa-toggle data-f="reviews.on">
              <span class="min-w-0"><span class="block text-[15px] font-semibold">Show reviews on my store</span><span class="mt-0.5 block text-xs text-muted" data-reviews-sub></span></span>
              <span class="relative h-7 w-12 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track><span class="absolute top-1 left-1 size-5 rounded-full bg-background shadow transition-all" data-tg-knob></span></span>
            </label>
            <div data-reviews class="space-y-3"></div>
            <button type="button" data-review-add class="flex w-full items-center justify-center gap-2 rounded-2xl border-2 border-dashed border-border py-3.5 text-sm font-semibold text-muted transition hover:border-foreground/30 hover:text-foreground"><?= ashwa_icon('plus', 'size-4') ?> Add a review</button>
          </div>
        </section>
      </div>

      <form method="post" data-sf-form class="sticky bottom-20 z-20 sm:bottom-4">
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="payload" data-payload value="">
        <input type="hidden" name="tab" data-tab-field value="banners">
        <p data-save-msg class="mb-2 hidden rounded-2xl px-4 py-2.5 text-sm font-medium"></p>
        <button type="submit" class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl">Save storefront</button>
      </form>
    </div>

    <!-- Live store preview pane (phone chrome) -->
    <aside class="hidden xl:block">
      <div class="ashwa-sf-preview sticky top-[7.5rem]">
        <p class="mb-2 text-xs font-bold tracking-[2px] text-muted">LIVE PREVIEW</p>
        <div class="overflow-hidden rounded-[1.8rem] border border-border bg-[#0a0f1f] p-3 shadow-xl">
          <div class="mb-2 flex items-center justify-between px-1">
            <span class="text-[10px] font-semibold text-white/50">@<?= e($handle) ?></span>
            <button type="button" data-preview-reload class="rounded-full border border-white/15 px-2.5 py-1 text-[10px] font-bold text-white/80 hover:bg-white/10">Refresh</button>
          </div>
          <div class="overflow-hidden rounded-[1.2rem] border border-white/10 bg-white">
            <iframe data-store-preview title="Store preview" src="<?= e($storePreviewUrl) ?>" class="h-[640px] w-full bg-white" loading="lazy"></iframe>
          </div>
        </div>
        <p class="mt-2 text-[11px] text-muted">Saves update your live store. Refresh the preview after saving.</p>
      </div>
    </aside>
  </div>
</div>

<script src="<?= e(ashwa_asset('js/media-crop.js')) ?>"></script>
<script src="<?= e(ashwa_asset('js/storefront-editor.js')) ?>"></script>
<script src="<?= e(ashwa_asset('js/storefront-popups.js')) ?>"></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Storefront';
require ASHWA_ROOT . '/templates/layouts/seller.php';
