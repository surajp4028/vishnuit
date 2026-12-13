<?php
declare(strict_types=1);

/**
 * Shiprocket — merchant's own API user (email + password).
 * Pure PHP/cURL port of Vishnuit src/lib/server/shiprocket.ts login + pushOrder.
 * No Vishnuit package deps.
 */

function ashwa_sr_base(): string
{
    return rtrim((string)(getenv('SHIPROCKET_API_BASE') ?: 'https://apiv2.shiprocket.in/v1/external'), '/');
}

/** @return array{email:string,pass:?string,token:?string,tokenAt:?string,pickup:string,pickupPin:string,weight:float,l:float,b:float,h:float,auto:bool,connectedAt:?string} */
function ashwa_sr_config(): array
{
    $c = ashwa_option('store_shiprocket', []);
    if (!is_array($c)) {
        $c = [];
    }
    return [
        'email' => (string)($c['email'] ?? ''),
        'pass' => isset($c['pass']) && $c['pass'] !== '' ? (string)$c['pass'] : null,
        'token' => isset($c['token']) && $c['token'] !== '' ? (string)$c['token'] : null,
        'tokenAt' => $c['tokenAt'] ?? null,
        'pickup' => (string)($c['pickup'] ?? ''),
        'pickupPin' => (string)($c['pickupPin'] ?? ''),
        'weight' => (float)($c['weight'] ?? 0.5),
        'l' => (float)($c['l'] ?? 25),
        'b' => (float)($c['b'] ?? 20),
        'h' => (float)($c['h'] ?? 5),
        'auto' => !empty($c['auto']),
        'on' => !empty($c['on']),
        'connectedAt' => $c['connectedAt'] ?? null,
    ];
}

function ashwa_sr_save(array $c): void
{
    ashwa_option_set('store_shiprocket', $c);
}

function ashwa_sr_login(string $email, string $password): string
{
    $ch = curl_init(ashwa_sr_base() . '/auth/login');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $j = json_decode((string)$raw, true) ?: [];
    if ($code < 200 || $code >= 300 || empty($j['token']) || !is_string($j['token'])) {
        throw new RuntimeException(
            in_array($code, [400, 401, 403], true)
                ? "Shiprocket didn't accept this email/password. Use the API user from Shiprocket → Settings → API."
                : (string)($j['message'] ?? "Shiprocket login failed ({$code}).")
        );
    }
    return $j['token'];
}

function ashwa_sr_token(array &$c, bool $fresh = false): string
{
    $tokenDays = 9;
    if (!$fresh && !empty($c['token']) && !empty($c['tokenAt'])) {
        $t = ashwa_decrypt((string)$c['token']);
        $at = strtotime((string)$c['tokenAt']);
        if ($t !== '' && $at && (time() - $at) < $tokenDays * 86400) {
            return $t;
        }
    }
    $pass = ashwa_decrypt((string)($c['pass'] ?? ''));
    if ($pass === '') {
        throw new RuntimeException('Reconnect Shiprocket in Seller → Shiprocket.');
    }
    $t = ashwa_sr_login((string)$c['email'], $pass);
    $c['token'] = ashwa_encrypt($t);
    $c['tokenAt'] = gmdate('c');
    ashwa_sr_save($c);
    return $t;
}

/**
 * @return array<string,mixed>
 */
function ashwa_sr_request(array &$c, string $path, ?array $body = null, string $method = ''): array
{
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $token = ashwa_sr_token($c, $attempt > 0);
        $m = $method !== '' ? $method : ($body !== null ? 'POST' : 'GET');
        $ch = curl_init(ashwa_sr_base() . '/' . ltrim($path, '/'));
        $headers = [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token,
        ];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $m,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 25,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
        }
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 401 && $attempt === 0) {
            continue;
        }
        $j = json_decode((string)$raw, true) ?: [];
        if ($code < 200 || $code >= 300) {
            $msg = is_string($j['message'] ?? null) ? $j['message'] : "Shiprocket error ({$code}).";
            throw new RuntimeException($msg);
        }
        return $j;
    }
    throw new RuntimeException('Shiprocket login failed — reconnect in Seller → Shiprocket.');
}

