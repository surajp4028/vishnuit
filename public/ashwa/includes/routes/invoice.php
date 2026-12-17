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

$user = ashwa_current_user();
$ok = $user && (in_array($user['role'], ['admin', 'seller'], true)
    || (!empty($order['owner_verified']) && (int)$order['customer_id'] === (int)$user['id']));
$expires = (int)($_GET['expires'] ?? 0);
if (!$ok && $expires >= time() && is_string($_GET['signature'] ?? null)) {
    $ok = hash_equals(ashwa_invoice_signature($orderNo, $expires), $_GET['signature']);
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
