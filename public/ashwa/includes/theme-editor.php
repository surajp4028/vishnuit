<?php
declare(strict_types=1);

/**
 * Theme code editor. Seller can read and save text files inside an installed theme.
 * Extra PHP from Code & CSS is stored in functions.php between markers and runs with the theme.
 */

const ASHWA_FN_MARK_START = '/* ASHWA:CUSTOM_FUNCTIONS */';
const ASHWA_FN_MARK_END = '/* /ASHWA:CUSTOM_FUNCTIONS */';

function ashwa_theme_editor_extensions(): array
{
    return ['php', 'css', 'js', 'json', 'svg', 'html', 'htm', 'txt', 'md', 'scss', 'liquid'];
}

function ashwa_theme_editor_rel_ok(string $rel): bool
{
    $rel = str_replace('\\', '/', $rel);
    if ($rel === '' || str_contains($rel, "\0") || str_starts_with($rel, '/') || str_contains($rel, '..')) {
        return false;
    }
    if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9_./-]{0,180}$#', $rel)) {
        return false;
    }
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    return in_array($ext, ashwa_theme_editor_extensions(), true);
}

function ashwa_theme_editor_root(string $slug): ?string
{
    if (!ashwa_theme_slug_ok($slug) || !ashwa_theme_metadata($slug)) {
        return null;
    }
    $root = realpath(ashwa_theme_dir($slug));
    $themes = realpath(ashwa_themes_dir());
    if ($root === false || $themes === false || !str_starts_with($root, $themes . DIRECTORY_SEPARATOR)) {
        return null;
    }
    return $root;
}

/** @return list<string> paths relative to the theme root */
function ashwa_theme_editor_files(string $slug): array
{
    $root = ashwa_theme_editor_root($slug);
    if ($root === null || !is_dir($root)) {
        return [];
    }
    $out = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($it as $file) {
        if (!$file->isFile()) {
            continue;
        }
        $full = $file->getPathname();
        $rel = ltrim(str_replace('\\', '/', substr($full, strlen($root))), '/');
        if ($rel === '' || !ashwa_theme_editor_rel_ok($rel)) {
            continue;
        }
        if ($file->getSize() > 700000) {
            continue;
        }
        $out[] = $rel;
        if (count($out) >= 400) {
            break;
        }
    }
    sort($out, SORT_STRING);
    return $out;
}

function ashwa_theme_editor_path(string $slug, string $rel, bool $create = false): ?string
{
    $rel = str_replace('\\', '/', $rel);
    $root = ashwa_theme_editor_root($slug);
    if ($root === null || !ashwa_theme_editor_rel_ok($rel)) {
        return null;
    }
    $full = $root . '/' . $rel;
    $real = realpath($full);
    if ($real !== false) {
        if (!is_file($real) || (!str_starts_with($real, $root . DIRECTORY_SEPARATOR))) {
            return null;
        }
        return $real;
    }
    if (!$create) {
        return null;
    }
    $parent = realpath(dirname($full));
    if ($parent === false || ($parent !== $root && !str_starts_with($parent, $root . DIRECTORY_SEPARATOR))) {
        return null;
    }
    return $full;
}

function ashwa_php_lint(string $code): ?string
{
    if (!str_contains($code, '<?')) {
        $code = "<?php\n" . $code;
    }
    try {
        token_get_all($code, TOKEN_PARSE);
    } catch (ParseError $e) {
        $line = $e->getLine();
        return 'PHP syntax error' . ($line > 0 ? ' on line ' . $line : '') . ': ' . $e->getMessage();
    }
    return null;
}

