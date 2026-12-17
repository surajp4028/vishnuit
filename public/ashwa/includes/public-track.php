<?php
declare(strict_types=1);

/** Public guest order tracking — mask PII, match order_no + phone/email, rate-limit lookups. */

function ashwa_rate_limit_path(string $key): string
{
    $dir = ASHWA_ROOT . '/storage/rate-limits';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        return '';
    }
    return $dir . '/' . hash('sha256', $key) . '.json';
}

function ashwa_rate_limit(string $key, int $max = 8, int $windowSec = 600): bool
{
    $file = ashwa_rate_limit_path($key);
    $handle = $file === '' ? false : @fopen($file, 'c+');
    if (!$handle) {
        return false;
    }
    try {
        if (!flock($handle, LOCK_EX)) {
            return false;
        }
        $now = time();
        $bucket = json_decode((string)stream_get_contents($handle), true);
        if (!is_array($bucket) || $now >= ($bucket['t'] ?? 0) + $windowSec) {
            $bucket = ['t' => $now, 'n' => 0];
        }
        $bucket['n']++;
        rewind($handle);
        return ftruncate($handle, 0) && fwrite($handle, json_encode($bucket)) !== false && $bucket['n'] <= $max;
    } finally {
        fclose($handle);
    }
}

/** Drop a throttle bucket (e.g. after a successful login). */
function ashwa_rate_limit_clear(string $key): void
{
    $file = ashwa_rate_limit_path($key);
    if ($file === '' || !is_file($file) || !($handle = @fopen($file, 'r+'))) {
        return;
    }
    try {
        if (flock($handle, LOCK_EX)) {
            ftruncate($handle, 0);
        }
    } finally {
        fclose($handle);
    }
}

function ashwa_digits_phone(string $v): string
{
    $d = preg_replace('/\D+/', '', $v) ?? '';
    if (str_starts_with($d, '91') && strlen($d) === 12) {
        $d = substr($d, 2);
    }
    if (str_starts_with($d, '0') && strlen($d) === 11) {
        $d = substr($d, 1);
    }
    return $d;
}

function ashwa_mask_phone(?string $phone): ?string
{
    $d = ashwa_digits_phone((string)$phone);
    if (strlen($d) < 4) {
        return $phone ? '••••' : null;
    }
    $last = substr($d, -4);
    return '••••••' . $last;
}

function ashwa_mask_email(?string $email): ?string
{
    $e = strtolower(trim((string)$email));
    $i = strpos($e, '@');
    if ($i === false || $i < 1) {
        return $email ? '••••@••••' : null;
    }
    $user = substr($e, 0, $i);
    $domain = substr($e, $i + 1);
    $keep = substr($user, 0, 1);
    return $keep . '•••@' . $domain;
}

function ashwa_mask_name(?string $name): string
{
    $parts = preg_split('/\s+/', trim((string)$name)) ?: [];
    $parts = array_values(array_filter($parts, static fn($p) => $p !== ''));
    if (!$parts) {
        return 'Customer';
    }
    $out = [];
    foreach ($parts as $p) {
        $out[] = strlen($p) <= 1 ? $p : ($p[0] . str_repeat('•', min(4, strlen($p) - 1)));
    }
    return implode(' ', $out);
}

function ashwa_mask_address(?string $address, ?string $city = null, ?string $pincode = null): ?string
{
    $city = trim((string)$city);
    $pin = preg_replace('/\D+/', '', (string)$pincode) ?? '';
    $pin = substr($pin, 0, 6);
    if ($city !== '' || $pin !== '') {
        $pinMask = strlen($pin) === 6 ? (substr($pin, 0, 3) . '•••') : ($pin !== '' ? $pin : null);
        return implode(' · ', array_filter([$city !== '' ? $city : null, $pinMask]));
    }
    $raw = trim((string)$address);
    if ($raw === '') {
        return null;
    }
    $first = trim(explode("\n", explode(',', $raw)[0])[0]);
    if (strlen($first) <= 4) {
        return '••••';
    }
    return substr($first, 0, 2) . '••••';
}

