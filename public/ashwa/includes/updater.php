<?php
declare(strict_types=1);

/**
 * One-click updates from vishnuit.co.in (WordPress-style).
 *
 * Steps (one request each, so the seller sees progress and the migrate step runs on the NEW code):
 *   start → download → verify → backup → extract → migrate → finish
 * Only code is replaced. Never touched: config/ashwa-config.php, storage/, public/uploads/, .env, .htaccess, DB data.
 * Any failure after files were swapped restores the previous files (rollback) and logs it in update history.
 */

if (!defined('ASHWA_UPDATE_URL')) {
    define('ASHWA_UPDATE_URL', 'https://www.vishnuit.co.in/api/ashwa/releases/latest');
}
const ASHWA_UPDATE_CHECK_TTL = 3600; // 1h — new releases show on the dashboard within an hour
const ASHWA_UPDATE_KEEP_BACKUPS = 3;
const ASHWA_MAINTENANCE_MAX_AGE = 900; // a stuck .maintenance file stops blocking the site after 15 min

/** Paths an update must never write, replace or delete (relative to ASHWA_ROOT). */
function ashwa_update_protected(): array
{
    return [
        'config/ashwa-config.php', 'storage', 'public/uploads', '.env', '.htaccess', 'public/.htaccess',
        '.user.ini', 'public/.user.ini', '.git', '.DS_Store',
    ];
}

/** Protected files an update adds when missing (never overwrites). */
function ashwa_update_seed_files(): array
{
    return ['.htaccess', 'public/.htaccess'];
}

/** Dirs that hold both code and protected files — the update descends into them instead of swapping them whole. */
function ashwa_update_mixed_dirs(): array
{
    return ['public', 'config', 'themes', 'plugins'];
}

/** Core-owned package slugs. Merchant-installed theme/plugin folders are never swapped from a release. */
function ashwa_update_core_theme_slugs(): array
{
    // 'vega' is Roar's folder name before 1.2.1; ashwa_migrate_default_theme_folder() retires it.
    return [ASHWA_DEFAULT_THEME, 'vega'];
}

function ashwa_update_core_plugin_slugs(): array
{
    return ['razorpay', 'shiprocket'];
}

function ashwa_update_core_owned_package(string $kindDir, string $slug): bool
{
    if ($kindDir === 'themes') {
        return in_array($slug, ashwa_update_core_theme_slugs(), true);
    }
    if ($kindDir === 'plugins') {
        return in_array($slug, ashwa_update_core_plugin_slugs(), true);
    }
    return false;
}

/** Skip merchant packages even when a core zip ships extra copies of themes/ or plugins/. */
function ashwa_update_skip_merchant_package(string $rel): bool
{
    if (!preg_match('#^(themes|plugins)/([^/]+)(?:/|$)#', $rel, $m)) {
        return false;
    }
    return !ashwa_update_core_owned_package($m[1], $m[2]);
}

