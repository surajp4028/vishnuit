<?php
declare(strict_types=1);

/**
 * Store pages CMS — Shopify/WordPress-style pages with draft/publish,
 * templates, shortcodes, and per-page chrome overrides.
 */

function ashwa_pages_table(): string
{
    return ashwa_table('pages');
}

/**
 * Page templates for the editor — WordPress/Shopify style.
 * Active theme may declare labels in theme.json "page_templates".
 * Platform always offers Theme default (~1200px) + Full width.
 *
 * @return array<string,string> slug => label
 */
function ashwa_page_template_choices(): array
{
    $base = [
        'default' => 'Theme default',
        'full_width' => 'Full width',
    ];
    $slug = function_exists('ashwa_active_theme') ? ashwa_active_theme() : ASHWA_DEFAULT_THEME;
    $meta = function_exists('ashwa_theme_metadata') ? ashwa_theme_metadata($slug) : null;
    $fromTheme = is_array($meta) ? ($meta['page_templates'] ?? null) : null;
    if (!is_array($fromTheme) || !$fromTheme) {
        return $base;
    }
    $out = [];
    foreach ($fromTheme as $key => $label) {
        $key = ashwa_str((string)$key, 40);
        $label = trim((string)$label);
        if ($key === '' || $label === '') {
            continue;
        }
        // Only safe built-in keys for now (theme-coded extras can expand later).
        if (!in_array($key, ['default', 'full_width'], true)) {
            continue;
        }
        $out[$key] = $label;
    }
    foreach ($base as $k => $lab) {
        if (!isset($out[$k])) {
            $out[$k] = $lab;
        }
    }
    return $out;
}

/** @return list<string> */
function ashwa_page_templates(): array
{
    return array_keys(ashwa_page_template_choices());
}

/** Older template keys still valid in the DB so saves don’t wipe them. */
function ashwa_page_templates_legacy(): array
{
    return ['about', 'contact', 'narrow', 'storefront'];
}

/** @return list<string> */
function ashwa_page_templates_allowed(): array
{
    return array_values(array_unique(array_merge(ashwa_page_templates(), ashwa_page_templates_legacy())));
}

/**
 * A theme with coded_front draws Home itself, so that record stays locked.
 * Any other theme draws page content, so the same record can be edited.
 */
function ashwa_page_editor_locked(array $page): bool
{
    if ((string)($page['system_key'] ?? '') !== 'home') {
        return false;
    }
    // Builder-owned Home (after demo import) is editable in Ashwa Builder.
    if (function_exists('ashwa_builder_is') && ashwa_builder_is((string)($page['content'] ?? ''))) {
        return false;
    }
    if ((string)ashwa_option('builder_home', '') === '1') {
        return false;
    }
    return function_exists('ashwa_theme_supports') && ashwa_theme_supports('coded_front');
}

/** @return list<string> */
function ashwa_page_layouts(): array
{
    return ['default', 'full_width', 'narrow', 'boxed'];
}

/** @return array<string,mixed> */
function ashwa_page_default_meta(): array
{
    return [
        'show_title' => true,
        'show_featured' => true,
        'noindex' => false,
        'css_class' => '',
        'hide_from_search' => false,
    ];
}

/**
 * @param array<string,mixed>|null $raw
 * @return array<string,mixed>
 */
function ashwa_page_normalize_meta(?array $raw): array
{
    $d = ashwa_page_default_meta();
    if (!is_array($raw)) {
        return $d;
    }
    return [
        'show_title' => !isset($raw['show_title']) || !empty($raw['show_title']),
        'show_featured' => !isset($raw['show_featured']) || !empty($raw['show_featured']),
        'noindex' => !empty($raw['noindex']),
        'css_class' => ashwa_str((string)($raw['css_class'] ?? ''), 80),
        'hide_from_search' => !empty($raw['hide_from_search']),
    ];
}

/** @param array<string,mixed> $page */
function ashwa_page_meta(array $page): array
{
    $raw = $page['meta'] ?? null;
    if (is_string($raw) && $raw !== '') {
        $j = json_decode($raw, true);
        return ashwa_page_normalize_meta(is_array($j) ? $j : null);
    }
    if (is_array($raw)) {
        return ashwa_page_normalize_meta($raw);
    }
    return ashwa_page_default_meta();
}

