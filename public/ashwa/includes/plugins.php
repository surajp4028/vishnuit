<?php
declare(strict_types=1);

/**
 * Installed plugins. Upload installs a zip. Activate and deactivate change status.
 * plugin.php runs only after activate, and again on each request while active.
 *
 * Product-page blocks (no theme PHP edit):
 *   ashwa_add_filter('ashwa_product_extra_html', fn (string $html, array $product): string => $html . '…');
 *   ashwa_add_action('ashwa_product_page_extra', fn (array $product): void => { echo '…'; });
 */

function ashwa_plugins_table(): string
{
    return ashwa_table('plugins');
}

function ashwa_plugins_dir(): string
{
    $dir = ASHWA_ROOT . '/plugins';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir;
}

function ashwa_plugin_slug_ok(string $slug): bool
{
    return (bool)preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $slug);
}

function ashwa_plugin_by_slug(string $slug): ?array
{
    if (!ashwa_plugin_slug_ok($slug)) {
        return null;
    }
    try {
        $row = ashwa_fetch('SELECT * FROM `' . ashwa_plugins_table() . '` WHERE slug=? LIMIT 1', [$slug]);
        return $row ?: null;
    } catch (Throwable) {
        return null;
    }
}

/** @return list<array<string,mixed>> */
function ashwa_plugins_list(string $status = 'all', string $q = ''): array
{
    try {
        $sql = 'SELECT * FROM `' . ashwa_plugins_table() . '` WHERE 1=1';
        $args = [];
        if ($status === 'active' || $status === 'inactive') {
            $sql .= ' AND status=?';
            $args[] = $status;
        }
        $q = trim($q);
        if ($q !== '') {
            $sql .= ' AND (name LIKE ? OR description LIKE ? OR slug LIKE ?)';
            $like = '%' . str_replace(['%', '_'], '', $q) . '%';
            $args[] = $like;
            $args[] = $like;
            $args[] = $like;
        }
        $sql .= ' ORDER BY name ASC';
        return ashwa_fetch_all($sql, $args);
    } catch (Throwable) {
        return [];
    }
}

/** Keep a plugin that already lives in /plugins registered, so a move out of core does not go dark. */
function ashwa_plugin_register_folder(string $slug, bool $active = true): void
{
    if (!ashwa_plugin_slug_ok($slug) || ashwa_plugin_by_slug($slug)) {
        return;
    }
    $json = ashwa_plugins_dir() . '/' . $slug . '/plugin.json';
    $main = ashwa_plugins_dir() . '/' . $slug . '/plugin.php';
    if (!is_file($json) || !is_file($main)) {
        return;
    }
    $meta = json_decode((string)file_get_contents($json), true);
    if (!is_array($meta)) {
        return;
    }
    $title = ashwa_str((string)($meta['name'] ?? ''), 160);
    if ($title === '') {
        return;
    }
    try {
        ashwa_exec(
            'INSERT INTO `' . ashwa_plugins_table() . '` (slug, name, description, version, author, status) VALUES (?,?,?,?,?,?)',
            [
                $slug,
                $title,
                ashwa_str((string)($meta['description'] ?? ''), 600),
                ashwa_str((string)($meta['version'] ?? '1.0.0'), 40) ?: '1.0.0',
                ashwa_str((string)($meta['author'] ?? ''), 120),
                $active ? 'active' : 'inactive',
            ]
        );
    } catch (Throwable) {
    }
}

function ashwa_plugins_boot(): void
{
    if (!function_exists('ashwa_is_installed') || !ashwa_is_installed()) {
        return;
    }
    ashwa_plugin_register_folder('shiprocket', true);
    ashwa_plugin_register_folder('razorpay', true);
    if (function_exists('ashwa_ensure_uncategorised')) {
        try {
            ashwa_ensure_uncategorised();
        } catch (Throwable) {
        }
    }
    foreach (ashwa_plugins_list('active') as $plugin) {
        $slug = (string)($plugin['slug'] ?? '');
        if (!ashwa_plugin_slug_ok($slug)) {
            continue;
        }
        $file = ashwa_plugins_dir() . '/' . $slug . '/plugin.php';
        if (!is_file($file)) {
            continue;
        }
        try {
            require_once $file;
        } catch (Throwable) {
            // A broken plugin stays listed. The rest of the store still boots.
        }
    }
}

