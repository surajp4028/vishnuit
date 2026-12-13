<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_appearance_ensure_seeded();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$select = ashwa_ui_select();
$label = ashwa_ui_label();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$tab = ashwa_str($_GET['tab'] ?? 'edit', 20);
if (!in_array($tab, ['edit', 'locations'], true)) {
    $tab = 'edit';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 30);

    if ($action === 'reset') {
        ashwa_appearance_reset_menus();
        ashwa_flash('ok', 'Menus reset to defaults.');
        ashwa_redirect(ashwa_url('seller/appearance-menus.php'));
    }

    if ($action === 'save_menu') {
        $menus = ashwa_appearance_menus();
        $id = ashwa_str($_POST['menu_id'] ?? '', 40);
        $name = ashwa_str($_POST['menu_name'] ?? '', 80) ?: 'Menu';
        $itemsRaw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
        if (!is_array($itemsRaw)) {
            $itemsRaw = [];
        }
        $found = false;
        foreach ($menus as &$m) {
            if ((string)$m['id'] !== $id) {
                continue;
            }
            $m['name'] = $name;
            $m['items'] = $itemsRaw;
            $found = true;
            break;
        }
        unset($m);
        if (!$found) {
            ashwa_flash('error', 'Menu not found.');
            ashwa_redirect(ashwa_url('seller/appearance-menus.php'));
        }
        $locs = ashwa_appearance_locations();
        $assign = (array)($_POST['locations'] ?? []);
        foreach (array_keys(ashwa_appearance_locations_meta()) as $slot) {
            if (!empty($assign[$slot])) {
                $locs[$slot] = $id;
            } elseif (($locs[$slot] ?? null) === $id) {
                $locs[$slot] = null;
            }
        }
        ashwa_appearance_save_menus($menus);
        ashwa_appearance_save_locations($locs);
        ashwa_flash('ok', 'Menu saved.');
        ashwa_redirect(ashwa_url('seller/appearance-menus.php?menu=' . urlencode($id)));
    }

    if ($action === 'create_menu') {
        $menus = ashwa_appearance_menus();
        $name = ashwa_str($_POST['name'] ?? '', 80) ?: 'New menu';
        $id = ashwa_appearance_uid();
        $menus[] = ['id' => $id, 'name' => $name, 'is_default' => false, 'items' => []];
        ashwa_appearance_save_menus($menus);
        ashwa_flash('ok', 'Menu created.');
        ashwa_redirect(ashwa_url('seller/appearance-menus.php?menu=' . urlencode($id)));
    }

    if ($action === 'delete_menu') {
        $id = ashwa_str($_POST['menu_id'] ?? '', 40);
        $menus = ashwa_appearance_menus();
        if (count($menus) <= 1) {
            ashwa_flash('error', 'Keep at least one menu.');
            ashwa_redirect(ashwa_url('seller/appearance-menus.php'));
        }
        if (!ashwa_appearance_menu($id)) {
            ashwa_flash('error', 'Menu not found.');
            ashwa_redirect(ashwa_url('seller/appearance-menus.php'));
        }
        $menus = array_values(array_filter($menus, static fn($m) => (string)$m['id'] !== $id));
        $locs = ashwa_appearance_locations();
        $fallback = (string)($menus[0]['id'] ?? '');
        foreach ($locs as $k => $v) {
            if ($v === $id) {
                $locs[$k] = $fallback ?: null;
            }
        }
        ashwa_appearance_save_menus($menus);
        ashwa_appearance_save_locations($locs);
        ashwa_flash('ok', 'Menu deleted.');
        ashwa_redirect(ashwa_url('seller/appearance-menus.php'));
    }

    if ($action === 'save_locations') {
        $locs = [];
        foreach (array_keys(ashwa_appearance_locations_meta()) as $slot) {
            $locs[$slot] = ashwa_str($_POST['loc'][$slot] ?? '', 40) ?: null;
        }
        ashwa_appearance_save_locations($locs);
        ashwa_flash('ok', 'Locations saved.');
        ashwa_redirect(ashwa_url('seller/appearance-menus.php?tab=locations'));
    }
}

$menus = ashwa_appearance_menus();
$locs = ashwa_appearance_locations();
$locMeta = ashwa_appearance_locations_meta();
$menuId = ashwa_str($_GET['menu'] ?? '', 40);
if ($menuId === '' || !ashwa_appearance_menu($menuId)) {
    $menuId = (string)($menus[0]['id'] ?? '');
}
$current = ashwa_appearance_menu($menuId) ?? $menus[0];
$sources = ashwa_appearance_catalog_sources();
$assignedHere = [];
foreach ($locs as $slot => $mid) {
    if ($mid === $menuId) {
        $assignedHere[$slot] = true;
    }
}

