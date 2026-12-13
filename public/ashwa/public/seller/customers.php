<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$me = ashwa_current_user();
$ut = ashwa_table('users');
$ot = ashwa_table('orders');
$tt = ashwa_table('user_tokens');
$wt = ashwa_table('wishlist_items');
$card = ashwa_ui_card();

$q = trim((string)($_GET['q'] ?? ''));
$statusFilter = ashwa_str($_GET['status'] ?? 'all', 12);
$viewId = (int)($_GET['id'] ?? 0);
$focusOrder = (int)($_GET['order'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = ashwa_str($_POST['action'] ?? '', 20);
    $row = $id ? ashwa_fetch("SELECT * FROM `{$ut}` WHERE id=? AND role='customer' LIMIT 1", [$id]) : null;
    if (!$row) {
        ashwa_flash('error', 'Customer not found.');
        ashwa_redirect(ashwa_url('seller/customers.php'));
    }
    if ((int)$row['id'] === (int)($me['id'] ?? 0)) {
        ashwa_flash('error', 'You can’t change your own seller account here.');
        ashwa_redirect(ashwa_url('seller/customers.php?id=' . $id));
    }

    if ($action === 'disable') {
        ashwa_exec("UPDATE `{$ut}` SET status='blocked' WHERE id=? AND role='customer'", [$id]);
        ashwa_force_logout_user($id);
        ashwa_flash('ok', 'Account disabled and logged out everywhere.');
    } elseif ($action === 'enable') {
        ashwa_exec("UPDATE `{$ut}` SET status='active' WHERE id=? AND role='customer'", [$id]);
        ashwa_flash('ok', 'Account enabled.');
    } elseif ($action === 'logout') {
        ashwa_force_logout_user($id);
        ashwa_flash('ok', 'All sessions cleared — they’ll need to log in again.');
    } elseif ($action === 'clear') {
        ashwa_exec("UPDATE `{$ut}` SET address=NULL, avatar=NULL WHERE id=? AND role='customer'", [$id]);
        try {
            ashwa_exec("DELETE FROM `{$tt}` WHERE user_id=?", [$id]);
        } catch (Throwable $e) {
        }
        try {
            ashwa_exec("DELETE FROM `{$wt}` WHERE user_id=?", [$id]);
        } catch (Throwable $e) {
        }
        ashwa_force_logout_user($id);
        ashwa_flash('ok', 'Profile data cleared (address, avatar, tokens, wishlist) and sessions wiped.');
    } elseif ($action === 'delete') {
        ashwa_exec("UPDATE `{$ot}` SET customer_id=NULL WHERE customer_id=?", [$id]);
        try {
            ashwa_exec("DELETE FROM `{$tt}` WHERE user_id=?", [$id]);
        } catch (Throwable $e) {
        }
        try {
            ashwa_exec("DELETE FROM `{$wt}` WHERE user_id=?", [$id]);
        } catch (Throwable $e) {
        }
        try {
            $rt = ashwa_table('product_reviews');
            ashwa_exec("UPDATE `{$rt}` SET user_id=NULL WHERE user_id=?", [$id]);
        } catch (Throwable $e) {
        }
        ashwa_exec("DELETE FROM `{$ut}` WHERE id=? AND role='customer'", [$id]);
        ashwa_flash('ok', 'Account deleted. Past orders kept (unlinked).');
        ashwa_redirect(ashwa_url('seller/customers.php'));
    }
    ashwa_redirect(ashwa_url('seller/customers.php?id=' . $id));
}

$where = ["role='customer'"];
$params = [];
if ($statusFilter === 'active' || $statusFilter === 'blocked') {
    $where[] = 'status=?';
    $params[] = $statusFilter;
}
if ($q !== '') {
    $where[] = '(email LIKE ? OR name LIKE ? OR phone LIKE ?)';
    $like = '%' . $q . '%';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}
$sql = 'SELECT u.*, (SELECT COUNT(*) FROM `' . $ot . '` o WHERE o.customer_id=u.id) AS order_count, (SELECT COALESCE(SUM(o.total),0) FROM `' . $ot . '` o WHERE o.customer_id=u.id) AS order_total FROM `' . $ut . '` u WHERE ' . implode(' AND ', $where) . ' ORDER BY u.id DESC LIMIT 200';
$customers = ashwa_fetch_all($sql, $params);

$counts = [
    'all' => (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$ut}` WHERE role='customer'")['n'] ?? 0),
    'active' => (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$ut}` WHERE role='customer' AND status='active'")['n'] ?? 0),
    'blocked' => (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$ut}` WHERE role='customer' AND status='blocked'")['n'] ?? 0),
];

$view = null;
$orders = [];
$returns = [];
$tokenCount = 0;
$focus = null;
$reasonLabels = [
    'size' => 'Size / fit issue',
    'damaged' => 'Damaged / defective',
    'wrong' => 'Wrong item',
    'quality' => 'Quality not as expected',
    'other' => 'Other',
];

if ($viewId > 0) {
    $view = ashwa_fetch("SELECT * FROM `{$ut}` WHERE id=? AND role='customer' LIMIT 1", [$viewId]);
    if ($view) {
        $orders = ashwa_fetch_all(
            "SELECT id, order_no, total, status, pay_status, pay_method, created_at, phone, email, name, address, city, state, pincode, items, status_log, shipping, discount, coupon_code, note, ship
             FROM `{$ot}` WHERE customer_id=? ORDER BY id DESC LIMIT 50",
            [$viewId]
        );
        foreach ($orders as &$o) {
            $log = json_decode((string)($o['status_log'] ?? '[]'), true);
            if (!is_array($log)) {
                $log = [];
            }
            $o['_log'] = $log;
            $o['_items'] = json_decode((string)($o['items'] ?? '[]'), true);
            if (!is_array($o['_items'])) {
                $o['_items'] = [];
            }
            $req = null;
            foreach (array_reverse($log) as $entry) {
                if (($entry['s'] ?? '') === 'return_requested') {
                    $req = $entry;
                    break;
                }
            }
            $o['_return'] = $req;
            $addrParts = array_filter([
                (string)($o['address'] ?? ''),
                (string)($o['city'] ?? ''),
                (string)($o['state'] ?? ''),
                (string)($o['pincode'] ?? ''),
            ]);
            $o['_addr'] = implode(', ', $addrParts);
            if (in_array((string)$o['status'], ['return_requested', 'returned'], true)) {
                $returns[] = $o;
            }
            if ($focusOrder > 0 && (int)$o['id'] === $focusOrder) {
                $focus = $o;
            }
        }
        unset($o);
        try {
            $tokenCount = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$tt}` WHERE user_id=? AND used_at IS NULL AND expires_at > NOW()", [$viewId])['n'] ?? 0);
        } catch (Throwable $e) {
            $tokenCount = 0;
        }
    }
}

