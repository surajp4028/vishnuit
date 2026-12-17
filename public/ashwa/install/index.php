<?php
declare(strict_types=1);

/**
 * Ashwa installer — WordPress-like steps with modern UI.
 * Steps: welcome → requirements → database → site → done
 */

require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/security.php';

define('ASHWA_ROOT', dirname(__DIR__));
define('ASHWA_VERSION', preg_match("/define\\('ASHWA_VERSION',\\s*'([^']+)'\\)/", (string)@file_get_contents(ASHWA_ROOT . '/includes/bootstrap.php'), $m) ? $m[1] : '0.0.0');
// Apache with the install folder's .htaccess serves the store at /ashwa rather than /ashwa/public.
$viaRewrite = PHP_SAPI !== 'cli-server' && is_file(ASHWA_ROOT . '/.htaccess');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_name('ashwa_install');
    session_start();
}

$configPath = ASHWA_ROOT . '/config/ashwa-config.php';
$alreadyInstalled = is_file($configPath);
if ($alreadyInstalled) {
    $assetBase = $viaRewrite ? '../assets' : '../public/assets';
    $storeHref = $viaRewrite ? '../' : '../public/';
    $sellerHref = $viaRewrite ? '../seller/login.php' : '../public/seller/login.php';
    $markV = @filemtime(ASHWA_ROOT . '/public/assets/img/ashwa-mark.png') ?: time();
    header('Content-Type: text/html; charset=utf-8');
    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Ashwa already installed</title>
  <link rel="icon" href="<?= htmlspecialchars($assetBase, ENT_QUOTES) ?>/img/ashwa-mark.png?v=<?= (int)$markV ?>" type="image/png">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars($assetBase, ENT_QUOTES) ?>/img/apple-touch-icon.png?v=<?= (int)$markV ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES) ?>/css/vishnuit-tw.css">
  <link rel="stylesheet" href="<?= htmlspecialchars($assetBase, ENT_QUOTES) ?>/css/ashwa-extras.css">
</head>
<body class="min-h-dvh bg-background text-foreground antialiased">
  <header class="mx-auto flex w-full max-w-lg items-center justify-between gap-3 px-4 pt-6">
    <div class="flex items-center gap-2.5">
      <img src="<?= htmlspecialchars($assetBase, ENT_QUOTES) ?>/img/ashwa-mark.png?v=<?= (int)$markV ?>" alt="" class="size-9 rounded-[10px]">
      <span class="font-display text-[17px] font-extrabold tracking-tight">Ashwa</span>
    </div>
    <span class="text-xs font-medium text-muted">Installer · v<?= htmlspecialchars(ASHWA_VERSION, ENT_QUOTES) ?></span>
  </header>
  <section class="relative isolate px-4 pb-16 pt-10 md:pt-14">
    <div class="pointer-events-none absolute -top-40 left-1/2 -z-10 h-[520px] w-[900px] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(59,130,246,0.14),transparent)] blur-2xl"></div>
    <div class="mx-auto w-full max-w-lg">
      <p class="text-[11px] font-semibold tracking-[0.22em] text-muted uppercase">Already set up</p>
      <h1 class="mt-2 font-display text-[2rem] font-extrabold tracking-tight sm:text-[2.35rem]">Ashwa is already installed</h1>
      <p class="mt-3 text-[15px] leading-relaxed text-muted">Setup is locked. The hosting administrator must move the existing configuration before starting a fresh installation.</p>
      <div class="mt-6 flex flex-wrap gap-3">
        <a href="<?= htmlspecialchars($storeHref, ENT_QUOTES) ?>" class="inline-flex items-center justify-center rounded-pill bg-foreground px-5 py-2.5 text-sm font-semibold text-background transition hover:opacity-90">Open storefront</a>
        <a href="<?= htmlspecialchars($sellerHref, ENT_QUOTES) ?>" class="inline-flex items-center justify-center rounded-pill border border-border bg-white px-5 py-2.5 text-sm font-semibold transition hover:bg-foreground/[.03]">Seller login</a>

      </div>
    </div>
  </section>
</body>
</html>
    <?php
    exit;
}

$step = $_SESSION['install_step'] ?? 'welcome';
$error = null;
$okMsg = null;

/** Create missing directories with scoped permissions. */
function install_prepare_dirs(): array
{
    $notes = [];
    $dirs = [
        'config' => ASHWA_ROOT . '/config',
        'storage' => ASHWA_ROOT . '/storage',
        'public/uploads' => ASHWA_ROOT . '/public/uploads',
    ];
    foreach ($dirs as $label => $dir) {
        if (!is_dir($dir) && !mkdir($dir, $label === 'public/uploads' ? 0755 : 0700, true)) {
            $notes[] = "Could not create {$label}/";
        }
    }
    $deny = ASHWA_ROOT . '/public/uploads/.htaccess';
    if (is_dir(ASHWA_ROOT . '/public/uploads') && !is_file($deny)) {
        @file_put_contents($deny, "php_flag engine off\n<FilesMatch \\.(?i:php\\d?|phtml|phar)$>\n  Require all denied\n</FilesMatch>\n");
        @chmod($deny, 0644);
    }
    @file_put_contents(ASHWA_ROOT . '/public/uploads/.gitkeep', '');
    return $notes;
}

