<?php
declare(strict_types=1);

/** Marker stored at the start of pages.content when the visual builder owns the page. */
function ashwa_builder_mark(): string
{
    return '<!--ASHWA_BUILDER-->';
}

function ashwa_builder_is(string $content): bool
{
    return str_starts_with(ltrim($content), ashwa_builder_mark());
}

/** @return array<string,mixed>|null */
function ashwa_builder_decode(string $content): ?array
{
    if (!ashwa_builder_is($content)) {
        return null;
    }
    $json = trim(substr(ltrim($content), strlen(ashwa_builder_mark())));
    $data = json_decode($json, true);
    return is_array($data) ? ashwa_builder_fix_tree($data) : null;
}

/** @param array<string,mixed> $value */
function ashwa_builder_fix_tree(array $value): array
{
    foreach ($value as $key => $item) {
        if (is_string($item)) {
            $value[$key] = ashwa_builder_fix_text($item);
        } elseif (is_array($item)) {
            $value[$key] = ashwa_builder_fix_tree($item);
        }
    }
    return $value;
}

function ashwa_builder_fix_text(string $value): string
{
    $fixed = preg_replace('/(?:\\\\u20[bB]9|u\\+20[bB]9|(?<![A-Za-z0-9])[uU]20[bB]9|&#0*8377;|&amp;#0*8377;)/', "\u{20B9}", $value);
    return is_string($fixed) ? $fixed : $value;
}

