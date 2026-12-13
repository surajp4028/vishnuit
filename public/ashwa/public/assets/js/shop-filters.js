/**
 * Exact port of Vishnuit ShopFilters open/close + body lock + chip paints.
 */
(function () {
  function paintChecks(root) {
    root.querySelectorAll('label').forEach((lab) => {
      const input = lab.querySelector('input[type="checkbox"], input[type="radio"]');
      if (!input) return;
      const box = lab.querySelector('[data-check-box]');
      if (box) box.setAttribute('data-on', input.checked ? '1' : '0');
      const chip = lab.matches('[data-opt-chip]') ? lab : null;
      if (chip) {
        chip.setAttribute('data-on', input.checked ? '1' : '0');
        const tick = chip.querySelector('[data-opt-check]');
        if (tick) tick.classList.toggle('hidden', !input.checked);
      }
      if (lab.matches('[data-sort-chip]')) lab.setAttribute('data-on', input.checked ? '1' : '0');
      const track = lab.querySelector('[data-stock-track]');
      if (track) track.setAttribute('data-on', input.checked ? '1' : '0');
    });
  }

  function init() {
    const sheet = document.querySelector('[data-filters-sheet]');
    const panel = document.querySelector('[data-filters-panel]');
    const scrim = document.querySelector('[data-filters-scrim]');
    const openBtn = document.querySelector('[data-filters-open]');
    const closeBtn = document.querySelector('[data-filters-close]');
    const form = document.getElementById('shop-filters-form');
    if (!sheet || !panel) return;

    const setOpen = (open) => {
      sheet.classList.toggle('invisible', !open);
      sheet.setAttribute('aria-hidden', open ? 'false' : 'true');
      scrim?.classList.toggle('opacity-0', !open);
      scrim?.classList.toggle('opacity-100', open);
      panel.classList.toggle('translate-x-full', !open);
      panel.classList.toggle('translate-x-0', open);
      document.body.style.overflow = open ? 'hidden' : '';
    };

    openBtn?.addEventListener('click', () => setOpen(true));
    closeBtn?.addEventListener('click', () => setOpen(false));
    scrim?.addEventListener('click', () => setOpen(false));

    const all = document.querySelector('[data-cat-all]');
    const items = [...document.querySelectorAll('[data-cat-item]')];
    all?.addEventListener('change', () => {
      if (all.checked) items.forEach((el) => { el.checked = false; });
      paintChecks(form || document);
    });
    items.forEach((el) => {
      el.addEventListener('change', () => {
        if (items.some((x) => x.checked) && all) all.checked = false;
        if (!items.some((x) => x.checked) && all) all.checked = true;
        paintChecks(form || document);
      });
    });

    form?.addEventListener('change', () => paintChecks(form));

    document.querySelectorAll('[data-under]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const min = document.querySelector('[data-price-min]');
        const max = document.querySelector('[data-price-max]');
        if (min) min.value = '';
        if (max) max.value = btn.getAttribute('data-under') || '';
        document.querySelectorAll('[data-under]').forEach((b) => {
          b.classList.toggle('border-foreground', b === btn);
          b.classList.toggle('bg-foreground', b === btn);
          b.classList.toggle('text-background', b === btn);
          b.classList.toggle('border-border', b !== btn);
        });
      });
    });

    ['data-price-min', 'data-price-max'].forEach((sel) => {
      document.querySelector(`[${sel}]`)?.addEventListener('input', (e) => {
        e.target.value = e.target.value.replace(/\D/g, '');
      });
    });

    paintChecks(form || document);
  }
  document.addEventListener('DOMContentLoaded', init);
})();
