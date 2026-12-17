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

try {
    ashwa_run_migrations();
    ashwa_pages_ensure_seeded();
    // Do not seed the old /builder test draft — that was local-only.
} catch (Throwable) {
}

$chip = ashwa_str($_GET['chip'] ?? 'all', 20);
if (!in_array($chip, ['all', 'publish', 'draft', 'trash'], true)) {
    $chip = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 20);
    $postedId = (int)($_POST['id'] ?? 0);
    $postedRow = $postedId > 0 ? ashwa_page_by_id($postedId) : null;
    if ($postedRow && ashwa_page_editor_locked($postedRow) && in_array($action, ['save', 'trash', 'toggle', 'delete'], true)) {
        ashwa_flash('error', 'The Home page editor stays off. This page is the coded storefront.');
        ashwa_redirect(ashwa_url('seller/pages.php'));
    }
    if ($action === 'use_text_editor') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id < 1 || !function_exists('ashwa_builder_clear_to_text') || !ashwa_builder_clear_to_text($id)) {
            ashwa_flash('error', 'Could not switch this page to the text editor.');
        } else {
            ashwa_flash('ok', 'Switched to text editor. The builder layout for this page was cleared.');
        }
        ashwa_redirect(ashwa_url('seller/pages.php?edit=' . $id));
    }
    // Create (or reuse) the page, then open Ashwa Builder — works before a manual Save.
    if ($action === 'open_builder') {
        $id = (int)($_POST['id'] ?? 0) ?: null;
        if ($id && function_exists('ashwa_builder_edit_url')) {
            ashwa_redirect(ashwa_builder_edit_url($id));
        }
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '') {
            $title = 'Untitled';
        }
        $blank = function_exists('ashwa_builder_encode')
            ? ashwa_builder_encode(['version' => 1, 'fresh' => true, 'nodes' => []])
            : '<p></p>';
        $r = ashwa_page_save([
            'title' => $title,
            'slug' => $_POST['slug'] ?? '',
            'content' => $blank,
            'excerpt' => $_POST['excerpt'] ?? '',
            'status' => 'draft',
            'template' => $_POST['template'] ?? 'full_width',
            'layout' => $_POST['layout'] ?? 'full_width',
            'header_mode' => $_POST['header_mode'] ?? 'default',
            'footer_mode' => $_POST['footer_mode'] ?? 'default',
            'sidebar' => $_POST['sidebar'] ?? 'none',
            'seo_title' => $_POST['seo_title'] ?? '',
            'seo_desc' => $_POST['seo_desc'] ?? '',
            'cover' => $_POST['cover'] ?? '',
            'cover_secondary' => $_POST['cover_secondary'] ?? '',
            'menu_order' => (int)($_POST['menu_order'] ?? 0),
            'meta' => [
                'show_title' => !empty($_POST['show_title']),
                'show_featured' => !empty($_POST['show_featured']),
                'noindex' => !empty($_POST['noindex']),
                'hide_from_search' => !empty($_POST['hide_from_search']),
                'css_class' => (string)($_POST['css_class'] ?? ''),
            ],
        ], null);
        if (empty($r['ok']) || empty($r['id'])) {
            ashwa_flash('error', $r['error'] ?? 'Could not create the page for the builder.');
            ashwa_redirect(ashwa_url('seller/pages.php?new=1'));
        }
        ashwa_redirect(ashwa_builder_edit_url((int)$r['id']));
    }
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0) ?: null;
        $status = ashwa_str($_POST['save_as'] ?? $_POST['status'] ?? 'draft', 20);
        if (!in_array($status, ['draft', 'publish'], true)) {
            $status = !empty($_POST['published']) ? 'publish' : 'draft';
        }
        $content = (string)($_POST['content'] ?? '');
        $title = trim((string)($_POST['title'] ?? ''));
        if ($title === '') {
            $title = 'Untitled';
        }
        // Elementor-style: one source of truth. If the page is owned by Ashwa Builder,
        // never overwrite the JSON from the text editor save.
        if ($id && function_exists('ashwa_page_uses_builder')) {
            $existing = ashwa_page_by_id($id);
            if ($existing && ashwa_page_uses_builder($existing)) {
                $content = (string)($existing['content'] ?? '');
            }
        }
        $r = ashwa_page_save([
            'title' => $title,
            'slug' => $_POST['slug'] ?? '',
            'content' => $content,
            'excerpt' => $_POST['excerpt'] ?? '',
            'status' => $status,
            'template' => $_POST['template'] ?? 'default',
            'layout' => $_POST['layout'] ?? 'default',
            'header_mode' => $_POST['header_mode'] ?? 'default',
            'footer_mode' => $_POST['footer_mode'] ?? 'default',
            'sidebar' => $_POST['sidebar'] ?? 'none',
            'seo_title' => $_POST['seo_title'] ?? '',
            'seo_desc' => $_POST['seo_desc'] ?? '',
            'cover' => $_POST['cover'] ?? '',
            'cover_secondary' => $_POST['cover_secondary'] ?? '',
            'menu_order' => (int)($_POST['menu_order'] ?? 0),
            'meta' => [
                'show_title' => !empty($_POST['show_title']),
                'show_featured' => !empty($_POST['show_featured']),
                'noindex' => !empty($_POST['noindex']),
                'hide_from_search' => !empty($_POST['hide_from_search']),
                'css_class' => (string)($_POST['css_class'] ?? ''),
            ],
        ], $id);
        if (!$r['ok']) {
            ashwa_flash('error', $r['error'] ?? 'Could not save.');
            ashwa_redirect(ashwa_url('seller/pages.php' . ($id ? '?edit=' . $id : '?new=1')));
        }
        ashwa_flash('ok', $id ? 'Page updated.' : 'Page saved.');
        ashwa_redirect(ashwa_url('seller/pages.php?edit=' . (int)$r['id']));
    }
    if ($action === 'trash') {
        if (!ashwa_page_trash((int)($_POST['id'] ?? 0))) {
            ashwa_flash('error', 'The front page stays in the list.');
            ashwa_redirect(ashwa_url('seller/pages.php'));
        }
        ashwa_flash('ok', 'Moved to Trash.');
        ashwa_redirect(ashwa_url('seller/pages.php?chip=trash'));
    }
    if ($action === 'restore') {
        ashwa_page_restore((int)($_POST['id'] ?? 0));
        ashwa_flash('ok', 'Restored as Draft.');
        ashwa_redirect(ashwa_url('seller/pages.php'));
    }
    if ($action === 'delete') {
        if (!ashwa_page_delete((int)($_POST['id'] ?? 0))) {
            ashwa_flash('error', 'System pages can’t be permanently deleted — keep them in Trash or restore.');
        } else {
            ashwa_flash('ok', 'Permanently deleted.');
        }
        ashwa_redirect(ashwa_url('seller/pages.php?chip=trash'));
    }
    if ($action === 'toggle') {
        $id = (int)($_POST['id'] ?? 0);
        $row = ashwa_page_by_id($id);
        if ($row && empty($row['trashed_at'])) {
            $next = ($row['status'] ?? '') === 'publish' ? 'draft' : 'publish';
            ashwa_page_save([
                'title' => $row['title'],
                'slug' => $row['slug'],
                'content' => $row['content'],
                'excerpt' => $row['excerpt'] ?? '',
                'status' => $next,
                'template' => $row['template'] ?? 'default',
                'layout' => $row['layout'] ?? 'default',
                'header_mode' => $row['header_mode'] ?? 'default',
                'footer_mode' => $row['footer_mode'] ?? 'default',
                'sidebar' => $row['sidebar'] ?? 'none',
                'seo_title' => $row['seo_title'] ?? '',
                'seo_desc' => $row['seo_desc'] ?? '',
                'cover' => $row['cover'] ?? '',
                'menu_order' => (int)($row['menu_order'] ?? 0),
            ], $id);
            ashwa_flash('ok', $next === 'publish' ? 'Published.' : 'Set to Draft.');
        }
        ashwa_redirect(ashwa_url('seller/pages.php'));
    }
    if ($action === 'bulk') {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array)($_POST['ids'] ?? [])))));
        $bulk = ashwa_str($_POST['bulk'] ?? '', 40);
        if (!$ids || $bulk === '') {
            ashwa_flash('error', 'Select pages and a bulk action.');
            ashwa_redirect(ashwa_url('seller/pages.php' . ($chip !== 'all' ? '?chip=' . $chip : '')));
        }
        $done = 0;
        $skipped = 0;
        foreach ($ids as $id) {
            $row = ashwa_page_by_id($id);
            if (!$row) {
                continue;
            }
            if (ashwa_page_editor_locked($row) && in_array($bulk, ['publish', 'draft', 'trash', 'delete'], true)) {
                $skipped++;
                continue;
            }
            if ($bulk === 'publish' || $bulk === 'draft') {
                if (!empty($row['trashed_at'])) {
                    $skipped++;
                    continue;
                }
                ashwa_page_save([
                    'title' => $row['title'],
                    'slug' => $row['slug'],
                    'content' => $row['content'],
                    'excerpt' => $row['excerpt'] ?? '',
                    'status' => $bulk === 'publish' ? 'publish' : 'draft',
                    'template' => $row['template'] ?? 'default',
                    'layout' => $row['layout'] ?? 'default',
                    'header_mode' => $row['header_mode'] ?? 'default',
                    'footer_mode' => $row['footer_mode'] ?? 'default',
                    'sidebar' => $row['sidebar'] ?? 'none',
                    'seo_title' => $row['seo_title'] ?? '',
                    'seo_desc' => $row['seo_desc'] ?? '',
                    'cover' => $row['cover'] ?? '',
                    'menu_order' => (int)($row['menu_order'] ?? 0),
                ], $id);
                $done++;
            } elseif ($bulk === 'trash') {
                if (ashwa_page_trash($id)) {
                    $done++;
                } else {
                    $skipped++;
                }
            } elseif ($bulk === 'restore') {
                ashwa_page_restore($id);
                $done++;
            } elseif ($bulk === 'delete') {
                if (!empty($row['is_system'])) {
                    $skipped++;
                    continue;
                }
                if (ashwa_page_delete($id)) {
                    $done++;
                } else {
                    $skipped++;
                }
            }
        }
        $msg = $done . ' page' . ($done === 1 ? '' : 's') . ' updated.';
        if ($skipped) {
            $msg .= ' ' . $skipped . ' skipped.';
        }
        ashwa_flash('ok', $msg);
        $redirChip = $bulk === 'trash' ? 'trash' : ($bulk === 'delete' ? 'trash' : ($bulk === 'restore' ? 'all' : $chip));
        ashwa_redirect(ashwa_url('seller/pages.php' . ($redirChip !== 'all' ? '?chip=' . $redirChip : '')));
    }
    ashwa_redirect(ashwa_url('seller/pages.php'));
}