/** @return array{ok:bool,error?:string} */
function ashwa_plugin_activate(string $slug): array
{
    $row = ashwa_plugin_by_slug($slug);
    if (!$row) {
        return ['ok' => false, 'error' => 'That plugin is not installed.'];
    }
    $dir = ashwa_plugins_dir() . '/' . $slug;
    $file = $dir . '/plugin.php';
    $manifest = $dir . '/plugin.json';
    if (!ashwa_plugin_slug_ok($slug) || !is_file($file)) {
        return ['ok' => false, 'error' => 'The plugin entry point is missing.'];
    }
    if (!is_file($manifest)) {
        return ['ok' => false, 'error' => 'plugin.json is missing.'];
    }
    $meta = json_decode((string)file_get_contents($manifest), true);
    if (!is_array($meta) || ashwa_str((string)($meta['slug'] ?? ''), 40) === '') {
        return ['ok' => false, 'error' => 'plugin.json is not valid.'];
    }
    try {
        require_once $file;
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Plugin did not start, so it stayed inactive.'];
    }
    ashwa_exec('UPDATE `' . ashwa_plugins_table() . "` SET status='active' WHERE slug=?", [$slug]);
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function ashwa_plugin_deactivate(string $slug): array
{
    if (!ashwa_plugin_by_slug($slug)) {
        return ['ok' => false, 'error' => 'That plugin is not installed.'];
    }
    ashwa_exec('UPDATE `' . ashwa_plugins_table() . "` SET status='inactive' WHERE slug=?", [$slug]);
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function ashwa_plugin_delete(string $slug, bool $allowActive = false): array
{
    if (!ashwa_plugin_slug_ok($slug)) {
        return ['ok' => false, 'error' => 'That plugin is not installed.'];
    }
    $row = ashwa_plugin_by_slug($slug);
    if (!$row && !is_dir(ashwa_plugins_dir() . '/' . $slug)) {
        return ['ok' => false, 'error' => 'That plugin is not installed.'];
    }
    if ($row && !$allowActive && (string)$row['status'] === 'active') {
        return ['ok' => false, 'error' => 'Deactivate the plugin before deleting it.'];
    }
    if ($row && (string)$row['status'] === 'active') {
        ashwa_plugin_deactivate($slug);
    }
    $dir = ashwa_plugins_dir() . '/' . $slug;
    $real = realpath($dir);
    $root = realpath(ashwa_plugins_dir());
    if ($real !== false && $root !== false && str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }
        @rmdir($real);
    }
    ashwa_exec('DELETE FROM `' . ashwa_plugins_table() . '` WHERE slug=?', [$slug]);
    return ['ok' => true];
}

/**
 * @param array<string,mixed> $file $_FILES item
 * @return array{ok:bool,error?:string,slug?:string}
 */
function ashwa_plugin_install_upload(array $file): array
{
    if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Choose a plugin zip to install.'];
    }
    $size = (int)($file['size'] ?? 0);
    if ($size < 32 || $size > 12 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Plugin zip must be under 12 MB.'];
    }
    $orig = strtolower((string)($file['name'] ?? ''));
    if (!str_ends_with($orig, '.zip')) {
        return ['ok' => false, 'error' => 'Install a .zip file that contains plugin.json.'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Upload did not arrive.'];
    }
    return ashwa_plugin_install_zip($tmp);
}

function ashwa_plugin_install_zip(string $tmp, ?array $catalog = null): array
{
    if (filesize($tmp) > 12 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Plugin zip exceeds the size limit.'];
    }
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Zip support is not available on this server.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        return ['ok' => false, 'error' => 'That zip could not be opened.'];
    }
    if (!ashwa_archive_ok($zip, 200, 48 << 20, 12 << 20)) {
        $zip->close();
        return ['ok' => false, 'error' => 'Unsafe or oversized plugin archive.'];
    }
    $manifestName = '';
    $phpName = '';
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string)$zip->getNameIndex($i);
        if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/') || str_contains($name, '\\')) {
            $zip->close();
            return ['ok' => false, 'error' => 'The zip contains an unsafe path.'];
        }
        if (preg_match('#(^|/)plugin\.json$#', $name) && substr_count(trim($name, '/'), '/') <= 1) {
            $manifestName = $name;
        }
        if (preg_match('#(^|/)plugin\.php$#', $name) && substr_count(trim($name, '/'), '/') <= 1) {
            $phpName = $name;
        }
    }
    if ($manifestName === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'plugin.json is missing. Put the plugin name, slug, version, and description in it.'];
    }
    if ($phpName === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'plugin.php is missing. A plugin zip must include the entry point next to plugin.json.'];
    }
    $raw = $zip->getFromName($manifestName);
    $meta = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($meta)) {
        $zip->close();
        return ['ok' => false, 'error' => 'plugin.json is not valid.'];
    }
    $slug = strtolower(ashwa_str((string)($meta['slug'] ?? ''), 40));
    $title = ashwa_str((string)($meta['name'] ?? ''), 160);
    if (!ashwa_plugin_slug_ok($slug) || $title === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'plugin.json needs a name and a slug made of letters, numbers, and dashes.'];
    }
    $rootInZip = str_contains($manifestName, '/') ? dirname($manifestName) : '';
    $dest = ashwa_plugins_dir() . '/' . $slug;
    $version = ashwa_str((string)($meta['version'] ?? '1.0.0'), 40) ?: '1.0.0';
    if (!ashwa_package_allowed('plugin', $slug, $version, $tmp, $catalog)) {
        $zip->close();
        return ['ok' => false, 'error' => ashwa_package_trust_error('plugin', $slug, $version, $tmp, $catalog)];
    }
    $stage = null;
    $previous = null;
    $updating = is_dir($dest);
    try {
        $stage = ashwa_stage_package($zip, $rootInZip === '' ? '' : $rootInZip . '/', ['plugin.json', 'plugin.php']);
        if ($updating) {
            $roll = ASHWA_ROOT . '/storage/plugin-rollback/' . $slug;
            if (!is_dir(dirname($roll))) {
                mkdir(dirname($roll), 0755, true);
            }
            if (is_dir($roll)) {
                ashwa_rrmdir($roll);
            }
            if (!rename($dest, $roll)) {
                throw new RuntimeException('Could not keep the previous plugin version for rollback.');
            }
            $previous = $roll;
        }
        if (!rename($stage, $dest)) {
            if ($previous !== null && is_dir($previous) && !is_dir($dest)) {
                rename($previous, $dest);
            }
            throw new RuntimeException('Could not install plugin.');
        }
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    } finally {
        $zip->close();
        if ($stage !== null && is_dir($stage)) ashwa_rrmdir($stage);
    }
    $desc = ashwa_str((string)($meta['description'] ?? ''), 600);
    $author = ashwa_str((string)($meta['author'] ?? ''), 120);
    try {
        if (ashwa_plugin_by_slug($slug)) {
            ashwa_exec(
                'UPDATE `' . ashwa_plugins_table() . '` SET name=?, description=?, version=?, author=? WHERE slug=?',
                [$title, $desc, $version, $author, $slug]
            );
        } else {
            ashwa_exec(
                'INSERT INTO `' . ashwa_plugins_table() . '` (slug, name, description, version, author, status) VALUES (?,?,?,?,?,?)',
                [$slug, $title, $desc, $version, $author, 'inactive']
            );
        }
    } catch (Throwable) {
        if (!$updating) {
            ashwa_rrmdir($dest);
        }
        return ['ok' => false, 'error' => 'Could not register the installed plugin.'];
    }
    return ['ok' => true, 'slug' => $slug, 'updated' => $updating];
}