function install_req_checks(): array
{
    $notes = install_prepare_dirs();
    $checks = [];
    $checks[] = ['label' => 'PHP 8.1+', 'ok' => version_compare(PHP_VERSION, '8.1.0', '>='), 'detail' => 'Running ' . PHP_VERSION];
    $checks[] = ['label' => 'PDO MySQL', 'ok' => extension_loaded('pdo_mysql'), 'detail' => extension_loaded('pdo_mysql') ? 'Ready' : 'Enable pdo_mysql'];
    $checks[] = ['label' => 'OpenSSL', 'ok' => extension_loaded('openssl'), 'detail' => extension_loaded('openssl') ? 'Ready' : 'Needed for secret encryption'];
    $checks[] = ['label' => 'MBString', 'ok' => extension_loaded('mbstring'), 'detail' => extension_loaded('mbstring') ? 'Ready' : 'Enable mbstring'];
    $checks[] = ['label' => 'Fileinfo', 'ok' => extension_loaded('fileinfo'), 'detail' => extension_loaded('fileinfo') ? 'Ready' : 'Needed for upload validation'];
    $writableConfig = is_dir(ASHWA_ROOT . '/config') && is_writable(ASHWA_ROOT . '/config');
    $writableUploads = is_dir(ASHWA_ROOT . '/public/uploads') && is_writable(ASHWA_ROOT . '/public/uploads');
    $checks[] = ['label' => 'config/ writable', 'ok' => $writableConfig, 'detail' => $writableConfig ? 'Can write ashwa-config.php' : 'Make config/ writable for the PHP service account'];
    $uploadDetail = $writableUploads
        ? 'Media uploads ready — opened automatically for the web server'
        : 'Make public/uploads writable for the PHP service account';
    if ($notes) {
        $uploadDetail .= ' · ' . implode(' ', $notes);
    }
    $checks[] = ['label' => 'public/uploads/ writable', 'ok' => $writableUploads, 'detail' => $uploadDetail];
    return $checks;
}

function install_all_ok(array $checks): bool
{
    foreach ($checks as $c) {
        if (!$c['ok']) {
            return false;
        }
    }
    return true;
}

function install_pdo(array $db, ?string $dbname = null): PDO
{
    if (!empty($db['socket'])) {
        $dsn = 'mysql:unix_socket=' . $db['socket'] . ';charset=utf8mb4';
    } else {
        $dsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $db['host'], $db['port']);
    }
    if ($dbname) {
        $dsn .= ';dbname=' . $dbname;
    }
    return new PDO($dsn, $db['user'], $db['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
}

/**
 * Try the usual local MySQL setups (XAMPP, MAMP, Homebrew, Linux packages, Laragon/WAMP) with the
 * default root logins. Returns the first one that connects and may create a database, or null.
 * Only runs on the installer's database step of a store that is not installed yet.
 */
function install_detect_db(): ?array
{
    $sockets = array_values(array_filter([
        '/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock',
        '/Applications/MAMP/tmp/mysql/mysql.sock',
        '/opt/lampp/var/mysql/mysql.sock',
        '/tmp/mysql.sock',
        '/var/run/mysqld/mysqld.sock',
        '/run/mysqld/mysqld.sock',
        '/var/lib/mysql/mysql.sock',
        (string)ini_get('pdo_mysql.default_socket'),
    ], static fn(string $p): bool => $p !== '' && @file_exists($p)));
    $targets = [];
    foreach (array_unique($sockets) as $sock) {
        $targets[] = ['host' => '127.0.0.1', 'port' => '3306', 'socket' => $sock];
    }
    foreach (['3306', '3307', '8889'] as $port) {
        $targets[] = ['host' => '127.0.0.1', 'port' => $port, 'socket' => ''];
    }
    $logins = [['root', ''], ['root', 'root']];
    $started = microtime(true);
    foreach ($targets as $t) {
        foreach ($logins as [$user, $pass]) {
            if (microtime(true) - $started > 8) {
                return null; // never keep the page waiting
            }
            $db = $t + ['name' => 'ashwa', 'user' => $user, 'pass' => $pass];
            try {
                $pdo = install_pdo($db);
                $pdo->query('SELECT 1');
                // Never install on top of another store: pick the first name without Ashwa tables.
                try {
                    $grants = implode("\n", $pdo->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN));
                    $canCreate = (bool)preg_match('/GRANT (ALL PRIVILEGES|.*CREATE.*) ON \*\.\*/i', $grants);
                } catch (Throwable) {
                    $canCreate = true; // grants unreadable (e.g. --skip-grant-tables); "Use this" checks CREATE for real
                }
                $exists = false;
                $picked = null;
                foreach (['ashwa', 'ashwa_2', 'ashwa_3', 'ashwa_4', 'ashwa_5'] as $name) {
                    $has = (bool)$pdo->query('SHOW DATABASES LIKE ' . $pdo->quote($name))->fetchColumn();
                    if ($has) {
                        $used = (bool)$pdo->query('SHOW TABLES FROM `' . $name . "` LIKE 'ashwa\\_options'")->fetchColumn();
                        if ($used) {
                            continue;
                        }
                        $picked = $name;
                        $exists = true;
                        break;
                    }
                    if ($canCreate) {
                        $picked = $name;
                        break;
                    }
                }
                if ($picked === null) {
                    continue;
                }
                $db['name'] = $picked;
                $db['server'] = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
                $db['exists'] = $exists;
                return $db;
            } catch (Throwable) {
                // try the next one
            }
        }
    }
    return null;
}

