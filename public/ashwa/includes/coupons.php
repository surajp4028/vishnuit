<?php
declare(strict_types=1);

/**
 * Exact lift of Vishnuit src/lib/server/store-coupons.ts helpers
 * (hydrate, input validate, apply, summary, uses).
 */

function ashwa_coupon_empty_rules(): array
{
    return [
        'categories' => [],
        'excludeCategories' => [],
        'products' => [],
        'excludeProducts' => [],
        'excludeSale' => false,
    ];
}

function ashwa_coupon_ids(mixed $v): array
{
    if (!is_array($v)) {
        return [];
    }
    $out = [];
    foreach ($v as $n) {
        $n = (int)$n;
        if ($n > 0) {
            $out[$n] = $n;
        }
    }
    return array_values(array_slice($out, 0, 200));
}

function ashwa_coupon_norm_code(mixed $v): string
{
    return strtoupper(preg_replace('/\s+/', '', trim((string)$v)) ?: '');
}

function ashwa_coupon_hydrate(array $r): array
{
    $raw = $r['rules'] ?? null;
    if (is_string($raw)) {
        $raw = json_decode($raw, true);
    }
    if (!is_array($raw)) {
        $raw = [];
    }
    $type = (string)($r['type'] ?? 'percent');
    if ($type === 'fixed') {
        $type = 'fixed_cart'; // legacy Ashwa type
    }
    if (!in_array($type, ['percent', 'fixed_cart', 'fixed_item'], true)) {
        $type = 'percent';
    }
    return [
        'id' => (int)$r['id'],
        'code' => (string)$r['code'],
        'description' => $r['description'] ?? null,
        'type' => $type,
        'value' => (float)$r['value'],
        'max_discount' => $r['max_discount'] !== null ? (float)$r['max_discount'] : null,
        'min_order' => $r['min_order'] !== null ? (float)$r['min_order'] : null,
        'max_order' => $r['max_order'] !== null ? (float)$r['max_order'] : null,
        'free_shipping' => !empty($r['free_shipping']),
        'rules' => array_merge(ashwa_coupon_empty_rules(), [
            'categories' => ashwa_coupon_ids($raw['categories'] ?? []),
            'excludeCategories' => ashwa_coupon_ids($raw['excludeCategories'] ?? []),
            'products' => ashwa_coupon_ids($raw['products'] ?? []),
            'excludeProducts' => ashwa_coupon_ids($raw['excludeProducts'] ?? []),
            'excludeSale' => !empty($raw['excludeSale']),
        ]),
        'starts_at' => $r['starts_at'] ?? null,
        'ends_at' => $r['ends_at'] ?? null,
        'usage_limit' => $r['usage_limit'] !== null ? (int)$r['usage_limit'] : null,
        'per_customer' => $r['per_customer'] !== null ? (int)$r['per_customer'] : null,
        'first_order' => !empty($r['first_order']),
        'show_on_store' => !empty($r['show_on_store']),
        'active' => !empty($r['active']),
        'used' => (int)($r['used'] ?? $r['used_count'] ?? 0),
        'given' => (float)($r['given'] ?? 0),
        'created_at' => (string)($r['created_at'] ?? ''),
        'starts_at_day' => ashwa_coupon_ist_day_from_db($r['starts_at'] ?? null),
        'ends_at_day' => ashwa_coupon_ist_day_from_db($r['ends_at'] ?? null),
    ];
}

function ashwa_coupon_summary(array $c): string
{
    $v = $c['type'] === 'percent'
        ? ((float)$c['value'] . '% off')
        : ($c['type'] === 'fixed_item'
            ? (ashwa_rupee((float)$c['value']) . ' off each item')
            : (ashwa_rupee((float)$c['value']) . ' off'));
    $parts = [];
    if ((float)$c['value'] > 0) {
        $parts[] = $v;
    }
    if (!empty($c['free_shipping'])) {
        $parts[] = 'Free delivery';
    }
    if (!empty($c['max_discount'])) {
        $parts[] = 'up to ' . ashwa_rupee((float)$c['max_discount']);
    }
    if (!empty($c['min_order'])) {
        $parts[] = 'min order ' . ashwa_rupee((float)$c['min_order']);
    }
    return implode(' · ', $parts);
}

