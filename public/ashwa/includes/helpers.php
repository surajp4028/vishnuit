<?php
declare(strict_types=1);

function e(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function ashwa_redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function ashwa_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ashwa_slug(string $text): string
{
    $text = strtolower(trim($text));
    $text = preg_replace('/[^a-z0-9]+/', '-', $text) ?? '';
    return trim($text, '-') ?: 'item';
}

function ashwa_rupee(float|int|string $n): string
{
    $n = (float)$n;
    $decimals = (floor($n) == $n) ? 0 : 2;
    return "\u{20B9}" . number_format($n, $decimals, '.', ',');
}

/**
 * Product gallery entries that are really pictures. A PDF or other file picked into "images"
 * (e.g. a digital product's download) must not end up in an <img>.
 * @param mixed $raw JSON string or list of media keys / URLs
 * @return list<string>
 */
function ashwa_image_keys(mixed $raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    $out = [];
    foreach (is_array($raw) ? $raw : [] as $item) {
        if (!is_string($item) || ($item = trim($item)) === '') {
            continue;
        }
        $path = strtolower((string)(parse_url($item, PHP_URL_PATH) ?? $item));
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        if ($ext === '' ? preg_match('#^https?://#i', $item) : in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'], true)) {
            $out[] = $item;
        }
    }
    return $out;
}

function ashwa_str(mixed $v, int $max = 255): string
{
    $s = trim((string)$v);
    if (mb_strlen($s) > $max) {
        $s = mb_substr($s, 0, $max);
    }
    return $s;
}

function ashwa_now(): string
{
    return date('Y-m-d H:i:s');
}

/** True only for loopback request host or local SITE_URL — never a public domain. */
function ashwa_is_local(): bool
{
    $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $hostOnly = explode(':', $host)[0];
    if ($hostOnly === '127.0.0.1' || $hostOnly === 'localhost') {
        return true;
    }
    $site = defined('ASHWA_SITE_URL') ? strtolower((string)ASHWA_SITE_URL) : '';
    if ($site === '') {
        return false;
    }
    $parts = parse_url($site);
    $siteHost = strtolower((string)($parts['host'] ?? ''));
    return $siteHost === '127.0.0.1' || $siteHost === 'localhost';
}

/**
 * Whether forgot-password may return/show a plaintext OTP in the UI.
 * ONLY when ASHWA_SHOW_DEV_OTP is explicitly true AND the request is loopback.
 * Never on a real domain. Installer defaults the flag to false.
 */
function ashwa_show_dev_otp(): bool
{
    if (!in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true) || !ashwa_is_local()) {
        return false;
    }
    return defined('ASHWA_SHOW_DEV_OTP') && ASHWA_SHOW_DEV_OTP === true;
}

function ashwa_order_no(): string
{
    return 'A' . strtoupper(base_convert((string)time(), 10, 36)) . strtoupper(bin2hex(random_bytes(2)));
}

function ashwa_flash(string $key, ?string $value = null): ?string
{
    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        return null;
    }
    $v = $_SESSION['_flash'][$key] ?? null;
    unset($_SESSION['_flash'][$key]);
    return $v;
}

/**
 * Geocode a place string via Nominatim (cached in options). Used for contact map embeds.
 * @return array{lat:float,lon:float}|null
 */
