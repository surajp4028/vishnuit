<?php
declare(strict_types=1);

/**
 * Ashwa bootstrap — load config, DB, helpers.
 */

define('ASHWA_ROOT', dirname(__DIR__));
define('ASHWA_VERSION', '1.3.3');
// Theme the store falls back to when the active theme lacks a template (like WordPress's WP_DEFAULT_THEME).
// Core code never names a theme; it asks ashwa_theme_file() / ashwa_locate_template().
define('ASHWA_DEFAULT_THEME', 'roar');

$configFile = ASHWA_ROOT . '/config/ashwa-config.php';
$installed = is_file($configFile);

if ($installed) {
    require_once $configFile;
}

// Ed25519 public key Vishnuit signs catalog items and core releases with (ashwa_package_verified()).
// A shop's config may define its own key first to trust a different publisher.
if (!defined('ASHWA_PACKAGE_PUBLIC_KEY')) {
    define('ASHWA_PACKAGE_PUBLIC_KEY', '6AyFL7OxqDrsnyzjeB4/6jz7E/m0O8kYf9m2ymqicas=');
}

require_once ASHWA_ROOT . '/includes/helpers.php';
require_once ASHWA_ROOT . '/includes/og-card.php';
require_once ASHWA_ROOT . '/includes/icons.php';
require_once ASHWA_ROOT . '/includes/seller-ui.php';
require_once ASHWA_ROOT . '/includes/security.php';
require_once ASHWA_ROOT . '/includes/packages.php';
require_once ASHWA_ROOT . '/includes/db.php';
require_once ASHWA_ROOT . '/includes/options.php';
require_once ASHWA_ROOT . '/includes/hooks.php';
require_once ASHWA_ROOT . '/includes/theme.php';
require_once ASHWA_ROOT . '/includes/theme-settings.php';
require_once ASHWA_ROOT . '/includes/theme-template.php';
require_once ASHWA_ROOT . '/includes/theme-editor.php';
require_once ASHWA_ROOT . '/includes/plugins.php';
require_once ASHWA_ROOT . '/includes/marketplace.php';
require_once ASHWA_ROOT . '/includes/site-settings.php';
require_once ASHWA_ROOT . '/includes/auth.php';
require_once ASHWA_ROOT . '/includes/media.php';
require_once ASHWA_ROOT . '/includes/mailer.php';
require_once ASHWA_ROOT . '/includes/mail-templates.php';
require_once ASHWA_ROOT . '/includes/order-mail.php';
require_once ASHWA_ROOT . '/includes/welcome-mail.php';
require_once ASHWA_ROOT . '/includes/gst-tax.php';
require_once ASHWA_ROOT . '/includes/pricing.php';
require_once ASHWA_ROOT . '/includes/shipping-zones.php';
require_once ASHWA_ROOT . '/includes/coupons.php';
require_once ASHWA_ROOT . '/includes/demo-seed.php';
require_once ASHWA_ROOT . '/includes/migrate.php';
require_once ASHWA_ROOT . '/includes/payments.php';
require_once ASHWA_ROOT . '/includes/invoice-pdf.php';
require_once ASHWA_ROOT . '/includes/returns.php';
require_once ASHWA_ROOT . '/includes/order-status.php';
require_once ASHWA_ROOT . '/includes/public-track.php';
require_once ASHWA_ROOT . '/includes/wishlist.php';
require_once ASHWA_ROOT . '/includes/reviews.php';
require_once ASHWA_ROOT . '/includes/posts.php';
require_once ASHWA_ROOT . '/includes/comments.php';
require_once ASHWA_ROOT . '/includes/pages.php';
require_once ASHWA_ROOT . '/includes/page-builder.php';
require_once ASHWA_ROOT . '/includes/appearance.php';
require_once ASHWA_ROOT . '/includes/popups.php';
require_once ASHWA_ROOT . '/includes/products-meta.php';
require_once ASHWA_ROOT . '/includes/inventory.php';
require_once ASHWA_ROOT . '/includes/redirects.php';
require_once ASHWA_ROOT . '/includes/products-xlsx.php';
require_once ASHWA_ROOT . '/includes/digital.php';
require_once ASHWA_ROOT . '/includes/updater.php';
require_once ASHWA_ROOT . '/includes/site-backup.php';
require_once ASHWA_ROOT . '/includes/fleet.php';
require_once ASHWA_ROOT . '/includes/site-health.php';

if (PHP_SAPI !== 'cli' && !defined('ASHWA_UPDATER')) {
    ashwa_send_security_headers();
}

