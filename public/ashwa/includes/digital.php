<?php
declare(strict_types=1);

/**
 * Digital (downloadable) products — Woo-style:
 * - product_type = digital
 * - files in digital_files JSON: [{name,path,bytes?}]
 * - qty locked to 1; no shipping when cart is digital-only
 * - downloads unlock only when payment is settled (paid / verified)
 *   COD stays locked until the seller confirms payment — order stays in processing
 */

/** @return list<string> */
function ashwa_product_types(): array
{
    return ['simple', 'variable', 'affiliate', 'digital'];
}

function ashwa_is_digital_type(?string $type): bool
{
    return $type === 'digital';
}

/**
 * @param mixed $raw JSON string or array
 * @return list<array{name:string,path:string,bytes:?int}>
 */
function ashwa_digital_files_normalize(mixed $raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach (array_slice($raw, 0, 20) as $f) {
        if (!is_array($f)) {
            continue;
        }
        $path = ashwa_str((string)($f['path'] ?? ''), 255);
        if ($path === '' || str_contains($path, '..') || str_starts_with($path, '/')) {
            continue;
        }
        // Only allow under uploads relative keys (Y/m/file.ext)
        if (!preg_match('#^\d{4}/\d{2}/[A-Za-z0-9._-]+$#', $path)) {
            // also accept legacy media keys without strict month? keep strict for security
            if (!preg_match('#^[A-Za-z0-9._/-]+$#', $path) || str_contains($path, '..')) {
                continue;
            }
        }
        $name = ashwa_str((string)($f['name'] ?? basename($path)), 160) ?: basename($path);
        $bytes = isset($f['bytes']) && $f['bytes'] !== '' && $f['bytes'] !== null ? (int)$f['bytes'] : null;
        $out[] = ['name' => $name, 'path' => $path, 'bytes' => $bytes];
    }
    return $out;
}

function ashwa_digital_files_json(array $files): string
{
    $files = ashwa_digital_files_normalize($files);
    ashwa_protect_paid_media($files);
    return json_encode(array_values($files), JSON_UNESCAPED_UNICODE);
}

/** Record paid media outside the public tree before publishing its product. */
function ashwa_protect_paid_media(array $files): void
{
    foreach ($files as $file) {
        $path = (string)$file['path'];
        $media = ashwa_fetch('SELECT sizes FROM ' . ashwa_table('media') . ' WHERE path=? LIMIT 1', [$path]);
        $paths = [$path];
        foreach (json_decode((string)($media['sizes'] ?? ''), true) ?: [] as $size) {
            if (is_array($size) && isset($size['file'])) {
                $paths[] = (string)$size['file'];
            }
        }
        foreach ($paths as $rel) {
            if (!preg_match('#^[a-z0-9_-][a-z0-9._/-]*$#iD', $rel) || str_contains($rel, '..')
                || str_contains('/' . $rel, '/.') || str_contains($rel, '//') || str_ends_with($rel, '/')) {
                throw new RuntimeException('Unsupported paid media path.');
            }
            $marker = ASHWA_ROOT . '/storage/download-guards/' . $rel;
            $dir = dirname($marker);
            if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
                throw new RuntimeException('Cannot protect paid media.');
            }
            if (!is_file($marker) && !touch($marker)) {
                throw new RuntimeException('Cannot protect paid media.');
            }
        }
    }
}

/** Keep historical paid-order attachments protected when a product is edited or removed. */
function ashwa_index_paid_media(): void
{
    $mediaRoot = ASHWA_ROOT . '/storage/download-guards';
    if (!is_dir($mediaRoot) && !@mkdir($mediaRoot, 0700, true) && !is_dir($mediaRoot)) {
        throw new RuntimeException('Cannot initialize paid media protection.');
    }
    foreach (['products' => 'digital_files', 'orders' => 'items'] as $table => $column) {
        $last = 0;
        $name = ashwa_table($table);
        $filter = $table === 'orders' ? "items LIKE '%digital_files%'" : "product_type='digital'";
        do {
            $rows = ashwa_fetch_all("SELECT id, {$column} FROM {$name} WHERE id>? AND {$filter} ORDER BY id LIMIT 200", [$last]);
            foreach ($rows as $row) {
                $last = (int)$row['id'];
                if ($table === 'products') {
                    ashwa_protect_paid_media(ashwa_digital_files_normalize($row[$column]));
                } else {
                    foreach (json_decode((string)$row[$column], true) ?: [] as $line) {
                        ashwa_protect_paid_media(ashwa_digital_files_normalize($line['digital_files'] ?? []));
                    }
                }
            }
        } while (count($rows) === 200);
    }
    if (!touch($mediaRoot . '/.ready')) {
        throw new RuntimeException('Could not finish protecting paid media.');
    }
}

