<?php
declare(strict_types=1);

/** Shopper wishlist helpers (Vishnuit store_wishlists port). */

function ashwa_wishlist_ids(int $userId): array
{
    $t = ashwa_table('wishlist_items');
    $rows = ashwa_fetch_all("SELECT product_id FROM `{$t}` WHERE user_id=? ORDER BY id DESC LIMIT 200", [$userId]);
    return array_map(static fn($r) => (int)$r['product_id'], $rows);
}

function ashwa_wishlist_products(int $userId): array
{
    $ids = ashwa_wishlist_ids($userId);
    if (!$ids) {
        return [];
    }
    $pt = ashwa_table('products');
    $in = implode(',', array_fill(0, count($ids), '?'));
    $rows = ashwa_fetch_all("SELECT * FROM `{$pt}` WHERE status='active' AND id IN ({$in})", $ids);
    $map = [];
    foreach ($rows as $r) {
        $map[(int)$r['id']] = $r;
    }
    $out = [];
    foreach ($ids as $id) {
        if (isset($map[$id])) {
            $out[] = $map[$id];
        }
    }
    return $out;
}

function ashwa_is_wished(int $userId, int $productId): bool
{
    $t = ashwa_table('wishlist_items');
    return (bool)ashwa_fetch("SELECT id FROM `{$t}` WHERE user_id=? AND product_id=? LIMIT 1", [$userId, $productId]);
}

/** @return array{on:bool} */
function ashwa_toggle_wishlist(int $userId, int $productId): array
{
    $t = ashwa_table('wishlist_items');
    $hit = ashwa_fetch("SELECT id FROM `{$t}` WHERE user_id=? AND product_id=? LIMIT 1", [$userId, $productId]);
    if ($hit) {
        ashwa_exec("DELETE FROM `{$t}` WHERE id=?", [(int)$hit['id']]);
        return ['on' => false];
    }
    $n = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$t}` WHERE user_id=?", [$userId])['n'] ?? 0);
    if ($n >= 100) {
        throw new RuntimeException('Wishlist is full (100 items). Remove something first.');
    }
    ashwa_exec("INSERT INTO `{$t}` (user_id, product_id) VALUES (?,?)", [$userId, $productId]);
    return ['on' => true];
}
