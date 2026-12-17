<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
$user = ashwa_require_seller();
$ut = ashwa_table('users');
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$label = ashwa_ui_label();
$csrf = ashwa_csrf_token();
$uploadUrl = ashwa_web_path('api/upload');
$mediaUrl = ashwa_web_path('api/media');
$uploadBase = rtrim(ashwa_web_path('uploads'), '/');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 40);
    $uid = (int)$user['id'];

    if ($action === 'save_profile') {
        $name = ashwa_str($_POST['name'] ?? '', 120);
        $email = strtolower(ashwa_str($_POST['email'] ?? '', 190));
        $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? '')) ?: '';
        if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
            $phone = substr($phone, 2);
        }
        $avatar = ashwa_str($_POST['avatar'] ?? '', 400) ?: null;

        if (mb_strlen($name) < 2) {
            ashwa_flash('error', 'Enter your full name.');
            ashwa_redirect(ashwa_url('seller/profile.php'));
        }
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            ashwa_flash('error', 'Enter a valid email.');
            ashwa_redirect(ashwa_url('seller/profile.php'));
        }
        if ($phone !== '' && strlen($phone) < 10) {
            ashwa_flash('error', 'Enter a 10-digit mobile number.');
            ashwa_redirect(ashwa_url('seller/profile.php'));
        }

        $emailTaken = ashwa_fetch("SELECT id FROM `{$ut}` WHERE email=? AND id<>? LIMIT 1", [$email, $uid]);
        if ($emailTaken) {
            ashwa_flash('error', 'That email is already used by another account.');
            ashwa_redirect(ashwa_url('seller/profile.php'));
        }
        if ($phone !== '') {
            $phoneTaken = ashwa_fetch("SELECT id FROM `{$ut}` WHERE phone=? AND id<>? LIMIT 1", [$phone, $uid]);
            if ($phoneTaken) {
                ashwa_flash('error', 'That phone number is already used by another account.');
                ashwa_redirect(ashwa_url('seller/profile.php'));
            }
        }

        ashwa_exec(
            "UPDATE `{$ut}` SET name=?, email=?, phone=?, avatar=? WHERE id=?",
            [$name, $email, $phone !== '' ? $phone : null, $avatar, $uid]
        );
        ashwa_flash('ok', 'Profile updated.');
        ashwa_redirect(ashwa_url('seller/profile.php'));
    }

    if ($action === 'save_password') {
        $current = (string)($_POST['current'] ?? '');
        $next = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password2'] ?? '');
        $row = ashwa_fetch("SELECT password_hash FROM `{$ut}` WHERE id=?", [$uid]);
        if (strlen($next) < 8) {
            ashwa_flash('error', 'New password must be at least 8 characters.');
        } elseif ($next !== $confirm) {
            ashwa_flash('error', 'New passwords do not match.');
        } elseif ($row && !empty($row['password_hash']) && !ashwa_verify_password($current, (string)$row['password_hash'])) {
            ashwa_flash('error', 'Current password is wrong.');
        } else {
            ashwa_exec("UPDATE `{$ut}` SET password_hash=?, session_ver=session_ver+1 WHERE id=?", [ashwa_hash_password($next), $uid]);
            ashwa_flash('ok', 'Password changed. Use it next time you sign in.');
        }
        ashwa_redirect(ashwa_url('seller/profile.php#security'));
    }

    if ($action === 'clear_avatar') {
        ashwa_exec("UPDATE `{$ut}` SET avatar=NULL WHERE id=?", [$uid]);
        ashwa_flash('ok', 'Photo removed.');
        ashwa_redirect(ashwa_url('seller/profile.php'));
    }
}

$user = ashwa_current_user() ?? $user;
$avatarUrl = ashwa_media_url($user['avatar'] ?? null);
$initials = strtoupper(implode('', array_map(
    static fn($w) => mb_substr($w, 0, 1),
    array_slice(preg_split('/\s+/', trim((string)($user['name'] ?? 'S'))) ?: ['S'], 0, 2)
)));
$first = $user['name'] ? explode(' ', trim((string)$user['name']))[0] : 'Seller';

