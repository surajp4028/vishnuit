<?php
declare(strict_types=1);

/**
 * GST tax invoice math (Vishnuit / Woo-style India GST).
 * Place of supply for goods = delivery state. Same as seller GSTIN state → CGST+SGST; else IGST.
 * Delivery charge is part of taxable value (Sec 15(2)(c) CGST Act). Discount reduces taxable value.
 *
 * GST classes: assign products to a named class; change the class % once and every product follows.
 * Optional price slab (apparel): ≤ threshold → rate, above → rateAbove (e.g. clothing ₹2500 → 5%/18%).
 */

function ashwa_money2(float $n): float
{
    return round($n, 2);
}

/** @return list<int> */
function ashwa_gst_slabs(): array
{
    return [0, 3, 5, 12, 18, 28];
}

/**
 * @param mixed $raw
 * @return list<array{id:string,name:string,rate:float,threshold:?float,rateAbove:?float}>
 */
function ashwa_gst_classes_clean(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $slabs = ashwa_gst_slabs();
    $out = [];
    $seen = [];
    foreach (array_slice($raw, 0, 20) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = preg_replace('/[^\w-]/', '', ashwa_str((string)($row['id'] ?? ''), 40)) ?: ('c' . (count($out) + 1));
        if (isset($seen[$id])) {
            $id .= '-' . count($out);
        }
        $seen[$id] = true;
        $rate = (float)($row['rate'] ?? 0);
        if (!in_array((int)$rate, $slabs, true)) {
            continue;
        }
        $thrRaw = $row['threshold'] ?? null;
        $threshold = ($thrRaw === '' || $thrRaw === null) ? null : max(0.0, round((float)$thrRaw, 2));
        $aboveRaw = $row['rateAbove'] ?? null;
        $rateAbove = ($aboveRaw === '' || $aboveRaw === null) ? null : (float)$aboveRaw;
        if ($rateAbove !== null && !in_array((int)$rateAbove, $slabs, true)) {
            $rateAbove = null;
        }
        if ($threshold === null || $threshold <= 0 || $rateAbove === null) {
            $out[] = [
                'id' => $id,
                'name' => ashwa_str((string)($row['name'] ?? 'Class'), 80) ?: 'Class',
                'rate' => $rate,
                'threshold' => null,
                'rateAbove' => null,
            ];
        } else {
            $out[] = [
                'id' => $id,
                'name' => ashwa_str((string)($row['name'] ?? 'Class'), 80) ?: 'Class',
                'rate' => $rate,
                'threshold' => $threshold,
                'rateAbove' => $rateAbove,
            ];
        }
    }
    return $out;
}

/** @return array{id:string,name:string,rate:float,threshold:float,rateAbove:float} */
function ashwa_gst_class_clothing_preset(): array
{
    return ['id' => 'clothing', 'name' => 'Clothing / apparel', 'rate' => 5.0, 'threshold' => 2500.0, 'rateAbove' => 18.0];
}

/**
 * Effective GST % for one unit price.
 *
 * @param array{rate?:float|int,classes?:list<array<string,mixed>>} $tax
 */
function ashwa_resolve_gst_rate(array $tax, ?float $gstRate, ?string $gstClass, float $unitPrice): float
{
    $classId = trim((string)($gstClass ?? ''));
    if ($classId !== '') {
        foreach (ashwa_gst_classes_clean($tax['classes'] ?? []) as $c) {
            if ((string)$c['id'] !== $classId) {
                continue;
            }
            if ($c['threshold'] !== null && (float)$c['threshold'] > 0 && $c['rateAbove'] !== null && $unitPrice > (float)$c['threshold']) {
                return (float)$c['rateAbove'];
            }
            return (float)$c['rate'];
        }
    }
    if ($gstRate !== null) {
        return max(0.0, (float)$gstRate);
    }
    return max(0.0, (float)($tax['rate'] ?? 0));
}

/**
 * @param list<array{price:float|int,qty:int,gst_rate?:float|int|null}> $lines
 * @param array{gstin?:string,rate?:float|int,inclusive?:bool} $tax
 * @return array{
 *   taxOn:bool,igst:bool,inclusive:bool,shipTaxed:bool,
 *   taxable:float,gst:float,rate:float,cgst:float,sgst:float,igstAmt:float,
 *   rates:list<array{rate:float,taxable:float,gst:float,ship:float,cgst?:float,sgst?:float}>,
 *   extra:float
 * }
 */
