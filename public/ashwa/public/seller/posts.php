<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$select = ashwa_ui_select();
$label = ashwa_ui_label();
$trashDays = ashwa_post_trash_days();

try {
    ashwa_purge_trashed_posts();
} catch (Throwable) {
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 20);
    if ($action === 'use_text_editor') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1 || !function_exists('ashwa_builder_clear_to_text') || !ashwa_builder_clear_to_text($id, 'post')) {
            ashwa_flash('error', 'Could not switch this post to the text editor.');
        } else {
            ashwa_flash('ok', 'Switched to text editor. The builder layout for this post was cleared.');
        }
        ashwa_redirect(ashwa_url('seller/posts.php?edit=' . $id));
    }
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0) ?: null;
        $content = (string)($_POST['content'] ?? '');
        // One source of truth: if Ashwa Builder owns the post, don't wipe JSON from the text editor.
        if ($id && function_exists('ashwa_entity_uses_builder')) {
            $existing = ashwa_post_by_id($id);
            if ($existing && ashwa_entity_uses_builder($existing)) {
                $content = (string)($existing['content'] ?? '');
            }
        }
        $r = ashwa_post_save([
            'title' => $_POST['title'] ?? '',
            'slug' => $_POST['slug'] ?? '',
            'category_id' => (int)($_POST['category_id'] ?? 0),
            'excerpt' => $_POST['excerpt'] ?? '',
            'content' => $content,
            'cover' => $_POST['cover'] ?? '',
            'published_at' => $_POST['published_at'] ?? date('Y-m-d'),
            'published' => ashwa_str($_POST['save_as'] ?? '', 20) === 'publish' ? 1 : (!empty($_POST['published']) && ashwa_str($_POST['save_as'] ?? '', 20) !== 'draft' ? 1 : 0),
        ], $id);
        if (!$r['ok']) {
            ashwa_flash('error', $r['error'] ?? 'Could not save.');
            ashwa_redirect(ashwa_url('seller/posts.php' . ($id ? '?edit=' . $id : '?new=1')));
        }
        ashwa_flash('ok', $id ? 'Blog updated.' : 'Blog saved.');
        ashwa_redirect(ashwa_url('seller/posts.php?edit=' . (int)$r['id']));
    }
    if ($action === 'delete') {
        ashwa_post_trash((int)($_POST['id'] ?? 0));
        ashwa_flash('ok', 'Moved to Trash. Permanent delete after ' . $trashDays . ' days.');
        ashwa_redirect(ashwa_url('seller/posts.php?chip=trash'));
    }
    if ($action === 'restore') {
        if (ashwa_post_restore((int)($_POST['id'] ?? 0))) {
            ashwa_flash('ok', 'Restored as Draft.');
        }
        ashwa_redirect(ashwa_url('seller/posts.php'));
    }
    if ($action === 'force_delete') {
        ashwa_post_delete((int)($_POST['id'] ?? 0));
        ashwa_flash('ok', 'Permanently deleted.');
        ashwa_redirect(ashwa_url('seller/posts.php?chip=trash'));
    }
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $row = ashwa_post_by_id($id);
        if ($row && empty($row['trashed_at'])) {
            ashwa_exec('UPDATE `' . ashwa_posts_table() . '` SET published=? WHERE id=?', [empty($row['published']) ? 1 : 0, $id]);
            ashwa_flash('ok', empty($row['published']) ? 'Post published.' : 'Post set to Draft.');
        }
        ashwa_redirect(ashwa_url('seller/posts.php'));
    }
    if ($action === 'bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $bulk = ashwa_str($_POST['bulk'] ?? '', 40);
        if (!$ids) {
            ashwa_flash('error', 'Select at least one post.');
            ashwa_redirect(ashwa_url('seller/posts.php'));
        }
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $n = count($ids);
        $t = ashwa_posts_table();
        if ($bulk === 'publish') {
            ashwa_exec("UPDATE `{$t}` SET published=1 WHERE id IN ({$ph}) AND trashed_at IS NULL", $ids);
            ashwa_flash('ok', $n . ' post' . ($n === 1 ? '' : 's') . ' published.');
        } elseif ($bulk === 'draft') {
            ashwa_exec("UPDATE `{$t}` SET published=0 WHERE id IN ({$ph}) AND trashed_at IS NULL", $ids);
            ashwa_flash('ok', $n . ' post' . ($n === 1 ? '' : 's') . ' set to Draft.');
        } elseif ($bulk === 'category') {
            $cid = (int)($_POST['bulk_category_id'] ?? 0);
            if ($cid < 1 || !ashwa_post_category_by_id($cid)) {
                ashwa_flash('error', 'Pick a blog category (or add one in Blog categories).');
                ashwa_redirect(ashwa_url('seller/posts.php'));
            }
            $label = ashwa_post_category_label(['category_id' => $cid, 'category' => '']);
            ashwa_exec("UPDATE `{$t}` SET category_id=?, category=? WHERE id IN ({$ph}) AND trashed_at IS NULL", array_merge([$cid, $label], $ids));
            ashwa_flash('ok', 'Category set to “' . $label . '” for ' . $n . ' post' . ($n === 1 ? '' : 's') . '.');
        } elseif ($bulk === 'trash' || $bulk === 'delete') {
            foreach ($ids as $delId) {
                ashwa_post_trash($delId);
            }
            ashwa_flash('ok', $n . ' post' . ($n === 1 ? '' : 's') . ' moved to Trash.');
            ashwa_redirect(ashwa_url('seller/posts.php?chip=trash'));
        } elseif ($bulk === 'restore') {
            $restored = 0;
            foreach ($ids as $rid) {
                if (ashwa_post_restore($rid)) {
                    $restored++;
                }
            }
            ashwa_flash('ok', $restored . ' restored as Draft.');
        } elseif ($bulk === 'force_delete') {
            foreach ($ids as $fid) {
                ashwa_post_delete($fid);
            }
            ashwa_flash('ok', $n . ' permanently deleted.');
            ashwa_redirect(ashwa_url('seller/posts.php?chip=trash'));
        } else {
            ashwa_flash('error', 'Pick a bulk action.');
        }
        ashwa_redirect(ashwa_url('seller/posts.php'));
    }
}

