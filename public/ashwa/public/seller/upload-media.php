<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

if ($method === 'POST') {
    $token = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!ashwa_csrf_verify(is_string($token) ? $token : null)) {
        ashwa_json(['ok' => false, 'error' => 'Invalid CSRF'], 403);
    }
    $file = $_FILES['file'] ?? null;
    if (!is_array($file)) {
        ashwa_json(['ok' => false, 'error' => 'Choose an image.'], 422);
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        ashwa_json(['ok' => false, 'error' => 'Upload failed.'], 422);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string)$file['tmp_name']) ?: '';
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
    if (!isset($allowed[$mime]) || !ashwa_image_fits_budget($file['tmp_name'])) {
        ashwa_json(['ok' => false, 'error' => 'Only JPG, PNG, WEBP or GIF images are allowed.'], 422);
    }
    if ((int)($file['size'] ?? 0) > 8 * 1024 * 1024) {
        ashwa_json(['ok' => false, 'error' => 'Image must be under 8 MB.'], 422);
    }
    $dir = ashwa_uploads_dir() . '/builder';
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        ashwa_json(['ok' => false, 'error' => 'Could not create the upload folder.'], 500);
    }
    $rel = 'builder/' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
    $dest = ashwa_uploads_dir() . '/' . $rel;
    if (!move_uploaded_file((string)$file['tmp_name'], $dest)) {
        ashwa_json(['ok' => false, 'error' => 'Could not save the image.'], 500);
    }
    $size = @getimagesize($dest);
    $width = is_array($size) ? (int)($size[0] ?? 0) : null;
    $height = is_array($size) ? (int)($size[1] ?? 0) : null;
    try {
        ashwa_exec(
            'INSERT INTO `' . ashwa_table('media') . '` (path, name, mime, bytes, width, height, kind, sizes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$rel, ashwa_str((string)($file['name'] ?? 'image'), 190), $mime, (int)$file['size'], $width, $height, 'banner', null]
        );
    } catch (Throwable) {
        // The file is already on disk. The library list still finds it.
    }
    ashwa_json([
        'ok' => true,
        'url' => ashwa_upload_url($rel),
        'path' => $rel,
    ]);
}

$items = [];
try {
    foreach (ashwa_media_list(null, 80) as $item) {
        $mime = (string)($item['mime'] ?? '');
        $path = (string)($item['path'] ?? '');
        if ($mime !== '' && !str_starts_with($mime, 'image/') && !preg_match('/\.(jpe?g|png|gif|webp)$/i', $path)) {
            continue;
        }
        $items[] = [
            'url' => (string)($item['url'] ?? ''),
            'thumb' => (string)($item['thumb'] ?? $item['url'] ?? ''),
            'name' => (string)($item['name'] ?? ''),
        ];
    }
} catch (Throwable) {
    $items = [];
}

ashwa_json(['ok' => true, 'items' => $items]);
