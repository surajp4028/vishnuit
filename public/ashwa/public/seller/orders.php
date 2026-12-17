<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$t = ashwa_table('orders');
$card = ashwa_ui_card();
$input = ashwa_ui_input();

$ORDER_FLOW = ['new', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered'];
$ORDER_END = ['cancelled', 'return_requested', 'returned'];
$ORDER_LABEL = [
    'new' => 'Order placed', 'confirmed' => 'Confirmed', 'processing' => 'Processing', 'packed' => 'Packed',
    'shipped' => 'Shipped', 'out_for_delivery' => 'Out for delivery', 'delivered' => 'Delivered',
    'return_requested' => 'Return requested', 'cancelled' => 'Cancelled', 'returned' => 'Returned',
];
$ORDER_COLOR = [
    'new' => 'bg-blue-500/10 text-blue-600', 'confirmed' => 'bg-violet-500/10 text-violet-600',
    'processing' => 'bg-indigo-500/10 text-indigo-600', 'packed' => 'bg-cyan-500/10 text-cyan-700',
    'shipped' => 'bg-amber-500/10 text-amber-600', 'out_for_delivery' => 'bg-orange-500/10 text-orange-600',
    'delivered' => 'bg-emerald-500/10 text-emerald-600', 'return_requested' => 'bg-amber-500/10 text-amber-700',
    'cancelled' => 'bg-red-500/10 text-red-500', 'returned' => 'bg-rose-500/10 text-rose-600',
];
$RETURN_REASONS = ashwa_return_reasons();
$PAY_LABEL = ['pending' => 'Payment pending', 'paid' => 'Paid', 'verified' => 'Paid · verified', 'failed' => 'Payment failed', 'refunded' => 'Refunded', 'cod' => 'COD'];
$PAY_COLOR = [
    'pending' => 'bg-amber-500/10 text-amber-600', 'paid' => 'bg-emerald-500/10 text-emerald-600',
    'verified' => 'bg-emerald-500/10 text-emerald-600', 'failed' => 'bg-red-500/10 text-red-500',
    'refunded' => 'bg-slate-500/10 text-slate-600', 'cod' => 'bg-foreground/5 text-muted',
];
$PAY_METHOD = function_exists('ashwa_pay_method_labels') ? ashwa_pay_method_labels() : ['cod' => 'Cash on delivery', 'upi' => 'UPI'];
$PAY_STATUSES = ['pending', 'paid', 'verified', 'failed', 'refunded'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    $order = $id ? ashwa_fetch("SELECT * FROM `{$t}` WHERE id=?", [$id]) : null;

    /* Vishnuit ShipBox actions: push | rates | assign | label | track | cancel */
    if ($action === 'ship' && $order) {
        $wantJson = !empty($_POST['json']) || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');
        $json = static function (array $payload, int $code = 200) use ($wantJson, $order): void {
            if ($wantJson) {
                http_response_code($code);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode($payload, JSON_UNESCAPED_UNICODE);
                exit;
            }
            if (!empty($payload['ok'])) {
                ashwa_flash('ok', (string)($payload['message'] ?? 'Shiprocket updated.'));
            } else {
                ashwa_flash('error', (string)($payload['error'] ?? 'Shiprocket error'));
            }
            ashwa_redirect(ashwa_url('seller/orders.php?o=' . (int)$order['id']));
        };
        if (!function_exists('ashwa_sr_config')) {
            $json(['ok' => false, 'error' => 'Activate the Shiprocket plugin to ship from here.'], 422);
        }
        $cfg = ashwa_sr_config();
        $shipAct = (string)($_POST['ship_action'] ?? 'push');
        $ship = [];
        if (!empty($order['ship'])) {
            $ship = is_string($order['ship']) ? (json_decode($order['ship'], true) ?: []) : (array)$order['ship'];
        }
        try {
            if (empty($cfg['on']) || empty($cfg['pass'])) {
                throw new RuntimeException('Connect Shiprocket on Shipping first.');
            }
            $statusOut = null;
            if ($shipAct === 'push') {
                if (!ashwa_sr_pushable($order)) {
                    throw new RuntimeException(
                        in_array($order['status'] ?? '', ['cancelled', 'returned', 'delivered'], true)
                            ? 'This order is closed.'
                            : 'Mark the payment as received first — only COD and paid orders can be shipped.'
                    );
                }
                $box = [
                    'weight' => (float)($_POST['weight'] ?? 0),
                    'l' => (float)($_POST['l'] ?? 0),
                    'b' => (float)($_POST['b'] ?? 0),
                    'h' => (float)($_POST['h'] ?? 0),
                ];
                $ship = ashwa_sr_push_order($order, $cfg, $box['weight'] > 0 ? $box : null);
                $json(['ok' => true, 'ship' => $ship, 'status' => $order['status'], 'message' => 'Pushed to Shiprocket.']);
            }
            if ($shipAct === 'rates') {
                if (empty($ship['sr'])) {
                    throw new RuntimeException('Push the order to Shiprocket first.');
                }
                $rates = ashwa_sr_courier_rates($order, $cfg, $ship);
                $json(['ok' => true, 'rates' => $rates, 'ship' => $ship]);
            }
            if ($shipAct === 'assign') {
                $courier = (int)($_POST['courier'] ?? 0);
                $rate = isset($_POST['rate']) ? (float)$_POST['rate'] : null;
                if ($courier <= 0) {
                    throw new RuntimeException('Pick a courier.');
                }
                $ship = ashwa_sr_assign_courier($cfg, (int)$order['id'], $ship, $courier, $rate);
                // Assign books → mark packed when still early
                if (in_array($order['status'], ['new', 'confirmed', 'processing'], true) && !empty($ship['awb'])) {
                    $log = [];
                    if (!empty($order['status_log'])) {
                        $log = is_string($order['status_log']) ? (json_decode($order['status_log'], true) ?: []) : (array)$order['status_log'];
                    }
                    $log[] = ['s' => 'packed', 'at' => gmdate('c')];
                    ashwa_exec('UPDATE `' . $t . '` SET status=?, status_log=? WHERE id=?', ['packed', json_encode($log, JSON_UNESCAPED_UNICODE), (int)$order['id']]);
                    $statusOut = 'packed';
                }
                $json(['ok' => true, 'ship' => $ship, 'status' => $statusOut ?? $order['status'], 'tracking' => $ship['tracking'] ?? null, 'message' => 'Courier booked.']);
            }
            if ($shipAct === 'label') {
                $ship = ashwa_sr_make_label($cfg, (int)$order['id'], $ship);
                $json(['ok' => true, 'ship' => $ship, 'status' => $order['status'], 'message' => 'Label ready.']);
            }
            if ($shipAct === 'track') {
                $ship = ashwa_sr_refresh_tracking($order, $cfg, $ship);
                $fresh = ashwa_fetch("SELECT status, ship FROM `{$t}` WHERE id=?", [(int)$order['id']]);
                $statusOut = (string)($fresh['status'] ?? $order['status']);
                $ship = !empty($fresh['ship']) ? (json_decode((string)$fresh['ship'], true) ?: $ship) : $ship;
                $json(['ok' => true, 'ship' => $ship, 'status' => $statusOut, 'tracking' => $ship['tracking'] ?? null, 'message' => 'Tracking refreshed.']);
            }
            if ($shipAct === 'cancel') {
                $ship = ashwa_sr_cancel($cfg, (int)$order['id'], $ship);
                $json(['ok' => true, 'ship' => $ship, 'status' => $order['status'], 'message' => 'Cancelled in Shiprocket.']);
            }
            throw new RuntimeException('Unknown ship action.');
        } catch (Throwable $e) {
            if ($shipAct !== 'rates' && $order) {
                try {
                    $ship['error'] = mb_substr($e->getMessage(), 0, 300);
                    ashwa_sr_save_ship((int)$order['id'], $ship);
                } catch (Throwable $ignore) {
                }
            }
            $json(['ok' => false, 'error' => $e->getMessage(), 'ship' => $ship ?: null], 422);
        }
    }

    /* legacy alias */
    if ($action === 'shiprocket' && $order) {
        $_POST['action'] = 'ship';
        $_POST['ship_action'] = 'push';
        $_POST['json'] = '0';
        // fall through via redirect style
        if (!function_exists('ashwa_sr_config')) {
            ashwa_flash('error', 'Activate the Shiprocket plugin to ship from here.');
            ashwa_redirect(ashwa_url('seller/orders.php?o=' . (int)$order['id']));
        }
        $cfg = ashwa_sr_config();
        try {
            if (empty($cfg['on']) || empty($cfg['pass'])) {
                throw new RuntimeException('Connect Shiprocket on Shipping first.');
            }
            ashwa_sr_push_order($order, $cfg);
            ashwa_flash('ok', 'Pushed to Shiprocket.');
        } catch (Throwable $e) {
            ashwa_flash('error', $e->getMessage());
        }
        ashwa_redirect(ashwa_url('seller/orders.php?o=' . (int)$order['id']));
    }

    if ($action === 'refund' && $order) {
        $amount = (float)($_POST['amount'] ?? 0);
        $out = ashwa_order_refund($order, $amount);
        ashwa_flash(!empty($out['ok']) ? 'ok' : 'error', (string)($out['message'] ?? $out['error'] ?? 'Refund failed.'));
        ashwa_redirect(ashwa_url('seller/orders.php?o=' . (int)$order['id']));
    }
    if ($action === 'cod_remit' && $order) {
        $amt = (float)($_POST['amount'] ?? $order['total'] ?? 0);
        try {
            ashwa_exec("UPDATE `{$t}` SET cod_remitted=? WHERE id=?", [$amt, (int)$order['id']]);
            ashwa_flash('ok', 'COD remittance saved.');
        } catch (Throwable $e) {
            ashwa_flash('error', 'Could not save remittance. Run the latest database migration.');
        }
        ashwa_redirect(ashwa_url('seller/orders.php?o=' . (int)$order['id']));
    }

    if ($action === 'patch' && $order) {
        $sets = [];
        $args = [];
        $prevStatus = (string)($order['status'] ?? '');
        $prevPay = (string)($order['pay_status'] ?? '');
        $newStatus = $prevStatus;
        $newPay = $prevPay;
        if (isset($_POST['status'])) {
            $st = ashwa_str($_POST['status'], 24);
            if (in_array($st, array_merge($ORDER_FLOW, $ORDER_END), true)) {
                $sets[] = 'status=?';
                $args[] = $st;
                $newStatus = $st;
                $log = [];
                if (!empty($order['status_log'])) {
                    $log = is_string($order['status_log']) ? (json_decode($order['status_log'], true) ?: []) : (array)$order['status_log'];
                }
                if ($st !== ($order['status'] ?? '')) {
                    $log[] = ['s' => $st, 'at' => gmdate('c')];
                    $sets[] = 'status_log=?';
                    $args[] = json_encode($log, JSON_UNESCAPED_UNICODE);
                }
                if ($st === 'cancelled' && $prevStatus !== 'cancelled' && function_exists('ashwa_inventory_release_order')) {
                    ashwa_inventory_release_order($order);
                }
            }
        }
        if (isset($_POST['pay_status'])) {
            $ps = ashwa_str($_POST['pay_status'], 16);
            if (in_array($ps, array_merge($PAY_STATUSES, ['cod']), true)) {
                $sets[] = 'pay_status=?';
                $args[] = $ps;
                $newPay = $ps;
            }
        }
        if (array_key_exists('note', $_POST)) {
            $sets[] = 'note=?';
            $args[] = ashwa_str($_POST['note'], 2000) ?: null;
        }
        if (isset($_POST['trk_courier']) || isset($_POST['trk_number']) || isset($_POST['trk_url'])) {
            $trk = [
                'courier' => ashwa_str($_POST['trk_courier'] ?? '', 80),
                'number' => ashwa_str($_POST['trk_number'] ?? '', 80),
                'url' => ashwa_str($_POST['trk_url'] ?? '', 300),
            ];
            // store tracking inside ship JSON under tracking key, or separate — Ashwa uses note/ship; keep tracking in ship.tracking
            $ship = [];
            if (!empty($order['ship'])) {
                $ship = is_string($order['ship']) ? (json_decode($order['ship'], true) ?: []) : (array)$order['ship'];
            }
            $ship['tracking'] = $trk;
            if (!empty($trk['number'])) {
                $ship['awb'] = $trk['number'];
                if ($trk['courier'] !== '') {
                    $ship['courier'] = $trk['courier'];
                }
            }
            $sets[] = 'ship=?';
            $args[] = json_encode($ship, JSON_UNESCAPED_UNICODE);
        }
        if ($sets) {
            $args[] = $id;
            ashwa_exec('UPDATE `' . $t . '` SET ' . implode(',', $sets) . ' WHERE id=?', $args);
            $fresh = ashwa_fetch('SELECT * FROM `' . $t . '` WHERE id=?', [$id]) ?: $order;
            $mailed = false;
            try {
                if ($newStatus !== $prevStatus) {
                    $mailed = ashwa_notify_order_status($fresh, $prevStatus, $newStatus) || $mailed;
                }
                if ($newPay !== $prevPay) {
                    $mailed = ashwa_notify_order_payment($fresh, $prevPay, $newPay) || $mailed;
                }
            } catch (Throwable $e) {
                error_log('[ashwa] order buyer mail: ' . $e->getMessage());
            }
            ashwa_flash('ok', $mailed ? 'Order updated · customer emailed.' : 'Order updated.');
        }
        ashwa_redirect(ashwa_url('seller/orders.php?o=' . $id));
    }
    ashwa_redirect(ashwa_url('seller/orders.php'));
}

$orders = ashwa_fetch_all("SELECT * FROM `{$t}` ORDER BY id DESC LIMIT 200");
$srPlugin = function_exists('ashwa_sr_config');
$sr = $srPlugin ? ashwa_sr_config() : ['on' => false, 'pass' => '', 'pickup' => '', 'weight' => 0.5, 'l' => 25, 'b' => 20, 'h' => 5];
$srConnected = !empty($sr['on']) && !empty($sr['pass']);
$srReady = $srConnected && ($sr['pickup'] ?? '') !== '';
$srInfo = $srConnected ? [
    'ready' => $srReady,
    'weight' => (float)($sr['weight'] ?: 0.5),
    'l' => (float)($sr['l'] ?: 25),
    'b' => (float)($sr['b'] ?: 20),
    'h' => (float)($sr['h'] ?: 5),
] : null;
$openId = isset($_GET['o']) ? (int)$_GET['o'] : (isset($_GET['id']) ? 0 : 0);
if (!$openId && !empty($_GET['id'])) {
    // legacy ?id=order_no
    foreach ($orders as $o) {
        if ((string)$o['order_no'] === (string)$_GET['id']) {
            $openId = (int)$o['id'];
            break;
        }
    }
}

$client = [];
foreach ($orders as $o) {
    $items = ashwa_order_items_with_images($o['items'] ?? '[]');
    $ship = !empty($o['ship']) ? (is_string($o['ship']) ? (json_decode($o['ship'], true) ?: []) : (array)$o['ship']) : [];
    $log = !empty($o['status_log']) ? (is_string($o['status_log']) ? (json_decode($o['status_log'], true) ?: []) : (array)$o['status_log']) : [];
    $trk = $ship['tracking'] ?? [
        'courier' => (string)($ship['courier'] ?? ''),
        'number' => (string)($ship['awb'] ?? ''),
        'url' => (string)($ship['url'] ?? ''),
    ];
    $addr = trim(implode("\n", array_filter([
        (string)($o['address'] ?? ''),
        trim(implode(', ', array_filter([(string)($o['city'] ?? ''), (string)($o['state'] ?? ''), (string)($o['pincode'] ?? '')]))),
    ])));
    $box = $srPlugin ? ashwa_sr_box_for($items, $sr) : ['weight' => 0.5, 'l' => 25, 'b' => 20, 'h' => 5];
    $client[] = [
        'id' => (int)$o['id'],
        'order_no' => (string)$o['order_no'],
        'name' => (string)$o['name'],
        'phone' => (string)$o['phone'],
        'email' => $o['email'] ?? null,
        'address' => $addr,
        'items' => $items,
        'subtotal' => (float)($o['subtotal'] ?? 0),
        'shipping' => (float)($o['shipping'] ?? 0),
        'discount' => (float)($o['discount'] ?? 0),
        'total' => (float)($o['total'] ?? $o['subtotal'] ?? 0),
        'coupon_code' => $o['coupon_code'] ?? null,
        'pay_method' => (string)$o['pay_method'],
        'utr' => $o['utr'] ?? null,
        'pay_status' => (string)$o['pay_status'],
        'refunds' => is_string($o['refunds'] ?? null) ? (json_decode((string)$o['refunds'], true) ?: []) : (is_array($o['refunds'] ?? null) ? $o['refunds'] : []),
        'cod_remitted' => isset($o['cod_remitted']) ? (float)$o['cod_remitted'] : null,
        'status' => (string)$o['status'],
        'note' => $o['note'] ?? null,
        'created_at' => (string)$o['created_at'],
        'invoice' => ashwa_url('invoice/' . rawurlencode((string)$o['order_no']) . '.pdf'),
        'buyer_gstin' => $o['gstin'] ?? null,
        'status_log' => $log,
        'tracking' => $trk,
        'ship' => $ship ?: null,
        'box' => $box,
    ];
}

$waiting = 0;
if ($srReady) {
    foreach ($client as $o) {
        $ship = $o['ship'] ?? [];
        if (ashwa_sr_pushable($o)
            && (empty($ship['sr']) || ($ship['status'] ?? '') === 'CANCELED')) {
            $waiting++;
        }
    }
}

$FILTERS = ['all', 'new', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered', 'return_requested', 'cancelled', 'returned', 'pay:pending'];

ob_start();
?>
<div data-orders-panel>
  <div class="mb-3 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Orders</h1>
      <p class="mt-1 text-sm text-muted"><?= count($orders) ?> recent</p>
    </div>
    <div class="flex flex-wrap justify-end gap-2">
      <?php if ($waiting > 0): ?>
        <span class="inline-flex items-center gap-1.5 rounded-full bg-foreground px-4 py-2 text-sm font-semibold text-background"><?= ashwa_icon('send', 'size-4') ?> <?= (int)$waiting ?> ready for Shiprocket</span>
      <?php endif; ?>
      <a href="<?= e(ashwa_url('seller/sales.php')) ?>" class="inline-flex items-center gap-1.5 rounded-full border border-border bg-card px-4 py-2 text-sm font-semibold"><?= ashwa_icon('download', 'size-4') ?> Export CSV</a>
    </div>
  </div>
  <?= ashwa_seller_flash() ?>

  <div class="flex gap-2 overflow-x-auto pb-1" data-order-filters>
    <?php foreach ($FILTERS as $f):
      $count = 0;
      foreach ($client as $o) {
          if ($f === 'all' || ($f === 'pay:pending' ? ($o['pay_status'] === 'pending' && $o['status'] !== 'cancelled') : $o['status'] === $f)) {
              $count++;
          }
      }
      if ($f !== 'all' && $f !== 'new' && $count === 0) {
          continue;
      }
      $lab = $f === 'all' ? 'All' : ($f === 'pay:pending' ? 'Payment pending' : ($ORDER_LABEL[$f] ?? $f));
    ?>
      <button type="button" data-filter="<?= e($f) ?>" class="shrink-0 rounded-full border px-4 py-2 text-[13px] font-semibold whitespace-nowrap border-border bg-card text-muted"><?= e($lab) ?> (<?= $count ?>)</button>
    <?php endforeach; ?>
  </div>

  <div data-order-empty class="<?= e($card) ?> mt-5 hidden p-10 text-center">
    <?= ashwa_icon('inbox', 'mx-auto size-8 text-muted') ?>
    <p class="mt-3 font-semibold">No orders yet</p>
    <p class="mt-1 text-sm text-muted">Share your store link — new orders show up here.</p>
  </div>
  <div class="mt-5 space-y-3" data-order-list></div>

  <!-- Right-side order detail panel (Vishnuit OrdersPanel) -->
  <div class="fixed inset-0 z-[80] hidden justify-end bg-black/40 backdrop-blur-[2px] animate-[fadeIn_.2s_ease]" data-order-overlay>
    <div class="flex h-full w-full animate-[slideInRight_.32s_cubic-bezier(.2,.8,.2,1)] flex-col bg-background shadow-[-30px_0_80px_-20px_rgba(0,0,0,.35)] sm:max-w-xl sm:border-l sm:border-border" data-order-panel onclick="event.stopPropagation()">
      <header class="flex items-center gap-3 border-b border-border px-4 py-3">
        <button type="button" data-order-close aria-label="Close" class="grid size-10 place-items-center rounded-full hover:bg-foreground/5"><span class="sm:hidden"><?= ashwa_icon('chevron-left', 'size-5') ?></span><span class="hidden sm:grid"><?= ashwa_icon('x', 'size-5') ?></span></button>
        <div class="flex-1 min-w-0">
          <h2 class="font-display text-lg font-bold" data-op-title>Order</h2>
          <p class="text-xs text-muted" data-op-when></p>
        </div>
        <a data-op-invoice href="#" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-xs font-semibold"><?= ashwa_icon('file-text', 'size-4') ?> Invoice</a>
      </header>
      <div class="flex-1 space-y-5 overflow-y-auto px-4 py-5 sm:px-6" data-op-body></div>
    </div>
  </div>
</div>

<script>
(function(){
  var orders = <?= json_encode($client, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  var openId = <?= (int)$openId ?>;
  var csrf = <?= json_encode(ashwa_csrf_token()) ?>;
  var card = <?= json_encode($card) ?>;
  var ORDER_FLOW = <?= json_encode($ORDER_FLOW) ?>;
  var ORDER_LABEL = <?= json_encode($ORDER_LABEL) ?>;
  var ORDER_COLOR = <?= json_encode($ORDER_COLOR) ?>;
  var PAY_LABEL = <?= json_encode($PAY_LABEL) ?>;
  var PAY_COLOR = <?= json_encode($PAY_COLOR) ?>;
  var PAY_METHOD = <?= json_encode($PAY_METHOD) ?>;
  var PAY_STATUSES = <?= json_encode($PAY_STATUSES) ?>;
  var RETURN_REASONS = <?= json_encode($RETURN_REASONS, JSON_UNESCAPED_UNICODE) ?>;
  var srPlugin = <?= $srPlugin ? 'true' : 'false' ?>;
  var sr = <?= json_encode($srInfo, JSON_UNESCAPED_UNICODE) ?>;
  var filter = 'all';
  var open = null;
  var shipRates = null;
  var shipBusy = '';
  var shipErr = '';
  var allScans = false;

  var listEl = document.querySelector('[data-order-list]');
  var emptyEl = document.querySelector('[data-order-empty]');
  var overlay = document.querySelector('[data-order-overlay]');
  var bodyEl = document.querySelector('[data-op-body]');
  var titleEl = document.querySelector('[data-op-title]');
  var whenEl = document.querySelector('[data-op-when]');
  var invEl = document.querySelector('[data-op-invoice]');

  function inr(n){
    try { return new Intl.NumberFormat('en-IN',{style:'currency',currency:'INR',maximumFractionDigits:0}).format(n); }
    catch(e){ return '₹'+Math.round(n); }
  }
  function when(v){
    try { return new Date(v).toLocaleString('en-IN',{day:'2-digit',month:'short',hour:'numeric',minute:'2-digit'}); }
    catch(e){ return v; }
  }
  function esc(s){ return String(s==null?'':s).replace(/[&<>"']/g,function(c){return({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];}); }
  function match(o,f){
    if(f==='all') return true;
    if(f==='pay:pending') return o.pay_status==='pending' && o.status!=='cancelled';
    return o.status===f;
  }
  function qty(o){ return (o.items||[]).reduce(function(n,i){return n+(i.qty||1);},0); }
  function itemImg(i){ return (i && (i.image_url || i.image)) || ''; }
  function itemThumbs(items, max){
    max = max || 4;
    var list = (items||[]).slice(0, max);
    if(!list.length) return '';
    var more = (items||[]).length - list.length;
    var html = '<div class="flex items-center">'+list.map(function(i, idx){
      var src = itemImg(i);
      var z = 'relative z-'+String(20 - idx);
      var ml = idx ? ' -ml-2.5' : '';
      if(src){
        return '<span class="'+z+ml+' inline-block size-10 overflow-hidden rounded-xl bg-foreground/[.04] ring-2 ring-card"><img src="'+esc(src)+'" alt="" class="size-full object-cover" loading="lazy"></span>';
      }
      return '<span class="'+z+ml+' inline-grid size-10 place-items-center rounded-xl bg-foreground/[.06] text-[10px] font-bold text-muted ring-2 ring-card">·</span>';
    }).join('');
    if(more > 0) html += '<span class="relative z-0 -ml-2.5 inline-grid size-10 place-items-center rounded-xl bg-foreground/[.08] text-[11px] font-bold text-muted ring-2 ring-card">+'+more+'</span>';
    return html + '</div>';
  }

  function paintFilters(){
    document.querySelectorAll('[data-filter]').forEach(function(btn){
      var on = btn.getAttribute('data-filter')===filter;
      btn.className = 'shrink-0 rounded-full border px-4 py-2 text-[13px] font-semibold whitespace-nowrap '+(on?'border-foreground bg-foreground text-background':'border-border bg-card text-muted');
    });
  }

  function paintList(){
    var list = orders.filter(function(o){ return match(o, filter); });
    emptyEl.classList.toggle('hidden', list.length>0);
    listEl.classList.toggle('hidden', list.length===0);
    listEl.innerHTML = list.map(function(o){
      var ship = o.ship||{};
      var trk = o.tracking||{};
      var badges = '';
      badges += '<span class="rounded-full px-2.5 py-1 text-[11px] font-bold '+(ORDER_COLOR[o.status]||'bg-foreground/5 text-muted')+'">'+(ORDER_LABEL[o.status]||o.status)+'</span>';
      var payLab = (o.pay_status==='pending' && o.pay_method==='upi') ? 'verify UTR' : (PAY_LABEL[o.pay_status]||o.pay_status);
      badges += '<span class="rounded-full px-2.5 py-1 text-[11px] font-bold '+(PAY_COLOR[o.pay_status]||'bg-foreground/5 text-muted')+'">'+esc((o.pay_method||'').toUpperCase())+' · '+esc(payLab)+'</span>';
      if(trk.number) badges += '<span class="inline-flex items-center gap-1 rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold">🚚 '+(esc(trk.courier)||'Courier')+' · <span class="font-mono">'+esc(trk.number)+'</span></span>';
      else if(ship.sr && ship.status!=='CANCELED') badges += '<span class="inline-flex items-center gap-1 rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold">🚚 In Shiprocket</span>';
      return '<button type="button" data-open="'+o.id+'" class="'+card+' block w-full p-4 text-left">'+
        '<div class="flex items-start gap-3">'+
          itemThumbs(o.items, 3)+
          '<div class="min-w-0 flex-1">'+
            '<div class="flex items-center justify-between gap-3"><p class="font-semibold">'+esc(o.name)+(o.coupon_code?'<span class="ml-2 rounded-full bg-emerald-500/10 px-2 py-0.5 align-middle font-mono text-[10px] font-bold text-emerald-600">'+esc(o.coupon_code)+'</span>':'')+'</p><p class="font-display font-bold">'+inr(o.total||o.subtotal)+'</p></div>'+
            '<p class="mt-0.5 text-xs text-muted">#'+esc(o.order_no)+' · '+when(o.created_at)+' · '+qty(o)+' item(s)</p>'+
            '<div class="mt-3 flex flex-wrap gap-2">'+badges+'</div>'+
          '</div>'+
        '</div></button>';
    }).join('');
  }

  function post(fields){
    var f=document.createElement('form'); f.method='post'; f.style.display='none';
    Object.keys(fields).forEach(function(k){
      var i=document.createElement('input'); i.name=k; i.value=fields[k]==null?'':String(fields[k]); f.appendChild(i);
    });
    var c=document.createElement('input'); c.name='_csrf'; c.value=csrf; f.appendChild(c);
    document.body.appendChild(f); f.submit();
  }

  function deliveryFailed(ship){
    if(!ship||!ship.awb||ship.status==='CANCELED'||ship.rto) return false;
    return ship.statusId===21 || /UNDELIVERED|NDR|FAILED/.test(ship.status||'');
  }

  async function shipAct(action, body){
    body = body || {};
    shipBusy = action; shipErr = ''; paintPanel();
    var fd = new FormData();
    fd.append('_csrf', csrf);
    fd.append('action', 'ship');
    fd.append('ship_action', action);
    fd.append('id', String(open.id));
    fd.append('json', '1');
    Object.keys(body).forEach(function(k){ fd.append(k, body[k]==null?'':String(body[k])); });
    try {
      var r = await fetch(window.location.pathname, { method:'POST', body: fd, credentials:'same-origin', headers:{'Accept':'application/json'} });
      var j = await r.json();
      shipBusy = '';
      if(!j.ok){ shipErr = j.error || 'Shiprocket error'; paintPanel(); return null; }
      if(action==='rates'){ shipRates = j.rates || []; paintPanel(); return j; }
      if(j.ship) open.ship = j.ship;
      if(j.status) open.status = j.status;
      if(j.tracking) open.tracking = j.tracking;
      else if(j.ship && j.ship.tracking) open.tracking = j.ship.tracking;
      var idx = orders.findIndex(function(o){ return o.id===open.id; });
      if(idx>=0) orders[idx] = open;
      if(action==='assign'||action==='cancel') shipRates = null;
      paintList(); paintPanel();
      return j;
    } catch(e){
      shipBusy = '';
      shipErr = e.message || 'Shiprocket error';
      paintPanel();
      return null;
    }
  }

  function shipBoxHtml(){
    var pill = 'inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold disabled:opacity-50';
    var field = 'w-full rounded-xl border border-border bg-background px-3 py-2 text-sm outline-none focus:border-foreground/40';
    var closed = open.status==='cancelled'||open.status==='returned';
    var unpaid = open.pay_method!=='cod' && open.pay_status!=='paid' && open.pay_status!=='verified';
    var ship = open.ship || {};
    var live = !!(ship.sr && ship.status!=='CANCELED');

    if(!srPlugin) return '';
    if(!sr){
      if(closed) return '';
      return '<div class="'+card+' flex items-center gap-3 p-4 text-sm">'+
        '<span class="text-muted">🚚</span><p class="flex-1 text-muted">Ship with Shiprocket in one tap.</p>'+
        '<a href="<?= e(ashwa_url('seller/shipping.php')) ?>" class="font-semibold underline">Connect</a></div>';
    }
    if(closed && !live) return '';

    var qty = (open.items||[]).reduce(function(n,i){return n+(i.qty||1);},0)||1;
    var box = open._boxEdit || (open.box
      ? {weight:String(open.box.weight), l:String(open.box.l), b:String(open.box.b), h:String(open.box.h)}
      : {weight:String(Math.round((sr.weight||0.5)*qty*1000)/1000), l:String(sr.l||25), b:String(sr.b||20), h:String(sr.h||5)});
    open._boxEdit = box;

    var html = '<div class="'+card+' space-y-3 p-4" data-ship-box>';
    html += '<div class="flex items-center justify-between gap-2"><p class="flex items-center gap-2 text-xs font-bold tracking-widest text-muted">🚚 SHIPROCKET</p>'+
      (live?'<span class="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold">'+esc(ship.status||'NEW')+'</span>':'')+'</div>';

    if(!sr.ready) html += '<p class="text-sm text-amber-700">Finish setup (pickup address) in <a href="<?= e(ashwa_url('seller/shipping.php')) ?>" class="font-semibold underline">Shipping</a>.</p>';

    if(deliveryFailed(ship)){
      html += '<div class="rounded-xl bg-red-500/10 px-3 py-2.5 text-sm text-red-700"><p class="font-bold">⚠ Delivery attempt failed</p>'+
        (ship.scans&&ship.scans[0]&&ship.scans[0].act?'<p class="mt-1">Courier says: “'+esc(ship.scans[0].act)+'”</p>':'')+
        '<p class="mt-1 text-xs">Call or WhatsApp the customer to confirm address/time. Re-attempt or RTO can be requested in Shiprocket → NDR.</p></div>';
    }
    if(ship.rto) html += '<p class="rounded-xl bg-rose-500/10 px-3 py-2 text-sm font-medium text-rose-700">⚠ Return to origin (RTO) — the parcel is coming back to you.</p>';
    if(shipErr||ship.error) html += '<p class="rounded-xl bg-red-500/10 px-3 py-2 text-sm font-medium text-red-600">'+esc(shipErr||ship.error)+'</p>';

    /* 1. Not in Shiprocket yet */
    if(!live && sr.ready){
      if(unpaid){
        html += '<p class="text-sm text-muted">Mark the payment as received first — then you can ship this order.</p>';
      } else {
        html += '<div class="grid grid-cols-4 gap-2">'+
          [['weight','Weight kg'],['l','L cm'],['b','W cm'],['h','H cm']].map(function(pair){
            return '<label class="text-[11px] font-semibold text-muted">'+pair[1]+
              '<input data-box="'+pair[0]+'" inputmode="decimal" value="'+esc(box[pair[0]])+'" class="'+field+' mt-1"></label>';
          }).join('')+'</div>';
        html += '<button type="button" data-ship-act="push" '+(shipBusy?'disabled':'')+' class="'+pill+' bg-foreground text-background">'+(shipBusy==='push'?'…':(ship.status==='CANCELED'?'Push again to Shiprocket':'Push to Shiprocket'))+'</button>';
        html += '<p class="text-xs text-muted">'+(open.pay_method==='cod'&&!unpaid?'Goes as COD — the courier collects the full amount.':'Goes as Prepaid.')+'</p>';
      }
    }

    /* 2. In Shiprocket, no courier yet */
    if(live && !ship.awb){
      html += '<p class="text-sm text-muted">In Shiprocket as order <b class="text-foreground">#'+esc(ship.sr)+'</b> · '+esc(ship.weight)+' kg · '+(ship.cod?'COD '+inr(ship.amount||0):'Prepaid')+'</p>';
      if(!shipRates){
        html += '<button type="button" data-ship-act="rates" '+(shipBusy?'disabled':'')+' class="'+pill+' bg-foreground text-background">'+(shipBusy==='rates'?'…':'Choose courier')+'</button>';
      } else {
        html += '<div class="max-h-80 space-y-2 overflow-y-auto">'+shipRates.map(function(c){
          return '<div class="flex items-center gap-3 rounded-2xl border p-3 '+(c.recommended?'border-emerald-500/50 bg-emerald-500/[.04]':'border-border')+'">'+
            '<div class="min-w-0 flex-1"><p class="truncate text-sm font-semibold">'+esc(c.name)+(c.recommended?'<span class="ml-1.5 rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[10px] font-bold text-emerald-700">Recommended</span>':'')+'</p>'+
            '<p class="text-xs text-muted">'+(c.etd?('Delivery by '+esc(c.etd)):(c.days?(esc(c.days)+' days'):''))+(c.rating?(' · ★ '+Number(c.rating).toFixed(1)):'')+(c.cod?(' · incl. COD '+inr(c.cod)):'')+'</p></div>'+
            '<button type="button" data-ship-act="assign" data-courier="'+c.id+'" data-rate="'+c.rate+'" data-name="'+esc(c.name)+'" '+(shipBusy?'disabled':'')+' class="'+pill+' shrink-0 bg-foreground px-3 py-1.5 text-background">'+(shipBusy==='assign'?'…':inr(c.rate))+'</button></div>';
        }).join('')+'</div>';
      }
    }

    /* 3. Courier booked */
    if(live && ship.awb){
      html += '<div class="space-y-1 text-sm"><p><b>'+esc(ship.courier||'Courier')+'</b> · AWB <span class="font-mono font-semibold">'+esc(ship.awb)+'</span></p>';
      if(ship.freight) html += '<p class="text-muted">Courier charge '+inr(ship.freight)+' (from your Shiprocket wallet)</p>';
      if(ship.pickupAt) html += '<p class="text-muted">Pickup: '+esc(ship.pickupAt)+'</p>';
      if(ship.etd) html += '<p class="text-muted">Expected delivery: '+esc(ship.etd)+'</p>';
      html += '</div>';
    }

    /* Tracking history */
    if(live && ship.awb){
      var scans = ship.scans||[];
      if(scans.length){
        var shown = allScans ? scans : scans.slice(0,4);
        html += '<div class="border-t border-border pt-3"><p class="mb-2 text-xs font-bold tracking-widest text-muted">TRACKING HISTORY</p>'+
          '<ol class="relative space-y-3 pl-5 before:absolute before:top-1.5 before:bottom-1.5 before:left-[5px] before:w-px before:bg-border">'+
          shown.map(function(x,k){
            return '<li class="relative text-sm"><span class="absolute top-1.5 -left-5 size-[11px] rounded-full border-2 border-background '+(k===0?'bg-emerald-500':'bg-foreground/25')+'"></span>'+
              '<p class="leading-snug '+(k===0?'font-semibold':'')+'">'+esc(x.act||x.st)+'</p>'+
              '<p class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-xs text-muted">'+(x.loc?('📍 '+esc(x.loc)+' · '):'')+esc(x.at)+(x.st&&x.act&&String(x.st).toLowerCase()!==String(x.act).toLowerCase()?(' · <span class="font-semibold">'+esc(x.st)+'</span>'):'')+'</p></li>';
          }).join('')+'</ol>';
        if(scans.length>4) html += '<button type="button" data-ship-scans class="mt-2 inline-flex items-center gap-1 text-xs font-semibold text-muted hover:text-foreground">'+(allScans?'Show less':('Show all '+scans.length+' updates'))+'</button>';
        html += '</div>';
      } else {
        html += '<p class="border-t border-border pt-3 text-xs text-muted">Tracking history appears after the courier\'s first scan (pickup). Tap Refresh to check.</p>';
      }
    }

    if(live){
      html += '<div class="flex flex-wrap gap-2 border-t border-border pt-3">';
      if(ship.awb){
        if(ship.label) html += '<a href="'+esc(ship.label)+'" target="_blank" rel="noopener" class="'+pill+' border border-border">Label</a>';
        else html += '<button type="button" data-ship-act="label" '+(shipBusy?'disabled':'')+' class="'+pill+' border border-border">'+(shipBusy==='label'?'…':'Make label')+'</button>';
        html += '<a href="https://shiprocket.co/tracking/'+encodeURIComponent(ship.awb)+'" target="_blank" rel="noopener" class="'+pill+' border border-border">Track</a>';
        html += '<button type="button" data-ship-act="track" '+(shipBusy?'disabled':'')+' class="'+pill+' border border-border">'+(shipBusy==='track'?'…':'Refresh')+'</button>';
      }
      var canCancel = !(ship.scans&&ship.scans.length) && ['shipped','out_for_delivery','delivered'].indexOf(open.status)<0 &&
        !/DELIVERED|IN TRANSIT|OUT FOR DELIVERY|PICKED UP|SHIPPED|UNDELIVERED/.test(ship.status||'');
      if(canCancel) html += '<button type="button" data-ship-act="cancel" '+(shipBusy?'disabled':'')+' class="'+pill+' text-red-600">Cancel in Shiprocket</button>';
      html += '</div>';
    }
    html += '</div>';
    return html;
  }

  function refundHtml(open){
    var rows = open.refunds || [];
    var paid = open.pay_status==='paid' || open.pay_status==='verified' || open.pay_status==='refunded';
    var html = '<div class="mt-3 border-t border-border pt-3">';
    html += '<p class="text-xs font-bold tracking-widest text-muted">REFUND &amp; REMITTANCE</p>';
    if(rows.length){
      html += rows.map(function(r){
        return '<p class="mt-1 text-xs">₹'+Number(r.amount||0).toFixed(2)+(r.id?(' · '+esc(r.id)):'')+(r.ok===false?' · failed':'')+'</p>';
      }).join('');
    }
    if(paid && open.pay_method==='razorpay'){
      html += '<div class="mt-2 flex flex-wrap items-center gap-2"><input data-refund-amount type="number" min="1" step="0.01" placeholder="Amount ₹" class="w-28 rounded-lg border border-border px-2 py-1.5 text-sm"><button type="button" data-refund class="rounded-full bg-foreground px-3 py-1.5 text-xs font-bold text-background">Refund via Razorpay</button></div>';
    } else if(open.pay_method==='cod'){
      html += '<div class="mt-2 flex flex-wrap items-center gap-2"><input data-cod-amount type="number" min="0" step="0.01" value="'+(open.cod_remitted!=null?open.cod_remitted:open.total)+'" class="w-28 rounded-lg border border-border px-2 py-1.5 text-sm"><button type="button" data-cod-remit class="rounded-full border border-border px-3 py-1.5 text-xs font-bold">Mark COD remitted</button></div>';
    }
    html += '</div>';
    return html;
  }
  function paintPanel(){
    if(!open){ overlay.classList.add('hidden'); overlay.classList.remove('flex'); return; }
    overlay.classList.remove('hidden'); overlay.classList.add('flex');
    titleEl.textContent = 'Order #'+open.order_no;
    whenEl.textContent = when(open.created_at);
    invEl.href = open.invoice || '#';

    var phone = String(open.phone||'').replace(/\D/g,'');
    var itemsHtml = (open.items||[]).map(function(i){
      var src = itemImg(i);
      var thumb = src
        ? '<img src="'+esc(src)+'" alt="" class="size-full object-cover" loading="lazy">'
        : '<span class="grid size-full place-items-center text-[11px] font-bold text-muted">—</span>';
      return '<div class="flex items-center gap-3 px-4 py-3">'+
        '<div class="h-[4.5rem] w-14 shrink-0 overflow-hidden rounded-xl bg-foreground/[.04] ring-1 ring-border/70">'+thumb+'</div>'+
        '<div class="min-w-0 flex-1">'+
          '<p class="text-sm font-semibold leading-snug">'+esc(i.name||'Item')+'</p>'+
          (i.variant ? '<p class="mt-0.5 text-xs text-muted">'+esc(i.variant)+'</p>' : '')+
          '<p class="mt-1 text-xs text-muted">Qty '+(i.qty||1)+(i.price!=null ? ' · '+inr(i.price)+' each' : '')+'</p>'+
        '</div>'+
        '<b class="shrink-0 text-sm">'+inr((i.price||0)*(i.qty||1))+'</b></div>';
    }).join('');
    if(open.discount) itemsHtml += '<div class="flex justify-between px-4 py-2.5 text-sm font-semibold text-emerald-600"><span>Coupon '+esc(open.coupon_code||'')+'</span><span>− '+inr(open.discount)+'</span></div>';
    if(open.shipping) itemsHtml += '<div class="flex justify-between px-4 py-2.5 text-sm text-muted"><span>Shipping</span><span>'+inr(open.shipping)+'</span></div>';
    itemsHtml += '<div class="flex justify-between px-4 py-3 font-display font-bold"><span>Total charged</span><span>'+inr(open.total||open.subtotal)+'</span></div>';

    var payBtns = '';
    if(open.pay_status==='pending'){
      var mark = open.pay_method==='cod'?'Mark cash received':(open.pay_method==='upi'?'UTR verified':'Mark paid');
      var next = open.pay_method==='upi'?'verified':'paid';
      payBtns += '<div class="mt-3 flex flex-wrap gap-2"><button type="button" data-pay="'+next+'" class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-4 py-2 text-sm font-semibold text-white">✓ '+mark+'</button>';
      if(open.pay_method==='upi') payBtns += '<button type="button" data-pay="failed" class="rounded-full border border-border px-4 py-2 text-sm font-semibold text-red-500">Not received</button>';
      payBtns += '</div>';
    }
    payBtns += '<div class="mt-3 flex flex-wrap gap-1.5">'+PAY_STATUSES.filter(function(p){return p!==open.pay_status;}).map(function(p){
      return '<button type="button" data-pay="'+p+'" class="rounded-full border border-border px-3 py-1.5 text-xs font-semibold text-muted hover:text-foreground">Set “'+(PAY_LABEL[p]||p)+'”</button>';
    }).join('')+'</div>';

    var statusHtml = '';
    if(open.status==='cancelled'||open.status==='returned'){
      statusHtml = '<button type="button" data-status="confirmed" class="mt-3 inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-sm font-semibold">↩ Re-open order</button>';
    } else if(open.status==='return_requested'){
      var req = (open.status_log||[]).slice().reverse().find(function(l){return l.s==='return_requested';}) || {};
      var reasonLab = req.reason ? (RETURN_REASONS[req.reason] || req.reason) : '';
      statusHtml = '<div class="mt-3 space-y-3"><div class="rounded-2xl border border-amber-500/25 bg-amber-500/[.06] px-4 py-3.5">'+
        '<p class="text-sm font-bold text-amber-900">Customer requested a return</p>'+
        (reasonLab?'<p class="mt-1 text-sm text-amber-950">'+esc(reasonLab)+'</p>':'')+
        (req.message?'<p class="mt-1 text-sm text-amber-900/80 whitespace-pre-wrap">'+esc(req.message)+'</p>':'')+
        (req.at?'<p class="mt-2 text-[11px] text-amber-900/55">'+when(req.at)+'</p>':'')+
        '</div><div class="flex flex-wrap gap-2">'+
        '<button type="button" data-status="returned" data-confirm="Accept this return?" class="rounded-full bg-foreground px-4 py-2 text-sm font-semibold text-background">Accept return</button>'+
        '<button type="button" data-status="delivered" data-confirm="Decline this return? Order goes back to Delivered." class="rounded-full border border-border px-4 py-2 text-sm font-semibold">Decline</button>'+
        '</div></div>';
    } else {
      var cur = ORDER_FLOW.indexOf(open.status);
      statusHtml = '<ol class="mt-4 space-y-1">'+ORDER_FLOW.map(function(s,k){
        var done = cur>=0 && k<=cur;
        var at = (open.status_log||[]).slice().reverse().find(function(l){return l.s===s;});
        return '<li><button type="button" data-status="'+s+'" class="flex w-full items-center gap-3 rounded-xl px-2 py-2 text-left text-sm transition hover:bg-foreground/5 '+(k===cur?'bg-foreground/5':'')+'">'+
          '<span class="grid size-6 shrink-0 place-items-center rounded-full border-2 text-[10px] font-bold '+(done?'border-emerald-500 bg-emerald-500 text-white':'border-border text-muted')+'">'+(done?'✓':(k+1))+'</span>'+
          '<span class="flex-1 font-semibold '+(!done?'text-muted':'')+'">'+(ORDER_LABEL[s]||s)+'</span>'+
          (at&&done?'<span class="text-[11px] text-muted">'+when(at.at)+'</span>':'')+
          '</button></li>';
      }).join('')+'</ol>';
      statusHtml += '<div class="mt-3 flex flex-wrap gap-2 border-t border-border pt-3">';
      if(open.status!=='delivered') statusHtml += '<button type="button" data-status="cancelled" data-confirm="Cancel this order?" class="rounded-full border border-red-500/30 px-4 py-2 text-sm font-semibold text-red-500">Cancel order</button>';
      if(open.status==='delivered') statusHtml += '<button type="button" data-status="returned" data-confirm="Mark as returned?" class="rounded-full border border-border px-4 py-2 text-sm font-semibold">Mark returned</button>';
      statusHtml += '</div>';
    }

    var ship = open.ship||{};
    var trk = open.tracking||{courier:'',number:'',url:''};
    var before = ['new','confirmed','processing','packed'].indexOf(open.status)>=0;
    var shipHtml = shipBoxHtml();

    /* Manual tracking (customer-facing) — hidden once Shiprocket AWB is live */
    var trkHtml = '<div class="'+card+' space-y-2.5 p-4"><p class="flex items-center gap-2 text-xs font-bold tracking-widest text-muted">🚚 TRACKING (shown to customer)</p>';
    if(trk.number){
      var wa = 'Hi '+open.name+', your order #'+open.order_no+' has been shipped via '+(trk.courier||'courier')+'. Tracking number (AWB): '+trk.number+(trk.url?'\nTrack here: '+trk.url:'');
      trkHtml += '<div class="rounded-xl bg-foreground/[.04] px-3 py-2.5 text-sm"><p><b>'+esc(trk.courier||'Courier')+'</b> · AWB <span class="font-mono font-semibold">'+esc(trk.number)+'</span></p>'+
        (trk.url?'<a href="'+esc(trk.url)+'" target="_blank" rel="noopener" class="mt-1 block truncate text-xs font-semibold underline">'+esc(trk.url)+'</a>':'')+
        '<a href="https://wa.me/'+phone+'?text='+encodeURIComponent(wa)+'" target="_blank" rel="noopener" class="mt-2 inline-flex items-center gap-1.5 rounded-full bg-[#25D366] px-3.5 py-1.5 text-xs font-semibold text-white">Send tracking on WhatsApp</a></div>';
      if(ship.awb && ship.status!=='CANCELED') trkHtml += '<p class="text-xs text-muted">Filled in from Shiprocket automatically.</p>';
    }
    if(!(ship.awb && ship.status!=='CANCELED') && open.status!=='cancelled' && open.status!=='returned'){
      trkHtml += '<div class="grid gap-2 sm:grid-cols-2">'+
        '<input data-trk="courier" value="'+esc(trk.courier||'')+'" placeholder="Courier e.g. Delhivery" class="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm outline-none focus:border-foreground/40">'+
        '<input data-trk="number" value="'+esc(trk.number||'')+'" placeholder="Tracking / AWB number" class="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm outline-none focus:border-foreground/40"></div>'+
        '<input data-trk="url" value="'+esc(trk.url||'')+'" placeholder="Tracking link (optional) https://…" class="w-full rounded-xl border border-border bg-background px-3 py-2.5 text-sm outline-none focus:border-foreground/40">'+
        '<div class="flex flex-wrap gap-2">'+
        (before?'<button type="button" data-trk-ship class="rounded-full bg-foreground px-4 py-2 text-sm font-semibold text-background">Save & mark shipped</button>':'')+
        '<button type="button" data-trk-save class="rounded-full px-4 py-2 text-sm font-semibold '+(before?'border border-border':'bg-foreground text-background')+'">Save tracking</button></div>';
    }
    trkHtml += '</div>';

    var email = (open.email||'').trim();
    var contactHtml = '<div class="'+card+' p-4"><p class="text-xs font-bold tracking-widest text-muted">CUSTOMER</p>'+
      '<p class="mt-1.5 font-semibold text-[15px]">'+esc(open.name||'—')+'</p>'+
      '<div class="mt-2 space-y-1.5 text-sm">'+
      (open.phone?'<p class="flex flex-wrap items-center gap-2"><span class="text-muted">Phone</span><a class="font-semibold underline-offset-2 hover:underline" href="tel:'+esc(open.phone)+'">'+esc(open.phone)+'</a></p>':'')+
      (email?'<p class="flex flex-wrap items-center gap-2"><span class="text-muted">Email</span><a class="font-semibold break-all underline-offset-2 hover:underline" href="mailto:'+esc(email)+'">'+esc(email)+'</a></p>':'<p class="text-xs text-amber-700">No email on this order</p>')+
      (open.address?'<p class="pt-1 text-muted whitespace-pre-line"><span class="font-semibold text-foreground">Address</span><br>'+esc(open.address)+'</p>':'')+
      '</div>'+
      (open.buyer_gstin?'<p class="mt-2 inline-flex flex-wrap items-center gap-1.5 rounded-lg bg-foreground/[.05] px-2.5 py-1 text-xs"><b>GSTIN</b><span class="font-mono">'+esc(open.buyer_gstin)+'</span></p>':'')+
      '<div class="mt-3 flex flex-wrap gap-2">'+
      (open.phone?'<a href="tel:'+esc(open.phone)+'" class="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-sm font-semibold">Call</a>':'')+
      (open.phone?'<a href="https://wa.me/'+phone+'?text='+encodeURIComponent('Hi '+open.name+', about your order #'+open.order_no)+'" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-full bg-[#25D366] px-4 py-2 text-sm font-semibold text-white">WhatsApp</a>':'')+
      (email?'<a href="mailto:'+esc(email)+'?subject='+encodeURIComponent('Order #'+open.order_no)+'" class="inline-flex items-center gap-1.5 rounded-full border border-border px-4 py-2 text-sm font-semibold">Email</a>':'')+
      '</div></div>';

    bodyEl.innerHTML =
      contactHtml+
      '<div class="'+card+' divide-y divide-border">'+itemsHtml+'</div>'+
      '<div class="'+card+' p-4"><div class="flex items-center justify-between gap-2"><p class="text-xs font-bold tracking-widest text-muted">PAYMENT</p><span class="rounded-full px-2.5 py-1 text-[11px] font-bold '+(PAY_COLOR[open.pay_status]||'')+'">'+(PAY_LABEL[open.pay_status]||open.pay_status)+'</span></div>'+
      '<p class="mt-1.5 text-sm"><b>'+(PAY_METHOD[open.pay_method]||open.pay_method)+'</b>'+(open.utr?' · UTR <span class="font-mono font-semibold">'+esc(open.utr)+'</span>':'')+'</p>'+payBtns+refundHtml(open)+'</div>'+
      '<div class="'+card+' p-4"><div class="flex items-center justify-between gap-2"><p class="text-xs font-bold tracking-widest text-muted">ORDER STATUS</p><span class="rounded-full px-2.5 py-1 text-[11px] font-bold '+(ORDER_COLOR[open.status]||'')+'">'+(ORDER_LABEL[open.status]||open.status)+'</span></div>'+statusHtml+'</div>'+
      shipHtml+trkHtml+
      '<div class="'+card+' space-y-2 p-4"><p class="text-xs font-bold tracking-widest text-muted">PRIVATE NOTE</p>'+
      '<textarea data-note rows="2" placeholder="Only you can see this" class="w-full resize-none rounded-xl border border-border bg-background px-3 py-2.5 text-sm outline-none focus:border-foreground/40">'+esc(open.note||'')+'</textarea></div>';
  }

  function openOrder(o){
    open = o;
    shipRates = null; shipErr = ''; shipBusy = ''; allScans = false;
    if(o){ delete o._boxEdit; history.replaceState(null,'','?o='+o.id); }
    else history.replaceState(null,'', window.location.pathname);
    paintPanel();
  }

  document.querySelector('[data-order-filters]').addEventListener('click', function(e){
    var b=e.target.closest('[data-filter]'); if(!b) return;
    filter=b.getAttribute('data-filter'); paintFilters(); paintList();
  });
  listEl.addEventListener('click', function(e){
    var b=e.target.closest('[data-open]'); if(!b) return;
    var id=Number(b.getAttribute('data-open'));
    openOrder(orders.find(function(o){return o.id===id;})||null);
  });
  overlay.addEventListener('click', function(){ openOrder(null); });
  document.querySelector('[data-order-close]').addEventListener('click', function(){ openOrder(null); });

  bodyEl.addEventListener('click', function(e){
    var pay=e.target.closest('[data-pay]');
    if(e.target.closest('[data-refund]')){
      var amt = bodyEl.querySelector('[data-refund-amount]');
      post({action:'refund', id:open.id, amount: amt ? amt.value : ''}); return;
    }
    if(e.target.closest('[data-cod-remit]')){
      var c = bodyEl.querySelector('[data-cod-amount]');
      post({action:'cod_remit', id:open.id, amount: c ? c.value : ''}); return;
    }
    if(pay){ post({action:'patch', id:open.id, pay_status:pay.getAttribute('data-pay')}); return; }
    var st=e.target.closest('[data-status]');
    if(st){
      var conf=st.getAttribute('data-confirm');
      if(conf && !confirm(conf)) return;
      post({action:'patch', id:open.id, status:st.getAttribute('data-status')}); return;
    }
    if(e.target.closest('[data-ship-scans]')){ allScans=!allScans; paintPanel(); return; }
    var shipBtn = e.target.closest('[data-ship-act]');
    if(shipBtn){
      var act = shipBtn.getAttribute('data-ship-act');
      if(act==='push'){
        var box={}; bodyEl.querySelectorAll('[data-box]').forEach(function(inp){ box[inp.getAttribute('data-box')]=inp.value; open._boxEdit=open._boxEdit||{}; open._boxEdit[inp.getAttribute('data-box')]=inp.value; });
        shipAct('push', {weight:box.weight||'', l:box.l||'', b:box.b||'', h:box.h||''}); return;
      }
      if(act==='rates'){ shipAct('rates'); return; }
      if(act==='assign'){
        var name=shipBtn.getAttribute('data-name')||'courier';
        var rate=shipBtn.getAttribute('data-rate')||'0';
        if(!confirm('Book '+name+' for '+inr(Number(rate))+'? It\'s charged to your Shiprocket wallet.')) return;
        shipAct('assign', {courier:shipBtn.getAttribute('data-courier'), rate:rate}); return;
      }
      if(act==='label'){ shipAct('label'); return; }
      if(act==='track'){ shipAct('track'); return; }
      if(act==='cancel'){
        if(!confirm('Cancel this shipment in Shiprocket? Your order here stays open, and you can push it again.')) return;
        shipAct('cancel'); return;
      }
    }
    if(e.target.closest('[data-trk-ship]')||e.target.closest('[data-trk-save]')){
      var courier=(bodyEl.querySelector('[data-trk="courier"]')||{}).value||'';
      var number=(bodyEl.querySelector('[data-trk="number"]')||{}).value||'';
      var url=(bodyEl.querySelector('[data-trk="url"]')||{}).value||'';
      if(e.target.closest('[data-trk-ship]') && !String(number).trim()){ alert('Enter the tracking / AWB number first.'); return; }
      var fields={action:'patch', id:open.id, trk_courier:courier, trk_number:number, trk_url:url};
      if(e.target.closest('[data-trk-ship]')) fields.status='shipped';
      post(fields);
    }
  });
  bodyEl.addEventListener('input', function(e){
    if(!open || !e.target.hasAttribute('data-box')) return;
    open._boxEdit = open._boxEdit || {};
    open._boxEdit[e.target.getAttribute('data-box')] = e.target.value;
  });
  bodyEl.addEventListener('focusout', function(e){
    if(!e.target.hasAttribute('data-note') || !open) return;
    if(e.target.value === (open.note||'')) return;
    post({action:'patch', id:open.id, note:e.target.value});
  });

  paintFilters(); paintList();
  if(openId){
    var found=orders.find(function(o){return o.id===openId;});
    if(found) openOrder(found);
  }
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Orders';
require ASHWA_ROOT . '/templates/layouts/seller.php';
