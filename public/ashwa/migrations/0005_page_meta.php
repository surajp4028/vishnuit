<?php
declare(strict_types=1);

/**
 * Advanced page options (featured visibility, SEO noindex, secondary cover, CSS class).
 */
return static function (PDO $db, string $prefix): void {
    $t = $prefix . 'pages';
    $cols = [];
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `{$t}`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cols[strtolower((string)$row['Field'])] = true;
        }
    } catch (Throwable) {
        return;
    }
    if (empty($cols['meta'])) {
        $db->exec("ALTER TABLE `{$t}` ADD COLUMN `meta` TEXT NULL AFTER `sidebar`");
    }
    if (empty($cols['cover_secondary'])) {
        $db->exec("ALTER TABLE `{$t}` ADD COLUMN `cover_secondary` VARCHAR(255) NULL AFTER `cover`");
    }
};
