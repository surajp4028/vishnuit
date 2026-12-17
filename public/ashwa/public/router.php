<?php
declare(strict_types=1);

/**
 * Router for PHP built-in server:
 *   php -S 127.0.0.1:8080 -t public public/router.php
 */

$uri = rawurldecode(explode('?', (string)($_SERVER['REQUEST_URI'] ?? '/'), 2)[0]);
if (!str_starts_with($uri, '/') || str_contains($uri, '//') || preg_match('#(?:^|/)\.(?!well-known(?:/|$))#', $uri)) {
    http_response_code(403);
    return true;
}
if (str_contains($uri, '\\') || preg_match('#(?:^|/)\.{1,2}(?:/|$)|[\x00-\x1f\x7f]#', $uri)
    || preg_match('#^/uploads/.*\.(?:php[0-9]*|phtml|phar|cgi|pl|sh|py)(?:[./]|$)#i', $uri)) {
    http_response_code(403);
    return true;
}
$file = __DIR__ . $uri;

if (str_starts_with(strtolower($uri), '/uploads/')) {
    $guards = dirname(__DIR__) . '/storage/download-guards';
    if (!is_file($guards . '/.ready') || is_file($guards . '/' . substr($uri, 9))) {
        http_response_code(403);
        return true;
    }
}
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
if (preg_match('#^/seller(?:/[a-zA-Z0-9_-]+(?:\.php)?|/)?$#D', $uri)) {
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
