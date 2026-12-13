<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/bootstrap.php';

if (!ashwa_is_installed()) {
    ashwa_redirect(ashwa_install_url());
}

$store = ashwa_store_settings();
$path = ashwa_request_path();
// Strip trailing index.php
if ($path === 'index.php') {
    $path = '';
}

// Simple front controller
$route = $path === '' ? 'home' : explode('/', $path)[0];

$ashwaHandled = false;
if ($path === '' && isset($_GET['p']) && ctype_digit((string)$_GET['p'])) {
    ashwa_serve_plain_post($store, (int)$_GET['p']);
    $ashwaHandled = true;
}
$catBase = (string)ashwa_site_settings()['category_base'];
if (!$ashwaHandled && $catBase !== '' && $route === $catBase && !in_array($catBase, ashwa_site_reserved_routes(), true)) {
    ashwa_serve_category_archive($store, $path);
    $ashwaHandled = true;
}
if (!$ashwaHandled) {
    $postsPrefix = ashwa_posts_path_prefix();
    $pathParts = array_values(array_filter(explode('/', $path), static fn($s) => $s !== ''));
    $pathHead = (string)($pathParts[0] ?? '');
    if ($pathHead !== '' && ($pathHead === $postsPrefix || $pathHead === 'news' || $pathHead === 'blog')) {
        $pathRest = array_slice($pathParts, 1);
        if ($pathHead !== $postsPrefix) {
            $dest = $pathRest === []
                ? ashwa_url($postsPrefix)
                : ashwa_url($postsPrefix . '/' . implode('/', array_map('rawurlencode', $pathRest)));
            ashwa_redirect($dest);
        }
        if ($pathRest !== []) {
            $post = ashwa_post_from_news_parts($pathRest);
            if (!$post) {
                http_response_code(404);
                ashwa_view('store/404', compact('store'), 'store');
            } else {
                ashwa_serve_post($store, $post);
            }
        } else {
            ashwa_serve_blog($store, max(1, (int)($_GET['paged'] ?? 1)));
        }
        $ashwaHandled = true;
    }
}

