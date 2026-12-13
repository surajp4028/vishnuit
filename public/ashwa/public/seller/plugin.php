<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$slug = ashwa_str($_GET['slug'] ?? '', 40);
$row = ashwa_plugin_slug_ok($slug) ? ashwa_plugin_by_slug($slug) : null;
if (!$row || (string)($row['status'] ?? '') !== 'active') {
    ashwa_flash('error', 'Activate the plugin before opening its settings.');
    ashwa_redirect(ashwa_url('seller/appearance-plugins.php'));
}
$admin = ashwa_plugins_dir() . '/' . $slug . '/admin.php';
if (!is_file($admin)) {
    ashwa_flash('error', 'This plugin has no settings screen.');
    ashwa_redirect(ashwa_url('seller/appearance-plugins.php'));
}
require $admin;