/** IST calendar day YYYY-MM-DD → UTC DB datetime at start/end of that IST day. */
function ashwa_coupon_ist_day(?string $d, bool $end): ?string
{
    if ($d === null || $d === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d)) {
        return null;
    }
    $tz = new DateTimeZone('Asia/Kolkata');
    $dt = new DateTime($d . ' ' . ($end ? '23:59:59' : '00:00:00'), $tz);
    $dt->setTimezone(new DateTimeZone('UTC'));
    return $dt->format('Y-m-d H:i:s');
}

function ashwa_coupon_ist_day_from_db(?string $s): string
{
    if (!$s) {
        return '';
    }
    try {
        $dt = new DateTime(str_replace(' ', 'T', $s) . 'Z');
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));
        return $dt->format('Y-m-d');
    } catch (Throwable $e) {
        return substr($s, 0, 10);
    }
}

/**
 * Validate seller form body → row values or error.
 * @return array{error:string}|array{data:array}
 */
function ashwa_coupon_input(array $b): array
{
    $code = ashwa_coupon_norm_code($b['code'] ?? '');
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,29}$/', $code)) {
        return ['error' => 'Code: 3–30 letters or numbers (- and _ allowed), e.g. WELCOME10.'];
    }
    $type = (string)($b['type'] ?? '');
    if ($type === 'fixed') {
        $type = 'fixed_cart';
    }
    if (!in_array($type, ['percent', 'fixed_cart', 'fixed_item'], true)) {
        return ['error' => 'Choose a discount type.'];
    }
    $money = static function ($v) {
        if ($v === '' || $v === null) {
            return null;
        }
        return (float)$v;
    };
    $value = (float)($b['value'] ?? 0);
    $freeShip = !empty($b['free_shipping']);
    if (!is_finite($value) || $value < 0 || ($value == 0.0 && !$freeShip)) {
        return ['error' => 'Enter the discount amount (or turn on free delivery).'];
    }
    if ($type === 'percent' && $value > 100) {
        return ['error' => "Percentage can't be more than 100."];
    }
    if ($value > 1_000_000) {
        return ['error' => 'Discount is too large.'];
    }
    $max_discount = $money($b['max_discount'] ?? null);
    $min_order = $money($b['min_order'] ?? null);
    $max_order = $money($b['max_order'] ?? null);
    foreach ([['Max discount', $max_discount], ['Minimum order', $min_order], ['Maximum order', $max_order]] as [$n, $v]) {
        if ($v !== null && (!is_finite($v) || $v < 0 || $v > 10_000_000)) {
            return ['error' => "{$n} must be a valid amount."];
        }
    }
    if ($min_order !== null && $max_order !== null && $max_order > 0 && $max_order < $min_order) {
        return ['error' => 'Maximum order must be more than the minimum order.'];
    }
    $start = (isset($b['starts_at']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$b['starts_at'])) ? (string)$b['starts_at'] : null;
    $end = (isset($b['ends_at']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$b['ends_at'])) ? (string)$b['ends_at'] : null;
    if ($start && $end && $end < $start) {
        return ['error' => 'End date must be after the start date.'];
    }
    $count = static function ($v) {
        if ($v === '' || $v === null) {
            return null;
        }
        return (int)floor((float)$v);
    };
    $usage_limit = $count($b['usage_limit'] ?? null);
    $per_customer = $count($b['per_customer'] ?? null);
    foreach ([$usage_limit, $per_customer] as $v) {
        if ($v !== null && ($v < 1 || $v > 1_000_000)) {
            return ['error' => 'Usage limits must be 1 or more (leave empty for no limit).'];
        }
    }
    $r = is_array($b['rules'] ?? null) ? $b['rules'] : [];
    $rules = [
        'categories' => ashwa_coupon_ids($r['categories'] ?? []),
        'excludeCategories' => ashwa_coupon_ids($r['excludeCategories'] ?? []),
        'products' => ashwa_coupon_ids($r['products'] ?? []),
        'excludeProducts' => ashwa_coupon_ids($r['excludeProducts'] ?? []),
        'excludeSale' => !empty($r['excludeSale']),
    ];
    return [
        'data' => [
            'code' => $code,
            'type' => $type,
            'value' => round($value * 100) / 100,
            'description' => ashwa_str((string)($b['description'] ?? ''), 200) ?: null,
            'max_discount' => $max_discount ?: null,
            'min_order' => $min_order ?: null,
            'max_order' => $max_order ?: null,
            'free_shipping' => $freeShip ? 1 : 0,
            'rules' => json_encode($rules, JSON_UNESCAPED_UNICODE),
            'starts_at' => ashwa_coupon_ist_day($start, false),
            'ends_at' => ashwa_coupon_ist_day($end, true),
            'usage_limit' => $usage_limit,
            'per_customer' => $per_customer,
            'first_order' => !empty($b['first_order']) ? 1 : 0,
            'show_on_store' => !empty($b['show_on_store']) ? 1 : 0,
            'active' => array_key_exists('active', $b) && ($b['active'] === false || $b['active'] === 0 || $b['active'] === '0') ? 0 : 1,
        ],
    ];
}

