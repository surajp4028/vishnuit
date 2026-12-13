<?php
/**
 * Full blog editor — same canvas as Pages.
 * Expects $edit, $editCatId, $catTree, $editTrashed, $btnDark, $btnLight, $input, $select, $label, $csrf.
 */
$peUpload = ashwa_web_path('api/upload');
$peMedia = ashwa_web_path('api/media');
$peBase = rtrim(ashwa_web_path('uploads'), '/');
$isPub = !isset($edit['published']) || !empty($edit['published']);
$coverKey = (string)($edit['cover'] ?? '');
$newsBase = rtrim(ashwa_url('news'), '/');
$peLeaveTitle = 'Save this blog?';
$postId = (int)($edit['id'] ?? 0);
$usesBuilder = $postId > 0 && function_exists('ashwa_entity_uses_builder') && ashwa_entity_uses_builder($edit);
$builderUrl = $postId > 0 && function_exists('ashwa_builder_edit_url') ? ashwa_builder_edit_url($postId, 'post') : '';
?>
<div class="ashwa-page-editor" data-pages-admin data-panel-open
  data-upload="<?= e($peUpload) ?>" data-media="<?= e($peMedia) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($peBase) ?>">
  <form method="post" data-page-edit class="ashwa-pe-shell">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $postId ?>">
    <input type="hidden" name="content" value="" data-page-content>
    <input type="hidden" name="cover" id="post-cover" value="<?= e($coverKey) ?>">

    <header class="ashwa-pe-topbar">
      <a href="<?= e(ashwa_url('seller/posts.php')) ?>" data-pe-back class="ashwa-pe-iconbtn" aria-label="Back"><?= ashwa_icon('arrow-left', 'size-4') ?></a>
      <div class="min-w-0 flex-1">
        <p class="ashwa-pe-topbar-title"><?= $postId ? 'Edit blog' : 'Add blog' ?></p>
      </div>
      <?php if (!$editTrashed): ?>
        <?php if ($postId > 0 && !$usesBuilder && $builderUrl !== ''): ?>
          <a href="<?= e($builderUrl) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> !py-2 text-[12px] shrink-0"><?= ashwa_icon('grid', 'size-3.5') ?> Ashwa Builder</a>
        <?php endif; ?>
        <?php if ($postId > 0 && !empty($edit['published']) && (string)($edit['slug'] ?? '') !== ''): ?>
          <a href="<?= e(ashwa_post_permalink($edit)) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> !py-2 text-[12px]">View</a>
        <?php endif; ?>
        <button type="submit" name="save_as" value="draft" class="<?= e($btnLight) ?> !py-2 text-[12px] shrink-0">Save draft</button>
        <button type="submit" name="save_as" value="publish" class="<?= e($btnDark) ?> !py-2 px-3 text-[12px] shrink-0"><?= $isPub && $postId ? 'Update' : 'Publish' ?></button>
      <?php endif; ?>
      <button type="button" data-pe-panel-toggle class="ashwa-pe-iconbtn lg:hidden" aria-label="Blog settings" title="Blog settings"><?= ashwa_icon('settings', 'size-4') ?></button>
    </header>

    <?= ashwa_seller_flash() ?>

    <?php if ($editTrashed): ?>
      <div class="m-6 max-w-xl rounded-2xl border border-rose-500/25 bg-rose-500/[.06] px-5 py-4 text-sm">This blog is in Trash. Restore it from the list to edit.</div>
    <?php else: ?>

    <div class="ashwa-pe-layout">
      <div class="ashwa-pe-canvas">
        <div class="ashwa-pe-paper">
          <?php if ($usesBuilder): ?>
            <input name="title" maxlength="255" value="<?= e((string)($edit['title'] ?? '')) ?>" class="ashwa-pe-title" placeholder="Add title">
            <div class="mt-4 rounded-xl border border-border bg-muted/30 px-5 py-8 text-center">
              <p class="text-sm text-muted">Layout is edited in Ashwa Builder. Title, category, and status still save here.</p>
              <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                <a href="<?= e($builderUrl) ?>" target="_blank" rel="noopener" class="<?= e($btnDark) ?> !px-5 !py-2.5 text-[13px] font-semibold"><?= ashwa_icon('grid', 'size-4') ?> Edit with Ashwa Builder</a>
                <button type="submit" name="action" value="use_text_editor" class="<?= e($btnLight) ?> !px-5 !py-2.5 text-[13px] font-semibold" onclick="return confirm('Switch to the text editor? This clears the Ashwa Builder layout for this post.');">Edit page</button>
              </div>
            </div>
          <?php else: ?>
            <?php require ASHWA_ROOT . '/templates/seller/pe-editor-paper.php'; ?>
          <?php endif; ?>
        </div>

        <div class="ashwa-pe-under">
          <details class="ashwa-pe-acc ashwa-pe-under-card" open>
            <summary>Category &amp; date</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <label class="block"><span class="<?= e($label) ?>">Category</span>
                <div class="ashwa-select"><select name="category_id" class="<?= e($select) ?>" required>
                  <?php if (!$catTree): ?>
                    <option value="">Add a category first</option>
                  <?php endif; ?>
                  <?php foreach ($catTree as $c): ?>
                    <option value="<?= (int)$c['id'] ?>" <?= $editCatId === (int)$c['id'] ? 'selected' : '' ?>><?= e(str_repeat('— ', (int)$c['_depth']) . ($c['_label'] ?? $c['name'])) ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
              <a href="<?= e(ashwa_url('seller/post-categories.php')) ?>" class="inline-block text-xs font-semibold text-muted underline-offset-2 hover:text-foreground hover:underline">Manage categories</a>
              <label class="block"><span class="<?= e($label) ?>">Publish date</span>
                <input type="date" name="published_at" value="<?= e((string)($edit['published_at'] ?? date('Y-m-d'))) ?>" class="<?= e($input) ?>">
              </label>
            </div>
          </details>
        </div>
      </div>

      <aside class="ashwa-pe-panel" data-pe-panel>
        <div class="ashwa-pe-panel-head">
          <p class="font-semibold">Blog</p>
          <div class="ashwa-pe-panel-actions">
            <button type="button" data-pe-panel-toggle class="grid size-8 place-items-center rounded-md text-muted hover:bg-foreground/5 lg:hidden" aria-label="Close"><?= ashwa_icon('x', 'size-4') ?></button>
          </div>
        </div>
        <div class="ashwa-pe-panel-body">
          <details class="ashwa-pe-acc" open>
            <summary>Summary</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <label class="block">
                <span class="<?= e($label) ?>">Status</span>
                <div class="ashwa-select"><select name="status" class="<?= e($select) ?>">
                  <option value="publish" <?= $isPub ? 'selected' : '' ?>>Published</option>
                  <option value="draft" <?= !$isPub ? 'selected' : '' ?>>Draft</option>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
              <div>
                <span class="<?= e($label) ?>">Permalink</span>
                <p class="mb-1.5 text-[12px] text-muted break-all" data-blog-slug-preview
                  data-style="<?= e((string)ashwa_site_settings()['permalink']) ?>"
                  data-id="<?= $postId ?>"
                  data-date="<?= e((string)($edit['published_at'] ?? date('Y-m-d'))) ?>"
                  data-news="<?= e($newsBase) ?>"
                  data-root="<?= e(ashwa_url()) ?>"><?= e((string)($edit['slug'] ?? '') !== '' ? (string)$edit['slug'] : 'blog-title') ?></p>
                <label class="block">
                  <span class="sr-only">Slug</span>
                  <input name="slug" data-blog-slug value="<?= e((string)($edit['slug'] ?? '')) ?>" class="<?= e($input) ?>" placeholder="auto-from-title" autocomplete="off" spellcheck="false">
                </label>
                <p class="mt-1.5 text-[11px] leading-relaxed text-muted">Same as WordPress. Leave the slug empty and it is built from the blog title. Change it and this exact URL is kept.</p>
              </div>
            </div>
          </details>

          <details class="ashwa-pe-acc" open>
            <summary>Featured image</summary>
            <div class="ashwa-pe-acc-body">
              <div data-image-pick data-input="post-cover" data-kind="banner" data-aspect="aspect-[16/9]" data-label="Set featured image" data-value="<?= e($coverKey) ?>" data-upload="<?= e($peUpload) ?>" data-media="<?= e($peMedia) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($peBase) ?>"></div>
            </div>
          </details>

          <details class="ashwa-pe-acc" open>
            <summary>Excerpt</summary>
            <div class="ashwa-pe-acc-body">
              <textarea name="excerpt" rows="4" class="<?= e($input) ?> resize-y text-[13px]" placeholder="Short summary for the blog list"><?= e((string)($edit['excerpt'] ?? '')) ?></textarea>
            </div>
          </details>

          <?php if ($usesBuilder): ?>
          <details class="ashwa-pe-acc">
            <summary>Editor mode</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <p class="text-[12px] text-muted">Front end uses Ashwa Builder only. Switch back to the text editor clears the builder layout for this post.</p>
              <button type="submit" name="action" value="use_text_editor" class="<?= e($btnLight) ?> !py-1.5 text-[12px]" onclick="return confirm('Clear the Ashwa Builder layout and switch this post to the text editor?');">Switch to text editor</button>
            </div>
          </details>
          <?php endif; ?>
        </div>
      </aside>
    </div>

    <?php require ASHWA_ROOT . '/templates/seller/pe-editor-chrome.php'; ?>
    <?php endif; ?>
  </form>