function ashwa_update_dir(string $sub = ''): string
{
    $d = ASHWA_ROOT . '/storage/updates' . ($sub !== '' ? '/' . $sub : '');
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

function ashwa_backup_dir(): string
{
    $d = ASHWA_ROOT . '/storage/backups';
    if (!is_dir($d)) {
        @mkdir($d, 0775, true);
    }
    return $d;
}

/** Timestamps are stored in UTC and shown in India time. */
function ashwa_ist(int|string $t, string $fmt = 'd M Y, h:i A'): string
{
    $ts = is_int($t) ? $t : strtotime($t . ' UTC');
    return $ts ? (new DateTimeImmutable('@' . $ts))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format($fmt) : '';
}

/* ---------------- Maintenance mode ---------------- */

function ashwa_maintenance_file(): string
{
    return ASHWA_ROOT . '/storage/.maintenance';
}

function ashwa_maintenance_active(): bool
{
    $f = ashwa_maintenance_file();
    return is_file($f) && (time() - (int)@filemtime($f)) < ASHWA_MAINTENANCE_MAX_AGE;
}

function ashwa_maintenance_on(string $to): void
{
    @file_put_contents(ashwa_maintenance_file(), json_encode(['to' => $to, 'at' => date('c')]));
}

function ashwa_maintenance_off(): void
{
    @unlink(ashwa_maintenance_file());
}

/** 503 page for shoppers while files are being swapped. */
function ashwa_maintenance_page(): never
{
    http_response_code(503);
    header('Retry-After: 60');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Updating — back in a minute</title>'
        . '<style>body{margin:0;min-height:100vh;display:grid;place-items:center;font:15px/1.6 Inter,system-ui,sans-serif;background:#f6f7fb;color:#0f172a}'
        . '.c{max-width:420px;padding:40px 32px;text-align:center;background:#fff;border:1px solid #e5e7eb;border-radius:28px;box-shadow:0 30px 80px -40px rgba(15,23,42,.35)}'
        . '.d{width:44px;height:44px;margin:0 auto 18px;border-radius:50%;border:3px solid #e5e7eb;border-top-color:#0f172a;animation:s 1s linear infinite}@keyframes s{to{transform:rotate(360deg)}}'
        . 'h1{margin:0 0 6px;font-size:20px}p{margin:0;color:#64748b}</style></head><body><div class="c"><div class="d"></div><h1>We’re updating the store</h1><p>This takes less than a minute. Please refresh shortly.</p></div></body></html>';
    exit;
}

/* ---------------- Update check (cached 12h) ---------------- */

/** @return array{status:int, body:string, error:string} */
/** example.com and www.example.com are the same publisher (the apex usually redirects to www). */
function ashwa_same_host_family(string $a, string $b): bool
{
    $a = strtolower($a);
    $b = strtolower($b);
    return $a !== '' && ($a === $b || 'www.' . $a === $b || $a === 'www.' . $b);
}

function ashwa_http_get(string $url, int $timeout, ?string $saveTo = null, ?string $origin = null, int $redirects = 0): array
{
    $failure = ['status' => 0, 'body' => '', 'error' => 'Untrusted or unavailable package origin.'];
    $parts = parse_url($url);
    $trusted = parse_url($origin ?? ASHWA_UPDATE_URL);
    if (!is_array($parts) || !is_array($trusted) || preg_match('/[\\\\\x00-\x20]/', $url)
        || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass']) || !function_exists('curl_init')) {
        return $failure;
    }
    $host = strtolower($parts['host'] ?? '');
    $scheme = $parts['scheme'] ?? '';
    $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
    $local = in_array($host, ['localhost', '127.0.0.1'], true);
    if ($host === '' || !ashwa_same_host_family($host, (string)($trusted['host'] ?? '')) || $scheme !== ($trusted['scheme'] ?? '')
        || $port !== ($trusted['port'] ?? ($scheme === 'https' ? 443 : 80))
        || ($scheme !== 'https' && !($local && $scheme === 'http'))) {
        return $failure;
    }
    $addresses = $local ? ['127.0.0.1'] : gethostbynamel($host);
    if (!$addresses) {
        return $failure;
    }
    foreach ($addresses as $ip) {
        if (!$local && !ashwa_public_ipv4($ip)) {
            return $failure;
        }
    }
    $fh = $saveTo !== null ? fopen($saveTo, 'wb') : null;
    if ($fh === false) {
        return $failure;
    }
    $body = '';
    $received = 0;
    $limit = $saveTo === null ? 1024 * 1024 : 32 * 1024 * 1024;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => $scheme === 'https' ? CURLPROTO_HTTPS : CURLPROTO_HTTP,
        CURLOPT_PROXY => '',
        CURLOPT_RESOLVE => ["{$host}:{$port}:{$addresses[0]}"],
        CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
        CURLOPT_HTTPHEADER => ['Accept: application/json, application/zip', 'X-Ashwa-Direct: 1'],
        CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$received, &$body, $limit, $fh): int {
            $received += strlen($chunk);
            if ($received > $limit) {
                return 0;
            }
            if ($fh) {
                return (int)fwrite($fh, $chunk);
            }
            $body .= $chunk;
            return strlen($chunk);
        },
    ]);
    $ok = curl_exec($ch);
    $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    $next = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
    curl_close($ch);
    if ($fh) {
        fclose($fh);
    }
    // Same publisher, other host spelling (vishnuit.co.in → www.vishnuit.co.in): follow for checks and downloads.
    if ($redirects < 2 && $ok && in_array($status, [301, 302, 303, 307, 308], true) && $next !== '') {
        $candidate = parse_url($next);
        if (is_array($candidate) && ($candidate['scheme'] ?? '') === $scheme && !isset($candidate['user']) && !isset($candidate['pass'])
            && ashwa_same_host_family((string)($candidate['host'] ?? ''), (string)($trusted['host'] ?? ''))) {
            return ashwa_http_get($next, $timeout, $saveTo, $origin, $redirects + 1);
        }
    }
    if ($saveTo !== null && $redirects < 2 && $ok && in_array($status, [301, 302, 303, 307, 308], true)) {
        $origins = defined('ASHWA_PACKAGE_DOWNLOAD_ORIGINS') ? (array)ASHWA_PACKAGE_DOWNLOAD_ORIGINS : [];
        array_unshift($origins, $origin ?? ASHWA_UPDATE_URL);
        foreach ($origins as $allowed) {
            $candidate = parse_url($next);
            $allowedParts = parse_url($allowed);
            if (is_array($candidate) && is_array($allowedParts) && ($candidate['scheme'] ?? '') === 'https'
                && strtolower($candidate['host'] ?? '') === strtolower($allowedParts['host'] ?? '')
                && ($candidate['port'] ?? 443) === ($allowedParts['port'] ?? 443)) {
                return ashwa_http_get($next, $timeout, $saveTo, $allowed, $redirects + 1);
            }
        }
        return $failure;
    }
    return ['status' => $ok === false ? 0 : $status, 'body' => $body, 'error' => $error];
}

