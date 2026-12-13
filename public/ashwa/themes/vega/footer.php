
  <?php if (!$hideFooter): ?>
  <?php require ASHWA_ROOT . '/templates/partials/store-footer.php'; ?>
  <?php endif; ?>

  <!-- Bag drawer — Cart + Wishlist tabs (Vishnuit CartDrawer) -->
  <div class="ashwa-bag fixed inset-0 z-[95]" data-bag-drawer hidden role="dialog" aria-modal="true" aria-label="Your bag">
    <div class="bag-scrim absolute inset-0 animate-[fadeIn_.2s_ease] bg-black/40" data-close-bag></div>
    <aside class="bag-panel absolute inset-y-0 right-0 flex h-dvh w-full max-w-[420px] flex-col bg-background shadow-2xl">
      <div class="border-b border-border px-5 pt-4 pb-3">
        <div class="flex items-center justify-between">
          <p class="font-display text-lg font-extrabold">Your bag</p>
          <button type="button" data-close-bag aria-label="Close" class="grid size-9 place-items-center rounded-full hover:bg-foreground/5">✕</button>
        </div>
        <div class="mt-3 grid grid-cols-2 gap-1 rounded-full border border-border bg-foreground/[.03] p-1" data-bag-tabs>
          <button type="button" data-bag-tab="bag" class="inline-flex items-center justify-center gap-1.5 rounded-full bg-foreground py-2.5 text-[12.5px] font-bold text-background shadow-sm">
            <?= ashwa_icon('shopping-bag', 'size-3.5') ?> <span>Cart <span data-bag-tab-count></span></span>
          </button>
          <button type="button" data-bag-tab="wish" class="inline-flex items-center justify-center gap-1.5 rounded-full py-2.5 text-[12.5px] font-bold text-muted">
            <?= ashwa_icon('heart', 'size-3.5') ?> <span>Wishlist <span data-wish-tab-count></span></span>
          </button>
        </div>
      </div>

      <div data-bag-pane="bag" class="flex min-h-0 flex-1 flex-col">
        <div class="grid flex-1 place-items-center px-6 text-center" data-bag-empty>
          <div>
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-foreground/5"><?= ashwa_icon('shopping-bag', 'size-7 text-muted') ?></span>
            <p class="mt-4 font-display text-lg font-bold">Your bag is empty</p>
            <p class="mt-1 text-sm text-muted">Add something you love.</p>
            <a href="<?= e(ashwa_url('shop')) ?>" data-close-bag class="mt-5 inline-block rounded-pill bg-foreground px-6 py-3 text-[13px] font-bold tracking-wide text-background uppercase">Start shopping</a>
          </div>
        </div>
        <div class="flex-1 divide-y divide-border overflow-y-auto overscroll-contain px-5" data-bag-lines></div>
        <div class="border-t border-border px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))]" data-bag-footer hidden>
          <div class="flex items-baseline justify-between"><span class="text-sm text-muted">Subtotal</span><span class="font-display text-xl font-extrabold" data-bag-subtotal>₹0</span></div>
          <p class="mt-0.5 text-xs text-muted">Delivery and taxes are shown at checkout.</p>
          <div class="mt-4 grid grid-cols-2 gap-2.5">
            <a href="<?= e(ashwa_url('cart')) ?>#bag" data-close-bag class="grid h-12 place-items-center rounded-pill border-2 border-foreground text-[13px] font-bold tracking-wide uppercase">View bag</a>
            <a href="<?= e(ashwa_url('cart')) ?>#address" data-close-bag class="grid h-12 place-items-center rounded-pill bg-foreground text-[13px] font-bold tracking-wide text-background uppercase">Checkout</a>
          </div>
        </div>
      </div>

      <div data-bag-pane="wish" class="hidden min-h-0 flex-1 flex-col">
        <div class="grid flex-1 place-items-center px-6 text-center" data-wish-empty>
          <div>
            <span class="mx-auto grid size-16 place-items-center rounded-full bg-foreground/[.04] text-foreground/35"><?= ashwa_icon('heart', 'size-7') ?></span>
            <p class="mt-4 font-display text-lg font-bold" data-wish-empty-title>Wishlist is empty</p>
            <p class="mt-1 text-sm text-muted" data-wish-empty-sub>Tap the heart on any product to save it here.</p>
            <a href="<?= e(ashwa_url('shop')) ?>" data-close-bag data-wish-empty-cta class="mt-5 inline-block rounded-pill bg-foreground px-6 py-3 text-[13px] font-bold tracking-wide text-background uppercase">Browse shop</a>
          </div>
        </div>
        <div class="hidden flex-1 divide-y divide-border overflow-y-auto overscroll-contain px-5" data-wish-lines></div>
        <div class="hidden border-t border-border px-5 pt-4 pb-[max(1rem,env(safe-area-inset-bottom))]" data-wish-footer>
          <a href="<?= e(ashwa_url('account?tab=wishlist')) ?>" data-close-bag class="grid h-12 place-items-center rounded-pill bg-foreground text-[13px] font-bold tracking-wide text-background uppercase">Open full wishlist</a>
        </div>
      </div>
    </aside>
  </div>

  <!-- Mobile menu -->
  <div class="ashwa-menu fixed inset-0 z-[95] md:hidden" data-mobile-menu hidden>
    <div class="bag-scrim absolute inset-0 bg-black/45 backdrop-blur-[3px]" data-close-menu></div>
    <aside class="mobile-panel absolute inset-y-0 left-0 flex h-dvh w-[84%] max-w-[340px] flex-col bg-background shadow-[30px_0_80px_-20px_rgba(0,0,0,.35)]">
      <div class="flex items-center justify-between border-b border-border/70 px-5 py-4">
        <span class="truncate font-display text-lg font-extrabold"><?= e($store['name']) ?></span>
        <button type="button" data-close-menu aria-label="Close" class="grid size-9 place-items-center rounded-full border border-border">✕</button>
      </div>
      <div class="flex-1 overflow-y-auto overscroll-contain px-3 pt-3 pb-8">
        <?php if (!empty($navMobile['items'])): ?>
          <?php foreach ($navMobile['items'] as $nit): ?>
            <a href="<?= e(ashwa_appearance_item_href($nit)) ?>" class="flex items-center justify-between rounded-xl px-3 py-3 text-[16px] font-semibold active:bg-foreground/5"<?= (($nit['target'] ?? '') === '_blank') ? ' target="_blank" rel="noopener"' : '' ?>><?= e((string)$nit['label']) ?><span class="text-muted">›</span></a>
          <?php endforeach; ?>
        <?php else: ?>
          <a href="<?= e(ashwa_url()) ?>" class="flex items-center justify-between rounded-xl px-3 py-3 text-[16px] font-semibold active:bg-foreground/5">Home<span class="text-muted">›</span></a>
          <a href="<?= e(ashwa_url('shop')) ?>" class="flex items-center justify-between rounded-xl px-3 py-3 text-[16px] font-semibold active:bg-foreground/5">Shop all<span class="text-muted">›</span></a>
          <a href="<?= e(ashwa_blog_index_url()) ?>" class="flex items-center justify-between rounded-xl px-3 py-3 text-[16px] font-semibold active:bg-foreground/5"><?= e(trim((string)((ashwa_posts_page()['title'] ?? '') ?: 'Blog'))) ?><span class="text-muted">›</span></a>
        <?php endif; ?>
        <a href="<?= e(ashwa_url($meInitials ? 'account' : 'login')) ?>" class="flex items-center justify-between rounded-xl px-3 py-3 text-[16px] font-semibold active:bg-foreground/5"><?= $meInitials ? 'My orders' : 'Log in / Sign up' ?><span class="text-muted">›</span></a>
        <?php if ($cats): ?>
          <p class="mt-5 px-3 text-[11px] font-bold tracking-[3px] text-muted">CATEGORIES</p>
          <nav class="mt-2 space-y-0.5">
            <?php foreach ($cats as $c): ?>
              <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" class="block rounded-xl px-3 py-2.5 text-[15px] font-semibold active:bg-foreground/5"><?= e($c['name']) ?></a>
              <?php foreach ($childrenOf((int)$c['id']) as $k): ?>
                <a href="<?= e(ashwa_url('shop?c=' . urlencode($k['slug']))) ?>" class="ml-3 block border-l border-border py-2 pr-3 pl-4 text-[14px] text-muted active:text-foreground"><?= e($k['name']) ?></a>
              <?php endforeach; ?>
            <?php endforeach; ?>
          </nav>
        <?php endif; ?>
      </div>
    </aside>
  </div>

  <?php if (!empty($wa['on']) && $waNum): ?>
  <a href="https://wa.me/<?= e($waNum) ?>?text=<?= rawurlencode('Hi ' . $store['name'] . ', I have a question.') ?>" target="_blank" rel="noopener" aria-label="WhatsApp" class="fixed right-4 bottom-5 z-40 grid size-12 place-items-center rounded-full bg-[#25D366] text-white shadow-[0_10px_30px_-8px_rgba(37,211,102,.7)] sm:size-14">
    <?= ashwa_icon('message-circle', 'size-6 sm:size-7') ?>
  </a>
  <?php endif; ?>
  <meta name="csrf-token" content="<?= e(ashwa_csrf_token()) ?>">
  <script>window.ASHWA_BASE=<?= json_encode(rtrim(ashwa_web_path(), '/')) ?>;window.ASHWA_CSRF=<?= json_encode(ashwa_csrf_token()) ?>;</script>
  <script src="<?= e(ashwa_asset('js/wishlist.js')) ?>" defer></script>
  <script src="<?= e(ashwa_asset('js/announce-bar.js')) ?>" defer></script>
  <script src="<?= e(ashwa_asset('js/card-images.js')) ?>" defer></script>
  <script src="<?= e(ashwa_asset('js/product-video.js')) ?>" defer></script>
  <?php
    $ashwaPopups = function_exists('ashwa_public_popups') ? ashwa_public_popups($store['storefront'] ?? []) : [];
    if ($ashwaPopups):
  ?>
  <script type="application/json" id="ashwa-popups"><?= json_encode(['items' => $ashwaPopups, 'home' => ashwa_store_is_home(), 'subscribe' => ashwa_web_path('api/popup-subscribe'), 'fallback' => ashwa_asset('img/popup-default.jpg')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
  <script src="<?= e(ashwa_asset('js/store-popups.js')) ?>" defer></script>
  <?php endif; ?>
  <script src="<?= e(ashwa_asset('js/store-chrome.js')) ?>" defer></script>
  <?php if ($hdrOver): ?>
  <script>
  (function () {
    var h = document.querySelector('[data-header-over]');
    if (!h) return;
    var sync = function () { h.classList.toggle('is-solid', window.scrollY > 36); };
    sync();
    window.addEventListener('scroll', sync, { passive: true });
  })();
  </script>
  <?php endif; ?>
  <?php if (function_exists('ashwa_appearance_print_snippets')) {
    ashwa_appearance_print_snippets('footer');
  } ?>
</body>
</html>