ob_start();
?>
<div class="ashwa-appear space-y-3" data-menus-app>
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div class="flex flex-wrap items-center justify-between gap-2">
    <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">Menus</h1>
      <p class="mt-0.5 text-[13px] text-muted">Link trees for header, footer and more.</p>
    </div>
    <div class="flex flex-wrap items-center gap-1.5">
      <div class="inline-flex rounded-lg border border-border bg-card p-0.5 text-[11px] font-bold">
        <a href="?tab=edit&menu=<?= e(urlencode($menuId)) ?>" class="rounded-md px-2.5 py-1 <?= $tab === 'edit' ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>">Edit</a>
        <a href="?tab=locations" class="rounded-md px-2.5 py-1 <?= $tab === 'locations' ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>">Locations</a>
      </div>
      <form method="post" onsubmit="return confirm('Reset all menus & locations to defaults?');">
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="reset">
        <button type="submit" class="<?= e($btnLight) ?> !px-3 !py-1.5 text-[12px]"><?= ashwa_icon('rotate-ccw', 'size-3.5') ?> Reset</button>
      </form>
    </div>
  </div>
  <?= ashwa_seller_flash() ?>

<?php if ($tab === 'locations'): ?>
  <form method="post" class="<?= e($card) ?> overflow-hidden">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save_locations">
    <div class="border-b border-border px-3 py-2.5">
      <div class="ashwa-sec" style="margin-bottom:0">
        <span class="ashwa-sec-ico"><?= ashwa_icon('layout-grid', 'size-4') ?></span>
        <div>
          <h2 class="font-display text-[15px] font-bold">Where each menu shows</h2>
          <p class="text-[12px] text-muted">One menu per slot — same chrome as Storefront sections.</p>
        </div>
      </div>
    </div>
    <div class="divide-y divide-border">
      <?php foreach ($locMeta as $slot => $meta): ?>
        <div class="flex flex-wrap items-center gap-3 px-3 py-2.5">
          <div class="min-w-0 flex-1">
            <p class="text-[13px] font-semibold"><?= e($meta['label']) ?></p>
            <p class="text-[12px] text-muted"><?= e($meta['hint']) ?></p>
          </div>
          <div class="ashwa-select w-48 shrink-0">
            <select name="loc[<?= e($slot) ?>]" class="<?= e($select) ?>">
              <option value="">— Select —</option>
              <?php foreach ($menus as $m): ?>
                <option value="<?= e($m['id']) ?>" <?= ($locs[$slot] ?? '') === $m['id'] ? 'selected' : '' ?>><?= e($m['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
          </div>
          <?php if (!empty($locs[$slot])): ?>
            <a href="?tab=edit&menu=<?= e(urlencode((string)$locs[$slot])) ?>" class="shrink-0 text-sm font-semibold text-muted hover:text-foreground hover:underline">Edit</a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="border-t border-border px-4 py-4 sm:px-6">
      <button type="submit" class="<?= e($btnDark) ?>"><?= ashwa_icon('check', 'size-3.5') ?> Save locations</button>
    </div>
  </form>
<?php else: ?>

  <div class="<?= e($card) ?> flex flex-wrap items-center gap-2.5 px-3 py-2.5">
    <div class="ashwa-sec" style="margin-bottom:0">
      <span class="ashwa-sec-ico"><?= ashwa_icon('menu', 'size-4') ?></span>
      <div>
        <p class="text-[13px] font-bold">Active menu</p>
        <p class="text-[11px] text-muted">Pick which menu to edit.</p>
      </div>
    </div>
    <form method="get" class="ashwa-select min-w-[12rem] flex-1">
      <input type="hidden" name="tab" value="edit">
      <select name="menu" onchange="this.form.submit()" class="<?= e($select) ?>">
        <?php foreach ($menus as $m): ?>
          <option value="<?= e($m['id']) ?>" <?= $m['id'] === $menuId ? 'selected' : '' ?>><?= e($m['name']) ?></option>
        <?php endforeach; ?>
      </select>
      <span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
    </form>
    <button type="button" data-open-create class="<?= e($btnLight) ?> !py-1.5 text-[12px]"><?= ashwa_icon('plus', 'size-3.5') ?> New</button>
    <?php if (count($menus) > 1): ?>
      <form method="post" onsubmit="return confirm('Delete this menu?');">
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="delete_menu">
        <input type="hidden" name="menu_id" value="<?= e($menuId) ?>">
        <button type="submit" class="inline-flex items-center rounded-full px-2.5 py-1.5 text-[12px] font-semibold text-red-600 hover:bg-red-50">Delete</button>
      </form>
    <?php endif; ?>
  </div>

  <form method="post" id="menu-save-form" class="ashwa-appear-split ashwa-appear-split--menus">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="save_menu">
    <input type="hidden" name="menu_id" value="<?= e($menuId) ?>">
    <input type="hidden" name="items_json" id="items_json" value="">

    <aside class="<?= e($card) ?> self-start overflow-hidden">
      <div class="border-b border-border px-3 py-2.5">
        <div class="ashwa-sec" style="margin-bottom:0">
          <span class="ashwa-sec-ico"><?= ashwa_icon('plus', 'size-3.5') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Add items</h2>
            <p class="text-[12px] text-muted">Pages, products, custom links.</p>
          </div>
        </div>
      </div>
      <?php
      $sections = [
          ['pages', 'Pages', $sources['pages'] ?? []],
          ['categories', 'Product categories', $sources['categories'] ?? []],
          ['products', 'Products', $sources['products'] ?? []],
          ['posts', 'Blog / posts', $sources['posts'] ?? []],
          ['system', 'Account links', $sources['system'] ?? []],
      ];
      foreach ($sections as [$key, $title, $rows]):
      ?>
        <details class="group border-b border-border" <?= $key === 'pages' ? 'open' : '' ?>>
          <summary class="flex cursor-pointer list-none items-center justify-between px-3 py-2 text-[12px] font-semibold marker:content-none [&::-webkit-details-marker]:hidden">
            <span class="truncate"><?= e($title) ?><?php if ($rows): ?><span class="ml-1.5 text-[11px] font-bold text-muted"><?= count($rows) ?></span><?php endif; ?></span>
            <span class="shrink-0 text-muted transition group-open:rotate-180"><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
          </summary>
          <div class="space-y-2 px-3 pb-3">
            <?php if (!$rows): ?>
              <p class="px-1 text-[12px] text-muted">Nothing here yet.</p>
            <?php else: ?>
              <div class="<?= $key === 'pages' ? 'max-h-64' : 'max-h-36' ?> space-y-0.5 overflow-y-auto" data-src-list="<?= e($key) ?>">
                <?php foreach ($rows as $row): ?>
                  <label class="flex cursor-pointer items-center gap-1.5 rounded-lg px-1.5 py-1 text-[12px] hover:bg-foreground/[.04]">
                    <span class="relative grid size-4 shrink-0 place-items-center">
                      <input type="checkbox" class="peer size-4 cursor-pointer appearance-none rounded-[5px] border border-border bg-background checked:border-foreground checked:bg-foreground" data-src-item
                        data-type="<?= e($row['type']) ?>" data-label="<?= e($row['label']) ?>"
                        data-url="<?= e($row['url']) ?>" data-ref="<?= e($row['ref'] ?? '') ?>">
                      <span class="pointer-events-none absolute opacity-0 peer-checked:opacity-100"><?= ashwa_icon('check', 'size-3 text-background') ?></span>
                    </span>
                    <span class="truncate"><?= e($row['label']) ?></span>
                  </label>
                <?php endforeach; ?>
              </div>
              <button type="button" data-add-src="<?= e($key) ?>" class="w-full rounded-lg border border-border bg-background py-1.5 text-[11px] font-bold hover:bg-foreground/5">Add to menu</button>
            <?php endif; ?>
          </div>
        </details>
      <?php endforeach; ?>
      <details class="group">
        <summary class="flex cursor-pointer list-none items-center justify-between px-3 py-2 text-[12px] font-semibold marker:content-none [&::-webkit-details-marker]:hidden">
          Custom link
          <span class="text-muted transition group-open:rotate-180"><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
        </summary>
        <div class="space-y-2 px-3 pb-3">
          <input data-custom-url placeholder="URL" class="<?= e($input) ?> !py-2.5 !text-[13px]">
          <input data-custom-label placeholder="Link text" class="<?= e($input) ?> !py-2.5 !text-[13px]">
          <button type="button" data-add-custom class="w-full rounded-lg border border-border bg-background py-1.5 text-[11px] font-bold hover:bg-foreground/5">Add custom link</button>
        </div>
      </details>
    </aside>

    <div class="min-w-0 space-y-2.5">
      <section class="<?= e($card) ?> p-3.5 sm:p-4">
        <div class="ashwa-sec">
          <span class="ashwa-sec-ico"><?= ashwa_icon('file-text', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Structure</h2>
            <p class="text-[12px] text-muted">Click a row to edit · ↑↓ · → nest · ← out.</p>
          </div>
        </div>
        <label class="mb-4 block">
          <span class="<?= e($label) ?>">Menu name</span>
          <input name="menu_name" value="<?= e($current['name']) ?>" required class="<?= e($input) ?>">
        </label>
        <div class="mb-2 flex items-center justify-between">
          <p class="text-[13px] font-semibold text-muted">Items</p>
          <p class="text-[13px] font-semibold text-muted" data-count></p>
        </div>
        <div id="menu-tree" class="min-h-[180px] overflow-hidden rounded-xl border border-border bg-foreground/[.03]"></div>
      </section>

      <section class="<?= e($card) ?> overflow-hidden">
        <div class="border-b border-border px-3 py-2.5">
          <div class="ashwa-sec" style="margin-bottom:0">
            <span class="ashwa-sec-ico"><?= ashwa_icon('eye', 'size-4') ?></span>
            <div>
              <h2 class="font-display text-[15px] font-bold">Show in</h2>
              <p class="text-[12px] text-muted">Assign this menu to storefront slots.</p>
            </div>
          </div>
        </div>
        <div class="divide-y divide-border">
          <?php foreach ($locMeta as $slot => $meta):
            $owner = $locs[$slot] ?? null;
            $ownerName = null;
            if ($owner && $owner !== $menuId) {
                foreach ($menus as $m) {
                    if ($m['id'] === $owner) { $ownerName = $m['name']; break; }
                }
            }
          ?>
            <div class="flex items-center gap-3 px-3 py-2.5 hover:bg-foreground/[.02]">
              <div class="min-w-0 flex-1 overflow-hidden">
                <p class="truncate text-[13px] font-semibold"><?= e($meta['label']) ?></p>
                <p class="truncate text-[12px] text-muted"><?= e($meta['hint']) ?><?= $ownerName ? ' · replaces ' . e($ownerName) : '' ?></p>
              </div>
              <div class="shrink-0">
                <?= ashwa_ui_switch(['name' => 'locations[' . $slot . ']', 'checked' => !empty($assignedHere[$slot])]) ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-[12px] font-semibold text-muted" data-status>Ready</p>
        <button type="submit" class="<?= e($btnDark) ?>"><?= ashwa_icon('check', 'size-3.5') ?> Save menu</button>
      </div>
    </div>
  </form>

  <div data-create-modal hidden class="fixed inset-0 z-[90] flex items-center justify-center bg-black/40 p-4">
    <form method="post" class="w-full max-w-sm rounded-2xl border border-border bg-card p-5 shadow-xl" onclick="event.stopPropagation()">
      <?= ashwa_csrf_field() ?>
      <input type="hidden" name="action" value="create_menu">
      <p class="font-display text-lg font-bold">New menu</p>
      <p class="mt-0.5 text-[13px] text-muted">Give it a name, then add links.</p>
      <label class="mt-4 block">
        <span class="<?= e($label) ?>">Name</span>
        <input name="name" required autofocus class="<?= e($input) ?>" placeholder="e.g. Footer links">
      </label>
      <div class="mt-5 flex justify-end gap-2">
        <button type="button" data-close-create class="<?= e($btnLight) ?>">Cancel</button>
        <button type="submit" class="<?= e($btnDark) ?>">Create</button>
      </div>
    </form>
  </div>
<?php endif; ?>
</div>

<?php if ($tab === 'edit'): ?>
<script>
(function () {
  var initial = <?= json_encode($current['items'] ?? [], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var items = JSON.parse(JSON.stringify(initial));
  var tree = document.getElementById('menu-tree');
  var jsonField = document.getElementById('items_json');
  var statusEl = document.querySelector('[data-status]');
  var countEl = document.querySelector('[data-count]');
  var openId = null;
  var notice = null;

  function uid() { return 'i_' + Math.random().toString(36).slice(2, 10); }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
    });
  }
  function setStatus(msg, warn) {
    if (!statusEl) return;
    statusEl.textContent = msg;
    statusEl.className = 'text-[12px] font-semibold ' + (warn ? 'text-amber-600' : 'text-muted');
  }
  function flash(msg) {
    notice = msg;
    setStatus(msg, true);
    setTimeout(function () { if (notice === msg) setStatus('Unsaved changes', true); }, 1800);
  }
  function countItems(list) {
    var n = 0;
    (list || []).forEach(function (it) { n += 1 + countItems(it.children); });
    return n;
  }
  function findPath(id, list, trail) {
    list = list || items; trail = trail || [];
    for (var i = 0; i < list.length; i++) {
      var t = trail.concat([{ list: list, index: i, node: list[i] }]);
      if (list[i].id === id) return t;
      if (list[i].children && list[i].children.length) {
        var f = findPath(id, list[i].children, t);
        if (f) return f;
      }
    }
    return null;
  }
  function removeById(id) {
    var path = findPath(id);
    if (!path) return;
    var last = path[path.length - 1];
    last.list.splice(last.index, 1);
  }
  function move(id, dir) {
    var path = findPath(id);
    if (!path) return;
    var last = path[path.length - 1];
    var j = last.index + dir;
    if (j < 0 || j >= last.list.length) return;
    var tmp = last.list[last.index];
    last.list[last.index] = last.list[j];
    last.list[j] = tmp;
    dirty(); render();
  }
  function indent(id) {
    var path = findPath(id);
    if (!path || path.length > 3) return;
    var last = path[path.length - 1];
    if (last.index < 1) { flash('Move it below another item first'); return; }
    var prev = last.list[last.index - 1];
    var node = last.list.splice(last.index, 1)[0];
    prev.children = prev.children || [];
    prev.children.push(node);
    dirty(); render();
  }
  function outdent(id) {
    var path = findPath(id);
    if (!path || path.length < 2) return;
    var last = path[path.length - 1];
    var parentCtx = path[path.length - 2];
    var node = last.list.splice(last.index, 1)[0];
    parentCtx.list.splice(parentCtx.index + 1, 0, node);
    dirty(); render();
  }
  function dirty() { setStatus('Unsaved changes', true); }

  function render() {
    if (!tree) return;
    if (countEl) countEl.textContent = countItems(items) + ' item' + (countItems(items) === 1 ? '' : 's');
    tree.innerHTML = '';
    if (!items.length) {
      tree.innerHTML = '<div class="flex flex-col items-center justify-center px-3 py-10 text-center"><p class="text-[13px] font-semibold">No items yet</p><p class="mt-1 max-w-[12rem] text-[11px] text-muted">Pick items on the left, then Add.</p></div>';
      return;
    }
    function draw(list, depth) {
      list.forEach(function (it) {
        it.children = it.children || [];
        var open = openId === it.id;
        var row = document.createElement('div');
        row.className = 'border-b border-border/70 bg-card last:border-0';
        row.innerHTML =
          '<div class="flex items-center gap-1.5 py-1.5 pr-2" style="padding-left:' + (10 + depth * 14) + 'px">' +
            (depth ? '<span class="text-[10px] font-bold text-muted">↳</span>' : '<span class="grid size-5 place-items-center rounded bg-foreground/5 text-[9px] font-bold text-muted">' + (depth + 1) + '</span>') +
            '<button type="button" data-tog class="min-w-0 flex-1 text-left">' +
              '<span class="block truncate text-[12px] font-semibold">' + esc(it.label) + '</span>' +
              '<span class="block truncate text-[10px] text-muted">' + esc(it.url) + '</span>' +
            '</button>' +
            '<button type="button" data-tog class="grid size-6 place-items-center rounded-md text-muted hover:bg-foreground/5" aria-label="Edit">' + (open ? '▴' : '▾') + '</button>' +
          '</div>' +
          '<div class="' + (open ? '' : 'hidden') + ' space-y-1.5 border-t border-border/50 bg-foreground/[.03] py-2 pr-2" style="padding-left:' + (10 + depth * 14) + 'px" data-panel>' +
            '<label class="block text-[10px] font-bold tracking-wide text-muted uppercase">Label<input data-f="label" value="' + esc(it.label) + '" class="mt-1 h-8 w-full rounded-lg border border-border bg-card px-2 text-[12px]"></label>' +
            '<label class="block text-[10px] font-bold tracking-wide text-muted uppercase">URL<input data-f="url" value="' + esc(it.url) + '" class="mt-1 h-8 w-full rounded-lg border border-border bg-card px-2 text-[12px]"></label>' +
            '<label class="flex items-center gap-2 text-[11px] font-semibold"><input type="checkbox" data-f="blank" ' + (it.target === "_blank" ? "checked" : "") + '> Open in new tab</label>' +
            '<div class="flex flex-wrap gap-1">' +
              '<button type="button" data-up class="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">↑</button>' +
              '<button type="button" data-down class="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">↓</button>' +
              '<button type="button" data-indent class="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">→ Nest</button>' +
              '<button type="button" data-outdent class="rounded-md border border-border bg-card px-1.5 py-0.5 text-[10px] font-semibold">← Out</button>' +
              '<button type="button" data-remove class="rounded-md border border-red-200 bg-card px-1.5 py-0.5 text-[10px] font-semibold text-red-600">Remove</button>' +
            '</div>' +
          '</div>';
        tree.appendChild(row);
        row.querySelectorAll('[data-tog]').forEach(function (b) {
          b.addEventListener('click', function () {
            openId = openId === it.id ? null : it.id;
            render();
          });
        });
        row.querySelectorAll('[data-f]').forEach(function (inp) {
          var ev = inp.type === 'checkbox' ? 'change' : 'input';
          inp.addEventListener(ev, function () {
            var f = inp.getAttribute('data-f');
            if (f === 'blank') it.target = inp.checked ? '_blank' : '_self';
            else it[f] = inp.value;
            dirty();
            if (f === 'label' || f === 'url') {
              var labels = row.querySelectorAll('[data-tog] span');
              if (f === 'label' && labels[0]) labels[0].textContent = it.label;
              if (f === 'url' && labels[1]) labels[1].textContent = it.url;
            }
          });
        });
        row.querySelector('[data-up]').onclick = function () { move(it.id, -1); };
        row.querySelector('[data-down]').onclick = function () { move(it.id, 1); };
        row.querySelector('[data-indent]').onclick = function () { indent(it.id); };
        row.querySelector('[data-outdent]').onclick = function () { outdent(it.id); };
        row.querySelector('[data-remove]').onclick = function () {
          if (openId === it.id) openId = null;
          removeById(it.id); dirty(); render();
        };
        if (it.children.length) draw(it.children, depth + 1);
      });
    }
    draw(items, 0);
  }

  function addItems(rows) {
    rows.forEach(function (r) {
      items.push({
        id: uid(), type: r.type || 'custom', label: r.label, url: r.url,
        target: '_self', badge: '', badge_color: '', ref: r.ref || '', children: []
      });
    });
    dirty(); render();
  }

  document.querySelectorAll('[data-add-src]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var key = btn.getAttribute('data-add-src');
      var box = document.querySelector('[data-src-list="' + key + '"]');
      var rows = [];
      box.querySelectorAll('[data-src-item]:checked').forEach(function (cb) {
        rows.push({ type: cb.dataset.type, label: cb.dataset.label, url: cb.dataset.url, ref: cb.dataset.ref });
        cb.checked = false;
      });
      if (!rows.length) { flash('Select at least one item'); return; }
      addItems(rows);
    });
  });
  document.querySelector('[data-add-custom]')?.addEventListener('click', function () {
    var urlEl = document.querySelector('[data-custom-url]');
    var labelEl = document.querySelector('[data-custom-label]');
    var url = (urlEl?.value || '').trim();
    var label = (labelEl?.value || '').trim();
    if (!url || !label) { flash('Enter URL and link text'); return; }
    if (!/^(https?:\/\/|\/|#|mailto:|tel:)/i.test(url)) url = '/' + url.replace(/^\/+/, '');
    addItems([{ type: 'custom', label: label, url: url }]);
    urlEl.value = ''; labelEl.value = '';
  });

  document.getElementById('menu-save-form')?.addEventListener('submit', function () {
    jsonField.value = JSON.stringify(items);
  });

  var modal = document.querySelector('[data-create-modal]');
  document.querySelector('[data-open-create]')?.addEventListener('click', function () { modal.hidden = false; });
  document.querySelector('[data-close-create]')?.addEventListener('click', function () { modal.hidden = true; });
  modal?.addEventListener('click', function (e) { if (e.target === modal) modal.hidden = true; });

  render();
  setStatus('Ready');
})();
</script>
<?php endif; ?>
<?php
$content = ob_get_clean();
$pageTitle = 'Menus';
require ASHWA_ROOT . '/templates/layouts/seller.php';
