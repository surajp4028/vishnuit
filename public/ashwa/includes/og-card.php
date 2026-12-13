<?php
declare(strict_types=1);

/**
 * Dynamic WhatsApp / Open Graph share card for every store:
 * left brand panel + right banner photo (1200×630 JPG).
 */

function ashwa_og_font(string $which = 'regular'): string
{
    $dir = ASHWA_ROOT . '/public/assets/fonts/';
    $bold = $dir . 'StoreSans-Bold.ttf';
    $reg = $dir . 'StoreSans.ttf';
    if ($which === 'bold' && is_file($bold)) {
        return $bold;
    }
    if (is_file($reg)) {
        return $reg;
    }
    return $bold;
}

function ashwa_og_media_fs(?string $key): ?string
{
    $key = trim((string)$key);
    if ($key === '') {
        return null;
    }
    if (str_starts_with($key, 'http://') || str_starts_with($key, 'https://')) {
        $bin = @file_get_contents($key);
        if ($bin === false || $bin === '') {
            return null;
        }
        $tmp = sys_get_temp_dir() . '/ashwa-og-' . md5($key) . '.img';
        @file_put_contents($tmp, $bin);
        return is_file($tmp) ? $tmp : null;
    }
    $rel = $key;
    if (preg_match('#(?:^|/)uploads/(.+)$#i', str_replace('\\', '/', $key), $m)) {
        $rel = $m[1];
    }
    $fs = ASHWA_ROOT . '/public/uploads/' . ltrim($rel, '/');
    return is_file($fs) ? $fs : null;
}

function ashwa_og_load_image(?string $fs): ?GdImage
{
    if (!$fs || !is_file($fs)) {
        return null;
    }
    $bin = @file_get_contents($fs);
    if ($bin === false || $bin === '') {
        return null;
    }
    $im = @imagecreatefromstring($bin);
    return $im instanceof GdImage ? $im : null;
}

/** Draw five filled star glyphs (no Unicode font dependency). */
function ashwa_og_draw_stars(GdImage $im, int $x, int $y, int $n, int $color): void
{
    $n = max(0, min(5, $n));
    for ($i = 0; $i < $n; $i++) {
        $cx = $x + 12 + $i * 28;
        $cy = $y + 12;
        $pts = [];
        for ($k = 0; $k < 10; $k++) {
            $ang = deg2rad(-90 + $k * 36);
            $r = $k % 2 === 0 ? 11 : 5;
            $pts[] = (int)round($cx + cos($ang) * $r);
            $pts[] = (int)round($cy + sin($ang) * $r);
        }
        imagefilledpolygon($im, $pts, $color);
    }
}

/** Cover-draw $src into destination rectangle. */
function ashwa_og_cover(GdImage $dst, GdImage $src, int $dx, int $dy, int $dw, int $dh): void
{
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw < 1 || $sh < 1 || $dw < 1 || $dh < 1) {
        return;
    }
    $scale = max($dw / $sw, $dh / $sh);
    $cw = (int)round($dw / $scale);
    $ch = (int)round($dh / $scale);
    $sx = (int)max(0, ($sw - $cw) / 2);
    $sy = (int)max(0, ($sh - $ch) / 2);
    imagecopyresampled($dst, $src, $dx, $dy, $sx, $sy, $dw, $dh, $cw, $ch);
}

/** @return array{avg:float,count:int} */
function ashwa_og_store_rating(): array
{
    try {
        $rt = ashwa_table('reviews');
        $row = ashwa_fetch_one("SELECT AVG(rating) avg, COUNT(*) n FROM `{$rt}` WHERE status='approved'");
        return [
            'avg' => $row && $row['avg'] !== null ? round((float)$row['avg'], 1) : 0.0,
            'count' => $row ? (int)$row['n'] : 0,
        ];
    } catch (Throwable) {
        return ['avg' => 0.0, 'count' => 0];
    }
}

