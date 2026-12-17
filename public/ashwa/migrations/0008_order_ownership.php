<?php
declare(strict_types=1);

return static function (PDO $db, string $prefix): void {
    $orders = "`{$prefix}orders`";
    if (!$db->query("SHOW COLUMNS FROM {$orders} LIKE 'owner_verified'")->fetch()) {
        $db->exec("ALTER TABLE {$orders} ADD owner_verified TINYINT(1) NOT NULL DEFAULT 0");
    }
};
