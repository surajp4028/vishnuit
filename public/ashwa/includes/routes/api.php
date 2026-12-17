<?php
declare(strict_types=1);

$parts = explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'));
// Strip base path segments if site is in a subfolder (parts[0] may be base)
$apiIdx = array_search('api', $parts, true);
if ($apiIdx === false) {
    ashwa_json(['error' => 'Not found'], 404);
}
$action = $parts[$apiIdx + 1] ?? '';
$idPart = $parts[$apiIdx + 2] ?? '';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
ashwa_do_action('ashwa_api_dispatch', (string)$action, $method);

function ashwa_api_json_body(): array
{
    $raw = file_get_contents('php://input') ?: '';
    $j = json_decode($raw, true);
    return is_array($j) ? $j : [];
}

function ashwa_api_require_csrf(?array $body = null): void
{
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($body['csrf'] ?? $body['_csrf'] ?? null);
    if (!ashwa_csrf_verify(is_string($token) ? $token : null)) {
        ashwa_json(['error' => 'Invalid CSRF'], 403);
    }
}

/* -------- media upload / list (seller) -------- */
if ($action === 'upload' && $method === 'POST') {
    ashwa_require_seller();
    if (!ashwa_csrf_verify($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        ashwa_json(['error' => 'Invalid CSRF'], 403);
    }
    $kind = ashwa_str($_POST['kind'] ?? 'product', 20);
    $file = $_FILES['file'] ?? null;
    if (!$file) {
        ashwa_json(['error' => 'No file'], 422);
    }
    $r = ashwa_handle_upload($file, $kind);
    if (!$r['ok']) {
        ashwa_json(['error' => $r['error']], 422);
    }
    ashwa_json(['ok' => true, 'path' => $r['path'], 'url' => $r['url'], 'id' => $r['id'], 'key' => $r['path']]);
}

/** Premium media editor: replace original in-place, or save as a new library file. */
if ($action === 'media-edit' && $method === 'POST') {
    ashwa_require_seller();
    if (!ashwa_csrf_verify($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        ashwa_json(['error' => 'Invalid CSRF'], 403);
    }
    $mode = ashwa_str($_POST['mode'] ?? 'new', 20);
    $file = $_FILES['file'] ?? null;
    if (!$file) {
        ashwa_json(['error' => 'No file'], 422);
    }
    if ($mode === 'replace') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            ashwa_json(['error' => 'Missing media id'], 422);
        }
        $r = ashwa_media_replace($id, $file);
        if (!$r['ok']) {
            ashwa_json(['error' => $r['error'] ?? 'Replace failed'], 422);
        }
        ashwa_json(['ok' => true, 'mode' => 'replace', 'path' => $r['path'], 'url' => $r['url'], 'id' => $r['id'], 'key' => $r['path'], 'width' => $r['width'], 'height' => $r['height']]);
    }
    $kind = ashwa_str($_POST['kind'] ?? 'product', 20);
    $r = ashwa_handle_upload($file, $kind !== '' ? $kind : 'product');
    if (!$r['ok']) {
        ashwa_json(['error' => $r['error']], 422);
    }
    ashwa_json(['ok' => true, 'mode' => 'new', 'path' => $r['path'], 'url' => $r['url'], 'id' => $r['id'], 'key' => $r['path']]);
}

if ($action === 'media' && $method === 'GET') {
    ashwa_require_seller();
    $kind = ashwa_str($_GET['kind'] ?? '', 20);
    // Sync uploads/ → media table, then list. Image kinds share a pool so demo photos show in logo/banner pickers.
    $items = ashwa_media_list($kind !== '' ? $kind : null, 300);
    ashwa_json(['ok' => true, 'items' => $items]);
}

