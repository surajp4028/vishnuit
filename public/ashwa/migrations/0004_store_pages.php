<?php
declare(strict_types=1);

/**
 * WordPress/Shopify-style store pages (About, Contact, policies, custom pages).
 */
return static function (PDO $db, string $prefix): void {
    $db->exec("CREATE TABLE IF NOT EXISTS `{$prefix}pages` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `slug` VARCHAR(190) NOT NULL,
        `title` VARCHAR(255) NOT NULL,
        `content` MEDIUMTEXT NULL,
        `excerpt` TEXT NULL,
        `status` VARCHAR(20) NOT NULL DEFAULT 'draft',
        `template` VARCHAR(40) NOT NULL DEFAULT 'default',
        `layout` VARCHAR(40) NOT NULL DEFAULT 'default',
        `is_system` TINYINT(1) NOT NULL DEFAULT 0,
        `system_key` VARCHAR(40) NULL,
        `menu_order` INT NOT NULL DEFAULT 0,
        `seo_title` VARCHAR(255) NULL,
        `seo_desc` VARCHAR(500) NULL,
        `cover` VARCHAR(255) NULL,
        `header_mode` VARCHAR(20) NOT NULL DEFAULT 'default',
        `footer_mode` VARCHAR(20) NOT NULL DEFAULT 'default',
        `sidebar` VARCHAR(20) NOT NULL DEFAULT 'none',
        `published_at` DATETIME NULL,
        `trashed_at` DATETIME NULL,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `slug` (`slug`),
        UNIQUE KEY `system_key` (`system_key`),
        KEY `status` (`status`),
        KEY `trashed_at` (`trashed_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
