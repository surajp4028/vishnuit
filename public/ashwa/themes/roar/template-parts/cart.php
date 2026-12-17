<?php
/** Vishnuit checkout layout — exact TW classes from checkout.tsx */
require_once ASHWA_ROOT . '/includes/gst-states.php';
$pay = $store['payments'];
$upi = $pay['upi'] ?? [];
$qr = ashwa_media_url($upi['qr_path'] ?? null);
$ship = ashwa_shipping_hydrate($store['storefront']['shipping'] ?? []);
$tax = $store['tax'] ?? ashwa_defaults_tax();
$closed = $store['storefront']['closed'] ?? ['on' => false, 'message' => ''];
$field = 'w-full rounded-xl border border-border bg-background px-3.5 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/60 focus:ring-4 focus:ring-foreground/5';
$box = 'rounded-2xl border border-border bg-card p-4 sm:p-5';
$payMethods = function_exists('ashwa_payment_methods') ? ashwa_payment_methods($store) : [];
$defaultMethod = (string)($payMethods[0]['id'] ?? 'cod');
$offers = ashwa_fetch_all(
    'SELECT code, description, first_order FROM `' . ashwa_table('coupons') . "` WHERE active=1 AND show_on_store=1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY id DESC LIMIT 12",
    [ashwa_now(), ashwa_now()]
);
$meCustomer = ashwa_current_user();
$isCustomer = $meCustomer && ($meCustomer['role'] ?? '') === 'customer';
// Prefill checkout from logged-in customer profile + saved shipping address (fallback: last order).
$prefName = '';
$prefEmail = '';
$prefPhone = '';
$prefLine1 = '';
$prefLandmark = '';
$prefCity = '';
$prefState = '';
$prefPincode = '';
if ($isCustomer && $meCustomer) {
    $prefName = (string)($meCustomer['name'] ?? '');
    $prefEmail = (string)($meCustomer['email'] ?? '');
    $prefPhone = preg_replace('/^\+?91/', '', preg_replace('/\D/', '', (string)($meCustomer['phone'] ?? '')) ?? '') ?: '';
    $rawAddr = [];
    if (!empty($meCustomer['address'])) {
        $rawAddr = is_string($meCustomer['address']) ? (json_decode($meCustomer['address'], true) ?: []) : (array)$meCustomer['address'];
    }
    $shipAddr = [];
    if (isset($rawAddr['shipping']) || isset($rawAddr['billing'])) {
        $shipAddr = is_array($rawAddr['shipping'] ?? null) ? $rawAddr['shipping'] : (is_array($rawAddr['billing'] ?? null) ? $rawAddr['billing'] : []);
    } elseif ($rawAddr) {
        $shipAddr = $rawAddr;
    }
    $prefLine1 = (string)($shipAddr['line1'] ?? '');
    $prefLandmark = (string)($shipAddr['landmark'] ?? '');
    $prefCity = (string)($shipAddr['city'] ?? '');
    $prefState = (string)($shipAddr['state'] ?? '');
    $prefPincode = (string)($shipAddr['pincode'] ?? '');
    if ($prefLine1 === '' || $prefCity === '' || $prefPincode === '') {
        $last = ashwa_fetch(
            'SELECT address, city, state, pincode FROM `' . ashwa_table('orders') . '` WHERE customer_id=? AND owner_verified=1 AND address IS NOT NULL AND address <> \'\' AND address <> \'Digital delivery\' ORDER BY id DESC LIMIT 1',
            [(int)$meCustomer['id']]
        );
        if ($last) {
            $addrLines = preg_split("/\r\n|\n|\r/", (string)($last['address'] ?? '')) ?: [];
            if ($prefLine1 === '') {
                $prefLine1 = trim((string)($addrLines[0] ?? ''));
            }
            if ($prefLandmark === '' && isset($addrLines[1])) {
                $prefLandmark = trim((string)$addrLines[1]);
            }
            if ($prefCity === '') {
                $prefCity = (string)($last['city'] ?? '');
            }
            if ($prefState === '') {
                $prefState = (string)($last['state'] ?? '');
            }
            if ($prefPincode === '') {
                $prefPincode = (string)($last['pincode'] ?? '');
            }
        }
    }
    // Ignore digital-delivery placeholders left from earlier checkouts.
    if ($prefLine1 === 'Digital delivery') {
        $prefLine1 = '';
    }
    if ($prefCity === '—' || $prefCity === '-') {
        $prefCity = '';
    }
    if ($prefPincode === '000000') {
        $prefPincode = '';
    }
}
$checkoutConfig = [
    'storeName' => $store['name'],
    'cartUrl' => ashwa_url('cart'),
    'shopUrl' => ashwa_url('shop'),
    'pay' => [
        'cod' => !empty($pay['cod']),
        'upi' => !empty($upi['on']),
        'vpa' => (string)($upi['vpa'] ?? ''),
        'qr' => $qr ?: null,
    ],
    'methodIds' => array_column($payMethods, 'id'),
    'cta' => array_column($payMethods, 'cta', 'id'),
    'rules' => [
        'cod' => (float)($ship['cod'] ?? 0),
        'upi' => (float)($ship['upi'] ?? 0),
        'freeAbove' => (float)($ship['freeAbove'] ?? 0),
        'minOrder' => (float)($ship['minOrder'] ?? 0),
        'perItem' => ($ship['perItem'] ?? true) !== false,
        'zonesEnabled' => !empty($ship['zonesEnabled']),
        'closed' => !empty($closed['on']) ? (string)($closed['message'] ?: 'Store is closed') : '',
        'gstRate' => (float)($tax['rate'] ?? 0),
        'gstOn' => trim((string)($tax['gstin'] ?? '')) !== '' && ((float)($tax['rate'] ?? 0)) > 0,
        'inclusive' => !empty($tax['inclusive']),
        'hasGstin' => trim((string)($tax['gstin'] ?? '')) !== '',
    ] + array_combine(
        array_column($payMethods, 'id'),
        array_map(static fn(array $m): float => (float)($ship[$m['id']] ?? 0), $payMethods)
    ),
    'defaultMethod' => $defaultMethod,
    'guestCheckout' => ($store['storefront']['guestCheckout'] ?? true) !== false,
    'loginUrl' => ashwa_url('login?next=' . rawurlencode(ashwa_web_path('cart'))),
    'loggedIn' => (bool)$isCustomer,
    'offers' => array_map(static fn(array $o) => [
        'code' => (string)$o['code'],
        'summary' => (string)($o['description'] ?: 'Special offer'),
        'firstOrder' => !empty($o['first_order']),
    ], $offers),
];
?>
<div id="cart-root">
<div id="cart-empty" class="mx-auto max-w-md px-5 py-20 text-center" hidden>
  <?= ashwa_icon('shopping-bag', 'mx-auto size-10 text-muted') ?>
  <h1 class="mt-5 font-display text-2xl font-extrabold">Your cart is empty</h1>
  <a href="<?= e(ashwa_url('shop')) ?>" class="mt-7 inline-block rounded-pill bg-foreground px-7 py-3.5 text-sm font-bold text-background">Start shopping</a>
