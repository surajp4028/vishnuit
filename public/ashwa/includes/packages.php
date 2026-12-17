<?php
declare(strict_types=1);

function ashwa_archive_ok(ZipArchive $zip, int $count, int $totalLimit, int $entryLimit): bool
{
    if ($zip->numFiles < 1 || $zip->numFiles > $count) {
        return false;
    }
    $total = 0;
    $seen = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $name = (string)($stat['name'] ?? '');
        $size = (int)($stat['size'] ?? -1);
        $key = strtolower(rtrim($name, '/'));
        if ($key === '' || isset($seen[$key]) || strlen($name) > 512 || str_contains($name, '..')
            || str_contains($name, '\\') || str_contains($name, ':') || str_starts_with($name, '/')
            || str_contains('/' . $name, '/./') || str_contains($name, '//') || preg_match('/[[:cntrl:]]/', $name)
            || $size < 0 || $size > $entryLimit || ($total += $size) > $totalLimit) {
            return false;
        }
        $seen[$key] = true;
        if (!$zip->getExternalAttributesIndex($i, $os, $attributes)) {
            return false;
        }
        $type = ($attributes >> 16) & 0170000;
        if ($os === ZipArchive::OPSYS_UNIX && !in_array($type, [0, 0040000, 0100000], true)) {
            return false;
        }
    }
    return true;
}

function ashwa_stage_package(ZipArchive $zip, string $prefix, array $required): string
{
    $stage = ASHWA_ROOT . '/storage/package-' . bin2hex(random_bytes(12));
    if (!mkdir($stage, 0700)) {
        throw new RuntimeException('Could not stage package.');
    }
    $extensions = ['php', 'json', 'css', 'js', 'svg', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'txt', 'woff', 'woff2'];
    try {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'];
            if (!str_starts_with($name, $prefix) || str_ends_with($name, '/')) continue;
            $rel = substr($name, strlen($prefix));
            if (str_contains('/' . $rel, '/.') || !in_array(strtolower(pathinfo($rel, PATHINFO_EXTENSION)), $extensions, true)) continue;
            $dest = $stage . '/' . $rel;
            $dir = dirname($dest);
            if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Could not create package directory.');
            $bytes = $zip->getFromIndex($i, (int)$stat['size'] + 1);
            if (!is_string($bytes) || strlen($bytes) !== $stat['size'] || file_put_contents($dest, $bytes) !== strlen($bytes)) {
                throw new RuntimeException('Package could not be fully extracted.');
            }
        }
        foreach ($required as $file) {
            if (!is_file($stage . '/' . $file)) throw new RuntimeException('Missing package file: ' . $file);
        }
        return $stage;
    } catch (Throwable $e) {
        ashwa_rrmdir($stage);
        throw $e;
    }
}

function ashwa_package_allowed(string $kind, string $slug, string $version, string $path, ?array $catalog): bool
{
    return ashwa_package_trust_error($kind, $slug, $version, $path, $catalog) === '';
}

/**
 * Empty string means trusted. Otherwise a seller-facing reason and next step.
 */
function ashwa_package_trust_error(string $kind, string $slug, string $version, string $path, ?array $catalog): string
{
    $sha = is_file($path) ? (string)hash_file('sha256', $path) : '';
    $size = is_file($path) ? (int)filesize($path) : 0;
    $identity = ['version' => $version, 'sha256' => $sha, 'size' => $size];
    if ($catalog !== null) {
        if (($catalog['slug'] ?? '') !== $slug) {
            return 'Catalog slug does not match this zip. Download the listing again.';
        }
        if ((string)($catalog['version'] ?? '') !== $version) {
            return 'This zip is version ' . $version . ', but the catalog lists ' . (string)$catalog['version']
                . '. Install the listed version, or upload a zip that matches it.';
        }
        if ((int)($catalog['size'] ?? 0) !== $size) {
            return 'File size does not match the catalog checksum. The download was cut off — retry the install.';
        }
        if (!hash_equals((string)($catalog['sha256'] ?? ''), $sha)) {
            return 'SHA-256 does not match the catalog. Do not install this file. Re-download from the listing or pin the digest in ASHWA_TRUSTED_PACKAGES.';
        }
        if (!ashwa_package_verified($kind, $slug, $catalog)) {
            return 'Signature check failed for ' . $kind . '/' . $slug . '/' . $version
                . '. Ask the publisher for a signed build, or add this SHA-256 to ASHWA_TRUSTED_PACKAGES: ' . $sha;
        }
        return '';
    }
    if (defined('ASHWA_ALLOW_UNSIGNED_PACKAGES') && ASHWA_ALLOW_UNSIGNED_PACKAGES === true) {
        return '';
    }
    if (ashwa_package_verified($kind, $slug, $identity)) {
        return '';
    }
    return 'This zip is not independently signed. Current Ashwa is ' . ASHWA_VERSION
        . '. To install, pin ' . $kind . '/' . $slug . '/' . $version
        . ' SHA-256 ' . $sha . ' in ASHWA_TRUSTED_PACKAGES, or enable ASHWA_ALLOW_UNSIGNED_PACKAGES only on a private test shop.'
        . ' Keep the previous folder in storage if you need to roll back.';
}

function ashwa_install_catalog_item(string $kind, string $slug): array
{
    $catalog = ashwa_marketplace_catalog();
    foreach (($catalog[$kind === 'theme' ? 'themes' : 'plugins'] ?? []) as $item) {
        if (!is_array($item) || ($item['slug'] ?? '') !== $slug || !ashwa_package_verified($kind, $slug, $item)) continue;
        $tmp = tempnam(ASHWA_ROOT . '/storage', 'catalog-');
        if ($tmp === false) break;
        try {
            $res = ashwa_http_get((string)$item['zip_url'], 30, $tmp, ashwa_marketplace_manifest_url());
            if ($res['status'] !== 200 || filesize($tmp) !== (int)$item['size'] || !hash_equals($item['sha256'], hash_file('sha256', $tmp))) break;
            return $kind === 'theme' ? ashwa_theme_install_zip($tmp, filesize($tmp), $item) : ashwa_plugin_install_zip($tmp, $item);
        } finally {
            unlink($tmp);
        }
    }
    return ['ok' => false, 'error' => 'Package unavailable or untrusted. Confirm it runs on Ashwa ' . ASHWA_VERSION
        . ', that the zip SHA-256 matches the listing, and keep the previous version folder to roll back. Pin the digest in ASHWA_TRUSTED_PACKAGES if the publisher did not sign it.'];
}