function ashwa_geocode_map_query(string $query): ?array
{
    $query = trim($query);
    if ($query === '') {
        return null;
    }
    $key = 'map_geo_' . substr(hash('sha256', mb_strtolower($query)), 0, 24);
    $cached = ashwa_option($key, null);
    if (is_array($cached) && isset($cached['lat'], $cached['lon'], $cached['at']) && (time() - (int)$cached['at']) < 86400 * 30) {
        return ['lat' => (float)$cached['lat'], 'lon' => (float)$cached['lon']];
    }
    $url = 'https://nominatim.openstreetmap.org/search?format=json&limit=1&q=' . rawurlencode($query);
    $ctx = stream_context_create([
        'http' => [
            'timeout' => 4,
            'header' => "User-Agent: AshwaStore/1.0 (contact-map)\r\nAccept: application/json\r\n",
        ],
    ]);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false || $raw === '') {
        return is_array($cached) && isset($cached['lat'], $cached['lon'])
            ? ['lat' => (float)$cached['lat'], 'lon' => (float)$cached['lon']]
            : null;
    }
    $json = json_decode($raw, true);
    if (!is_array($json) || empty($json[0]['lat']) || empty($json[0]['lon'])) {
        return null;
    }
    $out = ['lat' => (float)$json[0]['lat'], 'lon' => (float)$json[0]['lon'], 'at' => time()];
    try {
        ashwa_option_set($key, $out, false);
    } catch (Throwable) {
        // ignore cache write failures
    }
    return ['lat' => $out['lat'], 'lon' => $out['lon']];
}

function ashwa_view(string $template, array $vars = [], ?string $layout = 'store'): void
{
    // Snapshot shell name — templates may assign $layout for page/footer chrome.
    $ashwaShell = $layout;
    $GLOBALS['ashwa_current_view'] ??= $template; // first view of the request: used for default titles / robots
    extract($vars, EXTR_SKIP);
    $tpl = function_exists('ashwa_locate_template')
        ? ashwa_locate_template($template)
        : (ASHWA_ROOT . '/templates/' . $template . '.php');
    if (!is_file($tpl)) {
        http_response_code(500);
        echo 'Template missing: ' . e($template);
        return;
    }
    ob_start();
    require $tpl;
    $content = ob_get_clean();
    if ($ashwaShell) {
        $lay = ASHWA_ROOT . '/templates/layouts/' . $ashwaShell . '.php';
        if (is_file($lay)) {
            require $lay;
            return;
        }
    }
    echo $content;
}

function ashwa_default_marquee_items(): array
{
    return [
        'Free delivery on orders above ₹999',
        'Cash on delivery available',
        'Easy exchanges within 7 days',
        'Quality checked before packing',
        'Secure UPI and card payments',
        'New styles added every week',
    ];
}

function ashwa_defaults_storefront(): array
{
    return [
        'banners' => [],
        'interval' => 5,
        'bar' => ['on' => false, 'items' => []],
        'marquee' => ['on' => true, 'items' => []],
        'highlights' => [
            ['icon' => 'truck', 'title' => 'Fast delivery', 'sub' => 'Across India', 'on' => true],
            ['icon' => 'badge', 'title' => 'Quality checked', 'sub' => 'Before packing', 'on' => true],
            ['icon' => 'wallet', 'title' => 'Easy payments', 'sub' => 'UPI & COD', 'on' => true],
            ['icon' => 'sparkles', 'title' => 'Fresh styles', 'sub' => 'New arrivals', 'on' => true],
        ],
        'map' => ['on' => false, 'query' => '', 'zoom' => 15],
        'about' => ['images' => [], 'heading' => '', 'home' => true],
        'look' => 'sharp',
        'shipping' => [
            'cod' => 0, 'upi' => 0, 'freeAbove' => 0, 'minOrder' => 0, 'perItem' => true,
            'returns' => ['on' => false, 'days' => 7],
            'originState' => '07', 'zonesEnabled' => false, 'zones' => [],
        ],
        'closed' => ['on' => false, 'message' => 'We are temporarily closed for orders.'],
        'guestCheckout' => true,
        'reviews' => ashwa_defaults_review_settings(),
        'pixels' => ['meta' => '', 'ga' => ''],
        'favicon' => null,
        'share_image' => null,
        'wa' => ['on' => true, 'number' => ''],
        'popups' => [],
    ];
}

/** Turn a site path or media URL into an absolute https URL (required for WhatsApp / OG). */
function ashwa_absolute_url(?string $url): ?string
{
    $url = trim((string)$url);
    if ($url === '') {
        return null;
    }
    if (str_starts_with($url, 'http://') || str_starts_with($url, 'https://')) {
        return $url;
    }
    return rtrim(ashwa_base_url(), '/') . '/' . ltrim($url, '/');
}

