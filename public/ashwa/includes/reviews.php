<?php
declare(strict_types=1);

/** Product reviews with seller-configurable who / auto-approve (Vishnuit parity). */

function ashwa_ensure_review_repeat_index(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    $rev = ashwa_table('product_reviews');
    $idx = ashwa_fetch_all("SHOW INDEX FROM `{$rev}` WHERE Key_name='user_product'");
    if ($idx && (int)($idx[0]['Non_unique'] ?? 1) === 0) {
        ashwa_exec("ALTER TABLE `{$rev}` DROP INDEX `user_product`, ADD INDEX `user_product` (`user_id`, `product_id`)");
    }
}

function ashwa_ensure_review_media_column(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    $rev = ashwa_table('product_reviews');
    $cols = ashwa_fetch_all("SHOW COLUMNS FROM `{$rev}`");
    $names = array_map(static fn($c) => (string)($c['Field'] ?? ''), $cols);
    if (!in_array('media', $names, true)) {
        ashwa_exec("ALTER TABLE `{$rev}` ADD COLUMN `media` TEXT NULL AFTER `body`");
    }
}

function ashwa_review_media_path_ok(string $path): bool
{
    return (bool)preg_match('#^reviews/\d{4}/\d{2}/[a-f0-9]{16}\.(jpg|png|webp|gif|mp4|webm|mov)$#', $path);
}

/** @return list<array{type:string,path:string}> */
function ashwa_normalize_review_media($raw): array
{
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    $images = 0;
    $videos = 0;
    foreach ($raw as $item) {
        $path = is_array($item) ? (string)($item['path'] ?? $item['key'] ?? '') : (string)$item;
        if (!ashwa_review_media_path_ok($path)) {
            continue;
        }
        $full = ashwa_uploads_dir() . '/' . $path;
        if (!is_file($full)) {
            continue;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $type = in_array($ext, ['mp4', 'webm', 'mov'], true) ? 'video' : 'image';
        if ($type === 'video') {
            if ($videos >= 1) {
                continue;
            }
            $videos++;
        } else {
            if ($images >= 4) {
                continue;
            }
            $images++;
        }
        $out[] = ['type' => $type, 'path' => $path];
        if (count($out) >= 5) {
            break;
        }
    }
    return $out;
}

/** @return list<array{type:string,url:string}> */
function ashwa_review_media_public($raw): array
{
    $out = [];
    foreach (ashwa_normalize_review_media($raw) as $item) {
        $out[] = ['type' => $item['type'], 'url' => ashwa_upload_url($item['path'])];
    }
    return $out;
}

function ashwa_attach_review_media(array $rows): array
{
    ashwa_ensure_review_media_column();
    foreach ($rows as &$row) {
        $row['media'] = ashwa_review_media_public($row['media'] ?? null);
    }
    unset($row);
    return $rows;
}

/** Store one customer review photo or video. */
function ashwa_store_review_upload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Upload failed.'];
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']) ?: '';
    $images = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    $videos = [
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
        'video/quicktime' => 'mov',
    ];
    $isVideo = isset($videos[$mime]);
    $isImage = isset($images[$mime]);
    if (!$isVideo && !$isImage) {
        return ['ok' => false, 'error' => 'Use a JPG, PNG, WEBP or GIF photo, or an MP4, WebM or MOV video.'];
    }
    $max = $isVideo ? 20 * 1024 * 1024 : 8 * 1024 * 1024;
    if (($file['size'] ?? 0) > $max) {
        return ['ok' => false, 'error' => $isVideo ? 'Video must be under 20 MB.' : 'Photo must be under 8 MB.'];
    }
    if ($isImage && @getimagesize($file['tmp_name']) === false) {
        return ['ok' => false, 'error' => 'That photo could not be read.'];
    }
    $ext = $isVideo ? $videos[$mime] : $images[$mime];
    $ym = date('Y/m');
    $destDir = ashwa_uploads_dir() . '/reviews/' . $ym;
    if (!is_dir($destDir)) {
        mkdir($destDir, 0755, true);
    }
    $name = bin2hex(random_bytes(8)) . '.' . $ext;
    $rel = 'reviews/' . $ym . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], ashwa_uploads_dir() . '/' . $rel)) {
        return ['ok' => false, 'error' => 'Could not save file.'];
    }
    return [
        'ok' => true,
        'path' => $rel,
        'type' => $isVideo ? 'video' : 'image',
        'url' => ashwa_upload_url($rel),
    ];
}