/** @param array<string,mixed> $doc */
function ashwa_builder_encode(array $doc): string
{
    return ashwa_builder_mark() . json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** @param array<string,mixed> $doc */
function ashwa_builder_doc_ok(array $doc): bool
{
    return (int)($doc['version'] ?? 0) === 1 && isset($doc['nodes']) && is_array($doc['nodes']);
}

function ashwa_builder_look(): string
{
    try {
        $store = ashwa_store_settings();
        $look = (string)($store['storefront']['look'] ?? 'soft');
    } catch (Throwable) {
        return 'soft';
    }
    return in_array($look, ['sharp', 'minimal', 'soft'], true) ? $look : 'soft';
}

/** Collapse // in upload paths and prefix ashwa_web_path when needed. */
function ashwa_builder_public_url(string $url): string
{
    if ($url === '' || str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
        return $url;
    }
    $url = preg_replace('#/{2,}#', '/', $url) ?? $url;
    $base = rtrim(ashwa_web_path(), '/');
    if ($base !== '' && str_starts_with($url, '/uploads/') && !str_starts_with($url, $base . '/')) {
        return $base . $url;
    }
    return $url;
}

/** Live storefront bits the builder widgets inherit (banners, highlights, testimonials, marquee, IG). */
function ashwa_builder_storefront(): array
{
    try {
        $store = ashwa_store_settings();
    } catch (Throwable) {
        return ['banners' => [], 'highlights' => [], 'testimonials' => [], 'marquee' => [], 'instagram' => null, 'interval' => 5];
    }
    $sf = (array)($store['storefront'] ?? []);
    $banners = [];
    foreach ((array)($sf['banners'] ?? []) as $banner) {
        if (!is_array($banner)) {
            continue;
        }
        $url = function_exists('ashwa_media_url') ? ashwa_media_url($banner['key'] ?? null) : null;
        if (!$url) {
            continue;
        }
        $url = ashwa_builder_public_url((string)$url);
        $banners[] = [
            'image' => $url,
            'heading' => ashwa_builder_fix_text((string)($banner['title'] ?? '')),
            'sub' => ashwa_builder_fix_text((string)($banner['subtitle'] ?? '')),
            'cta' => ashwa_builder_fix_text((string)($banner['cta'] ?? '')),
            'href' => (string)($banner['link'] ?? ''),
        ];
    }
    $highlights = [];
    foreach ((array)($sf['highlights'] ?? []) as $row) {
        if (!is_array($row) || empty($row['on']) || empty($row['title'])) {
            continue;
        }
        $highlights[] = [
            'icon' => (string)($row['icon'] ?? 'badge'),
            'title' => ashwa_builder_fix_text((string)$row['title']),
            'text' => ashwa_builder_fix_text((string)($row['sub'] ?? '')),
        ];
        if (count($highlights) >= 4) {
            break;
        }
    }
    $testimonials = [];
    $t = (array)($store['testimonials'] ?? []);
    if (!empty($t['on'])) {
        foreach ((array)($t['items'] ?? []) as $row) {
            if (!is_array($row) || (($row['on'] ?? true) === false) || trim((string)($row['text'] ?? '')) === '') {
                continue;
            }
            $testimonials[] = [
                'name' => ashwa_builder_fix_text((string)($row['name'] ?? '')),
                'place' => ashwa_builder_fix_text((string)($row['place'] ?? '')),
                'text' => ashwa_builder_fix_text((string)($row['text'] ?? '')),
                'rating' => (float)($row['rating'] ?? 5),
            ];
        }
    }
    $marquee = [];
    $mq = (array)($sf['marquee'] ?? []);
    if (!isset($mq['on']) || !empty($mq['on'])) {
        foreach ((array)($mq['items'] ?? []) as $line) {
            $line = ashwa_builder_fix_text(trim((string)$line));
            if ($line !== '') {
                $marquee[] = $line;
            }
        }
    }
    if (!$marquee && function_exists('ashwa_default_marquee_items')) {
        foreach (ashwa_default_marquee_items() as $line) {
            $marquee[] = ashwa_builder_fix_text((string)$line);
        }
    }
    $igUrl = (string)($store['contact']['instagram'] ?? '');
    if ($igUrl !== '' && !preg_match('#^https?://#i', $igUrl)) {
        $igUrl = '';
    }
    $igHandle = '';
    if ($igUrl !== '') {
        $igHandle = (string)(preg_replace('#^https?://(www\.)?instagram\.com/#i', '', $igUrl) ?: '');
        $igHandle = explode('/', explode('?', $igHandle)[0])[0] ?? '';
    }
    $igImages = [];
    try {
        $rows = ashwa_fetch_all('SELECT images FROM `' . ashwa_table('products') . '` ORDER BY id DESC LIMIT 24');
        foreach ($rows as $row) {
            $imgs = json_decode((string)($row['images'] ?? '[]'), true) ?: [];
            if (!$imgs) {
                continue;
            }
            $key = (string)($imgs[0] ?? '');
            if ($key === '' || !preg_match('/\.(jpe?g|png|webp|gif)(\?|$)/i', $key)) {
                continue;
            }
            $url = ashwa_media_url($key);
            if ($url) {
                $igImages[] = ashwa_builder_public_url((string)$url);
            }
            if (count($igImages) >= 6) {
                break;
            }
        }
    } catch (Throwable) {
        $igImages = [];
    }
    $g = function_exists('ashwa_appearance_general') ? ashwa_appearance_general() : [];
    $theme = [
        'primary' => (string)(($g['colors']['primary'] ?? null) ?: '#1d4ed8'),
        'accent' => (string)(($g['colors']['secondary'] ?? null) ?: '#d4a017'),
        'headingFont' => (string)(($g['fonts']['display'] ?? null) ?: 'jakarta'),
        'bodyFont' => (string)(($g['fonts']['body'] ?? null) ?: 'inter'),
        'buttonRadius' => (string)(($g['button_radius'] ?? null) ?: 'auto'),
    ];

    $products = [];
    $cats = [];
    try {
        $products = ashwa_fetch_all(
            'SELECT * FROM `' . ashwa_table('products') . "` WHERE status='active' ORDER BY featured DESC, id DESC LIMIT 40"
        );
        $cats = ashwa_fetch_all('SELECT * FROM `' . ashwa_table('categories') . '` ORDER BY sort, name');
    } catch (Throwable) {
        $products = [];
        $cats = [];
    }

    $offOf = static function (array $p): int {
        $price = (float)($p['price'] ?? 0);
        $c = isset($p['compare_price']) && $p['compare_price'] !== null ? (float)$p['compare_price'] : 0;
        return ($c > $price && $price > 0) ? (int)round((1 - $price / $c) * 100) : 0;
    };
    $maxOff = 0;
    foreach ($products as $p) {
        $maxOff = max($maxOff, $offOf($p));
    }

    $homeCatMap = function_exists('ashwa_products_category_map')
        ? ashwa_products_category_map(array_map(static fn($p) => (int)$p['id'], $products))
        : [];
    $categories = [];
    foreach ($cats as $c) {
        if (!empty($c['parent_id'])) {
            continue;
        }
        $img = null;
        $n = 0;
        $cid = (int)$c['id'];
        $idsWanted = [$cid];
        foreach ($cats as $sub) {
            if ((int)($sub['parent_id'] ?? 0) === $cid) {
                $idsWanted[] = (int)$sub['id'];
            }
        }
        foreach ($products as $p) {
            $ids = $homeCatMap[(int)$p['id']] ?? [];
            if (!$ids && !empty($p['category_id'])) {
                $ids = [(int)$p['category_id']];
            }
            if (!array_intersect($idsWanted, $ids)) {
                continue;
            }
            $n++;
            if (!$img) {
                $imgs = json_decode((string)($p['images'] ?? '[]'), true) ?: [];
                if ($imgs) {
                    $img = ashwa_builder_public_url((string)(ashwa_media_url($imgs[0]) ?: ''));
                }
            }
        }
        $categories[] = [
            'name' => ashwa_builder_fix_text((string)$c['name']),
            'slug' => (string)$c['slug'],
            'href' => function_exists('ashwa_url') ? ashwa_url('shop?c=' . urlencode((string)$c['slug'])) : '#',
            'img' => $img ?: null,
            'n' => $n,
        ];
        if (count($categories) >= 8) {
            break;
        }
    }

    $portraits = [];
    foreach ($products as $p) {
        $imgs = json_decode((string)($p['images'] ?? '[]'), true) ?: [];
        if (!$imgs || !preg_match('/\.(jpe?g|png|webp|gif)(\?|$)/i', (string)$imgs[0])) {
            continue;
        }
        $url = ashwa_media_url($imgs[0]);
        if (!$url) {
            continue;
        }
        $portraits[] = [
            'name' => ashwa_builder_fix_text((string)($p['name'] ?? '')),
            'href' => function_exists('ashwa_url') ? ashwa_url('p/' . $p['slug']) : '#',
            'url' => ashwa_builder_public_url((string)$url),
        ];
        if (count($portraits) >= 8) {
            break;
        }
    }

    $saleItems = [];
    $saleRows = array_values(array_filter($products, static fn($p) => $offOf($p) > 0));
    usort($saleRows, static fn($a, $b) => $offOf($b) <=> $offOf($a));
    foreach (array_slice($saleRows, 0, 3) as $p) {
        $imgs = json_decode((string)($p['images'] ?? '[]'), true) ?: [];
        $url = $imgs ? ashwa_media_url($imgs[0]) : null;
        $saleItems[] = [
            'img' => $url ? ashwa_builder_public_url((string)$url) : null,
            'off' => $offOf($p),
        ];
    }
    $offer = $maxOff >= 10
        ? [
            'on' => true,
            'maxOff' => $maxOff,
            'href' => function_exists('ashwa_url') ? ashwa_url('shop?sort=off') : '#',
            'items' => $saleItems,
        ]
        : ['on' => false, 'maxOff' => 0, 'href' => '#', 'items' => []];

    $shopUrl = function_exists('ashwa_url') ? ashwa_url('shop') : '#';

    return [
        'banners' => $banners,
        'highlights' => $highlights,
        'testimonials' => $testimonials,
        'marquee' => $marquee,
        'instagram' => $igUrl !== '' ? ['url' => $igUrl, 'handle' => $igHandle, 'images' => $igImages] : null,
        'interval' => (int)($sf['interval'] ?? 5),
        'theme' => $theme,
        'categories' => $categories,
        'portraits' => $portraits,
        'offer' => $offer,
        'shopUrl' => $shopUrl,
    ];
}

/** Category names for the product widget. Falls back inside the editor when the table is empty. */
function ashwa_builder_categories(): array
{
    try {
        $rows = ashwa_fetch_all('SELECT name FROM `' . ashwa_table('categories') . '` ORDER BY sort, name');
    } catch (Throwable) {
        return [];
    }
    $names = [];
    foreach ($rows as $row) {
        $name = trim((string)($row['name'] ?? ''));
        if ($name !== '') {
            $names[] = $name;
        }
    }
    return array_values(array_unique($names));
}

/** Normalize builder entity type: page | post. */
function ashwa_builder_type(string $type): string
{
    return $type === 'post' ? 'post' : 'page';
}

/** Seller URL to open the visual builder (pages + posts share one builder). */
function ashwa_builder_edit_url(int $id, string $type = 'page'): string
{
    $type = ashwa_builder_type($type);
    $q = 'id=' . max(0, $id);
    if ($type === 'post') {
        $q = 'type=post&' . $q;
    }
    return ashwa_url('seller/page-builder.php?' . $q);
}

/**
 * Resolve which row the builder should edit.
 * Pages: prefer ?id=; fall back to the seeded Builder draft for old bookmarks.
 * Posts: require a real post id.
 *
 * @return array<string,mixed>|null Row plus `_builder_type`
 */
function ashwa_builder_resolve_entity(?int $id = null, string $type = 'page'): ?array
{
    $type = ashwa_builder_type($type);
    if ($type === 'post') {
        if ($id === null || $id < 1 || !function_exists('ashwa_post_by_id')) {
            return null;
        }
        $post = ashwa_post_by_id($id);
        if (!$post || !empty($post['trashed_at'])) {
            return null;
        }
        $post['_builder_type'] = 'post';
        return $post;
    }
    if ($id !== null && $id > 0) {
        $page = ashwa_page_by_id($id);
        if (!$page || !empty($page['trashed_at'])) {
            return null;
        }
        if (function_exists('ashwa_page_editor_locked') && ashwa_page_editor_locked($page)) {
            return null;
        }
        $page['_builder_type'] = 'page';
        return $page;
    }
    $page = ashwa_builder_ensure_page();
    if ($page) {
        $page['_builder_type'] = 'page';
    }
    return $page;
}

/** @deprecated Use ashwa_builder_resolve_entity() */
function ashwa_builder_resolve_page(?int $id = null): ?array
{
    return ashwa_builder_resolve_entity($id, 'page');
}

/** True when content is owned by Ashwa Builder JSON (pages or posts). */
function ashwa_entity_uses_builder(?array $row): bool
{
    if (!$row) {
        return false;
    }
    return ashwa_builder_is((string)($row['content'] ?? ''));
}

/** @deprecated Use ashwa_entity_uses_builder() */
function ashwa_page_uses_builder(?array $page): bool
{
    return ashwa_entity_uses_builder($page);
}

/** Drop builder ownership and leave blank HTML (Elementor → WordPress editor pattern). */
function ashwa_builder_clear_to_text(int $id, string $type = 'page'): bool
{
    $type = ashwa_builder_type($type);
    if ($type === 'post') {
        $post = function_exists('ashwa_post_by_id') ? ashwa_post_by_id($id) : null;
        if (!$post || !empty($post['trashed_at'])) {
            return false;
        }
        ashwa_exec('UPDATE `' . ashwa_posts_table() . '` SET content=? WHERE id=?', ['<p></p>', $id]);
        return true;
    }
    $page = ashwa_page_by_id($id);
    if (!$page || !empty($page['trashed_at'])) {
        return false;
    }
    if (function_exists('ashwa_page_editor_locked') && ashwa_page_editor_locked($page)) {
        return false;
    }
    ashwa_exec('UPDATE `' . ashwa_pages_table() . '` SET content=? WHERE id=?', ['<p></p>', $id]);
    return true;
}

/** The Pages row used to test the builder. Created once. */
function ashwa_builder_ensure_page(): ?array
{
    try {
        ashwa_fetch('SELECT id FROM `' . ashwa_pages_table() . '` LIMIT 1');
    } catch (Throwable) {
        return null;
    }
    $any = ashwa_fetch('SELECT * FROM `' . ashwa_pages_table() . "` WHERE slug='builder' LIMIT 1");
    if ($any) {
        return !empty($any['trashed_at']) ? null : $any;
    }
    $doc = ['version' => 1, 'fresh' => true, 'nodes' => []];
    $saved = ashwa_page_save([
        'title' => 'Builder',
        'slug' => 'builder',
        'content' => ashwa_builder_encode($doc),
        'excerpt' => 'Visual page builder canvas.',
        'status' => 'draft',
        'template' => 'full_width',
        'layout' => 'full_width',
        'header_mode' => 'default',
        'footer_mode' => 'default',
        'sidebar' => 'none',
        'menu_order' => 5,
        'meta' => ['show_title' => false, 'show_featured' => false, 'noindex' => true, 'css_class' => '', 'hide_from_search' => true],
    ]);
    if (empty($saved['ok'])) {
        return null;
    }
    return ashwa_page_by_id((int)$saved['id']);
}

/**
 * @param array<string,mixed> $doc
 * @return array{ok:bool,error?:string,status?:string}
 */
function ashwa_builder_save(int $id, array $doc, string $status, string $type = 'page'): array
{
    $type = ashwa_builder_type($type);
    if ($id < 1 || !ashwa_builder_doc_ok($doc)) {
        return ['ok' => false, 'error' => 'That document is not valid.'];
    }
    if (!in_array($status, ['draft', 'publish'], true)) {
        $status = 'draft';
    }
    $raw = ashwa_builder_encode($doc);
    if (strlen($raw) > 1500000) {
        return ['ok' => false, 'error' => 'This layout is too large to save.'];
    }
    if ($type === 'post') {
        $post = function_exists('ashwa_post_by_id') ? ashwa_post_by_id($id) : null;
        if (!$post || !empty($post['trashed_at'])) {
            return ['ok' => false, 'error' => 'Post not found.'];
        }
        $published = $status === 'publish' ? 1 : 0;
        ashwa_exec(
            'UPDATE `' . ashwa_posts_table() . '` SET content=?, published=? WHERE id=?',
            [$raw, $published, $id]
        );
        return ['ok' => true, 'status' => $status];
    }
    $page = ashwa_page_by_id($id);
    if (!$page || !empty($page['trashed_at'])) {
        return ['ok' => false, 'error' => 'Page not found.'];
    }
    $t = ashwa_pages_table();
    ashwa_exec(
        "UPDATE `{$t}` SET content=?, template='full_width', layout='full_width', sidebar='none', status=?,
         published_at=IF(?='publish', COALESCE(published_at, NOW()), published_at)
         WHERE id=?",
        [$raw, $status, $status, $id]
    );
    return ['ok' => true, 'status' => $status];
}

/**
 * Shared storefront boot payload for builder-owned page/post views.
 *
 * @param array<string,mixed> $doc
 * @return array<string,mixed>
 */
function ashwa_builder_view_boot(array $doc): array
{
    $sf = function_exists('ashwa_builder_storefront') ? ashwa_builder_storefront() : [];
    return [
        'mode' => 'view',
        'doc' => $doc ?: ['version' => 1, 'nodes' => []],
        'look' => function_exists('ashwa_builder_look') ? ashwa_builder_look() : 'soft',
        'storefront' => $sf,
        'theme' => $sf['theme'] ?? null,
        'categories' => function_exists('ashwa_builder_categories') ? ashwa_builder_categories() : [],
    ];
}

/**
 * One-shot upgrade: move classic Roar coded home → Pages → Home as Ashwa Builder.
 * Existing merchants keep the same storefront-driven layout (banners/products/reviews)
 * without clicking Import demo. New installs stay on welcome until they import.
 *
 * Next release can drop coded front-page.php duplication once fleet is migrated.
 */
function ashwa_migrate_coded_home_to_builder(): bool
{
    if (!ashwa_is_installed()) {
        return false;
    }
    if ((string)ashwa_option('ashwa_home_builder_migrated', '') === '1') {
        return false;
    }
    // Never steal a brand-new welcome install.
    if (function_exists('ashwa_storefront_mode') && ashwa_storefront_mode() === 'welcome') {
        return false;
    }
    if (!function_exists('ashwa_pages_ensure_seeded') || !function_exists('ashwa_seed_demo_builder_doc')) {
        return false;
    }
    try {
        ashwa_pages_ensure_seeded();
    } catch (Throwable) {
        return false;
    }
    $home = ashwa_page_by_system_key('home');
    if (!$home || !empty($home['trashed_at'])) {
        ashwa_option_set('ashwa_home_builder_migrated', '1');
        return false;
    }
    // Already on Builder — just lock the flag.
    if (ashwa_builder_is((string)($home['content'] ?? ''))) {
        ashwa_option_set('ashwa_home_builder_migrated', '1');
        if ((string)ashwa_option('ashwa_storefront_mode', '') === '') {
            ashwa_option_set('ashwa_storefront_mode', 'builder');
        }
        ashwa_option_set('vega_builder_home', '1');
        return false;
    }

    // Live storefront hero (their banners), same widget stack as demo Builder home.
    $doc = ashwa_seed_demo_builder_doc([]);
    if (!ashwa_builder_doc_ok($doc)) {
        return false;
    }
    $raw = ashwa_builder_encode($doc);
    ashwa_exec(
        'UPDATE `' . ashwa_pages_table() . '` SET content=?, template=?, layout=?, sidebar=?, status=\'publish\',
         published_at=COALESCE(published_at, NOW()) WHERE id=?',
        [$raw, 'full_width', 'full_width', 'none', (int)$home['id']]
    );

    $postsId = (int)ashwa_site_settings()['page_for_posts'];
    if ($postsId === (int)$home['id']) {
        $postsId = 0;
    }
    ashwa_site_settings_save([
        'show_on_front' => 'page',
        'page_on_front' => (int)$home['id'],
        'page_for_posts' => $postsId,
    ]);
    ashwa_option_set('vega_builder_home', '1');
    ashwa_option_set('ashwa_storefront_mode', 'builder');
    ashwa_option_set('ashwa_home_builder_migrated', '1');
    // Do not set vega_demo_imported=imported — that means full demo catalog.
    if ((string)ashwa_option('vega_demo_imported', '') === ''
        || (string)ashwa_option('vega_demo_imported', '') === 'none'
        || (string)ashwa_option('vega_demo_imported', '') === 'pending') {
        ashwa_option_set('vega_demo_imported', 'existing');
    }
    return true;
}