$editId = (int)($_GET['edit'] ?? 0);
$isNew = isset($_GET['new']);
$edit = null;
if ($editId > 0) {
    $edit = ashwa_page_by_id($editId);
}
if ($isNew && !$edit) {
    $edit = [
        'id' => 0,
        'title' => '',
        'slug' => '',
        'content' => '<p></p>',
        'excerpt' => '',
        'status' => 'draft',
        'template' => 'default',
        'layout' => 'default',
        'header_mode' => 'default',
        'footer_mode' => 'default',
        'sidebar' => 'none',
        'seo_title' => '',
        'seo_desc' => '',
        'cover' => '',
        'menu_order' => 100,
        'is_system' => 0,
    ];
}

$all = $chip === 'trash' ? ashwa_pages_list_seller(true) : ashwa_pages_list_seller(false);
if ($chip === 'publish') {
    $all = array_values(array_filter($all, static fn($p) => ($p['status'] ?? '') === 'publish'));
} elseif ($chip === 'draft') {
    $all = array_values(array_filter($all, static fn($p) => ($p['status'] ?? '') !== 'publish'));
}

$uploadUrl = ashwa_web_path('api/upload');
$mediaUrl = ashwa_web_path('api/media');
$csrf = ashwa_csrf_token();
$uploadBase = rtrim(ashwa_web_path('uploads'), '/');