/* -------- seller quick category create (product editor inline) -------- */
if ($action === 'categories' && $method === 'POST') {
    ashwa_require_seller();
    $body = ashwa_api_json_body();
    ashwa_api_require_csrf($body + $_POST);
    $name = ashwa_str($body['name'] ?? $_POST['name'] ?? '', 80);
    if (strlen($name) < 1) {
        ashwa_json(['error' => 'Enter a category name.'], 422);
    }
    $rawParent = $body['parent_id'] ?? $_POST['parent_id'] ?? null;
    $parentId = ($rawParent !== null && $rawParent !== '' && (int)$rawParent > 0) ? (int)$rawParent : null;
    $t = ashwa_table('categories');
    if ($parentId !== null) {
        $p = ashwa_fetch("SELECT id, parent_id FROM `{$t}` WHERE id=? LIMIT 1", [$parentId]);
        if (!$p) {
            ashwa_json(['error' => 'Parent category not found.'], 422);
        }
        if (!empty($p['parent_id'])) {
            ashwa_json(['error' => 'Pick a main category as the parent.'], 422);
        }
    }
    $slug = ashwa_slug((string)($body['slug'] ?? $_POST['slug'] ?? $name));
    // Same name under the same parent → reuse; different parent may share a name.
    if ($parentId !== null) {
        $ex = ashwa_fetch(
            "SELECT id, name, slug, parent_id FROM `{$t}` WHERE parent_id=? AND LOWER(name)=LOWER(?) LIMIT 1",
            [$parentId, $name]
        );
    } else {
        $ex = ashwa_fetch(
            "SELECT id, name, slug, parent_id FROM `{$t}` WHERE parent_id IS NULL AND LOWER(name)=LOWER(?) LIMIT 1",
            [$name]
        );
    }
    if ($ex) {
        ashwa_json([
            'ok' => true,
            'existing' => true,
            'category' => [
                'id' => (int)$ex['id'],
                'name' => (string)$ex['name'],
                'slug' => (string)$ex['slug'],
                'parent_id' => isset($ex['parent_id']) && $ex['parent_id'] !== null && $ex['parent_id'] !== ''
                    ? (int)$ex['parent_id']
                    : null,
            ],
        ]);
    }
    $base = $slug !== '' ? $slug : 'category';
    $slug = $base;
    $i = 2;
    while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? LIMIT 1", [$slug])) {
        $slug = $base . '-' . $i++;
    }
    $sort = (int)(ashwa_fetch(
        "SELECT COALESCE(MAX(sort),0)+10 AS n FROM `{$t}`" . ($parentId ? ' WHERE parent_id=?' : ' WHERE parent_id IS NULL'),
        $parentId ? [$parentId] : []
    )['n'] ?? 10);
    ashwa_exec("INSERT INTO `{$t}` (name, slug, parent_id, sort) VALUES (?,?,?,?)", [$name, $slug, $parentId, $sort]);
    $id = (int)ashwa_insert_id();
    ashwa_json([
        'ok' => true,
        'existing' => false,
        'category' => [
            'id' => $id,
            'name' => $name,
            'slug' => $slug,
            'parent_id' => $parentId,
        ],
    ]);
}

