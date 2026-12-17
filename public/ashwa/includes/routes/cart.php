<?php
declare(strict_types=1);

$store = ashwa_store_settings();
$pageTitle = 'Cart & checkout — ' . $store['name'];
require_once ASHWA_ROOT . '/includes/gst-states.php';

function ashwa_cart_wants_json(): bool
{
    $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
    return str_contains($accept, 'application/json')
        || ($_POST['ajax'] ?? '') === '1'
        || strcasecmp($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '', 'XMLHttpRequest') === 0;
}

function ashwa_cart_fail(string $msg, int $code = 422, array $extra = []): never
{
    if (ashwa_cart_wants_json()) {
        ashwa_json(array_merge(['error' => $msg], $extra), $code);
    }
    ashwa_flash('error', $msg);
    ashwa_redirect(ashwa_url('cart'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'quote') {
    header('Content-Type: application/json; charset=utf-8');
    $itemsRaw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
    if (!is_array($itemsRaw)) {
        $itemsRaw = [];
    }
    $method = (string)($_POST['pay_method'] ?? 'cod');
    $methodIds = array_column(ashwa_payment_methods($store), 'id');
    if (!in_array($method, $methodIds, true)) {
        $method = $methodIds[0] ?? 'cod';
    }
    $couponCode = ashwa_str($_POST['coupon'] ?? '', 40);
    $dest = [
        'state' => ashwa_str($_POST['state'] ?? '', 2) ?: null,
        'pincode' => preg_replace('/\D/', '', (string)($_POST['pincode'] ?? '')) ?: null,
        'city' => ashwa_str($_POST['city'] ?? '', 80) ?: null,
    ];
    if (is_string($dest['pincode'])) {
        $dest['pincode'] = substr($dest['pincode'], 0, 6);
    }
    $quote = ashwa_checkout_quote($store, $itemsRaw, $method, $couponCode, $dest);
    $offers = ashwa_fetch_all(
        'SELECT code, description, first_order FROM `' . ashwa_table('coupons') . "` WHERE active=1 AND show_on_store=1 AND (starts_at IS NULL OR starts_at <= ?) AND (ends_at IS NULL OR ends_at >= ?) ORDER BY id DESC LIMIT 12",
        [ashwa_now(), ashwa_now()]
    );
    $offersOut = array_map(static function (array $o): array {
        return [
            'code' => (string)$o['code'],
            'summary' => (string)($o['description'] ?: 'Special offer'),
            'firstOrder' => !empty($o['first_order']),
        ];
    }, $offers);
    $taxQ = is_array($quote['tax'] ?? null) ? $quote['tax'] : null;
    ashwa_json([
        'quote' => [
            'total' => $quote['total'],
            'shipping' => $quote['shipping'],
            'gst' => $quote['gst'],
            'taxable' => $quote['taxable'] ?? null,
            'inclusive' => !empty($quote['inclusive']),
            'igst' => !empty($quote['igst']),
            'cgst' => $taxQ['cgst'] ?? null,
            'sgst' => $taxQ['sgst'] ?? null,
            'items' => $quote['subtotal'],
            'discount' => $quote['discount'],
            'coupon' => $quote['coupon']['code'] ?? null,
            'digitalOnly' => !empty($quote['digitalOnly']),
            'hasDigital' => !empty($quote['hasDigital']),
        ],
        'coupon' => $quote['coupon'],
        'couponError' => $quote['couponError'],
        'offers' => $offersOut,
        'digitalOnly' => !empty($quote['digitalOnly']),
        'hasDigital' => !empty($quote['hasDigital']),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'place_order') {
    if (!ashwa_csrf_verify()) {
        ashwa_cart_fail('Invalid security token. Please refresh and try again.', 403);
    }
    $method = (string)($_POST['pay_method'] ?? 'cod');
    $methodIds = array_column(ashwa_payment_methods($store), 'id');
    if (!in_array($method, $methodIds, true)) {
        ashwa_cart_fail('That payment method is not available.');
    }

    $itemsRaw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
    if (!is_array($itemsRaw) || !$itemsRaw) {
        ashwa_cart_fail('Your bag is empty.');
    }

    $resolved = ashwa_cart_lines_from_json($itemsRaw);
    if (!$resolved) {
        ashwa_cart_fail('Could not resolve products.');
    }
    $lines = $resolved['lines'];
    $subtotal = $resolved['subtotal'];

    $name = ashwa_str($_POST['name'] ?? '', 120);
    $phone = preg_replace('/\D/', '', (string)($_POST['phone'] ?? ''));
    $email = strtolower(ashwa_str($_POST['email'] ?? '', 190));
    $createAccount = !empty($_POST['create_account']);
    $password = (string)($_POST['password'] ?? '');
    $password2 = (string)($_POST['password2'] ?? '');
    $line1 = ashwa_str($_POST['line1'] ?? $_POST['address'] ?? '', 500);
    $landmark = ashwa_str($_POST['landmark'] ?? '', 120);
    $address = $landmark !== '' ? $line1 . "\n" . $landmark : $line1;
    $city = ashwa_str($_POST['city'] ?? '', 80);
    $state = ashwa_str($_POST['state'] ?? '', 80);
    $pincode = ashwa_str($_POST['pincode'] ?? '', 12);
    $utr = ashwa_str($_POST['utr'] ?? '', 40);
    $buyerGstin = strtoupper(ashwa_str($_POST['gstin'] ?? '', 15));
    $company = ashwa_str($_POST['company'] ?? '', 120);
    $note = ashwa_str($_POST['note'] ?? '', 500);
    if ($company !== '') {
        $note = ($note !== '' ? $note . "\n" : '') . 'Business: ' . $company;
    }

    $pricedItems = array_map(static fn(array $l): array => [
        'id' => (int)$l['id'],
        'price' => (float)$l['price'],
        'qty' => (int)$l['qty'],
        'category_id' => $l['category_id'] ?? null,
        'on_sale' => !empty($l['on_sale']),
    ], $lines);

    $couponCode = ashwa_str($_POST['coupon'] ?? '', 40);
    $stateCode = preg_match('/^\d{2}$/', $state) ? $state : '';
    if ($stateCode === '' && $state !== '') {
        foreach (ASHWA_GST_STATES as [$c, $n]) {
            if (strcasecmp($n, $state) === 0) {
                $stateCode = $c;
                break;
            }
        }
    }
    $dest = [
        'state' => $stateCode !== '' ? $stateCode : null,
        'pincode' => preg_replace('/\D/', '', $pincode) ? substr(preg_replace('/\D/', '', $pincode) ?? '', 0, 6) : null,
        'city' => $city !== '' ? $city : null,
    ];
    $quote = ashwa_checkout_quote($store, $itemsRaw, $method, $couponCode, $dest);
    // Re-check with phone for per-customer / first-order rules at order time
    if ($couponCode !== '') {
        $applied = ashwa_apply_coupon_full($couponCode, $pricedItems, $phone ?: null);
        if (isset($applied['error'])) {
            ashwa_cart_fail((string)$applied['error'], 422, ['coupon' => true]);
        }
        $quote['discount'] = (float)$applied['discount'];
        $quote['freeShipping'] = !empty($applied['freeShipping']);
        $quote['coupon'] = [
            'code' => (string)$applied['coupon']['code'],
            'discount' => (float)$applied['discount'],
            'freeShipping' => !empty($applied['freeShipping']),
            'summary' => ashwa_coupon_summary($applied['coupon']),
        ];
        $digitalOnly = !empty($quote['digitalOnly']) || ashwa_cart_is_digital_only($lines);
        $shipQty = 0;
        foreach ($lines as $l) {
            if (empty($l['digital'])) {
                $shipQty += (int)$l['qty'];
            }
        }
        $shipRules = ashwa_shipping_hydrate($store['storefront']['shipping'] ?? []);
        if ($digitalOnly || $quote['freeShipping']) {
            $shipping = 0.0;
        } else {
            $shipping = ashwa_shipping_charge($shipRules, $method, $subtotal - $quote['discount'], $shipQty, $dest);
        }
        $tax = $store['tax'] ?? ashwa_defaults_tax();
        $break = ashwa_tax_breakdown($tax, $lines, $subtotal, (float)$quote['discount'], $shipping, $dest['state'] ?? null);
        $quote['shipping'] = $shipping;
        $quote['gst'] = $break['gst'];
        $quote['taxable'] = $break['taxable'];
        $quote['inclusive'] = $break['inclusive'];
        $quote['igst'] = $break['igst'];
        $quote['tax'] = $break;
        $quote['total'] = max(0.0, ashwa_money2($subtotal - (float)$quote['discount'] + $shipping + $break['extra']));
        $quote['couponError'] = null;
        $quote['digitalOnly'] = $digitalOnly;
    }

    $shipping = $quote['shipping'];
    $discount = $quote['discount'];
    $gst = $quote['gst'];
    $total = $quote['total'];
    $taxSnap = is_array($quote['tax'] ?? null) ? $quote['tax'] : null;
    $digitalOnly = !empty($quote['digitalOnly']) || ashwa_cart_is_digital_only($lines);
    $couponRow = null;
    if ($quote['coupon']) {
        $couponRow = ashwa_fetch('SELECT * FROM `' . ashwa_table('coupons') . '` WHERE code=? LIMIT 1', [$quote['coupon']['code']]);
    }
    if ($quote['couponError']) {
        ashwa_cart_fail($quote['couponError'], 422, ['coupon' => true]);
    }

    $shipRules = $store['storefront']['shipping'] ?? [];
    $minOrder = (float)($shipRules['minOrder'] ?? 0);
    if ($minOrder > 0 && $subtotal < $minOrder) {
        ashwa_cart_fail('Minimum order is ' . ashwa_rupee($minOrder));
    }
    if (!empty($store['storefront']['closed']['on'])) {
        ashwa_cart_fail((string)($store['storefront']['closed']['message'] ?: 'Store is closed.'), 423);
    }

    if (strlen($name) < 2 || strlen($phone) < 10) {
        ashwa_cart_fail('Please fill name and phone.');
    }
    // Digital-only carts skip shipping address (Woo virtual checkout). Mixed/physical still need it.
    if (!$digitalOnly && strlen($line1) < 5) {
        ashwa_cart_fail('Please fill name, phone and address.');
    }
    if ($digitalOnly) {
        $line1 = $line1 !== '' ? $line1 : 'Digital delivery';
        $address = $line1;
        $city = $city !== '' ? $city : '—';
        $state = $state !== '' ? $state : '—';
        $pincode = $pincode !== '' ? $pincode : '000000';
        $shipping = 0.0;
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        ashwa_cart_fail('Enter a valid email — you’ll use it to log in and track orders.');
    }
    if ($method === 'upi' && $utr === '') {
        ashwa_cart_fail('Enter your UPI transaction ID (UTR).');
    }

    // Logged-in customer keeps the order; guests map/create only when seller allows guest checkout.
    $me = ashwa_current_user();
    $customerId = null;
    if ($me && ($me['role'] ?? '') === 'customer') {
        $customerId = (int)$me['id'];
    } else {
        $guestOn = ($store['storefront']['guestCheckout'] ?? true) !== false;
        if (!$guestOn) {
            ashwa_cart_fail('Please log in to place an order.', 401, ['login' => true]);
        }
        if ($createAccount) {
            if (strlen($password) < 8) {
                ashwa_cart_fail('Choose a password of at least 8 characters to create your account.');
            }
            if ($password !== $password2) {
                ashwa_cart_fail('Passwords do not match.');
            }
            $reg = ashwa_register_customer($name, $email, $phone, $password);
            if (empty($reg['ok'])) {
                ashwa_cart_fail((string)($reg['error'] ?? 'Could not create account.'), 409, ['login' => true]);
            }
            $customerId = (int)($reg['user']['id'] ?? 0) ?: null;
        }
    }

    $orderNo = ashwa_order_no();
    $gateway = null;
    $orderRef = null;
    $deferCoupon = false;
    if (!in_array($method, ['cod', 'upi'], true)) {
        $prep = ashwa_apply_filters('ashwa_checkout_gateway', null, $method, $store, (float)$total, $orderNo);
        if (!is_array($prep) || empty($prep['ok'])) {
            $why = is_array($prep) ? (string)($prep['error'] ?? '') : '';
            ashwa_cart_fail($why !== '' ? $why : 'That payment method is not available.', 502);
        }
        $gateway = is_array($prep['gateway'] ?? null) ? $prep['gateway'] : null;
        $orderRef = isset($prep['order_ref']) ? (string)$prep['order_ref'] : null;
        $deferCoupon = !empty($prep['defer_coupon']);
    }

    $payStatus = $method === 'cod' ? 'cod' : 'pending';
    $linesOut = array_map(static function (array $l): array {
        unset($l['on_sale'], $l['category_id']);
        // Keep product_type + digital_files snapshot for post-pay downloads.
        return $l;
    }, $lines);

    $held = function_exists('ashwa_inventory_reserve') ? ashwa_inventory_reserve($linesOut) : ['ok' => true];
    if (empty($held['ok'])) {
        ashwa_cart_fail((string)($held['error'] ?? 'That item just sold out.'), 409);
    }

    // Prefer GST state code on the order so invoices can decide CGST+SGST vs IGST.
    $stateForOrder = $stateCode !== '' ? $stateCode : $state;
    $taxJson = $taxSnap ? json_encode($taxSnap, JSON_UNESCAPED_UNICODE) : null;
    try {
    ashwa_exec(
        'INSERT INTO `' . ashwa_table('orders') . '` (order_no, customer_id, owner_verified, name, phone, email, address, city, state, pincode, items, subtotal, shipping, discount, gst, tax_json, total, coupon_code, pay_method, utr, rzp_order_id, pay_status, status, note, gstin)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
        [
            $orderNo, $customerId, $customerId !== null ? 1 : 0, $name, $phone, $email ?: null, $address, $city, $stateForOrder, $pincode,
            json_encode($linesOut, JSON_UNESCAPED_UNICODE), $subtotal, $shipping, $discount, $gst, $taxJson, $total,
            $couponRow['code'] ?? null, $method, $utr ?: null, $orderRef, $payStatus, 'new', $note ?: null,
            $buyerGstin !== '' ? $buyerGstin : null,
        ]
    );
    } catch (Throwable $e) {
        if (function_exists('ashwa_inventory_release')) {
            ashwa_inventory_release($linesOut);
        }
        throw $e;
    }
    if ($orderRef !== null) {
        $_SESSION['gateway_orders'][(string)$orderRef] = time();
        $_SESSION['gateway_orders'] = array_slice($_SESSION['gateway_orders'], -25, null, true);
    }
    // Usage is counted from live orders; only bump the denormalized counter for settled methods.
    // Gateways that defer the coupon bump it after payment is verified.
    if ($couponRow && !$deferCoupon) {
        ashwa_exec('UPDATE `' . ashwa_table('coupons') . '` SET used_count = used_count + 1 WHERE id=?', [(int)$couponRow['id']]);
    }

    $to = $store['contact']['email'] ?? '';
    if ($to && function_exists('ashwa_notify_merchant_new_order')) {
        ashwa_notify_merchant_new_order((string)$to, [
            'order_no' => $orderNo,
            'total' => $total,
            'pay_method' => $method,
            'name' => $name,
            'phone' => $phone,
            'email' => $email,
            'items' => $linesOut,
            'subtotal' => $subtotal,
            'shipping' => $shipping,
            'discount' => $discount,
            'gst' => $gst,
            'coupon_code' => $couponRow['code'] ?? null,
            'address' => $address,
            'city' => $city,
            'pincode' => $pincode,
        ]);
    } elseif ($to) {
        ashwa_mail($to, 'New order ' . $orderNo, '<p>New order <strong>' . e($orderNo) . '</strong> for ' . e(ashwa_rupee($total)) . ' via ' . e($method) . '.</p><p>' . e($name) . ' · ' . e($phone) . ($email !== '' ? ' · ' . e($email) : '') . '</p>');
    }

    $orderRow = [
        'order_no' => $orderNo,
        'name' => $name,
        'email' => $email !== '' ? $email : null,
        'phone' => $phone,
        'pay_method' => $method,
        'pay_status' => $payStatus,
        'status' => 'new',
        'total' => $total,
        'items' => json_encode($linesOut, JSON_UNESCAPED_UNICODE),
        'subtotal' => $subtotal,
        'shipping' => $shipping,
        'discount' => $discount,
        'gst' => $gst,
        'coupon_code' => $couponRow['code'] ?? null,
        'address' => $address,
        'city' => $city,
        'pincode' => $pincode,
    ];
    try {
        ashwa_notify_order_placed($orderRow);
    } catch (Throwable $e) {
        error_log('[ashwa] buyer place mail: ' . $e->getMessage());
    }
    $downloads = ashwa_order_downloads($orderRow);
    $downloadsPending = ashwa_order_has_pending_digital($orderRow);

    if (ashwa_cart_wants_json()) {
        $out = [
            'ok' => true,
            'orderNo' => $orderNo,
            'subtotal' => $subtotal,
            'total' => $total,
            'method' => $method,
            'digitalOnly' => $digitalOnly,
            'downloads' => $downloads,
            'downloadsPending' => $downloadsPending,
        ];
        if ($gateway) {
            $gateway['csrf'] = ashwa_csrf_token();
            $out['gateway'] = $gateway;
        }
        ashwa_json($out);
    }

    ashwa_view('store/order-done', [
        'store' => $store,
        'orderNo' => $orderNo,
        'total' => $total,
        'method' => $method,
        'downloads' => $downloads,
        'downloadsPending' => $downloadsPending,
        'pageTitle' => 'Order placed — ' . $store['name'],
    ], 'store');
    return;
}

ashwa_view('store/cart', compact('store', 'pageTitle'), 'store');