/** Absolute path on disk for a relative uploads key, or null if missing/unsafe. */
function ashwa_digital_file_abs(string $path): ?string
{
    $path = ltrim(str_replace('\\', '/', $path), '/');
    if ($path === '' || str_contains($path, '..')) {
        return null;
    }
    $full = ashwa_uploads_dir() . '/' . $path;
    $realUploads = realpath(ashwa_uploads_dir());
    $realFile = realpath($full);
    if (!$realUploads || !$realFile || !str_starts_with($realFile, $realUploads . DIRECTORY_SEPARATOR) || !is_file($realFile)) {
        return null;
    }
    return $realFile;
}

/** Cart / quote helpers */
function ashwa_cart_has_digital(array $lines): bool
{
    foreach ($lines as $l) {
        if (!empty($l['digital']) || ashwa_is_digital_type((string)($l['product_type'] ?? ''))) {
            return true;
        }
    }
    return false;
}

function ashwa_cart_is_digital_only(array $lines): bool
{
    if (!$lines) {
        return false;
    }
    foreach ($lines as $l) {
        $t = (string)($l['product_type'] ?? '');
        if (!ashwa_is_digital_type($t) && empty($l['digital'])) {
            return false;
        }
    }
    return true;
}

/**
 * Pay statuses that unlock downloads.
 * COD is NOT unlocked here — cash is still pending until seller marks paid/verified
 * (Woo-style: downloadable access after payment, not on “processing” COD place).
 */
function ashwa_digital_pay_unlocked(?string $payStatus): bool
{
    return in_array((string)$payStatus, ['paid', 'verified'], true);
}

/**
 * Snapshot digital file list onto a cart line for order JSON.
 * @param array<string,mixed> $prod
 * @return list<array{name:string,path:string,bytes:?int}>
 */
function ashwa_digital_files_for_product(array $prod): array
{
    if (!ashwa_is_digital_type((string)($prod['product_type'] ?? ''))) {
        return [];
    }
    return ashwa_digital_files_normalize($prod['digital_files'] ?? '[]');
}

/**
 * Build signed download URL (valid ~7 days by default).
 */
function ashwa_digital_download_url(string $orderNo, int $productId, int $fileIndex, int $ttl = 604800): string
{
    $exp = time() + max(3600, $ttl);
    $payload = $orderNo . '|' . $productId . '|' . $fileIndex . '|' . $exp;
    $key = (string)ASHWA_AUTH_KEY;
    $sig = hash_hmac('sha256', $payload, $key);
    $token = rtrim(strtr(base64_encode($orderNo . ':' . $productId . ':' . $fileIndex . ':' . $exp . ':' . $sig), '+/', '-_'), '=');
    return ashwa_url('download/' . rawurlencode($token));
}

/**
 * @return array{order_no:string,product_id:int,file_index:int,exp:int}|null
 */
function ashwa_digital_parse_token(string $token): ?array
{
    $pad = strlen($token) % 4;
    if ($pad) {
        $token .= str_repeat('=', 4 - $pad);
    }
    $raw = base64_decode(strtr($token, '-_', '+/'), true);
    if ($raw === false) {
        return null;
    }
    $parts = explode(':', $raw);
    if (count($parts) !== 5) {
        return null;
    }
    [$orderNo, $pid, $idx, $exp, $sig] = $parts;
    $orderNo = (string)$orderNo;
    $productId = (int)$pid;
    $fileIndex = (int)$idx;
    $exp = (int)$exp;
    if ($orderNo === '' || $productId < 1 || $fileIndex < 0 || $exp < 1) {
        return null;
    }
    if ($exp < time()) {
        return null;
    }
    $payload = $orderNo . '|' . $productId . '|' . $fileIndex . '|' . $exp;
    $key = (string)ASHWA_AUTH_KEY;
    $expect = hash_hmac('sha256', $payload, $key);
    if (!hash_equals($expect, (string)$sig)) {
        return null;
    }
    return [
        'order_no' => $orderNo,
        'product_id' => $productId,
        'file_index' => $fileIndex,
        'exp' => $exp,
    ];
}

/**
 * List downloadable files for an order (for UI). Empty if payment not unlocked.
 *
 * @param array<string,mixed> $order
 * @return list<array{name:string,url:string,product:string,bytes:?int}>
 */
