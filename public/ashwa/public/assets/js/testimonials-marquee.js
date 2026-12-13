/**
 * Exact port of Vishnuit Testimonials Row (catalog/testimonials.tsx):
 * endlessly scrolling rows, pause on hover/touch, mouse drag, touch swipe.
 */
(function () {
  function initRow(el, reverse) {
    const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let paused = false;
    let raf = 0;
    let last = performance.now();
    let drag = null;
    const half = () => el.scrollWidth / 2;
    let pos = reverse ? half() - 1 : 1;
    const norm = (v) => {
      const h = half();
      return h > 0 ? ((v % h) + h) % h || 1 : v;
    };
    const apply = () => {
      el.scrollLeft = pos;
    };
    apply();
    const tick = (t) => {
      const dt = Math.min(64, t - last);
      last = t;
      if (!paused && !drag && !reduce) {
        pos = norm(pos + (reverse ? -1 : 1) * dt * 0.035);
        apply();
      }
      raf = requestAnimationFrame(tick);
    };
    raf = requestAnimationFrame(tick);

    const down = (e) => {
      if (e.pointerType !== 'mouse') return;
      drag = { x: e.clientX, left: pos };
      el.setPointerCapture(e.pointerId);
      el.style.cursor = 'grabbing';
    };
    const move = (e) => {
      if (!drag) return;
      pos = norm(drag.left - (e.clientX - drag.x));
      apply();
    };
    const up = () => {
      drag = null;
      el.style.cursor = '';
    };
    const onScroll = () => {
      if (Math.abs(el.scrollLeft - pos) > 2) {
        pos = norm(el.scrollLeft);
        if (pos !== el.scrollLeft) apply();
      }
    };
    const pause = () => {
      paused = true;
    };
    const resume = () => {
      paused = false;
    };
    let touchTimer = 0;
    const touch = () => {
      paused = true;
      clearTimeout(touchTimer);
      touchTimer = window.setTimeout(() => {
        paused = false;
      }, 2500);
    };
    el.addEventListener('pointerdown', down);
    el.addEventListener('pointermove', move);
    el.addEventListener('pointerup', up);
    el.addEventListener('pointercancel', up);
    el.addEventListener('mouseenter', pause);
    el.addEventListener('mouseleave', resume);
    el.addEventListener('touchstart', touch, { passive: true });
    el.addEventListener('scroll', onScroll, { passive: true });
  }

  function boot() {
    document.querySelectorAll('[data-testimonial-row]').forEach((el) => {
      if (el.getAttribute('data-testimonial-ready') === '1') return;
      el.setAttribute('data-testimonial-ready', '1');
      initRow(el, el.getAttribute('data-reverse') === '1');
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
  new MutationObserver(boot).observe(document.documentElement, { childList: true, subtree: true });
})();
