<?php
declare(strict_types=1);

/**
 * WordPress-style site settings (General, Reading, Writing, Permalinks, Discussion, Media).
 * Themes and plugins are not part of this.
 */

function ashwa_site_settings_defaults(): array
{
    return [
        'timezone' => 'Asia/Kolkata',
        'date_format' => 'F j, Y',
        'time_format' => 'g:i a',
        'week_starts_on' => 0,
        'show_on_front' => 'store',
        'page_on_front' => 0,
        'page_for_posts' => 0,
        'posts_per_page' => 10,
        'default_category_id' => 0,
        'permalink' => 'post',
        'category_base' => 'category',
        'uploads_yearmonth' => 1,
        'thumb_w' => 150,
        'thumb_h' => 150,
        'medium_w' => 300,
        'medium_h' => 300,
        'large_w' => 1024,
        'large_h' => 1024,
        'comments_open' => 1,
        'comment_moderation' => 0,
        'discourage_search' => 0,
    ];
}

function ashwa_site_reserved_routes(): array
{
    return [
        'home', 'shop', 'p', 'cart', 'checkout', 'api', 'oauth', 'invoice', 'download',
        'page', 'pages', 'contact', 'about', 'news', 'blog', 'track', 'login', 'register',
        'account', 'logout', 'seller', 'forgot', 'forgot-password', 'uploads', 'assets',
        'install', 'og.jpg', 'og.jpeg', 'share-card.jpg', 'sitemap.xml', 'robots.txt',
    ];
}

function ashwa_site_settings(bool $fresh = false): array
{
    static $cached = null;
    if ($fresh) {
        $cached = null;
    }
    if (is_array($cached)) {
        return $cached;
    }
    $defaults = ashwa_site_settings_defaults();
    $raw = [];
    try {
        $got = ashwa_option('site_settings', []);
        if (is_array($got)) {
            $raw = $got;
        }
    } catch (Throwable) {
        $raw = [];
    }
    $s = array_merge($defaults, $raw);
    $tz = (string)$s['timezone'];
    if (!in_array($tz, timezone_identifiers_list(), true)) {
        $tz = 'Asia/Kolkata';
    }
    $front = (string)$s['show_on_front'];
    if (!in_array($front, ['store', 'posts', 'page'], true)) {
        $front = 'store';
    }
    $perm = (string)$s['permalink'];
    if (!in_array($perm, ['plain', 'day', 'month', 'numeric', 'post'], true)) {
        $perm = 'post';
    }
    $base = strtolower(preg_replace('/[^a-z0-9\-]/', '', (string)$s['category_base']) ?? '');
    if ($base === '' || in_array($base, ashwa_site_reserved_routes(), true)) {
        $base = 'category';
    }
    $week = (int)$s['week_starts_on'];
    if ($week < 0 || $week > 6) {
        $week = 0;
    }
    $cached = [
        'timezone' => $tz,
        'date_format' => ashwa_site_date_token((string)$s['date_format'], 'F j, Y'),
        'time_format' => ashwa_site_date_token((string)$s['time_format'], 'g:i a'),
        'week_starts_on' => $week,
        'show_on_front' => $front,
        'page_on_front' => max(0, (int)$s['page_on_front']),
        'page_for_posts' => max(0, (int)$s['page_for_posts']),
        'posts_per_page' => max(1, min(100, (int)$s['posts_per_page'])),
        'default_category_id' => max(0, (int)$s['default_category_id']),
        'permalink' => $perm,
        'category_base' => $base,
        'uploads_yearmonth' => !empty($s['uploads_yearmonth']) ? 1 : 0,
        'thumb_w' => max(16, min(2000, (int)$s['thumb_w'])),
        'thumb_h' => max(16, min(2000, (int)$s['thumb_h'])),
        'medium_w' => max(16, min(4000, (int)$s['medium_w'])),
        'medium_h' => max(16, min(4000, (int)$s['medium_h'])),
        'large_w' => max(16, min(8000, (int)$s['large_w'])),
        'large_h' => max(16, min(8000, (int)$s['large_h'])),
        'comments_open' => !empty($s['comments_open']) ? 1 : 0,
        'comment_moderation' => !empty($s['comment_moderation']) ? 1 : 0,
        'discourage_search' => !empty($s['discourage_search']) ? 1 : 0,
    ];
    return $cached;
}

