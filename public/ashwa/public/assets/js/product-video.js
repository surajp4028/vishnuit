/**
 * Storefront product video + card badge — port of Vishnuit product-video.tsx.
 */
(function () {
  'use strict';

  function enhance(el) {
    var video = el.querySelector('video');
    if (!video) return;
    var playBtn = el.querySelector('[data-pv-play]');
    var toggleBtn = el.querySelector('[data-pv-toggle]');
    var muteBtn = el.querySelector('[data-pv-mute]');
    var bar = el.querySelector('[data-pv-bar]');
    var auto = el.getAttribute('data-autoplay') !== '0';

    function setPlaying(on) {
      el.setAttribute('data-playing', on ? '1' : '0');
      if (playBtn) playBtn.classList.toggle('hidden', on);
    }
    video.addEventListener('play', function () { setPlaying(true); });
    video.addEventListener('pause', function () { setPlaying(false); });
    video.addEventListener('timeupdate', function () {
      if (bar && video.duration) bar.style.width = ((video.currentTime / video.duration) * 100) + '%';
    });
    function toggle() {
      if (video.paused) video.play().catch(function () {});
      else video.pause();
    }
    if (playBtn) playBtn.addEventListener('click', toggle);
    if (toggleBtn) toggleBtn.addEventListener('click', toggle);
    video.addEventListener('click', toggle);
    if (muteBtn) {
      muteBtn.addEventListener('click', function () {
        video.muted = !video.muted;
        el.setAttribute('data-muted', video.muted ? '1' : '0');
      });
    }
    if (auto && 'IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (entries) {
        entries.forEach(function (e) {
          if (e.isIntersecting) video.play().catch(function () { setPlaying(false); });
          else video.pause();
        });
      }, { threshold: 0.4 });
      io.observe(video);
    }
  }

  document.querySelectorAll('[data-product-video]').forEach(enhance);

  document.querySelectorAll('[data-video-badge]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.preventDefault();
      e.stopPropagation();
      var src = btn.getAttribute('data-video-src');
      var name = btn.getAttribute('data-video-name') || '';
      if (!src) return;
      var overlay = document.createElement('div');
      overlay.className = 'fixed inset-0 z-[100] grid place-items-center bg-black/80 p-4';
      overlay.setAttribute('role', 'dialog');
      overlay.setAttribute('aria-modal', 'true');
      overlay.innerHTML =
        '<div class="relative w-full max-w-[420px]">' +
        '<div data-product-video data-autoplay="1" data-playing="1" data-muted="0" class="group relative aspect-[9/16] max-h-[85dvh] w-full overflow-hidden rounded-2xl bg-black">' +
        '<video src="' + src.replace(/"/g, '&quot;') + '" playsinline loop autoplay class="size-full cursor-pointer object-cover"></video>' +
        '<button type="button" data-pv-play aria-label="Play video" class="absolute inset-0 m-auto hidden size-12 place-items-center rounded-full bg-black/55 text-white backdrop-blur">▶</button>' +
        '<div class="absolute right-2.5 bottom-3.5 flex gap-1.5">' +
        '<button type="button" data-pv-toggle aria-label="Pause" class="grid size-8 place-items-center rounded-full bg-black/55 text-white backdrop-blur">❚❚</button>' +
        '<button type="button" data-pv-mute aria-label="Mute" class="grid size-8 place-items-center rounded-full bg-black/55 text-white backdrop-blur">🔊</button></div>' +
        '<div class="absolute inset-x-0 bottom-0 h-1 bg-white/20"><div data-pv-bar class="h-full bg-white" style="width:0%"></div></div></div>' +
        '<button type="button" data-close aria-label="Close" class="absolute -top-3 -right-3 grid size-10 place-items-center rounded-full bg-white text-black shadow-xl">✕</button>' +
        '<p class="mt-3 truncate text-center text-sm font-semibold text-white"></p></div>';
      overlay.querySelector('p').textContent = name;
      function close() { overlay.remove(); document.body.style.overflow = prev; }
      var prev = document.body.style.overflow;
      document.body.style.overflow = 'hidden';
      overlay.addEventListener('click', function (ev) {
        if (ev.target === overlay || ev.target.closest('[data-close]')) close();
        else ev.stopPropagation();
      });
      document.addEventListener('keydown', function onKey(ev) {
        if (ev.key === 'Escape') { close(); document.removeEventListener('keydown', onKey); }
      });
      document.body.appendChild(overlay);
      enhance(overlay.querySelector('[data-product-video]'));
    });
  });
})();
