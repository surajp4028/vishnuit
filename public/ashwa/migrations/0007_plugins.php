<?php
declare(strict_types=1);

/** Installed plugins: title, description, version, and active or inactive. */
return static function (PDO $db, string $prefix): void {
    $db->exec("CREATE TABLE IF NOT EXISTS `{$prefix}plugins` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `slug` VARCHAR(80) NOT NULL,
        `name` VARCHAR(160) NOT NULL,
        `description` VARCHAR(600) NOT NULL DEFAULT '',
        `version` VARCHAR(40) NOT NULL DEFAULT '1.0.0',
        `author` VARCHAR(120) NOT NULL DEFAULT '',
        `status` VARCHAR(20) NOT NULL DEFAULT 'inactive',
        `installed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `slug` (`slug`),
        KEY `status` (`status`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