/** @return list<array{name:string,pin:string,city:string,address:string}> */
function ashwa_sr_pickups(array &$c): array
{
    $j = ashwa_sr_request($c, 'settings/company/pickup');
    $list = $j['data']['shipping_address'] ?? [];
    $out = [];
    foreach ($list as $p) {
        if (!is_array($p)) {
            continue;
        }
        $name = (string)($p['pickup_location'] ?? '');
        if ($name === '') {
            continue;
        }
        $out[] = [
            'name' => $name,
            'pin' => (string)($p['pin_code'] ?? ''),
            'city' => (string)($p['city'] ?? ''),
            'address' => trim(implode(', ', array_filter([(string)($p['address'] ?? ''), (string)($p['address_2'] ?? '')]))),
        ];
    }
    return $out;
}

/**
 * Package weight/size from product ship_box (fallback to seller defaults).
 * Port of Vishnuit boxFor / productBoxes.
 *
 * @param list<array{id?:int,qty?:int}> $items
 * @return array{weight:float,l:float,b:float,h:float}
 */
function ashwa_sr_box_for(array $items, array $c): array
{
    $ids = [];
    foreach ($items as $i) {
        $id = (int)($i['id'] ?? 0);
        if ($id > 0) {
            $ids[$id] = true;
        }
    }
    $boxes = [];
    if ($ids) {
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $rows = ashwa_fetch_all('SELECT id, ship_box FROM `' . ashwa_table('products') . '` WHERE id IN (' . $ph . ')', array_keys($ids));
        foreach ($rows as $r) {
            $box = json_decode((string)($r['ship_box'] ?? ''), true);
            $boxes[(int)$r['id']] = is_array($box) ? $box : null;
        }
    }
    $weight = 0.0;
    $l = 0.0;
    $b = 0.0;
    $h = 0.0;
    $any = false;
    foreach ($items as $i) {
        $q = max(1, (int)($i['qty'] ?? 1));
        $p = $boxes[(int)($i['id'] ?? 0)] ?? null;
        $pw = isset($p['w']) && $p['w'] !== null && $p['w'] !== '' ? (float)$p['w'] : (float)($c['weight'] ?: 0.5);
        $pl = isset($p['l']) && $p['l'] !== null && $p['l'] !== '' ? (float)$p['l'] : (float)($c['l'] ?: 25);
        $pb = isset($p['b']) && $p['b'] !== null && $p['b'] !== '' ? (float)$p['b'] : (float)($c['b'] ?: 20);
        $phgt = isset($p['h']) && $p['h'] !== null && $p['h'] !== '' ? (float)$p['h'] : (float)($c['h'] ?: 5);
        $weight += $pw * $q;
        $l = max($l, $pl);
        $b = max($b, $pb);
        $h += $phgt * $q;
        $any = true;
    }
    if (!$any) {
        return [
            'weight' => max(0.01, (float)($c['weight'] ?: 0.5)),
            'l' => max(0.5, (float)($c['l'] ?: 25)),
            'b' => max(0.5, (float)($c['b'] ?: 20)),
            'h' => max(0.5, (float)($c['h'] ?: 5)),
        ];
    }
    return [
        'weight' => min(100, max(0.01, round($weight, 2))),
        'l' => max(0.5, round($l, 2)),
        'b' => max(0.5, round($b, 2)),
        'h' => min(300, max(0.5, round($h, 2))),
    ];
}

function ashwa_sr_save_ship(int $orderId, array $ship): void
{
    ashwa_exec(
        'UPDATE `' . ashwa_table('orders') . '` SET ship=? WHERE id=?',
        [json_encode($ship, JSON_UNESCAPED_UNICODE), $orderId]
    );
}

function ashwa_sr_track_url(string $awb): string
{
    return 'https://shiprocket.co/tracking/' . rawurlencode($awb);
}

/** Customer-facing tracking follows the Shiprocket AWB (stored inside ship.tracking). */
function ashwa_sr_set_tracking(int $orderId, array $ship): void
{
    if (empty($ship['awb'])) {
        return;
    }
    $ship['tracking'] = [
        'courier' => (string)($ship['courier'] ?? 'Courier'),
        'number' => (string)$ship['awb'],
        'url' => ashwa_sr_track_url((string)$ship['awb']),
    ];
    ashwa_sr_save_ship($orderId, $ship);
}

