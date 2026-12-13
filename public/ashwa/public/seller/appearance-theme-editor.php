<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$select = ashwa_ui_select();

$themes = ashwa_installed_themes();
$active = ashwa_active_theme();
$slug = ashwa_str($_POST['theme'] ?? $_GET['theme'] ?? $active, 40);
if (!ashwa_theme_metadata($slug)) {
    $slug = $active;
}
$files = ashwa_theme_editor_files($slug);
$asked = str_replace('\\', '/', (string)($_POST['file'] ?? $_GET['file'] ?? ''));
$file = in_array($asked, $files, true) ? $asked : '';
$body = '';
$saveError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = (string)($_POST['action'] ?? '');
    if ($action === 'create') {
        $made = ashwa_theme_editor_create($slug, (string)($_POST['new_file'] ?? ''));
        if (!$made['ok']) {
            ashwa_flash('error', (string)$made['error']);
            ashwa_redirect(ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=' . rawurlencode($file)));
        }
        ashwa_flash('ok', 'File created.');
        ashwa_redirect(ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=' . rawurlencode((string)$made['file'])));
    }
    if ($action === 'mkdir') {
        $made = ashwa_theme_editor_mkdir($slug, (string)($_POST['new_dir'] ?? ''));
        ashwa_flash($made['ok'] ? 'ok' : 'error', $made['ok'] ? 'Folder created.' : (string)$made['error']);
        ashwa_redirect(ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=' . rawurlencode($file)));
    }
    if ($action === 'delete') {
        $gone = ashwa_theme_editor_delete($slug, $file);
        if (!$gone['ok']) {
            ashwa_flash('error', (string)$gone['error']);
            ashwa_redirect(ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=' . rawurlencode($file)));
        }
        ashwa_flash('ok', 'Deleted ' . $file . '.');
        ashwa_redirect(ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=functions.php'));
    }
    if ($action === 'save') {
        $posted = (string)($_POST['body'] ?? '');
        if ($file === '' || !in_array($file, $files, true)) {
            $saveError = 'That file is not in this theme.';
            $body = $posted;
        } else {
            $saved = ashwa_theme_editor_save($slug, $file, $posted);
            if ($saved['ok']) {
                ashwa_flash('ok', 'Saved ' . $file . '.');
                ashwa_redirect(ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=' . rawurlencode($file)));
            }
            $saveError = (string)($saved['error'] ?? 'Could not save.');
            $body = $posted;
        }
    }
}
if ($saveError !== '' && $file === '') {
    $file = $asked;
} elseif ($file === '' || !in_array($file, $files, true)) {
    $file = in_array('functions.php', $files, true) ? 'functions.php' : ($files[0] ?? '');
}
if ($body === '' && $saveError === '' && $file !== '') {
    $path = ashwa_theme_editor_path($slug, $file);
    $body = $path !== null ? (string)file_get_contents($path) : '';
}

$tree = ashwa_theme_editor_tree($files, ashwa_theme_editor_dirs($slug));
$locked = ashwa_theme_editor_protected($file);
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

$themeName = 'Theme';
foreach ($themes as $meta) {
    if ((string)($meta['slug'] ?? '') === $slug) {
        $themeName = (string)($meta['name'] ?? $slug);
    }
}

ob_start();
?>
<div class="ashwa-appear ashwa-code-app space-y-3">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div class="ashwa-code-head flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">Edit code</h1>
      <p class="mt-0.5 text-[13px] text-muted">Any file in this theme. Saving writes the file. PHP is checked before it is stored.</p>
    </div>
    <form method="get" class="flex items-center gap-2">
      <label class="text-[12px] font-semibold text-muted" for="theme-pick">Theme</label>
      <div class="ashwa-select min-w-[12rem]">
        <select id="theme-pick" name="theme" class="<?= e($select) ?>" onchange="if (window.ashwaCodeDirty && !confirm('Leave without saving?')) { this.value = this.dataset.current; return; } this.form.submit();" data-current="<?= e($slug) ?>">
          <?php foreach ($themes as $meta):
            $ts = (string)($meta['slug'] ?? '');
          ?>
            <option value="<?= e($ts) ?>" <?= $ts === $slug ? 'selected' : '' ?>><?= e((string)($meta['name'] ?? $ts)) ?><?= $ts === $active ? ' · live' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
      </div>
    </form>
  </div>
  <?= ashwa_seller_flash() ?>
  <?php if ($saveError !== ''): ?>
    <div class="ashwa-flash ashwa-flash-err" role="alert"><p><?= e($saveError) ?></p></div>
  <?php endif; ?>

  <div class="ashwa-code-split">
    <aside class="ashwa-code-tree">
      <div class="ashwa-code-tree-hd">
        <span><?= e($themeName) ?></span>
        <span class="ashwa-code-tree-tools">
          <button type="button" data-open-new="file" title="New file"><?= ashwa_icon('file', 'size-3.5') ?></button>
          <button type="button" data-open-new="dir" title="New folder"><?= ashwa_icon('folder', 'size-3.5') ?></button>
        </span>
      </div>
      <form method="post" class="ashwa-code-new" data-new="file" hidden>
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="create">
        <input type="hidden" name="theme" value="<?= e($slug) ?>">
        <input name="new_file" class="<?= e($input) ?> !py-1.5 !text-[12px]" placeholder="template-parts/note.php">
        <button type="submit" class="<?= e($btnDark) ?> !px-2.5 !py-1.5 text-[11px]">Add</button>
      </form>
      <form method="post" class="ashwa-code-new" data-new="dir" hidden>
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="mkdir">
        <input type="hidden" name="theme" value="<?= e($slug) ?>">
        <input name="new_dir" class="<?= e($input) ?> !py-1.5 !text-[12px]" placeholder="template-parts/blocks">
        <button type="submit" class="<?= e($btnDark) ?> !px-2.5 !py-1.5 text-[11px]">Add</button>
      </form>
      <div class="ashwa-code-tree-scroll">
        <?php
        $renderTree = null;
        $renderTree = static function (array $node, int $depth) use (&$renderTree, $slug, $file): void {
            $dirs = $node['dirs'] ?? [];
            ksort($dirs);
            foreach ($dirs as $name => $child) {
                $open = $file !== '' && ($file === $child['path'] || str_starts_with($file, $child['path'] . '/'));
                echo '<details class="ashwa-code-dir"' . ($open ? ' open' : '') . '>';
                echo '<summary style="--d:' . $depth . '"><span class="ashwa-code-chev">' . ashwa_icon('chevron-right', 'size-3') . '</span>' . ashwa_icon('folder', 'size-3.5') . '<span class="truncate">' . e((string)$name) . '</span></summary>';
                $renderTree($child, $depth + 1);
                echo '</details>';
            }
            $rows = $node['files'] ?? [];
            usort($rows, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
            foreach ($rows as $row) {
                $rel = (string)$row['path'];
                $on = $rel === $file;
                $kind = strtolower(pathinfo($rel, PATHINFO_EXTENSION));
                $href = ashwa_url('seller/appearance-theme-editor.php?theme=' . rawurlencode($slug) . '&file=' . rawurlencode($rel));
                echo '<a class="ashwa-code-file is-' . e($kind) . ($on ? ' is-on' : '') . '" style="--d:' . $depth . '" href="' . e($href) . '" data-file-link>' . ashwa_icon('file', 'size-3.5') . '<span class="truncate">' . e((string)$row['name']) . '</span></a>';
            }
        };
        $renderTree($tree, 0);
        ?>
      </div>
    </aside>
    <div class="ashwa-code-main">
      <div class="ashwa-code-tabs">
        <?php if ($file !== ''): ?>
          <span class="ashwa-code-tab is-<?= e($ext) ?>"><?= ashwa_icon('file', 'size-3.5') ?><span class="truncate"><?= e(basename($file)) ?></span></span>
        <?php endif; ?>
        <span class="ashwa-code-tab-actions">
          <button type="submit" form="code-save" class="<?= e($btnDark) ?> !px-3 !py-1 text-[12px]" <?= $file === '' ? 'disabled' : '' ?>>Save</button>
          <?php if ($file !== '' && !$locked): ?>
            <button type="submit" form="code-delete" class="ashwa-code-del" title="Delete file"><?= ashwa_icon('trash', 'size-3.5') ?></button>
          <?php endif; ?>
        </span>
      </div>
      <p class="ashwa-code-crumb"><?= $file !== '' ? e($themeName . ' / ' . $file) : 'No file' ?></p>
      <?php if ($file === ''): ?>
        <p class="p-4 text-[13px] text-muted">This theme has no text files to edit.</p>
      <?php else: ?>
        <form method="post" id="code-save" class="ashwa-code-stage" data-code-form>
          <?= ashwa_csrf_field() ?>
          <input type="hidden" name="action" value="save">
          <input type="hidden" name="theme" value="<?= e($slug) ?>">
          <input type="hidden" name="file" value="<?= e($file) ?>">
          <pre class="ashwa-code-gutter" data-gutter aria-hidden="true">1</pre>
          <textarea name="body" class="ashwa-code-area" spellcheck="false" wrap="off"><?= e($body) ?></textarea>
        </form>
        <?php if (!$locked): ?>
          <form method="post" id="code-delete" onsubmit="return confirm('Delete <?= e($file) ?>? This cannot be undone.');">
            <?= ashwa_csrf_field() ?>
            <input type="hidden" name="action" value="delete">
            <input type="hidden" name="theme" value="<?= e($slug) ?>">
            <input type="hidden" name="file" value="<?= e($file) ?>">
          </form>
        <?php endif; ?>
        <div class="ashwa-code-status">
          <span><?= e($ext !== '' ? strtoupper($ext) : 'TEXT') ?></span>
          <span>UTF-8</span>
          <span data-caret>Ln 1, Col 1</span>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<script>
(function () {
  var form = document.querySelector('[data-code-form]');
  var area = form && form.querySelector('.ashwa-code-area');
  var gutter = document.querySelector('[data-gutter]');
  var caret = document.querySelector('[data-caret]');
  window.ashwaCodeDirty = false;
  document.querySelectorAll('[data-open-new]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.getAttribute('data-open-new');
      document.querySelectorAll('[data-new]').forEach(function (row) {
        var show = row.getAttribute('data-new') === key && row.hidden;
        row.hidden = !show;
        if (show) {
          var input = row.querySelector('input[type="text"], input:not([type])');
          if (input) input.focus();
        }
      });
    });
  });
  if (!form || !area || !gutter) return;
  function paint() {
    var n = area.value.split('\n').length;
    var lines = [];
    for (var i = 1; i <= n; i++) lines.push(String(i));
    gutter.textContent = lines.join('\n');
  }
  function place() {
    if (!caret) return;
    var pos = area.selectionStart || 0;
    var pre = area.value.slice(0, pos);
    var line = pre.split('\n').length;
    var col = pos - pre.lastIndexOf('\n');
    caret.textContent = 'Ln ' + line + ', Col ' + col;
  }
  area.addEventListener('input', function () { window.ashwaCodeDirty = true; paint(); place(); });
  area.addEventListener('scroll', function () { gutter.scrollTop = area.scrollTop; });
  area.addEventListener('keyup', place);
  area.addEventListener('click', place);
  area.addEventListener('keydown', function (e) {
    if ((e.metaKey || e.ctrlKey) && e.key === 's') {
      e.preventDefault();
      window.ashwaCodeDirty = false;
      form.requestSubmit();
      return;
    }
    if (e.key === 'Tab') {
      e.preventDefault();
      var s = area.selectionStart, end = area.selectionEnd;
      area.value = area.value.slice(0, s) + '  ' + area.value.slice(end);
      area.selectionStart = area.selectionEnd = s + 2;
      window.ashwaCodeDirty = true;
      paint();
      place();
    }
  });
  form.addEventListener('submit', function () { window.ashwaCodeDirty = false; });
  window.addEventListener('beforeunload', function (e) {
    if (!window.ashwaCodeDirty) return;
    e.preventDefault();
    e.returnValue = '';
  });
  document.querySelectorAll('[data-file-link]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (window.ashwaCodeDirty && !confirm('Leave without saving?')) e.preventDefault();
    });
  });
  paint();
  place();
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Edit code';
require ASHWA_ROOT . '/templates/layouts/seller.php';
