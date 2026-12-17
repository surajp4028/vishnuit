<?php
/**
 * Shown when the active theme does not use the core Header / Footer / General screen
 * (theme.json "supports": appearance_header | appearance_footer | appearance_general).
 * A theme can ship its own customizer.php instead, or declare "settings" for Appearance → Customize.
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
    <p class="mt-0.5 text-[13px] text-muted"><?= e((string)($meta['name'] ?? $slug)) ?> draws its own <?= e(strtolower($title)) ?>, so the standard <?= e($title) ?> options don’t apply to it. Your saved options are kept and come back if you switch to a theme that uses them.</p>
  </div>
  <?php if (function_exists('ashwa_theme_settings_schema') && ashwa_theme_settings_schema($slug)): ?>
  <a href="<?= e(ashwa_url('seller/appearance-customize.php')) ?>" class="<?= e(ashwa_ui_card_sm()) ?> flex items-center justify-between gap-3 p-4 text-[13px] font-semibold hover:bg-foreground/[.03]">
    <span>This theme’s own options are in Customize</span><span aria-hidden="true">→</span>
  </a>
  <?php endif; ?>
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
