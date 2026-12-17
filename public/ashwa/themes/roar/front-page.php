<?php
/** @var array $store */
/** @var array $products */
/** @var array $cats */
$pageTitle = $store['name'] . ($store['tagline'] ? ' — ' . $store['tagline'] : '');
$banners = $store['storefront']['banners'] ?? [];
$highlights = array_filter($store['storefront']['highlights'] ?? [], fn($h) => !empty($h['on']) && !empty($h['title']));
$reviews = !empty($store['testimonials']['on']) ? array_filter($store['testimonials']['items'] ?? [], fn($t) => ($t['on'] ?? true)) : [];
$ship = $store['storefront']['shipping'] ?? [];
$waNum = preg_replace('/\D/', '', (string)(($store['storefront']['wa']['number'] ?? '') ?: ($store['contact']['whatsapp'] ?? '')));
$igUrl = $store['contact']['instagram'] ?? '';
if ($igUrl && !preg_match('#^https?://#i', $igUrl)) $igUrl = '';
$igHandle = $igUrl ? (preg_replace('#^https?://(www\.)?instagram\.com/#i', '', $igUrl) ?: '') : '';
$igHandle = explode('/', explode('?', $igHandle)[0])[0] ?? '';

$offOf = static function (array $p): int {
    $price = (float)$p['price'];
    $c = $p['compare_price'] !== null ? (float)$p['compare_price'] : 0;
    return ($c > $price && $price > 0) ? (int)round((1 - $price / $c) * 100) : 0;
};
$maxOff = 0;
foreach ($products as $p) $maxOff = max($maxOff, $offOf($p));
$saleItems = array_values(array_filter($products, fn($p) => $offOf($p) > 0 && (ashwa_image_keys($p['images'] ?? '[]')[0] ?? null)));
usort($saleItems, fn($a, $b) => $offOf($b) <=> $offOf($a));
$saleItems = array_slice($saleItems, 0, 3);

$homeCatMap = ashwa_products_category_map(array_map(static fn($p) => (int)$p['id'], $products));
$catTiles = [];
foreach ($cats as $c) {
    if (!empty($c['parent_id'])) continue;
    $img = null; $n = 0; $cid = (int)$c['id'];
    // Parent tile counts products on this category and its direct children (VN withChildren parity).
    $idsWanted = [$cid];
    foreach ($cats as $sub) {
        if ((int)($sub['parent_id'] ?? 0) === $cid) {
            $idsWanted[] = (int)$sub['id'];
        }
    }
    foreach ($products as $p) {
        $ids = $homeCatMap[(int)$p['id']] ?? [];
        if (!$ids && !empty($p['category_id'])) {
            $ids = [(int)$p['category_id']];
        }
        if (!array_intersect($idsWanted, $ids)) continue;
        $n++;
        if (!$img) {
            $imgs = ashwa_image_keys($p['images'] ?? '[]');
            if ($imgs) $img = ashwa_media_url($imgs[0]);
        }
    }
    $catTiles[] = ['name' => $c['name'], 'slug' => $c['slug'], 'img' => $img, 'n' => $n];
    if (count($catTiles) >= 8) break;
}
$featured = array_values(array_filter($products, fn($p) => !empty($p['featured'])));
$small = count($products) <= 8;
$latest = $small ? $products : (count(array_filter($products, fn($p) => empty($p['featured']))) >= 4
    ? array_values(array_filter($products, fn($p) => empty($p['featured'])))
    : $products);
$latest = array_slice($latest, 0, 8);

$spot = null;
foreach ($products as $p) {
    $imgs = ashwa_image_keys($p['images'] ?? '[]');
    if (!empty($p['featured']) && $imgs) { $spot = $p; break; }
}
if (!$spot) {
    foreach ($products as $p) {
        $imgs = ashwa_image_keys($p['images'] ?? '[]');
        if ($imgs) { $spot = $p; break; }
    }
}
$spotImg = $spot ? ashwa_media_url(ashwa_image_keys($spot['images'] ?? '[]')[0] ?? null) : null;
$secondImg = null;
foreach ($saleItems as $p) {
    if ($spot && (int)$p['id'] === (int)$spot['id']) continue;
    $secondImg = ashwa_media_url(ashwa_image_keys($p['images'] ?? '[]')[0] ?? null);
    if ($secondImg) break;
}
if (!$secondImg) {
    foreach ($products as $p) {
        if ($spot && (int)$p['id'] === (int)$spot['id']) continue;
        $secondImg = ashwa_media_url(ashwa_image_keys($p['images'] ?? '[]')[0] ?? null);
        if ($secondImg) break;
    }
}
$firstCat = $catTiles[0] ?? null;
$railSecond = $maxOff >= 10
    ? ['href' => ashwa_url('shop?sort=off'), 'eyebrow' => 'LIMITED OFFER', 'title' => "Up to {$maxOff}% off", 'sub' => 'On selected styles', 'cta' => 'Shop offers', 'img' => $secondImg]
    : ($firstCat
        ? ['href' => ashwa_url('shop?c=' . urlencode($firstCat['slug'])), 'eyebrow' => 'SHOP BY CATEGORY', 'title' => $firstCat['name'], 'sub' => $firstCat['n'] ? $firstCat['n'] . ' styles' : 'Explore the range', 'cta' => 'Shop now', 'img' => $firstCat['img'] ?? $secondImg]
        : ['href' => ashwa_url('shop'), 'eyebrow' => 'JUST IN', 'title' => 'New arrivals', 'sub' => count($products) ? count($products) . ' styles' : 'Fresh styles', 'cta' => 'Shop all', 'img' => $secondImg]);