function ashwa_public_ipv4(string $ip): bool
{
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return false;
    }
    [$a, $b, $c] = array_map('intval', explode('.', $ip));
    return $a < 224 && !($a === 100 && $b >= 64 && $b <= 127)
        && !($a === 192 && (($b === 0 && $c <= 2) || ($b === 88 && $c === 99)))
        && !($a === 198 && (in_array($b, [18, 19], true) || ($b === 51 && $c === 100)))
        && !($a === 203 && $b === 0 && $c === 113);
}

function ashwa_package_verified(string $kind, string $slug, array $item): bool
{
    $pins = defined('ASHWA_TRUSTED_PACKAGES') ? ASHWA_TRUSTED_PACKAGES : [];
    $identity = $kind . '/' . $slug . '/' . ($item['version'] ?? '');
    $digest = (string)($item['sha256'] ?? '');
    if (is_array($pins) && isset($pins[$identity]) && preg_match('/^[a-f0-9]{64}$/D', $digest)) {
        return is_string($pins[$identity]) && hash_equals($pins[$identity], $digest);
    }
    $key = base64_decode(defined('ASHWA_PACKAGE_PUBLIC_KEY') ? ASHWA_PACKAGE_PUBLIC_KEY : (getenv('ASHWA_PACKAGE_PUBLIC_KEY') ?: ''), true);
    $sig = base64_decode((string)($item['signature'] ?? ''), true);
    if (!is_string($key) || strlen($key) !== 32 || !is_string($sig) || strlen($sig) !== 64
        || !preg_match('/^[a-z0-9-]+$/D', $slug)
        || !preg_match('/^[0-9]+\.[0-9]+\.[0-9]+$/D', (string)($item['version'] ?? ''))
        || !preg_match('/^[a-f0-9]{64}$/D', (string)($item['sha256'] ?? ''))) {
        return false;
    }
    $message = implode("\n", ['ashwa-v1', $kind, $slug, $item['version'], $item['sha256'], (string)(int)($item['size'] ?? 0)]);
    if (function_exists('sodium_crypto_sign_verify_detached')) {
        return sodium_crypto_sign_verify_detached($sig, $message, $key);
    }
    require_once ASHWA_ROOT . '/includes/ed25519.php'; // hosts without ext-sodium (e.g. XAMPP for Mac)
    return ashwa_ed25519_verify($sig, $message, $key);
}

