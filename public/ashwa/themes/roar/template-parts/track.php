<?php
declare(strict_types=1);
/** @var array $store */
/** @var string|null $trackError */
/** @var array|null $trackOrder */
/** @var string $prefOrder */
/** @var string $prefContact */
?>
<section class="px-4 pb-20 pt-12 sm:px-5 sm:pt-16">
  <?php
    $embedded = false;
    $formAction = ashwa_url('track');
    require ASHWA_ROOT . '/templates/partials/public-track.php';
  ?>
</section>
