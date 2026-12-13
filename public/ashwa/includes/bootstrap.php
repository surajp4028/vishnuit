<?php
declare(strict_types=1);

/**
 * Ashwa bootstrap — load config, DB, helpers.
 */

define('ASHWA_ROOT', dirname(__DIR__));
define('ASHWA_VERSION', '1.1.0');

$configFile = ASHWA_ROOT . '/config/ashwa-config.php';
$installed = is_file($configFile);

if ($installed) {
    require_once $configFile;
}

require_once ASHWA_ROOT . '/includes/helpers.php';
require_once ASHWA_ROOT . '/includes/og-card.php';
require_once ASHWA_ROOT . '/includes/icons.php';
require_once ASHWA_ROOT . '/includes/seller-ui.php';
require_once ASHWA_ROOT . '/includes/security.php';
require_once ASHWA_ROOT . '/includes/db.php';
require_once ASHWA_ROOT . '/includes/options.php';
require_once ASHWA_ROOT . '/includes/hooks.php';
require_once ASHWA_ROOT . '/includes/theme.php';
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
require_once ASHWA_ROOT . '/includes/products-xlsx.php';
require_once ASHWA_ROOT . '/includes/digital.php';
require_once ASHWA_ROOT . '/includes/updater.php';
require_once ASHWA_ROOT . '/includes/site-backup.php';
require_once ASHWA_ROOT . '/includes/fleet.php';
require_once ASHWA_ROOT . '/includes/site-health.php';

if (PHP_SAPI !== 'cli' && !defined('ASHWA_UPDATER')) {
    ashwa_send_security_headers();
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
    // Prefer the request host so 127.0.0.1 vs localhost never drops the session cookie mid-nav.
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    $scheme = $https ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host !== '') {
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        // Pretty URLs (e.g. /invoice/ORD.pdf under php -S) are not PHP entrypoints —
        // dirname() would wrongly become /invoice and break ashwa_request_path().
        if ($script === '' || !str_ends_with(strtolower($script), '.php')) {
            $script = '/index.php';
        }
        $dir = str_replace('\\', '/', dirname($script));
        if (str_ends_with($dir, '/seller') || str_ends_with($dir, '/install')) {
            $dir = dirname($dir);
        }
        // Behind the install folder's .htaccess the URL is /ashwa/shop while the script is /ashwa/public/index.php.
        if (str_ends_with($dir, '/public')) {
            $uriPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
            if ($uriPath !== $dir && !str_starts_with($uriPath, $dir . '/')) {
                $dir = dirname($dir);
            }
        }
        if ($dir === '/' || $dir === '\\' || $dir === '.') {
            $dir = '';
        }
        return rtrim($scheme . '://' . $host . $dir, '/');
    }
    if (defined('ASHWA_SITE_URL') && ASHWA_SITE_URL) {
        return rtrim(ASHWA_SITE_URL, '/');
    }
    return 'http://localhost';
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