/**
 * Cached answer to "is there a newer Ashwa?". Network only when the cache is older than 12h or $force.
 * @return array{checked_at:int, ok:bool, latest:?array, error:?string}
 */
function ashwa_update_check(bool $force = false): array
{
    $cached = ashwa_option('update_check');
    if (!$force && is_array($cached) && (time() - (int)($cached['checked_at'] ?? 0)) < ASHWA_UPDATE_CHECK_TTL) {
        return $cached;
    }
    $res = ashwa_http_get(ASHWA_UPDATE_URL, $force ? 12 : 4);
    $out = ['checked_at' => time(), 'ok' => false, 'latest' => null, 'error' => null];
    if ($res['status'] === 200) {
        $j = json_decode($res['body'], true);
        if (is_array($j) && ashwa_package_verified('release', 'ashwa', $j) && preg_match('/^\d+\.\d+\.\d+$/', (string)($j['version'] ?? '')) && preg_match('/^[a-f0-9]{64}$/', (string)($j['sha256'] ?? ''))) {
            $out['ok'] = true;
            $out['latest'] = [
                'version' => (string)$j['version'],
                'changelog' => (string)($j['changelog'] ?? ''),
                'sha256' => (string)$j['sha256'],
                'signature' => (string)($j['signature'] ?? ''),
                'min_php' => (string)($j['min_php'] ?? '8.1'),
                'size' => (int)($j['size'] ?? 0),
                'released_at' => (string)($j['released_at'] ?? ''),
                'download_url' => (string)($j['download_url'] ?? $j['zip_url'] ?? ''),
            ];
        } else {
            $out['error'] = 'Release metadata is invalid or its digest is not trusted by this shop.';
        }
    } elseif ($res['status'] === 404) {
        $out['ok'] = true; // reachable, nothing published yet
    } else {
        $out['error'] = $res['error'] !== '' ? $res['error'] : ('Update server returned HTTP ' . $res['status'] . '.');
    }
    ashwa_option_set('update_check', $out, false);
    return $out;
}

/** Newer release from the cache only (no network) — drives the red dot in the sidebar. */
function ashwa_update_available(): ?array
{
    $c = ashwa_option('update_check');
    $l = is_array($c) ? ($c['latest'] ?? null) : null;
    return is_array($l) && version_compare((string)$l['version'], ASHWA_VERSION, '>') ? $l : null;
}

/* ---------------- History ---------------- */

