<?php
declare(strict_types=1);

function ashwa_uploads_dir(): string
{
    $dir = ASHWA_ROOT . '/public/uploads';
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    return $dir;
}

/** @return array{0:int,1:int,2:int,3:int,4:int,5:int} dest w/h, source x/y/w/h */
function ashwa_media_fit_box(int $srcW, int $srcH, int $maxW, int $maxH, bool $crop): array
{
    $maxW = max(1, $maxW);
    $maxH = max(1, $maxH);
    $srcW = max(1, $srcW);
    $srcH = max(1, $srcH);
    if ($crop) {
        if ($srcW < $maxW || $srcH < $maxH) {
            return [0, 0, 0, 0, 0, 0];
        }
        $scale = max($maxW / $srcW, $maxH / $srcH);
        $cw = (int)round($maxW / $scale);
        $ch = (int)round($maxH / $scale);
        $sx = (int)max(0, ($srcW - $cw) / 2);
        $sy = (int)max(0, ($srcH - $ch) / 2);
        return [$maxW, $maxH, $sx, $sy, min($srcW, $cw), min($srcH, $ch)];
    }
    $scale = min($maxW / $srcW, $maxH / $srcH, 1);
    if ($scale >= 0.999) {
        return [0, 0, 0, 0, 0, 0];
    }
    return [max(1, (int)round($srcW * $scale)), max(1, (int)round($srcH * $scale)), 0, 0, $srcW, $srcH];
}

function ashwa_media_is_derived(string $rel): bool
{
    return (bool)preg_match('/-(thumbnail|medium|large)\.(jpe?g|png|webp|gif)$/i', $rel);
}

/** @param array<string,mixed> $row */
function ashwa_media_unlink_sizes(array $row): void
{
    $raw = $row['sizes'] ?? '';
    $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
    if (!is_array($decoded)) {
        return;
    }
    $root = ashwa_uploads_dir();
    foreach ($decoded as $size) {
        $file = is_array($size) ? (string)($size['file'] ?? '') : '';
        if ($file === '' || str_contains($file, '..') || !ashwa_media_is_derived($file)) {
            continue;
        }
        $full = $root . '/' . ltrim($file, '/');
        if (is_file($full)) {
            @unlink($full);
        }
    }
}

/** Write thumbnail, medium, and large next to the original. Returns JSON or null. */
function ashwa_image_fits_budget(string $file): bool
{
    $size = @getimagesize($file);
    return is_array($size) && $size[0] > 0 && $size[1] > 0
        && $size[0] <= 8192 && $size[1] <= 8192 && $size[0] * $size[1] <= 12000000;
}