function install_write_config(array $db, string $prefix, string $siteUrl, string $authKey): bool
{
    $php = "<?php\n";
    $php .= "/**\n * Ashwa configuration — keep outside web root or protect this file.\n * Generated by installer. Do not commit secrets.\n */\n";
    $php .= "declare(strict_types=1);\n\n";
    $php .= "define('ASHWA_DB_HOST', " . var_export($db['host'], true) . ");\n";
    $php .= "define('ASHWA_DB_PORT', " . var_export($db['port'], true) . ");\n";
    $php .= "define('ASHWA_DB_NAME', " . var_export($db['name'], true) . ");\n";
    $php .= "define('ASHWA_DB_USER', " . var_export($db['user'], true) . ");\n";
    $php .= "define('ASHWA_DB_PASSWORD', " . var_export($db['pass'], true) . ");\n";
    $php .= "define('ASHWA_DB_SOCKET', " . var_export($db['socket'] ?? '', true) . ");\n";
    $php .= "define('ASHWA_TABLE_PREFIX', " . var_export($prefix, true) . ");\n";
    $php .= "define('ASHWA_SITE_URL', " . var_export($siteUrl, true) . ");\n";
    $php .= "define('ASHWA_UPDATE_URL', 'https://vishnuit.co.in/api/ashwa/releases/latest');\n";
    $php .= "define('ASHWA_FLEET_URL', 'https://vishnuit.co.in/api/ashwa/fleet/heartbeat');\n";
    $php .= "define('ASHWA_AUTH_KEY', " . var_export($authKey, true) . ");\n";
    $php .= "define('ASHWA_INSTALLED_AT', " . var_export(date('c'), true) . ");\n";
    // Dev OTP UI stays off in shipped installs; enable only on loopback with ASHWA_SHOW_DEV_OTP true.
    $php .= "define('ASHWA_SHOW_DEV_OTP', false);\n";
    $php .= "define('ASHWA_ENV', 'production');\n";
    $target = ASHWA_ROOT . '/config/ashwa-config.php';
    $tmp = tempnam(dirname($target), 'setup-');
    if ($tmp === false) return false;
    try {
        return chmod($tmp, 0600) && file_put_contents($tmp, $php) === strlen($php)
            && link($tmp, $target);
    } finally {
        unlink($tmp);
    }
}

function install_run_schema(PDO $pdo, string $prefix): void
{
    $sql = file_get_contents(ASHWA_ROOT . '/schema/install.sql');
    if ($sql === false) {
        throw new RuntimeException('Could not read schema/install.sql');
    }
    $sql = str_replace('{prefix}', $prefix, $sql);
    // Split on semicolons carefully enough for our schema
    $parts = array_filter(array_map('trim', preg_split('/;\s*\n/', $sql) ?: []));
    foreach ($parts as $stmt) {
        if ($stmt === '' || str_starts_with($stmt, '--')) {
            continue;
        }
        $pdo->exec($stmt);
    }
}

