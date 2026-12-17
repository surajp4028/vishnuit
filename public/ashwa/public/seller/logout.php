<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit;
}
ashwa_require_csrf();
ashwa_logout();
ashwa_redirect(ashwa_url('seller/login.php'));
