/**
 * Hero carousel: snap scroll, auto-advance, pause on hover/touch, arrows + dots.
 * On desktop a multi-slide hero keeps the previous and next slides in view.
 */
(function () {
  function desktopMulti(root) {
    return root.hasAttribute('data-hero-multi') && window.matchMedia('(min-width: 768px)').matches;
  }

  function init(root) {
    const track = root.querySelector('[data-carousel-track]');
    if (!track) return;
    let slides = [...track.querySelectorAll('[data-slide]')];
    if (!slides.length) return;

    const intervalSec = Math.max(2, Number(root.getAttribute('data-interval') || 5));
    const dotsWrap = root.querySelector('[data-dots]');
    const prevBtn = root.querySelector('[data-carousel-prev]');
    const nextBtn = root.querySelector('[data-carousel-next]');
    let i = 0;
    let paused = false;
    let timer = null;
    let touchResume = null;
    let cloned = false;

    function clearClones() {
      track.querySelectorAll('[data-clone]').forEach((n) => n.remove());
      cloned = false;
    }

    function ensureClones() {
      if (!desktopMulti(root) || slides.length < 2) {
        if (cloned) clearClones();
        return;
      }
      if (cloned) return;
      const first = slides[0].cloneNode(true);
      const last = slides[slides.length - 1].cloneNode(true);
      [first, last].forEach((c) => {
        c.removeAttribute('data-slide');
        c.setAttribute('data-clone', '1');
        c.setAttribute('aria-hidden', 'true');
      });
      track.insertBefore(last, slides[0]);
      track.appendChild(first);
      cloned = true;
    }

    function paintDots() {
      if (!dotsWrap) return;
      [...dotsWrap.children].forEach((d, n) => {
        d.className =
          'h-1.5 rounded-full bg-white transition-all' +
          (n === i ? ' w-6' : ' w-1.5 opacity-50');
      });
    }

    function leftFor(el) {
      if (!desktopMulti(root) || slides.length < 2) return el.offsetLeft;
      return el.offsetLeft - (track.clientWidth - el.offsetWidth) / 2;
    }

    function go(n, smooth) {
      if (slides.length < 2) return;
      const k = ((n % slides.length) + slides.length) % slides.length;
      ensureClones();
      const target = slides[k];
      track.scrollTo({ left: leftFor(target), behavior: smooth === false ? 'auto' : 'smooth' });
      i = k;
      paintDots();
    }

    function onScroll() {
      const mid = track.scrollLeft + track.clientWidth / 2;
      let best = 0;
      let dist = Infinity;
      slides.forEach((el, n) => {
        const c = el.offsetLeft + el.offsetWidth / 2;
        const d = Math.abs(c - mid);
        if (d < dist) {
          dist = d;
          best = n;
        }
      });
      if (best !== i) {
        i = best;
        paintDots();
      }
    }

    function arm() {
      clearInterval(timer);
      if (slides.length < 2 || paused) return;
      timer = window.setInterval(() => go(i + 1), intervalSec * 1000);
    }

    if (dotsWrap && slides.length > 1) {
      dotsWrap.innerHTML = '';
      slides.forEach((_, n) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('aria-label', 'Slide ' + (n + 1));
        b.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          go(n);
          arm();
        });
        dotsWrap.appendChild(b);
      });
      paintDots();
    }

    track.addEventListener('scroll', onScroll, { passive: true });
    root.addEventListener('mouseenter', () => {
      paused = true;
      arm();
    });
    root.addEventListener('mouseleave', () => {
      paused = false;
      arm();
    });
    root.addEventListener(
      'touchstart',
      () => {
        paused = true;
        arm();
        clearTimeout(touchResume);
      },
      { passive: true }
    );
    root.addEventListener(
      'touchend',
      () => {
        clearTimeout(touchResume);
        touchResume = setTimeout(() => {
          paused = false;
          arm();
        }, 4000);
      },
      { passive: true }
    );

    prevBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      go(i - 1);
      arm();
    });
    nextBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      go(i + 1);
      arm();
    });

    window.addEventListener('resize', () => {
      clearClones();
      ensureClones();
      go(i, false);
    });

    ensureClones();
    requestAnimationFrame(() => go(0, false));
    arm();
  }

  function boot() {
    document.querySelectorAll('[data-carousel]').forEach((node) => {
      if (node.getAttribute('data-carousel-ready') === '1') return;
      node.setAttribute('data-carousel-ready', '1');
      init(node);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
  new MutationObserver(boot).observe(document.documentElement, { childList: true, subtree: true });
})();
