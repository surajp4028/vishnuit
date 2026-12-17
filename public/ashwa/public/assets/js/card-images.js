/**
 * Exact port of Vishnuit CardImages (catalog/card-images.tsx):
 * on hover the card plays through its photos (crossfade), with tiny progress bars.
 */
(function () {
  function init(root) {
    const imgs = [...root.querySelectorAll('[data-card-img]')];
    if (imgs.length < 2) return;
    const bars = [...root.querySelectorAll('[data-card-bar]')];
    let i = 0;
    let timer = null;

    function paint() {
      imgs.forEach((el, k) => {
        el.classList.toggle('opacity-100', k === i);
        el.classList.toggle('opacity-0', k !== i);
      });
      bars.forEach((el, k) => {
        el.className =
          'h-[3px] flex-1 rounded-full ' + (k === i ? 'bg-white' : 'bg-white/45');
      });
    }

    function stop() {
      if (timer) clearInterval(timer);
      timer = null;
      i = 0;
      paint();
    }

    function start() {
      // Theme setting "Play more photos on hover" (Appearance → Customize).
      if (document.body && document.body.getAttribute('data-theme-card-hover') === '0') return;
      if (timer) return;
      i = 1;
      paint();
      timer = setInterval(() => {
        i = (i + 1) % imgs.length;
        paint();
      }, 1100);
    }

    root.addEventListener('mouseenter', start);
    root.addEventListener('mouseleave', stop);
    paint();
  }

  function boot() {
    document.querySelectorAll('[data-card-images]').forEach((node) => {
      if (node.getAttribute('data-card-ready') === '1') return;
      node.setAttribute('data-card-ready', '1');
      init(node);
    });
  }
  document.addEventListener('DOMContentLoaded', boot);
  new MutationObserver(boot).observe(document.documentElement, { childList: true, subtree: true });
})();
