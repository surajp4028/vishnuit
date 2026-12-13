<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$productsN = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('products') . '`')['n'] ?? 0);
$card = ashwa_ui_card();

ob_start();
?>
<div class="space-y-5">
  <div>
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Plan &amp; billing</h1>
    <p class="mt-1 text-sm text-muted">Ashwa is a single-store portable build — you’re on the Free plan for this installation.</p>
  </div>

  <section class="relative overflow-hidden rounded-[1.6rem] bg-[#0a0f1f] p-5 text-white md:p-7">
    <div class="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-[radial-gradient(closest-side,rgba(59,130,246,.45),transparent)]"></div>
    <p class="relative text-xs font-bold tracking-[3px] text-white/55">CURRENT PLAN</p>
    <p class="relative mt-2 font-display text-3xl font-extrabold">Free</p>
    <p class="relative mt-2 text-sm text-white/65">Unlimited products on this install · Local media · COD &amp; UPI</p>
    <p class="relative mt-4 text-sm text-white/80"><?= $productsN ?> products in catalog</p>
  </section>

  <div class="<?= e($card) ?> p-5">
    <h2 class="font-display font-bold">What’s included</h2>
    <ul class="mt-3 space-y-2 text-sm text-muted">
      <li>Full storefront with mega-menu, bag drawer and home bands</li>
      <li>Products, categories, attributes, coupons and orders</li>
      <li>Storefront designer, media library and demo seed</li>
      <li>Shipping, sales reports and invoices</li>
    </ul>
  </div>

  <div class="<?= e($card) ?> p-5">
    <h2 class="font-display font-bold">Billing history</h2>
    <p class="mt-2 text-sm text-muted">No subscription payments on this portable install.</p>
  </div>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Plan & billing';
require ASHWA_ROOT . '/templates/layouts/seller.php';