function ashwa_og_cache_dir(): string
{
    $dir = ASHWA_ROOT . '/storage/og-cache';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function ashwa_og_cache_fingerprint(array $store): string
{
    $sf = is_array($store['storefront'] ?? null) ? $store['storefront'] : [];
    $banner = '';
    foreach ((array)($sf['banners'] ?? []) as $b) {
        if (is_array($b) && !empty($b['key'])) {
            $banner = (string)$b['key'];
            break;
        }
    }
    $rating = ashwa_og_store_rating();
    return hash('sha256', implode('|', [
        (string)($store['name'] ?? ''),
        (string)($store['logo'] ?? ''),
        (string)($sf['share_image'] ?? ''),
        $banner,
        (string)($rating['avg']),
        (string)($rating['count']),
        'v2',
    ]));
}

/**
 * Absolute URL to the store share card (generates/caches JPG).
 * Custom storefront.share_image wins when set.
 */
function ashwa_og_card_url(?array $store = null): string
{
    $store = $store ?? ashwa_store_settings();
    $sf = is_array($store['storefront'] ?? null) ? $store['storefront'] : [];
    if (!empty($sf['share_image'])) {
        $abs = ashwa_absolute_url(ashwa_media_url((string)$sf['share_image']));
        if ($abs) {
            return $abs;
        }
    }
    $fp = ashwa_og_cache_fingerprint($store);
    $file = ashwa_og_cache_dir() . '/share-' . substr($fp, 0, 16) . '.jpg';
    if (!is_file($file)) {
        ashwa_og_card_render($store, $file);
    }
    // Serve via pretty route so WhatsApp always gets image/jpeg.
    return rtrim(ashwa_url('og.jpg'), '/') . '?v=' . substr($fp, 0, 12);
}

function ashwa_og_card_render(array $store, string $outFile): bool
{
    if (!function_exists('imagecreatetruecolor')) {
        return false;
    }
    $w = 1200;
    $h = 630;
    $leftW = 540;
    $im = imagecreatetruecolor($w, $h);
    if (!$im) {
        return false;
    }
    imagesavealpha($im, true);

    $bg = imagecolorallocate($im, 14, 16, 22);
    $white = imagecolorallocate($im, 255, 255, 255);
    $muted = imagecolorallocate($im, 170, 176, 188);
    $star = imagecolorallocate($im, 250, 204, 21);
    $btnBg = imagecolorallocate($im, 255, 255, 255);
    $btnTx = imagecolorallocate($im, 12, 14, 20);
    $accent = imagecolorallocate($im, 250, 204, 21);
    imagefilledrectangle($im, 0, 0, $w, $h, $bg);

    $sf = is_array($store['storefront'] ?? null) ? $store['storefront'] : [];
    $bannerKey = '';
    foreach ((array)($sf['banners'] ?? []) as $b) {
        if (!is_array($b) || empty($b['key'])) {
            continue;
        }
        $candidate = (string)$b['key'];
        if (function_exists('ashwa_banner_media') && ashwa_banner_media($candidate, (string)($b['media'] ?? '')) === 'video') {
            continue;
        }
        $bannerKey = $candidate;
        break;
    }
    if ($bannerKey === '') {
        foreach ((array)($sf['about']['images'] ?? []) as $img) {
            if ($img) {
                $bannerKey = (string)$img;
                break;
            }
        }
    }
    if ($bannerKey === '' && !empty($store['logo'])) {
        $bannerKey = (string)$store['logo'];
    }

    $banner = ashwa_og_load_image(ashwa_og_media_fs($bannerKey));
    if ($banner) {
        ashwa_og_cover($im, $banner, $leftW, 0, $w - $leftW, $h);
        imagedestroy($banner);
    } else {
        $g1 = imagecolorallocate($im, 30, 36, 48);
        imagefilledrectangle($im, $leftW, 0, $w, $h, $g1);
    }

    // Soft edge between panels
    for ($i = 0; $i < 24; $i++) {
        $a = (int)(90 * (1 - $i / 24));
        $c = imagecolorallocatealpha($im, 14, 16, 22, min(127, $a));
        imageline($im, $leftW + $i, 0, $leftW + $i, $h, $c);
    }

    imagefilledrectangle($im, 0, 0, $leftW, $h, $bg);

    $name = trim((string)($store['name'] ?? 'Store')) ?: 'Store';
    $font = ashwa_og_font('regular');
    $fontB = ashwa_og_font('bold');
    $hasFont = is_file($font);

    // Logo mark
    $logo = ashwa_og_load_image(ashwa_og_media_fs((string)($store['logo'] ?? '')));
    $lx = 48;
    $ly = 56;
    if ($logo) {
        $mark = imagecreatetruecolor(56, 56);
        $black = imagecolorallocate($mark, 0, 0, 0);
        imagefilledrectangle($mark, 0, 0, 56, 56, $black);
        imagefilledellipse($mark, 28, 28, 56, 56, $accent);
        // circular crop-ish: draw logo into circle area
        $tmp = imagecreatetruecolor(56, 56);
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        $clear = imagecolorallocatealpha($tmp, 0, 0, 0, 127);
        imagefilledrectangle($tmp, 0, 0, 56, 56, $clear);
        imagealphablending($tmp, true);
        ashwa_og_cover($tmp, $logo, 0, 0, 56, 56);
        // yellow circle behind
        imagefilledellipse($im, $lx + 28, $ly + 28, 56, 56, $accent);
        imagecopy($im, $tmp, $lx, $ly, 0, 0, 56, 56);
        imagedestroy($tmp);
        imagedestroy($mark);
        imagedestroy($logo);
    } else {
        imagefilledellipse($im, $lx + 28, $ly + 28, 56, 56, $accent);
        $initial = strtoupper(mb_substr($name, 0, 1));
        if ($hasFont) {
            imagettftext($im, 22, 0, $lx + 18, $ly + 36, $btnTx, $fontB, $initial);
        } else {
            imagestring($im, 5, $lx + 20, $ly + 18, $initial, $btnTx);
        }
    }

    if ($hasFont) {
        imagettftext($im, 13, 0, $lx + 72, $ly + 34, $white, $fontB, 'SHOP ONLINE');
        // Store name (wrap if long)
        $size = mb_strlen($name) > 16 ? 42 : 52;
        imagettftext($im, $size, 0, 48, 200, $white, $fontB, $name);

        $rating = ashwa_og_store_rating();
        $ry = 250;
        if ($rating['count'] > 0) {
            ashwa_og_draw_stars($im, 48, $ry - 16, 5, $star);
            $label = $rating['avg'] . ' · ' . $rating['count'] . ' review' . ($rating['count'] === 1 ? '' : 's');
            imagettftext($im, 14, 0, 48, $ry + 32, $muted, $font, $label);
        } else {
            imagettftext($im, 14, 0, 48, $ry, $muted, $font, 'Shop online · COD available');
        }

        // CTA button
        $btnY = 500;
        $btnH = 52;
        $btnLabel = 'SHOP NOW';
        $bbox = imagettfbbox(16, 0, $fontB, $btnLabel);
        $tw = abs(($bbox[2] ?? 0) - ($bbox[0] ?? 0));
        $btnW = max(200, $tw + 72);
        imagefilledrectangle($im, 48, $btnY, 48 + $btnW, $btnY + $btnH, $btnBg);
        imagettftext($im, 16, 0, 48 + 24, $btnY + 34, $btnTx, $fontB, $btnLabel);
        // simple arrow
        $ax = 48 + 24 + $tw + 14;
        $ay = $btnY + 26;
        imagefilledpolygon($im, [$ax, $ay - 7, $ax + 14, $ay, $ax, $ay + 7], $btnTx);
        imagettftext($im, 13, 0, 48 + $btnW + 18, $btnY + 34, $muted, $font, 'Cash on delivery available');
    } else {
        imagestring($im, 5, 48, 160, $name, $white);
        imagestring($im, 3, 48, 500, 'SHOP NOW', $white);
    }

    $dir = dirname($outFile);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $ok = imagejpeg($im, $outFile, 88);
    imagedestroy($im);
    return (bool)$ok;
}

/** Output the share card to the browser (route handler). */
function ashwa_og_card_serve(?array $store = null): never
{
    $store = $store ?? ashwa_store_settings();
    $fp = ashwa_og_cache_fingerprint($store);
    $file = ashwa_og_cache_dir() . '/share-' . substr($fp, 0, 16) . '.jpg';
    if (!is_file($file)) {
        ashwa_og_card_render($store, $file);
    }
    if (!is_file($file)) {
        // Last resort: 1×1 so crawlers don't 404
        header('Content-Type: image/jpeg');
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=86400');
    header('Content-Length: ' . (string)filesize($file));
    readfile($file);
    exit;
}