function ashwa_page_by_id(int $id): ?array
{
    if ($id < 1) {
        return null;
    }
    try {
        $row = ashwa_fetch('SELECT * FROM `' . ashwa_pages_table() . '` WHERE id=? LIMIT 1', [$id]);
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

function ashwa_page_by_slug(string $slug, bool $publishedOnly = false): ?array
{
    $slug = ashwa_str($slug, 190);
    if ($slug === '') {
        return null;
    }
    try {
        $sql = 'SELECT * FROM `' . ashwa_pages_table() . '` WHERE slug=? AND trashed_at IS NULL';
        $args = [$slug];
        if ($publishedOnly) {
            $sql .= " AND status='publish'";
        }
        $sql .= ' LIMIT 1';
        $row = ashwa_fetch($sql, $args);
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

function ashwa_page_by_system_key(string $key): ?array
{
    $key = ashwa_str($key, 40);
    if ($key === '') {
        return null;
    }
    try {
        $row = ashwa_fetch(
            'SELECT * FROM `' . ashwa_pages_table() . '` WHERE system_key=? AND trashed_at IS NULL LIMIT 1',
            [$key]
        );
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

/** @return list<array<string,mixed>> */
function ashwa_pages_list_seller(bool $includeTrash = false): array
{
    try {
        $sql = 'SELECT * FROM `' . ashwa_pages_table() . '`';
        $sql .= $includeTrash ? ' WHERE trashed_at IS NOT NULL' : ' WHERE trashed_at IS NULL';
        $sql .= ' ORDER BY is_system DESC, menu_order ASC, title ASC';
        return ashwa_fetch_all($sql);
    } catch (Throwable) {
        return [];
    }
}

/** @return list<array<string,mixed>> */
function ashwa_pages_list_published(): array
{
    try {
        return ashwa_fetch_all(
            "SELECT * FROM `" . ashwa_pages_table() . "` WHERE trashed_at IS NULL AND status='publish' ORDER BY menu_order ASC, title ASC"
        );
    } catch (Throwable) {
        return [];
    }
}

function ashwa_page_unique_slug(string $base, ?int $ignoreId = null): string
{
    $base = ashwa_slug($base) ?: 'page';
    $base = ashwa_str($base, 160);
    $slug = $base;
    $i = 2;
    while (true) {
        $row = ashwa_fetch(
            'SELECT id FROM `' . ashwa_pages_table() . '` WHERE slug=? LIMIT 1',
            [$slug]
        );
        if (!$row || ($ignoreId && (int)$row['id'] === $ignoreId)) {
            return $slug;
        }
        $slug = $base . '-' . $i;
        $i++;
        if ($i > 200) {
            return $base . '-' . bin2hex(random_bytes(2));
        }
    }
}

/**
 * @param array<string,mixed> $data
 * @return array{ok:bool,id?:int,error?:string}
 */
function ashwa_page_save(array $data, ?int $id = null): array
{
    $title = ashwa_str((string)($data['title'] ?? ''), 255);
    if ($title === '') {
        return ['ok' => false, 'error' => 'Title is required.'];
    }
    $slugIn = ashwa_str((string)($data['slug'] ?? ''), 190);
    $slug = ashwa_page_unique_slug($slugIn !== '' ? $slugIn : $title, $id);
    $status = ashwa_str((string)($data['status'] ?? 'draft'), 20);
    if (!in_array($status, ['draft', 'publish'], true)) {
        $status = 'draft';
    }
    $template = ashwa_str((string)($data['template'] ?? 'default'), 40);
    if (!in_array($template, ashwa_page_templates_allowed(), true)) {
        $template = 'default';
    }
    $layout = ashwa_str((string)($data['layout'] ?? 'default'), 40);
    if (!in_array($layout, ashwa_page_layouts(), true)) {
        $layout = 'default';
    }
    $headerMode = ashwa_str((string)($data['header_mode'] ?? 'default'), 20);
    if (!in_array($headerMode, ['default', 'solid', 'transparent', 'hidden'], true)) {
        $headerMode = 'default';
    }
    $footerMode = ashwa_str((string)($data['footer_mode'] ?? 'default'), 20);
    if (!in_array($footerMode, ['default', 'hidden'], true)) {
        $footerMode = 'default';
    }
    $sidebar = ashwa_str((string)($data['sidebar'] ?? 'none'), 20);
    if (!in_array($sidebar, ['none', 'left', 'right'], true)) {
        $sidebar = 'none';
    }
    $content = (string)($data['content'] ?? '');
    // Allow HTML from the rich editor; strip only scripts on save for safety.
    $content = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $content) ?? $content;
    $excerpt = ashwa_str((string)($data['excerpt'] ?? ''), 2000);
    $seoTitle = ashwa_str((string)($data['seo_title'] ?? ''), 255);
    $seoDesc = ashwa_str((string)($data['seo_desc'] ?? ''), 500);
    $cover = ashwa_str(str_replace('\\', '', (string)($data['cover'] ?? '')), 255);
    $coverSecondary = ashwa_str(str_replace('\\', '', (string)($data['cover_secondary'] ?? '')), 255);
    $menuOrder = (int)($data['menu_order'] ?? 0);
    $meta = ashwa_page_normalize_meta(is_array($data['meta'] ?? null) ? $data['meta'] : null);
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE);
    $publishedAt = $status === 'publish' ? date('Y-m-d H:i:s') : null;
    if (!empty($data['published_at'])) {
        $ts = strtotime((string)$data['published_at']);
        if ($ts) {
            $publishedAt = date('Y-m-d H:i:s', $ts);
        }
    }

    $t = ashwa_pages_table();
    try {
        if ($id) {
            $existing = ashwa_page_by_id($id);
            if (!$existing || !empty($existing['trashed_at'])) {
                return ['ok' => false, 'error' => 'Page not found.'];
            }
            // System pages keep system_key / is_system; slug can change except reserved about/contact if system.
            try {
                ashwa_exec(
                    "UPDATE `{$t}` SET slug=?, title=?, content=?, excerpt=?, status=?, template=?, layout=?,
                     menu_order=?, seo_title=?, seo_desc=?, cover=?, cover_secondary=?, header_mode=?, footer_mode=?, sidebar=?, meta=?,
                     published_at=IF(?='publish', COALESCE(?, published_at, NOW()), published_at)
                     WHERE id=?",
                    [
                        $slug, $title, $content, $excerpt, $status, $template, $layout,
                        $menuOrder, $seoTitle ?: null, $seoDesc ?: null, $cover ?: null, $coverSecondary ?: null,
                        $headerMode, $footerMode, $sidebar, $metaJson,
                        $status, $publishedAt, $id,
                    ]
                );
            } catch (Throwable) {
                // Pre-migration fallback (no meta / cover_secondary columns yet).
                ashwa_exec(
                    "UPDATE `{$t}` SET slug=?, title=?, content=?, excerpt=?, status=?, template=?, layout=?,
                     menu_order=?, seo_title=?, seo_desc=?, cover=?, header_mode=?, footer_mode=?, sidebar=?,
                     published_at=IF(?='publish', COALESCE(?, published_at, NOW()), published_at)
                     WHERE id=?",
                    [
                        $slug, $title, $content, $excerpt, $status, $template, $layout,
                        $menuOrder, $seoTitle ?: null, $seoDesc ?: null, $cover ?: null,
                        $headerMode, $footerMode, $sidebar,
                        $status, $publishedAt, $id,
                    ]
                );
            }
            return ['ok' => true, 'id' => $id];
        }
        try {
            ashwa_exec(
                "INSERT INTO `{$t}`
                 (slug, title, content, excerpt, status, template, layout, is_system, system_key, menu_order,
                  seo_title, seo_desc, cover, cover_secondary, header_mode, footer_mode, sidebar, meta, published_at)
                 VALUES (?,?,?,?,?,?,?,0,NULL,?,?,?,?,?,?,?,?,?,?)",
                [
                    $slug, $title, $content, $excerpt, $status, $template, $layout, $menuOrder,
                    $seoTitle ?: null, $seoDesc ?: null, $cover ?: null, $coverSecondary ?: null,
                    $headerMode, $footerMode, $sidebar, $metaJson,
                    $status === 'publish' ? ($publishedAt ?: date('Y-m-d H:i:s')) : null,
                ]
            );
        } catch (Throwable) {
            ashwa_exec(
                "INSERT INTO `{$t}`
                 (slug, title, content, excerpt, status, template, layout, is_system, system_key, menu_order,
                  seo_title, seo_desc, cover, header_mode, footer_mode, sidebar, published_at)
                 VALUES (?,?,?,?,?,?,?,0,NULL,?,?,?,?,?,?,?,?)",
                [
                    $slug, $title, $content, $excerpt, $status, $template, $layout, $menuOrder,
                    $seoTitle ?: null, $seoDesc ?: null, $cover ?: null,
                    $headerMode, $footerMode, $sidebar,
                    $status === 'publish' ? ($publishedAt ?: date('Y-m-d H:i:s')) : null,
                ]
            );
        }
        return ['ok' => true, 'id' => (int)ashwa_db()->lastInsertId()];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not save page.'];
    }
}

function ashwa_page_trash(int $id): bool
{
    $row = ashwa_page_by_id($id);
    if (!$row || ashwa_page_editor_locked($row)) {
        return false;
    }
    ashwa_exec(
        'UPDATE `' . ashwa_pages_table() . "` SET trashed_at=NOW(), status='draft' WHERE id=?",
        [$id]
    );
    return true;
}

function ashwa_page_restore(int $id): bool
{
    $row = ashwa_page_by_id($id);
    if (!$row || empty($row['trashed_at'])) {
        return false;
    }
    ashwa_exec(
        'UPDATE `' . ashwa_pages_table() . '` SET trashed_at=NULL WHERE id=?',
        [$id]
    );
    return true;
}

function ashwa_page_delete(int $id): bool
{
    $row = ashwa_page_by_id($id);
    if (!$row) {
        return false;
    }
    if (!empty($row['is_system'])) {
        return false; // system pages: trash only
    }
    ashwa_exec('DELETE FROM `' . ashwa_pages_table() . '` WHERE id=?', [$id]);
    return true;
}

function ashwa_page_public_url(array $page): string
{
    $key = (string)($page['system_key'] ?? '');
    if ($key === 'home') {
        return ashwa_url();
    }
    if ($key === 'about') {
        return ashwa_url('about');
    }
    if ($key === 'contact') {
        return ashwa_url('contact');
    }
    if (in_array($key, ['privacy', 'terms', 'refund', 'shipping'], true)) {
        return ashwa_url('page/' . $key);
    }
    if ($key === 'blog' || (function_exists('ashwa_page_is_posts_page') && ashwa_page_is_posts_page($page))) {
        $slug = strtolower(trim((string)($page['slug'] ?? 'blog')));
        return ashwa_url($slug !== '' ? $slug : 'blog');
    }
    return ashwa_url('pages/' . rawurlencode((string)$page['slug']));
}

/** Published policy pages. Visibility is the page status in Pages, not Settings. */
function ashwa_published_policy_links(): array
{
    ashwa_pages_ensure_seeded();
    $labels = [
        'privacy' => 'Privacy',
        'terms' => 'Terms',
        'refund' => 'Refund',
        'shipping' => 'Shipping',
    ];
    $out = [];
    foreach ($labels as $key => $label) {
        $page = ashwa_page_by_system_key($key);
        if (!$page || (string)($page['status'] ?? '') !== 'publish') {
            continue;
        }
        $out[] = ['label' => $label, 'url' => ashwa_page_public_url($page)];
    }
    return $out;
}

/** Expand shortcodes in page HTML. */
function ashwa_page_expand_shortcodes(string $html, ?array $store = null): string
{
    $store = $store ?? ashwa_store_settings();
    $name = e((string)($store['name'] ?? 'Store'));
    $map = [
        '[store_name]' => $name,
        '[shop_url]' => e(ashwa_url('shop')),
        '[home_url]' => e(ashwa_url()),
        '[contact_url]' => e(ashwa_url('contact')),
        '[about_url]' => e(ashwa_url('about')),
    ];
    $html = str_replace(array_keys($map), array_values($map), $html);

    $html = preg_replace_callback('/\[button\s+url=["\']([^"\']+)["\']\s+label=["\']([^"\']+)["\']\s*\]/i', static function ($m) {
        return '<a class="inline-flex items-center rounded-pill bg-foreground px-5 py-2.5 text-[13px] font-bold text-background" href="' . e($m[1]) . '">' . e($m[2]) . '</a>';
    }, $html) ?? $html;

    if (str_contains($html, '[contact_cards]')) {
        ob_start();
        $c = $store['contact'] ?? [];
        // Indian numbers read better grouped: +91 98765 43210.
        $fmtPhone = static function (string $v): string {
            $d = preg_replace('/\D/', '', $v) ?? '';
            if (strlen($d) === 12 && str_starts_with($d, '91')) return '+91 ' . substr($d, 2, 5) . ' ' . substr($d, 7);
            if (strlen($d) === 10) return '+91 ' . substr($d, 0, 5) . ' ' . substr($d, 5);
            return $v;
        };
        echo '<div class="ashwa-contact-cards">';
        foreach ([
            ['whatsapp', 'WhatsApp', 'message-circle', 'Chat with us'],
            ['phone', 'Call', 'phone', 'Mon–Sat, 10am–7pm'],
            ['email', 'Email', 'mail', 'Reply within a day'],
            ['address', 'Visit', 'map-pin', 'Get directions'],
        ] as [$k, $lab, $icon, $hint]) {
            $v = trim((string)($c[$k] ?? ''));
            if ($v === '') {
                continue;
            }
            $digits = preg_replace('/\D/', '', $v) ?? '';
            [$href, $shown] = match ($k) {
                'whatsapp' => ['https://wa.me/' . (strlen($digits) === 10 ? '91' . $digits : $digits), $fmtPhone($v)],
                'phone' => ['tel:+' . (strlen($digits) === 10 ? '91' . $digits : $digits), $fmtPhone($v)],
                'email' => ['mailto:' . $v, $v],
                default => ['https://www.google.com/maps/search/' . rawurlencode($v), $v],
            };
            $ext = str_starts_with($href, 'http') ? ' target="_blank" rel="noopener noreferrer"' : '';
            echo '<a class="ashwa-contact-card" href="' . e($href) . '"' . $ext . '>'
                . '<span class="ashwa-contact-icon">' . ashwa_icon($icon, 'size-[18px]') . '</span>'
                . '<span class="ashwa-contact-text"><span class="ashwa-contact-label">' . e($lab) . '</span>'
                . '<span class="ashwa-contact-value">' . e($shown) . '</span>'
                . '<span class="ashwa-contact-hint">' . e($hint) . ' →</span></span></a>';
        }
        echo '</div>';
        $html = str_replace('[contact_cards]', (string)ob_get_clean(), $html);
    }

    return $html;
}

/** Seed About / Contact / policy pages once from existing store settings. */
function ashwa_pages_ensure_seeded(): void
{
    try {
        ashwa_fetch('SELECT id FROM `' . ashwa_pages_table() . '` LIMIT 1');
    } catch (Throwable) {
        return; // table not ready
    }
    $store = ashwa_store_settings();
    $seeds = [
        [
            'system_key' => 'about',
            'slug' => 'about',
            'title' => trim((string)(($store['storefront']['about']['heading'] ?? '') ?: ($store['tagline'] ?? '') ?: ('The story of ' . ($store['name'] ?? 'our store')))),
            'template' => 'about',
            'content' => ashwa_pages_default_about_html($store),
            'menu_order' => 10,
        ],
        [
            'system_key' => 'contact',
            'slug' => 'contact',
            'title' => 'We\'d love to hear from you',
            'template' => 'contact',
            'content' => '<p>Reach out anytime — we usually reply within a day.</p>[contact_cards]',
            'menu_order' => 20,
        ],
        [
            'system_key' => 'privacy',
            'slug' => 'privacy',
            'title' => 'Privacy Policy',
            'template' => 'narrow',
            'content' => nl2br(e((string)($store['pages']['privacy']['content'] ?? 'Your privacy matters. Update this page with your store policy.'))),
            'menu_order' => 30,
        ],
        [
            'system_key' => 'terms',
            'slug' => 'terms',
            'title' => 'Terms & Conditions',
            'template' => 'narrow',
            'content' => nl2br(e((string)($store['pages']['terms']['content'] ?? 'Terms of service for [store_name].'))),
            'menu_order' => 40,
        ],
        [
            'system_key' => 'shipping',
            'slug' => 'shipping',
            'title' => 'Shipping Policy',
            'template' => 'narrow',
            'content' => nl2br(e((string)($store['pages']['shipping']['content'] ?? 'Shipping timelines and rates for [store_name].'))),
            'menu_order' => 50,
        ],
        [
            'system_key' => 'refund',
            'slug' => 'refund',
            'title' => 'Refund & Exchange',
            'template' => 'narrow',
            'content' => nl2br(e((string)($store['pages']['refund']['content'] ?? 'Refund and exchange policy for [store_name].'))),
            'menu_order' => 60,
        ],
    ];
    $t = ashwa_pages_table();
    foreach ($seeds as $s) {
        $exists = ashwa_page_by_system_key($s['system_key']);
        if ($exists) {
            continue;
        }
        // Also skip if slug already taken by a custom page
        if (ashwa_page_by_slug($s['slug'])) {
            continue;
        }
        $cover = null;
        if ($s['system_key'] === 'about') {
            $imgs = $store['storefront']['about']['images'] ?? [];
            $cover = is_array($imgs) && !empty($imgs[0])
                ? ashwa_str(str_replace('\\', '', (string)$imgs[0]), 255)
                : null;
        }
        try {
            ashwa_exec(
                "INSERT INTO `{$t}`
                 (slug, title, content, status, template, layout, is_system, system_key, menu_order, cover, published_at)
                 VALUES (?,?,?,'publish',?,?,1,?,?,?,NOW())",
                [
                    $s['slug'], $s['title'], $s['content'], $s['template'], 'default',
                    $s['system_key'], $s['menu_order'], $cover,
                ]
            );
        } catch (Throwable) {
            // ignore race / unique
        }
    }
    if (!ashwa_page_by_system_key('home')) {
        $homeSlug = ashwa_page_by_slug('home') ? ashwa_page_unique_slug('home') : 'home';
        try {
            ashwa_exec(
                "INSERT INTO `{$t}`
                 (slug, title, content, excerpt, status, template, layout, is_system, system_key, menu_order, published_at)
                 VALUES (?,?,?,?, 'publish', 'storefront', 'default', 1, 'home', 0, NOW())",
                [
                    $homeSlug,
                    'Home',
                    '<p>This record is the storefront homepage. The live design is the coded Roar theme, so the text editor stays off.</p>',
                    'Coded storefront homepage',
                ]
            );
        } catch (Throwable) {
        }
    }
    if (!ashwa_page_by_system_key('blog') && !ashwa_page_by_slug('blog')) {
        try {
            ashwa_exec(
                "INSERT INTO `{$t}`
                 (slug, title, content, excerpt, status, template, layout, is_system, system_key, menu_order, published_at)
                 VALUES ('blog', 'Blog', ?, 'Stories from the store', 'publish', 'narrow', 'default', 1, 'blog', 25, NOW())",
                ['<p>Stories, news, and notes from [store_name].</p>']
            );
        } catch (Throwable) {
        }
    }
    $blog = ashwa_page_by_system_key('blog') ?: ashwa_page_by_slug('blog');
    if ($blog && (int)ashwa_site_settings()['page_for_posts'] < 1 && (int)$blog['id'] !== (int)ashwa_site_settings()['page_on_front']) {
        ashwa_site_settings_save(['page_for_posts' => (int)$blog['id']]);
    }
    $home = ashwa_page_by_system_key('home');
    if ($home && (int)ashwa_site_settings()['page_on_front'] < 1) {
        $postsId = (int)ashwa_site_settings()['page_for_posts'];
        if ($postsId === (int)$home['id']) {
            $postsId = 0;
        }
        ashwa_site_settings_save([
            'show_on_front' => 'page',
            'page_on_front' => (int)$home['id'],
            'page_for_posts' => $postsId,
        ]);
    }
    // Backfill About featured image once if empty.
    $about = ashwa_page_by_system_key('about');
    if ($about && empty($about['cover'])) {
        $imgs = $store['storefront']['about']['images'] ?? [];
        $c0 = is_array($imgs) && !empty($imgs[0]) ? ashwa_str(str_replace('\\', '', (string)$imgs[0]), 255) : '';
        $c1 = is_array($imgs) && !empty($imgs[1]) ? ashwa_str(str_replace('\\', '', (string)$imgs[1]), 255) : '';
        if ($c0 !== '') {
            try {
                ashwa_exec(
                    'UPDATE `' . ashwa_pages_table() . '` SET cover=?, cover_secondary=COALESCE(cover_secondary, ?) WHERE id=?',
                    [$c0, $c1 !== '' ? $c1 : null, (int)$about['id']]
                );
            } catch (Throwable) {
                try {
                    ashwa_exec('UPDATE `' . ashwa_pages_table() . '` SET cover=? WHERE id=?', [$c0, (int)$about['id']]);
                } catch (Throwable) {
                }
            }
        }
    }
}

/** @param array<string,mixed> $store */
function ashwa_pages_default_about_html(array $store): string
{
    $body = (string)($store['about'] ?? "We're a small, passionate team bringing you pieces we truly love. Every order is packed with care.");
    $paras = preg_split('/\n\s*\n/', $body) ?: [$body];
    $html = '';
    foreach ($paras as $p) {
        $p = trim($p);
        if ($p === '') {
            continue;
        }
        $html .= '<p>' . nl2br(e($p)) . '</p>';
    }
    if ($html === '') {
        $html = '<p>We\'re a small, passionate team bringing you pieces we truly love.</p>';
    }
    return $html;
}

/** Custom CSS + code snippets (Appearance). */
function ashwa_appearance_default_code(): array
{
    return [
        'css' => '',
        'snippets' => [],
    ];
}

function ashwa_appearance_code(): array
{
    $raw = ashwa_option('store_appearance_code', null);
    $d = ashwa_appearance_default_code();
    if (!is_array($raw)) {
        return $d;
    }
    $snips = [];
    foreach (array_slice((array)($raw['snippets'] ?? []), 0, 40) as $s) {
        if (!is_array($s)) {
            continue;
        }
        $loc = ashwa_str((string)($s['location'] ?? 'footer'), 20);
        if (!in_array($loc, ['header', 'body', 'footer'], true)) {
            $loc = 'footer';
        }
        $snips[] = [
            'id' => ashwa_str((string)($s['id'] ?? bin2hex(random_bytes(4))), 40),
            'name' => ashwa_str((string)($s['name'] ?? 'Snippet'), 80),
            'location' => $loc,
            'code' => (string)($s['code'] ?? ''),
            'enabled' => !isset($s['enabled']) || !empty($s['enabled']),
            'pages' => ashwa_str((string)($s['pages'] ?? 'all'), 20), // all | home | list of later
        ];
    }
    return [
        'css' => (string)($raw['css'] ?? ''),
        'snippets' => $snips,
    ];
}

function ashwa_appearance_save_code(array $cfg): void
{
    $css = (string)($cfg['css'] ?? '');
    if (strlen($css) > 100000) {
        $css = substr($css, 0, 100000);
    }
    $snips = [];
    foreach (array_slice((array)($cfg['snippets'] ?? []), 0, 40) as $s) {
        if (!is_array($s)) {
            continue;
        }
        $code = (string)($s['code'] ?? '');
        if (trim($code) === '' && empty($s['keep_empty'])) {
            continue;
        }
        $loc = ashwa_str((string)($s['location'] ?? 'footer'), 20);
        if (!in_array($loc, ['header', 'body', 'footer'], true)) {
            $loc = 'footer';
        }
        $snips[] = [
            'id' => ashwa_str((string)($s['id'] ?? bin2hex(random_bytes(4))), 40) ?: bin2hex(random_bytes(4)),
            'name' => ashwa_str((string)($s['name'] ?? 'Snippet'), 80) ?: 'Snippet',
            'location' => $loc,
            'code' => substr($code, 0, 50000),
            'enabled' => !empty($s['enabled']),
            'pages' => ashwa_str((string)($s['pages'] ?? 'all'), 20) ?: 'all',
        ];
    }
    ashwa_option_set('store_appearance_code', ['css' => $css, 'snippets' => $snips]);
}

/** Render enabled snippets for a location (escaped as raw seller HTML/JS). */
function ashwa_appearance_print_snippets(string $location): void
{
    $code = ashwa_appearance_code();
    foreach ($code['snippets'] as $s) {
        if (empty($s['enabled']) || ($s['location'] ?? '') !== $location) {
            continue;
        }
        $raw = trim((string)($s['code'] ?? ''));
        if ($raw === '') {
            continue;
        }
        echo "\n<!-- ashwa snippet: " . e((string)$s['name']) . " -->\n";
        echo $raw;
        echo "\n";
    }
}

function ashwa_appearance_print_custom_css(): void
{
    $css = trim((string)(ashwa_appearance_code()['css'] ?? ''));
    if ($css === '') {
        return;
    }
    echo '<style id="ashwa-custom-css">' . $css . '</style>';
}
