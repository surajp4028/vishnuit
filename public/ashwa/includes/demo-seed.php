<?php
declare(strict_types=1);

/**
 * Demo importer lives in the active default theme.
 * Callers keep using ashwa_seed_demo().
 */
$vegaDemo = ASHWA_ROOT . '/themes/vega/inc/demo-seed.php';
if (!is_file($vegaDemo)) {
    throw new RuntimeException('Vega demo importer is missing.');
}
require_once $vegaDemo;