$listQs = http_build_query(array_filter([
    'q' => $q !== '' ? $q : null,
    'status' => $statusFilter !== 'all' ? $statusFilter : null,
]));
$closeHref = ashwa_url('seller/customers.php' . ($listQs !== '' ? ('?' . $listQs) : ''));

$pageTitle = 'Customers';
ob_start();
?>
<div class="space-y-4">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Customers</h1>
      <p class="mt-1 text-sm text-muted">Click a customer for a side panel — profile, address, orders &amp; returns.</p>
    </div>
    <p class="rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-bold"><?= (int)$counts['all'] ?> accounts</p>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="get" class="flex flex-wrap gap-2">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name, email, phone" class="min-w-[220px] flex-1 rounded-xl border border-border bg-background px-3.5 py-2.5 text-sm outline-none focus:border-accent">
    <?php if ($statusFilter !== 'all'): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
    <button class="rounded-xl bg-foreground px-4 py-2.5 text-sm font-bold text-background" type="submit">Search</button>
  </form>

  <div class="flex gap-2 overflow-x-auto pb-1">
    <?php foreach (['all' => 'All', 'active' => 'Active', 'blocked' => 'Disabled'] as $k => $lab):
      $on = $statusFilter === $k;
      $href = ashwa_url('seller/customers.php?' . http_build_query(array_filter(['status' => $k === 'all' ? null : $k, 'q' => $q !== '' ? $q : null])));
    ?>
      <a href="<?= e($href) ?>" class="shrink-0 rounded-full border px-4 py-2 text-[13px] font-semibold <?= $on ? 'border-foreground bg-foreground text-background' : 'border-border bg-card text-muted' ?>"><?= e($lab) ?> (<?= (int)$counts[$k] ?>)</a>
    <?php endforeach; ?>
  </div>

  <?php if (!$customers): ?>
    <div class="<?= e($card) ?> p-10 text-center">
      <p class="font-semibold">No customer accounts yet</p>
      <p class="mt-1 text-sm text-muted">When shoppers register or check out with an account, they show up here.</p>
    </div>
  <?php else: ?>
    <div class="<?= e($card) ?> overflow-hidden">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-border bg-foreground/[.03] text-[11px] font-bold tracking-wider text-muted uppercase">
          <tr>
            <th class="px-4 py-3">Customer</th>
            <th class="hidden px-4 py-3 sm:table-cell">Phone</th>
            <th class="px-4 py-3">Orders</th>
            <th class="hidden px-4 py-3 md:table-cell">Last login</th>
            <th class="px-4 py-3">Status</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-border">
          <?php foreach ($customers as $c):
            $st = (string)($c['status'] ?? 'active');
            $href = ashwa_url('seller/customers.php?' . http_build_query(array_filter([
              'id' => (int)$c['id'],
              'q' => $q !== '' ? $q : null,
              'status' => $statusFilter !== 'all' ? $statusFilter : null,
            ])));
          ?>
            <tr class="hover:bg-foreground/[.02] <?= $viewId === (int)$c['id'] ? 'bg-accent/5' : '' ?>">
              <td class="px-4 py-3">
                <a href="<?= e($href) ?>" class="font-semibold hover:underline"><?= e($c['name'] ?: 'Customer') ?></a>
                <p class="text-xs text-muted"><?= e((string)($c['email'] ?: '—')) ?></p>
              </td>
              <td class="hidden px-4 py-3 text-muted sm:table-cell"><?= e((string)($c['phone'] ?: '—')) ?></td>
              <td class="px-4 py-3">
                <span class="font-semibold"><?= (int)$c['order_count'] ?></span>
                <?php if ((float)$c['order_total'] > 0): ?><span class="text-xs text-muted"> · ₹<?= e(number_format((float)$c['order_total'], 0)) ?></span><?php endif; ?>
              </td>
              <td class="hidden px-4 py-3 text-xs text-muted md:table-cell"><?= $c['last_login'] ? e(date('d M Y', strtotime((string)$c['last_login']))) : '—' ?></td>
              <td class="px-4 py-3"><span class="rounded-full px-2 py-0.5 text-[11px] font-bold <?= $st === 'active' ? 'bg-emerald-500/10 text-emerald-700' : 'bg-red-500/10 text-red-600' ?>"><?= e($st === 'active' ? 'Active' : 'Off') ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<?php if ($view):
  $addr = json_decode((string)($view['address'] ?? ''), true);
  if (!is_array($addr)) {
      $addr = [];
  }
  $billing = is_array($addr['billing'] ?? null) ? $addr['billing'] : $addr;
  $savedAddr = trim(implode(', ', array_filter([
      (string)($billing['line1'] ?? $billing['address'] ?? ''),
      (string)($billing['landmark'] ?? ''),
      (string)($billing['city'] ?? ''),
      (string)($billing['state'] ?? ''),
      (string)($billing['pincode'] ?? ''),
  ])));
  $st = (string)($view['status'] ?? 'active');
  $backToCustomer = ashwa_url('seller/customers.php?' . http_build_query(array_filter([
      'id' => (int)$view['id'],
      'q' => $q !== '' ? $q : null,
      'status' => $statusFilter !== 'all' ? $statusFilter : null,
  ])));
