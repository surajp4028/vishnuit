<?php
declare(strict_types=1);

/**
 * A4 tax invoice PDF — layout mirrors Vishnuit order invoice
 * (brand gradient, BILLED TO / PAYMENT, table, dark total bar).
 * Helvetica only (no Composer). Latin text; non-Latin glyphs → closest ASCII.
 */

function ashwa_pdf_esc(string $s): string
{
    // Keep printable Latin + common currency/punctuation used on invoices
    $s = strtr($s, [
        '₹' => 'Rs.', '–' => '-', '—' => '-', '…' => '...', '’' => "'", '‘' => "'",
        '“' => '"', '”' => '"', '×' => 'x',
    ]);
    $s = preg_replace('/[^\x20-\x7E]/', '', $s) ?? $s;
    $s = trim(preg_replace('/\s+/', ' ', $s) ?? $s);
    return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
}

function ashwa_pdf_w(string $text, float $size, bool $bold = false): float
{
    // Helvetica average width factors (approx)
    $factor = $bold ? 0.55 : 0.50;
    return strlen($text) * $size * $factor;
}

/**
 * Load any common image into a JPEG stream for PDF embedding (GD).
 *
 * @return array{jpeg:string,w:int,h:int}|null
 */
function ashwa_pdf_prepare_jpeg(?string $path): ?array
{
    $path = trim((string)$path);
    if ($path === '' || $path === 'null' || $path === 'undefined') {
        return null;
    }
    // Remote URLs — skip (invoice embeds local files only)
    if (preg_match('#^https?://#i', $path)) {
        return null;
    }

    $full = null;
    // Real filesystem absolute path
    if ((str_starts_with($path, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $path)) && is_file($path)) {
        $full = $path;
    } else {
        // Web path (/uploads/...), uploads-relative (2026/12/x.jpg), or asset name
        $rel = ltrim(preg_replace('#^.*?/uploads/#', '', $path) ?? $path, '/');
        $rel = str_replace('\\', '/', $rel);
        $try = [
            ashwa_uploads_dir() . '/' . $rel,
            ASHWA_ROOT . '/public/' . ltrim(str_replace('\\', '/', $path), '/'),
            ASHWA_ROOT . '/public/uploads/' . $rel,
            ASHWA_ROOT . '/public/assets/img/' . basename($path),
        ];
        foreach ($try as $cand) {
            if (is_file($cand)) {
                $full = $cand;
                break;
            }
        }
    }
    if (!$full) {
        return null;
    }

    $info = @getimagesize($full);
    if (!is_array($info)) {
        return null;
    }
    $mime = $info['mime'] ?? '';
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
    // Flatten onto white (PNG transparency → no black chunks in PDF)
    $w = imagesx($src);
    $h = imagesy($src);
    if ($w < 1 || $h < 1) {
        imagedestroy($src);
        return null;
    }
    $dst = imagecreatetruecolor($w, $h);
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefilledrectangle($dst, 0, 0, $w, $h, $white);
    imagecopy($dst, $src, 0, 0, 0, 0, $w, $h);
    imagedestroy($src);
    ob_start();
    imagejpeg($dst, null, 88);
    $jpeg = (string)ob_get_clean();
    imagedestroy($dst);
    if ($jpeg === '') {
        return null;
    }
    return ['jpeg' => $jpeg, 'w' => $w, 'h' => $h];
}

/**
 * @param list<string> $ops
 * @param list<array{name:string,jpeg:string,w:int,h:int}> $images
 */