function ashwa_media_write_sizes(string $full, string $rel, string $mime): ?string
{
    if (!function_exists('imagecreatetruecolor') || !is_file($full) || ashwa_media_is_derived($rel) || !ashwa_image_fits_budget($full)) {
        return null;
    }
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($full),
        'image/png' => @imagecreatefrompng($full),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($full) : false,
        'image/gif' => @imagecreatefromgif($full),
        default => false,
    };
    if (!$src) {
        return null;
    }
    $srcW = imagesx($src);
    $srcH = imagesy($src);
    $settings = function_exists('ashwa_site_settings') ? ashwa_site_settings() : [];
    $specs = [
        'thumbnail' => [(int)($settings['thumb_w'] ?? 150), (int)($settings['thumb_h'] ?? 150), true],
        'medium' => [(int)($settings['medium_w'] ?? 300), (int)($settings['medium_h'] ?? 300), false],
        'large' => [(int)($settings['large_w'] ?? 1024), (int)($settings['large_h'] ?? 1024), false],
    ];
    $dir = dirname($full);
    $base = pathinfo($full, PATHINFO_FILENAME);
    $ext = strtolower(pathinfo($full, PATHINFO_EXTENSION) ?: 'jpg');
    if ($ext === 'jpeg') {
        $ext = 'jpg';
    }
    $relDir = str_replace('\\', '/', dirname($rel));
    $relDir = ($relDir === '.' || $relDir === '') ? '' : $relDir . '/';
    $alpha = in_array($mime, ['image/png', 'image/webp', 'image/gif'], true);
    $out = [];
    foreach ($specs as $name => [$maxW, $maxH, $crop]) {
        [$nw, $nh, $sx, $sy, $sw, $sh] = ashwa_media_fit_box($srcW, $srcH, $maxW, $maxH, $crop);
        if ($nw < 1 || $nh < 1 || $sw < 1 || $sh < 1) {
            continue;
        }
        $im = imagecreatetruecolor($nw, $nh);
        if ($alpha) {
            imagealphablending($im, false);
            imagesavealpha($im, true);
            $clear = imagecolorallocatealpha($im, 0, 0, 0, 127);
            imagefilledrectangle($im, 0, 0, $nw, $nh, $clear);
        }
        imagecopyresampled($im, $src, 0, 0, $sx, $sy, $nw, $nh, $sw, $sh);
        $fileName = $base . '-' . $name . '.' . $ext;
        $dest = $dir . '/' . $fileName;
        $saved = match ($mime) {
            'image/jpeg' => imagejpeg($im, $dest, 82),
            'image/png' => imagepng($im, $dest, 6),
            'image/webp' => function_exists('imagewebp') ? imagewebp($im, $dest, 82) : false,
            'image/gif' => imagegif($im, $dest),
            default => false,
        };
        imagedestroy($im);
        if ($saved) {
            $out[$name] = ['file' => $relDir . $fileName, 'width' => $nw, 'height' => $nh];
        }
    }
    imagedestroy($src);
    return $out === [] ? null : json_encode($out, JSON_UNESCAPED_SLASHES);
}

/** @param array<string,mixed> $row */
function ashwa_media_thumb_url(array $row): string
{
    $path = (string)($row['path'] ?? '');
    $raw = $row['sizes'] ?? '';
    $decoded = is_string($raw) ? json_decode($raw, true) : null;
    $file = is_array($decoded) ? (string)($decoded['thumbnail']['file'] ?? '') : '';
    if ($file !== '' && !str_contains($file, '..')) {
        return ashwa_upload_url($file);
    }
    return ashwa_upload_url($path);
}

/** Create missing sizes for images already in the library. */
function ashwa_media_build_missing_sizes(int $limit = 30): int
{
    $t = ashwa_table('media');
    $limit = max(1, min(60, $limit));
    try {
        $rows = ashwa_fetch_all(
            "SELECT * FROM `{$t}` WHERE (sizes IS NULL OR sizes='') AND mime LIKE 'image/%' ORDER BY id DESC LIMIT {$limit}"
        );
    } catch (Throwable) {
        return 0;
    }
    $n = 0;
    foreach ($rows as $row) {
        $rel = (string)($row['path'] ?? '');
        if ($rel === '' || str_contains($rel, '..') || ashwa_media_is_derived($rel)) {
            continue;
        }
        $full = ashwa_uploads_dir() . '/' . ltrim($rel, '/');
        $json = ashwa_media_write_sizes($full, $rel, (string)($row['mime'] ?? ''));
        ashwa_exec("UPDATE `{$t}` SET sizes=? WHERE id=?", [$json ?? '{}', (int)$row['id']]);
        if ($json) {
            $n++;
        }
    }
    return $n;
}

/**
 * Validate and store an uploaded image, video, or document.
 * Images: JPG/PNG/WEBP/GIF up to 8 MB.
 * Videos (kind=video): MP4/WebM/MOV up to 50 MB — matches Vishnuit ProductEditor.
 * Documents (kind=document): PDF/DOC/DOCX/TXT/ZIP up to 20 MB.
 */