function ashwa_review_statuses(): array
{
    return ['pending', 'approved', 'hidden'];
}

/** @return array{reviews:list<array>,avg:float,count:int} */
function ashwa_list_approved_reviews(int $productId, int $limit = 40): array
{
    ashwa_ensure_review_media_column();
    $rt = ashwa_table('product_reviews');
    $ut = ashwa_table('users');
    $rows = ashwa_fetch_all(
        "SELECT r.*, COALESCE(u.name, r.guest_name) customer_name FROM `{$rt}` r LEFT JOIN `{$ut}` u ON u.id=r.user_id
         WHERE r.product_id=? AND r.status='approved' ORDER BY r.id DESC LIMIT " . max(1, min(100, $limit)),
        [$productId]
    );
    $agg = ashwa_fetch(
        "SELECT AVG(rating) avg, COUNT(*) n FROM `{$rt}` WHERE product_id=? AND status='approved'",
        [$productId]
    );
    return [
        'reviews' => ashwa_attach_review_media($rows),
        'avg' => $agg && $agg['avg'] !== null ? round((float)$agg['avg'], 1) : 0.0,
        'count' => (int)($agg['n'] ?? 0),
    ];
}

/**
 * Remap reviews whose product_id no longer exists (e.g. after Excel re-import
 * inserted new product IDs) and drop exact duplicate review rows.
 * @return array{remapped:int,deduped:int}
 */
