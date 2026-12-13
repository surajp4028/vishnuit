<?php
/** @var list<array> $list */
/** @var callable $tabUrl */
/** @var array $policy */
$policy = $policy ?? ashwa_return_policy();
?>
<div class="overflow-hidden rounded-[1.75rem] border border-border bg-card">
  <div class="overflow-x-auto">
    <table class="w-full min-w-[640px] text-left text-sm">
      <thead>
        <tr class="border-b border-border text-[10px] font-bold tracking-[0.14em] text-muted" style="background:color-mix(in oklab, var(--foreground) 2%, transparent)">
          <th class="px-4 py-3.5 sm:px-5">ORDER</th>
          <th class="px-4 py-3.5">DATE</th>
          <th class="px-4 py-3.5">STATUS</th>
          <th class="px-4 py-3.5">TOTAL</th>
          <th class="px-4 py-3.5 text-right sm:px-5">ACTIONS</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($list as $o):
          $st = (string)($o['status'] ?? 'new');
          $items = ashwa_order_items_with_images($o['items'] ?? '[]');
          $qty = 0;
          foreach ($items as $i) { $qty += (int)($i['qty'] ?? 1); }
          $log = !empty($o['status_log']) ? (is_string($o['status_log']) ? (json_decode($o['status_log'], true) ?: []) : (array)$o['status_log']) : [];
          $gate = ashwa_can_request_return($st, $policy, $log, (string)($o['created_at'] ?? null));
          $view = $tabUrl('view-order', ['order' => (string)$o['order_no']]);
          $thumbs = array_slice($items, 0, 3);
        ?>
          <tr class="border-b border-border last:border-0">
            <td class="px-4 py-4 font-semibold sm:px-5">
              <a href="<?= e($view) ?>" class="inline-flex items-center gap-3 underline-offset-4 hover:underline">
                <span class="flex items-center">
                  <?php foreach ($thumbs as $ti => $it):
                    $src = $it['image_url'] ?? null;
                  ?>
                    <span class="relative inline-block size-9 overflow-hidden rounded-lg bg-foreground/[.05] ring-2 ring-card <?= $ti ? '-ml-2' : '' ?>" style="z-index:<?= 10 - $ti ?>">
                      <?php if ($src): ?><img src="<?= e($src) ?>" alt="" class="size-full object-cover" loading="lazy"><?php endif; ?>
                    </span>
                  <?php endforeach; ?>
                </span>
                <span>#<?= e($o['order_no']) ?></span>
              </a>
            </td>
            <td class="px-4 py-4 text-muted"><?= e(date('d M Y', strtotime((string)$o['created_at']))) ?></td>
            <td class="px-4 py-4"><span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-bold <?= e(ashwa_order_color($st)) ?>"><?= e(ashwa_order_label($st)) ?></span></td>
            <td class="px-4 py-4 font-semibold"><?= e(ashwa_rupee($o['total'] ?? $o['subtotal'] ?? 0)) ?> <span class="font-normal text-muted">for <?= (int)$qty ?> item<?= $qty === 1 ? '' : 's' ?></span></td>
            <td class="px-4 py-4 text-right sm:px-5">
              <div class="flex flex-wrap justify-end gap-1.5">
                <a href="<?= e($view) ?>" class="rounded-pill border border-border px-3 py-1.5 text-[11px] font-bold">View</a>
                <a href="<?= e(ashwa_url('invoice/' . rawurlencode((string)$o['order_no']) . '.pdf')) ?>" target="_blank" rel="noopener" class="rounded-pill border border-border px-3 py-1.5 text-[11px] font-bold">Invoice</a>
                <?php if (!empty($gate['ok'])): ?><a href="<?= e($view) ?>" class="rounded-pill border border-border px-3 py-1.5 text-[11px] font-bold">Return</a><?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
