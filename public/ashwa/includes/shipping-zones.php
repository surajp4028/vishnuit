<?php
declare(strict_types=1);

/** Woo-style destination shipping zones for Ashwa (India). */

const ASHWA_DEFAULT_ORIGIN_STATE = '07'; // Delhi

function ashwa_shipping_method_ok(string $method): bool
{
    return (bool)preg_match('/^[a-z][a-z0-9_]{0,24}$/', $method);
}

/** Keep payment-method rates that are not COD or UPI, without naming the gateway. */
function ashwa_shipping_extra_rates(array $row): array
{
    $skip = ['id', 'name', 'sort', 'states', 'pinPrefixes', 'cities', 'catchAll', 'cod', 'upi', 'freeAbove', 'perItem', 'originState', 'zonesEnabled', 'zones', 'classes', 'returns'];
    $out = [];
    foreach ($row as $key => $value) {
        if (!is_string($key) || in_array($key, $skip, true) || !ashwa_shipping_method_ok($key) || !is_numeric($value)) {
            continue;
        }
        $out[$key] = max(0.0, round((float)$value, 2));
    }
    return $out;
}

/**
 * @return list<array<string,mixed>>
 */
function ashwa_shipping_zone_presets_delhi_raw(): array
{
    return [
        [
            'id' => 'delhi-ncr',
            'name' => 'Delhi NCR',
            'sort' => 10,
            'states' => ['07'],
            'pinPrefixes' => ['110', '122', '121', '201'],
            'cities' => ['delhi', 'new delhi', 'noida', 'gurugram', 'gurgaon', 'faridabad', 'ghaziabad'],
            'catchAll' => false,
            'cod' => 49.0,
            'upi' => 29.0,
            'freeAbove' => null,
        ],
        [
            'id' => 'rest-india',
            'name' => 'Rest of India',
            'sort' => 100,
            'states' => [],
            'pinPrefixes' => [],
            'cities' => [],
            'catchAll' => true,
            'cod' => 79.0,
            'upi' => 49.0,
            'freeAbove' => null,
        ],
    ];
}

function ashwa_shipping_zone_presets_delhi(): array
{
    $zones = ashwa_shipping_zone_presets_delhi_raw();
    $filtered = function_exists('ashwa_apply_filters') ? ashwa_apply_filters('ashwa_shipping_zone_presets', $zones) : $zones;
    return is_array($filtered) ? $filtered : $zones;
}

/**
 * @param mixed $raw
 * @return list<array<string,mixed>>
 */
function ashwa_shipping_zones_clean(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    $seen = [];
    $money = static function ($v): float {
        return max(0.0, round((float)$v, 2));
    };
    foreach (array_slice($raw, 0, 20) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = preg_replace('/[^\w-]/', '', ashwa_str((string)($row['id'] ?? ''), 40)) ?: ('z' . (count($out) + 1));
        if (isset($seen[$id])) {
            $id .= '-' . count($out);
        }
        $seen[$id] = true;
        $states = [];
        foreach ((array)($row['states'] ?? []) as $s) {
            $s = ashwa_str((string)$s, 2);
            if (preg_match('/^\d{2}$/', $s)) {
                $states[] = $s;
            }
        }
        $pins = [];
        foreach ((array)($row['pinPrefixes'] ?? []) as $p) {
            $p = preg_replace('/\D/', '', (string)$p) ?? '';
            $p = substr($p, 0, 6);
            if (strlen($p) >= 2) {
                $pins[] = $p;
            }
        }
        $cities = [];
        foreach ((array)($row['cities'] ?? []) as $c) {
            $c = strtolower(ashwa_str((string)$c, 80));
            if ($c !== '') {
                $cities[] = $c;
            }
        }
        $freeRaw = $row['freeAbove'] ?? null;
        $freeAbove = ($freeRaw === '' || $freeRaw === null) ? null : $money($freeRaw);
        $out[] = [
            'id' => $id,
            'name' => ashwa_str((string)($row['name'] ?? 'Zone'), 80) ?: 'Zone',
            'sort' => min(9999, max(0, (int)($row['sort'] ?? ((count($out) + 1) * 10)))),
            'states' => array_values(array_unique(array_slice($states, 0, 40))),
            'pinPrefixes' => array_values(array_unique(array_slice($pins, 0, 40))),
            'cities' => array_values(array_unique(array_slice($cities, 0, 40))),
            'catchAll' => !empty($row['catchAll']),
            'cod' => $money($row['cod'] ?? 0),
            'upi' => $money($row['upi'] ?? 0),
            'freeAbove' => $freeAbove,
        ];
        foreach (ashwa_shipping_extra_rates($row) as $rateKey => $rateValue) {
            $out[array_key_last($out)][$rateKey] = $rateValue;
        }
    }
    $saw = false;
    for ($i = count($out) - 1; $i >= 0; $i--) {
        if (empty($out[$i]['catchAll'])) {
            continue;
        }
        if ($saw) {
            $out[$i]['catchAll'] = false;
        } else {
            $saw = true;
        }
    }
    return $out;
}

/**
 * @param array<string,mixed> $shipping
 * @return array<string,mixed>
 */
/**
 * @param mixed $raw
 * @return list<array<string,mixed>>
 */
function ashwa_shipping_classes_clean(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    $seen = [];
    $money = static function ($v): float {
        return max(0.0, round((float)$v, 2));
    };
    foreach (array_slice($raw, 0, 20) as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = preg_replace('/[^\w-]/', '', ashwa_str((string)($row['id'] ?? ''), 40)) ?: ('c' . (count($out) + 1));
        if (isset($seen[$id])) {
            $id .= '-' . count($out);
        }
        $seen[$id] = true;
        $out[] = [
            'id' => $id,
            'name' => ashwa_str((string)($row['name'] ?? 'Class'), 80) ?: 'Class',
            'cod' => $money($row['cod'] ?? 0),
            'upi' => $money($row['upi'] ?? 0),
        ];
        foreach (ashwa_shipping_extra_rates($row) as $rateKey => $rateValue) {
            $out[array_key_last($out)][$rateKey] = $rateValue;
        }
    }
    return $out;
}

