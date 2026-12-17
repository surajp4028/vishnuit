<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (!ashwa_is_installed()) {
    ashwa_redirect(ashwa_install_url());
}

if (ashwa_current_user() && in_array(ashwa_current_user()['role'], ['admin', 'seller'], true)) {
    // Consume any leftover gate flash so a bounce back to /seller never resurfaces it.
    ashwa_flash('error');
    ashwa_redirect(ashwa_url('seller/'));
}

// Gate flash from ashwa_require_seller() — show once on the login form, then it's cleared.
$error = ashwa_flash('error');
$errorAlt = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $loginId = (string)($_POST['id'] ?? $_POST['email'] ?? '');
    if (ashwa_login_rate_limited($loginId)) {
        $error = 'Too many attempts. Please wait a few minutes.';
        if (ashwa_wants_json()) {
            ashwa_json(['ok' => false, 'code' => 'rate_limit', 'error' => $error, 'csrf' => ashwa_csrf_token()], 429);
        }
    } else {
        // Checkbox present → 30-day cookie; unchecked omits the field → 1-day session.
        $remember = isset($_POST['remember']);
        $result = ashwa_login_attempt($loginId, (string)($_POST['password'] ?? ''), $remember, 'seller');
        if (!$result['ok']) {
            $error = $result['error'];
            if (!empty($result['alt_login'])) {
                $errorAlt = ['href' => $result['alt_login'], 'label' => $result['alt_label'] ?? 'Store login'];
            }
            if (ashwa_wants_json()) {
                $payload = ['ok' => false, 'code' => $result['code'], 'error' => $error, 'csrf' => ashwa_csrf_token()];
                if ($errorAlt) {
                    $payload['alt_login'] = $errorAlt['href'];
                    $payload['alt_label'] = $errorAlt['label'];
                }
                ashwa_json($payload, 401);
            }
        } else {
            $dest = ashwa_url('seller/');
            if (ashwa_wants_json()) {
                ashwa_json(['ok' => true, 'redirect' => $dest]);
            }
            ashwa_redirect($dest);
        }
    }
}
$gErr = (string)($_GET['error'] ?? '');
if (($error === null || $error === '') && $gErr !== '') {
    $error = $gErr === 'google_off'
        ? 'Google login is turned off.'
        : 'Google sign-in failed. Use email & password, or link Google on an existing seller account.';
}
$google = ashwa_store_settings()['google_oauth'] ?? [];
// Exact AuthCard field token from src/components/account/auth-forms.tsx
$field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]';
$btn = 'flex w-full items-center justify-center gap-2 rounded-pill bg-foreground py-3.5 text-sm font-bold text-background transition hover:opacity-90 disabled:opacity-60';
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Welcome back · Ashwa</title>
  <link rel="icon" href="<?= e(ashwa_asset('img/ashwa-mark.png')) ?>" type="image/png">
  <link rel="apple-touch-icon" href="<?= e(ashwa_asset('img/apple-touch-icon.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(ashwa_asset('css/vishnuit-tw.css')) ?>">
  <link rel="stylesheet" href="<?= e(ashwa_asset('css/ashwa-extras.css')) ?>">
