<?php
declare(strict_types=1);

/** Soft-delete trash + many categories per product. */
return static function (PDO $db, string $prefix): void {
    $products = $prefix . 'products';
    $cols = $db->query("SHOW COLUMNS FROM `{$products}`")->fetchAll(PDO::FETCH_ASSOC);
    $names = array_column($cols, 'Field');
    if (!in_array('trashed_at', $names, true)) {
        $db->exec("ALTER TABLE `{$products}` ADD COLUMN `trashed_at` DATETIME NULL AFTER `status`, ADD KEY `trashed_at` (`trashed_at`)");
    }
    foreach ($cols as $c) {
        if (($c['Field'] ?? '') === 'status') {
            $type = strtolower((string)($c['Type'] ?? ''));
            if ($type !== '' && !preg_match('/varchar\((?:1[5-9]|[2-9][0-9]|[1-9][0-9]{2,})\)/', $type)) {
                $db->exec("ALTER TABLE `{$products}` MODIFY `status` VARCHAR(20) NOT NULL DEFAULT 'active'");
            }
            break;
        }
    }

    $pc = $prefix . 'product_categories';
    $db->exec("CREATE TABLE IF NOT EXISTS `{$pc}` (
        `product_id` BIGINT UNSIGNED NOT NULL,
        `category_id` BIGINT UNSIGNED NOT NULL,
        PRIMARY KEY (`product_id`, `category_id`),
        KEY `category_id` (`category_id`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // Backfill junction from legacy single category_id.
    $db->exec(
        "INSERT IGNORE INTO `{$pc}` (`product_id`, `category_id`)
         SELECT `id`, `category_id` FROM `{$products}`
         WHERE `category_id` IS NOT NULL AND `category_id` > 0"
    );
};
