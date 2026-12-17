<?php
declare(strict_types=1);

// Earlier installers made these paths world-writable. Retain owner/group access
// and only change files owned by the PHP worker running this migration.
return static function (PDO $db, string $prefix): void {
    if (!function_exists('posix_geteuid')) {
        return;
    }
    foreach (['config' => 0770, 'config/ashwa-config.php' => 0660, 'storage' => 0770, 'public/uploads' => 0775] as $path => $mask) {
        $full = ASHWA_ROOT . '/' . $path;
        if (!is_link($full) && file_exists($full) && fileowner($full) === posix_geteuid()) {
            $mode = fileperms($full) & 0777;
            if (($mode & $mask) !== $mode && !chmod($full, $mode & $mask)) {
                throw new RuntimeException('Could not secure permissions for ' . $path);
            }
        }
    }
};
