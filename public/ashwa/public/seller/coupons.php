<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$coupons = ashwa_coupon_list();
$cats = ashwa_fetch_all('SELECT id, name, parent_id FROM `' . ashwa_table('categories') . '` ORDER BY sort, name');
$prods = ashwa_fetch_all("SELECT id, name FROM `" . ashwa_table('products') . "` WHERE status='active' ORDER BY name LIMIT 500");
$catOpts = array_map(static fn(array $c): array => [
    'id' => (int)$c['id'],
    'label' => (string)$c['name'],
], $cats);
$prodOpts = array_map(static fn(array $p): array => [
    'id' => (int)$p['id'],
    'label' => (string)$p['name'],
], $prods);

ob_start();
?>
<div class="space-y-5">
  <div>
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Coupons</h1>
    <p class="mt-1 text-sm text-muted">Percent, fixed, or per-item discounts — with category/product rules, dates and usage limits.</p>
  </div>
  <?= ashwa_seller_flash() ?>
  <div
    data-coupons-manager
    data-csrf="<?= e(ashwa_csrf_token()) ?>"
    data-api="<?= e(ashwa_url('api/coupons')) ?>"
    data-initial="<?= e(json_encode($coupons, JSON_UNESCAPED_UNICODE)) ?>"
    data-categories="<?= e(json_encode($catOpts, JSON_UNESCAPED_UNICODE)) ?>"
    data-products="<?= e(json_encode($prodOpts, JSON_UNESCAPED_UNICODE)) ?>"
  ></div>
</div>
<script src="<?= e(ashwa_asset('js/coupons-editor.js')) ?>" defer></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Coupons';
require ASHWA_ROOT . '/templates/layouts/seller.php';