if (PHP_SAPI !== 'cli' && !defined('ASHWA_UPDATER') && function_exists('ashwa_update_autofinish')) {
    try {
        ashwa_update_autofinish();
    } catch (Throwable $e) {
        error_log('[ashwa update autofinish] ' . $e->getMessage());
    }
}
if (PHP_SAPI !== 'cli' && !defined('ASHWA_UPDATER') && ashwa_maintenance_active()) {
    ashwa_maintenance_page();
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Remember-me cookies last up to 30 days — server-side GC must not kill the session earlier.
    $sessLifetime = 60 * 60 * 24 * 30;
    ini_set('session.gc_maxlifetime', (string)$sessLifetime);
    ini_set('session.use_strict_mode', '1');
    session_name('ashwa_sess');
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    session_set_cookie_params([
        'lifetime' => $sessLifetime,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start([
        'cookie_lifetime' => $sessLifetime,
        'cookie_path' => '/',
        'cookie_secure' => $https,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'use_strict_mode' => true,
        'gc_maxlifetime' => $sessLifetime,
    ]);
    // Shorten cookie on each response when the user opted out of remember-me.
    if (!empty($_SESSION['user_id']) && empty($_SESSION['remember'])) {
        $day = 60 * 60 * 24;
        setcookie(session_name(), session_id(), [
            'expires' => time() + $day,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}

if (ashwa_is_installed()) {
    ashwa_ensure_schema();
    ashwa_maybe_migrate_after_manual_upload();
    ashwa_site_apply_timezone();
    ashwa_theme_boot();
    ashwa_plugins_boot();
}

function ashwa_is_installed(): bool
{
    return defined('ASHWA_DB_HOST') && defined('ASHWA_TABLE_PREFIX');
}

function ashwa_base_url(): string
{
    $requestHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
    $loopback = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/^(?:localhost|127\.0\.0\.1|\[::1\])(?::[0-9]{1,5})?$/D', $requestHost);
    if ($loopback) {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '/index.php');
        $dir = dirname($script);
        $dir = preg_replace('#/(?:seller|install)$#', '', $dir);
        $uri = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        if (str_ends_with($dir, '/public') && !str_starts_with($uri, $dir . '/')) {
            $dir = dirname($dir);
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        return ($https ? 'https://' : 'http://') . $requestHost . ($dir === '.' ? '' : rtrim($dir, '/'));
    }
    if (defined('ASHWA_SITE_URL') && ASHWA_SITE_URL) {
        return rtrim(ASHWA_SITE_URL, '/');
    }
    $dir = dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/index.php'));
    $dir = preg_replace('#/(?:public/)?(?:seller|install)$|/public$#', '', $dir);
    return 'http://localhost' . ($dir === '.' ? '' : rtrim((string)$dir, '/'));
}

/** Request path relative to the store root: "shop/x" for /ashwa/shop/x. */
function ashwa_request_path(): string
{
    $path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
    $prefix = trim((string)(parse_url(ashwa_base_url(), PHP_URL_PATH) ?: ''), '/');
    if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix . '/'))) {
        $path = ltrim(substr($path, strlen($prefix)), '/');
    }
    return $path;
}

/** The installer sits beside public/, so a …/public base still points at …/install. */
function ashwa_install_url(): string
{
    $base = ashwa_base_url();
    return (str_ends_with($base, '/public') ? substr($base, 0, -7) : $base) . '/install/';
}

function ashwa_url(string $path = ''): string
{
    $base = ashwa_base_url();
    $path = ltrim($path, '/');
    return $path === '' ? $base . '/' : $base . '/' . $path;
}

/**
 * Root-relative web path (no scheme/host) so CSS/JS load on any host
 * (127.0.0.1 vs localhost vs Hostinger domain) without breaking.
 */
function ashwa_web_path(string $path = ''): string
{
    $base = ashwa_base_url();
    $prefix = parse_url($base, PHP_URL_PATH) ?: '';
    $prefix = rtrim((string)$prefix, '/');
    $path = ltrim($path, '/');
    if ($path === '') {
        return $prefix === '' ? '/' : $prefix . '/';
    }
    return ($prefix === '' ? '' : $prefix) . '/' . $path;
}

/**
 * Seller-entered link (banner, popup) → safe href. "/shop" means the store's shop page, so it gets
 * the install folder in front (localhost/ashwa/shop, not localhost/shop). http(s) and #anchors pass
 * through; anything else (javascript:, //host, backslashes) becomes ''.
 */
function ashwa_store_href(string $link): string
{
    $link = trim($link);
    if ($link === '' || str_contains($link, '\\') || preg_match('/[\x00-\x20]/', $link)) {
        return '';
    }
    if (preg_match('#^https?://[^/]#i', $link) || str_starts_with($link, '#')) {
        return $link;
    }
    if (!str_starts_with($link, '/') || str_starts_with($link, '//')) {
        return '';
    }
    $prefix = rtrim(ashwa_web_path(''), '/');
    if ($prefix !== '' && ($link === $prefix || str_starts_with($link, $prefix . '/'))) {
        return $link; // already includes the install folder
    }
    return ashwa_web_path($link);
}

function ashwa_asset(string $path): string
{
    $rel = 'assets/' . ltrim($path, '/');
    $file = ASHWA_ROOT . '/public/' . $rel;
    $url = ashwa_web_path($rel);
    if (is_file($file)) {
        $url .= (str_contains($url, '?') ? '&' : '?') . 'v=' . filemtime($file);
    }
    return $url;
}

function ashwa_upload_url(string $rel): string
{
    return ashwa_web_path('uploads/' . ltrim($rel, '/'));
}
