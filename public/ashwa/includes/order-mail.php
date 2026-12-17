<?php
declare(strict_types=1);

/**
 * Buyer-facing order emails (place + status / payment updates) via editable templates.
 */

function ashwa_order_mail_store_name(): string
{
    $store = function_exists('ashwa_store_settings') ? ashwa_store_settings() : [];
    return (string)($store['name'] ?? ashwa_option('store_name', 'Store'));
}

function ashwa_order_mail_track_url(string $orderNo, ?string $email = null): string
{
    $q = ['o' => $orderNo];
    if ($email) {
        $q['email'] = $email;
    }
    return ashwa_url('track?' . http_build_query($q));
}

/**
 * @param array<string,mixed> $order
 */
function ashwa_mail_abs_media(string $path): string
{
    $url = function_exists('ashwa_media_url') ? (string)(ashwa_media_url($path) ?: '') : '';
    if ($url === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $url)) {
        return $url;
    }
    $base = rtrim(ashwa_base_url(), '/');
    $basePath = rtrim((string)(parse_url($base, PHP_URL_PATH) ?: ''), '/');
    // Media URLs already include the store folder, so prepend only the origin.
    if ($basePath !== '' && str_starts_with($url, '/')) {
        $origin = preg_replace('#^(https?://[^/]+).*$#', '$1', $base) ?: $base;
        if ($url === $basePath || str_starts_with($url, $basePath . '/')) {
            return $origin . $url;
        }
        return $base . $url;
    }
    return $base . (str_starts_with($url, '/') ? $url : '/' . $url);
}

function ashwa_mail_image_path(string $path): bool
{
    return (bool)preg_match('/\.(jpe?g|png|webp|gif|avif)(\?|$)/i', $path);
}

/**
 * Compact order list with product photos, totals and delivery address.
 *
 * @param array<string,mixed> $order
 */