ob_start();
?>
<style>
  .ashwa-profile-hero {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    gap: 1rem 1.25rem;
    padding: 1.15rem 1.25rem;
    border: 1px solid var(--border);
    border-radius: 1rem;
    background: #fff;
    color: #111;
  }
  .ashwa-profile-hero-left {
    display: flex;
    align-items: center;
    gap: 0.95rem;
    min-width: 0;
  }
  .ashwa-profile-avatar {
    width: 4.25rem;
    height: 4.25rem;
    border-radius: 999px;
    overflow: hidden;
    border: 2px solid #111;
    background: #111;
    color: #fff;
    display: grid;
    place-items: center;
    font-size: 1.25rem;
    font-weight: 800;
    flex-shrink: 0;
  }
  .ashwa-profile-avatar img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }
  .ashwa-profile-eyebrow {
    margin: 0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.18em;
    text-transform: uppercase;
    color: #6b7280;
  }
  .ashwa-profile-hero h1 {
    margin: 0.2rem 0 0;
    font-family: var(--font-display, inherit);
    font-size: clamp(1.35rem, 2.2vw, 1.75rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.2;
    color: #111;
  }
  .ashwa-profile-meta {
    margin: 0.3rem 0 0;
    font-size: 13px;
    color: #4b5563;
    word-break: break-word;
  }
  .ashwa-profile-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem;
  }
  .ashwa-profile-chip {
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    border: 1px solid #e5e7eb;
    background: #f9fafb;
    color: #111;
    border-radius: 999px;
    padding: 0.4rem 0.85rem;
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
  }
  .ashwa-profile-chip:hover { background: #f3f4f6; }
  .ashwa-profile-chip.is-dark {
    background: #111;
    border-color: #111;
    color: #fff;
  }
  .ashwa-profile-aside {
    border: 1px solid var(--border);
    border-radius: 1rem;
    background: #fafafa;
    padding: 1.15rem 1.2rem;
    color: #111;
  }
  .ashwa-profile-aside h3 {
    margin: 0.35rem 0 0;
    font-family: var(--font-display, inherit);
    font-size: 1.15rem;
    font-weight: 800;
    letter-spacing: -0.02em;
  }
  @media (max-width: 640px) {
    .ashwa-profile-hero { padding: 1rem; }
    .ashwa-profile-avatar { width: 3.75rem; height: 3.75rem; }
  }
</style>

<div class="space-y-5" data-seller-profile>
  <header class="ashwa-profile-hero">
    <div class="ashwa-profile-hero-left">
      <div class="ashwa-profile-avatar" aria-hidden="true">
        <?php if ($avatarUrl): ?>
          <img src="<?= e($avatarUrl) ?>" alt="">
        <?php else: ?>
          <?= e($initials) ?>
        <?php endif; ?>
      </div>
      <div class="min-w-0">
        <p class="ashwa-profile-eyebrow">Seller account</p>
        <h1><?= e((string)$user['name'] ?: 'Your profile') ?></h1>
        <p class="ashwa-profile-meta">
          <?= e((string)($user['email'] ?? '')) ?>
          <?php if (!empty($user['phone'])): ?> · +91 <?= e((string)$user['phone']) ?><?php endif; ?>
        </p>
      </div>
    </div>
    <div class="ashwa-profile-actions">
      <span class="ashwa-profile-chip is-dark">Admin</span>
      <a href="<?= e(ashwa_url('seller/')) ?>" class="ashwa-profile-chip"><?= ashwa_icon('arrow-left', 'size-3.5') ?> Dashboard</a>
    </div>
  </header>

  <?= ashwa_seller_flash() ?>

  <div class="grid gap-5 lg:grid-cols-[1.15fr_.85fr]">
    <form method="post" class="space-y-4">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="action" value="save_profile">
      <input type="hidden" name="avatar" id="seller-avatar" value="<?= e((string)($user['avatar'] ?? '')) ?>">

      <section class="<?= e($card) ?> overflow-hidden p-0">
        <div class="border-b border-border px-5 py-4">
          <p class="font-display text-lg font-bold text-foreground">Profile photo</p>
          <p class="mt-0.5 text-sm text-muted">Square crop — shown in the seller header &amp; this page.</p>
        </div>
        <div class="flex flex-col gap-4 p-5 sm:flex-row sm:items-center">
          <div class="w-32 shrink-0" data-image-pick data-input="seller-avatar" data-kind="logo" data-aspect="aspect-square" data-label="Your photo" data-crop="1:1" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>" data-value="<?= e((string)($user['avatar'] ?? '')) ?>"></div>
          <div class="min-w-0 flex-1 space-y-3">
            <p class="text-sm leading-relaxed text-muted">Upload a clear face or brand mark. Cropped to <span class="font-semibold text-foreground">1:1</span> for crisp mobile &amp; desktop.</p>
            <?php if (!empty($user['avatar'])): ?>
              <button type="button" data-clear-avatar class="inline-flex items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-xs font-semibold text-muted hover:bg-red-500/5 hover:text-red-600">
                <?= ashwa_icon('trash-2', 'size-3.5') ?> Remove photo
              </button>
            <?php endif; ?>
          </div>
        </div>
      </section>

      <section class="<?= e($card) ?> space-y-4 p-5">
        <div>
          <p class="font-display text-lg font-bold text-foreground">Personal details</p>
          <p class="mt-0.5 text-sm text-muted">Used for login — not your storefront contact block.</p>
        </div>
        <div>
          <label class="<?= e($label) ?>">Full name</label>
          <input name="name" value="<?= e((string)($user['name'] ?? '')) ?>" required autocomplete="name" class="<?= e($input) ?>" placeholder="Your name">
        </div>
        <div class="grid gap-4 sm:grid-cols-2">
          <div>
            <label class="<?= e($label) ?>">Email</label>
            <input type="email" name="email" value="<?= e((string)($user['email'] ?? '')) ?>" required autocomplete="email" class="<?= e($input) ?>" placeholder="you@brand.com">
            <span class="mt-1.5 block text-xs text-muted">Also your seller login ID</span>
          </div>
          <div>
            <label class="<?= e($label) ?>">Mobile number</label>
            <div class="flex overflow-hidden rounded-xl border border-border bg-background focus-within:border-foreground/40">
              <span class="grid place-items-center border-r border-border bg-foreground/[.03] px-3 text-sm font-semibold text-muted">+91</span>
              <input name="phone" value="<?= e((string)($user['phone'] ?? '')) ?>" inputmode="numeric" autocomplete="tel" maxlength="10" placeholder="9876543210" class="w-full bg-transparent px-3 py-3 text-[15px] text-foreground outline-none">
            </div>
            <span class="mt-1.5 block text-xs text-muted">Optional — can also sign in with this number</span>
          </div>
        </div>
        <button type="submit" class="<?= e($btnDark) ?> mt-1 w-full py-3.5"><?= ashwa_icon('check', 'size-4') ?> Save profile</button>
      </section>
    </form>

    <div class="space-y-4">
      <section id="security" class="<?= e($card) ?> space-y-4 p-5">
        <div class="flex items-start gap-3">
          <span class="grid size-10 shrink-0 place-items-center rounded-xl bg-foreground text-background"><?= ashwa_icon('lock', 'size-4') ?></span>
          <div>
            <p class="font-display text-lg font-bold text-foreground">Password &amp; security</p>
            <p class="text-sm text-muted">Min 8 characters. Stays signed in after change.</p>
          </div>
        </div>
        <form method="post" class="space-y-3" data-pw-form>
          <?= ashwa_csrf_field() ?>
          <input type="hidden" name="action" value="save_password">
          <div>
            <label class="<?= e($label) ?>">Current password</label>
            <div class="relative">
              <input type="password" name="current" required autocomplete="current-password" class="<?= e($input) ?> pr-12" placeholder="••••••••">
              <button type="button" data-toggle-pw class="absolute top-1/2 right-3 -translate-y-1/2 p-1 text-muted" aria-label="Show password"><?= ashwa_icon('eye', 'size-4') ?></button>
            </div>
          </div>
          <div>
            <label class="<?= e($label) ?>">New password</label>
            <input type="password" name="password" required minlength="8" autocomplete="new-password" class="<?= e($input) ?>" placeholder="At least 8 characters">
          </div>
          <div>
            <label class="<?= e($label) ?>">Confirm new password</label>
            <input type="password" name="password2" required minlength="8" autocomplete="new-password" class="<?= e($input) ?>" placeholder="Repeat new password">
          </div>
          <button type="submit" class="inline-flex w-full items-center justify-center gap-2 rounded-full border border-border bg-background px-5 py-3 text-sm font-bold text-foreground transition hover:bg-foreground hover:text-background">Update password</button>
        </form>
      </section>

      <aside class="ashwa-profile-aside">
        <p class="ashwa-profile-eyebrow">Hi <?= e($first) ?></p>
        <h3>Your account, your control</h3>
        <ul class="mt-3 space-y-2 text-sm" style="color:#4b5563">
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-foreground"></span>Email &amp; phone stay private to seller login</li>
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-foreground"></span>Store contact lives in Settings → Profile</li>
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-foreground"></span>Change password anytime without logging out</li>
        </ul>
        <div class="mt-4 flex flex-wrap gap-2">
          <a href="<?= e(ashwa_url('seller/settings.php')) ?>" class="ashwa-profile-chip"><?= ashwa_icon('settings', 'size-3.5') ?> Store settings</a>
          <form method="post" action="<?= e(ashwa_url('seller/logout.php')) ?>"><?= ashwa_csrf_field() ?><button type="submit" class="inline-flex items-center gap-1.5 rounded-full border border-red-200 bg-red-50 px-3.5 py-2 text-xs font-bold text-red-700"><?= ashwa_icon('log-out', 'size-3.5') ?> Log out</button></form>
        </div>
      </aside>
    </div>
  </div>
</div>

<form method="post" class="hidden" data-clear-avatar-form>
  <?= ashwa_csrf_field() ?>
  <input type="hidden" name="action" value="clear_avatar">
</form>
<script>
(function(){
  document.querySelectorAll('[data-toggle-pw]').forEach(function(btn){
    btn.addEventListener('click', function(){
      var wrap = btn.closest('div');
      var i = wrap && wrap.querySelector('input');
      if (!i) return;
      i.type = i.type === 'password' ? 'text' : 'password';
    });
  });
  var clearBtn = document.querySelector('[data-clear-avatar]');
  var clearForm = document.querySelector('[data-clear-avatar-form]');
  clearBtn && clearForm && clearBtn.addEventListener('click', function(){
    if (confirm('Remove your profile photo?')) clearForm.submit();
  });
})();
</script>
<script src="<?= e(ashwa_asset('js/media-crop.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/image-pick.js')) ?>" defer></script>
<?php
$content = ob_get_clean();
$pageTitle = 'My profile';
require ASHWA_ROOT . '/templates/layouts/seller.php';
