<?php
declare(strict_types=1);

/**
 * Ashwa site backup / restore (All-in-One style content package).
 *
 * Package: site-YYYYMMDD-HHMMSS.zip
 *   manifest.json  — format, URLs, prefix, counts
 *   database.sql   — all tables with current prefix
 *   uploads/…      — public/uploads mirror
 *
 * NEVER packs or restores config/ashwa-config.php (DB credentials, AUTH_KEY, fleet URLs).
 */

const ASHWA_SITE_BACKUP_FORMAT = 'ashwa-site-backup';
const ASHWA_SITE_BACKUP_VERSION = 1;
/** Max import ZIP size (bytes). */
const ASHWA_SITE_BACKUP_MAX_BYTES = 536870912; // 512 MB
/** Keep this many site-*.zip files. */
const ASHWA_SITE_BACKUP_KEEP = 12;

/**
 * Ensure a directory exists and is writable by the web server (XAMPP daemon / shared hosts).
 * Private backup directories must be writable by the PHP service account.
 */
function ashwa_site_backup_ensure_dir(string $d): string
{
    if (!is_dir($d)) {
        if (!@mkdir($d, 0700, true) && !is_dir($d)) {
            throw new RuntimeException('Could not create folder: ' . $d);
        }
    }
    if (!is_writable($d)) {
        @chmod($d, 0700);
    }
    if (!is_writable($d)) {
        throw new RuntimeException(
            'Backup folder is not writable by the web server. '
            . 'Fix permissions on storage/backups (grant the PHP service account access) so Apache can create and delete ZIPs. Path: ' . $d
        );
    }
    return $d;
}

function ashwa_site_backup_dir(): string
{
    $d = ashwa_site_backup_ensure_dir(ashwa_backup_dir() . '/site');
    $deny = $d . '/.htaccess';
    if (!is_file($deny)) {
        @file_put_contents($deny, "Require all denied\nDeny from all\nOptions -Indexes\n");
    }
    $denyRoot = ashwa_backup_dir() . '/.htaccess';
    if (!is_file($denyRoot)) {
        @file_put_contents($denyRoot, "Require all denied\nDeny from all\nOptions -Indexes\n");
    }
    return $d;
}

function ashwa_site_backup_work_dir(): string
{
    return ashwa_site_backup_ensure_dir(ashwa_site_backup_dir() . '/.work');
}

/**
 * Free bytes on the filesystem volume that holds site backups.
 * Uses storage/backups/site (falls back to storage/, then ASHWA_ROOT).
 * Returns null when unavailable — shared hosts often report whole-disk free, not account quota;
 * we still show volume free when PHP returns a value (honest label in UI).
 */
function ashwa_site_backup_disk_free(): ?int
{
    $candidates = [];
    try {
        $candidates[] = ashwa_site_backup_dir();
    } catch (Throwable) {
        // dir may not exist yet
    }
    $candidates[] = ASHWA_ROOT . '/storage';
    $candidates[] = ASHWA_ROOT;
    foreach ($candidates as $path) {
        if ($path === '' || !file_exists($path)) {
            continue;
        }
        $free = @disk_free_space($path);
        if ($free !== false && $free >= 0) {
            return (int)$free;
        }
    }
    return null;
}

/** Safe basename for site backup zips only. */
function ashwa_site_backup_safe_name(string $name): ?string
{
    $name = basename(str_replace(["\0", '\\'], '', $name));
    if (!preg_match('/^site-\d{8}-\d{6}\.zip$/', $name)) {
        return null;
    }
    return $name;
}

/** @return list<array{file:string,path:string,bytes:int,mtime:int,label:string}> */
function ashwa_site_backup_list(): array
{
    $dir = ashwa_site_backup_dir();
    $out = [];
    foreach (glob($dir . '/site-*.zip') ?: [] as $path) {
        $file = basename($path);
        if (!ashwa_site_backup_safe_name($file)) {
            continue;
        }
        $mtime = (int)@filemtime($path);
        $out[] = [
            'file' => $file,
            'path' => $path,
            'bytes' => (int)@filesize($path),
            'mtime' => $mtime,
            'label' => ashwa_ist($mtime, 'd M Y, h:i A'),
        ];
    }
    usort($out, static fn($a, $b) => $b['mtime'] <=> $a['mtime']);
    return $out;
}