/**
 * Push one Ashwa order to Shiprocket as a New adhoc order.
 * @param array{weight?:float,l?:float,b?:float,h?:float}|null $boxOverride seller-edited parcel
 * @return array ship payload saved on the order
 */
function ashwa_sr_push_order(array $order, array &$c, ?array $boxOverride = null): array
{
    if (($c['pickup'] ?? '') === '') {
        throw new RuntimeException('Choose your pickup address in Seller → Shiprocket first.');
    }
    $ship = [];
    if (!empty($order['ship'])) {
        $ship = is_string($order['ship']) ? (json_decode($order['ship'], true) ?: []) : (array)$order['ship'];
    }
    if (!empty($ship['sr']) && ($ship['status'] ?? '') !== 'CANCELED') {
        return $ship;
    }
    $items = json_decode((string)($order['items'] ?? '[]'), true) ?: [];
    $box = ashwa_sr_box_for($items, $c);
    if (is_array($boxOverride)) {
        foreach (['weight', 'l', 'b', 'h'] as $k) {
            if (isset($boxOverride[$k]) && (float)$boxOverride[$k] > 0) {
                $box[$k] = (float)$boxOverride[$k];
            }
        }
        $box['weight'] = min(100, max(0.01, round($box['weight'], 2)));
        $box['l'] = max(0.5, round($box['l'], 2));
        $box['b'] = max(0.5, round($box['b'], 2));
        $box['h'] = min(300, max(0.5, round($box['h'], 2)));
    }

    $tries = (int)($ship['tries'] ?? 0) + 1;
    $ref = $tries > 1 ? ($order['order_no'] . '-' . $tries) : (string)$order['order_no'];
    $pincode = preg_replace('/\D/', '', (string)($order['pincode'] ?? '')) ?: '';
    $city = (string)($order['city'] ?? '');
    $phone = preg_replace('/\D/', '', (string)$order['phone']);
    $phone = substr($phone, -10);
    if (strlen($pincode) !== 6) {
        throw new RuntimeException('The delivery address has no 6-digit PIN code — create this order in Shiprocket by hand.');
    }
    if ($city === '') {
        throw new RuntimeException('This order has no city.');
    }
    if (strlen($phone) !== 10) {
        throw new RuntimeException('Customer phone must be 10 digits.');
    }

    $taxCfg = ashwa_store_settings()['tax'] ?? ashwa_defaults_tax();
    $exclusive = empty($taxCfg['inclusive']);
    $lines = [];
    foreach ($items as $k => $i) {
        $name = (string)($i['name'] ?? 'Item');
        if (!empty($i['variant'])) {
            $name .= ' - ' . $i['variant'];
        }
        $rate = (float)($i['gst_rate'] ?? 0);
        $unit = round((float)($i['price'] ?? 0), 2);
        if ($exclusive && $rate > 0) {
            $unit = round($unit * (1 + $rate / 100), 2);
        }
        $row = [
            'name' => mb_substr($name, 0, 200),
            'sku' => preg_replace('/\s+/', '-', (string)($i['sku'] ?? ('P' . ($i['id'] ?? $k)))) ?: ('P' . $k),
            'units' => (int)($i['qty'] ?? 1),
            'selling_price' => $unit,
            'discount' => 0,
            'tax' => $rate > 0 ? $rate : '',
        ];
        $hsn = (string)($i['hsn'] ?? '');
        if (preg_match('/^\d{4,8}$/', $hsn)) {
            $row['hsn'] = (int)$hsn;
        }
        $lines[] = $row;
    }
    $sub = round(array_reduce($lines, static fn($n, $l) => $n + $l['selling_price'] * $l['units'], 0.0), 2);
    $total = (float)$order['total'];
    $discount = (float)($order['discount'] ?? 0);
    $shipCharge = max(0, round($total - $sub + $discount, 2));
    $cod = ($order['pay_method'] ?? '') === 'cod' && !in_array($order['pay_status'] ?? '', ['paid', 'verified'], true);
    $nameParts = preg_split('/\s+/', trim((string)$order['name'])) ?: [];
    $first = array_shift($nameParts) ?: (string)$order['name'];
    $last = implode(' ', $nameParts);
    $fallback = (string)((ashwa_store_settings()['contact']['email'] ?? '') ?: 'orders@example.com');

    $created = (string)($order['created_at'] ?? ashwa_now());
    try {
        $dt = new DateTime($created);
        $dt->setTimezone(new DateTimeZone('Asia/Kolkata'));
        $orderDate = $dt->format('Y-m-d H:i');
    } catch (Throwable $e) {
        $orderDate = gmdate('Y-m-d H:i', time() + 19800);
    }

    $body = [
        'order_id' => $ref,
        'order_date' => $orderDate,
        'pickup_location' => $c['pickup'],
        'billing_customer_name' => $first,
        'billing_last_name' => $last,
        'billing_address' => mb_substr((string)($order['address'] ?? $city), 0, 190) ?: $city,
        'billing_address_2' => '',
        'billing_city' => mb_substr($city, 0, 30),
        'billing_pincode' => $pincode,
        'billing_state' => (string)($order['state'] ?? ''),
        'billing_country' => 'India',
        'billing_email' => (string)($order['email'] ?: $fallback),
        'billing_phone' => $phone,
        'shipping_is_billing' => true,
        'order_items' => $lines,
        'payment_method' => $cod ? 'COD' : 'Prepaid',
        'shipping_charges' => $shipCharge,
        'total_discount' => $discount,
        'sub_total' => $sub,
        'length' => $box['l'],
        'breadth' => $box['b'],
        'height' => $box['h'],
        'weight' => $box['weight'],
    ];

    $j = ashwa_sr_request($c, 'orders/create/adhoc', $body);
    if (empty($j['order_id'])) {
        throw new RuntimeException((string)($j['message'] ?? 'Shiprocket did not create the order.'));
    }
    $next = [
        'sr' => (int)$j['order_id'],
        'shipment' => isset($j['shipment_id']) ? (int)$j['shipment_id'] : null,
        'status' => (string)($j['status'] ?? 'NEW'),
        'cod' => $cod,
        'amount' => $total,
        'weight' => $box['weight'],
        'l' => $box['l'],
        'b' => $box['b'],
        'h' => $box['h'],
        'tries' => $tries,
        'ref' => $ref,
        'pushedAt' => gmdate('c'),
    ];
    if (!empty($j['awb_code'])) {
        $next['awb'] = (string)$j['awb_code'];
        $next['courier'] = (string)($j['courier_name'] ?? '');
    }
    ashwa_sr_save_ship((int)$order['id'], $next);
    if (!empty($next['awb'])) {
        ashwa_sr_set_tracking((int)$order['id'], $next);
        $next = array_merge($next, ['tracking' => [
            'courier' => (string)($next['courier'] ?? 'Courier'),
            'number' => (string)$next['awb'],
            'url' => ashwa_sr_track_url((string)$next['awb']),
        ]]);
    }
    return $next;
}