$catTree = ashwa_post_category_tree();
if (!$catTree) {
    ashwa_post_categories_seed_defaults();
    $catTree = ashwa_post_category_tree();
}
$edit = null;
$panel = false;
if (isset($_GET['edit'])) {
    $edit = ashwa_post_by_id((int)$_GET['edit']);
    $panel = (bool)$edit;
}
if (isset($_GET['new'])) {
    $edit = [
        'id' => 0,
        'title' => '',
        'slug' => '',
        'category' => 'News',
        'excerpt' => '',
        'content' => '<p></p>',
        'cover' => '',
        'published_at' => date('Y-m-d'),
        'published' => 0,
        'trashed_at' => null,
    ];
    $panel = true;
}

$allPosts = ashwa_posts_list_seller();
$chip = ashwa_str($_GET['chip'] ?? 'all', 20);
if (!in_array($chip, ['all', 'live', 'draft', 'trash'], true)) {
    $chip = 'all';
}
$counts = ['all' => 0, 'live' => 0, 'draft' => 0, 'trash' => 0];
foreach ($allPosts as $p) {
    if (!empty($p['trashed_at'])) {
        $counts['trash']++;
    } else {
        $counts['all']++;
        if (!empty($p['published'])) {
            $counts['live']++;
        } else {
            $counts['draft']++;
        }
    }
}
$posts = array_values(array_filter($allPosts, static function (array $p) use ($chip): bool {
    $trashed = !empty($p['trashed_at']);
    if ($chip === 'trash') {
        return $trashed;
    }
    if ($trashed) {
        return false;
    }
    if ($chip === 'live') {
        return !empty($p['published']);
    }
    if ($chip === 'draft') {
        return empty($p['published']);
    }
    return true;
}));

$uploadUrl = ashwa_url('api/upload.php');
$mediaUrl = ashwa_url('seller/media.php');
$csrf = ashwa_csrf_token();
$uploadBase = rtrim(ashwa_url('uploads'), '/') . '/';

