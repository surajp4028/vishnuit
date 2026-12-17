<?php
/** WooCommerce-style My Account — sidebar + one panel (Vishnuit StoreAccount port). */
/** @var array $store */
/** @var array $user */
/** @var array $orders */
/** @var string|null $returnFlash */
/** @var string|null $returnError */
/** @var string|null $accountError */
/** @var string $tab */
$pageTitle = 'My account · ' . $store['name'];
$card = 'rounded-[1.75rem] border border-border bg-card';
$field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-foreground/25';
$tab = $tab ?? 'dashboard';
$accountError = $accountError ?? $returnError ?? null;
$returnFlash = $returnFlash ?? null;
$orderNo = trim((string)($_GET['order'] ?? ''));
$edit = (string)($_GET['edit'] ?? '');
if ($edit !== 'billing' && $edit !== 'shipping') {
    $edit = '';
}
$nav = [
  'dashboard' => ['Dashboard', 'layout-dashboard'],
  'orders' => ['Orders', 'shopping-bag'],
  'track' => ['Track order', 'truck'],
  'wishlist' => ['Wishlist', 'heart'],
  'addresses' => ['Addresses', 'map-pin'],
  'details' => ['Account details', 'user'],
];
if (!isset($nav[$tab]) && $tab !== 'view-order') {
    $tab = 'dashboard';
}
$rawAddr = [];
if (!empty($user['address'])) {
    $rawAddr = is_string($user['address']) ? (json_decode($user['address'], true) ?: []) : (array)$user['address'];
}
if (isset($rawAddr['billing']) || isset($rawAddr['shipping'])) {
    $billing = is_array($rawAddr['billing'] ?? null) ? $rawAddr['billing'] : [];
    $shipping = is_array($rawAddr['shipping'] ?? null) ? $rawAddr['shipping'] : [];
} else {
    $billing = $rawAddr;
    $shipping = $rawAddr;
}
$wishProducts = ashwa_wishlist_products((int)$user['id']);
$policy = ashwa_return_policy();
$reasons = ashwa_return_reasons();
$first = $user['name'] ? explode(' ', trim((string)$user['name']))[0] : 'there';
$initials = strtoupper(substr(preg_replace('/\s+/', '', (string)($user['name'] ?: 'U')), 0, 2));
$avatarUrl = ashwa_media_url($user['avatar'] ?? null);
$tabUrl = static function (string $id, array $extra = []) {
    $q = array_merge(['tab' => $id], $extra);
    return ashwa_url('account?' . http_build_query($q));
};
$fmtAddr = static function (array $a): string {
    $parts = array_filter([
        (string)($a['line1'] ?? ''),
        (string)($a['landmark'] ?? ''),
        trim(((string)($a['city'] ?? '')) . ((($a['pincode'] ?? '') !== '') ? ' — ' . $a['pincode'] : '')),
        (string)($a['state'] ?? ''),
    ], static fn($x) => $x !== '');
    return implode("\n", $parts);
};
$viewOrder = null;
if ($tab === 'view-order' && $orderNo !== '') {
    foreach ($orders as $o) {
        if ((string)$o['order_no'] === $orderNo) {
            $viewOrder = $o;
            break;
        }
    }
}
$heading = $tab === 'view-order' ? ('Order #' . ($orderNo !== '' ? $orderNo : '')) : ($nav[$tab][0] ?? 'Dashboard');
?>
<section class="account-page relative mx-auto max-w-6xl px-3 pt-6 pb-20 sm:px-6 sm:pt-10">
  <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-64" style="background:radial-gradient(ellipse at 20% 0%,rgba(10,15,31,.06),transparent 55%)"></div>

  <?php if ($returnFlash): ?><p class="mb-5 rounded-2xl border border-emerald-500/25 bg-emerald-500/[.06] px-4 py-3 text-sm font-semibold text-emerald-800"><?= e($returnFlash) ?></p><?php endif; ?>
  <?php if ($accountError): ?><p class="mb-5 rounded-2xl border border-red-500/25 bg-red-500/[.06] px-4 py-3 text-sm font-semibold text-red-600"><?= e($accountError) ?></p><?php endif; ?>

  <div class="account-mobile-nav lg:hidden">
    <form method="get" action="<?= e(ashwa_url('account')) ?>">
      <select name="tab" onchange="this.form.submit()" class="w-full appearance-none rounded-2xl border border-border bg-card px-4 py-3.5 text-sm font-semibold outline-none">
        <?php foreach ($nav as $id => [$lab]): ?>
          <option value="<?= e($id) ?>" <?= ($tab === $id || ($tab === 'view-order' && $id === 'orders')) ? 'selected' : '' ?>><?= e($lab) ?></option>
        <?php endforeach; ?>
      </select>
    </form>
  </div>

  <div class="account-layout mt-6">
    <aside class="account-aside">
      <div class="account-shell sticky top-24 overflow-hidden">
        <div class="border-b border-border px-4 py-4" style="background:color-mix(in oklab, var(--foreground) 1.5%, transparent)">
          <p class="text-[10px] font-bold tracking-[0.2em] text-muted">MY ACCOUNT</p>
          <p class="mt-1 truncate text-sm font-semibold"><?= e($user['name'] ?: 'Shopper') ?></p>
        </div>
        <nav class="space-y-0.5 p-2.5">
          <?php foreach ($nav as $id => [$lab, $icon]):
            $on = $tab === $id || ($id === 'orders' && $tab === 'view-order');
          ?>
            <a href="<?= e($tabUrl($id)) ?>" class="account-nav-btn flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-[13.5px] font-semibold transition <?= $on ? 'account-nav-on' : 'text-muted hover:bg-foreground/[.035] hover:text-foreground' ?>"><?= ashwa_icon($icon, 'size-4') ?><?= e($lab) ?></a>
          <?php endforeach; ?>
          <div class="my-2 border-t border-border"></div>
          <form method="post" action="<?= e(ashwa_url('logout')) ?>">
            <?= ashwa_csrf_field() ?>
            <button class="flex w-full items-center gap-3 rounded-xl px-3 py-2.5 text-left text-[13.5px] font-semibold text-red-500/90 hover:bg-red-500/[.06]" type="submit"><?= ashwa_icon('log-out', 'size-4') ?> Log out</button>
          </form>
        </nav>
      </div>
    </aside>

    <div class="account-main min-w-0">
      <div class="account-panel-in">
      <?php if ($tab === 'dashboard'): ?>
        <div class="<?= e($card) ?> p-6 sm:p-8">
          <p class="text-[10px] font-bold tracking-[0.22em] text-muted">DASHBOARD</p>
          <h1 class="mt-2 font-display text-[1.85rem] leading-tight font-extrabold tracking-tight sm:text-[2.1rem]">
            Hello <?= e($first) ?>
            <span class="text-base font-semibold text-muted sm:text-lg">
              (not <?= e($first) ?>?
              <form method="post" action="<?= e(ashwa_url('logout')) ?>" class="inline"><?= ashwa_csrf_field() ?><button type="submit" class="font-semibold text-foreground underline underline-offset-4">Log out</button></form>)
            </span>
          </h1>
          <p class="mt-3 max-w-2xl text-sm leading-relaxed text-muted">
            From your account dashboard you can view your
            <a class="font-semibold text-foreground underline-offset-4 hover:underline" href="<?= e($tabUrl('orders')) ?>">recent orders</a>,
            manage your
            <a class="font-semibold text-foreground underline-offset-4 hover:underline" href="<?= e($tabUrl('addresses')) ?>">shipping and billing addresses</a>,
            and
            <a class="font-semibold text-foreground underline-offset-4 hover:underline" href="<?= e($tabUrl('details')) ?>">edit your password and account details</a>.
          </p>
        </div>
        <?php if ($orders): ?>
          <div class="mt-6">
            <div class="mb-3 flex items-end justify-between gap-3">
              <p class="text-[10px] font-bold tracking-[0.2em] text-muted">RECENT ORDERS</p>
              <a href="<?= e($tabUrl('orders')) ?>" class="text-xs font-bold text-muted hover:text-foreground">View all</a>
            </div>
            <?php $list = array_slice($orders, 0, 5); require ASHWA_ROOT . '/templates/partials/account-orders-table.php'; ?>
          </div>
        <?php endif; ?>

      <?php elseif ($tab === 'orders'): ?>
        <h1 class="mb-4 font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Orders</h1>
        <?php if (!$orders): ?>
          <div class="account-empty px-8 py-14 text-center">
            <span class="mx-auto grid size-14 place-items-center rounded-full border border-border bg-card"><?= ashwa_icon('shopping-bag', 'size-6 text-muted') ?></span>
            <p class="mt-5 font-display text-xl font-extrabold">No orders yet</p>
            <p class="mt-2 text-sm text-muted">When you place an order, it shows up here.</p>
            <a href="<?= e(ashwa_url('shop')) ?>" class="mt-6 inline-block rounded-pill bg-foreground px-6 py-2.5 text-sm font-bold text-background">Start shopping</a>
          </div>
        <?php else: $list = $orders; require ASHWA_ROOT . '/templates/partials/account-orders-table.php'; endif; ?>

      <?php elseif ($tab === 'view-order'): ?>
        <a href="<?= e($tabUrl('orders')) ?>" class="mb-4 inline-block text-xs font-bold text-muted hover:text-foreground">← Back to orders</a>
        <?php if (!$viewOrder): ?>
          <div class="account-empty px-8 py-14 text-center">
            <p class="font-display text-xl font-extrabold">Order not found</p>
            <p class="mt-2 text-sm text-muted">That order isn’t on this account.</p>
          </div>
        <?php else:
          $o = $viewOrder;
          $st = (string)($o['status'] ?? 'new');
          $log = !empty($o['status_log']) ? (is_string($o['status_log']) ? (json_decode($o['status_log'], true) ?: []) : (array)$o['status_log']) : [];
          $items = ashwa_order_items_with_images($o['items'] ?? '[]');
          $gate = ashwa_can_request_return($st, $policy, $log, (string)($o['created_at'] ?? null));
          $flow = ashwa_order_flow();
          $curIdx = array_search($st, $flow, true);
          $showTimeline = $curIdx !== false && !in_array($st, ['cancelled', 'returned', 'return_requested'], true);
          $stamps = [];
          foreach ($log as $l) { if (!empty($l['s'])) $stamps[(string)$l['s']] = (string)($l['at'] ?? ''); }
          $ship = !empty($o['ship']) ? (is_string($o['ship']) ? (json_decode($o['ship'], true) ?: []) : (array)$o['ship']) : [];
          $trk = $ship['tracking'] ?? null;
          $retReq = null;
          for ($i = count($log) - 1; $i >= 0; $i--) {
              if (($log[$i]['s'] ?? '') === 'return_requested') { $retReq = $log[$i]; break; }
          }
        ?>
          <article class="<?= e($card) ?> p-5 sm:p-7">
            <div class="flex flex-wrap items-start justify-between gap-3">
              <div>
                <p class="text-[10px] font-bold tracking-[0.18em] text-muted">ORDER DETAILS</p>
                <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight">#<?= e($o['order_no']) ?></h2>
                <p class="mt-1 text-sm text-muted">Placed <?= e(date('d M Y', strtotime((string)$o['created_at']))) ?> · <?= e(strtoupper((string)$o['pay_method'])) ?></p>
              </div>
              <span class="inline-flex rounded-full px-3 py-1.5 text-xs font-bold <?= e(ashwa_order_color($st)) ?>"><?= e(ashwa_order_label($st)) ?></span>
            </div>
            <?php if ($showTimeline): ?>
              <ol class="mt-7 grid grid-cols-2 gap-3 sm:grid-cols-4">
                <?php foreach (['new', 'confirmed', 'shipped', 'delivered'] as $step):
                  $done = array_search($step, $flow, true) <= $curIdx;
                  $t = $stamps[$step] ?? '';
                ?>
                  <li class="rounded-2xl border border-border px-3 py-3 text-center" style="background:color-mix(in oklab, var(--foreground) 1.5%, transparent)">
                    <span class="mx-auto mb-2 block size-2.5 rounded-full <?= $done ? 'bg-emerald-500' : 'bg-border' ?>"></span>
                    <span class="block text-[11px] font-bold <?= $done ? '' : 'text-muted' ?>"><?= e(ashwa_order_label($step)) ?></span>
                    <?php if ($done && $t): ?><span class="text-[10px] text-muted"><?= e(ashwa_order_when($t)) ?></span><?php endif; ?>
                  </li>
                <?php endforeach; ?>
              </ol>
            <?php endif; ?>
            <div class="mt-6 space-y-1 border-t border-border pt-5">
              <?php foreach ($items as $i):
                  $img = $i['image_url'] ?? null;
              ?>
                <div class="flex items-center gap-3 py-2.5 text-sm">
                  <div class="h-16 w-14 shrink-0 overflow-hidden rounded-xl bg-foreground/[.04] ring-1 ring-border/70">
                    <?php if ($img): ?>
                      <img src="<?= e($img) ?>" alt="" class="size-full object-cover" loading="lazy">
                    <?php else: ?>
                      <span class="grid size-full place-items-center text-[11px] font-bold text-muted">—</span>
                    <?php endif; ?>
                  </div>
                  <div class="min-w-0 flex-1">
                    <p class="font-semibold leading-snug"><?= e((string)($i['name'] ?? 'Item')) ?></p>
                    <?php if (!empty($i['variant'])): ?><p class="mt-0.5 text-xs text-muted"><?= e((string)$i['variant']) ?></p><?php endif; ?>
                    <p class="mt-1 text-xs text-muted">Qty <?= (int)($i['qty'] ?? 1) ?></p>
                  </div>
                  <p class="shrink-0 font-semibold"><?= e(ashwa_rupee(((float)($i['price'] ?? 0)) * (int)($i['qty'] ?? 1))) ?></p>
                </div>
              <?php endforeach; ?>
              <div class="flex justify-between border-t border-border pt-3 font-display text-lg font-extrabold">
                <span>Total</span><span><?= e(ashwa_rupee($o['total'] ?? $o['subtotal'] ?? 0)) ?></span>
              </div>
            </div>
            <?php if (!empty($trk['number']) || !empty($ship['awb'])):
              $awb = (string)($trk['number'] ?? $ship['awb'] ?? '');
              $courier = (string)($trk['courier'] ?? $ship['courier'] ?? 'Courier');
              $url = (string)($trk['url'] ?? '');
              if ($url === '' && $awb !== '' && function_exists('ashwa_sr_track_url')) {
                  $url = ashwa_sr_track_url($awb);
              }
            ?>
              <div class="mt-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border px-4 py-3.5" style="background:color-mix(in oklab, var(--foreground) 2%, transparent)">
                <div>
                  <p class="font-semibold"><?= e($courier) ?></p>
                  <p class="text-xs text-muted">AWB <span class="font-mono font-semibold text-foreground"><?= e($awb) ?></span></p>
                  <?php if (!empty($ship['etd'])): ?><p class="mt-1 text-xs text-muted">Expected <?= e(ashwa_order_when((string)$ship['etd'])) ?></p><?php endif; ?>
                </div>
                <?php if ($url !== ''): ?><a href="<?= e($url) ?>" target="_blank" rel="noopener" class="rounded-pill bg-foreground px-4 py-2 text-xs font-bold text-background">Track</a><?php endif; ?>
              </div>
            <?php endif; ?>
            <div class="mt-5 flex flex-wrap gap-2">
              <?php
                $orderDownloads = ashwa_order_downloads($o);
                $orderDlPending = ashwa_order_has_pending_digital($o);
              ?>
              <?php if ($orderDownloads): ?>
                <div class="mt-4 rounded-2xl border border-border px-4 py-3">
                  <p class="text-xs font-bold tracking-wide text-muted uppercase">Downloads</p>
                  <ul class="mt-2 space-y-1.5">
                    <?php foreach ($orderDownloads as $d): ?>
                      <li><a href="<?= e($d['url']) ?>" class="inline-flex items-center gap-1.5 text-sm font-semibold underline underline-offset-2"><?= ashwa_icon('download', 'size-3.5') ?> <?= e($d['name']) ?></a></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php elseif ($orderDlPending): ?>
                <p class="mt-4 rounded-2xl bg-amber-500/10 px-4 py-3 text-xs text-amber-800">Digital downloads unlock after payment is confirmed.</p>
              <?php endif; ?>
              <a href="<?= e(ashwa_url('invoice/' . rawurlencode((string)$o['order_no']) . '.pdf')) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-pill border border-border px-4 py-2 text-xs font-bold"><?= ashwa_icon('file-text', 'size-3.5') ?> Invoice</a>
            </div>
            <?php if ($retReq): ?>
              <div class="mt-5 rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-4 py-3.5">
                <p class="text-sm font-semibold text-amber-900">Return requested</p>
                <p class="mt-1 text-xs text-amber-900/80"><?= e(ashwa_return_reason_label((string)($retReq['reason'] ?? ''))) ?><?= !empty($retReq['message']) ? ' · ' . e((string)$retReq['message']) : '' ?></p>
              </div>
            <?php endif; ?>
            <?php if (!empty($gate['ok']) && !$retReq): ?>
              <div class="mt-5" data-return-wrap>
                <button type="button" data-return-open class="inline-flex items-center gap-2 rounded-full border border-border bg-background px-4 py-2 text-xs font-bold"><?= ashwa_icon('rotate-ccw', 'size-3.5') ?> Request return · <?= (int)$gate['left'] ?>d left</button>
                <form method="post" action="<?= e($tabUrl('view-order', ['order' => (string)$o['order_no']])) ?>" class="mt-3 hidden space-y-3 rounded-2xl border border-border p-4" data-return-form style="background:color-mix(in oklab, var(--foreground) 2%, transparent)">
                  <?= ashwa_csrf_field() ?>
                  <input type="hidden" name="action" value="return_request">
                  <input type="hidden" name="order_no" value="<?= e($o['order_no']) ?>">
                  <label class="block"><span class="mb-1.5 block text-[12px] font-semibold text-muted">Reason</span>
                    <select name="reason" required class="w-full appearance-none rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm">
                      <option value="" disabled selected>Select a reason</option>
                      <?php foreach ($reasons as $rid => $lab): ?><option value="<?= e($rid) ?>"><?= e($lab) ?></option><?php endforeach; ?>
                    </select>
                  </label>
                  <label class="block"><span class="mb-1.5 block text-[12px] font-semibold text-muted">Message</span>
                    <textarea name="message" rows="3" maxlength="500" class="w-full resize-none rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm"></textarea>
                  </label>
                  <button type="submit" class="inline-flex w-full items-center justify-center rounded-full bg-foreground px-4 py-2.5 text-sm font-bold text-background">Submit return request</button>
                </form>
              </div>
            <?php endif; ?>
          </article>
        <?php endif; ?>

      <?php elseif ($tab === 'track'): ?>
        <?php
          $embedded = true;
          $formAction = ashwa_url('track');
          $prefOrder = $prefOrder ?? ((string)($_GET['q'] ?? '') ?: (string)($orders[0]['order_no'] ?? ''));
          $prefContact = $prefContact ?? (string)($user['phone'] ?? $user['email'] ?? '');
          $trackError = $trackError ?? null;
          $trackOrder = $trackOrder ?? null;
          require ASHWA_ROOT . '/templates/partials/public-track.php';
        ?>

      <?php elseif ($tab === 'wishlist'): ?>
        <h1 class="mb-4 font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Wishlist <span class="text-base font-semibold text-muted" data-account-wish-count>· <?= count($wishProducts) ?></span></h1>
        <div class="account-empty px-8 py-14 text-center <?= $wishProducts ? 'hidden' : '' ?>" data-account-wish-empty>
          <span class="mx-auto grid size-14 place-items-center rounded-full border border-border bg-card text-foreground/40"><?= ashwa_icon('heart', 'size-6') ?></span>
          <p class="mt-5 font-display text-xl font-extrabold">Nothing saved yet</p>
          <p class="mt-2 text-sm text-muted">Tap the heart on any product to save it here.</p>
          <a href="<?= e(ashwa_url('shop')) ?>" class="mt-6 inline-block rounded-pill bg-foreground px-6 py-2.5 text-sm font-bold text-background">Keep shopping</a>
        </div>
        <div class="grid grid-cols-2 gap-x-3 gap-y-6 sm:grid-cols-3 sm:gap-x-5 <?= $wishProducts ? '' : 'hidden' ?>" data-account-wishlist>
          <?php foreach ($wishProducts as $p): $wished = true; echo '<div data-wish-card data-product-id="' . (int)$p['id'] . '">'; require ASHWA_ROOT . '/templates/partials/product-card.php'; echo '</div>'; endforeach; ?>
        </div>

      <?php elseif ($tab === 'addresses'): ?>
        <h1 class="mb-4 font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Addresses</h1>
        <?php if ($edit !== ''):
          $a = $edit === 'billing' ? $billing : $shipping;
        ?>
          <form method="post" action="<?= e(ashwa_url('account')) ?>" class="max-w-xl space-y-4 <?= e($card) ?> p-5 sm:p-7">
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="save_address">
            <input type="hidden" name="tab" value="addresses">
            <input type="hidden" name="kind" value="<?= e($edit) ?>">
            <div class="flex items-center justify-between gap-3">
              <p class="font-display text-lg font-bold"><?= $edit === 'billing' ? 'Billing address' : 'Shipping address' ?></p>
              <a href="<?= e($tabUrl('addresses')) ?>" class="text-xs font-bold text-muted hover:text-foreground">Cancel</a>
            </div>
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">Address line</span><input class="<?= e($field) ?>" name="line1" required value="<?= e((string)($a['line1'] ?? '')) ?>"></label>
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">Landmark</span><input class="<?= e($field) ?>" name="landmark" value="<?= e((string)($a['landmark'] ?? '')) ?>"></label>
            <div class="grid gap-3 sm:grid-cols-2">
              <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">City</span><input class="<?= e($field) ?>" name="city" required value="<?= e((string)($a['city'] ?? '')) ?>"></label>
              <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">PIN</span><input class="<?= e($field) ?>" name="pincode" required pattern="\d{6}" maxlength="6" value="<?= e((string)($a['pincode'] ?? '')) ?>"></label>
            </div>
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">State</span><input class="<?= e($field) ?>" name="state" required value="<?= e((string)($a['state'] ?? '')) ?>"></label>
            <button class="w-full rounded-pill bg-foreground py-3 text-sm font-bold text-background" type="submit">Save address</button>
          </form>
        <?php else: ?>
          <div class="grid gap-4 md:grid-cols-2">
            <?php foreach (['billing' => $billing, 'shipping' => $shipping] as $kind => $a):
              $text = $fmtAddr($a);
            ?>
              <div class="<?= e($card) ?> p-5 sm:p-6">
                <div class="flex items-start justify-between gap-3">
                  <p class="text-[10px] font-bold tracking-[0.18em] text-muted"><?= strtoupper($kind) ?> ADDRESS</p>
                  <a href="<?= e($tabUrl('addresses', ['edit' => $kind])) ?>" class="text-xs font-bold underline-offset-4 hover:underline">Edit</a>
                </div>
                <?php if ($text !== ''): ?>
                  <p class="mt-3 whitespace-pre-line text-sm leading-relaxed"><?= e($text) ?></p>
                <?php else: ?>
                  <p class="mt-3 text-sm text-muted">You have not set up this address yet.</p>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

      <?php else: /* details */ ?>
        <h1 class="mb-4 font-display text-[1.45rem] font-extrabold tracking-tight sm:text-[1.6rem]">Account details</h1>
        <div class="max-w-xl space-y-5">
          <form method="post" enctype="multipart/form-data" action="<?= e(ashwa_url('account')) ?>" class="<?= e($card) ?> space-y-4 p-5 sm:p-7">
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="save_avatar">
            <div class="flex items-center gap-4">
              <span class="grid size-20 place-items-center overflow-hidden rounded-full bg-[#0b0d12] text-lg font-bold text-white ring-4 ring-background">
                <?php if ($avatarUrl): ?><img src="<?= e($avatarUrl) ?>" alt="" class="size-full object-cover"><?php else: ?><?= e($initials) ?><?php endif; ?>
              </span>
              <div>
                <label class="inline-flex cursor-pointer items-center gap-2 rounded-pill border border-border px-4 py-2 text-sm font-semibold">
                  <?= ashwa_icon('camera', 'size-4') ?> Change photo
                  <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" class="hidden" onchange="this.form.submit()">
                </label>
                <p class="mt-1.5 text-xs text-muted">Display picture · JPG, PNG or WebP</p>
              </div>
            </div>
          </form>
          <form method="post" action="<?= e(ashwa_url('account')) ?>" class="<?= e($card) ?> space-y-4 p-5 sm:p-7">
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="save_profile">
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">Full name</span><input class="<?= e($field) ?>" name="name" required value="<?= e((string)$user['name']) ?>"></label>
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">Display name</span><input class="<?= e($field) ?> opacity-70" disabled value="<?= e((string)$user['name']) ?>"></label>
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">Email</span><input class="<?= e($field) ?> opacity-70" disabled value="<?= e((string)($user['email'] ?: '—')) ?>"></label>
            <label class="block"><span class="mb-1.5 block text-xs font-medium text-muted">Mobile</span><input class="<?= e($field) ?> opacity-70" disabled value="<?= e((string)($user['phone'] ?: '—')) ?>"></label>
            <button class="w-full rounded-pill bg-foreground py-3 text-sm font-bold text-background" type="submit">Save changes</button>
          </form>
          <form method="post" action="<?= e(ashwa_url('account')) ?>" class="<?= e($card) ?> space-y-4 p-5 sm:p-7">
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="save_password">
            <p class="font-display text-lg font-bold tracking-tight">Password change</p>
            <p class="text-sm text-muted">Current / new / confirm — same page as WooCommerce.</p>
            <input class="<?= e($field) ?>" type="password" name="current" placeholder="Current password" autocomplete="current-password">
            <input class="<?= e($field) ?>" type="password" name="password" minlength="8" placeholder="New password (8+ characters)" autocomplete="new-password">
            <input class="<?= e($field) ?>" type="password" name="password2" minlength="8" placeholder="Confirm new password" autocomplete="new-password">
            <button class="w-full rounded-pill bg-foreground py-3 text-sm font-bold text-background" type="submit">Save password</button>
          </form>
        </div>
      <?php endif; ?>
      </div>
    </div>
  </div>
</section>
<script>
(function(){
  document.querySelectorAll('[data-return-wrap]').forEach(function(wrap){
    var btn = wrap.querySelector('[data-return-open]');
    var form = wrap.querySelector('[data-return-form]');
    if (!form || !btn) return;
    btn.addEventListener('click', function(){ form.classList.remove('hidden'); btn.classList.add('hidden'); });
  });
})();
</script>
