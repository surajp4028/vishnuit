<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
$user = ashwa_require_seller();
$store = ashwa_store_settings();
$uid = (string)ashwa_option('store_uid', 'ASHWA');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'seed_demo') {
    ashwa_require_csrf();
    ashwa_redirect(ashwa_url('seller/appearance-theme-library.php?open_demo=1'));
}

$orders = ashwa_fetch_all('SELECT * FROM `' . ashwa_table('orders') . '` ORDER BY id DESC LIMIT 300');
$pt = ashwa_table('products');
$productsN = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$pt}` WHERE status<>'trash'")['n'] ?? 0);
$trashN = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$pt}` WHERE status='trash'")['n'] ?? 0);
$liveN = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$pt}` WHERE status='active'")['n'] ?? 0);
$draftN = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$pt}` WHERE status='draft'")['n'] ?? 0);
$live = array_values(array_filter($orders, fn($o) => ($o['status'] ?? '') !== 'cancelled'));
$since = static fn(int $d) => time() - $d * 86400;
$sum = static fn(array $list) => array_sum(array_map(fn($o) => (float)$o['subtotal'], $list));
$today = array_values(array_filter($live, fn($o) => date('Y-m-d', strtotime((string)$o['created_at'])) === date('Y-m-d')));
$week = array_values(array_filter($live, fn($o) => strtotime((string)$o['created_at']) >= $since(7)));
$month = array_values(array_filter($live, fn($o) => strtotime((string)$o['created_at']) >= $since(30)));
$newCount = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'new'));
$shippedCount = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'shipped'));
$deliveredCount = count(array_filter($orders, fn($o) => ($o['status'] ?? '') === 'delivered'));
$pendingReviews = function_exists('ashwa_count_pending_reviews') ? ashwa_count_pending_reviews() : 0;
$customersN = (int)(ashwa_fetch("SELECT COUNT(*) n FROM `" . ashwa_table('users') . "` WHERE role='customer'")['n'] ?? 0);
$couponsN = 0;
try {
    $couponsN = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('coupons') . '` WHERE active=1')['n'] ?? 0);
} catch (Throwable) {
}
$postsN = 0;
try {
    $postsN = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('posts') . "` WHERE status='published'")['n'] ?? 0);
} catch (Throwable) {
}
$lowStock = [];
try {
    $allP = ashwa_fetch_all("SELECT id, name, stock, low_stock, images, status FROM `{$pt}` WHERE status IN ('active','draft') ORDER BY id DESC LIMIT 200");
    foreach ($allP as $p) {
        $thr = isset($p['low_stock']) && $p['low_stock'] !== null && $p['low_stock'] !== '' ? (int)$p['low_stock'] : 5;
        if ($p['stock'] === null || $p['stock'] === '') {
            continue;
        }
        $st = (int)$p['stock'];
        if ($st <= $thr) {
            $imgs = ashwa_image_keys($p['images'] ?? '[]');
            $lowStock[] = [
                'id' => (int)$p['id'],
                'name' => (string)$p['name'],
                'stock' => $st,
                'thumb' => $imgs ? ashwa_media_url($imgs[0]) : null,
                'out' => $st === 0,
            ];
        }
        if (count($lowStock) >= 5) {
            break;
        }
    }
} catch (Throwable) {
}
$dayBars = [];
$maxBar = 1;
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime("-{$i} days"));
    $amt = 0.0;
    $cnt = 0;
    foreach ($live as $o) {
        if (date('Y-m-d', strtotime((string)$o['created_at'])) === $day) {
            $amt += (float)$o['subtotal'];
            $cnt++;
        }
    }
    $dayBars[] = ['label' => date('D', strtotime($day)), 'amount' => $amt, 'count' => $cnt];
    $maxBar = max($maxBar, $amt);
}
$statusCls = [
  'new' => 'bg-blue-500/10 text-blue-600',
  'confirmed' => 'bg-violet-500/10 text-violet-600',
  'shipped' => 'bg-amber-500/10 text-amber-600',
  'delivered' => 'bg-emerald-500/10 text-emerald-600',
  'cancelled' => 'bg-red-500/10 text-red-500',
];
$steps = [
  ['done' => !empty($store['logo']), 'label' => 'Add your logo', 'href' => 'settings.php'],
  ['done' => $productsN > 0, 'label' => 'Add your first product', 'href' => 'products.php'],
  ['done' => !empty($store['payments']['cod']) || !empty($store['payments']['upi']['on']), 'label' => 'Set up payments', 'href' => 'settings.php?tab=payments'],
  ['done' => ashwa_published_policy_links() !== [], 'label' => 'Add store policies', 'href' => 'pages.php'],
  ['done' => !empty($user['avatar']) || !empty($user['phone']), 'label' => 'Complete your seller profile', 'href' => 'profile.php'],
];
$first = $user['name'] ? explode(' ', trim($user['name']))[0] : '';
$storeUrl = ashwa_url();
$domain = null;
$freeLabel = (string)(parse_url($storeUrl, PHP_URL_HOST) ?? '');
if ($path = (string)(parse_url($storeUrl, PHP_URL_PATH) ?? '')) {
    $freeLabel .= $path;
}
if ($freeLabel === '') {
    $freeLabel = '@' . (string)$store['handle'];
}
$storeLinks = array_values(array_filter([
    $domain ? ['url' => 'https://' . $domain, 'label' => $domain, 'tag' => 'Your domain'] : null,
    ['url' => $storeUrl, 'label' => $freeLabel, 'tag' => $domain ? 'Free link' : ''],
], static fn($x) => $x !== null));
$linkHeading = count($storeLinks) > 1 ? 'LINKS' : 'LINK';
// Fresh check on Dashboard so a just-published release shows without waiting the full TTL.
if (function_exists('ashwa_update_check')) {
    try {
        ashwa_update_check(true);
    } catch (Throwable) {
    }
}
$availableUpdate = function_exists('ashwa_update_available') ? ashwa_update_available() : null;
$updateVer = is_array($availableUpdate) ? (string)($availableUpdate['version'] ?? '') : '';
$attention = array_values(array_filter([
    $availableUpdate ? ['href' => 'tools.php', 'icon' => 'download', 'label' => 'Ashwa ' . $updateVer . ' available — update', 'tone' => 'bg-emerald-500/10 text-emerald-800'] : null,
    $newCount > 0 ? ['href' => 'orders.php', 'icon' => 'shopping-bag', 'label' => $newCount . ' new order' . ($newCount === 1 ? '' : 's'), 'tone' => 'bg-blue-500/10 text-blue-700'] : null,
    $pendingReviews > 0 ? ['href' => 'reviews.php', 'icon' => 'message-circle', 'label' => $pendingReviews . ' review' . ($pendingReviews === 1 ? '' : 's') . ' pending', 'tone' => 'bg-amber-500/10 text-amber-800'] : null,
    count($lowStock) > 0 ? ['href' => 'products.php?chip=low', 'icon' => 'alert-triangle', 'label' => count($lowStock) . '+ low / out of stock', 'tone' => 'bg-red-500/10 text-red-700'] : null,
    $trashN > 0 ? ['href' => 'products.php?chip=trash', 'icon' => 'trash-2', 'label' => $trashN . ' in Trash', 'tone' => 'bg-foreground/5 text-muted'] : null,
]));
$quick = array_values(array_filter([
  $availableUpdate ? ['tools.php', 'download', 'Update Ashwa', 'Version ' . $updateVer . ' ready', true] : null,
  ['products.php?new=1', 'plus', 'Add product', 'Launch a new style', false],
  ['products.php', 'file', 'Excel import', 'Ashwa ↔ Ashwa .xlsx', false],
  ['orders.php', 'shopping-bag', 'Orders', $newCount ? $newCount . ' waiting' : 'Manage pipeline', false],
  ['posts.php', 'file-text', 'Blog & News', $postsN ? $postsN . ' live' : 'Publish a story', false],
  ['coupons.php', 'ticket-percent', 'Coupons', $couponsN ? $couponsN . ' active' : 'Create offer', false],
  ['profile.php', 'user', 'My profile', 'Photo · email · password', false],
  ['media.php', 'images', 'Media', 'Library & crop', false],
  ['storefront.php', 'palette', 'Storefront', 'Home look & feel', false],
]));

