<?php
declare(strict_types=1);

$store = ashwa_store_settings();
$parts = explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'));
$invIdx = array_search('invoice', $parts, true);
$raw = $parts[($invIdx !== false ? $invIdx : 0) + 1] ?? '';
$orderNo = preg_replace('/\.pdf$/i', '', $raw) ?? '';
$orderNo = ashwa_str($orderNo, 40);
if ($orderNo === '') {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}

$order = ashwa_fetch('SELECT * FROM `' . ashwa_table('orders') . '` WHERE order_no=? LIMIT 1', [$orderNo]);
if (!$order) {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}

// Seller always; customer if phone/email matches session
$user = ashwa_current_user();
$ok = $user && in_array($user['role'] ?? '', ['admin', 'seller'], true);
if (!$ok && $user && ($user['role'] ?? '') === 'customer') {
    $phone = preg_replace('/\D/', '', (string)($user['phone'] ?? ''));
    $email = strtolower((string)($user['email'] ?? ''));
    $ok = ($phone && $phone === preg_replace('/\D/', '', (string)$order['phone']))
        || ($email !== '' && $email === strtolower((string)($order['email'] ?? '')));
}
if (!$ok) {
    // Tokenless public link for guest checkout: allow with matching phone query (optional soft gate)
    $qPhone = preg_replace('/\D/', '', (string)($_GET['phone'] ?? ''));
    if ($qPhone && $qPhone === preg_replace('/\D/', '', (string)$order['phone'])) {
        $ok = true;
    }
}
if (!$ok) {
    ashwa_flash('error', 'Please log in to download this invoice.');
    ashwa_redirect(ashwa_url('login?next=' . rawurlencode(ashwa_web_path('invoice/' . $orderNo . '.pdf'))));
}

$data = ashwa_invoice_data_for_order($order, $store);
$pdf = ashwa_render_invoice_pdf($data);
$filename = 'Invoice-' . preg_replace('/[^A-Za-z0-9_-]/', '-', $data['number']) . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . strlen($pdf));
header('Cache-Control: private, max-age=0, must-revalidate');
echo $pdf;
exit;
