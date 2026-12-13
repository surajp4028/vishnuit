<?php
declare(strict_types=1);

/** Idempotent schema patches for already-installed stores. */
function ashwa_ensure_schema(): void
{
    static $done = false;
    if ($done || !ashwa_is_installed()) {
        return;
    }
    $done = true;
    try {
        $orders = ashwa_table('orders');
        $users = ashwa_table('users');
        $cols = ashwa_fetch_all("SHOW COLUMNS FROM `{$orders}`");
        $names = array_column($cols, 'Field');
        if (!in_array('rzp_order_id', $names, true)) {
            ashwa_exec("ALTER TABLE `{$orders}` ADD COLUMN `rzp_order_id` VARCHAR(40) NULL AFTER `utr`, ADD KEY `rzp_order_id` (`rzp_order_id`)");
        }
        if (!in_array('status_log', $names, true)) {
            ashwa_exec("ALTER TABLE `{$orders}` ADD COLUMN `status_log` JSON NULL AFTER `status`");
        }
        if (!in_array('ship', $names, true)) {
            ashwa_exec("ALTER TABLE `{$orders}` ADD COLUMN `ship` JSON NULL AFTER `status_log`");
        }
        if (!in_array('invoice_no', $names, true)) {
            ashwa_exec("ALTER TABLE `{$orders}` ADD COLUMN `invoice_no` VARCHAR(40) NULL AFTER `order_no`");
        }
        if (!in_array('tax_json', $names, true)) {
            ashwa_exec("ALTER TABLE `{$orders}` ADD COLUMN `tax_json` JSON NULL AFTER `gst`");
        }
        // Saved delivery address for WooCommerce-style My Account.
        $ucols = ashwa_fetch_all("SHOW COLUMNS FROM `{$users}`");
        $unames = array_column($ucols, 'Field');
        if (!in_array('address', $unames, true)) {
            ashwa_exec("ALTER TABLE `{$users}` ADD COLUMN `address` JSON NULL AFTER `avatar`");
        }
        if (!in_array('session_ver', $unames, true)) {
            ashwa_exec("ALTER TABLE `{$users}` ADD COLUMN `session_ver` INT NOT NULL DEFAULT 1 AFTER `status`");
        }
        // return_requested / out_for_delivery need >12 chars (was VARCHAR(12) → SQL 1406 / HTTP 500).
        $statusCol = null;
        foreach ($cols as $c) {
            if (($c['Field'] ?? '') === 'status') {
                $statusCol = $c;
                break;
            }
        }
        $statusType = strtolower((string)($statusCol['Type'] ?? ''));
        if ($statusType !== '' && !preg_match('/varchar\((?:2[0-9]|[3-9][0-9]|[1-9][0-9]{2,})\)/', $statusType)) {
            ashwa_exec("ALTER TABLE `{$orders}` MODIFY `status` VARCHAR(20) NOT NULL DEFAULT 'new'");
        }
        $products = ashwa_table('products');
        $pcols = ashwa_fetch_all("SHOW COLUMNS FROM `{$products}`");
        $pnames = array_column($pcols, 'Field');
        if (!in_array('low_stock', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `low_stock` INT NULL AFTER `stock`");
        }
        if (!in_array('sku', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `sku` VARCHAR(60) NULL AFTER `compare_price`");
        }
        if (!in_array('gst_rate', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `gst_rate` DECIMAL(5,2) NULL AFTER `sku`");
        }
        if (!in_array('gst_class', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `gst_class` VARCHAR(40) NULL AFTER `gst_rate`");
        }
        if (!in_array('hsn', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `hsn` VARCHAR(8) NULL AFTER `gst_class`");
        }
        if (!in_array('ship_box', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `ship_box` JSON NULL AFTER `hsn`");
        }
        if (!in_array('video', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `video` VARCHAR(255) NULL AFTER `images`");
        }
        if (!in_array('related', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `related` JSON NULL AFTER `variants`");
        }
        if (!in_array('product_type', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `product_type` VARCHAR(20) NOT NULL DEFAULT 'simple' AFTER `status`");
        }
        if (!in_array('affiliate_url', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `affiliate_url` VARCHAR(500) NULL AFTER `product_type`");
        }
        if (!in_array('size_chart', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `size_chart` TEXT NULL AFTER `affiliate_url`");
        }
        if (!in_array('digital_files', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `digital_files` JSON NULL AFTER `size_chart`");
        }
        $ucols = ashwa_fetch_all("SHOW COLUMNS FROM `{$users}`");
        $unames = array_column($ucols, 'Field');
        if (!in_array('google_sub', $unames, true)) {
            ashwa_exec("ALTER TABLE `{$users}` ADD COLUMN `google_sub` VARCHAR(64) NULL AFTER `avatar`, ADD UNIQUE KEY `google_sub` (`google_sub`)");
        }
        // Silent guest accounts may have phone without email (Vishnuit parity).
        foreach ($ucols as $col) {
            if (($col['Field'] ?? '') === 'email' && stripos((string)($col['Null'] ?? ''), 'YES') === false) {
                ashwa_exec("ALTER TABLE `{$users}` MODIFY `email` VARCHAR(190) NULL");
                break;
            }
        }
        $uindexes = ashwa_fetch_all("SHOW INDEX FROM `{$users}`");
        $ukeys = array_column($uindexes, 'Key_name');
        if (!in_array('phone', $ukeys, true)) {
            ashwa_exec("ALTER TABLE `{$users}` ADD KEY `phone` (`phone`)");
        }

        $tok = ashwa_table('user_tokens');
        if (!ashwa_fetch_all('SHOW TABLES LIKE ' . ashwa_db()->quote($tok))) {
            ashwa_exec(
                "CREATE TABLE `{$tok}` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` BIGINT UNSIGNED NULL,
                  `kind` VARCHAR(12) NOT NULL,
                  `target` VARCHAR(190) NOT NULL,
                  `code_hash` VARCHAR(128) NOT NULL,
                  `attempts` INT NOT NULL DEFAULT 0,
                  `expires_at` DATETIME NOT NULL,
                  `used_at` DATETIME NULL,
                  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `target_kind` (`target`, `kind`),
                  KEY `user_id` (`user_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }

        $wish = ashwa_table('wishlist_items');
        if (!ashwa_fetch_all('SHOW TABLES LIKE ' . ashwa_db()->quote($wish))) {
            ashwa_exec(
                "CREATE TABLE `{$wish}` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` BIGINT UNSIGNED NOT NULL,
                  `product_id` BIGINT UNSIGNED NOT NULL,
                  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `user_product` (`user_id`, `product_id`),
                  KEY `product_id` (`product_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
        $rev = ashwa_table('product_reviews');
        if (!ashwa_fetch_all('SHOW TABLES LIKE ' . ashwa_db()->quote($rev))) {
            ashwa_exec(
                "CREATE TABLE `{$rev}` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `product_id` BIGINT UNSIGNED NOT NULL,
                  `user_id` BIGINT UNSIGNED NULL,
                  `guest_name` VARCHAR(80) NULL,
                  `guest_email` VARCHAR(190) NULL,
                  `order_id` BIGINT UNSIGNED NULL,
                  `rating` TINYINT UNSIGNED NOT NULL,
                  `title` VARCHAR(120) NULL,
                  `body` TEXT NULL,
                  `media` TEXT NULL,
                  `status` VARCHAR(12) NOT NULL DEFAULT 'pending',
                  `verified` TINYINT(1) NOT NULL DEFAULT 0,
                  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `user_product` (`user_id`, `product_id`),
                  KEY `product_status` (`product_id`, `status`),
                  KEY `status` (`status`),
                  KEY `guest_email` (`product_id`, `guest_email`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } else {
            $cols = ashwa_fetch_all("SHOW COLUMNS FROM `{$rev}`");
            $names = array_map(static fn($c) => (string)($c['Field'] ?? ''), $cols);
            if (!in_array('guest_name', $names, true)) {
                ashwa_exec("ALTER TABLE `{$rev}` ADD COLUMN `guest_name` VARCHAR(80) NULL AFTER `user_id`");
            }
            if (!in_array('guest_email', $names, true)) {
                ashwa_exec("ALTER TABLE `{$rev}` ADD COLUMN `guest_email` VARCHAR(190) NULL AFTER `guest_name`");
            }
            if (!in_array('verified', $names, true)) {
                ashwa_exec("ALTER TABLE `{$rev}` ADD COLUMN `verified` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`");
            }
            if (!in_array('media', $names, true)) {
                ashwa_exec("ALTER TABLE `{$rev}` ADD COLUMN `media` TEXT NULL AFTER `body`");
            }
            $uniq = ashwa_fetch_all("SHOW INDEX FROM `{$rev}` WHERE Key_name='user_product'");
            if ($uniq && (int)($uniq[0]['Non_unique'] ?? 1) === 0) {
                ashwa_exec("ALTER TABLE `{$rev}` DROP INDEX `user_product`, ADD INDEX `user_product` (`user_id`, `product_id`)");
            }
            // Allow guest reviews (NULL user_id).
            try {
                ashwa_exec("ALTER TABLE `{$rev}` MODIFY `user_id` BIGINT UNSIGNED NULL");
            } catch (Throwable $e) {
                // ignore
            }
        }

        $posts = ashwa_table('posts');
        if (!ashwa_fetch_all('SHOW TABLES LIKE ' . ashwa_db()->quote($posts))) {
            ashwa_exec(
                "CREATE TABLE `{$posts}` (
                  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `slug` VARCHAR(190) NOT NULL,
                  `title` VARCHAR(255) NOT NULL,
                  `category` VARCHAR(60) NOT NULL DEFAULT 'News',
                  `category_id` INT UNSIGNED NULL,
                  `excerpt` TEXT NULL,
                  `content` MEDIUMTEXT NULL,
                  `cover` VARCHAR(255) NULL,
                  `published_at` DATE NOT NULL,
                  `published` TINYINT(1) NOT NULL DEFAULT 1,
                  `trashed_at` DATETIME NULL,
                  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `slug` (`slug`),
                  KEY `published_at` (`published`, `published_at`),
                  KEY `trashed_at` (`trashed_at`),
                  KEY `category_id` (`category_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } else {
            $postCols = ashwa_fetch_all("SHOW COLUMNS FROM `{$posts}`");
            $postNames = array_column($postCols, 'Field');
            if (!in_array('trashed_at', $postNames, true)) {
                ashwa_exec("ALTER TABLE `{$posts}` ADD COLUMN `trashed_at` DATETIME NULL AFTER `published`, ADD KEY `trashed_at` (`trashed_at`)");
            }
            if (!in_array('category_id', $postNames, true)) {
                ashwa_exec("ALTER TABLE `{$posts}` ADD COLUMN `category_id` INT UNSIGNED NULL AFTER `category`, ADD KEY `category_id` (`category_id`)");
            }
        }

        $postCats = ashwa_table('post_categories');
        if (!ashwa_fetch_all('SHOW TABLES LIKE ' . ashwa_db()->quote($postCats))) {
            ashwa_exec(
                "CREATE TABLE `{$postCats}` (
                  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `parent_id` INT UNSIGNED NULL,
                  `name` VARCHAR(80) NOT NULL,
                  `slug` VARCHAR(90) NOT NULL,
                  `sort` INT NOT NULL DEFAULT 0,
                  PRIMARY KEY (`id`),
                  UNIQUE KEY `slug` (`slug`),
                  KEY `parent_id` (`parent_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        }
        if (function_exists('ashwa_post_categories_seed_defaults')) {
            try {
                ashwa_post_categories_seed_defaults();
                ashwa_post_categories_backfill();
            } catch (Throwable $e) {
                // ignore during early boot
            }
        }

        $products = ashwa_table('products');
        $pcols = ashwa_fetch_all("SHOW COLUMNS FROM `{$products}`");
        $pnames = array_column($pcols, 'Field');
        if (!in_array('trashed_at', $pnames, true)) {
            ashwa_exec("ALTER TABLE `{$products}` ADD COLUMN `trashed_at` DATETIME NULL AFTER `status`, ADD KEY `trashed_at` (`trashed_at`)");
        }
        foreach ($pcols as $c) {
            if (($c['Field'] ?? '') === 'status') {
                $type = strtolower((string)($c['Type'] ?? ''));
                if ($type !== '' && !preg_match('/varchar\((?:1[5-9]|[2-9][0-9]|[1-9][0-9]{2,})\)/', $type)) {
                    ashwa_exec("ALTER TABLE `{$products}` MODIFY `status` VARCHAR(20) NOT NULL DEFAULT 'active'");
                }
                break;
            }
        }
        $pc = ashwa_table('product_categories');
        if (!ashwa_fetch_all('SHOW TABLES LIKE ' . ashwa_db()->quote($pc))) {
            ashwa_exec(
                "CREATE TABLE `{$pc}` (
                  `product_id` BIGINT UNSIGNED NOT NULL,
                  `category_id` BIGINT UNSIGNED NOT NULL,
                  PRIMARY KEY (`product_id`, `category_id`),
                  KEY `category_id` (`category_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
            ashwa_exec(
                "INSERT IGNORE INTO `{$pc}` (`product_id`, `category_id`)
                 SELECT `id`, `category_id` FROM `{$products}`
                 WHERE `category_id` IS NOT NULL AND `category_id` > 0"
            );
        }

        try {
            ashwa_run_migrations();
        } catch (Throwable $e) {
            error_log('[ashwa migrate versions] ' . $e->getMessage());
        }
        try {
            if (function_exists('ashwa_purge_trashed_products')) {
                ashwa_purge_trashed_products();
            }
            if (function_exists('ashwa_purge_trashed_posts')) {
                ashwa_purge_trashed_posts();
            }
        } catch (Throwable $e) {
            error_log('[ashwa trash purge] ' . $e->getMessage());
        }
        // Do NOT auto-seed demo Blog & News posts — empty /news until the seller writes real stories.
        // One-shot: unpublish the old demo seed slugs if they are still published.
        try {
            $demoSlugs = ['welcome-new-season', 'how-we-pack-every-order', 'festive-edit-under-3999'];
            $ph = implode(',', array_fill(0, count($demoSlugs), '?'));
            ashwa_exec(
                'UPDATE `' . ashwa_table('posts') . '` SET published=0 WHERE slug IN (' . $ph . ') AND published=1',
                $demoSlugs
            );
        } catch (Throwable $e) {
            error_log('[ashwa news demo unpublish] ' . $e->getMessage());
        }
        try {
            if (function_exists('ashwa_products_repair_media_paths')) {
                $bad = ashwa_fetch(
                    "SELECT id FROM `" . ashwa_table('products') . "` WHERE images LIKE '%/uploads/%' OR images LIKE '%\\\\\\\\/%' LIMIT 1"
                );
                if ($bad) {
                    ashwa_products_repair_media_paths();
                }
            }
        } catch (Throwable $e) {
            error_log('[ashwa media path repair] ' . $e->getMessage());
        }
        try {
            if (function_exists('ashwa_reviews_repair_product_links')) {
                $orphan = ashwa_fetch(
                    "SELECT r.id FROM `" . ashwa_table('product_reviews') . "` r
                     LEFT JOIN `" . ashwa_table('products') . "` p ON p.id = r.product_id
                     WHERE p.id IS NULL LIMIT 1"
                );
                if ($orphan) {
                    ashwa_reviews_repair_product_links();
                }
            }
        } catch (Throwable $e) {
            error_log('[ashwa reviews repair] ' . $e->getMessage());
        }
        // Upgrade-safe storefront mode default (before home→builder migrate).
        // Fresh installs set ashwa_storefront_mode=welcome in install_seed().
        try {
            if (ashwa_option('ashwa_storefront_mode', null) === null) {
                ashwa_option_set('ashwa_storefront_mode', 'coded');
            }
        } catch (Throwable $e) {
            error_log('[ashwa storefront mode] ' . $e->getMessage());
        }
        // Existing shops: coded home → Pages Home (Builder), same layout stack.
        // Runs after includes load; theme demo helpers are available via includes/demo-seed.php.
        try {
            if (function_exists('ashwa_migrate_coded_home_to_builder')) {
                ashwa_migrate_coded_home_to_builder();
            }
        } catch (Throwable $e) {
            error_log('[ashwa home builder migrate] ' . $e->getMessage());
        }
    } catch (Throwable $e) {
        // Best-effort; don't break the storefront if ALTER fails mid-request.
        error_log('[ashwa migrate] ' . $e->getMessage());
    }
}

/**
 * Versioned migrations: migrations/NNNN_name.php, each returning function (PDO $db, string $prefix): void.
 * Applied numbers are recorded in {prefix}schema_version so every file runs exactly once, in order.
 * Migrations must only add (tables, columns, indexes, options) — never drop or rewrite store data.
 *
 * @return list<string> names of the migrations applied in this call
 */
function ashwa_run_migrations(): array
{
    $sv = ashwa_table('schema_version');
    ashwa_exec("CREATE TABLE IF NOT EXISTS `{$sv}` (
        `version` INT UNSIGNED NOT NULL PRIMARY KEY,
        `name` VARCHAR(120) NOT NULL,
        `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = array_map('intval', array_column(ashwa_fetch_all("SELECT `version` FROM `{$sv}`"), 'version'));
    $files = glob(ASHWA_ROOT . '/migrations/[0-9][0-9][0-9][0-9]_*.php') ?: [];
    sort($files, SORT_STRING);
    $applied = [];
    foreach ($files as $file) {
        $base = basename($file, '.php');
        $num = (int)substr($base, 0, 4);
        if (in_array($num, $done, true)) {
            continue;
        }
        $fn = require $file;
        if (!is_callable($fn)) {
            throw new RuntimeException("Migration {$base} does not return a function.");
        }
        $fn(ashwa_db(), (string)ASHWA_TABLE_PREFIX);
        ashwa_exec("INSERT INTO `{$sv}` (`version`, `name`) VALUES (?, ?)", [$num, substr($base, 5, 120)]);
        $applied[] = $base;
    }
    return $applied;
}

/** Latest applied migration number (0 before the first one). */
function ashwa_schema_version(): int
{
    try {
        $sv = ashwa_table('schema_version');
        return (int)(ashwa_fetch("SELECT MAX(`version`) v FROM `{$sv}`")['v'] ?? 0);
    } catch (Throwable) {
        return 0;
    }
}
