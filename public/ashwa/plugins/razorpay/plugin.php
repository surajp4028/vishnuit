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

ashwa_add_action('ashwa_api_dispatch', static function (string $action, string $method): void {
    if ($action !== 'verify') {
        return;
    }
    $store = ashwa_store_settings();
    $creds = razorpay_ready($store);
    $body = ashwa_api_json_body();
    $ot = ashwa_table('orders');
    if ($method === 'POST') {
        if (!$creds) {
            ashwa_json(['error' => 'Order not found.'], 404);
        }
        $rzpOrderId = (string)($body['razorpay_order_id'] ?? '');
        $payId = (string)($body['razorpay_payment_id'] ?? '');
        $sig = (string)($body['razorpay_signature'] ?? '');
        $o = ashwa_fetch("SELECT id, pay_status, status FROM `{$ot}` WHERE rzp_order_id=? LIMIT 1", [$rzpOrderId]);
        if (!$o) {
            ashwa_json(['error' => 'Order not found.'], 404);
        }
        if (($o['pay_status'] ?? '') === 'paid') {
            $paidOrder = ashwa_fetch("SELECT * FROM `{$ot}` WHERE id=?", [(int)$o['id']]);
            ashwa_json([
                'ok' => true,
                'downloads' => $paidOrder ? ashwa_order_downloads($paidOrder) : [],
                'downloadsPending' => false,
            ]);
        }
        if (($o['pay_status'] ?? '') !== 'pending' || ($o['status'] ?? '') === 'cancelled') {
            ashwa_json(['error' => "This order can't be paid any more."], 409);
        }
        if (!razorpay_verify_signature($rzpOrderId, $payId, $sig, $creds['secret'])) {
            ashwa_json(['error' => 'Payment could not be verified.'], 400);
        }
        $full = ashwa_fetch("SELECT coupon_code FROM `{$ot}` WHERE id=?", [(int)$o['id']]);
        ashwa_exec(
            "UPDATE `{$ot}` SET pay_status='paid', utr=? WHERE id=? AND pay_status='pending'",
            [substr($payId, 0, 40), (int)$o['id']]
        );
        if (!empty($full['coupon_code'])) {
            ashwa_exec(
                'UPDATE `' . ashwa_table('coupons') . '` SET used_count = used_count + 1 WHERE code=?',
                [(string)$full['coupon_code']]
            );
        }
        $paidOrder = ashwa_fetch("SELECT * FROM `{$ot}` WHERE id=?", [(int)$o['id']]);
        ashwa_json([
            'ok' => true,
            'downloads' => $paidOrder ? ashwa_order_downloads($paidOrder) : [],
            'downloadsPending' => false,
        ]);
    }
    if ($method === 'DELETE') {
        $rzpOrderId = (string)($body['razorpay_order_id'] ?? '');
        $o = ashwa_fetch(
            "SELECT id FROM `{$ot}` WHERE rzp_order_id=? AND pay_method='razorpay' AND pay_status='pending' AND status='new' LIMIT 1",
            [$rzpOrderId]
        );
        if ($o) {
            ashwa_exec(
                "UPDATE `{$ot}` SET status='cancelled', pay_status='failed' WHERE id=? AND status='new' AND pay_status='pending'",
                [(int)$o['id']]
            );
        }
        ashwa_json(['ok' => true]);
    }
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