function ashwa_handle_upload(array $file, string $kind = 'product'): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';
    $allowedImg = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    $allowedVid = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];
    $allowedDoc = [
        'application/pdf' => 'pdf',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'text/plain' => 'txt',
        'application/zip' => 'zip',
        'application/x-zip-compressed' => 'zip',
    ];

    // Auto-detect when kind is "auto" or empty-ish for gallery uploads.
    $kind = ashwa_str($kind !== '' ? $kind : 'product', 20);
    if ($kind === 'auto') {
        if (isset($allowedVid[$mime])) {
            $kind = 'video';
        } elseif (isset($allowedDoc[$mime])) {
            $kind = 'document';
        } else {
            $kind = 'product';
        }
    }

    if (($kind === 'avatar' && !isset($allowedImg[$mime])) || (isset($allowedImg[$mime]) && !ashwa_image_fits_budget($file['tmp_name']))) {
        return ['ok' => false, 'error' => 'Choose an image under 12 megapixels and 8192 pixels per side.'];
    }
    $isVideo = ($kind === 'video') || isset($allowedVid[$mime]);
    $isDoc = ($kind === 'document') || (!$isVideo && isset($allowedDoc[$mime]));
    if ($isVideo) {
        $kind = 'video';
    } elseif ($isDoc) {
        $kind = 'document';
    }

    $max = $isVideo ? 50 * 1024 * 1024 : ($isDoc ? 20 * 1024 * 1024 : 8 * 1024 * 1024);
    if (($file['size'] ?? 0) > $max) {
        return ['ok' => false, 'error' => $isVideo
            ? 'Video must be under 50 MB.'
            : ($isDoc ? 'Document must be under 20 MB.' : 'File too large (max 8MB).')];
    }

    $allowed = $isVideo ? $allowedVid : ($isDoc ? $allowedDoc : $allowedImg);
    if (!isset($allowed[$mime])) {
        return ['ok' => false, 'error' => $isVideo
            ? 'Only MP4, WebM or MOV video is allowed.'
            : ($isDoc
                ? 'Only PDF, DOC, DOCX, TXT or ZIP documents are allowed.'
                : 'Only JPG, PNG, WEBP or GIF images are allowed.')];
    }
    $ext = $allowed[$mime];
    $yearMonth = !function_exists('ashwa_site_settings') || !empty(ashwa_site_settings()['uploads_yearmonth']);
    $ym = $yearMonth ? date('Y/m') : '';
    $destDir = $yearMonth ? (ashwa_uploads_dir() . '/' . $ym) : ashwa_uploads_dir();
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    $rel = $yearMonth ? ($ym . '/' . $name) : $name;
    $full = ashwa_uploads_dir() . '/' . $rel;
    if (!move_uploaded_file($file['tmp_name'], $full)) {
        return ['ok' => false, 'error' => 'Could not save file.'];
    }
    $w = $h = null;
    if (!$isVideo && !$isDoc) {
        $size = @getimagesize($full);
        if (is_array($size)) {
            $w = $size[0] ?? null;
            $h = $size[1] ?? null;
        }
    }
    $t = ashwa_table('media');
    $sizesJson = (!$isVideo && !$isDoc) ? ashwa_media_write_sizes($full, $rel, $mime) : null;
    ashwa_exec(
        "INSERT INTO `{$t}` (path, name, mime, bytes, width, height, kind, sizes) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
        [$rel, ashwa_str($file['name'] ?? $name, 190), $mime, (int)$file['size'], $w, $h, ashwa_str($kind, 20), $sizesJson]
    );
    return [
        'ok' => true,
        'path' => $rel,
        'url' => ashwa_upload_url($rel),
        'id' => (int)ashwa_insert_id(),
        'kind' => $kind,
        'mime' => $mime,
    ];
}

/** Human file size. */
function ashwa_format_bytes(?int $bytes): string
{
    $n = max(0, (int)$bytes);
    if ($n < 1024) {
        return $n . ' B';
    }
    if ($n < 1024 * 1024) {
        return round($n / 1024, 1) . ' KB';
    }
    return round($n / (1024 * 1024), 1) . ' MB';
}

/** Lowercase extension from path/name. */
function ashwa_media_ext(string $path): string
{
    $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION) ?: '');
    return $ext === 'jpeg' ? 'jpg' : $ext;
}

/**
 * Gallery bucket for filters: image | video | document | other
 *
 * @param array{mime?:string,kind?:string,path?:string,name?:string} $row
 */
