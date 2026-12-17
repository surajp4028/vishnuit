<?php
declare(strict_types=1);

function razorpay_settings(array $store): array
{
    $raw = $store['payments']['razorpay'] ?? [];
    return is_array($raw) ? $raw : [];
}

function razorpay_ready(array $store): ?array
{
    $rzp = razorpay_settings($store);
    if (empty($rzp['on']) || empty($rzp['key_id']) || empty($rzp['key_secret'])) {
        return null;
    }
    $secret = function_exists('ashwa_decrypt') ? ashwa_decrypt((string)$rzp['key_secret']) : '';
    if ($secret === '') {
        return null;
    }
    return ['key_id' => (string)$rzp['key_id'], 'secret' => $secret];
}

function razorpay_create_order(int $amountPaise, string $receipt, string $keyId, string $secret): array
{
    $payload = json_encode([
        'amount' => $amountPaise,
        'currency' => 'INR',
        'receipt' => $receipt,
        'notes' => ['store' => 'ashwa', 'order' => $receipt],
        'payment_capture' => 1,
    ], JSON_UNESCAPED_UNICODE);
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Basic ' . base64_encode($keyId . ':' . $secret),
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$raw, true) ?: [];
    if ($code < 200 || $code >= 300 || empty($json['id'])) {
        throw new RuntimeException((string)($json['error']['description'] ?? 'Razorpay order failed'));
    }
    return [
        'id' => (string)$json['id'],
        'amount' => (int)$json['amount'],
        'currency' => (string)($json['currency'] ?? 'INR'),
    ];
}

function razorpay_verify_signature(string $orderId, string $paymentId, string $signature, string $secret): bool
{
    $expected = hash_hmac('sha256', $orderId . '|' . $paymentId, $secret);
    return hash_equals($expected, $signature);
}

ashwa_add_filter('ashwa_payment_methods', static function (array $methods, array $store): array {
    if (razorpay_ready($store)) {
        $methods[] = [
            'id' => 'razorpay',
            'label' => 'Pay online',
            'detail' => 'UPI, cards, net banking',
            'icon' => 'credit-card',
            'cta' => 'Pay',
        ];
    }
    return $methods;
});

ashwa_add_filter('ashwa_pay_method_labels', static function (array $labels): array {
    $labels['razorpay'] = 'Online (Razorpay)';
    return $labels;
});

ashwa_add_filter('ashwa_shipping_rate_rows', static function (array $rows): array {
    $rows[] = [
        'field' => 'ship_rzp',
        'key' => 'razorpay',
        'label' => 'Online (Razorpay)',
        'detail' => 'Cards, UPI, net banking',
    ];
    return $rows;
});

ashwa_add_filter('ashwa_shipping_zone_presets', static function (array $zones): array {
    foreach ($zones as $i => $zone) {
        if (!is_array($zone)) {
            continue;
        }
        if (!isset($zone['razorpay'])) {
            $zones[$i]['razorpay'] = (float)($zone['upi'] ?? 0);
        }
    }
    return $zones;
});

ashwa_add_filter('ashwa_csp_sources', static function (array $csp): array {
    foreach ([
        'script-src' => 'https://checkout.razorpay.com',
        'connect-src' => 'https://api.razorpay.com',
        'frame-src' => 'https://checkout.razorpay.com',
    ] as $key => $host) {
        $csp[$key][] = $host;
        if ($key === 'connect-src') {
            $csp[$key][] = 'https://lumberjack.razorpay.com';
        }
        if ($key === 'frame-src') {
            $csp[$key][] = 'https://api.razorpay.com';
        }
    }
    return $csp;
});

ashwa_add_filter('ashwa_checkout_gateway', static function ($prep, string $method, array $store, float $total, string $orderNo) {
    if ($method !== 'razorpay') {
        return $prep;
    }
    $creds = razorpay_ready($store);
    if (!$creds) {
        return ['ok' => false, 'error' => 'Online payment is not available.'];
    }
    try {
        $rzp = razorpay_create_order((int)round($total * 100), $orderNo, $creds['key_id'], $creds['secret']);
    } catch (Throwable $e) {
        error_log('[ashwa] razorpay: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Online payment is unavailable right now. Please choose another payment method.'];
    }
    return [
        'ok' => true,
        'order_ref' => $rzp['id'],
        'defer_coupon' => true,
        'gateway' => [
            'id' => 'razorpay',
            'keyId' => $creds['key_id'],
            'orderId' => $rzp['id'],
            'amount' => $rzp['amount'],
            'currency' => $rzp['currency'],
        ],
    ];
});

