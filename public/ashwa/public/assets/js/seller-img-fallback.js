/**
 * Seller panel: an image that can't load (file deleted, or a PDF/other file used as a picture)
 * shows a neutral placeholder instead of the browser's broken-image icon.
 */
(function () {
  var PH = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent(
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" fill="#f1f2f4"/>' +
    '<g fill="none" stroke="#a3a8b3" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="18" y="20" width="28" height="24" rx="3"/><circle cx="27" cy="29" r="3"/><path d="m46 38-7-7-15 13"/></g></svg>');
  function fix(img) {
    if (!img || img.tagName !== 'IMG' || img.dataset.fallback === '1' || !img.getAttribute('src')) return;
    img.dataset.fallback = '1';
    img.title = img.title || 'Image not available';
    img.src = PH;
  }
  document.addEventListener('error', function (e) { fix(e.target); }, true);
  // Images that already failed before this script ran.
  function sweep() {
    document.querySelectorAll('img').forEach(function (img) {
      if (img.complete && img.naturalWidth === 0) fix(img);
    });
  }
  if (document.readyState === 'complete') sweep(); else window.addEventListener('load', sweep);
})();