$showRail = $spot && $spotImg && $banners;

$payWays = array_map(
    static fn(array $m): string => (string)$m['label'],
    function_exists('ashwa_payment_methods') ? ashwa_payment_methods($store) : []
);
$igImgs = [];
foreach ($products as $p) {
    $imgs = ashwa_image_keys($p['images'] ?? '[]');
    if ($imgs) $igImgs[] = ['id' => $p['id'], 'url' => ashwa_media_url($imgs[0])];
    if (count($igImgs) >= 6) break;
}
$aboutImgs = array_values(array_filter(array_map('ashwa_media_url', $store['storefront']['about']['images'] ?? [])));
$aboutCms = function_exists('ashwa_page_by_system_key') ? ashwa_page_by_system_key('about') : null;
if ($aboutCms && ($aboutCms['status'] ?? '') === 'publish') {
    $aboutHomeHeading = trim((string)($aboutCms['title'] ?? '')) ?: (string)($store['storefront']['about']['heading'] ?? '');
    $aboutHomeBody = trim(preg_replace('/\s+/', ' ', strip_tags((string)($aboutCms['content'] ?? ''))) ?? '');
    if (mb_strlen($aboutHomeBody) > 320) {
        $aboutHomeBody = rtrim(mb_substr($aboutHomeBody, 0, 317)) . '…';
    }
} else {
    $aboutHomeHeading = (string)($store['storefront']['about']['heading'] ?? '');
    $aboutHomeBody = (string)(($store['about'] ?? '') !== '' ? $store['about'] : ($store['tagline'] ?? ''));
    $aboutHomeBody = explode("\n\n", $aboutHomeBody)[0] ?? $aboutHomeBody;
}
if ($aboutHomeHeading === '') {
    $aboutHomeHeading = (string)($store['tagline'] ?: ('Meet ' . $store['name']));
}

$card = static function (array $p): void {
    require ASHWA_ROOT . '/templates/partials/product-card.php';
};
?>

