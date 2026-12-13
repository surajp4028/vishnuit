<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$store = ashwa_store_settings();
$sf = $store['storefront'];
$ship = $sf['shipping'] ?? ashwa_defaults_storefront()['shipping'];
$srPlugin = function_exists('ashwa_sr_config');
$sr = $srPlugin ? ashwa_sr_config() : ['email' => '', 'pass' => '', 'on' => false, 'pickup' => '', 'pickupPin' => '', 'weight' => 0.5, 'l' => 25, 'b' => 20, 'h' => 5, 'auto' => false];
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$btnLight = ashwa_ui_btn_light();
$label = ashwa_ui_label();
$pickups = [];
$wallet = null;
$connected = $sr['email'] !== '' && !empty($sr['pass']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $section = (string)($_POST['section'] ?? '');
    if ($section === 'rates') {
        $shipNow = is_array($sf['shipping'] ?? null) ? $sf['shipping'] : [];
        $shipNow['cod'] = max(0, (float)($_POST['cod'] ?? 0));
        $shipNow['upi'] = max(0, (float)($_POST['upi'] ?? 0));
        $shipNow['freeAbove'] = max(0, (float)($_POST['freeAbove'] ?? 0));
        $shipNow['minOrder'] = max(0, (float)($_POST['minOrder'] ?? 0));
        $shipNow['perItem'] = !empty($_POST['perItem']);
        foreach (ashwa_apply_filters('ashwa_shipping_rate_rows', []) as $rateRow) {
            if (!is_array($rateRow)) {
                continue;
            }
            $rateKey = (string)($rateRow['key'] ?? '');
            if (!ashwa_shipping_method_ok($rateKey)) {
                continue;
            }
            $shipNow[$rateKey] = max(0, (float)($_POST[$rateKey] ?? 0));
        }
        $sf['shipping'] = $shipNow;
        ashwa_option_set('store_storefront', $sf);
        ashwa_flash('ok', 'Shipping rates saved.');
    }
    if ($srPlugin && $section === 'connect') {
        $email = ashwa_str($_POST['sr_email'] ?? '', 190);
        $pass = (string)($_POST['sr_pass'] ?? '');
        try {
            if ($email === '' || strlen($pass) < 4) {
                throw new RuntimeException('Enter the Shiprocket API user email and password.');
            }
            $token = ashwa_sr_login($email, $pass);
            $cfg = ashwa_sr_config();
            $cfg['on'] = true;
            $cfg['email'] = $email;
            $cfg['pass'] = ashwa_encrypt($pass);
            $cfg['token'] = ashwa_encrypt($token);
            $cfg['tokenAt'] = gmdate('c');
            $cfg['connectedAt'] = gmdate('c');
            ashwa_sr_save($cfg);
            ashwa_flash('ok', 'Connected to Shiprocket.');
        } catch (Throwable $e) {
            ashwa_flash('error', $e->getMessage());
        }
    }
    if ($srPlugin && $section === 'sr_save' && $connected) {
        $cfg = ashwa_sr_config();
        $cfg['pickup'] = ashwa_str($_POST['sr_pickup'] ?? '', 80);
        $cfg['pickupPin'] = ashwa_str($_POST['sr_pickup_pin'] ?? '', 12);
        try {
            $tmp = $cfg;
            foreach (ashwa_sr_pickups($tmp) as $p) {
                if ($p['name'] === $cfg['pickup'] && $p['pin'] !== '') {
                    $cfg['pickupPin'] = $p['pin'];
                    break;
                }
            }
        } catch (Throwable $e) {
            // keep posted pin
        }
        $cfg['weight'] = max(0.01, (float)($_POST['sr_weight'] ?? 0.5));
        $cfg['l'] = max(0.5, (float)($_POST['sr_l'] ?? 25));
        $cfg['b'] = max(0.5, (float)($_POST['sr_b'] ?? 20));
        $cfg['h'] = max(0.5, (float)($_POST['sr_h'] ?? 5));
        $cfg['auto'] = !empty($_POST['sr_auto']);
        $cfg['on'] = !empty($_POST['sr_on']);
        ashwa_sr_save($cfg);
        ashwa_flash('ok', 'Shiprocket settings saved.');
    }
    if ($srPlugin && $section === 'disconnect') {
        ashwa_sr_save(['on' => false, 'email' => '', 'pass' => null, 'token' => null, 'tokenAt' => null, 'pickup' => '', 'pickupPin' => '', 'weight' => 0.5, 'l' => 25, 'b' => 20, 'h' => 5, 'auto' => false, 'connectedAt' => null]);
        ashwa_flash('ok', 'Disconnected.');
    }
    ashwa_redirect(ashwa_url('seller/shipping.php'));
}

