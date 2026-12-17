/**
 * Hero carousel: transform-based infinite loop, or a cross-fade (data-effect="fade").
 * The track is not a scrollport, so a mouse over the slider still scrolls the page.
 * Options on [data-carousel]: data-interval (seconds), data-autoplay="0" to stop autoplay,
 * data-effect="fade". Autoplay also stops for prefers-reduced-motion, keyboard focus,
 * hidden tabs and the pause button.
 */
(function () {
  function desktopMulti(root) {
    return root.hasAttribute('data-hero-multi') && window.matchMedia('(min-width: 768px)').matches;
  }

  function init(root) {
    const track = root.querySelector('[data-carousel-track]');
    if (!track) return;
    const slides = [...track.querySelectorAll('[data-slide]')];
    if (slides.length < 2) return;

    const intervalSec = Math.max(2, Number(root.getAttribute('data-interval') || 5));
    const dotsWrap = root.querySelector('[data-dots]');
    const prevBtn = root.querySelector('[data-carousel-prev]');
    const nextBtn = root.querySelector('[data-carousel-next]');
    const n = slides.length;
    const fade = root.getAttribute('data-effect') === 'fade';
    const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const autoplay = root.getAttribute('data-autoplay') !== '0';
    let userPaused = false;
    let settleTimer = null;
    let index = 0;
    // Two clones on each side: in the desktop "peek" layout both neighbours of the centred slide are
    // visible, so with one clone the far side went blank while moving onto a clone.
    const CL = fade ? 0 : 2;
    let ext = CL;
    let paused = false;
    let timer = null;
    let busy = false;
    let touchResume = null;

    if (fade) {
      // Stack slides in one grid cell; only opacity changes. The desktop "peek" layout does not apply.
      root.removeAttribute('data-hero-multi');
      track.style.display = 'grid';
      slides.forEach((s, k) => {
        s.style.gridArea = '1 / 1';
        s.style.width = '100%';
        s.style.transition = 'opacity 700ms ease';
        showFade(s, k === 0);
      });
    } else {
      const mk = (k) => {
        const c = slides[((k % n) + n) % n].cloneNode(true);
        c.removeAttribute('data-slide');
        c.setAttribute('data-clone', '1');
        c.setAttribute('aria-hidden', 'true');
        c.setAttribute('inert', '');
        return c;
      };
      for (let k = 1; k <= CL; k++) track.insertBefore(mk(n - k), track.firstChild);
      for (let k = 0; k < CL; k++) track.appendChild(mk(k));
    }
    track.querySelectorAll('img').forEach((img) => {
      img.draggable = false;
      img.loading = 'eager';
      img.decoding = 'sync';
      if (typeof img.decode === 'function') img.decode().catch(() => {});
    });

    function paintDots() {
      if (!dotsWrap) return;
      [...dotsWrap.children].forEach((d, k) => {
        d.className =
          'h-1.5 rounded-full bg-white transition-all' +
          (k === index ? ' w-6' : ' w-1.5 opacity-50');
      });
    }

    function showFade(s, on) {
      s.style.opacity = on ? '1' : '0';
      s.style.zIndex = on ? '1' : '0';
      s.style.pointerEvents = on ? '' : 'none';
      s.setAttribute('aria-hidden', on ? 'false' : 'true');
      if (on) s.removeAttribute('inert'); else s.setAttribute('inert', '');
    }

    function sizeSlides() {
      if (fade) return root.clientWidth || window.innerWidth;
      const view = root.clientWidth || window.innerWidth;
      const slideW = desktopMulti(root) ? Math.round(view * 0.62) : view;
      root.style.setProperty('--ashwa-slide', slideW + 'px');
      track.querySelectorAll('[data-slide], [data-clone]').forEach((el) => {
        el.style.flex = '0 0 ' + slideW + 'px';
        el.style.width = slideW + 'px';
      });
      return slideW;
    }

    function metrics() {
      const slideW = sizeSlides();
      const styles = getComputedStyle(track);
      const gap = parseFloat(styles.columnGap || styles.gap || '0') || 0;
      return { gap, slideW, view: root.clientWidth || window.innerWidth };
    }

    function xFor(extIndex) {
      const { gap, slideW, view } = metrics();
      const step = slideW + gap;
      const raw = extIndex * step;
      if (!desktopMulti(root)) return raw;
      return raw - (view - slideW) / 2;
    }

    function apply(animate) {
      if (fade) {
        slides.forEach((s, k) => showFade(s, k === index));
        return;
      }
      track.style.transition = animate ? 'transform 650ms cubic-bezier(.22,.61,.36,1)' : 'none';
      track.style.transform = 'translate3d(' + -xFor(ext) + 'px,0,0)';
    }

    function settle() {
      clearTimeout(settleTimer);
      if (fade) {
        busy = false;
        return;
      }
      if (ext < CL || ext >= CL + n) {
        ext = CL + index;
        apply(false);
      }
      busy = false;
    }

    function go(delta) {
      if (busy && delta !== 0) return;
      busy = true;
      ext += delta;
      index = ((index + delta) % n + n) % n;
      paintDots();
      apply(true);
      // transitionend can be skipped (hidden tab, reduced motion, interrupted transition): never stay busy.
      clearTimeout(settleTimer);
      settleTimer = setTimeout(settle, 900);
    }

    function goTo(k) {
      if (busy) return;
      const target = ((k % n) + n) % n;
      const delta = target - index;
      if (delta === 0) return;
      go(delta);
    }

    if (dotsWrap) {
      dotsWrap.innerHTML = '';
      slides.forEach((_, k) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.setAttribute('aria-label', 'Slide ' + (k + 1));
        b.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          goTo(k);
          arm();
        });
        dotsWrap.appendChild(b);
      });
      paintDots();
    }

    track.addEventListener('transitionend', (e) => {
      if (e.target !== track || e.propertyName !== 'transform') return;
      settle();
    });
    track.addEventListener('transitioncancel', (e) => {
      if (e.target !== track) return;
      settle();
    });

    function arm() {
      clearInterval(timer);
      if (!autoplay || paused || userPaused || reduceMotion.matches || document.hidden) return;
      timer = window.setInterval(() => go(1), intervalSec * 1000);
    }

    // WCAG 2.2.2: moving content needs a pause control.
    let pauseBtn = null;
    if (autoplay && !reduceMotion.matches) {
      pauseBtn = document.createElement('button');
      pauseBtn.type = 'button';
      pauseBtn.className = 'ashwa-hero-pause';
      pauseBtn.style.cssText = 'position:absolute;right:16px;bottom:14px;z-index:20;display:grid;place-items:center;width:32px;height:32px;border-radius:999px;border:0;background:rgba(0,0,0,.45);color:#fff;font:700 11px/1 system-ui,sans-serif;cursor:pointer;';
      const paintPause = () => {
        pauseBtn.textContent = userPaused ? '\u25B6' : '\u275A\u275A';
        pauseBtn.setAttribute('aria-label', userPaused ? 'Play slideshow' : 'Pause slideshow');
        pauseBtn.setAttribute('aria-pressed', userPaused ? 'true' : 'false');
      };
      paintPause();
      pauseBtn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        userPaused = !userPaused;
        paintPause();
        arm();
      });
      root.appendChild(pauseBtn);
    }
    root.addEventListener('focusin', () => { paused = true; arm(); });
    root.addEventListener('focusout', (e) => {
      if (root.contains(e.relatedTarget)) return;
      paused = false;
      arm();
    });
    document.addEventListener('visibilitychange', arm);
    reduceMotion.addEventListener?.('change', arm);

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

    let startX = 0;
    let startY = 0;
    let dragging = false;
    let dragged = false;
    let pointerId = null;
    let baseX = 0;
    // Links and images start the browser's own drag, which cancels pointer events: block it.
    root.addEventListener('dragstart', (e) => e.preventDefault());
    root.addEventListener('pointerdown', (e) => {
      if (e.pointerType === 'mouse' && e.button !== 0) return;
      if (e.target.closest('button')) return;
      if (busy) return;
      if (!fade) baseX = -xFor(ext);
      startX = e.clientX;
      startY = e.clientY;
      dragging = true;
      dragged = false;
      pointerId = e.pointerId;
      paused = true;
      arm();
    });
    root.addEventListener('pointermove', (e) => {
      if (!dragging || e.pointerId !== pointerId) return;
      if (!dragged && Math.abs(e.clientX - startX) > 8 && Math.abs(e.clientX - startX) > Math.abs(e.clientY - startY)) {
        dragged = true;
        root.classList.add('is-dragging');
        try { root.setPointerCapture(e.pointerId); } catch (err) {}
      }
      if (dragged && !fade) {
        // Follow the finger / mouse.
        track.style.transition = 'none';
        track.style.transform = 'translate3d(' + (baseX + (e.clientX - startX)) + 'px,0,0)';
      }
    });
    root.addEventListener('pointerup', (e) => {
      if (!dragging || (pointerId !== null && e.pointerId !== pointerId)) return;
      dragging = false;
      pointerId = null;
      if (e.pointerType === 'mouse') {
        paused = root.matches(':hover');
        arm();
      }
      root.classList.remove('is-dragging');
      const dx = e.clientX - startX;
      const dy = e.clientY - startY;
      if (Math.abs(dx) < 36 || Math.abs(dx) < Math.abs(dy)) {
        if (dragged && !fade) apply(true); // not far enough: spring back
        if (Math.abs(dx) < 8) dragged = false;
        return;
      }
      dragged = true;
      go(dx < 0 ? 1 : -1);
      arm();
    });
    root.addEventListener('pointercancel', () => {
      dragging = false;
      pointerId = null;
      root.classList.remove('is-dragging');
      if (!fade) apply(true);
    });
    root.addEventListener('click', (e) => {
      if (!dragged) return;
      dragged = false;
      e.preventDefault();
      e.stopPropagation();
    }, true);

    prevBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      go(-1);
      arm();
    });
    nextBtn?.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      go(1);
      arm();
    });

    let resizeTimer = null;
    window.addEventListener('resize', () => {
      clearTimeout(resizeTimer);
      resizeTimer = setTimeout(() => {
        // A resize mid-animation cancels the transition; settle so the slider never stays busy.
        sizeSlides();
        apply(false);
        settle();
      }, 80);
    });

    apply(false);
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
