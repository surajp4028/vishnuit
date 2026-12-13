<?php
declare(strict_types=1);

/**
 * Active-theme loader. Storefront templates resolve from /themes/{slug}
 * before the legacy templates/ path, which stays as a stub.
 */

function ashwa_themes_dir(): string
{
    return ASHWA_ROOT . '/themes';
}

function ashwa_theme_slug_ok(string $slug): bool
{
    return (bool)preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $slug);
}

function ashwa_theme_dir(string $slug): string
{
    return ashwa_themes_dir() . '/' . $slug;
}

/** @return array<string,mixed>|null */
function ashwa_theme_metadata(string $slug): ?array
{
    if (!ashwa_theme_slug_ok($slug)) {
        return null;
    }
    $file = ashwa_theme_dir($slug) . '/theme.json';
    if (!is_file($file)) {
        return null;
    }
    $data = json_decode((string)file_get_contents($file), true);
    if (!is_array($data) || (string)($data['slug'] ?? $slug) === '') {
        return null;
    }
    $data['slug'] = $slug;
    return $data;
}

/** Theme features declared in theme.json "supports". Missing means the theme does not have it. */
function ashwa_theme_supports(string $feature, ?string $slug = null): bool
{
    $slug = $slug ?? (function_exists('ashwa_active_theme') ? ashwa_active_theme() : 'vega');
    $meta = ashwa_theme_metadata($slug);
    $supports = is_array($meta) ? ($meta['supports'] ?? []) : [];
    if (!is_array($supports)) {
        return false;
    }
    if (array_is_list($supports)) {
        return in_array($feature, $supports, true);
    }
    return !empty($supports[$feature]);
}

/** @return list<array<string,mixed>> */
function ashwa_installed_themes(): array
{
    $dir = ashwa_themes_dir();
    if (!is_dir($dir)) {
        return [];
    }
    $out = [];
    foreach (scandir($dir) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $meta = ashwa_theme_metadata($name);
        if ($meta) {
            $out[] = $meta;
        }
    }
    usort($out, static fn(array $a, array $b): int => strcmp((string)$a['name'], (string)$b['name']));
    return $out;
}

function ashwa_theme_screenshot_url(array $theme): string
{
    $slug = (string)($theme['slug'] ?? '');
    $file = basename((string)($theme['screenshot'] ?? 'screenshot.png'));
    if ($file === '' || $file === '.' || $file === '..') {
        $file = 'screenshot.png';
    }
    $public = ASHWA_ROOT . '/public/themes/' . $slug . '/' . $file;
    if ($slug !== '' && ashwa_theme_slug_ok($slug) && is_file($public)) {
        return ashwa_url('themes/' . $slug . '/' . $file) . '?v=' . filemtime($public);
    }
    return $slug === 'vega' ? ashwa_asset('img/roar-mark.png') : ashwa_asset('img/ashwa-mark.png');
}

/** Square company/theme icon for cards and directory chips. */
function ashwa_theme_icon_url(array $theme): string
{
    $slug = (string)($theme['slug'] ?? '');
    $file = basename((string)($theme['icon'] ?? 'icon.png'));
    if ($file === '' || $file === '.' || $file === '..') {
        $file = 'icon.png';
    }
    $public = ASHWA_ROOT . '/public/themes/' . $slug . '/' . $file;
    if ($slug !== '' && ashwa_theme_slug_ok($slug) && is_file($public)) {
        return ashwa_url('themes/' . $slug . '/' . $file) . '?v=' . filemtime($public);
    }
    if ($slug === 'vega') {
        return ashwa_asset('img/roar-mark.png');
    }
    return ashwa_theme_screenshot_url($theme);
}

function ashwa_active_theme(): string
{
    $slug = 'vega';
    try {
        $stored = (string)ashwa_option('active_theme', 'vega');
        if ($stored !== '' && ashwa_theme_metadata($stored)) {
            $slug = $stored;
        }
    } catch (Throwable) {
        $slug = 'vega';
    }
    return $slug;
}

function ashwa_theme_boot(): void
{
    if (!function_exists('ashwa_is_installed') || !ashwa_is_installed()) {
        return;
    }
    if (!ashwa_theme_metadata('vega')) {
        return;
    }
    try {
        $current = (string)ashwa_option('active_theme', '');
        if ($current === '' || !ashwa_theme_metadata($current)) {
            ashwa_option_set('active_theme', 'vega');
        }
    } catch (Throwable) {
        // Options table is not ready during install.
    }
    $slug = ashwa_active_theme();
    $functions = ashwa_theme_dir($slug) . '/functions.php';
    if (is_file($functions)) {
        require_once $functions;
    }
    ashwa_do_action('ashwa_after_setup_theme', $slug);
}

