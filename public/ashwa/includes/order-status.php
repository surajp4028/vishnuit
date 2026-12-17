<?php
declare(strict_types=1);

/** Order status labels/colors — mirror Vishnuit src/lib/order-status.ts */

function ashwa_order_flow(): array
{
    return ['new', 'confirmed', 'processing', 'packed', 'shipped', 'out_for_delivery', 'delivered'];
}

function ashwa_order_label(string $status): string
{
    static $map = [
        'new' => 'Order placed',
        'confirmed' => 'Confirmed',
        'processing' => 'Processing',
        'packed' => 'Packed',
        'shipped' => 'Shipped',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
        'return_requested' => 'Return requested',
        'returned' => 'Returned',
    ];
    if (isset($map[$status])) {
        return $map[$status];
    }
    $nice = trim(str_replace('_', ' ', $status));
    return $nice !== '' ? ucwords($nice) : 'Status unknown';
}

function ashwa_order_color(string $status): string
{
    static $map = [
        'new' => 'bg-blue-500/10 text-blue-600',
        'confirmed' => 'bg-violet-500/10 text-violet-600',
        'processing' => 'bg-indigo-500/10 text-indigo-600',
        'packed' => 'bg-cyan-500/10 text-cyan-700',
        'shipped' => 'bg-amber-500/10 text-amber-600',
        'out_for_delivery' => 'bg-orange-500/10 text-orange-600',
        'delivered' => 'bg-emerald-500/10 text-emerald-600',
        'cancelled' => 'bg-red-500/10 text-red-500',
        'return_requested' => 'bg-amber-500/10 text-amber-700',
        'returned' => 'bg-rose-500/10 text-rose-600',
    ];
    return $map[$status] ?? 'bg-foreground/10 text-foreground';
}

/**
 * @param list<array{s?:string,at?:string}> $log
 * @return array{s:string,at:?string}|null
 */
function ashwa_order_last_update(array $log, string $status, ?string $createdAt = null): ?array
{
    for ($i = count($log) - 1; $i >= 0; $i--) {
        $s = (string)($log[$i]['s'] ?? '');
        if ($s !== '') {
            return ['s' => $s, 'at' => isset($log[$i]['at']) ? (string)$log[$i]['at'] : null];
        }
    }
    if ($status !== '') {
        return ['s' => $status, 'at' => $createdAt];
    }
    return null;
}

function ashwa_order_when(?string $at): string
{
    if ($at === null || $at === '') {
        return '';
    }
    $ts = strtotime($at);
    if ($ts === false) {
        return '';
    }
    return date('d M', $ts);
}

/**
 * Decode order items and attach absolute image URLs.
 * Uses the snapshot image saved at checkout; falls back to the live product photo.
 *
 * @param list<array>|string|null $itemsJsonOrList
 * @return list<array<string,mixed>>
 */
function ashwa_order_items_with_images(array|string|null $itemsJsonOrList): array
{
    if (is_string($itemsJsonOrList) || $itemsJsonOrList === null) {
        $raw = json_decode((string)$itemsJsonOrList, true) ?: [];
    } else {
        $raw = $itemsJsonOrList;
    }
    if (!is_array($raw) || !$raw) {
        return [];
    }

    $needIds = [];
    foreach ($raw as $it) {
        if (!is_array($it)) {
            continue;
        }
        $path = trim((string)($it['image'] ?? ''));
        if ($path !== '' && !ashwa_image_keys([$path])) {
            $path = ''; // snapshot was a non-picture file (e.g. a digital product's PDF)
        }
        if ($path === '' && !empty($it['id'])) {
            $needIds[] = (int)$it['id'];
        }
    }
    $needIds = array_values(array_unique(array_filter($needIds)));
    $fallback = [];
    if ($needIds) {
        $ph = implode(',', array_fill(0, count($needIds), '?'));
        $rows = ashwa_fetch_all(
            'SELECT id, images FROM `' . ashwa_table('products') . '` WHERE id IN (' . $ph . ')',
            $needIds
        );
        foreach ($rows as $r) {
            $imgs = ashwa_image_keys($r['images'] ?? '[]');
            $first = is_array($imgs) ? ($imgs[0] ?? null) : null;
            if (is_string($first) && $first !== '') {
                $fallback[(int)$r['id']] = $first;
            }
        }
    }

    $out = [];
    foreach ($raw as $it) {
        if (!is_array($it)) {
            continue;
        }
        $path = trim((string)($it['image'] ?? ''));
        if ($path !== '' && !ashwa_image_keys([$path])) {
            $path = ''; // snapshot was a non-picture file (e.g. a digital product's PDF)
        }
        if ($path === '' && !empty($it['id'])) {
            $path = (string)($fallback[(int)$it['id']] ?? '');
        }
        $it['image'] = $path !== '' ? $path : null;
        $it['image_url'] = $path !== '' ? ashwa_media_url($path) : null;
        $out[] = $it;
    }
    return $out;
}
