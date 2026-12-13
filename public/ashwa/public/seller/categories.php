<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$t = ashwa_table('categories');
$pt = ashwa_table('products');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $name = ashwa_str($_POST['name'] ?? '', 80);
        $slugIn = trim((string)($_POST['slug'] ?? ''));
        $slug = ashwa_slug($slugIn !== '' ? $slugIn : $name);
        $parent = isset($_POST['parent_id']) && $_POST['parent_id'] !== '' ? (int)$_POST['parent_id'] : null;
        $sort = (int)($_POST['sort'] ?? 0);
        if (strlen($name) < 1) {
            ashwa_flash('error', 'Enter a name.');
        } elseif ($slug === '') {
            ashwa_flash('error', 'Enter a slug (or leave blank to generate from the name).');
        } elseif ($parent !== null && $id && $parent === $id) {
            ashwa_flash('error', 'A category can’t be its own parent.');
        } else {
            // Only top-level parents; no 3rd nesting level.
            if ($parent !== null) {
                $p = ashwa_fetch("SELECT id, parent_id FROM `{$t}` WHERE id=?", [$parent]);
                if (!$p) {
                    ashwa_flash('error', 'Parent category not found.');
                    ashwa_redirect(ashwa_url('seller/categories.php'));
                }
                if (!empty($p['parent_id'])) {
                    ashwa_flash('error', 'Pick a main category as the parent.');
                    ashwa_redirect(ashwa_url('seller/categories.php'));
                }
                if ($id) {
                    $kids = (int)(ashwa_fetch("SELECT COUNT(*) AS n FROM `{$t}` WHERE parent_id=?", [$id])['n'] ?? 0);
                    if ($kids > 0) {
                        ashwa_flash('error', 'This category has sub-categories — keep it as a main category.');
                        ashwa_redirect(ashwa_url('seller/categories.php'));
                    }
                }
            }
            // Unique slug (exclude self).
            $clash = ashwa_fetch(
                $id
                    ? "SELECT id FROM `{$t}` WHERE slug=? AND id<>? LIMIT 1"
                    : "SELECT id FROM `{$t}` WHERE slug=? LIMIT 1",
                $id ? [$slug, $id] : [$slug]
            );
            if ($clash) {
                $slug .= '-' . substr(base_convert((string)time(), 10, 36), -4);
            }
            if ($id) {
                $exists = ashwa_fetch("SELECT id FROM `{$t}` WHERE id=?", [$id]);
                if (!$exists) {
                    ashwa_flash('error', 'Category not found.');
                } else {
                    ashwa_exec("UPDATE `{$t}` SET name=?, slug=?, parent_id=?, sort=? WHERE id=?", [$name, $slug, $parent, $sort, $id]);
                    ashwa_flash('ok', 'Category updated.');
                }
            } else {
                if ($sort <= 0) {
                    $sort = (int)(ashwa_fetch("SELECT COUNT(*) AS n FROM `{$t}`")['n'] ?? 0);
                }
                ashwa_exec("INSERT INTO `{$t}` (name, slug, parent_id, sort) VALUES (?,?,?,?)", [$name, $slug, $parent, $sort]);
                ashwa_flash('ok', 'Category added.');
            }
        }
    }
    if ($action === 'delete') {
        $id = (int)$_POST['id'];
        $row = ashwa_fetch("SELECT * FROM `{$t}` WHERE id=? LIMIT 1", [$id]);
        if ($row && function_exists('ashwa_category_is_uncategorised') && ashwa_category_is_uncategorised($row)) {
            ashwa_flash('error', 'Uncategorised cannot be deleted. You can rename it.');
            ashwa_redirect(ashwa_url('seller/categories.php'));
        }
        $fallback = function_exists('ashwa_ensure_uncategorised') ? ashwa_ensure_uncategorised() : 0;
        ashwa_exec("UPDATE `{$t}` SET parent_id=NULL WHERE parent_id=?", [$id]);
        if ($fallback > 0 && $fallback !== $id) {
            ashwa_exec("UPDATE `{$pt}` SET category_id=? WHERE category_id=?", [$fallback, $id]);
            try {
                $pc = ashwa_table('product_categories');
                $touched = ashwa_fetch_all("SELECT DISTINCT product_id FROM `{$pc}` WHERE category_id=?", [$id]);
                ashwa_exec("DELETE FROM `{$pc}` WHERE category_id=?", [$id]);
                foreach ($touched as $tr) {
                    $pid = (int)($tr['product_id'] ?? 0);
                    if ($pid < 1) {
                        continue;
                    }
                    $left = ashwa_fetch("SELECT category_id FROM `{$pc}` WHERE product_id=? LIMIT 1", [$pid]);
                    if (!$left) {
                        ashwa_product_set_categories($pid, [$fallback]);
                    }
                }
            } catch (Throwable) {
            }
        } else {
            ashwa_exec("UPDATE `{$pt}` SET category_id=NULL WHERE category_id=?", [$id]);
            try {
                ashwa_exec('DELETE FROM `' . ashwa_table('product_categories') . '` WHERE category_id=?', [$id]);
            } catch (Throwable) {
            }
        }
        ashwa_exec("DELETE FROM `{$t}` WHERE id=?", [$id]);
        ashwa_flash('ok', 'Deleted. Products moved to Uncategorised when needed.');
    }
    ashwa_redirect(ashwa_url('seller/categories.php'));
}

