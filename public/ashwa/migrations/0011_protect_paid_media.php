<?php
declare(strict_types=1);

return static function (PDO $db, string $prefix): void {
    ashwa_index_paid_media();
};
