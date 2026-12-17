<?php
/**
 * Exact Vishnuit ProductCard (catalog/product-card.tsx) + CardImages hover cycle.
 * Expects $p product row; optional $storeName string.
 */
$__imgs = array_values(array_filter(array_map('ashwa_media_url', array_slice(ashwa_image_keys($p['images'] ?? '[]'), 0, 5))));
$__price = (float)$p['price'];
$__compare = $p['compare_price'] !== null ? (float)$p['compare_price'] : null;
$__off = ($__compare && $__compare > $__price) ? (int)round((1 - $__price / $__compare) * 100) : 0;
$__opts = json_decode($p['options'] ?? '[]', true) ?: [];
$__variants = json_decode($p['variants'] ?? '[]', true) ?: [];
$__soldOut = $__variants
    ? (count($__variants) > 0 && !array_filter($__variants, fn($v) => ($v['stock'] ?? null) !== 0))
    : ((int)($p['stock'] ?? 1) === 0);
$__threshold = (int)($p['low_stock'] ?? 5);
$__left = null;
if ($__variants) {
    $hasStock = false;
    $sum = 0;
    foreach ($__variants as $v) {
        if (array_key_exists('stock', $v) && $v['stock'] !== null) {
            $hasStock = true;
            $sum += (int)$v['stock'];
        }
    }
    $__left = $hasStock ? $sum : null;
} else {
    $__left = $p['stock'] !== null ? (int)$p['stock'] : null;
}
$__lowStock = !$__soldOut && $__left !== null && $__left > 0 && $__left <= $__threshold;
$__colour = null;
foreach ($__opts as $o) {
    if (preg_match('/colou?r|shade/i', (string)($o['name'] ?? ''))) {
        $__colour = $o;
        break;
    }
}
$__storeName = $storeName ?? null;
$__video = ashwa_media_url($p['video'] ?? null);
?>
<a href="<?= e(ashwa_url('p/' . $p['slug'])) ?>" class="group block">
  <div class="roar-card-media relative aspect-[3/4] overflow-hidden rounded-xl bg-foreground/[.04] sm:rounded-2xl">
    <div class="absolute inset-0" data-card-images>
      <?php foreach ($__imgs as $k => $src): ?>
        <img data-card-img src="<?= e($src) ?>" alt="<?= $k === 0 ? e($p['name']) : '' ?>" loading="lazy" class="absolute inset-0 size-full object-cover transition-opacity duration-500 <?= $k === 0 ? 'opacity-100' : 'opacity-0' ?><?= $__soldOut ? ' opacity-60 grayscale' : '' ?>">
      <?php endforeach; ?>
      <?php if (count($__imgs) > 1): ?>
        <div class="roar-card-bars pointer-events-none absolute inset-x-2.5 bottom-2.5 flex gap-1 opacity-0 transition group-hover:opacity-100">
          <?php foreach ($__imgs as $k => $_): ?>
            <span data-card-bar class="h-[3px] flex-1 rounded-full <?= $k === 0 ? 'bg-white' : 'bg-white/45' ?>"></span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($__video): ?>
      <button type="button" data-video-badge data-video-src="<?= e($__video) ?>" data-video-name="<?= e($p['name']) ?>" aria-label="Play video of <?= e($p['name']) ?>" class="absolute top-2.5 right-12 z-10 grid size-8 place-items-center rounded-full bg-black/55 text-white shadow-lg backdrop-blur transition hover:scale-110 hover:bg-black/75"><?= ashwa_icon('play', 'ml-0.5 size-3.5 fill-current') ?></button>
    <?php endif; ?>
    <?php if ($__soldOut): ?><span class="absolute inset-x-3 bottom-3 z-[1] rounded-lg bg-background/95 py-1.5 text-center text-[11px] font-bold tracking-wider">SOLD OUT</span><?php endif; ?>
    <?php if ($__lowStock): ?><span class="roar-card-low absolute bottom-3 left-3 z-[1] rounded-md bg-background/95 px-2 py-1 text-[10px] font-bold text-[#ff3f6c]">Only <?= (int)$__left ?> left</span><?php endif; ?>
    <?php if (!empty($p['featured']) && !$__soldOut): ?><span class="absolute top-2.5 left-2.5 z-[1] rounded-md bg-foreground/85 px-2 py-0.5 text-[10px] font-bold tracking-wider text-background">FEATURED</span><?php endif; ?>
    <?php
      $__wished = !empty($wished);
      $__wishOn = $__wished || (!empty($wishIds) && in_array((int)$p['id'], $wishIds, true));
    ?>
    <button type="button" data-wish-toggle data-wish-overlay data-product-id="<?= (int)$p['id'] ?>" data-wish-name="<?= e($p['name']) ?>" data-wish-slug="<?= e((string)$p['slug']) ?>" data-wish-price="<?= e((string)$p['price']) ?>" data-wish-image="<?= e((string)($__imgs[0] ?? '')) ?>" data-on="<?= $__wishOn ? '1' : '0' ?>" aria-label="<?= $__wishOn ? 'Remove from wishlist' : 'Add to wishlist' ?>" aria-pressed="<?= $__wishOn ? 'true' : 'false' ?>" class="roar-card-wish absolute top-2.5 right-2.5 z-[2] grid size-9 place-items-center rounded-full shadow-sm backdrop-blur transition hover:scale-105 <?= $__wishOn ? 'bg-foreground/[.08] text-foreground ring-1 ring-foreground/20' : 'bg-background/90 text-foreground/55 ring-1 ring-border/60' ?>">
      <span data-wish-icon class="<?= $__wishOn ? 'fill-current text-foreground' : '' ?>"><?= ashwa_icon('heart', 'size-4') ?></span>
    </button>
  </div>
  <div class="mt-2.5 px-0.5">
    <?php if ($__storeName): ?><p class="truncate text-[11px] font-bold tracking-wide text-foreground/90 uppercase"><?= e($__storeName) ?></p><?php endif; ?>
    <p class="truncate text-[13.5px] text-muted"><?= e($p['name']) ?></p>
    <?php if ($__colour && count($__colour['values'] ?? []) >= 2): ?>
      <p class="roar-card-swatches mt-1.5 flex items-center gap-1">
        <?php foreach (array_slice($__colour['values'], 0, 5) as $v):
          $hex = ashwa_colour_hex($v);
          $light = ashwa_colour_is_light($hex);
        ?>
          <span title="<?= e($v) ?>" class="size-3 rounded-full<?= $light ? ' ring-1 ring-black/20' : '' ?>" style="background:<?= e($hex) ?>"></span>
        <?php endforeach; ?>
        <?php if (count($__colour['values']) > 5): ?><span class="text-[11px] text-muted">+<?= count($__colour['values']) - 5 ?></span><?php endif; ?>
      </p>
    <?php endif; ?>
    <p class="mt-1 flex flex-wrap items-baseline gap-x-1.5 text-[13.5px]">
      <b class="text-foreground"><?= e(ashwa_rupee($__price)) ?></b>
      <?php if ($__compare): ?><span class="text-xs text-muted line-through"><?= e(ashwa_rupee($__compare)) ?></span><span class="roar-card-off text-xs font-semibold text-[#ff3f6c]">(<?= $__off ?>% OFF)</span><?php endif; ?>
    </p>
  </div>
</a>
<?php
unset($__imgs, $__price, $__compare, $__off, $__opts, $__variants, $__soldOut, $__threshold, $__left, $__lowStock, $__colour, $__storeName, $__video, $storeName, $__wished, $__wishOn, $wished, $wishIds);
?>