function ashwa_site_backup_prune(): void
{
    $all = ashwa_site_backup_list();
    foreach (array_slice($all, ASHWA_SITE_BACKUP_KEEP) as $old) {
        @unlink($old['path']);
    }
}

/** @return list<string> */
function ashwa_site_backup_tables(): array
{
    $prefix = ASHWA_TABLE_PREFIX;
    $rows = ashwa_fetch_all('SHOW TABLES');
    $tables = [];
    foreach ($rows as $row) {
        $name = (string)array_values($row)[0];
        if (str_starts_with($name, $prefix)) {
            $tables[] = $name;
        }
    }
    sort($tables);
    return $tables;
}

function ashwa_site_backup_sql_escape(mixed $v): string
{
    if ($v === null) {
        return 'NULL';
    }
    if (is_int($v) || is_float($v)) {
        return (string)$v;
    }
    $s = (string)$v;
    return "'" . str_replace(
        ["\\", "\0", "\n", "\r", "'", '"', "\x1a"],
        ["\\\\", '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
        $s
    ) . "'";
}

function ashwa_site_backup_dump_table(string $table, $fh): int
{
    $pdo = ashwa_db();
    fwrite($fh, "\n-- Table `{$table}`\n");
    fwrite($fh, "DROP TABLE IF EXISTS `{$table}`;\n");
    $create = $pdo->query("SHOW CREATE TABLE `{$table}`")->fetch(PDO::FETCH_NUM);
    if (!$create || empty($create[1])) {
        throw new RuntimeException('Could not dump table ' . $table);
    }
    fwrite($fh, $create[1] . ";\n\n");

    $count = 0;
    $stmt = $pdo->query("SELECT * FROM `{$table}`", PDO::FETCH_ASSOC);
    $batch = [];
    $flush = static function () use (&$batch, $fh, $table, &$count): void {
        if (!$batch) {
            return;
        }
        $cols = array_keys($batch[0]);
        $colSql = '`' . implode('`,`', $cols) . '`';
        $lines = [];
        foreach ($batch as $row) {
            $vals = [];
            foreach ($cols as $c) {
                $vals[] = ashwa_site_backup_sql_escape($row[$c] ?? null);
            }
            $lines[] = '(' . implode(',', $vals) . ')';
            $count++;
        }
        fwrite($fh, "INSERT INTO `{$table}` ({$colSql}) VALUES\n" . implode(",\n", $lines) . ";\n");
        $batch = [];
    };

    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $batch[] = $row;
        if (count($batch) >= 80) {
            $flush();
        }
    }
    $flush();
    fwrite($fh, "\n");
    return $count;
}

/**
 * @return array{ok:bool,step:string,done:bool,file?:string,bytes?:int,tables?:int,rows?:int,files?:int,message?:string}
 */
function ashwa_site_backup_step(string $step): array
{
    return match ($step) {
        'prepare' => ashwa_site_backup_step_prepare(),
        'database' => ashwa_site_backup_step_database(),
        'uploads' => ashwa_site_backup_step_uploads(),
        'package' => ashwa_site_backup_step_package(),
        default => throw new InvalidArgumentException('Unknown backup step.'),
    };
}

/** @return array{ok:bool,step:string,done:bool,job:string,message:string} */
function ashwa_site_backup_step_prepare(): array
{
    $work = ashwa_site_backup_work_dir(); // throws if not writable
    $job = 'job-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    $dir = $work . '/' . $job;
    if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
        // Retry with looser mode (XAMPP daemon vs CLI-owned parent)
        @chmod($work, 0700);
        if (!@mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException(
                'Could not create work folder under storage/backups/site/.work — '
                . 'web server cannot write there. grant the PHP service account access.'
            );
        }
    }
    @chmod($dir, 0700);
    ashwa_site_backup_ensure_dir($dir . '/uploads');

    $manifest = [
        'format' => ASHWA_SITE_BACKUP_FORMAT,
        'format_version' => ASHWA_SITE_BACKUP_VERSION,
        'ashwa_version' => ASHWA_VERSION,
        'created_at' => date('c'),
        'site_url' => defined('ASHWA_SITE_URL') ? (string)ASHWA_SITE_URL : '',
        'base_url' => ashwa_base_url(),
        'table_prefix' => ASHWA_TABLE_PREFIX,
        'store_name' => (string)ashwa_option('store_name', ''),
        'store_uid' => (string)ashwa_option('store_uid', ''),
        'excludes' => [
            'config/ashwa-config.php',
            'DB credentials',
            'ASHWA_AUTH_KEY',
            'fleet / update endpoint URLs in config',
            'PHP sessions',
            'storage/updates',
            'storage/backups',
            'storage/mail-outbox',
            'nested site backups',
        ],
        'includes' => [
            'all ashwa_* database tables',
            'public/uploads',
            'options (storefront, pages, payments keys in DB, SMTP, etc.)',
        ],
        'tables' => ashwa_site_backup_tables(),
        'job' => $job,
    ];
    file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    $_SESSION['ashwa_site_backup_job'] = $job;

    return [
        'ok' => true,
        'step' => 'prepare',
        'done' => false,
        'job' => $job,
        'message' => 'Backup workspace ready.',
    ];
}

