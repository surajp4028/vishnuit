<?php
declare(strict_types=1);

return static function (PDO $db, string $prefix): void {
    $pages = $prefix . 'pages';
    $posts = $prefix . 'posts';
    $orders = $prefix . 'orders';
    $pagesCols = $db->query("SHOW COLUMNS FROM `{$pages}`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('builder_draft', $pagesCols, true)) {
        $db->exec("ALTER TABLE `{$pages}` ADD COLUMN `builder_draft` MEDIUMTEXT NULL AFTER `content`");
    }
    if (!in_array('builder_revisions', $pagesCols, true)) {
        $db->exec("ALTER TABLE `{$pages}` ADD COLUMN `builder_revisions` JSON NULL AFTER `builder_draft`");
    }
    try {
        $postCols = $db->query("SHOW COLUMNS FROM `{$posts}`")->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('builder_draft', $postCols, true)) {
            $db->exec("ALTER TABLE `{$posts}` ADD COLUMN `builder_draft` MEDIUMTEXT NULL AFTER `content`");
        }
        if (!in_array('builder_revisions', $postCols, true)) {
            $db->exec("ALTER TABLE `{$posts}` ADD COLUMN `builder_revisions` JSON NULL AFTER `builder_draft`");
        }
    } catch (Throwable) {
        // Posts table may not exist on a broken install.
    }
    $orderCols = $db->query("SHOW COLUMNS FROM `{$orders}`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('refunds', $orderCols, true)) {
        $db->exec("ALTER TABLE `{$orders}` ADD COLUMN `refunds` JSON NULL AFTER `pay_status`");
    }
    if (!in_array('cod_remitted', $orderCols, true)) {
        $db->exec("ALTER TABLE `{$orders}` ADD COLUMN `cod_remitted` DECIMAL(12,2) NULL AFTER `refunds`");
    }
    $db->exec("CREATE TABLE IF NOT EXISTS `{$prefix}url_redirects` (
        `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `from_path` VARCHAR(190) NOT NULL,
        `to_path` VARCHAR(255) NOT NULL,
        `code` SMALLINT UNSIGNED NOT NULL DEFAULT 301,
        `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (`id`),
        UNIQUE KEY `from_path` (`from_path`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
};