$sr = $srPlugin ? ashwa_sr_config() : $sr;
$connected = $srPlugin && $sr['email'] !== '' && !empty($sr['pass']);
if ($connected) {
    try {
        $cfg = $sr;
        $pickups = ashwa_sr_pickups($cfg);
    } catch (Throwable $e) {
        $pickups = [];
    }
}

ob_start();
?>
<div class="space-y-5">
  <div>
    <h1 class="font-display text-2xl font-extrabold tracking-tight">Shipping</h1>
    <p class="mt-1 text-sm text-muted"><?= $srPlugin ? 'Delivery rates for the store. Shiprocket, when connected, pushes orders from here.' : 'Delivery rates for the store. Turn on the Shiprocket plugin to push orders to a courier.' ?></p>
  </div>
  <?= ashwa_seller_flash() ?>

  <?php if ($srPlugin && !$connected): ?>
  <form method="post" class="<?= e($card) ?> space-y-4 p-5">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="section" value="connect">
    <p class="font-display text-lg font-bold"><?= ashwa_icon('truck', 'size-5 inline') ?> Connect Shiprocket</p>
    <ol class="list-decimal space-y-1 pl-5 text-sm text-muted">
      <li>Log in to <a class="font-semibold text-foreground underline" href="https://app.shiprocket.in" target="_blank" rel="noopener">app.shiprocket.in</a>.</li>
      <li>Settings → API → create an API user (email + password).</li>
      <li>Paste those credentials below (not your normal Shiprocket login).</li>
    </ol>
    <div class="grid gap-3 sm:grid-cols-2">
      <div><label class="<?= e($label) ?>">API user email</label><input name="sr_email" type="email" required placeholder="api@brand.com" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">API password</label><input name="sr_pass" type="password" required autocomplete="new-password" class="<?= e($input) ?>"></div>
    </div>
    <button class="<?= e($btnDark) ?>" type="submit">Connect</button>
  </form>
  <?php elseif ($srPlugin): ?>
  <form method="post" class="<?= e($card) ?> space-y-4 p-5">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="section" value="sr_save">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <p class="font-display text-lg font-bold">Connected as <?= e($sr['email']) ?></p>
      <a href="https://app.shiprocket.in/seller/orders/new" target="_blank" rel="noopener" class="<?= e($btnLight) ?>"><?= ashwa_icon('external-link', 'size-4') ?> Open Shiprocket</a>
    </div>
    <?= ashwa_ui_toggle(['name' => 'sr_on', 'checked' => !empty($sr['on']), 'label' => 'Enable push from Orders', 'sub' => 'Show “Push to Shiprocket” on paid / COD orders']) ?>
    <div>
      <label class="<?= e($label) ?>">Pickup location</label>
      <?php if ($pickups): ?>
        <select name="sr_pickup" class="<?= e($input) ?>">
          <option value="">Choose…</option>
          <?php foreach ($pickups as $p): ?>
            <option value="<?= e($p['name']) ?>" <?= $sr['pickup'] === $p['name'] ? 'selected' : '' ?>><?= e($p['name'] . ' · ' . $p['city'] . ' ' . $p['pin']) ?></option>
          <?php endforeach; ?>
        </select>
        <?php
          $pin = $sr['pickupPin'];
          foreach ($pickups as $p) {
              if ($p['name'] === $sr['pickup']) {
                  $pin = $p['pin'];
              }
          }
        ?>
        <input type="hidden" name="sr_pickup_pin" value="<?= e($pin) ?>">
      <?php else: ?>
        <input name="sr_pickup" value="<?= e($sr['pickup']) ?>" placeholder="Primary" class="<?= e($input) ?>">
        <input name="sr_pickup_pin" value="<?= e($sr['pickupPin']) ?>" placeholder="Pickup PIN" class="<?= e($input) ?> mt-2">
        <p class="mt-1 text-xs text-muted">Couldn’t load pickups — type the location name exactly as in Shiprocket.</p>
      <?php endif; ?>
    </div>
    <p class="text-sm font-semibold">Default package (used when a product has no box size)</p>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
      <div><label class="<?= e($label) ?>">Weight (kg)</label><input name="sr_weight" type="number" step="0.01" min="0.01" value="<?= e((string)$sr['weight']) ?>" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">L (cm)</label><input name="sr_l" type="number" step="0.1" min="0.5" value="<?= e((string)$sr['l']) ?>" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">W (cm)</label><input name="sr_b" type="number" step="0.1" min="0.5" value="<?= e((string)$sr['b']) ?>" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">H (cm)</label><input name="sr_h" type="number" step="0.1" min="0.5" value="<?= e((string)$sr['h']) ?>" class="<?= e($input) ?>"></div>
    </div>
    <?= ashwa_ui_toggle(['name' => 'sr_auto', 'checked' => !empty($sr['auto']), 'label' => 'Auto-push new COD orders', 'sub' => 'Online orders still push after payment is verified']) ?>
    <button class="<?= e($btnDark) ?>" type="submit">Save Shiprocket</button>
  </form>
  <form method="post" onsubmit="return confirm('Disconnect Shiprocket? Orders already there stay in Shiprocket.')">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="section" value="disconnect">
    <button class="<?= e($btnLight) ?> text-red-600" type="submit"><?= ashwa_icon('unplug', 'size-4') ?> Disconnect</button>
  </form>
  <?php endif; ?>

  <form method="post" class="<?= e($card) ?> space-y-4 p-5">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="section" value="rates">
    <p class="font-display text-lg font-bold">Delivery rates</p>
    <div class="grid gap-3 sm:grid-cols-2">
      <div><label class="<?= e($label) ?>">COD shipping (₹)</label><input name="cod" type="number" step="1" min="0" value="<?= e((string)($ship['cod'] ?? 0)) ?>" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">UPI shipping (₹)</label><input name="upi" type="number" step="1" min="0" value="<?= e((string)($ship['upi'] ?? 0)) ?>" class="<?= e($input) ?>"></div>
      <?php foreach (ashwa_apply_filters('ashwa_shipping_rate_rows', []) as $rateRow):
        if (!is_array($rateRow) || !ashwa_shipping_method_ok((string)($rateRow['key'] ?? ''))) continue;
        $rateKey = (string)$rateRow['key'];
      ?>
      <div><label class="<?= e($label) ?>"><?= e((string)($rateRow['label'] ?? 'Online')) ?> shipping (₹)</label><input name="<?= e($rateKey) ?>" type="number" step="1" min="0" value="<?= e((string)($ship[$rateKey] ?? 0)) ?>" class="<?= e($input) ?>"></div>
      <?php endforeach; ?>
      <div><label class="<?= e($label) ?>">Free above (₹)</label><input name="freeAbove" type="number" step="1" min="0" value="<?= e((string)($ship['freeAbove'] ?? 0)) ?>" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">Minimum order (₹)</label><input name="minOrder" type="number" step="1" min="0" value="<?= e((string)($ship['minOrder'] ?? 0)) ?>" class="<?= e($input) ?>"></div>
    </div>
    <?= ashwa_ui_toggle(['name' => 'perItem', 'checked' => !empty($ship['perItem']), 'label' => 'Charge per item', 'sub' => 'Multiply rate by quantity']) ?>
    <button class="<?= e($btnDark) ?>" type="submit">Save rates</button>
  </form>
</div>
<?php
$content = ob_get_clean();
$pageTitle = 'Shipping';
require ASHWA_ROOT . '/templates/layouts/seller.php';
