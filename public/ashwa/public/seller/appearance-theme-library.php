<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
ashwa_appearance_ensure_seeded();

$screen = ashwa_str($_GET['screen'] ?? '', 20);
$q = ashwa_str($_GET['q'] ?? '', 80);
$cat = ashwa_str($_GET['cat'] ?? 'all', 40);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 40);
    if ($action === 'upload_theme') {
        $result = ashwa_theme_install_upload($_FILES['theme_zip'] ?? []);
        ashwa_flash($result['ok'] ? 'ok' : 'error', $result['ok']
            ? 'Theme uploaded. Activate it when you want the store to use it.'
            : (string)$result['error']);
        ashwa_redirect(ashwa_url('seller/appearance-theme-library.php'));
    }
    if ($action === 'activate_theme') {
        $result = ashwa_theme_activate(ashwa_str($_POST['theme'] ?? '', 40));
        ashwa_flash($result['ok'] ? 'ok' : 'error', $result['ok'] ? 'Theme activated.' : (string)$result['error']);
    } elseif ($action === 'delete_theme') {
        $result = ashwa_theme_delete(ashwa_str($_POST['theme'] ?? '', 40));
        ashwa_flash($result['ok'] ? 'ok' : 'error', $result['ok'] ? 'Theme deleted.' : (string)$result['error']);
    } elseif ($action === 'import_demo') {
        if (ashwa_active_theme() !== 'vega') {
            ashwa_flash('error', 'Activate Roar before importing its demo.');
        } else {
            try {
                $seed = ashwa_seed_demo(false, null);
                ashwa_flash(!empty($seed['ok']) ? 'ok' : 'error', !empty($seed['ok'])
                    ? 'Roar demo imported — Builder homepage, catalog, pages, blog, reviews & popup are ready.'
                    : 'Demo import did not finish.');
            } catch (Throwable $e) {
                ashwa_flash('error', 'Demo import failed: ' . $e->getMessage());
            }
        }
    }
    ashwa_redirect(ashwa_url('seller/appearance-theme-library.php'));
}

$installedThemes = ashwa_installed_themes();
$activeTheme = ashwa_active_theme();
$current = null;
foreach ($installedThemes as $th) {
    if ((string)$th['slug'] === $activeTheme) {
        $current = $th;
        break;
    }
}
if ($current === null && $installedThemes) {
    $current = $installedThemes[0];
}
$shownThemes = $installedThemes;
if ($q !== '') {
    $needle = strtolower($q);
    $shownThemes = array_values(array_filter($installedThemes, static function (array $th) use ($needle): bool {
        $hay = strtolower((string)($th['name'] ?? '') . ' ' . (string)($th['description'] ?? '') . ' ' . (string)($th['slug'] ?? ''));
        return str_contains($hay, $needle);
    }));
}
usort($shownThemes, static function (array $a, array $b) use ($activeTheme): int {
    $aOn = (string)($a['slug'] ?? '') === $activeTheme;
    $bOn = (string)($b['slug'] ?? '') === $activeTheme;
    if ($aOn !== $bOn) {
        return $aOn ? -1 : 1;
    }
    return strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? ''));
});

$card = ashwa_ui_card_sm();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$input = ashwa_ui_input_sm();