function ashwa_coupon_uses(string $code, ?string $phone = null): int
{
    $ot = ashwa_table('orders');
    $sql = "SELECT COUNT(*) n FROM `{$ot}` WHERE coupon_code=? AND status NOT IN ('cancelled','returned')";
    $args = [$code];
    if ($phone) {
        $sql .= ' AND phone=?';
        $args[] = $phone;
    }
    $r = ashwa_fetch($sql, $args);
    return (int)($r['n'] ?? 0);
}

function ashwa_coupon_list(): array
{
    $ct = ashwa_table('coupons');
    $ot = ashwa_table('orders');
    $rows = ashwa_fetch_all(
        "SELECT c.*,
          (SELECT COUNT(*) FROM `{$ot}` o WHERE o.coupon_code=c.code AND o.status NOT IN ('cancelled','returned')) used,
          (SELECT COALESCE(SUM(o.discount),0) FROM `{$ot}` o WHERE o.coupon_code=c.code AND o.status NOT IN ('cancelled','returned')) given
         FROM `{$ct}` c ORDER BY c.id DESC"
    );
    return array_map('ashwa_coupon_hydrate', $rows);
}

/** Category ids including children for include/exclude. */
function ashwa_coupon_with_children(array $cats, int $id): array
{
    $out = [$id];
    foreach ($cats as $c) {
        if ((int)($c['parent_id'] ?? 0) === $id) {
            $out = array_merge($out, ashwa_coupon_with_children($cats, (int)$c['id']));
        }
    }
    return $out;
}

/**
 * Apply coupon to priced cart lines.
 * Each line: id, price, qty, category_id?, on_sale?
 * @return array{coupon:array,discount:float,offs:array,freeShipping:bool}|array{error:string}
 */
