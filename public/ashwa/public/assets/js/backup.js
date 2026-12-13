/* Seller → Backup: create / restore / import with stepped progress UX */
(function () {
  const root = document.querySelector('[data-backup]');
  if (!root) return;

  const endpoint = root.dataset.endpoint;
  const csrf = root.dataset.csrf;
  const downloadBase = root.dataset.downloadBase || '';

  const $ = (sel, el) => (el || document).querySelector(sel);
  const $$ = (sel, el) => Array.from((el || document).querySelectorAll(sel));

  const wait = (ms) => new Promise((r) => setTimeout(r, ms));

  async function post(body, file) {
    const fd = new FormData();
    Object.entries(body).forEach(([k, v]) => fd.append(k, v));
    fd.append('_csrf', csrf);
    fd.append('ajax', '1');
    if (file) fd.append('backup', file);
    let r;
    try {
      r = await fetch(endpoint, {
        method: 'POST',
        body: fd,
        headers: { Accept: 'application/json', 'X-CSRF-Token': csrf },
        credentials: 'same-origin',
      });
    } catch (e) {
      return { ok: false, error: 'Network error — check your connection and try again.' };
    }
    const j = await r.json().catch(() => null);
    if (!j) return { ok: false, error: 'Server error (HTTP ' + r.status + ').' };
    if (!r.ok && j.ok !== false) j.ok = false;
    if (!j.error && !j.ok && r.status) j.error = j.message || ('Request failed (HTTP ' + r.status + ').');
    return j;
  }

  function openModal(name) {
    const m = $('[data-bk-modal="' + name + '"]');
    if (!m) return null;
    m.hidden = false;
    document.body.style.overflow = 'hidden';
    return m;
  }
  function closeModal(name) {
    const m = $('[data-bk-modal="' + name + '"]');
    if (!m) return;
    m.hidden = true;
    if (!$$('[data-bk-modal]').some((x) => !x.hidden)) {
      document.body.style.overflow = '';
    }
  }

  /* -------- Create -------- */
  const createSteps = ['prepare', 'database', 'uploads', 'package'];
  const createLabels = {
    prepare: 'Preparing workspace',
    database: 'Exporting database',
    uploads: 'Packing photos & media',
    package: 'Sealing ZIP package',
  };

  function resetCreateUi() {
    const modal = $('[data-bk-modal="create"]');
    if (!modal) return;
    const orb = $('[data-bk-orb]', modal);
    orb && orb.classList.remove('is-done', 'is-fail');
    $('[data-bk-actions]', modal)?.classList.add('hidden');
    const msg = $('[data-bk-msg]', modal);
    if (msg) {
      msg.classList.add('hidden');
      msg.textContent = '';
    }
    $('[data-bk-kicker]', modal).textContent = 'Creating backup';
    $('[data-bk-title]', modal).textContent = 'Packing your store';
    $('[data-bk-bar]', modal).style.width = '0%';
    $$('[data-step]', modal).forEach((li) => li.classList.remove('is-active', 'is-done', 'is-fail'));
  }

  async function runCreate() {
    resetCreateUi();
    const modal = openModal('create');
    if (!modal) return;
    window.onbeforeunload = () => 'A backup is being created.';

    try {
      let lastFile = '';
      for (let i = 0; i < createSteps.length; i++) {
        const step = createSteps[i];
        const li = $('[data-step="' + step + '"]', modal);
        li && li.classList.add('is-active');
        $('[data-bk-title]', modal).textContent = createLabels[step] || 'Working…';
        const t0 = Date.now();
        const j = await post({ action: 'create_step', step });
        await wait(Math.max(0, 420 - (Date.now() - t0)));
        if (!j.ok) {
          li && li.classList.remove('is-active');
          li && li.classList.add('is-fail');
          $('[data-bk-orb]', modal)?.classList.add('is-fail');
          $('[data-bk-kicker]', modal).textContent = 'Backup stopped';
          showMsg(modal, j.error || 'Could not finish this step.', false);
          $('[data-bk-actions]', modal)?.classList.remove('hidden');
          $('[data-bk-dl]', modal)?.classList.add('hidden');
          window.onbeforeunload = null;
          return;
        }
        li && li.classList.remove('is-active');
        li && li.classList.add('is-done');
        $('[data-bk-bar]', modal).style.width = ((i + 1) / createSteps.length) * 100 + '%';
        if (j.file) lastFile = j.file;
      }
      $('[data-bk-orb]', modal)?.classList.add('is-done');
      $('[data-bk-kicker]', modal).textContent = 'Backup ready';
      $('[data-bk-title]', modal).textContent = 'Package saved';
      showMsg(modal, 'Your store ZIP is in the backup library — download a copy for safekeeping.', true);
      const actions = $('[data-bk-actions]', modal);
      actions?.classList.remove('hidden');
      const dl = $('[data-bk-dl]', modal);
      if (dl && lastFile) {
        dl.classList.remove('hidden');
        dl.href = downloadBase + encodeURIComponent(lastFile);
      }
      window.onbeforeunload = null;
    } catch (e) {
      $('[data-bk-orb]', modal)?.classList.add('is-fail');
      showMsg(modal, (e && e.message) || 'Something went wrong.', false);
      $('[data-bk-actions]', modal)?.classList.remove('hidden');
      window.onbeforeunload = null;
    }
  }

  function showMsg(modal, text, ok) {
    const msg = $('[data-bk-msg]', modal) || $('[data-bk-msg-restore]', modal);
    if (!msg) return;
    msg.textContent = text;
    msg.className = 'mt-4 rounded-2xl px-4 py-3 text-sm ' + (ok ? 'bg-emerald-500/10 text-emerald-700' : 'bg-red-500/10 text-red-600');
    msg.classList.remove('hidden');
  }

  function bindCreate() {
    $$('[data-bk-create], [data-bk-create-empty]').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (btn.disabled) return;
        btn.disabled = true;
        runCreate().finally(() => {
          btn.disabled = false;
        });
      });
    });
    $('[data-bk-close]')?.addEventListener('click', () => {
      closeModal('create');
      location.reload();
    });
  }

  /* -------- Restore -------- */
  let pendingRestore = '';

  function animateRestoreSteps(running) {
    const modal = $('[data-bk-modal="restore"]');
    if (!modal) return;
    const order = ['validate', 'database', 'remap', 'media'];
    let i = 0;
    order.forEach((k) => {
      const li = $('[data-rstep="' + k + '"]', modal);
      li && li.classList.remove('is-active', 'is-done', 'is-fail');
    });
    const tick = () => {
      if (!running.on) return;
      order.forEach((k, idx) => {
        const li = $('[data-rstep="' + k + '"]', modal);
        if (!li) return;
        li.classList.toggle('is-done', idx < i);
        li.classList.toggle('is-active', idx === i);
      });
      $('[data-bk-bar-restore]', modal).style.width = Math.min(92, 18 + i * 22) + '%';
      i = Math.min(i + 1, order.length - 1);
    };
    tick();
    running.timer = setInterval(tick, 900);
  }

  async function runRestore(file, fromImportFile) {
    closeModal('restore-warn');
    closeModal('import');
    const modal = openModal('restore');
    if (!modal) return;
    $('[data-bk-orb-restore]', modal)?.classList.remove('is-done', 'is-fail');
    $('[data-bk-actions-restore]', modal)?.classList.add('hidden');
    const msg = $('[data-bk-msg-restore]', modal);
    if (msg) {
      msg.classList.add('hidden');
      msg.textContent = '';
    }
    $('[data-bk-kicker-restore]', modal).textContent = fromImportFile ? 'Importing & restoring' : 'Restoring';
    $('[data-bk-title-restore]', modal).textContent = 'Putting your store back';
    $('[data-bk-bar-restore]', modal).style.width = '12%';

    const running = { on: true, timer: null };
    animateRestoreSteps(running);
    window.onbeforeunload = () => 'A restore is running.';

    let j;
    if (fromImportFile) {
      j = await post({ action: 'import_restore' }, fromImportFile);
    } else {
      j = await post({ action: 'restore', file });
    }

    running.on = false;
    if (running.timer) clearInterval(running.timer);

    const order = ['validate', 'database', 'remap', 'media'];
    if (!j.ok) {
      order.forEach((k) => $('[data-rstep="' + k + '"]', modal)?.classList.remove('is-active'));
      $('[data-rstep="database"]', modal)?.classList.add('is-fail');
      $('[data-bk-orb-restore]', modal)?.classList.add('is-fail');
      $('[data-bk-kicker-restore]', modal).textContent = 'Restore stopped';
      showMsg(modal, j.error || 'Restore failed. Nothing may have changed — try again.', false);
      $('[data-bk-actions-restore]', modal)?.classList.remove('hidden');
      window.onbeforeunload = null;
      return;
    }

    order.forEach((k) => {
      const li = $('[data-rstep="' + k + '"]', modal);
      if (!li) return;
      li.classList.remove('is-active');
      li.classList.add('is-done');
    });
    $('[data-bk-bar-restore]', modal).style.width = '100%';
    $('[data-bk-orb-restore]', modal)?.classList.add('is-done');
    $('[data-bk-kicker-restore]', modal).textContent = 'Restore complete';
    $('[data-bk-title-restore]', modal).textContent = 'Store is ready';
    let note = j.message || 'Content restored. This install’s config was kept.';
    if (j.old_url && j.new_url && j.old_url !== j.new_url) {
      note += ' URLs remapped to this site.';
    }
    if (j.relogin) {
      note += ' Please sign in again.';
    }
    showMsg(modal, note, true);
    $('[data-bk-actions-restore]', modal)?.classList.remove('hidden');
    window.onbeforeunload = null;
  }

  function bindRestore() {
    root.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-bk-restore]');
      if (!btn) return;
      pendingRestore = btn.getAttribute('data-bk-restore') || '';
      const nameEl = $('[data-bk-restore-name]');
      if (nameEl) nameEl.textContent = pendingRestore;
      openModal('restore-warn');
    });
    $('[data-bk-restore-cancel]')?.addEventListener('click', () => closeModal('restore-warn'));
    $('[data-bk-restore-confirm]')?.addEventListener('click', () => {
      if (!pendingRestore) return;
      runRestore(pendingRestore, null);
    });
    $('[data-bk-close-restore]')?.addEventListener('click', () => {
      closeModal('restore');
      location.reload();
    });
    $('[data-bk-modal="restore-warn"]')?.addEventListener('click', (e) => {
      if (e.target === e.currentTarget) closeModal('restore-warn');
    });
  }

  /* -------- Import -------- */
  let importFile = null;

  function bindImport() {
    $('[data-bk-import]')?.addEventListener('click', () => {
      importFile = null;
      const name = $('[data-bk-file-name]');
      if (name) {
        name.textContent = '';
        name.classList.add('hidden');
      }
      const err = $('[data-bk-import-err]');
      if (err) {
        err.textContent = '';
        err.classList.add('hidden');
      }
      const input = $('[data-bk-file]');
      if (input) input.value = '';
      $('[data-bk-import-go]').disabled = true;
      openModal('import');
    });
    $('[data-bk-import-cancel]')?.addEventListener('click', () => closeModal('import'));
    $('[data-bk-modal="import"]')?.addEventListener('click', (e) => {
      if (e.target === e.currentTarget) closeModal('import');
    });
    $('[data-bk-file]')?.addEventListener('change', (e) => {
      const f = e.target.files && e.target.files[0];
      importFile = f || null;
      const name = $('[data-bk-file-name]');
      if (name && f) {
        name.textContent = f.name + ' · ' + Math.max(1, Math.round(f.size / 1024)) + ' KB';
        name.classList.remove('hidden');
      }
      $('[data-bk-import-go]').disabled = !f;
    });
    $('[data-bk-import-go]')?.addEventListener('click', async () => {
      if (!importFile) return;
      const go = $('[data-bk-import-go]');
      const err = $('[data-bk-import-err]');
      if (err) {
        err.textContent = '';
        err.classList.add('hidden');
      }
      go.disabled = true;
      const alsoRestore = $('[data-bk-import-restore]')?.checked;
      if (alsoRestore) {
        await runRestore('', importFile);
        go.disabled = false;
        return;
      }
      const j = await post({ action: 'import' }, importFile);
      go.disabled = false;
      if (!j.ok) {
        if (err) {
          err.textContent = j.error || 'Import failed.';
          err.classList.remove('hidden');
        }
        return;
      }
      closeModal('import');
      location.reload();
    });
  }

  /* -------- Delete -------- */
  let pendingDelete = '';
  function bindDelete() {
    root.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-bk-delete]');
      if (!btn) return;
      pendingDelete = btn.getAttribute('data-bk-delete') || '';
      const nameEl = $('[data-bk-delete-name]');
      if (nameEl) nameEl.textContent = pendingDelete;
      const err = $('[data-bk-delete-err]');
      if (err) {
        err.textContent = '';
        err.classList.add('hidden');
      }
      openModal('delete');
    });
    $('[data-bk-delete-cancel]')?.addEventListener('click', () => closeModal('delete'));
    $('[data-bk-modal="delete"]')?.addEventListener('click', (e) => {
      if (e.target === e.currentTarget) closeModal('delete');
    });
    $('[data-bk-delete-confirm]')?.addEventListener('click', async () => {
      if (!pendingDelete) return;
      const confirmBtn = $('[data-bk-delete-confirm]');
      const err = $('[data-bk-delete-err]');
      if (err) {
        err.textContent = '';
        err.classList.add('hidden');
      }
      if (confirmBtn) confirmBtn.disabled = true;
      const j = await post({ action: 'delete', file: pendingDelete });
      if (confirmBtn) confirmBtn.disabled = false;
      if (!j.ok) {
        if (err) {
          err.textContent = j.error || 'Could not delete that backup.';
          err.classList.remove('hidden');
        }
        return;
      }
      closeModal('delete');
      const row = root.querySelector('[data-file="' + pendingDelete.replace(/"/g, '') + '"]');
      row?.remove();
      const count = $('[data-bk-count]');
      if (count) count.textContent = String(Math.max(0, (parseInt(count.textContent, 10) || 1) - 1));
      if (!root.querySelector('[data-file]')) location.reload();
    });
  }

  bindCreate();
  bindRestore();
  bindImport();
  bindDelete();
})();
