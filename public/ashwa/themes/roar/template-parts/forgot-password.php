<?php
/** Password reset via email OTP (Vishnuit ForgotForm parity). */
/** @var array $store */
$pageTitle = 'Reset password · ' . $store['name'];
$logo = ashwa_media_url($store['logo'] ?? null);
$field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]';
$btn = 'flex w-full items-center justify-center gap-2 rounded-pill bg-foreground py-3.5 text-sm font-bold text-background transition hover:opacity-90 disabled:opacity-60';
?>
<section class="mx-auto max-w-md px-4 pt-10 pb-16 sm:pt-16">
  <div class="rounded-[2rem] border border-border bg-card p-6 shadow-[0_40px_90px_-50px_rgba(10,15,31,.45)] sm:p-9">
    <a href="<?= e(ashwa_url()) ?>" class="mb-6 flex items-center gap-3">
      <?php if ($logo): ?>
        <img src="<?= e($logo) ?>" alt="<?= e($store['name']) ?>" class="h-9 w-auto max-w-[140px] rounded-lg object-contain">
      <?php else: ?>
        <span class="font-display text-xl font-extrabold"><?= e($store['name']) ?></span>
      <?php endif; ?>
    </a>
    <h1 class="font-display text-3xl font-extrabold tracking-tight">Set or reset password</h1>
    <p class="mt-1.5 text-sm text-muted">We&apos;ll email a 6-digit OTP. Enter it here to set a new password.</p>
    <div class="mt-7" data-forgot-root
         data-send="<?= e(ashwa_url('api/forgot')) ?>"
         data-reset="<?= e(ashwa_url('api/reset')) ?>"
         data-csrf="<?= e(ashwa_csrf_token()) ?>"
         data-login="<?= e(ashwa_url('login')) ?>">
      <form data-step="email" class="space-y-4">
        <input name="email" type="email" required placeholder="Your email" autocomplete="email" class="<?= e($field) ?>">
        <p class="-mt-2 text-xs text-muted">OTP is valid for 10 minutes. Check spam if you don&apos;t see it.</p>
        <p data-err class="hidden rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500"></p>
        <button type="submit" class="<?= e($btn) ?>"><?= ashwa_icon('mail', 'size-4') ?> Send OTP</button>
        <p class="text-center text-sm text-muted"><a href="<?= e(ashwa_url('login')) ?>" class="font-semibold text-foreground underline underline-offset-4">Back to login</a></p>
      </form>
      <form data-step="otp" class="hidden space-y-4">
        <p data-sent-note class="rounded-xl bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700"></p>
        <input name="code" inputmode="numeric" autocomplete="one-time-code" required maxlength="6" placeholder="6-digit OTP" class="<?= e($field) ?> text-center text-lg font-bold tracking-[.5em]">
        <div class="relative" data-pw-wrap>
          <input name="password" type="password" required minlength="8" placeholder="New password (8+ characters)" autocomplete="new-password" class="<?= e($field) ?> pr-12" data-pw>
          <button type="button" data-toggle-pw aria-label="Show password" class="absolute top-1/2 right-3 -translate-y-1/2 p-1 text-muted"><?= ashwa_icon('eye', 'size-4') ?></button>
        </div>
        <input name="confirm" type="password" required minlength="8" placeholder="Confirm new password" autocomplete="new-password" class="<?= e($field) ?>">
        <p data-err class="hidden rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500"></p>
        <button type="submit" class="<?= e($btn) ?>"><?= ashwa_icon('lock', 'size-4') ?> Save new password</button>
        <div class="flex flex-col gap-2 text-center text-sm">
          <button type="button" data-resend class="font-semibold text-accent hover:underline disabled:opacity-50">Resend OTP</button>
          <button type="button" data-change-email class="text-muted hover:text-foreground">Change email</button>
          <a href="<?= e(ashwa_url('login')) ?>" class="font-semibold text-foreground underline underline-offset-4">Back to login</a>
        </div>
      </form>
    </div>
  </div>