function ashwa_site_date_token(string $fmt, string $fallback): string
{
    $fmt = trim($fmt);
    if ($fmt === '' || strlen($fmt) > 40 || preg_match('/[^A-Za-z :.,\/\-]/', $fmt)) {
        return $fallback;
    }
    return $fmt;
}

function ashwa_site_settings_save(array $patch): void
{
    $next = array_merge(ashwa_site_settings(), $patch);
    ashwa_option_set('site_settings', $next);
    ashwa_site_settings(true);
    ashwa_site_apply_timezone();
}

function ashwa_site_apply_timezone(): void
{
    if (!function_exists('ashwa_is_installed') || !ashwa_is_installed()) {
        return;
    }
    try {
        $tz = (string)ashwa_site_settings()['timezone'];
        if (in_array($tz, timezone_identifiers_list(), true)) {
            date_default_timezone_set($tz);
        }
    } catch (Throwable) {
        // Store still runs if the option table is not ready.
    }
}

function ashwa_format_date(?string $mysql, bool $withTime = false): string
{
    $mysql = trim((string)$mysql);
    if ($mysql === '') {
        return '';
    }
    $ts = strtotime($mysql);
    if ($ts === false) {
        return '';
    }
    $s = ashwa_site_settings();
    $fmt = (string)$s['date_format'];
    if ($withTime) {
        $fmt .= ' ' . (string)$s['time_format'];
    }
    return date($fmt, $ts);
}

function ashwa_site_discourages_search(): bool
{
    try {
        return !empty(ashwa_site_settings()['discourage_search']);
    } catch (Throwable) {
        return false;
    }
}

function ashwa_post_permalink(array $post): string
{
    $slug = rawurlencode((string)($post['slug'] ?? ''));
    $id = (int)($post['id'] ?? 0);
    $ts = strtotime((string)($post['published_at'] ?? '')) ?: time();
    $y = date('Y', $ts);
    $m = date('m', $ts);
    $d = date('d', $ts);
    $base = ashwa_posts_path_prefix();
    return match ((string)ashwa_site_settings()['permalink']) {
        'plain' => ashwa_url() . '?p=' . $id,
        'day' => ashwa_url("{$base}/{$y}/{$m}/{$d}/{$slug}"),
        'month' => ashwa_url("{$base}/{$y}/{$m}/{$slug}"),
        'numeric' => ashwa_url($base . '/' . $id),
        default => ashwa_url($base . '/' . $slug),
    };
}

function ashwa_posts_page(): ?array
{
    static $busy = false;
    if ($busy || !function_exists('ashwa_page_by_id')) {
        return null;
    }
    $busy = true;
    if (function_exists('ashwa_pages_ensure_seeded')) {
        ashwa_pages_ensure_seeded();
    }
    $busy = false;
    $id = (int)ashwa_site_settings()['page_for_posts'];
    $page = $id > 0 ? ashwa_page_by_id($id) : null;
    if (!$page && function_exists('ashwa_page_by_system_key')) {
        $page = ashwa_page_by_system_key('blog');
    }
    if (!$page || !empty($page['trashed_at'])) {
        return null;
    }
    return $page;
}

/** Path segment for the blog and its posts. Follows the selected page slug. */
function ashwa_posts_path_prefix(): string
{
    $page = ashwa_posts_page();
    $slug = strtolower(trim((string)($page['slug'] ?? '')));
    $blocked = array_values(array_diff(ashwa_site_reserved_routes(), ['news', 'blog']));
    if ($slug !== '' && preg_match('/^[a-z0-9][a-z0-9-]{0,80}$/', $slug) && !in_array($slug, $blocked, true)) {
        return $slug;
    }
    return 'blog';
}

function ashwa_blog_index_url(): string
{
    if (ashwa_site_settings()['show_on_front'] === 'posts') {
        return ashwa_url();
    }
    return ashwa_url(ashwa_posts_path_prefix());
}

function ashwa_paged_url(string $base, int $page): string
{
    if ($page <= 1) {
        return $base;
    }
    $sep = str_contains($base, '?') ? '&' : '?';
    return $base . $sep . 'paged=' . $page;
}

function ashwa_page_is_posts_page(array $page): bool
{
    $id = (int)ashwa_site_settings()['page_for_posts'];
    return $id > 0 && (int)($page['id'] ?? 0) === $id;
}

