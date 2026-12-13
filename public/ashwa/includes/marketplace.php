<?php
declare(strict_types=1);

/**
 * Ashwa theme/plugin marketplace (WordPress/Shopify-style directory).
 *
 * Packages live on S3 folder-wise (published from Vishnu IT /admin Ashwa release):
 *   ashwa-catalog/themes/{slug}/icon.png
 *   ashwa-catalog/themes/{slug}/screenshot.png
 *   ashwa-catalog/themes/{slug}/{slug}-{version}.zip
 *   ashwa-catalog/themes/{slug}/meta.json
 *   ashwa-catalog/plugins/{slug}/… (same shape)
 *   ashwa-catalog/manifest.json   ← index of latest versions
 *
 * Customers pull the manifest (cached ~12h). Publishing a package updates
 * manifest.json once; stores do not hammer S3 on every page load.
 */

function ashwa_marketplace_manifest_url(): string
{
    if (defined('ASHWA_CATALOG_URL') && is_string(ASHWA_CATALOG_URL) && ASHWA_CATALOG_URL !== '') {
        return rtrim(ASHWA_CATALOG_URL, '/');
    }
    return 'https://vishnuit.co.in/api/ashwa/catalog/manifest';
}

/** S3 key helpers (documentation + local path builders). */
function ashwa_marketplace_s3_prefix(): string
{
    return 'ashwa-catalog';
}

function ashwa_marketplace_s3_theme_key(string $slug, string $file): string
{
    return ashwa_marketplace_s3_prefix() . '/themes/' . $slug . '/' . ltrim($file, '/');
}

function ashwa_marketplace_s3_plugin_key(string $slug, string $file): string
{
    return ashwa_marketplace_s3_prefix() . '/plugins/' . $slug . '/' . ltrim($file, '/');
}

/** @return list<array{id:string,label:string}> */
function ashwa_marketplace_theme_categories(): array
{
    return [
        ['id' => 'all', 'label' => 'All'],
        ['id' => 'ecommerce', 'label' => 'Ecommerce'],
        ['id' => 'fashion', 'label' => 'Fashion'],
        ['id' => 'portfolio', 'label' => 'Portfolio'],
        ['id' => 'services', 'label' => 'Services'],
        ['id' => 'real-estate', 'label' => 'Real estate'],
        ['id' => 'restaurant', 'label' => 'Restaurant'],
        ['id' => 'blog', 'label' => 'Blog & magazine'],
        ['id' => 'landing', 'label' => 'Landing'],
    ];
}

/** @return list<array{id:string,label:string}> */
function ashwa_marketplace_plugin_categories(): array
{
    return [
        ['id' => 'all', 'label' => 'All'],
        ['id' => 'marketing', 'label' => 'Marketing'],
        ['id' => 'seo', 'label' => 'SEO'],
        ['id' => 'analytics', 'label' => 'Analytics'],
        ['id' => 'payments', 'label' => 'Payments'],
        ['id' => 'shipping', 'label' => 'Shipping'],
        ['id' => 'chat', 'label' => 'Chat & support'],
        ['id' => 'forms', 'label' => 'Forms'],
        ['id' => 'social', 'label' => 'Social'],
        ['id' => 'performance', 'label' => 'Performance'],
    ];
}

/**
 * Seed / offline catalog until Origin + S3 catalog API is live.
 * Roar is listed so the directory never looks empty; zip_url empty = already bundled.
 *
 * @return list<array<string,mixed>>
 */