function ashwa_site_backup_job_dir(?string $job = null): string
{
    $job = $job ?: (string)($_SESSION['ashwa_site_backup_job'] ?? '');
    if (!preg_match('/^job-\d{8}-\d{6}-[a-f0-9]{6}$/', $job)) {
        throw new RuntimeException('Backup job missing — start again.');
    }
    $dir = ashwa_site_backup_work_dir() . '/' . $job;
    if (!is_dir($dir) || !is_file($dir . '/manifest.json')) {
        throw new RuntimeException('Backup job folder missing.');
    }
    return $dir;
}

/** @return array{ok:bool,step:string,done:bool,tables:int,rows:int,message:string} */
function ashwa_site_backup_step_database(): array
{
    $dir = ashwa_site_backup_job_dir();
    $tables = ashwa_site_backup_tables();
    $sqlPath = $dir . '/database.sql';
    $fh = fopen($sqlPath, 'wb');
    if (!$fh) {
        throw new RuntimeException('Could not write database.sql');
    }
    fwrite($fh, "-- Ashwa site backup\n");
    fwrite($fh, '-- Created: ' . date('c') . "\n");
    fwrite($fh, '-- Prefix: ' . ASHWA_TABLE_PREFIX . "\n");
    fwrite($fh, "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");

    $rows = 0;
    foreach ($tables as $t) {
        $rows += ashwa_site_backup_dump_table($t, $fh);
    }
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);

    $manifest = json_decode((string)file_get_contents($dir . '/manifest.json'), true) ?: [];
    $manifest['table_count'] = count($tables);
    $manifest['row_count'] = $rows;
    $manifest['sql_sha256'] = hash_file('sha256', $sqlPath) ?: '';
    $manifest['sql_bytes'] = (int)filesize($sqlPath);
    file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    return [
        'ok' => true,
        'step' => 'database',
        'done' => false,
        'tables' => count($tables),
        'rows' => $rows,
        'message' => count($tables) . ' tables · ' . $rows . ' rows exported.',
    ];
}

/** Recursively copy uploads; skip php / hidden junk. @return int file count */
function ashwa_site_backup_copy_uploads(string $src, string $dst, string $rel = ''): int
{
    $n = 0;
    if (!is_dir($src)) {
        return 0;
    }
    if (!is_dir($dst)) {
        @mkdir($dst, 0755, true);
    }
    foreach (scandir($src) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        if ($name[0] === '.' && $name !== '.htaccess') {
            continue;
        }
        $from = $src . '/' . $name;
        $to = $dst . '/' . $name;
        $childRel = $rel === '' ? $name : $rel . '/' . $name;
        if (is_link($from)) {
            continue;
        }
        if (is_dir($from)) {
            $n += ashwa_site_backup_copy_uploads($from, $to, $childRel);
            continue;
        }
        if (!is_file($from)) {
            continue;
        }
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($ext, ['php', 'phtml', 'phar', 'cgi', 'exe', 'sh', 'bat'], true)) {
            continue;
        }
        if (@copy($from, $to)) {
            $n++;
        }
    }
    return $n;
}