function ashwa_mail_order_items_html(array $order): string
{
    $items = $order['items'] ?? [];
    if ((!is_array($items) || !$items) && !empty($order['order_no']) && function_exists('ashwa_fetch')) {
        $row = ashwa_fetch('SELECT * FROM `' . ashwa_table('orders') . '` WHERE order_no=? LIMIT 1', [(string)$order['order_no']]);
        if (is_array($row)) {
            $order = array_merge($row, $order);
            $items = $row['items'] ?? [];
        }
    }
    if (function_exists('ashwa_order_items_with_images')) {
        $items = ashwa_order_items_with_images(is_array($items) ? $items : (string)$items);
    } elseif (is_string($items)) {
        $items = json_decode($items, true) ?: [];
    }
    if (!is_array($items) || !$items) {
        return '';
    }

    $rows = '';
    foreach ($items as $it) {
        if (!is_array($it)) {
            continue;
        }
        $name = trim((string)($it['name'] ?? 'Item')) ?: 'Item';
        $qty = max(1, (int)($it['qty'] ?? 1));
        $price = (float)($it['price'] ?? 0);
        $variant = trim((string)($it['variant'] ?? ''));
        $path = trim((string)($it['image'] ?? ''));
        if ($path !== '' && !ashwa_mail_image_path($path) && !empty($it['id']) && function_exists('ashwa_fetch')) {
            $prod = ashwa_fetch('SELECT images FROM `' . ashwa_table('products') . '` WHERE id=? LIMIT 1', [(int)$it['id']]);
            $imgs = ashwa_image_keys($prod['images'] ?? '[]');
            $path = '';
            foreach ($imgs as $img) {
                if (is_string($img) && ashwa_mail_image_path($img)) {
                    $path = $img;
                    break;
                }
            }
        }
        if ($path !== '' && !ashwa_mail_image_path($path) && !preg_match('#^https?://#i', $path)) {
            $path = '';
        }
        $src = $path !== '' ? ashwa_mail_abs_media($path) : '';
        $letter = e(mb_strtoupper(mb_substr($name, 0, 1)));
        $thumb = $src !== ''
            ? '<img src="' . e($src) . '" alt="' . e($name) . '" width="72" height="90" style="display:block;width:72px;height:90px;object-fit:cover;background:#f4f4f4;border:0;border-radius:0">'
            : '<div style="width:72px;height:90px;background:#f4f4f4;color:#9a9a9a;font-size:18px;font-weight:700;line-height:90px;text-align:center;border-radius:0">' . $letter . '</div>';
        $rows .= '<tr>'
            . '<td width="84" style="padding:14px 12px 14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1">' . $thumb . '</td>'
            . '<td style="padding:14px 0;vertical-align:top;border-bottom:1px solid #f1f1f1">'
            . '<div style="font-size:13px;color:#8a8a8a">' . e(ashwa_rupee($price)) . '</div>'
            . '<div style="margin-top:3px;font-size:13px;color:#222;line-height:1.35">' . e($name) . '</div>'
            . ($variant !== '' ? '<div style="margin-top:3px;font-size:12px;color:#8a8a8a">' . e($variant) . '</div>' : '')
            . '<div style="margin-top:2px;font-size:12px;color:#8a8a8a">Qty: ' . $qty . '</div>'
            . '</td>'
            . '</tr>';
        $count = ($count ?? 0) + $qty;
    }
    if ($rows === '') {
        return '';
    }
    $count = (int)($count ?? 0);
    $heading = '<p style="margin:0 0 2px;font-size:13px;font-weight:800;letter-spacing:1.1px;text-transform:uppercase;color:#111">' . $count . ' ' . ($count === 1 ? 'Item' : 'Items') . '</p>';

    $money = static function ($v): string {
        return ashwa_rupee((float)$v);
    };
    $line = static function (string $label, string $value, bool $strong = false) {
        $w = $strong ? '700' : '500';
        return '<tr><td style="padding:9px 12px 9px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:#9a9a9a;font-weight:700">' . $label . '</td><td style="padding:9px 0;border-bottom:1px solid #f1f1f1;text-align:right;font-size:13px;color:#222;font-weight:' . $w . '">' . $value . '</td></tr>';
    };
    $totals = '';
    if (isset($order['subtotal'])) {
        $totals .= $line('Subtotal', e($money($order['subtotal'])));
    }
    if ((float)($order['discount'] ?? 0) > 0) {
        $code = trim((string)($order['coupon_code'] ?? ''));
        $totals .= $line('Discount' . ($code !== '' ? ' (' . e($code) . ')' : ''), '− ' . e($money($order['discount'])));
    }
    if (isset($order['shipping']) && (float)$order['shipping'] > 0) {
        $totals .= $line('Shipping', e($money($order['shipping'])));
    } elseif (isset($order['shipping'])) {
        $totals .= $line('Shipping', 'Free');
    }
    if ((float)($order['gst'] ?? 0) > 0) {
        $totals .= $line('GST', e($money($order['gst'])));
    }
    if (isset($order['total'])) {
        $totals .= $line('Total', e($money($order['total'])), true);
    }

    $addr = trim((string)($order['address'] ?? ''));
    $city = trim((string)($order['city'] ?? ''));
    $pin = trim((string)($order['pincode'] ?? ''));
    $addrHtml = '';
    if ($addr !== '' && strcasecmp($addr, 'Digital delivery') !== 0) {
        $bits = $addr;
        if ($city !== '' && $city !== '—' && !str_contains($bits, $city)) {
            $bits .= ', ' . $city;
        }
        if ($pin !== '' && $pin !== '000000' && !str_contains($bits, $pin)) {
            $bits .= ' ' . $pin;
        }
        $addrHtml = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:4px"><tr><td style="padding:11px 12px 0 0;font-size:11px;letter-spacing:1.1px;text-transform:uppercase;color:#9a9a9a;font-weight:700;vertical-align:top;width:46%">Delivery</td><td style="padding:11px 0 0;font-size:13px;color:#222;text-align:right;vertical-align:top">' . e($bits) . '</td></tr></table>';
    }

    return $heading
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0">' . $rows . '</table>'
        . ($totals !== '' ? '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:4px 0 0">' . $totals . '</table>' : '')
        . $addrHtml;
}