?>
  <div class="fixed inset-0 z-[80] flex justify-end bg-black/40 backdrop-blur-[2px]" data-customer-drawer>
    <div class="absolute inset-0" onclick="location.href=<?= json_encode($closeHref) ?>"></div>
    <aside class="relative flex h-full w-full flex-col bg-background shadow-[-30px_0_80px_-20px_rgba(0,0,0,.35)] sm:max-w-xl sm:border-l sm:border-border">
      <header class="flex items-center gap-3 border-b border-border px-4 py-3">
        <?php if ($focus): ?>
          <a href="<?= e($backToCustomer) ?>" class="grid size-10 place-items-center rounded-full hover:bg-foreground/5" aria-label="Back"><?= ashwa_icon('chevron-left', 'size-5') ?></a>
          <div class="min-w-0 flex-1">
            <h2 class="font-display text-lg font-bold">Order #<?= e((string)$focus['order_no']) ?></h2>
            <p class="text-xs text-muted"><?= e(date('d M Y H:i', strtotime((string)$focus['created_at']))) ?></p>
          </div>
        <?php else: ?>
          <a href="<?= e($closeHref) ?>" class="grid size-10 place-items-center rounded-full hover:bg-foreground/5" aria-label="Close"><?= ashwa_icon('x', 'size-5') ?></a>
          <div class="min-w-0 flex-1">
            <p class="text-[11px] font-bold tracking-widest text-muted">ACCOUNT #<?= (int)$view['id'] ?></p>
            <h2 class="truncate font-display text-lg font-bold"><?= e($view['name'] ?: 'Customer') ?></h2>
          </div>
          <span class="rounded-full px-2.5 py-1 text-[11px] font-bold <?= $st === 'active' ? 'bg-emerald-500/10 text-emerald-700' : 'bg-red-500/10 text-red-600' ?>"><?= e($st === 'active' ? 'Active' : 'Disabled') ?></span>
        <?php endif; ?>
      </header>

      <div class="flex-1 space-y-5 overflow-y-auto px-4 py-5 sm:px-6">
        <?php if ($focus): ?>
          <div class="<?= e($card) ?> p-4">
            <p class="font-semibold"><?= e((string)($focus['name'] ?: $view['name'] ?: 'Customer')) ?></p>
            <p class="mt-1 text-sm text-muted whitespace-pre-line"><?= e((string)($focus['_addr'] ?: $savedAddr ?: '—')) ?></p>
            <p class="mt-2 text-sm text-muted"><?= e((string)($focus['phone'] ?: $view['phone'] ?: '—')) ?> · <?= e((string)($focus['email'] ?: $view['email'] ?: '—')) ?></p>
            <div class="mt-3 flex flex-wrap gap-2">
              <a href="<?= e(ashwa_url('seller/orders.php?id=' . (int)$focus['id'])) ?>" class="rounded-full border border-border px-4 py-2 text-xs font-bold">Open in Orders</a>
              <span class="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold capitalize"><?= e(str_replace('_', ' ', (string)$focus['status'])) ?></span>
              <span class="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold capitalize"><?= e((string)$focus['pay_status']) ?><?= !empty($focus['pay_method']) ? ' · ' . e((string)$focus['pay_method']) : '' ?></span>
            </div>
          </div>

          <div class="<?= e($card) ?> divide-y divide-border">
            <?php foreach ($focus['_items'] as $it):
              $qty = (int)($it['qty'] ?? 1);
              $price = (float)($it['price'] ?? 0);
            ?>
              <div class="flex justify-between gap-3 px-4 py-3 text-sm">
                <span><?= e((string)($it['name'] ?? 'Item')) ?><?= !empty($it['variant']) ? ' <span class="text-muted">· ' . e((string)$it['variant']) . '</span>' : '' ?> × <?= $qty ?></span>
                <b>₹<?= e(number_format($price * $qty, 0)) ?></b>
              </div>
            <?php endforeach; ?>
            <?php if ((float)($focus['discount'] ?? 0) > 0): ?>
              <div class="flex justify-between px-4 py-2.5 text-sm font-semibold text-emerald-600">
                <span>Coupon <?= e((string)($focus['coupon_code'] ?? '')) ?></span>
                <span>− ₹<?= e(number_format((float)$focus['discount'], 0)) ?></span>
              </div>
            <?php endif; ?>
            <?php if ((float)($focus['shipping'] ?? 0) > 0): ?>
              <div class="flex justify-between px-4 py-2.5 text-sm text-muted">
                <span>Shipping</span>
                <span>₹<?= e(number_format((float)$focus['shipping'], 0)) ?></span>
              </div>
            <?php endif; ?>
            <div class="flex justify-between px-4 py-3 font-display font-bold">
              <span>Total</span>
              <span>₹<?= e(number_format((float)$focus['total'], 0)) ?></span>
            </div>
          </div>

          <?php if (!empty($focus['_return'])):
            $rr = $focus['_return'];
            $rk = (string)($rr['reason'] ?? '');
          ?>
            <div class="rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-4 py-3.5">
              <p class="text-sm font-bold text-amber-900">Return request</p>
              <?php if ($rk !== ''): ?><p class="mt-1 text-sm text-amber-950"><?= e($reasonLabels[$rk] ?? $rk) ?></p><?php endif; ?>
              <?php if (!empty($rr['message'])): ?><p class="mt-1 text-sm text-amber-900/80 whitespace-pre-wrap"><?= e((string)$rr['message']) ?></p><?php endif; ?>
              <?php if (!empty($rr['at'])): ?><p class="mt-2 text-[11px] text-amber-900/55"><?= e(date('d M Y H:i', strtotime((string)$rr['at']))) ?></p><?php endif; ?>
            </div>
          <?php endif; ?>

          <?php if (!empty($focus['note'])): ?>
            <div class="<?= e($card) ?> p-4">
              <p class="text-xs font-bold tracking-widest text-muted">NOTE</p>
              <p class="mt-2 text-sm whitespace-pre-wrap"><?= e((string)$focus['note']) ?></p>
            </div>
          <?php endif; ?>

          <?php if (!empty($focus['_log'])): ?>
            <div class="<?= e($card) ?> p-4">
              <p class="mb-2 text-xs font-bold tracking-widest text-muted">STATUS LOG</p>
              <ol class="space-y-1.5 text-sm">
                <?php foreach ($focus['_log'] as $entry): ?>
                  <li class="flex justify-between gap-3">
                    <span class="font-semibold capitalize"><?= e(str_replace('_', ' ', (string)($entry['s'] ?? ''))) ?></span>
                    <span class="text-xs text-muted"><?= !empty($entry['at']) ? e(date('d M Y H:i', strtotime((string)$entry['at']))) : '—' ?></span>
                  </li>
                <?php endforeach; ?>
              </ol>
            </div>
          <?php endif; ?>

        <?php else: ?>
          <div class="<?= e($card) ?> space-y-2 p-4">
            <p class="text-xs font-bold tracking-widest text-muted">PROFILE</p>
            <p class="text-sm"><span class="text-muted">Email</span> · <?= e((string)($view['email'] ?: '—')) ?></p>
            <p class="text-sm"><span class="text-muted">Phone</span> · <?= e((string)($view['phone'] ?: '—')) ?></p>
            <p class="text-xs text-muted">Joined <?= e(date('d M Y', strtotime((string)$view['created_at']))) ?> · Last login <?= $view['last_login'] ? e(date('d M Y H:i', strtotime((string)$view['last_login']))) : 'never' ?></p>
            <p class="text-xs text-muted">Session v<?= (int)($view['session_ver'] ?? 1) ?> · Open OTP tokens: <?= $tokenCount ?></p>
          </div>

          <div class="<?= e($card) ?> p-4">
            <p class="text-xs font-bold tracking-widest text-muted">SAVED ADDRESS</p>
            <p class="mt-2 text-sm"><?= e($savedAddr !== '' ? $savedAddr : 'No saved address on the account.') ?></p>
          </div>

          <div class="flex flex-wrap gap-2">
            <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="action" value="logout"><button class="rounded-full border border-border px-4 py-2 text-xs font-bold" type="submit">Force logout</button></form>
            <?php if ($st === 'active'): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="action" value="disable"><button class="rounded-full border border-amber-500/40 px-4 py-2 text-xs font-bold text-amber-700" type="submit">Disable login</button></form>
            <?php else: ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="action" value="enable"><button class="rounded-full border border-emerald-500/40 px-4 py-2 text-xs font-bold text-emerald-700" type="submit">Enable login</button></form>
            <?php endif; ?>
            <form method="post" onsubmit="return confirm('Clear address, avatar, tokens & wishlist, and wipe sessions?')"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="action" value="clear"><button class="rounded-full border border-border px-4 py-2 text-xs font-bold" type="submit">Clear data</button></form>
            <form method="post" onsubmit="return confirm('Delete this login account permanently? Orders stay, unlinked.')"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$view['id'] ?>"><input type="hidden" name="action" value="delete"><button class="rounded-full border border-red-500/30 px-4 py-2 text-xs font-bold text-red-500" type="submit">Delete account</button></form>
          </div>

          <?php if ($returns): ?>
            <div>
              <p class="mb-2 text-xs font-bold tracking-widest text-muted">RETURNS (<?= count($returns) ?>)</p>
              <ul class="space-y-2">
                <?php foreach ($returns as $o):
                  $oh = ashwa_url('seller/customers.php?' . http_build_query(array_filter([
                      'id' => (int)$view['id'],
                      'order' => (int)$o['id'],
                      'q' => $q !== '' ? $q : null,
                      'status' => $statusFilter !== 'all' ? $statusFilter : null,
                  ])));
                  $rr = $o['_return'] ?? null;
                ?>
                  <li>
                    <a href="<?= e($oh) ?>" class="block w-full rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-3.5 py-3 text-left">
                      <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span class="font-semibold"><?= e((string)$o['order_no']) ?></span>
                        <span class="rounded-full bg-amber-500/15 px-2 py-0.5 text-[11px] font-bold capitalize text-amber-800"><?= e(str_replace('_', ' ', (string)$o['status'])) ?></span>
                      </div>
                      <?php if (is_array($rr) && !empty($rr['reason'])): ?>
                        <p class="mt-1 text-xs text-amber-950"><?= e($reasonLabels[(string)$rr['reason']] ?? (string)$rr['reason']) ?></p>
                      <?php endif; ?>
                      <?php if (is_array($rr) && !empty($rr['message'])): ?>
                        <p class="mt-0.5 text-xs text-amber-900/80"><?= e((string)$rr['message']) ?></p>
                      <?php endif; ?>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endif; ?>

          <div>
            <p class="mb-2 text-xs font-bold tracking-widest text-muted">ORDERS (<?= count($orders) ?>)</p>
            <?php if (!$orders): ?>
              <p class="text-sm text-muted">No orders linked to this account.</p>
            <?php else: ?>
              <ul class="divide-y divide-border overflow-hidden rounded-2xl border border-border">
                <?php foreach ($orders as $o):
                  $oh = ashwa_url('seller/customers.php?' . http_build_query(array_filter([
                      'id' => (int)$view['id'],
                      'order' => (int)$o['id'],
                      'q' => $q !== '' ? $q : null,
                      'status' => $statusFilter !== 'all' ? $statusFilter : null,
                  ])));
                ?>
                  <li>
                    <a href="<?= e($oh) ?>" class="flex flex-wrap items-center justify-between gap-2 bg-background px-3.5 py-2.5 text-sm hover:bg-foreground/[.03]">
                      <span class="font-semibold"><?= e((string)$o['order_no']) ?></span>
                      <span class="text-muted"><?= e(date('d M Y', strtotime((string)$o['created_at']))) ?></span>
                      <span class="font-bold">₹<?= e(number_format((float)$o['total'], 0)) ?></span>
                      <span class="rounded-full bg-foreground/5 px-2 py-0.5 text-[11px] font-bold capitalize"><?= e(str_replace('_', ' ', (string)$o['status'])) ?> · <?= e((string)$o['pay_status']) ?></span>
                    </a>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    </aside>
  </div>
<?php endif; ?>
<?php
$content = ob_get_clean();
require ASHWA_ROOT . '/templates/layouts/seller.php';