function ashwa_tax_breakdown(array $tax, array $lines, float $subtotal, float $discount, float $shipping, ?string $deliveryState): array
{
    $r2 = static fn(float $n): float => ashwa_money2($n);
    $gstin = strtoupper(trim((string)($tax['gstin'] ?? '')));
    // Tax invoice mode starts once a GSTIN is saved (same rule as Vishnuit).
    $taxOn = $gstin !== '';
    $inclusive = !empty($tax['inclusive']);
    $storeRate = (float)($tax['rate'] ?? 0);
    $net = $r2(max(0.0, $subtotal - $discount));
    $shipping = max(0.0, $shipping);
    $sellerState = $taxOn ? substr($gstin, 0, 2) : '';
    $pos = is_string($deliveryState) ? ashwa_str($deliveryState, 2) : '';
    if ($pos !== '' && !preg_match('/^\d{2}$/', $pos)) {
        $pos = '';
    }
    $igst = $taxOn && $pos !== '' && $sellerState !== '' && $pos !== $sellerState;

    $empty = [
        'taxOn' => $taxOn,
        'igst' => $igst,
        'inclusive' => $inclusive,
        'shipTaxed' => $taxOn,
        'taxable' => $net + $shipping,
        'gst' => 0.0,
        'rate' => 0.0,
        'cgst' => 0.0,
        'sgst' => 0.0,
        'igstAmt' => 0.0,
        'rates' => [],
        'extra' => 0.0,
    ];

    if (!$taxOn || !$lines) {
        $empty['taxable'] = $r2($net + $shipping);
        return $empty;
    }

    // Value per GST rate after prorating cart discount (Sec 15(3)(a)).
    $gross = [];
    foreach ($lines as $l) {
        $lineGross = (float)$l['price'] * (int)$l['qty'];
        $share = $subtotal > 0 ? ($lineGross / $subtotal) : 0.0;
        $amt = max(0.0, $lineGross - $discount * $share);
        $rate = array_key_exists('gst_rate', $l) && $l['gst_rate'] !== null && $l['gst_rate'] !== ''
            ? (float)$l['gst_rate']
            : $storeRate;
        $rate = max(0.0, $rate);
        $key = (string)$rate;
        $gross[$key] = ($gross[$key] ?? 0.0) + $amt;
    }
    ksort($gross, SORT_NUMERIC);
    $groups = [];
    foreach ($gross as $k => $amt) {
        $groups[] = [(float)$k, (float)$amt];
    }
    if (!$groups) {
        $empty['taxable'] = $r2($net + $shipping);
        return $empty;
    }

    $rates = [];
    $shipLeft = $shipping;
    $n = count($groups);
    foreach ($groups as $i => [$rate, $amt]) {
        $ship = $net <= 0
            ? ($i === $n - 1 ? $shipLeft : 0.0)
            : ($i === $n - 1 ? $shipLeft : $r2(($shipping * $amt) / $net));
        $shipLeft = $r2($shipLeft - $ship);
        $value = $amt + $ship;
        if ($rate > 0) {
            $taxable = $inclusive ? ($value / (1 + $rate / 100)) : $value;
            $gst = $inclusive ? ($value - $taxable) : ($value * $rate / 100);
        } else {
            $taxable = $value;
            $gst = 0.0;
        }
        $t = $r2($taxable);
        $g = $r2($gst);
        $row = [
            'rate' => $rate,
            'taxable' => $t,
            'gst' => $g,
            'ship' => $r2($ship),
        ];
        if ($rate > 0 && !$igst) {
            $cgst = $r2(($t * $rate) / 200);
            $row['cgst'] = $cgst;
            $row['sgst'] = $r2($g - $cgst);
        }
        $rates[] = $row;
    }

    $gst = $r2(array_sum(array_column($rates, 'gst')));
    $taxable = $r2(array_sum(array_column($rates, 'taxable')));
    $taxed = array_values(array_filter($rates, static fn(array $r): bool => $r['rate'] > 0));
    $rate = count($taxed) === 1 ? (float)$taxed[0]['rate'] : 0.0;
    $cgst = 0.0;
    $sgst = 0.0;
    $igstAmt = 0.0;
    if ($igst) {
        $igstAmt = $gst;
    } else {
        foreach ($rates as $r) {
            $cgst += (float)($r['cgst'] ?? 0);
            $sgst += (float)($r['sgst'] ?? 0);
        }
        $cgst = $r2($cgst);
        $sgst = $r2($sgst);
    }

    return [
        'taxOn' => true,
        'igst' => $igst,
        'inclusive' => $inclusive,
        'shipTaxed' => true,
        'taxable' => $taxable,
        'gst' => $gst,
        'rate' => $rate,
        'cgst' => $cgst,
        'sgst' => $sgst,
        'igstAmt' => $igstAmt,
        'rates' => $rates,
        // Extra on top of (items − discount + shipping) when prices exclude GST.
        'extra' => ($inclusive || !$taxOn) ? 0.0 : $gst,
    ];
}

/**
 * Legacy helper — exclusive GST only (no shipping in taxable). Prefer ashwa_tax_breakdown.
 *
 * @param list<array{price:float,qty:int,gst_rate?:?float}> $lines
 */
function ashwa_quote_gst(array $tax, array $lines, float $subtotal, float $discount): float
{
    $b = ashwa_tax_breakdown($tax, $lines, $subtotal, $discount, 0.0, null);
    return $b['extra'];
}