function ashwa_mail_preview_items_html(): string
{
    $img = '';
    if (function_exists('ashwa_fetch')) {
        $rows = ashwa_fetch_all('SELECT id, name, price, images FROM `' . ashwa_table('products') . '` WHERE images IS NOT NULL AND images<>\'[]\' ORDER BY id ASC LIMIT 8') ?: [];
        foreach ($rows as $p) {
            $imgs = ashwa_image_keys($p['images'] ?? '[]');
            foreach ($imgs as $one) {
                if (is_string($one) && ashwa_mail_image_path($one)) {
                    $img = $one;
                    $name = (string)$p['name'];
                    $price = (float)$p['price'];
                    break 2;
                }
            }
        }
    }
    $items = [[
        'id' => 0,
        'name' => $name ?? 'Silk saree',
        'qty' => 1,
        'price' => $price ?? 2499,
        'variant' => null,
        'image' => $img,
    ], [
        'id' => 0,
        'name' => 'Matching dupatta',
        'qty' => 2,
        'price' => 499,
        'variant' => 'Ivory',
        'image' => $img,
    ]];
    return ashwa_mail_order_items_html([
        'items' => $items,
        'subtotal' => 3497,
        'discount' => 200,
        'coupon_code' => 'FESTIVE',
        'shipping' => 0,
        'gst' => 0,
        'total' => 3297,
        'address' => '12 Lake Road',
        'city' => 'Jaipur',
        'pincode' => '302001',
    ]);
}

function ashwa_order_buyer_email(array $order): ?string
{
    $email = strtolower(trim((string)($order['email'] ?? '')));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return null;
    }
    return $email;
}

/**
 * @param array<string,mixed> $order
 */
function ashwa_notify_order_placed(array $order): bool
{
    $to = ashwa_order_buyer_email($order);
    if (!$to) {
        return false;
    }
    $no = (string)($order['order_no'] ?? '');
    $total = ashwa_rupee((float)($order['total'] ?? 0));
    $method = strtoupper((string)($order['pay_method'] ?? ''));
    $pendingDigital = function_exists('ashwa_order_has_pending_digital') && ashwa_order_has_pending_digital($order);
    $extra = $pendingDigital
        ? '<p style="margin:10px 0 0;padding:8px 10px;background:#fff8e6;border:1px solid #f3e0b0;border-radius:0;color:#92400e;font-size:12px">Digital downloads unlock after payment is confirmed.</p>'
        : '';
    $vars = array_merge(ashwa_mail_store_vars(), ashwa_mail_customer_vars($order), [
        'order_no' => $no,
        'order_total' => $total,
        'pay_method' => $method,
        'track_url' => ashwa_order_mail_track_url($no, $to),
        'extra_html' => $extra,
        'order_items_html' => ashwa_mail_order_items_html($order),
    ]);
    $expires = time() + 7 * 86400;
    $invoiceUrl = ashwa_url('invoice/' . rawurlencode($no) . '.pdf?' . http_build_query([
        'expires' => $expires, 'signature' => ashwa_invoice_signature($no, $expires),
    ]));
    $vars['extra_html'] .= '<p><a href="' . e($invoiceUrl) . '">Download your invoice</a> (valid for seven days).</p>';
    $rendered = ashwa_mail_render('order_placed', $vars);
    if ($rendered === null) {
        return false;
    }
    return ashwa_mail($to, $rendered['subject'], $rendered['html'], $rendered['text']);
}

/**
 * @param array<string,mixed> $order Fresh order row after update
 */
function ashwa_notify_order_status(array $order, string $prevStatus, string $newStatus): bool
{
    if ($prevStatus === $newStatus) {
        return false;
    }
    $to = ashwa_order_buyer_email($order);
    if (!$to) {
        return false;
    }
    $no = (string)($order['order_no'] ?? '');
    $label = ashwa_order_label($newStatus);
    $ship = !empty($order['ship']) ? (is_string($order['ship']) ? (json_decode($order['ship'], true) ?: []) : (array)$order['ship']) : [];
    $trk = is_array($ship['tracking'] ?? null) ? $ship['tracking'] : [];
    $awb = (string)($trk['number'] ?? $ship['awb'] ?? '');
    $courier = (string)($trk['courier'] ?? $ship['courier'] ?? '');
    $trkUrl = (string)($trk['url'] ?? $ship['url'] ?? '');
    $shipBit = '';
    if ($awb !== '' && in_array($newStatus, ['shipped', 'out_for_delivery', 'packed'], true)) {
        $shipBit = '<p style="margin:0 0 10px;padding:8px 10px;border:1px solid #e6e8ee;background:#f7f8fb;font-size:12px">Courier: <strong>' . e($courier !== '' ? $courier : '—') . '</strong> · AWB: <strong>' . e($awb) . '</strong>'
            . ($trkUrl !== '' ? ' · <a href="' . e($trkUrl) . '">Track shipment</a>' : '') . '</p>';
    }
    $vars = array_merge(ashwa_mail_store_vars(), ashwa_mail_customer_vars($order), [
        'order_no' => $no,
        'status_label' => $label,
        'track_url' => ashwa_order_mail_track_url($no, $to),
        'courier' => $courier,
        'awb' => $awb,
        'tracking_url' => $trkUrl,
        'ship_block_html' => $shipBit,
        'order_items_html' => ashwa_mail_order_items_html($order),
    ]);
    $rendered = ashwa_mail_render('order_status', $vars);
    if ($rendered === null) {
        return false;
    }
    return ashwa_mail($to, $rendered['subject'], $rendered['html'], $rendered['text']);
}

