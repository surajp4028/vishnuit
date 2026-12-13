<?php
declare(strict_types=1);

function ashwa_current_user(): ?array
{
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return null;
    }
    $t = ashwa_table('users');
    $u = ashwa_fetch("SELECT id, email, name, phone, role, avatar, status, session_ver FROM `{$t}` WHERE id = ? AND status = 'active'", [(int)$id]);
    if (!$u) {
        return null;
    }
    // Seller "force logout" / session clear bumps session_ver — drop stale cookies.
    $want = (int)($u['session_ver'] ?? 1);
    if (!isset($_SESSION['session_ver'])) {
        // Sessions started before session_ver existed — adopt current value once.
        $_SESSION['session_ver'] = $want;
    } elseif ((int)$_SESSION['session_ver'] !== $want) {
        return null;
    }
    return $u;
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

    // Align PHP session cookie lifetime BEFORE regenerate so PHP emits one coherent cookie
    // (a second manual setcookie caused dual Set-Cookie and browsers dropping the login).
    ini_set('session.cookie_lifetime', (string)$lifetime);
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    // Auth keys before regenerate so the old id (briefly kept) still carries them.
    $_SESSION['user_id'] = $userId;
    $_SESSION['remember'] = $remember ? 1 : 0;
    $_SESSION['session_ver'] = $sessionVer;
    if (isset($_SESSION['_flash']['error']) && $_SESSION['_flash']['error'] === 'Please sign in to continue.') {
        unset($_SESSION['_flash']['error']);
    }

    // false: keep previous session file briefly for in-flight requests.
    session_regenerate_id(false);

    // Re-assert after regenerate (strict mode / some PHP builds can drop keys).
    $_SESSION['user_id'] = $userId;
    $_SESSION['remember'] = $remember ? 1 : 0;
    $_SESSION['session_ver'] = $sessionVer;
    $_SESSION['_csrf'] = bin2hex(random_bytes(32));

    ashwa_exec("UPDATE `{$t}` SET last_login = ? WHERE id = ?", [ashwa_now(), $userId]);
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
    $phone = preg_replace('/\D+/', '', $id) ?: '';
    if (strlen($phone) === 12 && str_starts_with($phone, '91')) {
        $phone = substr($phone, 2);
    }
    $user = null;
    if (str_contains($id, '@')) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE email=? LIMIT 1", [$email]);
    } elseif (strlen($phone) >= 10) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE phone=? LIMIT 1", [$phone]);
        if (!$user) {
            // Also try email column in case someone typed digits-only local-part unlikely; keep phone-first.
        }
    } else {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE email=? LIMIT 1", [$email]);
    }

    if (!$user) {
        $label = str_contains($id, '@') ? 'email' : (strlen($phone) >= 10 ? 'phone' : 'email');
        return ['ok' => false, 'code' => 'not_found', 'error' => $label === 'phone' ? 'No account with this phone number.' : 'No account with this email.'];
    }
    if (($user['status'] ?? '') !== 'active') {
        return ['ok' => false, 'code' => 'inactive', 'error' => 'This account is blocked. Please contact support.'];
    }
    $hash = (string)($user['password_hash'] ?? '');
    if ($hash === '' || !ashwa_verify_password($password, $hash)) {
        return ['ok' => false, 'code' => 'bad_password', 'error' => 'Wrong password.'];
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
    if (function_exists('ashwa_login_rate_clear')) {
        ashwa_login_rate_clear();
    }
    return ['ok' => true, 'user' => $user];
}

function ashwa_login_client_ip(): string
{
    $ip = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'local');
    return trim(explode(',', $ip)[0]) ?: 'local';
}