function ashwa_pdf_build(array $ops, array $images = []): string
{
    $content = implode("\n", $ops);

    // Object map: 1 Catalog, 2 Pages, 3 Page, 4 Contents, 5 F1, 6 F2, then image XObjects
    $xobjNames = [];
    $imgObjs = [];
    foreach ($images as $im) {
        $name = (string)$im['name'];
        $jpeg = (string)$im['jpeg'];
        $xobjNames[] = '/' . $name . ' ' . (7 + count($imgObjs)) . ' 0 R';
        $imgObjs[] = '<< /Type /XObject /Subtype /Image /Width ' . (int)$im['w']
            . ' /Height ' . (int)$im['h']
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '
            . strlen($jpeg) . " >>\nstream\n" . $jpeg . "\nendstream";
    }
    $xobjDict = $xobjNames ? (' /XObject << ' . implode(' ', $xobjNames) . ' >>') : '';

    $objects = [];
    $objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
    $objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
    $objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Contents 4 0 R /Resources << /Font << /F1 5 0 R /F2 6 0 R >>' . $xobjDict . ' >> >>';
    $objects[] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
    $objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>';
    foreach ($imgObjs as $obj) {
        $objects[] = $obj;
    }

    $out = "%PDF-1.4\n";
    $offsets = [0];
    foreach ($objects as $i => $obj) {
        $offsets[] = strlen($out);
        $out .= ($i + 1) . " 0 obj\n" . $obj . "\nendobj\n";
    }
    $xref = strlen($out);
    $n = count($objects) + 1;
    $out .= "xref\n0 {$n}\n";
    $out .= "0000000000 65535 f \n";
    for ($i = 1; $i < $n; $i++) {
        $out .= sprintf("%010d 00000 n \n", $offsets[$i]);
    }
    $out .= "trailer\n<< /Size {$n} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF";
    return $out;
}

/** Draw an embedded image (bottom-left origin). */
function ashwa_pdf_image(string $name, float $x, float $y, float $w, float $h): string
{
    return sprintf('q %.2f 0 0 %.2f %.2f %.2f cm /%s Do Q', $w, $h, $x, $y, $name);
}

/**
 * Draw text. $rgb is [r,g,b] 0..1 fill. $align right uses $x as right edge.
 */
function ashwa_pdf_t(string $font, float $size, float $x, float $y, string $text, array $rgb, string $align = 'left'): string
{
    $clean = ashwa_pdf_esc($text);
    if ($clean === '') {
        return '';
    }
    $bold = $font === 'F2';
    if ($align === 'right') {
        $x = $x - ashwa_pdf_w($clean, $size, $bold);
    } elseif ($align === 'center') {
        $x = $x - ashwa_pdf_w($clean, $size, $bold) / 2;
    }
    [$r, $g, $b] = $rgb;
    return sprintf(
        '%.3f %.3f %.3f rg BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET',
        $r,
        $g,
        $b,
        $font,
        $size,
        $x,
        $y,
        $clean
    );
}

function ashwa_pdf_rect(float $x, float $y, float $w, float $h, array $fill, ?array $stroke = null, float $sw = 1.0): string
{
    $ops = sprintf('%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f', $fill[0], $fill[1], $fill[2], $x, $y, $w, $h);
    if ($stroke) {
        $ops .= sprintf(
            ' %.3f %.3f %.3f RG %.2f w %.2f %.2f %.2f %.2f re S',
            $stroke[0],
            $stroke[1],
            $stroke[2],
            $sw,
            $x,
            $y,
            $w,
            $h
        );
    }
    return $ops;
}

function ashwa_pdf_line(float $x1, float $y1, float $x2, float $y2, array $rgb, float $w = 0.8): string
{
    return sprintf(
        '%.3f %.3f %.3f RG %.2f w %.2f %.2f m %.2f %.2f l S',
        $rgb[0],
        $rgb[1],
        $rgb[2],
        $w,
        $x1,
        $y1,
        $x2,
        $y2
    );
}

/**
 * @param array{
 *   number:string,date:string,paid:bool,cod?:bool,cancelled?:bool,
 *   logo?:?string,
 *   seller:array{name:string,legalName?:string,address?:string,phone?:string,email?:string,gstin?:string,hsn?:string},
 *   buyer:array{name:string,phone?:string,email?:string,address?:string,gstin?:string,company?:string},
 *   items:list<array{name:string,qty:int,price:float,variant?:?string,hsn?:?string,gst_rate?:?float,image?:?string}>,
 *   subtotal:float,shipping:float,discount:float,gst:float,total:float,taxable?:?float,rate?:?float,
 *   coupon?:?string,method?:string,orderNo:string,pos?:?string,utr?:?string
 * } $d
 */
