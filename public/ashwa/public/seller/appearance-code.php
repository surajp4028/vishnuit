<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$card = ashwa_ui_card_sm();
$input = ashwa_ui_input_sm();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$select = ashwa_ui_select();
$label = ashwa_ui_label();

$fnError = '';
$fnDraft = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    if ((string)($_POST['action'] ?? '') === 'functions') {
        $posted = (string)($_POST['functions_code'] ?? '');
        $saved = ashwa_theme_custom_functions_save(ashwa_active_theme(), $posted);
        if ($saved['ok']) {
            ashwa_flash('ok', 'Saved into functions.php.');
            ashwa_redirect(ashwa_url('seller/appearance-code.php'));
        }
        $fnError = (string)($saved['error'] ?? 'Could not save.');
        $fnDraft = $posted;
    } else {
    $snips = [];
    $names = (array)($_POST['snip_name'] ?? []);
    $locs = (array)($_POST['snip_location'] ?? []);
    $codes = (array)($_POST['snip_code'] ?? []);
    $ids = (array)($_POST['snip_id'] ?? []);
    $ens = (array)($_POST['snip_enabled'] ?? []);
    foreach ($names as $i => $name) {
        $code = (string)($codes[$i] ?? '');
        if (trim((string)$name) === '' && trim($code) === '') {
            continue;
        }
        $id = ashwa_str((string)($ids[$i] ?? ''), 40) ?: bin2hex(random_bytes(4));
        $snips[] = [
            'id' => $id,
            'name' => (string)$name,
            'location' => (string)($locs[$i] ?? 'footer'),
            'code' => $code,
            'enabled' => !empty($ens[$id]) || !empty($ens[(string)$i]),
            'pages' => 'all',
        ];
    }
    ashwa_appearance_save_code([
        'css' => (string)($_POST['css'] ?? ''),
        'snippets' => $snips,
    ]);
    ashwa_flash('ok', 'Custom CSS & snippets saved.');
    ashwa_redirect(ashwa_url('seller/appearance-code.php'));
    }
}
$fnCode = $fnDraft ?? ashwa_theme_custom_functions(ashwa_active_theme());
$liveTheme = 'Theme';
foreach (ashwa_installed_themes() as $meta) {
    if ((string)($meta['slug'] ?? '') === ashwa_active_theme()) {
        $liveTheme = (string)($meta['name'] ?? $liveTheme);
    }
}

$code = ashwa_appearance_code();
if (!$code['snippets']) {
    $code['snippets'][] = [
        'id' => bin2hex(random_bytes(3)),
        'name' => 'Example — Facebook Pixel',
        'location' => 'header',
        'code' => '',
        'enabled' => false,
        'pages' => 'all',
    ];
}