/** Simple per-IP login throttle (file-backed, same helper as public track). */
function ashwa_login_rate_limited(): bool
{
    if (!function_exists('ashwa_rate_limit')) {
        return false;
    }
    // 30 attempts / 10 min — browser QA + typos shouldn't lock a real seller out.
    return !ashwa_rate_limit('login:' . ashwa_login_client_ip(), 30, 600);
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
        if ($user) {
            if (empty($user['google_sub'])) {
                ashwa_exec("UPDATE `{$t}` SET google_sub=? WHERE id=? AND google_sub IS NULL", [$sub, (int)$user['id']]);
                $user['google_sub'] = $sub;
            }
        } else {
            if ($roleHint === 'seller') {
                return ['ok' => false, 'error' => 'google'];
            }
            $hash = ashwa_hash_password(bin2hex(random_bytes(32)));
            ashwa_exec(
                "INSERT INTO `{$t}` (email, name, phone, password_hash, role, google_sub, status) VALUES (?,?,NULL,?,'customer',?,'active')",
                [$email, $name ?: explode('@', $email)[0], $hash, $sub]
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
    ashwa_login((int)$user['id']);
    return ['ok' => true, 'user' => $user];
}

function ashwa_safe_next_path(string $raw, string $fallback = '/account'): string
{
    $raw = trim($raw);
    if ($raw === '' || $raw[0] !== '/' || str_starts_with($raw, '//') || str_contains($raw, '://')) {
        return $fallback;
    }
    return $raw;
}

/**
 * Find a customer by email (preferred) or phone, or create a silent account.
 * Email-first so guest checkout can log in later via email / forgot-password.
 * Never attaches a new email/phone onto an existing different account from an unauthenticated form.
 *
 * @return array{id:int,email:?string,name:string,phone:?string,role:string}|null
 */
function ashwa_find_or_create_customer(string $name, ?string $phone, ?string $email): ?array
{
    $name = ashwa_str($name, 120);
    $phone = $phone !== null && $phone !== '' ? (preg_replace('/\D/', '', $phone) ?: null) : null;
    if ($phone !== null && strlen($phone) === 12 && str_starts_with($phone, '91')) {
        $phone = substr($phone, 2);
    }
    if ($phone !== null && strlen($phone) < 10) {
        $phone = null;
    }
    $email = $email !== null && $email !== '' ? strtolower(ashwa_str($email, 190)) : null;
    if ($email !== null && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $email = null;
    }
    if (!$phone && !$email) {
        return null;
    }
    $t = ashwa_table('users');
    $user = null;
    // Email first — login identity for guests.
    if ($email) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE LOWER(email)=? AND role='customer' LIMIT 1", [$email]);
    }
    if (!$user && $phone) {
        $user = ashwa_fetch("SELECT * FROM `{$t}` WHERE phone=? AND role='customer' LIMIT 1", [$phone]);
    }
    if ($user) {
        if ($name !== '' && ($user['name'] ?? '') === '') {
            ashwa_exec("UPDATE `{$t}` SET name=? WHERE id=?", [$name, (int)$user['id']]);
            $user['name'] = $name;
        }
        // Fill missing phone on an email-matched account (safe: same person placing order).
        if ($phone && empty($user['phone'])) {
            $taken = ashwa_fetch("SELECT id FROM `{$t}` WHERE phone=? AND id<>? LIMIT 1", [$phone, (int)$user['id']]);
            if (!$taken) {
                ashwa_exec("UPDATE `{$t}` SET phone=? WHERE id=?", [$phone, (int)$user['id']]);
                $user['phone'] = $phone;
            }
        }
        return $user;
    }
    // Email already used by admin/seller (unique key) — don't crash checkout; link order without a new row.
    if ($email) {
        $existing = ashwa_fetch("SELECT * FROM `{$t}` WHERE LOWER(email)=? LIMIT 1", [$email]);
        if ($existing) {
            return $existing;
        }
    }
    // New silent account — keep email so they can recover / log in later.
    $hash = ashwa_hash_password(bin2hex(random_bytes(24)));
    $display = $name !== '' ? $name : ($email ? explode('@', $email)[0] : 'Customer');
    try {
        ashwa_exec(
            "INSERT INTO `{$t}` (email, name, phone, password_hash, role, status) VALUES (?,?,?,?,'customer','active')",
            [$email, $display, $phone, $hash]
        );
    } catch (Throwable $e) {
        // Race / unique email — re-fetch whatever owns the email or phone.
        if ($email) {
            $again = ashwa_fetch("SELECT * FROM `{$t}` WHERE LOWER(email)=? LIMIT 1", [$email]);
            if ($again) {
                return $again;
            }
        }
        if ($phone) {
            $again = ashwa_fetch("SELECT * FROM `{$t}` WHERE phone=? LIMIT 1", [$phone]);
            if ($again) {
                return $again;
            }
        }
        error_log('[ashwa] find_or_create_customer: ' . $e->getMessage());
        return null;
    }
    $id = (int)ashwa_insert_id();
    return ashwa_fetch("SELECT * FROM `{$t}` WHERE id=?", [$id]);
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
    ashwa_exec("UPDATE `{$t}` SET attempts=attempts+1 WHERE id=? AND attempts<5 AND used_at IS NULL", [(int)$row['id']]);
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