/** @return list<array<string,mixed>> */
function ashwa_default_shipping_classes(): array
{
    return [
        ['id' => 'standard', 'name' => 'Standard', 'cod' => 0.0, 'upi' => 0.0],
        ['id' => 'heavy', 'name' => 'Heavy / bulky', 'cod' => 80.0, 'upi' => 60.0],
        ['id' => 'fragile', 'name' => 'Fragile', 'cod' => 40.0, 'upi' => 30.0],
    ];
}

/**
 * Highest class surcharge among cart class ids for a payment method.
 * @param list<array<string,mixed>> $classes
 * @param list<?string> $classIds
 */
function ashwa_shipping_class_surcharge(array $classes, array $classIds, string $method): float
{
    if (!$classes || !$classIds) {
        return 0.0;
    }
    if (!ashwa_shipping_method_ok($method)) {
        $method = 'cod';
    }
    $byId = [];
    foreach ($classes as $c) {
        if (!empty($c['id'])) {
            $byId[(string)$c['id']] = $c;
        }
    }
    $max = 0.0;
    foreach ($classIds as $id) {
        if ($id === null || $id === '') {
            continue;
        }
        $c = $byId[(string)$id] ?? null;
        if (!$c) {
            continue;
        }
        $max = max($max, max(0.0, (float)($c[$method] ?? 0)));
    }
    return round($max, 2);
}

function ashwa_shipping_hydrate(array $shipping): array
{
    $origin = ashwa_str((string)($shipping['originState'] ?? ASHWA_DEFAULT_ORIGIN_STATE), 2);
    if (!preg_match('/^\d{2}$/', $origin)) {
        $origin = ASHWA_DEFAULT_ORIGIN_STATE;
    }
    $shipping['originState'] = $origin;
    $shipping['zonesEnabled'] = !empty($shipping['zonesEnabled']);
    $shipping['zones'] = ashwa_shipping_zones_clean($shipping['zones'] ?? []);
    $shipping['classes'] = ashwa_shipping_classes_clean($shipping['classes'] ?? []);
    return $shipping;
}

/**
 * @param list<array<string,mixed>> $zones
 * @param array{state?:?string,pincode?:?string,city?:?string} $dest
 * @return ?array<string,mixed>
 */
function ashwa_shipping_zone_match(array $zones, array $dest): ?array
{
    if (!$zones) {
        return null;
    }
    usort($zones, static function (array $a, array $b): int {
        return ((int)$a['sort'] <=> (int)$b['sort']) ?: strcmp((string)$a['name'], (string)$b['name']);
    });
    $pin = preg_replace('/\D/', '', (string)($dest['pincode'] ?? '')) ?? '';
    $pin = substr($pin, 0, 6);
    $city = strtolower(trim((string)($dest['city'] ?? '')));
    $state = ashwa_str((string)($dest['state'] ?? ''), 2);

    if (strlen($pin) >= 3) {
        foreach ($zones as $z) {
            if (!empty($z['catchAll'])) {
                continue;
            }
            foreach ((array)($z['pinPrefixes'] ?? []) as $pref) {
                if ($pref !== '' && str_starts_with($pin, (string)$pref)) {
                    return $z;
                }
            }
        }
    }
    if ($city !== '') {
        foreach ($zones as $z) {
            if (!empty($z['catchAll'])) {
                continue;
            }
            foreach ((array)($z['cities'] ?? []) as $c) {
                $c = (string)$c;
                if ($c !== '' && ($city === $c || str_contains($city, $c) || str_contains($c, $city))) {
                    return $z;
                }
            }
        }
    }
    if ($state !== '') {
        foreach ($zones as $z) {
            if (!empty($z['catchAll'])) {
                continue;
            }
            if (in_array($state, (array)($z['states'] ?? []), true)) {
                return $z;
            }
        }
    }
    foreach ($zones as $z) {
        if (!empty($z['catchAll'])) {
            return $z;
        }
    }
    return null;
}

/**
 * @param array<string,mixed> $shipRules hydrated shipping rules
 * @param array{state?:?string,pincode?:?string,city?:?string} $dest
 * @param list<?string> $classIds product shipping class ids in the cart
 */
function ashwa_shipping_charge(array $shipRules, string $method, float $itemsNet, int $shipQty, array $dest = [], array $classIds = []): float
{
    if (!ashwa_shipping_method_ok($method)) {
        $method = 'cod';
    }
    $shipRules = ashwa_shipping_hydrate($shipRules);
    $zone = !empty($shipRules['zonesEnabled']) ? ashwa_shipping_zone_match($shipRules['zones'] ?? [], $dest) : null;
    $freeAbove = $zone !== null && $zone['freeAbove'] !== null
        ? (float)$zone['freeAbove']
        : (float)($shipRules['freeAbove'] ?? 0);
    if ($freeAbove > 0 && $itemsNet >= $freeAbove) {
        return 0.0;
    }
    $rate = $zone !== null
        ? (float)($zone[$method] ?? 0)
        : (float)($shipRules[$method] ?? 0);
    $rate = max(0.0, $rate);
    $perItem = ($shipRules['perItem'] ?? true) !== false;
    if ($perItem && $rate > 0) {
        $rate *= max(1, $shipQty);
    }
    $rate += ashwa_shipping_class_surcharge($shipRules['classes'] ?? [], $classIds, $method);
    return round($rate, 2);
}