</div>
<script src="<?= e(ashwa_asset('js/media-crop.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/image-pick.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/page-editor.js')) ?>" defer></script>
<script>
(function () {
  var title = document.querySelector('.ashwa-pe-title');
  var slug = document.querySelector('[data-blog-slug]');
  var prev = document.querySelector('[data-blog-slug-preview]');
  if (!title || !slug || !prev) return;
  function slugify(s) {
    return String(s || '').toLowerCase().trim().replace(/['"]/g, '').replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
  }
  function paint() {
    var raw = slug.value.trim();
    var piece = raw || slugify(title.value) || 'blog-title';
    var style = prev.getAttribute('data-style') || 'post';
    var id = prev.getAttribute('data-id') || '0';
    var parts = String(prev.getAttribute('data-date') || '').split('-');
    var y = parts[0] || '';
    var m = parts[1] || '';
    var d = parts[2] || '';
    var news = prev.getAttribute('data-news') || '';
    var root = prev.getAttribute('data-root') || '';
    if (style === 'plain') prev.textContent = root + '?p=' + (id !== '0' ? id : '123');
    else if (style === 'day') prev.textContent = news + '/' + y + '/' + m + '/' + d + '/' + piece + '/';
    else if (style === 'month') prev.textContent = news + '/' + y + '/' + m + '/' + piece + '/';
    else if (style === 'numeric') prev.textContent = news + '/' + (id !== '0' ? id : '123') + '/';
    else prev.textContent = news + '/' + piece + '/';
  }
  title.addEventListener('input', paint);
  slug.addEventListener('input', paint);
  paint();
})();
</script>