/** @param list<string> $rest Path pieces after /news or /blog. */
function ashwa_post_from_news_parts(array $rest): ?array
{
    $style = (string)ashwa_site_settings()['permalink'];
    $slug = '';
    $id = 0;
    if ($style === 'day' && count($rest) >= 4 && ctype_digit((string)$rest[0]) && ctype_digit((string)$rest[1]) && ctype_digit((string)$rest[2])) {
        $slug = (string)$rest[3];
    } elseif ($style === 'month' && count($rest) >= 3 && ctype_digit((string)$rest[0]) && ctype_digit((string)$rest[1])) {
        $slug = (string)$rest[2];
    } elseif (count($rest) === 1 && ctype_digit((string)$rest[0]) && $style === 'numeric') {
        $id = (int)$rest[0];
    } elseif (count($rest) >= 1) {
        $slug = (string)$rest[count($rest) - 1];
    }
    $post = null;
    if ($id > 0) {
        $post = ashwa_post_by_id($id);
    } elseif ($slug !== '') {
        $post = ashwa_post_by_slug($slug, true);
        if (!$post && ctype_digit($slug)) {
            $post = ashwa_post_by_id((int)$slug);
        }
    }
    if (!$post || empty($post['published']) || !empty($post['trashed_at'])) {
        return null;
    }
    return $post;
}

function ashwa_serve_cms_page(array $page, array $store): void
{
    $pageTitle = trim((string)($page['seo_title'] ?? '')) !== ''
        ? (string)$page['seo_title']
        : ((string)$page['title'] . ' — ' . $store['name']);
    $ashwaPageChrome = [
        'header_mode' => (string)($page['header_mode'] ?? 'default'),
        'footer_mode' => (string)($page['footer_mode'] ?? 'default'),
    ];
    ashwa_view('store/cms-page', compact('store', 'page', 'pageTitle', 'ashwaPageChrome'), 'store');
}

function ashwa_serve_post(array $store, array $post): void
{
    $commentNote = '';
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ashwa_str($_POST['action'] ?? '', 20) === 'comment') {
        ashwa_require_csrf();
        $result = ashwa_comment_submit((int)$post['id'], $_POST);
        $back = ashwa_post_permalink($post);
        $sep = str_contains($back, '?') ? '&' : '?';
        ashwa_redirect($back . $sep . 'comment=' . rawurlencode($result['code']));
    }
    $code = ashwa_str($_GET['comment'] ?? '', 20);
    $commentNote = match ($code) {
        'saved' => 'Comment posted.',
        'pending' => 'Comment received. It will show after approval.',
        'closed' => 'Comments are closed.',
        'limited' => 'Too many comments from this connection. Wait a few minutes.',
        'invalid' => 'Add your name, a real email, and a comment.',
        default => '',
    };
    $commentsOpen = ashwa_comments_are_open();
    $comments = ashwa_comments_for_post((int)$post['id']);
    $related = [];
    foreach (ashwa_posts_list(true) as $rp) {
        if ((int)$rp['id'] === (int)$post['id']) {
            continue;
        }
        $related[] = $rp;
        if (count($related) >= 3) {
            break;
        }
    }
    ashwa_view('store/news-post', compact('store', 'post', 'related', 'comments', 'commentsOpen', 'commentNote'), 'store');
}

function ashwa_serve_blog(array $store, int $page = 1, ?int $categoryId = null, ?array $blogCategory = null): void
{
    $all = ashwa_posts_list(true);
    if ($categoryId) {
        $categoryId = (int)$categoryId;
        $all = array_values(array_filter(
            $all,
            static fn(array $p): bool => (int)($p['category_id'] ?? 0) === $categoryId
        ));
    }
    $per = (int)ashwa_site_settings()['posts_per_page'];
    $blogTotal = count($all);
    $blogPages = max(1, (int)ceil($blogTotal / max(1, $per)));
    $blogPage = max(1, min($page, $blogPages));
    $posts = array_slice($all, ($blogPage - 1) * $per, $per);
    if ($blogCategory) {
        $blogBase = ashwa_url(ashwa_site_settings()['category_base'] . '/' . rawurlencode((string)$blogCategory['slug']));
    } else {
        $blogBase = ashwa_blog_index_url();
    }
    ashwa_view('store/news', compact('store', 'posts', 'blogPage', 'blogPages', 'blogTotal', 'blogBase', 'blogCategory'), 'store');
}

