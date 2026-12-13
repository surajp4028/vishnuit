<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_redirect(ashwa_url('seller/appearance-site.php'));