/** Settle an authenticated capture once, including its coupon usage. */
function razorpay_settle_capture(array $payment): ?array
{
    if (($payment['status'] ?? '') !== 'captured' || ($payment['currency'] ?? '') !== 'INR'
        || empty($payment['order_id']) || empty($payment['id'])) return null;
    $db = ashwa_db();
    $orders = ashwa_table('orders');
    $db->beginTransaction();
    try {
        $order = ashwa_fetch("SELECT * FROM `{$orders}` WHERE rzp_order_id=? AND pay_method='razorpay' FOR UPDATE", [$payment['order_id']]);
        if (!$order || (int)round((float)$order['total'] * 100) !== (int)($payment['amount'] ?? -1)
            || $order['status'] === 'cancelled' || !in_array($order['pay_status'], ['pending', 'paid'], true)
            || ($order['pay_status'] === 'paid' && $order['utr'] !== $payment['id'])) {
            $db->rollBack();
            return null;
        }
        if ($order['pay_status'] === 'pending') {
            ashwa_exec("UPDATE `{$orders}` SET pay_status='paid', utr=? WHERE id=?", [$payment['id'], $order['id']]);
            if (!empty($order['coupon_code'])) {
                ashwa_exec('UPDATE `' . ashwa_table('coupons') . '` SET used_count=used_count+1 WHERE code=?', [$order['coupon_code']]);
            }
            $order['pay_status'] = 'paid';
            $order['utr'] = $payment['id'];
        }
        $db->commit();
        return $order;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        throw $e;
    }
}

ashwa_add_filter('ashwa_gateway_refund', static function ($handled, array $order, float $amount) {
    if ($handled !== null || (string)($order['pay_method'] ?? '') !== 'razorpay') {
        return $handled;
    }
    $payId = (string)($order['utr'] ?? '');
    if ($payId === '' || !preg_match('/^pay_[a-zA-Z0-9]+$/D', $payId)) {
        return ['ok' => false, 'error' => 'No Razorpay payment ID on this order.'];
    }
    $creds = razorpay_ready(ashwa_store_settings());
    if (!$creds) {
        return ['ok' => false, 'error' => 'Razorpay keys are missing.'];
    }
    $paise = (int)round($amount * 100);
    if ($paise < 100) {
        return ['ok' => false, 'error' => 'Razorpay refunds start at ₹1.00.'];
    }
    $ch = curl_init('https://api.razorpay.com/v1/payments/' . rawurlencode($payId) . '/refund');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_USERPWD => $creds['key_id'] . ':' . $creds['secret'],
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['amount' => $paise, 'speed' => 'normal'], JSON_UNESCAPED_UNICODE),
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $json = json_decode((string)$raw, true) ?: [];
    if ($code < 200 || $code >= 300 || empty($json['id'])) {
        return ['ok' => false, 'error' => (string)($json['error']['description'] ?? 'Razorpay did not accept the refund.')];
    }
    return ['ok' => true, 'id' => (string)$json['id'], 'provider' => 'razorpay'];
});

