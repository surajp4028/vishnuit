<?php
/**
 * Exact Vishnuit PDP: ProductGallery + StickyColumn + ProductBuy chrome
 * (catalog/p/[slug]/page.tsx, product-buy.tsx, sticky-column.tsx).
 */
$imgs = array_values(array_filter(array_map('ashwa_media_url', ashwa_image_keys($p['images'] ?? '[]'))));
$price = (float)$p['price'];
$compare = $p['compare_price'] !== null ? (float)$p['compare_price'] : null;
$off = ($compare && $compare > $price) ? (int)round((1 - $price / $compare) * 100) : 0;
$options = json_decode($p['options'] ?? '[]', true) ?: [];
$variants = json_decode($p['variants'] ?? '[]', true) ?: [];
$productType = (string)($p['product_type'] ?? '');
if (!in_array($productType, ashwa_product_types(), true)) {
    $productType = $options ? 'variable' : 'simple';
}
$affiliateUrl = trim((string)($p['affiliate_url'] ?? ''));
$isDigital = $productType === 'digital';
$digitalFiles = $isDigital ? ashwa_digital_files_for_product($p) : [];
$sizeChartUrl = ashwa_product_size_chart_url($p, $store ?? null);
$sizeGuideAnchor = null;
/** Keep the PDP product — the related-products loop below reuses `$p` for cards. */
$pdpProduct = $p;
$pdpStock = $p['stock'] ?? null;
$isColour = static fn(string $n): bool => (bool)preg_match('/colou?r|shade|tone/i', $n);
$productCats = ashwa_product_categories((int)$p['id']);
$catName = $productCats[0] ?? null;
$perks = array_values(array_filter($store['storefront']['highlights'] ?? [], fn($h) => !empty($h['on']) && !empty($h['title'])));
$perks = array_slice($perks, 0, 4);
$acc = 'group border-b border-border [&_summary::-webkit-details-marker]:hidden';
$sum = 'flex cursor-pointer list-none items-center justify-between py-5 text-[13px] font-extrabold tracking-[1.5px] uppercase';
$perkIcon = static function (string $icon): string {
    // Exact HIGHLIGHT_ICON_MAP keys → ashwa_icon names
    $map = [
        'truck' => 'truck', 'shield' => 'shield-check', 'rotate' => 'rotate-ccw',
        'message' => 'message-circle', 'gift' => 'gift', 'star' => 'star',
        'sparkles' => 'sparkles', 'leaf' => 'leaf', 'badge' => 'badge-check',
        'clock' => 'clock', 'package' => 'package', 'heart' => 'heart',
        'wallet' => 'wallet',
    ];
    return $map[$icon] ?? 'badge-check';
};
$videoUrl = ashwa_media_url($p['video'] ?? null);
$slides = [];
foreach ($imgs as $k => $src) {
    $slides[] = ['kind' => 'img', 'src' => $src, 'k' => $k];
}
if ($videoUrl) {
    array_splice($slides, min(1, count($slides)), 0, [['kind' => 'video', 'src' => $videoUrl]]);
}
$n = count($slides);
$badge = $off >= 10 ? $off . '% OFF' : null;
$related = ashwa_related_products($p, 8);
$waNum = preg_replace('/\D/', '', (string)(($store['storefront']['wa']['number'] ?? '') ?: ($store['contact']['whatsapp'] ?? '')));