function ashwa_order_downloads(array $order): array
{
    if (!ashwa_digital_pay_unlocked($order['pay_status'] ?? null)) {
        return [];
    }
    $items = json_decode((string)($order['items'] ?? '[]'), true);
    if (!is_array($items)) {
        return [];
    }
    $orderNo = (string)($order['order_no'] ?? '');
    $out = [];
    foreach ($items as $line) {
        if (!is_array($line)) {
            continue;
        }
        $pid = (int)($line['id'] ?? 0);
        $files = ashwa_digital_files_normalize($line['digital_files'] ?? []);
        if (!$files && ashwa_is_digital_type((string)($line['product_type'] ?? ''))) {
            // legacy lines without snapshot — try live product
            $prod = ashwa_fetch('SELECT digital_files, product_type, name FROM `' . ashwa_table('products') . '` WHERE id=?', [$pid]);
            if ($prod) {
                $files = ashwa_digital_files_for_product($prod);
            }
        }
        foreach ($files as $i => $f) {
            if (!ashwa_digital_file_abs($f['path'])) {
                continue;
            }
            $out[] = [
                'name' => $f['name'],
                'url' => ashwa_digital_download_url($orderNo, $pid, $i),
                'product' => (string)($line['name'] ?? 'Download'),
                'bytes' => $f['bytes'],
            ];
        }
    }
    return $out;
}

/**
 * Whether order still has digital lines waiting for payment unlock.
 */
function ashwa_order_has_pending_digital(array $order): bool
{
    if (ashwa_digital_pay_unlocked($order['pay_status'] ?? null)) {
        return false;
    }
    $items = json_decode((string)($order['items'] ?? '[]'), true);
    if (!is_array($items)) {
        return false;
    }
    foreach ($items as $line) {
        if (!is_array($line)) {
            continue;
        }
        if (ashwa_is_digital_type((string)($line['product_type'] ?? '')) || !empty($line['digital_files'])) {
            return true;
        }
    }
    return false;
}

/**
 * Serve a download after token + order payment checks. Never returns.
 */
function ashwa_digital_serve_download(string $token): never
{
    $parsed = ashwa_digital_parse_token($token);
    if (!$parsed) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'This download link is invalid or has expired.';
        exit;
    }
    $order = ashwa_fetch(
        'SELECT * FROM `' . ashwa_table('orders') . '` WHERE order_no=? LIMIT 1',
        [$parsed['order_no']]
    );
    if (!$order) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Order not found.';
        exit;
    }
    if (!ashwa_digital_pay_unlocked($order['pay_status'] ?? null)) {
        http_response_code(402);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Downloads unlock after payment is confirmed.';
        exit;
    }
    $status = (string)($order['status'] ?? '');
    if (in_array($status, ['cancelled', 'refunded'], true)) {
        http_response_code(410);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'This order is no longer available for download.';
        exit;
    }

    $items = json_decode((string)($order['items'] ?? '[]'), true) ?: [];
    $files = [];
    $productName = 'file';
    $ordered = false;
    foreach ($items as $line) {
        if (!is_array($line) || (int)($line['id'] ?? 0) !== $parsed['product_id']) {
            continue;
        }
        $ordered = true;
        $productName = (string)($line['name'] ?? 'file');
        $files = ashwa_digital_files_normalize($line['digital_files'] ?? []);
        break;
    }
    if (!$files && $ordered) {
        $prod = ashwa_fetch('SELECT * FROM `' . ashwa_table('products') . '` WHERE id=?', [$parsed['product_id']]);
        if ($prod) {
            $files = ashwa_digital_files_for_product($prod);
            $productName = (string)($prod['name'] ?? $productName);
        }
    }
    $file = $files[$parsed['file_index']] ?? null;
    if (!$file) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'File not found on this order.';
        exit;
    }
    $abs = ashwa_digital_file_abs($file['path']);
    if (!$abs) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'File missing on server.';
        exit;
    }

    $mime = 'application/octet-stream';
    if (function_exists('finfo_open')) {
        $fi = new finfo(FILEINFO_MIME_TYPE);
        $mime = $fi->file($abs) ?: $mime;
    }
    $downloadName = preg_replace('/[^\w.\- ()\[\]]+/u', '_', $file['name']) ?: 'download';
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . (string)filesize($abs));
    header('Content-Disposition: attachment; filename="' . $downloadName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($abs);
    exit;
}
