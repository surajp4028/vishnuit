<?php
declare(strict_types=1);

$store = ashwa_store_settings();
$parts = array_values(array_filter(explode('/', ashwa_request_path()), static fn($s) => $s !== ''));
// /pages/{slug}
$slug = (string)($parts[1] ?? '');
$page = ashwa_page_by_slug($slug, true);
if (!$page) {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}
if ((string)($page['system_key'] ?? '') === 'home') {
    ashwa_redirect(ashwa_url());
}
if (ashwa_page_is_posts_page($page)) {
    ashwa_redirect(ashwa_blog_index_url());
}
ashwa_serve_cms_page($page, $store);
