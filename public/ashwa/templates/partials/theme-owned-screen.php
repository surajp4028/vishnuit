<?php
/**
 * Header, Footer, and General belong to the active theme.
 * Roar keeps its own screens. Every other theme uses its customizer.php.
 *
 * @var string $ashwaThemeScreen header|footer|general
 */
$slug = ashwa_active_theme();
$custom = ashwa_theme_dir($slug) . '/customizer.php';
if (is_file($custom)) {
    require $custom;
    exit;
}

$meta = ashwa_theme_metadata($slug) ?: ['name' => $slug, 'author' => '', 'version' => ''];
$labels = ['header' => 'Header', 'footer' => 'Footer', 'general' => 'General'];
$title = $labels[$ashwaThemeScreen] ?? 'Theme';
ob_start();
?>
<div class="ashwa-appear space-y-3">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <?= ashwa_seller_flash() ?>
  <div>
    <h1 class="font-display text-xl font-extrabold tracking-tight"><?= e((string)($meta['name'] ?? $slug)) ?> · <?= e($title) ?></h1>
    <p class="mt-0.5 text-[13px] text-muted">Header, footer, and colors belong to this theme. Another theme’s layout stays saved until you activate that theme again.</p>
  </div>
  <section class="<?= e(ashwa_ui_card_sm()) ?> space-y-2 p-4">
    <p class="text-[13px]">Files in this theme</p>
    <ul class="text-[13px] text-muted">
      <?php foreach (['style.css', 'header.php', 'footer.php', 'index.php', 'functions.php'] as $file): ?>
        <li><?= e($file) ?> <?= is_file(ashwa_theme_dir($slug) . '/' . $file) ? 'is in the theme' : 'is not in this theme' ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>
<?php
$content = ob_get_clean();
$pageTitle = $title;
require ASHWA_ROOT . '/templates/layouts/seller.php';
exit;
