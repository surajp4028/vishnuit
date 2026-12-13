<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$card = ashwa_ui_card();
$filter = ashwa_str($_GET['status'] ?? 'all', 12);
if ($filter === 'all') {
    $filter = '';
}
$ratingFilter = isset($_GET['rating']) ? (int)$_GET['rating'] : 0;
if ($ratingFilter < 1 || $ratingFilter > 5) {
    $ratingFilter = 0;
}
$reviews = ashwa_list_store_reviews($filter !== '' ? $filter : null, $ratingFilter ?: null);

$qs = static function (string $status = '', int $rating = 0): string {
    $parts = [];
    if ($status !== '' && $status !== 'all') {
        $parts[] = 'status=' . urlencode($status);
    }
    if ($rating >= 1 && $rating <= 5) {
        $parts[] = 'rating=' . $rating;
    }
    return $parts ? ('?' . implode('&', $parts)) : '';
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = ashwa_str($_POST['action'] ?? '', 20);
    $rt = ashwa_table('product_reviews');
    $row = $id ? ashwa_fetch("SELECT id FROM `{$rt}` WHERE id=? LIMIT 1", [$id]) : null;
    if ($row) {
        if ($action === 'delete') {
            ashwa_exec("DELETE FROM `{$rt}` WHERE id=?", [$id]);
            ashwa_flash('ok', 'Review deleted.');
        } elseif (in_array($action, ['approved', 'hidden', 'pending'], true)) {
            ashwa_exec("UPDATE `{$rt}` SET status=? WHERE id=?", [$action, $id]);
            ashwa_flash('ok', 'Review updated.');
        }
    }
    ashwa_redirect(ashwa_url('seller/reviews.php' . $qs($filter ?: 'all', $ratingFilter)));
}

$all = ashwa_list_store_reviews(null);
$counts = ['all' => count($all), 'pending' => 0, 'approved' => 0, 'hidden' => 0];
foreach ($all as $r) {
    $st = (string)($r['status'] ?? '');
    if (isset($counts[$st])) {
        $counts[$st]++;
    }
}