/**
 * Best share / Open Graph image for any store.
 * Prefer dynamic branded card (banner + logo); custom share_image overrides.
 */
function ashwa_store_og_image(?array $store = null): ?string
{
    $store = $store ?? ashwa_store_settings();
    if (!function_exists('ashwa_og_card_url')) {
        require_once ASHWA_ROOT . '/includes/og-card.php';
    }
    try {
        return ashwa_og_card_url($store);
    } catch (Throwable) {
        // fall through to raw media
    }
    $sf = is_array($store['storefront'] ?? null) ? $store['storefront'] : [];
    foreach ((array)($sf['banners'] ?? []) as $b) {
        if (is_array($b) && !empty($b['key'])) {
            $abs = ashwa_absolute_url(ashwa_media_url((string)$b['key']));
            if ($abs) {
                return $abs;
            }
        }
    }
    return ashwa_absolute_url(ashwa_media_url((string)($store['logo'] ?? '')));
}

/** @return array{title:string,description:string,url:string,image:?string,site:string,og_title:string} */
function ashwa_store_seo(?array $store = null, ?string $pageTitle = null): array
{
    $store = $store ?? ashwa_store_settings();
    $name = trim((string)($store['name'] ?? 'Store')) ?: 'Store';
    $title = trim((string)($pageTitle ?? '')) ?: $name;
    $about = trim((string)($store['about'] ?? ''));
    $tagline = trim((string)($store['tagline'] ?? ''));
    // WhatsApp description: story first, then tagline.
    $desc = $about !== '' ? $about : ($tagline !== '' ? $tagline : ('Shop ' . $name . ' online — cash on delivery and easy returns.'));
    $desc = preg_replace('/\s+/', ' ', $desc) ?? $desc;
    if (mb_strlen($desc) > 200) {
        $desc = rtrim(mb_substr($desc, 0, 197)) . '…';
    }
    $path = trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'), '/');
    $basePath = trim((string)(parse_url(ashwa_base_url(), PHP_URL_PATH) ?: ''), '/');
    if ($basePath !== '' && ($path === $basePath || str_starts_with($path, $basePath . '/'))) {
        $path = ltrim(substr($path, strlen($basePath)), '/');
    }
    $isHome = ($path === '' || $path === 'home');
    $url = $isHome ? ashwa_url('') : ashwa_url($path);
    // Link preview title = brand name on home (matches WhatsApp card).
    $ogTitle = $isHome ? $name : $title;

    return [
        'title' => $title,
        'og_title' => $ogTitle,
        'description' => $desc,
        'url' => $url,
        'image' => ashwa_store_og_image($store),
        'site' => $name,
    ];
}

/** Product review policy (Settings → Reviews). Defaults match the old verified+pending gate. */
function ashwa_defaults_review_settings(): array
{
    return [
        'enabled' => true,
        'who' => 'verified', // anyone | customers | verified
        'autoApprove' => false,
        'autoApproveHighOnly' => false,
        'verifiedBadge' => true,
    ];
}

function ashwa_review_settings(?array $store = null): array
{
    $sf = $store['storefront'] ?? ashwa_store_settings()['storefront'] ?? [];
    $raw = is_array($sf['reviews'] ?? null) ? $sf['reviews'] : [];
    $d = ashwa_defaults_review_settings();
    $who = $raw['who'] ?? $d['who'];
    if (!in_array($who, ['anyone', 'customers', 'verified'], true)) {
        $who = $d['who'];
    }
    return [
        'enabled' => ($raw['enabled'] ?? true) !== false,
        'who' => $who,
        'autoApprove' => !empty($raw['autoApprove']),
        'autoApproveHighOnly' => !empty($raw['autoApproveHighOnly']),
        'verifiedBadge' => ($raw['verifiedBadge'] ?? true) !== false,
    ];
}

function ashwa_defaults_payments(): array
{
    return [
        'cod' => true,
        'upi' => ['on' => false, 'vpa' => '', 'qr_path' => null],
    ];
}