/** @return array{ok:bool,error?:string} */
function ashwa_theme_editor_save(string $slug, string $rel, string $body): array
{
    if (strlen($body) > 700000) {
        return ['ok' => false, 'error' => 'That file is too large to save here.'];
    }
    $path = ashwa_theme_editor_path($slug, $rel);
    if ($path === null) {
        return ['ok' => false, 'error' => 'That file is not in this theme.'];
    }
    if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) === 'php') {
        $lint = ashwa_php_lint($body);
        if ($lint !== null) {
            return ['ok' => false, 'error' => $lint];
        }
    }
    $body = str_replace(["\r\n", "\r"], "\n", $body);
    $tmp = $path . '.tmpwrite';
    if (file_put_contents($tmp, $body) === false) {
        @unlink($tmp);
        return ['ok' => false, 'error' => 'Could not write the file. The theme folder needs to be writable.'];
    }
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        return ['ok' => false, 'error' => 'Could not save the file.'];
    }
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string,file?:string} */
function ashwa_theme_editor_create(string $slug, string $rel): array
{
    $rel = str_replace('\\', '/', trim($rel));
    if (ashwa_theme_editor_path($slug, $rel) !== null) {
        return ['ok' => false, 'error' => 'That file already exists.'];
    }
    $path = ashwa_theme_editor_path($slug, $rel, true);
    if ($path === null) {
        return ['ok' => false, 'error' => 'Use a file inside this theme, like template-parts/extra.php.'];
    }
    $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
    $body = $ext === 'php' ? "<?php\ndeclare(strict_types=1);\n" : '';
    if (file_put_contents($path, $body) === false) {
        return ['ok' => false, 'error' => 'Could not create the file.'];
    }
    return ['ok' => true, 'file' => $rel];
}

function ashwa_theme_custom_functions(string $slug): string
{
    $path = ashwa_theme_editor_path($slug, 'functions.php');
    if ($path === null) {
        return '';
    }
    $src = (string)file_get_contents($path);
    $start = preg_quote(ASHWA_FN_MARK_START, '#');
    $end = preg_quote(ASHWA_FN_MARK_END, '#');
    if (!preg_match('#' . $start . '\n?(.*?)\n?' . $end . '#s', $src, $m)) {
        return '';
    }
    return (string)$m[1];
}

/** @return array{ok:bool,error?:string} */
function ashwa_theme_custom_functions_save(string $slug, string $code): array
{
    $path = ashwa_theme_editor_path($slug, 'functions.php');
    if ($path === null) {
        return ['ok' => false, 'error' => 'This theme has no functions.php.'];
    }
    $code = str_replace(["\r\n", "\r"], "\n", $code);
    $code = preg_replace('/^\s*<\?php\s*/', '', $code) ?? $code;
    $code = preg_replace('/\s*\?>\s*$/', '', $code) ?? $code;
    $code = str_replace([ASHWA_FN_MARK_START, ASHWA_FN_MARK_END], '', $code);
    $code = trim($code);
    if ($code !== '') {
        $lint = ashwa_php_lint("<?php\n" . $code);
        if ($lint !== null) {
            return ['ok' => false, 'error' => $lint];
        }
    }
    $src = str_replace(["\r\n", "\r"], "\n", (string)file_get_contents($path));
    $start = preg_quote(ASHWA_FN_MARK_START, '#');
    $end = preg_quote(ASHWA_FN_MARK_END, '#');
    $pattern = '#\n?' . $start . '\n?.*?\n?' . $end . '\n?#s';
    $src = preg_replace($pattern, "\n", $src) ?? $src;
    $src = rtrim($src) . "\n";
    if ($code !== '') {
        $src .= "\n" . ASHWA_FN_MARK_START . "\n" . $code . "\n" . ASHWA_FN_MARK_END . "\n";
    }
    $lint = ashwa_php_lint($src);
    if ($lint !== null) {
        return ['ok' => false, 'error' => $lint];
    }
    return ashwa_theme_editor_save($slug, 'functions.php', $src);
}

function ashwa_theme_editor_protected(string $rel): bool
{
    return in_array($rel, ['style.css', 'functions.php', 'header.php', 'footer.php', 'index.php', 'theme.json'], true);
}

