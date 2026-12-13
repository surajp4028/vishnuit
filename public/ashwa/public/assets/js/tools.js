/* Seller → Tools: "Check now" + step-by-step one-click update with live progress. */
(function () {
  const root = document.querySelector('[data-tools]');
  if (!root) return;
  const endpoint = root.dataset.endpoint;
  const csrf = root.dataset.csrf;
  const modal = document.querySelector('[data-update-modal]');

  const post = async (body) => {
    const fd = new FormData();
    Object.entries(body).forEach(([k, v]) => fd.append(k, v));
    fd.append('_csrf', csrf);
    let r;
    try {
      r = await fetch(endpoint, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': csrf }, credentials: 'same-origin' });
    } catch (e) {
      return { ok: false, error: 'Network error — check your connection.' };
    }
    const j = await r.json().catch(() => null);
    return j || { ok: false, error: 'Server error (HTTP ' + r.status + ').' };
  };
  const wait = (ms) => new Promise((res) => setTimeout(res, ms));

  const checkBtn = root.querySelector('[data-check-now]');
  checkBtn?.addEventListener('click', async () => {
    checkBtn.disabled = true;
    const label = checkBtn.querySelector('span');
    const svg = checkBtn.querySelector('svg');
    if (label) label.textContent = 'Checking…';
    svg?.animate([{ transform: 'rotate(0)' }, { transform: 'rotate(360deg)' }], { duration: 800, iterations: Infinity });
    await post({ action: 'check' });
    location.reload();
  });

  const updateBtn = root.querySelector('[data-update-now]');
  if (!updateBtn || !modal) return;

  // Server steps → visible rows (start+download share the "Downloading" row).
  const plan = [
    ['start', 'download', 6], ['download', 'download', 22], ['verify', 'verify', 36],
    ['backup', 'backup', 54], ['extract', 'extract', 74], ['migrate', 'migrate', 90], ['finish', 'finish', 100],
  ];
  const bar = modal.querySelector('[data-bar]');
  const orb = modal.querySelector('[data-orb]');
  const msg = modal.querySelector('[data-modal-msg]');
  const actions = modal.querySelector('[data-modal-actions]');
  const kicker = modal.querySelector('[data-modal-kicker]');
  const row = (k) => modal.querySelector('[data-step="' + k + '"]');
  const say = (text, tone) => {
    msg.textContent = text;
    msg.className = 'mt-4 rounded-2xl px-4 py-3 text-sm ' + (tone === 'ok' ? 'bg-emerald-500/10 text-emerald-700' : 'bg-red-500/10 text-red-600');
  };

  updateBtn.addEventListener('click', async () => {
    if (!confirm('Update Ashwa to ' + updateBtn.dataset.to + '? Your store pauses for shoppers for a few seconds.')) return;
    modal.querySelector('[data-modal-to]').textContent = updateBtn.dataset.to;
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
    window.onbeforeunload = () => 'An update is running.';
    for (const [step, vis, pct] of plan) {
      const li = row(vis);
      li.classList.add('is-active');
      const t0 = Date.now();
      const j = await post({ action: 'update', step });
      await wait(Math.max(0, 450 - (Date.now() - t0)));
      if (!j.ok) {
        li.classList.remove('is-active');
        li.classList.add('is-fail');
        orb.classList.add('is-fail');
        kicker.textContent = 'Update stopped';
        say(j.error || 'The update failed.', 'fail');
        actions.classList.remove('hidden');
        window.onbeforeunload = null;
        return;
      }
      bar.style.width = pct + '%';
      if (step !== 'start') {
        li.classList.remove('is-active');
        li.classList.add('is-done');
      }
    }
    orb.classList.add('is-done');
    kicker.textContent = 'Update complete';
    say('Ashwa ' + updateBtn.dataset.to + ' is installed. Your photos, settings and orders are unchanged.', 'ok');
    actions.classList.remove('hidden');
    window.onbeforeunload = null;
  });

  modal.querySelector('[data-modal-close]')?.addEventListener('click', () => location.reload());
})();
