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