/**
 * @param array<string,mixed> $order
 */
function ashwa_notify_order_payment(array $order, string $prevPay, string $newPay): bool
{
    if ($prevPay === $newPay) {
        return false;
    }
    $to = ashwa_order_buyer_email($order);
    if (!$to) {
        return false;
    }
    $no = (string)($order['order_no'] ?? '');
    $labels = [
        'pending' => 'Payment pending',
        'cod' => 'Cash on delivery',
        'paid' => 'Paid',
        'verified' => 'Payment verified',
        'failed' => 'Payment failed',
        'refunded' => 'Refunded',
    ];
    $label = $labels[$newPay] ?? ucfirst($newPay);
    $downloads = [];
    if (function_exists('ashwa_order_downloads') && in_array($newPay, ['paid', 'verified'], true)) {
        $downloads = ashwa_order_downloads($order);
    }
    $dlHtml = '';
    if ($downloads) {
        $dlHtml = '<div style="margin:0 0 10px;padding:8px 10px;background:#ecfdf5;border:1px solid #ccebd9;border-radius:0"><p style="margin:0 0 6px;font-weight:700;color:#065f46;font-size:12px">Your downloads</p><ul style="margin:0;padding-left:16px">';
        foreach ($downloads as $d) {
            $dlHtml .= '<li style="margin:4px 0"><a href="' . e((string)$d['url']) . '">' . e((string)$d['name']) . '</a></li>';
        }
        $dlHtml .= '</ul></div>';
    } elseif (function_exists('ashwa_order_has_pending_digital') && ashwa_order_has_pending_digital($order)) {
        $dlHtml = '<p style="margin:0 0 10px;padding:8px 10px;background:#fff8e6;border:1px solid #f3e0b0;border-radius:0;color:#92400e;font-size:12px">Digital downloads unlock after payment is confirmed.</p>';
    }
    $vars = array_merge(ashwa_mail_store_vars(), ashwa_mail_customer_vars($order), [
        'order_no' => $no,
        'pay_label' => $label,
        'track_url' => ashwa_order_mail_track_url($no, $to),
        'downloads_html' => $dlHtml,
        'order_items_html' => ashwa_mail_order_items_html($order),
    ]);
    $rendered = ashwa_mail_render('order_payment', $vars);
    if ($rendered === null) {
        return false;
    }
    return ashwa_mail($to, $rendered['subject'], $rendered['html'], $rendered['text']);
}

/**
 * Seller alert for a new order (uses merchant_new_order template).
 *
 * @param array{order_no:string,total:float|int|string,pay_method:string,name?:string,phone?:string,email?:string} $order
 */
function ashwa_notify_merchant_new_order(string $to, array $order): bool
{
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $emailBit = trim((string)($order['email'] ?? ''));
    $vars = array_merge(ashwa_mail_store_vars(), [
        'order_no' => (string)($order['order_no'] ?? ''),
        'order_total' => is_numeric($order['total'] ?? null) ? ashwa_rupee((float)$order['total']) : (string)($order['total'] ?? ''),
        'pay_method' => (string)($order['pay_method'] ?? ''),
        'customer_name' => (string)($order['name'] ?? ''),
        'phone' => (string)($order['phone'] ?? ''),
        'customer_email' => $emailBit !== '' ? (' · ' . $emailBit) : '',
        'order_items_html' => ashwa_mail_order_items_html($order),
    ]);
    $rendered = ashwa_mail_render('merchant_new_order', $vars);
    if ($rendered === null) {
        return false;
    }
    return ashwa_mail($to, $rendered['subject'], $rendered['html'], $rendered['text']);
}