function ashwa_serve_posts_page_if_needed(array $page, array $store): bool
{
    if (!ashwa_page_is_posts_page($page)) {
        return false;
    }
    ashwa_serve_blog($store, max(1, (int)($_GET['paged'] ?? 1)));
    return true;
}

/**
 * Storefront home mode — upgrade-safe.
 * - coded   = classic Roar front-page.php (existing 1.0.x customers stay here)
 * - welcome = empty pre-demo page (new installs only)
 * - builder = Home CMS page owned by Ashwa Builder (after Import demo)
 */
function ashwa_storefront_mode(): string
{
    $mode = (string)ashwa_option('ashwa_storefront_mode', '');
    if (in_array($mode, ['coded', 'welcome', 'builder'], true)) {
        return $mode;
    }
    if ((string)ashwa_option('builder_home', '') === '1'
        || (string)ashwa_option('theme_demo_imported', '') === 'imported') {
        return 'builder';
    }
    // Upgrades / existing shops: never force the welcome screen.
    try {
        $n = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('products') . '`')['n'] ?? 0);
        if ($n > 0) {
            return 'coded';
        }
    } catch (Throwable) {
    }
    $sf = (array)ashwa_option('store_storefront', []);
    if (!empty($sf['banners']) && is_array($sf['banners'])) {
        return 'coded';
    }
    // Brand-new empty store waiting on demo.
    if ((string)ashwa_option('theme_demo_imported', '') === 'pending') {
        return 'welcome';
    }
    return 'coded';
}

function ashwa_serve_front(array $store): void
{
    $s = ashwa_site_settings();
    if ($s['show_on_front'] === 'posts') {
        ashwa_serve_blog($store, max(1, (int)($_GET['paged'] ?? 1)));
        return;
    }
    $mode = ashwa_storefront_mode();
    if ($s['show_on_front'] === 'page') {
        $page = function_exists('ashwa_page_by_id') ? ashwa_page_by_id((int)$s['page_on_front']) : null;
        $builderHome = $mode === 'builder'
            || (string)ashwa_option('builder_home', '') === '1'
            || ($page && function_exists('ashwa_builder_is') && ashwa_builder_is((string)($page['content'] ?? '')));
        // Welcome never serves Builder home.
        if ($mode === 'welcome') {
            $builderHome = false;
        }
        $codedHome = (string)($page['system_key'] ?? '') === 'home'
            && function_exists('ashwa_theme_supports')
            && ashwa_theme_supports('coded_front')
            && !$builderHome;
        if ($page && ($page['status'] ?? '') === 'publish' && empty($page['trashed_at']) && !$codedHome) {
            if (!ashwa_serve_posts_page_if_needed($page, $store)) {
                ashwa_serve_cms_page($page, $store);
            }
            return;
        }
    }
    // New installs only — never on upgrade of a live custom home.
    if ($mode === 'welcome') {
        ashwa_view('store/home-welcome', compact('store'), 'store');
        return;
    }
    $products = ashwa_fetch_all(
        'SELECT * FROM `' . ashwa_table('products') . "` WHERE status='active' ORDER BY featured DESC, id DESC LIMIT 40"
    );
    $cats = ashwa_fetch_all('SELECT * FROM `' . ashwa_table('categories') . '` ORDER BY sort, name');
    ashwa_view('store/home', compact('store', 'products', 'cats'), 'store');
}

function ashwa_serve_plain_post(array $store, int $id): void
{
    $post = $id > 0 ? ashwa_post_by_id($id) : null;
    if (!$post || empty($post['published']) || !empty($post['trashed_at'])) {
        http_response_code(404);
        ashwa_view('store/404', compact('store'), 'store');
        return;
    }
    ashwa_serve_post($store, $post);
}

function ashwa_serve_category_archive(array $store, string $path): void
{
    $parts = array_values(array_filter(explode('/', $path), static fn($s) => $s !== ''));
    $slug = (string)($parts[1] ?? '');
    $cat = $slug !== '' ? ashwa_post_category_by_slug($slug) : null;
    if (!$cat) {
        http_response_code(404);
        ashwa_view('store/404', compact('store'), 'store');
        return;
    }
    ashwa_serve_blog($store, max(1, (int)($_GET['paged'] ?? 1)), (int)$cat['id'], $cat);
}
