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
        return ['banners' => [], 'highlights' => [], 'testimonials' => [], 'marquee' => [], 'instagram' => null, 'whatsapp' => null, 'interval' => 5];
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
            'kicker' => ashwa_builder_fix_text((string)($banner['kicker'] ?? '')),
            'heading' => ashwa_builder_fix_text((string)($banner['title'] ?? '')),
            'sub' => ashwa_builder_fix_text((string)($banner['subtitle'] ?? '')),
            'cta' => ashwa_builder_fix_text((string)($banner['cta'] ?? '')),
            'href' => ashwa_store_href((string)($banner['link'] ?? '')),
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
            $imgs = ashwa_image_keys($row['images'] ?? '[]');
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
                $imgs = ashwa_image_keys($p['images'] ?? '[]');
                if ($imgs) {
                    $img = ashwa_builder_public_url((string)(ashwa_media_url($imgs[0]) ?: ''));
                }
            }
        }
        if ($n < 1 || !$img) {
            continue;
        }
        $categories[] = [
            'name' => ashwa_builder_fix_text((string)$c['name']),
            'slug' => (string)$c['slug'],
            'href' => function_exists('ashwa_url') ? ashwa_url('shop?c=' . urlencode((string)$c['slug'])) : '#',
            'img' => $img,
            'n' => $n,
        ];
        if (count($categories) >= 5) {
            break;
        }
    }

    $portraits = [];
    foreach ($products as $p) {
        $imgs = ashwa_image_keys($p['images'] ?? '[]');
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
        if (count($portraits) >= 5) {
            break;
        }
    }

    $saleItems = [];
    $saleRows = array_values(array_filter($products, static fn($p) => $offOf($p) > 0));
    usort($saleRows, static fn($a, $b) => $offOf($b) <=> $offOf($a));
    foreach (array_slice($saleRows, 0, 3) as $p) {
        $imgs = ashwa_image_keys($p['images'] ?? '[]');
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

    // Live catalog for Products / Product tabs widgets (never mock fashion SKUs in the editor).
    $catalog = [];
    $catNameById = [];
    foreach ($cats as $c) {
        $catNameById[(int)$c['id']] = ashwa_builder_fix_text((string)($c['name'] ?? ''));
    }
    foreach ($products as $p) {
        $imgs = ashwa_image_keys($p['images'] ?? '[]');
        $img0 = $imgs[0] ?? null;
        $img1 = $imgs[1] ?? $img0;
        $url0 = $img0 ? ashwa_media_url($img0) : null;
        $url1 = $img1 ? ashwa_media_url($img1) : null;
        if (!$url0) {
            continue;
        }
        $ids = $homeCatMap[(int)$p['id']] ?? [];
        if (!$ids && !empty($p['category_id'])) {
            $ids = [(int)$p['category_id']];
        }
        $catName = '';
        foreach ($ids as $cid) {
            if (!empty($catNameById[(int)$cid])) {
                $catName = $catNameById[(int)$cid];
                break;
            }
        }
        $catalog[] = [
            'id' => (string)(int)$p['id'],
            'title' => ashwa_builder_fix_text((string)($p['name'] ?? '')),
            'category' => $catName,
            'price' => (float)($p['price'] ?? 0),
            'compare' => isset($p['compare_price']) && $p['compare_price'] !== null ? (float)$p['compare_price'] : 0,
            'rating' => 5.0,
            'image' => ashwa_builder_public_url((string)$url0),
            'hover' => $url1 ? ashwa_builder_public_url((string)$url1) : ashwa_builder_public_url((string)$url0),
            'excerpt' => '',
            'created' => (int)$p['id'],
            'featured' => !empty($p['featured']),
            'href' => function_exists('ashwa_url') ? ashwa_url('p/' . $p['slug']) : '#',
        ];
    }

    $waNum = preg_replace('/\D/', '', (string)(($sf['wa']['number'] ?? '') ?: ($store['contact']['whatsapp'] ?? '')));
    $storeName = ashwa_builder_fix_text((string)($store['name'] ?? 'us'));
    $whatsapp = $waNum !== ''
        ? [
            'number' => $waNum,
            'href' => 'https://wa.me/' . $waNum . '?text=' . rawurlencode('Hi ' . $storeName . ', I have a question.'),
            'storeName' => $storeName,
        ]
        : null;

    return [
        'banners' => $banners,
        'highlights' => $highlights,
        'testimonials' => $testimonials,
        'marquee' => $marquee,
        'instagram' => ($igUrl !== '' || count($igImages) >= 3)
            ? [
                'url' => $igUrl !== '' ? $igUrl : 'https://www.instagram.com/',
                'handle' => $igHandle,
                'images' => $igImages,
            ]
            : null,
        'whatsapp' => $whatsapp,
        'interval' => (int)($sf['interval'] ?? 5),
        'theme' => $theme,
        'categories' => $categories,
        'portraits' => $portraits,
        'offer' => $offer,
        'shopUrl' => $shopUrl,
        'base' => rtrim(ashwa_web_path(), '/'),
        'subscribeUrl' => function_exists('ashwa_url') ? ashwa_url('api/popup-subscribe') : '',
        'products' => $catalog,
        'wishIds' => function_exists('ashwa_wishlist_current_ids') ? ashwa_wishlist_current_ids() : [],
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
 * Pages / posts: require a real id. Never auto-create the old /builder test draft.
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
    if ($id === null || $id < 1) {
        return null;
    }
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

/**
 * Legacy helper — used to auto-create a /builder test draft on every Pages load.
 * That was for local testing only; never seed it for merchants.
 * Returns an existing non-trashed row if present; does not create one.
 */
function ashwa_builder_ensure_page(): ?array
{
    try {
        $any = ashwa_fetch('SELECT * FROM `' . ashwa_pages_table() . "` WHERE slug='builder' LIMIT 1");
    } catch (Throwable) {
        return null;
    }
    if (!$any || !empty($any['trashed_at'])) {
        return null;
    }
    return $any;
}

/** One-shot: trash the old testing "Builder" (/builder) page so it leaves merchant Pages lists. */
function ashwa_builder_purge_test_page(): bool
{
    if (!ashwa_is_installed()) {
        return false;
    }
    if ((string)ashwa_option('ashwa_builder_test_page_purged_113', '') === '1') {
        return false;
    }
    try {
        $any = ashwa_fetch('SELECT id, trashed_at FROM `' . ashwa_pages_table() . "` WHERE slug='builder' LIMIT 1");
        if ($any && empty($any['trashed_at'])) {
            if (function_exists('ashwa_page_trash')) {
                ashwa_page_trash((int)$any['id']);
            } else {
                ashwa_exec(
                    'UPDATE `' . ashwa_pages_table() . '` SET trashed_at=NOW(), status=\'draft\' WHERE id=?',
                    [(int)$any['id']]
                );
            }
        }
    } catch (Throwable $e) {
        error_log('[ashwa purge builder test page] ' . $e->getMessage());
    }
    ashwa_option_set('ashwa_builder_test_page_purged_113', '1');
    return true;
}

/**
 * 1.1.3: existing shops must not keep Roar demo Blog & News seed posts.
 * Only runs when Import demo was NOT completed (theme_demo_imported !== imported).
 */
function ashwa_purge_demo_blog_for_existing(): bool
{
    if (!ashwa_is_installed()) {
        return false;
    }
    if ((string)ashwa_option('ashwa_demo_blog_purged_113', '') === '1') {
        return false;
    }
    $demo = (string)ashwa_option('theme_demo_imported', '');
    if ($demo === 'imported') {
        ashwa_option_set('ashwa_demo_blog_purged_113', '1');
        return false;
    }
    $slugs = [
        'welcome-new-season',
        'how-we-pack-every-order',
        'festive-edit-under-3999',
        'caring-for-silk-at-home',
        'studio-visit-this-weekend',
        'welcome-to-ashwa',
    ];
    try {
        $t = ashwa_table('posts');
        $ph = implode(',', array_fill(0, count($slugs), '?'));
        ashwa_exec(
            "UPDATE `{$t}` SET published=0, trashed_at=COALESCE(trashed_at, NOW()) WHERE slug IN ({$ph}) AND trashed_at IS NULL",
            $slugs
        );
    } catch (Throwable $e) {
        error_log('[ashwa purge demo blog] ' . $e->getMessage());
    }
    ashwa_option_set('ashwa_demo_blog_purged_113', '1');
    return true;
}

/**
 * @param array<string,mixed> $doc
 * @return array{ok:bool,error?:string,status?:string}
 */
function ashwa_builder_working_doc(array $entity): array
{
    $draft = ashwa_builder_decode((string)($entity['builder_draft'] ?? ''));
    if (is_array($draft) && !empty($draft['nodes'])) {
        return $draft;
    }
    if (is_array($draft) && ($entity['builder_draft'] ?? '') !== '') {
        return $draft;
    }
    return ashwa_builder_decode((string)($entity['content'] ?? '')) ?? ['version' => 1, 'fresh' => true, 'nodes' => []];
}

function ashwa_builder_save(int $id, array $doc, string $status, string $type = 'page'): array
{
    $type = ashwa_builder_type($type);
    if ($id < 1 || !ashwa_builder_doc_ok($doc)) {
        return ['ok' => false, 'error' => 'That document is not valid.'];
    }
    if (!in_array($status, ['draft', 'publish', 'restore'], true)) {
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
        return ashwa_builder_persist_row(ashwa_posts_table(), $post, $raw, $status, true);
    }
    $page = ashwa_page_by_id($id);
    if (!$page || !empty($page['trashed_at'])) {
        return ['ok' => false, 'error' => 'Page not found.'];
    }
    return ashwa_builder_persist_row(ashwa_pages_table(), $page, $raw, $status, false);
}

/**
 * Draft writes builder_draft only. Publish swaps content and keeps the previous live version.
 *
 * @param array<string,mixed> $row
 * @return array{ok:bool,error?:string,status?:string,hasRevision?:bool,hasDraft?:bool}
 */
function ashwa_builder_persist_row(string $table, array $row, string $raw, string $action, bool $isPost): array
{
    $id = (int)$row['id'];
    $revisions = json_decode((string)($row['builder_revisions'] ?? '[]'), true);
    if (!is_array($revisions)) {
        $revisions = [];
    }
    if ($action === 'restore') {
        $prev = array_pop($revisions);
        $live = is_array($prev) ? (string)($prev['content'] ?? '') : '';
        if ($live === '') {
            return ['ok' => false, 'error' => 'No previous published version to restore.'];
        }
        if ($isPost) {
            ashwa_exec(
                "UPDATE `{$table}` SET content=?, builder_draft=NULL, builder_revisions=?, published=1 WHERE id=?",
                [$live, json_encode($revisions, JSON_UNESCAPED_UNICODE), $id]
            );
        } else {
            ashwa_exec(
                "UPDATE `{$table}` SET content=?, builder_draft=NULL, builder_revisions=?, status='publish' WHERE id=?",
                [$live, json_encode($revisions, JSON_UNESCAPED_UNICODE), $id]
            );
        }
        return ['ok' => true, 'status' => 'publish', 'hasRevision' => $revisions !== [], 'hasDraft' => false];
    }
    if ($action === 'draft') {
        if ($isPost) {
            ashwa_exec("UPDATE `{$table}` SET builder_draft=? WHERE id=?", [$raw, $id]);
            $statusOut = !empty($row['published']) ? 'publish' : 'draft';
        } else {
            ashwa_exec("UPDATE `{$table}` SET builder_draft=? WHERE id=?", [$raw, $id]);
            $statusOut = (string)($row['status'] ?? 'draft') === 'publish' ? 'publish' : 'draft';
        }
        return ['ok' => true, 'status' => $statusOut, 'hasDraft' => true, 'hasRevision' => $revisions !== []];
    }
    $liveNow = (string)($row['content'] ?? '');
    if ($liveNow !== '' && $liveNow !== $raw) {
        $revisions[] = ['at' => gmdate('c'), 'content' => $liveNow];
        $revisions = array_slice($revisions, -8);
    }
    $revJson = json_encode($revisions, JSON_UNESCAPED_UNICODE);
    if ($isPost) {
        ashwa_exec(
            "UPDATE `{$table}` SET content=?, builder_draft=NULL, builder_revisions=?, published=1 WHERE id=?",
            [$raw, $revJson, $id]
        );
    } else {
        ashwa_exec(
            "UPDATE `{$table}` SET content=?, builder_draft=NULL, builder_revisions=?, template='full_width', layout='full_width', sidebar='none', status='publish',
             published_at=COALESCE(published_at, NOW()) WHERE id=?",
            [$raw, $revJson, $id]
        );
    }
    return ['ok' => true, 'status' => 'publish', 'hasDraft' => false, 'hasRevision' => $revisions !== []];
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
 * 1.1.4: existing shops → Pages Home as Ashwa Builder (editable). Live banners + category tabs.
 * Welcome / pending stay until Import demo.
 */
/**
 * Point Home hero widgets at Storefront → Banners so the live slider matches the Banners screen.
 *
 * @param list<array<string,mixed>> $nodes
 * @return list<array<string,mixed>>
 */
function ashwa_builder_nodes_hero_follow_banners(array $nodes): array
{
    foreach ($nodes as $i => $node) {
        if (!is_array($node)) {
            continue;
        }
        $type = (string)($node['type'] ?? '');
        if ($type === 'hero' || $type === 'home') {
            $content = is_array($node['content'] ?? null) ? $node['content'] : [];
            $content['source'] = 'storefront';
            $content['slides'] = [];
            $nodes[$i]['content'] = $content;
        }
        if (!empty($node['children']) && is_array($node['children'])) {
            $nodes[$i]['children'] = ashwa_builder_nodes_hero_follow_banners($node['children']);
        }
    }
    return $nodes;
}

function ashwa_home_hero_follow_storefront_banners(): bool
{
    if ((string)ashwa_option('ashwa_home_hero_follow_banners_118', '') === '1') {
        return false;
    }
    if (!function_exists('ashwa_page_by_system_key') || !function_exists('ashwa_builder_is')) {
        ashwa_option_set('ashwa_home_hero_follow_banners_118', '1');
        return false;
    }
    $home = ashwa_page_by_system_key('home');
    if (!$home || !empty($home['trashed_at'])) {
        ashwa_option_set('ashwa_home_hero_follow_banners_118', '1');
        return false;
    }
    $raw = (string)($home['content'] ?? '');
    if (!ashwa_builder_is($raw)) {
        ashwa_option_set('ashwa_home_hero_follow_banners_118', '1');
        return false;
    }
    $doc = ashwa_builder_decode($raw);
    if (!is_array($doc) || empty($doc['nodes']) || !is_array($doc['nodes'])) {
        ashwa_option_set('ashwa_home_hero_follow_banners_118', '1');
        return false;
    }
    $doc['nodes'] = ashwa_builder_nodes_hero_follow_banners($doc['nodes']);
    ashwa_exec(
        'UPDATE `' . ashwa_pages_table() . '` SET content=? WHERE id=?',
        [ashwa_builder_encode($doc), (int)$home['id']]
    );
    ashwa_option_set('ashwa_home_hero_follow_banners_118', '1');
    return true;
}

function ashwa_enable_builder_home_for_existing(): bool
{
    if (!ashwa_is_installed()) {
        return false;
    }
    // 1.1.7 restores Instagram + WhatsApp CTA blocks (and scroll/infinite hero fixes).
    if ((string)ashwa_option('ashwa_home_builder_layout_117', '') === '1') {
        return false;
    }
    $demo = (string)ashwa_option('theme_demo_imported', '');
    $mode = (string)ashwa_option('ashwa_storefront_mode', '');
    if ($mode === 'welcome' || $demo === 'pending') {
        ashwa_option_set('ashwa_home_builder_enabled_114', '1');
        ashwa_option_set('ashwa_home_builder_layout_115', '1');
        ashwa_option_set('ashwa_home_builder_layout_116', '1');
        ashwa_option_set('ashwa_home_builder_layout_117', '1');
        return false;
    }
    if ($demo === 'imported' && $mode === 'builder') {
        ashwa_option_set('builder_home', '1');
        ashwa_option_set('ashwa_home_builder_enabled_114', '1');
        ashwa_option_set('ashwa_home_builder_layout_115', '1');
        ashwa_option_set('ashwa_home_builder_layout_116', '1');
        ashwa_option_set('ashwa_home_builder_layout_117', '1');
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
        ashwa_option_set('ashwa_home_builder_enabled_114', '1');
        return false;
    }

    // The starter layout belongs to the default theme's demo; without it there is nothing to switch to.
    if (!function_exists('ashwa_seed_demo_builder_doc')) {
        ashwa_theme_demo_load(ASHWA_DEFAULT_THEME);
    }
    if (!function_exists('ashwa_seed_demo_builder_doc')) {
        return false;
    }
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
    ashwa_option_set('builder_home', '1');
    ashwa_option_set('ashwa_storefront_mode', 'builder');
    if ($demo === '' || $demo === 'none' || $demo === 'existing') {
        ashwa_option_set('theme_demo_imported', 'existing');
    }
    ashwa_option_set('ashwa_home_builder_migrated', '1');
    ashwa_option_set('ashwa_home_builder_reverted_111', '1');
    ashwa_option_set('ashwa_home_builder_reverted_112', '1');
    ashwa_option_set('ashwa_home_builder_enabled_114', '1');
    ashwa_option_set('ashwa_home_builder_layout_115', '1');
    ashwa_option_set('ashwa_home_builder_layout_116', '1');
    ashwa_option_set('ashwa_home_builder_layout_117', '1');
    return true;
}

/** @deprecated */
function ashwa_revert_auto_builder_home(): bool
{
    return ashwa_enable_builder_home_for_existing();
}

/** @deprecated */
function ashwa_migrate_coded_home_to_builder(): bool
{
    return ashwa_enable_builder_home_for_existing();
}