function ashwa_apply_coupon_full(string $rawCode, array $items, ?string $phone = null): array
{
    $code = ashwa_coupon_norm_code($rawCode);
    if ($code === '') {
        return ['error' => 'Enter a coupon code.'];
    }
    $row = ashwa_fetch('SELECT * FROM `' . ashwa_table('coupons') . '` WHERE code=? LIMIT 1', [$code]);
    if (!$row) {
        return ['error' => "This coupon code isn't valid."];
    }
    $c = ashwa_coupon_hydrate($row);
    if (!$c['active']) {
        return ['error' => "This coupon code isn't valid."];
    }
    $now = time();
    if ($c['starts_at'] && strtotime(str_replace(' ', 'T', $c['starts_at']) . 'Z') > $now) {
        return ['error' => "This coupon isn't active yet."];
    }
    if ($c['ends_at'] && strtotime(str_replace(' ', 'T', $c['ends_at']) . 'Z') < $now) {
        return ['error' => 'This coupon has expired.'];
    }
    $r2 = static fn(float $n): float => round($n * 100) / 100;
    $cart = $r2(array_reduce($items, static fn($n, $i) => $n + ((float)$i['price'] * (int)$i['qty']), 0.0));
    if ($c['min_order'] && $cart < $c['min_order']) {
        $need = $r2($c['min_order'] - $cart);
        return ['error' => 'Add items worth ₹' . number_format($need, 0, '.', ',') . ' more to use ' . $code . ' (minimum order ₹' . number_format($c['min_order'], 0, '.', ',') . ').'];
    }
    if ($c['max_order'] && $cart > $c['max_order']) {
        return ['error' => $code . ' works on orders up to ₹' . number_format($c['max_order'], 0, '.', ',') . '.'];
    }
    if ($c['usage_limit'] !== null && ashwa_coupon_uses($code) >= $c['usage_limit']) {
        return ['error' => 'This coupon has reached its usage limit.'];
    }
    if ($phone && $c['per_customer'] !== null && ashwa_coupon_uses($code, $phone) >= $c['per_customer']) {
        return ['error' => $c['per_customer'] === 1 ? "You've already used this coupon." : ('You can use this coupon ' . $c['per_customer'] . ' times only.')];
    }
    if ($phone && $c['first_order']) {
        $prev = ashwa_fetch(
            'SELECT id FROM `' . ashwa_table('orders') . "` WHERE phone=? AND status NOT IN ('cancelled','returned') LIMIT 1",
            [$phone]
        );
        if ($prev) {
            return ['error' => 'This coupon is only for your first order.'];
        }
    }

    $R = $c['rules'];
    $cats = [];
    if ($R['categories'] || $R['excludeCategories']) {
        $cats = ashwa_fetch_all('SELECT id, parent_id FROM `' . ashwa_table('categories') . '`');
    }
    $expand = static function (array $list) use ($cats): array {
        $set = [];
        foreach ($list as $id) {
            foreach (ashwa_coupon_with_children($cats, (int)$id) as $x) {
                $set[(int)$x] = true;
            }
        }
        return $set;
    };
    $inc = $expand($R['categories']);
    $exc = $expand($R['excludeCategories']);
    $ok = [];
    foreach ($items as $i) {
        $id = (int)$i['id'];
        $catId = isset($i['category_id']) ? (int)$i['category_id'] : null;
        if (in_array($id, $R['excludeProducts'], true)) {
            $ok[] = false;
            continue;
        }
        if ($catId !== null && isset($exc[$catId])) {
            $ok[] = false;
            continue;
        }
        if (!empty($R['excludeSale']) && !empty($i['on_sale'])) {
            $ok[] = false;
            continue;
        }
        $anyInclude = $R['categories'] || $R['products'];
        if (!$anyInclude) {
            $ok[] = true;
            continue;
        }
        $ok[] = in_array($id, $R['products'], true) || ($catId !== null && isset($inc[$catId]));
    }
    $lineTotal = array_map(static fn($i) => $r2((float)$i['price'] * (int)$i['qty']), $items);
    $eligible = $r2(array_reduce($lineTotal, static function ($n, $t) use (&$ok, $lineTotal) {
        static $k = 0;
        $pass = $ok[$k] ?? false;
        $k++;
        return $n + ($pass ? $t : 0);
    }, 0.0));
    // recompute eligible cleanly
    $eligible = 0.0;
    foreach ($lineTotal as $k => $t) {
        if ($ok[$k]) {
            $eligible += $t;
        }
    }
    $eligible = $r2($eligible);
    if (!$eligible && !$c['free_shipping']) {
        return ['error' => "This coupon doesn't apply to the items in your bag."];
    }

    $offs = array_fill(0, count($items), 0.0);
    if ($c['type'] === 'percent') {
        foreach ($lineTotal as $k => $t) {
            $offs[$k] = $ok[$k] ? ($t * $c['value']) / 100 : 0;
        }
    } elseif ($c['type'] === 'fixed_item') {
        foreach ($items as $k => $i) {
            $offs[$k] = $ok[$k] ? min($c['value'] * (int)$i['qty'], $lineTotal[$k]) : 0;
        }
    } else {
        foreach ($lineTotal as $k => $t) {
            $offs[$k] = ($ok[$k] && $eligible) ? (min($c['value'], $eligible) * $t) / $eligible : 0;
        }
    }
    $total = array_sum($offs);
    if ($c['max_discount'] && $total > $c['max_discount']) {
        $f = $c['max_discount'] / $total;
        $offs = array_map(static fn($x) => $x * $f, $offs);
        $total = $c['max_discount'];
    }
    $want = $r2(min($total, $eligible));
    $offs = array_map($r2, $offs);
    $last = null;
    foreach ($offs as $k => $x) {
        if ($x > 0) {
            $last = $k;
        }
    }
    if ($last !== null) {
        $offs[$last] = $r2(min($lineTotal[$last], $offs[$last] + $want - array_sum($offs)));
    }
    $discount = $r2(array_sum($offs));
    if (!$discount && !$c['free_shipping']) {
        return ['error' => "This coupon doesn't apply to the items in your bag."];
    }
    return ['coupon' => $c, 'discount' => $discount, 'offs' => $offs, 'freeShipping' => $c['free_shipping']];
}
