<?php
declare(strict_types=1);

/**
 * Apply a coupon code to priced lines (full rules) or a bare subtotal fallback.
 * Returns [discount, freeShipping, couponHydrated|null, error|null].
 * @param list<array{id:int,price:float,qty:int,category_id?:?int,on_sale?:bool}>|null $items
 */
function ashwa_apply_coupon(string $code, float $subtotal, ?array $items = null, ?string $phone = null): array
{
    $code = strtoupper(trim($code));
    if ($code === '') {
        return [0.0, false, null, null];
    }
    if ($items === null) {
        $items = [['id' => 0, 'price' => $subtotal, 'qty' => 1]];
    }
    $applied = ashwa_apply_coupon_full($code, $items, $phone);
    if (isset($applied['error'])) {
        return [0.0, false, null, (string)$applied['error']];
    }
    return [
        (float)$applied['discount'],
        !empty($applied['freeShipping']),
        $applied['coupon'],
        null,
    ];
}

/** @return array{lines:array<int,array>,subtotal:float}|null */
function ashwa_cart_lines_from_json(array $itemsRaw): ?array
{
    $lines = [];
    $subtotal = 0.0;
    foreach ($itemsRaw as $row) {
        $id = (int)($row['id'] ?? 0);
        $qty = max(1, (int)($row['qty'] ?? 1));
        $prod = ashwa_fetch('SELECT * FROM `' . ashwa_table('products') . "` WHERE id=? AND status='active'", [$id]);
        if (!$prod) {
            continue;
        }
        $type = (string)($prod['product_type'] ?? 'simple');
        if (!in_array($type, ashwa_product_types(), true)) {
            $type = 'simple';
        }
        // Affiliate never sells through Ashwa checkout (Woo external product).
        if ($type === 'affiliate') {
            continue;
        }
        // Digital goods: quantity is always 1 (Woo / Shopify digital).
        if ($type === 'digital') {
            $qty = 1;
        }
        $price = (float)$prod['price'];
        $variantKey = isset($row['variant']) ? (string)$row['variant'] : '';
        $variants = json_decode($prod['variants'] ?? '[]', true) ?: [];
        if ($type === 'variable' && $variantKey !== '' && is_array($variants)) {
            foreach ($variants as $v) {
                if (!is_array($v) || (string)($v['key'] ?? '') !== $variantKey) {
                    continue;
                }
                if (isset($v['price']) && $v['price'] !== null && $v['price'] !== '') {
                    $price = (float)$v['price'];
                }
                break;
            }
        }
        if ($type === 'digital') {
            $variantKey = '';
        }
        $mrp = isset($prod['compare_price']) ? (float)$prod['compare_price'] : 0.0;
        $subtotal += $price * $qty;
        $imgs = json_decode($prod['images'] ?? '[]', true) ?: [];
        $gstClass = isset($prod['gst_class']) && $prod['gst_class'] !== null && $prod['gst_class'] !== ''
            ? (string)$prod['gst_class']
            : null;
        $gstFixed = array_key_exists('gst_rate', $prod) && $prod['gst_rate'] !== null && $prod['gst_rate'] !== ''
            ? (float)$prod['gst_rate']
            : null;
        $taxCfg = ashwa_store_settings()['tax'] ?? ashwa_defaults_tax();
        $gstRate = ashwa_resolve_gst_rate($taxCfg, $gstClass ? null : $gstFixed, $gstClass, $price);
        $line = [
            'id' => $id,
            'name' => $prod['name'],
            'price' => $price,
            'qty' => $qty,
            'variant' => $variantKey !== '' ? $variantKey : null,
            'image' => $imgs[0] ?? null,
            'sku' => $prod['sku'] ?? null,
            'hsn' => $prod['hsn'] ?? null,
            'gst_rate' => $gstRate,
            'gst_class' => $gstClass,
            'category_id' => isset($prod['category_id']) ? (int)$prod['category_id'] : null,
            'on_sale' => $mrp > 0 && $price < $mrp,
            'product_type' => $type,
            'digital' => $type === 'digital',
        ];
        if ($type === 'digital') {
            $line['digital_files'] = ashwa_digital_files_for_product($prod);
        }
        $lines[] = $line;
    }
    if (!$lines) {
        return null;
    }
    return ['lines' => $lines, 'subtotal' => $subtotal];
}