/* -------- seller coupons CRUD (exact Vishnuit /api/store/coupons) -------- */
if ($action === 'coupons') {
    ashwa_require_seller();
    $ct = ashwa_table('coupons');
    $couponId = ctype_digit($idPart) ? (int)$idPart : 0;

    if ($method === 'GET' && $couponId === 0) {
        ashwa_json(['coupons' => ashwa_coupon_list()]);
    }

    if ($method === 'POST' && $couponId === 0) {
        $body = ashwa_api_json_body();
        ashwa_api_require_csrf($body);
        $n = ashwa_fetch("SELECT COUNT(*) n FROM `{$ct}`");
        if ((int)($n['n'] ?? 0) >= 200) {
            ashwa_json(['error' => 'You can have up to 200 coupons. Delete old ones first.'], 422);
        }
        $v = ashwa_coupon_input($body);
        if (isset($v['error'])) {
            ashwa_json(['error' => $v['error']], 422);
        }
        $d = $v['data'];
        if (ashwa_fetch("SELECT id FROM `{$ct}` WHERE code=? LIMIT 1", [$d['code']])) {
            ashwa_json(['error' => 'You already have a coupon called ' . $d['code'] . '.'], 409);
        }
        ashwa_exec(
            "INSERT INTO `{$ct}` (code, description, type, value, max_discount, min_order, max_order, free_shipping, rules, starts_at, ends_at, usage_limit, per_customer, first_order, show_on_store, active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [
                $d['code'], $d['description'], $d['type'], $d['value'], $d['max_discount'], $d['min_order'], $d['max_order'],
                $d['free_shipping'], $d['rules'], $d['starts_at'], $d['ends_at'], $d['usage_limit'], $d['per_customer'],
                $d['first_order'], $d['show_on_store'], $d['active'],
            ]
        );
        ashwa_json(['ok' => true, 'coupons' => ashwa_coupon_list()]);
    }

    if ($couponId > 0 && $method === 'PATCH') {
        $body = ashwa_api_json_body();
        ashwa_api_require_csrf($body);
        $cur = ashwa_fetch("SELECT code FROM `{$ct}` WHERE id=? LIMIT 1", [$couponId]);
        if (!$cur) {
            ashwa_json(['error' => 'Coupon not found.'], 404);
        }
        $payloadKeys = array_values(array_diff(array_keys($body), ['csrf', '_csrf']));
        if (count($payloadKeys) === 1 && $payloadKeys[0] === 'active') {
            ashwa_exec("UPDATE `{$ct}` SET active=? WHERE id=?", [!empty($body['active']) ? 1 : 0, $couponId]);
            ashwa_json(['ok' => true, 'coupons' => ashwa_coupon_list()]);
        }
        $v = ashwa_coupon_input($body);
        if (isset($v['error'])) {
            ashwa_json(['error' => $v['error']], 422);
        }
        $d = $v['data'];
        if ($d['code'] !== $cur['code'] && ashwa_fetch("SELECT id FROM `{$ct}` WHERE code=? AND id<>? LIMIT 1", [$d['code'], $couponId])) {
            ashwa_json(['error' => 'You already have a coupon called ' . $d['code'] . '.'], 409);
        }
        ashwa_exec(
            "UPDATE `{$ct}` SET code=?, description=?, type=?, value=?, max_discount=?, min_order=?, max_order=?, free_shipping=?, rules=?, starts_at=?, ends_at=?, usage_limit=?, per_customer=?, first_order=?, show_on_store=?, active=? WHERE id=?",
            [
                $d['code'], $d['description'], $d['type'], $d['value'], $d['max_discount'], $d['min_order'], $d['max_order'],
                $d['free_shipping'], $d['rules'], $d['starts_at'], $d['ends_at'], $d['usage_limit'], $d['per_customer'],
                $d['first_order'], $d['show_on_store'], $d['active'], $couponId,
            ]
        );
        ashwa_json(['ok' => true, 'coupons' => ashwa_coupon_list()]);
    }

    if ($couponId > 0 && $method === 'DELETE') {
        ashwa_api_require_csrf();
        ashwa_exec("DELETE FROM `{$ct}` WHERE id=?", [$couponId]);
        ashwa_json(['ok' => true, 'coupons' => ashwa_coupon_list()]);
    }

    ashwa_json(['error' => 'Not found'], 404);
}