<?php
/** Exact Vishnuit HeroCarousel markup (snap-x + arrows + dots). $frame = aspect utilities above phone. */
$ashwa_hero_carousel = static function (array $banners, string $frame, int $interval) use ($store): void {
    $slides = [];
    foreach ($banners as $b) {
        $url = ashwa_media_url($b['key'] ?? null);
        if (!$url) continue;
        $slides[] = $b + ['url' => $url];
    }
    if (!$slides) return;
    $fallback = ashwa_url('shop');
    ?>
    <div class="group relative" data-carousel data-interval="<?= (int)$interval ?>"<?= count($slides) > 1 ? ' data-hero-multi' : '' ?>>
      <div data-carousel-track class="flex [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        <?php foreach ($slides as $n => $s):
          $href = ashwa_store_href((string)($s['link'] ?? '')) ?: $fallback;
          $ext = (bool)preg_match('#^https?://#i', $href) && !str_starts_with($href, ashwa_url());
          $media = ashwa_banner_media((string)($s['key'] ?? ''), (string)($s['media'] ?? ''));
          $embed = $media === 'video' ? ashwa_banner_embed_src((string)$s['url']) : null;
        ?>
        <div class="w-full shrink-0 snap-center" data-slide>
          <a href="<?= e($href) ?>" class="block"<?= $ext ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>
            <div class="ashwa-hero-frame relative isolate aspect-[4/5] w-full overflow-hidden bg-[#0b0d12] text-white <?= e($frame) ?>">
              <?php if ($media === 'video' && $embed): ?>
                <iframe src="<?= e($embed) ?>" title="<?= e((string)($s['title'] ?? 'Banner video')) ?>" allow="autoplay; encrypted-media; picture-in-picture" class="pointer-events-none absolute inset-0 -z-10 size-full" tabindex="-1"></iframe>
              <?php elseif ($media === 'video'): ?>
                <video src="<?= e($s['url']) ?>" muted loop playsinline autoplay preload="metadata" class="absolute inset-0 -z-10 size-full object-cover"></video>
              <?php else: ?>
              <img src="<?= e($s['url']) ?>" alt="<?= e((string)($s['title'] ?? '')) ?>" loading="eager" decoding="sync" class="absolute inset-0 -z-10 size-full object-cover">
              <?php endif; ?>
              <?php if (!empty($s['title']) || !empty($s['subtitle']) || !empty($s['cta'])): ?>
                <div class="absolute inset-0 -z-10 bg-gradient-to-t from-black/70 via-black/15 to-transparent sm:bg-gradient-to-r sm:from-black/65 sm:via-black/20"></div>
                <div class="absolute inset-x-0 bottom-0 p-6 sm:top-0 sm:flex sm:max-w-xl sm:flex-col sm:p-12 <?= !empty($s['kicker']) ? 'sm:justify-center' : 'sm:justify-end' ?>">
                  <?php if (!empty($s['kicker'])): ?><p class="text-[11px] font-semibold tracking-[0.32em] text-white/80 uppercase"><?= e($s['kicker']) ?></p><?php endif; ?>
                  <?php if (!empty($s['title'])): ?><h2 class="font-display text-[2.2rem] leading-[1.02] font-extrabold tracking-tight <?= !empty($s['kicker']) ? 'mt-3 uppercase sm:text-5xl' : 'sm:text-6xl' ?>"><?= e($s['title']) ?></h2><?php endif; ?>
                  <?php if (!empty($s['subtitle'])): ?><p class="<?= !empty($s['kicker']) ? 'mt-2 font-display text-[1.15rem] font-extrabold tracking-[0.04em] text-white uppercase sm:text-3xl' : 'mt-3 max-w-md text-[15px] text-white/85' ?>"><?= e($s['subtitle']) ?></p><?php endif; ?>
                  <?php if (!empty($s['cta'])): ?><span class="mt-6 inline-flex w-max items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3"><?= e($s['cta']) ?> <?= ashwa_icon('arrow-right', 'size-4') ?></span><?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          </a>
        </div>
        <?php endforeach; ?>
      </div>
      <?php if (count($slides) > 1): ?>
        <button type="button" data-carousel-prev aria-label="Previous slide" class="absolute top-1/2 left-4 z-10 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-black opacity-0 shadow-lg transition group-hover:opacity-100 sm:grid"><?= ashwa_icon('chevron-left', 'size-5') ?></button>
        <button type="button" data-carousel-next aria-label="Next slide" class="absolute top-1/2 right-4 z-10 hidden size-11 -translate-y-1/2 place-items-center rounded-full bg-white/90 text-black opacity-0 shadow-lg transition group-hover:opacity-100 sm:grid"><?= ashwa_icon('chevron-right', 'size-5') ?></button>
        <div class="absolute inset-x-0 bottom-3 z-10 flex justify-center gap-1.5 sm:bottom-5" data-dots></div>
      <?php endif; ?>
    </div>
    <?php
};
$carouselInterval = (int)($store['storefront']['interval'] ?? 5);
$mq = $store['storefront']['marquee'] ?? ['on' => true, 'items' => []];
$mqItems = [];
foreach ((array)($mq['items'] ?? []) as $line) {
    $line = trim((string)$line);
    if ($line !== '') $mqItems[] = $line;
}
if (!$mqItems) $mqItems = ashwa_default_marquee_items();
$mqOn = !isset($mq['on']) || !empty($mq['on']);
$ashwa_offer_marquee = static function () use ($mqOn, $mqItems): void {
    if (!$mqOn || !$mqItems) return;
    ?>
<div class="ashwa-marquee" aria-label="Store offers">
  <div class="ashwa-marquee-track">
    <?php foreach (array_merge($mqItems, $mqItems) as $line): ?>
      <span class="ashwa-marquee-item"><?= e($line) ?></span>
    <?php endforeach; ?>
  </div>
</div>
    <?php
};
?>
<section class="ashwa-home-hero">
  <?php if ($banners): ?>
    <?php $ashwa_hero_carousel($banners, 'sm:aspect-[21/9]', $carouselInterval); ?>
    <?php $ashwa_offer_marquee(); ?>
    <?php if ($showRail): ?>
    <div class="mx-auto mt-4 hidden max-w-7xl grid-cols-2 gap-4 px-6 lg:grid">
      <a href="<?= e(ashwa_url('p/' . $spot['slug'])) ?>" class="ashwa-home-promo group relative isolate block overflow-hidden rounded-3xl bg-foreground/[.05] text-white">
        <img src="<?= e($spotImg) ?>" alt="<?= e($spot['name']) ?>" class="absolute inset-0 -z-10 size-full object-cover transition duration-700 group-hover:scale-105">
        <span class="absolute inset-0 -z-10 bg-gradient-to-t from-black/75 via-black/10 to-transparent"></span>
        <span class="absolute top-4 left-4 rounded-pill bg-white/90 px-2.5 py-1 text-[10px] font-bold tracking-[2px] text-black"><?= !empty($spot['featured']) ? 'BESTSELLER' : 'SPOTLIGHT' ?></span>
        <?php if ($offOf($spot) > 0): ?><span class="absolute top-4 right-4 rounded-md bg-[#ff3f6c] px-2 py-0.5 text-[11px] font-bold"><?= $offOf($spot) ?>% OFF</span><?php endif; ?>
        <span class="absolute inset-x-0 bottom-0 p-4">
          <span class="line-clamp-2 text-[15px] leading-snug font-semibold"><?= e($spot['name']) ?></span>
          <span class="mt-1 flex items-baseline gap-2 text-[15px]"><b><?= e(ashwa_rupee($spot['price'])) ?></b><?php if ($spot['compare_price'] && (float)$spot['compare_price'] > (float)$spot['price']): ?><span class="text-xs text-white/60 line-through"><?= e(ashwa_rupee($spot['compare_price'])) ?></span><?php endif; ?></span>
        </span>
      </a>
      <a href="<?= e($railSecond['href']) ?>" class="ashwa-home-promo group relative isolate flex flex-col justify-end overflow-hidden rounded-3xl bg-[#0b0d12] p-5 text-white">
        <span class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_90%_0%,rgba(255,63,108,.4),transparent_60%),radial-gradient(ellipse_at_0%_100%,rgba(212,160,23,.3),transparent_60%)]"></span>
        <?php if (!empty($railSecond['img'])): ?><img src="<?= e($railSecond['img']) ?>" alt="" class="absolute -top-4 -right-6 -z-10 h-[78%] rotate-6 rounded-2xl object-cover opacity-60 shadow-2xl transition duration-700 group-hover:rotate-3"><?php endif; ?>
        <span class="text-[10px] font-bold tracking-[3px] text-white/60"><?= e($railSecond['eyebrow']) ?></span>
        <span class="mt-1 font-display text-[1.75rem] leading-[1.05] font-extrabold tracking-tight"><?= e($railSecond['title']) ?></span>
        <span class="mt-1 text-[12.5px] text-white/70"><?= e($railSecond['sub']) ?></span>
        <span class="mt-3 inline-flex w-fit items-center gap-1.5 text-[12px] font-bold tracking-wide uppercase transition group-hover:gap-2.5"><?= e($railSecond['cta']) ?> <?= ashwa_icon('arrow-right', 'size-3.5') ?></span>
      </a>
    </div>
    <?php endif; ?>
    <script src="<?= e(ashwa_asset('js/carousel.js')) ?>" defer></script>
  <?php else: ?>
    <div class="ashwa-hero-frame relative isolate flex aspect-[4/5] items-end overflow-hidden bg-[#0b0d12] text-white sm:aspect-[21/9]">
      <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_80%_10%,rgba(212,160,23,.28),transparent_55%),radial-gradient(ellipse_at_10%_90%,rgba(59,130,246,.25),transparent_55%)]"></div>
      <div class="flex w-full items-end p-6 sm:p-12">
        <div class="max-w-xl">
          <?php if ($maxOff >= 10): ?><span class="inline-flex items-center gap-1.5 rounded-pill bg-[#ff3f6c] px-3 py-1 text-[11px] font-bold tracking-[2px] text-white"><?= ashwa_icon('sparkles', 'size-3.5') ?> UP TO <?= $maxOff ?>% OFF</span>
          <?php else: ?><p class="text-[11px] font-semibold tracking-[5px] text-white/70">NEW SEASON</p><?php endif; ?>
          <h1 class="mt-3 font-display text-[2.4rem] leading-[1.02] font-extrabold tracking-tight sm:text-6xl"><?= e($store['name']) ?></h1>
          <?php if ($store['tagline']): ?><p class="mt-3 max-w-md text-[15px] text-white/80"><?= e($store['tagline']) ?></p><?php endif; ?>
          <div class="mt-7 flex flex-wrap items-center gap-3">
            <a href="<?= e(ashwa_url('shop')) ?>" class="inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition hover:gap-3">Shop the collection <?= ashwa_icon('arrow-right', 'size-4') ?></a>
          </div>
        </div>
      </div>
    </div>
    <?php $ashwa_offer_marquee(); ?>
  <?php endif; ?>