</section>
<script>
(function(){
  var root = document.querySelector('[data-forgot-root]');
  if (!root) return;
  var emailForm = root.querySelector('[data-step="email"]');
  var otpForm = root.querySelector('[data-step="otp"]');
  var email = '';
  var cooldown = 0;
  var timer = null;
  var csrf = root.getAttribute('data-csrf') || '';

  function err(form, msg){
    var el = form.querySelector('[data-err]');
    if (!el) return;
    el.textContent = msg || '';
    el.classList.toggle('hidden', !msg);
  }
  function busy(form, on){
    form.querySelectorAll('button').forEach(function(b){ b.disabled = !!on; });
  }
  function api(url, body){
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(Object.assign({ csrf: csrf }, body))
    }).then(function(r){ return r.json().catch(function(){ return {}; }).then(function(j){ return { ok: r.ok, status: r.status, data: j }; }); });
  }
  function tickResend(){
    var b = otpForm.querySelector('[data-resend]');
    if (!b) return;
    if (cooldown <= 0) { b.disabled = false; b.textContent = 'Resend OTP'; return; }
    b.disabled = true;
    b.textContent = 'Resend OTP in ' + cooldown + 's';
    timer = window.setTimeout(function(){ cooldown -= 1; tickResend(); }, 1000);
  }
  function showOtp(devOtp, devNote){
    emailForm.classList.add('hidden');
    otpForm.classList.remove('hidden');
    var note = otpForm.querySelector('[data-sent-note]');
    if (note) {
      var safe = email.replace(/[<>&]/g, '');
      if (devOtp) {
        note.innerHTML = (devNote ? String(devNote).replace(/[<>&]/g, '') + ' ' : '')
          + 'Your OTP for <b class="text-foreground">' + safe + '</b> is '
          + '<b class="text-foreground tracking-[.3em] text-base">' + String(devOtp).replace(/\D/g, '').slice(0, 6) + '</b> (valid 10 minutes).';
        var codeInput = otpForm.querySelector('[name=code]');
        if (codeInput) codeInput.value = String(devOtp).replace(/\D/g, '').slice(0, 6);
      } else {
        note.innerHTML = 'If an account exists for <b class="text-foreground">' + safe + '</b>, a 6-digit OTP is on its way (valid 10 minutes). Check spam too.';
      }
    }
    cooldown = 30; tickResend();
  }
  emailForm.addEventListener('submit', function(e){
    e.preventDefault();
    err(emailForm, '');
    email = (emailForm.querySelector('[name=email]').value || '').trim().toLowerCase();
    if (!email) return;
    busy(emailForm, true);
    api(root.getAttribute('data-send'), { email: email }).then(function(r){
      busy(emailForm, false);
      if (!r.ok) return err(emailForm, (r.data && r.data.error) || 'Could not send OTP.');
      showOtp(r.data && r.data.dev_otp, r.data && r.data.dev_note);
    }).catch(function(){ busy(emailForm, false); err(emailForm, 'Network error.'); });
  });
  otpForm.addEventListener('submit', function(e){
    e.preventDefault();
    err(otpForm, '');
    var code = (otpForm.querySelector('[name=code]').value || '').trim();
    var password = otpForm.querySelector('[name=password]').value || '';
    var confirm = otpForm.querySelector('[name=confirm]').value || '';
    if (password !== confirm) return err(otpForm, "Passwords don't match.");
    busy(otpForm, true);
    api(root.getAttribute('data-reset'), { email: email, code: code, password: password }).then(function(r){
      busy(otpForm, false);
      if (!r.ok) return err(otpForm, (r.data && r.data.error) || 'Could not reset password.');
      window.location.href = root.getAttribute('data-login') || '/login';
    }).catch(function(){ busy(otpForm, false); err(otpForm, 'Network error.'); });
  });
  otpForm.querySelector('[data-resend]').addEventListener('click', function(){
    if (cooldown > 0) return;
    err(otpForm, '');
    api(root.getAttribute('data-send'), { email: email }).then(function(r){
      if (!r.ok) return err(otpForm, (r.data && r.data.error) || 'Could not resend OTP.');
      if (r.data && r.data.dev_otp) showOtp(r.data.dev_otp, r.data.dev_note);
      else { cooldown = 30; tickResend(); }
    });
  });
  otpForm.querySelector('[data-change-email]').addEventListener('click', function(){
    if (timer) clearTimeout(timer);
    otpForm.classList.add('hidden');
    emailForm.classList.remove('hidden');
    err(otpForm, '');
  });
  var tb = document.querySelector('[data-toggle-pw]'); var pi = document.querySelector('[data-pw]');
  if (tb && pi) tb.addEventListener('click', function(){ var show = pi.type === 'password'; pi.type = show ? 'text' : 'password'; tb.setAttribute('aria-label', show ? 'Hide password' : 'Show password'); });
})();
</script>
