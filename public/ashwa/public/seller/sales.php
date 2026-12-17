<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$card = ashwa_ui_card();

$days = [7, 30, 90];
$d = (int)($_GET['d'] ?? 30);
if (!in_array($d, $days, true)) $d = 30;

$from = time() - $d * 86400;
$fromSql = date('Y-m-d H:i:s', $from);
try {
    $all = ashwa_fetch_all(
        'SELECT order_no, name, items, subtotal, total, pay_method, pay_status, status, created_at, refunds, cod_remitted FROM `'
        . ashwa_table('orders') . '` WHERE created_at >= ? ORDER BY id DESC',
        [$fromSql]
    );
} catch (Throwable) {
    $all = ashwa_fetch_all(
        'SELECT order_no, name, items, subtotal, total, pay_method, pay_status, status, created_at FROM `'
        . ashwa_table('orders') . '` WHERE created_at >= ? ORDER BY id DESC',
        [$fromSql]
    );
}
$orders = array_values(array_filter($all, static function ($o) {
    return ($o['status'] ?? '') !== 'cancelled';
}));
$revenue = array_sum(array_map(fn($o) => (float)$o['total'], $orders));
$onlineCollected = array_sum(array_map(
    fn($o) => in_array($o['pay_status'] ?? '', ['paid', 'verified'], true) && ($o['pay_method'] ?? '') !== 'cod'
        ? (float)$o['total'] : 0,
    $orders
));
$codReceivable = array_sum(array_map(
    fn($o) => ($o['pay_method'] ?? '') === 'cod' && (string)($o['pay_status'] ?? '') === 'cod'
        ? max(0, (float)$o['total'] - (float)($o['cod_remitted'] ?? 0)) : 0,
    $orders
));
$codRemitted = array_sum(array_map(fn($o) => (float)($o['cod_remitted'] ?? 0), $orders));
$collected = $onlineCollected;
$aov = $orders ? $revenue / count($orders) : 0;
$cancelled = count(array_filter($all, static function ($o) use ($from) {
    return ($o['status'] ?? '') === 'cancelled' && strtotime((string)$o['created_at']) >= $from;
}));

$buckets = [];
for ($i = 0; $i < $d; $i++) {
    $ts = time() - ($d - 1 - $i) * 86400;
    $key = date('Y-m-d', $ts);
    $buckets[$key] = ['label' => date('j M', $ts), 'v' => 0.0];
}
foreach ($orders as $o) {
    $key = date('Y-m-d', strtotime((string)$o['created_at']));
    if (isset($buckets[$key])) $buckets[$key]['v'] += (float)$o['subtotal'];
}
$max = max(1.0, ...array_column($buckets, 'v'));

$byProduct = [];
foreach ($orders as $o) {
    $items = json_decode($o['items'] ?? '[]', true) ?: [];
    foreach ($items as $it) {
        $name = (string)($it['name'] ?? 'Item');
        if (!isset($byProduct[$name])) $byProduct[$name] = ['qty' => 0, 'v' => 0.0];
        $byProduct[$name]['qty'] += (int)($it['qty'] ?? 1);
        $byProduct[$name]['v'] += ((float)($it['price'] ?? 0)) * ((int)($it['qty'] ?? 1));
    }
}
uasort($byProduct, fn($a, $b) => $b['v'] <=> $a['v']);
$top = array_slice($byProduct, 0, 8, true);

$byMethod = [];
$payLabels = function_exists('ashwa_pay_method_labels') ? ashwa_pay_method_labels() : ['cod' => 'COD', 'upi' => 'UPI'];
$paySums = [];
foreach ($orders as $o) {
    $m = (string)($o['pay_method'] ?? '');
    if ($m === '') continue;
    $paySums[$m] = ($paySums[$m] ?? 0) + (float)$o['subtotal'];
}
foreach ($paySums as $m => $v) {
    if ($v > 0) $byMethod[] = ['m' => (string)($payLabels[$m] ?? $m), 'v' => $v];
}

ob_start();
?>
<div class="space-y-5">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Sales &amp; reports</h1>
    <div class="inline-flex rounded-full border border-border bg-card p-1 text-xs font-bold">
      <?php foreach ($days as $n): ?>
        <a href="<?= e(ashwa_url('seller/sales.php?d=' . $n)) ?>" class="rounded-full px-3 py-1.5 <?= $n === $d ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>"><?= $n ?> days</a>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?php foreach ([
      ['Order value', ashwa_rupee($revenue)],
      ['Online collected', ashwa_rupee($onlineCollected)],
      ['COD receivable', ashwa_rupee($codReceivable)],
      ['COD remitted', ashwa_rupee($codRemitted)],
    ] as [$l, $v]): ?>
      <div class="<?= e($card) ?> p-4 md:p-5">
        <p class="text-xs font-medium text-muted"><?= e($l) ?></p>
        <p class="mt-2 truncate font-display text-2xl font-extrabold"><?= e($v) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="<?= e($card) ?> overflow-hidden">
    <div class="flex items-baseline justify-between px-5 pt-4">
      <h2 class="font-display font-bold">Revenue</h2>
      <span class="text-xs text-muted"><?= $cancelled ?> cancelled in range</span>
    </div>
    <div class="flex h-40 items-end gap-0.5 px-4 pb-4 pt-6 sm:gap-1">
      <?php foreach ($buckets as $b): ?>
        <span title="<?= e($b['label'] . ': ' . ashwa_rupee($b['v'])) ?>" class="min-w-0 flex-1 rounded-t bg-foreground/80" style="height:<?= max(2, (int)round(($b['v'] / $max) * 100)) ?>%"></span>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="grid gap-4 lg:grid-cols-[1.2fr_.8fr]">
    <div class="<?= e($card) ?> p-5">
      <h2 class="font-display font-bold">Top products</h2>
      <?php if (!$top): ?>
        <p class="mt-3 text-sm text-muted">No sales in this range yet.</p>
      <?php else: ?>
        <div class="mt-3 divide-y divide-border">
          <?php foreach ($top as $name => $x): ?>
            <div class="flex justify-between gap-3 py-2.5 text-sm">
              <span class="min-w-0 truncate font-medium"><?= e($name) ?></span>
              <span class="shrink-0 text-muted"><?= (int)$x['qty'] ?> · <b class="text-foreground"><?= e(ashwa_rupee($x['v'])) ?></b></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
    <div class="<?= e($card) ?> p-5">
      <h2 class="font-display font-bold">By payment</h2>
      <?php if (!$byMethod): ?>
        <p class="mt-3 text-sm text-muted">No payments recorded.</p>
      <?php else: ?>
        <div class="mt-3 space-y-2">
          <?php foreach ($byMethod as $m): ?>
            <div class="flex items-center justify-between rounded-xl border border-border px-3 py-2.5 text-sm">
              <span><?= e($m['m']) ?></span><strong><?= e(ashwa_rupee($m['v'])) ?></strong>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Sales & reports';
require ASHWA_ROOT . '/templates/layouts/seller.php';
