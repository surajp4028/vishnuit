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
    $slug = $slug ?? (function_exists('ashwa_active_theme') ? ashwa_active_theme() : ASHWA_DEFAULT_THEME);
    $meta = ashwa_theme_metadata($slug);
    $supports = is_array($meta) ? ($meta['supports'] ?? []) : [];
    if (!is_array($supports)) {
        return false;
    }
    $has = static fn(string $f): bool => array_is_list($supports) ? in_array($f, $supports, true) : !empty($supports[$f]);
    // "appearance_screens" is the old all-in-one switch for the core Header, Footer and General screens.
    // Themes can now opt into each one: appearance_header, appearance_footer, appearance_general.
    if (in_array($feature, ['appearance_header', 'appearance_footer', 'appearance_general'], true) && $has('appearance_screens')) {
        return true;
    }
    return $has($feature);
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
    return $slug === ASHWA_DEFAULT_THEME ? ashwa_asset('img/roar-mark.png') : ashwa_asset('img/ashwa-mark.png');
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
    if ($slug === ASHWA_DEFAULT_THEME) {
        return ashwa_asset('img/roar-mark.png');
    }
    return ashwa_theme_screenshot_url($theme);
}

function ashwa_theme_preview_cookie(): string
{
    return 'ashwa_preview_theme';
}

/** Seller-only unpublished-theme preview with live catalog. */
function ashwa_theme_preview_slug(): ?string
{
    $user = function_exists('ashwa_current_user') ? ashwa_current_user() : null;
    if (!$user || !in_array((string)($user['role'] ?? ''), ['admin', 'seller'], true)) {
        return null;
    }
    $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
    if (str_contains($script, '/seller/')) {
        return null;
    }
    $slug = strtolower(ashwa_str((string)($_COOKIE[ashwa_theme_preview_cookie()] ?? ''), 40));
    if ($slug === '' || !ashwa_theme_slug_ok($slug) || !ashwa_theme_metadata($slug)) {
        return null;
    }
    return $slug;
}