/* -------- wishlist (guest session or customer account) -------- */
if ($action === 'wishlist') {
    $guest = ashwa_wishlist_customer_id() === null;

    if ($method === 'GET') {
        $lookup = [];
        foreach (explode(',', (string)($_GET['ids'] ?? '')) as $rawId) {
            $pid = (int)trim($rawId);
            if ($pid > 0) {
                $lookup[] = $pid;
            }
            if (count($lookup) >= 40) {
                break;
            }
        }
        $products = $lookup
            ? ashwa_wishlist_products_for_ids($lookup)
            : ($guest ? [] : ashwa_wishlist_current_products());
        $ids = $lookup ?: ($guest ? [] : ashwa_wishlist_current_ids());
        ashwa_json([
            'ids' => $ids,
            'guest' => $guest,
            'products' => array_map(static function (array $p): array {
                $imgs = ashwa_image_keys($p['images'] ?? '[]');
                $first = $imgs[0] ?? null;
                $url = $first ? (function_exists('ashwa_media_url') ? ashwa_media_url($first) : ashwa_upload_url((string)$first)) : null;
                return [
                    'id' => (int)$p['id'],
                    'slug' => $p['slug'],
                    'name' => $p['name'],
                    'price' => (float)$p['price'],
                    'image' => $url,
                    'images' => $imgs,
                ];
            }, $products),
        ]);
    }

    $body = ashwa_api_json_body();
    ashwa_api_require_csrf($body);

    if ($method === 'POST' && !empty($body['merge']) && is_array($body['ids'] ?? null)) {
        $uid = ashwa_wishlist_customer_id();
        if ($uid === null) {
            ashwa_json(['error' => 'Please log in.', 'login' => true], 401);
        }
        foreach ($body['ids'] as $rawId) {
            $pid = (int)$rawId;
            if ($pid < 1) {
                continue;
            }
            $p = ashwa_fetch('SELECT id FROM `' . ashwa_table('products') . "` WHERE id=? AND status='active' LIMIT 1", [$pid]);
            if (!$p || ashwa_is_wished($uid, $pid)) {
                continue;
            }
            try {
                ashwa_toggle_wishlist($uid, $pid);
            } catch (Throwable) {
                break;
            }
        }
        ashwa_json(['ok' => true, 'ids' => ashwa_wishlist_ids($uid), 'guest' => false]);
    }

    $productId = (int)($body['product_id'] ?? $_GET['product_id'] ?? 0);
    if ($productId < 1) {
        ashwa_json(['error' => 'Pick a product.'], 422);
    }

    if ($method === 'POST') {
        $p = ashwa_fetch('SELECT id FROM `' . ashwa_table('products') . "` WHERE id=? AND status='active' LIMIT 1", [$productId]);
        if (!$p) {
            ashwa_json(['error' => 'Product not found.'], 404);
        }
        try {
            $r = ashwa_toggle_wishlist_current($productId);
            ashwa_json(['ok' => true, 'on' => $r['on'], 'guest' => $guest]);
        } catch (Throwable $e) {
            ashwa_json(['error' => $e->getMessage()], 422);
        }
    }

    if ($method === 'DELETE') {
        $uid = ashwa_wishlist_customer_id();
        if ($uid !== null) {
            if (ashwa_is_wished($uid, $productId)) {
                ashwa_toggle_wishlist($uid, $productId);
            }
        } else {
            ashwa_wishlist_guest_set(array_values(array_filter(
                ashwa_wishlist_guest_ids(),
                static fn(int $id): bool => $id !== $productId
            )));
        }
        ashwa_json(['ok' => true, 'on' => false, 'guest' => $guest]);
    }

    ashwa_json(['error' => 'Not found'], 404);
}

