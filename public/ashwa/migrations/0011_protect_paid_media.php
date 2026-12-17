<?php
declare(strict_types=1);

return static function (PDO $db, string $prefix): void {
    // A one-click update from an older version runs this inside the old code's process, where the
    // new helper does not exist yet. Leave a flag; the new code finishes the index on its next request.
    if (!function_exists('ashwa_index_paid_media')) {
        ashwa_option_set('paid_media_index_pending', '1', false);
        return;
    }
    ashwa_index_paid_media();
};