/** @return array{ok:bool,step:string,done:bool,files:int,message:string} */
function ashwa_site_backup_step_uploads(): array
{
    $dir = ashwa_site_backup_job_dir();
    $files = ashwa_site_backup_copy_uploads(ashwa_uploads_dir(), $dir . '/uploads');
    $manifest = json_decode((string)file_get_contents($dir . '/manifest.json'), true) ?: [];
    $manifest['uploads_files'] = $files;
    file_put_contents($dir . '/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

    return [
        'ok' => true,
        'step' => 'uploads',
        'done' => false,
        'files' => $files,
        'message' => $files . ' media files packed.',
    ];
}

function ashwa_site_backup_rm_tree(string $dir): void
{
    if (!is_dir($dir)) {
        return;
    }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

/** @return array{ok:bool,step:string,done:bool,file:string,bytes:int,message:string} */
function ashwa_site_backup_step_package(): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive required for backups.');
    }
    $dir = ashwa_site_backup_job_dir();
    if (!is_file($dir . '/database.sql') || !is_file($dir . '/manifest.json')) {
        throw new RuntimeException('Backup incomplete — run database & uploads steps first.');
    }

    $stamp = date('Ymd-His');
    $file = 'site-' . $stamp . '.zip';
    $dest = ashwa_site_backup_dir() . '/' . $file;
    if (is_file($dest)) {
        @unlink($dest);
    }

    $zip = new ZipArchive();
    if ($zip->open($dest, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Could not create ZIP.');
    }
    $zip->addFile($dir . '/manifest.json', 'manifest.json');
    $zip->addFile($dir . '/database.sql', 'database.sql');
    $uploadsRoot = $dir . '/uploads';
    if (is_dir($uploadsRoot)) {
        $zip->addEmptyDir('uploads');
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($uploadsRoot, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $rel = 'uploads/' . substr($f->getPathname(), strlen($uploadsRoot) + 1);
                $rel = str_replace('\\', '/', $rel);
                if (str_contains($rel, '..')) {
                    continue;
                }
                $zip->addFile($f->getPathname(), $rel);
            }
        }
    }
    $zip->close();
    @chmod($dest, 0600);

    $bytes = (int)@filesize($dest);
    ashwa_site_backup_rm_tree($dir);
    unset($_SESSION['ashwa_site_backup_job']);
    ashwa_site_backup_prune();

    return [
        'ok' => true,
        'step' => 'package',
        'done' => true,
        'file' => $file,
        'bytes' => $bytes,
        'message' => 'Backup ready · ' . ashwa_fmt_bytes((float)$bytes),
    ];
}

/* ---------------- Restore / import ---------------- */

function ashwa_site_backup_url_variants(string $url): array
{
    $url = rtrim(trim($url), '/');
    if ($url === '') {
        return [];
    }
    $out = [$url, $url . '/'];
    $enc = str_replace([':', '/'], ['%3A', '%2F'], $url);
    $out[] = $enc;
    $out[] = str_replace('/', '\\/', $url); // JSON escaped slashes
    return array_values(array_unique($out));
}

function ashwa_site_backup_remap_string(string $hay, string $oldUrl, string $newUrl): string
{
    if ($oldUrl === '' || $newUrl === '' || $oldUrl === $newUrl) {
        return $hay;
    }
    $olds = ashwa_site_backup_url_variants($oldUrl);
    $news = ashwa_site_backup_url_variants($newUrl);
    // Pair primary forms; then do plain replace for each old → new primary
    foreach ($olds as $i => $o) {
        $n = $news[min($i, count($news) - 1)] ?? $newUrl;
        if ($o !== '' && $o !== $n) {
            $hay = str_replace($o, $n, $hay);
        }
    }
    return $hay;
}

/**
 * Validate zip + extract to staging. Returns staging path + manifest.
 * @return array{dir:string,manifest:array<string,mixed>}
 */