function install_seed(PDO $pdo, string $prefix, array $site): void
{
    $opt = $prefix . 'options';
    $users = $prefix . 'users';
    $put = static function (string $name, mixed $value) use ($pdo, $opt): void {
        $enc = json_encode($value, JSON_UNESCAPED_UNICODE);
        $stmt = $pdo->prepare("INSERT INTO `{$opt}` (option_name, option_value, autoload) VALUES (?, ?, 1)
            ON DUPLICATE KEY UPDATE option_value = VALUES(option_value)");
        $stmt->execute([$name, $enc]);
    };

    $put('store_name', $site['title']);
    $put('store_tagline', $site['tagline'] ?? '');
    $put('store_handle', $site['handle']);
    $put('store_about', '');
    $put('store_logo', null);
    $put('store_banner', null);
    $put('store_contact', [
        'phone' => '', 'whatsapp' => '', 'email' => $site['admin_email'], 'address' => '',
        'instagram' => '', 'facebook' => '', 'youtube' => '', 'pinterest' => '', 'x' => '',
    ]);
    $put('store_payments', [
        'cod' => true,
        'upi' => ['on' => false, 'vpa' => '', 'qr_path' => null],
    ]);
    $put('store_tax', [
        'gstin' => '', 'legalName' => $site['title'], 'rate' => 0, 'inclusive' => true, 'hsn' => '', 'invoicePrefix' => 'INV',
    ]);
    $put('store_pages', [
        'privacy' => ['on' => true, 'content' => "Privacy policy for {$site['title']}."],
        'terms' => ['on' => true, 'content' => "Terms for shopping at {$site['title']}."],
        'refund' => ['on' => true, 'content' => "Refund & exchange policy for {$site['title']}."],
        'shipping' => ['on' => true, 'content' => "Shipping policy for {$site['title']}."],
    ]);
    $put('store_testimonials', ['on' => false, 'items' => []]);
    $put('store_storefront', [
        'banners' => [],
        'interval' => 5,
        'bar' => ['on' => false, 'items' => []],
        'highlights' => [
            ['icon' => 'truck', 'title' => 'Fast delivery', 'sub' => 'Across India', 'on' => true],
            ['icon' => 'badge', 'title' => 'Quality checked', 'sub' => 'Before packing', 'on' => true],
            ['icon' => 'wallet', 'title' => 'Easy payments', 'sub' => 'UPI & COD', 'on' => true],
            ['icon' => 'sparkles', 'title' => 'Fresh styles', 'sub' => 'New arrivals', 'on' => true],
        ],
        'map' => ['on' => false, 'query' => '', 'zoom' => 15],
        'about' => ['images' => [], 'heading' => '', 'home' => true],
        'look' => 'sharp',
        'shipping' => ['cod' => 49, 'upi' => 0, 'freeAbove' => 999, 'minOrder' => 0, 'perItem' => false],
        'closed' => ['on' => false, 'message' => 'We are temporarily closed for orders.'],
        'pixels' => ['meta' => '', 'ga' => ''],
        'favicon' => null,
        'wa' => ['on' => true, 'number' => ''],
    ]);
    $put('google_oauth', ['enabled' => false, 'client_id' => '', 'client_secret' => '']);
    $put('smtp', [
        'enabled' => false, 'host' => '', 'port' => 587, 'user' => '', 'pass' => '',
        'from_email' => $site['admin_email'], 'from_name' => $site['title'], 'encryption' => 'tls',
    ]);
    $put('ashwa_version', ASHWA_VERSION);
    // New install: empty welcome home until they Import demo (never applied on upgrade).
    $put('ashwa_storefront_mode', 'welcome');
    $put('theme_demo_imported', 'pending');
    $put('active_theme', defined('ASHWA_DEFAULT_THEME') ? ASHWA_DEFAULT_THEME : 'roar');
    $put('default_theme_slug_migrated', '1');

    $email = strtolower(trim((string)$site['admin_email']));
    $hash = password_hash($site['admin_pass'], PASSWORD_DEFAULT);
    // Upsert seller admin: promote an existing row (e.g. prior customer) instead of dying on UNIQUE(email).
    $find = $pdo->prepare("SELECT id, role FROM `{$users}` WHERE email = ? LIMIT 1");
    $find->execute([$email]);
    $existing = $find->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        $upd = $pdo->prepare("UPDATE `{$users}` SET name = ?, password_hash = ?, role = 'admin', status = 'active' WHERE id = ?");
        $upd->execute([$site['admin_name'], $hash, (int)$existing['id']]);
    } else {
        $stmt = $pdo->prepare("INSERT INTO `{$users}` (email, name, password_hash, role, status) VALUES (?, ?, ?, 'admin', 'active')");
        $stmt->execute([$email, $site['admin_name'], $hash]);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!ashwa_csrf_verify()) {
        $error = 'Invalid security token. Refresh and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'welcome_next') {
            $_SESSION['install_step'] = 'requirements';
            $step = 'requirements';
        } elseif ($action === 'req_next') {
            if (!install_all_ok(install_req_checks())) {
                $error = 'Fix the failed requirements before continuing.';
            } else {
                $_SESSION['install_step'] = 'database';
                $step = 'database';
            }
        } elseif ($action === 'db_auto') {
            $auto = $_SESSION['install_db_auto'] ?? null;
            if (is_array($auto)) {
                $_SESSION['install_db'] = array_intersect_key($auto, array_flip(['host', 'port', 'name', 'user', 'pass', 'socket']));
                $_SESSION['install_prefix'] = 'ashwa_';
                try {
                    $pdo = install_pdo($_SESSION['install_db']);
                    $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', (string)$_SESSION['install_db']['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                    $_SESSION['install_step'] = 'site';
                    $step = 'site';
                } catch (Throwable $e) {
                    unset($_SESSION['install_db_auto']);
                    $error = 'Could not use the detected database: ' . $e->getMessage() . ' Enter the details below.';
                    $step = 'database';
                }
            } else {
                $step = 'database';
            }
        } elseif ($action === 'db_redetect') {
            unset($_SESSION['install_db_auto'], $_SESSION['install_db_probed']);
            $step = 'database';
        } elseif ($action === 'db_test' || $action === 'db_next') {
            $db = [
                'host' => trim((string)($_POST['db_host'] ?? '127.0.0.1')),
                'port' => trim((string)($_POST['db_port'] ?? '3306')),
                'name' => trim((string)($_POST['db_name'] ?? '')),
                'user' => trim((string)($_POST['db_user'] ?? '')),
                'pass' => (string)($_POST['db_pass'] ?? ''),
                'socket' => trim((string)($_POST['db_socket'] ?? '')),
            ];
            $prefix = preg_replace('/[^a-z0-9_]/i', '', (string)($_POST['db_prefix'] ?? 'ashwa_')) ?: 'ashwa_';
            if (!str_ends_with($prefix, '_')) {
                $prefix .= '_';
            }
            $_SESSION['install_db'] = $db;
            $_SESSION['install_prefix'] = $prefix;
            try {
                $pdo = install_pdo($db);
                $pdo->exec('CREATE DATABASE IF NOT EXISTS `' . str_replace('`', '``', $db['name']) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
                $pdo->exec('USE `' . str_replace('`', '``', $db['name']) . '`');
                $pdo->query('SELECT 1');
                if ($action === 'db_test') {
                    $okMsg = 'Database connection successful.';
                    $step = 'database';
                } else {
                    $_SESSION['install_step'] = 'site';
                    $step = 'site';
                }
            } catch (Throwable $e) {
                $error = 'Could not connect: ' . $e->getMessage();
                $step = 'database';
            }
        } elseif ($action === 'site_install') {
            $db = $_SESSION['install_db'] ?? null;
            $prefix = $_SESSION['install_prefix'] ?? 'ashwa_';
            if (!$db) {
                $error = 'Database details missing. Go back a step.';
                $step = 'database';
            } else {
                $site = [
                    'title' => trim((string)($_POST['site_title'] ?? '')),
                    'tagline' => trim((string)($_POST['site_tagline'] ?? '')),
                    'handle' => preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string)($_POST['site_handle'] ?? 'store')))) ?: 'store',
                    'admin_name' => trim((string)($_POST['admin_name'] ?? '')),
                    'admin_email' => trim((string)($_POST['admin_email'] ?? '')),
                    'admin_pass' => (string)($_POST['admin_pass'] ?? ''),
                ];
                if (strlen($site['title']) < 2) {
                    $error = 'Enter a store title.';
                    $step = 'site';
                } elseif (!filter_var($site['admin_email'], FILTER_VALIDATE_EMAIL)) {
                    $error = 'Enter a valid admin email.';
                    $step = 'site';
                } elseif (strlen($site['admin_pass']) < 8) {
                    $error = 'Password must be at least 8 characters.';
                    $step = 'site';
                } else {
                    $site['admin_email'] = strtolower(trim($site['admin_email']));
                    try {
                        $pdo = install_pdo($db, $db['name']);
                        install_run_schema($pdo, $prefix);
                        install_seed($pdo, $prefix, $site);

                        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
                        $scheme = $https ? 'https' : 'http';
                        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                        // Prefer public/ as the site URL when using built-in server routed to public
                        $siteUrl = $scheme . '://' . $host;
                        // If installer is under /install, public is sibling
                        if (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/install/')) {
                            $siteUrl = $scheme . '://' . $host . dirname(dirname($_SERVER['SCRIPT_NAME'] ?? '')) . ($viaRewrite ? '' : '/public');
                            $siteUrl = rtrim(str_replace('\\', '/', $siteUrl), '/');
                            // When docroot is already public, SCRIPT is /install via router — keep host only
                            if (defined('ASHWA_PUBLIC_DOCROOT') || (isset($_SERVER['ASHWA_DOCROOT']) && $_SERVER['ASHWA_DOCROOT'] === 'public')) {
                                $siteUrl = $scheme . '://' . $host;
                            }
                        }
                        // Detect PHP built-in server with -t public
                        if (PHP_SAPI === 'cli-server' && str_contains((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), 'public')) {
                            $siteUrl = $scheme . '://' . $host;
                        }

                        $authKey = bin2hex(random_bytes(32));
                        if (!install_write_config($db, $prefix, $siteUrl, $authKey)) {
                            throw new RuntimeException('Could not write config/ashwa-config.php');
                        }
                        // Also store admin email constant via options already; write companion
                        $extra = "\ndefine('ASHWA_ADMIN_EMAIL', " . var_export($site['admin_email'], true) . ");\n";
                        file_put_contents($configPath, $extra, FILE_APPEND);

                        $_SESSION['install_step'] = 'done';
                        $_SESSION['install_admin_email'] = $site['admin_email'];
                        $step = 'done';
                        unset($_SESSION['install_db'], $_SESSION['install_prefix']);
                    } catch (Throwable $e) {
                        $msg = $e->getMessage();
                        if (stripos($msg, 'Duplicate') !== false || stripos($msg, 'UNIQUE') !== false) {
                            $error = 'That admin email is already in this database. Use a different email, or we will upgrade an existing account on the next try after you refresh.';
                        } else {
                            $error = 'Install failed: ' . $msg;
                        }
                        $step = 'site';
                    }
                }
            }
        } elseif ($action === 'back') {
            $map = ['requirements' => 'welcome', 'database' => 'requirements', 'site' => 'database'];
            $step = $map[$step] ?? 'welcome';
            $_SESSION['install_step'] = $step;
        }
    }
}

