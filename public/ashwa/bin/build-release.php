<?php
declare(strict_types=1);

/**
 * Build the release zip to upload in vishnuit.co.in → Admin → Ashwa Releases.
 *
 *   php bin/build-release.php            → dist/ashwa-<ASHWA_VERSION>.zip
 *   php bin/build-release.php /tmp/out   → /tmp/out/ashwa-<ASHWA_VERSION>.zip
 *
 * Bump ASHWA_VERSION in includes/bootstrap.php first. Never packs config/ashwa-config.php,
 * storage/, public/uploads/ or dev files — a release only carries code.
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$root = dirname(__DIR__);
$boot = (string)file_get_contents($root . '/includes/bootstrap.php');
if (!preg_match("/define\\('ASHWA_VERSION',\\s*'(\\d+\\.\\d+\\.\\d+)'\\)/", $boot, $m)) {
    fwrite(STDERR, "ASHWA_VERSION not found in includes/bootstrap.php\n");
    exit(1);
}
$version = $m[1];
$outDir = rtrim($argv[1] ?? $root . '/dist', '/');
@mkdir($outDir, 0775, true);
$out = $outDir . '/ashwa-' . $version . '.zip';
@unlink($out);

$skip = [
    'config/ashwa-config.php',
    'storage',
    'public/uploads',
    'dist',
    '.git',
    '.env',
    '.DS_Store',
    'builder', // runtime uses public/builder/*.js — src/node_modules not shipped
    'node_modules',
];
// Drop duplicate theme covers under public/themes (themes/roar is canonical). Never ship stray zips there.
$skipFiles = [
    'public/themes/roar/screenshot.png',
    'public/themes/roar/screenshot.jpg',
    'public/themes/testing.zip',
];
$isSkipped = static function (string $rel) use ($skip, $skipFiles): bool {
    if (basename($rel) === '.DS_Store' || str_ends_with($rel, '.log')) {
        return true;
    }
    if (in_array($rel, $skipFiles, true)) {
        return true;
    }
    foreach ($skip as $s) {
        if ($rel === $s || str_starts_with($rel, $s . '/')) {
            return true;
        }
    }
    return false;
};

$zip = new ZipArchive();
if ($zip->open($out, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    fwrite(STDERR, "Cannot write {$out}\n");
    exit(1);
}
$n = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
foreach ($it as $f) {
    $rel = substr($f->getPathname(), strlen($root) + 1);
    if ($isSkipped($rel)) {
        continue;
    }
    if ($f->isDir()) {
        $zip->addEmptyDir('ashwa/' . $rel);
    } else {
        $zip->addFile($f->getPathname(), 'ashwa/' . $rel);
        $n++;
    }
}
// Empty folders a fresh install needs (an update never writes into them).
foreach (['storage', 'public/uploads'] as $d) {
    $zip->addFromString('ashwa/' . $d . '/.gitkeep', '');
}
// Backups, update files and mail logs must never be downloadable, even without mod_rewrite.
$zip->addFromString('ashwa/storage/.htaccess', "Require all denied\n");
foreach (['ashwa/config/', 'ashwa/storage/', 'ashwa/public/uploads/'] as $dirName) {
    $zip->addEmptyDir(rtrim($dirName, '/'));
    $zip->setExternalAttributesName($dirName, ZipArchive::OPSYS_UNIX, 040755 << 16);
}
$zip->addFromString(
    'ashwa/public/uploads/.htaccess',
    "php_flag engine off\n<FilesMatch \\.(?i:php\\d?|phtml|phar)$>\n  Require all denied\n</FilesMatch>\n"
);
$zip->close();

printf("Ashwa %s → %s\n%d files · %s KB · sha256 %s\n", $version, $out, $n, number_format(filesize($out) / 1024, 1), hash_file('sha256', $out));
