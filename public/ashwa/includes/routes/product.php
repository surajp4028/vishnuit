<?php
declare(strict_types=1);

$store = ashwa_store_settings();
// Use store-relative path so /ashwa/p/slug works (not just /p/slug on domain root).
$parts = array_values(array_filter(explode('/', ashwa_request_path()), static fn($s) => $s !== ''));
// Expect: p/{slug}
$slug = ($parts[0] ?? '') === 'p' ? (string)($parts[1] ?? '') : (string)($parts[1] ?? '');
$slug = ashwa_str($slug, 180);
$p = $slug !== ''
    ? ashwa_fetch('SELECT * FROM `' . ashwa_table('products') . "` WHERE slug = ? AND status='active'", [$slug])
    : null;
if (!$p) {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}
$pageTitle = $p['name'] . ' — ' . $store['name'];
ashwa_view('store/product', compact('store', 'p', 'pageTitle'), 'store');