$ashwa_product_video = static function (string $src, string $class, bool $auto = true): string {
    return '<div data-product-video data-autoplay="' . ($auto ? '1' : '0') . '" data-playing="' . ($auto ? '1' : '0') . '" data-muted="1" class="group relative overflow-hidden bg-black ' . e($class) . '">'
        . '<video src="' . e($src) . '" muted loop playsinline' . ($auto ? ' autoplay' : '') . ' preload="metadata" class="size-full cursor-pointer object-cover"></video>'
        . '<button type="button" data-pv-play aria-label="Play video" class="absolute inset-0 m-auto grid size-12 place-items-center rounded-full bg-black/55 text-white backdrop-blur' . ($auto ? ' hidden' : '') . '">' . ashwa_icon('play', 'ml-0.5 size-5 fill-current') . '</button>'
        . '<div class="absolute right-2.5 bottom-3.5 flex gap-1.5">'
        . '<button type="button" data-pv-toggle aria-label="Pause" class="grid size-8 place-items-center rounded-full bg-black/55 text-white backdrop-blur transition hover:bg-black/75">' . ashwa_icon('pause', 'size-3 fill-current') . '</button>'
        . '<button type="button" data-pv-mute aria-label="Sound on" class="grid size-8 place-items-center rounded-full bg-black/55 text-white backdrop-blur transition hover:bg-black/75">' . ashwa_icon('volume-x', 'size-3.5') . '</button></div>'
        . '<div class="absolute inset-x-0 bottom-0 h-1 bg-white/20"><div data-pv-bar class="h-full bg-white transition-[width] duration-200" style="width:0%"></div></div></div>';
};
?>
<section class="mx-auto max-w-7xl pt-0 sm:px-6 md:pt-8">
  <nav class="hidden pb-5 text-xs text-muted md:block">
    <a href="<?= e(ashwa_url()) ?>" class="hover:text-foreground">Home</a> /
    <a href="<?= e(ashwa_url('shop')) ?>" class="hover:text-foreground">Shop</a>
    <?php if ($productCats): ?>
      /
      <?php foreach ($productCats as $i => $pc): ?>
        <?php if ($i > 0): ?><span class="text-muted/50"> · </span><?php endif; ?>
        <a href="<?= e(ashwa_url('shop?c=' . urlencode($pc['slug']))) ?>" class="hover:text-foreground"><?= e($pc['name']) ?></a>
      <?php endforeach; ?>
    <?php endif; ?>
    / <span class="text-foreground"><?= e($p['name']) ?></span>
  </nav>
  <?php if (count($productCats) > 1): ?>
    <div class="mb-4 flex flex-wrap gap-2 px-4 sm:px-0 md:hidden">
      <?php foreach ($productCats as $pc): ?>
        <a href="<?= e(ashwa_url('shop?c=' . urlencode($pc['slug']))) ?>" class="rounded-full border border-border px-3 py-1 text-[11px] font-semibold text-muted"><?= e($pc['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <div class="grid gap-6 md:grid-cols-[1.35fr_1fr] md:gap-10 lg:gap-14">
    <?php /* StickyColumn — gallery */ ?>
    <div data-sticky-column data-sticky-offset="128" class="md:sticky md:self-start">
      <div>
        <?php if (!$slides): ?>
          <div class="aspect-[4/5] bg-foreground/[.04] sm:rounded-3xl"></div>
        <?php else: ?>
        <?php /* phone: swipe */ ?>
        <div class="relative px-3 pt-2 md:hidden">
          <div data-pdp-mobile-track class="flex aspect-[4/5] snap-x snap-mandatory overflow-x-auto rounded-2xl bg-foreground/[.04] [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
            <?php foreach ($slides as $sl): ?>
              <?php if ($sl['kind'] === 'video'): ?>
                <?= $ashwa_product_video($sl['src'], 'size-full shrink-0 snap-center') ?>
              <?php else: ?>
                <img src="<?= e($sl['src']) ?>" alt="<?= ($sl['k'] ?? 0) === 0 ? e($p['name']) : '' ?>" class="size-full shrink-0 snap-center object-cover" data-pdp-mobile-img>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
          <?php if ($badge): ?><span class="pointer-events-none absolute top-5 left-6 rounded-md bg-[#ff3f6c] px-2.5 py-1 text-[11px] font-extrabold tracking-wider text-white"><?= e($badge) ?></span><?php endif; ?>
          <?php if ($n > 1): ?>
            <span class="pointer-events-none absolute top-5 right-6 rounded-pill bg-black/60 px-2.5 py-1 text-[11px] font-bold text-white backdrop-blur" data-pdp-mobile-count>1 / <?= $n ?></span>
            <div class="pointer-events-none absolute inset-x-3 bottom-3 flex justify-center gap-1.5" data-pdp-mobile-dots>
              <?php for ($k = 0; $k < $n; $k++): ?>
                <span class="h-1.5 rounded-full bg-white shadow transition-all <?= $k === 0 ? 'w-5' : 'w-1.5 opacity-60' ?>"></span>
              <?php endfor; ?>
            </div>
          <?php endif; ?>
        </div>

        <?php /* desktop: 2-up grid */ ?>
        <div class="relative hidden gap-2.5 md:grid <?= $n > 1 ? 'grid-cols-2' : 'grid-cols-1' ?>">
          <?php foreach ($slides as $x => $sl):
            $wide = $n > 1 && ($n % 2 === 1) && $x === $n - 1;
            $cls = $wide ? 'col-span-2 aspect-[16/10]' : 'aspect-[3/4]';
          ?>
            <?php if ($sl['kind'] === 'video'): ?>
              <?= $ashwa_product_video($sl['src'], 'rounded-2xl ' . $cls) ?>
            <?php else: ?>
              <div class="group overflow-hidden rounded-2xl bg-foreground/[.04] <?= e($cls) ?>">
                <img src="<?= e($sl['src']) ?>" alt="<?= ($sl['k'] ?? 0) === 0 ? e($p['name']) : '' ?>" loading="<?= $x > 1 ? 'lazy' : 'eager' ?>" class="size-full object-cover transition duration-500 group-hover:scale-105">
              </div>
            <?php endif; ?>
          <?php endforeach; ?>
          <?php if ($badge): ?><span class="pointer-events-none absolute top-4 left-4 rounded-md bg-[#ff3f6c] px-2.5 py-1 text-[11px] font-extrabold tracking-wider text-white"><?= e($badge) ?></span><?php endif; ?>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php /* StickyColumn — buy / details */ ?>
    <div data-sticky-column data-sticky-offset="128" class="md:sticky md:self-start px-4 md:px-0">
      <?php if ($catName): ?><a href="<?= e(ashwa_url('shop?c=' . urlencode($catName['slug']))) ?>" class="text-[11px] font-bold tracking-[3px] text-muted uppercase hover:text-foreground"><?= e($catName['name']) ?></a><?php endif; ?>
      <h1 class="mt-1.5 font-display text-[1.65rem] leading-tight font-extrabold tracking-tight sm:text-4xl"><?= e($p['name']) ?></h1>
      <p class="mt-1 text-sm text-muted">by <span class="font-semibold text-foreground"><?= e($store['name']) ?></span></p>

      <div class="mt-5 border-t border-border pt-5">
        <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
          <p class="font-display text-[1.75rem] font-extrabold tracking-tight" id="pd-price-val"><?= e(ashwa_rupee($price)) ?></p>
          <?php if ($off > 0): ?>
            <p class="text-base text-muted">MRP <span class="line-through" id="pd-compare"><?= e(ashwa_rupee($compare)) ?></span></p>
            <p class="text-base font-bold text-[#ff3f6c]" id="pd-off">(<?= $off ?>% OFF)</p>
          <?php endif; ?>
        </div>
        <p class="mt-0.5 text-xs font-medium text-emerald-600">Inclusive of all taxes</p>

        <?php if ($productType === 'affiliate' && $affiliateUrl !== ''): ?>
          <p class="mt-0.5 text-xs font-medium text-muted">Sold via partner link</p>
          <a href="<?= e($affiliateUrl) ?>" target="_blank" rel="noopener noreferrer" class="mt-7 flex items-center justify-center gap-2 rounded-2xl bg-foreground py-4 text-[13px] font-extrabold tracking-wide text-background uppercase transition active:scale-[.98]"><?= ashwa_icon('external-link', 'size-4') ?> Buy on partner site</a>
        <?php else: ?>
        <?php if (!$isDigital):
          foreach ($options as $oi => $o) {
              $vals = $o['values'] ?? [];
              if (!$vals) continue;
              $colour = $isColour((string)$o['name']);
              if (!$colour && preg_match('/size|fit|waist|bust/i', (string)$o['name'])) {
                  $sizeGuideAnchor = $oi;
                  break;
              }
              if ($sizeGuideAnchor === null && !$colour) {
                  $sizeGuideAnchor = $oi;
              }
          }
          if ($sizeGuideAnchor === null) {
              foreach ($options as $oi => $o) {
                  if (!empty($o['values'])) { $sizeGuideAnchor = $oi; break; }
              }
          }
          foreach ($options as $oi => $o):
          $vals = $o['values'] ?? [];
          if (!$vals) continue;
          $colour = $isColour((string)$o['name']);
          $showGuideHere = $sizeChartUrl && $sizeGuideAnchor === $oi;
        ?>
          <div class="mt-7 pd-opt" data-opt="<?= e($o['name']) ?>">
            <div class="flex items-center justify-between gap-3">
              <p class="text-[13px] font-bold tracking-[1.5px] uppercase"><?= $colour ? 'Colour' : 'Select ' . e($o['name']) ?></p>
              <div class="flex items-center gap-3">
                <?php if ($showGuideHere): ?>
                  <button type="button" data-size-guide-open class="text-xs font-bold text-foreground underline underline-offset-4">Size guide</button>
                <?php endif; ?>
                <p class="text-xs text-muted" data-sel-label></p>
              </div>
            </div>
            <?php if ($colour): ?>
              <div class="mt-3 flex flex-wrap gap-3">
                <?php foreach ($vals as $v):
                  $hex = ashwa_colour_hex((string)$v, is_array($o['swatches'] ?? null) ? $o['swatches'] : null);
                  $light = ashwa_colour_is_light($hex);
                ?>
                  <button type="button" class="pd-val group flex flex-col items-center gap-1.5" data-value="<?= e($v) ?>">
                    <span class="relative size-11 rounded-full ring-1 ring-transparent ring-offset-2 ring-offset-background transition group-hover:ring-foreground/30 <?= $light ? 'shadow-[inset_0_0_0_1px_rgba(0,0,0,.15)]' : '' ?>" style="background:<?= e($hex) ?>" data-swatch></span>
                    <span class="max-w-16 truncate text-[11px] font-semibold text-muted" data-lab><?= e($v) ?></span>
                  </button>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="mt-3 flex flex-wrap gap-2.5">
                <?php foreach ($vals as $v): ?>
                  <button type="button" class="pd-val relative flex h-12 min-w-12 items-center justify-center rounded-pill border border-border px-4 text-sm font-bold transition hover:border-foreground" data-value="<?= e($v) ?>"><?= e($v) ?></button>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        <?php endforeach; endif; ?>

        <?php if ($isDigital): ?>
          <div class="mt-7 rounded-2xl border border-border bg-foreground/[.03] px-4 py-3 text-sm">
            <p class="font-bold">Digital download</p>
            <p class="mt-1 text-xs text-muted">Instant file access after payment · quantity is always 1<?= $digitalFiles ? (' · ' . count($digitalFiles) . ' file' . (count($digitalFiles) === 1 ? '' : 's')) : '' ?>.</p>
          </div>
          <span class="hidden" id="pd-qty">1</span>
          <span class="hidden" id="pd-stock"></span>
        <?php else: ?>
        <div class="mt-7 flex items-center gap-4">
          <div class="flex items-center rounded-full border border-border">
            <button type="button" id="pd-qty-minus" aria-label="Less" class="grid size-11 place-items-center"><?= ashwa_icon('minus', 'size-4') ?></button>
            <span class="w-7 text-center font-bold" id="pd-qty">1</span>
            <button type="button" id="pd-qty-plus" aria-label="More" class="grid size-11 place-items-center"><?= ashwa_icon('plus', 'size-4') ?></button>
          </div>
          <span class="text-sm text-muted" id="pd-stock"></span>
        </div>
        <?php endif; ?>

        <div class="mt-6 grid grid-cols-2 gap-3">
          <button type="button" id="add-btn" class="flex items-center justify-center gap-2 rounded-2xl border-2 border-foreground py-4 text-[13px] font-extrabold tracking-wide uppercase transition active:scale-[.98]"><?= ashwa_icon('shopping-bag', 'size-4') ?> Add to bag</button>
          <button type="button" id="buy-btn" class="flex items-center justify-center gap-2 rounded-2xl bg-foreground py-4 text-[13px] font-extrabold tracking-wide text-background uppercase transition active:scale-[.98]"><?= ashwa_icon('zap', 'size-4') ?> Buy now</button>
        </div>
        <?php endif; ?>
        <?php if ($sizeChartUrl && $sizeGuideAnchor === null): ?>
          <button type="button" data-size-guide-open class="mt-5 text-xs font-bold text-foreground underline underline-offset-4">Size guide</button>
        <?php endif; ?>
        <?php
          $cu = ashwa_current_user();
          $wishOn = $cu && ($cu['role'] ?? '') === 'customer' && ashwa_is_wished((int)$cu['id'], (int)$p['id']);
        ?>
        <button type="button" data-wish-toggle data-product-id="<?= (int)$p['id'] ?>" data-on="<?= $wishOn ? '1' : '0' ?>" aria-pressed="<?= $wishOn ? 'true' : 'false' ?>" class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-2xl border px-4 py-3.5 text-[13px] font-bold transition <?= $wishOn ? 'border-foreground/20 bg-foreground/[.05] text-foreground' : 'border-border hover:border-foreground/30' ?>">
          <span data-wish-icon class="<?= $wishOn ? 'fill-current text-foreground' : '' ?>"><?= ashwa_icon('heart', 'size-4') ?></span>
          <span data-wish-label><?= $wishOn ? 'Saved' : 'Wishlist' ?></span>
        </button>
        <?php if ($waNum): ?>
          <a href="https://wa.me/<?= e($waNum) ?>?text=<?= rawurlencode('Hi ' . $store['name'] . ', I have a question about ' . $p['name']) ?>" target="_blank" rel="noopener" class="mt-3 flex w-full items-center justify-center gap-2 rounded-2xl border border-border py-3.5 text-[13px] font-bold text-[#25D366]"><?= ashwa_icon('message-circle', 'size-4') ?> Ask on WhatsApp</a>
        <?php endif; ?>
      </div>

      <?php if ($perks): ?>
        <div class="mt-7 grid grid-cols-2 gap-2">
          <?php foreach ($perks as $h): ?>
            <div class="flex items-center gap-2.5 rounded-2xl bg-foreground/[.035] px-3 py-3">
              <?= ashwa_icon($perkIcon((string)($h['icon'] ?? 'badge')), 'size-[18px] shrink-0 text-foreground/70') ?>
              <span class="min-w-0"><span class="block truncate text-[12.5px] font-bold"><?= e($h['title']) ?></span><?php if (!empty($h['sub'])): ?><span class="block truncate text-[11px] text-muted"><?= e($h['sub']) ?></span><?php endif; ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="mt-6 border-t border-border">
        <?php if ($p['description']): ?>
          <details open class="<?= e($acc) ?>">
            <summary class="<?= e($sum) ?>">Product details<?= ashwa_icon('chevron-down', 'size-4 transition group-open:rotate-180') ?></summary>
            <p class="pb-6 text-[15px] leading-relaxed whitespace-pre-line text-foreground/80"><?= e($p['description']) ?></p>
          </details>
        <?php endif; ?>
        <details class="<?= e($acc) ?>">
          <summary class="<?= e($sum) ?>">Delivery &amp; returns<?= ashwa_icon('chevron-down', 'size-4 transition group-open:rotate-180') ?></summary>
          <div class="space-y-2 pb-6 text-[15px] leading-relaxed text-foreground/80">
            <p><?= !empty($store['payments']['cod']) ? 'Cash on delivery available. ' : '' ?>Ships across India — you’ll get updates on your phone.</p>
          </div>
        </details>
        <div class="flex items-center gap-3 py-5">
          <span class="grid size-10 place-items-center rounded-full bg-foreground/5"><?= ashwa_icon('store', 'size-4') ?></span>
          <span class="flex-1 text-sm"><span class="block text-xs text-muted">Sold by</span><b><?= e($store['name']) ?></b></span>
          <a href="<?= e(ashwa_url('contact')) ?>" class="rounded-pill border border-border px-4 py-2 text-xs font-bold">Contact</a>
        </div>
      </div>
    </div>
  </div>
</section>

<?php
  $revCfg = ashwa_review_settings($store ?? null);
  $reviewData = !empty($revCfg['enabled']) ? ashwa_list_approved_reviews((int)$p['id']) : ['reviews' => [], 'avg' => 0, 'count' => 0];
  $reviewCan = ['ok' => false, 'why' => 'Log in to leave a review.', 'code' => 'login'];
  $cuRev = ashwa_current_user();
  $uidRev = ($cuRev && ($cuRev['role'] ?? '') === 'customer') ? (int)$cuRev['id'] : null;
  $phoneRev = $cuRev ? (preg_replace('/\D/', '', (string)($cuRev['phone'] ?? '')) ?: null) : null;
  $gateRev = ashwa_can_review_product((int)$p['id'], $uidRev, $phoneRev, $cuRev ? (string)($cuRev['email'] ?? '') : null, $revCfg);
  $reviewCan = !empty($gateRev['ok'])
      ? ['ok' => true, 'needs_guest' => !empty($gateRev['needs_guest'])]
      : ['ok' => false, 'why' => (string)($gateRev['why'] ?? ''), 'already' => !empty($gateRev['already']), 'code' => $gateRev['code'] ?? null];
  $starsHtml = static function (int $n): string {
      $h = '';
      for ($i = 1; $i <= 5; $i++) {
          $cls = $i <= $n ? 'text-amber-400 fill-amber-400' : 'text-border';
          $h .= '<span class="' . $cls . '">' . ashwa_icon('star', 'size-3.5') . '</span>';
      }
      return $h;
  };
?>
<?php if (!empty($revCfg['enabled'])): ?>
<section class="mx-auto max-w-7xl px-3 sm:px-6" data-review-wrap>
  <div class="mt-10 border-t border-border pt-8">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="font-display text-xl font-extrabold tracking-tight">Customer reviews</h2>
        <?php if ($reviewData['count'] > 0): ?>
          <p class="mt-1 flex items-center gap-2 text-sm text-muted">
            <span class="inline-flex items-center gap-0.5"><?= $starsHtml((int)round($reviewData['avg'])) ?></span>
            <span class="font-semibold text-foreground"><?= e((string)$reviewData['avg']) ?></span>
            <span>· <?= (int)$reviewData['count'] ?> review<?= $reviewData['count'] === 1 ? '' : 's' ?></span>
          </p>
        <?php else: ?>
          <p class="mt-1 text-sm text-muted">No reviews yet.</p>
        <?php endif; ?>
      </div>
      <?php if (!empty($reviewCan['ok'])): ?>
        <button type="button" data-review-open class="rounded-full border border-border px-4 py-2 text-xs font-bold">Write a review</button>
      <?php endif; ?>
    </div>

    <div data-review-done class="mt-4 hidden rounded-2xl border border-emerald-500/25 bg-emerald-500/[.06] px-4 py-3.5 text-sm font-semibold text-emerald-800">
      Review submitted — it’ll show here once the store approves it.
    </div>

    <?php if (empty($reviewCan['ok']) && !empty($reviewCan['why']) && empty($reviewCan['already'])): ?>
      <p class="mt-4 text-sm text-muted">
        <?php if (($reviewCan['code'] ?? '') === 'login' || str_contains((string)$reviewCan['why'], 'Log in')): ?>
          <a href="<?= e(ashwa_url('login') . '?next=' . rawurlencode(ashwa_web_path('p/' . $p['slug']))) ?>" class="font-semibold text-foreground underline underline-offset-4">Log in</a> to leave a review.
        <?php elseif (($reviewCan['code'] ?? '') === 'verified' || str_contains((string)$reviewCan['why'], 'verified')): ?>
          Only verified buyers can review.
        <?php else: ?>
          <?= e((string)$reviewCan['why']) ?>
        <?php endif; ?>
      </p>
    <?php endif; ?>

    <?php if (!empty($reviewCan['ok'])): ?>
      <form method="post" data-review-form data-product-id="<?= (int)$p['id'] ?>" class="mt-5 hidden space-y-3 rounded-2xl border border-border bg-foreground/[.02] p-4">
        <div class="flex items-start justify-between gap-3">
          <p class="text-sm font-bold">Your review</p>
          <button type="button" data-review-close class="text-xs font-semibold text-muted">Close</button>
        </div>
        <input type="hidden" name="rating" value="5">
        <div class="flex gap-1">
          <?php for ($i = 1; $i <= 5; $i++): ?>
            <button type="button" data-review-star="<?= $i ?>" class="p-0.5 text-amber-400 fill-amber-400"><?= ashwa_icon('star', 'size-7') ?></button>
          <?php endfor; ?>
        </div>
        <?php if (!empty($reviewCan['needs_guest'])): ?>
          <div class="grid gap-3 sm:grid-cols-2">
            <label class="block">
              <span class="mb-1.5 block text-[12px] font-semibold text-muted">Your name</span>
              <input name="guest_name" required maxlength="80" placeholder="Name" class="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40">
            </label>
            <label class="block">
              <span class="mb-1.5 block text-[12px] font-semibold text-muted">Email</span>
              <input type="email" name="guest_email" required maxlength="190" placeholder="you@email.com" class="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40">
            </label>
          </div>
        <?php endif; ?>
        <label class="block">
          <span class="mb-1.5 block text-[12px] font-semibold text-muted">Title <span class="font-normal">(optional)</span></span>
          <input name="title" maxlength="120" placeholder="Sum it up in a few words" class="w-full rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40">
        </label>
        <label class="block">
          <span class="mb-1.5 block text-[12px] font-semibold text-muted">Review</span>
          <textarea name="body" required rows="4" maxlength="2000" placeholder="Fit, fabric, quality — what stood out?" class="w-full resize-none rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-foreground/40"></textarea>
        </label>
        <label class="block">
          <span class="mb-1.5 block text-[12px] font-semibold text-muted">Photos and video <span class="font-normal">(optional)</span></span>
          <input type="file" data-review-media accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" multiple class="block w-full text-sm file:mr-3 file:rounded-full file:border-0 file:bg-foreground file:px-3 file:py-1.5 file:text-xs file:font-bold file:text-background">
          <span class="mt-1 block text-[11px] text-muted">Up to 4 photos and 1 video.</span>
        </label>
        <div data-review-media-preview class="flex flex-wrap gap-2"></div>
        <p data-review-err class="text-xs font-medium text-red-600"></p>
        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-full bg-foreground px-4 py-2.5 text-sm font-bold text-background">Submit review</button>
      </form>
    <?php endif; ?>

    <?php
      $reviewItems = $reviewData['reviews'];
      $reviewRows = count($reviewItems) > 3
        ? [array_values(array_filter($reviewItems, static fn($_, $i) => $i % 2 === 0, ARRAY_FILTER_USE_BOTH)), array_values(array_filter($reviewItems, static fn($_, $i) => $i % 2 === 1, ARRAY_FILTER_USE_BOTH))]
        : [$reviewItems];
    ?>
    <div class="mt-6 space-y-3" data-review-cards>
      <?php foreach ($reviewRows as $row): ?>
        <div class="flex gap-3 overflow-x-auto overscroll-x-contain pb-1 snap-x snap-mandatory [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
          <?php foreach ($row as $rv):
            $isVerified = !empty($rv['verified']) || !empty($rv['order_id']);
            $who = trim((string)($rv['customer_name'] ?: 'Customer'));
            $parts = preg_split('/\s+/', $who) ?: [];
            $ini = strtoupper(implode('', array_map(static fn($w) => mb_substr($w, 0, 1), array_slice($parts, 0, 2)))) ?: 'C';
            $long = mb_strlen((string)$rv['body']) > 140;
          ?>
            <figure class="relative flex w-[min(82vw,300px)] shrink-0 snap-start flex-col rounded-3xl border border-border bg-card p-5 sm:w-[320px]">
              <div class="flex items-center justify-between gap-2">
                <span class="inline-flex items-center gap-0.5"><?= $starsHtml((int)$rv['rating']) ?></span>
                <span class="text-[11px] text-muted"><?= e(date('d M Y', strtotime((string)$rv['created_at']))) ?></span>
              </div>
              <?php if (!empty($rv['title'])): ?><p class="mt-3 text-sm font-bold"><?= e($rv['title']) ?></p><?php endif; ?>
              <blockquote data-review-text class="mt-2 <?= $long ? 'line-clamp-4' : '' ?> text-[14px] leading-relaxed text-foreground/85"><?= e($rv['body']) ?></blockquote>
              <?php if ($long): ?><button type="button" data-review-more class="mt-1 self-start text-[11px] font-bold text-muted">Read more</button><?php endif; ?>
              <?php if (!empty($rv['media']) && is_array($rv['media'])): ?>
                <div class="mt-3 flex flex-wrap gap-2">
                  <?php foreach ($rv['media'] as $rm): ?>
                    <?php if (($rm['type'] ?? '') === 'video'): ?>
                      <video src="<?= e($rm['url']) ?>" controls playsinline preload="metadata" class="h-20 w-28 rounded-xl bg-black object-cover"></video>
                    <?php else: ?>
                      <a href="<?= e($rm['url']) ?>" target="_blank" rel="noopener"><img src="<?= e($rm['url']) ?>" alt="Review photo" class="size-16 rounded-xl object-cover"></a>
                    <?php endif; ?>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
              <figcaption class="mt-4 flex items-center gap-3">
                <span class="grid size-9 shrink-0 place-items-center rounded-full bg-foreground text-[11px] font-bold text-background"><?= e($ini) ?></span>
                <span class="min-w-0">
                  <span class="block truncate text-sm font-semibold"><?= e($who) ?></span>
                  <?php if (!empty($revCfg['verifiedBadge']) && $isVerified): ?>
                    <span class="text-[10px] font-bold text-emerald-700">Verified buyer</span>
                  <?php endif; ?>
                </span>
              </figcaption>
            </figure>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php
if (function_exists('ashwa_do_action')) {
    ashwa_do_action('ashwa_product_page_extra', $pdpProduct);
}
$htmlExtra = function_exists('ashwa_apply_filters')
    ? ashwa_apply_filters('ashwa_product_extra_html', '', $pdpProduct)
    : '';
if (is_string($htmlExtra) && $htmlExtra !== '') {
    echo $htmlExtra;
}
?>

<?php if ($related): ?>
<section class="mx-auto mt-16 max-w-7xl px-3 sm:mt-24 sm:px-6">
  <div class="flex items-end justify-between">
    <div><p class="text-[11px] font-bold tracking-[4px] text-muted">MORE TO LOVE</p><h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight sm:text-3xl">You may also like</h2></div>
    <a href="<?= e($catName ? ashwa_url('shop?c=' . urlencode($catName['slug'])) : ashwa_url('shop')) ?>" class="text-[13px] font-semibold text-muted hover:text-foreground">View all</a>
  </div>
  <div class="relative mt-6" data-related-carousel>
    <div data-related-track class="-mx-3 flex snap-x snap-mandatory scroll-px-3 gap-3 overflow-x-auto px-3 pb-2 [scrollbar-width:none] sm:-mx-0 sm:scroll-px-0 sm:gap-5 sm:px-0 [&::-webkit-scrollbar]:hidden">
      <?php foreach ($related as $p) { ?>
        <div class="w-[calc((100%-0.75rem)/2)] shrink-0 snap-start sm:w-[calc((100%-2.5rem)/3)] lg:w-[calc((100%-3.75rem)/4)]">
          <?php require ASHWA_ROOT . '/templates/partials/product-card.php'; ?>
        </div>
      <?php }
      $p = $pdpProduct; // restore PDP product after card loop
      ?>
    </div>
    <button type="button" data-related-prev aria-label="Previous" class="absolute top-[38%] -left-5 z-10 hidden size-11 -translate-y-1/2 place-items-center rounded-full border border-border bg-background/95 shadow-lg backdrop-blur transition hover:scale-105 disabled:pointer-events-none disabled:opacity-0 sm:grid"><?= ashwa_icon('chevron-left', 'size-5') ?></button>
    <button type="button" data-related-next aria-label="Next" class="absolute top-[38%] -right-5 z-10 hidden size-11 -translate-y-1/2 place-items-center rounded-full border border-border bg-background/95 shadow-lg backdrop-blur transition hover:scale-105 disabled:pointer-events-none disabled:opacity-0 sm:grid"><?= ashwa_icon('chevron-right', 'size-5') ?></button>
  </div>
</section>
<script>
(function(){
  var root = document.querySelector('[data-related-carousel]');
  if (!root) return;
  var track = root.querySelector('[data-related-track]');
  var prev = root.querySelector('[data-related-prev]');
  var next = root.querySelector('[data-related-next]');
  if (!track || !prev || !next) return;
  function edge(){
    var start = track.scrollLeft < 8;
    var end = track.scrollLeft + track.clientWidth >= track.scrollWidth - 8;
    prev.disabled = start;
    next.disabled = end;
  }
  prev.addEventListener('click', function(){ track.scrollBy({ left: -track.clientWidth * 0.9, behavior: 'smooth' }); });
  next.addEventListener('click', function(){ track.scrollBy({ left: track.clientWidth * 0.9, behavior: 'smooth' }); });
  track.addEventListener('scroll', edge, { passive: true });
  window.addEventListener('resize', edge);
  edge();
})();
</script>
<?php endif; ?>

<script src="<?= e(ashwa_asset('js/sticky-column.js')) ?>" defer></script>
<script>
(function(){
  const basePrice = <?= json_encode($price) ?>;
  const options = <?= json_encode(array_values($options), JSON_UNESCAPED_UNICODE) ?>;
  const variants = <?= json_encode(array_values($variants), JSON_UNESCAPED_UNICODE) ?>;
  const firstImg = <?= json_encode($imgs[0] ?? null) ?>;
  const cartUrl = <?= json_encode(ashwa_web_path('cart')) ?>;
  const sel = {};
  let qty = 1;
  const rupee = (n) => {
    try { return new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 }).format(n); }
    catch { return '₹' + Math.round(n); }
  };
  function keyOf(){
    if (!options.length) return null;
    return options.map(o => o.name + ':' + (sel[o.name] || '')).join(' / ');
  }
  function currentVariant(){
    const k = keyOf();
    if (!k || !variants.length) return null;
    return variants.find(v => v.key === k) || null;
  }
  function paint(){
    const v = currentVariant();
    const price = (v && v.price != null) ? Number(v.price) : basePrice;
    document.getElementById('pd-price-val').textContent = rupee(price);
    const stockEl = document.getElementById('pd-stock');
    if (v && v.stock != null) stockEl.textContent = v.stock > 0 ? (v.stock + ' in stock') : 'Sold out';
    else stockEl.textContent = <?= json_encode($pdpStock !== null ? ((int)$pdpStock > 0 ? (int)$pdpStock . ' in stock' : 'Sold out') : '') ?>;
    document.querySelectorAll('.pd-opt').forEach(box => {
      const name = box.getAttribute('data-opt');
      const lab = box.querySelector('[data-sel-label]');
      if (lab) lab.textContent = sel[name] ? 'Selected: ' + sel[name] : '';
      box.querySelectorAll('.pd-val').forEach(btn => {
        const on = btn.getAttribute('data-value') === sel[name];
        btn.classList.toggle('border-[#ff3f6c]', on);
        btn.classList.toggle('text-[#ff3f6c]', on);
        btn.classList.toggle('ring-1', on);
        btn.classList.toggle('ring-[#ff3f6c]', on);
        const sw = btn.querySelector('[data-swatch]');
        if (sw) { sw.classList.toggle('ring-2', on); sw.classList.toggle('ring-foreground', on); }
        const tl = btn.querySelector('[data-lab]');
        if (tl) { tl.classList.toggle('text-foreground', on); tl.classList.toggle('text-muted', !on); }
      });
    });
  }
  document.querySelectorAll('.pd-opt').forEach(box => {
    const name = box.getAttribute('data-opt');
    box.querySelectorAll('.pd-val').forEach(btn => btn.addEventListener('click', () => { sel[name] = btn.getAttribute('data-value'); paint(); }));
  });
  document.getElementById('pd-qty-minus')?.addEventListener('click', () => { qty = Math.max(1, qty - 1); document.getElementById('pd-qty').textContent = qty; });
  document.getElementById('pd-qty-plus')?.addEventListener('click', () => { qty += 1; document.getElementById('pd-qty').textContent = qty; });

  // Mobile gallery scroll index (ProductGallery)
  const track = document.querySelector('[data-pdp-mobile-track]');
  const dots = document.querySelectorAll('[data-pdp-mobile-dots] span');
  const countEl = document.querySelector('[data-pdp-mobile-count]');
  track?.addEventListener('scroll', () => {
    const i = Math.round(track.scrollLeft / Math.max(1, track.clientWidth));
    dots.forEach((d, k) => {
      d.className = 'h-1.5 rounded-full bg-white shadow transition-all ' + (k === i ? 'w-5' : 'w-1.5 opacity-60');
    });
    if (countEl) countEl.textContent = (i + 1) + ' / ' + <?= (int)$n ?>;
  }, { passive: true });

  function add() {
    for (const o of options) {
      if ((o.values||[]).length && !sel[o.name]) { alert('Please select ' + o.name); return false; }
    }
    const v = currentVariant();
    const price = (v && v.price != null) ? Number(v.price) : basePrice;
    if (v && v.stock === 0) { alert('This option is sold out'); return false; }
    AshwaCart.add({
      id: <?= (int)$p['id'] ?>,
      name: <?= json_encode($p['name']) ?>,
      price,
      image: firstImg,
      slug: <?= json_encode($p['slug']) ?>,
      variant: <?= $isDigital ? 'null' : 'keyOf()' ?>,
      qty: <?= $isDigital ? '1' : 'qty' ?>,
      digital: <?= $isDigital ? 'true' : 'false' ?>,
      product_type: <?= json_encode($productType) ?>
    });
    return true;
  }
  document.getElementById('add-btn')?.addEventListener('click', function () {
    if (!add()) return;
    this.innerHTML = '<?= ashwa_icon('check', 'size-4') ?> Added';
    setTimeout(() => { this.innerHTML = '<?= ashwa_icon('shopping-bag', 'size-4') ?> Add to bag'; }, 1200);
  });
  document.getElementById('buy-btn')?.addEventListener('click', function () {
    if (!add()) return;
    window.location.href = cartUrl;
  });
  paint();
})();
</script>