</section>

<?php if ($highlights): ?>
<section class="mx-auto max-w-7xl px-3 sm:px-6">
  <div class="mt-4 grid grid-cols-2 gap-2 sm:mt-6 sm:gap-3 <?= count($highlights) === 4 ? 'lg:grid-cols-4' : (count($highlights) === 3 ? 'lg:grid-cols-3' : 'lg:grid-cols-2') ?>">
    <?php
    $hlIcon = static function (string $icon): string {
        $map = [
            'truck' => 'truck', 'shield' => 'shield-check', 'rotate' => 'rotate-ccw',
            'message' => 'message-circle', 'gift' => 'gift', 'star' => 'star',
            'sparkles' => 'sparkles', 'leaf' => 'leaf', 'badge' => 'badge-check',
            'clock' => 'clock', 'package' => 'package', 'heart' => 'heart', 'wallet' => 'wallet',
        ];
        return $map[$icon] ?? 'badge-check';
    };
    foreach (array_slice($highlights, 0, 4) as $h): ?>
      <div class="flex items-center gap-3 rounded-2xl border border-border px-3 py-3 sm:px-4 sm:py-4">
        <span class="grid size-9 shrink-0 place-items-center rounded-full bg-foreground/[.05]"><?= ashwa_icon($hlIcon((string)($h['icon'] ?? 'badge')), 'size-[18px] text-foreground/75') ?></span>
        <span class="min-w-0"><span class="block text-[12.5px] leading-tight font-semibold sm:text-[13.5px]"><?= e($h['title']) ?></span><?php if (!empty($h['sub'])): ?><span class="mt-0.5 block text-[11px] leading-tight text-muted sm:text-[12px]"><?= e($h['sub']) ?></span><?php endif; ?></span>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php