/** @return list<array{id:int,name:string,rate:float,cod:float,days:string,etd:string,rating:float,recommended:bool}> */
function ashwa_sr_courier_rates(array $order, array &$c, array $ship): array
{
    $pin = preg_replace('/\D/', '', (string)($order['pincode'] ?? '')) ?: '';
    if (strlen($pin) !== 6) {
        throw new RuntimeException('The delivery address has no 6-digit PIN code.');
    }
    if (($c['pickupPin'] ?? '') === '') {
        throw new RuntimeException('Set your pickup PIN in Seller → Shiprocket.');
    }
    $items = json_decode((string)($order['items'] ?? '[]'), true) ?: [];
    $box = ashwa_sr_box_for($items, $c);
    $weight = (float)($ship['weight'] ?? $box['weight']);
    $qs = http_build_query([
        'pickup_postcode' => $c['pickupPin'],
        'delivery_postcode' => $pin,
        'weight' => (string)$weight,
        'cod' => !empty($ship['cod']) ? '1' : '0',
        'declared_value' => (string)(int)round((float)($order['subtotal'] ?? 0)),
    ]);
    if (!empty($ship['sr'])) {
        $qs .= '&order_id=' . (int)$ship['sr'];
    }
    $j = ashwa_sr_request($c, 'courier/serviceability/?' . $qs);
    $list = $j['data']['available_courier_companies'] ?? [];
    if (!$list) {
        $msg = is_string($j['message'] ?? null) && $j['message'] !== ''
            ? (string)$j['message']
            : 'No courier delivers to this PIN code from your pickup address.';
        throw new RuntimeException($msg);
    }
    $rec = (int)($j['data']['shiprocket_recommended_courier_id'] ?? $j['data']['recommended_courier_company_id'] ?? 0);
    $out = [];
    foreach ($list as $x) {
        if (!is_array($x)) {
            continue;
        }
        $id = (int)($x['courier_company_id'] ?? 0);
        $out[] = [
            'id' => $id,
            'name' => (string)($x['courier_name'] ?? ''),
            'rate' => round((float)($x['rate'] ?? $x['freight_charge'] ?? 0), 2),
            'cod' => round((float)($x['cod_charges'] ?? 0), 2),
            'days' => (string)($x['estimated_delivery_days'] ?? ''),
            'etd' => (string)($x['etd'] ?? ''),
            'rating' => (float)($x['rating'] ?? 0),
            'recommended' => $id === $rec,
        ];
    }
    usort($out, static function ($a, $b) {
        if ($a['recommended'] !== $b['recommended']) {
            return $a['recommended'] ? -1 : 1;
        }
        return $a['rate'] <=> $b['rate'];
    });
    return array_slice($out, 0, 25);
}