ob_start();
?>
<div class="ashwa-appear space-y-3">
  <?php require ASHWA_ROOT . '/templates/partials/appearance-nav.php'; ?>
  <div>
      <h1 class="font-display text-xl font-extrabold tracking-tight">Code &amp; CSS</h1>
      <p class="mt-0.5 text-[13px] text-muted">Extra PHP goes into the live theme’s functions.php. Header, body, and footer embeds stay here. To change a theme file, open <a href="<?= e(ashwa_url('seller/appearance-theme-editor.php?file=functions.php')) ?>" class="font-semibold text-foreground underline-offset-2 hover:underline">Edit code</a>.</p>
    </div>
  <?= ashwa_seller_flash() ?>
  <?php if ($fnError !== ''): ?>
    <div class="ashwa-flash ashwa-flash-err" role="alert"><p><?= e($fnError) ?></p></div>
  <?php endif; ?>

  <form method="post" class="<?= e($card) ?> space-y-2 p-3.5 sm:p-4">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="functions">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div class="ashwa-sec" style="margin-bottom:0">
        <span class="ashwa-sec-ico"><?= ashwa_icon('code', 'size-4') ?></span>
        <div>
          <h2 class="font-display text-[15px] font-bold">functions.php</h2>
          <p class="text-[12px] text-muted">Runs with <?= e($liveTheme) ?>, after the theme’s own setup. Do not paste the whole file. Hooks and helpers only.</p>
        </div>
      </div>
      <button type="submit" class="<?= e($btnDark) ?> !px-3 !py-1.5 text-[12px]">Save to functions.php</button>
    </div>
    <textarea name="functions_code" rows="12" class="<?= e($input) ?> font-mono text-[12px]" spellcheck="false" placeholder="ashwa_add_action('ashwa_enqueue_scripts', function () {&#10;    echo '&lt;script&gt;/* store script */&lt;/script&gt;';&#10;});"><?= e($fnCode) ?></textarea>
  </form>

  <form method="post" class="space-y-3">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="embeds">
    <section class="<?= e($card) ?> space-y-2 p-3.5 sm:p-4">
      <div class="ashwa-sec">
        <span class="ashwa-sec-ico"><?= ashwa_icon('palette', 'size-4') ?></span>
        <div>
          <h2 class="font-display text-[15px] font-bold">Additional CSS</h2>
          <p class="text-[12px] text-muted">Applies across the whole storefront after you save.</p>
        </div>
      </div>
      <textarea name="css" rows="10" class="<?= e($input) ?> font-mono text-[12px]" placeholder=".my-class { color: red; }"><?= e((string)$code['css']) ?></textarea>
    </section>

    <section class="<?= e($card) ?> space-y-3 p-3.5 sm:p-4" data-snips>
      <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="ashwa-sec" style="margin-bottom:0">
          <span class="ashwa-sec-ico"><?= ashwa_icon('file-text', 'size-4') ?></span>
          <div>
            <h2 class="font-display text-[15px] font-bold">Code snippets</h2>
            <p class="text-[12px] text-muted">HTML / JS embeds — Pixel, chat widgets, custom scripts.</p>
          </div>
        </div>
        <button type="button" data-add-snip class="<?= e($btnLight) ?> !py-1.5 text-[12px]"><?= ashwa_icon('plus', 'size-3.5') ?> Add snippet</button>
      </div>
      <div class="space-y-3" data-snip-list>
        <?php foreach ($code['snippets'] as $i => $s):
          $sid = (string)$s['id'];
        ?>
          <div class="rounded-xl border border-border p-3" data-snip>
            <input type="hidden" name="snip_id[]" value="<?= e($sid) ?>">
            <div class="grid gap-2 sm:grid-cols-[1fr_140px_auto]">
              <label class="block"><span class="<?= e($label) ?>">Name</span><input name="snip_name[]" value="<?= e((string)$s['name']) ?>" class="<?= e($input) ?>"></label>
              <label class="block"><span class="<?= e($label) ?>">Location</span>
                <div class="ashwa-select"><select name="snip_location[]" class="<?= e($select) ?>">
                  <?php foreach (['header' => 'Header (&lt;head&gt;)', 'body' => 'Body open', 'footer' => 'Footer'] as $lk => $ll): ?>
                    <option value="<?= e($lk) ?>" <?= ($s['location'] ?? '') === $lk ? 'selected' : '' ?>><?= $ll ?></option>
                  <?php endforeach; ?>
                </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
              </label>
              <label class="flex items-end gap-2 pb-2 text-[13px] font-semibold">
                <input type="checkbox" name="snip_enabled[<?= e($sid) ?>]" value="1" <?= !empty($s['enabled']) ? 'checked' : '' ?>> Enabled
              </label>
            </div>
            <label class="mt-2 block"><span class="<?= e($label) ?>">Code</span>
              <textarea name="snip_code[]" rows="5" class="<?= e($input) ?> font-mono text-[12px]" placeholder="&lt;script&gt;…&lt;/script&gt;"><?= e((string)$s['code']) ?></textarea>
            </label>
            <button type="button" data-remove-snip class="mt-2 text-[12px] font-semibold text-rose-600">Remove</button>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <button type="submit" class="<?= e($btnDark) ?> w-full"><?= ashwa_icon('check', 'size-3.5') ?> Save code &amp; CSS</button>
  </form>
</div>
<template id="ashwa-snip-tpl">
  <div class="rounded-xl border border-border p-3" data-snip>
    <input type="hidden" name="snip_id[]" value="__ID__">
    <div class="grid gap-2 sm:grid-cols-[1fr_140px_auto]">
      <label class="block"><span class="<?= e($label) ?>">Name</span><input name="snip_name[]" value="New snippet" class="<?= e($input) ?>"></label>
      <label class="block"><span class="<?= e($label) ?>">Location</span>
        <div class="ashwa-select"><select name="snip_location[]" class="<?= e($select) ?>">
          <option value="header">Header</option>
          <option value="body">Body open</option>
          <option value="footer" selected>Footer</option>
        </select><span data-sel-chevron><?= ashwa_icon('chevron-down', 'size-3.5') ?></span></div>
      </label>
      <label class="flex items-end gap-2 pb-2 text-[13px] font-semibold">
        <input type="checkbox" name="snip_enabled[__ID__]" value="1" checked> Enabled
      </label>
    </div>
    <label class="mt-2 block"><span class="<?= e($label) ?>">Code</span>
      <textarea name="snip_code[]" rows="5" class="<?= e($input) ?> font-mono text-[12px]"></textarea>
    </label>
    <button type="button" data-remove-snip class="mt-2 text-[12px] font-semibold text-rose-600">Remove</button>
  </div>
</template>
<script>
(function(){
  var list = document.querySelector('[data-snip-list]');
  var tpl = document.getElementById('ashwa-snip-tpl');
  var add = document.querySelector('[data-add-snip]');
  if (!list || !tpl || !add) return;
  add.addEventListener('click', function(){
    var id = Math.random().toString(16).slice(2, 10);
    var html = tpl.innerHTML.replace(/__ID__/g, id);
    var wrap = document.createElement('div');
    wrap.innerHTML = html.trim();
    list.appendChild(wrap.firstElementChild);
  });
  list.addEventListener('click', function(e){
    var btn = e.target.closest('[data-remove-snip]');
    if (!btn) return;
    var row = btn.closest('[data-snip]');
    if (row) row.remove();
  });
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Code & CSS';
require ASHWA_ROOT . '/templates/layouts/seller.php';