function ashwa_marketplace_seed_themes(): array
{
    $roarShot = function_exists('ashwa_theme_screenshot_url')
        ? ashwa_theme_screenshot_url(['slug' => 'vega', 'screenshot' => 'screenshot.png'])
        : ashwa_asset('img/roar-mark.png');
    $roarIcon = function_exists('ashwa_theme_icon_url')
        ? ashwa_theme_icon_url(['slug' => 'vega', 'icon' => 'icon.png'])
        : $roarShot;

    // Only real / bundled themes. Coming-soon placeholders stay out of the directory.
    return [
        [
            'slug' => 'vega',
            'name' => 'Roar',
            'version' => '1.0.0',
            'author' => 'Ashwa',
            'author_uri' => 'https://ashwa.store',
            'description' => 'Default Ashwa storefront for fashion and lifestyle shops. Coded homepage, pages, blog, and shop templates.',
            'category' => 'fashion',
            'tags' => ['ecommerce', 'fashion', 'india'],
            'rating' => 4.9,
            'ratings_count' => 128,
            'downloads' => 2400,
            'icon' => $roarIcon,
            'screenshot' => $roarShot,
            'zip_url' => '',
            'bundled' => true,
            'updated_at' => '2026-12-13',
        ],
    ];
}

/**
 * @return array{ok:bool,themes:list<array<string,mixed>>,plugins:list<array<string,mixed>>,source:string,fetched_at?:int}
 */
/**
 * Seed / offline plugin catalog until Origin + S3 catalog API is live.
 *
 * @return list<array<string,mixed>>
 */
function ashwa_marketplace_seed_plugins(): array
{
    // Empty until Origin/S3 catalog publishes real plugin zips.
    // Installed plugins (Razorpay, Shiprocket, …) stay on the Installed screen.
    return [];
}

function ashwa_marketplace_catalog(bool $force = false): array
{
    $cacheKey = 'ashwa_catalog_manifest';
    $ttl = 12 * 3600;
    if (!$force) {
        try {
            $cached = ashwa_option($cacheKey, null);
            if (is_array($cached) && !empty($cached['fetched_at']) && (time() - (int)$cached['fetched_at']) < $ttl
                && is_array($cached['plugins'] ?? null) && $cached['plugins'] !== []) {
                return $cached;
            }
        } catch (Throwable) {
            /* options may be unavailable during install */
        }
    }

    $remote = ashwa_marketplace_fetch_manifest();
    if (!empty($remote['ok'])) {
        $payload = [
            'ok' => true,
            'themes' => $remote['themes'],
            'plugins' => $remote['plugins'] !== [] ? $remote['plugins'] : ashwa_marketplace_seed_plugins(),
            'source' => 'origin',
            'fetched_at' => time(),
        ];
        try {
            ashwa_option_set($cacheKey, $payload);
        } catch (Throwable) {
        }
        return $payload;
    }

    return [
        'ok' => true,
        'themes' => ashwa_marketplace_seed_themes(),
        'plugins' => ashwa_marketplace_seed_plugins(),
        'source' => 'seed',
        'fetched_at' => time(),
        'notice' => (string)($remote['error'] ?? 'Origin catalog not connected — showing Ashwa seed catalog.'),
    ];
}

/**
 * @return array{ok:bool,themes?:list<array<string,mixed>>,plugins?:list<array<string,mixed>>,error?:string}
 */
function ashwa_marketplace_fetch_manifest(): array
{
    $url = ashwa_marketplace_manifest_url();
    if (!function_exists('curl_init')) {
        return ['ok' => false, 'error' => 'cURL is required to fetch the catalog.'];
    }
    $ch = curl_init($url);
    if ($ch === false) {
        return ['ok' => false, 'error' => 'Could not start catalog request.'];
    }
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_HTTPHEADER => ['Accept: application/json', 'User-Agent: Ashwa/' . (defined('ASHWA_VERSION') ? ASHWA_VERSION : '1')],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($body === false || $code < 200 || $code >= 300) {
        return ['ok' => false, 'error' => 'Catalog endpoint unavailable (' . $code . ').'];
    }
    $data = json_decode((string)$body, true);
    if (!is_array($data)) {
        return ['ok' => false, 'error' => 'Catalog JSON is invalid.'];
    }
    $themes = is_array($data['themes'] ?? null) ? array_values($data['themes']) : [];
    $plugins = is_array($data['plugins'] ?? null) ? array_values($data['plugins']) : [];
    return ['ok' => true, 'themes' => $themes, 'plugins' => $plugins];
}