function ashwa_plugin_rollback(string $slug): array
{
    if (!ashwa_plugin_slug_ok($slug)) {
        return ['ok' => false, 'error' => 'Invalid plugin.'];
    }
    $dest = ashwa_plugins_dir() . '/' . $slug;
    $roll = ASHWA_ROOT . '/storage/plugin-rollback/' . $slug;
    if (!is_dir($roll)) {
        return ['ok' => false, 'error' => 'No previous version is stored. Keep the last zip if you need to go back.'];
    }
    $swap = $dest . '-current-' . bin2hex(random_bytes(3));
    if (is_dir($dest) && !rename($dest, $swap)) {
        return ['ok' => false, 'error' => 'Could not move the current plugin aside.'];
    }
    if (!rename($roll, $dest)) {
        if (is_dir($swap)) {
            rename($swap, $dest);
        }
        return ['ok' => false, 'error' => 'Rollback failed. The current copy was kept.'];
    }
    if (is_dir($swap)) {
        ashwa_rrmdir($swap);
    }
    $json = is_file($dest . '/plugin.json') ? json_decode((string)file_get_contents($dest . '/plugin.json'), true) : [];
    if (is_array($json) && ashwa_plugin_by_slug($slug)) {
        ashwa_exec(
            'UPDATE `' . ashwa_plugins_table() . '` SET name=?, description=?, version=?, author=? WHERE slug=?',
            [
                ashwa_str((string)($json['name'] ?? $slug), 160),
                ashwa_str((string)($json['description'] ?? ''), 600),
                ashwa_str((string)($json['version'] ?? '1.0.0'), 40) ?: '1.0.0',
                ashwa_str((string)($json['author'] ?? ''), 120),
                $slug,
            ]
        );
    }
    return ['ok' => true];
}