function ashwa_render_invoice_pdf(array $d): string
{
    $L = 46.0;
    $W = 595.28;
    $R = $W - 46.0;
    $ink = [0.04, 0.06, 0.12];
    $mute = [0.36, 0.39, 0.46];
    $line = [0.90, 0.91, 0.94];
    $soft = [0.96, 0.97, 0.98];
    $green = [0.02, 0.47, 0.34];
    $gold = [0.83, 0.63, 0.09];
    $red = [0.86, 0.15, 0.15];
    $white = [1.0, 1.0, 1.0];

    $money = static function (float $n): string {
        $dec = abs($n - round($n)) > 0.001 ? 2 : 0;
        return 'INR ' . number_format($n, $dec, '.', ',');
    };

    $ops = [];
    $images = [];
    $imgN = 0;
    $addImg = static function (?string $path) use (&$images, &$imgN): ?string {
        $prep = ashwa_pdf_prepare_jpeg($path);
        if (!$prep) {
            return null;
        }
        $imgN++;
        $name = 'Im' . $imgN;
        $images[] = ['name' => $name, 'jpeg' => $prep['jpeg'], 'w' => $prep['w'], 'h' => $prep['h']];
        return $name;
    };

    // Smooth brand gradient bar (blue → purple → green), ~160 slices like Vishnuit
    $stops = [[0.0, [0.231, 0.51, 0.965]], [0.5, [0.545, 0.361, 0.965]], [1.0, [0.063, 0.725, 0.506]]];
    $N = 160;
    $sw = $W / $N;
    for ($i = 0; $i < $N; $i++) {
        $p = $N === 1 ? 0 : $i / ($N - 1);
        $k = 0;
        for ($j = 0; $j < count($stops); $j++) {
            if ($stops[$j][0] >= $p) {
                $k = $j;
                break;
            }
            $k = $j;
        }
        $a0 = $stops[max(0, $k - 1)][0];
        $c0 = $stops[max(0, $k - 1)][1];
        $a1 = $stops[max(0, $k)][0];
        $c1 = $stops[max(0, $k)][1];
        $f = ($a1 === $a0) ? 0.0 : ($p - $a0) / ($a1 - $a0);
        $rgb = [
            $c0[0] + ($c1[0] - $c0[0]) * $f,
            $c0[1] + ($c1[1] - $c0[1]) * $f,
            $c0[2] + ($c1[2] - $c0[2]) * $f,
        ];
        $ops[] = ashwa_pdf_rect($i * $sw, 837.8, $sw + 0.4, 4.1, $rgb);
    }

    $seller = $d['seller'];
    $hasGst = !empty($seller['gstin']);
    $y = 800.0;
    $textX = $L;

    // Store logo (logo → favicon → Ashwa mark)
    $logoName = $addImg($d['logo'] ?? null);
    if ($logoName) {
        $logoH = 42.0;
        $prep = $images[count($images) - 1];
        $logoW = min(120.0, $logoH * ($prep['w'] / max(1, $prep['h'])));
        $ops[] = ashwa_pdf_image($logoName, $L, $y - $logoH + 10, $logoW, $logoH);
        $textX = $L + $logoW + 12;
    }

    $ops[] = ashwa_pdf_t('F2', 13, $textX, $y, (string)($seller['legalName'] ?: $seller['name']), $ink);
    $y -= 16;
    if (!empty($seller['address'])) {
        foreach (preg_split('/\r?\n/', (string)$seller['address']) ?: [] as $al) {
            $al = trim($al);
            if ($al === '') {
                continue;
            }
            $ops[] = ashwa_pdf_t('F1', 9, $textX, $y, $al, $mute);
            $y -= 12;
        }
    }
    $contact = trim(($seller['phone'] ?? '') . '  |  ' . ($seller['email'] ?? ''), ' |');
    if ($contact !== '') {
        $ops[] = ashwa_pdf_t('F1', 9, $textX, $y, $contact, $mute);
        $y -= 12;
    }
    if ($hasGst) {
        $ops[] = ashwa_pdf_t('F2', 9, $textX, $y, 'GSTIN: ' . $seller['gstin'], $mute);
        $y -= 12;
    }
    $sellerBottom = min($y, $logoName ? 800.0 - 42.0 : $y);

    // Right header
    $title = ($hasGst && ((float)($d['gst'] ?? 0) > 0 || (float)($d['rate'] ?? 0) > 0)) ? 'TAX INVOICE' : 'INVOICE';
    $ops[] = ashwa_pdf_t('F2', 24, $R, 800, $title, $ink, 'right');
    $ops[] = ashwa_pdf_t('F1', 10, $R, 778, 'No. ' . $d['number'], $ink, 'right');
    $ops[] = ashwa_pdf_t('F2', 10, $R - ashwa_pdf_w('No. ', 10) - 2, 778, '', $ink, 'right'); // spacing noop
    $ops[] = ashwa_pdf_t('F1', 10, $R, 762, 'Date ' . $d['date'], $ink, 'right');

    if (!empty($d['cancelled'])) {
        $stamp = 'CANCELLED';
        $sc = $red;
    } elseif (!empty($d['paid'])) {
        $stamp = 'PAID';
        $sc = $green;
    } elseif (!empty($d['cod'])) {
        $stamp = 'CASH ON DELIVERY';
        $sc = $gold;
    } else {
        $stamp = 'PAYMENT PENDING';
        $sc = $gold;
    }
    $stampW = ashwa_pdf_w($stamp, 8.5, true) + 28;
    $stampX = $R - $stampW;
    $ops[] = ashwa_pdf_rect($stampX, 732, $stampW, 20, $white, $sc, 1.4);
    $ops[] = ashwa_pdf_t('F2', 8.5, $R - 14, 738.5, $stamp, $sc, 'right');

    $sepY = min($sellerBottom - 8, 720);
    $ops[] = ashwa_pdf_line($L, $sepY, $R, $sepY, $line, 0.8);

    // BILLED TO / PAYMENT
    $colY = $sepY - 22;
    $ops[] = ashwa_pdf_t('F2', 8, $L, $colY, 'BILLED TO', $mute);
    $ops[] = ashwa_pdf_t('F2', 8, $R, $colY, 'PAYMENT', $mute, 'right');

    $buyer = $d['buyer'];
    $by = $colY - 16;
    $buyerLines = [];
    if (!empty($buyer['company'])) {
        $buyerLines[] = ['t' => (string)$buyer['company'], 'b' => true];
        $buyerLines[] = ['t' => (string)$buyer['name'], 'b' => false];
    } else {
        $buyerLines[] = ['t' => (string)$buyer['name'], 'b' => true];
    }
    if (!empty($buyer['gstin'])) {
        $buyerLines[] = ['t' => 'GSTIN: ' . $buyer['gstin'], 'b' => true];
    }
    if (!empty($buyer['address'])) {
        $addr = preg_replace('/\s*\n\s*/', ', ', (string)$buyer['address']) ?? '';
        $addr = trim($addr);
        if (strlen($addr) > 90) {
            $addr = substr($addr, 0, 87) . '...';
        }
        if ($addr !== '') {
            $buyerLines[] = ['t' => $addr, 'b' => false];
        }
    }
    $bp = trim(($buyer['phone'] ?? '') . '  |  ' . ($buyer['email'] ?? ''), ' |');
    if ($bp !== '') {
        $buyerLines[] = ['t' => $bp, 'b' => false];
    }
    foreach ($buyerLines as $row) {
        $ops[] = ashwa_pdf_t($row['b'] ? 'F2' : 'F1', $row['b'] ? 11 : 9.5, $L, $by, $row['t'], $row['b'] ? $ink : $mute);
        $by -= 14;
    }

    $py = $colY - 16;
    $methodKey = strtolower((string)($d['method'] ?? 'cod'));
    $methodLabels = function_exists('ashwa_pay_method_labels') ? ashwa_pay_method_labels() : [];
    $methodLabel = strtoupper((string)($methodLabels[$methodKey] ?? $methodKey));
    $ops[] = ashwa_pdf_t('F1', 9.5, $R, $py, 'Method: ' . $methodLabel, $ink, 'right');
    $py -= 14;
    if (!empty($d['utr'])) {
        $ops[] = ashwa_pdf_t('F1', 9.5, $R, $py, 'Ref: ' . $d['utr'], $ink, 'right');
        $py -= 14;
    }
    $ops[] = ashwa_pdf_t('F1', 9, $R, $py, 'Order ID: ' . $d['orderNo'], $mute, 'right');
    $py -= 14;
    if (!empty($d['pos'])) {
        $ops[] = ashwa_pdf_t('F1', 9.5, $R, $py, 'Place of supply: ' . $d['pos'], $mute, 'right');
        $py -= 14;
    }
    if ($hasGst) {
        $ops[] = ashwa_pdf_t('F1', 9, $R, $py, 'Reverse charge: No', $mute, 'right');
        $py -= 14;
    }

    $tableTop = min($by, $py) - 18;

    // Table header
    $showHsn = !empty($seller['hsn']) || array_filter($d['items'], static fn($i) => !empty($i['hsn']));
    $ops[] = ashwa_pdf_rect($L, $tableTop - 8, $R - $L, 26, $soft);
    $ops[] = ashwa_pdf_t('F2', 8, $L + 12, $tableTop + 1, 'DESCRIPTION', $mute);
    if ($showHsn) {
        $ops[] = ashwa_pdf_t('F2', 8, 340, $tableTop + 1, 'HSN', $mute);
    }
    $ops[] = ashwa_pdf_t('F2', 8, 410, $tableTop + 1, 'QTY', $mute);
    $ops[] = ashwa_pdf_t('F2', 8, $R - 12, $tableTop + 1, 'AMOUNT', $mute, 'right');

    $iy = $tableTop - 34;
    foreach ($d['items'] as $it) {
        $name = (string)$it['name'];
        if (strlen($name) > 48) {
            $name = substr($name, 0, 45) . '...';
        }
        $qty = (int)$it['qty'];
        $price = (float)$it['price'];
        $lineAmt = $price * $qty;
        $thumb = 30.0;
        $tx = $L + 12;
        $imgKey = $addImg(isset($it['image']) ? (string)$it['image'] : null);
        if ($imgKey) {
            // Soft frame behind product photo
            $ops[] = ashwa_pdf_rect($L + 10, $iy - 18, $thumb + 2, $thumb + 2, $soft, $line, 0.6);
            $ops[] = ashwa_pdf_image($imgKey, $L + 11, $iy - 17, $thumb, $thumb);
            $tx = $L + 12 + $thumb + 10;
        }
        $ops[] = ashwa_pdf_t('F2', 10.5, $tx, $iy, $name, $ink);
        $sub = $money($price) . ' x ' . $qty;
        if (!empty($it['variant'])) {
            $sub = $it['variant'] . '  |  ' . $sub;
        }
        $ops[] = ashwa_pdf_t('F1', 8.5, $tx, $iy - 12, $sub, $mute);
        if ($showHsn) {
            $ops[] = ashwa_pdf_t('F1', 9.5, 340, $iy, (string)($it['hsn'] ?: ($seller['hsn'] ?? '—')), $ink);
        }
        $ops[] = ashwa_pdf_t('F1', 10.5, 414, $iy, (string)$qty, $ink);
        $ops[] = ashwa_pdf_t('F2', 10.5, $R - 12, $iy, $money($lineAmt), $ink, 'right');
        $iy -= ($imgKey ? 44 : 32);
        if ($iy < 160) {
            break;
        }
    }

    $ops[] = ashwa_pdf_line($L, $iy + 10, $R, $iy + 10, $line, 0.8);

    $ty = $iy - 6;
    $row = static function (string $label, string $val) use (&$ops, &$ty, $R, $mute, $money): void {
        $ops[] = ashwa_pdf_t('F1', 10, $R - 200, $ty, $label, $mute);
        $ops[] = ashwa_pdf_t('F1', 10, $R, $ty, $val, $mute, 'right');
        $ty -= 16;
    };
    $row('Subtotal', $money((float)$d['subtotal']));
    if ((float)$d['discount'] > 0) {
        $row('Discount' . (!empty($d['coupon']) ? ' (' . $d['coupon'] . ')' : ''), '- ' . $money((float)$d['discount']));
    }
    if ((float)$d['shipping'] > 0) {
        $row('Shipping', $money((float)$d['shipping']));
    }
    if (isset($d['taxable']) && $d['taxable'] !== null && (float)$d['gst'] > 0) {
        $row('Taxable value', $money((float)$d['taxable']));
    }
    if ((float)$d['gst'] > 0) {
        $fmtRate = static function (float $r): string {
            return rtrim(rtrim(number_format($r, 2, '.', ''), '0'), '.');
        };
        $rates = is_array($d['rates'] ?? null) ? $d['rates'] : [];
        $taxed = array_values(array_filter($rates, static fn($r) => is_array($r) && (float)($r['rate'] ?? 0) > 0 && (float)($r['gst'] ?? 0) > 0));
        if ($taxed) {
            foreach ($taxed as $g) {
                $rate = (float)$g['rate'];
                if (!empty($d['igst'])) {
                    $row('IGST @ ' . $fmtRate($rate) . '%', $money((float)$g['gst']));
                } else {
                    $cg = (float)($g['cgst'] ?? ashwa_money2(((float)$g['taxable'] * $rate) / 200));
                    $sg = (float)($g['sgst'] ?? ashwa_money2((float)$g['gst'] - $cg));
                    $row('CGST @ ' . $fmtRate($rate / 2) . '%', $money($cg));
                    $row('SGST @ ' . $fmtRate($rate / 2) . '%', $money($sg));
                }
            }
        } else {
            $rate = (float)($d['rate'] ?? 0);
            if (!empty($d['igst'])) {
                $row($rate > 0 ? ('IGST @ ' . $fmtRate($rate) . '%') : 'IGST', $money((float)$d['gst']));
            } elseif (isset($d['cgst']) || isset($d['sgst'])) {
                $half = $rate > 0 ? $rate / 2 : 0;
                $row($half > 0 ? ('CGST @ ' . $fmtRate($half) . '%') : 'CGST', $money((float)($d['cgst'] ?? ashwa_money2((float)$d['gst'] / 2))));
                $row($half > 0 ? ('SGST @ ' . $fmtRate($half) . '%') : 'SGST', $money((float)($d['sgst'] ?? ashwa_money2((float)$d['gst'] - (float)($d['cgst'] ?? 0)))));
            } else {
                $row($rate > 0 ? ('GST @ ' . $fmtRate($rate) . '%') : 'GST', $money((float)$d['gst']));
            }
        }
    }

    $boxH = 34.0;
    $boxY = $ty - $boxH - 6;
    $ops[] = ashwa_pdf_rect($R - 200, $boxY, 200, $boxH, $ink);
    $ops[] = ashwa_pdf_t('F2', 11.5, $R - 186, $boxY + 12, !empty($d['paid']) ? 'Amount paid' : 'Total due', $white);
    $ops[] = ashwa_pdf_t('F2', 11.5, $R - 14, $boxY + 12, $money((float)$d['total']), $white, 'right');

    $ops[] = ashwa_pdf_line($L, 92, $R, 92, $line, 0.8);
    $ops[] = ashwa_pdf_t('F1', 8.5, $L, 74, 'Thank you for your business! This is a computer-generated invoice and does not require a signature.', $mute);
    $q = 'Questions? ' . trim(($seller['email'] ?? '') . ' | ' . ($seller['phone'] ?? ''), ' |');
    $ops[] = ashwa_pdf_t('F1', 8.5, $L, 61, $q, $mute);
    $ops[] = ashwa_pdf_t('F1', 8, $L, 48, 'Store powered by Ashwa', $mute);

    return ashwa_pdf_build(array_values(array_filter($ops)), $images);
}

