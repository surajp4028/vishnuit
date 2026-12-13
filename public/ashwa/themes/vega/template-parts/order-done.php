<?php
$downloads = $downloads ?? [];
$downloadsPending = !empty($downloadsPending);
?>
<section class="mx-auto max-w-md px-5 py-16 text-center">
  <span class="mx-auto grid size-14 place-items-center rounded-full bg-emerald-500/10 text-emerald-700"><?= ashwa_icon('check', 'size-7') ?></span>
  <h1 class="mt-5 font-display text-3xl font-extrabold tracking-tight">Order placed</h1>
  <p class="mt-2 text-sm text-muted">Thank you — we received your order.</p>
  <p class="mt-5 font-display text-xl font-extrabold tracking-tight">#<?= e($orderNo) ?></p>
  <p class="mt-2 text-sm text-muted">Total <?= e(ashwa_rupee($total)) ?> · <?= e(strtoupper($method)) ?></p>
  <?php if ($downloads): ?>
    <div class="mt-6 rounded-2xl border border-border bg-card p-4 text-left">
      <p class="text-sm font-bold">Your downloads</p>
      <ul class="mt-2 space-y-2">
        <?php foreach ($downloads as $d): ?>
          <li>
            <a class="inline-flex items-center gap-2 text-sm font-semibold underline underline-offset-2" href="<?= e($d['url']) ?>"><?= ashwa_icon('download', 'size-3.5') ?> <?= e($d['name']) ?></a>
            <?php if (!empty($d['product'])): ?><span class="block text-[11px] text-muted"><?= e($d['product']) ?></span><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  <?php elseif ($downloadsPending): ?>
    <p class="mt-5 rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800"><?php
      if (($method ?? '') === 'cod') {
          echo 'Digital downloads stay locked while the order is processing — they unlock after payment is confirmed (COD collected).';
      } elseif (($method ?? '') === 'upi') {
          echo 'Digital downloads unlock after your UPI payment is verified.';
      } else {
          echo 'Digital downloads unlock when payment is confirmed.';
      }
    ?></p>
  <?php endif; ?>
  <a href="<?= e(ashwa_url('shop')) ?>" class="mt-8 inline-flex items-center justify-center rounded-full bg-foreground px-7 py-3.5 text-sm font-bold text-background">Continue shopping</a>
</section>
<script>try{localStorage.removeItem('ashwa_cart')}catch(e){}</script>
