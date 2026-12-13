<?php
declare(strict_types=1);

/** Shared return-window helpers — port of Vishnuit src/lib/returns.ts */

function ashwa_return_reasons(): array
{
    return [
        'size' => 'Wrong size or fit',
        'damaged' => 'Damaged or defective',
        'not_as_described' => 'Not as described',
        'changed_mind' => 'Changed my mind',
        'mistake' => 'Ordered by mistake',
        'other' => 'Other',
    ];
}

function ashwa_return_policy(?array $shipping = null): array
{
    $shipping = $shipping ?? (ashwa_store_settings()['storefront']['shipping'] ?? []);
    $ret = is_array($shipping['returns'] ?? null) ? $shipping['returns'] : [];
    $days = (int)($ret['days'] ?? 7);
    if ($days < 1) {
        $days = 1;
    }
    if ($days > 60) {
        $days = 60;
    }
    return ['on' => !empty($ret['on']), 'days' => $days];
}

function ashwa_return_reason_label(string $id): string
{
    $map = ashwa_return_reasons();
    return $map[$id] ?? $id;
}

/** @param list<array{s?:string,at?:string}> $log */
function ashwa_delivered_at(array $log, ?string $fallback = null): ?int
{
    for ($i = count($log) - 1; $i >= 0; $i--) {
        if (($log[$i]['s'] ?? '') === 'delivered' && !empty($log[$i]['at'])) {
            $t = strtotime((string)$log[$i]['at']);
            return $t ?: null;
        }
    }
    if ($fallback) {
        $t = strtotime($fallback);
        return $t ?: null;
    }
    return null;
}

/**
 * @param list<array{s?:string,at?:string,reason?:string,message?:string}> $log
 * @return array{ok:true,left:int,deadline:int}|array{ok:false,why:string}
 */
function ashwa_can_request_return(string $status, array $policy, array $log, ?string $createdAt = null): array
{
    if (empty($policy['on'])) {
        return ['ok' => false, 'why' => 'Returns are turned off for this store.'];
    }
    if ($status === 'return_requested') {
        return ['ok' => false, 'why' => 'You already requested a return.'];
    }
    if ($status === 'returned') {
        return ['ok' => false, 'why' => 'This order was already returned.'];
    }
    if ($status !== 'delivered') {
        return ['ok' => false, 'why' => 'Returns open only after delivery.'];
    }
    $when = ashwa_delivered_at($log, $createdAt);
    if (!$when) {
        return ['ok' => false, 'why' => 'Delivery date missing.'];
    }
    $deadline = $when + ((int)$policy['days'] * 86400);
    $left = (int)ceil(($deadline - time()) / 86400);
    if ($left < 1) {
        return ['ok' => false, 'why' => 'Return window of ' . (int)$policy['days'] . ' days has ended.'];
    }
    return ['ok' => true, 'left' => $left, 'deadline' => $deadline];
}
