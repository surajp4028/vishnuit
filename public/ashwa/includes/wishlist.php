<?php
declare(strict_types=1);

/** Shopper wishlist — logged-in customers in DB, guests in the session (YITH / Shopify-app style). */

function ashwa_wishlist_customer_id(): ?int
{
    $u = function_exists('ashwa_current_user') ? ashwa_current_user() : null;
    if (!$u || (string)($u['role'] ?? '') !== 'customer') {
        return null;
    }
    return (int)$u['id'];
}

/** @return list<int> */
function ashwa_wishlist_guest_ids(): array
{
    $raw = $_SESSION['wishlist_ids'] ?? [];
    if (!is_array($raw)) {
        return [];
    }
    $ids = [];
    foreach ($raw as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $ids[] = $id;
        }
    }
    return array_values(array_unique($ids));
}

function ashwa_wishlist_guest_set(array $ids): void
{
    $clean = [];
    foreach ($ids as $id) {
        $id = (int)$id;
        if ($id > 0) {
            $clean[] = $id;
        }
        if (count($clean) >= 100) {
            break;
        }
    }
    $_SESSION['wishlist_ids'] = array_values(array_unique($clean));
}

function ashwa_wishlist_ids(int $userId): array
{
    $t = ashwa_table('wishlist_items');
    $rows = ashwa_fetch_all("SELECT product_id FROM `{$t}` WHERE user_id=? ORDER BY id DESC LIMIT 200", [$userId]);
    return array_map(static fn($r) => (int)$r['product_id'], $rows);
}

/** Current shopper: account list, or this browser's guest list. @return list<int> */
function ashwa_wishlist_current_ids(): array
{
    $uid = ashwa_wishlist_customer_id();
    return $uid !== null ? ashwa_wishlist_ids($uid) : ashwa_wishlist_guest_ids();
}

function ashwa_wishlist_products_for_ids(array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids), static fn($id) => $id > 0));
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

function ashwa_wishlist_products(int $userId): array
{
    return ashwa_wishlist_products_for_ids(ashwa_wishlist_ids($userId));
}

function ashwa_wishlist_current_products(): array
{
    return ashwa_wishlist_products_for_ids(ashwa_wishlist_current_ids());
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

/** @return array{on:bool} */
function ashwa_toggle_wishlist_current(int $productId): array
{
    $uid = ashwa_wishlist_customer_id();
    if ($uid !== null) {
        return ashwa_toggle_wishlist($uid, $productId);
    }
    $ids = ashwa_wishlist_guest_ids();
    $at = array_search($productId, $ids, true);
    if ($at !== false) {
        unset($ids[$at]);
        ashwa_wishlist_guest_set($ids);
        return ['on' => false];
    }
    if (count($ids) >= 100) {
        throw new RuntimeException('Wishlist is full (100 items). Remove something first.');
    }
    $ids[] = $productId;
    ashwa_wishlist_guest_set($ids);
    return ['on' => true];
}

/** Move this browser's guest hearts onto the customer account after login. */
function ashwa_wishlist_merge_guest(int $userId): void
{
    $guest = ashwa_wishlist_guest_ids();
    unset($_SESSION['wishlist_ids']);
    if ($userId < 1 || !$guest) {
        return;
    }
    foreach ($guest as $pid) {
        try {
            if (!ashwa_is_wished($userId, $pid)) {
                $n = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('wishlist_items') . '` WHERE user_id=?', [$userId])['n'] ?? 0);
                if ($n >= 100) {
                    break;
                }
                ashwa_exec('INSERT INTO `' . ashwa_table('wishlist_items') . '` (user_id, product_id) VALUES (?,?)', [$userId, $pid]);
            }
        } catch (Throwable) {
            // Skip a bad id; keep merging the rest.
        }
    }
}
