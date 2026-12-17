<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$screen = ashwa_str($_GET['screen'] ?? '', 20);
$q = ashwa_str($_GET['q'] ?? '', 80);
$cat = ashwa_str($_GET['cat'] ?? 'all', 40);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_owner();
    ashwa_require_csrf();
    if (($_POST['action'] ?? '') === 'catalog_install') {
        $result = ashwa_install_catalog_item('plugin', ashwa_str($_POST['slug'] ?? '', 40));
        ashwa_flash($result['ok'] ? 'ok' : 'error', $result['ok'] ? (!empty($result['updated']) ? 'Plugin updated. Previous copy kept for rollback.' : 'Package installed.') : $result['error']);
        ashwa_redirect(ashwa_url('seller/appearance-plugins.php'));
    }
    if (($_POST['action'] ?? '') === 'rollback') {
        $result = ashwa_plugin_rollback(ashwa_str($_POST['slug'] ?? '', 40));
        ashwa_flash($result['ok'] ? 'ok' : 'error', $result['ok'] ? 'Previous plugin version restored.' : $result['error']);
        ashwa_redirect(ashwa_url('seller/appearance-plugins.php'));
    }
    $action = ashwa_str($_POST['action'] ?? '', 20);
    if ($action === 'install') {
        $result = ashwa_plugin_install_upload($_FILES['plugin_zip'] ?? []);
        ashwa_flash($result['ok'] ? 'ok' : 'error', $result['ok']
            ? 'Plugin installed. It stays inactive until you activate it.'
            : (string)$result['error']);
        ashwa_redirect(ashwa_url('seller/appearance-plugins.php'));
    }
    $one = ashwa_str($_POST['slug'] ?? '', 40);
    if ($one !== '' && ashwa_plugin_slug_ok($one)) {
        $slugs = [$one];
    } else {
        $posted = $_POST['slugs'] ?? [];
        $slugs = is_array($posted) ? $posted : [];
        $slugs = array_values(array_unique(array_filter(array_map(
            static fn($s) => ashwa_str((string)$s, 40),
            $slugs
        ), 'ashwa_plugin_slug_ok')));
    }
    if ($slugs === [] && in_array($action, ['activate', 'deactivate', 'delete'], true)) {
        ashwa_flash('error', 'Select at least one plugin.');
        ashwa_redirect(ashwa_url('seller/appearance-plugins.php' . ($q !== '' ? '?q=' . rawurlencode($q) : '')));
    }
    $ok = 0;
    $err = '';
    foreach ($slugs as $slug) {
        $result = match ($action) {
            'activate' => ashwa_plugin_activate($slug),
            'deactivate' => ashwa_plugin_deactivate($slug),
            'delete' => ashwa_plugin_delete($slug, count($slugs) > 1),
            default => ['ok' => false, 'error' => 'Unknown action.'],
        };
        if (!empty($result['ok'])) {
            $ok++;
        } else {
            $err = (string)($result['error'] ?? 'Could not update the plugin.');
        }
    }
    if ($ok > 0) {
        $label = match ($action) {
            'activate' => 'activated',
            'deactivate' => 'deactivated',
            'delete' => 'deleted',
            default => 'updated',
        };
        ashwa_flash('ok', $ok . ' plugin' . ($ok === 1 ? '' : 's') . ' ' . $label . '.');
    }
    if ($err !== '') {
        ashwa_flash('error', $err);
    }
    ashwa_redirect(ashwa_url('seller/appearance-plugins.php' . ($q !== '' ? '?q=' . rawurlencode($q) : '')));
}

$plugins = ashwa_plugins_list('all');
if ($q !== '') {
    $needle = strtolower($q);
    $plugins = array_values(array_filter($plugins, static function (array $plugin) use ($needle): bool {
        $hay = strtolower((string)($plugin['name'] ?? '') . ' ' . (string)($plugin['description'] ?? '') . ' ' . (string)($plugin['slug'] ?? ''));
        return str_contains($hay, $needle);
    }));
}
usort($plugins, static function (array $a, array $b): int {
    $aOn = (string)($a['status'] ?? '') === 'active';
    $bOn = (string)($b['status'] ?? '') === 'active';
    if ($aOn !== $bOn) {
        return $aOn ? -1 : 1;
    }
    return strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
});