$checks = install_req_checks();
$defaultSocket = is_file('/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock')
    ? '/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock'
    : '';
$dbPrefill = $_SESSION['install_db'] ?? [
    'host' => '127.0.0.1',
    'port' => $defaultSocket ? '3307' : '3306',
    'name' => 'ashwa',
    'user' => 'root',
    'pass' => '',
    'socket' => $defaultSocket,
];
$prefixPrefill = $_SESSION['install_prefix'] ?? 'ashwa_';
// Probe once per session when the database step first opens (or after "Detect again").
$dbAuto = null;
if ($step === 'database' && empty($error) && empty($_SESSION['install_db'])) {
    if (empty($_SESSION['install_db_probed'])) {
        $_SESSION['install_db_probed'] = 1;
        $_SESSION['install_db_auto'] = install_detect_db();
    }
    $dbAuto = $_SESSION['install_db_auto'] ?? null;
}
if ($step === 'database' && is_array($_SESSION['install_db_auto'] ?? null) && empty($_SESSION['install_db'])) {
    $dbAuto = $_SESSION['install_db_auto'];
    $dbPrefill = array_intersect_key($dbAuto, $dbPrefill) + $dbPrefill;
}
$steps = ['welcome' => 'Welcome', 'requirements' => 'Checks', 'database' => 'Database', 'site' => 'Site', 'done' => 'Ready'];
$order = array_keys($steps);
$idx = array_search($step, $order, true);

// Asset base: /assets when docroot is public (router), else ../public/assets when opening install/ directly
$viaPublic = (PHP_SAPI === 'cli-server' && str_contains((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), 'public'))
    || str_contains((string)($_SERVER['SCRIPT_NAME'] ?? ''), '/public/');
$assetBase = $viaPublic || (isset($_SERVER['SCRIPT_FILENAME']) && str_contains((string)$_SERVER['SCRIPT_FILENAME'], DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR) && PHP_SAPI === 'cli-server')
    ? '/assets'
    : ($viaRewrite ? '../assets' : '../public/assets');