ob_start();
?>
<style>
  .ashwa-rev-row {
    display: grid;
    grid-template-columns: 72px minmax(0, 1fr) auto;
    gap: 12px 14px;
    align-items: start;
    padding: 12px 14px;
    border: 1px solid var(--border);
    border-radius: 12px;
    background: var(--card, #fff);
  }
  .ashwa-rev-row + .ashwa-rev-row { margin-top: 8px; }
  .ashwa-rev-thumb {
    width: 72px;
    height: 72px;
    border-radius: 10px;
    overflow: hidden;
    border: 1px solid var(--border);
    background: color-mix(in oklab, var(--foreground) 4%, transparent);
    display: grid;
    place-items: center;
    color: var(--muted);
    flex-shrink: 0;
  }
  .ashwa-rev-thumb img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
  }
  .ashwa-rev-meta { min-width: 0; }
  .ashwa-rev-product {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 6px 10px;
    font-size: 14px;
    line-height: 1.3;
  }
  .ashwa-rev-product a.name {
    font-weight: 700;
    color: var(--foreground);
    text-decoration: none;
  }
  .ashwa-rev-product a.name:hover { color: var(--accent, #2563eb); text-decoration: underline; }
  .ashwa-rev-product .sku {
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    font-size: 11px;
    font-weight: 600;
    color: var(--muted);
    background: color-mix(in oklab, var(--foreground) 5%, transparent);
    border-radius: 4px;
    padding: 1px 6px;
  }
  .ashwa-rev-product a.store {
    font-size: 12px;
    font-weight: 600;
    color: var(--accent, #2563eb);
    text-decoration: none;
  }
  .ashwa-rev-product a.store:hover { text-decoration: underline; }
  .ashwa-rev-who {
    margin-top: 4px;
    font-size: 12px;
    color: var(--muted);
  }
  .ashwa-rev-stars { display: inline-flex; gap: 1px; margin-top: 6px; }
  .ashwa-rev-title { margin-top: 4px; font-size: 13px; font-weight: 700; }
  .ashwa-rev-body {
    margin-top: 2px;
    font-size: 13px;
    line-height: 1.5;
    color: color-mix(in oklab, var(--foreground) 88%, transparent);
    white-space: pre-wrap;
    display: -webkit-box;
    -webkit-line-clamp: 3;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .ashwa-rev-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    justify-content: flex-end;
    align-items: flex-start;
  }
  .ashwa-rev-actions .badge {
    border-radius: 999px;
    padding: 3px 9px;
    font-size: 11px;
    font-weight: 700;
    text-transform: capitalize;
    margin-bottom: 2px;
  }
  .ashwa-rev-actions button {
    border-radius: 999px;
    padding: 5px 10px;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
    border: 1px solid var(--border);
    background: var(--background, #fff);
    color: var(--foreground);
  }
  .ashwa-rev-actions button.primary {
    background: var(--foreground);
    color: var(--background);
    border-color: transparent;
  }
  .ashwa-rev-actions button.danger {
    color: #dc2626;
    border-color: color-mix(in oklab, #dc2626 35%, transparent);
  }
  @media (max-width: 640px) {
    .ashwa-rev-row {
      grid-template-columns: 64px minmax(0, 1fr);
      gap: 10px;
      padding: 10px;
      border-radius: 10px;
    }
    .ashwa-rev-thumb { width: 64px; height: 64px; border-radius: 8px; }
    .ashwa-rev-product { font-size: 13px; gap: 4px 8px; }
    .ashwa-rev-body { -webkit-line-clamp: 2; font-size: 12.5px; }
    .ashwa-rev-actions {
      grid-column: 1 / -1;
      justify-content: flex-start;
      border-top: 1px solid var(--border);
      padding-top: 8px;
      gap: 6px;
    }
    .ashwa-rev-actions button { padding: 6px 10px; }
  }
</style>
<div class="space-y-4">
  <div>
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Buyer reviews</h1>
    <p class="mt-1 text-sm text-muted">Moderate product reviews — approve, hide, or delete.</p>
  </div>
  <?= ashwa_seller_flash() ?>

  <div class="flex gap-2 overflow-x-auto pb-1">
    <?php foreach (['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'hidden' => 'Hidden'] as $k => $lab):
      $n = $counts[$k];
      if ($k !== 'all' && $k !== 'pending' && $n === 0) continue;
      $on = ($filter === '' && $k === 'all') || $filter === $k;
    ?>
      <a href="<?= e(ashwa_url('seller/reviews.php' . $qs($k, $ratingFilter))) ?>" class="shrink-0 rounded-full border px-3.5 py-1.5 text-[12px] font-semibold <?= $on ? 'border-foreground bg-foreground text-background' : 'border-border bg-card text-muted' ?>"><?= e($lab) ?> (<?= $n ?>)</a>
    <?php endforeach; ?>
  </div>

  <div class="flex gap-2 overflow-x-auto pb-1">
    <a href="<?= e(ashwa_url('seller/reviews.php' . $qs($filter ?: 'all', 0))) ?>" class="shrink-0 rounded-full border px-3 py-1 text-[11px] font-semibold <?= $ratingFilter === 0 ? 'border-foreground bg-foreground text-background' : 'border-border bg-card text-muted' ?>">All ratings</a>
    <?php for ($n = 5; $n >= 1; $n--): ?>
      <a href="<?= e(ashwa_url('seller/reviews.php' . $qs($filter ?: 'all', $n))) ?>" class="inline-flex shrink-0 items-center gap-1 rounded-full border px-3 py-1 text-[11px] font-semibold <?= $ratingFilter === $n ? 'border-foreground bg-foreground text-background' : 'border-border bg-card text-muted' ?>"><?= $n ?> <?= ashwa_icon('star', 'size-3') ?></a>
    <?php endfor; ?>
  </div>

  <?php if (!$reviews): ?>
    <div class="<?= e($card) ?> p-10 text-center">
      <p class="font-semibold">No buyer reviews yet</p>
      <p class="mt-1 text-sm text-muted">When a customer leaves a product review, it shows up here for moderation.</p>
    </div>
  <?php else: ?>
    <div>
      <?php foreach ($reviews as $r):
        $st = (string)$r['status'];
        $badge = $st === 'pending' ? 'background:#fef3c7;color:#b45309' : ($st === 'approved' ? 'background:#d1fae5;color:#047857' : 'background:color-mix(in oklab, var(--foreground) 6%, transparent);color:var(--muted)');
        $verified = !empty($r['verified']) || !empty($r['order_id']);
        $pname = (string)($r['product_name'] ?: 'Product');
        $pslug = (string)($r['product_slug'] ?? '');
        $psku = trim((string)($r['product_sku'] ?? ''));
        $pid = (int)($r['product_id'] ?? $r['product_row_id'] ?? 0);
        $imgs = json_decode((string)($r['product_images'] ?? '[]'), true) ?: [];
        $thumb = $imgs ? ashwa_media_url($imgs[0]) : null;
        $storeUrl = $pslug !== '' ? ashwa_url('p/' . $pslug) : null;
        $editUrl = $pid > 0 ? ashwa_url('seller/products.php?edit=' . $pid) : ashwa_url('seller/products.php');
      ?>
        <article class="ashwa-rev-row">
          <a class="ashwa-rev-thumb" href="<?= e($editUrl) ?>" title="Edit product">
            <?php if ($thumb): ?>
              <img src="<?= e($thumb) ?>" alt="">
            <?php else: ?>
              <?= ashwa_icon('package', 'size-5') ?>
            <?php endif; ?>
          </a>
          <div class="ashwa-rev-meta">
            <div class="ashwa-rev-product">
              <a class="name" href="<?= e($editUrl) ?>"><?= e($pname) ?></a>
              <?php if ($psku !== ''): ?><span class="sku"><?= e($psku) ?></span><?php endif; ?>
              <?php if ($storeUrl): ?>
                <a class="store" href="<?= e($storeUrl) ?>" target="_blank" rel="noopener">View ↗</a>
              <?php endif; ?>
            </div>
            <p class="ashwa-rev-who"><?= e($r['customer_name'] ?: 'Customer') ?><?= $verified ? ' · Verified' : '' ?> · <?= e(date('d M Y', strtotime((string)$r['created_at']))) ?></p>
            <p class="ashwa-rev-stars" aria-label="<?= (int)$r['rating'] ?> stars">
              <?php for ($i = 1; $i <= 5; $i++): ?>
                <span class="<?= $i <= (int)$r['rating'] ? 'text-amber-400' : 'text-border' ?>"><?= ashwa_icon('star', 'size-3') ?></span>
              <?php endfor; ?>
            </p>
            <?php if (!empty($r['title'])): ?><p class="ashwa-rev-title"><?= e($r['title']) ?></p><?php endif; ?>
            <?php if (!empty($r['body'])): ?><p class="ashwa-rev-body"><?= e($r['body']) ?></p><?php endif; ?>
            <?php if (!empty($r['media']) && is_array($r['media'])): ?>
              <div style="display:flex;flex-wrap:wrap;gap:6px;margin-top:8px">
                <?php foreach ($r['media'] as $rm): ?>
                  <?php if (($rm['type'] ?? '') === 'video'): ?>
                    <video src="<?= e($rm['url']) ?>" controls playsinline preload="metadata" style="width:120px;height:80px;border-radius:8px;background:#000;object-fit:cover"></video>
                  <?php else: ?>
                    <a href="<?= e($rm['url']) ?>" target="_blank" rel="noopener"><img src="<?= e($rm['url']) ?>" alt="" style="width:56px;height:56px;border-radius:8px;object-fit:cover"></a>
                  <?php endif; ?>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
          <div class="ashwa-rev-actions">
            <span class="badge" style="<?= e($badge) ?>"><?= e($st) ?></span>
            <?php if ($st !== 'approved'): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="approved"><button class="primary" type="submit">Approve</button></form>
            <?php endif; ?>
            <?php if ($st !== 'hidden'): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="hidden"><button type="submit">Hide</button></form>
            <?php endif; ?>
            <form method="post" onsubmit="return confirm('Delete this review permanently?')"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="danger" type="submit">Delete</button></form>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Buyer reviews';
require ASHWA_ROOT . '/templates/layouts/seller.php';
