<?php
declare(strict_types=1);

/** Blog & News posts for storefront /news. */
return static function (PDO $db, string $prefix): void {
    $db->exec("CREATE TABLE IF NOT EXISTS `{$prefix}posts` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `slug` VARCHAR(190) NOT NULL,
        `title` VARCHAR(255) NOT NULL,
        `category` VARCHAR(60) NOT NULL DEFAULT 'News',
        `excerpt` TEXT NULL,
        `content` MEDIUMTEXT NULL,
        `cover` VARCHAR(255) NULL,
        `published_at` DATE NOT NULL,
        `published` TINYINT(1) NOT NULL DEFAULT 1,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `slug` (`slug`),
        KEY `published_at` (`published`, `published_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