$portraits = [];
foreach ($products as $p) {
    $imgs = ashwa_image_keys($p['images'] ?? '[]');
    if (!$imgs || !preg_match('/\.(jpe?g|png|webp|gif)(\?|$)/i', (string)$imgs[0])) continue;
    $portraits[] = ['href' => ashwa_url('p/' . $p['slug']), 'name' => $p['name'], 'url' => ashwa_media_url($imgs[0])];
    if (count($portraits) >= 5) break;
}
?>
<?php if (count($portraits) >= 3): ?>
<section class="mx-auto mt-8 max-w-7xl px-3 sm:mt-10 sm:px-6">
  <div class="mb-4 flex items-end justify-between">
    <div>
      <p class="text-[11px] font-bold tracking-[4px] text-muted">THE EDIT</p>
      <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Shop the look</h2>
    </div>
    <a href="<?= e(ashwa_url('shop')) ?>" class="text-[13px] font-semibold text-muted hover:text-foreground">See all</a>
  </div>
  <div class="ashwa-portrait-row">
    <?php foreach ($portraits as $ph): ?>
      <a href="<?= e($ph['href']) ?>" class="ashwa-portrait">
        <img src="<?= e($ph['url']) ?>" alt="<?= e($ph['name']) ?>" loading="lazy">
        <span><?= e($ph['name']) ?></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($catTiles): ?>
<section class="mx-auto mt-12 max-w-7xl sm:mt-16 sm:px-6">
  <div class="flex items-end justify-between px-3 sm:px-0">
    <div><p class="text-[11px] font-bold tracking-[4px] text-muted">EXPLORE</p><h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Shop by category</h2></div>
    <a href="<?= e(ashwa_url('shop')) ?>" class="text-[13px] font-semibold text-muted hover:text-foreground">See all</a>
  </div>
  <?php /* Same column rhythm as product cards — don't stretch 1–2 tiles across half the row. */ ?>
  <div class="mt-5 flex snap-x scroll-px-3 gap-3 overflow-x-auto px-3 pb-1 [scrollbar-width:none] sm:grid sm:grid-cols-4 sm:gap-x-5 sm:gap-y-5 sm:overflow-visible sm:px-0 lg:grid-cols-5">
    <?php foreach ($catTiles as $c): ?>
      <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" class="group relative block aspect-[3/4] w-[44vw] shrink-0 snap-start overflow-hidden rounded-xl bg-foreground/[.05] sm:w-auto sm:rounded-2xl">
        <?php if ($c['img']): ?><img src="<?= e($c['img']) ?>" alt="" class="absolute inset-0 size-full object-cover transition duration-700 group-hover:scale-105" loading="lazy"><?php else: ?><span class="absolute inset-0 grid place-items-center font-display text-4xl font-extrabold text-foreground/10 sm:text-5xl"><?= e(mb_substr($c['name'], 0, 1)) ?></span><?php endif; ?>
        <span class="absolute inset-0 bg-gradient-to-t from-black/70 via-black/0 to-transparent"></span>
        <span class="absolute inset-x-0 bottom-0 p-3 text-white sm:p-3.5">
          <span class="block font-display text-[14px] leading-tight font-bold sm:text-[15px]"><?= e($c['name']) ?></span>
          <span class="mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold text-white/75 transition group-hover:gap-2"><?= $c['n'] ? $c['n'] . ' styles · ' : '' ?>Shop now <?= ashwa_icon('arrow-right', 'size-3') ?></span>
        </span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($maxOff >= 10): ?>
