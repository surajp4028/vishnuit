<?php
declare(strict_types=1);

return static function (PDO $db, string $prefix): void {
    if (!$db->query("SHOW COLUMNS FROM `{$prefix}users` LIKE 'verified_login_email'")->fetch()) {
        $db->exec("ALTER TABLE `{$prefix}users` ADD COLUMN verified_login_email VARCHAR(190) NULL");
    }
};
