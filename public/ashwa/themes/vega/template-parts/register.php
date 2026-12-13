<?php
/** Customer register — exact StoreAuthShell parity with Vishnuit catalog/register. */
/** @var array $store */
$pageTitle = 'Create account · ' . $store['name'];
$logo = ashwa_media_url($store['logo'] ?? null);
$next = (string)($_GET['next'] ?? ashwa_web_path('account'));
if ($next === '' || $next[0] !== '/') {
    $next = ashwa_web_path('account');
}
$field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]';
$btn = 'flex w-full items-center justify-center gap-2 rounded-pill bg-foreground py-3.5 text-sm font-bold text-background transition hover:opacity-90 disabled:opacity-60';
$error = $registerError ?? null;
?>
<section class="mx-auto max-w-5xl px-3 pt-6 pb-10 sm:px-6 sm:pt-12">
  <div class="grid overflow-hidden rounded-3xl border border-border bg-card md:grid-cols-[1fr_1.1fr]">
    <div class="relative isolate hidden flex-col justify-between bg-[#0b0d12] p-10 text-white md:flex">
      <div class="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_20%_0%,rgba(212,160,23,.22),transparent_55%),radial-gradient(ellipse_at_90%_100%,rgba(59,130,246,.2),transparent_55%)]"></div>
      <a href="<?= e(ashwa_url()) ?>" class="flex items-center gap-3">
        <?php if ($logo): ?>
          <img src="<?= e($logo) ?>" alt="<?= e($store['name']) ?>" class="h-10 w-auto max-w-[150px] rounded-lg bg-white p-1 object-contain">
        <?php else: ?>
          <span class="font-display text-2xl font-extrabold"><?= e($store['name']) ?></span>
        <?php endif; ?>
      </a>
      <div>
        <p class="font-display text-3xl leading-tight font-extrabold tracking-tight">Your orders, saved in one place.</p>
        <ul class="mt-6 space-y-3 text-sm text-white/75">
          <li class="flex items-center gap-3"><?= ashwa_icon('truck', 'size-4 text-amber-300') ?> Track every order live</li>
          <li class="flex items-center gap-3"><?= ashwa_icon('package', 'size-4 text-amber-300') ?> Re-order your favourites fast</li>
          <li class="flex items-center gap-3"><?= ashwa_icon('badge-check', 'size-4 text-amber-300') ?> Download invoices anytime</li>
        </ul>
      </div>
      <p class="text-xs text-white/40">Secure login · powered by Ashwa</p>
    </div>
    <div class="p-6 sm:p-10">
      <h1 class="font-display text-[1.9rem] leading-tight font-extrabold tracking-tight">Create your account</h1>
      <p class="mt-1.5 text-sm text-muted">Join <?= e($store['name']) ?> to track orders and re-order faster.</p>
      <div class="mt-7 space-y-3">
        <?php if ($error): ?><p class="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500"><?= e($error) ?></p><?php endif; ?>
        <form method="post" class="space-y-3" action="<?= e(ashwa_url('register')) ?>">
          <?= ashwa_csrf_field() ?>
          <input type="hidden" name="next" value="<?= e($next) ?>">
          <input name="name" required maxlength="80" placeholder="Full name" autocomplete="name" class="<?= e($field) ?>">
          <input name="email" type="email" required autocomplete="email" placeholder="Email" class="<?= e($field) ?>">
          <input name="phone" type="tel" required maxlength="15" placeholder="Mobile number" autocomplete="tel" class="<?= e($field) ?>">
          <input name="password" type="password" required minlength="8" placeholder="Password (min 8)" autocomplete="new-password" class="<?= e($field) ?>">
          <button type="submit" class="<?= e($btn) ?>">Create account <?= ashwa_icon('arrow-right', 'size-4') ?></button>
        </form>
        <p class="pt-2 text-center text-sm text-muted">Already have an account? <a href="<?= e(ashwa_url('login?next=' . rawurlencode($next))) ?>" class="font-semibold text-foreground underline underline-offset-4">Log in</a></p>
      </div>
    </div>
  </div>
</section>