ob_start();

if (is_array($edit) && ashwa_page_editor_locked($edit)):
?>
<div class="space-y-4">
  <a href="<?= e(ashwa_url('seller/pages.php')) ?>" class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]">Back to pages</a>
  <div class="<?= e($card) ?> space-y-3 p-5">
    <div class="flex flex-wrap items-center gap-2">
      <h1 class="font-display text-2xl font-extrabold tracking-tight"><?= e((string)$edit['title']) ?></h1>
      <span class="rounded-full bg-foreground px-2.5 py-0.5 text-[11px] font-bold text-background">Front page</span>
    </div>
    <p class="max-w-xl text-sm text-muted">The text editor stays off on this page. The live homepage is the coded Roar storefront, so opening the editor would replace that design with a blank text page. View still opens the shop.</p>
    <a href="<?= e(ashwa_page_public_url($edit)) ?>" target="_blank" rel="noopener" class="<?= e($btnDark) ?> !px-3 !py-1.5 text-[12px]">View homepage</a>
  </div>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Home';
require ASHWA_ROOT . '/templates/layouts/seller.php';
return;
endif;

/* ─── WordPress-style canvas + side panel ─── */
if (is_array($edit)):
  $editTrashed = !empty($edit['trashed_at']);
  $isPub = ($edit['status'] ?? '') === 'publish';
  $coverKey = (string)($edit['cover'] ?? '');
  $cover2Key = (string)($edit['cover_secondary'] ?? '');
  $meta = ashwa_page_meta($edit);
  $sysKey = (string)($edit['system_key'] ?? '');
  $baseUrl = rtrim(ashwa_url(''), '/');
  $editPageId = (int)($edit['id'] ?? 0);
  $usesBuilder = $editPageId > 0 && function_exists('ashwa_page_uses_builder') && ashwa_page_uses_builder($edit);
  $builderUrl = $editPageId > 0 && function_exists('ashwa_builder_edit_url') ? ashwa_builder_edit_url($editPageId) : ashwa_url('seller/page-builder.php');