/** "You may also like": seller picks first, then fill from same category, then store. */
function ashwa_related_products(array $p, int $want = 4): array
{
    $t = ashwa_table('products');
    $selfId = (int)($p['id'] ?? 0);
    $pickedIds = [];
    $raw = json_decode($p['related'] ?? '[]', true);
    if (is_array($raw)) {
        foreach ($raw as $id) {
            $id = (int)$id;
            if ($id > 0 && $id !== $selfId) {
                $pickedIds[] = $id;
            }
        }
        $pickedIds = array_values(array_unique(array_slice($pickedIds, 0, 12)));
    }
    $out = [];
    $seen = [$selfId => true];
    if ($pickedIds) {
        $ph = implode(',', array_fill(0, count($pickedIds), '?'));
        $rows = ashwa_fetch_all("SELECT * FROM `{$t}` WHERE status='active' AND id IN ({$ph})", $pickedIds);
        $byId = [];
        foreach ($rows as $r) {
            $byId[(int)$r['id']] = $r;
        }
        foreach ($pickedIds as $id) {
            if (isset($byId[$id])) {
                $out[] = $byId[$id];
                $seen[$id] = true;
            }
        }
    }
    if (count($out) >= $want) {
        return $out;
    }
    $fill = static function (string $sql, array $args) use (&$out, &$seen, $want): void {
        if (count($out) >= $want) {
            return;
        }
        foreach (ashwa_fetch_all($sql, $args) as $r) {
            $id = (int)$r['id'];
            if (isset($seen[$id])) {
                continue;
            }
            $out[] = $r;
            $seen[$id] = true;
            if (count($out) >= $want) {
                return;
            }
        }
    };
    $catIds = ashwa_product_category_ids((int)($p['id'] ?? 0));
    if (!$catIds && isset($p['category_id']) && $p['category_id'] !== '' && $p['category_id'] !== null) {
        $catIds = [(int)$p['category_id']];
    }
    if ($catIds) {
        $ph = implode(',', array_fill(0, count($catIds), '?'));
        $pc = ashwa_table('product_categories');
        $fill(
            "SELECT DISTINCT p.* FROM `{$t}` p
             LEFT JOIN `{$pc}` pc ON pc.product_id=p.id
             WHERE p.status='active' AND (p.category_id IN ({$ph}) OR pc.category_id IN ({$ph}))
             ORDER BY p.featured DESC, p.id DESC LIMIT 24",
            array_merge($catIds, $catIds)
        );
    }
    $fill("SELECT * FROM `{$t}` WHERE status='active' ORDER BY featured DESC, id DESC LIMIT 30", []);
    return $out;
}

/**
 * @param array{state?:?string,pincode?:?string,city?:?string} $dest
 * @return array<string,mixed>
 */
function ashwa_checkout_quote(array $store, array $itemsRaw, string $method, string $couponCode, array $dest = []): array
{
    $resolved = ashwa_cart_lines_from_json($itemsRaw);
    if (!$resolved) {
        return [
            'subtotal' => 0.0, 'shipping' => 0.0, 'discount' => 0.0, 'gst' => 0.0, 'taxable' => 0.0,
            'total' => 0.0, 'coupon' => null, 'freeShipping' => false, 'couponError' => 'Your bag is empty.',
            'igst' => false, 'tax' => null,
        ];
    }
    $subtotal = $resolved['subtotal'];
    $lines = $resolved['lines'];
    $digitalOnly = ashwa_cart_is_digital_only($lines);
    // Physical qty only drives per-item shipping; digital lines never ship.
    $shipQty = 0;
    foreach ($lines as $l) {
        if (empty($l['digital'])) {
            $shipQty += (int)$l['qty'];
        }
    }
    $shipRules = ashwa_shipping_hydrate($store['storefront']['shipping'] ?? []);
    $pricedItems = array_map(static fn(array $l): array => [
        'id' => (int)$l['id'],
        'price' => (float)$l['price'],
        'qty' => (int)$l['qty'],
        'category_id' => $l['category_id'] ?? null,
        'on_sale' => !empty($l['on_sale']),
    ], $lines);
    [$discount, $freeShip, $couponRow, $couponErr] = ashwa_apply_coupon($couponCode, $subtotal, $pricedItems);
    if ($digitalOnly || $freeShip) {
        $shipping = 0.0;
    } else {
        $shipping = ashwa_shipping_charge($shipRules, $method, $subtotal - $discount, $shipQty, $dest);
    }
    $tax = $store['tax'] ?? ashwa_defaults_tax();
    $pos = isset($dest['state']) && is_string($dest['state']) ? $dest['state'] : null;
    $break = ashwa_tax_breakdown($tax, $lines, $subtotal, $discount, $shipping, $pos);
    $total = max(0.0, ashwa_money2($subtotal - $discount + $shipping + $break['extra']));
    $coupon = null;
    if ($couponRow && !$couponErr) {
        $coupon = [
            'code' => (string)$couponRow['code'],
            'discount' => $discount,
            'freeShipping' => $freeShip || $digitalOnly,
            'summary' => ashwa_coupon_summary($couponRow),
        ];
    }
    return [
        'subtotal' => $subtotal,
        'shipping' => $shipping,
        'discount' => $discount,
        'gst' => $break['gst'],
        'taxable' => $break['taxable'],
        'inclusive' => $break['inclusive'],
        'igst' => $break['igst'],
        'tax' => $break,
        'total' => $total,
        'coupon' => $coupon,
        'freeShipping' => $freeShip || $digitalOnly,
        'couponError' => $couponErr,
        'lines' => $lines,
        'digitalOnly' => $digitalOnly,
        'hasDigital' => ashwa_cart_has_digital($lines),
    ];
}