ob_start();
?>
<style>
  @keyframes ashwaDashIn { from { opacity:0; transform: translateY(10px); } to { opacity:1; transform:none; } }
  [data-dash-rise] { animation: ashwaDashIn .5s cubic-bezier(.22,1,.36,1) both; }
  [data-dash-rise]:nth-child(2) { animation-delay:.04s; }
  [data-dash-rise]:nth-child(3) { animation-delay:.08s; }
  [data-dash-rise]:nth-child(4) { animation-delay:.12s; }
</style>
<div class="space-y-5">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <p class="text-sm text-muted">Welcome back<?= $first ? ', ' . e($first) : '' ?> <span class="ml-1 rounded-full bg-foreground/5 px-2 py-0.5 font-mono text-[11px] font-semibold">ID <?= e($uid) ?></span></p>
      <h1 class="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Dashboard</h1>
    </div>
    <a href="<?= e(ashwa_url('seller/profile.php')) ?>" class="inline-flex items-center gap-2 rounded-full border border-border bg-card px-3.5 py-2 text-sm font-semibold shadow-sm transition hover:-translate-y-0.5 hover:shadow-md">
      <?= ashwa_icon('user', 'size-4') ?> My profile
    </a>
  </div>

  <?php if ($availableUpdate): ?>
  <a href="<?= e(ashwa_url('seller/tools.php')) ?>" class="group relative flex flex-col gap-3 overflow-hidden rounded-[1.6rem] border border-emerald-500/30 bg-gradient-to-br from-emerald-50 via-card to-sky-50 p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md sm:flex-row sm:items-center sm:justify-between sm:p-5" data-dash-rise>
    <div class="pointer-events-none absolute -top-10 -right-10 size-40 rounded-full bg-emerald-400/15"></div>
    <div class="relative flex min-w-0 items-start gap-3">
      <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-emerald-500 text-white shadow-sm shadow-emerald-500/30"><?= ashwa_icon('download', 'size-5') ?></span>
      <div class="min-w-0">
        <p class="text-[11px] font-bold tracking-[2px] text-emerald-700 uppercase">New version ready</p>
        <p class="font-display text-lg font-extrabold tracking-tight sm:text-xl">Ashwa <?= e($updateVer) ?> is available</p>
        <p class="mt-0.5 text-sm text-muted">You’re on <?= e(ASHWA_VERSION) ?>. Update takes a few seconds — store pauses briefly for shoppers.</p>
      </div>
    </div>
    <span class="relative inline-flex shrink-0 items-center justify-center gap-2 self-start rounded-full bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-sm transition group-hover:bg-emerald-700 sm:self-center">
      Update now <?= ashwa_icon('arrow-right', 'size-4') ?>
    </span>
  </a>
  <?php endif; ?>

  <?php /* Exact Vishnuit order: Welcome → StoreLink → stats → 2-col (seed is Ashwa-only, after stats) */ ?>
  <div class="relative overflow-hidden rounded-[1.6rem] bg-[#0a0f1f] p-5 text-white md:p-7" data-dash-rise>
    <div class="pointer-events-none absolute -top-24 -right-24 size-72 rounded-full bg-[radial-gradient(closest-side,rgba(59,130,246,.45),transparent)]"></div>
    <div class="pointer-events-none absolute -bottom-20 -left-10 size-56 rounded-full bg-[radial-gradient(closest-side,rgba(168,85,247,.25),transparent)]"></div>
    <p class="relative text-xs font-bold tracking-[3px] text-white/55">YOUR STORE <?= e($linkHeading) ?></p>
    <div class="relative mt-3 space-y-3">
      <?php foreach ($storeLinks as $i => $l): $big = $i === 0; ?>
        <div class="flex flex-col gap-3 rounded-2xl border border-white/10 bg-white/[.04] p-3.5 sm:flex-row sm:items-center" data-store-link data-url="<?= e($l['url']) ?>" data-name="<?= e($store['name']) ?>">
          <div class="min-w-0 flex-1">
            <?php if ($l['tag'] !== ''): ?>
              <span class="mb-1 inline-block rounded-full px-2 py-0.5 text-[10px] font-bold tracking-wide <?= $l['tag'] === 'Your domain' ? 'bg-emerald-400/15 text-emerald-300' : 'bg-white/10 text-white/60' ?>"><?= e(strtoupper($l['tag'])) ?></span>
            <?php endif; ?>
            <p class="font-display font-bold break-all <?= $big ? 'text-lg md:text-2xl' : 'text-[15px] text-white/85' ?>"><?= e($l['label']) ?></p>
          </div>
          <div class="grid shrink-0 grid-cols-3 gap-2">
            <button type="button" data-share class="inline-flex items-center justify-center gap-1.5 rounded-full bg-white px-3.5 py-2 text-[13px] font-semibold text-black"><?= ashwa_icon('share-2', 'size-4') ?> Share</button>
            <button type="button" data-copy class="inline-flex items-center justify-center gap-1.5 rounded-full border border-white/20 px-3.5 py-2 text-[13px] font-semibold"><span data-copy-icon><?= ashwa_icon('copy', 'size-4') ?></span> <span data-copy-label>Copy</span></button>
            <a href="<?= e($l['url']) ?>" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-1.5 rounded-full border border-white/20 px-3.5 py-2 text-[13px] font-semibold"><?= ashwa_icon('external-link', 'size-4') ?> Open</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
    <?php
    $cards = [
      ['trending-up', 'Today', ashwa_rupee($sum($today)), count($today) . ' order' . (count($today) === 1 ? '' : 's')],
      ['wallet', 'Last 30 days', ashwa_rupee($sum($month)), count($month) . ' orders · 7d ' . ashwa_rupee($sum($week))],
      ['shopping-bag', 'New orders', (string)$newCount, count($orders) . ' all time'],
      ['package', 'Products', (string)$productsN, $liveN . ' live · ' . $draftN . ' draft'],
    ];
    foreach ($cards as [$icon, $l, $v, $sub]): ?>
      <div class="rounded-2xl border border-border bg-card p-4 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md md:p-5" data-dash-rise>
        <div class="flex items-center justify-between"><p class="text-xs font-medium text-muted"><?= e($l) ?></p><?= ashwa_icon($icon, 'size-4 text-muted') ?></div>
        <p class="mt-2 truncate font-display text-2xl font-extrabold"><?= e($v) ?></p>
        <p class="mt-0.5 truncate text-[11px] text-muted"><?= e($sub) ?></p>
      </div>
    <?php endforeach; ?>
  </div>

  <?php if ($attention): ?>
  <section class="rounded-2xl border border-amber-500/20 bg-gradient-to-br from-amber-50/80 to-card p-4 sm:p-5" data-dash-rise>
    <h2 class="font-display font-bold">Needs attention</h2>
    <div class="mt-3 flex flex-wrap gap-2">
      <?php foreach ($attention as $a): ?>
        <a href="<?= e(ashwa_url('seller/' . $a['href'])) ?>" class="inline-flex items-center gap-2 rounded-full px-3.5 py-2 text-sm font-semibold <?= e($a['tone']) ?>">
          <?= ashwa_icon($a['icon'], 'size-4') ?> <?= e($a['label']) ?>
        </a>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <section class="rounded-2xl border border-border bg-card p-4 sm:p-5" data-dash-rise>
    <div class="mb-3 flex items-center justify-between gap-2">
      <h2 class="font-display font-bold">Quick actions</h2>
      <p class="text-xs text-muted">Jump into daily work</p>
    </div>
    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
      <?php foreach ($quick as $q):
        [$href, $icon, $lab, $sub, $isUpdate] = array_pad($q, 5, false);
        $cardCls = $isUpdate
          ? 'group rounded-2xl border border-emerald-500/35 bg-emerald-50/70 p-3.5 transition hover:-translate-y-0.5 hover:border-emerald-500/50 hover:bg-emerald-50 hover:shadow-md'
          : 'group rounded-2xl border border-border bg-background/60 p-3.5 transition hover:-translate-y-0.5 hover:border-foreground/15 hover:bg-card hover:shadow-md';
        $iconCls = $isUpdate
          ? 'grid size-9 place-items-center rounded-xl bg-emerald-500 text-white transition'
          : 'grid size-9 place-items-center rounded-xl bg-foreground/[.04] text-foreground transition group-hover:bg-accent group-hover:text-white';
      ?>
        <a href="<?= e(ashwa_url('seller/' . $href)) ?>" class="<?= e($cardCls) ?>">
          <span class="<?= e($iconCls) ?>"><?= ashwa_icon($icon, 'size-4') ?></span>
          <p class="mt-2.5 text-sm font-bold"><?= e($lab) ?></p>
          <p class="mt-0.5 text-[11px] <?= $isUpdate ? 'font-semibold text-emerald-700' : 'text-muted' ?>"><?= e($sub) ?></p>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <div class="grid gap-5 lg:grid-cols-[1.35fr_1fr]">
    <section class="rounded-2xl border border-border bg-card p-5" data-dash-rise>
      <div class="flex items-center justify-between gap-2">
        <div>
          <h2 class="font-display font-bold">7-day sales</h2>
          <p class="text-xs text-muted">Revenue pulse · <?= e(ashwa_rupee($sum($week))) ?> this week</p>
        </div>
        <a href="<?= e(ashwa_url('seller/sales.php')) ?>" class="text-sm font-semibold text-accent">Reports</a>
      </div>
      <div class="mt-5 flex h-36 items-end gap-2 sm:gap-3">
        <?php foreach ($dayBars as $b):
          $h = $maxBar > 0 ? max(8, (int)round(($b['amount'] / $maxBar) * 100)) : 8;
        ?>
          <div class="flex min-w-0 flex-1 flex-col items-center gap-2">
            <div class="flex h-28 w-full items-end justify-center">
              <div class="w-full max-w-[2.2rem] rounded-t-xl bg-gradient-to-t from-accent to-sky-400/80 shadow-sm shadow-accent/20" style="height:<?= $h ?>%" title="<?= e(ashwa_rupee($b['amount']) . ' · ' . $b['count'] . ' orders') ?>"></div>
            </div>
            <span class="text-[10px] font-bold text-muted"><?= e($b['label']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="mt-4 grid grid-cols-3 gap-2 text-center">
        <div class="rounded-xl bg-foreground/[.03] px-2 py-2"><p class="text-[10px] font-bold text-muted uppercase">New</p><p class="font-display text-lg font-extrabold"><?= (int)$newCount ?></p></div>
        <div class="rounded-xl bg-foreground/[.03] px-2 py-2"><p class="text-[10px] font-bold text-muted uppercase">Shipped</p><p class="font-display text-lg font-extrabold"><?= (int)$shippedCount ?></p></div>
        <div class="rounded-xl bg-foreground/[.03] px-2 py-2"><p class="text-[10px] font-bold text-muted uppercase">Delivered</p><p class="font-display text-lg font-extrabold"><?= (int)$deliveredCount ?></p></div>
      </div>
    </section>

    <section class="rounded-2xl border border-border bg-card p-5" data-dash-rise>
      <div class="flex items-center justify-between">
        <h2 class="font-display font-bold">Store pulse</h2>
        <span class="rounded-full bg-foreground/5 px-2.5 py-1 text-[11px] font-bold"><?= (int)$customersN ?> customers</span>
      </div>
      <div class="mt-4 space-y-3">
        <a href="<?= e(ashwa_url('seller/products.php')) ?>" class="flex items-center justify-between rounded-xl border border-border px-3.5 py-3 hover:bg-foreground/[.02]">
          <span class="text-sm font-semibold">Live products</span><span class="font-display text-lg font-extrabold"><?= (int)$liveN ?></span>
        </a>
        <a href="<?= e(ashwa_url('seller/customers.php')) ?>" class="flex items-center justify-between rounded-xl border border-border px-3.5 py-3 hover:bg-foreground/[.02]">
          <span class="text-sm font-semibold">Customers</span><span class="font-display text-lg font-extrabold"><?= (int)$customersN ?></span>
        </a>
        <a href="<?= e(ashwa_url('seller/coupons.php')) ?>" class="flex items-center justify-between rounded-xl border border-border px-3.5 py-3 hover:bg-foreground/[.02]">
          <span class="text-sm font-semibold">Active coupons</span><span class="font-display text-lg font-extrabold"><?= (int)$couponsN ?></span>
        </a>
        <a href="<?= e(ashwa_url('seller/posts.php')) ?>" class="flex items-center justify-between rounded-xl border border-border px-3.5 py-3 hover:bg-foreground/[.02]">
          <span class="text-sm font-semibold">Published posts</span><span class="font-display text-lg font-extrabold"><?= (int)$postsN ?></span>
        </a>
      </div>
    </section>
  </div>

  <div class="grid gap-5 lg:grid-cols-[1.6fr_1fr]">
    <section class="rounded-2xl border border-border bg-card">
      <div class="flex items-center justify-between border-b border-border px-5 py-4">
        <h2 class="font-display font-bold">Recent orders</h2>
        <a href="<?= e(ashwa_url('seller/orders.php')) ?>" class="text-sm font-semibold text-accent">View all</a>
      </div>
      <?php if (!$orders): ?>
        <p class="p-8 text-center text-sm text-muted">No orders yet — share your store link to get started.</p>
      <?php else: ?>
        <div class="divide-y divide-border">
          <?php foreach (array_slice($orders, 0, 6) as $o):
            $st = $o['status'] ?? 'new';
          ?>
            <a href="<?= e(ashwa_url('seller/orders.php?o=' . (int)$o['id'])) ?>" class="flex items-center gap-3 px-5 py-3.5 hover:bg-foreground/[.02]">
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold"><?= e($o['name']) ?></p>
                <p class="text-xs text-muted">#<?= e($o['order_no']) ?> · <?= e(date('d M', strtotime((string)$o['created_at']))) ?> · <?= e(strtoupper((string)$o['pay_method'])) ?></p>
              </div>
              <span class="rounded-full px-2.5 py-1 text-[11px] font-bold capitalize <?= e($statusCls[$st] ?? 'bg-foreground/5 text-muted') ?>"><?= e($st) ?></span>
              <p class="w-20 text-right text-sm font-bold"><?= e(ashwa_rupee($o['subtotal'])) ?></p>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
    <div class="space-y-5">
      <?php if ($lowStock): ?>
      <section class="rounded-2xl border border-border bg-card p-5">
        <div class="flex items-center justify-between">
          <h2 class="font-display font-bold">Stock alerts</h2>
          <a href="<?= e(ashwa_url('seller/products.php?chip=low')) ?>" class="text-sm font-semibold text-accent">View</a>
        </div>
        <div class="mt-3 space-y-2">
          <?php foreach ($lowStock as $p): ?>
            <a href="<?= e(ashwa_url('seller/products.php?edit=' . $p['id'])) ?>" class="flex items-center gap-3 rounded-xl px-1 py-1.5 hover:bg-foreground/[.02]">
              <span class="size-10 shrink-0 overflow-hidden rounded-xl bg-foreground/5"><?php if ($p['thumb']): ?><img src="<?= e($p['thumb']) ?>" alt="" class="size-full object-cover"><?php endif; ?></span>
              <span class="min-w-0 flex-1 truncate text-sm font-semibold"><?= e($p['name']) ?></span>
              <span class="rounded-full px-2 py-0.5 text-[11px] font-bold <?= $p['out'] ? 'bg-red-500/10 text-red-600' : 'bg-amber-500/15 text-amber-700' ?>"><?= $p['out'] ? 'Out' : ((int)$p['stock'] . ' left') ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
      <?php if (array_filter($steps, fn($s) => !$s['done'])): ?>
      <section class="rounded-2xl border border-border bg-card p-5">
        <h2 class="font-display font-bold">Finish setting up</h2>
        <div class="mt-3 space-y-1">
          <?php foreach ($steps as $s): ?>
            <a href="<?= e(ashwa_url('seller/' . $s['href'])) ?>" class="flex items-center gap-3 rounded-xl px-1 py-2">
              <span class="grid size-6 shrink-0 place-items-center rounded-full border text-xs <?= $s['done'] ? 'border-emerald-500 bg-emerald-500 text-white' : 'border-border' ?>"><?= $s['done'] ? '✓' : '' ?></span>
              <span class="flex-1 text-sm font-medium <?= $s['done'] ? 'text-muted line-through' : '' ?>"><?= e($s['label']) ?></span>
              <?php if (!$s['done']): ?><?= ashwa_icon('arrow-right', 'size-4 text-muted') ?><?php endif; ?>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endif; ?>
      <section class="rounded-2xl bg-[#0a0f1f] p-5 text-white">
        <p class="text-xs font-bold tracking-[3px] text-white/50">YOUR PLAN</p>
        <p class="mt-2 font-display text-2xl font-extrabold">Free</p>
        <p class="mt-1 text-sm text-white/60"><?= $productsN ?> products on this install</p>
        <a href="<?= e(ashwa_url('seller/billing.php')) ?>" class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-white px-4 py-2 text-sm font-bold text-black">Upgrade plan <?= ashwa_icon('arrow-right', 'size-4') ?></a>
      </section>
    </div>
  </div>

  <div class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border border-border bg-gradient-to-br from-[#eff6ff] to-card p-5" data-demo-seed data-has-content="<?= $productsN > 0 ? '1' : '0' ?>" data-csrf="<?= e(ashwa_csrf_token()) ?>" data-endpoint="<?= e(ashwa_url('seller/')) ?>">
    <div>
      <p class="font-display text-[1.05rem] font-extrabold"><?= $productsN === 0 ? 'Start with a demo catalog' : 'Refresh demo catalog' ?></p>
      <p class="mt-1 text-sm text-muted">Review the Roar homepage and catalog import in the theme library.</p>
    </div>
    <a href="<?= e(ashwa_url('seller/appearance-theme-library.php?open_demo=1')) ?>" class="inline-flex items-center gap-2 rounded-pill bg-accent px-5 py-2.5 text-sm font-bold text-white shadow-md shadow-accent/25"><?= ashwa_icon('sparkles', 'size-4') ?> <?= $productsN === 0 ? 'Seed demo products' : 'Re-seed demo' ?></a>
  </div>
</div>

<script>
(function(){
  document.querySelectorAll('[data-store-link]').forEach(function(row){
    var url = row.getAttribute('data-url') || '';
    var name = row.getAttribute('data-name') || '';
    var copyBtn = row.querySelector('[data-copy]');
    var shareBtn = row.querySelector('[data-share]');
    async function copy(){
      try {
        await navigator.clipboard.writeText(url);
        var label = row.querySelector('[data-copy-label]');
        if (label) label.textContent = 'Copied';
        copyBtn.classList.add('border-emerald-400/40');
        setTimeout(function(){
          if (label) label.textContent = 'Copy';
          copyBtn.classList.remove('border-emerald-400/40');
        }, 1500);
      } catch (e) {}
    }
    copyBtn && copyBtn.addEventListener('click', copy);
    shareBtn && shareBtn.addEventListener('click', async function(){
      try {
        if (navigator.share) await navigator.share({ title: name, url: url });
        else await copy();
      } catch (e) {}
    });
  });

})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Dashboard';
require ASHWA_ROOT . '/templates/layouts/seller.php';