function ashwa_defaults_tax(): array
{
    return [
        'gstin' => '',
        'legalName' => '',
        'rate' => 0,
        'inclusive' => true,
        'hsn' => '',
        'invoicePrefix' => 'INV',
        'classes' => [],
    ];
}

function ashwa_defaults_pages(): array
{
    return [
        'privacy' => ['on' => true, 'content' => ''],
        'terms' => ['on' => true, 'content' => ''],
        'refund' => ['on' => true, 'content' => ''],
        'shipping' => ['on' => true, 'content' => ''],
    ];
}

function ashwa_defaults_contact(): array
{
    return [
        'phone' => '', 'whatsapp' => '', 'email' => '', 'address' => '',
        'instagram' => '', 'facebook' => '', 'youtube' => '', 'pinterest' => '', 'x' => '',
    ];
}

/** True when an option name is a colour axis (Colour / Color / Shade / Tone). */
function ashwa_is_colour_option(string $name): bool
{
    return (bool)preg_match('/colou?r|shade|tone/i', $name);
}

/**
 * Guess hex from a colour label. Supports exact names, embedded #RRGGBB,
 * and longest phrase match (Heather Grey, Forest Green, Chocolate…).
 */
function ashwa_colour_guess(string $value): ?string
{
    static $map = null;
    static $keys = null;
    if ($map === null) {
        $map = [
            'black' => '#111111', 'white' => '#ffffff', 'offwhite' => '#f4f1ea', 'off white' => '#f4f1ea',
            'ivory' => '#f6f1e1', 'cream' => '#f5ecd7', 'beige' => '#e8dcc4', 'red' => '#d32f2f',
            'maroon' => '#7f1d1d', 'wine' => '#722f37', 'burgundy' => '#6d1a2a', 'rust' => '#b7410e',
            'orange' => '#f97316', 'peach' => '#ffcba4', 'coral' => '#ff7f50', 'pink' => '#ec4899',
            'baby pink' => '#f8c8dc', 'blush' => '#f4c2c2', 'rani' => '#e0115f', 'magenta' => '#d0006f',
            'purple' => '#7c3aed', 'lavender' => '#c4b5fd', 'blue' => '#2563eb', 'sky blue' => '#7dd3fc',
            'navy' => '#1e2a5a', 'navy blue' => '#1e2a5a', 'teal' => '#0d9488', 'turquoise' => '#2dd4bf',
            'green' => '#16a34a', 'olive' => '#6b7d3a', 'olive green' => '#556b2f', 'sage' => '#9caf88',
            'mint' => '#a7f3d0', 'bottle green' => '#0b4d2c', 'forest green' => '#2d5a27', 'forest' => '#2d5a27',
            'army green' => '#4b5320', 'emerald' => '#047857', 'yellow' => '#facc15', 'mustard' => '#d4a017',
            'gold' => '#d4a017', 'silver' => '#c0c0c0', 'grey' => '#9ca3af', 'gray' => '#9ca3af',
            'light grey' => '#d1d5db', 'light gray' => '#d1d5db', 'dark grey' => '#4b5563', 'dark gray' => '#4b5563',
            'heather grey' => '#b7b7bd', 'heather gray' => '#b7b7bd', 'heather' => '#b7b7bd',
            'charcoal' => '#36454f', 'slate' => '#64748b', 'anthracite' => '#2f3437', 'graphite' => '#474a50',
            'ash' => '#b2beb5', 'stone' => '#8a857c', 'brown' => '#7c4a21', 'chocolate' => '#4e342e',
            'choclate' => '#4e342e', 'coffee' => '#4a3728', 'mocha' => '#6f4e37', 'mocca' => '#6f4e37',
            'espresso' => '#3c2415', 'tan' => '#d2b48c', 'khaki' => '#c3b091', 'camel' => '#c19a6b',
            'indigo' => '#4338ca', 'denim' => '#4a6fa5', 'rose' => '#f4c2c2',
        ];
        $keys = array_keys($map);
        usort($keys, static fn($a, $b) => strlen($b) <=> strlen($a));
    }
    $raw = trim($value);
    if ($raw === '') {
        return null;
    }
    if (preg_match('/#([0-9a-fA-F]{6})\b/', $raw, $m)) {
        return '#' . strtolower($m[1]);
    }
    $k = strtolower(trim(preg_replace('/\s+/', ' ', str_replace(['_', '-'], ' ', $raw))));
    if (isset($map[$k])) {
        return $map[$k];
    }
    foreach ($keys as $key) {
        if ($k === $key || str_contains($k, $key)) {
            return $map[$key];
        }
    }
    return null;
}

