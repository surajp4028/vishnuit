<?php
declare(strict_types=1);

/**
 * Storefront/seller security headers. Sent early so a parent .htaccess
 * `Header setifempty Content-Security-Policy` (e.g. shared XAMPP htdocs)
 * cannot block Google Maps / fonts / fleet calls.
 * Payment plugins add their own hosts through ashwa_csp_sources.
 */
function ashwa_send_security_headers(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    header_remove('X-XSS-Protection');
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    $csp = [
        'default-src' => ["'self'"],
        'script-src' => ["'self'", "'unsafe-inline'", 'https://connect.facebook.net', 'https://www.googletagmanager.com', 'https://www.google-analytics.com'],
        'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com'],
        'font-src' => ["'self'", 'data:', 'https://fonts.gstatic.com'],
        'img-src' => ["'self'", 'data:', 'blob:', 'http:', 'https:'],
        'media-src' => ["'self'", 'blob:', 'http:', 'https:'],
        'connect-src' => ["'self'", 'https://vishnuit.co.in', 'https://*.vishnuit.co.in', 'https://www.google-analytics.com', 'https://www.facebook.com', 'https://nominatim.openstreetmap.org'],
        'frame-src' => ["'self'", 'https://www.google.com', 'https://maps.google.com', 'https://*.google.com', 'https://www.openstreetmap.org', 'https://*.openstreetmap.org', 'https://www.youtube.com', 'https://www.youtube-nocookie.com', 'https://player.vimeo.com'],
        'worker-src' => ["'self'", 'blob:'],
        'object-src' => ["'none'"],
        'base-uri' => ["'self'"],
        'frame-ancestors' => ["'self'"],
        'form-action' => ["'self'"],
    ];
    $filtered = function_exists('ashwa_apply_filters') ? ashwa_apply_filters('ashwa_csp_sources', $csp) : $csp;
    if (!is_array($filtered)) {
        $filtered = $csp;
    }
    $parts = [];
    foreach ($filtered as $key => $sources) {
        if (!is_string($key) || !is_array($sources) || $sources === []) {
            continue;
        }
        $parts[] = $key . ' ' . implode(' ', array_map('strval', $sources));
    }
    header('Content-Security-Policy: ' . implode('; ', $parts));
}

function ashwa_csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function ashwa_csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(ashwa_csrf_token()) . '">';
}

function ashwa_csrf_verify(?string $token = null): bool
{
    $token ??= $_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $sess = $_SESSION['_csrf'] ?? '';
    return is_string($token) && is_string($sess) && $sess !== '' && hash_equals($sess, $token);
}

function ashwa_require_csrf(): void
{
    if (!ashwa_csrf_verify()) {
        if (function_exists('ashwa_wants_json') && ashwa_wants_json()) {
            ashwa_json(['ok' => false, 'code' => 'csrf', 'error' => 'Session expired. Refresh the page and try again.'], 403);
        }
        http_response_code(403);
        exit('Invalid security token. Please go back and try again.');
    }
}

function ashwa_hash_password(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function ashwa_verify_password(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

/** Encrypt sensitive secrets at rest (gateway secrets, OAuth secret). */
function ashwa_encrypt(string $plain): string
{
    $key = defined('ASHWA_AUTH_KEY') ? ASHWA_AUTH_KEY : 'ashwa-dev-key-change-me';
    $keyBin = hash('sha256', $key, true);
    $iv = random_bytes(16);
    $cipher = openssl_encrypt($plain, 'AES-256-CBC', $keyBin, OPENSSL_RAW_DATA, $iv);
    if ($cipher === false) {
        return '';
    }
    return base64_encode($iv . $cipher);
}

function ashwa_decrypt(string $encoded): string
{
    if ($encoded === '') {
        return '';
    }
    $raw = base64_decode($encoded, true);
    if ($raw === false || strlen($raw) < 17) {
        return '';
    }
    $key = defined('ASHWA_AUTH_KEY') ? ASHWA_AUTH_KEY : 'ashwa-dev-key-change-me';
    $keyBin = hash('sha256', $key, true);
    $iv = substr($raw, 0, 16);
    $cipher = substr($raw, 16);
    $plain = openssl_decrypt($cipher, 'AES-256-CBC', $keyBin, OPENSSL_RAW_DATA, $iv);
    return $plain === false ? '' : $plain;
}
