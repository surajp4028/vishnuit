<?php
declare(strict_types=1);

$store = ashwa_store_settings();
$parts = array_values(array_filter(explode('/', ashwa_request_path()), static fn($s) => $s !== ''));
// Expect: page/{key}
$key = ($parts[0] ?? '') === 'page' ? (string)($parts[1] ?? '') : (string)($parts[1] ?? '');
$key = ashwa_str($key, 40);
$titles = [
    'privacy' => 'Privacy Policy',
    'terms' => 'Terms & Conditions',
    'refund' => 'Refund & Exchange',
    'shipping' => 'Shipping Policy',
];
if (!isset($titles[$key])) {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}

ashwa_pages_ensure_seeded();
$cms = ashwa_page_by_system_key($key);
if ($cms) {
    if ((string)($cms['status'] ?? '') !== 'publish') {
        http_response_code(404);
        ashwa_view('store/404', compact('store'), 'store');
        return;
    }
    if (!ashwa_serve_posts_page_if_needed($cms, $store)) {
        ashwa_serve_cms_page($cms, $store);
    }
    return;
}

// Legacy storefront settings fallback
if (empty($store['pages'][$key]['on'])) {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}
$pageTitle = $titles[$key] . ' — ' . $store['name'];
$contentText = $store['pages'][$key]['content'] ?: $titles[$key];
ashwa_view('store/page', compact('store', 'pageTitle', 'contentText', 'key', 'titles'), 'store');
