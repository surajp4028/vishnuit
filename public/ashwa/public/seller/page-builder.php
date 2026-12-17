<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$type = ashwa_builder_type((string)($_GET['type'] ?? 'page'));
$id = (int)($_GET['id'] ?? 0);
$entity = ashwa_builder_resolve_entity($id > 0 ? $id : null, $type);
if (!$entity) {
    $back = $type === 'post'
        ? ashwa_url('seller/posts.php' . ($id > 0 ? '?edit=' . $id : ''))
        : ashwa_url('seller/pages.php' . ($id > 0 ? '?edit=' . $id : ''));
    ashwa_flash('error', $id > 0
        ? ($type === 'post'
            ? 'That post can’t open in the builder (missing or trashed).'
            : 'That page can’t open in the builder (missing, trashed, or locked).')
        : 'Nothing is ready for the builder yet.');
    ashwa_redirect($back);
}

$doc = ashwa_builder_working_doc($entity);
$asset = static function (string $file) : string {
    $path = ASHWA_ROOT . '/public/builder/' . $file;
    $v = is_file($path) ? (string)filemtime($path) : '1';
    return ashwa_url('builder/' . $file) . '?v=' . $v;
};
$eid = (int)$entity['id'];
$api = ashwa_url('seller/page-builder-api.php?type=' . rawurlencode($type) . '&id=' . $eid);
$status = $type === 'post'
    ? (!empty($entity['published']) ? 'publish' : 'draft')
    : (string)($entity['status'] ?? 'draft');
$publicUrl = $type === 'post'
    ? (function_exists('ashwa_post_permalink') ? ashwa_post_permalink($entity) : '')
    : ashwa_page_public_url($entity);
$backUrl = $type === 'post'
    ? ashwa_url('seller/posts.php?edit=' . $eid)
    : ashwa_url('seller/pages.php?edit=' . $eid);
$boot = [
    'mode' => 'edit',
    'entityType' => $type,
    'pageId' => $eid,
    // Bust stale localStorage that still held the 1.1.0 demo Home canvas.
    'storageKey' => $type . '-' . $eid . '-112',
    'title' => (string)$entity['title'],
    'status' => $status,
    'hasDraft' => (string)($entity['builder_draft'] ?? '') !== '',
    'hasRevision' => (static function (array $entity): bool {
        $revs = json_decode((string)($entity['builder_revisions'] ?? '[]'), true);
        return is_array($revs) && $revs !== [];
    })($entity),
    'api' => $api,
    'csrf' => ashwa_csrf_token(),
    'publicUrl' => $publicUrl,
    'pagesUrl' => $backUrl,
    'backLabel' => $type === 'post' ? 'Edit blog' : 'Edit page',
    'chromeUrl' => ashwa_url('seller/page-builder-chrome.php'),
    'uploadUrl' => ashwa_url('seller/upload-media.php'),
    'mediaUrl' => ashwa_url('seller/upload-media.php'),
    'categories' => ashwa_builder_categories(),
    'look' => ashwa_builder_look(),
    'doc' => $doc,
];
$sf = ashwa_builder_storefront();
$boot['storefront'] = $sf;
$boot['theme'] = $sf['theme'] ?? null;
$js = ASHWA_ROOT . '/public/builder/builder.js';
$themeCss = function_exists('ashwa_appearance_general_css') ? ashwa_appearance_general_css() : '';
$themeCss = preg_replace('/^:root\{/', '.ashwa-store{', $themeCss) ?? $themeCss;
$themeCss = preg_replace('/body\{[^}]*\}/', '', $themeCss) ?? $themeCss;
$themeCss = str_replace(
    ['h1,.ashwa-h1{', 'h2,.ashwa-h2{', 'h3,.ashwa-h3{', 'h4,.ashwa-h4{', 'p,.ashwa-p{', 'a:hover{', '.font-display{', '.max-w-7xl,.container-x{'],
    ['.ashwa-store h1,.ashwa-store .ashwa-h1{', '.ashwa-store h2,.ashwa-store .ashwa-h2{', '.ashwa-store h3,.ashwa-store .ashwa-h3{', '.ashwa-store h4,.ashwa-store .ashwa-h4{', '.ashwa-store p,.ashwa-store .ashwa-p{', '.ashwa-store a:hover{', '.ashwa-store .font-display{', '.ashwa-store .max-w-7xl,.ashwa-store .container-x{'],
    $themeCss
);
$kind = $type === 'post' ? 'Post' : 'Page';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Builder · <?= e((string)$entity['title']) ?></title>
  <link rel="icon" href="<?= e(ashwa_asset('img/ashwa-mark.png')) ?>" type="image/png">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,500;0,700;1,500&family=DM+Sans:ital,opsz,wght@0,9..40,400;0,9..40,700;1,9..40,400&family=Inter:wght@300;400;500;600;700;800;900&family=Outfit:wght@400;600;700&family=Playfair+Display:ital,wght@0,500;0,700;1,500&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Poppins:ital,wght@0,400;0,600;0,700;1,400&family=Roboto:wght@400;500;700&display=swap" rel="stylesheet">
  <?php
  // The canvas should look like the live store: the active theme prints its storefront styles here
  // (ashwa_builder_enqueue_styles). Themes that don't hook it get the classic store sheets.
  if (ashwa_has_action('ashwa_builder_enqueue_styles')) {
      ashwa_do_action('ashwa_builder_enqueue_styles');
  } else {
      echo '<link rel="stylesheet" href="' . e(ashwa_asset('css/vishnuit-tw.css')) . "\">\n";
      echo '  <link rel="stylesheet" href="' . e(ashwa_asset('css/ashwa-extras.css')) . "\">\n";
  }
  if (function_exists('ashwa_theme_settings_css') && ($ashwaSettingsCss = ashwa_theme_settings_css()) !== '') {
      echo '  <style id="ashwa-theme-settings">' . $ashwaSettingsCss . "</style>\n";
  }
  ?>
  <link rel="stylesheet" href="<?= e(ashwa_asset('css/ashwa.css')) ?>">
  <style><?= $themeCss ?></style>
  <link rel="stylesheet" href="<?= e(ashwa_asset('css/elementor-dark.css')) ?>">
  <?php if (is_file(ASHWA_ROOT . '/public/builder/builder.css')): ?>
    <link rel="stylesheet" href="<?= e($asset('builder.css')) ?>">
  <?php endif; ?>
</head>
<body class="ashwa-builder ashwa-studio" oncontextmenu="return false">
  <div id="root"></div>
  <?php if (!is_file($js)): ?>
    <p style="font-family:sans-serif;padding:2rem">Builder assets are missing. Run the builder build, then reload.</p>
  <?php else: ?>
    <script>window.__ASHWA_BUILDER__ = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
    <script>window.ASHWA_BASE=<?= json_encode(rtrim(ashwa_web_path(), '/')) ?>;window.ASHWA_CSRF=<?= json_encode(ashwa_csrf_token()) ?>;</script>
    <script type="module" src="<?= e($asset('builder.js')) ?>"></script>
    <script src="<?= e(ashwa_asset('js/card-images.js')) ?>" defer></script>
    <script src="<?= e(ashwa_asset('js/wishlist.js')) ?>" defer></script>
    <script src="<?= e(ashwa_asset('js/product-video.js')) ?>" defer></script>
    <script src="<?= e(ashwa_asset('js/carousel.js')) ?>" defer></script>
    <script src="<?= e(ashwa_asset('js/testimonials-marquee.js')) ?>" defer></script>
    <script src="<?= e(ashwa_asset('js/store-chrome.js')) ?>" defer></script>
  <?php endif; ?>
</body>
</html>