/**
 * Port of Vishnuit hexFor — swatches win, then guessed name, then neutral grey.
 *
 * @param array<string,string>|null $swatches
 */
function ashwa_colour_hex(string $value, ?array $swatches = null): string
{
    if (is_array($swatches) && isset($swatches[$value]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$swatches[$value])) {
        return strtolower((string)$swatches[$value]);
    }
    return ashwa_colour_guess($value) ?? '#9ca3af';
}

/**
 * Attach hex swatches onto Colour options (Excel import / library).
 * Priority: existing option swatch → Attributes library (manual codes) → name guess.
 *
 * @param list<array<string,mixed>> $options
 * @return list<array<string,mixed>>
 */
function ashwa_options_with_swatches(array $options): array
{
    $lib = ashwa_option('store_attributes', []);
    if (!is_array($lib)) {
        $lib = [];
    }
    foreach ($options as &$o) {
        if (!is_array($o) || !ashwa_is_colour_option((string)($o['name'] ?? ''))) {
            continue;
        }
        $vals = array_values(array_filter(array_map(static fn($v) => trim((string)$v), (array)($o['values'] ?? []))));
        if (!$vals) {
            continue;
        }
        $name = (string)($o['name'] ?? '');
        $libSw = [];
        foreach ($lib as $row) {
            if (!is_array($row)) {
                continue;
            }
            if (mb_strtolower((string)($row['name'] ?? '')) !== mb_strtolower($name)) {
                continue;
            }
            $libSw = is_array($row['swatches'] ?? null) ? $row['swatches'] : [];
            break;
        }
        $sw = is_array($o['swatches'] ?? null) ? $o['swatches'] : [];
        foreach ($vals as $v) {
            if (isset($sw[$v]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$sw[$v])) {
                continue;
            }
            // Match library swatch by exact or case-insensitive value key.
            $fromLib = null;
            if (isset($libSw[$v]) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$libSw[$v])) {
                $fromLib = strtolower((string)$libSw[$v]);
            } else {
                foreach ($libSw as $lk => $lh) {
                    if (mb_strtolower((string)$lk) === mb_strtolower($v) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$lh)) {
                        $fromLib = strtolower((string)$lh);
                        break;
                    }
                }
            }
            $hex = $fromLib ?? ashwa_colour_guess($v);
            if ($hex) {
                $sw[$v] = $hex;
            }
        }
        if ($sw) {
            $o['swatches'] = $sw;
        }
    }
    unset($o);
    return $options;
}

/** Port of Vishnuit isLight(hex) for colour swatch rings. */
function ashwa_colour_is_light(string $hex): bool
{
    $h = ltrim($hex, '#');
    if (strlen($h) === 3) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    if (strlen($h) !== 6 || !ctype_xdigit($h)) {
        return false;
    }
    $n = hexdec($h);
    return ((($n >> 16) * 299) + ((($n >> 8) & 255) * 587) + (($n & 255) * 114)) / 1000 > 200;
}

function ashwa_defaults_google_oauth(): array
{
    return [
        'enabled' => false,
        'client_id' => '',
        'client_secret' => '',
    ];
}

function ashwa_defaults_smtp(): array
{
    return [
        'enabled' => false,
        'host' => '',
        'port' => 587,
        'user' => '',
        'pass' => '',
        'from_email' => '',
        'from_name' => '',
        'encryption' => 'tls', // tls|ssl|none
    ];
}