?>
<div class="ashwa-page-editor" data-pages-admin data-panel-open
  data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>">
  <form method="post" data-page-edit class="ashwa-pe-shell">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $editPageId ?>">
    <input type="hidden" name="content" value="" data-page-content>
    <input type="hidden" name="cover" id="page-cover" value="<?= e($coverKey) ?>">
    <input type="hidden" name="cover_secondary" id="page-cover-2" value="<?= e($cover2Key) ?>">

    <header class="ashwa-pe-topbar">
      <a href="<?= e(ashwa_url('seller/pages.php')) ?>" data-pe-back class="ashwa-pe-iconbtn" aria-label="Back"><?= ashwa_icon('arrow-left', 'size-4') ?></a>
      <div class="min-w-0 flex-1">
        <p class="ashwa-pe-topbar-title"><?= $editPageId ? 'Edit page' : 'Add page' ?><?= $sysKey !== '' ? ' · ' . e(ucfirst($sysKey)) : '' ?></p>
      </div>
      <?php if (!$editTrashed): ?>
        <?php if ($editPageId > 0 && !$usesBuilder): ?>
          <a href="<?= e($builderUrl) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> !py-2 text-[12px] shrink-0"><?= ashwa_icon('grid', 'size-3.5') ?> Ashwa Builder</a>
        <?php endif; ?>
        <?php if ($editPageId > 0): ?>
          <a href="<?= e(ashwa_page_public_url($edit)) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> !py-2 text-[12px] shrink-0">View</a>
        <?php endif; ?>
        <button type="submit" name="save_as" value="draft" class="<?= e($btnLight) ?> !py-2 text-[12px] shrink-0">Save draft</button>
        <button type="submit" name="save_as" value="publish" class="<?= e($btnDark) ?> !py-2 px-3 text-[12px] shrink-0"><?= $isPub ? 'Update' : 'Publish' ?></button>
      <?php endif; ?>
      <button type="button" data-pe-panel-toggle class="ashwa-pe-iconbtn lg:hidden" aria-label="Settings" title="Page settings"><?= ashwa_icon('settings', 'size-4') ?></button>
    </header>

    <?= ashwa_seller_flash() ?>

    <?php if ($editTrashed): ?>
      <div class="m-6 max-w-xl rounded-2xl border border-rose-500/25 bg-rose-500/[.06] px-5 py-4 text-sm">This page is in Trash. Restore it from the list to edit.</div>
    <?php else: ?>

    <div class="ashwa-pe-layout">
      <div class="ashwa-pe-canvas">
        <div class="ashwa-pe-paper">
          <?php if ($usesBuilder): ?>
            <input name="title" maxlength="255" value="<?= e((string)($edit['title'] ?? '')) ?>" class="ashwa-pe-title" placeholder="Add title">
            <div class="mt-4 rounded-xl border border-border bg-muted/30 px-5 py-8 text-center">
              <p class="text-sm text-muted">Layout is edited in Ashwa Builder. Title, SEO, and status still save here.</p>
              <div class="mt-4 flex flex-wrap items-center justify-center gap-2">
                <a href="<?= e($builderUrl) ?>" target="_blank" rel="noopener" class="<?= e($btnDark) ?> !px-5 !py-2.5 text-[13px] font-semibold"><?= ashwa_icon('grid', 'size-4') ?> Edit with Ashwa Builder</a>
                <button type="submit" name="action" value="use_text_editor" class="<?= e($btnLight) ?> !px-5 !py-2.5 text-[13px] font-semibold" onclick="return confirm('Switch to the text editor? This clears the Ashwa Builder layout for this page.');">Edit page</button>
              </div>
            </div>
          <?php else: ?>
            <?php require ASHWA_ROOT . '/templates/seller/pe-editor-paper.php'; ?>
          <?php endif; ?>
        </div>

        <div class="ashwa-pe-under">
          <details class="ashwa-pe-acc ashwa-pe-under-card" open>
            <summary>Header &amp; footer</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <label class="block"><span class="<?= e($label) ?>">Header</span>
                <div class="ashwa-select"><select name="header_mode" class="<?= e($select) ?>">
                  <?php foreach (['default' => 'Appearance default', 'solid' => 'Force solid', 'transparent' => 'Force transparent', 'hidden' => 'Hide header'] as $k => $lab): ?>
                    <option value="<?= e($k) ?>" <?= ($edit['header_mode'] ?? '') === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
              <label class="block"><span class="<?= e($label) ?>">Footer</span>
                <div class="ashwa-select"><select name="footer_mode" class="<?= e($select) ?>">
                  <?php foreach (['default' => 'Appearance default', 'hidden' => 'Hide footer'] as $k => $lab): ?>
                    <option value="<?= e($k) ?>" <?= ($edit['footer_mode'] ?? '') === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
              <label class="block"><span class="<?= e($label) ?>">Sidebar</span>
                <div class="ashwa-select"><select name="sidebar" class="<?= e($select) ?>">
                  <?php foreach (['none' => 'None', 'left' => 'Left', 'right' => 'Right'] as $k => $lab): ?>
                    <option value="<?= e($k) ?>" <?= ($edit['sidebar'] ?? '') === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
            </div>
          </details>

          <details class="ashwa-pe-acc ashwa-pe-under-card">
            <summary>SEO</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <label class="block"><span class="<?= e($label) ?>">SEO title</span>
                <input name="seo_title" value="<?= e((string)($edit['seo_title'] ?? '')) ?>" class="<?= e($input) ?>" placeholder="Defaults to page title">
              </label>
              <label class="block"><span class="<?= e($label) ?>">Meta description</span>
                <textarea name="seo_desc" rows="3" class="<?= e($input) ?> resize-y"><?= e((string)($edit['seo_desc'] ?? '')) ?></textarea>
              </label>
              <?= ashwa_ui_toggle(['name'=>'noindex','checked'=>!empty($meta['noindex']),'label'=>'Noindex','compact'=>true]) ?>
              <div class="mt-2"><?= ashwa_ui_toggle(['name'=>'hide_from_search','checked'=>!empty($meta['hide_from_search']),'label'=>'Hide from sitemap','compact'=>true]) ?></div>
            </div>
          </details>

          <details class="ashwa-pe-acc ashwa-pe-under-card">
            <summary>Advanced</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <label class="block"><span class="<?= e($label) ?>">Custom CSS class</span>
                <input name="css_class" value="<?= e((string)($meta['css_class'] ?? '')) ?>" class="<?= e($input) ?>" placeholder="page-landing">
              </label>
              <label class="block"><span class="<?= e($label) ?>">Layout width</span>
                <div class="ashwa-select"><select name="layout" class="<?= e($select) ?>">
                  <?php foreach (['default' => 'Default', 'full_width' => 'Full width', 'narrow' => 'Narrow', 'boxed' => 'Boxed'] as $k => $lab): ?>
                    <option value="<?= e($k) ?>" <?= ($edit['layout'] ?? '') === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
              <label class="block"><span class="<?= e($label) ?>">Order</span>
                <input type="number" name="menu_order" value="<?= (int)($edit['menu_order'] ?? 0) ?>" class="<?= e($input) ?>">
              </label>
              <?= ashwa_ui_toggle(['name'=>'show_title','checked'=>!empty($meta['show_title']),'label'=>'Show page title','compact'=>true]) ?>
            </div>
          </details>
        </div>
      </div>

      <aside class="ashwa-pe-panel" data-pe-panel>
        <div class="ashwa-pe-panel-head">
          <p class="font-semibold">Page</p>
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
              <label class="block">
                <span class="<?= e($label) ?>">URL / slug</span>
                <div class="flex items-center gap-1 rounded-xl border border-border bg-background px-2.5 py-2 text-[12px]">
                  <span class="shrink-0 text-muted">/<?= e(ltrim(parse_url($baseUrl, PHP_URL_PATH) ?: '', '/')) ?>/</span>
                  <input name="slug" value="<?= e((string)($edit['slug'] ?? '')) ?>" class="min-w-0 flex-1 border-0 bg-transparent font-medium outline-none" placeholder="page-slug">
                </div>
              </label>
              <label class="block">
                <span class="<?= e($label) ?>">Template</span>
                <div class="ashwa-select"><select name="template" class="<?= e($select) ?>">
                  <?php
                    $tplChoices = function_exists('ashwa_page_template_choices')
                        ? ashwa_page_template_choices()
                        : ['default' => 'Theme default', 'full_width' => 'Full width'];
                    $curTpl = (string)($edit['template'] ?? 'default');
                    if (!isset($tplChoices[$curTpl])) {
                        $curTpl = 'default';
                    }
                    foreach ($tplChoices as $k => $lab):
                  ?>
                    <option value="<?= e($k) ?>" <?= $curTpl === $k ? 'selected' : '' ?>><?= e($lab) ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
            </div>
          </details>

          <details class="ashwa-pe-acc" open>
            <summary>Featured image</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <div data-image-pick data-input="page-cover" data-kind="banner" data-aspect="aspect-[4/5]" data-label="Set featured image" data-value="<?= e($coverKey) ?>" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
              <div data-image-pick data-input="page-cover-2" data-kind="banner" data-aspect="aspect-square" data-label="Secondary image" data-value="<?= e($cover2Key) ?>" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
              <?= ashwa_ui_toggle(['name'=>'show_featured','checked'=>!empty($meta['show_featured']),'label'=>'Show on page','compact'=>true]) ?>
            </div>
          </details>

          <details class="ashwa-pe-acc" open>
            <summary>Excerpt</summary>
            <div class="ashwa-pe-acc-body">
              <textarea name="excerpt" rows="4" class="<?= e($input) ?> resize-y text-[13px]" placeholder="Short summary for home and SEO"><?= e((string)($edit['excerpt'] ?? '')) ?></textarea>
            </div>
          </details>

          <?php if ($usesBuilder): ?>
          <details class="ashwa-pe-acc">
            <summary>Editor mode</summary>
            <div class="ashwa-pe-acc-body space-y-3">
              <p class="text-[12px] text-muted">Front end uses Ashwa Builder only. Switch back to the text editor clears the builder layout for this page (same idea as Elementor → WordPress editor).</p>
              <button type="submit" name="action" value="use_text_editor" class="<?= e($btnLight) ?> !py-1.5 text-[12px]" onclick="return confirm('Clear the Ashwa Builder layout and switch this page to the text editor?');">Switch to text editor</button>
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
<?php
$content = ob_get_clean();
$pageTitle = (int)($edit['id'] ?? 0) ? 'Edit page' : 'Add page';
require ASHWA_ROOT . '/templates/layouts/seller.php';
return;
endif;