ashwa_add_action('ashwa_api_dispatch', static function (string $action, string $method): void {
    if ($action === 'razorpay-webhook' && $method === 'POST') {
        $raw = file_get_contents('php://input', false, null, 0, 262145);
        $secret = defined('ASHWA_RAZORPAY_WEBHOOK_SECRET') ? ASHWA_RAZORPAY_WEBHOOK_SECRET : '';
        if (!$secret || !is_string($raw) || strlen($raw) > 262144
            || !hash_equals(hash_hmac('sha256', $raw, $secret), (string)($_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? ''))) {
            ashwa_json(['error' => 'Invalid webhook signature.'], 403);
        }
        $event = json_decode($raw, true);
        if (($event['event'] ?? '') === 'payment.captured' && !razorpay_settle_capture($event['payload']['payment']['entity'] ?? [])) {
            ashwa_json(['error' => 'Capture does not match a pending order.'], 409);
        }
        ashwa_json(['ok' => true]);
    }
    if ($action !== 'verify') return;
    if ($method !== 'POST') ashwa_json(['error' => 'Method not allowed.'], 405);
    $body = ashwa_api_json_body();
    ashwa_api_require_csrf($body);
    $ref = (string)($body['razorpay_order_id'] ?? '');
    $payId = (string)($body['razorpay_payment_id'] ?? '');
    if (empty($_SESSION['gateway_orders'][$ref]) || time() - $_SESSION['gateway_orders'][$ref] > 86400) {
        ashwa_json(['error' => 'Checkout session expired.'], 403);
    }
    $creds = razorpay_ready(ashwa_store_settings());
    if (!$creds || !preg_match('/^pay_[a-zA-Z0-9]+$/D', $payId)
        || !razorpay_verify_signature($ref, $payId, (string)($body['razorpay_signature'] ?? ''), $creds['secret'])) {
        ashwa_json(['error' => 'Payment verification failed.'], 403);
    }
    $ch = curl_init('https://api.razorpay.com/v1/payments/' . rawurlencode($payId));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_USERPWD => $creds['key_id'] . ':' . $creds['secret'], CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
    $payment = json_decode((string)curl_exec($ch), true);
    $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($status !== 200 || ($payment['order_id'] ?? '') !== $ref || ($payment['id'] ?? '') !== $payId
        || !($order = razorpay_settle_capture($payment))) {
        ashwa_json(['error' => 'Payment confirmation pending. Check the order before paying again.'], 409);
    }
    ashwa_json(['ok' => true, 'downloads' => ashwa_order_downloads($order), 'downloadsPending' => false]);
});

ashwa_add_action('ashwa_enqueue_scripts', static function (): void {
    static $done = false;
    if ($done) {
        return;
    }
    $js = __DIR__ . '/checkout.js';
    if (!is_file($js)) {
        return;
    }
    $done = true;
    echo '<script>' . file_get_contents($js) . '</script>';
});

ashwa_add_filter('ashwa_settings_payments_embed', static function (string $html, array $payments): string {
    $rzp = is_array($payments['razorpay'] ?? null) ? $payments['razorpay'] : [];
    $card = ashwa_ui_card();
    $input = ashwa_ui_input();
    $label = ashwa_ui_label();
    $on = !empty($rzp['on']);
    $html .= '<div class="' . e($card) . ' space-y-3 p-5" data-rzp-embed>'
        . '<input type="hidden" name="rzp_embed" value="1">'
        . '<div class="flex items-start justify-between gap-3">'
        . '<div><p class="text-[11px] font-bold uppercase tracking-[0.14em] text-muted">Added by Razorpay</p>'
        . '<p class="font-display text-lg font-bold">Online checkout</p>'
        . '<p class="text-sm text-muted">This block is embedded here while the Razorpay plugin is active. Cards, UPI, and netbanking use this store’s Razorpay account.</p></div>'
        . '</div>'
        . ashwa_ui_toggle([
            'name' => 'rzp_on',
            'checked' => $on,
            'label' => 'Accept Razorpay',
            'sub' => $on ? 'Shoppers can pay online at checkout' : 'Off — online checkout stays hidden',
            'attrs' => 'data-rzp-toggle',
        ])
        . '<div class="' . ($on ? '' : 'hidden ') . 'grid gap-3 sm:grid-cols-2" data-rzp-fields>'
        . '<div><label class="' . e($label) . '">Key ID</label><input name="rzp_key" value="' . e((string)($rzp['key_id'] ?? '')) . '" placeholder="rzp_live_…" class="' . e($input) . '" autocomplete="off"></div>'
        . '<div><label class="' . e($label) . '">Key secret</label>'
        . '<span class="mb-1.5 block text-xs text-muted">' . (!empty($rzp['key_secret']) ? 'Saved and hidden. Type a new secret to replace it.' : 'Stored encrypted. Leave blank to keep the saved secret.') . '</span>'
        . '<input type="password" name="rzp_secret" autocomplete="new-password" class="' . e($input) . '"></div>'
        . '</div></div>';
    return $html;
});

ashwa_add_filter('ashwa_settings_payments_save', static function (array $payments): array {
    if (empty($_POST['rzp_embed'])) {
        return $payments;
    }
    $existing = is_array($payments['razorpay'] ?? null) ? $payments['razorpay'] : [];
    $secret = ashwa_str($_POST['rzp_secret'] ?? '', 80);
    $payments['razorpay'] = [
        'on' => !empty($_POST['rzp_on']),
        'key_id' => ashwa_str($_POST['rzp_key'] ?? '', 60),
        'key_secret' => $secret !== '' ? ashwa_encrypt($secret) : (string)($existing['key_secret'] ?? ''),
    ];
    return $payments;
});