/* -------- customer review photo / video upload -------- */
if ($action === 'review-media' && $method === 'POST') {
    $revCfg = ashwa_review_settings();
    if (empty($revCfg['enabled'])) {
        ashwa_json(['error' => 'Reviews are turned off for this store.'], 403);
    }
    if (!ashwa_csrf_verify($_POST['_csrf'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
        ashwa_json(['error' => 'Invalid CSRF'], 403);
    }
    $u = ashwa_current_user();
    $uid = ($u && ($u['role'] ?? '') === 'customer') ? (int)$u['id'] : null;
    $who = (string)($revCfg['who'] ?? 'verified');
    if (($who === 'customers' || $who === 'verified') && !$uid) {
        ashwa_json(['error' => 'Log in to leave a review.', 'code' => 'login'], 401);
    }
    $productId = (int)($_POST['product_id'] ?? 0);
    if ($productId < 1) {
        ashwa_json(['error' => 'Product not found.'], 404);
    }
    $p = ashwa_fetch('SELECT id FROM `' . ashwa_table('products') . "` WHERE id=? AND status='active' LIMIT 1", [$productId]);
    if (!$p) {
        ashwa_json(['error' => 'Product not found.'], 404);
    }
    $phone = $u ? (preg_replace('/\D/', '', (string)($u['phone'] ?? '')) ?: null) : null;
    $gate = ashwa_can_review_product($productId, $uid, $phone, $u ? (string)($u['email'] ?? '') : null, $revCfg);
    if (empty($gate['ok'])) {
        ashwa_json(['error' => (string)($gate['why'] ?? 'Cannot review.')], 409);
    }
    $file = $_FILES['file'] ?? null;
    if (!$file) {
        ashwa_json(['error' => 'Choose a photo or video.'], 422);
    }
    $saved = ashwa_store_review_upload($file);
    if (empty($saved['ok'])) {
        ashwa_json(['error' => $saved['error'] ?? 'Upload failed.'], 422);
    }
    ashwa_json(['ok' => true, 'path' => $saved['path'], 'type' => $saved['type'], 'url' => $saved['url']]);
}

/* -------- product reviews (public GET + buyer POST; seller PATCH/DELETE) -------- */
if ($action === 'reviews') {
    $reviewId = ctype_digit($idPart) ? (int)$idPart : 0;
    $revCfg = ashwa_review_settings();

    if ($method === 'GET' && $reviewId === 0) {
        // Seller list OR public by product_id
        if (isset($_GET['product_id'])) {
            $pid = (int)$_GET['product_id'];
            if (empty($revCfg['enabled'])) {
                ashwa_json([
                    'reviews' => [],
                    'avg' => 0,
                    'count' => 0,
                    'can' => ['ok' => false, 'why' => 'Reviews are turned off for this store.', 'code' => 'disabled'],
                    'settings' => ['enabled' => false, 'who' => $revCfg['who'], 'verifiedBadge' => $revCfg['verifiedBadge']],
                ]);
            }
            $data = ashwa_list_approved_reviews($pid);
            $u = ashwa_current_user();
            $uid = ($u && ($u['role'] ?? '') === 'customer') ? (int)$u['id'] : null;
            $phone = $u ? (preg_replace('/\D/', '', (string)($u['phone'] ?? '')) ?: null) : null;
            $gate = ashwa_can_review_product($pid, $uid, $phone, $u ? (string)($u['email'] ?? '') : null, $revCfg);
            $can = !empty($gate['ok'])
                ? ['ok' => true, 'needs_guest' => !empty($gate['needs_guest'])]
                : ['ok' => false, 'why' => (string)($gate['why'] ?? ''), 'already' => !empty($gate['already']), 'code' => $gate['code'] ?? null];
            ashwa_json($data + [
                'can' => $can,
                'settings' => ['enabled' => true, 'who' => $revCfg['who'], 'verifiedBadge' => $revCfg['verifiedBadge']],
            ]);
        }
        ashwa_require_seller();
        $status = ashwa_str($_GET['status'] ?? '', 12);
        $rating = isset($_GET['rating']) ? (int)$_GET['rating'] : null;
        ashwa_json(['reviews' => ashwa_list_store_reviews($status !== '' ? $status : null, $rating)]);
    }

    if ($method === 'POST' && $reviewId === 0) {
        if (empty($revCfg['enabled'])) {
            ashwa_json(['error' => 'Reviews are turned off for this store.'], 403);
        }
        $body = ashwa_api_json_body();
        ashwa_api_require_csrf($body);
        $u = ashwa_current_user();
        $uid = ($u && ($u['role'] ?? '') === 'customer') ? (int)$u['id'] : null;
        $who = (string)($revCfg['who'] ?? 'verified');
        if (($who === 'customers' || $who === 'verified') && !$uid) {
            ashwa_json(['error' => 'Log in to leave a review.', 'code' => 'login'], 401);
        }
        $productId = (int)($body['product_id'] ?? 0);
        if ($productId < 1) {
            ashwa_json(['error' => 'Product not found.'], 404);
        }
        $p = ashwa_fetch('SELECT id FROM `' . ashwa_table('products') . "` WHERE id=? AND status='active' LIMIT 1", [$productId]);
        if (!$p) {
            ashwa_json(['error' => 'Product not found.'], 404);
        }
        $phone = $u ? (preg_replace('/\D/', '', (string)($u['phone'] ?? '')) ?: null) : null;
        $rating = (int)($body['rating'] ?? 0);
        if ($rating < 1 || $rating > 5) {
            ashwa_json(['error' => 'Pick a rating from 1 to 5.'], 422);
        }
        try {
            $result = ashwa_create_review(
                $uid,
                $productId,
                $rating,
                (string)($body['title'] ?? ''),
                (string)($body['body'] ?? ''),
                (string)($body['guest_name'] ?? ''),
                (string)($body['guest_email'] ?? ''),
                $phone,
                $u ? (string)($u['email'] ?? '') : null,
                $revCfg,
                $body['media'] ?? []
            );
        } catch (Throwable $e) {
            $msg = $e->getMessage();
            $code = preg_match('/log in/i', $msg) ? 401 : (preg_match('/already|verified|turned off/i', $msg) ? 409 : 422);
            ashwa_json(['error' => $msg], $code);
        }
        ashwa_json(['ok' => true, 'pending' => ($result['status'] ?? '') === 'pending', 'status' => $result['status'] ?? 'pending']);
    }

    if ($reviewId > 0 && ($method === 'PATCH' || $method === 'DELETE')) {
        ashwa_require_seller();
        $body = ashwa_api_json_body();
        ashwa_api_require_csrf($body);
        $rt = ashwa_table('product_reviews');
        $row = ashwa_fetch("SELECT id FROM `{$rt}` WHERE id=? LIMIT 1", [$reviewId]);
        if (!$row) {
            ashwa_json(['error' => 'Not found.'], 404);
        }
        if ($method === 'DELETE') {
            ashwa_exec("DELETE FROM `{$rt}` WHERE id=?", [$reviewId]);
            ashwa_json(['ok' => true]);
        }
        $status = ashwa_str($body['status'] ?? '', 12);
        if (!in_array($status, ashwa_review_statuses(), true)) {
            ashwa_json(['error' => 'Pick approved, hidden, or pending.'], 422);
        }
        ashwa_exec("UPDATE `{$rt}` SET status=? WHERE id=?", [$status, $reviewId]);
        ashwa_json(['ok' => true]);
    }

    ashwa_json(['error' => 'Not found'], 404);
}

/* -------- password reset OTP (customer) -------- */
if ($action === 'forgot' && $method === 'POST') {
    $body = ashwa_api_json_body();
    ashwa_api_require_csrf($body);
    $email = strtolower(ashwa_str($body['email'] ?? '', 190));
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        ashwa_json(['error' => 'Please enter a valid email.'], 422);
    }
    if (!ashwa_rate_limit('reset-ip:' . ashwa_login_client_ip(), 15, 900)
        || !ashwa_rate_limit('reset-target:' . hash('sha256', $email), 3, 900)) {
        ashwa_json(['ok' => true]);
    }
    $u = ashwa_fetch(
        'SELECT id, name, email, status FROM `' . ashwa_table('users') . "` WHERE email=? AND status='active' LIMIT 1",
        [$email]
    );
    $devOtp = null;
    if ($u) {
        $code = (string)random_int(100000, 999999);
        ashwa_create_token('otp', 'reset:' . $email, (int)$u['id'], 10, $code);
        $vars = array_merge(
            function_exists('ashwa_mail_store_vars') ? ashwa_mail_store_vars() : ['store_name' => (string)($store['name'] ?? 'Store')],
            function_exists('ashwa_mail_customer_vars') ? ashwa_mail_customer_vars($u) : ['customer_first' => (string)($u['name'] ?: 'there'), 'customer_name' => (string)($u['name'] ?: 'there')],
            ['otp_code' => $code]
        );
        $rendered = function_exists('ashwa_mail_render') ? ashwa_mail_render('forgot_password', $vars) : null;
        if ($rendered === null) {
            // Template disabled or missing — still send a minimal OTP so shoppers aren't locked out.
            $rendered = [
                'subject' => $code . ' is your ' . ($vars['store_name'] ?? 'store') . ' password reset code',
                'html' => '<p>Your password reset code is <strong>' . e($code) . '</strong>. Valid for 10 minutes.</p>',
                'text' => "Your password reset code is {$code}. It is valid for 10 minutes.",
            ];
        }
        $ok = ashwa_mail($email, $rendered['subject'], $rendered['html'], $rendered['text']);
        if (!$ok) {
            error_log('[ashwa forgot] mail failed for ' . $email);
        }
        // Explicit local-dev only: ASHWA_SHOW_DEV_OTP === true AND loopback. Never on a real domain.
        if (ashwa_show_dev_otp()) {
            $devOtp = $code;
        }
    }
    $payload = ['ok' => true];
    if ($devOtp !== null) {
        $payload['dev_otp'] = $devOtp;
        $payload['dev_note'] = 'Local dev: email is not delivered here. Use this OTP.';
    }
    ashwa_json($payload);
}

if ($action === 'reset' && $method === 'POST') {
    $body = ashwa_api_json_body();
    ashwa_api_require_csrf($body);
    $email = strtolower(ashwa_str($body['email'] ?? '', 190));
    $code = ashwa_str($body['code'] ?? $body['token'] ?? '', 64);
    $password = (string)($body['password'] ?? '');
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $code === '') {
        ashwa_json(['error' => 'Enter the OTP from your email.'], 400);
    }
    if (strlen($password) < 8) {
        ashwa_json(['error' => 'Password must be at least 8 characters.'], 422);
    }
    $t = ashwa_consume_token('otp', 'reset:' . $email, $code);
    if (!$t || empty($t['user_id'])) {
        ashwa_json(['error' => 'That code is wrong or expired. Request a new OTP.'], 400);
    }
    $ut = ashwa_table('users');
    $changed = ashwa_exec("UPDATE `{$ut}` SET password_hash=?, verified_login_email=?, session_ver=session_ver+1 WHERE id=? AND LOWER(email)=? AND status='active'", [ashwa_hash_password($password), $email, (int)$t['user_id'], $email]);
    if (!$changed) {
        ashwa_json(['error' => 'Request a new code for your current email.'], 400);
    }
    $user = ashwa_fetch("SELECT * FROM `{$ut}` WHERE id=? LIMIT 1", [(int)$t['user_id']]);
    if ($user && ($user['role'] ?? '') === 'customer') {
        ashwa_claim_email_orders((int)$user['id'], $email);
        ashwa_login((int)$user['id']);
    }
    ashwa_json(['ok' => true]);
}

