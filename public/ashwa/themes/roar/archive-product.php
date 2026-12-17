<?php
/** Exact Vishnuit shop page (shop/page.tsx + ShopFilters + ProductCard). */
$q = $applied['q'] ?? ($q ?? '');
$sort = $applied['sort'] ?? ($sort ?? '');
$title = $q !== '' ? $q : (!empty($chosen) ? implode(', ', array_map(static fn($c) => $c['name'], $chosen)) : 'All products');
$facets = $facets ?? ['categories' => [], 'options' => [], 'price' => ['min' => 0, 'max' => 0]];
$applied = $applied ?? ['c' => [], 'f' => [], 'min' => '', 'max' => '', 'stock' => false, 'sort' => '', 'q' => ''];
$subs = $subs ?? [];
$parent = $parent ?? null;
$cat = $cat ?? null;
$countApplied = count($applied['c']) + count($applied['f']) + (($applied['min'] || $applied['max']) ? 1 : 0) + (!empty($applied['stock']) ? 1 : 0);
$SORTS = [['', 'Newest'], ['low', 'Price: low to high'], ['high', 'Price: high to low'], ['off', 'Biggest discount']];
?>
<section class="mx-auto max-w-7xl px-3 pt-5 sm:px-6 sm:pt-8">
  <nav class="text-xs text-muted">
    <a href="<?= e(ashwa_url()) ?>" class="hover:text-foreground">Home</a> /
    <a href="<?= e(ashwa_url('shop')) ?>" class="hover:text-foreground">Shop</a>
    <?php if ($parent): ?> / <a href="<?= e(ashwa_url('shop?c=' . urlencode($parent['slug']))) ?>" class="hover:text-foreground"><?= e($parent['name']) ?></a><?php endif; ?>
    <?php if ($cat): ?> / <span class="text-foreground"><?= e($cat['name']) ?></span><?php endif; ?>
  </nav>
  <div class="mt-2 flex items-end justify-between gap-3">
    <h1 class="font-display text-2xl font-extrabold tracking-tight sm:text-4xl"><?php if ($q !== ''): ?><span class="text-muted">Results for </span><?php endif; ?><?= e($title) ?></h1>
    <p class="shrink-0 pb-1 text-sm text-muted"><?= count($products) ?> item<?= count($products) === 1 ? '' : 's' ?></p>
  </div>

  <?php if ($cat && $subs): ?>
    <div class="mt-4 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none]">
      <?php foreach ($subs as $s): ?>
        <a href="<?= e(ashwa_url('shop?c=' . urlencode($s['slug']))) ?>" class="shrink-0 rounded-pill border px-4 py-2 text-[13px] font-semibold <?= ($cat['slug'] ?? '') === $s['slug'] ? 'border-foreground bg-foreground text-background' : 'border-border' ?>"><?= e($s['name']) ?></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php /* Exact ShopFilters chrome */ ?>
  <div class="mt-4 flex items-center gap-2 border-y border-border/70 py-2.5" data-shop-filters>
    <button type="button" data-filters-open class="inline-flex shrink-0 items-center gap-2 rounded-pill border border-foreground/80 px-4 py-2 text-[13px] font-bold">
      <?= ashwa_icon('sliders-horizontal', 'size-4') ?> Filters<?php if ($countApplied): ?><span class="grid size-5 place-items-center rounded-full bg-foreground text-[10px] text-background"><?= (int)$countApplied ?></span><?php endif; ?>
    </button>
    <div class="flex min-w-0 flex-1 gap-2 overflow-x-auto [scrollbar-width:none]">
      <?php foreach ($applied['c'] as $slug):
        $lab = $slug;
        foreach ($facets['categories'] as $fc) { if ($fc['slug'] === $slug) { $lab = $fc['name']; break; } }
        $rm = $applied; $rm['c'] = array_values(array_filter($applied['c'], fn($y) => $y !== $slug));
        $qs = http_build_query(array_filter(['q' => $rm['q'] ?: null, 'c' => $rm['c'] ?: null, 'f' => $rm['f'] ?: null, 'min' => $rm['min'] ?: null, 'max' => $rm['max'] ?: null, 'stock' => !empty($rm['stock']) ? '1' : null, 'sort' => $rm['sort'] ?: null], fn($v) => $v !== null && $v !== '' && $v !== []));
      ?>
        <a href="<?= e(ashwa_url('shop' . ($qs ? '?' . $qs : ''))) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-pill bg-foreground/[.06] px-3 py-2 text-xs font-semibold"><?= e($lab) ?><?= ashwa_icon('x', 'size-3') ?></a>
      <?php endforeach; ?>
      <?php foreach ($applied['f'] as $fx):
        $lab = implode(':', array_slice(explode(':', $fx), 1));
        $rm = $applied; $rm['f'] = array_values(array_filter($applied['f'], fn($y) => $y !== $fx));
        $qs = http_build_query(array_filter(['q' => $rm['q'] ?: null, 'c' => $rm['c'] ?: null, 'f' => $rm['f'] ?: null, 'min' => $rm['min'] ?: null, 'max' => $rm['max'] ?: null, 'stock' => !empty($rm['stock']) ? '1' : null, 'sort' => $rm['sort'] ?: null], fn($v) => $v !== null && $v !== '' && $v !== []));
      ?>
        <a href="<?= e(ashwa_url('shop' . ($qs ? '?' . $qs : ''))) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-pill bg-foreground/[.06] px-3 py-2 text-xs font-semibold"><?= e($lab) ?><?= ashwa_icon('x', 'size-3') ?></a>
      <?php endforeach; ?>
      <?php if ($applied['min'] || $applied['max']):
        $rm = $applied; $rm['min'] = ''; $rm['max'] = '';
        $qs = http_build_query(array_filter(['q' => $rm['q'] ?: null, 'c' => $rm['c'] ?: null, 'f' => $rm['f'] ?: null, 'stock' => !empty($rm['stock']) ? '1' : null, 'sort' => $rm['sort'] ?: null], fn($v) => $v !== null && $v !== '' && $v !== []));
      ?>
        <a href="<?= e(ashwa_url('shop' . ($qs ? '?' . $qs : ''))) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-pill bg-foreground/[.06] px-3 py-2 text-xs font-semibold">₹<?= e($applied['min'] ?: (string)$facets['price']['min']) ?> – ₹<?= e($applied['max'] ?: (string)$facets['price']['max']) ?><?= ashwa_icon('x', 'size-3') ?></a>
      <?php endif; ?>
      <?php if (!empty($applied['stock'])):
        $rm = $applied; $rm['stock'] = false;
        $qs = http_build_query(array_filter(['q' => $rm['q'] ?: null, 'c' => $rm['c'] ?: null, 'f' => $rm['f'] ?: null, 'min' => $rm['min'] ?: null, 'max' => $rm['max'] ?: null, 'sort' => $rm['sort'] ?: null], fn($v) => $v !== null && $v !== '' && $v !== []));
      ?>
        <a href="<?= e(ashwa_url('shop' . ($qs ? '?' . $qs : ''))) ?>" class="inline-flex shrink-0 items-center gap-1.5 rounded-pill bg-foreground/[.06] px-3 py-2 text-xs font-semibold">In stock<?= ashwa_icon('x', 'size-3') ?></a>
      <?php endif; ?>
    </div>
    <form method="get" class="shrink-0">
      <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
      <?php foreach ($applied['c'] as $slug): ?><input type="hidden" name="c[]" value="<?= e($slug) ?>"><?php endforeach; ?>
      <?php foreach ($applied['f'] as $fx): ?><input type="hidden" name="f[]" value="<?= e($fx) ?>"><?php endforeach; ?>
      <?php if ($applied['min'] !== ''): ?><input type="hidden" name="min" value="<?= e($applied['min']) ?>"><?php endif; ?>
      <?php if ($applied['max'] !== ''): ?><input type="hidden" name="max" value="<?= e($applied['max']) ?>"><?php endif; ?>
      <?php if (!empty($applied['stock'])): ?><input type="hidden" name="stock" value="1"><?php endif; ?>
      <select name="sort" aria-label="Sort" onchange="this.form.submit()" class="shrink-0 rounded-pill border border-border bg-background px-3 py-2 text-[13px] font-semibold outline-none">
        <?php foreach ($SORTS as [$k, $l]): ?>
          <option value="<?= e($k) ?>" <?= $sort === $k || ($k === 'low' && $sort === 'price_asc') || ($k === 'high' && $sort === 'price_desc') ? 'selected' : '' ?>><?= e($l) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <div data-filters-sheet class="invisible fixed inset-0 z-[90] transition" aria-hidden="true">
    <div data-filters-scrim class="absolute inset-0 bg-black/45 opacity-0 backdrop-blur-[2px] transition-opacity duration-300"></div>
    <aside data-filters-panel class="absolute inset-y-0 right-0 flex w-full max-w-[420px] translate-x-full flex-col bg-background shadow-2xl transition-transform duration-300 ease-out">
      <header class="flex items-center justify-between border-b border-border px-5 py-4">
        <p class="font-display text-xl font-extrabold">Filters</p>
        <button type="button" data-filters-close aria-label="Close filters" class="grid size-10 place-items-center rounded-full hover:bg-foreground/5"><?= ashwa_icon('x', 'size-5') ?></button>
      </header>
      <form method="get" id="shop-filters-form" class="flex min-h-0 flex-1 flex-col">
        <?php if ($q !== ''): ?><input type="hidden" name="q" value="<?= e($q) ?>"><?php endif; ?>
        <div class="flex-1 space-y-7 overflow-y-auto px-5 py-6">
          <section>
            <p class="mb-3 text-[11px] font-bold tracking-[3px] text-muted">SORT BY</p>
            <div class="grid grid-cols-2 gap-2">
              <?php foreach ($SORTS as [$k, $l]): ?>
                <label data-sort-chip data-on="<?= $sort === $k ? '1' : '0' ?>" class="cursor-pointer rounded-xl border border-border px-3 py-2.5 text-left text-[13px] font-semibold">
                  <input type="radio" name="sort" value="<?= e($k) ?>" class="sr-only" <?= $sort === $k ? 'checked' : '' ?>><?= e($l) ?>
                </label>
              <?php endforeach; ?>
            </div>
          </section>

          <?php if ($facets['categories']): ?>
          <section>
            <p class="mb-3 text-[11px] font-bold tracking-[3px] text-muted">CATEGORY</p>
            <div class="space-y-1">
              <label class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-2 py-2.5 text-left text-[14.5px] hover:bg-foreground/[.04]">
                <input type="checkbox" data-cat-all class="sr-only" <?= !$applied['c'] ? 'checked' : '' ?>>
                <span data-check-box data-on="<?= !$applied['c'] ? '1' : '0' ?>" class="grid size-5 shrink-0 place-items-center rounded-md border-2"><?= ashwa_icon('check', 'size-3.5') ?></span>
                <span class="flex-1 font-medium">All products</span>
              </label>
              <?php foreach ($facets['categories'] as $fc):
                $on = in_array($fc['slug'], $applied['c'], true);
              ?>
                <label class="flex w-full cursor-pointer items-center gap-3 rounded-xl px-2 py-2.5 text-left text-[14.5px] hover:bg-foreground/[.04] <?= ($fc['depth'] ?? 0) === 1 ? 'pl-8 text-[13.5px]' : '' ?>">
                  <input type="checkbox" name="c[]" value="<?= e($fc['slug']) ?>" class="sr-only" data-cat-item <?= $on ? 'checked' : '' ?>>
                  <span data-check-box data-on="<?= $on ? '1' : '0' ?>" class="grid size-5 shrink-0 place-items-center rounded-md border-2"><?= ashwa_icon('check', 'size-3.5') ?></span>
                  <span class="flex-1 <?= ($fc['depth'] ?? 0) === 1 ? 'text-muted' : 'font-medium' ?>"><?= e($fc['name']) ?></span>
                  <span class="text-xs text-muted"><?= (int)$fc['count'] ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </section>
          <?php endif; ?>

          <?php foreach ($facets['options'] as $o):
            $isColor = (bool)preg_match('/colou?r/i', $o['name']);
          ?>
            <section>
              <p class="mb-3 text-[11px] font-bold tracking-[3px] text-muted"><?= e(strtoupper($o['name'])) ?></p>
              <div class="flex flex-wrap gap-2">
                <?php foreach ($o['values'] as $ov):
                  $key = $o['name'] . ':' . $ov['v'];
                  $on = in_array($key, $applied['f'], true);
                  $n = (int)$ov['count'];
                  $disabled = !$n && !$on;
                ?>
                  <label data-opt-chip data-on="<?= $on ? '1' : '0' ?>" class="inline-flex items-center gap-2 rounded-pill border border-border px-3.5 py-2 text-[13px] font-semibold transition hover:border-foreground/40 <?= $disabled ? 'cursor-not-allowed text-muted line-through opacity-50' : 'cursor-pointer' ?>">
                    <input type="checkbox" name="f[]" value="<?= e($key) ?>" class="sr-only" <?= $on ? 'checked' : '' ?> <?= $disabled ? 'disabled' : '' ?>>
                    <?php if ($isColor && !empty($ov['hex'])): ?><span class="size-4 rounded-full ring-1 ring-black/15" style="background:<?= e($ov['hex']) ?>"></span><?php endif; ?>
                    <?= e($ov['v']) ?><span class="text-[11px] text-muted" data-opt-count><?= $n ?></span>
                    <span data-opt-check class="<?= $on ? '' : 'hidden' ?>"><?= ashwa_icon('check', 'size-3.5') ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
            </section>
          <?php endforeach; ?>

          <?php if ($facets['price']['max'] > $facets['price']['min']): ?>
          <section>
            <p class="mb-3 text-[11px] font-bold tracking-[3px] text-muted">PRICE</p>
            <div class="flex items-center gap-2">
              <label class="flex flex-1 items-center rounded-xl border border-border px-3"><span class="text-muted">₹</span><input name="min" inputmode="numeric" value="<?= e($applied['min']) ?>" placeholder="<?= (int)$facets['price']['min'] ?>" class="w-full bg-transparent px-1.5 py-2.5 text-sm outline-none" data-price-min></label>
              <span class="text-muted">–</span>
              <label class="flex flex-1 items-center rounded-xl border border-border px-3"><span class="text-muted">₹</span><input name="max" inputmode="numeric" value="<?= e($applied['max']) ?>" placeholder="<?= (int)$facets['price']['max'] ?>" class="w-full bg-transparent px-1.5 py-2.5 text-sm outline-none" data-price-max></label>
            </div>
            <div class="mt-3 flex flex-wrap gap-2">
              <?php foreach ([500, 1000, 2000, 5000] as $x):
                if ($x <= $facets['price']['min'] || $x >= $facets['price']['max'] * 1.5) continue;
                $on = $applied['max'] === (string)$x && $applied['min'] === '';
              ?>
                <button type="button" data-under="<?= $x ?>" class="rounded-pill border px-3 py-1.5 text-xs font-semibold <?= $on ? 'border-foreground bg-foreground text-background' : 'border-border' ?>">Under ₹<?= e(number_format($x)) ?></button>
              <?php endforeach; ?>
            </div>
          </section>
          <?php endif; ?>

          <section>
            <p class="mb-3 text-[11px] font-bold tracking-[3px] text-muted">AVAILABILITY</p>
            <label class="flex w-full cursor-pointer items-center justify-between rounded-xl border border-border px-4 py-3 text-[14px] font-semibold">
              In stock only
              <input type="checkbox" name="stock" value="1" class="sr-only" <?= !empty($applied['stock']) ? 'checked' : '' ?>>
              <span data-stock-track data-on="<?= !empty($applied['stock']) ? '1' : '0' ?>" class="relative h-6 w-11 rounded-full transition"><span data-stock-knob class="absolute top-1 size-4 rounded-full bg-background transition-all"></span></span>
            </label>
          </section>
        </div>
        <footer class="grid grid-cols-2 gap-3 border-t border-border p-4">
          <a href="<?= e(ashwa_url('shop' . ($q !== '' ? '?q=' . urlencode($q) : ''))) ?>" class="rounded-full border border-border py-3.5 text-center text-sm font-bold">Clear all</a>
          <button type="submit" class="rounded-full bg-foreground py-3.5 text-sm font-bold text-background">Show results</button>
        </footer>
      </form>
    </aside>
  </div>

  <?php if (!$products): ?>
    <div class="mt-8 rounded-3xl border border-dashed border-border p-12 text-center">
      <p class="font-display text-lg font-bold">No products match</p>
      <p class="mt-1 text-sm text-muted">Try removing a filter or searching another word.</p>
      <a href="<?= e(ashwa_url('shop')) ?>" class="mt-5 inline-block rounded-pill bg-foreground px-6 py-2.5 text-sm font-bold text-background">Clear filters</a>
    </div>
  <?php else: ?>
    <div class="roar-shop-grid mt-6 grid grid-cols-2 gap-x-3 gap-y-7 sm:grid-cols-3 sm:gap-x-5 lg:grid-cols-4">
      <?php foreach ($products as $p) {
        require ASHWA_ROOT . '/templates/partials/product-card.php';
      } ?>
    </div>
  <?php endif; ?>
</section>
<script src="<?= e(ashwa_asset('js/shop-filters.js')) ?>" defer></script>
