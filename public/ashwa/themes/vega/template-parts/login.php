<?php
/** Customer store login — exact StoreAuthShell + LoginForm password mode (Vishnuit catalog login). */
/** @var array $store */
$pageTitle = 'Log in · ' . $store['name'];
$logo = ashwa_media_url($store['logo'] ?? null);
$googleOn = !empty($store['google_oauth']['enabled']) && !empty($store['google_oauth']['client_id']);
$next = (string)($_GET['next'] ?? ashwa_web_path('account'));
if ($next === '' || $next[0] !== '/') {
    $next = ashwa_web_path('account');
}
$field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]';
$btn = 'flex w-full items-center justify-center gap-2 rounded-pill bg-foreground py-3.5 text-sm font-bold text-background transition hover:opacity-90 disabled:opacity-60';
$error = $loginError ?? null;
$alt = $loginAlt ?? null;
$gErr = (string)($_GET['error'] ?? '');
if ($error === null && $gErr !== '') {
    $error = match ($gErr) {
        'google_off' => 'Google login is turned off. Use email & password.',
        'google_email' => 'Google did not share a verified email. Try another account.',
        'blocked' => 'This account is blocked.',
        default => 'Google sign-in failed. Please try again.',
    };
}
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
      <h1 class="font-display text-[1.9rem] leading-tight font-extrabold tracking-tight">Welcome back</h1>
      <p class="mt-1.5 text-sm text-muted">Log in to track your <?= e($store['name']) ?> orders.</p>
      <div class="mt-7 space-y-3">
        <?php if ($googleOn): ?>
          <a href="<?= e(ashwa_url('oauth/google?role=customer&next=' . rawurlencode($next))) ?>" class="flex w-full items-center justify-center gap-3 rounded-pill border border-border bg-background py-3.5 text-sm font-semibold transition hover:border-foreground/30 hover:bg-foreground/[.03]">
            <svg viewBox="0 0 48 48" class="size-5" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
            Continue with Google
          </a>
          <div class="flex items-center gap-3 text-xs text-muted"><span class="h-px flex-1 bg-border"></span>or<span class="h-px flex-1 bg-border"></span></div>
        <?php endif; ?>
        <form method="post" class="space-y-3" action="<?= e(ashwa_url('login')) ?>" data-login-form data-next="<?= e($next) ?>">
          <?= ashwa_csrf_field() ?>
          <input type="hidden" name="next" value="<?= e($next) ?>">
          <p data-login-error class="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500" <?= $error ? '' : 'hidden' ?>><?php if ($error && is_array($alt)): ?><?= e(preg_replace('/\s*[—–-]\s*use\s+.+$/iu', '', (string)$error)) ?> — <a href="<?= e($alt['href']) ?>" class="font-semibold underline underline-offset-2"><?= e($alt['label']) ?></a><?php elseif ($error): ?><?= e($error) ?><?php endif; ?></p>
          <input name="email" type="email" required autocomplete="email" placeholder="Email" value="<?= e((string)($_POST['email'] ?? '')) ?>" class="<?= e($field) ?>">
          <div class="relative" data-pw-wrap>
            <input name="password" type="password" required minlength="8" placeholder="Password" autocomplete="current-password" class="<?= e($field) ?> pr-12" data-pw>
            <button type="button" data-toggle-pw aria-label="Show password" class="absolute top-1/2 right-3 -translate-y-1/2 p-1 text-muted"><?= ashwa_icon('eye', 'size-4') ?></button>
          </div>
          <div class="flex items-center justify-between gap-3">
            <label class="flex cursor-pointer items-center gap-2 text-sm text-muted">
              <input type="checkbox" name="remember" value="1" <?= !isset($_POST['remember']) || !empty($_POST['remember']) ? 'checked' : '' ?> class="size-4 rounded border-border accent-foreground">
              Remember me
            </label>
            <a href="<?= e(ashwa_url('forgot-password')) ?>" class="text-sm font-medium text-accent hover:underline">Forgot password?</a>
          </div>
          <button type="submit" class="<?= e($btn) ?>">Log in <?= ashwa_icon('arrow-right', 'size-4') ?></button>
        </form>
        <p class="pt-2 text-center text-sm text-muted">New here? <a href="<?= e(ashwa_url('register?next=' . rawurlencode($next))) ?>" class="font-semibold text-foreground underline underline-offset-4">Create an account</a></p>
        <p class="text-center text-xs text-muted"><a href="<?= e(ashwa_url('seller/login')) ?>" class="underline underline-offset-2">Seller login</a></p>
      </div>
    </div>
  </div>
</section>
<script>
(function(){
  var b=document.querySelector('[data-toggle-pw]'); var i=document.querySelector('[data-pw]');
  if(!b||!i) return;
  b.addEventListener('click',function(){ var show=i.type==='password'; i.type=show?'text':'password'; b.setAttribute('aria-label', show?'Hide password':'Show password'); });
})();
</script>
<script src="<?= e(ashwa_asset('js/login-ajax.js')) ?>" defer></script>