function ashwa_update_history_table(): string
{
    $t = ashwa_table('update_history');
    ashwa_exec("CREATE TABLE IF NOT EXISTS `{$t}` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `from_version` VARCHAR(32) NOT NULL,
        `to_version` VARCHAR(32) NOT NULL,
        `status` VARCHAR(16) NOT NULL,
        `changelog` TEXT NULL,
        `error` TEXT NULL,
        `migrations` TEXT NULL,
        `started_at` DATETIME NOT NULL,
        `finished_at` DATETIME NULL,
        KEY `started_at` (`started_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    return $t;
}

function ashwa_update_history(int $limit = 20): array
{
    try {
        $t = ashwa_update_history_table();
        return ashwa_fetch_all("SELECT * FROM `{$t}` ORDER BY id DESC LIMIT " . max(1, $limit));
    } catch (Throwable) {
        return [];
    }
}

function ashwa_update_log(array $state, string $status, ?string $error = null): void
{
    try {
        $t = ashwa_update_history_table();
        ashwa_exec(
            "INSERT INTO `{$t}` (from_version, to_version, status, changelog, error, migrations, started_at, finished_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())",
            [
                (string)($state['from'] ?? ASHWA_VERSION), (string)($state['to'] ?? '?'), $status,
                (string)($state['changelog'] ?? '') ?: null, $error, !empty($state['migrations']) ? implode(', ', $state['migrations']) : null,
                gmdate('Y-m-d H:i:s', (int)($state['started'] ?? time())),
            ]
        );
    } catch (Throwable $e) {
        error_log('[ashwa update] history write failed: ' . $e->getMessage());
    }
}

/* ---------------- Run state ---------------- */

function ashwa_update_state_file(): string
{
    return ashwa_update_dir() . '/state.json';
}

function ashwa_update_state(): ?array
{
    $f = ashwa_update_state_file();
    if (!is_file($f)) {
        return null;
    }
    $s = json_decode((string)file_get_contents($f), true);
    return is_array($s) ? $s : null;
}

function ashwa_update_state_save(array $s): void
{
    file_put_contents(ashwa_update_state_file(), json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
}

function ashwa_update_state_clear(): void
{
    @unlink(ashwa_update_state_file());
}

/* ---------------- File helpers ---------------- */

function ashwa_rrmdir(string $path): void
{
    if (is_link($path) || is_file($path)) {
        @unlink($path);
        return;
    }
    if (!is_dir($path)) {
        return;
    }
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($path);
}

function ashwa_update_is_protected(string $rel): bool
{
    foreach (ashwa_update_protected() as $p) {
        if ($rel === $p || str_starts_with($rel, $p . '/')) {
            return true;
        }
    }
    return false;
}

/** Top-level code entries of the current install (what a backup must contain). */
function ashwa_update_code_paths(string $root, string $rel = ''): array
{
    $out = [];
    $dir = $rel === '' ? $root : $root . '/' . $rel;
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $r = $rel === '' ? $name : $rel . '/' . $name;
        if (ashwa_update_skip_merchant_package($r)) {
            continue;
        }
        if (ashwa_update_is_protected($r)) {
            continue;
        }
        if (is_dir($root . '/' . $r) && in_array($r, ashwa_update_mixed_dirs(), true)) {
            array_push($out, ...ashwa_update_code_paths($root, $r));
        } else {
            $out[] = $r;
        }
    }
    return $out;
}

function ashwa_zip_add_path(ZipArchive $zip, string $root, string $rel): void
{
    $full = $root . '/' . $rel;
    if (is_file($full)) {
        $zip->addFile($full, $rel);
        return;
    }
    if (!is_dir($full)) {
        return;
    }
    $zip->addEmptyDir($rel);
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile()) {
            $zip->addFile($f->getPathname(), $rel . '/' . substr($f->getPathname(), strlen($full) + 1));
        }
    }
}

/* ---------------- Steps ---------------- */

/** Preconditions shared by the Tools page and the start step. */
function ashwa_update_blockers(array $latest): array
{
    $b = [];
    if (version_compare(PHP_VERSION, (string)$latest['min_php'], '<')) {
        $b[] = 'This update needs PHP ' . $latest['min_php'] . '+ (server has ' . PHP_VERSION . ').';
    }
    if (!class_exists('ZipArchive')) {
        $b[] = 'PHP zip extension is missing.';
    }
    if (!function_exists('curl_init')) {
        $b[] = 'PHP curl extension is missing.';
    }
    foreach (['', 'includes', 'templates', 'public', 'public/assets', 'public/seller', 'storage'] as $d) {
        if (!is_writable(ASHWA_ROOT . ($d === '' ? '' : '/' . $d))) {
            $b[] = 'Folder is not writable: ' . ($d === '' ? 'Ashwa root' : $d);
        }
    }
    return $b;
}

function ashwa_update_step_start(): array
{
    if ($s = ashwa_update_state()) {
        $stale = (time() - (int)@filemtime(ashwa_update_state_file())) > ASHWA_MAINTENANCE_MAX_AGE;
        if (!empty($s['swapped']) && !$stale) {
            throw new RuntimeException('Another update is still finishing. Refresh in a minute.');
        }
        ashwa_update_abort('Interrupted update cleaned up before a new attempt.');
    }
    $check = ashwa_update_check(true);
    $latest = $check['latest'] ?? null;
    if (!$check['ok']) {
        throw new RuntimeException($check['error'] ?: 'Could not reach the update server.');
    }
    if (!$latest || !version_compare($latest['version'], ASHWA_VERSION, '>')) {
        throw new RuntimeException('You already have the latest version.');
    }
    if ($blockers = ashwa_update_blockers($latest)) {
        throw new RuntimeException(implode(' ', $blockers));
    }
    $state = [
        'id' => date('Ymd-His') . '-' . bin2hex(random_bytes(3)),
        'from' => ASHWA_VERSION, 'to' => $latest['version'], 'sha256' => $latest['sha256'],
        'signature' => $latest['signature'], 'size' => $latest['size'],
        'url' => $latest['download_url'], 'changelog' => $latest['changelog'], 'started' => time(), 'step' => 'start',
    ];
    ashwa_update_state_save($state);
    return ['from' => $state['from'], 'to' => $state['to']];
}

function ashwa_update_require_state(string $prev): array
{
    $s = ashwa_update_state();
    if (!$s || ($s['step'] ?? '') !== $prev) {
        throw new RuntimeException('Update was interrupted. Start it again from Tools.');
    }
    return $s;
}

function ashwa_update_step_download(): array
{
    $s = ashwa_update_require_state('start');
    $zip = ashwa_update_dir() . '/ashwa-' . $s['to'] . '.zip';
    $res = ashwa_http_get((string)$s['url'], 180, $zip);
    if ($res['status'] !== 200 || !is_file($zip) || filesize($zip) < 100) {
        @unlink($zip);
        throw new RuntimeException('Download failed' . ($res['error'] !== '' ? ': ' . $res['error'] : ' (HTTP ' . $res['status'] . ').'));
    }
    $s['zip'] = $zip;
    $s['step'] = 'download';
    ashwa_update_state_save($s);
    return ['bytes' => filesize($zip)];
}

function ashwa_update_step_verify(): array
{
    $s = ashwa_update_require_state('download');
    if (!ashwa_package_verified('release', 'ashwa', ['version' => $s['to']] + $s) || filesize($s['zip']) !== (int)$s['size']) {
        throw new RuntimeException('Release signature or size mismatch.');
    }
    $hash = hash_file('sha256', $s['zip']);
    if (!hash_equals((string)$s['sha256'], (string)$hash)) {
        throw new RuntimeException('Checksum mismatch — the download is damaged or was changed. Nothing was installed.');
    }
    $z = new ZipArchive();
    if ($z->open($s['zip']) !== true) {
        throw new RuntimeException('The update file is not a valid zip.');
    }
    if (!ashwa_archive_ok($z, 8000, 256 << 20, 32 << 20)) {
        $z->close();
        throw new RuntimeException('Unsafe or oversized core archive.');
    }
    // Releases may be zipped with a single top folder (ashwa/…) or flat.
    $prefix = '';
    if ($z->locateName('includes/bootstrap.php') === false) {
        $first = explode('/', (string)$z->getNameIndex(0))[0];
        if ($first !== '' && $z->locateName($first . '/includes/bootstrap.php') !== false) {
            $prefix = $first . '/';
        } else {
            $z->close();
            throw new RuntimeException('This zip is not an Ashwa release (includes/bootstrap.php missing).');
        }
    }
    $boot = (string)$z->getFromName($prefix . 'includes/bootstrap.php');
    for ($i = 0; $i < $z->numFiles; $i++) {
        $n = (string)$z->getNameIndex($i);
        if (str_contains($n, '..') || str_starts_with($n, '/')) {
            $z->close();
            throw new RuntimeException('Unsafe path inside the zip.');
        }
    }
    $z->close();
    if (!preg_match("/define\\('ASHWA_VERSION',\\s*'" . preg_quote((string)$s['to'], '/') . "'\\)/", $boot)) {
        throw new RuntimeException('Zip version does not match ' . $s['to'] . '.');
    }
    $s['prefix'] = $prefix;
    $s['step'] = 'verify';
    ashwa_update_state_save($s);
    return ['sha256' => $hash];
}

function ashwa_update_step_backup(): array
{
    $s = ashwa_update_require_state('verify');
    $file = ashwa_backup_dir() . '/ashwa-' . $s['from'] . '-' . date('Ymd-His') . '.zip';
    $z = new ZipArchive();
    if ($z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create the backup in storage/backups.');
    }
    foreach (ashwa_update_code_paths(ASHWA_ROOT) as $rel) {
        ashwa_zip_add_path($z, ASHWA_ROOT, $rel);
    }
    $z->close();
    $all = glob(ashwa_backup_dir() . '/ashwa-*.zip') ?: [];
    usort($all, static fn($a, $b) => filemtime($b) <=> filemtime($a));
    foreach (array_slice($all, ASHWA_UPDATE_KEEP_BACKUPS) as $old) {
        @unlink($old);
    }
    $s['backup'] = $file;
    $s['step'] = 'backup';
    ashwa_update_state_save($s);
    return ['backup' => basename($file), 'bytes' => filesize($file)];
}

/** Extract to staging, then swap code paths in. Old copies go to a rollback folder. */
function ashwa_update_step_extract(): array
{
    $s = ashwa_update_require_state('backup');
    ashwa_maintenance_on((string)$s['to']);
    $staging = ashwa_update_dir('staging-' . $s['id']);
    $trash = ashwa_update_dir('rollback-' . $s['id']);
    $z = new ZipArchive();
    if ($z->open($s['zip']) !== true || !$z->extractTo($staging)) {
        ashwa_maintenance_off();
        throw new RuntimeException('Could not unpack the update.');
    }
    $z->close();
    $src = rtrim($staging . '/' . rtrim((string)$s['prefix'], '/'), '/');
    $s['staging'] = $staging;
    $s['trash'] = $trash;
    $s['swapped'] = [];
    $s['step'] = 'extract';
    ashwa_update_state_save($s);
    try {
        foreach (ashwa_update_code_paths($src) as $rel) {
            if (ashwa_update_skip_merchant_package($rel)) {
                continue;
            }
            $new = $src . '/' . $rel;
            $cur = ASHWA_ROOT . '/' . $rel;
            $had = file_exists($cur);
            if ($had) {
                @mkdir(dirname($trash . '/' . $rel), 0775, true);
                if (!@rename($cur, $trash . '/' . $rel)) {
                    throw new RuntimeException('Could not move ' . $rel . ' (check folder permissions).');
                }
            }
            $s['swapped'][] = ['rel' => $rel, 'had' => $had];
            ashwa_update_state_save($s);
            @mkdir(dirname($cur), 0775, true);
            if (!@rename($new, $cur)) {
                throw new RuntimeException('Could not place ' . $rel . ' (check folder permissions).');
            }
        }
        // Default server rules arrive only where the site has none; an existing file is the owner's.
        foreach (ashwa_update_seed_files() as $rel) {
            if (is_file($src . '/' . $rel) && !file_exists(ASHWA_ROOT . '/' . $rel)) {
                $s['swapped'][] = ['rel' => $rel, 'had' => false];
                ashwa_update_state_save($s);
                if (!@rename($src . '/' . $rel, ASHWA_ROOT . '/' . $rel)) {
                    throw new RuntimeException('Could not place ' . $rel . ' (check folder permissions).');
                }
            }
        }
    } catch (Throwable $e) {
        ashwa_update_rollback($s, $e->getMessage());
        throw $e;
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    return ['files' => count($s['swapped'])];
}

/** Runs on the freshly installed code (separate request). */
function ashwa_update_step_migrate(): array
{
    $s = ashwa_update_require_state('extract');
    @touch(ashwa_update_state_file()); // tells the self-healing path this update is being driven right now
    try {
        ashwa_ensure_schema();
        $s['migrations'] = ashwa_run_migrations();
    } catch (Throwable $e) {
        ashwa_update_rollback($s, 'Database update failed: ' . $e->getMessage());
        throw new RuntimeException('Database update failed: ' . $e->getMessage() . ' — previous version restored.');
    }
    $s['step'] = 'migrate';
    ashwa_update_state_save($s);
    return ['applied' => $s['migrations'], 'schema' => ashwa_schema_version()];
}

function ashwa_update_step_finish(): array
{
    $s = ashwa_update_require_state('migrate');
    ashwa_maintenance_off();
    ashwa_update_log($s, 'success');
    ashwa_rrmdir((string)$s['staging']);
    ashwa_rrmdir((string)$s['trash']);
    @unlink((string)$s['zip']);
    ashwa_update_state_clear();
    ashwa_option_set('code_version', ASHWA_VERSION);
    ashwa_option_set('update_check', ['checked_at' => 0, 'ok' => true, 'latest' => null, 'error' => null], false);
    return ['version' => ASHWA_VERSION, 'from' => $s['from']];
}

/** Put every swapped path back as it was, end maintenance, log the failure. */
function ashwa_update_rollback(array $s, string $reason): void
{
    foreach (array_reverse($s['swapped'] ?? []) as $item) {
        $rel = (string)$item['rel'];
        $cur = ASHWA_ROOT . '/' . $rel;
        $old = $s['trash'] . '/' . $rel;
        if (file_exists($old) || !$item['had']) {
            ashwa_rrmdir($cur);
        }
        if ($item['had'] && file_exists($old)) {
            @rename($old, $cur);
        }
    }
    if (function_exists('opcache_reset')) {
        @opcache_reset();
    }
    ashwa_maintenance_off();
    ashwa_update_log($s, 'rolled_back', $reason);
    if (!empty($s['staging'])) {
        ashwa_rrmdir((string)$s['staging']);
    }
    if (!empty($s['trash'])) {
        ashwa_rrmdir((string)$s['trash']);
    }
    @unlink((string)($s['zip'] ?? ''));
    ashwa_update_state_clear();
}

/** Failure before any file was touched: just clean up and log. */
function ashwa_update_abort(string $reason): void
{
    $s = ashwa_update_state();
    if ($s && !empty($s['swapped'])) {
        ashwa_update_rollback($s, $reason);
        return;
    }
    ashwa_maintenance_off();
    if ($s) {
        ashwa_update_log($s, 'failed', $reason);
        @unlink((string)($s['zip'] ?? ''));
        if (!empty($s['staging'])) {
            ashwa_rrmdir((string)$s['staging']);
        }
    }
    ashwa_update_state_clear();
}

/**
 * Self-healing: the new code is already in place but nobody finished the update (seller closed the tab,
 * their login was dropped by the new code, a request timed out). Any request after a short grace period
 * runs the migrate + finish steps, so the shop never stays on the maintenance page waiting for a person.
 */
function ashwa_update_autofinish(): void
{
    $s = ashwa_update_state();
    if (!$s || !in_array((string)($s['step'] ?? ''), ['extract', 'migrate'], true)) {
        return;
    }
    if ((string)($s['to'] ?? '') !== ASHWA_VERSION) {
        return; // the new files are not what is running; leave it to Tools / the stale cleanup
    }
    if (time() - (int)@filemtime(ashwa_update_state_file()) < 45) {
        return; // the Tools page or the fleet runner is still driving this update
    }
    $lock = @fopen(ashwa_update_dir() . '/autofinish.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        return;
    }
    try {
        @set_time_limit(300);
        ignore_user_abort(true);
        if ((string)(ashwa_update_state()['step'] ?? '') === 'extract') {
            ashwa_update_step_migrate(); // rolls back to the previous version itself on failure
        }
        if ((string)(ashwa_update_state()['step'] ?? '') === 'migrate') {
            ashwa_update_step_finish();
            if (function_exists('ashwa_fleet_heartbeat')) {
                ashwa_fleet_heartbeat(true, 'ok');
            }
        }
    } catch (Throwable $e) {
        error_log('[ashwa update autofinish] ' . $e->getMessage());
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Code uploaded by hand (FTP): bring the database up to date on the first request after. */
function ashwa_maybe_migrate_after_manual_upload(): void
{
    try {
        if (((string)ashwa_option('code_version', '') === ASHWA_VERSION && ashwa_schema_version() >= 11) || ashwa_update_state()) {
            return;
        }
        ashwa_run_migrations();
        ashwa_option_set('code_version', ASHWA_VERSION);
    } catch (Throwable $e) {
        error_log('[ashwa migrate] ' . $e->getMessage());
    }
}
