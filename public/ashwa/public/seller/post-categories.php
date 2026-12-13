<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$t = ashwa_post_categories_table();
$pt = ashwa_posts_table();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = ashwa_str($_POST['name'] ?? '', 80);
        $slugIn = ashwa_str($_POST['slug'] ?? '', 90);
        $slug = ashwa_slug($slugIn !== '' ? $slugIn : $name) ?: 'cat';
        $parentRaw = $_POST['parent_id'] ?? '';
        $parent = $parentRaw !== '' ? (int)$parentRaw : null;
        if ($parent) {
            $prow = ashwa_post_category_by_id($parent);
            // Only top-level parents (no deep nesting).
            if (!$prow || !empty($prow['parent_id'])) {
                $parent = null;
            }
        }
        $sort = (int)($_POST['sort'] ?? 0);
        if (strlen($name) < 1) {
            ashwa_flash('error', 'Enter a category name.');
        } elseif ($id) {
            // Don't allow setting parent to self or to own child.
            if ($parent === $id) {
                $parent = null;
            }
            $base = $slug;
            $n = 2;
            while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? AND id<>? LIMIT 1", [$slug, $id])) {
                $slug = $base . '-' . $n;
                $n++;
            }
            ashwa_exec("UPDATE `{$t}` SET name=?, slug=?, parent_id=?, sort=? WHERE id=?", [$name, $slug, $parent, $sort, $id]);
            // Refresh denormalized labels on posts in this category / former children still pointing here.
            foreach (ashwa_fetch_all("SELECT id, category_id FROM `{$pt}` WHERE category_id=?", [$id]) as $p) {
                $label = ashwa_post_category_label(['category_id' => $id, 'category' => $name]);
                ashwa_exec("UPDATE `{$pt}` SET category=? WHERE id=?", [$label, (int)$p['id']]);
            }
            ashwa_flash('ok', 'Category updated.');
        } else {
            $base = $slug;
            $n = 2;
            while (ashwa_fetch("SELECT id FROM `{$t}` WHERE slug=? LIMIT 1", [$slug])) {
                $slug = $base . '-' . $n;
                $n++;
            }
            if ($sort <= 0) {
                $sort = (int)(ashwa_fetch("SELECT COALESCE(MAX(sort),0)+10 n FROM `{$t}`" . ($parent ? ' WHERE parent_id=?' : ' WHERE parent_id IS NULL'), $parent ? [$parent] : [])['n'] ?? 10);
            }
            ashwa_exec("INSERT INTO `{$t}` (name, slug, parent_id, sort) VALUES (?,?,?,?)", [$name, $slug, $parent, $sort]);
            ashwa_flash('ok', $parent ? 'Sub-category added.' : 'Category added.');
        }
    }
    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        ashwa_exec("UPDATE `{$t}` SET parent_id=NULL WHERE parent_id=?", [$id]);
        ashwa_exec("UPDATE `{$pt}` SET category_id=NULL WHERE category_id=?", [$id]);
        ashwa_exec("DELETE FROM `{$t}` WHERE id=?", [$id]);
        ashwa_flash('ok', 'Category deleted.');
    }
    ashwa_redirect(ashwa_url('seller/post-categories.php'));
}

$cats = ashwa_post_category_rows();
$tops = array_values(array_filter($cats, static fn($c) => empty($c['parent_id'])));
$tree = ashwa_post_category_tree();
$counts = [];
foreach (ashwa_fetch_all("SELECT category_id, COUNT(*) n FROM `{$pt}` WHERE trashed_at IS NULL AND category_id IS NOT NULL GROUP BY category_id") as $r) {
    $counts[(int)$r['category_id']] = (int)$r['n'];
}

$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();

ob_start();
?>
<div class="space-y-4">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Blog categories</h1>
      <p class="mt-1 text-sm text-muted">Main categories and optional sub-categories for Blog &amp; News posts.</p>
    </div>
    <a href="<?= e(ashwa_url('seller/posts.php')) ?>" class="text-sm font-semibold text-muted underline-offset-2 hover:text-foreground hover:underline">← Back to posts</a>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="post" class="<?= e($card) ?> space-y-2.5 p-3">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <div class="flex gap-2">
      <input name="name" required maxlength="80" placeholder="Category name, e.g. Festive" class="<?= e($input) ?>">
      <button class="<?= e($btnDark) ?> shrink-0" type="submit"><?= ashwa_icon('plus', 'size-4') ?><span class="hidden sm:inline">Add</span></button>
    </div>
    <label class="flex items-center gap-2 px-1 text-[13px] text-muted">
      <?= ashwa_icon('layout-grid', 'size-4 shrink-0') ?> Put inside
      <select name="parent_id" class="min-w-0 flex-1 rounded-xl border border-border bg-background px-3 py-2 text-[13px] font-semibold text-foreground outline-none">
        <option value="">— Main category (no parent)</option>
        <?php foreach ($tops as $trow): ?>
          <option value="<?= (int)$trow['id'] ?>"><?= e($trow['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </label>
    <p class="px-1 text-xs text-muted">Tip: add “News” as main, then “Delhi NCR” or “Offers” as a sub-category under it.</p>
  </form>

  <div class="<?= e($card) ?> overflow-hidden">
    <?php if (!$tree): ?>
      <p class="p-8 text-center text-sm text-muted">No blog categories yet — add one above.</p>
    <?php endif; ?>
    <?php foreach ($tree as $c):
      $depth = (int)$c['_depth'];
      $n = (int)($counts[(int)$c['id']] ?? 0);
      $kids = count(array_filter($cats, static fn($x) => (int)($x['parent_id'] ?? 0) === (int)$c['id']));
    ?>
      <div class="flex items-center gap-2 border-b border-border px-3 py-2.5 last:border-0 sm:gap-3 sm:px-4 <?= $depth === 1 ? 'bg-foreground/[.02] pl-6 sm:pl-10' : '' ?>">
        <?php if ($depth === 1): ?>
          <?= ashwa_icon('corner-down-right', 'size-4 shrink-0 text-muted') ?>
        <?php else: ?>
          <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5 font-display font-bold"><?= e(mb_substr((string)$c['name'], 0, 1)) ?></span>
        <?php endif; ?>
        <span class="min-w-0 flex-1">
          <span class="block truncate <?= $depth === 0 ? 'font-semibold' : 'text-[14px] font-medium' ?>"><?= e($c['name']) ?></span>
          <span class="text-xs text-muted"><?= $n ?> post<?= $n === 1 ? '' : 's' ?><?= $depth === 0 && $kids ? ' · ' . $kids . ' sub' : '' ?></span>
        </span>
        <form method="post" onsubmit="return confirm(<?= json_encode('Delete “' . $c['name'] . '”? Posts keep their text label but lose this category link.') ?>)">
          <?= ashwa_csrf_field() ?>
          <input type="hidden" name="action" value="delete">
          <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
          <button type="submit" aria-label="Delete" class="grid size-9 place-items-center rounded-full text-red-500 hover:bg-red-500/10"><?= ashwa_icon('trash-2', 'size-4') ?></button>
        </form>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Blog categories';
require ASHWA_ROOT . '/templates/layouts/seller.php';