<section class="mx-auto mt-12 max-w-7xl px-3 sm:mt-16 sm:px-6">
  <a href="<?= e(ashwa_url('shop?sort=off')) ?>" class="group relative isolate flex flex-col gap-6 overflow-hidden rounded-3xl bg-[#0b0d12] p-7 text-white sm:flex-row sm:items-center sm:justify-between sm:p-10">
    <span class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_90%_0%,rgba(255,63,108,.35),transparent_55%),radial-gradient(ellipse_at_0%_100%,rgba(212,160,23,.28),transparent_55%)]"></span>
    <div>
      <p class="text-[11px] font-bold tracking-[4px] text-white/60">LIMITED OFFER</p>
      <h2 class="mt-2 font-display text-3xl leading-tight font-extrabold tracking-tight sm:text-5xl">Up to <?= $maxOff ?>% off</h2>
      <p class="mt-2 text-[14.5px] text-white/75">On selected styles — while stock lasts.</p>
      <span class="mt-6 inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3">Shop offers <?= ashwa_icon('arrow-right', 'size-4') ?></span>
    </div>
    <?php if ($saleItems): ?>
    <div class="flex gap-3">
      <?php foreach ($saleItems as $p):
        $img = ashwa_media_url(ashwa_image_keys($p['images'] ?? '[]')[0] ?? null);
      ?>
        <span class="relative block aspect-[3/4] w-24 overflow-hidden rounded-xl bg-white/10 sm:w-32">
          <?php if ($img): ?><img src="<?= e($img) ?>" alt="" class="size-full object-cover"><?php endif; ?>
          <span class="absolute top-1.5 left-1.5 rounded-md bg-[#ff3f6c] px-1.5 py-0.5 text-[10px] font-bold"><?= $offOf($p) ?>% OFF</span>
        </span>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </a>
</section>
<?php endif; ?>

<?php if ($featured): ?>
<section class="mx-auto mt-12 max-w-7xl sm:mt-16 sm:px-6">
  <div class="flex items-end justify-between px-3 sm:px-0"><div><p class="text-[11px] font-bold tracking-[4px] text-muted">MOST LOVED</p><h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Bestsellers</h2></div><a href="<?= e(ashwa_url('shop')) ?>" class="text-[13px] font-semibold text-muted hover:text-foreground">View all</a></div>
  <div class="mt-5 flex snap-x scroll-px-3 gap-3 overflow-x-auto px-3 pb-2 [scrollbar-width:none] sm:grid sm:grid-cols-4 sm:gap-x-5 sm:gap-y-8 sm:overflow-visible sm:px-0 lg:grid-cols-5">
    <?php foreach (array_slice($featured, 0, 5) as $p): ?><div class="w-[44vw] shrink-0 snap-start sm:w-auto"><?php $card($p); ?></div><?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="mx-auto mt-12 max-w-7xl px-3 sm:mt-16 sm:px-6">
  <div class="flex items-end justify-between"><div><p class="text-[11px] font-bold tracking-[4px] text-muted"><?= $small ? 'THE EDIT' : 'JUST IN' ?></p><h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl"><?= $small ? 'Our collection' : 'New arrivals' ?></h2></div><a href="<?= e(ashwa_url('shop')) ?>" class="text-[13px] font-semibold text-muted hover:text-foreground">Shop all</a></div>
  <?php if (!$products): ?>
    <p class="mt-6 rounded-2xl border border-dashed border-border p-12 text-center text-muted">New products are coming soon — seed demo from seller dashboard.</p>
  <?php else: ?>
    <div class="mt-5 grid grid-cols-2 gap-x-3 gap-y-7 sm:grid-cols-3 sm:gap-x-5 lg:grid-cols-4">
      <?php foreach ($latest as $p) $card($p); ?>
      <a href="<?= e(ashwa_url('shop')) ?>" class="group relative isolate flex aspect-[3/4] flex-col justify-end overflow-hidden rounded-xl bg-[#0b0d12] p-4 text-white sm:rounded-2xl sm:p-6">
        <span class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_80%_0%,rgba(212,160,23,.32),transparent_55%),radial-gradient(ellipse_at_0%_100%,rgba(59,130,246,.22),transparent_55%)]"></span>
        <span class="text-[10px] font-bold tracking-[4px] text-white/55"><?= count($products) ?> STYLES</span>
        <span class="mt-2 font-display text-xl leading-tight font-extrabold sm:text-2xl">Explore the full collection</span>
        <span class="mt-4 inline-flex w-fit items-center gap-2 rounded-pill bg-white px-4 py-2 text-[12px] font-bold tracking-wide text-black uppercase transition group-hover:gap-3">Shop all <?= ashwa_icon('arrow-right', 'size-3.5') ?></span>
      </a>
    </div>
  <?php endif; ?>
</section>

