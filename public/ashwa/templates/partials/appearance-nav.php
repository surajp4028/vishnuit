<?php
/** Shared Appearance sub-nav — Storefront tabs, lightly compact. */
$here = $here ?? basename($_SERVER['SCRIPT_NAME'] ?? '');
$appearTabs = [
    ['href' => 'appearance-site.php', 'label' => 'Overview', 'icon' => 'layout-grid'],
    ['href' => 'appearance-theme-library.php', 'label' => 'Themes', 'icon' => 'image'],
    ['href' => 'appearance-customize.php', 'label' => 'Customize', 'icon' => 'sliders-horizontal'],
    ['href' => 'appearance-plugins.php', 'label' => 'Plugins', 'icon' => 'package'],
    ['href' => 'appearance-general.php', 'label' => 'General', 'icon' => 'palette'],
    ['href' => 'appearance-header.php', 'label' => 'Header', 'icon' => 'store'],
    ['href' => 'appearance-footer.php', 'label' => 'Footer', 'icon' => 'file-text'],
    ['href' => 'appearance-menus.php', 'label' => 'Menus', 'icon' => 'menu'],
    ['href' => 'appearance-code.php', 'label' => 'Code & CSS', 'icon' => 'wrench'],
    ['href' => 'appearance-theme-editor.php', 'label' => 'Edit code', 'icon' => 'code'],
];
?>
<nav class="ashwa-appear-nav" aria-label="Appearance sections">
  <?php foreach ($appearTabs as $t):
    $on = $here === $t['href'] || ($t['href'] === 'appearance-menus.php' && str_starts_with($here, 'appearance-menus'));
  ?>
    <a href="<?= e(ashwa_url('seller/' . $t['href'])) ?>" class="ashwa-appear-tab<?= $on ? ' is-on' : '' ?>">
      <?= ashwa_icon($t['icon'], 'size-3.5') ?><?= e($t['label']) ?>
    </a>
  <?php endforeach; ?>
</nav>
