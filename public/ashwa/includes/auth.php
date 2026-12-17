<?php
declare(strict_types=1);

function ashwa_current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if ($id && empty($_SESSION['login_rotated']) && ashwa_adopt_session_during_update()) {
        // A login from before 1.3.0 (no login_rotated flag) stays valid for the one-click update that is
        // replacing the code under it; the id is rotated now so a planted session id cannot ride along.
        session_regenerate_id(true);
        $_SESSION['login_rotated'] = true;
    }
    if (!$id || empty($_SESSION['login_rotated'])) {
        return null;
    }
    $t = ashwa_table('users');
    $u = ashwa_fetch("SELECT id, email, name, phone, role, avatar, address, status, session_ver FROM `{$t}` WHERE id = ? AND status = 'active'", [(int)$id]);
    if (!$u) {
        return null;
    }
    // Seller "force logout" / session clear bumps session_ver — drop stale cookies.
    $want = (int)($u['session_ver'] ?? 1);
    if (!isset($_SESSION['session_ver']) || (int)$_SESSION['session_ver'] !== $want) {
        return null;
    }
    return $u;
}

/** True only on the updater endpoint while an update started from Tools is in progress. */
function ashwa_adopt_session_during_update(): bool
{
    return defined('ASHWA_UPDATER') && PHP_SAPI !== 'cli' && function_exists('ashwa_update_state')
        && is_array(ashwa_update_state()) && session_status() === PHP_SESSION_ACTIVE;
}

function ashwa_login(int $userId, bool $remember = true): void
{
    // Remember me → 30-day cookie; otherwise 1 day.
    $lifetime = $remember ? 60 * 60 * 24 * 30 : 60 * 60 * 24;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    $t = ashwa_table('users');
    $verRow = ashwa_fetch("SELECT session_ver FROM `{$t}` WHERE id=?", [$userId]);
    $sessionVer = (int)($verRow['session_ver'] ?? 1);

    if (!session_regenerate_id(true)) {
        throw new RuntimeException('Could not start a secure login session.');
    }
    setcookie(session_name(), session_id(), [
        'expires' => time() + $lifetime, 'path' => '/', 'secure' => $https,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    $guestWish = $_SESSION['wishlist_ids'] ?? [];
    unset($_SESSION['_flash']['error']);
    $_SESSION['user_id'] = $userId;
    $_SESSION['login_rotated'] = true;
    $_SESSION['remember'] = $remember ? 1 : 0;
    $_SESSION['session_ver'] = $sessionVer;
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    if (is_array($guestWish) && $guestWish) {
        $_SESSION['wishlist_ids'] = $guestWish;
    }

    ashwa_exec("UPDATE `{$t}` SET last_login = ? WHERE id = ?", [ashwa_now(), $userId]);
    $role = (string)(ashwa_fetch("SELECT role FROM `{$t}` WHERE id=?", [$userId])['role'] ?? '');
    if ($role === 'customer' && function_exists('ashwa_wishlist_merge_guest')) {
        ashwa_wishlist_merge_guest($userId);
    }
}

/** Bump session_ver so every existing cookie/session for this user is rejected. */
function ashwa_force_logout_user(int $userId): void
{
    $t = ashwa_table('users');
    ashwa_exec("UPDATE `{$t}` SET session_ver = session_ver + 1 WHERE id = ?", [$userId]);
}

function ashwa_logout(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => '/',
            'secure' => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
    // Always leave a usable empty session so the next form still has a CSRF token.
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_name('ashwa_sess');
        session_start();
    }
    $_SESSION = [];
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));
}

function ashwa_require_seller(): array
{
    $u = ashwa_current_user();
    if (!$u || !in_array($u['role'], ['admin', 'seller'], true)) {
        if (ashwa_wants_json()) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            exit(json_encode(['ok' => false, 'error' => 'Your login has expired. Sign in again and retry.', 'login' => ashwa_url('seller/login.php')]));
        }
        ashwa_flash('error', 'Please sign in to continue.');
        ashwa_redirect(ashwa_url('seller/login.php'));
    }
    return $u;
}

function ashwa_attempt_login(string $email, string $password, bool $remember = true): ?array
{
    $r = ashwa_login_attempt($email, $password, $remember);
    return $r['ok'] ? $r['user'] : null;
}