function ashwa_theme_preview_capture(): void
{
    if (!isset($_GET['preview_theme'])) {
        return;
    }
    $user = function_exists('ashwa_current_user') ? ashwa_current_user() : null;
    if (!$user || !in_array((string)($user['role'] ?? ''), ['admin', 'seller'], true)) {
        return;
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    $name = ashwa_theme_preview_cookie();
    $slug = strtolower(ashwa_str((string)$_GET['preview_theme'], 40));
    if ($slug === '' || $slug === '0' || $slug === 'off') {
        setcookie($name, '', [
            'expires' => time() - 3600, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        unset($_COOKIE[$name]);
    } elseif (ashwa_theme_slug_ok($slug) && ashwa_theme_metadata($slug)) {
        setcookie($name, $slug, [
            'expires' => time() + 7200, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax',
        ]);
        $_COOKIE[$name] = $slug;
    }
    $qs = $_GET;
    unset($qs['preview_theme']);
    $dest = ashwa_url(ashwa_request_path());
    if ($qs) {
        $dest .= (str_contains($dest, '?') ? '&' : '?') . http_build_query($qs);
    }
    ashwa_redirect($dest);
}

function ashwa_active_theme(): string
{
    $preview = ashwa_theme_preview_slug();
    if ($preview !== null) {
        return $preview;
    }
    $slug = ASHWA_DEFAULT_THEME;
    try {
        $stored = (string)ashwa_option('active_theme', ASHWA_DEFAULT_THEME);
        if ($stored !== '' && ashwa_theme_metadata($stored)) {
            $slug = $stored;
        }
    } catch (Throwable) {
        $slug = ASHWA_DEFAULT_THEME;
    }
    return $slug;
}

function ashwa_theme_boot(): void
{
    if (!function_exists('ashwa_is_installed') || !ashwa_is_installed()) {
        return;
    }
    if (!ashwa_theme_metadata(ASHWA_DEFAULT_THEME)) {
        return;
    }
    try {
        $current = (string)ashwa_option('active_theme', '');
        if ($current === '' || !ashwa_theme_metadata($current)) {
            ashwa_option_set('active_theme', ASHWA_DEFAULT_THEME);
        }
    } catch (Throwable) {
        // Options table is not ready during install.
    }
    $slug = ashwa_active_theme();
    ashwa_add_action('ashwa_enqueue_scripts', 'ashwa_theme_settings_print_css');
    // Child theme first, then its parent (WordPress order), so a child can define a function before the parent's
    // function_exists() guard.
    foreach (ashwa_theme_chain($slug) as $theme) {
        $functions = ashwa_theme_dir($theme) . '/functions.php';
        if (is_file($functions)) {
            require_once $functions;
        }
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
    // Commerce views never fall back to page.php / single.php / index.php: those expect a CMS row or a post
    // and break cart, checkout and account. Without a theme file the core template in templates/store runs.
    $map = [
        'store/home' => ['front-page.php'],
        // No theme file on purpose → falls through to templates/store/home-welcome.php
        'store/home-welcome' => ['home-welcome.php'],
        'store/cms-page' => ['page.php', 'index.php'],
        'store/page' => ['template-parts/text-page.php', 'page.php', 'index.php'],
        'store/news' => ['home.php', 'archive.php', 'index.php'],
        'store/news-post' => ['single.php', 'index.php'],
        'store/404' => ['404.php', 'index.php'],
        'store/shop' => ['archive-product.php'],
        'store/product' => ['single-product.php'],
        'store/cart' => ['template-parts/cart.php'],
        'store/about' => ['template-parts/about.php'],
        'store/contact' => ['template-parts/contact.php'],
        'store/account' => ['template-parts/account.php'],
        'store/login' => ['template-parts/login.php'],
        'store/register' => ['template-parts/register.php'],
        'store/forgot-password' => ['template-parts/forgot-password.php'],
        'store/order-done' => ['template-parts/order-done.php'],
        'store/track' => ['template-parts/track.php'],
    ];
    return $map[$view] ?? ['index.php'];
}

/**
 * Active theme, then the parent named in its theme.json "parent" (one level, like WordPress child themes).
 *
 * @return list<string>
 */
function ashwa_theme_chain(?string $slug = null): array
{
    $slug = $slug ?? ashwa_active_theme();
    $chain = ashwa_theme_metadata($slug) ? [$slug] : [];
    $parent = ashwa_theme_parent($slug);
    if ($parent !== null) {
        $chain[] = $parent;
    }
    return $chain;
}

function ashwa_theme_parent(string $slug): ?string
{
    $meta = ashwa_theme_metadata($slug);
    $parent = is_array($meta) ? strtolower((string)($meta['parent'] ?? '')) : '';
    if ($parent === '' || $parent === $slug || !ashwa_theme_slug_ok($parent) || !ashwa_theme_metadata($parent)) {
        return null;
    }
    return $parent;
}

/**
 * Absolute path of a theme file (header.php, template-parts/product-card.php, …): active theme, its parent,
 * then the default theme. Null when none has it.
 */
function ashwa_theme_file(string $rel): ?string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || str_contains($rel, '..') || str_contains($rel, "\0")) {
        return null;
    }
    $chain = ashwa_theme_chain();
    if (!in_array(ASHWA_DEFAULT_THEME, $chain, true)) {
        $chain[] = ASHWA_DEFAULT_THEME;
    }
    foreach ($chain as $theme) {
        $path = ashwa_theme_dir($theme) . '/' . $rel;
        if (is_file($path)) {
            return $path;
        }
    }
    return null;
}

function ashwa_locate_template(string $view): string
{
    $candidates = ashwa_theme_candidates($view);
    // Each candidate in the child, then the parent; the first match wins (WordPress locate_template order).
    foreach ($candidates as $rel) {
        foreach (ashwa_theme_chain() as $theme) {
            $path = ashwa_theme_dir($theme) . '/' . $rel;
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
    if ($slug === ASHWA_DEFAULT_THEME) {
        return ['ok' => false, 'error' => 'The built-in default theme cannot be deleted.'];
    }
    foreach ($installed as $other) {
        if (ashwa_theme_parent((string)$other['slug']) === $slug) {
            return ['ok' => false, 'error' => 'Another installed theme uses this one as its parent. Delete that child theme first.'];
        }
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
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);
    setcookie(ashwa_theme_preview_cookie(), '', [
        'expires' => time() - 3600, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    unset($_COOKIE[ashwa_theme_preview_cookie()]);
    return ['ok' => true];
}

function ashwa_theme_force_remove(string $slug): void
{
    if (!ashwa_theme_slug_ok($slug) || $slug === ASHWA_DEFAULT_THEME || $slug === ashwa_active_theme()) {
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
    if (!ashwa_theme_slug_ok($slug)) {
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
function ashwa_theme_install_zip(string $tmp, int $size = 0, ?array $catalog = null): array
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
    if (!ashwa_archive_ok($zip, 400, 64 << 20, 12 << 20)) {
        $zip->close();
        return ['ok' => false, 'error' => 'Unsafe or oversized theme archive.'];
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
    if ($slug === ASHWA_DEFAULT_THEME || $slug === 'vega') {
        $zip->close();
        return ['ok' => false, 'error' => 'The built-in default theme cannot be replaced by an upload.'];
    }
    if ($slug === ashwa_active_theme()) {
        $zip->close();
        return ['ok' => false, 'error' => 'Deactivate this theme before uploading a new copy.'];
    }
    $dest = ashwa_theme_dir($slug);
    if (!ashwa_package_allowed('theme', $slug, $meta['version'], $tmp, $catalog)) {
        $zip->close();
        return ['ok' => false, 'error' => ashwa_package_trust_error('theme', $slug, $meta['version'], $tmp, $catalog)];
    }
    $stage = null;
    $previous = null;
    try {
        $stage = ashwa_stage_package($zip, $prefix, $need);
        if (file_put_contents($stage . '/theme.json', json_encode($meta, JSON_THROW_ON_ERROR)) === false) {
            throw new RuntimeException('Could not stage theme metadata.');
        }
        if (is_dir($dest)) {
            $previous = $stage . '-previous';
            if (!rename($dest, $previous)) throw new RuntimeException('Could not preserve previous theme.');
        }
        if (!rename($stage, $dest)) {
            if ($previous !== null && !rename($previous, $dest)) throw new RuntimeException('Theme recovery required in storage.');
            throw new RuntimeException('Could not install theme.');
        }
        if ($previous !== null) ashwa_rrmdir($previous);
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => $e->getMessage()];
    } finally {
        $zip->close();
        if ($stage !== null && is_dir($stage)) ashwa_rrmdir($stage);
    }
    ashwa_theme_publish_assets($slug);
    return ['ok' => true, 'slug' => $slug];
}

/** File types a theme may serve from public/themes/<slug>/. PHP and anything executable never leaves themes/. */
const ASHWA_THEME_PUBLIC_EXT = ['css', 'js', 'mjs', 'map', 'png', 'jpg', 'jpeg', 'webp', 'avif', 'gif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'otf', 'mp4', 'webm', 'json'];

/**
 * Copy a theme's screenshot, icon and assets/ folder to public/themes/<slug>/ so the web server can serve them.
 * Runs on install and lazily from ashwa_theme_asset_url(). Returns how many files were copied.
 */
function ashwa_theme_publish_assets(string $slug): int
{
    if (!ashwa_theme_slug_ok($slug)) {
        return 0;
    }
    $src = ashwa_theme_dir($slug);
    $root = realpath($src);
    if ($root === false || !is_dir($root)) {
        return 0;
    }
    $pub = ASHWA_ROOT . '/public/themes/' . $slug;
    if (!is_dir($pub) && !@mkdir($pub, 0755, true)) {
        return 0;
    }
    $meta = ashwa_theme_metadata($slug) ?? [];
    $copied = 0;
    foreach ([(string)($meta['screenshot'] ?? 'screenshot.png'), (string)($meta['icon'] ?? 'icon.png'), 'screenshot.jpg'] as $file) {
        $file = basename($file);
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if ($file !== '' && in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true) && is_file($root . '/' . $file) && !is_link($root . '/' . $file)) {
            if (!is_file($pub . '/' . $file) || filemtime($root . '/' . $file) > filemtime($pub . '/' . $file)) {
                $copied += @copy($root . '/' . $file, $pub . '/' . $file) ? 1 : 0;
            }
        }
    }
    $assets = $root . '/assets';
    if (!is_dir($assets) || is_link($assets)) {
        return $copied;
    }
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($assets, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
    foreach ($it as $item) {
        /** @var SplFileInfo $item */
        if ($item->isLink()) {
            continue;
        }
        $real = $item->getRealPath();
        if ($real === false || !str_starts_with($real, $assets . DIRECTORY_SEPARATOR)) {
            continue;
        }
        $rel = substr($real, strlen($root) + 1);
        if (str_starts_with($rel, 'assets/demo/')) {
            continue; // demo photos are read from themes/ by the importer; they don't need a public copy
        }
        $target = $pub . '/' . $rel;
        if ($item->isDir()) {
            if (!is_dir($target)) @mkdir($target, 0755, true);
            continue;
        }
        if (!in_array(strtolower($item->getExtension()), ASHWA_THEME_PUBLIC_EXT, true)) {
            continue;
        }
        if (!is_file($target) || $item->getMTime() > (int)@filemtime($target)) {
            if (!is_dir(dirname($target))) @mkdir(dirname($target), 0755, true);
            $copied += @copy($real, $target) ? 1 : 0;
        }
    }
    return $copied;
}

/**
 * Public URL of a file in the theme's assets/ folder, e.g. ashwa_theme_asset_url('css/theme.css').
 * Looks in the active theme, then its parent. Returns '' when the file does not exist.
 */
function ashwa_theme_asset_url(string $rel, ?string $slug = null): string
{
    $rel = ltrim(str_replace('\\', '/', $rel), '/');
    if ($rel === '' || str_contains($rel, '..') || !in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), ASHWA_THEME_PUBLIC_EXT, true)) {
        return '';
    }
    foreach ($slug !== null ? [$slug] : ashwa_theme_chain() as $s) {
        $source = ashwa_theme_dir($s) . '/assets/' . $rel;
        if (!is_file($source)) {
            continue;
        }
        $public = ASHWA_ROOT . '/public/themes/' . $s . '/assets/' . $rel;
        if (!is_file($public) || filemtime($source) > filemtime($public)) {
            ashwa_theme_publish_assets($s);
        }
        if (is_file($public)) {
            return ashwa_url('themes/' . $s . '/assets/' . $rel) . '?v=' . filemtime($public);
        }
    }
    return '';
}