<section class="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
  <div class="text-center"><p class="text-[11px] font-bold tracking-[4px] text-muted">SIMPLE &amp; SAFE</p><h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">How to order</h2></div>
  <ol class="mt-7 grid gap-3 sm:grid-cols-3 sm:gap-5">
    <?php
    $steps = [
      ['shopping-bag', 'Pick your style', count($products) ? 'Browse ' . count($products) . ' styles and add what you love to your bag.' : 'Browse the collection and add what you love to your bag.'],
      ['wallet', 'Pay your way', $payWays ? implode(' · ', $payWays) . ' — checkout is secure.' : 'Quick and secure checkout.'],
      ['truck', 'Delivered to you', !empty($ship['freeAbove']) ? 'Packed with care. Free delivery on orders above ' . ashwa_rupee($ship['freeAbove']) . '.' : 'Packed with care and shipped to your door.'],
    ];
    foreach ($steps as $i => [$icon, $t, $d]): ?>
      <li class="relative flex gap-4 rounded-2xl border border-border p-5 sm:flex-col sm:gap-0 sm:p-6">
        <span class="absolute top-5 right-5 font-display text-4xl leading-none font-extrabold text-foreground/[.07] sm:top-6 sm:right-6 sm:text-5xl">0<?= $i + 1 ?></span>
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-foreground/[.05]"><?= ashwa_icon($icon, 'size-5 text-foreground/80') ?></span>
        <span class="min-w-0 sm:mt-5"><span class="block text-[15px] font-bold"><?= e($t) ?></span><span class="mt-1 block text-[13.5px] leading-relaxed text-muted"><?= e($d) ?></span></span>
      </li>
    <?php endforeach; ?>
  </ol>
</section>

<?php if ($reviews):
  $reviews = array_values($reviews);
  $nRev = count($reviews);
  $avgRating = $nRev ? array_sum(array_map(fn($t) => (float)($t['rating'] ?? 5), $reviews)) / $nRev : 0;
  $rows = $nRev >= 2
    ? [array_slice($reviews, 0, (int)ceil($nRev / 2)), array_slice($reviews, (int)ceil($nRev / 2))]
    : [$reviews];
  $fillRow = static function (array $row): array {
      $out = $row;
      while (count($out) < 8) $out = array_merge($out, $row);
      return $out;
  };
  $starRow = static function (float $n, string $size = 'size-3.5'): string {
      $html = '<span class="flex gap-0.5">';
      for ($k = 1; $k <= 5; $k++) {
          $on = $k <= (int)round($n);
          $html .= ashwa_icon('star', $size . ($on ? ' fill-amber-400 text-amber-400' : ' text-foreground/15'));
      }
      return $html . '</span>';
  };
?>
<section class="mt-16 sm:mt-24">
  <div class="mx-auto max-w-7xl px-3 text-center sm:px-6">
    <p class="text-[11px] font-bold tracking-[4px] text-muted">LOVED BY CUSTOMERS</p>
    <h2 class="mt-2 font-display text-2xl font-extrabold tracking-tight sm:text-4xl">What our shoppers say</h2>
    <div class="mt-4 inline-flex items-center gap-3 rounded-pill border border-border bg-card px-4 py-2">
      <span class="font-display text-xl font-extrabold"><?= e(number_format($avgRating, 1)) ?></span>
      <?= $starRow($avgRating, 'size-4') ?>
      <span class="text-xs text-muted">from <?= $nRev ?> review<?= $nRev === 1 ? '' : 's' ?></span>
    </div>
  </div>
  <div class="mt-8 space-y-4 [mask-image:linear-gradient(to_right,transparent,black_6%,black_94%,transparent)]">
    <?php foreach ($rows as $ri => $row):
      $items = $fillRow($row);
      $dup = array_merge($items, $items);
    ?>
      <div data-testimonial-row<?= $ri === 1 ? ' data-reverse="1"' : '' ?> class="flex cursor-grab gap-4 overflow-x-auto overscroll-x-contain px-1 select-none [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        <?php foreach ($dup as $di => $t):
          $parts = preg_split('/\s+/', trim((string)($t['name'] ?? ''))) ?: [];
          $ini = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($parts, 0, 2)))) ?: '?';
        ?>
          <figure class="relative flex w-[290px] shrink-0 flex-col rounded-3xl border border-border bg-card p-6 sm:w-[360px]">
            <?= ashwa_icon('quote', 'absolute top-5 right-5 size-8 text-foreground/[.07]') ?>
            <?= $starRow((float)($t['rating'] ?? 5)) ?>
            <blockquote class="mt-4 line-clamp-5 flex-1 text-[14.5px] leading-relaxed text-foreground/85">&ldquo;<?= e($t['text'] ?? '') ?>&rdquo;</blockquote>
            <figcaption class="mt-5 flex items-center gap-3">
              <span class="grid size-10 shrink-0 place-items-center rounded-full bg-foreground text-[12px] font-bold text-background"><?= e($ini) ?></span>
              <span class="min-w-0"><span class="block truncate text-sm font-semibold"><?= e($t['name'] ?? '') ?></span><?php if (!empty($t['place'])): ?><span class="block truncate text-xs text-muted"><?= e($t['place']) ?></span><?php endif; ?></span>
            </figcaption>
          </figure>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<script src="<?= e(ashwa_asset('js/testimonials-marquee.js')) ?>" defer></script>
<?php endif; ?>