function ashwa_site_backup_extract_zip(string $zipPath): array
{
    if (!class_exists('ZipArchive')) {
        throw new RuntimeException('ZipArchive required.');
    }
    $size = (int)@filesize($zipPath);
    if ($size < 64 || $size > ASHWA_SITE_BACKUP_MAX_BYTES) {
        throw new RuntimeException('Backup ZIP is empty or larger than 512 MB.');
    }
    $zip = new ZipArchive();
    if ($zip->open($zipPath) !== true) {
        throw new RuntimeException('Could not open ZIP — file may be corrupt.');
    }
    if (!ashwa_archive_ok($zip, 30000, 1073741824, ASHWA_SITE_BACKUP_MAX_BYTES)) {
        $zip->close();
        throw new RuntimeException('Unsafe or oversized backup archive.');
    }
    $hasManifest = $zip->locateName('manifest.json') !== false;
    $hasSql = $zip->locateName('database.sql') !== false;
    if (!$hasManifest || !$hasSql) {
        $zip->close();
        throw new RuntimeException('Not an Ashwa site backup (need manifest.json + database.sql).');
    }

    $stage = ashwa_site_backup_work_dir() . '/restore-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3));
    if (!mkdir($stage, 0700, true) && !is_dir($stage)) {
        $zip->close();
        throw new RuntimeException('Could not create restore staging.');
    }

    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        if (!$stat) {
            continue;
        }
        $name = str_replace('\\', '/', (string)$stat['name']);
        if ($name === '' || str_ends_with($name, '/')) {
            continue;
        }
        if (str_starts_with($name, '/') || str_contains($name, '..') || str_contains($name, "\0")) {
            $zip->close();
            ashwa_site_backup_rm_tree($stage);
            throw new RuntimeException('Unsafe path inside ZIP: rejected.');
        }
        // Only allow known roots
        if ($name !== 'manifest.json' && $name !== 'database.sql' && !str_starts_with($name, 'uploads/')) {
            continue;
        }
        if (str_contains('/' . $name, '/.') || preg_match('/\.(?:php[0-9]*|phtml|phar|cgi|pl|py|exe|sh|bat)(?:\.|$)/i', $name)) {
            continue;
        }
        $target = $stage . '/' . $name;
        $parent = dirname($target);
        if (!is_dir($parent)) {
            @mkdir($parent, 0700, true);
        }
        // Stream extract — never eval
        $fp = $zip->getStream($name);
        if (!$fp) {
            continue;
        }
        $out = fopen($target, 'wb');
        if ($out) {
            stream_copy_to_stream($fp, $out);
            fclose($out);
        }
        fclose($fp);
    }
    $zip->close();

    $manifest = json_decode((string)@file_get_contents($stage . '/manifest.json'), true);
    if (!is_array($manifest) || ($manifest['format'] ?? '') !== ASHWA_SITE_BACKUP_FORMAT) {
        ashwa_site_backup_rm_tree($stage);
        throw new RuntimeException('Invalid backup manifest.');
    }
    if (!is_file($stage . '/database.sql')) {
        ashwa_site_backup_rm_tree($stage);
        throw new RuntimeException('database.sql missing after extract.');
    }

    return ['dir' => $stage, 'manifest' => $manifest];
}

/**
 * Rewrite source table prefix → destination prefix inside SQL dump.
 */
function ashwa_site_backup_rewrite_prefix(string $sql, string $fromPrefix, string $toPrefix): string
{
    if ($fromPrefix === '' || $fromPrefix === $toPrefix) {
        return $sql;
    }
    // Backtick-quoted identifiers
    $sql = str_replace('`' . $fromPrefix, '`' . $toPrefix, $sql);
    return $sql;
}