/* ─── List view ─── */
?>
<div class="space-y-4" data-pages-admin>
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Pages</h1>
      <p class="mt-1 text-sm text-muted"><?= ((string)ashwa_option('builder_home', '') === '1' || (function_exists('ashwa_storefront_mode') && ashwa_storefront_mode() === 'builder'))
        ? 'Home is edited in Ashwa Builder. Other pages use the text editor or Builder.'
        : (ashwa_theme_supports('coded_front')
          ? 'This theme draws the shop homepage in code, so the Home page stays locked until Builder home is enabled.'
          : 'Write pages here. The homepage and blog are chosen under Appearance → Overview → Reading.') ?></p>
    </div>
    <a href="<?= e(ashwa_url('seller/pages.php?new=1')) ?>" class="<?= e($btnDark) ?>"><?= ashwa_icon('plus', 'size-4') ?> Add page</a>
  </div>
  <?= ashwa_seller_flash() ?>

  <div class="flex flex-wrap gap-1.5">
    <?php foreach (['all' => 'All', 'publish' => 'Published', 'draft' => 'Drafts', 'trash' => 'Trash'] as $k => $lab): ?>
      <a href="<?= e(ashwa_url('seller/pages.php?chip=' . $k)) ?>" class="rounded-full px-3 py-1 text-[12px] font-bold <?= $chip === $k ? 'bg-foreground text-background' : 'bg-card border border-border text-muted' ?>"><?= e($lab) ?></a>
    <?php endforeach; ?>
  </div>

  <form method="post" data-pages-bulk class="space-y-2">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="bulk">
    <div class="<?= e($card) ?> flex flex-wrap items-center gap-2 p-2.5" data-pages-bulk-bar hidden>
      <p class="text-[12px] font-semibold" data-pages-bulk-count>0 selected</p>
      <select name="bulk" class="h-8 min-w-[9rem] rounded-lg border border-border bg-background px-2 text-[12px] outline-none">
        <option value="">Bulk actions</option>
        <?php if ($chip !== 'trash'): ?>
          <option value="publish">Publish</option>
          <option value="draft">Set to Draft</option>
          <option value="trash">Move to Trash</option>
        <?php else: ?>
          <option value="restore">Restore</option>
          <option value="delete">Delete permanently</option>
        <?php endif; ?>
      </select>
      <button type="submit" class="<?= e($btnDark) ?> !px-3 !py-1.5 text-[12px]" data-pages-bulk-apply>Apply</button>
      <button type="button" class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]" data-pages-bulk-clear>Clear</button>
    </div>

    <div class="<?= e($card) ?> overflow-hidden">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-border bg-foreground/[.03] text-[11px] font-bold tracking-wide text-muted uppercase">
          <tr>
            <th class="w-9 px-3 py-2.5">
              <label class="inline-flex cursor-pointer items-center justify-center">
                <input type="checkbox" data-pages-select-all class="size-3.5 rounded border-border accent-foreground" aria-label="Select all">
              </label>
            </th>
            <th class="w-12 px-1 py-2.5"></th>
            <th class="px-3 py-2.5">Title</th>
            <th class="px-3 py-2.5">Status</th>
            <th class="px-3 py-2.5">Template</th>
            <th class="px-3 py-2.5 text-right">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$all): ?>
            <tr><td colspan="6" class="px-4 py-10 text-center text-muted">No pages yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($all as $p):
            $pub = ($p['status'] ?? '') === 'publish';
            $url = ashwa_page_public_url($p);
            $thumb = ashwa_media_url($p['cover'] ?? null);
            $locked = ashwa_page_editor_locked($p);
            $isFront = $locked || ((string)ashwa_site_settings()['show_on_front'] === 'page' && (int)ashwa_site_settings()['page_on_front'] === (int)$p['id']);
            $canBulk = !$locked && ($chip === 'trash' || empty($p['trashed_at']));
            $pid = (int)$p['id'];
          ?>
            <tr class="border-b border-border/70 hover:bg-foreground/[.02]">
              <td class="px-3 py-2 align-middle">
                <?php if ($canBulk): ?>
                  <label class="inline-flex cursor-pointer items-center justify-center">
                    <input type="checkbox" name="ids[]" value="<?= $pid ?>" data-pages-check class="size-3.5 rounded border-border accent-foreground" aria-label="Select <?= e((string)$p['title']) ?>">
                  </label>
                <?php else: ?>
                  <span class="inline-block size-3.5"></span>
                <?php endif; ?>
              </td>
              <td class="px-1 py-2 align-middle">
                <div class="size-9 overflow-hidden rounded-lg border border-border bg-foreground/[.04]">
                  <?php if ($thumb): ?><img src="<?= e($thumb) ?>" alt="" class="size-full object-cover"><?php endif; ?>
                </div>
              </td>
              <td class="px-3 py-2 align-middle">
                <?php if ($locked): ?>
                  <p class="font-bold leading-snug"><?= e((string)$p['title']) ?></p>
                <?php else: ?>
                  <a href="<?= e(ashwa_url('seller/pages.php?edit=' . $pid)) ?>" class="font-bold leading-snug hover:underline"><?= e((string)$p['title']) ?></a>
                <?php endif; ?>
                <?php if ($isFront): ?><span class="ml-1.5 rounded-full bg-foreground px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-background">Front page</span><?php endif; ?>
                <p class="text-[11px] text-muted"><?= $locked ? 'Homepage' : '/' . e((string)$p['slug']) ?><?= !empty($p['is_system']) && !$locked ? ' · system' : '' ?></p>
              </td>
              <td class="px-3 py-2 align-middle">
                <span class="rounded-full px-2 py-0.5 text-[11px] font-bold <?= $pub ? 'bg-emerald-500/15 text-emerald-700' : 'bg-foreground/5 text-muted' ?>"><?= $pub ? 'Active' : 'Draft' ?></span>
              </td>
              <td class="px-3 py-2 align-middle text-muted"><?= e($locked ? 'Storefront' : (string)($p['template'] ?? 'default')) ?></td>
              <td class="px-3 py-2 align-middle">
                <div class="flex flex-wrap justify-end gap-1.5">
                  <?php if ($chip !== 'trash'): ?>
                    <a href="<?= e($url) ?>" target="_blank" rel="noopener" class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px]">View</a>
                    <?php if ($locked): ?>
                      <span class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px] text-muted">Editor off</span>
                    <?php else: ?>
                      <?php if ((string)($p['system_key'] ?? '') === 'home' && function_exists('ashwa_builder_edit_url')): ?>
                        <a href="<?= e(ashwa_builder_edit_url($pid)) ?>" class="<?= e($btnDark) ?> !px-2.5 !py-1 text-[11px]">Edit with Builder</a>
                      <?php endif; ?>
                      <a href="<?= e(ashwa_url('seller/pages.php?edit=' . $pid)) ?>" class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px]">Edit</a>
                      <button type="submit" form="page-toggle-<?= $pid ?>" class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px]"><?= $pub ? 'Draft' : 'Publish' ?></button>
                      <button type="submit" form="page-trash-<?= $pid ?>" class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px] text-rose-600" onclick="return confirm('Move to Trash?')">Trash</button>
                    <?php endif; ?>
                  <?php else: ?>
                    <button type="submit" form="page-restore-<?= $pid ?>" class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px]">Restore</button>
                    <?php if (empty($p['is_system'])): ?>
                    <button type="submit" form="page-delete-<?= $pid ?>" class="<?= e($btnLight) ?> !px-2.5 !py-1 text-[11px] text-rose-600" onclick="return confirm('Delete forever?')">Delete</button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </form>
  <?php foreach ($all as $p):
    $pid = (int)$p['id'];
    $locked = ashwa_page_editor_locked($p);
  ?>
    <?php if ($chip !== 'trash' && !$locked): ?>
      <form id="page-toggle-<?= $pid ?>" method="post" class="hidden"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $pid ?>"></form>
      <form id="page-trash-<?= $pid ?>" method="post" class="hidden"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="trash"><input type="hidden" name="id" value="<?= $pid ?>"></form>
    <?php elseif ($chip === 'trash'): ?>
      <form id="page-restore-<?= $pid ?>" method="post" class="hidden"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="restore"><input type="hidden" name="id" value="<?= $pid ?>"></form>
      <?php if (empty($p['is_system'])): ?>
      <form id="page-delete-<?= $pid ?>" method="post" class="hidden"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $pid ?>"></form>
      <?php endif; ?>
    <?php endif; ?>
  <?php endforeach; ?>