/* -------- fleet auto-update (signed / bearer from Vishnuit or local tick) -------- */
if ($action === 'fleet' && $method === 'POST' && ($idPart === 'update' || $idPart === '')) {
    $raw = file_get_contents('php://input') ?: '';
    if (!ashwa_fleet_verify_push($raw)) {
        ashwa_json(['error' => 'Unauthorized fleet update'], 401);
    }
    if (ashwa_update_state() || ashwa_maintenance_active()) {
        ashwa_json(['ok' => true, 'status' => 'busy', 'version' => ASHWA_VERSION]);
    }
    $result = ashwa_update_run_silent();
    if (!empty($result['ok'])) {
        ashwa_json(['ok' => true, 'status' => 'updated', 'version' => $result['version'] ?? ASHWA_VERSION]);
    }
    ashwa_json(['ok' => false, 'status' => 'fail', 'error' => $result['error'] ?? 'Update failed', 'version' => ASHWA_VERSION], 422);
}

if ($action === 'popup-subscribe' && $method === 'POST') {
    $body = ashwa_api_json_body();
    $err = ashwa_popup_subscribe((string)($body['email'] ?? ''), (string)($body['choice'] ?? ''), (string)($body['popup'] ?? ''));
    if ($err !== '') {
        ashwa_json(['ok' => false, 'error' => $err], 422);
    }
    ashwa_json(['ok' => true]);
}

ashwa_json(['error' => 'Not found'], 404);
