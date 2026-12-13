<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$card = ashwa_ui_card_sm();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$filter = ashwa_str($_GET['status'] ?? 'pending', 20);
if (!in_array($filter, ['all', 'pending', 'approved', 'trash'], true)) {
    $filter = 'pending';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $id = (int)($_POST['id'] ?? 0);
    $action = ashwa_str($_POST['action'] ?? '', 20);
    if ($action === 'delete') {
        ashwa_comment_delete($id);
        ashwa_flash('ok', 'Comment deleted.');
    } elseif (in_array($action, ['approved', 'pending', 'trash'], true) && ashwa_comment_set_status($id, $action)) {
        ashwa_flash('ok', $action === 'approved' ? 'Comment approved.' : ($action === 'trash' ? 'Comment moved to trash.' : 'Comment set to pending.'));
    }
    ashwa_redirect(ashwa_url('seller/comments.php?status=' . $filter));
}

$rows = ashwa_comments_list_seller($filter === 'all' ? null : $filter);
$pending = ashwa_count_pending_comments();

ob_start();
?>
<div class="space-y-3">
  <div class="flex flex-wrap items-end justify-between gap-2">
    <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">Comments</h1>
      <p class="mt-0.5 text-[13px] text-muted"><?= $pending ?> waiting for approval. Turn comments on or off in <a class="font-semibold text-foreground underline-offset-2 hover:underline" href="<?= e(ashwa_url('seller/appearance-site.php?tab=discussion')) ?>">Overview → Discussion</a>.</p>
    </div>
  </div>
  <nav class="flex gap-0.5 overflow-x-auto rounded-xl border border-border bg-card/95 p-0.5 [scrollbar-width:none]" aria-label="Comment status">
    <?php foreach (['pending' => 'Pending', 'approved' => 'Approved', 'trash' => 'Trash', 'all' => 'All'] as $key => $lab): ?>
      <a href="<?= e(ashwa_url('seller/comments.php?status=' . $key)) ?>" class="inline-flex shrink-0 items-center rounded-lg px-2.5 py-1.5 text-[12px] font-semibold <?= $filter === $key ? 'bg-foreground text-background' : 'text-muted hover:bg-foreground/5 hover:text-foreground' ?>"><?= e($lab) ?></a>
    <?php endforeach; ?>
  </nav>
  <?= ashwa_seller_flash() ?>
  <?php if (!$rows): ?>
    <div class="<?= e($card) ?> px-5 py-12 text-center">
      <p class="font-display text-lg font-bold">No comments here</p>
      <p class="mt-1 text-sm text-muted">Approved comments show on the blog. Pending ones wait in this list when moderation is on.</p>
    </div>
  <?php else: ?>
    <div class="space-y-2">
      <?php foreach ($rows as $c): ?>
        <article class="<?= e($card) ?> px-4 py-3">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
              <p class="text-[13px] font-semibold"><?= e((string)$c['author_name']) ?> <span class="font-normal text-muted"><?= e((string)$c['author_email']) ?></span></p>
              <p class="text-[11px] text-muted"><?= e(ashwa_format_date((string)($c['created_at'] ?? ''), true)) ?> · <?= e((string)($c['post_title'] ?? 'Blog')) ?></p>
            </div>
            <span class="rounded-full bg-foreground/5 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-muted"><?= e((string)$c['status']) ?></span>
          </div>
          <p class="mt-2 whitespace-pre-wrap text-[14px] leading-relaxed"><?= e((string)$c['body']) ?></p>
          <div class="mt-3 flex flex-wrap gap-2">
            <?php if (($c['status'] ?? '') !== 'approved'): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="approved"><button class="<?= e($btnDark) ?> !px-3 !py-1.5 text-[12px]" type="submit">Approve</button></form>
            <?php endif; ?>
            <?php if (($c['status'] ?? '') !== 'pending'): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="pending"><button class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]" type="submit">Unapprove</button></form>
            <?php endif; ?>
            <?php if (($c['status'] ?? '') !== 'trash'): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="trash"><button class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]" type="submit">Trash</button></form>
            <?php else: ?>
              <form method="post" onsubmit="return confirm('Delete this comment forever?');"><?= ashwa_csrf_field() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="action" value="delete"><button class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]" type="submit">Delete</button></form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Comments';
require ASHWA_ROOT . '/templates/layouts/seller.php';
