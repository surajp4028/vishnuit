/**
 * Exact port of Vishnuit StickyColumn (catalog/sticky-column.tsx):
 * sticky side column; when taller than viewport, top adjusts so bottom stays visible.
 */
(function () {
  function init(el) {
    const offset = Number(el.getAttribute('data-sticky-offset') || 128);
    const calc = () => {
      const header = document.querySelector('header');
      const clear = header ? Math.ceil(header.getBoundingClientRect().height) + 12 : offset;
      const fitted = Math.min(offset, window.innerHeight - el.offsetHeight - 24);
      const top = Math.max(fitted, Math.min(offset, clear));
      el.style.top = top + 'px';
    };
    calc();
    if (typeof ResizeObserver !== 'undefined') {
      const ro = new ResizeObserver(calc);
      ro.observe(el);
    }
    window.addEventListener('resize', calc);
  }
  document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-sticky-column]').forEach(init);
  });
})();