if (!$ashwaHandled) {
switch ($route) {
    case 'og.jpg':
    case 'og.jpeg':
    case 'share-card.jpg':
        require_once ASHWA_ROOT . '/includes/og-card.php';
        ashwa_og_card_serve($store);
        break;

    case 'home':
    case '':
        ashwa_serve_front($store);
        break;

    case 'shop':
        require ASHWA_ROOT . '/includes/routes/shop.php';
        break;

    case 'p':
        require ASHWA_ROOT . '/includes/routes/product.php';
        break;

    case 'cart':
    case 'checkout':
        require ASHWA_ROOT . '/includes/routes/cart.php';
        break;

    case 'api':
        require ASHWA_ROOT . '/includes/routes/api.php';
        break;

    case 'oauth':
        require ASHWA_ROOT . '/includes/routes/oauth.php';
        break;

    case 'invoice':
        require ASHWA_ROOT . '/includes/routes/invoice.php';
        break;

    case 'download':
        // /download/{token} — signed digital file after payment unlock
        $parts = array_values(array_filter(explode('/', $path)));
        $token = (string)($parts[1] ?? '');
        if ($token === '') {
            http_response_code(404);
            echo 'Missing download token.';
            break;
        }
        ashwa_digital_serve_download(rawurldecode($token));
        break;

    case 'page':
        require ASHWA_ROOT . '/includes/routes/page.php';
        break;

    case 'pages':
        require ASHWA_ROOT . '/includes/routes/cms-page.php';
        break;

    case 'contact':
        ashwa_pages_ensure_seeded();
        $cms = ashwa_page_by_system_key('contact');
        if ($cms && ($cms['status'] ?? '') === 'publish') {
            if (!ashwa_serve_posts_page_if_needed($cms, $store)) {
                ashwa_serve_cms_page($cms, $store);
            }
            break;
        }
        ashwa_view('store/contact', compact('store'), 'store');
        break;

    case 'about':
        ashwa_pages_ensure_seeded();
        $cms = ashwa_page_by_system_key('about');
        if ($cms && ($cms['status'] ?? '') === 'publish') {
            if (!ashwa_serve_posts_page_if_needed($cms, $store)) {
                ashwa_serve_cms_page($cms, $store);
            }
            break;
        }
        ashwa_view('store/about', compact('store'), 'store');
        break;

    case 'sitemap.xml':
        $esc = static function (string $s): string {
            return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        };
        $urls = [
            ['loc' => ashwa_url(), 'p' => '1.0'],
            ['loc' => ashwa_url('shop'), 'p' => '0.7'],
            ['loc' => ashwa_url('about'), 'p' => '0.7'],
            ['loc' => ashwa_url('contact'), 'p' => '0.7'],
            ['loc' => ashwa_blog_index_url(), 'p' => '0.6'],
        ];
        foreach (ashwa_fetch_all('SELECT slug FROM `' . ashwa_table('categories') . '` ORDER BY sort, name') as $c) {
            $urls[] = ['loc' => ashwa_url('shop?c=' . rawurlencode((string)$c['slug'])), 'p' => '0.6'];
        }
        foreach (ashwa_fetch_all("SELECT slug, created_at FROM `" . ashwa_table('products') . "` WHERE status='active' ORDER BY id DESC") as $p) {
            $urls[] = [
                'loc' => ashwa_url('p/' . $p['slug']),
                'p' => '0.8',
                'lm' => date('c', strtotime((string)($p['created_at'] ?? 'now'))),
            ];
        }
        foreach (ashwa_posts_list(true) as $post) {
            $urls[] = [
                'loc' => ashwa_post_permalink($post),
                'p' => '0.5',
                'lm' => date('c', strtotime((string)($post['published_at'] ?? 'now'))),
            ];
        }
        foreach (ashwa_pages_list_published() as $cmsPage) {
            $pm = ashwa_page_meta($cmsPage);
            if (!empty($pm['hide_from_search']) || !empty($pm['noindex'])) {
                continue;
            }
            $urls[] = [
                'loc' => ashwa_page_public_url($cmsPage),
                'p' => '0.5',
                'lm' => date('c', strtotime((string)($cmsPage['updated_at'] ?? $cmsPage['published_at'] ?? 'now'))),
            ];
        }
        $body = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $body .= '<url><loc>' . $esc($u['loc']) . '</loc>';
            if (!empty($u['lm'])) {
                $body .= '<lastmod>' . $esc($u['lm']) . '</lastmod>';
            }
            $body .= '<priority>' . $esc($u['p']) . '</priority></url>';
        }
        $body .= '</urlset>';
        header('Content-Type: application/xml; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo $body;
        exit;

    case 'robots.txt':
        if (ashwa_site_discourages_search()) {
            $txt = "User-agent: *\nDisallow: /\n\nSitemap: " . ashwa_url('sitemap.xml') . "\n";
        } else {
            $txt = "User-agent: *\nAllow: /\nDisallow: /cart\nDisallow: /account\nDisallow: /login\nDisallow: /register\nDisallow: /seller\nDisallow: /checkout\n\nSitemap: " . ashwa_url('sitemap.xml') . "\n";
        }
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        echo $txt;
        exit;

    case 'track':
        $trackError = null;
        $trackOrder = null;
        $prefOrder = (string)($_POST['order_no'] ?? $_GET['order'] ?? '');
        $prefContact = (string)($_POST['contact'] ?? $_POST['phone'] ?? $_POST['email'] ?? '');
        $u = ashwa_current_user();
        if ($u && ($u['role'] ?? '') === 'customer' && $prefContact === '') {
            $prefContact = (string)($u['phone'] ?? $u['email'] ?? '');
        }
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            ashwa_require_csrf();
            $ip = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'local');
            $ip = trim(explode(',', $ip)[0]);
            if (!ashwa_rate_limit('track:' . $ip, 8, 600)) {
                $trackError = 'Too many lookups. Please wait a few minutes and try again.';
            } else {
                $orderNo = trim((string)($_POST['order_no'] ?? ''));
                $contact = trim((string)($_POST['contact'] ?? ''));
                $phone = '';
                $email = '';
                if ($contact !== '') {
                    if (str_contains($contact, '@')) {
                        $email = strtolower($contact);
                    } else {
                        $phone = $contact;
                    }
                }
                // Legacy two-field posts still work
                if ($phone === '' && $email === '') {
                    $phone = trim((string)($_POST['phone'] ?? ''));
                    $email = strtolower(trim((string)($_POST['email'] ?? '')));
                    $contact = $phone !== '' ? $phone : $email;
                }
                $prefOrder = $orderNo;
                $prefContact = $contact;
                if ($orderNo === '') {
                    $trackError = 'Enter your order ID.';
                } elseif ($phone === '' && $email === '') {
                    $trackError = 'Enter the phone or email used at checkout.';
                } else {
                    $trackOrder = ashwa_lookup_public_track($orderNo, $phone, $email);
                    if (!$trackOrder) {
                        $trackError = "We couldn't find an order with those details. Check the ID and try again.";
                    }
                }
            }
        }
        ashwa_view('store/track', compact('store', 'trackError', 'trackOrder', 'prefOrder', 'prefContact'), 'store');
        break;

    case 'forgot-password':
    case 'forgot':
        if (ashwa_current_user() && (ashwa_current_user()['role'] ?? '') === 'customer') {
            ashwa_redirect(ashwa_url('account'));
        }
        ashwa_view('store/forgot-password', compact('store'), 'store');
        break;

    case 'login':
        if (ashwa_current_user() && (ashwa_current_user()['role'] ?? '') === 'customer') {
            $next = (string)($_GET['next'] ?? ashwa_web_path('account'));
            $dest = $next[0] === '/' ? ashwa_base_url() . $next : ashwa_url('account');
            if (ashwa_wants_json()) {
                ashwa_json(['ok' => true, 'redirect' => $dest]);
            }
            ashwa_redirect($dest);
        }
        $loginError = null;
        $loginAlt = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            ashwa_require_csrf();
            if (ashwa_login_rate_limited()) {
                $loginError = 'Too many attempts. Please wait a few minutes.';
                if (ashwa_wants_json()) {
                    ashwa_json(['ok' => false, 'code' => 'rate_limit', 'error' => $loginError, 'csrf' => ashwa_csrf_token()], 429);
                }
            } else {
                $remember = !empty($_POST['remember']);
                $next = ashwa_safe_next_path((string)($_POST['next'] ?? $_GET['next'] ?? ''), ashwa_web_path('account'));
                $result = ashwa_login_attempt((string)($_POST['email'] ?? $_POST['id'] ?? ''), (string)($_POST['password'] ?? ''), $remember, 'customer');
                if (!$result['ok']) {
                    $loginError = $result['error'];
                    if (!empty($result['alt_login'])) {
                        $loginAlt = ['href' => $result['alt_login'], 'label' => $result['alt_label'] ?? 'Seller login'];
                    }
                    if (ashwa_wants_json()) {
                        $payload = ['ok' => false, 'code' => $result['code'], 'error' => $loginError, 'csrf' => ashwa_csrf_token()];
                        if ($loginAlt) {
                            $payload['alt_login'] = $loginAlt['href'];
                            $payload['alt_label'] = $loginAlt['label'];
                        }
                        ashwa_json($payload, 401);
                    }
                } else {
                    $dest = ashwa_base_url() . $next;
                    if (ashwa_wants_json()) {
                        ashwa_json(['ok' => true, 'redirect' => $dest]);
                    }
                    ashwa_redirect($dest);
                }
            }
        }
        ashwa_view('store/login', compact('store', 'loginError', 'loginAlt'), 'store');
        break;

    case 'register':
        if (ashwa_current_user() && (ashwa_current_user()['role'] ?? '') === 'customer') {
            ashwa_redirect(ashwa_url('account'));
        }
        $registerError = null;
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            ashwa_require_csrf();
            $r = ashwa_register_customer(
                (string)($_POST['name'] ?? ''),
                (string)($_POST['email'] ?? ''),
                (string)($_POST['phone'] ?? ''),
                (string)($_POST['password'] ?? '')
            );
            if (!$r['ok']) {
                $registerError = $r['error'];
            } else {
                $next = (string)($_POST['next'] ?? ashwa_web_path('account'));
                if ($next === '' || $next[0] !== '/') {
                    $next = ashwa_web_path('account');
                }
                ashwa_redirect(ashwa_base_url() . $next);
            }
        }
        ashwa_view('store/register', compact('store', 'registerError'), 'store');
        break;

    case 'account':
        $user = ashwa_require_customer();
        $phone = preg_replace('/\D/', '', (string)($user['phone'] ?? '')) ?: null;
        $email = (string)($user['email'] ?? '');
        $ot = ashwa_table('orders');
        $ut = ashwa_table('users');
        $returnFlash = null;
        $returnError = null;
        $accountTabs = ['dashboard', 'orders', 'view-order', 'track', 'wishlist', 'addresses', 'details'];
        $tab = (string)($_GET['tab'] ?? $_POST['tab'] ?? 'dashboard');
        // Legacy aliases from earlier account shell
        if ($tab === 'returns') {
            $tab = 'orders';
        }
        if ($tab === 'profile' || $tab === 'password') {
            $tab = 'details';
        }
        if (!empty($_GET['order']) && ($tab === 'orders' || $tab === 'view-order')) {
            $tab = 'view-order';
        }
        if (!in_array($tab, $accountTabs, true)) {
            $tab = 'dashboard';
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            ashwa_require_csrf();
            $action = (string)($_POST['action'] ?? '');
            if ($action === 'return_request') {
                $orderNo = ashwa_str($_POST['order_no'] ?? '', 40);
                $reason = ashwa_str($_POST['reason'] ?? '', 40);
                $message = ashwa_str($_POST['message'] ?? '', 500);
                $reasons = ashwa_return_reasons();
                $order = null;
                if ($orderNo !== '') {
                    if ($phone) {
                        $order = ashwa_fetch(
                            "SELECT * FROM `{$ot}` WHERE order_no=? AND (phone=? OR email=?) LIMIT 1",
                            [$orderNo, $phone, $email]
                        );
                    } else {
                        $order = ashwa_fetch("SELECT * FROM `{$ot}` WHERE order_no=? AND email=? LIMIT 1", [$orderNo, $email]);
                    }
                }
                if (!$order) {
                    $returnError = 'Order not found.';
                    $tab = 'returns';
                } elseif (!isset($reasons[$reason])) {
                    $returnError = 'Pick a valid reason.';
                    $tab = 'returns';
                } else {
                    $log = !empty($order['status_log'])
                        ? (is_string($order['status_log']) ? (json_decode($order['status_log'], true) ?: []) : (array)$order['status_log'])
                        : [];
                    $gate = ashwa_can_request_return((string)$order['status'], ashwa_return_policy(), $log, (string)($order['created_at'] ?? null));
                    if (empty($gate['ok'])) {
                        $returnError = (string)($gate['why'] ?? 'Could not submit return.');
                        $tab = 'returns';
                    } else {
                        $entry = ['s' => 'return_requested', 'at' => gmdate('c'), 'reason' => $reason];
                        if ($message !== '') {
                            $entry['message'] = $message;
                        }
                        $log[] = $entry;
                        ashwa_exec(
                            "UPDATE `{$ot}` SET status=?, status_log=? WHERE id=?",
                            ['return_requested', json_encode($log, JSON_UNESCAPED_UNICODE), (int)$order['id']]
                        );
                        ashwa_flash('ok', 'Return requested — the store will review it shortly.');
                        $ono = (string)($order['order_no'] ?? '');
                        ashwa_redirect(ashwa_url('account?tab=view-order&order=' . rawurlencode($ono)));
                    }
                }
            } elseif ($action === 'save_profile') {
                $name = ashwa_str($_POST['name'] ?? '', 120);
                if (strlen($name) < 2) {
                    ashwa_flash('error', 'Please enter your name.');
                } else {
                    ashwa_exec("UPDATE `{$ut}` SET name=? WHERE id=?", [$name, (int)$user['id']]);
                    ashwa_flash('ok', 'Account details saved.');
                }
                ashwa_redirect(ashwa_url('account?tab=details'));
            } elseif ($action === 'save_address') {
                $kind = (string)($_POST['kind'] ?? 'shipping');
                if ($kind !== 'billing' && $kind !== 'shipping') {
                    $kind = 'shipping';
                }
                $piece = [
                    'line1' => ashwa_str($_POST['line1'] ?? '', 190),
                    'landmark' => ashwa_str($_POST['landmark'] ?? '', 120),
                    'city' => ashwa_str($_POST['city'] ?? '', 80),
                    'state' => ashwa_str($_POST['state'] ?? '', 80),
                    'pincode' => preg_replace('/\D/', '', (string)($_POST['pincode'] ?? '')) ?: '',
                ];
                if ($piece['line1'] === '' || $piece['city'] === '' || strlen($piece['pincode']) !== 6) {
                    ashwa_flash('error', 'Enter address, city and a 6-digit PIN.');
                } else {
                    $raw = $user['address'] ?? null;
                    $cur = [];
                    if (is_string($raw) && $raw !== '') {
                        $cur = json_decode($raw, true) ?: [];
                    } elseif (is_array($raw)) {
                        $cur = $raw;
                    }
                    if (!isset($cur['billing']) && !isset($cur['shipping']) && !empty($cur['line1'])) {
                        $flat = $cur;
                        $cur = ['billing' => $flat, 'shipping' => $flat];
                    }
                    $cur[$kind] = $piece;
                    if (empty($cur['billing'])) {
                        $cur['billing'] = $piece;
                    }
                    if (empty($cur['shipping'])) {
                        $cur['shipping'] = $piece;
                    }
                    ashwa_exec("UPDATE `{$ut}` SET address=? WHERE id=?", [json_encode($cur, JSON_UNESCAPED_UNICODE), (int)$user['id']]);
                    ashwa_flash('ok', 'Address saved.');
                }
                ashwa_redirect(ashwa_url('account?tab=addresses'));
            } elseif ($action === 'save_password') {
                $current = (string)($_POST['current'] ?? '');
                $next = (string)($_POST['password'] ?? '');
                $confirm = (string)($_POST['password2'] ?? '');
                $row = ashwa_fetch("SELECT password_hash FROM `{$ut}` WHERE id=?", [(int)$user['id']]);
                if ($next !== '' || $confirm !== '' || $current !== '') {
                    if (strlen($next) < 8) {
                        ashwa_flash('error', 'Password must be at least 8 characters.');
                    } elseif ($next !== $confirm) {
                        ashwa_flash('error', 'New passwords do not match.');
                    } elseif ($row && !empty($row['password_hash']) && !ashwa_verify_password($current, (string)$row['password_hash'])) {
                        ashwa_flash('error', 'Current password is wrong.');
                    } else {
                        ashwa_exec("UPDATE `{$ut}` SET password_hash=? WHERE id=?", [ashwa_hash_password($next), (int)$user['id']]);
                        ashwa_flash('ok', 'Password saved.');
                    }
                }
                ashwa_redirect(ashwa_url('account?tab=details'));
            } elseif ($action === 'save_avatar' && !empty($_FILES['avatar']['tmp_name'])) {
                $up = ashwa_handle_upload($_FILES['avatar'], 'avatar');
                if (!empty($up['error'])) {
                    ashwa_flash('error', (string)$up['error']);
                } else {
                    ashwa_exec("UPDATE `{$ut}` SET avatar=? WHERE id=?", [$up['path'], (int)$user['id']]);
                    ashwa_flash('ok', 'Photo updated.');
                }
                ashwa_redirect(ashwa_url('account?tab=details'));
            }
        }

        $returnFlash = ashwa_flash('ok');
        $accountError = $returnError ?: ashwa_flash('error');
        $user = ashwa_current_user() ?? $user;
        if ($phone) {
            $orders = ashwa_fetch_all(
                "SELECT * FROM `{$ot}` WHERE phone=? OR email=? ORDER BY id DESC LIMIT 50",
                [$phone, $email]
            );
        } else {
            $orders = ashwa_fetch_all("SELECT * FROM `{$ot}` WHERE email=? ORDER BY id DESC LIMIT 50", [$email]);
        }
        ashwa_view('store/account', compact('store', 'user', 'orders', 'returnFlash', 'returnError', 'accountError', 'tab'), 'store');
        break;

    case 'logout':
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            ashwa_require_csrf();
            ashwa_logout();
        }
        ashwa_redirect(ashwa_url());
        break;

    case 'seller':
        // /seller or /seller/ → dashboard; /seller/login → seller login (router also handles)
        $rest = trim(substr($path, strlen('seller')), '/');
        if ($rest === '' || $rest === 'index.php') {
            ashwa_redirect(ashwa_url('seller/'));
        }
        if ($rest === 'login' || $rest === 'login.php') {
            require __DIR__ . '/seller/login.php';
            break;
        }
        $sellerFile = __DIR__ . '/seller/' . ($rest === '' ? 'index.php' : (str_ends_with($rest, '.php') ? $rest : $rest . '.php'));
        if (is_file($sellerFile)) {
            require $sellerFile;
            break;
        }
        http_response_code(404);
        ashwa_view('store/404', compact('store'), 'store');
        break;

    default:
        http_response_code(404);
        ashwa_view('store/404', compact('store'), 'store');
}
}