/**
 * Structured login for HTML + JSON/AJAX.
 *
 * @param 'customer'|'seller'|null $portal When set, rejects the other role with wrong_role.
 * @return array{ok:true,user:array}|array{ok:false,code:string,error:string}
 */
function ashwa_login_attempt(string $id, string $password, bool $remember = true, ?string $portal = null): array
{
    $id = trim($id);
    $password = (string)$password;
    if ($id === '' || $password === '') {
        return ['ok' => false, 'code' => 'missing', 'error' => 'Enter your email and password.'];
    }

    $t = ashwa_table('users');
    $email = strtolower($id);
    $phone = ashwa_login_identifier($id);
    $user = null;
    if (str_contains($id, '@')) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE email=? LIMIT 1", [$email]);
    } elseif (ctype_digit($phone) && strlen($phone) >= 10) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE phone=? LIMIT 1", [$phone]);
        if (!$user) {
            // Also try email column in case someone typed digits-only local-part unlikely; keep phone-first.
        }
    } else {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE email=? LIMIT 1", [$email]);
    }

    $hash = (string)($user['password_hash'] ?? '');
    if (!$user || ($user['status'] ?? '') !== 'active' || $hash === '' || !ashwa_verify_password($password, $hash)) {
        return ['ok' => false, 'code' => 'bad_password', 'error' => 'The login details are incorrect.'];
    }

    $role = (string)($user['role'] ?? '');
    if ($portal === 'customer' && $role !== 'customer') {
        return [
            'ok' => false,
            'code' => 'wrong_role',
            'error' => 'This is a seller account — use Seller login.',
            'alt_login' => ashwa_url('seller/login.php'),
            'alt_label' => 'Seller login',
        ];
    }
    if ($portal === 'seller' && !in_array($role, ['admin', 'seller'], true)) {
        return [
            'ok' => false,
            'code' => 'wrong_role',
            'error' => 'This is a customer account — use the store login.',
            'alt_login' => ashwa_url('login'),
            'alt_label' => 'Store login',
        ];
    }

    ashwa_login((int)$user['id'], $remember);
    if (function_exists('ashwa_rate_limit_clear')) {
        ashwa_rate_limit_clear('login-account:' . hash('sha256', ashwa_login_identifier($id)));
    }
    return ['ok' => true, 'user' => $user];
}

function ashwa_login_client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'local');
    return trim(explode(',', $ip)[0]) ?: 'local';
}

function ashwa_login_identifier(string $raw): string
{
    $id = strtolower(trim($raw));
    if (!str_contains($id, '@')) {
        $digits = preg_replace('/\D+/', '', $id) ?: '';
        if (strlen($digits) >= 10) {
            return strlen($digits) === 12 && str_starts_with($digits, '91') ? substr($digits, 2) : $digits;
        }
    }
    return $id;
}

function ashwa_login_rate_limited(string $id): bool
{
    if (!function_exists('ashwa_rate_limit')) {
        return false;
    }
    // 30 attempts / 10 min — browser QA + typos shouldn't lock a real seller out.
    $account = ashwa_login_identifier($id);
    return !ashwa_rate_limit('login:' . ashwa_login_client_ip(), 30, 600)
        || !ashwa_rate_limit('login-account:' . hash('sha256', $account), 30, 600);
}

function ashwa_login_rate_clear(): void
{
    if (function_exists('ashwa_rate_limit_clear')) {
        ashwa_rate_limit_clear('login:' . ashwa_login_client_ip());
    }
}

function ashwa_wants_json(): bool
{
    $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
    if (str_contains($accept, 'application/json')) {
        return true;
    }
    $xrw = strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? ''));
    return $xrw === 'fetch' || $xrw === 'xmlhttprequest';
}

function ashwa_require_customer(): array
{
    $u = ashwa_current_user();
    if (!$u || ($u['role'] ?? '') !== 'customer') {
        $next = ashwa_web_path(ashwa_request_path() ?: 'account');
        ashwa_redirect(ashwa_url('login?next=' . rawurlencode($next)));
    }
    return $u;
}