/**
 * Template hierarchy for a legacy view name (templates/store/home → store/home).
 *
 * @return list<string> paths relative to the theme root
 */
function ashwa_theme_candidates(string $view): array
{
    $map = [
        'store/home' => ['front-page.php', 'page.php', 'index.php'],
        // No theme file on purpose → falls through to templates/store/home-welcome.php
        'store/home-welcome' => ['home-welcome.php'],
        'store/cms-page' => ['page.php', 'index.php'],
        'store/page' => ['template-parts/text-page.php', 'page.php', 'index.php'],
        'store/news' => ['home.php', 'archive.php', 'index.php'],
        'store/news-post' => ['single.php', 'index.php'],
        'store/404' => ['404.php', 'index.php'],
        'store/shop' => ['archive-product.php', 'archive.php', 'index.php'],
        'store/product' => ['single-product.php', 'single.php', 'index.php'],
        'store/cart' => ['template-parts/cart.php', 'page.php', 'index.php'],
        'store/about' => ['template-parts/about.php', 'page.php', 'index.php'],
        'store/contact' => ['template-parts/contact.php', 'page.php', 'index.php'],
        'store/account' => ['template-parts/account.php', 'page.php', 'index.php'],
        'store/login' => ['template-parts/login.php', 'index.php'],
        'store/register' => ['template-parts/register.php', 'index.php'],
        'store/forgot-password' => ['template-parts/forgot-password.php', 'index.php'],
        'store/order-done' => ['template-parts/order-done.php', 'page.php', 'index.php'],
        'store/track' => ['template-parts/track.php', 'page.php', 'index.php'],
    ];
    return $map[$view] ?? ['index.php'];
}

function ashwa_locate_template(string $view): string
{
    $root = ashwa_theme_dir(ashwa_active_theme());
    if (is_dir($root)) {
        foreach (ashwa_theme_candidates($view) as $rel) {
            $path = $root . '/' . $rel;
            if (is_file($path)) {
                return $path;
            }
        }
    }
    return ASHWA_ROOT . '/templates/' . $view . '.php';
}

/**
 * Active theme and the last remaining theme cannot be deleted.
 *
 * @return array{ok:bool,error?:string}
 */