ob_start();
if ($panel && is_array($edit)) {
    $editCatId = (int)($edit['category_id'] ?? 0);
    if ($editCatId < 1 && !empty($edit['category'])) {
        foreach ($catTree as $c) {
            if (mb_strtolower((string)$c['name']) === mb_strtolower((string)$edit['category']) || (string)($c['_label'] ?? '') === (string)$edit['category']) {
                $editCatId = (int)$c['id'];
                break;
            }
        }
    }
    if ($editCatId < 1 && $catTree) {
        $prefer = (int)ashwa_site_settings()['default_category_id'];
        foreach ($catTree as $c) {
            if ($prefer > 0 && (int)$c['id'] === $prefer) {
                $editCatId = $prefer;
                break;
            }
        }
        if ($editCatId < 1) {
            $editCatId = (int)$catTree[0]['id'];
        }
    }
    $editTrashed = !empty($edit['trashed_at']);
    require ASHWA_ROOT . '/templates/seller/blog-editor.php';
    $content = ob_get_clean();
    $pageTitle = (int)($edit['id'] ?? 0) ? 'Edit blog' : 'Add blog';
    require ASHWA_ROOT . '/templates/layouts/seller.php';
    return;
}
?>
<div class="space-y-5" data-posts-page>
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight md:text-3xl">Blog &amp; News</h1>
      <p class="mt-1 text-sm text-muted"><?= (int)$counts['all'] ?> post<?= $counts['all'] === 1 ? '' : 's' ?> · live on <a href="<?= e(ashwa_blog_index_url()) ?>" target="_blank" rel="noopener" class="underline underline-offset-2 hover:text-foreground">/<?= e(ashwa_posts_path_prefix()) ?></a></p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="<?= e(ashwa_url('seller/post-categories.php')) ?>" class="<?= e($btnLight) ?>"><?= ashwa_icon('layout-grid', 'size-4') ?> Categories</a>
      <a href="<?= e(ashwa_url('seller/posts.php?new=1')) ?>" class="<?= e($btnDark) ?>"><?= ashwa_icon('plus', 'size-4') ?> Add post</a>
    </div>
  </div>
  <?= ashwa_seller_flash() ?>

  <div class="<?= e($card) ?> space-y-3 p-3.5 sm:p-4">
    <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center">
      <div class="relative min-w-0 flex-1">
        <?= ashwa_icon('search', 'pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted') ?>
        <input type="search" data-posts-q placeholder="Search title or category…" class="h-11 w-full rounded-xl border border-border bg-background pr-4 pl-10 text-sm outline-none transition placeholder:text-muted focus:border-foreground/25">
      </div>
      <select data-posts-cat class="h-11 min-w-0 rounded-xl border border-border bg-background px-3 text-sm outline-none focus:border-foreground/25 sm:w-56">
        <option value="all">All categories</option>
        <?php foreach ($catTree as $c): ?>
          <option value="<?= (int)$c['id'] ?>"><?= e(str_repeat('— ', (int)$c['_depth']) . $c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="flex gap-1 overflow-x-auto border-t border-border pt-3 [scrollbar-width:none]" role="tablist">
      <?php foreach ([['all', 'All'], ['live', 'Published'], ['draft', 'Draft'], ['trash', 'Trash']] as [$k, $lab]): ?>
        <a href="<?= e(ashwa_url('seller/posts.php?chip=' . $k)) ?>" role="tab" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg px-3 py-2 text-[13px] font-semibold transition <?= $chip === $k ? 'bg-foreground text-background' : 'text-muted hover:bg-foreground/5 hover:text-foreground' ?>">
          <span><?= e($lab) ?></span>
          <span class="rounded-md <?= $chip === $k ? 'bg-background/20 text-background' : 'bg-foreground/5 text-muted' ?> px-1.5 py-0.5 text-[11px] font-bold tabular-nums"><?= (int)$counts[$k] ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <form method="post" data-posts-bulk-form class="hidden" id="posts-bulk-form">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="bulk">
    <div class="<?= e($card) ?> space-y-3 p-3 sm:p-3.5">
      <div class="flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
        <p class="text-sm font-semibold" data-posts-bulk-count>0 selected</p>
        <select name="bulk" data-posts-bulk-action class="h-10 min-w-0 flex-1 rounded-xl border border-border bg-background px-3 text-sm outline-none sm:max-w-[15rem] sm:flex-none">
          <option value="">Bulk actions</option>
          <?php if ($chip !== 'trash'): ?>
            <option value="publish">Publish</option>
            <option value="draft">Set to Draft</option>
            <option value="category">Set category…</option>
            <option value="trash">Move to Trash</option>
          <?php else: ?>
            <option value="restore">Restore as Draft</option>
            <option value="force_delete">Delete permanently</option>
          <?php endif; ?>
        </select>
        <button type="submit" class="<?= e($btnDark) ?> h-10 px-4 text-sm">Apply</button>
        <button type="button" data-posts-bulk-clear class="<?= e($btnLight) ?> h-10 px-4 text-sm">Clear</button>
      </div>
      <div data-posts-bulk-cat class="hidden rounded-xl border border-border bg-background p-3">
        <p class="mb-2 text-[12px] font-semibold text-muted">Set category to:</p>
        <select name="bulk_category_id" class="h-10 w-full rounded-xl border border-border bg-background px-3 text-sm">
          <?php foreach ($catTree as $c): ?>
            <option value="<?= (int)$c['id'] ?>"><?= e(str_repeat('— ', (int)$c['_depth']) . $c['_label']) ?></option>
          <?php endforeach; ?>
        </select>
        <p class="mt-2 text-xs text-muted">Manage / add categories in <a href="<?= e(ashwa_url('seller/post-categories.php')) ?>" class="font-semibold underline">Blog categories</a>.</p>
      </div>
      <div data-posts-bulk-ids></div>
    </div>
  </form>

  <div class="<?= e($card) ?> overflow-hidden">
    <?php if (!$posts): ?>
      <div class="p-10 text-center" data-posts-empty>
        <p class="font-semibold"><?= $chip === 'trash' ? 'Trash is empty' : 'No posts yet' ?></p>
        <p class="mt-1 text-sm text-muted"><?= $chip === 'trash' ? 'Deleted posts stay here for ' . $trashDays . ' days.' : 'Share news, offers or tips — they show under News on your store.' ?></p>
        <?php if ($chip !== 'trash'): ?>
          <a href="<?= e(ashwa_url('seller/posts.php?new=1')) ?>" class="<?= e($btnDark) ?> mt-5 inline-flex"><?= ashwa_icon('plus', 'size-4') ?> Write first post</a>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[720px] text-sm">
          <thead class="bg-foreground/[0.03] text-left text-xs text-muted">
            <tr>
              <th class="w-10 px-3 py-3">
                <label class="inline-flex cursor-pointer items-center justify-center"><input type="checkbox" data-posts-check-all class="size-4 accent-foreground"></label>
              </th>
              <th class="w-16 px-4 py-3"></th>
              <th class="px-4 py-3 font-medium">Title</th>
              <th class="px-4 py-3 font-medium">Category</th>
              <th class="px-4 py-3 font-medium">Date</th>
              <th class="px-4 py-3 font-medium">Status</th>
              <th class="px-4 py-3"></th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($posts as $p):
              $cover = ashwa_post_cover_url($p['cover'] ?? null);
              $live = !empty($p['published']) && empty($p['trashed_at']);
              $trashed = !empty($p['trashed_at']);
              $catLabel = ashwa_post_category_label($p);
              $catId = (int)($p['category_id'] ?? 0);
            ?>
              <tr class="border-t border-border hover:bg-foreground/[0.02]" data-posts-row data-cat="<?= $catId ?>" data-title="<?= e(mb_strtolower((string)$p['title'] . ' ' . $catLabel)) ?>">
                <td class="px-3 py-2.5">
                  <label class="inline-flex cursor-pointer items-center justify-center">
                    <input type="checkbox" class="size-4 accent-foreground" data-posts-check value="<?= (int)$p['id'] ?>">
                  </label>
                </td>
                <td class="px-4 py-2.5">
                  <div class="size-10 overflow-hidden rounded-lg border border-border bg-foreground/5">
                    <?php if ($cover): ?><img src="<?= e($cover) ?>" alt="" class="size-full object-cover"><?php endif; ?>
                  </div>
                </td>
                <td class="px-4 py-2.5 font-medium"><?= e($p['title']) ?></td>
                <td class="px-4 py-2.5 text-muted"><?= e($catLabel) ?></td>
                <td class="px-4 py-2.5 text-muted"><?= e(date('d M Y', strtotime((string)$p['published_at']))) ?></td>
                <td class="px-4 py-2.5">
                  <?php if ($trashed): ?>
                    <span class="inline-flex items-center gap-1 rounded-full bg-rose-500/10 px-2.5 py-1 text-xs font-medium text-rose-600"><?= ashwa_icon('trash-2', 'size-3') ?> Trash</span>
                  <?php else: ?>
                    <form method="post" class="inline">
                      <?= ashwa_csrf_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium <?= $live ? 'bg-emerald-500/10 text-emerald-600' : 'bg-foreground/5 text-muted' ?>">
                        <?= ashwa_icon($live ? 'eye' : 'eye-off', 'size-3') ?> <?= $live ? 'Published' : 'Draft' ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-2.5 text-right whitespace-nowrap">
                  <?php if ($trashed): ?>
                    <form method="post" class="inline">
                      <?= ashwa_csrf_field() ?>
                      <input type="hidden" name="action" value="restore">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="inline-flex rounded-lg p-2 text-muted hover:bg-foreground/5" aria-label="Restore"><?= ashwa_icon('rotate-ccw', 'size-4') ?></button>
                    </form>
                    <form method="post" class="inline" onsubmit="return confirm(<?= json_encode('Permanently delete “' . $p['title'] . '”?') ?>)">
                      <?= ashwa_csrf_field() ?>
                      <input type="hidden" name="action" value="force_delete">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="inline-flex rounded-lg p-2 text-muted hover:bg-red-500/10 hover:text-red-500" aria-label="Delete forever"><?= ashwa_icon('trash-2', 'size-4') ?></button>
                    </form>
                  <?php else: ?>
                    <a href="<?= e(ashwa_post_permalink($p)) ?>" target="_blank" rel="noopener" class="mr-1 inline-flex rounded-lg p-2 text-muted hover:bg-foreground/5" aria-label="View"><?= ashwa_icon('eye', 'size-4') ?></a>
                    <a href="<?= e(ashwa_url('seller/posts.php?edit=' . (int)$p['id'])) ?>" class="inline-flex rounded-lg p-2 text-muted hover:bg-accent/10 hover:text-accent" aria-label="Edit"><?= ashwa_icon('pencil', 'size-4') ?></a>
                    <form method="post" class="inline" onsubmit="return confirm(<?= json_encode('Move “' . $p['title'] . '” to Trash?') ?>)">
                      <?= ashwa_csrf_field() ?>
                      <input type="hidden" name="action" value="delete">
                      <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                      <button type="submit" class="inline-flex rounded-lg p-2 text-muted hover:bg-red-500/10 hover:text-red-500" aria-label="Trash"><?= ashwa_icon('trash-2', 'size-4') ?></button>
                    </form>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
(function(){
  var page = document.querySelector('[data-posts-page]');
  if (!page) return;
  var form = document.querySelector('[data-posts-bulk-form]');
  var countEl = form && form.querySelector('[data-posts-bulk-count]');
  var idsBox = form && form.querySelector('[data-posts-bulk-ids]');
  var action = form && form.querySelector('[data-posts-bulk-action]');
  var catBox = form && form.querySelector('[data-posts-bulk-cat]');
  var q = page.querySelector('[data-posts-q]');
  var cat = page.querySelector('[data-posts-cat]');
  var all = page.querySelector('[data-posts-check-all]');

  function selected(){
    return Array.prototype.slice.call(page.querySelectorAll('[data-posts-check]:checked')).map(function(el){ return el.value; });
  }
  function syncBulk(){
    var ids = selected();
    if (!form) return;
    form.classList.toggle('hidden', ids.length === 0);
    if (countEl) countEl.textContent = ids.length + ' selected';
    if (idsBox) {
      idsBox.innerHTML = ids.map(function(id){ return '<input type="hidden" name="ids[]" value="'+id+'">'; }).join('');
    }
    if (all) {
      var boxes = page.querySelectorAll('[data-posts-check]');
      all.checked = boxes.length > 0 && ids.length === boxes.length;
      all.indeterminate = ids.length > 0 && ids.length < boxes.length;
    }
  }
  function filterRows(){
    var term = (q && q.value || '').trim().toLowerCase();
    var c = (cat && cat.value) || 'all';
    page.querySelectorAll('[data-posts-row]').forEach(function(row){
      var okCat = c === 'all' || row.getAttribute('data-cat') === c;
      var okQ = !term || (row.getAttribute('data-title') || '').indexOf(term) !== -1;
      row.classList.toggle('hidden', !(okCat && okQ));
    });
  }
  page.addEventListener('change', function(e){
    if (e.target.matches('[data-posts-check], [data-posts-check-all]')) {
      if (e.target.matches('[data-posts-check-all]')) {
        page.querySelectorAll('[data-posts-row]:not(.hidden) [data-posts-check]').forEach(function(cb){ cb.checked = e.target.checked; });
      }
      syncBulk();
    }
  });
  if (q) q.addEventListener('input', filterRows);
  if (cat) cat.addEventListener('change', filterRows);
  if (action) action.addEventListener('change', function(){
    if (catBox) catBox.classList.toggle('hidden', action.value !== 'category');
  });
  var clearBtn = form && form.querySelector('[data-posts-bulk-clear]');
  if (clearBtn) clearBtn.addEventListener('click', function(){
    page.querySelectorAll('[data-posts-check]').forEach(function(cb){ cb.checked = false; });
    syncBulk();
  });
  if (form) form.addEventListener('submit', function(e){
    var act = action && action.value;
    if (!act) { e.preventDefault(); alert('Pick a bulk action.'); return; }
    if ((act === 'trash' || act === 'force_delete') && !confirm(act === 'force_delete' ? 'Permanently delete selected posts?' : 'Move selected posts to Trash?')) {
      e.preventDefault();
    }
  });
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Blog & News';
require ASHWA_ROOT . '/templates/layouts/seller.php';