</div>
<div id="cart-login" class="mx-auto max-w-md px-5 py-20 text-center" hidden>
  <?= ashwa_icon('lock', 'mx-auto size-10 text-muted') ?>
  <h1 class="mt-5 font-display text-2xl font-extrabold">Log in to checkout</h1>
  <p class="mt-2 text-sm text-muted">This store requires an account before you place an order. Your bag stays saved on this device.</p>
  <a href="<?= e(ashwa_url('login?next=' . rawurlencode(ashwa_web_path('cart')))) ?>" class="mt-7 inline-block rounded-pill bg-foreground px-7 py-3.5 text-sm font-bold text-background">Log in / Sign up</a>
</div>

<form id="checkout" method="post" class="mx-auto max-w-6xl px-3 pt-5 pb-32 sm:px-6 sm:pt-8 lg:pb-10" hidden>
  <?= ashwa_csrf_field() ?>
  <input type="hidden" name="action" value="place_order">
  <input type="hidden" name="items_json" id="items_json" value="">
  <input type="hidden" name="coupon" id="coupon_applied" value="">

  <div class="flex flex-wrap items-end justify-between gap-2">
    <h1 class="font-display text-2xl font-extrabold tracking-tight sm:text-3xl" data-cart-title>Your bag <span class="text-base font-semibold text-muted" id="checkout-title-count"></span></h1>
    <p class="flex items-center gap-1.5 text-xs font-semibold text-muted"><?= ashwa_icon('shield-check', 'size-4 text-emerald-600') ?> Safe &amp; secure checkout</p>
  </div>

  <div class="mt-5 grid gap-4 lg:grid-cols-[1fr_380px] lg:gap-6">
    <div class="space-y-4">
      <div id="bag" class="<?= e($box) ?> scroll-mt-24">
        <div class="flex items-center justify-between">
          <p class="flex items-center gap-2.5 font-display text-[15px] font-bold"><span class="grid size-6 place-items-center rounded-full bg-foreground text-[11px] text-background">1</span>Your bag</p>
          <a href="<?= e(ashwa_url('shop')) ?>" class="text-xs font-bold text-muted underline underline-offset-4">Add more</a>
        </div>
        <div class="mt-3 divide-y divide-border" id="cart-lines"></div>
      </div>

      <div id="address" class="<?= e($box) ?> scroll-mt-24">
        <p class="flex items-center gap-2.5 font-display text-[15px] font-bold"><span class="grid size-6 place-items-center rounded-full bg-foreground text-[11px] text-background">2</span><span data-address-title>Delivery address</span></p>
        <p class="mt-1 hidden text-xs text-muted" data-digital-hint>Digital-only bag — no shipping address needed. Downloads arrive after payment.</p>
        <div class="mt-3 grid gap-2.5 sm:grid-cols-2">
          <input name="name" required placeholder="Full name" autocomplete="name" value="<?= e($prefName) ?>" class="<?= e($field) ?>">
          <input name="email" type="email" required placeholder="Email (for login &amp; downloads)" autocomplete="email" value="<?= e($prefEmail) ?>" class="<?= e($field) ?>">
          <input name="phone" required inputmode="tel" maxlength="13" placeholder="Mobile number" autocomplete="tel" value="<?= e((string)$prefPhone) ?>" class="<?= e($field) ?> sm:col-span-2">
          <input name="line1" data-ship-field required minlength="5" maxlength="250" placeholder="House / flat no., building, street, area" autocomplete="address-line1" value="<?= e($prefLine1) ?>" class="<?= e($field) ?> sm:col-span-2">
          <input name="landmark" data-ship-field maxlength="120" placeholder="Landmark (optional)" autocomplete="address-line2" value="<?= e($prefLandmark) ?>" class="<?= e($field) ?> sm:col-span-2">
          <div class="grid grid-cols-[2fr_3fr] gap-2.5 sm:col-span-2" data-ship-field>
            <input name="pincode" required inputmode="numeric" pattern="[1-9][0-9]{5}" maxlength="6" title="6-digit PIN code" placeholder="PIN code" autocomplete="postal-code" data-pincode value="<?= e($prefPincode) ?>" class="<?= e($field) ?>">
            <input name="city" required minlength="2" maxlength="80" placeholder="City / town" autocomplete="address-level2" value="<?= e($prefCity) ?>" class="<?= e($field) ?>">
          </div>
          <select name="state" data-ship-field required id="state_sel" class="<?= e($field) ?> sm:col-span-2">
            <option value="" disabled <?= $prefState === '' ? 'selected' : '' ?>>State</option>
            <?php foreach (ASHWA_GST_STATES as [$code, $name]):
              $stateOn = $prefState !== '' && (strcasecmp($prefState, $code) === 0 || strcasecmp($prefState, $name) === 0);
            ?>
              <option value="<?= e($code) ?>" <?= $stateOn ? 'selected' : '' ?>><?= e($name) ?></option>
            <?php endforeach; ?>
          </select>
          <?php if (!$isCustomer): ?>
          <div class="sm:col-span-2 space-y-2.5 rounded-xl border border-border bg-foreground/[.02] p-3.5" data-create-account-box>
            <label class="flex cursor-pointer items-start gap-3">
              <input type="checkbox" name="create_account" value="1" class="mt-1 size-4 rounded border-border accent-foreground" data-create-account>
              <span class="min-w-0">
                <span class="block text-sm font-semibold">Create an account with this email</span>
                <span class="mt-0.5 block text-xs text-muted">If no account exists yet, we’ll create one now so you can log in later and track orders.</span>
              </span>
            </label>
            <div class="hidden grid gap-2.5 sm:grid-cols-2" data-create-account-fields>
              <input type="password" name="password" minlength="8" autocomplete="new-password" placeholder="Password (min 8 characters)" class="<?= e($field) ?>">
              <input type="password" name="password2" minlength="8" autocomplete="new-password" placeholder="Confirm password" class="<?= e($field) ?>">
            </div>
          </div>
          <?php endif; ?>
          <div class="sm:col-span-2" id="gst-wrap">
            <button type="button" id="gst-open" class="text-[13px] font-semibold text-foreground/80 underline underline-offset-4">+ Add GST number for a business invoice (optional)</button>
            <div id="gst-panel" class="hidden grid gap-2.5 rounded-xl border border-dashed border-border p-3 sm:grid-cols-2">
              <input name="gstin" id="gstin" placeholder="GSTIN e.g. 07ABCDE1234F1Z5" autocapitalize="characters" class="<?= e($field) ?> font-mono tracking-wide">
              <input name="company" placeholder="Business name (as on GST)" autocomplete="organization" class="<?= e($field) ?>">
              <p id="gst-hint" class="text-[11.5px] text-muted sm:col-span-2">Your GSTIN and business name will be printed on the tax invoice.</p>
              <button type="button" id="gst-close" class="justify-self-start text-xs font-semibold text-muted underline sm:col-span-2">Remove GST details</button>
            </div>
          </div>
        </div>
      </div>
    </div>

    <div class="space-y-4 lg:sticky lg:top-32 lg:self-start">
      <div class="<?= e($box) ?>">
        <p class="flex items-center gap-2.5 font-display text-[15px] font-bold"><span class="grid size-6 place-items-center rounded-full bg-foreground text-[11px] text-background">3</span>Payment</p>
        <div class="mt-3 grid gap-2" id="pay-methods">
          <?php foreach ($payMethods as $pm):
            if (in_array($pm['id'], ['cod', 'upi'], true)) continue;
          ?>
          <label class="pay-method flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 transition border-border" data-method="<?= e($pm['id']) ?>">
            <input type="radio" name="pay_method" value="<?= e($pm['id']) ?>" class="accent-black" <?= $defaultMethod === $pm['id'] ? 'checked' : '' ?>>
            <?= ashwa_icon($pm['icon'] !== '' ? $pm['icon'] : 'credit-card', 'size-5 shrink-0 text-foreground/70') ?>
            <span class="min-w-0 flex-1"><span class="block text-sm font-bold"><?= e($pm['label']) ?></span><span class="block truncate text-xs text-muted"><?= e($pm['detail']) ?></span></span>
            <span class="pay-delivery-tag shrink-0 text-[11px] font-bold text-muted" data-method="<?= e($pm['id']) ?>"></span>
          </label>
          <?php endforeach; ?>
          <?php if (!empty($upi['on'])): ?>
          <label class="pay-method flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 transition border-border" data-method="upi">
            <input type="radio" name="pay_method" value="upi" class="accent-black" <?= $defaultMethod === 'upi' ? 'checked' : '' ?>>
            <?= ashwa_icon('smartphone', 'size-5 shrink-0 text-foreground/70') ?>
            <span class="min-w-0 flex-1"><span class="block text-sm font-bold">UPI transfer</span><span class="block truncate text-xs text-muted"><?= e($upi['vpa'] ?: 'Scan QR & share UTR') ?></span></span>
            <span class="pay-delivery-tag shrink-0 text-[11px] font-bold text-muted" data-method="upi"></span>
          </label>
          <?php endif; ?>
          <?php if (!empty($pay['cod'])): ?>
          <label class="pay-method flex cursor-pointer items-center gap-3 rounded-xl border px-3.5 py-3 transition border-border" data-method="cod">
            <input type="radio" name="pay_method" value="cod" class="accent-black" <?= $defaultMethod === 'cod' ? 'checked' : '' ?>>
            <?= ashwa_icon('banknote', 'size-5 shrink-0 text-foreground/70') ?>
            <span class="min-w-0 flex-1"><span class="block text-sm font-bold">Cash on delivery</span><span class="block truncate text-xs text-muted">Pay when it arrives</span></span>
            <span class="pay-delivery-tag shrink-0 text-[11px] font-bold text-muted" data-method="cod"></span>
          </label>
          <?php endif; ?>
        </div>
        <div id="upi-box" class="mt-3 hidden space-y-3 rounded-xl bg-foreground/[.03] p-3.5 text-sm">
          <p id="upi-instructions">Pay <b id="upi-amount">₹0</b> to <?php if (!empty($upi['vpa'])): ?><b class="break-all"><?= e($upi['vpa']) ?></b><?php else: ?>the QR below<?php endif; ?>, then enter the UTR / transaction ID.</p>
          <?php if ($qr): ?>
            <img src="<?= e($qr) ?>" alt="UPI QR" class="mx-auto w-40 rounded-xl bg-white p-2">
          <?php else: ?>
            <img id="upi-qr" alt="UPI payment QR code" class="mx-auto w-40 rounded-xl bg-white p-2 hidden" width="160" height="160">
            <div id="upi-qr-skel" class="mx-auto h-40 w-40 animate-pulse rounded-xl bg-white" aria-hidden></div>
          <?php endif; ?>
          <a id="upi-deep-link" href="#" class="hidden block rounded-full bg-foreground py-2.5 text-center text-sm font-bold text-background sm:hidden">Open UPI app</a>
          <input name="utr" id="utr" placeholder="UTR / UPI transaction ID" inputmode="numeric" class="<?= e($field) ?>">
        </div>
      </div>

      <div class="<?= e($box) ?>">
        <p class="flex items-center gap-2 text-[11px] font-bold tracking-[2.5px] text-muted"><?= ashwa_icon('ticket-percent', 'size-4') ?> COUPONS &amp; OFFERS</p>
        <div id="coupon-applied" class="mt-3 hidden flex items-center gap-3 rounded-xl border border-dashed border-emerald-500/60 bg-emerald-500/[.06] px-3.5 py-3">
          <?= ashwa_icon('check-circle-2', 'size-5 shrink-0 text-emerald-600') ?>
          <div class="min-w-0 flex-1">
            <p class="font-mono text-sm font-bold tracking-wide" id="coupon-applied-code"></p>
            <p class="text-xs font-semibold text-emerald-700" id="coupon-applied-summary"></p>
          </div>
          <button type="button" id="coupon-remove" aria-label="Remove coupon" class="grid size-8 place-items-center rounded-full hover:bg-foreground/5"><?= ashwa_icon('x', 'size-4') ?></button>
        </div>
        <div id="coupon-form" class="mt-3 flex gap-2">
          <input id="coupon-input" placeholder="Enter coupon code" maxlength="30" autocapitalize="characters" aria-label="Coupon code" class="<?= e($field) ?> py-2.5 font-mono tracking-wide uppercase">
          <button type="button" id="coupon-apply" class="shrink-0 rounded-xl border border-foreground px-4 text-sm font-bold disabled:opacity-40" disabled>Apply</button>
        </div>
        <p id="coupon-err" class="mt-2 hidden text-xs font-semibold text-[#ff3f6c]"></p>
        <div id="coupon-offers" class="mt-3 space-y-2"></div>
      </div>

      <div class="<?= e($box) ?>">
        <p class="text-[11px] font-bold tracking-[2.5px] text-muted">PRICE DETAILS</p>
        <div class="mt-3 space-y-2 text-sm" id="price-details">
          <div class="flex justify-between"><span class="text-muted" id="price-items-label">Items (0)</span><span id="price-items">₹0</span></div>
          <div class="hidden flex justify-between font-semibold text-emerald-600" id="price-discount-row"><span id="price-discount-label">Coupon</span><span id="price-discount">− ₹0</span></div>
          <div class="flex justify-between"><span class="text-muted" id="price-ship-label">Shipping</span><span id="price-shipping" class="font-semibold text-emerald-600">FREE</span></div>
          <div class="hidden flex justify-between" id="price-taxable-row"><span class="text-muted">Taxable value</span><span id="price-taxable">₹0</span></div>
          <div class="hidden flex justify-between" id="price-cgst-row"><span class="text-muted" id="price-cgst-label">CGST</span><span id="price-cgst">₹0</span></div>
          <div class="hidden flex justify-between" id="price-sgst-row"><span class="text-muted" id="price-sgst-label">SGST</span><span id="price-sgst">₹0</span></div>
          <div class="hidden flex justify-between" id="price-igst-row"><span class="text-muted" id="price-igst-label">IGST</span><span id="price-igst">₹0</span></div>
          <div class="hidden flex justify-between" id="price-gst-row"><span class="text-muted" id="price-gst-label">GST</span><span id="price-gst">₹0</span></div>
          <div class="flex justify-between border-t border-dashed border-border pt-2.5 font-display text-lg font-extrabold"><span>Total</span><span id="price-grand">₹0</span></div>
          <p class="hidden text-[11px] text-muted" id="price-gst-note"></p>
        </div>
        <p id="banner-free-delivery" class="mt-3 hidden rounded-xl bg-emerald-500/10 px-3.5 py-2.5 text-xs font-semibold text-emerald-700"></p>
        <p id="banner-min-order" class="mt-3 hidden rounded-xl bg-amber-500/10 px-3.5 py-2.5 text-xs font-semibold text-amber-700"></p>
        <p id="banner-closed" class="mt-3 hidden rounded-xl bg-red-500/10 px-3.5 py-2.5 text-sm text-red-500"></p>
        <p id="banner-err" class="mt-3 hidden rounded-xl bg-red-500/10 px-3.5 py-2.5 text-sm text-red-500"></p>
        <button type="submit" id="cta-desktop" class="mt-4 hidden w-full items-center justify-center gap-2 rounded-xl bg-foreground py-4 text-sm font-extrabold tracking-wide text-background uppercase disabled:opacity-60 lg:flex" disabled><span id="cta-desktop-inner" class="inline-flex items-center justify-center gap-2"></span></button>
        <p class="mt-3 text-center text-[11px] text-muted">By placing the order you agree to the store&rsquo;s terms.</p>
      </div>
    </div>
  </div>

  <div class="fixed inset-x-0 bottom-0 z-40 border-t border-border bg-background/95 px-3 pt-2.5 pb-[max(.7rem,env(safe-area-inset-bottom))] backdrop-blur-xl lg:hidden" data-cart-sticky>
    <p id="sticky-err" class="mb-2 line-clamp-2 hidden text-xs font-semibold text-red-500"></p>
    <div class="flex items-center gap-3">
      <div class="pl-1">
        <p class="text-[11px] text-muted" id="sticky-meta"></p>
        <p class="font-display text-lg leading-tight font-extrabold" id="sticky-grand">₹0</p>
      </div>
      <button type="submit" id="cta-mobile" class="flex h-12 flex-1 items-center justify-center gap-2 rounded-xl bg-foreground text-[13px] font-extrabold tracking-wide text-background uppercase disabled:opacity-60" form="checkout" disabled><span id="cta-mobile-inner" class="inline-flex items-center justify-center gap-2"></span></button>
    </div>
  </div>
</form>
</div><!-- #cart-root -->

<script>
window.ASHWA_CHECKOUT = <?= json_encode($checkoutConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
</script>
<script src="https://cdn.jsdelivr.net/npm/qrcode@1.5.4/build/qrcode.min.js" defer></script>
<script src="<?= e(ashwa_asset('js/cart.js')) ?>" defer></script>