<?php if (($store['storefront']['about']['home'] ?? true) !== false && ($aboutHomeHeading !== '' || $aboutHomeBody !== '' || $aboutImgs)): ?>
<section class="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
  <div class="grid items-center gap-10 md:grid-cols-2 md:gap-16">
    <div class="relative">
      <?php if ($aboutImgs): ?>
        <img src="<?= e($aboutImgs[0]) ?>" alt="<?= e($store['name']) ?>" class="aspect-[4/5] w-full rounded-3xl object-cover">
      <?php else: ?>
        <div class="relative isolate grid aspect-[4/5] place-items-center overflow-hidden rounded-3xl bg-[#0b0d12] text-white">
          <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_30%_10%,rgba(212,160,23,.3),transparent_55%),radial-gradient(ellipse_at_80%_90%,rgba(59,130,246,.22),transparent_55%)]"></div>
          <span class="font-display text-[10rem] leading-none font-extrabold text-white/90"><?= e(mb_substr($store['name'], 0, 1)) ?></span>
        </div>
      <?php endif; ?>
    </div>
    <div>
      <p class="text-[11px] font-bold tracking-[4px] text-muted">OUR STORY</p>
      <h2 class="mt-3 font-display text-3xl leading-[1.08] font-extrabold tracking-tight sm:text-5xl"><?= e($aboutHomeHeading) ?></h2>
      <?php if ($aboutHomeBody !== ''): ?><p class="mt-5 line-clamp-5 text-[16px] leading-relaxed text-foreground/75 sm:text-[17px]"><?= e($aboutHomeBody) ?></p><?php endif; ?>
      <div class="mt-8 flex flex-wrap items-center gap-5">
        <a href="<?= e(ashwa_url('about')) ?>" class="inline-flex items-center gap-2 rounded-pill bg-foreground px-6 py-3.5 text-[13px] font-bold tracking-wide text-background uppercase transition hover:gap-3">Our story <?= ashwa_icon('arrow-right', 'size-4') ?></a>
        <a href="<?= e(ashwa_url('contact')) ?>" class="text-[13px] font-bold tracking-wide text-muted uppercase transition hover:text-foreground">Contact</a>
        <span class="font-display text-lg italic text-muted">— Team <?= e($store['name']) ?></span>
      </div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($igUrl && count($igImgs) >= 3): ?>
<section class="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
  <div class="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
    <div>
      <p class="text-[11px] font-bold tracking-[4px] text-muted">STAY IN THE LOOP</p>
      <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Follow us on Instagram</h2>
      <p class="mt-1 text-[14px] text-muted">New drops, styling ideas and offers<?= $igHandle ? ' — <b class="text-foreground">@' . e($igHandle) . '</b>' : '' ?></p>
    </div>
    <a href="<?= e($igUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-pill bg-gradient-to-r from-[#f58529] via-[#dd2a7b] to-[#8134af] px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase transition hover:gap-3">Follow <?= ashwa_icon('arrow-right', 'size-4') ?></a>
  </div>
  <div class="mt-5 grid grid-cols-3 gap-1.5 sm:gap-3 <?= count($igImgs) >= 6 ? 'lg:grid-cols-6' : '' ?>">
    <?php foreach ($igImgs as $x): ?>
      <a href="<?= e($igUrl) ?>" target="_blank" rel="noopener" class="group relative block aspect-square overflow-hidden rounded-lg bg-foreground/[.05] sm:rounded-xl">
        <img src="<?= e($x['url']) ?>" alt="" loading="lazy" class="size-full object-cover transition duration-500 group-hover:scale-105">
        <span class="absolute inset-0 bg-black/0 transition group-hover:bg-black/25"></span>
      </a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<?php if ($waNum): ?>
<section class="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
  <div class="flex flex-col gap-5 rounded-3xl border border-[#25D366]/25 bg-[#25D366]/[.07] p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
    <div class="flex items-center gap-4">
      <span class="grid size-12 shrink-0 place-items-center rounded-full bg-[#25D366] text-white"><?= ashwa_icon('message-circle', 'size-6') ?></span>
      <span><span class="block font-display text-xl font-extrabold tracking-tight sm:text-2xl">Need help choosing?</span><span class="mt-0.5 block text-[14px] text-muted">Chat with <?= e($store['name']) ?> on WhatsApp — sizes, colours, delivery, anything.</span></span>
    </div>
    <a href="https://wa.me/<?= e($waNum) ?>?text=<?= rawurlencode('Hi ' . $store['name'] . ', I have a question.') ?>" target="_blank" rel="noopener" class="inline-flex w-max items-center gap-2 rounded-pill bg-[#25D366] px-6 py-3 text-[13px] font-bold tracking-wide text-white uppercase transition hover:gap-3">Chat on WhatsApp <?= ashwa_icon('arrow-right', 'size-4') ?></a>
  </div>
</section>
<?php endif; ?>