/** @return array{client_id:string,client_secret:string}|null */
function ashwa_google_credentials(array $store): ?array
{
    $g = $store['google_oauth'] ?? [];
    if (empty($g['enabled']) || empty($g['client_id']) || empty($g['client_secret'])) {
        return null;
    }
    $secret = ashwa_decrypt((string)$g['client_secret']);
    // Allow plaintext leftover from early installs
    if ($secret === '' && is_string($g['client_secret']) && strlen($g['client_secret']) > 10) {
        $secret = (string)$g['client_secret'];
    }
    if ($secret === '') {
        return null;
    }
    return ['client_id' => (string)$g['client_id'], 'client_secret' => $secret];
}

/**
 * Find or create a user from a verified Google ID token payload.
 * @param array{sub:string,email:string,name?:string,picture?:string} $claims
 * @param 'customer'|'seller' $roleHint seller login only attaches to existing seller/admin
 * @return array{ok:true,user:array}|array{ok:false,error:string}
 */
function ashwa_login_with_google(array $claims, string $roleHint = 'customer'): array
{
    $sub = (string)($claims['sub'] ?? '');
    $email = strtolower(trim((string)($claims['email'] ?? '')));
    $name = ashwa_str((string)($claims['name'] ?? ''), 120);
    if ($sub === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'google_email'];
    }
    $t = ashwa_table('users');
    $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE google_sub=? LIMIT 1", [$sub]);
    if (!$user) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE email=? LIMIT 1", [$email]);
        if ($user && ($user['role'] ?? '') === 'customer' && ($user['verified_login_email'] ?? '') !== $email) {
            return ['ok' => false, 'error' => 'verify_password'];
        }
        if ($user) {
            if (!empty($user['google_sub']) && !hash_equals((string)$user['google_sub'], $sub)) {
                return ['ok' => false, 'error' => 'google'];
            }
            if (empty($user['google_sub'])) {
                if (!ashwa_exec("UPDATE `{$t}` SET google_sub=? WHERE id=? AND google_sub IS NULL", [$sub, (int)$user['id']])) {
                    return ['ok' => false, 'error' => 'google'];
                }
                $user['google_sub'] = $sub;
            }
        } else {
            if ($roleHint === 'seller') {
                return ['ok' => false, 'error' => 'google'];
            }
            $hash = ashwa_hash_password(bin2hex(random_bytes(32)));
            ashwa_exec(
                "INSERT INTO `{$t}` (email, name, phone, password_hash, role, google_sub, verified_login_email, status) VALUES (?,?,NULL,?,'customer',?,?,'active')",
                [$email, $name ?: explode('@', $email)[0], $hash, $sub, $email]
            );
            $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE id=?", [(int)ashwa_insert_id()]);
        }
    }
    if (!$user || ($user['status'] ?? '') !== 'active') {
        return ['ok' => false, 'error' => 'blocked'];
    }
    if ($roleHint === 'seller' && !in_array($user['role'] ?? '', ['admin', 'seller'], true)) {
        return ['ok' => false, 'error' => 'google'];
    }
    if ($roleHint === 'customer' && ($user['role'] ?? '') !== 'customer') {
        // Seller/admin Google account shouldn't land in customer shell — still allow login but keep role
    }
    if ($name !== '' && ($user['name'] ?? '') === '') {
        ashwa_exec("UPDATE `{$t}` SET name=? WHERE id=?", [$name, (int)$user['id']]);
    }
    if ($user['role'] === 'customer') {
        if (($user['verified_login_email'] ?? '') !== $email || strtolower($user['email']) !== $email) {
            return ['ok' => false, 'error' => 'verify_password'];
        }
        ashwa_claim_email_orders((int)$user['id'], $email);
    }
    ashwa_login((int)$user['id']);
    return ['ok' => true, 'user' => $user];
}

function ashwa_safe_next_path(string $raw, string $fallback = '/account'): string
{
    $raw = trim($raw);
    $decoded = rawurldecode($raw);
    if (!str_starts_with($raw, '/') || str_starts_with($decoded, '//')
        || str_contains($decoded, '\\') || preg_match('/[\x00-\x1f\x7f]/', $decoded) || str_contains($decoded, '://')) {
        return $fallback;
    }
    return $raw;
}

function ashwa_claim_email_orders(int $id, string $verifiedEmail): void
{
    ashwa_exec('UPDATE `' . ashwa_table('orders') . '` SET customer_id=?, owner_verified=1 WHERE owner_verified=0 AND LOWER(email)=?', [$id, strtolower($verifiedEmail)]);
}

