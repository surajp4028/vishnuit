<?php
declare(strict_types=1);
/**
 * Shared public track form + result (guest /track and account Track tab).
 * One centered premium card — matches Vishnuit checkout tokens.
 *
 * @var array $store
 * @var bool $embedded
 * @var string|null $trackError
 * @var array|null $trackOrder
 * @var string $prefOrder
 * @var string $prefContact
 * @var string $formAction
 */
$embedded = !empty($embedded);
$field = 'w-full rounded-xl border border-border bg-background px-3.5 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/60 focus:ring-4 focus:ring-foreground/5';
$card = 'w-full max-w-md rounded-2xl border border-border bg-card p-6 shadow-[0_20px_50px_-28px_rgba(10,15,31,.28)] sm:p-8';
$cta = 'flex w-full items-center justify-center gap-2 rounded-xl bg-foreground py-3.5 text-sm font-extrabold tracking-wide text-background transition hover:opacity-90';
$trackError = $trackError ?? null;
$trackOrder = $trackOrder ?? null;
$prefOrder = (string)($prefOrder ?? '');
$prefContact = (string)($prefContact ?? '');
$formAction = (string)($formAction ?? ashwa_url('track'));
$flow = ashwa_order_flow();
$steps = ['new', 'confirmed', 'shipped', 'delivered'];
?>
<div class="<?= $embedded ? '' : 'mx-auto flex w-full justify-center' ?>">
  <div class="<?= e($card) ?>">
    <div class="flex size-12 items-center justify-center rounded-2xl bg-foreground text-background">
      <?= ashwa_icon('package', 'size-5') ?>
    </div>
    <h1 class="mt-4 font-display text-[1.75rem] font-extrabold tracking-tight sm:text-[2rem]">
      <?= $embedded ? 'Track order' : 'Track your order' ?>
    </h1>
    <p class="mt-1.5 text-[15px] leading-relaxed text-muted">
      Enter your order ID and the phone or email from checkout. No account needed.
    </p>

    <form method="post" action="<?= e($formAction) ?>" class="mt-6 space-y-3.5">
      <?= ashwa_csrf_field() ?>
      <label class="block">
        <span class="mb-1.5 block text-[13px] font-medium text-muted">Order ID</span>
        <input name="order_no" value="<?= e($prefOrder) ?>" placeholder="From your receipt or SMS" autocomplete="off" spellcheck="false" class="<?= e($field) ?>">
      </label>
      <label class="block">
        <span class="mb-1.5 block text-[13px] font-medium text-muted">Phone or email</span>
        <input name="contact" value="<?= e($prefContact) ?>" placeholder="Used at checkout" autocomplete="username" class="<?= e($field) ?>">
      </label>

      <?php if ($trackError): ?>
        <p class="rounded-xl bg-red-500/10 px-3.5 py-2.5 text-sm text-red-600"><?= e($trackError) ?></p>
      <?php endif; ?>

      <button type="submit" class="<?= e($cta) ?> mt-1">
        <?= ashwa_icon('package', 'size-4') ?> Track order
      </button>
    </form>

    <p class="mt-4 text-center text-[12.5px] leading-relaxed text-muted">
      We’ll only show masked contact details for your privacy.
    </p>

    <?php if (is_array($trackOrder)):
      $st = (string)($trackOrder['status'] ?? 'new');
      $flowIdx = array_search($st, $flow, true);
      if ($flowIdx === false) {
          $flowIdx = -1;
      }
      $cancelled = $st === 'cancelled';
      $returned = in_array($st, ['returned', 'return_requested'], true);
      $stamps = ['new' => (string)($trackOrder['at'] ?? '')];
      foreach (($trackOrder['log'] ?? []) as $l) {
          if (!empty($l['s']) && !empty($l['at'])) {
              $stamps[(string)$l['s']] = (string)$l['at'];
          }
      }
      $fmtDay = static function (string $iso): string {
          try {
              return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('j M Y, g:i A');
          } catch (Throwable) {
              return $iso;
          }
      };
      $fmtShort = static function (string $iso): string {
          try {
              return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('j M');
          } catch (Throwable) {
              return $iso;
          }
      };
    ?>
      <div class="mt-7 border-t border-border pt-7 space-y-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-[11px] font-semibold tracking-[0.14em] text-muted uppercase">Order</p>
            <h2 class="mt-1 font-display text-xl font-extrabold tracking-tight sm:text-2xl">#<?= e($trackOrder['no']) ?></h2>
            <p class="mt-1 text-sm text-muted">Placed <?= e($fmtDay((string)$trackOrder['at'])) ?> · <?= e((string)$trackOrder['nameMasked']) ?></p>
          </div>
          <span class="inline-flex rounded-full px-3 py-1.5 text-xs font-bold <?= e(ashwa_order_color($st)) ?>"><?= e(ashwa_order_label($st)) ?></span>
        </div>

        <?php if (!$cancelled): ?>
          <ol class="relative space-y-0 pl-1">
            <?php foreach ($steps as $i => $step):
              $stepIdx = array_search($step, $flow, true);
              $done = !$returned && $flowIdx >= 0 && $stepIdx !== false && $stepIdx <= $flowIdx;
              $current = !$returned && $flowIdx >= 0 && $stepIdx !== false && $stepIdx === $flowIdx;
              $t = $stamps[$step] ?? null;
              $last = $i === count($steps) - 1;
            ?>
              <li class="track-step relative flex gap-3.5 pb-5 last:pb-0">
                <?php if (!$last): ?>
                  <span class="track-step-line absolute <?= $done ? 'is-done' : '' ?>" aria-hidden="true"></span>
                <?php endif; ?>
                <span class="track-step-dot relative z-[1] mt-0.5 shrink-0 <?= $done ? 'is-done' : '' ?><?= $current ? ' is-current' : '' ?>" aria-hidden="true"></span>
                <div class="min-w-0 pt-px">
                  <p class="text-[14px] font-semibold <?= $done ? '' : 'text-muted' ?>"><?= e(ashwa_order_label($step)) ?></p>
                  <?php if ($done && $t): ?><p class="mt-0.5 text-[12.5px] text-muted"><?= e($fmtShort($t)) ?></p><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php endif; ?>

        <?php if (!empty($trackOrder['phoneMasked']) || !empty($trackOrder['emailMasked']) || !empty($trackOrder['addressMasked'])): ?>
          <div class="grid gap-3 rounded-xl border border-border bg-foreground/[.02] px-4 py-3.5 text-sm">
            <?php if (!empty($trackOrder['phoneMasked'])): ?>
              <p><span class="text-muted">Phone · </span><?= e($trackOrder['phoneMasked']) ?></p>
            <?php endif; ?>
            <?php if (!empty($trackOrder['emailMasked'])): ?>
              <p><span class="text-muted">Email · </span><?= e($trackOrder['emailMasked']) ?></p>
            <?php endif; ?>
            <?php if (!empty($trackOrder['addressMasked'])): ?>
              <p><span class="text-muted">Ship to · </span><?= e($trackOrder['addressMasked']) ?></p>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="space-y-1 border-t border-border pt-5">
          <?php foreach (($trackOrder['items'] ?? []) as $i):
            $img = $i['image_url'] ?? null;
          ?>
            <div class="flex items-center gap-3 py-2.5 text-sm">
              <div class="h-14 w-12 shrink-0 overflow-hidden rounded-xl bg-foreground/[.04] ring-1 ring-border/70">
                <?php if ($img): ?>
                  <img src="<?= e($img) ?>" alt="" class="size-full object-cover" loading="lazy">
                <?php else: ?>
                  <span class="grid size-full place-items-center text-[11px] font-bold text-muted">—</span>
                <?php endif; ?>
              </div>
              <div class="min-w-0 flex-1">
                <p class="font-semibold leading-snug"><?= e($i['name']) ?></p>
                <?php if (!empty($i['variant'])): ?><p class="mt-0.5 text-xs text-muted"><?= e((string)$i['variant']) ?></p><?php endif; ?>
                <p class="mt-1 text-xs text-muted">Qty <?= (int)$i['qty'] ?></p>
              </div>
              <p class="shrink-0 font-semibold"><?= e(ashwa_rupee(((float)$i['price']) * ((int)$i['qty']))) ?></p>
            </div>
          <?php endforeach; ?>
          <div class="flex justify-between border-t border-dashed border-border pt-3 font-display text-lg font-extrabold">
            <span>Total</span><span><?= e(ashwa_rupee((float)$trackOrder['subtotal'])) ?></span>
          </div>
        </div>

        <?php if (!empty($trackOrder['tracking']['number'])):
          $trk = $trackOrder['tracking'];
        ?>
          <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-border bg-foreground/[.02] px-4 py-3.5">
            <div>
              <p class="font-semibold"><?= e($trk['courier'] !== '' ? $trk['courier'] : 'Courier') ?></p>
              <p class="text-xs text-muted">AWB <span class="font-mono font-semibold text-foreground"><?= e($trk['number']) ?></span></p>
            </div>
            <?php if (!empty($trk['url'])): ?>
              <a href="<?= e($trk['url']) ?>" target="_blank" rel="noopener" class="rounded-xl bg-foreground px-4 py-2 text-xs font-bold text-background">Track package</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