$pc = ashwa_table('product_categories');
// Count via LEFT JOIN (no derived-table outer-ref — MySQL rejects c.id inside FROM (...)).
$cats = ashwa_fetch_all(
    "SELECT c.*, (
        SELECT COUNT(DISTINCT p.id)
        FROM `{$pt}` p
        LEFT JOIN `{$pc}` pc ON pc.product_id = p.id AND pc.category_id = c.id
        WHERE p.status <> 'trash'
          AND (p.category_id = c.id OR pc.product_id IS NOT NULL)
      ) AS product_count
     FROM `{$t}` c
     ORDER BY sort, name"
);
$tops = array_values(array_filter($cats, fn($c) => empty($c['parent_id'])));
$tree = [];
foreach ($tops as $top) {
    $tree[] = $top + ['_depth' => 0];
    foreach ($cats as $c) {
        if ((int)($c['parent_id'] ?? 0) === (int)$top['id']) {
            $tree[] = $c + ['_depth' => 1];
        }
    }
}
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$editId = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

ob_start();
?>
<div class="space-y-4">
  <div>
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Categories</h1>
    <p class="mt-1 text-sm text-muted">Main categories with optional sub-categories. Edit name, slug, or parent anytime.</p>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="post" class="<?= e($card) ?> space-y-2.5 p-3" data-add-cat>
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <div class="flex gap-2">
      <input name="name" required maxlength="80" placeholder="Category name, e.g. Men" class="<?= e($input) ?>" data-add-name>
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
  </form>

  <div class="<?= e($card) ?> overflow-hidden">
    <?php if (!$tree): ?>
      <p class="p-8 text-center text-sm text-muted">No categories yet — add your first one above, e.g. “Men”, then add “T-Shirts” inside it.</p>
    <?php endif; ?>
    <?php foreach ($tree as $c):
      $depth = (int)$c['_depth'];
      $n = (int)$c['product_count'];
      $kids = count(array_filter($cats, fn($x) => (int)($x['parent_id'] ?? 0) === (int)$c['id']));
      $isEdit = $editId === (int)$c['id'];
    ?>
      <div class="border-b border-border last:border-0 <?= $depth === 1 ? 'bg-foreground/[.02]' : '' ?>">
        <?php if ($isEdit): ?>
          <form method="post" class="space-y-2 px-4 py-3 <?= $depth === 1 ? 'pl-10 sm:pl-12' : '' ?>">
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
            <input type="hidden" name="sort" value="<?= (int)$c['sort'] ?>">
            <div>
              <label class="mb-1 block text-[12px] font-semibold text-muted">Name</label>
              <input name="name" required maxlength="80" value="<?= e($c['name']) ?>" autofocus class="<?= e($input) ?> py-2">
            </div>
            <div>
              <label class="mb-1 block text-[12px] font-semibold text-muted">Slug <span class="font-normal">(URL path)</span></label>
              <input name="slug" maxlength="100" value="<?= e($c['slug']) ?>" placeholder="auto-from-name" class="<?= e($input) ?> py-2 font-mono text-[13px]">
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <select name="parent_id" <?= $kids > 0 ? 'disabled' : '' ?> class="min-w-0 flex-1 rounded-xl border border-border bg-background px-3 py-2 text-[13px] font-semibold outline-none disabled:opacity-50">
                <option value="">Main category</option>
                <?php foreach ($tops as $trow):
                  if ((int)$trow['id'] === (int)$c['id']) continue;
                ?>
                  <option value="<?= (int)$trow['id'] ?>" <?= (int)($c['parent_id'] ?? 0) === (int)$trow['id'] ? 'selected' : '' ?>>Inside “<?= e($trow['name']) ?>”</option>
                <?php endforeach; ?>
              </select>
              <?php if ($kids > 0): ?>
                <input type="hidden" name="parent_id" value="">
              <?php endif; ?>
              <button type="submit" aria-label="Save" class="grid size-9 shrink-0 place-items-center rounded-full bg-foreground text-background"><?= ashwa_icon('check', 'size-4') ?></button>
              <a href="<?= e(ashwa_url('seller/categories.php')) ?>" aria-label="Cancel" class="grid size-9 shrink-0 place-items-center rounded-full hover:bg-foreground/5"><?= ashwa_icon('x', 'size-4') ?></a>
            </div>
            <?php if ($kids > 0): ?>
              <p class="text-xs text-muted">Has <?= $kids ?> sub-categor<?= $kids === 1 ? 'y' : 'ies' ?>, so it stays a main category.</p>
            <?php endif; ?>
          </form>
        <?php else: ?>
          <div class="flex items-center gap-2 px-3 py-2.5 sm:gap-3 sm:px-4 <?= $depth === 1 ? 'pl-6 sm:pl-10' : '' ?>">
            <?php if ($depth === 1): ?>
              <?= ashwa_icon('corner-down-right', 'size-4 shrink-0 text-muted') ?>
            <?php else: ?>
              <span class="grid size-9 shrink-0 place-items-center rounded-xl bg-foreground/5 font-display font-bold"><?= e(mb_substr($c['name'], 0, 1)) ?></span>
            <?php endif; ?>
            <span class="min-w-0 flex-1">
              <span class="block truncate <?= $depth === 0 ? 'font-semibold' : 'text-[14px] font-medium' ?>"><?= e($c['name']) ?></span>
              <span class="block truncate text-xs text-muted">/<?= e($c['slug']) ?> · <?= $n ?> product<?= $n === 1 ? '' : 's' ?><?= $depth === 0 && $kids ? ' · ' . $kids . ' sub' : '' ?></span>
            </span>
            <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" target="_blank" rel="noopener" aria-label="View on store" class="hidden size-9 place-items-center rounded-full text-muted hover:bg-foreground/5 sm:grid"><?= ashwa_icon('external-link', 'size-4') ?></a>
            <a href="<?= e(ashwa_url('seller/categories.php?edit=' . (int)$c['id'])) ?>" aria-label="Edit" class="grid size-9 place-items-center rounded-full text-muted hover:bg-foreground/5"><?= ashwa_icon('pencil', 'size-4') ?></a>
            <?php if (function_exists('ashwa_category_is_uncategorised') && ashwa_category_is_uncategorised($c)): ?>
              <span class="grid h-9 place-items-center px-2 text-[11px] font-semibold text-muted" title="Rename ok — delete blocked">Default</span>
            <?php else: ?>
            <form method="post" onsubmit="return confirm(<?= json_encode('Delete “' . $c['name'] . '”? Products move to Uncategorised when needed.') ?>)">
              <?= ashwa_csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
              <button type="submit" aria-label="Delete" class="grid size-9 place-items-center rounded-full text-red-500 hover:bg-red-500/10"><?= ashwa_icon('trash-2', 'size-4') ?></button>
            </form>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <p class="px-1 text-xs text-muted">Main categories show in your store’s menu strip; sub-categories appear inside them and in the shop filters. Pencil = edit name, slug, or parent.</p>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Categories';
require ASHWA_ROOT . '/templates/layouts/seller.php';
