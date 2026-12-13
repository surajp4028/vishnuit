<?php
declare(strict_types=1);

/**
 * Ashwa ↔ Vishnuit fleet auto-update.
 *
 * Primary path: heartbeat/pull (works behind NAT).
 * Secondary: signed POST to /api/fleet/update when VN can reach this host.
 */

/** Effective fleet heartbeat URL (config define, option override, or derived from UPDATE_URL). */
function ashwa_fleet_url(): string
{
    if (defined('ASHWA_FLEET_URL') && ASHWA_FLEET_URL) {
        return (string)ASHWA_FLEET_URL;
    }
    $opt = trim((string)ashwa_option('fleet_url', ''));
    if ($opt !== '') {
        return $opt;
    }
    $base = preg_replace('#/api/ashwa/releases/latest/?$#i', '', (string)ASHWA_UPDATE_URL) ?: 'https://vishnuit.co.in';
    return rtrim($base, '/') . '/api/ashwa/fleet/heartbeat';
}

const ASHWA_FLEET_HEARTBEAT_TTL = 300; // 5 minutes between network heartbeats

function ashwa_fleet_token(): string
{
    $t = trim((string)ashwa_option('fleet_token', ''));
    if ($t !== '' && preg_match('/^[a-f0-9]{32,64}$/i', $t)) {
        return strtolower($t);
    }
    $t = bin2hex(random_bytes(24));
    ashwa_option_set('fleet_token', $t, true);
    return $t;
}

function ashwa_fleet_endpoint_url(): string
{
    return rtrim(ashwa_base_url(), '/') . '/api/fleet/update';
}

/** @return array{ok:bool, pending:?array, latest:?array, error:?string, created?:bool} */
function ashwa_fleet_heartbeat(bool $force = false, ?string $status = null, ?string $lastError = null): array
{
    $cached = ashwa_option('fleet_heartbeat');
    if (
        !$force
        && is_array($cached)
        && (time() - (int)($cached['at'] ?? 0)) < ASHWA_FLEET_HEARTBEAT_TTL
        && empty($status)
    ) {
        return $cached['result'] ?? ['ok' => true, 'pending' => null, 'latest' => null, 'error' => null];
    }

    $uid = (string)ashwa_option('store_uid', '');
    if ($uid === '') {
        $uid = 'ASH' . strtoupper(bin2hex(random_bytes(4)));
        ashwa_option_set('store_uid', $uid, true);
    }
    $store = function_exists('ashwa_store_settings') ? ashwa_store_settings() : [];
    $payload = [
        'site_uid' => $uid,
        'handle' => (string)($store['handle'] ?? ashwa_option('store_handle', '')),
        'name' => (string)($store['name'] ?? ashwa_option('store_name', 'Ashwa')),
        'base_url' => rtrim(ashwa_base_url(), '/'),
        'endpoint_url' => ashwa_fleet_endpoint_url(),
        'version' => ASHWA_VERSION,
        'token' => ashwa_fleet_token(),
    ];
    if ($status) {
        $payload['status'] = $status;
    }
    if ($lastError !== null) {
        $payload['last_error'] = $lastError;
    }

    $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
    $out = ['ok' => false, 'pending' => null, 'latest' => null, 'error' => null];
    if (!function_exists('curl_init')) {
        $out['error'] = 'PHP curl extension is missing.';
        return $out;
    }
    $ch = curl_init(ashwa_fleet_url());
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $payload['token'],
            'User-Agent: Ashwa/' . ASHWA_VERSION . ' (+' . $payload['base_url'] . ')',
        ],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($code >= 200 && $code < 300 && is_string($raw)) {
        $j = json_decode($raw, true);
        if (is_array($j) && !empty($j['ok'])) {
            $out['ok'] = true;
            $out['pending'] = is_array($j['pending'] ?? null) ? $j['pending'] : null;
            $out['latest'] = is_array($j['latest'] ?? null) ? $j['latest'] : null;
            $out['created'] = !empty($j['created']);
            // Mirror latest into update_check cache so Tools UI stays in sync
            if (is_array($out['latest']) && preg_match('/^\d+\.\d+\.\d+$/', (string)($out['latest']['version'] ?? ''))) {
                ashwa_option_set('update_check', [
                    'checked_at' => time(),
                    'ok' => true,
                    'latest' => [
                        'version' => (string)$out['latest']['version'],
                        'changelog' => (string)($out['latest']['changelog'] ?? ''),
                        'sha256' => (string)($out['latest']['sha256'] ?? ''),
                        'min_php' => (string)($out['latest']['min_php'] ?? '8.1'),
                        'size' => (int)($out['latest']['size'] ?? 0),
                        'released_at' => (string)($out['latest']['released_at'] ?? ''),
                        'download_url' => (string)($out['latest']['download_url'] ?? $out['latest']['zip_url'] ?? ''),
                    ],
                    'error' => null,
                ], false);
            }
        } else {
            $out['error'] = is_array($j) ? (string)($j['error'] ?? 'Bad fleet response') : 'Bad fleet response';
        }
    } else {
        $out['error'] = $err !== '' ? $err : ('Fleet HTTP ' . $code);
    }
    ashwa_option_set('fleet_heartbeat', ['at' => time(), 'result' => $out], false);
    return $out;
}