function ashwa_require_owner(): void
{
    if ((ashwa_require_seller()['role'] ?? '') !== 'admin') {
        http_response_code(403);
        exit('Only the store owner can manage executable packages.');
    }
}

function ashwa_invoice_signature(string $orderNo, int $expires): string
{
    return hash_hmac('sha256', "invoice\n" . $orderNo . "\n" . $expires, ASHWA_AUTH_KEY);
}

function ashwa_token_hash(string $code): string
{
    return hash('sha256', $code . (defined('ASHWA_AUTH_KEY') ? ASHWA_AUTH_KEY : 'ashwa'));
}

function ashwa_create_token(string $kind, string $target, ?int $userId, int $minutes, string $code): void
{
    $t = ashwa_table('user_tokens');
    // Use MySQL NOW() for both mark-used and expiry so PHP/MySQL timezone skew can't invalidate OTPs.
    ashwa_exec("UPDATE `{$t}` SET used_at=NOW() WHERE target=? AND kind=? AND used_at IS NULL", [$target, $kind]);
    ashwa_exec(
        "INSERT INTO `{$t}` (user_id, kind, target, code_hash, expires_at) VALUES (?,?,?,?,DATE_ADD(NOW(), INTERVAL ? MINUTE))",
        [$userId, $kind, $target, ashwa_token_hash($code), $minutes]
    );
}

/** @return array{id:int,user_id:?int}|null */
function ashwa_consume_token(string $kind, string $target, string $code): ?array
{
    $t = ashwa_table('user_tokens');
    $row = ashwa_fetch(
        "SELECT id, user_id, code_hash, attempts FROM `{$t}` WHERE target=? AND kind=? AND used_at IS NULL AND expires_at>NOW() ORDER BY id DESC LIMIT 1",
        [$target, $kind]
    );
    if (!$row) {
        return null;
    }
    $claimed = ashwa_exec("UPDATE `{$t}` SET attempts=attempts+1 WHERE id=? AND attempts<5 AND used_at IS NULL AND expires_at>NOW()", [(int)$row['id']]);
    if (!$claimed) {
        return null;
    }
    if (!hash_equals((string)$row['code_hash'], ashwa_token_hash($code))) {
        return null;
    }
    $n = ashwa_exec("UPDATE `{$t}` SET used_at=NOW() WHERE id=? AND used_at IS NULL", [(int)$row['id']]);
    if (!$n) {
        return null;
    }
    return ['id' => (int)$row['id'], 'user_id' => $row['user_id'] !== null ? (int)$row['user_id'] : null];
}

/** @return array{ok:true,user:array}|array{ok:false,error:string} */
function ashwa_register_customer(string $name, string $email, string $phone, string $password): array
{
    $name = ashwa_str($name, 120);
    $email = strtolower(ashwa_str($email, 190));
    $phone = preg_replace('/\D/', '', $phone) ?: '';
    if (strlen($name) < 2) {
        return ['ok' => false, 'error' => 'Enter your name.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'error' => 'Enter a valid email.'];
    }
    if (strlen($phone) < 10) {
        return ['ok' => false, 'error' => 'Enter a valid mobile number.'];
    }
    if (strlen($password) < 8) {
        return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
    }
    $t = ashwa_table('users');
    if (ashwa_fetch("SELECT id FROM `{$t}` WHERE email=? LIMIT 1", [$email])) {
        return ['ok' => false, 'error' => 'An account with this email already exists. Try logging in.'];
    }
    ashwa_exec(
        "INSERT INTO `{$t}` (email, name, phone, password_hash, role, status) VALUES (?,?,?,?, 'customer', 'active')",
        [$email, $name, $phone, ashwa_hash_password($password)]
    );
    $id = (int)ashwa_insert_id();
    ashwa_login($id);
    $user = ashwa_current_user() ?? ['id' => $id, 'email' => $email, 'name' => $name, 'role' => 'customer'];
    if (function_exists('ashwa_notify_welcome_customer')) {
        try {
            ashwa_notify_welcome_customer($user);
        } catch (Throwable) {
            // Registration must succeed even if mail fails.
        }
    }
    return ['ok' => true, 'user' => $user];
}