/** Book courier (AWB), then pickup + label. Freight charged to merchant wallet. */
function ashwa_sr_assign_courier(array &$c, int $orderId, array $ship, int $courierId, ?float $freight = null): array
{
    if (empty($ship['shipment'])) {
        throw new RuntimeException('Push the order to Shiprocket first.');
    }
    if (empty($ship['awb'])) {
        $j = ashwa_sr_request($c, 'courier/assign/awb', [
            'shipment_id' => (int)$ship['shipment'],
            'courier_id' => $courierId,
        ]);
        $d = $j['response']['data'] ?? [];
        if (empty($d['awb_code'])) {
            throw new RuntimeException(
                (string)($d['awb_assign_error'] ?? $j['message'] ?? "Shiprocket couldn't book this courier. Check your wallet balance and try another courier.")
            );
        }
        $ship['awb'] = (string)$d['awb_code'];
        $ship['courier'] = (string)($d['courier_name'] ?? '');
        $ship['courierId'] = (int)($d['courier_company_id'] ?? $courierId);
        if ($freight !== null) {
            $ship['freight'] = $freight;
        }
        $ship['status'] = 'AWB ASSIGNED';
        unset($ship['error']);
        ashwa_sr_save_ship($orderId, $ship);
        ashwa_sr_set_tracking($orderId, $ship);
        // reload tracking into ship for return
        $ship['tracking'] = [
            'courier' => (string)($ship['courier'] ?: 'Courier'),
            'number' => (string)$ship['awb'],
            'url' => ashwa_sr_track_url((string)$ship['awb']),
        ];
    }
    if (empty($ship['pickupAt'])) {
        try {
            $p = ashwa_sr_request($c, 'courier/generate/pickup', ['shipment_id' => [(int)$ship['shipment']]]);
            $ship['pickupAt'] = (string)($p['response']['pickup_scheduled_date'] ?? gmdate('c'));
            $ship['status'] = 'PICKUP SCHEDULED';
        } catch (Throwable $e) {
            $ship['error'] = 'Pickup: ' . $e->getMessage();
        }
    }
    if (empty($ship['label'])) {
        try {
            $l = ashwa_sr_request($c, 'courier/generate/label', ['shipment_id' => [(int)$ship['shipment']]]);
            if (!empty($l['label_url'])) {
                $ship['label'] = (string)$l['label_url'];
            }
        } catch (Throwable $e) {
            /* seller can retry */
        }
    }
    ashwa_sr_save_ship($orderId, $ship);
    return $ship;
}

function ashwa_sr_make_label(array &$c, int $orderId, array $ship): array
{
    if (empty($ship['shipment']) || empty($ship['awb'])) {
        throw new RuntimeException('Book a courier first.');
    }
    $l = ashwa_sr_request($c, 'courier/generate/label', ['shipment_id' => [(int)$ship['shipment']]]);
    if (empty($l['label_url'])) {
        throw new RuntimeException(
            is_string($l['response'] ?? null) && $l['response'] !== ''
                ? (string)$l['response']
                : "Shiprocket couldn't make the label yet. Try again in a minute."
        );
    }
    $ship['label'] = (string)$l['label_url'];
    ashwa_sr_save_ship($orderId, $ship);
    return $ship;
}