function ashwa_media_bucket(array $row): string
{
    $mime = strtolower((string)($row['mime'] ?? ''));
    $kind = strtolower((string)($row['kind'] ?? ''));
    $ext = ashwa_media_ext((string)($row['path'] ?? $row['name'] ?? ''));
    if ($kind === 'video' || str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'webm', 'mov'], true)) {
        return 'video';
    }
    if ($kind === 'document' || str_starts_with($mime, 'application/') || str_starts_with($mime, 'text/') || in_array($ext, ['pdf', 'doc', 'docx', 'txt', 'zip'], true)) {
        if (str_starts_with($mime, 'image/')) {
            return 'image';
        }
        return 'document';
    }
    if (str_starts_with($mime, 'image/') || in_array($ext, ['jpg', 'png', 'webp', 'gif'], true)) {
        return 'image';
    }
    return 'other';
}

/** Delete a media row and its file from disk when safe. */
function ashwa_media_delete(int $id): array
{
    $t = ashwa_table('media');
    $row = ashwa_fetch("SELECT * FROM `{$t}` WHERE id=?", [$id]);
    if (!$row) {
        return ['ok' => false, 'error' => 'File not found.'];
    }
    $path = (string)$row['path'];
    ashwa_media_unlink_sizes($row);
    ashwa_exec("DELETE FROM `{$t}` WHERE id=?", [$id]);
    if ($path !== '' && !str_contains($path, '..')) {
        $full = ashwa_uploads_dir() . '/' . ltrim($path, '/');
        if (is_file($full)) {
            @unlink($full);
        }
    }
    return ['ok' => true];
}

/**
 * Replace an existing image file in-place (same path) after premium edit.
 * Keeps product/logo/banner references working. Images only.
 *
 * @param array{error?:int,tmp_name?:string,size?:int,name?:string,type?:string} $file
 * @return array{ok:bool,error?:string,path?:string,url?:string,id?:int,width?:?int,height?:?int,bytes?:int}
 */
function ashwa_media_replace(int $id, array $file): array
{
    $t = ashwa_table('media');
    $row = ashwa_fetch("SELECT * FROM `{$t}` WHERE id=?", [$id]);
    if (!$row) {
        return ['ok' => false, 'error' => 'File not found.'];
    }
    $bucket = ashwa_media_bucket($row);
    if ($bucket !== 'image') {
        return ['ok' => false, 'error' => 'Only images can be edited.'];
    }
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed.'];
    }
    if (($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'File too large (max 8MB).'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file((string)$file['tmp_name']) ?: '';
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($allowed[$mime]) || !ashwa_image_fits_budget($file['tmp_name'])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG, WEBP or GIF images are allowed.'];
    }
    $path = (string)$row['path'];
    if ($path === '' || str_contains($path, '..')) {
        return ['ok' => false, 'error' => 'Invalid media path.'];
    }
    $full = ashwa_uploads_dir() . '/' . ltrim($path, '/');
    $dir = dirname($full);
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
    // Keep the same relative path so product/banner/logo refs stay valid.
    if (!move_uploaded_file((string)$file['tmp_name'], $full)) {
        // Some PHP setups treat blob uploads oddly — fall back to copy.
        if (!@copy((string)$file['tmp_name'], $full)) {
            return ['ok' => false, 'error' => 'Could not save file.'];
        }
        @unlink((string)$file['tmp_name']);
    }
    $w = $h = null;
    $size = @getimagesize($full);
    if (is_array($size)) {
        $w = $size[0] ?? null;
        $h = $size[1] ?? null;
    }
    $bytes = (int)@filesize($full);
    ashwa_media_unlink_sizes($row);
    $sizesJson = ashwa_media_write_sizes($full, $path, $mime);
    ashwa_exec(
        "UPDATE `{$t}` SET mime=?, bytes=?, width=?, height=?, sizes=? WHERE id=?",
        [$mime, $bytes, $w, $h, $sizesJson, $id]
    );
    return [
        'ok' => true,
        'id' => $id,
        'path' => $path,
        'url' => ashwa_upload_url($path) . '?v=' . time(),
        'width' => $w,
        'height' => $h,
        'bytes' => $bytes,
        'mime' => $mime,
    ];
}

/**
 * Index files already on disk under public/uploads/ into the media table.
 * Fixes empty Media library after demo seed / manual copy when files exist but rows don't.
 *
 * @return int number of newly indexed files
 */
