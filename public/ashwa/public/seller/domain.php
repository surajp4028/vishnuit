<?php
declare(strict_types=1);
/**
 * No in-app domain manager (Hostinger / DNS is outside Ashwa).
 * Old bookmarks → silent redirect to dashboard.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_redirect(ashwa_url('seller/'));
