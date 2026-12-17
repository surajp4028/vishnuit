<?php
declare(strict_types=1);

/**
 * Last-unit stock: lock the product row, decrement, and put stock back on cancel.
 *
 * @param list<array{id:int,qty:int,variant?:?string}> $lines
 * @return array{ok:bool,error?:string}
 */
function ashwa_inventory_reserve(array $lines): array
{
    $t = ashwa_table('products');
    $db = ashwa_db();
    $own = !$db->inTransaction();
    if ($own) {
        $db->beginTransaction();
    }
    try {
        foreach ($lines as $line) {
            $id = (int)($line['id'] ?? 0);
            $qty = max(1, (int)($line['qty'] ?? 1));
            $variant = isset($line['variant']) ? (string)$line['variant'] : '';
            if ($id < 1) {
                continue;
            }
            $prod = ashwa_fetch("SELECT id, stock, variants, product_type FROM `{$t}` WHERE id=? FOR UPDATE", [$id]);
            if (!$prod) {
                throw new RuntimeException('A product in the bag is no longer for sale.');
            }
            if ((string)($prod['product_type'] ?? '') === 'digital') {
                continue;
            }
            $ok = ashwa_inventory_take_row($prod, $qty, $variant);
            if ($ok !== true) {
                throw new RuntimeException($ok);
            }
        }
        if ($own) {
            $db->commit();
        }
        return ['ok' => true];
    } catch (Throwable $e) {
        if ($own && $db->inTransaction()) {
            $db->rollBack();
        }
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/**
 * @param list<array{id?:int,qty?:int,variant?:?string}> $lines
 */
function ashwa_inventory_release(array $lines): void
{
    $t = ashwa_table('products');
    foreach ($lines as $line) {
        $id = (int)($line['id'] ?? 0);
        $qty = max(1, (int)($line['qty'] ?? 1));
        $variant = isset($line['variant']) ? (string)$line['variant'] : '';
        if ($id < 1) {
            continue;
        }
        $prod = ashwa_fetch("SELECT id, stock, variants, product_type FROM `{$t}` WHERE id=?", [$id]);
        if (!$prod || (string)($prod['product_type'] ?? '') === 'digital') {
            continue;
        }
        ashwa_inventory_give_row($prod, $qty, $variant);
    }
}

function ashwa_inventory_take_row(array $prod, int $qty, string $variant): string|true
{
    $t = ashwa_table('products');
    $id = (int)$prod['id'];
    $variants = json_decode((string)($prod['variants'] ?? '[]'), true);
    if (!is_array($variants)) {
        $variants = [];
    }
    if ($variant !== '') {
        $found = false;
        foreach ($variants as $i => $row) {
            if (!is_array($row) || (string)($row['key'] ?? '') !== $variant) {
                continue;
            }
            $found = true;
            if (!array_key_exists('stock', $row) || $row['stock'] === null || $row['stock'] === '') {
                break;
            }
            $have = (int)$row['stock'];
            if ($have < $qty) {
                return 'That size is gone. Only ' . max(0, $have) . ' left.';
            }
            $variants[$i]['stock'] = $have - $qty;
            ashwa_exec("UPDATE `{$t}` SET variants=? WHERE id=?", [json_encode($variants, JSON_UNESCAPED_UNICODE), $id]);
            return true;
        }
        if (!$found) {
            return 'That variant is no longer available.';
        }
    }
    if ($prod['stock'] === null || $prod['stock'] === '') {
        return true;
    }
    $have = (int)$prod['stock'];
    if ($have < $qty) {
        return 'Only ' . max(0, $have) . ' left of that product.';
    }
    $n = ashwa_exec("UPDATE `{$t}` SET stock = stock - ? WHERE id=? AND stock >= ?", [$qty, $id, $qty]);
    return $n > 0 ? true : 'That product just sold out.';
}

function ashwa_inventory_give_row(array $prod, int $qty, string $variant): void
{
    $t = ashwa_table('products');
    $id = (int)$prod['id'];
    $variants = json_decode((string)($prod['variants'] ?? '[]'), true);
    if (!is_array($variants)) {
        $variants = [];
    }
    if ($variant !== '') {
        foreach ($variants as $i => $row) {
            if (!is_array($row) || (string)($row['key'] ?? '') !== $variant) {
                continue;
            }
            if (!array_key_exists('stock', $row) || $row['stock'] === null || $row['stock'] === '') {
                break;
            }
            $variants[$i]['stock'] = (int)$row['stock'] + $qty;
            ashwa_exec("UPDATE `{$t}` SET variants=? WHERE id=?", [json_encode($variants, JSON_UNESCAPED_UNICODE), $id]);
            return;
        }
    }
    if ($prod['stock'] === null || $prod['stock'] === '') {
        return;
    }
    ashwa_exec("UPDATE `{$t}` SET stock = stock + ? WHERE id=?", [$qty, $id]);
}

/** @param array<string,mixed> $order */
function ashwa_inventory_release_order(array $order): void
{
    $items = $order['items'] ?? [];
    if (is_string($items)) {
        $items = json_decode($items, true) ?: [];
    }
    if (!is_array($items) || !empty($order['_stock_released'])) {
        return;
    }
    ashwa_inventory_release($items);
}