function ashwa_site_backup_run_sql(string $sql): void
{
    $pdo = ashwa_db();
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    // Split on ;\n while respecting that strings may contain semicolons — use a simple state machine
    $len = strlen($sql);
    $buf = '';
    $inStr = false;
    $esc = false;
    $quote = '';
    for ($i = 0; $i < $len; $i++) {
        $ch = $sql[$i];
        if ($inStr) {
            $buf .= $ch;
            if ($esc) {
                $esc = false;
                continue;
            }
            if ($ch === '\\') {
                $esc = true;
                continue;
            }
            if ($ch === $quote) {
                $inStr = false;
            }
            continue;
        }
        if ($ch === "'" || $ch === '"') {
            $inStr = true;
            $quote = $ch;
            $buf .= $ch;
            continue;
        }
        if ($ch === ';') {
            $stmt = trim($buf);
            $buf = '';
            if ($stmt === '' || str_starts_with($stmt, '--')) {
                continue;
            }
            // Skip pure comment blocks
            if (preg_match('/^(SET\s+NAMES|SET\s+FOREIGN_KEY_CHECKS)/i', $stmt)) {
                $pdo->exec($stmt);
                continue;
            }
            try {
                $pdo->exec($stmt);
            } catch (Throwable $e) {
                // 1050: table already exists — drop and retry CREATE (partial restores / missed DROP).
                $msg = $e->getMessage();
                if (preg_match('/^CREATE\s+TABLE\s+(?:IF\s+NOT\s+EXISTS\s+)?`([^`]+)`/i', $stmt, $m)
                    && (str_contains($msg, '1050') || stripos($msg, 'already exists') !== false)) {
                    $pdo->exec('DROP TABLE IF EXISTS `' . str_replace('`', '``', $m[1]) . '`');
                    $pdo->exec($stmt);
                    continue;
                }
                throw $e;
            }
            continue;
        }
        $buf .= $ch;
    }
    $tail = trim($buf);
    if ($tail !== '' && !str_starts_with($tail, '--')) {
        $pdo->exec($tail);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

/** Remap URLs in all text-ish columns of prefix tables. */
function ashwa_site_backup_remap_db(string $oldUrl, string $newUrl): int
{
    if ($oldUrl === '' || $newUrl === '' || rtrim($oldUrl, '/') === rtrim($newUrl, '/')) {
        return 0;
    }
    $changed = 0;
    $pdo = ashwa_db();
    foreach (ashwa_site_backup_tables() as $table) {
        $cols = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        $textCols = [];
        foreach ($cols as $c) {
            $type = strtolower((string)($c['Type'] ?? ''));
            if (preg_match('/char|text|blob|json/', $type)) {
                $textCols[] = (string)$c['Field'];
            }
        }
        if (!$textCols) {
            continue;
        }
        $pk = null;
        foreach ($cols as $c) {
            if (($c['Key'] ?? '') === 'PRI') {
                $pk = (string)$c['Field'];
                break;
            }
        }
        if (!$pk) {
            continue;
        }
        $select = '`' . $pk . '`,`' . implode('`,`', $textCols) . '`';
        $rows = $pdo->query("SELECT {$select} FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $sets = [];
            $params = [];
            foreach ($textCols as $col) {
                $val = $row[$col];
                if (!is_string($val) || $val === '') {
                    continue;
                }
                $next = ashwa_site_backup_remap_string($val, $oldUrl, $newUrl);
                if ($next !== $val) {
                    $sets[] = "`{$col}`=?";
                    $params[] = $next;
                }
            }
            if ($sets) {
                $params[] = $row[$pk];
                $sql = 'UPDATE `' . $table . '` SET ' . implode(',', $sets) . ' WHERE `' . $pk . '`=?';
                $pdo->prepare($sql)->execute($params);
                $changed++;
            }
        }
    }
    return $changed;
}

/**
 * Restore uploads from staging → public/uploads (merge/overwrite files).
 * @return int files written
 */
function ashwa_site_backup_restore_uploads(string $stageUploads): int
{
    if (!is_dir($stageUploads)) {
        return 0;
    }
    return ashwa_site_backup_copy_uploads($stageUploads, ashwa_uploads_dir());
}

/**
 * Full restore from an on-disk site-*.zip (same install) or uploaded temp zip.
 * Keeps destination config. Remaps site URLs. Re-runs migrate.
 *
 * @return array{ok:bool,message:string,rows_touched?:int,files?:int,old_url?:string,new_url?:string,relogin?:bool}
 */
function ashwa_site_backup_restore(string $zipPath, bool $deleteZipAfter = false): array
{
    @set_time_limit(300);
    $me = ashwa_current_user();
    $myEmail = strtolower((string)($me['email'] ?? ''));

    $extracted = ashwa_site_backup_extract_zip($zipPath);
    $stage = $extracted['dir'];
    $manifest = $extracted['manifest'];
    $oldUrl = rtrim((string)($manifest['site_url'] ?? ''), '/');
    $oldPrefix = (string)($manifest['table_prefix'] ?? 'ashwa_');
    $newUrl = rtrim(defined('ASHWA_SITE_URL') ? (string)ASHWA_SITE_URL : '', '/');
    $newPrefix = ASHWA_TABLE_PREFIX;

    try {
        $sql = (string)file_get_contents($stage . '/database.sql');
        $sql = ashwa_site_backup_rewrite_prefix($sql, $oldPrefix, $newPrefix);
        $ready = ASHWA_ROOT . '/storage/download-guards/.ready';
        if (is_file($ready) && !unlink($ready)) {
            throw new RuntimeException('Could not suspend public media delivery during restore.');
        }
        ashwa_site_backup_run_sql($sql);
        ashwa_ensure_schema(true);
        ashwa_run_migrations();
        ashwa_exec('UPDATE `' . ashwa_table('users') . '` SET session_ver=?', [random_int(2, 1073741824)]);

        $touched = ashwa_site_backup_remap_db($oldUrl, $newUrl);
        // Also remap base_url from manifest if different from site_url
        $oldBase = rtrim((string)($manifest['base_url'] ?? ''), '/');
        if ($oldBase !== '' && $oldBase !== $oldUrl) {
            $touched += ashwa_site_backup_remap_db($oldBase, ashwa_base_url());
        }

        // A restored dump can predate paid media or its migration record.
        ashwa_index_paid_media();
        $files = ashwa_site_backup_restore_uploads($stage . '/uploads');

        // Clear ephemeral tokens (sessions / remember tokens from source machine)
        try {
            ashwa_exec('DELETE FROM `' . ashwa_table('user_tokens') . '`');
        } catch (Throwable) {
        }

        // Keep seller session if email still exists as seller/admin
        $relogin = true;
        if ($myEmail !== '') {
            $u = ashwa_fetch(
                'SELECT id, role, status FROM `' . ashwa_table('users') . '` WHERE email=? LIMIT 1',
                [$myEmail]
            );
            if ($u && in_array($u['role'], ['admin', 'seller'], true) && ($u['status'] ?? '') === 'active') {
                ashwa_login((int)$u['id'], !empty($_SESSION['remember']));
                $relogin = false;
            }
        }
        if ($relogin) {
            $_SESSION = [];
        }
    } finally {
        ashwa_site_backup_rm_tree($stage);
        if ($deleteZipAfter && is_file($zipPath)) {
            // only delete temp uploads, never library zips via this flag from caller
            @unlink($zipPath);
        }
    }

    return [
        'ok' => true,
        'message' => 'Store restored. Config & database connection on this install were kept.',
        'rows_touched' => $touched ?? 0,
        'files' => $files ?? 0,
        'old_url' => $oldUrl,
        'new_url' => $newUrl,
        'relogin' => $relogin ?? true,
    ];
}

/**
 * Accept uploaded ZIP into site backup library (validated), return saved filename.
 * @param array{name?:string,tmp_name?:string,error?:int,size?:int} $file
 */
function ashwa_site_backup_import_upload(array $file): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Upload failed — try a smaller ZIP or raise PHP upload limits.');
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 64 || $size > ASHWA_SITE_BACKUP_MAX_BYTES) {
        throw new RuntimeException('ZIP must be under 512 MB.');
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        throw new RuntimeException('Invalid upload.');
    }
    // Validate before accepting into library
    $probe = ashwa_site_backup_extract_zip($tmp);
    ashwa_site_backup_rm_tree($probe['dir']);

    $stamp = date('Ymd-His');
    $name = 'site-' . $stamp . '.zip';
    $dest = ashwa_site_backup_dir() . '/' . $name;
    if (is_file($dest)) {
        $name = 'site-' . $stamp . '.zip';
        @unlink($dest);
    }
    if (!@move_uploaded_file($tmp, $dest)) {
        if (!@copy($tmp, $dest)) {
            throw new RuntimeException('Could not save imported backup.');
        }
        @unlink($tmp);
    }
    ashwa_site_backup_prune();
    $manifest = $probe['manifest'];
    return [
        'ok' => true,
        'file' => $name,
        'bytes' => (int)@filesize($dest),
        'store_name' => (string)($manifest['store_name'] ?? ''),
        'site_url' => (string)($manifest['site_url'] ?? ''),
        'created_at' => (string)($manifest['created_at'] ?? ''),
        'message' => 'Backup imported into library.',
    ];
}

/**
 * @throws RuntimeException when the name is invalid or unlink fails (permissions)
 */
function ashwa_site_backup_delete(string $file): void
{
    $safe = ashwa_site_backup_safe_name($file);
    if (!$safe) {
        throw new RuntimeException('Invalid backup file name.');
    }
    $dir = ashwa_site_backup_dir();
    $path = $dir . '/' . $safe;
    if (!is_file($path)) {
        throw new RuntimeException('Backup not found.');
    }
    if (!is_writable($path) && !is_writable($dir)) {
        @chmod($path, 0600);
        @chmod($dir, 0700);
    }
    if (!@unlink($path)) {
        throw new RuntimeException(
            'Could not delete that backup — folder not writable by the web server. '
            . 'grant the PHP service account access and try again.'
        );
    }
}

function ashwa_site_backup_path(string $file): ?string
{
    $safe = ashwa_site_backup_safe_name($file);
    if (!$safe) {
        return null;
    }
    $path = ashwa_site_backup_dir() . '/' . $safe;
    return is_file($path) ? $path : null;
}