/**
 * @return array{
 *   no:string,status:string,at:string,subtotal:float,
 *   items:list<array{name:string,variant:?string,qty:int,price:float}>,
 *   log:list<array{s:string,at:string}>,
 *   tracking:?array{courier:string,number:string,url:string},
 *   etd:?string,
 *   phoneMasked:?string,emailMasked:?string,addressMasked:?string,nameMasked:string
 * }|null
 */
function ashwa_lookup_public_track(string $orderNo, string $phone = '', string $email = ''): ?array
{
    $orderNo = strtoupper(trim($orderNo));
    $phone = trim($phone);
    $email = strtolower(trim($email));
    if ($orderNo === '' || ($phone === '' && $email === '')) {
        return null;
    }

    $row = ashwa_fetch(
        'SELECT * FROM `' . ashwa_table('orders') . '` WHERE UPPER(order_no)=? LIMIT 1',
        [$orderNo]
    );
    if (!$row) {
        return null;
    }

    $okPhone = false;
    if ($phone !== '') {
        $a = ashwa_digits_phone((string)($row['phone'] ?? ''));
        $b = ashwa_digits_phone($phone);
        $okPhone = $a !== '' && $b !== '' && substr($a, -10) === substr($b, -10);
    }
    $okEmail = false;
    if ($email !== '') {
        $a = strtolower(trim((string)($row['email'] ?? '')));
        $okEmail = $a !== '' && $a === $email;
    }
    if (!$okPhone && !$okEmail) {
        return null;
    }

    $items = [];
    foreach (ashwa_order_items_with_images($row['items'] ?? '[]') as $it) {
        $items[] = [
            'name' => (string)($it['name'] ?? 'Item'),
            'variant' => isset($it['variant']) ? (string)$it['variant'] : null,
            'qty' => (int)($it['qty'] ?? 1) ?: 1,
            'price' => (float)($it['price'] ?? 0),
            'image_url' => $it['image_url'] ?? null,
        ];
    }

    $logRaw = json_decode((string)($row['status_log'] ?? '[]'), true);
    $log = [];
    if (is_array($logRaw)) {
        foreach ($logRaw as $l) {
            if (!is_array($l) || empty($l['s'])) {
                continue;
            }
            $log[] = ['s' => (string)$l['s'], 'at' => (string)($l['at'] ?? '')];
        }
    }

    $ship = json_decode((string)($row['ship'] ?? 'null'), true);
    if (!is_array($ship)) {
        $ship = [];
    }
    $trk = is_array($ship['tracking'] ?? null) ? $ship['tracking'] : [];
    $awb = (string)($trk['number'] ?? $ship['awb'] ?? '');
    $courier = (string)($trk['courier'] ?? $ship['courier'] ?? '');
    $url = (string)($trk['url'] ?? '');
    if ($url === '' && $awb !== '' && function_exists('ashwa_sr_track_url')) {
        $url = ashwa_sr_track_url($awb);
    }
    $tracking = ($awb !== '' || $courier !== '')
        ? ['courier' => $courier, 'number' => $awb, 'url' => $url]
        : null;

    $created = (string)($row['created_at'] ?? '');
    try {
        $at = (new DateTimeImmutable($created))->format(DateTimeInterface::ATOM);
    } catch (Throwable) {
        $at = $created;
    }

    return [
        'no' => (string)$row['order_no'],
        'status' => (string)($row['status'] ?? 'new'),
        'at' => $at,
        'subtotal' => (float)($row['total'] ?? $row['subtotal'] ?? 0),
        'items' => $items,
        'log' => $log,
        'tracking' => $tracking,
        'etd' => isset($ship['etd']) ? (string)$ship['etd'] : null,
        'phoneMasked' => ashwa_mask_phone(isset($row['phone']) ? (string)$row['phone'] : null),
        'emailMasked' => ashwa_mask_email(isset($row['email']) ? (string)$row['email'] : null),
        'addressMasked' => ashwa_mask_address(
            isset($row['address']) ? (string)$row['address'] : null,
            isset($row['city']) ? (string)$row['city'] : null,
            isset($row['pincode']) ? (string)$row['pincode'] : null
        ),
        'nameMasked' => ashwa_mask_name(isset($row['name']) ? (string)$row['name'] : null),
    ];
}