function ashwa_reviews_repair_product_links(): array
{
    $rt = ashwa_table('product_reviews');
    $pt = ashwa_table('products');
    $remapped = 0;
    $deduped = 0;

    $orphans = ashwa_fetch_all(
        "SELECT DISTINCT r.product_id
         FROM `{$rt}` r
         LEFT JOIN `{$pt}` p ON p.id = r.product_id
         WHERE p.id IS NULL
         ORDER BY r.product_id ASC"
    );
    if ($orphans) {
        $products = ashwa_fetch_all(
            "SELECT id FROM `{$pt}` WHERE COALESCE(status,'') <> 'trash' ORDER BY id ASC"
        );
        $oldIds = array_values(array_map(static fn($r) => (int)$r['product_id'], $orphans));
        if (count($oldIds) === count($products) && count($oldIds) > 0) {
            foreach ($oldIds as $i => $oldId) {
                $newId = (int)$products[$i]['id'];
                if ($oldId < 1 || $newId < 1 || $oldId === $newId) {
                    continue;
                }
                $n = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$rt}` WHERE product_id=?", [$oldId])['n'] ?? 0);
                if ($n < 1) {
                    continue;
                }
                ashwa_exec("UPDATE `{$rt}` SET product_id=? WHERE product_id=?", [$newId, $oldId]);
                $remapped += $n;
            }
        }
    }

    // Exact clones (same product + author + rating + title + body)
    $dupes = ashwa_fetch_all(
        "SELECT MIN(id) keep_id, GROUP_CONCAT(id ORDER BY id) ids, COUNT(*) c
         FROM `{$rt}`
         GROUP BY product_id,
                  COALESCE(user_id, 0),
                  COALESCE(LOWER(guest_email), ''),
                  rating,
                  COALESCE(title, ''),
                  COALESCE(body, '')
         HAVING c > 1"
    );
    foreach ($dupes as $d) {
        $ids = array_values(array_filter(array_map('intval', explode(',', (string)$d['ids']))));
        $keep = (int)$d['keep_id'];
        foreach ($ids as $id) {
            if ($id === $keep || $id < 1) {
                continue;
            }
            ashwa_exec("DELETE FROM `{$rt}` WHERE id=?", [$id]);
            $deduped++;
        }
    }

    return ['remapped' => $remapped, 'deduped' => $deduped];
}

function ashwa_list_store_reviews(?string $status = null, ?int $rating = null): array
{
    ashwa_ensure_review_media_column();
    $rt = ashwa_table('product_reviews');
    $ut = ashwa_table('users');
    $pt = ashwa_table('products');
    $where = ['1=1'];
    $params = [];
    if ($status && in_array($status, ashwa_review_statuses(), true)) {
        $where[] = 'r.status=?';
        $params[] = $status;
    }
    if ($rating !== null && $rating >= 1 && $rating <= 5) {
        $where[] = 'r.rating=?';
        $params[] = $rating;
    }
    $sql = "SELECT r.id, r.product_id, r.user_id, r.guest_name, r.guest_email, r.order_id,
                   r.rating, r.title, r.body, r.media, r.status, r.verified, r.created_at, r.updated_at,
                   COALESCE(u.name, r.guest_name) customer_name,
                   p.name AS product_name, p.slug AS product_slug, p.sku AS product_sku,
                   p.images AS product_images, p.id AS product_row_id
            FROM `{$rt}` r
            LEFT JOIN `{$ut}` u ON u.id=r.user_id
            LEFT JOIN `{$pt}` p ON p.id=r.product_id
            WHERE " . implode(' AND ', $where) . "
            ORDER BY FIELD(r.status,'pending','approved','hidden'), r.id DESC LIMIT 200";
    return ashwa_attach_review_media(ashwa_fetch_all($sql, $params));
}

function ashwa_count_pending_reviews(): int
{
    $rt = ashwa_table('product_reviews');
    return (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$rt}` WHERE status='pending'")['n'] ?? 0);
}

function ashwa_find_delivered_order_for_product(int $productId, ?int $userId, ?string $phone = null, ?string $email = null): ?int
{
    $ot = ashwa_table('orders');
    $orders = [];
    if ($userId) {
        if ($phone) {
            $orders = ashwa_fetch_all(
                "SELECT id, items FROM `{$ot}` WHERE status IN ('delivered','returned') AND (customer_id=? OR phone=? OR email=?) ORDER BY id DESC LIMIT 40",
                [$userId, $phone, (string)$email]
            );
        } else {
            $orders = ashwa_fetch_all(
                "SELECT id, items FROM `{$ot}` WHERE status IN ('delivered','returned') AND (customer_id=? OR email=?) ORDER BY id DESC LIMIT 40",
                [$userId, (string)$email]
            );
        }
    } elseif ($email) {
        $orders = ashwa_fetch_all(
            "SELECT id, items FROM `{$ot}` WHERE status IN ('delivered','returned') AND LOWER(email)=? ORDER BY id DESC LIMIT 40",
            [strtolower($email)]
        );
    }
    foreach ($orders as $o) {
        $items = json_decode($o['items'] ?? '[]', true) ?: [];
        foreach ($items as $i) {
            if ((int)($i['id'] ?? 0) === $productId) {
                return (int)$o['id'];
            }
        }
    }
    return null;
}

/**
 * @param array{enabled?:bool,who?:string,autoApprove?:bool,autoApproveHighOnly?:bool,verifiedBadge?:bool}|null $cfg
 * @return array{ok:true,needs_guest?:bool}|array{ok:false,why:string,already?:bool,code?:string}
 */
function ashwa_can_review_product(int $productId, ?int $userId, ?string $phone = null, ?string $email = null, ?array $cfg = null, ?string $guestEmail = null): array
{
    $cfg = $cfg ?? ashwa_review_settings();
    if (empty($cfg['enabled'])) {
        return ['ok' => false, 'why' => 'Reviews are turned off for this store.', 'code' => 'disabled'];
    }

    ashwa_ensure_review_repeat_index();
    $rt = ashwa_table('product_reviews');
    $limit = 3;
    if ($userId) {
        $row = ashwa_fetch("SELECT COUNT(*) AS n FROM `{$rt}` WHERE user_id=? AND product_id=?", [$userId, $productId]);
        if ((int)($row['n'] ?? 0) >= $limit) {
            return ['ok' => false, 'why' => 'You can leave up to 3 reviews for this product.', 'already' => true, 'code' => 'already'];
        }
    }
    $ge = $guestEmail ? strtolower(trim($guestEmail)) : '';
    if ($ge !== '') {
        $row = ashwa_fetch("SELECT COUNT(*) AS n FROM `{$rt}` WHERE product_id=? AND LOWER(guest_email)=?", [$productId, $ge]);
        if ((int)($row['n'] ?? 0) >= $limit) {
            return ['ok' => false, 'why' => 'You can leave up to 3 reviews for this product.', 'already' => true, 'code' => 'already'];
        }
    }

    $who = (string)($cfg['who'] ?? 'verified');
    if ($who === 'anyone') {
        if ($userId) {
            return ['ok' => true];
        }
        return ['ok' => true, 'needs_guest' => true];
    }
    if ($who === 'customers') {
        if (!$userId) {
            return ['ok' => false, 'why' => 'Log in to leave a review.', 'code' => 'login'];
        }
        return ['ok' => true];
    }

    // verified
    if (!$userId) {
        return ['ok' => false, 'why' => 'Log in to leave a review.', 'code' => 'login'];
    }
    $orderId = ashwa_find_delivered_order_for_product($productId, $userId, $phone, $email);
    if (!$orderId) {
        return ['ok' => false, 'why' => 'Only verified buyers can review.', 'code' => 'verified'];
    }
    return ['ok' => true];
}

/**
 * @param array{enabled?:bool,who?:string,autoApprove?:bool,autoApproveHighOnly?:bool}|null $cfg
 * @return array{status:string,verified:bool}
 */
function ashwa_create_review(
    ?int $userId,
    int $productId,
    int $rating,
    string $title,
    string $body,
    ?string $guestName = null,
    ?string $guestEmail = null,
    ?string $phone = null,
    ?string $email = null,
    ?array $cfg = null,
    $media = null
): array {
    $cfg = $cfg ?? ashwa_review_settings();
    if (empty($cfg['enabled'])) {
        throw new RuntimeException('Reviews are turned off for this store.');
    }

    $rating = max(1, min(5, $rating));
    $title = ashwa_str($title, 120) ?: null;
    $body = ashwa_str($body, 2000);
    if (mb_strlen($body) < 8) {
        throw new RuntimeException('Write a few more words about the product.');
    }

    $who = (string)($cfg['who'] ?? 'verified');
    $gName = ashwa_str((string)$guestName, 80) ?: null;
    $gEmail = strtolower(ashwa_str((string)$guestEmail, 190));
    if ($gEmail === '') {
        $gEmail = null;
    }

    if ($who === 'anyone' && !$userId) {
        if (!$gName || mb_strlen($gName) < 2) {
            throw new RuntimeException('Enter your name.');
        }
        if (!$gEmail || !filter_var($gEmail, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email.');
        }
    } else {
        $gName = null;
        $gEmail = null;
    }

    if (($who === 'customers' || $who === 'verified') && !$userId) {
        throw new RuntimeException('Please log in.');
    }

    $gate = ashwa_can_review_product($productId, $userId, $phone, $email, $cfg, $gEmail);
    if (empty($gate['ok'])) {
        throw new RuntimeException((string)($gate['why'] ?? 'Cannot review.'));
    }

    $orderId = ashwa_find_delivered_order_for_product($productId, $userId, $phone, $email ?: $gEmail);
    $verified = 0;
    if ($who === 'verified') {
        if (!$orderId) {
            throw new RuntimeException('Only verified buyers can review.');
        }
        $verified = 1;
    } elseif ($orderId) {
        $verified = 1;
    }

    $status = 'pending';
    if (!empty($cfg['autoApprove'])) {
        if (empty($cfg['autoApproveHighOnly']) || $rating >= 4) {
            $status = 'approved';
        }
    }

    ashwa_ensure_review_media_column();
    $mediaJson = json_encode(ashwa_normalize_review_media($media), JSON_UNESCAPED_SLASHES);
    $rt = ashwa_table('product_reviews');
    ashwa_exec(
        "INSERT INTO `{$rt}` (product_id, user_id, guest_name, guest_email, order_id, rating, title, body, media, status, verified)
         VALUES (?,?,?,?,?,?,?,?,?,?,?)",
        [$productId, $userId, $gName, $gEmail, $orderId, $rating, $title, $body, $mediaJson, $status, $verified]
    );
    return ['status' => $status, 'verified' => (bool)$verified];
}
