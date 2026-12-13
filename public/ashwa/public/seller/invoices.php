<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$store = ashwa_store_settings();
$tax = $store['tax'] ?? ['gstin' => '', 'rate' => 0, 'invoicePrefix' => 'INV'];
$prefix = $tax['invoicePrefix'] ?? 'INV';
$rate = (float)($tax['rate'] ?? 0);
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();

$orders = ashwa_fetch_all('SELECT order_no, invoice_no, name, subtotal, total, status, pay_status, created_at FROM `' . ashwa_table('orders') . "` WHERE status <> 'cancelled' ORDER BY id DESC LIMIT 1000");
$billed = array_sum(array_map(fn($o) => (float)$o['subtotal'], $orders));
$gst = $rate > 0 ? $billed * ($rate / (100 + $rate)) : 0;

ob_start();
?>
<div class="space-y-5">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Invoices</h1>
      <p class="mt-1 max-w-xl text-sm text-muted">Every order gets an invoice in your name<?php if (!empty($tax['gstin'])): ?> with GSTIN <?= e($tax['gstin']) ?><?php endif; ?>. Download the PDF anytime.</p>
    </div>
    <a class="<?= e($btnLight) ?>" href="<?= e(ashwa_url('seller/settings.php?tab=tax')) ?>">GST &amp; invoice settings</a>
  </div>

  <div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    <?php foreach ([
      ['Invoices', (string)count($orders)],
      ['Billed', ashwa_rupee($billed)],
      ['GST collected' . ($rate ? ' (@' . (string)$rate . '%)' : ''), ashwa_rupee($gst)],
    ] as [$l, $v]): ?>
      <div class="<?= e($card) ?> p-4 md:p-5">
        <p class="text-xs font-medium text-muted"><?= e($l) ?></p>
        <p class="mt-2 truncate font-display text-2xl font-extrabold"><?= e($v) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="<?= e($card) ?> overflow-hidden">
    <?php if (!$orders): ?>
      <p class="p-10 text-center text-sm text-muted">No invoices yet.</p>
    <?php else: ?>
      <div class="divide-y divide-border">
        <?php foreach ($orders as $o):
          $inv = !empty($o['invoice_no']) ? (string)$o['invoice_no'] : ($prefix . '-' . $o['order_no']);
        ?>
          <div class="flex items-center gap-3 px-4 py-3.5 sm:px-5">
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-semibold"><?= e($inv) ?></p>
              <p class="text-xs text-muted"><?= e($o['name']) ?> · <?= e(date('d M Y', strtotime((string)$o['created_at']))) ?></p>
            </div>
            <p class="text-sm font-bold"><?= e(ashwa_rupee($o['total'] ?? $o['subtotal'])) ?></p>
            <a class="<?= e($btnLight) ?> !px-3 !py-2 text-xs" href="<?= e(ashwa_url('seller/orders.php?id=' . urlencode($o['order_no']))) ?>">View</a>
            <a class="<?= e($btnDark) ?> !px-3 !py-2 text-xs" href="<?= e(ashwa_url('invoice/' . rawurlencode($o['order_no']) . '.pdf')) ?>"><?= ashwa_icon('download', 'size-3.5') ?> PDF</a>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Invoices';
require ASHWA_ROOT . '/templates/layouts/seller.php';