$pluginFile = static function (array $plugin, string $name): string {
    $slug = (string)($plugin['slug'] ?? '');
    if ($slug === '' || !ashwa_plugin_slug_ok($slug) || !preg_match('/^[a-z0-9.-]+$/', $name)) {
        return '';
    }
    $path = ashwa_plugins_dir() . '/' . $slug . '/' . $name;
    return is_file($path) ? $path : '';
};
$pluginMeta = static function (array $plugin) use ($pluginFile): array {
    $path = $pluginFile($plugin, 'plugin.json');
    if ($path === '') {
        return [];
    }
    $decoded = json_decode((string)file_get_contents($path), true);
    return is_array($decoded) ? $decoded : [];
};
$pluginCover = static function (array $plugin) use ($pluginFile): string {
    foreach (['cover.svg', 'cover.png', 'screenshot.png', 'icon.svg'] as $name) {
        $path = $pluginFile($plugin, $name);
        if ($path === '') {
            continue;
        }
        $raw = file_get_contents($path);
        if (!is_string($raw) || $raw === '') {
            continue;
        }
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'svg' => 'image/svg+xml',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            default => '',
        };
        if ($mime === '') {
            continue;
        }
        return 'data:' . $mime . ';base64,' . base64_encode($raw);
    }
    return '';
};