</head>
<body class="bg-background text-foreground antialiased">
  <?php /* Exact AuthCard — src/components/account/auth-forms.tsx */ ?>
  <section class="relative isolate px-4 pt-32 pb-20 md:pt-40">
    <div class="pointer-events-none absolute -top-40 left-1/2 -z-10 h-[520px] w-[900px] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(59,130,246,0.14),transparent)] blur-2xl"></div>
    <div class="mx-auto w-full max-w-md rounded-[2rem] border border-border bg-card p-6 shadow-[0_40px_90px_-50px_rgba(10,15,31,.45)] sm:p-9">
      <div class="mb-6 flex items-center gap-3">
        <img src="<?= e(ashwa_asset('img/ashwa-mark.png')) ?>" alt="" class="size-11 rounded-xl object-contain">
        <div>
          <p class="font-display text-lg font-extrabold tracking-tight">Ashwa</p>
          <p class="text-xs text-muted">Seller desk</p>
        </div>
      </div>
      <h1 class="font-display text-3xl font-extrabold tracking-tight">Welcome back</h1>
      <p class="mt-1.5 text-sm text-muted">Log in to manage your store, orders and storefront.</p>
      <div class="mt-7">
        <div class="space-y-5">
          <?php if (!empty($google['enabled']) && !empty($google['client_id'])): ?>
            <a href="<?= e(ashwa_url('oauth/google?role=seller&next=' . rawurlencode(ashwa_web_path('seller/')))) ?>" class="flex w-full items-center justify-center gap-3 rounded-pill border border-border bg-background py-3.5 text-sm font-semibold transition hover:border-foreground/30 hover:bg-foreground/[.03]">
              <svg viewBox="0 0 48 48" class="size-5" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.3 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.7-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
              Continue with Google
            </a>
            <div class="flex items-center gap-3 text-xs text-muted"><span class="h-px flex-1 bg-border"></span>or<span class="h-px flex-1 bg-border"></span></div>
          <?php endif; ?>

          <div class="grid grid-cols-2 rounded-pill border border-border bg-background p-1 text-sm font-semibold" data-auth-mode>
            <button type="button" data-mode="password" class="rounded-pill bg-foreground py-2.5 transition text-background">Password</button>
            <button type="button" data-mode="otp" class="rounded-pill py-2.5 transition text-muted">OTP</button>
          </div>

          <div data-panel-password>
            <form method="post" class="space-y-4" data-login-form data-next="<?= e(ashwa_web_path('seller/')) ?>">
              <?= ashwa_csrf_field() ?>
              <p data-login-error class="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500" <?= $error ? '' : 'hidden' ?>><?php if ($error && is_array($errorAlt)): ?><?= e(preg_replace('/\s*[—–-]\s*use\s+.+$/iu', '', (string)$error)) ?> — <a href="<?= e($errorAlt['href']) ?>" class="font-semibold underline underline-offset-2"><?= e($errorAlt['label']) ?></a><?php elseif ($error): ?><?= e($error) ?><?php endif; ?></p>
              <input class="<?= e($field) ?>" type="text" name="id" required placeholder="Email or mobile number" autocomplete="username" autofocus value="<?= e((string)($_POST['id'] ?? $_POST['email'] ?? '')) ?>">
              <div class="relative">
                <input id="pw" class="<?= e($field) ?> pr-12" type="password" name="password" required minlength="8" placeholder="Password" autocomplete="current-password">
                <button type="button" data-toggle-pw aria-label="Show password" class="absolute top-1/2 right-3 -translate-y-1/2 p-1 text-muted"><?= ashwa_icon('eye', 'size-4') ?></button>
              </div>
              <div class="flex items-center justify-between gap-3">
                <label class="flex cursor-pointer items-center gap-2 text-sm text-muted">
                  <input type="checkbox" name="remember" value="1" <?= !isset($_POST['remember']) || !empty($_POST['remember']) ? 'checked' : '' ?> class="size-4 rounded border-border accent-foreground">
                  Remember me
                </label>
                <a href="<?= e(ashwa_url('forgot-password')) ?>" class="text-sm font-medium text-accent hover:underline">Forgot password?</a>
              </div>
              <button class="<?= e($btn) ?>" type="submit">Log in <?= ashwa_icon('arrow-right', 'size-4') ?></button>
            </form>
          </div>

          <div data-panel-otp class="space-y-4" hidden>
            <p class="rounded-xl bg-foreground/5 px-4 py-2.5 text-sm text-muted">Ashwa seller login uses your email and password. OTP sign-in isn&apos;t enabled on this install.</p>
          </div>
        </div>
      </div>
    </div>
  </section>
<script>
(function () {
  const modeRoot = document.querySelector('[data-auth-mode]');
  const pwPanel = document.querySelector('[data-panel-password]');
  const otpPanel = document.querySelector('[data-panel-otp]');
  function setMode(m) {
    modeRoot?.querySelectorAll('[data-mode]').forEach((b) => {
      const on = b.getAttribute('data-mode') === m;
      b.className = on
        ? 'rounded-pill bg-foreground py-2.5 transition text-background'
        : 'rounded-pill py-2.5 transition text-muted';
    });
    if (pwPanel) pwPanel.hidden = m !== 'password';
    if (otpPanel) otpPanel.hidden = m !== 'otp';
  }
  document.querySelectorAll('[data-mode]').forEach((b) => b.addEventListener('click', () => setMode(b.getAttribute('data-mode'))));
  document.querySelector('[data-toggle-pw]')?.addEventListener('click', () => {
    const i = document.getElementById('pw');
    if (!i) return;
    i.type = i.type === 'password' ? 'text' : 'password';
  });
})();
  </script>
  <script>window.ASHWA_CSRF=<?= json_encode(ashwa_csrf_token()) ?>;</script>
  <script src="<?= e(ashwa_asset('js/login-ajax.js')) ?>" defer></script>
</body>
</html>
