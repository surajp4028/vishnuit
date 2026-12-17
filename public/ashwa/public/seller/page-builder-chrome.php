<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$pageTitle = 'Storefront';
$ashwaNoIndex = true;
$ashwaPageChrome = ['header_mode' => 'solid', 'footer_mode' => 'hidden'];

$header = ashwa_theme_file('header.php');
if ($header === null) {
    http_response_code(500);
    exit('No installed theme provides header.php.');
}
require $header;
?>
<style>
  html, body { margin: 0; background: #fff; }
  header, [data-announce-bar], [data-announce-bar] + * { position: relative !important; top: auto !important; }
  a, button { pointer-events: none; }
</style>
<script>
(function () {
  function height() {
    var bar = document.querySelector('[data-announce-bar]');
    var header = document.querySelector('header');
    var top = bar ? bar.getBoundingClientRect().top : (header ? header.getBoundingClientRect().top : 0);
    var bottom = header ? header.getBoundingClientRect().bottom : (bar ? bar.getBoundingClientRect().bottom : 0);
    var total = Math.ceil(bottom - top);
    if (total < 24 || total > 220) total = 0;
    parent.postMessage({ type: 'ashwa-chrome-height', height: total }, location.origin);
  }
  height();
  window.addEventListener('load', height);
  window.addEventListener('resize', height);
})();
</script>