function ashwa_media_sync_uploads(): int
{
    $root = ashwa_uploads_dir();
    if (!is_dir($root)) {
        return 0;
    }
    $t = ashwa_table('media');
    $added = 0;
    $imgExt = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
    $vidExt = ['mp4', 'webm', 'mov'];
    $docExt = ['pdf', 'doc', 'docx', 'txt', 'zip'];
    $mimeMap = [
        'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
        'mp4' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime',
        'pdf' => 'application/pdf', 'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'txt' => 'text/plain', 'zip' => 'application/zip',
    ];

    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file instanceof SplFileInfo || !$file->isFile()) {
            continue;
        }
        $full = $file->getPathname();
        $rel = ltrim(str_replace('\\', '/', substr($full, strlen($root))), '/');
        if ($rel === '' || str_contains($rel, '..') || str_starts_with($rel, 'reviews/') || ashwa_media_is_derived($rel)) {
            continue;
        }
        $ext = strtolower($file->getExtension());
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }
        if (!isset($mimeMap[$ext])) {
            continue;
        }
        if (ashwa_fetch("SELECT id FROM `{$t}` WHERE path=?", [$rel])) {
            continue;
        }
        $mime = $mimeMap[$ext];
        $kind = 'product';
        $base = strtolower(basename($rel));
        if (in_array($ext, $vidExt, true)) {
            $kind = 'video';
        } elseif (in_array($ext, $docExt, true)) {
            $kind = 'document';
        } elseif (str_contains($base, 'banner')) {
            $kind = 'banner';
        } elseif (str_contains($base, 'logo')) {
            $kind = 'logo';
        } elseif (str_contains($base, 'qr')) {
            $kind = 'qr';
        } elseif (str_contains($base, 'about')) {
            $kind = 'banner';
        }
        $w = $h = null;
        if (in_array($ext, $imgExt, true)) {
            $size = @getimagesize($full);
            if (is_array($size)) {
                $w = $size[0] ?? null;
                $h = $size[1] ?? null;
            }
        }
        ashwa_exec(
            "INSERT INTO `{$t}` (path, name, mime, bytes, width, height, kind) VALUES (?,?,?,?,?,?,?)",
            [$rel, basename($rel), $mime, (int)$file->getSize(), $w, $h, $kind]
        );
        $added++;
    }
    return $added;
}

/**
 * List media for the seller library / pickers.
 * Image-like kinds (product/banner/logo/qr/other) share one pool so demo photos appear everywhere.
 *
 * @return list<array{key:string,path:string,url:string,kind:string,mime:string,width:mixed,height:mixed,bytes:mixed,name:string}>
 */
function ashwa_media_list(?string $kind = null, int $limit = 300): array
{
    ashwa_media_sync_uploads();
    $t = ashwa_table('media');
    $kind = ashwa_str((string)$kind, 20);
    $limit = max(1, min(500, $limit));
    $sql = "SELECT id, path, name, mime, bytes, width, height, kind, sizes FROM `{$t}`";
    $args = [];
    $imageKinds = ['product', 'banner', 'logo', 'qr', 'other', ''];

    if ($kind === 'video') {
        $sql .= " WHERE kind='video' OR mime LIKE 'video/%'";
    } elseif ($kind === 'document') {
        $sql .= " WHERE kind='document' OR mime LIKE 'application/%' OR mime LIKE 'text/%'";
    } elseif ($kind === 'banner-media') {
        $sql .= " WHERE kind='video' OR mime LIKE 'video/%' OR ((mime LIKE 'image/%' OR kind IN ('product','banner','logo','qr','other')) AND kind <> 'video' AND kind <> 'document')";
    } elseif (in_array($kind, $imageKinds, true)) {
        // Any image for logo/banner/product pickers — don't hide demo product photos.
        $sql .= " WHERE (mime LIKE 'image/%' OR kind IN ('product','banner','logo','qr','other')) AND kind <> 'video' AND kind <> 'document'";
    } elseif ($kind !== '') {
        $sql .= ' WHERE kind=?';
        $args[] = $kind;
    }
    $sql .= " ORDER BY id DESC LIMIT {$limit}";
    $rows = ashwa_fetch_all($sql, $args);
    return array_map(static function (array $m): array {
        return [
            'id' => (int)$m['id'],
            'key' => $m['path'],
            'path' => $m['path'],
            'name' => $m['name'],
            'url' => ashwa_upload_url($m['path']),
            'thumb' => ashwa_media_thumb_url($m),
            'kind' => $m['kind'],
            'mime' => $m['mime'],
            'bytes' => $m['bytes'],
            'width' => $m['width'],
            'height' => $m['height'],
        ];
    }, $rows);
}

