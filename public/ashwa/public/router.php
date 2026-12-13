<?php
declare(strict_types=1);

/**
 * Router for PHP built-in server:
 *   php -S 127.0.0.1:8080 -t public public/router.php
 */

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$file = __DIR__ . $uri;

if ($uri !== '/' && is_file($file)) {
    return false; // serve static
}

// Built-in server sets SCRIPT_NAME to the pretty URI for extensioned paths
// (e.g. /invoice/ORD.pdf → SCRIPT_NAME=/invoice/ORD.pdf). That breaks
// ashwa_base_url() dirname() and strips the real route. Normalize to index.php.
if (PHP_SAPI === 'cli-server') {
    $_SERVER['SCRIPT_NAME'] = '/index.php';
    if (!isset($_SERVER['PHP_SELF']) || !str_ends_with((string)$_SERVER['PHP_SELF'], '.php')) {
        $_SERVER['PHP_SELF'] = '/index.php' . ($uri === '/' ? '' : $uri);
    }
}

// Installer shortcut: /install → ../install/index.php
if ($uri === '/install' || str_starts_with($uri, '/install/')) {
    require dirname(__DIR__) . '/install/index.php';
    return true;
}

// Seller pages live under public/seller/
if (str_starts_with($uri, '/seller')) {
    $sellerPath = __DIR__ . $uri;
    if (is_dir($sellerPath)) {
        $sellerPath = rtrim($sellerPath, '/') . '/index.php';
    }
    if (!str_ends_with($sellerPath, '.php')) {
        $sellerPath .= '.php';
    }
    if (is_file($sellerPath)) {
        require $sellerPath;
        return true;
    }
}

require __DIR__ . '/index.php';
return true;