function ashwa_sr_cancel(array &$c, int $orderId, array $ship): array
{
    if (empty($ship['sr'])) {
        throw new RuntimeException("This order isn't in Shiprocket.");
    }
    ashwa_sr_request($c, 'orders/cancel', ['ids' => [(int)$ship['sr']]]);
    $next = [
        'tries' => $ship['tries'] ?? 1,
        'status' => 'CANCELED',
        'ref' => $ship['ref'] ?? null,
    ];
    ashwa_sr_save_ship($orderId, $next);
    return $next;
}

/** @return list<array{at:string,act:string,loc:string,st:string}> */
function ashwa_sr_read_scans(mixed $raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $x) {
        if (!is_array($x)) {
            continue;
        }
        $act = trim((string)($x['activity'] ?? $x['status'] ?? ''));
        $st = trim((string)($x['sr-status-label'] ?? $x['status'] ?? ''));
        if ($act === '' && $st === '') {
            continue;
        }
        $out[] = [
            'at' => substr((string)($x['date'] ?? $x['sr-status-date'] ?? ''), 0, 40),
            'act' => mb_substr($act, 0, 240),
            'loc' => mb_substr(trim((string)($x['location'] ?? '')), 0, 120),
            'st' => mb_substr($st, 0, 60),
        ];
    }
    return $out;
}

function ashwa_sr_merge_scans(array $old, array $add): array
{
    $seen = [];
    $all = array_merge($add, $old);
    $out = [];
    foreach ($all as $x) {
        $k = ($x['at'] ?? '') . '|' . ($x['act'] ?? '') . '|' . ($x['loc'] ?? '');
        if (isset($seen[$k])) {
            continue;
        }
        $seen[$k] = true;
        $out[] = $x;
    }
    usort($out, static function ($a, $b) {
        $ta = strtotime(str_replace(' ', 'T', (string)($a['at'] ?? ''))) ?: 0;
        $tb = strtotime(str_replace(' ', 'T', (string)($b['at'] ?? ''))) ?: 0;
        return $tb <=> $ta;
    });
    return array_slice($out, 0, 60);
}

function ashwa_sr_map_status(string $name, ?int $id = null): ?string
{
    $s = strtoupper(preg_replace('/[_-]+/', ' ', trim($name)) ?? '');
    $n = $id ?? -1;
    if (in_array($n, [10, 14], true) || preg_match('/RTO DELIVERED|RTO ACKNOWLEDGED|RETURN DELIVERED/', $s)) {
        return 'returned';
    }
    if (in_array($n, [9, 40, 41, 46], true) || preg_match('/^RTO|RETURN/', $s)) {
        return null;
    }
    if (in_array($n, [8, 16, 45], true) || str_contains($s, 'CANCEL')) {
        return null;
    }
    if ($n === 7 || $s === 'DELIVERED') {
        return 'delivered';
    }
    if ($n === 17 || str_contains($s, 'OUT FOR DELIVERY')) {
        return 'out_for_delivery';
    }
    if (in_array($n, [6, 18, 38, 42, 21, 22], true) || preg_match('/PICKED UP|IN TRANSIT|SHIPPED|REACHED|DESTINATION|MISROUTED|DELAYED|UNDELIVERED/', $s)) {
        return 'shipped';
    }
    if (in_array($n, [1, 2, 3, 4, 5, 15, 19, 27], true) || preg_match('/PICKUP|MANIFEST|AWB ASSIGNED|LABEL GENERATED|READY TO SHIP/', $s)) {
        return 'packed';
    }
    return null;
}

function ashwa_sr_is_rto(string $name, ?int $id = null): bool
{
    return in_array($id ?? -1, [9, 10, 14, 40, 41, 46], true) || (bool)preg_match('/^RTO/', strtoupper($name));
}

function ashwa_sr_should_move(string $current, string $next): bool
{
    $rank = ['new' => 0, 'confirmed' => 1, 'processing' => 2, 'packed' => 3, 'shipped' => 4, 'out_for_delivery' => 5, 'delivered' => 6];
    if ($current === 'cancelled' || $current === 'returned') {
        return false;
    }
    if ($next === 'returned') {
        return true;
    }
    if ($current === 'delivered') {
        return false;
    }
    return ($rank[$next] ?? -1) > ($rank[$current] ?? -1);
}