/** Accept an uploaded media path or an http(s) image/video link for a home banner. */
function ashwa_banner_key_ok(string $key): bool
{
    if ($key === '' || strlen($key) > 800) {
        return false;
    }
    if (preg_match('#^https?://#i', $key)) {
        $parts = parse_url($key);
        return is_array($parts)
            && in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            && !empty($parts['host'])
            && !preg_match('/[\s<>"\']/', $key);
    }
    if (str_contains($key, '..') || str_contains($key, '\\') || str_starts_with($key, '/') || str_contains($key, ':')) {
        return false;
    }
    return (bool)preg_match('#^[A-Za-z0-9._/-]+$#', $key);
}

/** image or video, from the saved flag and the address. */
function ashwa_banner_media(string $key, string $declared = ''): string
{
    $hay = strtolower($key);
    if (preg_match('/\.(mp4|webm|mov|m4v|ogv)(\?|#|$)/', $hay)) {
        return 'video';
    }
    if (preg_match('#(youtube\.com|youtu\.be|youtube-nocookie\.com|vimeo\.com)#', $hay)) {
        return 'video';
    }
    if (str_contains($hay, '/video/')) {
        return 'video';
    }
    return $declared === 'video' ? 'video' : 'image';
}

/** Muted autoplay embed for a YouTube or Vimeo banner link. */
function ashwa_banner_embed_src(string $url): ?string
{
    if (preg_match('~(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{6,})~', $url, $m)) {
        $id = $m[1];
        return 'https://www.youtube-nocookie.com/embed/' . $id . '?autoplay=1&mute=1&loop=1&playlist=' . $id . '&controls=0&playsinline=1&rel=0&modestbranding=1';
    }
    if (preg_match('~vimeo\.com/(?:video/)?(\d+)~', $url, $m)) {
        return 'https://player.vimeo.com/video/' . $m[1] . '?autoplay=1&muted=1&loop=1&background=1';
    }
    return null;
}

function ashwa_media_url(?string $path): ?string
{
    if (!$path) {
        return null;
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    $path = str_replace('\\', '/', trim($path));
    // Already an absolute web path into uploads — do not double-prefix.
    if (str_starts_with($path, '/') && preg_match('#/uploads/#i', $path)) {
        return $path;
    }
    if (preg_match('#(?:^|/)uploads/(.+)$#i', $path, $m)) {
        return ashwa_upload_url(ltrim((string)$m[1], '/'));
    }
    return ashwa_upload_url($path);
}

/** True when a size_chart value is an uploaded image path (not free-text). */
function ashwa_is_size_chart_image(?string $v): bool
{
    $v = trim((string)$v);
    if ($v === '' || str_contains($v, "\n") || strlen($v) > 500) {
        return false;
    }
    if (str_starts_with($v, 'http://') || str_starts_with($v, 'https://')) {
        return true;
    }
    return (bool)preg_match('/\.(jpe?g|png|webp|gif)$/i', $v);
}

/**
 * Effective size-chart image URL for a product: product override, else store default.
 */
function ashwa_product_size_chart_url(?array $product, ?array $store = null): ?string
{
    $store = $store ?? ashwa_store_settings();
    $prod = trim((string)($product['size_chart'] ?? ''));
    if (ashwa_is_size_chart_image($prod)) {
        return ashwa_media_url($prod);
    }
    $common = trim((string)($store['size_chart'] ?? ''));
    if (ashwa_is_size_chart_image($common)) {
        return ashwa_media_url($common);
    }
    return null;
}