function ashwa_fleet_pending_due(?array $pending): bool
{
    if (!$pending || empty($pending['version'])) {
        return false;
    }
    if (!version_compare((string)$pending['version'], ASHWA_VERSION, '>')) {
        return false;
    }
    if (!empty($pending['force'])) {
        return true;
    }
    $after = (string)($pending['after'] ?? '');
    if ($after === '') {
        return true; // instant
    }
    $ts = strtotime($after);
    return $ts !== false && time() >= $ts;
}

/**
 * Run the full updater pipeline without the Tools UI (maintenance page for shoppers during extract).
 * @return array{ok:bool, version?:string, error?:string}
 */
function ashwa_update_run_silent(): array
{
    if (ashwa_update_state()) {
        return ['ok' => false, 'error' => 'Another update is already in progress'];
    }
    $steps = [
        'start' => 'ashwa_update_step_start',
        'download' => 'ashwa_update_step_download',
        'verify' => 'ashwa_update_step_verify',
        'backup' => 'ashwa_update_step_backup',
        'extract' => 'ashwa_update_step_extract',
        'migrate' => 'ashwa_update_step_migrate',
        'finish' => 'ashwa_update_step_finish',
    ];
    @set_time_limit(300);
    ignore_user_abort(true);
    try {
        ashwa_fleet_heartbeat(true, 'updating');
        foreach ($steps as $name => $fn) {
            $fn();
        }
        ashwa_fleet_heartbeat(true, 'ok');
        return ['ok' => true, 'version' => ASHWA_VERSION];
    } catch (Throwable $e) {
        ashwa_update_abort($e->getMessage());
        ashwa_fleet_heartbeat(true, 'fail', $e->getMessage());
        return ['ok' => false, 'error' => $e->getMessage()];
    }
}

/** Fire-and-forget POST to our own fleet update endpoint (does not block seller UI). */
function ashwa_fleet_trigger_local_update(): void
{
    $url = ashwa_fleet_endpoint_url();
    $token = ashwa_fleet_token();
    $body = json_encode(['force' => true, 'source' => 'heartbeat'], JSON_UNESCAPED_SLASHES);
    // Mark so we don't stampede
    ashwa_option_set('fleet_trigger_at', time(), false);
    if (!function_exists('curl_init')) {
        return;
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Bearer ' . $token,
        ],
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 1,
        CURLOPT_TIMEOUT => 1, // detach quickly; the update request keeps running on the server
        CURLOPT_NOSIGNAL => 1,
    ]);
    @curl_exec($ch);
    @curl_close($ch);
}

/** Heartbeat + queue due auto-update (throttled). Safe to call from seller layout. */
function ashwa_fleet_tick(bool $force = false): void
{
    try {
        if (ashwa_update_state() || ashwa_maintenance_active()) {
            return;
        }
        $lastTrig = (int)ashwa_option('fleet_trigger_at', 0);
        if ($lastTrig && (time() - $lastTrig) < 120) {
            // recently triggered — still heartbeat for dashboard freshness
            ashwa_fleet_heartbeat($force);
            return;
        }
        $hb = ashwa_fleet_heartbeat($force);
        if (!$hb['ok']) {
            return;
        }
        $pending = $hb['pending'] ?? null;
        $due = ashwa_fleet_pending_due(is_array($pending) ? $pending : null);
        if (!$due) {
            $latest = $hb['latest'] ?? null;
            if (is_array($latest) && !empty($latest['auto_update']) && version_compare((string)$latest['version'], ASHWA_VERSION, '>')) {
                $after = (string)($latest['scheduled_at'] ?? '');
                $due = $after === '' || (strtotime($after) !== false && time() >= strtotime($after));
            }
        }
        if ($due) {
            ashwa_fleet_trigger_local_update();
        }
    } catch (Throwable $e) {
        error_log('[ashwa fleet] ' . $e->getMessage());
    }
}

function ashwa_fleet_verify_push(string $rawBody): bool
{
    $token = ashwa_fleet_token();
    $auth = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (preg_match('/Bearer\s+(\S+)/i', $auth, $m) && hash_equals($token, strtolower($m[1]))) {
        return true;
    }
    $ts = (string)($_SERVER['HTTP_X_ASHWA_FLEET_TIMESTAMP'] ?? '');
    $sig = (string)($_SERVER['HTTP_X_ASHWA_FLEET_SIGNATURE'] ?? '');
    if ($ts === '' || $sig === '' || !ctype_digit($ts)) {
        return false;
    }
    if (abs(time() - (int)$ts) > 300) {
        return false;
    }
    $want = hash_hmac('sha256', $ts . '.' . $rawBody, $token);
    return hash_equals($want, strtolower($sig)) || hash_equals($want, $sig);
}
