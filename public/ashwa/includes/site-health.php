<?php
declare(strict_types=1);

/** Seller → Tools: server checks (like WordPress Site Health). Status: good | recommended | critical. */

function ashwa_ini_bytes(string $v): int
{
    $v = trim($v);
    if ($v === '' || $v === '-1') {
        return -1;
    }
    $n = (int)$v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 ** 3,
        'm' => $n * 1024 ** 2,
        'k' => $n * 1024,
        default => $n,
    };
}

function ashwa_fmt_bytes(float $n): string
{
    if ($n < 0) {
        return 'Unlimited';
    }
    foreach (['GB' => 1024 ** 3, 'MB' => 1024 ** 2, 'KB' => 1024] as $u => $s) {
        if ($n >= $s) {
            return rtrim(rtrim(number_format($n / $s, 1), '0'), '.') . ' ' . $u;
        }
    }
    return (int)$n . ' B';
}

function ashwa_site_is_local(): bool
{
    $host = strtolower(explode(':', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'))[0]);
    return in_array($host, ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.local') || str_ends_with($host, '.test');
}

/**
 * @return array{score:int, counts:array{good:int,recommended:int,critical:int}, checks:list<array{id:string,group:string,label:string,status:string,value:string,hint:string}>, info:array<string,array<string,string>>}
 */
function ashwa_site_health(): array
{
    $checks = [];
    $add = static function (string $id, string $group, string $label, string $status, string $value, string $hint = '') use (&$checks): void {
        $checks[] = compact('id', 'group', 'label', 'status', 'value', 'hint');
    };

    // PHP
    $php = PHP_VERSION;
    $add('php', 'Server', 'PHP version', version_compare($php, '8.2', '>=') ? 'good' : (version_compare($php, '8.1', '>=') ? 'recommended' : 'critical'), $php,
        version_compare($php, '8.2', '>=') ? '' : 'Ask your host to switch to PHP 8.2 or newer — faster and still receiving security fixes.');

    $required = ['pdo_mysql' => 'Database', 'curl' => 'Updates and shipping', 'zip' => 'One-click updates', 'openssl' => 'Secure connections', 'mbstring' => 'Hindi & other scripts', 'json' => 'Settings', 'fileinfo' => 'Upload type checks'];
    $optional = ['gd' => 'Image resizing', 'intl' => 'Number & date formats'];
    $missing = array_keys(array_filter($required, static fn($_, $ext) => !extension_loaded($ext), ARRAY_FILTER_USE_BOTH));
    $missingOpt = array_keys(array_filter($optional, static fn($_, $ext) => !extension_loaded($ext), ARRAY_FILTER_USE_BOTH));
    $add('ext', 'Server', 'PHP extensions', $missing ? 'critical' : ($missingOpt ? 'recommended' : 'good'),
        $missing ? 'Missing: ' . implode(', ', $missing) : ($missingOpt ? 'Optional missing: ' . implode(', ', $missingOpt) : 'All required extensions loaded'),
        $missing ? 'Enable these in your hosting PHP settings (cPanel → Select PHP version → Extensions).' : '');

    $upload = ashwa_ini_bytes((string)ini_get('upload_max_filesize'));
    $post = ashwa_ini_bytes((string)ini_get('post_max_size'));
    $add('upload', 'Server', 'Max upload size', $upload < 0 || $upload >= 8 * 1024 ** 2 ? 'good' : ($upload >= 2 * 1024 ** 2 ? 'recommended' : 'critical'), (string)ini_get('upload_max_filesize'),
        $upload >= 0 && $upload < 8 * 1024 ** 2 ? 'Product photos from phones are often 4–8 MB. Set upload_max_filesize to 16M.' : '');
    $add('post', 'Server', 'Max POST size', $post <= 0 || ($post >= $upload && $post >= 8 * 1024 ** 2) ? 'good' : 'recommended', (string)ini_get('post_max_size'),
        $post > 0 && $post < $upload ? 'post_max_size should be at least upload_max_filesize.' : '');
    $exec = (int)ini_get('max_execution_time');
    $add('exec', 'Server', 'Max execution time', $exec === 0 || $exec >= 60 ? 'good' : ($exec >= 30 ? 'recommended' : 'critical'), $exec === 0 ? 'Unlimited' : $exec . ' s',
        $exec !== 0 && $exec < 60 ? 'Updates and big imports need time — 60 s or more is safer.' : '');
    $mem = ashwa_ini_bytes((string)ini_get('memory_limit'));
    $add('memory', 'Server', 'Memory limit', $mem < 0 || $mem >= 256 * 1024 ** 2 ? 'good' : ($mem >= 128 * 1024 ** 2 ? 'recommended' : 'critical'), (string)ini_get('memory_limit'),
        $mem >= 0 && $mem < 256 * 1024 ** 2 ? 'Invoices and reports run smoother with 256M.' : '');

    // Database
    $dbv = '';
    try {
        $dbv = (string)(ashwa_fetch('SELECT VERSION() v')['v'] ?? '');
    } catch (Throwable) {
    }
    $isMaria = stripos($dbv, 'mariadb') !== false;
    $num = preg_replace('/[^0-9.].*$/', '', $dbv) ?: '0';
    $dbOk = $isMaria ? version_compare($num, '10.3', '>=') : version_compare($num, '5.7', '>=');
    $add('mysql', 'Database', $isMaria ? 'MariaDB version' : 'MySQL version', $dbv === '' ? 'critical' : ($dbOk ? 'good' : 'recommended'), $dbv ?: 'Not connected',
        $dbv === '' ? 'Database is not reachable.' : ($dbOk ? '' : 'Ask your host for MySQL 8 or MariaDB 10.6+.'));
    $add('schema', 'Database', 'Database schema', 'good', 'Migration #' . ashwa_schema_version());

    // Disk & folders
    $free = @disk_free_space(ASHWA_ROOT);
    $add('disk', 'Storage', 'Free disk space', $free === false ? 'recommended' : ($free >= 1024 ** 3 ? 'good' : ($free >= 200 * 1024 ** 2 ? 'recommended' : 'critical')),
        $free === false ? 'Unknown' : ashwa_fmt_bytes((float)$free), $free !== false && $free < 1024 ** 3 ? 'Backups and photos need space — keep at least 1 GB free.' : '');
    $dirs = ['public/uploads' => 'Photos', 'storage' => 'Backups & logs', 'includes' => 'Updates', 'templates' => 'Updates', 'public/assets' => 'Updates', 'public/seller' => 'Updates'];
    $notW = [];
    foreach ($dirs as $d => $why) {
        if (!is_writable(ASHWA_ROOT . '/' . $d)) {
            $notW[] = $d;
        }
    }
    $add('writable', 'Storage', 'Writable folders', $notW ? (in_array('public/uploads', $notW, true) || in_array('storage', $notW, true) ? 'critical' : 'recommended') : 'good',
        $notW ? 'Not writable: ' . implode(', ', $notW) : implode(', ', array_keys($dirs)),
        $notW ? 'Set these folders to 755 (owner = the PHP user) in your file manager.' : '');
    $sess = (string)(session_save_path() ?: sys_get_temp_dir());
    $add('session', 'Storage', 'PHP sessions', is_writable($sess) ? 'good' : 'critical', is_writable($sess) ? 'Writable' : 'Not writable', is_writable($sess) ? '' : 'Logins will not stick until the session folder is writable.');

    // Security
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (int)($_SERVER['SERVER_PORT'] ?? 0) === 443
        || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $local = ashwa_site_is_local();
    $add('https', 'Security', 'HTTPS / SSL', $https ? 'good' : ($local ? 'good' : 'critical'), $https ? 'Secure (https)' : ($local ? 'Local site — not needed' : 'Not secure (http)'),
        !$https && !$local ? 'Turn on the free SSL in your hosting panel. Browsers warn shoppers on http checkout pages.' : '');
    $display = filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN);
    $add('errors', 'Security', 'Error display', $display && !$local ? 'recommended' : 'good', $display ? 'On' : 'Off', $display && !$local ? 'Turn display_errors off on a live store so errors never show to shoppers.' : '');

    // Mail & background tasks
    $smtp = array_merge(ashwa_defaults_smtp(), (array)ashwa_option('smtp', []));
    $smtpOn = !empty($smtp['enabled']) && !empty($smtp['host']);
    $from = function_exists('ashwa_mail_from_address') ? ashwa_mail_from_address($smtp) : (string)($smtp['from_email'] ?? '');
    $mailErr = function_exists('ashwa_mail_last_error') ? ashwa_mail_last_error() : null;
    $mailStatus = $mailErr ? 'critical' : ($smtpOn ? 'good' : (function_exists('mail') ? 'recommended' : 'critical'));
    $mailDetail = $mailErr
        ? ('Last fail: ' . ($mailErr['msg'] ?? 'unknown'))
        : ($smtpOn ? 'SMTP · ' . $smtp['host'] . ' · From ' . $from : (function_exists('mail') ? 'PHP mail() · From ' . $from : 'Not available'));
    $mailFix = $mailErr
        ? 'Settings → Email: set From to a mailbox on your domain, or save SMTP host + mailbox login. Use Send test email.'
        : ($smtpOn ? '' : 'Add SMTP host + mailbox login in Settings → Email for better inbox delivery. From must be a real mailbox on your domain.');
    $add('mail', 'Mail & tasks', 'Order & OTP emails', $mailStatus, $mailDetail, $mailFix);
    $check = ashwa_option('update_check');
    $checkedAt = is_array($check) ? (int)($check['checked_at'] ?? 0) : 0;
    $add('cron', 'Mail & tasks', 'Scheduled tasks', 'good', 'Run on visits — no cron job needed',
        'Update checks run when the seller panel opens (every 12 h)' . ($checkedAt ? ' · last ' . ashwa_ist($checkedAt, 'd M, h:i A') . ' IST' : '') . '.');

    // Ashwa
    $upd = ashwa_update_available();
    $add('version', 'Ashwa', 'Ashwa version', $upd ? 'recommended' : 'good', ASHWA_VERSION, $upd ? 'Version ' . $upd['version'] . ' is available — update from this page.' : '');

    $counts = ['good' => 0, 'recommended' => 0, 'critical' => 0];
    foreach ($checks as $c) {
        $counts[$c['status']]++;
    }
    $score = (int)round(100 * ($counts['good'] + 0.5 * $counts['recommended']) / max(1, count($checks)));

    $info = [
        'Ashwa' => [
            'Version' => ASHWA_VERSION,
            'Database schema' => '#' . ashwa_schema_version(),
            'Site URL' => ashwa_base_url(),
            'Install folder' => ASHWA_ROOT,
            'Update server' => ASHWA_UPDATE_URL,
            'Environment' => defined('ASHWA_ENV') ? (string)ASHWA_ENV : 'production',
        ],
        'Server' => [
            'PHP' => PHP_VERSION . ' (' . PHP_SAPI . ')',
            'Web server' => (string)($_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'),
            'OS' => PHP_OS_FAMILY . ' ' . php_uname('r'),
            'upload_max_filesize' => (string)ini_get('upload_max_filesize'),
            'post_max_size' => (string)ini_get('post_max_size'),
            'max_execution_time' => (string)ini_get('max_execution_time'),
            'memory_limit' => (string)ini_get('memory_limit'),
            'Extensions' => implode(', ', array_map('strtolower', get_loaded_extensions())),
        ],
        'Database' => [
            'Server' => $dbv ?: '—',
            'Table prefix' => defined('ASHWA_TABLE_PREFIX') ? ASHWA_TABLE_PREFIX : '—',
        ],
        'Storage' => [
            'Free disk' => $free === false ? 'Unknown' : ashwa_fmt_bytes((float)$free),
            'Backups kept' => (string)count(glob(ASHWA_ROOT . '/storage/backups/ashwa-*.zip') ?: []) . ' of ' . ASHWA_UPDATE_KEEP_BACKUPS,
        ],
    ];

    return ['score' => $score, 'counts' => $counts, 'checks' => $checks, 'info' => $info];
}
