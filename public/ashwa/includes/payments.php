<?php
declare(strict_types=1);

/**
 * Built-in payment methods are COD and UPI.
 * Online gateways register themselves through ashwa_payment_methods.
 *
 * @return list<array{id:string,label:string,detail:string,icon:string,cta:string}>
 */
function ashwa_payment_methods(array $store): array
{
    $methods = [];
    if (!empty($store['payments']['cod'])) {
        $methods[] = [
            'id' => 'cod',
            'label' => 'Cash on delivery',
            'detail' => 'Pay when the order arrives',
            'icon' => 'banknote',
            'cta' => 'Place order',
        ];
    }
    $upi = is_array($store['payments']['upi'] ?? null) ? $store['payments']['upi'] : [];
    if (!empty($upi['on'])) {
        $methods[] = [
            'id' => 'upi',
            'label' => 'UPI transfer',
            'detail' => (string)(($upi['vpa'] ?? '') !== '' ? $upi['vpa'] : 'Scan QR and share UTR'),
            'icon' => 'smartphone',
            'cta' => 'Place order',
        ];
    }
    $filtered = ashwa_apply_filters('ashwa_payment_methods', $methods, $store);
    if (!is_array($filtered)) {
        $filtered = $methods;
    }
    $out = [];
    foreach ($filtered as $method) {
        if (!is_array($method)) {
            continue;
        }
        $id = (string)($method['id'] ?? '');
        if (!preg_match('/^[a-z][a-z0-9_]{0,24}$/', $id) || isset($out[$id])) {
            continue;
        }
        $out[$id] = [
            'id' => $id,
            'label' => (string)($method['label'] ?? $id),
            'detail' => (string)($method['detail'] ?? ''),
            'icon' => (string)($method['icon'] ?? 'credit-card'),
            'cta' => (string)($method['cta'] ?? 'Place order'),
        ];
    }
    return array_values($out);
}

/** @return array<string,string> */
function ashwa_pay_method_labels(): array
{
    $labels = ashwa_apply_filters('ashwa_pay_method_labels', [
        'cod' => 'Cash on delivery',
        'upi' => 'UPI',
    ]);
    return is_array($labels) ? $labels : [];
}

/**
 * @param array<string,mixed> $order
 * @return array{ok:bool,message?:string,error?:string}
 */
function ashwa_order_refund(array $order, float $amount): array
{
    $total = (float)($order['total'] ?? 0);
    $refunds = json_decode((string)($order['refunds'] ?? '[]'), true);
    if (!is_array($refunds)) {
        $refunds = [];
    }
    $already = 0.0;
    foreach ($refunds as $row) {
        if (is_array($row) && ($row['ok'] ?? true)) {
            $already += (float)($row['amount'] ?? 0);
        }
    }
    if ($amount <= 0) {
        $amount = $total - $already;
    }
    $amount = round($amount, 2);
    if ($amount <= 0 || $amount > ($total - $already) + 0.009) {
        return ['ok' => false, 'error' => 'Refund amount must be between ₹1 and the remaining paid total.'];
    }
    $method = (string)($order['pay_method'] ?? '');
    $pay = (string)($order['pay_status'] ?? '');
    if (!in_array($pay, ['paid', 'verified', 'refunded'], true) && $method !== 'cod') {
        return ['ok' => false, 'error' => 'Only a captured payment can be refunded at the gateway.'];
    }
    $gateway = ashwa_apply_filters('ashwa_gateway_refund', null, $order, $amount);
    $entry = [
        'at' => gmdate('c'),
        'amount' => $amount,
        'ok' => true,
        'provider' => $method,
    ];
    if (is_array($gateway)) {
        if (empty($gateway['ok'])) {
            return ['ok' => false, 'error' => (string)($gateway['error'] ?? 'Gateway refund failed.')];
        }
        $entry['id'] = (string)($gateway['id'] ?? '');
        $entry['provider'] = (string)($gateway['provider'] ?? $method);
    } elseif ($method === 'razorpay') {
        return ['ok' => false, 'error' => 'Razorpay plugin did not handle this refund.'];
    } else {
        $entry['id'] = 'manual-' . bin2hex(random_bytes(4));
        $entry['note'] = 'Recorded in Ashwa. Send the money from the original method if it was not gateway-captured.';
    }
    $refunds[] = $entry;
    $newPay = ($already + $amount) >= ($total - 0.009) ? 'refunded' : $pay;
    try {
        ashwa_exec(
            'UPDATE `' . ashwa_table('orders') . '` SET refunds=?, pay_status=? WHERE id=?',
            [json_encode($refunds, JSON_UNESCAPED_UNICODE), $newPay, (int)$order['id']]
        );
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not save refund. Run the latest database migration.'];
    }
    return ['ok' => true, 'message' => 'Refund ₹' . number_format($amount, 2) . ' saved' . (!empty($entry['id']) ? ' · ID ' . $entry['id'] : '') . '.'];
}