</div>
<script>
(function () {
  var form = document.querySelector('[data-pages-bulk]');
  if (!form) return;
  var bar = form.querySelector('[data-pages-bulk-bar]');
  var countEl = form.querySelector('[data-pages-bulk-count]');
  var all = form.querySelector('[data-pages-select-all]');
  var apply = form.querySelector('[data-pages-bulk-apply]');
  function checks() { return Array.prototype.slice.call(form.querySelectorAll('[data-pages-check]')); }
  function sync() {
    var list = checks();
    var on = list.filter(function (c) { return c.checked; });
    if (bar) bar.hidden = on.length === 0;
    if (countEl) countEl.textContent = on.length + ' selected';
    if (all) {
      all.checked = list.length > 0 && on.length === list.length;
      all.indeterminate = on.length > 0 && on.length < list.length;
    }
  }
  form.addEventListener('change', function (e) {
    if (e.target === all) {
      checks().forEach(function (c) { c.checked = all.checked; });
    }
    sync();
  });
  form.querySelector('[data-pages-bulk-clear]')?.addEventListener('click', function () {
    checks().forEach(function (c) { c.checked = false; });
    if (all) { all.checked = false; all.indeterminate = false; }
    sync();
  });
  form.addEventListener('submit', function (e) {
    var bulk = form.querySelector('select[name="bulk"]');
    var on = checks().filter(function (c) { return c.checked; });
    if (!on.length || !bulk || !bulk.value) {
      e.preventDefault();
      alert('Select pages and a bulk action.');
      return;
    }
    if ((bulk.value === 'trash' || bulk.value === 'delete') && !confirm(bulk.value === 'delete' ? 'Delete selected pages forever?' : 'Move selected pages to Trash?')) {
      e.preventDefault();
    }
  });
  sync();
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Pages';
require ASHWA_ROOT . '/templates/layouts/seller.php';
