<?php
declare(strict_types=1);

/** Upgrade log shown in Seller → Tools. */
return static function (PDO $db, string $prefix): void {
    $db->exec("CREATE TABLE IF NOT EXISTS `{$prefix}update_history` (
        `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        `from_version` VARCHAR(32) NOT NULL,
        `to_version` VARCHAR(32) NOT NULL,
        `status` VARCHAR(16) NOT NULL,
        `changelog` TEXT NULL,
        `error` TEXT NULL,
        `migrations` TEXT NULL,
        `started_at` DATETIME NOT NULL,
        `finished_at` DATETIME NULL,
        KEY `started_at` (`started_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