/** Build invoice payload from an order row + store settings. */
function ashwa_invoice_data_for_order(array $order, array $store): array
{
    if (!function_exists('ashwa_state_name')) {
        require_once ASHWA_ROOT . '/includes/gst-states.php';
    }
    $tax = $store['tax'] ?? [];
    $contact = $store['contact'] ?? [];
    $prefix = (string)($tax['invoicePrefix'] ?? 'INV');
    $invoiceNo = !empty($order['invoice_no']) ? (string)$order['invoice_no'] : ($prefix . '-' . $order['order_no']);
    $items = function_exists('ashwa_order_items_with_images')
        ? ashwa_order_items_with_images($order['items'] ?? '[]')
        : (json_decode((string)($order['items'] ?? '[]'), true) ?: []);
    $lines = [];
    foreach ($items as $it) {
        $lines[] = [
            'name' => (string)($it['name'] ?? 'Item'),
            'variant' => !empty($it['variant']) ? (string)$it['variant'] : null,
            'qty' => (int)($it['qty'] ?? 1),
            'price' => (float)($it['price'] ?? 0),
            'hsn' => $it['hsn'] ?? null,
            'gst_rate' => $it['gst_rate'] ?? null,
            'image' => !empty($it['image']) ? (string)$it['image'] : null,
        ];
    }
    // Logo priority: store logo → favicon → bundled Ashwa mark
    $logo = trim((string)($store['logo'] ?? ''));
    if ($logo === '') {
        $logo = trim((string)($store['storefront']['favicon'] ?? ''));
    }
    if ($logo === '') {
        // Prefer JPG — invoice PDF embeds JPEG natively after GD prep
        $jpg = ASHWA_ROOT . '/public/assets/img/ashwa-logo.jpg';
        $logo = is_file($jpg) ? $jpg : (ASHWA_ROOT . '/public/assets/img/ashwa-mark.png');
    }
    $payStatus = (string)($order['pay_status'] ?? '');
    $payMethod = (string)($order['pay_method'] ?? 'cod');
    $status = (string)($order['status'] ?? '');
    $paid = in_array($payStatus, ['paid', 'verified'], true) || ($payMethod === 'cod' && in_array($status, ['delivered', 'shipped', 'out_for_delivery'], true));
    $cod = $payMethod === 'cod' && !$paid;
    $cancelled = in_array($status, ['cancelled', 'returned'], true);
    $created = (string)($order['created_at'] ?? ashwa_now());
    try {
        $dt = new DateTime($created);
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));
        $date = $dt->format('d M Y');
    } catch (Throwable $e) {
        $date = substr($created, 0, 10);
    }
    $addr = trim((string)($order['address'] ?? ''));
    if (!empty($order['city']) || !empty($order['state']) || !empty($order['pincode'])) {
        $addr .= ($addr !== '' ? "\n" : '') . trim(implode(', ', array_filter([
            (string)($order['city'] ?? ''),
            (string)($order['state'] ?? ''),
            (string)($order['pincode'] ?? ''),
        ])));
    }
    $gst = (float)($order['gst'] ?? 0);
    $subtotal = (float)$order['subtotal'];
    $discount = (float)($order['discount'] ?? 0);
    $shipping = (float)($order['shipping'] ?? 0);
    $rate = (float)($tax['rate'] ?? 0);
    $taxable = null;
    $igst = false;
    $cgst = null;
    $sgst = null;
    $rates = [];

    $snap = null;
    if (!empty($order['tax_json'])) {
        $decoded = is_string($order['tax_json'])
            ? json_decode((string)$order['tax_json'], true)
            : $order['tax_json'];
        if (is_array($decoded)) {
            $snap = $decoded;
        }
    }
    if (!$snap && $gst > 0 && !empty($tax['gstin'])) {
        $stateCode = (string)($order['state'] ?? '');
        if ($stateCode !== '' && !preg_match('/^\d{2}$/', $stateCode) && function_exists('ashwa_state_name')) {
            foreach (ASHWA_GST_STATES as [$c, $n]) {
                if (strcasecmp($n, $stateCode) === 0) {
                    $stateCode = $c;
                    break;
                }
            }
        }
        $breakLines = [];
        foreach ($lines as $it) {
            $breakLines[] = [
                'price' => (float)$it['price'],
                'qty' => (int)$it['qty'],
                'gst_rate' => $it['gst_rate'] ?? null,
            ];
        }
        $snap = ashwa_tax_breakdown($tax, $breakLines, $subtotal, $discount, $shipping, preg_match('/^\d{2}$/', $stateCode) ? $stateCode : null);
    }
    if ($snap) {
        $taxable = (float)($snap['taxable'] ?? 0);
        $gst = (float)($snap['gst'] ?? $gst);
        $rate = (float)($snap['rate'] ?? $rate);
        $igst = !empty($snap['igst']);
        $cgst = isset($snap['cgst']) ? (float)$snap['cgst'] : null;
        $sgst = isset($snap['sgst']) ? (float)$snap['sgst'] : null;
        $rates = is_array($snap['rates'] ?? null) ? $snap['rates'] : [];
    } elseif ($gst > 0 && $rate > 0) {
        $taxable = !empty($tax['inclusive'])
            ? round($subtotal - $gst, 2)
            : round($subtotal - $discount, 2);
    }

    $pos = null;
    if (!empty($order['state'])) {
        $pos = (string)$order['state'];
        if (function_exists('ashwa_state_name')) {
            $posLabel = ashwa_state_name((string)$order['state']);
            $pos = preg_match('/^\d{2}$/', (string)$order['state'])
                ? $posLabel . ' (' . $order['state'] . ')'
                : $posLabel;
        }
    }
    return [
        'number' => $invoiceNo,
        'date' => $date,
        'paid' => $paid && !$cancelled,
        'cod' => $cod && !$cancelled,
        'cancelled' => $cancelled,
        'logo' => $logo !== '' ? $logo : null,
        'seller' => [
            'name' => (string)($store['name'] ?? 'Store'),
            'legalName' => (string)($tax['legalName'] ?? $store['name'] ?? 'Store'),
            'address' => (string)($contact['address'] ?? ''),
            'phone' => (string)($contact['phone'] ?? ''),
            'email' => (string)($contact['email'] ?? ''),
            'gstin' => (string)($tax['gstin'] ?? ''),
            'hsn' => (string)($tax['hsn'] ?? ''),
        ],
        'buyer' => [
            'name' => (string)$order['name'],
            'phone' => (string)($order['phone'] ?? ''),
            'email' => (string)($order['email'] ?? ''),
            'address' => $addr,
            'gstin' => (string)($order['gstin'] ?? ''),
            'company' => (string)($order['buyer_company'] ?? ''),
        ],
        'items' => $lines,
        'subtotal' => $subtotal,
        'shipping' => $shipping,
        'discount' => $discount,
        'gst' => $gst,
        'taxable' => $taxable,
        'rate' => $rate,
        'igst' => $igst,
        'cgst' => $cgst,
        'sgst' => $sgst,
        'rates' => $rates,
        'total' => (float)($order['total'] ?? $order['subtotal']),
        'coupon' => $order['coupon_code'] ?? null,
        'method' => $payMethod,
        'utr' => $order['utr'] ?? null,
        'orderNo' => (string)$order['order_no'],
        'pos' => $pos,
    ];
}