function ashwa_sr_apply_courier_status(array $order, array &$ship, array $u): ?string
{
    if (!empty($u['scans'])) {
        $ship['scans'] = ashwa_sr_merge_scans($ship['scans'] ?? [], $u['scans']);
    }
    if (!empty($u['awb']) && empty($ship['awb'])) {
        $ship['awb'] = (string)$u['awb'];
    }
    if (!empty($u['courier'])) {
        $ship['courier'] = (string)$u['courier'];
    }
    if (!empty($u['name'])) {
        $ship['status'] = strtoupper((string)$u['name']);
    }
    if (isset($u['id'])) {
        $ship['statusId'] = (int)$u['id'];
    }
    if (!empty($u['etd'])) {
        $ship['etd'] = (string)$u['etd'];
    }
    if (ashwa_sr_is_rto((string)($u['name'] ?? ''), isset($u['id']) ? (int)$u['id'] : null)) {
        $ship['rto'] = true;
    }
    ashwa_sr_save_ship((int)$order['id'], $ship);
    ashwa_sr_set_tracking((int)$order['id'], $ship);
    $next = ashwa_sr_map_status((string)($u['name'] ?? ''), isset($u['id']) ? (int)$u['id'] : null);
    if ($next && ashwa_sr_should_move((string)$order['status'], $next)) {
        $log = [];
        if (!empty($order['status_log'])) {
            $log = is_string($order['status_log']) ? (json_decode($order['status_log'], true) ?: []) : (array)$order['status_log'];
        }
        $log[] = ['s' => $next, 'at' => gmdate('c')];
        ashwa_exec(
            'UPDATE `' . ashwa_table('orders') . '` SET status=?, status_log=? WHERE id=?',
            [$next, json_encode($log, JSON_UNESCAPED_UNICODE), (int)$order['id']]
        );
        return $next;
    }
    return null;
}

function ashwa_sr_refresh_tracking(array $order, array &$c, array $ship): array
{
    if (empty($ship['awb']) && empty($ship['shipment'])) {
        return $ship;
    }
    $path = !empty($ship['awb'])
        ? 'courier/track/awb/' . rawurlencode((string)$ship['awb'])
        : 'courier/track/shipment/' . (int)$ship['shipment'];
    $j = ashwa_sr_request($c, $path);
    $t = $j['tracking_data'] ?? null;
    $cur = is_array($t) ? ($t['shipment_track'][0] ?? null) : null;
    if (!is_array($t) || !is_array($cur) || empty($cur['current_status'])) {
        return $ship;
    }
    ashwa_sr_apply_courier_status($order, $ship, [
        'name' => (string)$cur['current_status'],
        'id' => isset($t['shipment_status']) ? (int)$t['shipment_status'] : null,
        'etd' => (string)($t['etd'] ?? $cur['edd'] ?? ''),
        'awb' => isset($cur['awb_code']) ? (string)$cur['awb_code'] : null,
        'courier' => isset($cur['courier_name']) ? (string)$cur['courier_name'] : null,
        'scans' => ashwa_sr_read_scans($t['shipment_track_activities'] ?? []),
    ]);
    // reload ship from DB
    $row = ashwa_fetch('SELECT ship, status FROM `' . ashwa_table('orders') . '` WHERE id=?', [(int)$order['id']]);
    if ($row) {
        $ship = !empty($row['ship']) ? (json_decode((string)$row['ship'], true) ?: $ship) : $ship;
    }
    return $ship;
}

function ashwa_sr_pushable(array $o): bool
{
    if (in_array($o['status'] ?? '', ['cancelled', 'returned', 'delivered', 'return_requested'], true)) {
        return false;
    }
    if (($o['pay_method'] ?? '') === 'cod') {
        return true;
    }
    return in_array($o['pay_status'] ?? '', ['paid', 'verified'], true);
}

function ashwa_sr_delivery_failed(?array $ship): bool
{
    if (!$ship || empty($ship['awb']) || ($ship['status'] ?? '') === 'CANCELED' || !empty($ship['rto'])) {
        return false;
    }
    $id = (int)($ship['statusId'] ?? 0);
    $st = (string)($ship['status'] ?? '');
    return $id === 21 || (bool)preg_match('/UNDELIVERED|NDR|FAILED/', $st);
}