ob_start();
?>
<div class="ashwa-appear space-y-4">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <?= ashwa_seller_flash() ?>

  <?php if ($screen === 'add'):
    $catalog = ashwa_marketplace_catalog(isset($_GET['refresh']));
    $dirPlugins = ashwa_marketplace_filter_plugins($catalog['plugins'] ?? [], $cat, $q);
    $installedSlugs = array_map(static fn($p) => (string)($p['slug'] ?? ''), ashwa_plugins_list('all'));
    $pluginCats = ashwa_marketplace_plugin_categories();
    $pluginSuggest = ashwa_marketplace_suggest_items($catalog['plugins'] ?? []);
  ?>
    <div class="ashwa-theme-head">
      <div class="ashwa-theme-title">
        <h1 class="font-display font-extrabold tracking-tight">Add Plugins</h1>
        <a class="ashwa-theme-addbtn" href="<?= e(ashwa_url('seller/appearance-plugins.php')) ?>">Installed</a>
      </div>
    </div>
    <div class="ashwa-theme-upload">
      <p>If you have a plugin in a .zip format, you may install it by uploading it here. The zip needs plugin.json with a name, slug, version, and description, plus plugin.php.</p>
      <p class="mt-2 text-sm text-muted">Will it run on this shop? Ashwa <?= e(ASHWA_VERSION) ?> plus a signed zip or a pinned SHA-256. What changes? The plugin folder and its database row — catalog and orders stay. How do I go back? Re-upload the last zip, or use Restore previous after an update (stored under storage/plugin-rollback). Place a block on the product page with the <code>ashwa_product_extra_html</code> filter — no PHP edit of the theme.</p>
      <form method="post" enctype="multipart/form-data" class="ashwa-theme-drop">
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="install">
        <input id="ashwa-plugin-zip" type="file" name="plugin_zip" accept=".zip,application/zip" required>
        <label class="ashwa-theme-file" for="ashwa-plugin-zip">Choose File</label>
        <span class="ashwa-theme-filename" data-plugin-filename>No file chosen</span>
        <button type="submit" class="ashwa-theme-install">Install Now</button>
      </form>
    </div>
    <section class="ashwa-theme-directory">
      <form method="get" class="ashwa-theme-dirbar">
        <input type="hidden" name="screen" value="add">
        <input type="hidden" name="cat" value="<?= e($cat) ?>">
        <label for="ashwa-plugin-dir-q">Search Plugins</label>
        <input id="ashwa-plugin-dir-q" name="q" value="<?= e($q) ?>" placeholder="Search plugins like Shopify" data-mp-suggest data-mp-items="<?= e(json_encode($pluginSuggest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>">
        <a class="ashwa-theme-dir-refresh" href="<?= e(ashwa_url('seller/appearance-plugins.php?screen=add&refresh=1&cat=' . rawurlencode($cat) . ($q !== '' ? '&q=' . rawurlencode($q) : ''))) ?>">Refresh</a>
      </form>
      <div class="ashwa-theme-dircats" role="tablist" aria-label="Plugin categories">
        <?php foreach ($pluginCats as $c):
          $cid = (string)$c['id'];
          $href = ashwa_url('seller/appearance-plugins.php?screen=add&cat=' . rawurlencode($cid) . ($q !== '' ? '&q=' . rawurlencode($q) : ''));
        ?>
          <a href="<?= e($href) ?>" class="ashwa-theme-dircat<?= $cat === $cid ? ' is-on' : '' ?>"><?= e((string)$c['label']) ?></a>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($catalog['notice'])): ?>
        <p class="ashwa-theme-dirnote"><?= e((string)$catalog['notice']) ?> Source: <?= e((string)($catalog['source'] ?? 'seed')) ?>.</p>
      <?php endif; ?>
      <?php if (!$dirPlugins): ?>
        <div class="ashwa-theme-dirblank">
          <strong>No plugins found</strong>
          <p>Nothing matched that search or category.</p>
        </div>
      <?php else: ?>
        <div class="ashwa-theme-dirgrid">
          <?php foreach ($dirPlugins as $pl):
            $slug = (string)($pl['slug'] ?? '');
            $name = (string)($pl['name'] ?? $slug);
            $icon = (string)($pl['icon'] ?? '');
            $shot = (string)($pl['screenshot'] ?? $icon);
            $installed = in_array($slug, $installedSlugs, true);
            $coming = !empty($pl['coming_soon']);
            $rating = (float)($pl['rating'] ?? 0);
            $initial = mb_strtoupper(mb_substr($name, 0, 1));
          ?>
            <article class="ashwa-theme-dircard ashwa-plugin-dircard">
              <div class="ashwa-theme-dirshot ashwa-plugin-dirshot">
                <?php if ($shot !== ''): ?>
                  <img src="<?= e($shot) ?>" alt="<?= e($name) ?>">
                <?php else: ?>
                  <div class="ashwa-theme-dirshot-empty ashwa-plugin-dirmark"><?= e($initial) ?></div>
                <?php endif; ?>
                <?php if ($icon !== ''): ?>
                  <img class="ashwa-theme-diricon" src="<?= e($icon) ?>" alt="">
                <?php endif; ?>
              </div>
              <div class="ashwa-theme-dirbody">
                <div class="ashwa-theme-dirtitle">
                  <h3><?= e($name) ?></h3>
                  <span><?= e((string)($pl['version'] ?? '')) ?></span>
                </div>
                <p class="ashwa-theme-dirmeta">
                  <?= e((string)($pl['author'] ?? 'Ashwa')) ?>
                  <?php if ($rating > 0): ?> · ★ <?= e(number_format($rating, 1)) ?><?php endif; ?>
                  · <?= e((string)($pl['category'] ?? '')) ?>
                </p>
                <p class="ashwa-theme-dirdesc"><?= e((string)($pl['description'] ?? '')) ?></p>
                <div class="ashwa-theme-diractions">
                  <?php if ($installed): ?>
                    <a class="ashwa-theme-install" href="<?= e(ashwa_url('seller/appearance-plugins.php')) ?>">Installed</a>
                  <?php elseif ($coming || (string)($pl['zip_url'] ?? '') === ''): ?>
                    <button type="button" class="ashwa-theme-install" disabled>Coming soon</button>
                  <?php else: ?>
                    <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="catalog_install"><input type="hidden" name="slug" value="<?= e((string)$pl['slug']) ?>"><button class="ashwa-theme-install" type="submit">Install</button></form>
                  <?php endif; ?>
                </div>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>
  <?php else: ?>
    <div class="ashwa-theme-head">
      <div class="ashwa-theme-title">
        <h1 class="font-display font-extrabold tracking-tight">Plugins</h1>
        <span class="ashwa-theme-count"><?= count(ashwa_plugins_list('all')) ?></span>
        <a class="ashwa-theme-addbtn" href="<?= e(ashwa_url('seller/appearance-plugins.php?screen=add')) ?>">Add Plugin</a>
      </div>
      <?php $pluginSuggest = ashwa_marketplace_suggest_items(ashwa_plugins_list('all')); ?>
      <form method="get" class="ashwa-theme-search">
        <label for="ashwa-plugin-q">Search installed plugins</label>
        <input id="ashwa-plugin-q" name="q" value="<?= e($q) ?>" placeholder="" data-mp-suggest data-mp-items="<?= e(json_encode($pluginSuggest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>">
      </form>
    </div>
    <?php if ($plugins): ?>
    <form id="ashwa-plugin-bulk" method="post" class="ashwa-plugin-bulk">
      <?= ashwa_csrf_field() ?>
      <label class="ashwa-plugin-all">
        <input type="checkbox" data-plugin-all>
        <span>Select all</span>
      </label>
      <div class="ashwa-select">
        <select name="action" class="<?= e(ashwa_ui_select()) ?>" data-plugin-bulk-action>
          <option value="">Bulk actions</option>
          <option value="activate">Activate</option>
          <option value="deactivate">Deactivate</option>
          <option value="delete">Delete</option>
        </select>
        <span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span>
      </div>
      <button class="<?= e(ashwa_ui_btn_light()) ?> !px-3 !py-1.5 text-[12px]" type="submit">Apply</button>
    </form>
    <?php endif; ?>
    <div class="ashwa-theme-grid ashwa-plugin-grid">
      <?php if ($q !== '' && !$plugins): ?>
        <p class="ashwa-theme-empty">No installed plugin matches that search.</p>
      <?php endif; ?>
      <?php foreach ($plugins as $plugin):
        $slug = (string)($plugin['slug'] ?? '');
        $isActive = (string)($plugin['status'] ?? '') === 'active';
        $meta = $pluginMeta($plugin);
        $name = ashwa_str((string)($meta['name'] ?? $plugin['name'] ?? $slug), 160) ?: $slug;
        $icon = $pluginCover($plugin);
        $settingsPath = ashwa_str((string)($meta['settings'] ?? ''), 180);
        if ($settingsPath === '' && is_file(ashwa_plugins_dir() . '/' . $slug . '/admin.php')) {
            $settingsPath = 'seller/plugin.php?slug=' . rawurlencode($slug);
        }
        $settingsUrl = $settingsPath !== '' ? ashwa_url($settingsPath) : '';
        $embed = ashwa_str((string)($meta['embed'] ?? ''), 80);
        $version = ashwa_str((string)($meta['version'] ?? $plugin['version'] ?? '1.0.0'), 40) ?: '1.0.0';
        $author = ashwa_str((string)($meta['author'] ?? $plugin['author'] ?? ''), 120);
        $description = ashwa_str((string)($meta['description'] ?? $plugin['description'] ?? ''), 600);
      ?>
        <article class="ashwa-theme-card<?= $isActive ? ' is-active' : '' ?>"
          data-name="<?= e($name) ?>"
          data-slug="<?= e($slug) ?>"
          data-version="<?= e($version) ?>"
          data-author="<?= e($author) ?>"
          data-description="<?= e($description) ?>"
          data-embed="<?= e($embed) ?>"
          data-shot="<?= e($icon) ?>"
          data-active="<?= $isActive ? '1' : '0' ?>"
          data-settings="<?= $isActive && $settingsUrl !== '' ? '1' : '0' ?>"
          data-settings-url="<?= e($settingsUrl) ?>">
          <label class="ashwa-plugin-check"><input type="checkbox" name="slugs[]" value="<?= e($slug) ?>" form="ashwa-plugin-bulk" data-plugin-check aria-label="Select <?= e($name) ?>"></label>
          <button type="button" class="ashwa-theme-shot" data-open-plugin>
            <?php if ($icon !== ''): ?><img src="<?= e($icon) ?>" alt="<?= e($name) ?>"><?php else: ?><span class="grid h-full place-items-center font-display text-3xl font-extrabold"><?= e(strtoupper(substr($name, 0, 1))) ?></span><?php endif; ?>
          </button>
          <?php if ($isActive): ?>
            <div class="ashwa-theme-activebar">
              <button type="button" data-open-plugin title="<?= e($name) ?>">
                <span class="ashwa-plugin-live">Active</span>
                <span class="ashwa-plugin-live-name"><?= e($name) ?></span>
              </button>
              <?php if ($settingsUrl !== ''): ?><a href="<?= e($settingsUrl) ?>">Settings</a><?php endif; ?>
            </div>
          <?php else: ?>
            <button type="button" class="ashwa-theme-name" data-open-plugin title="<?= e($name) ?>"><?= e($name) ?></button>
          <?php endif; ?>
          <div class="ashwa-theme-actions">
            <?php if (!$isActive): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="slug" value="<?= e($slug) ?>"><button type="submit"><?= ashwa_icon('check', 'size-3.5') ?> Activate</button></form>
            <?php else: ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="slug" value="<?= e($slug) ?>"><button type="submit"><?= ashwa_icon('pause', 'size-3.5') ?> Deactivate</button></form>
            <?php endif; ?>
            <?php if (is_dir(ASHWA_ROOT . '/storage/plugin-rollback/' . $slug)): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="rollback"><input type="hidden" name="slug" value="<?= e($slug) ?>"><button type="submit">Restore previous</button></form>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      <a class="ashwa-theme-add" href="<?= e(ashwa_url('seller/appearance-plugins.php?screen=add')) ?>">
        <span class="plus" aria-hidden="true">+</span>
        <span>Add Plugin</span>
      </a>
    </div>
    <div class="ashwa-theme-drawer ashwa-plugin-drawer" data-plugin-drawer hidden>
      <button type="button" class="ashwa-theme-drawer-backdrop" data-plugin-close aria-label="Close"></button>
      <aside class="ashwa-theme-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="ashwa-plugin-drawer-title">
        <button type="button" class="ashwa-theme-drawer-x" data-plugin-close aria-label="Close"><?= ashwa_icon('x', 'size-4') ?></button>
        <div class="ashwa-theme-drawer-scroll">
        <div class="ashwa-theme-drawer-cover"><img alt="" data-drawer-shot></div>
        <div class="ashwa-theme-drawer-body">
          <p class="ashwa-theme-drawer-kicker" data-drawer-state></p>
          <h2 id="ashwa-plugin-drawer-title" data-drawer-name></h2>
          <p class="ashwa-theme-drawer-desc" data-drawer-desc></p>
          <dl class="ashwa-theme-drawer-meta">
            <div><dt>Author</dt><dd data-drawer-author></dd></div>
            <div><dt>Version</dt><dd data-drawer-version></dd></div>
            <div><dt>Folder</dt><dd data-drawer-slug></dd></div>
            <div data-drawer-embed-row hidden><dt>Embedded in</dt><dd data-drawer-embed></dd></div>
          </dl>
          <div class="ashwa-theme-drawer-links">
            <a data-drawer-settings href="<?= e(ashwa_url('seller/plugin.php')) ?>"><?= ashwa_icon('settings', 'size-3.5') ?> Settings</a>
          </div>
          <form method="post" data-drawer-activate><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="slug" value=""><button type="submit" class="ashwa-theme-install"><?= ashwa_icon('check', 'size-3.5') ?> Activate</button></form>
          <form method="post" data-drawer-deactivate><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="deactivate"><input type="hidden" name="slug" value=""><button type="submit"><?= ashwa_icon('pause', 'size-3.5') ?> Deactivate</button></form>
          <div class="ashwa-theme-drawer-foot">
            <form method="post" data-drawer-delete onsubmit="return confirm('Delete this plugin? This cannot be undone.');"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="slug" value=""><button type="submit"><?= ashwa_icon('trash', 'size-3.5') ?> Delete</button></form>
          </div>
        </div>
        </div>
      </aside>
    </div>
  <?php endif; ?>
  <script>
  (function () {
    function busy(kicker, steps) {
      var root = document.createElement('div');
      root.className = 'ashwa-theme-busy';
      root.setAttribute('role', 'status');
      root.innerHTML = '<div class="ashwa-theme-busy-card"><div class="ashwa-theme-busy-ring" aria-hidden="true"></div><p class="ashwa-theme-busy-kicker"></p><p class="ashwa-theme-busy-step" data-step></p><div class="ashwa-theme-busy-bar"><span></span></div></div>';
      root.querySelector('.ashwa-theme-busy-kicker').textContent = kicker;
      var step = root.querySelector('[data-step]');
      step.textContent = steps[0] || '';
      document.body.appendChild(root);
      var i = 0;
      window.setInterval(function () {
        i = Math.min(i + 1, steps.length - 1);
        step.textContent = steps[i];
      }, 380);
    }
    document.getElementById('ashwa-plugin-zip')?.addEventListener('change', function () {
      var name = (this.files && this.files[0]) ? this.files[0].name : 'No file chosen';
      var slot = document.querySelector('[data-plugin-filename]');
      if (slot) slot.textContent = name;
    });
    document.querySelector('.ashwa-theme-drop')?.addEventListener('submit', function () {
      busy('Installing', ['Reading the zip', 'Checking plugin.json', 'Copying the plugin']);
    });
    document.querySelectorAll('form').forEach(function (form) {
      var action = form.querySelector('input[name="action"]');
      if (!action || (action.value !== 'activate' && action.value !== 'deactivate')) return;
      form.addEventListener('submit', function () {
        busy(action.value === 'activate' ? 'Activating' : 'Deactivating', ['Saving the plugin', 'Reloading the store']);
      });
    });
    var drawer = document.querySelector('[data-plugin-drawer]');
    function openPlugin(card) {
      if (!drawer || !card) return;
      var shot = drawer.querySelector('[data-drawer-shot]');
      shot.src = card.dataset.shot || '';
      shot.alt = card.dataset.name || '';
      shot.hidden = !card.dataset.shot;
      drawer.querySelector('[data-drawer-name]').textContent = card.dataset.name || '';
      drawer.querySelector('[data-drawer-desc]').textContent = card.dataset.description || '';
      drawer.querySelector('[data-drawer-author]').textContent = card.dataset.author || '—';
      drawer.querySelector('[data-drawer-version]').textContent = card.dataset.version || '—';
      drawer.querySelector('[data-drawer-slug]').textContent = card.dataset.slug || '';
      var embedRow = drawer.querySelector('[data-drawer-embed-row]');
      var embed = card.dataset.embed || '';
      embedRow.hidden = embed === '';
      drawer.querySelector('[data-drawer-embed]').textContent = embed;
      drawer.querySelector('[data-drawer-state]').textContent = card.dataset.active === '1' ? 'Active' : 'Installed';
      var activate = drawer.querySelector('[data-drawer-activate]');
      var deactivate = drawer.querySelector('[data-drawer-deactivate]');
      var del = drawer.querySelector('[data-drawer-delete]');
      var settings = drawer.querySelector('[data-drawer-settings]');
      activate.hidden = card.dataset.active === '1';
      deactivate.hidden = card.dataset.active !== '1';
      del.hidden = card.dataset.active === '1';
      settings.hidden = card.dataset.settings !== '1';
      settings.href = card.dataset.settingsUrl || ('plugin.php?slug=' + encodeURIComponent(card.dataset.slug || ''));
      [activate, deactivate, del].forEach(function (form) {
        var input = form.querySelector('input[name="slug"]');
        if (input) input.value = card.dataset.slug || '';
      });
      drawer.hidden = false;
      document.body.classList.add('overflow-hidden');
    }
    function closePlugin() {
      if (!drawer) return;
      drawer.hidden = true;
      document.body.classList.remove('overflow-hidden');
    }
    document.querySelectorAll('[data-open-plugin]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        openPlugin(btn.closest('.ashwa-theme-card'));
      });
    });
    document.querySelectorAll('[data-plugin-close]').forEach(function (btn) {
      btn.addEventListener('click', closePlugin);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closePlugin();
    });
    var all = document.querySelector('[data-plugin-all]');
    var checks = function () { return Array.prototype.slice.call(document.querySelectorAll('[data-plugin-check]')); };
    function syncPluginAll() {
      if (!all) return;
      var boxes = checks();
      var n = boxes.filter(function (box) { return box.checked; }).length;
      all.checked = boxes.length > 0 && n === boxes.length;
      all.indeterminate = n > 0 && n < boxes.length;
    }
    if (all) {
      all.addEventListener('change', function () {
        var on = all.checked;
        all.indeterminate = false;
        checks().forEach(function (box) { box.checked = on; });
      });
      document.querySelector('.ashwa-plugin-grid')?.addEventListener('change', function (e) {
        if (!e.target.matches('[data-plugin-check]')) return;
        syncPluginAll();
      });
    }
    document.getElementById('ashwa-plugin-bulk')?.addEventListener('submit', function (e) {
      var action = document.querySelector('[data-plugin-bulk-action]');
      var picked = checks().filter(function (box) { return box.checked; });
      if (!action || action.value === '') {
        e.preventDefault();
        return;
      }
      if (!picked.length) {
        e.preventDefault();
        return;
      }
      if (action.value === 'delete' && !confirm('Delete the selected plugins? This cannot be undone.')) {
        e.preventDefault();
      }
    });
  })();
  </script>
  <script src="<?= e(ashwa_asset('js/marketplace-suggest.js')) ?>" defer></script>
</div>
<?php
$content = ob_get_clean();
$pageTitle = $screen === 'add' ? 'Add Plugins' : 'Plugins';
require ASHWA_ROOT . '/templates/layouts/seller.php';
