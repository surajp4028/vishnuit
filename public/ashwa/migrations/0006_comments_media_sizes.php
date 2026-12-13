<?php
declare(strict_types=1);

/** Blog comments, and a place to remember generated image sizes. */
return static function (PDO $db, string $prefix): void {
    $comments = $prefix . 'post_comments';
    $db->exec(
        "CREATE TABLE IF NOT EXISTS `{$comments}` (
          `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
          `post_id` INT UNSIGNED NOT NULL,
          `author_name` VARCHAR(80) NOT NULL,
          `author_email` VARCHAR(180) NOT NULL,
          `body` TEXT NOT NULL,
          `status` VARCHAR(20) NOT NULL DEFAULT 'pending',
          `ip` VARCHAR(45) NULL,
          `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `post_status` (`post_id`, `status`),
          KEY `status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $media = $prefix . 'media';
    $cols = [];
    try {
        $stmt = $db->query("SHOW COLUMNS FROM `{$media}`");
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $cols[strtolower((string)$row['Field'])] = true;
        }
    } catch (Throwable) {
        return;
    }
    if ($cols && empty($cols['sizes'])) {
        $db->exec("ALTER TABLE `{$media}` ADD COLUMN `sizes` TEXT NULL AFTER `kind`");
    }
};
