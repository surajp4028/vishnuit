<?php
/** Minimal pre-demo homepage — rich layout arrives via Import demo → Builder home. */
/** @var array $store */
$pageTitle = $store['name'] . ($store['tagline'] ? ' — ' . $store['tagline'] : '');
$hero = ashwa_asset('img/home-welcome.jpg');
if (!is_file(ASHWA_ROOT . '/public/assets/img/home-welcome.jpg')) {
    $hero = 'https://images.unsplash.com/photo-1483985988355-763728e1935b?auto=format&fit=crop&w=1600&q=80';
}
?>
<section class="ashwa-welcome relative isolate min-h-[70vh] overflow-hidden bg-[#0b0b0c] text-white">
  <img src="<?= e($hero) ?>" alt="" class="absolute inset-0 size-full object-cover opacity-70" loading="eager">
  <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/35 to-black/20"></div>
  <div class="relative mx-auto flex min-h-[70vh] max-w-5xl flex-col justify-end px-6 pb-16 pt-28 md:pb-20">
    <p class="text-[11px] font-semibold uppercase tracking-[0.22em] text-white/75"><?= e($store['name'] ?: 'Ashwa') ?></p>
    <h1 class="mt-3 max-w-xl font-display text-4xl font-extrabold tracking-tight md:text-5xl">
      Your store is ready
    </h1>
    <p class="mt-4 max-w-lg text-[15px] leading-relaxed text-white/85">
      A clean ecommerce start. Add products, or import the Roar demo for a full fashion homepage, catalog, and pages.
    </p>
    <div class="mt-8 flex flex-wrap gap-3">
      <a href="<?= e(ashwa_url('shop')) ?>" class="ashwa-welcome-btn ashwa-welcome-btn--solid inline-flex items-center rounded-full px-5 py-2.5 text-sm font-bold">Browse shop</a>
      <a href="<?= e(ashwa_url('seller/appearance-theme-library.php')) ?>" class="ashwa-welcome-btn ashwa-welcome-btn--ghost inline-flex items-center rounded-full px-5 py-2.5 text-sm font-semibold">Import demo</a>
    </div>
  </div>
</section>
<section class="mx-auto max-w-5xl px-6 py-14">
  <h2 class="font-display text-2xl font-extrabold tracking-tight text-[#14161c]">Sell with Ashwa</h2>
  <p class="mt-3 max-w-2xl text-[15px] leading-relaxed text-[#5b6170]">
    Payments, shipping, pages, and a visual builder ship with your store. Import the Roar demo when you want the polished Sumilux-style layout, sample products, and content.
  </p>
</section>
