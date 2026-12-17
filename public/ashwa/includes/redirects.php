<?php
declare(strict_types=1);

function ashwa_url_redirects_table(): string
{
    return ashwa_table('url_redirects');
}

function ashwa_url_redirect_add(string $fromPath, string $toPath, int $code = 301): void
{
    $fromPath = trim($fromPath, '/');
    $toPath = trim($toPath, '/');
    if ($fromPath === '' || $toPath === '' || $fromPath === $toPath) {
        return;
    }
    $t = ashwa_url_redirects_table();
    try {
        ashwa_exec(
            "INSERT INTO `{$t}` (from_path, to_path, code) VALUES (?,?,?)
             ON DUPLICATE KEY UPDATE to_path=VALUES(to_path), code=VALUES(code)",
            [$fromPath, $toPath, $code]
        );
        ashwa_exec("UPDATE `{$t}` SET to_path=? WHERE to_path=?", [$toPath, $fromPath]);
    } catch (Throwable $e) {
        error_log('[ashwa redirect] ' . $e->getMessage());
    }
}

function ashwa_url_redirect_serve(string $path): bool
{
    $path = trim($path, '/');
    if ($path === '') {
        return false;
    }
    try {
        $row = ashwa_fetch(
            'SELECT to_path, code FROM `' . ashwa_url_redirects_table() . '` WHERE from_path=? LIMIT 1',
            [$path]
        );
    } catch (Throwable) {
        return false;
    }
    if (!$row) {
        return false;
    }
    $code = (int)($row['code'] ?? 301);
    if ($code !== 302) {
        $code = 301;
    }
    ashwa_redirect(ashwa_url((string)$row['to_path']), $code);
    return true;
}
