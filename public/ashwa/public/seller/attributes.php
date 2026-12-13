<?php
declare(strict_types=1);
/**
 * Exact port of Vishnuit AttributesManager + ValuesEditor
 * (src/components/seller/attributes.tsx) — classNames character-for-character.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();

$attrs = ashwa_option('store_attributes', []);
if (!is_array($attrs)) {
    $attrs = [];
}
// Normalize shape: name, values[], swatches{}
$attrs = array_values(array_map(static function ($a) {
    if (!is_array($a)) return ['name' => '', 'values' => [], 'swatches' => new stdClass()];
    $sw = $a['swatches'] ?? [];
    if (!is_array($sw)) $sw = [];
    return [
        'name' => (string)($a['name'] ?? ''),
        'values' => array_values(array_map('strval', $a['values'] ?? [])),
        'swatches' => $sw,
    ];
}, $attrs));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $payload = json_decode((string)($_POST['payload'] ?? ''), true);
    if (!is_array($payload)) {
        ashwa_flash('error', 'Could not save.');
        ashwa_redirect(ashwa_url('seller/attributes.php'));
    }
    $next = [];
    foreach ($payload as $a) {
        if (!is_array($a)) continue;
        $name = ashwa_str((string)($a['name'] ?? ''), 40);
        if ($name === '') continue;
        $vals = [];
        foreach ((array)($a['values'] ?? []) as $v) {
            $v = ashwa_str((string)$v, 40);
            if ($v !== '') $vals[] = $v;
        }
        $swatches = [];
        foreach ((array)($a['swatches'] ?? []) as $k => $hex) {
            $k = ashwa_str((string)$k, 40);
            $hex = preg_match('/^#[0-9A-Fa-f]{6}$/', (string)$hex) ? (string)$hex : '';
            if ($k !== '' && $hex !== '' && in_array($k, $vals, true)) {
                $swatches[$k] = strtolower($hex);
            }
        }
        $row = ['name' => $name, 'values' => $vals];
        if ($swatches) $row['swatches'] = $swatches;
        $next[] = $row;
    }
    $prev = $attrs;
    ashwa_option_set('store_attributes', $next);
    $updated = ashwa_attributes_cascade_to_products($prev, $next);
    ashwa_flash('ok', $updated > 0
        ? ('Saved — updated on ' . $updated . ' product' . ($updated === 1 ? '' : 's') . ' too.')
        : 'Saved.');
    ashwa_redirect(ashwa_url('seller/attributes.php'));
}

$presets = [
    ['name' => 'Size', 'values' => ['XS', 'S', 'M', 'L', 'XL', 'XXL']],
    ['name' => 'Colour', 'values' => ['Black', 'White', 'Navy', 'Maroon', 'Beige']],
    ['name' => 'Fit', 'values' => ['Slim', 'Regular', 'Relaxed']],
    ['name' => 'Material', 'values' => ['Cotton', 'Linen', 'Silk', 'Georgette']],
    ['name' => 'Waist', 'values' => ['28', '30', '32', '34', '36']],
];

ob_start();
?>
<div class="space-y-4" data-attributes-manager data-initial="<?= e(json_encode($attrs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) ?>">
  <div>
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Attributes</h1>
    <p class="mt-1 text-sm text-muted">Save sizes, colours and other options once — pick them when adding products.</p>
  </div>
  <?= ashwa_seller_flash() ?>

  <div data-attr-list class="space-y-4"></div>

  <div class="<?= e($card) ?> p-4">
    <button type="button" data-attr-new class="inline-flex items-center gap-2 rounded-full border-2 border-dashed border-border px-4 py-2 text-sm font-semibold text-muted hover:text-foreground"><?= ashwa_icon('plus', 'size-4') ?> New attribute</button>
    <div class="mt-3 flex flex-wrap items-center gap-2 text-xs" data-attr-presets>
      <span class="text-muted">Quick add:</span>
      <?php foreach ($presets as $p): ?>
        <button type="button" data-preset="<?= e(json_encode($p, JSON_UNESCAPED_UNICODE)) ?>" class="rounded-full bg-foreground/5 px-3 py-1.5 font-semibold hover:bg-foreground/10">+ <?= e($p['name']) ?></button>
      <?php endforeach; ?>
    </div>
  </div>

  <form method="post" data-attr-form class="sticky bottom-20 z-20 sm:bottom-4">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="payload" data-attr-payload value="">
    <p data-attr-msg class="mb-2 hidden rounded-2xl px-4 py-2.5 text-sm font-medium"></p>
    <button type="submit" class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl">Save attributes</button>
  </form>
</div>
<script src="<?= e(ashwa_asset('js/colors.js')) ?>"></script>
<script src="<?= e(ashwa_asset('js/attributes-editor.js')) ?>"></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Attributes';
require ASHWA_ROOT . '/templates/layouts/seller.php';