/**
 * @param list<array<string,mixed>> $items
 * @return list<array<string,mixed>>
 */
function ashwa_marketplace_filter_items(array $items, string $category = 'all', string $q = ''): array
{
    $category = strtolower(trim($category));
    $needle = strtolower(trim($q));
    $out = [];
    foreach ($items as $th) {
        if (!is_array($th)) {
            continue;
        }
        $cat = strtolower((string)($th['category'] ?? ''));
        $tags = array_map('strtolower', array_map('strval', (array)($th['tags'] ?? [])));
        if ($category !== '' && $category !== 'all' && $cat !== $category && !in_array($category, $tags, true)) {
            continue;
        }
        if ($needle !== '') {
            $hay = strtolower(
                (string)($th['name'] ?? '') . ' ' .
                (string)($th['description'] ?? '') . ' ' .
                (string)($th['author'] ?? '') . ' ' .
                (string)($th['slug'] ?? '') . ' ' .
                implode(' ', $tags)
            );
            if (!str_contains($hay, $needle)) {
                continue;
            }
        }
        $out[] = $th;
    }
    return $out;
}

/**
 * @param list<array<string,mixed>> $themes
 * @return list<array<string,mixed>>
 */
function ashwa_marketplace_filter_themes(array $themes, string $category = 'all', string $q = ''): array
{
    return ashwa_marketplace_filter_items($themes, $category, $q);
}

/**
 * @param list<array<string,mixed>> $plugins
 * @return list<array<string,mixed>>
 */
function ashwa_marketplace_filter_plugins(array $plugins, string $category = 'all', string $q = ''): array
{
    return ashwa_marketplace_filter_items($plugins, $category, $q);
}

/**
 * Compact suggestion rows for theme/plugin search typeahead (3+ chars).
 *
 * @param list<array<string,mixed>> $items
 * @return list<array{label:string,slug:string,category:string,hint:string}>
 */
function ashwa_marketplace_suggest_items(array $items): array
{
    $out = [];
    $seen = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $label = trim((string)($item['name'] ?? $item['label'] ?? ''));
        $slug = trim((string)($item['slug'] ?? ''));
        if ($label === '' && $slug === '') {
            continue;
        }
        if ($label === '') {
            $label = $slug;
        }
        $key = strtolower($slug !== '' ? $slug : $label);
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $out[] = [
            'label' => $label,
            'slug' => $slug,
            'category' => trim((string)($item['category'] ?? '')),
            'hint' => trim((string)($item['author'] ?? $item['hint'] ?? '')),
        ];
    }
    return $out;
}

/**
 * Compare installed themes/plugins against catalog latest versions.
 *
 * @return list<array{kind:string,slug:string,name:string,installed:string,available:string}>
 */
function ashwa_marketplace_updates(bool $force = false): array
{
    $catalog = ashwa_marketplace_catalog($force);
    $updates = [];
    $installed = function_exists('ashwa_installed_themes') ? ashwa_installed_themes() : [];
    $bySlug = [];
    foreach ($installed as $th) {
        $bySlug[(string)($th['slug'] ?? '')] = $th;
    }
    foreach ($catalog['themes'] as $remote) {
        if (!is_array($remote)) {
            continue;
        }
        $slug = (string)($remote['slug'] ?? '');
        if ($slug === '' || empty($bySlug[$slug])) {
            continue;
        }
        $have = (string)($bySlug[$slug]['version'] ?? '0');
        $want = (string)($remote['version'] ?? '0');
        if ($want !== '' && version_compare($want, $have, '>')) {
            $updates[] = [
                'kind' => 'theme',
                'slug' => $slug,
                'name' => (string)($remote['name'] ?? $slug),
                'installed' => $have,
                'available' => $want,
                'zip_url' => (string)($remote['zip_url'] ?? ''),
            ];
        }
    }
    return $updates;
}