<?php if ($sizeChartUrl): ?>
<div hidden data-size-guide-modal class="size-guide-scrim" role="dialog" aria-modal="true" aria-label="Size guide">
  <div data-size-guide-panel class="size-guide-panel">
    <header class="size-guide-head">
      <div class="min-w-0 flex-1">
        <p class="font-display text-lg font-bold leading-tight">Size guide</p>
        <p class="mt-0.5 truncate text-sm text-muted"><?= e($p['name']) ?></p>
      </div>
      <button type="button" data-size-guide-close aria-label="Close" class="size-guide-close"><?= ashwa_icon('x', 'size-5') ?></button>
    </header>
    <div class="size-guide-body">
      <img src="<?= e($sizeChartUrl) ?>" alt="Size chart for <?= e($p['name']) ?>" class="size-guide-img" draggable="false">
    </div>
  </div>
</div>
<script>
(function () {
  var modal = document.querySelector('[data-size-guide-modal]');
  if (!modal) return;
  var panel = modal.querySelector('[data-size-guide-panel]');
  function open() {
    modal.hidden = false;
    document.documentElement.style.overflow = 'hidden';
    document.body.style.overflow = 'hidden';
  }
  function close() {
    modal.hidden = true;
    document.documentElement.style.overflow = '';
    document.body.style.overflow = '';
  }
  document.querySelectorAll('[data-size-guide-open]').forEach(function (btn) {
    btn.addEventListener('click', open);
  });
  modal.querySelectorAll('[data-size-guide-close]').forEach(function (btn) {
    btn.addEventListener('click', close);
  });
  modal.addEventListener('click', function (e) {
    if (e.target === modal) close();
  });
  panel?.addEventListener('click', function (e) { e.stopPropagation(); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !modal.hidden) close();
  });
})();
</script>
<?php endif; ?>