function ashwa_theme_delete(string $slug): array
{
    if (!ashwa_theme_slug_ok($slug) || !ashwa_theme_metadata($slug)) {
        return ['ok' => false, 'error' => 'That theme is not installed.'];
    }
    $installed = ashwa_installed_themes();
    if ($slug === 'vega') {
        return ['ok' => false, 'error' => 'Roar is the built-in theme and cannot be deleted.'];
    }
    if (count($installed) <= 1) {
        return ['ok' => false, 'error' => 'The only installed theme cannot be deleted.'];
    }
    if ($slug === ashwa_active_theme()) {
        return ['ok' => false, 'error' => 'The active theme cannot be deleted. Activate another theme first.'];
    }
    $dir = ashwa_theme_dir($slug);
    $real = realpath($dir);
    $themes = realpath(ashwa_themes_dir());
    if ($real === false || $themes === false || !str_starts_with($real, $themes . DIRECTORY_SEPARATOR)) {
        return ['ok' => false, 'error' => 'Theme path is not inside the themes directory.'];
    }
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
    if (!@rmdir($real)) {
        return ['ok' => false, 'error' => 'Could not remove the theme directory.'];
    }
    ashwa_theme_remove_public_shot($slug);
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function ashwa_theme_activate(string $slug): array
{
    if (!ashwa_theme_slug_ok($slug) || !ashwa_theme_metadata($slug)) {
        return ['ok' => false, 'error' => 'That theme is not installed.'];
    }
    $dir = ashwa_theme_dir($slug);
    if (!is_file($dir . '/header.php') || !is_file($dir . '/footer.php')) {
        return ['ok' => false, 'error' => 'This theme needs a header.php and a footer.php.'];
    }
    ashwa_option_set('active_theme', $slug);
    return ['ok' => true];
}

function ashwa_theme_force_remove(string $slug): void
{
    if (!ashwa_theme_slug_ok($slug) || $slug === 'vega' || $slug === ashwa_active_theme()) {
        return;
    }
    if (ashwa_theme_metadata($slug)) {
        ashwa_theme_delete($slug);
        return;
    }
    $dir = ashwa_theme_dir($slug);
    $real = realpath($dir);
    $themes = realpath(ashwa_themes_dir());
    if ($real === false || $themes === false || !str_starts_with($real, $themes . DIRECTORY_SEPARATOR)) {
        return;
    }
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
    ashwa_theme_remove_public_shot($slug);
}

function ashwa_theme_remove_public_shot(string $slug): void
{
    if (!ashwa_theme_slug_ok($slug)) {
        return;
    }
    $dir = ASHWA_ROOT . '/public/themes/' . $slug;
    $real = realpath($dir);
    $root = realpath(ASHWA_ROOT . '/public/themes');
    if ($real === false || $root === false || !str_starts_with($real, $root . DIRECTORY_SEPARATOR)) {
        return;
    }
    foreach (scandir($real) ?: [] as $name) {
        if ($name === '.' || $name === '..') {
            continue;
        }
        $path = $real . '/' . $name;
        if (is_file($path)) {
            @unlink($path);
        }
    }
    @rmdir($real);
}

/** @return array<string,mixed> */
function ashwa_theme_mods(?string $slug = null): array
{
    $slug = $slug ?? ashwa_active_theme();
    if (!ashwa_theme_slug_ok($slug)) {
        return [];
    }
    $raw = ashwa_option('theme_mods_' . $slug, []);
    return is_array($raw) ? $raw : [];
}

/** @param array<string,mixed> $mods */
function ashwa_theme_mods_save(string $slug, array $mods): void
{
    if (!ashwa_theme_slug_ok($slug) || $slug === 'vega') {
        return;
    }
    ashwa_option_set('theme_mods_' . $slug, $mods);
}

function ashwa_theme_slug_from_name(string $name): string
{
    $slug = strtolower($name);
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim(substr($slug, 0, 40), '-');
}

/** @return array<string,string>|null */
function ashwa_theme_style_meta(string $css): ?array
{
    if (!preg_match('#/\*(.*?)\*/#s', $css, $block)) {
        return null;
    }
    if (!preg_match('/^\s*Theme Name:\s*(.+)$/mi', $block[1], $name)) {
        return null;
    }
    $rules = trim(substr($css, strlen($block[0])));
    if (!preg_match('/[.#a-z][^{]*\{[^}]+\}/i', $rules)) {
        return null;
    }
    $out = ['Theme Name' => trim($name[1])];
    foreach (['Version', 'Author', 'Description', 'Text Domain'] as $key) {
        if (preg_match('/^\s*' . preg_quote($key, '/') . ':\s*(.+)$/mi', $block[1], $hit)) {
            $out[$key] = trim($hit[1]);
        }
    }
    return $out;
}

/**
 * @param array<string,mixed> $file
 * @return array{ok:bool,error?:string,slug?:string}
 */
function ashwa_theme_install_upload(array $file): array
{
    if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Choose a theme zip to upload.'];
    }
    $tmp = (string)($file['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return ['ok' => false, 'error' => 'Upload did not arrive.'];
    }
    $orig = strtolower((string)($file['name'] ?? ''));
    if (!str_ends_with($orig, '.zip')) {
        return ['ok' => false, 'error' => 'Upload a .zip theme.'];
    }
    return ashwa_theme_install_zip($tmp, (int)($file['size'] ?? 0));
}

/** @return array{ok:bool,error?:string,slug?:string} */
function ashwa_theme_install_zip(string $tmp, int $size = 0): array
{
    if ($size < 1 && is_file($tmp)) {
        $size = (int)filesize($tmp);
    }
    if ($size < 32 || $size > 20 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Theme zip must be under 20 MB.'];
    }
    if (!class_exists('ZipArchive')) {
        return ['ok' => false, 'error' => 'Zip support is not available on this server.'];
    }
    $zip = new ZipArchive();
    if ($zip->open($tmp) !== true) {
        return ['ok' => false, 'error' => 'That zip could not be opened.'];
    }
    $styleName = '';
    $styleMeta = null;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if ($name === '' || str_contains($name, '..') || str_starts_with($name, '/')) {
            $zip->close();
            return ['ok' => false, 'error' => 'The zip contains an unsafe path.'];
        }
        if (preg_match('#^(?:[^/]+/)?style\.css$#', $name)) {
            $css = $zip->getFromName($name);
            $parsed = is_string($css) ? ashwa_theme_style_meta($css) : null;
            if ($parsed && ($styleName === '' || substr_count($name, '/') < substr_count($styleName, '/'))) {
                $styleName = $name;
                $styleMeta = $parsed;
            }
        }
    }
    if ($styleName === '' || !is_array($styleMeta)) {
        $zip->close();
        return ['ok' => false, 'error' => 'A theme needs style.css with a Theme Name and real CSS, the same way WordPress does. Nothing was installed.'];
    }
    $rootInZip = str_contains($styleName, '/') ? dirname($styleName) : '';
    $prefix = $rootInZip === '' ? '' : $rootInZip . '/';
    $need = ['style.css', 'index.php', 'functions.php', 'header.php', 'footer.php', 'screenshot.png'];
    $missing = [];
    foreach ($need as $rel) {
        if ($zip->locateName($prefix . $rel) === false) {
            $missing[] = $rel;
        }
    }
    if ($missing) {
        $zip->close();
        return ['ok' => false, 'error' => 'Theme was not installed. Still missing: ' . implode(', ', $missing) . '.'];
    }
    $jsonRaw = $zip->getFromName($prefix . 'theme.json');
    $meta = is_string($jsonRaw) ? json_decode($jsonRaw, true) : null;
    if (!is_array($meta)) {
        $meta = [];
    }
    $title = ashwa_str((string)($styleMeta['Theme Name'] ?? ''), 160);
    $slug = strtolower(ashwa_str((string)($meta['slug'] ?? ($styleMeta['Text Domain'] ?? '')), 40));
    if (!ashwa_theme_slug_ok($slug)) {
        $slug = ashwa_theme_slug_from_name($title);
    }
    if (!ashwa_theme_slug_ok($slug) || $title === '') {
        $zip->close();
        return ['ok' => false, 'error' => 'style.css needs a Theme Name that can become the theme folder name.'];
    }
    $meta['name'] = $title;
    $meta['slug'] = $slug;
    $meta['version'] = ashwa_str((string)($meta['version'] ?? ($styleMeta['Version'] ?? '1.0.0')), 40);
    $meta['author'] = ashwa_str((string)($meta['author'] ?? ($styleMeta['Author'] ?? '')), 160);
    $meta['description'] = ashwa_str((string)($meta['description'] ?? ($styleMeta['Description'] ?? '')), 400);
    $meta['screenshot'] = 'screenshot.png';
    if ($slug === 'vega') {
        $zip->close();
        return ['ok' => false, 'error' => 'The built-in Roar theme cannot be replaced by an upload.'];
    }
    if ($slug === ashwa_active_theme()) {
        $zip->close();
        return ['ok' => false, 'error' => 'Deactivate this theme before uploading a new copy.'];
    }
    $dest = ashwa_theme_dir($slug);
    if (is_dir($dest)) {
        $removed = ashwa_theme_delete($slug);
        if (empty($removed['ok'])) {
            $zip->close();
            return ['ok' => false, 'error' => (string)($removed['error'] ?? 'Could not replace the installed theme.')];
        }
    }
    if (!@mkdir($dest, 0755, true) && !is_dir($dest)) {
        $zip->close();
        return ['ok' => false, 'error' => 'Could not create the theme folder.'];
    }
    $allowed = ['php', 'css', 'js', 'json', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'svg', 'txt', 'woff', 'woff2'];
    $written = 0;
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = str_replace('\\', '/', (string)$zip->getNameIndex($i));
        if (str_ends_with($name, '/')) {
            continue;
        }
        $rel = $rootInZip !== '' && str_starts_with($name, $rootInZip . '/')
            ? substr($name, strlen($rootInZip) + 1)
            : ($rootInZip === '' ? $name : '');
        if ($rel === '' || str_contains($rel, '..')) {
            continue;
        }
        $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowed, true)) {
            continue;
        }
        $target = $dest . '/' . $rel;
        $parent = dirname($target);
        if (!is_dir($parent) && !@mkdir($parent, 0755, true) && !is_dir($parent)) {
            continue;
        }
        $bytes = $zip->getFromIndex($i);
        if (!is_string($bytes)) {
            continue;
        }
        if (file_put_contents($target, $bytes) !== false) {
            $written++;
        }
        if ($written > 400) {
            break;
        }
    }
    $zip->close();
    file_put_contents($dest . '/theme.json', json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
    $real = realpath($dest);
    $themes = realpath(ashwa_themes_dir());
    if ($written < 1 || $real === false || $themes === false || !str_starts_with($real, $themes . DIRECTORY_SEPARATOR) || !is_file($dest . '/theme.json') || !ashwa_theme_metadata($slug)) {
        ashwa_theme_force_remove($slug);
        return ['ok' => false, 'error' => 'The zip did not contain a usable theme.'];
    }
    if (!is_file($dest . '/header.php') || !is_file($dest . '/footer.php')) {
        ashwa_theme_force_remove($slug);
        return ['ok' => false, 'error' => 'A theme zip needs header.php and footer.php.'];
    }
    $shot = basename((string)(ashwa_theme_metadata($slug)['screenshot'] ?? 'screenshot.png'));
    $shotFile = $dest . '/' . $shot;
    if (is_file($shotFile)) {
        $pub = ASHWA_ROOT . '/public/themes/' . $slug;
        if (!is_dir($pub)) {
            @mkdir($pub, 0755, true);
        }
        @copy($shotFile, $pub . '/' . $shot);
    }
    return ['ok' => true, 'slug' => $slug];
}