// When routed through public/router.php, SCRIPT_FILENAME is install/index.php but DOCUMENT_ROOT is public
if (PHP_SAPI === 'cli-server' && str_ends_with(rtrim((string)($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\'), 'public')) {
    $assetBase = '/assets';
}
$publicBase = ($assetBase === '/assets') ? '' : '..';
$storeHref = ($assetBase === '/assets') ? '/' : ($viaRewrite ? '../' : '../public/');
$sellerHref = ($assetBase === '/assets') ? '/seller/login.php' : ($viaRewrite ? '../seller/login.php' : '../public/seller/login.php');

install_prepare_dirs();

?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Install Ashwa</title>
  <link rel="icon" href="<?= e($assetBase) ?>/img/ashwa-mark.png?v=<?= (int)(@filemtime(ASHWA_ROOT . '/public/assets/img/ashwa-mark.png') ?: time()) ?>" type="image/png">
  <link rel="apple-touch-icon" href="<?= e($assetBase) ?>/img/apple-touch-icon.png?v=<?= (int)(@filemtime(ASHWA_ROOT . '/public/assets/img/apple-touch-icon.png') ?: time()) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e($assetBase) ?>/css/vishnuit-tw.css">
  <link rel="stylesheet" href="<?= e($assetBase) ?>/css/ashwa-extras.css">
</head>
<body class="min-h-dvh bg-background text-foreground antialiased">
  <header class="mx-auto flex w-full max-w-lg items-center justify-between gap-3 px-4 pt-6">
    <div class="flex items-center gap-2.5">
      <img src="<?= e($assetBase) ?>/img/ashwa-mark.png" alt="" class="size-9 rounded-[10px]">
      <span class="font-display text-[17px] font-extrabold tracking-tight">Ashwa</span>
    </div>
    <span class="text-xs font-medium text-muted">Installer · v<?= e(ASHWA_VERSION) ?></span>
  </header>

  <section class="relative isolate px-4 pb-16 pt-10 md:pt-14">
    <div class="pointer-events-none absolute -top-40 left-1/2 -z-10 h-[520px] w-[900px] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(59,130,246,0.14),transparent)] blur-2xl"></div>
    <div class="mx-auto w-full max-w-lg rounded-[2rem] border border-border bg-card p-6 shadow-[0_40px_90px_-50px_rgba(10,15,31,.45)] sm:p-9">
      <p class="text-[11px] font-bold uppercase tracking-[0.22em] text-muted">Self-hosted store</p>
      <h1 class="mt-2 font-display text-3xl font-extrabold tracking-tight"><?= e(match ($step) {
          'welcome' => 'Welcome to Ashwa',
          'requirements' => 'Environment check',
          'database' => 'Connect MySQL',
          'site' => 'Your store & admin',
          'done' => 'You’re ready',
          default => 'Install Ashwa',
      }) ?></h1>
      <p class="mt-1.5 text-sm text-muted"><?= e(match ($step) {
          'welcome' => 'Same storefront and seller desk you already know — install once on your hosting.',
          'requirements' => 'We open write access on uploads/config, then confirm PHP can run the store.',
          'database' => 'Enter MySQL details. Tables are created with your chosen prefix.',
          'site' => 'Name the store and create the first seller account.',
          'done' => 'Installation complete. Open the storefront or seller login.',
          default => '',
      }) ?></p>

      <div class="mt-6 flex flex-wrap gap-1.5">
        <?php foreach ($steps as $k => $labelText):
            $ki = array_search($k, $order, true);
            $on = $k === $step;
            $done = $ki !== false && $idx !== false && $ki < $idx;
            $cls = $on
              ? 'rounded-full bg-foreground px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-background'
              : ($done
                ? 'rounded-full bg-emerald-500/10 px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-emerald-700'
                : 'rounded-full border border-border px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-muted');
        ?>
          <span class="<?= e($cls) ?>"><?= e($labelText) ?></span>
        <?php endforeach; ?>
      </div>

      <div class="mt-7 space-y-5">
        <?php if ($error): ?><p class="rounded-xl bg-red-500/10 px-4 py-2.5 text-sm text-red-500"><?= e($error) ?></p><?php endif; ?>
        <?php if ($okMsg): ?><p class="rounded-xl bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700"><?= e($okMsg) ?></p><?php endif; ?>

        <?php if ($step === 'welcome'): ?>
          <p class="text-sm text-muted">Ashwa is a <strong class="text-foreground">single store</strong> on your hosting. Photos stay in <code class="rounded bg-foreground/5 px-1">uploads/</code>, mail uses PHP mail or SMTP, and Google login stays optional.</p>
          <ul class="space-y-2.5">
            <li class="rounded-2xl border border-border bg-background px-4 py-3 text-sm"><strong class="font-semibold">Storefront</strong><span class="mt-0.5 block text-muted">Home, shop, product, cart, checkout — COD and UPI. Online checkout is a plugin.</span></li>
            <li class="rounded-2xl border border-border bg-background px-4 py-3 text-sm"><strong class="font-semibold">Seller desk</strong><span class="mt-0.5 block text-muted">Products, orders, storefront, payments, pixels, tax.</span></li>
            <li class="rounded-2xl border border-border bg-background px-4 py-3 text-sm"><strong class="font-semibold">Portable</strong><span class="mt-0.5 block text-muted">Copy the folder and export the DB when you move hosts.</span></li>
          </ul>
          <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="welcome_next">
            <button class="inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition hover:opacity-90 disabled:opacity-50 w-full" type="submit">Start installation →</button>
          </form>

        <?php elseif ($step === 'requirements'): ?>
          <ul class="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-background">
            <?php foreach ($checks as $c): ?>
              <li class="flex items-start gap-3 px-4 py-3.5 text-sm">
                <span class="mt-1 size-2.5 shrink-0 rounded-full <?= $c['ok'] ? 'bg-emerald-500' : 'bg-red-500' ?>"></span>
                <div class="min-w-0">
                  <p class="font-semibold"><?= e($c['label']) ?></p>
                  <p class="mt-0.5 text-[13px] text-muted"><?= e($c['detail']) ?></p>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
          <form method="post" class="flex flex-wrap gap-2"><?= ashwa_csrf_field() ?>
            <button class="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-3 text-sm font-semibold transition hover:bg-foreground/[.03] disabled:opacity-50" name="action" value="back" type="submit">Back</button>
            <button class="inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition hover:opacity-90 disabled:opacity-50 flex-1" name="action" value="req_next" type="submit" <?= install_all_ok($checks) ? '' : 'disabled' ?>>Continue →</button>
          </form>

        <?php elseif ($step === 'database'): ?>
          <?php if ($dbAuto): ?>
            <form method="post" class="rounded-2xl border border-emerald-500/30 bg-emerald-500/[.06] p-5"><?= ashwa_csrf_field() ?>
              <div class="flex items-start gap-3">
                <span class="mt-0.5 grid size-9 shrink-0 place-items-center rounded-full bg-emerald-500 text-white"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
                <div class="min-w-0">
                  <p class="font-bold">We found MySQL on this server</p>
                  <p class="mt-1 text-sm text-muted [overflow-wrap:anywhere]">
                    <?= $dbAuto['socket'] !== '' ? 'Socket ' . e($dbAuto['socket']) : e($dbAuto['host'] . ':' . $dbAuto['port']) ?>
                    · user <b><?= e($dbAuto['user']) ?></b><?= $dbAuto['server'] !== '' ? ' · ' . (stripos($dbAuto['server'], 'mariadb') !== false ? 'MariaDB ' : 'MySQL ') . e(strtok($dbAuto['server'], '-')) : '' ?>.
                    <?= $dbAuto['exists'] ? 'Ashwa will use the empty <b>' . e($dbAuto['name']) . '</b> database.' : 'Ashwa will create a database called <b>' . e($dbAuto['name']) . '</b>.' ?>
                  </p>
                </div>
              </div>
              <button class="mt-4 inline-flex w-full items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition hover:opacity-90" name="action" value="db_auto" type="submit">Use this and continue →</button>
            </form>
            <p class="text-center text-xs font-semibold tracking-widest text-muted uppercase">or enter your own details</p>
          <?php elseif (empty($_SESSION['install_db']) && !$error): ?>
            <form method="post" class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-border bg-foreground/[.02] px-4 py-3 text-sm"><?= ashwa_csrf_field() ?>
              <span class="text-muted">No local MySQL with a default login was found. Enter the details from your hosting panel.</span>
              <button class="font-semibold underline underline-offset-4" name="action" value="db_redetect" type="submit">Detect again</button>
            </form>
          <?php endif; ?>
          <form method="post" class="space-y-4"><?= ashwa_csrf_field() ?>
            <div class="grid gap-4 sm:grid-cols-2">
              <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Database host</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" name="db_host" value="<?= e($dbPrefill['host']) ?>" required></div>
              <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Port</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" name="db_port" value="<?= e($dbPrefill['port'] ?? '3306') ?>" required><p class="mt-1 text-xs text-muted">XAMPP on this Mac often uses 3307 for TCP.</p></div>
            </div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Database name</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" name="db_name" value="<?= e($dbPrefill['name']) ?>" required><p class="mt-1 text-xs text-muted">Created automatically if missing and the user has permission.</p></div>
            <div class="grid gap-4 sm:grid-cols-2">
              <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Username</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" name="db_user" value="<?= e($dbPrefill['user']) ?>" required></div>
              <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Password</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" type="password" name="db_pass" value="<?= e($dbPrefill['pass']) ?>" autocomplete="new-password"></div>
            </div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Unix socket (optional)</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" name="db_socket" value="<?= e($dbPrefill['socket'] ?? '') ?>" placeholder="/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock"><p class="mt-1 text-xs text-muted">If set, Ashwa connects via socket and ignores host/port.</p></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Table prefix</label><input class="w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)]" name="db_prefix" value="<?= e($prefixPrefill) ?>" required></div>
            <div class="flex flex-wrap gap-2 pt-1">
              <button class="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-3 text-sm font-semibold transition hover:bg-foreground/[.03] disabled:opacity-50" name="action" value="back" type="submit">Back</button>
              <button class="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-3 text-sm font-semibold transition hover:bg-foreground/[.03] disabled:opacity-50" name="action" value="db_test" type="submit">Test connection</button>
              <button class="inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition hover:opacity-90 disabled:opacity-50 flex-1" name="action" value="db_next" type="submit">Continue →</button>
            </div>
          </form>

        <?php elseif ($step === 'site'): ?>
          <?php
            $field = 'w-full rounded-xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition focus:border-accent focus:ring-4 focus:ring-[var(--ring)] placeholder:text-muted/55';
          ?>
          <form method="post" class="space-y-4" data-install-form data-after-seller="<?= e($sellerHref) ?>" data-after-store="<?= e($storeHref) ?>"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="site_install">
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Store title</label><input class="<?= e($field) ?>" name="site_title" placeholder="My store" required minlength="2" autocomplete="organization"></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Tagline</label><input class="<?= e($field) ?>" name="site_tagline" placeholder="A short line about what you sell" autocomplete="off"></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Store handle</label><input class="<?= e($field) ?>" name="site_handle" value="store" pattern="[a-z0-9_]+" autocomplete="off"><p class="mt-1 text-xs text-muted">Lowercase letters, numbers, underscore.</p></div>
            <div class="h-px bg-border"></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Admin name</label><input class="<?= e($field) ?>" name="admin_name" placeholder="Your name" required autocomplete="name"></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Admin email</label><input class="<?= e($field) ?>" type="email" name="admin_email" placeholder="you@example.com" required autocomplete="username"><p class="mt-1 text-xs text-muted">This exact email is your seller login — double-check spelling.</p></div>
            <div><label class="mb-1.5 block text-[12px] font-semibold text-muted">Admin password</label><input class="<?= e($field) ?>" type="password" name="admin_pass" placeholder="At least 8 characters" required minlength="8" autocomplete="new-password"><p class="mt-1 text-xs text-muted">Stored hashed. You’ll use it on Seller login.</p></div>
            <div class="flex flex-wrap gap-2 pt-1">
              <button class="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-3 text-sm font-semibold transition hover:bg-foreground/[.03] disabled:opacity-50" name="action" value="back" type="submit" formnovalidate data-install-skip>Back</button>
              <button class="inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition hover:opacity-90 disabled:opacity-50 flex-1" type="submit" data-install-go>Install Ashwa →</button>
            </div>
          </form>

        <?php else: ?>
          <p class="rounded-xl bg-emerald-500/10 px-4 py-2.5 text-sm text-emerald-700">Ashwa is installed. Config written to <code class="rounded bg-foreground/5 px-1">config/ashwa-config.php</code>.</p>
          <p class="text-sm text-muted">Sign in with <strong class="text-foreground"><?= e((string)($_SESSION['install_admin_email'] ?? 'your admin email')) ?></strong>.</p>
          <div class="flex flex-col gap-2 sm:flex-row">
            <a class="inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition hover:opacity-90 disabled:opacity-50 flex-1" href="<?= e($storeHref) ?>">Open storefront</a>
            <a class="inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-3 text-sm font-semibold transition hover:bg-foreground/[.03] disabled:opacity-50 flex-1" href="<?= e($sellerHref) ?>">Seller login</a>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </section>

  <div class="tl-modal" data-install-modal hidden>
    <div class="tl-modal-card" role="dialog" aria-modal="true" aria-labelledby="ashwa-install-title">
      <div class="tl-orb" data-install-orb><span></span><span></span><span></span></div>
      <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase">Installing Ashwa</p>
      <h2 id="ashwa-install-title" class="mt-1 font-display text-2xl font-extrabold tracking-tight">Setting up your store</h2>
      <div class="tl-bar mt-5"><span data-install-bar></span></div>
      <ol class="tl-steps mt-5" data-install-steps>
        <li data-step="prepare"><span class="tl-step-ico"><i class="tl-spin"></i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 13l4 4L19 7"/></svg></span><div><p class="text-sm font-semibold">Preparing</p><p class="text-xs text-muted">Checking folders and connection</p></div></li>
        <li data-step="schema"><span class="tl-step-ico"><i class="tl-spin"></i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 13l4 4L19 7"/></svg></span><div><p class="text-sm font-semibold">Creating tables</p><p class="text-xs text-muted">Building the store database</p></div></li>
        <li data-step="admin"><span class="tl-step-ico"><i class="tl-spin"></i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 13l4 4L19 7"/></svg></span><div><p class="text-sm font-semibold">Creating seller</p><p class="text-xs text-muted">Saving your admin login</p></div></li>
        <li data-step="config"><span class="tl-step-ico"><i class="tl-spin"></i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 13l4 4L19 7"/></svg></span><div><p class="text-sm font-semibold">Writing config</p><p class="text-xs text-muted">Locking in site settings</p></div></li>
        <li data-step="finish"><span class="tl-step-ico"><i class="tl-spin"></i><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M5 13l4 4L19 7"/></svg></span><div><p class="text-sm font-semibold">Finishing</p><p class="text-xs text-muted">Almost ready to open</p></div></li>
      </ol>
      <p class="mt-4 hidden rounded-2xl px-4 py-3 text-sm" data-install-msg></p>
    </div>
  </div>
  <script>
  (() => {
    const form = document.querySelector('[data-install-form]');
    if (!form) return;
    const modal = document.querySelector('[data-install-modal]');
    const orb = modal?.querySelector('[data-install-orb]');
    const bar = modal?.querySelector('[data-install-bar]');
    const msg = modal?.querySelector('[data-install-msg]');
    const steps = [...(modal?.querySelectorAll('[data-install-steps] [data-step]') || [])];
    const keys = steps.map((li) => li.getAttribute('data-step'));
    let timer = 0;
    const setStep = (i, state) => {
      steps.forEach((li, idx) => {
        li.classList.remove('is-active', 'is-done', 'is-fail');
        if (idx < i) li.classList.add('is-done');
        else if (idx === i) li.classList.add(state || 'is-active');
      });
      if (bar) bar.style.width = Math.min(100, Math.round(((i + (state === 'is-done' ? 1 : 0.45)) / keys.length) * 100)) + '%';
    };
    form.addEventListener('submit', (e) => {
      const submitter = e.submitter;
      if (submitter?.hasAttribute('data-install-skip')) return;
      if (!form.checkValidity()) return;
      e.preventDefault();
      modal.hidden = false;
      orb?.classList.remove('is-done', 'is-fail');
      msg?.classList.add('hidden');
      let i = 0;
      setStep(0);
      clearInterval(timer);
      timer = window.setInterval(() => {
        if (i < keys.length - 1) { i += 1; setStep(i); }
      }, 700);
      const fd = new FormData(form);
      fetch(form.getAttribute('action') || window.location.href, {
        method: 'POST',
        body: fd,
        credentials: 'same-origin',
        headers: { Accept: 'text/html' },
        redirect: 'follow',
      }).then(async (res) => {
        clearInterval(timer);
        const html = await res.text();
        const ok = res.ok && /You’re ready|You.re ready|Installation complete|Seller login/i.test(html);
        if (ok) {
          keys.forEach((_, idx) => steps[idx]?.classList.add('is-done'));
          if (bar) bar.style.width = '100%';
          orb?.classList.add('is-done');
          const next = form.getAttribute('data-after-seller') || form.getAttribute('data-after-store') || '/';
          window.setTimeout(() => { window.location.href = next; }, 650);
        } else {
          orb?.classList.add('is-fail');
          setStep(Math.min(i, keys.length - 1), 'is-fail');
          if (msg) {
            msg.classList.remove('hidden');
            msg.className = 'mt-4 rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600';
            const m = html.match(/rounded-xl bg-red-500\/10[^>]*>([^<]+)/);
            msg.textContent = m ? m[1].trim() : 'Install failed. Close this and check the form for errors.';
          }
          window.setTimeout(() => { window.location.reload(); }, 1600);
        }
      }).catch(() => {
        clearInterval(timer);
        orb?.classList.add('is-fail');
        if (msg) {
          msg.classList.remove('hidden');
          msg.className = 'mt-4 rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600';
          msg.textContent = 'Network error during install. Please try again.';
        }
      });
    });
  })();
  </script>
</body>
</html>