/** @return list<string> */
function ashwa_theme_editor_dirs(string $slug): array
{
    $root = ashwa_theme_editor_root($slug);
    if ($root === null) {
        return [];
    }
    $out = [];
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $file) {
        if (!$file->isDir()) {
            continue;
        }
        $rel = ltrim(str_replace('\\', '/', substr($file->getPathname(), strlen($root))), '/');
        if ($rel === '' || str_contains($rel, '..') || !preg_match('#^[A-Za-z0-9][A-Za-z0-9_./-]{0,120}$#', $rel)) {
            continue;
        }
        $out[] = $rel;
    }
    sort($out, SORT_STRING);
    return $out;
}

/**
 * @param list<string> $files
 * @param list<string> $dirs
 * @return array{dirs:array<string,array<string,mixed>>,files:list<array{name:string,path:string}>}
 */
function ashwa_theme_editor_tree(array $files, array $dirs): array
{
    $root = ['dirs' => [], 'files' => []];
    foreach ($dirs as $dir) {
        $node = &$root;
        $acc = '';
        foreach (explode('/', $dir) as $part) {
            $acc = $acc === '' ? $part : $acc . '/' . $part;
            if (!isset($node['dirs'][$part])) {
                $node['dirs'][$part] = ['path' => $acc, 'dirs' => [], 'files' => []];
            }
            $node = &$node['dirs'][$part];
        }
        unset($node);
    }
    foreach ($files as $rel) {
        $parts = explode('/', $rel);
        $name = array_pop($parts);
        $node = &$root;
        $acc = '';
        foreach ($parts as $part) {
            $acc = $acc === '' ? $part : $acc . '/' . $part;
            if (!isset($node['dirs'][$part])) {
                $node['dirs'][$part] = ['path' => $acc, 'dirs' => [], 'files' => []];
            }
            $node = &$node['dirs'][$part];
        }
        $node['files'][] = ['name' => (string)$name, 'path' => $rel];
        unset($node);
    }
    return $root;
}

/** @return array{ok:bool,error?:string} */
function ashwa_theme_editor_delete(string $slug, string $rel): array
{
    if (ashwa_theme_editor_protected($rel)) {
        return ['ok' => false, 'error' => 'This file keeps the theme working, so it stays.'];
    }
    $path = ashwa_theme_editor_path($slug, $rel);
    $root = ashwa_theme_editor_root($slug);
    if ($path === null || $root === null) {
        return ['ok' => false, 'error' => 'That file is not in this theme.'];
    }
    if (!@unlink($path)) {
        return ['ok' => false, 'error' => 'Could not delete the file.'];
    }
    $dir = dirname($path);
    while ($dir !== $root && str_starts_with($dir, $root . DIRECTORY_SEPARATOR)) {
        $left = array_diff(scandir($dir) ?: [], ['.', '..']);
        if ($left !== []) {
            break;
        }
        if (!@rmdir($dir)) {
            break;
        }
        $dir = dirname($dir);
    }
    return ['ok' => true];
}

/** @return array{ok:bool,error?:string} */
function ashwa_theme_editor_mkdir(string $slug, string $rel): array
{
    $rel = trim(str_replace('\\', '/', $rel), '/');
    $root = ashwa_theme_editor_root($slug);
    if ($root === null || $rel === '' || str_contains($rel, '..') || !preg_match('#^[A-Za-z0-9][A-Za-z0-9_/-]{0,80}$#', $rel)) {
        return ['ok' => false, 'error' => 'Use a folder name like template-parts/blocks.'];
    }
    $parentRel = str_contains($rel, '/') ? dirname($rel) : '';
    $parent = $parentRel === '' ? $root : realpath($root . '/' . $parentRel);
    if ($parent === false || ($parent !== $root && !str_starts_with($parent, $root . DIRECTORY_SEPARATOR))) {
        return ['ok' => false, 'error' => 'Create the parent folder first.'];
    }
    $full = $root . '/' . $rel;
    if (is_dir($full)) {
        return ['ok' => false, 'error' => 'That folder already exists.'];
    }
    if (!@mkdir($full, 0775, true)) {
        return ['ok' => false, 'error' => 'Could not create the folder.'];
    }
    return ['ok' => true];
}