ob_start();
?>
<div class="ashwa-appear space-y-4">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <?= ashwa_seller_flash() ?>

  <?php if ($screen === 'add'):
    $catalog = ashwa_marketplace_catalog(isset($_GET['refresh']));
    $dirThemes = ashwa_marketplace_filter_themes($catalog['themes'] ?? [], $cat, $q);
    $installedSlugs = array_map(static fn($t) => (string)($t['slug'] ?? ''), $installedThemes);
    $cats = ashwa_marketplace_theme_categories();
    $themeSuggest = ashwa_marketplace_suggest_items($catalog['themes'] ?? []);
  ?>
    <div class="ashwa-theme-head">
      <div class="ashwa-theme-title">
        <h1 class="font-display font-extrabold tracking-tight">Add Themes</h1>
        <a class="ashwa-theme-addbtn" href="<?= e(ashwa_url('seller/appearance-theme-library.php')) ?>">Installed</a>
      </div>
    </div>
    <div class="ashwa-theme-upload">
      <p>If you have a theme in a .zip format, you may install or update it by uploading it here. Install runs only when the zip has style.css with a Theme Name and real CSS, plus index.php, functions.php, header.php, footer.php, and screenshot.png.</p>
      <form method="post" enctype="multipart/form-data" class="ashwa-theme-drop">
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="upload_theme">
        <input id="ashwa-theme-zip" type="file" name="theme_zip" accept=".zip,application/zip" required>
        <label class="ashwa-theme-file" for="ashwa-theme-zip">Choose File</label>
        <span class="ashwa-theme-filename" data-theme-filename>No file chosen</span>
        <button type="submit" class="ashwa-theme-install">Install Now</button>
      </form>
    </div>
    <section class="ashwa-theme-directory">
      <form method="get" class="ashwa-theme-dirbar">
        <input type="hidden" name="screen" value="add">
        <input type="hidden" name="cat" value="<?= e($cat) ?>">
        <label for="ashwa-theme-dir-q">Search Themes</label>
        <input id="ashwa-theme-dir-q" name="q" value="<?= e($q) ?>" placeholder="Search themes like Shopify" data-mp-suggest data-mp-items="<?= e(json_encode($themeSuggest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>">
        <a class="ashwa-theme-dir-refresh" href="<?= e(ashwa_url('seller/appearance-theme-library.php?screen=add&refresh=1&cat=' . rawurlencode($cat) . ($q !== '' ? '&q=' . rawurlencode($q) : ''))) ?>">Refresh</a>
      </form>
      <div class="ashwa-theme-dircats" role="tablist" aria-label="Theme categories">
        <?php foreach ($cats as $c):
          $cid = (string)$c['id'];
          $href = ashwa_url('seller/appearance-theme-library.php?screen=add&cat=' . rawurlencode($cid) . ($q !== '' ? '&q=' . rawurlencode($q) : ''));
        ?>
          <a href="<?= e($href) ?>" class="ashwa-theme-dircat<?= $cat === $cid ? ' is-on' : '' ?>"><?= e((string)$c['label']) ?></a>
        <?php endforeach; ?>
      </div>
      <?php if (!empty($catalog['notice'])): ?>
        <p class="ashwa-theme-dirnote"><?= e((string)$catalog['notice']) ?> Source: <?= e((string)($catalog['source'] ?? 'seed')) ?>.</p>
      <?php endif; ?>
      <?php if (!$dirThemes): ?>
        <div class="ashwa-theme-dirblank">
          <strong>No themes found</strong>
          <p>Nothing matched that search or category.</p>
        </div>
      <?php else: ?>
        <div class="ashwa-theme-dirgrid">
          <?php foreach ($dirThemes as $th):
            $slug = (string)($th['slug'] ?? '');
            $name = (string)($th['name'] ?? $slug);
            $shot = (string)($th['screenshot'] ?? '');
            if ($shot === '' && $slug !== '') {
                $shot = ashwa_theme_screenshot_url(['slug' => $slug, 'screenshot' => 'screenshot.png']);
            }
            $icon = (string)($th['icon'] ?? '');
            if ($icon === '' && $slug !== '') {
                $icon = ashwa_theme_icon_url(['slug' => $slug, 'icon' => 'icon.png']);
            }
            $installed = in_array($slug, $installedSlugs, true);
            $coming = !empty($th['coming_soon']);
            $bundled = !empty($th['bundled']);
            $rating = (float)($th['rating'] ?? 0);
          ?>
            <article class="ashwa-theme-dircard">
              <div class="ashwa-theme-dirshot">
                <?php if ($shot !== ''): ?>
                  <img src="<?= e($shot) ?>" alt="<?= e($name) ?>">
                <?php else: ?>
                  <div class="ashwa-theme-dirshot-empty"><?= e(mb_strtoupper(mb_substr($name, 0, 1))) ?></div>
                <?php endif; ?>
                <?php if ($icon !== ''): ?>
                  <img class="ashwa-theme-diricon" src="<?= e($icon) ?>" alt="">
                <?php endif; ?>
              </div>
              <div class="ashwa-theme-dirbody">
                <div class="ashwa-theme-dirtitle">
                  <h3><?= e($name) ?></h3>
                  <span><?= e((string)($th['version'] ?? '')) ?></span>
                </div>
                <p class="ashwa-theme-dirmeta">
                  <?= e((string)($th['author'] ?? 'Ashwa')) ?>
                  <?php if ($rating > 0): ?> · ★ <?= e(number_format($rating, 1)) ?><?php endif; ?>
                  · <?= e((string)($th['category'] ?? '')) ?>
                </p>
                <p class="ashwa-theme-dirdesc"><?= e((string)($th['description'] ?? '')) ?></p>
                <div class="ashwa-theme-diractions">
                  <?php if ($installed || $bundled): ?>
                    <a class="ashwa-theme-install" href="<?= e(ashwa_url('seller/appearance-theme-library.php')) ?>">Installed</a>
                  <?php elseif ($coming || (string)($th['zip_url'] ?? '') === ''): ?>
                    <button type="button" class="ashwa-theme-install" disabled>Coming soon</button>
                  <?php else: ?>
                    <a class="ashwa-theme-install" href="<?= e((string)$th['zip_url']) ?>" target="_blank" rel="noopener">Install</a>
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
        <h1 class="font-display font-extrabold tracking-tight">Themes</h1>
        <span class="ashwa-theme-count"><?= count($installedThemes) ?></span>
        <a class="ashwa-theme-addbtn" href="<?= e(ashwa_url('seller/appearance-theme-library.php?screen=add')) ?>">Add Theme</a>
      </div>
      <?php $themeSuggest = ashwa_marketplace_suggest_items($installedThemes); ?>
      <form method="get" class="ashwa-theme-search">
        <label for="ashwa-theme-q">Search installed themes</label>
        <input id="ashwa-theme-q" name="q" value="<?= e($q) ?>" placeholder="" data-mp-suggest data-mp-items="<?= e(json_encode($themeSuggest, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]') ?>">
      </form>
    </div>
    <div class="ashwa-theme-grid">
      <?php if (!$shownThemes): ?>
        <p class="ashwa-theme-empty">No installed theme matches that search.</p>
      <?php endif; ?>
      <?php foreach ($shownThemes as $th):
        $slug = (string)$th['slug'];
        $isActive = $slug === $activeTheme;
        $only = count($installedThemes) <= 1;
        $canDelete = !$isActive && !$only && $slug !== 'vega';
        $shot = ashwa_theme_screenshot_url($th);
        $icon = function_exists('ashwa_theme_icon_url') ? ashwa_theme_icon_url($th) : $shot;
        $name = (string)($th['name'] ?? $slug);
      ?>
        <article class="ashwa-theme-card<?= $isActive ? ' is-active' : '' ?>"
          data-name="<?= e($name) ?>"
          data-slug="<?= e($slug) ?>"
          data-version="<?= e((string)($th['version'] ?? '1.0.0')) ?>"
          data-author="<?= e((string)($th['author'] ?? '')) ?>"
          data-description="<?= e((string)($th['description'] ?? '')) ?>"
          data-shot="<?= e($shot) ?>"
          data-icon="<?= e($icon) ?>"
          data-active="<?= $isActive ? '1' : '0' ?>"
          data-only="<?= $only ? '1' : '0' ?>"
          data-builtin="<?= $slug === 'vega' ? '1' : '0' ?>"
          data-delete="<?= $canDelete ? '1' : '0' ?>"
          data-demo="<?= ($isActive && $slug === 'vega') ? '1' : '0' ?>">
          <button type="button" class="ashwa-theme-shot" data-open-theme>
            <img src="<?= e($shot) ?>" alt="<?= e($name) ?>">
            <img class="ashwa-theme-card-icon" src="<?= e($icon) ?>" alt="">
          </button>
          <?php if ($isActive): ?>
            <div class="ashwa-theme-activebar">
              <button type="button" data-open-theme>Active: <?= e($name) ?></button>
              <a href="<?= e(ashwa_url('seller/appearance-general.php')) ?>">Customize</a>
            </div>
          <?php else: ?>
            <button type="button" class="ashwa-theme-name" data-open-theme><?= e($name) ?></button>
          <?php endif; ?>
          <div class="ashwa-theme-actions">
            <?php if (!$isActive): ?>
              <form method="post"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="activate_theme"><input type="hidden" name="theme" value="<?= e($slug) ?>"><button type="submit"><?= ashwa_icon('check', 'size-3.5') ?> Activate</button></form>
            <?php endif; ?>
            <a href="<?= e(ashwa_url()) ?>" target="_blank" rel="noopener"><?= ashwa_icon('eye', 'size-3.5') ?> Preview</a>
          </div>
        </article>
      <?php endforeach; ?>
      <a class="ashwa-theme-add" href="<?= e(ashwa_url('seller/appearance-theme-library.php?screen=add')) ?>">
        <span class="plus" aria-hidden="true">+</span>
        <span>Add Theme</span>
      </a>
    </div>
    <div class="ashwa-theme-drawer" data-theme-drawer hidden>
      <button type="button" class="ashwa-theme-drawer-backdrop" data-theme-close aria-label="Close"></button>
      <aside class="ashwa-theme-drawer-panel" role="dialog" aria-modal="true" aria-labelledby="ashwa-theme-drawer-title">
        <button type="button" class="ashwa-theme-drawer-x" data-theme-close aria-label="Close"><?= ashwa_icon('x', 'size-4') ?></button>
        <div class="ashwa-theme-drawer-scroll">
        <div class="ashwa-theme-drawer-cover"><img alt="" data-drawer-shot></div>
        <div class="ashwa-theme-drawer-body">
          <p class="ashwa-theme-drawer-kicker" data-drawer-state></p>
          <h2 id="ashwa-theme-drawer-title" data-drawer-name></h2>
          <p class="ashwa-theme-drawer-desc" data-drawer-desc></p>
          <dl class="ashwa-theme-drawer-meta">
            <div><dt>Author</dt><dd data-drawer-author></dd></div>
            <div><dt>Version</dt><dd data-drawer-version></dd></div>
            <div><dt>Folder</dt><dd data-drawer-slug></dd></div>
          </dl>
          <div class="ashwa-theme-drawer-links">
            <a data-drawer-preview hidden href="<?= e(ashwa_url()) ?>" target="_blank" rel="noopener"><?= ashwa_icon('eye', 'size-3.5') ?> Live preview</a>
            <a data-drawer-customize hidden href="<?= e(ashwa_url('seller/appearance-general.php')) ?>"><?= ashwa_icon('external-link', 'size-3.5') ?> Customize</a>
          </div>
          <form method="post" data-drawer-activate><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="activate_theme"><input type="hidden" name="theme" value=""><button type="submit" class="ashwa-theme-install"><?= ashwa_icon('check', 'size-3.5') ?> Activate</button></form>
          <form method="post" data-drawer-demo><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="import_demo"><button type="submit">Import demo</button></form>
          <div class="ashwa-theme-drawer-foot">
            <p data-drawer-lock></p>
            <form method="post" data-drawer-delete onsubmit="return confirm('Delete this theme? This cannot be undone.')"><?= ashwa_csrf_field() ?><input type="hidden" name="action" value="delete_theme"><input type="hidden" name="theme" value=""><button type="submit"><?= ashwa_icon('trash', 'size-3.5') ?> Delete</button></form>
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
    document.getElementById('ashwa-theme-zip')?.addEventListener('change', function () {
      var name = (this.files && this.files[0]) ? this.files[0].name : 'No file chosen';
      var slot = document.querySelector('[data-theme-filename]');
      if (slot) slot.textContent = name;
    });
    var drawer = document.querySelector('[data-theme-drawer]');
    var drawerToken = 0;
    function openTheme(card) {
      if (!drawer || !card) return;
      drawer.querySelector('[data-drawer-shot]').src = card.dataset.shot || '';
      drawer.querySelector('[data-drawer-shot]').alt = card.dataset.name || '';
      drawer.querySelector('[data-drawer-name]').textContent = card.dataset.name || '';
      drawer.querySelector('[data-drawer-desc]').textContent = card.dataset.description || '';
      drawer.querySelector('[data-drawer-author]').textContent = card.dataset.author || '—';
      drawer.querySelector('[data-drawer-version]').textContent = card.dataset.version || '—';
      drawer.querySelector('[data-drawer-slug]').textContent = card.dataset.slug || '';
      var live = card.dataset.active === '1';
      drawer.querySelector('[data-drawer-state]').textContent = live ? 'Active on the store' : 'Installed';
      drawer.querySelector('[data-drawer-preview]').hidden = !live;
      drawer.querySelector('[data-drawer-customize]').hidden = !live;
      var scroller = drawer.querySelector('.ashwa-theme-drawer-scroll');
      if (scroller) scroller.scrollTop = 0;
      var activate = drawer.querySelector('[data-drawer-activate]');
      var demo = drawer.querySelector('[data-drawer-demo]');
      var del = drawer.querySelector('[data-drawer-delete]');
      var lock = drawer.querySelector('[data-drawer-lock]');
      activate.hidden = live;
      activate.querySelector('input[name="theme"]').value = card.dataset.slug || '';
      demo.hidden = card.dataset.demo !== '1';
      var canDelete = card.dataset.delete === '1';
      del.hidden = !canDelete;
      del.querySelector('button').disabled = !canDelete;
      del.querySelector('input[name="theme"]').value = card.dataset.slug || '';
      lock.hidden = canDelete;
      if (!canDelete) {
        if (live && card.dataset.only === '1') {
          lock.textContent = 'This is the live theme, and the only one installed, so it stays.';
        } else if (live) {
          lock.textContent = 'Activate another theme before this one can be deleted.';
        } else if (card.dataset.only === '1') {
          lock.textContent = 'The last installed theme stays.';
        } else {
          lock.textContent = 'Roar is built in, so it stays installed.';
        }
      }
      drawerToken += 1;
      drawer.hidden = false;
      document.body.classList.add('ashwa-theme-drawer-open');
      window.requestAnimationFrame(function () {
        window.requestAnimationFrame(function () { drawer.classList.add('is-open'); });
      });
    }
    function closeTheme() {
      if (!drawer || drawer.hidden) return;
      var token = ++drawerToken;
      drawer.classList.remove('is-open');
      document.body.classList.remove('ashwa-theme-drawer-open');
      var panel = drawer.querySelector('.ashwa-theme-drawer-panel');
      var finish = function () {
        if (token !== drawerToken) return;
        drawer.hidden = true;
        if (panel) panel.removeEventListener('transitionend', finish);
      };
      if (!panel || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        finish();
        return;
      }
      panel.addEventListener('transitionend', finish);
      window.setTimeout(finish, 480);
    }
    document.querySelectorAll('[data-open-theme]').forEach(function (node) {
      node.addEventListener('click', function () {
        openTheme(node.closest('.ashwa-theme-card'));
      });
    });
    drawer?.querySelectorAll('[data-theme-close]').forEach(function (node) {
      node.addEventListener('click', closeTheme);
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') closeTheme();
    });
    document.querySelectorAll('form').forEach(function (form) {
      var action = form.querySelector('input[name="action"]');
      if (!action) return;
      var kind = action.value;
      if (kind !== 'upload_theme' && kind !== 'activate_theme') return;
      form.addEventListener('submit', function (event) {
        if (form.dataset.going === '1') return;
        event.preventDefault();
        form.dataset.going = '1';
        var card = form.closest('.ashwa-theme-card');
        if (card) card.classList.add('is-activating');
        var themeName = card ? (card.dataset.name || '') : (document.querySelector('[data-drawer-name]') ? document.querySelector('[data-drawer-name]').textContent : '');
        if (kind === 'upload_theme') {
          busy('Installing theme', ['Uploading zip', 'Reading theme.json', 'Installing']);
        } else {
          busy('Activating', [themeName ? themeName : 'Switching theme', 'Applying header and footer', 'Opening the store']);
        }
        window.setTimeout(function () { form.submit(); }, kind === 'upload_theme' ? 1100 : 900);
      });
    });
  })();
  </script>
  <script src="<?= e(ashwa_asset('js/marketplace-suggest.js')) ?>" defer></script>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Themes';
require ASHWA_ROOT . '/templates/layouts/seller.php';
