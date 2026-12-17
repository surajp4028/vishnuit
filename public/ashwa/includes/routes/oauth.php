<?php
declare(strict_types=1);

/**
 * Google OAuth start + callback — port of Vishnuit
 * /api/account/google and /api/account/google/callback
 * using the store's own client_id / client_secret from Settings → Google login.
 */

$store = ashwa_store_settings();
$parts = explode('/', trim(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '', '/'));
$oauthIdx = array_search('oauth', $parts, true);
$provider = $parts[($oauthIdx !== false ? $oauthIdx : 0) + 1] ?? '';
$step = $parts[($oauthIdx !== false ? $oauthIdx : 0) + 2] ?? '';

if ($provider !== 'google') {
    http_response_code(404);
    ashwa_view('store/404', compact('store'), 'store');
    return;
}

$creds = ashwa_google_credentials($store);
$role = (string)($_GET['role'] ?? ($_SESSION['g_oauth']['role'] ?? 'customer'));
if (!in_array($role, ['customer', 'seller'], true)) {
    $role = 'customer';
}
$defaultNext = $role === 'seller' ? ashwa_web_path('seller/') : ashwa_web_path('account');
$next = ashwa_safe_next_path((string)($_GET['next'] ?? ($_SESSION['g_oauth']['next'] ?? $defaultNext)), $defaultNext);

if ($step === '' || $step === 'start') {
    if (!$creds) {
        $fail = $role === 'seller' ? ashwa_url('seller/login.php?error=google_off') : ashwa_url('login?error=google_off');
        ashwa_redirect($fail);
    }
    $state = bin2hex(random_bytes(18));
    $_SESSION['g_oauth'] = [
        'state' => $state,
        'next' => $next,
        'role' => $role,
        'at' => time(),
    ];
    $q = http_build_query([
        'client_id' => $creds['client_id'],
        'redirect_uri' => ashwa_url('oauth/google/callback'),
        'response_type' => 'code',
        'scope' => 'openid email profile',
        'state' => $state,
        'prompt' => 'select_account',
    ]);
    ashwa_redirect('https://accounts.google.com/o/oauth2/v2/auth?' . $q);
}

if ($step === 'callback') {
    $saved = $_SESSION['g_oauth'] ?? null;
    unset($_SESSION['g_oauth']);
    $failPath = static function (string $why) use ($saved): never {
        $role = is_array($saved) ? ($saved['role'] ?? 'customer') : 'customer';
        if ($role === 'seller') {
            ashwa_redirect(ashwa_url('seller/login.php?error=' . rawurlencode($why)));
        }
        ashwa_redirect(ashwa_url('login?error=' . rawurlencode($why)));
    };
    if (!$creds || !is_array($saved) || empty($saved['state'])) {
        $failPath('google');
    }
    if ((time() - (int)($saved['at'] ?? 0)) > 600) {
        $failPath('google');
    }
    $code = (string)($_GET['code'] ?? '');
    if ($code === '' || (string)($_GET['state'] ?? '') !== $saved['state']) {
        $failPath('google');
    }

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS => http_build_query([
            'code' => $code,
            'client_id' => $creds['client_id'],
            'client_secret' => $creds['client_secret'],
            'redirect_uri' => ashwa_url('oauth/google/callback'),
            'grant_type' => 'authorization_code',
        ]),
        CURLOPT_TIMEOUT => 15,
    ]);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $tok = json_decode((string)$raw, true) ?: [];
    if ($http < 200 || $http >= 300 || empty($tok['id_token'])) {
        $failPath('google');
    }
    $partsJwt = explode('.', (string)$tok['id_token']);
    $payload = json_decode(base64_decode(strtr($partsJwt[1] ?? '', '-_', '+/')) ?: '{}', true) ?: [];
    $issOk = ($payload['iss'] ?? '') === 'https://accounts.google.com' || ($payload['iss'] ?? '') === 'accounts.google.com';
    if (!$issOk || ($payload['aud'] ?? '') !== $creds['client_id'] || empty($payload['sub']) || (($payload['exp'] ?? 0) * 1000) < (int)(microtime(true) * 1000)) {
        $failPath('google');
    }
    if (empty($payload['email']) || !in_array($payload['email_verified'] ?? false, [true, 'true'], true)) {
        $failPath('google_email');
    }

    $roleHint = ($saved['role'] ?? 'customer') === 'seller' ? 'seller' : 'customer';
    if (!str_ends_with(strtolower((string)$payload['email']), '@gmail.com') && empty($payload['hd'])) {
        ashwa_redirect(ashwa_url('forgot-password'));
    }
    $r = ashwa_login_with_google([
        'sub' => (string)$payload['sub'],
        'email' => (string)$payload['email'],
        'name' => (string)($payload['name'] ?? ''),
        'picture' => (string)($payload['picture'] ?? ''),
    ], $roleHint);
    if (!$r['ok']) {
        if ($r['error'] === 'verify_password') {
            ashwa_redirect(ashwa_url('forgot-password'));
        }
        $failPath($r['error']);
    }

    $next = ashwa_safe_next_path((string)($saved['next'] ?? ''), $roleHint === 'seller' ? ashwa_web_path('seller/') : ashwa_web_path('account'));
    if (str_starts_with($next, 'http')) {
        ashwa_redirect($next);
    }
    ashwa_redirect($next);
}

http_response_code(404);
ashwa_view('store/404', compact('store'), 'store');
