<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$store = ashwa_store_settings();
$tab = (string)($_GET['tab'] ?? 'profile');
if ($tab === 'pages' || (string)($_POST['section'] ?? '') === 'pages') {
    ashwa_redirect(ashwa_url('seller/pages.php'));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $section = (string)($_POST['section'] ?? '');
    if ($section === 'profile') {
        ashwa_option_set('store_name', ashwa_str($_POST['name'] ?? '', 120));
        ashwa_option_set('store_tagline', ashwa_str($_POST['tagline'] ?? '', 200));
        ashwa_option_set('store_logo', ashwa_str($_POST['logo'] ?? '', 400) ?: null);
        ashwa_option_set('store_banner', ashwa_str($_POST['banner'] ?? '', 400) ?: null);
        $sizeChart = ashwa_str($_POST['size_chart'] ?? '', 400);
        ashwa_option_set('store_size_chart', $sizeChart !== '' && ashwa_is_size_chart_image($sizeChart) ? $sizeChart : null);
        // Favicon lives on storefront settings; cropper always saves a new 1:1 PNG path.
        $sf = $store['storefront'];
        $sf['favicon'] = ashwa_str($_POST['favicon'] ?? '', 400) ?: null;
        ashwa_option_set('store_storefront', $sf);
        $contact = array_merge(ashwa_defaults_contact(), [
            'phone' => ashwa_str($_POST['phone'] ?? '', 20),
            'whatsapp' => preg_replace('/\D/', '', (string)($_POST['whatsapp'] ?? '')),
            'email' => ashwa_str($_POST['email'] ?? '', 190),
            'address' => ashwa_str($_POST['address'] ?? '', 400),
            'instagram' => ashwa_str($_POST['instagram'] ?? '', 200),
            'facebook' => ashwa_str($_POST['facebook'] ?? '', 200),
            'youtube' => ashwa_str($_POST['youtube'] ?? '', 200),
            'pinterest' => ashwa_str($_POST['pinterest'] ?? '', 200),
            'x' => ashwa_str($_POST['x'] ?? '', 200),
        ]);
        ashwa_option_set('store_contact', $contact);
        ashwa_flash('ok', 'Saved — your store is updated.');
    }
    if ($section === 'payments') {
        $existing = $store['payments'];
        $payments = [
            'cod' => !empty($_POST['cod']),
            'upi' => [
                'on' => !empty($_POST['upi_on']),
                'vpa' => ashwa_str($_POST['upi_vpa'] ?? '', 80),
                'qr_path' => ashwa_str($_POST['upi_qr'] ?? '', 400) ?: null,
            ],
        ];
        foreach ($existing as $key => $value) {
            if ($key === 'cod' || $key === 'upi' || !is_array($value)) {
                continue;
            }
            $payments[$key] = $value;
        }
        $payments = ashwa_apply_filters('ashwa_settings_payments_save', $payments);
        $any = $payments['cod'] || !empty($payments['upi']['on']);
        foreach ($payments as $key => $value) {
            if ($key === 'cod' || $key === 'upi') {
                continue;
            }
            if (is_array($value) && !empty($value['on'])) {
                $any = true;
            }
        }
        if (!$any) {
            ashwa_flash('error', 'Keep at least one payment method on.');
        } else {
            ashwa_option_set('store_payments', $payments);
            ashwa_flash('ok', 'Saved — your store is updated.');
        }
    }
    if ($section === 'tax') {
        $classesRaw = json_decode((string)($_POST['classes_json'] ?? '[]'), true);
        ashwa_option_set('store_tax', [
            'gstin' => strtoupper(ashwa_str($_POST['gstin'] ?? '', 15)),
            'legalName' => ashwa_str($_POST['legalName'] ?? '', 120),
            'rate' => in_array((int)$_POST['rate'], [0, 3, 5, 12, 18, 28], true) ? (int)$_POST['rate'] : 0,
            'inclusive' => !empty($_POST['inclusive']),
            'hsn' => ashwa_str($_POST['hsn'] ?? '', 12),
            'invoicePrefix' => strtoupper(preg_replace('/[^A-Z0-9]/', '', ashwa_str($_POST['invoicePrefix'] ?? 'INV', 8)) ?: 'INV'),
            'classes' => ashwa_gst_classes_clean(is_array($classesRaw) ? $classesRaw : []),
        ]);
        ashwa_flash('ok', 'Saved — your store is updated.');
    }
    if ($section === 'pixels') {
        $sf = $store['storefront'];
        $sf['pixels'] = [
            'meta' => preg_replace('/\D/', '', ashwa_str($_POST['meta'] ?? '', 20)),
            'ga' => strtoupper(ashwa_str($_POST['ga'] ?? '', 20)),
        ];
        ashwa_option_set('store_storefront', $sf);
        ashwa_flash('ok', 'Tracking pixels saved.');
    }
    if ($section === 'google') {
        ashwa_option_set('google_oauth', [
            'enabled' => !empty($_POST['enabled']),
            'client_id' => ashwa_str($_POST['client_id'] ?? '', 200),
            'client_secret' => ashwa_str($_POST['client_secret'] ?? '', 200) !== ''
                ? ashwa_encrypt(ashwa_str($_POST['client_secret'] ?? '', 200))
                : ($store['google_oauth']['client_secret'] ?? ''),
        ]);
        ashwa_flash('ok', 'Google login settings saved. (Default remains off until enabled.)');
    }
    if ($section === 'smtp') {
        $host = ashwa_str($_POST['host'] ?? '', 120);
        $user = ashwa_str($_POST['user'] ?? '', 120);
        $pass = ashwa_str($_POST['pass'] ?? '', 200) !== '' ? ashwa_str($_POST['pass'] ?? '', 200) : (string)($store['smtp']['pass'] ?? '');
        $enabled = !empty($_POST['enabled']);
        // Filling host + mailbox login is enough — turn SMTP on for any hosting.
        if (!$enabled && $host !== '' && $user !== '' && $pass !== '') {
            $enabled = true;
        }
        ashwa_option_set('smtp', [
            'enabled' => $enabled,
            'host' => $host,
            'port' => (int)($_POST['port'] ?? 587),
            'user' => $user,
            'pass' => $pass,
            'from_email' => ashwa_str($_POST['from_email'] ?? '', 190),
            'from_name' => ashwa_str($_POST['from_name'] ?? '', 120),
            'encryption' => in_array($_POST['encryption'] ?? '', ['tls', 'ssl', 'none'], true) ? $_POST['encryption'] : 'tls',
        ]);
        ashwa_flash('ok', $enabled
            ? 'Email saved — sending via SMTP (PHP mail is fallback).'
            : 'Email saved — sending via PHP mail(). Add SMTP host + mailbox login for better inbox delivery.');
    }
    if ($section === 'smtp_test') {
        $testTo = strtolower(ashwa_str($_POST['test_to'] ?? '', 190));
        if ($testTo === '' || !filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
            $testTo = strtolower(trim((string)($store['contact']['email'] ?? (defined('ASHWA_ADMIN_EMAIL') ? ASHWA_ADMIN_EMAIL : ''))));
        }
        if ($testTo === '' || !filter_var($testTo, FILTER_VALIDATE_EMAIL)) {
            ashwa_flash('error', 'Add a valid test email (or set Profile → Email first).');
        } else {
            $from = function_exists('ashwa_mail_from_address') ? ashwa_mail_from_address() : '';
            $ok = ashwa_mail(
                $testTo,
                'Ashwa test email · ' . ($store['name'] ?? 'Store'),
                '<div style="font-family:Inter,Arial,sans-serif;max-width:520px;margin:24px auto;border:1px solid #e8eaf0;border-radius:16px;overflow:hidden"><div style="background:#0a0f1f;color:#fff;padding:22px 24px;font-weight:700">Mail is working</div><div style="padding:22px 24px;font-size:14px;color:#333"><p>If you can read this, Ashwa can send OTP and order emails from <strong>' . e($from) . '</strong>.</p><p style="color:#667;font-size:12px">Sent at ' . e(date('c')) . '</p></div></div>',
                "Ashwa test email. From: {$from}"
            );
            $result = function_exists('ashwa_mail_last_result') ? ashwa_mail_last_result() : null;
            $via = (string)($result['via'] ?? '');
            if ($ok && $via === 'smtp') {
                ashwa_flash('ok', 'Test email sent via SMTP to ' . $testTo . '. Check inbox + spam.');
            } elseif ($ok) {
                ashwa_flash(
                    'warn',
                    'PHP mail() accepted the test for ' . $testTo . ' — some hosts still never deliver to Gmail. Save SMTP host + mailbox username/password (any host), then test again.'
                );
            } else {
                $err = function_exists('ashwa_mail_last_error') ? ashwa_mail_last_error() : null;
                ashwa_flash('error', 'Test email failed. ' . ($err['msg'] ?? 'Set From to a mailbox on your domain, or add SMTP host + login.'));
            }
        }
        ashwa_redirect(ashwa_url('seller/settings.php?tab=smtp&mail=connection'));
    }
    if ($section === 'mail_templates') {
        $key = ashwa_str($_POST['tpl_key'] ?? '', 40);
        if (!in_array($key, ashwa_mail_template_keys(), true)) {
            ashwa_flash('error', 'Unknown template.');
        } elseif (!empty($_POST['reset_default'])) {
            $all = ashwa_mail_templates();
            $all[$key] = ashwa_mail_template_default($key);
            ashwa_option_set('mail_templates', $all);
            ashwa_flash('ok', 'Template restored to default.');
        } else {
            $all = ashwa_mail_templates();
            $all[$key] = ashwa_mail_template_clean_one($key, [
                'enabled' => !empty($_POST['tpl_enabled']),
                'subject' => (string)($_POST['tpl_subject'] ?? ''),
                'html' => (string)($_POST['tpl_html'] ?? ''),
                'text' => (string)($_POST['tpl_text'] ?? ''),
            ]);
            ashwa_option_set('mail_templates', $all);
            ashwa_flash('ok', 'Email template saved.');
        }
        ashwa_redirect(ashwa_url('seller/settings.php?tab=smtp&mail=templates&tpl=' . urlencode($key)));
    }
    if ($section === 'catalog') {
        $days = (int)($_POST['trash_retention_days'] ?? 30);
        if ($days < 1) {
            $days = 1;
        }
        if ($days > 365) {
            $days = 365;
        }
        ashwa_option_set('store_trash_retention_days', $days);
        ashwa_flash('ok', 'Catalog settings saved. Trash auto-deletes after ' . $days . ' day' . ($days === 1 ? '' : 's') . '.');
    }
    if ($section === 'delivery') {
        $sf = $store['storefront'];
        $n = static fn($v) => max(0, round((float)$v, 2));
        $days = (int)($_POST['return_days'] ?? 7);
        if ($days < 1) {
            $days = 1;
        }
        if ($days > 60) {
            $days = 60;
        }
        $zonesRaw = json_decode((string)($_POST['zones_json'] ?? '[]'), true);
        $origin = ashwa_str($_POST['origin_state'] ?? ASHWA_DEFAULT_ORIGIN_STATE, 2);
        if (!preg_match('/^\d{2}$/', $origin)) {
            $origin = ASHWA_DEFAULT_ORIGIN_STATE;
        }
        $prevShip = is_array($sf['shipping'] ?? null) ? $sf['shipping'] : [];
        $nextShip = [
            'cod' => $n($_POST['ship_cod'] ?? 0),
            'upi' => $n($_POST['ship_upi'] ?? 0),
            'freeAbove' => $n($_POST['freeAbove'] ?? 0),
            'minOrder' => $n($_POST['minOrder'] ?? 0),
            'perItem' => !empty($_POST['perItem']),
            'originState' => $origin,
            'zonesEnabled' => !empty($_POST['zones_enabled']),
            'zones' => is_array($zonesRaw) ? $zonesRaw : [],
            'returns' => [
                'on' => !empty($_POST['returns_on']),
                'days' => $days,
            ],
        ];
        foreach (ashwa_shipping_extra_rates($prevShip) as $rateKey => $rateValue) {
            $nextShip[$rateKey] = $rateValue;
        }
        foreach (ashwa_apply_filters('ashwa_shipping_rate_rows', []) as $rateRow) {
            if (!is_array($rateRow)) {
                continue;
            }
            $rateKey = (string)($rateRow['key'] ?? '');
            $rateField = (string)($rateRow['field'] ?? '');
            if (!ashwa_shipping_method_ok($rateKey) || $rateField === '') {
                continue;
            }
            $nextShip[$rateKey] = $n($_POST[$rateField] ?? ($prevShip[$rateKey] ?? 0));
        }
        $sf['shipping'] = ashwa_shipping_hydrate($nextShip);
        $sf['guestCheckout'] = !empty($_POST['guest_checkout']);
        ashwa_option_set('store_storefront', $sf);
        ashwa_flash('ok', 'Saved — your store is updated.');
    }
    if ($section === 'reviews') {
        $sf = $store['storefront'];
        $who = ashwa_str($_POST['who'] ?? 'verified', 20);
        if (!in_array($who, ['anyone', 'customers', 'verified'], true)) {
            $who = 'verified';
        }
        $auto = !empty($_POST['auto_approve']);
        $sf['reviews'] = [
            'enabled' => !empty($_POST['reviews_enabled']),
            'who' => $who,
            'autoApprove' => $auto,
            'autoApproveHighOnly' => $auto && !empty($_POST['auto_approve_high']),
            'verifiedBadge' => !empty($_POST['verified_badge']),
        ];
        ashwa_option_set('store_storefront', $sf);
        ashwa_flash('ok', 'Saved — your store is updated.');
    }
    $redir = match ($section) {
        'delivery' => 'delivery',
        'reviews' => 'reviews',
        'pixels' => 'pixels',
        'catalog' => 'catalog',
        default => $section,
    };
    ashwa_redirect(ashwa_url('seller/settings.php?tab=' . urlencode($redir)));
}

$store = ashwa_store_settings();
/* Exact Vishnuit tabs first; Ashwa-only integrations after */
$tabs = [
    'profile' => 'Profile',
    'payments' => 'Payments',
    'delivery' => 'Delivery & zones',
    'tax' => 'GST & invoice',
    'reviews' => 'Reviews',
    'catalog' => 'Catalog',
    'pixels' => 'Pixels',
    'google' => 'Google login',
    'smtp' => 'Email / SMTP',
];
if (!isset($tabs[$tab])) {
    $tab = 'profile';
}

require_once ASHWA_ROOT . '/includes/gst-states.php';
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$label = ashwa_ui_label();
$uploadUrl = ashwa_web_path('api/upload');
$mediaUrl = ashwa_web_path('api/media');
$csrf = ashwa_csrf_token();
$uploadBase = rtrim(ashwa_web_path('uploads'), '/');

$money = static function (string $name, $value) use ($input): string {
    $v = ($value === 0 || $value === 0.0 || $value === '0') ? '' : (string)$value;
    return '<label class="flex items-center rounded-2xl border border-border bg-background px-4 focus-within:border-foreground/40">'
        . '<span class="text-muted">₹</span>'
        . '<input name="' . e($name) . '" inputmode="numeric" value="' . e($v) . '" placeholder="0" class="w-full bg-transparent px-2 py-3 text-[15px] outline-none">'
        . '</label>';
};

ob_start();
?>
<div class="ashwa-settings">
  <h1 class="mb-5 font-display text-2xl font-extrabold tracking-tight md:text-3xl">Settings</h1>
  <?= ashwa_seller_flash() ?>

  <div class="ashwa-settings-stick" data-settings-stick>
    <nav class="ashwa-settings-tabs" aria-label="Settings sections">
      <?php foreach ($tabs as $k => $lab): ?>
        <a href="?tab=<?= e($k) ?>" class="<?= $tab === $k ? 'is-on' : '' ?>"><?= e($lab) ?></a>
      <?php endforeach; ?>
    </nav>
  </div>

  <div class="space-y-4" data-settings-panel>

<?php if ($tab === 'profile'): $c = $store['contact']; ?>
<form method="post" class="space-y-4">
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="profile">
  <input type="hidden" name="logo" id="set-logo" value="<?= e((string)($store['logo'] ?? '')) ?>">
  <input type="hidden" name="banner" id="set-banner" value="<?= e((string)($store['banner'] ?? '')) ?>">
  <input type="hidden" name="favicon" id="set-favicon" value="<?= e((string)($store['storefront']['favicon'] ?? '')) ?>">
  <input type="hidden" name="size_chart" id="set-size-chart" value="<?= e(ashwa_is_size_chart_image((string)($store['size_chart'] ?? '')) ? (string)$store['size_chart'] : '') ?>">
  <div class="<?= e($card) ?> space-y-5 p-5">
    <div class="grid grid-cols-[110px_1fr] gap-4">
      <div data-image-pick data-input="set-logo" data-kind="logo" data-aspect="aspect-square" data-label="Logo" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
      <div data-image-pick data-input="set-banner" data-kind="banner" data-aspect="aspect-[16/10]" data-label="Home banner" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
    </div>
    <div class="rounded-2xl border border-border bg-foreground/[.02] p-4">
      <div class="flex flex-wrap items-start gap-4">
        <div class="w-28 shrink-0" data-image-pick data-input="set-favicon" data-kind="logo" data-aspect="aspect-square" data-label="Favicon" data-crop="1:1" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
        <div class="min-w-0 flex-1 pt-1">
          <p class="font-display text-[15px] font-bold">Browser tab icon (favicon)</p>
          <p class="mt-1 text-sm text-muted">Square icon for the browser tab and bookmarks. Upload or pick from the library — you’ll crop it to <span class="font-semibold text-foreground">1:1</span> and a new image is saved. Empty = your logo is used.</p>
        </div>
      </div>
    </div>
    <div><label class="<?= e($label) ?>">Store name</label><input name="name" value="<?= e($store['name']) ?>" required class="<?= e($input) ?>"></div>
    <div><label class="<?= e($label) ?>">Tagline</label><span class="mb-1.5 block text-xs text-muted">One line under your name on the home page</span><input name="tagline" value="<?= e($store['tagline']) ?>" placeholder="Handcrafted ethnic wear, delivered across India" class="<?= e($input) ?>"></div>
    <p class="rounded-2xl bg-foreground/[.04] px-4 py-3 text-sm text-muted">Your store story, headline and photos are now in <a href="<?= e(ashwa_url('seller/storefront.php?tab=about')) ?>" class="font-semibold text-foreground underline underline-offset-4">Storefront → About</a>.</p>
  </div>
  <div class="<?= e($card) ?> space-y-3 p-5">
    <div>
      <p class="font-display text-lg font-bold">Size chart</p>
      <p class="text-sm text-muted">One image for every product by default. A product can override it in the product editor.</p>
    </div>
    <div class="max-w-xs" data-image-pick data-input="set-size-chart" data-kind="banner" data-aspect="aspect-[3/4]" data-label="Common size chart" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
  </div>
  <div class="<?= e($card) ?> grid gap-4 p-5 sm:grid-cols-2">
    <div><label class="<?= e($label) ?>">Phone</label><input name="phone" value="<?= e($c['phone']) ?>" inputmode="tel" class="<?= e($input) ?>"></div>
    <div><label class="<?= e($label) ?>">WhatsApp number</label><span class="mb-1.5 block text-xs text-muted">With country code, e.g. 919876543210</span><input name="whatsapp" value="<?= e($c['whatsapp']) ?>" inputmode="numeric" class="<?= e($input) ?>"></div>
    <div><label class="<?= e($label) ?>">Email</label><span class="mb-1.5 block text-xs text-muted">New-order alerts are sent here</span><input name="email" type="email" value="<?= e($c['email']) ?>" class="<?= e($input) ?>"></div>
    <div class="sm:col-span-2"><label class="<?= e($label) ?>">Address</label><textarea name="address" rows="2" class="<?= e($input) ?> resize-y"><?= e($c['address']) ?></textarea></div>
  </div>
  <div class="<?= e($card) ?> space-y-3 p-5">
    <div><p class="font-display text-lg font-bold">Social links</p><p class="text-sm text-muted">Shown as icons in your store footer and on the Contact page. Leave empty to hide.</p></div>
    <div class="grid gap-3 sm:grid-cols-2">
      <?php
      $socials = [
          'instagram' => ['Instagram', 'https://instagram.com/yourbrand'],
          'facebook' => ['Facebook', 'https://facebook.com/yourbrand'],
          'youtube' => ['YouTube', 'https://youtube.com/@yourbrand'],
          'pinterest' => ['Pinterest', 'https://pinterest.com/yourbrand'],
          'x' => ['X (Twitter)', 'https://x.com/yourbrand'],
      ];
      foreach ($socials as $soc => [$lab, $ph]): ?>
        <div><label class="<?= e($label) ?>"><?= e($lab) ?></label><input name="<?= e($soc) ?>" value="<?= e($c[$soc] ?? '') ?>" inputmode="url" placeholder="<?= e($ph) ?>" class="<?= e($input) ?>"></div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<?php endif; ?>

<?php if ($tab === 'payments'): $p = $store['payments']; ?>
<form method="post" class="space-y-4" data-pay-form>
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="payments">
  <input type="hidden" name="upi_qr" id="set-upi-qr" value="<?= e((string)($p['upi']['qr_path'] ?? '')) ?>">
  <div class="<?= e($card) ?> space-y-3 p-5">
    <?= ashwa_ui_toggle(['name' => 'cod', 'checked' => !empty($p['cod']), 'label' => 'Cash on delivery', 'sub' => 'Customer pays when the order arrives']) ?>
    <?= ashwa_ui_toggle(['name' => 'upi_on', 'checked' => !empty($p['upi']['on']), 'label' => 'UPI (your own UPI ID / QR)', 'sub' => 'Customer pays to you and enters the UTR — you verify it in Orders', 'attrs' => 'data-upi-toggle']) ?>
    <div class="grid grid-cols-[1fr_120px] gap-4 rounded-2xl bg-foreground/[.03] p-4 <?= empty($p['upi']['on']) ? 'hidden' : '' ?>" data-upi-fields>
      <div><label class="<?= e($label) ?>">UPI ID</label><input name="upi_vpa" value="<?= e($p['upi']['vpa'] ?? '') ?>" placeholder="yourname@okhdfcbank" class="<?= e($input) ?>"></div>
      <div data-image-pick data-input="set-upi-qr" data-kind="qr" data-aspect="aspect-square" data-label="QR code" data-upload="<?= e($uploadUrl) ?>" data-media="<?= e($mediaUrl) ?>" data-csrf="<?= e($csrf) ?>" data-base="<?= e($uploadBase) ?>"></div>
    </div>
  </div>
  <?php
    $payEmbed = ashwa_apply_filters('ashwa_settings_payments_embed', '', $p);
    if (is_string($payEmbed) && $payEmbed !== '') {
        echo $payEmbed;
    } else {
        echo '<p class="text-sm text-muted">Online checkout, such as cards and netbanking, is added from Appearance → Plugins. An active gateway plugin embeds its keys on this tab.</p>';
    }
  ?>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<script>
(function(){
  var form = document.querySelector('[data-pay-form]');
  if (!form) return;
  var tg = form.querySelector('[data-upi-toggle]');
  var box = form.querySelector('[data-upi-fields]');
  function sync(){ if (box) box.classList.toggle('hidden', !(tg && tg.checked)); }
  tg && tg.addEventListener('change', sync);
  sync();
  var rzp = form.querySelector('[data-rzp-toggle]');
  var rzpBox = form.querySelector('[data-rzp-fields]');
  function syncRzp(){ if (rzpBox) rzpBox.classList.toggle('hidden', !(rzp && rzp.checked)); }
  rzp && rzp.addEventListener('change', syncRzp);
  syncRzp();
})();
</script>
<?php endif; ?>

<?php if ($tab === 'delivery'):
  $s = ashwa_shipping_hydrate($store['storefront']['shipping'] ?? []);
  $perItem = ($s['perItem'] ?? true) !== false;
  $zonesOn = !empty($s['zonesEnabled']);
  $zones = $s['zones'] ?? [];
  $origin = (string)($s['originState'] ?? ASHWA_DEFAULT_ORIGIN_STATE);
  $delhiPreset = ashwa_shipping_zone_presets_delhi();
?>
<form method="post" class="space-y-4" data-ship-form>
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="delivery">
  <input type="hidden" name="perItem" value="<?= $perItem ? '1' : '' ?>" data-per-item>
  <input type="hidden" name="zones_json" value="<?= e(json_encode($zones, JSON_UNESCAPED_UNICODE)) ?>" data-zones-json>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="font-display text-lg font-bold">Ships from</p>
      <p class="text-sm text-muted">Your dispatch state (default Delhi). Used with GST for interstate vs local supply, and as the home base for zone rates.</p>
    </div>
    <select name="origin_state" class="<?= e($input) ?>">
      <?php foreach (ASHWA_GST_STATES as [$code, $name]): ?>
        <option value="<?= e($code) ?>" <?= $origin === $code ? 'selected' : '' ?>><?= e($name) ?> (<?= e($code) ?>)</option>
      <?php endforeach; ?>
    </select>
  </div>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <p class="font-display text-lg font-bold">Shipping zones</p>
        <p class="text-sm text-muted">Woo-style rates by destination — e.g. cheaper in Delhi NCR, higher for Rest of India. Match order: PIN → city → state → catch-all.</p>
      </div>
    </div>
    <?= ashwa_ui_toggle(['name' => 'zones_enabled', 'checked' => $zonesOn, 'label' => 'Use zones', 'sub' => $zonesOn ? 'Zone rates apply at checkout' : 'Flat rates below only', 'attrs' => 'data-zones-toggle']) ?>
    <div class="<?= $zonesOn ? '' : 'hidden' ?>" data-zones-panel>
      <div class="flex flex-wrap gap-2">
        <button type="button" class="rounded-full border border-border px-3 py-2 text-xs font-semibold" data-zones-preset>Delhi NCR + Rest of India preset</button>
        <button type="button" class="rounded-full border border-border px-3 py-2 text-xs font-semibold" data-zones-add>+ Add zone</button>
      </div>
      <div class="space-y-3" data-zones-list></div>
      <p class="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted" data-zones-preview></p>
    </div>
  </div>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="font-display text-lg font-bold" data-rates-title><?= $zonesOn ? 'Fallback rates (when zones off / no match)' : 'Delivery charge by payment method' ?></p>
      <p class="text-sm text-muted" data-rates-sub><?= $zonesOn ? 'Still used as defaults when seeding new zones, and if a destination somehow misses every zone.' : 'Charge more for Cash on Delivery (higher courier cost & returns) and less for prepaid. 0 = free.' ?></p>
    </div>
    <div class="grid grid-cols-2 gap-1 rounded-full border border-border p-1 text-[13px] font-semibold" data-per-item-toggle>
      <button type="button" data-v="1" class="rounded-full py-2 <?= $perItem ? 'bg-foreground text-background' : 'text-muted' ?>">Per item (× quantity)</button>
      <button type="button" data-v="0" class="rounded-full py-2 <?= !$perItem ? 'bg-foreground text-background' : 'text-muted' ?>">Once per order</button>
    </div>
    <?php
    $shipRows = [
        ['ship_cod', 'cod', 'Cash on delivery', 'Most couriers charge extra for COD'],
        ['ship_upi', 'upi', 'UPI transfer', 'Shopper pays to your UPI / QR'],
    ];
    foreach (ashwa_apply_filters('ashwa_shipping_rate_rows', []) as $rateRow) {
        if (!is_array($rateRow)) {
            continue;
        }
        $shipRows[] = [
            (string)($rateRow['field'] ?? ''),
            (string)($rateRow['key'] ?? ''),
            (string)($rateRow['label'] ?? ''),
            (string)($rateRow['detail'] ?? ''),
        ];
    }
    $shipExtras = [];
    foreach (array_slice($shipRows, 2) as $rateRow) {
        $shipExtras[] = ['field' => $rateRow[0], 'key' => $rateRow[1], 'label' => $rateRow[2]];
    }
    foreach ($shipRows as [$name, $key, $lab, $desc]): ?>
      <div class="grid grid-cols-[1fr_8.5rem] items-center gap-3 sm:grid-cols-[1fr_11rem]">
        <span><span class="block text-[15px] font-semibold"><?= e($lab) ?></span><span class="block text-xs text-muted"><?= e($desc) ?></span></span>
        <?= $money($name, $s[$key] ?? 0) ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="<?= e($card) ?> grid gap-4 p-5 sm:grid-cols-2">
    <div>
      <label class="<?= e($label) ?>">Free delivery above</label>
      <span class="mb-1.5 block text-xs text-muted">Applies to every payment method (unless a zone sets its own). 0 = never free.</span>
      <?= $money('freeAbove', $s['freeAbove'] ?? 0) ?>
    </div>
    <div>
      <label class="<?= e($label) ?>">Minimum order value</label>
      <span class="mb-1.5 block text-xs text-muted">Orders below this can't be placed. 0 = no minimum.</span>
      <?= $money('minOrder', $s['minOrder'] ?? 0) ?>
    </div>
  </div>
  <p class="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted <?= $zonesOn ? 'hidden' : '' ?>" data-ship-preview></p>
  <?php
    $ret = ashwa_return_policy($s);
    $retDays = (int)$ret['days'];
    $guestOn = ($store['storefront']['guestCheckout'] ?? true) !== false;
  ?>
  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="font-display text-lg font-bold">Customer returns</p>
      <p class="text-sm text-muted">Let shoppers request a return from My orders after delivery — with a reason and a short note.</p>
    </div>
    <?= ashwa_ui_toggle(['name' => 'returns_on', 'checked' => !empty($ret['on']), 'label' => 'Allow return requests', 'sub' => !empty($ret['on']) ? ('Open for ' . $retDays . ' day' . ($retDays === 1 ? '' : 's') . ' after delivery') : 'Off — customers won\'t see a return button', 'attrs' => 'data-returns-toggle']) ?>
    <div class="<?= empty($ret['on']) ? 'hidden' : '' ?>" data-returns-fields>
      <label class="<?= e($label) ?>">Return window (days)</label>
      <span class="mb-1.5 block text-xs text-muted">Counted from the day you mark the order delivered.</span>
      <input type="hidden" name="return_days" value="<?= $retDays ?>" data-return-days>
      <div class="flex flex-wrap items-center gap-2" data-return-day-chips>
        <?php foreach ([3, 7, 10, 14, 30] as $d): ?>
          <button type="button" data-days="<?= $d ?>" class="min-w-12 rounded-xl border px-3 py-2.5 text-sm font-semibold <?= $retDays === $d ? 'border-foreground bg-foreground text-background' : 'border-border' ?>"><?= $d ?></button>
        <?php endforeach; ?>
        <label class="ml-1 flex items-center rounded-xl border border-border bg-background px-3 focus-within:border-foreground/40">
          <input inputmode="numeric" value="<?= $retDays ?>" data-return-days-input class="w-14 bg-transparent py-2.5 text-center text-[15px] outline-none">
          <span class="text-xs text-muted">days</span>
        </label>
      </div>
    </div>
  </div>
  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="font-display text-lg font-bold">Guest checkout</p>
      <p class="text-sm text-muted">Let shoppers place an order without logging in. Their phone or email creates an account (or maps to an existing one) so they can track orders later.</p>
    </div>
    <?= ashwa_ui_toggle(['name' => 'guest_checkout', 'checked' => $guestOn, 'label' => 'Allow guest checkout', 'sub' => $guestOn ? 'On — guests can order; phone/email links the order to an account' : 'Off — shoppers must log in before placing an order']) ?>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<script>
(function(){
  var form = document.querySelector('[data-ship-form]');
  if (!form) return;
  var hid = form.querySelector('[data-per-item]');
  var preview = form.querySelector('[data-ship-preview]');
  var zonesJson = form.querySelector('[data-zones-json]');
  var zonesToggle = form.querySelector('[data-zones-toggle]');
  var zonesPanel = form.querySelector('[data-zones-panel]');
  var zonesList = form.querySelector('[data-zones-list]');
  var zonesPreview = form.querySelector('[data-zones-preview]');
  var ratesTitle = form.querySelector('[data-rates-title]');
  var ratesSub = form.querySelector('[data-rates-sub]');
  var states = <?= json_encode(ASHWA_GST_STATES, JSON_UNESCAPED_UNICODE) ?>;
  var delhiPreset = <?= json_encode($delhiPreset, JSON_UNESCAPED_UNICODE) ?>;
  var shipExtras = <?= json_encode($shipExtras, JSON_UNESCAPED_UNICODE) ?>;
  var zones = [];
  try { zones = JSON.parse(zonesJson.value || '[]'); } catch (e) { zones = []; }
  if (!Array.isArray(zones)) zones = [];

  var retTg = form.querySelector('[data-returns-toggle]');
  var retBox = form.querySelector('[data-returns-fields]');
  var retHid = form.querySelector('[data-return-days]');
  var retInp = form.querySelector('[data-return-days-input]');
  function syncRet(){ if (retBox) retBox.classList.toggle('hidden', !(retTg && retTg.checked)); }
  retTg && retTg.addEventListener('change', syncRet);
  syncRet();
  function setDays(d){
    d = Math.min(60, Math.max(1, Number(d) || 7));
    if (retHid) retHid.value = String(d);
    if (retInp) retInp.value = String(d);
    form.querySelectorAll('[data-return-day-chips] button').forEach(function(b){
      var on = Number(b.getAttribute('data-days')) === d;
      b.className = 'min-w-12 rounded-xl border px-3 py-2.5 text-sm font-semibold ' + (on ? 'border-foreground bg-foreground text-background' : 'border-border');
    });
  }
  form.querySelectorAll('[data-return-day-chips] button').forEach(function(btn){
    btn.addEventListener('click', function(){ setDays(btn.getAttribute('data-days')); });
  });
  retInp && retInp.addEventListener('input', function(){ setDays(retInp.value); });
  form.querySelectorAll('[data-per-item-toggle] button').forEach(function(btn){
    btn.addEventListener('click', function(){
      var on = btn.getAttribute('data-v') === '1';
      hid.value = on ? '1' : '';
      form.querySelectorAll('[data-per-item-toggle] button').forEach(function(b){
        var active = b === btn;
        b.className = 'rounded-full py-2 ' + (active ? 'bg-foreground text-background' : 'text-muted');
      });
      paint();
    });
  });

  function money(v){ return Math.max(0, Math.round((Number(v)||0)*100)/100); }
  function syncZonesEnabled(){
    var on = !!(zonesToggle && zonesToggle.checked);
    if (zonesPanel) zonesPanel.classList.toggle('hidden', !on);
    if (preview) preview.classList.toggle('hidden', on);
    if (ratesTitle) ratesTitle.textContent = on ? 'Fallback rates (when zones off / no match)' : 'Delivery charge by payment method';
    if (ratesSub) ratesSub.textContent = on ? 'Still used as defaults when seeding new zones, and if a destination somehow misses every zone.' : 'Charge more for Cash on Delivery (higher courier cost & returns) and less for prepaid. 0 = free.';
    if (on && !zones.length) {
      zones = JSON.parse(JSON.stringify(delhiPreset));
      persistZones();
      renderZones();
    }
    paintZonesPreview();
    paint();
  }
  zonesToggle && zonesToggle.addEventListener('change', syncZonesEnabled);

  function persistZones(){
    if (zonesJson) zonesJson.value = JSON.stringify(zones);
    paintZonesPreview();
  }
  function paintZonesPreview(){
    if (!zonesPreview) return;
    if (!zones.length) { zonesPreview.textContent = 'No areas yet — tap “Use Delhi NCR starter” or add an area.'; return; }
    var originSel = form.querySelector('[name="origin_state"]');
    var o = originSel ? originSel.options[originSel.selectedIndex].text : 'Delhi';
    zonesPreview.textContent = 'Shoppers will see: ' + zones.map(function(z){
      return z.name + ' · COD ₹' + money(z.cod) + ' · UPI ₹' + money(z.upi);
    }).join('  |  ') + '  ·  Ships from ' + o;
  }
  function renderZones(){
    if (!zonesList) return;
    zonesList.innerHTML = '';
    zones.forEach(function(z, idx){
      var wrap = document.createElement('div');
      wrap.className = 'space-y-3 rounded-2xl border border-border p-4';
      wrap.innerHTML =
        '<div class="flex items-start gap-2">' +
          '<input data-z="name" class="<?= e($input) ?> flex-1 py-2.5 font-semibold" placeholder="Area name (e.g. Delhi NCR)">' +
          '<button type="button" data-z-del class="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10" aria-label="Remove">×</button>' +
        '</div>' +
        '<label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" data-z="catchAll" class="accent-black"> Rest of India (everyone else)</label>' +
        '<div data-z-match class="space-y-3">' +
          '<div><label class="<?= e($label) ?>">States in this area</label><span class="mb-1.5 block text-xs text-muted">Tap to select</span><div class="flex max-h-36 flex-wrap gap-1.5 overflow-y-auto rounded-xl border border-border p-2" data-z-states></div></div>' +
          '<div><label class="<?= e($label) ?>">PIN codes starting with</label><span class="mb-1.5 block text-xs text-muted">e.g. 110, 122, 121, 201</span><input data-z="pins" class="<?= e($input) ?>" placeholder="110, 122, 121, 201"></div>' +
          '<div><label class="<?= e($label) ?>">Cities (optional)</label><input data-z="cities" class="<?= e($input) ?>" placeholder="delhi, noida, gurugram"></div>' +
        '</div>' +
        '<div class="grid gap-2" data-z-rates style="grid-template-columns:repeat(' + (2 + shipExtras.length) + ',minmax(0,1fr))">' +
          '<div><label class="<?= e($label) ?>">COD ₹</label><label class="flex items-center rounded-2xl border border-border bg-background px-3"><span class="text-muted">₹</span><input data-z="cod" inputmode="numeric" class="w-full bg-transparent px-2 py-2.5 outline-none"></label></div>' +
          '<div><label class="<?= e($label) ?>">UPI ₹</label><label class="flex items-center rounded-2xl border border-border bg-background px-3"><span class="text-muted">₹</span><input data-z="upi" inputmode="numeric" class="w-full bg-transparent px-2 py-2.5 outline-none"></label></div>' +
          shipExtras.map(function (row) {
            return '<div><label class="<?= e($label) ?>">' + row.label + ' ₹</label><label class="flex items-center rounded-2xl border border-border bg-background px-3"><span class="text-muted">₹</span><input data-z="' + row.key + '" inputmode="numeric" class="w-full bg-transparent px-2 py-2.5 outline-none"></label></div>';
          }).join('') +
        '</div>' +
        '<div><label class="<?= e($label) ?>">Free delivery above (optional)</label><span class="mb-1.5 block text-xs text-muted">Blank = use Step 2 amount</span><label class="flex items-center rounded-2xl border border-border bg-background px-3"><span class="text-muted">₹</span><input data-z="freeAbove" inputmode="numeric" class="w-full bg-transparent px-2 py-2.5 outline-none" placeholder="Same as Step 2"></label></div>';
      wrap.querySelector('[data-z="name"]').value = z.name || '';
      wrap.querySelector('[data-z="catchAll"]').checked = !!z.catchAll;
      wrap.querySelector('[data-z="pins"]').value = (z.pinPrefixes || []).join(', ');
      wrap.querySelector('[data-z="cities"]').value = (z.cities || []).join(', ');
      wrap.querySelector('[data-z="cod"]').value = z.cod || '';
      wrap.querySelector('[data-z="upi"]').value = z.upi || '';
      shipExtras.forEach(function (row) {
        var extra = wrap.querySelector('[data-z="' + row.key + '"]');
        if (extra) extra.value = z[row.key] || '';
      });
      wrap.querySelector('[data-z="freeAbove"]').value = (z.freeAbove == null || z.freeAbove === '') ? '' : z.freeAbove;
      var match = wrap.querySelector('[data-z-match]');
      match.classList.toggle('hidden', !!z.catchAll);
      var stBox = wrap.querySelector('[data-z-states]');
      states.forEach(function(pair){
        var c = pair[0], n = pair[1];
        var on = (z.states || []).indexOf(c) !== -1;
        var b = document.createElement('button');
        b.type = 'button';
        b.textContent = n;
        b.title = n + ' (' + c + ')';
        b.className = 'rounded-full border px-2.5 py-1 text-[11px] font-semibold ' + (on ? 'border-foreground bg-foreground text-background' : 'border-border text-muted');
        b.addEventListener('click', function(){
          var list = zones[idx].states || [];
          var i = list.indexOf(c);
          if (i === -1) list.push(c); else list.splice(i, 1);
          zones[idx].states = list;
          persistZones();
          renderZones();
        });
        stBox.appendChild(b);
      });
      wrap.querySelector('[data-z="catchAll"]').addEventListener('change', function(e){
        zones[idx].catchAll = !!e.target.checked;
        persistZones();
        renderZones();
      });
      wrap.querySelector('[data-z-del]').addEventListener('click', function(){
        zones.splice(idx, 1);
        persistZones();
        renderZones();
      });
      function bind(sel, fn){
        wrap.querySelector(sel).addEventListener('input', function(e){ fn(e.target.value); persistZones(); });
      }
      bind('[data-z="name"]', function(v){ zones[idx].name = v || 'Area'; });
      bind('[data-z="pins"]', function(v){
        zones[idx].pinPrefixes = String(v).split(/[,\s]+/).map(function(s){ return s.replace(/\D/g,'').slice(0,6); }).filter(function(s){ return s.length >= 2; }).slice(0,40);
      });
      bind('[data-z="cities"]', function(v){
        zones[idx].cities = String(v).split(',').map(function(s){ return s.trim().toLowerCase(); }).filter(Boolean).slice(0,40);
      });
      bind('[data-z="cod"]', function(v){ zones[idx].cod = money(String(v).replace(/[^\d.]/g,'')); });
      bind('[data-z="upi"]', function(v){ zones[idx].upi = money(String(v).replace(/[^\d.]/g,'')); });
      shipExtras.forEach(function (row) {
        bind('[data-z="' + row.key + '"]', function(v){ zones[idx][row.key] = money(String(v).replace(/[^\d.]/g,'')); });
      });
      bind('[data-z="freeAbove"]', function(v){
        var t = String(v).replace(/[^\d.]/g,'');
        zones[idx].freeAbove = t === '' ? null : money(t);
      });
      zonesList.appendChild(wrap);
    });
    persistZones();
  }
  form.querySelector('[data-zones-preset]') && form.querySelector('[data-zones-preset]').addEventListener('click', function(){
    zones = JSON.parse(JSON.stringify(delhiPreset));
    persistZones();
    renderZones();
  });
  form.querySelector('[data-zones-add]') && form.querySelector('[data-zones-add]').addEventListener('click', function(){
    var n = zones.length + 1;
    var added = { id: 'z'+n, name: 'Area '+n, sort: n*10, states: [], pinPrefixes: [], cities: [], catchAll: false, cod: num('ship_cod'), upi: num('ship_upi'), freeAbove: null };
    shipExtras.forEach(function (row) { added[row.key] = num(row.field); });
    zones.push(added);
    persistZones();
    renderZones();
  });
  form.querySelector('[name="origin_state"]') && form.querySelector('[name="origin_state"]').addEventListener('change', paintZonesPreview);

  function num(name){
    var el = form.querySelector('[name="'+name+'"]');
    return el ? Number(String(el.value||'').replace(/[^\d.]/g,'')) || 0 : 0;
  }
  function paint(){
    if (zonesToggle && zonesToggle.checked) return;
    var per = hid.value === '1';
    var bits = [
      'COD ' + (num('ship_cod') ? ('₹'+num('ship_cod')+(per?' per item':'')) : 'free'),
      'UPI ' + (num('ship_upi') ? ('₹'+num('ship_upi')+(per?' per item':'')) : 'free')
    ];
    shipExtras.forEach(function (row) {
      bits.push(row.label + ' ' + (num(row.field) ? ('₹'+num(row.field)+(per?' per item':'')) : 'free'));
    });
    var t = 'Shoppers will see: ' + bits.join(' · ');
    if (num('freeAbove')) t += ' — FREE delivery above ₹' + num('freeAbove').toLocaleString('en-IN');
    if (num('minOrder')) t += ' · minimum order ₹' + num('minOrder').toLocaleString('en-IN');
    t += '. Update your announcement bar in Storefront to match.';
    if (preview) preview.textContent = t;
  }
  form.addEventListener('input', paint);
  form.addEventListener('submit', function(){ persistZones(); });
  renderZones();
  syncZonesEnabled();
  paint();
})();
</script>
<?php endif; ?>

<?php if ($tab === 'reviews'):
  $rev = ashwa_review_settings($store);
  $whoOpts = [
      'anyone' => ['Anyone', 'Guests enter a name and email — no account needed'],
      'customers' => ['Logged-in customers', 'Must have an account; purchase not required'],
      'verified' => ['Verified buyers only', 'Only customers with a delivered order for that product'],
  ];
?>
<form method="post" class="space-y-4" data-reviews-settings>
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="reviews">
  <input type="hidden" name="who" value="<?= e($rev['who']) ?>" data-who-value>
  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="font-display text-lg font-bold">Product reviews</p>
      <p class="text-sm text-muted">Control who can leave a review on product pages. Home-page testimonials stay under Storefront → Reviews.</p>
    </div>
    <?= ashwa_ui_toggle(['name' => 'reviews_enabled', 'checked' => !empty($rev['enabled']), 'label' => 'Enable reviews', 'sub' => !empty($rev['enabled']) ? 'On — review form and list show on product pages' : 'Off — form and list are hidden from shoppers', 'attrs' => 'data-reviews-enabled']) ?>
  </div>
  <div class="<?= e($card) ?> space-y-3 p-5" data-reviews-body>
    <div>
      <p class="font-semibold">Who can review</p>
      <p class="text-xs text-muted">Enforced on the server, not only in the UI.</p>
    </div>
    <div class="space-y-2">
      <?php foreach ($whoOpts as $id => [$lab, $sub]): $on = $rev['who'] === $id; ?>
        <button type="button" data-who="<?= e($id) ?>" class="flex w-full flex-col rounded-2xl border px-4 py-3.5 text-left transition <?= $on ? 'border-foreground bg-foreground/[.04]' : 'border-border hover:border-foreground/30' ?>">
          <span class="text-[15px] font-semibold"><?= e($lab) ?></span>
          <span class="mt-0.5 text-xs text-muted"><?= e($sub) ?></span>
        </button>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="<?= e($card) ?> space-y-4 p-5" data-reviews-body>
    <?= ashwa_ui_toggle(['name' => 'auto_approve', 'checked' => !empty($rev['autoApprove']), 'label' => 'Auto-approve reviews', 'sub' => !empty($rev['autoApprove']) ? 'New reviews publish on the product page instantly' : 'Off — new reviews wait in Buyer reviews until you approve', 'attrs' => 'data-auto-approve']) ?>
    <div data-auto-high class="<?= empty($rev['autoApprove']) ? 'hidden' : '' ?>">
      <?= ashwa_ui_toggle(['name' => 'auto_approve_high', 'checked' => !empty($rev['autoApproveHighOnly']), 'label' => 'Only auto-approve 4–5 star', 'sub' => '1–3 star reviews still need your approval']) ?>
    </div>
  </div>
  <div class="<?= e($card) ?> space-y-3 p-5" data-reviews-body>
    <?= ashwa_ui_toggle(['name' => 'verified_badge', 'checked' => !empty($rev['verifiedBadge']), 'label' => 'Show “Verified buyer” badge', 'sub' => 'On reviews linked to a delivered order']) ?>
    <p class="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">Moderate submissions in <a href="<?= e(ashwa_url('seller/reviews.php')) ?>" class="font-semibold text-foreground underline underline-offset-4">Buyer reviews</a>.</p>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<script>
(function(){
  var form = document.querySelector('[data-reviews-settings]');
  if (!form) return;
  var whoHid = form.querySelector('[data-who-value]');
  var en = form.querySelector('[data-reviews-enabled]');
  var bodies = form.querySelectorAll('[data-reviews-body]');
  var auto = form.querySelector('[data-auto-approve]');
  var high = form.querySelector('[data-auto-high]');
  function syncEn(){ bodies.forEach(function(b){ b.classList.toggle('hidden', !(en && en.checked)); }); }
  function syncHigh(){ if (high) high.classList.toggle('hidden', !(auto && auto.checked)); }
  en && en.addEventListener('change', syncEn);
  auto && auto.addEventListener('change', syncHigh);
  syncEn(); syncHigh();
  form.querySelectorAll('[data-who]').forEach(function(btn){
    btn.addEventListener('click', function(){
      whoHid.value = btn.getAttribute('data-who') || 'verified';
      form.querySelectorAll('[data-who]').forEach(function(b){
        var on = b === btn;
        b.className = 'flex w-full flex-col rounded-2xl border px-4 py-3.5 text-left transition ' + (on ? 'border-foreground bg-foreground/[.04]' : 'border-border hover:border-foreground/30');
      });
    });
  });
})();
</script>
<?php endif; ?>

<?php if ($tab === 'tax'):
  $tax = $store['tax'];
  $gstClasses = ashwa_gst_classes_clean($tax['classes'] ?? []);
  $gstStatesJson = json_encode(ASHWA_GST_STATES, JSON_UNESCAPED_UNICODE);
  $clothingPreset = ashwa_gst_class_clothing_preset();
?>
<form method="post" class="space-y-4" data-tax-form>
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="tax">
  <input type="hidden" name="rate" id="tax-rate" value="<?= (int)$tax['rate'] ?>">
  <input type="hidden" name="classes_json" value="<?= e(json_encode($gstClasses, JSON_UNESCAPED_UNICODE)) ?>" data-classes-json>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="text-xs font-bold uppercase tracking-wide text-muted">Step 1</p>
      <p class="font-display text-lg font-bold">Your GST details</p>
      <p class="text-sm text-muted">Fill these two things. Ashwa handles CGST / SGST / IGST on checkout and invoices — you don’t set them separately.</p>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      <div>
        <label class="<?= e($label) ?>">GSTIN</label>
        <span class="mb-1.5 block text-xs text-muted">15 characters from your GST certificate. First 2 digits = your state.</span>
        <input name="gstin" value="<?= e($tax['gstin']) ?>" placeholder="07ABCDE1234F1Z5" data-tax-gstin class="<?= e($input) ?> uppercase" autocomplete="off">
      </div>
      <div>
        <label class="<?= e($label) ?>">Legal business name</label>
        <span class="mb-1.5 block text-xs text-muted">As on your GST certificate</span>
        <input name="legalName" value="<?= e($tax['legalName']) ?>" placeholder="<?= e($store['name']) ?>" class="<?= e($input) ?>">
      </div>
    </div>
  </div>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="text-xs font-bold uppercase tracking-wide text-muted">Step 2</p>
      <p class="font-display text-lg font-bold">Default tax rate on products</p>
      <p class="text-sm text-muted">Used when a product has no GST class and no fixed %. Prefer classes below for clothing slabs.</p>
    </div>
    <div class="grid grid-cols-6 gap-1.5" data-tax-rates>
      <?php foreach ([0, 3, 5, 12, 18, 28] as $r): ?>
        <button type="button" data-rate="<?= $r ?>" class="rounded-xl border py-2.5 text-sm font-semibold <?= (int)$tax['rate'] === $r ? 'border-foreground bg-foreground text-background' : 'border-border' ?>"><?= $r ?>%</button>
      <?php endforeach; ?>
    </div>
    <?= ashwa_ui_toggle(['name' => 'inclusive', 'checked' => !empty($tax['inclusive']), 'label' => 'Prices already include GST', 'sub' => !empty($tax['inclusive']) ? 'Recommended. Shopper total stays the same; invoice shows the tax inside.' : 'GST is added on top at checkout.', 'attrs' => 'data-tax-inclusive']) ?>
  </div>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <p class="text-xs font-bold uppercase tracking-wide text-muted">Step 3 · optional</p>
        <p class="font-display text-lg font-bold">GST classes</p>
        <p class="text-sm text-muted">Assign products to a class (e.g. Clothing). When GST slabs change, update the class once — every linked product follows. Optional: ≤₹2500 → 5%, above → 18%.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="button" class="rounded-full border border-border px-3 py-2 text-xs font-semibold" data-classes-preset>Clothing 5%/18% preset</button>
        <button type="button" class="rounded-full border border-border px-3 py-2 text-xs font-semibold" data-classes-add>+ Add class</button>
      </div>
    </div>
    <div class="space-y-3" data-classes-list></div>
  </div>

  <div class="<?= e($card) ?> space-y-4 p-5">
    <div>
      <p class="text-xs font-bold uppercase tracking-wide text-muted">Step 4 · optional</p>
      <p class="font-display text-lg font-bold">Invoice extras</p>
    </div>
    <div class="grid gap-4 sm:grid-cols-2">
      <div><label class="<?= e($label) ?>">HSN code</label><span class="mb-1.5 block text-xs text-muted">e.g. 6204 for garments</span><input name="hsn" value="<?= e($tax['hsn']) ?>" inputmode="numeric" class="<?= e($input) ?>"></div>
      <div><label class="<?= e($label) ?>">Invoice number prefix</label><input name="invoicePrefix" value="<?= e($tax['invoicePrefix']) ?>" class="<?= e($input) ?> uppercase"></div>
    </div>
  </div>

  <div class="<?= e($card) ?> space-y-3 p-5">
    <p class="font-display text-lg font-bold">What shoppers will see</p>
    <ol class="list-decimal space-y-2 pl-5 text-sm text-muted">
      <li>Customer in <span class="font-semibold text-foreground">your state</span> → invoice shows <span class="font-semibold text-foreground">CGST + SGST</span> (half the rate each).</li>
      <li>Customer in <span class="font-semibold text-foreground">another state</span> → invoice shows <span class="font-semibold text-foreground">IGST</span> (full rate).</li>
      <li>Delivery charge is taxed with the goods. State comes from the checkout address.</li>
    </ol>
    <p class="rounded-2xl bg-amber-500/10 px-4 py-3 text-sm text-amber-800 <?= trim((string)$tax['gstin']) !== '' && (int)$tax['rate'] > 0 ? 'hidden' : '' ?>" data-tax-need>
      To turn this on: enter GSTIN, pick a rate above 0%, then Save.
    </p>
    <div class="rounded-2xl border border-border p-4 text-sm <?= trim((string)$tax['gstin']) === '' || (int)$tax['rate'] === 0 ? 'hidden' : '' ?>" data-tax-example>
      <p class="text-xs font-semibold uppercase tracking-wide text-muted">Example for a ₹1,180 order</p>
      <p class="mt-2 font-semibold" data-tax-example-body></p>
    </div>
  </div>

  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<script>
(function(){
  var form = document.querySelector('[data-tax-form]');
  if (!form) return;
  var hid = document.getElementById('tax-rate');
  var gstinEl = form.querySelector('[data-tax-gstin]');
  var need = form.querySelector('[data-tax-need]');
  var box = form.querySelector('[data-tax-example]');
  var body = form.querySelector('[data-tax-example-body]');
  var states = <?= $gstStatesJson ?>;
  function stateName(code){
    for (var i = 0; i < states.length; i++) if (states[i][0] === code) return states[i][1];
    return code || '—';
  }
  function money(n){
    return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: 0, maximumFractionDigits: 2 });
  }
  function r2(n){ return Math.round(n * 100) / 100; }
  function paint(){
    var gstin = String(gstinEl && gstinEl.value || '').trim().toUpperCase();
    var rate = Number(hid.value) || 0;
    var inclusive = !!(form.querySelector('[data-tax-inclusive]') && form.querySelector('[data-tax-inclusive]').checked);
    var ready = gstin.length > 0 && rate > 0;
    if (need) need.classList.toggle('hidden', ready);
    if (box) box.classList.toggle('hidden', !ready);
    if (!ready || !body) return;
    var sellerState = gstin.slice(0, 2);
    var sample = inclusive ? 1180 : 1000;
    var value = sample;
    var taxable = inclusive ? value / (1 + rate / 100) : value;
    var gst = inclusive ? value - taxable : value * rate / 100;
    taxable = r2(taxable); gst = r2(gst);
    var cgst = r2((taxable * rate) / 200);
    var sgst = r2(gst - cgst);
    var half = rate / 2;
    body.innerHTML =
      'Your state: <strong>' + stateName(sellerState) + '</strong><br>' +
      'Same state → CGST ' + money(cgst) + ' + SGST ' + money(sgst) + '<br>' +
      'Other state → IGST ' + money(gst);
  }
  document.querySelectorAll('[data-tax-rates] button').forEach(function(btn){
    btn.addEventListener('click', function(){
      hid.value = btn.getAttribute('data-rate') || '0';
      document.querySelectorAll('[data-tax-rates] button').forEach(function(b){
        var on = b === btn;
        b.className = 'rounded-xl border py-2.5 text-sm font-semibold ' + (on ? 'border-foreground bg-foreground text-background' : 'border-border');
      });
      paint();
    });
  });
  gstinEl && gstinEl.addEventListener('input', function(){
    gstinEl.value = gstinEl.value.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 15);
    paint();
  });
  var inc = form.querySelector('[data-tax-inclusive]');
  inc && inc.addEventListener('change', paint);
  paint();

  /* GST classes editor */
  var classesJson = form.querySelector('[data-classes-json]');
  var classesList = form.querySelector('[data-classes-list]');
  var classes = [];
  try { classes = JSON.parse(classesJson && classesJson.value || '[]') || []; } catch (e) { classes = []; }
  var clothingPreset = <?= json_encode($clothingPreset, JSON_UNESCAPED_UNICODE) ?>;
  var slabs = [0, 3, 5, 12, 18, 28];
  function persistClasses(){ if (classesJson) classesJson.value = JSON.stringify(classes); }
  function describeClass(c){
    if (c.threshold != null && c.rateAbove != null) return c.rate + '% up to ₹' + Number(c.threshold).toLocaleString('en-IN') + ', then ' + c.rateAbove + '%';
    return c.rate + '%';
  }
  function renderClasses(){
    if (!classesList) return;
    classesList.innerHTML = '';
    if (!classes.length) {
      classesList.innerHTML = '<p class="rounded-2xl bg-foreground/[.03] px-4 py-3 text-sm text-muted">No classes yet — products use the store default rate above, or a fixed % in the product editor.</p>';
      persistClasses();
      return;
    }
    classes.forEach(function(c, idx){
      var wrap = document.createElement('div');
      wrap.className = 'space-y-3 rounded-2xl border border-border p-4';
      var rateBtns = slabs.map(function(r){
        return '<button type="button" data-rate="'+r+'" class="rounded-xl border py-2 text-sm font-semibold '+(Number(c.rate)===r?'border-foreground bg-foreground text-background':'border-border')+'">'+r+'%</button>';
      }).join('');
      var aboveOn = c.threshold != null && c.rateAbove != null;
      var aboveBtns = slabs.map(function(r){
        return '<button type="button" data-above="'+r+'" class="rounded-xl border py-2 text-sm font-semibold '+(Number(c.rateAbove)===r?'border-foreground bg-foreground text-background':'border-border')+'">'+r+'%</button>';
      }).join('');
      wrap.innerHTML =
        '<div class="flex items-start gap-2">' +
          '<input data-c="name" class="<?= e($input) ?> flex-1 py-2.5 font-semibold" placeholder="Class name (e.g. Clothing)">' +
          '<button type="button" data-c-del class="grid size-10 place-items-center rounded-full text-red-500 hover:bg-red-500/10" aria-label="Remove">×</button>' +
        '</div>' +
        '<div><p class="mb-1.5 text-[13px] font-semibold">Rate</p><div class="grid grid-cols-6 gap-1.5" data-c-rates>'+rateBtns+'</div></div>' +
        '<label class="flex items-center gap-2 text-sm font-semibold"><input type="checkbox" data-c="slab" class="accent-black"'+(aboveOn?' checked':'')+'> Higher rate when price is above a limit</label>' +
        '<div data-c-slab class="grid gap-3 sm:grid-cols-2'+(aboveOn?'':' hidden')+'">' +
          '<div><label class="<?= e($label) ?>">Price above (₹)</label><span class="mb-1.5 block text-xs text-muted">Unit sale price. e.g. 2500 for apparel</span>' +
            '<label class="flex items-center rounded-2xl border border-border bg-background px-3"><span class="text-muted">₹</span><input data-c="threshold" inputmode="numeric" class="w-full bg-transparent px-2 py-2.5 outline-none"></label></div>' +
          '<div><p class="mb-1.5 text-[13px] font-semibold">Rate above that price</p><div class="grid grid-cols-6 gap-1.5" data-c-above>'+aboveBtns+'</div></div>' +
        '</div>' +
        '<p class="text-xs text-muted" data-c-desc></p>';
      wrap.querySelector('[data-c="name"]').value = c.name || '';
      wrap.querySelector('[data-c="threshold"]').value = c.threshold != null ? c.threshold : '';
      wrap.querySelector('[data-c-desc]').textContent = describeClass(c);
      wrap.querySelector('[data-c="name"]').addEventListener('input', function(e){ classes[idx].name = e.target.value || 'Class'; persistClasses(); });
      wrap.querySelector('[data-c-del]').addEventListener('click', function(){ classes.splice(idx, 1); persistClasses(); renderClasses(); });
      wrap.querySelectorAll('[data-c-rates] button').forEach(function(btn){
        btn.addEventListener('click', function(){
          classes[idx].rate = Number(btn.getAttribute('data-rate')) || 0;
          persistClasses(); renderClasses();
        });
      });
      wrap.querySelector('[data-c="slab"]').addEventListener('change', function(e){
        if (e.target.checked) {
          classes[idx].threshold = classes[idx].threshold != null ? classes[idx].threshold : 2500;
          classes[idx].rateAbove = classes[idx].rateAbove != null ? classes[idx].rateAbove : 18;
        } else {
          classes[idx].threshold = null;
          classes[idx].rateAbove = null;
        }
        persistClasses(); renderClasses();
      });
      wrap.querySelector('[data-c="threshold"]').addEventListener('input', function(e){
        classes[idx].threshold = Number(String(e.target.value).replace(/[^\d.]/g,'')) || 0;
        persistClasses();
        wrap.querySelector('[data-c-desc]').textContent = describeClass(classes[idx]);
      });
      wrap.querySelectorAll('[data-c-above] button').forEach(function(btn){
        btn.addEventListener('click', function(){
          classes[idx].rateAbove = Number(btn.getAttribute('data-above')) || 0;
          persistClasses(); renderClasses();
        });
      });
      classesList.appendChild(wrap);
    });
    persistClasses();
  }
  form.querySelector('[data-classes-preset]') && form.querySelector('[data-classes-preset]').addEventListener('click', function(){
    if (classes.some(function(c){ return c.id === 'clothing'; })) return;
    classes.push(JSON.parse(JSON.stringify(clothingPreset)));
    persistClasses(); renderClasses();
  });
  form.querySelector('[data-classes-add]') && form.querySelector('[data-classes-add]').addEventListener('click', function(){
    var n = classes.length + 1;
    classes.push({ id: 'c'+n, name: 'Class '+n, rate: 5, threshold: null, rateAbove: null });
    persistClasses(); renderClasses();
  });
  form.addEventListener('submit', function(){ persistClasses(); });
  renderClasses();
})();
</script>
<?php endif; ?>

<?php if ($tab === 'pixels'): $px = $store['storefront']['pixels']; ?>
<form method="post" class="space-y-4">
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="pixels">
  <div class="<?= e($card) ?> space-y-3 p-5">
    <div><label class="<?= e($label) ?>">Meta Pixel ID</label><input name="meta" value="<?= e($px['meta'] ?? '') ?>" placeholder="15–16 digits" class="<?= e($input) ?>"></div>
    <div><label class="<?= e($label) ?>">Google Analytics (GA4)</label><input name="ga" value="<?= e($px['ga'] ?? '') ?>" placeholder="G-XXXXXXXXXX" class="<?= e($input) ?>"></div>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<?php endif; ?>

<?php if ($tab === 'google'): $g = $store['google_oauth']; ?>
<form method="post" class="space-y-4">
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="google">
  <div class="<?= e($card) ?> space-y-3 p-5">
    <p class="text-sm text-muted">Optional. Off by default — paste your own Google OAuth client credentials. No phone OTP required.</p>
    <?= ashwa_ui_toggle(['name' => 'enabled', 'checked' => !empty($g['enabled']), 'label' => 'Enable Google login', 'sub' => 'Off by default — paste your own OAuth client credentials']) ?>
    <div><label class="<?= e($label) ?>">Client ID</label><input name="client_id" value="<?= e($g['client_id'] ?? '') ?>" class="<?= e($input) ?>"></div>
    <div><label class="<?= e($label) ?>">Client secret</label><input type="password" name="client_secret" placeholder="<?= !empty($g['client_secret']) ? 'Saved (encrypted). Type to replace.' : '' ?>" autocomplete="off" class="<?= e($input) ?>"></div>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<?php endif; ?>

<?php if ($tab === 'smtp'):
  $m = $store['smtp'];
  $mailSub = ashwa_str($_GET['mail'] ?? 'connection', 20);
  if (!in_array($mailSub, ['connection', 'templates'], true)) {
      $mailSub = 'connection';
  }
  $tplKey = ashwa_str($_GET['tpl'] ?? 'welcome', 40);
  if (!in_array($tplKey, ashwa_mail_template_keys(), true)) {
      $tplKey = 'welcome';
  }
  $tplMeta = ashwa_mail_template_meta();
  $tpls = ashwa_mail_templates();
  $tpl = $tpls[$tplKey];
  $resolvedFrom = ashwa_mail_from_address($m);
  $mailErr = ashwa_mail_last_error();
?>
  <div class="mb-4 inline-flex rounded-full border border-border bg-card p-1 text-[13px] font-semibold">
    <a href="?tab=smtp&mail=connection" class="rounded-full px-4 py-2 <?= $mailSub === 'connection' ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>">Connection</a>
    <a href="?tab=smtp&mail=templates&tpl=<?= e(urlencode($tplKey)) ?>" class="rounded-full px-4 py-2 <?= $mailSub === 'templates' ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>">Templates</a>
  </div>

<?php if ($mailSub === 'connection'): ?>
<form method="post" class="space-y-4">
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="smtp">
  <?php if ($mailErr): ?>
  <div class="rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
    <p class="font-semibold">Last email failed</p>
    <p class="mt-1 opacity-90"><?= e((string)$mailErr['msg']) ?><?= !empty($mailErr['to']) ? ' · to ' . e((string)$mailErr['to']) : '' ?></p>
  </div>
  <?php endif; ?>
  <div class="<?= e($card) ?> space-y-4 overflow-hidden p-0">
    <?php
      $mailDomain = preg_replace('/^www\./', '', (string)(parse_url(ashwa_base_url(), PHP_URL_HOST) ?: 'yourdomain.com')) ?: 'yourdomain.com';
      $smtpReady = function_exists('ashwa_smtp_credentials_ready') && ashwa_smtp_credentials_ready($m);
    ?>
    <div class="bg-gradient-to-br from-[#0a0f1f] to-[#1a2440] px-5 py-5 text-white">
      <p class="text-[11px] font-bold uppercase tracking-[0.2em] text-white/50">Deliverability</p>
      <p class="mt-1 font-display text-xl font-bold tracking-tight">OTP &amp; order mail</p>
      <p class="mt-2 text-sm text-white/70">Works on any hosting. <strong class="text-white">PHP mail()</strong> is built-in; <strong class="text-white">SMTP</strong> (recommended) uses your host’s mailbox login for better Gmail delivery. <strong class="text-white">From</strong> should be a real mailbox on your domain.</p>
      <p class="mt-3 text-xs text-white/45">Resolved From right now: <span class="font-mono text-white/80"><?= e($resolvedFrom) ?></span>
        · Mode: <span class="text-white/80"><?= !empty($m['enabled']) || $smtpReady ? 'SMTP (+ PHP fallback)' : 'PHP mail()' ?></span></p>
    </div>
    <div class="space-y-3 px-5 pb-5">
      <?= ashwa_ui_toggle(['name' => 'enabled', 'checked' => !empty($m['enabled']) || $smtpReady, 'label' => 'Prefer SMTP', 'sub' => (!empty($m['enabled']) || $smtpReady) ? 'SMTP first, PHP mail() if SMTP fails' : 'PHP mail() only — add host + mailbox login below for SMTP']) ?>
      <?php if (empty($m['enabled']) && !$smtpReady): ?>
      <div class="rounded-2xl border border-amber-300/80 bg-amber-50 px-4 py-3 text-[13px] leading-relaxed text-amber-950">
        <p class="font-semibold">Using PHP mail() only</p>
        <p class="mt-1 opacity-90">Fine on some hosts; Gmail often drops it on shared hosting. Fill SMTP host + username + password below (any provider) — Ashwa will use SMTP automatically.</p>
      </div>
      <?php endif; ?>
      <div class="rounded-2xl border border-border/80 bg-foreground/[.02] p-4 text-[13px] leading-relaxed text-muted">
        <p class="font-semibold text-foreground">Quick fill (optional)</p>
        <p class="mt-1">Pick your host to prefill common SMTP settings, then enter the mailbox password.</p>
        <div class="mt-3 flex flex-wrap gap-2">
          <button type="button" class="rounded-full border border-border bg-background px-3 py-1.5 text-[12px] font-semibold text-foreground" data-smtp-preset="hostinger">Hostinger</button>
          <button type="button" class="rounded-full border border-border bg-background px-3 py-1.5 text-[12px] font-semibold text-foreground" data-smtp-preset="cpanel">cPanel / generic</button>
          <button type="button" class="rounded-full border border-border bg-background px-3 py-1.5 text-[12px] font-semibold text-foreground" data-smtp-preset="gmail">Gmail</button>
        </div>
        <ol class="mt-3 list-decimal space-y-1 pl-4">
          <li>Create a mailbox on your domain (e.g. <code class="rounded bg-foreground/5 px-1">noreply@<?= e($mailDomain) ?></code>).</li>
          <li>Enter SMTP host / port / encryption from your host’s docs.</li>
          <li>Username = full email · Password = mailbox password · From = same address.</li>
          <li>Save, then send a test email.</li>
        </ol>
      </div>
      <div class="grid gap-3 sm:grid-cols-2">
        <div><label class="<?= e($label) ?>">SMTP host</label><input name="host" data-smtp-host value="<?= e($m['host']) ?>" placeholder="mail.yourdomain.com" class="<?= e($input) ?>"></div>
        <div><label class="<?= e($label) ?>">Port</label><input name="port" data-smtp-port type="number" value="<?= e((string)$m['port']) ?>" class="<?= e($input) ?>"></div>
        <div><label class="<?= e($label) ?>">Username</label><input name="user" data-smtp-user value="<?= e($m['user']) ?>" placeholder="noreply@<?= e($mailDomain) ?>" autocomplete="username" class="<?= e($input) ?>"></div>
        <div><label class="<?= e($label) ?>">Password</label><input type="password" name="pass" placeholder="<?= $m['pass'] ? 'Saved. Type to replace.' : 'Mailbox password' ?>" autocomplete="new-password" class="<?= e($input) ?>"></div>
        <div><label class="<?= e($label) ?>">From email</label><input name="from_email" data-smtp-from type="email" value="<?= e($m['from_email']) ?>" placeholder="noreply@<?= e($mailDomain) ?>" class="<?= e($input) ?>"></div>
        <div><label class="<?= e($label) ?>">From name</label><input name="from_name" value="<?= e($m['from_name']) ?>" placeholder="<?= e($store['name'] ?? 'Store') ?>" class="<?= e($input) ?>"></div>
      </div>
      <div><label class="<?= e($label) ?>">Encryption</label>
        <select name="encryption" data-smtp-enc class="<?= e($input) ?>">
          <?php foreach (['tls' => 'TLS (587)', 'ssl' => 'SSL (465)', 'none' => 'None'] as $enc => $lab): ?>
            <option value="<?= $enc ?>" <?= ($m['encryption'] ?? '') === $enc ? 'selected' : '' ?>><?= e($lab) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save connection</button>
  </div>
</form>
<script>
(function () {
  var domain = <?= json_encode($mailDomain, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var suggest = 'noreply@' + domain;
  var presets = {
    hostinger: { host: 'smtp.hostinger.com', port: '465', enc: 'ssl' },
    cpanel: { host: 'mail.' + domain, port: '465', enc: 'ssl' },
    gmail: { host: 'smtp.gmail.com', port: '587', enc: 'tls' }
  };
  document.querySelectorAll('[data-smtp-preset]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var p = presets[btn.getAttribute('data-smtp-preset')] || presets.cpanel;
      var host = document.querySelector('[data-smtp-host]');
      var port = document.querySelector('[data-smtp-port]');
      var enc = document.querySelector('[data-smtp-enc]');
      var user = document.querySelector('[data-smtp-user]');
      var from = document.querySelector('[data-smtp-from]');
      var on = document.querySelector('input[name="enabled"]');
      if (host) host.value = p.host;
      if (port) port.value = p.port;
      if (enc) enc.value = p.enc;
      if (user && !user.value) user.value = suggest;
      if (from && !from.value) from.value = suggest;
      if (on && !on.checked) {
        on.checked = true;
        on.dispatchEvent(new Event('change', { bubbles: true }));
      }
    });
  });
})();
</script>
<form method="post" class="mt-4 space-y-3">
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="smtp_test">
  <div class="<?= e($card) ?> flex flex-col gap-3 p-5 sm:flex-row sm:items-end">
    <div class="flex-1">
      <label class="<?= e($label) ?>">Send test email to</label>
      <input name="test_to" type="email" value="<?= e((string)($store['contact']['email'] ?? '')) ?>" placeholder="you@email.com" class="<?= e($input) ?>">
    </div>
    <button type="submit" class="<?= e(ashwa_ui_btn_light()) ?> shrink-0 px-5 py-3 font-semibold">Send test email</button>
  </div>
</form>
<?php else:
  $previewVars = array_merge(ashwa_mail_store_vars(), [
    'customer_name' => 'Aisha Khan',
    'customer_first' => 'Aisha',
    'customer_email' => ' · aisha@example.com',
    'order_no' => 'A1B2C3',
    'order_total' => '₹2,499',
    'pay_method' => 'COD',
    'pay_label' => 'Paid',
    'status_label' => 'Shipped',
    'track_url' => ashwa_url('track?o=A1B2C3'),
    'otp_code' => '482913',
    'courier' => 'BlueDart',
    'awb' => 'BD123456789IN',
    'tracking_url' => 'https://example.com/track',
    'ship_block_html' => '<p style="margin:12px 0 0">Courier: <strong>BlueDart</strong><br>AWB: <strong>BD123456789IN</strong></p>',
    'downloads_html' => '',
    'extra_html' => '',
    'order_items_html' => function_exists('ashwa_mail_preview_items_html') ? ashwa_mail_preview_items_html() : '',
  ]);
  $preview = ashwa_mail_render($tplKey, $previewVars);
  if ($preview === null) {
      $preview = ['subject' => '(disabled)', 'html' => '<p style="padding:24px;color:#667">This template is turned off.</p>', 'text' => ''];
  }
?>
  <div class="grid gap-4 lg:grid-cols-[240px_1fr]">
    <div class="<?= e($card) ?> space-y-1 p-2">
      <?php foreach ($tplMeta as $k => $meta): $on = !empty($tpls[$k]['enabled']); ?>
        <a href="?tab=smtp&mail=templates&tpl=<?= e(urlencode($k)) ?>" class="flex items-start gap-3 rounded-2xl px-3 py-3 <?= $tplKey === $k ? 'bg-foreground text-background' : 'hover:bg-foreground/[.04]' ?>">
          <span class="mt-1 size-2 shrink-0 rounded-full <?= $on ? ($tplKey === $k ? 'bg-emerald-300' : 'bg-emerald-500') : ($tplKey === $k ? 'bg-white/40' : 'bg-border') ?>"></span>
          <span>
            <span class="block text-sm font-bold"><?= e($meta['label']) ?></span>
            <span class="mt-0.5 block text-[11px] leading-snug <?= $tplKey === $k ? 'text-white/65' : 'text-muted' ?>"><?= e($meta['blurb']) ?></span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>
    <div class="space-y-4">
      <form method="post" class="space-y-4" data-mail-tpl>
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="section" value="mail_templates">
        <input type="hidden" name="tpl_key" value="<?= e($tplKey) ?>">
        <div class="<?= e($card) ?> space-y-4 p-5">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <p class="font-display text-lg font-bold"><?= e($tplMeta[$tplKey]['label']) ?></p>
              <p class="text-sm text-muted"><?= e($tplMeta[$tplKey]['blurb']) ?></p>
            </div>
            <?= ashwa_ui_toggle(['name' => 'tpl_enabled', 'checked' => !empty($tpl['enabled']), 'label' => 'Send this email', 'sub' => !empty($tpl['enabled']) ? 'On' : 'Off — skipped']) ?>
          </div>
          <div>
            <label class="<?= e($label) ?>">Subject</label>
            <input name="tpl_subject" value="<?= e($tpl['subject']) ?>" class="<?= e($input) ?>" data-tpl-subject>
          </div>
          <div>
            <label class="<?= e($label) ?>">HTML body</label>
            <p class="mb-2 text-xs text-muted">Use placeholders like <code class="rounded bg-foreground/5 px-1">{{store_name}}</code>. Click a chip to insert.</p>
            <div class="mb-2 flex flex-wrap gap-1.5">
              <?php foreach ($tplMeta[$tplKey]['vars'] as $v): ?>
                <button type="button" data-insert="{{<?= e($v) ?>}}" class="rounded-full border border-border bg-background px-2.5 py-1 text-[11px] font-semibold text-muted hover:border-foreground/30 hover:text-foreground">{{<?= e($v) ?>}}</button>
              <?php endforeach; ?>
            </div>
            <textarea name="tpl_html" rows="14" class="<?= e($input) ?> font-mono text-[12px] leading-relaxed" data-tpl-html><?= e($tpl['html']) ?></textarea>
          </div>
          <div>
            <label class="<?= e($label) ?>">Plain text (optional)</label>
            <textarea name="tpl_text" rows="4" class="<?= e($input) ?> font-mono text-[12px]" data-tpl-text><?= e($tpl['text']) ?></textarea>
          </div>
        </div>
        <div class="flex flex-wrap gap-2 sticky bottom-20 z-20 sm:bottom-4">
          <button class="<?= e($btnDark) ?> flex-1 py-3.5 shadow-xl" type="submit">Save template</button>
          <button class="<?= e(ashwa_ui_btn_light()) ?> px-5 py-3.5 font-semibold" type="submit" name="reset_default" value="1" onclick="return confirm('Restore the premium default for this template?')">Reset default</button>
        </div>
      </form>
      <div class="<?= e($card) ?> overflow-hidden">
        <div class="flex items-center justify-between border-b border-border px-4 py-3">
          <div>
            <p class="text-[11px] font-bold uppercase tracking-[0.18em] text-muted">Live preview</p>
            <p class="text-sm font-semibold"><?= e($preview['subject']) ?></p>
          </div>
        </div>
        <iframe title="Email preview" class="w-full bg-[#f3f3f3]" style="height:760px;border:0" srcdoc="<?= e($preview['html']) ?>"></iframe>
      </div>
    </div>
  </div>
  <script>
  (function () {
    var form = document.querySelector('[data-mail-tpl]');
    if (!form) return;
    var ta = form.querySelector('[data-tpl-html]');
    form.querySelectorAll('[data-insert]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var v = btn.getAttribute('data-insert') || '';
        if (!ta) return;
        var start = ta.selectionStart || 0, end = ta.selectionEnd || 0;
        ta.value = ta.value.slice(0, start) + v + ta.value.slice(end);
        ta.focus();
        ta.selectionStart = ta.selectionEnd = start + v.length;
      });
    });
  })();
  </script>
<?php endif; ?>
<?php endif; ?>

<?php if ($tab === 'catalog'):
  $trashDays = function_exists('ashwa_trash_retention_days') ? ashwa_trash_retention_days() : 30;
  $trashCount = 0;
  try {
      $trashCount = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('products') . "` WHERE status='trash'")['n'] ?? 0);
  } catch (Throwable) {
  }
?>
<form method="post" class="space-y-4">
  <?= ashwa_csrf_field() ?><input type="hidden" name="section" value="catalog">
  <div class="<?= e($card) ?> space-y-4 p-5">
    <div class="flex items-start gap-3">
      <span class="grid size-11 shrink-0 place-items-center rounded-2xl bg-[#0a0f1f] text-white"><?= ashwa_icon('trash-2', 'size-5') ?></span>
      <div>
        <p class="font-display text-lg font-bold">Product Trash</p>
        <p class="text-sm text-muted">Soft-deleted products stay recoverable, then auto permanent-delete after this many days.</p>
      </div>
    </div>
    <div class="max-w-xs">
      <label class="<?= e($label) ?>">Keep in Trash (days)</label>
      <input type="number" name="trash_retention_days" min="1" max="365" value="<?= (int)$trashDays ?>" class="<?= e($input) ?>">
      <span class="mt-1.5 block text-xs text-muted">Default 30 · max 365. Currently <?= (int)$trashCount ?> product<?= $trashCount === 1 ? '' : 's' ?> in Trash.</span>
    </div>
    <a href="<?= e(ashwa_url('seller/products.php?chip=trash')) ?>" class="inline-flex items-center gap-1.5 text-sm font-semibold text-accent">Open Trash tab <?= ashwa_icon('arrow-right', 'size-4') ?></a>
  </div>
  <div class="sticky bottom-20 z-20 sm:bottom-4">
    <button class="<?= e($btnDark) ?> w-full py-3.5 shadow-xl" type="submit">Save</button>
  </div>
</form>
<?php endif; ?>

  </div>
</div>
<script src="<?= e(ashwa_asset('js/media-crop.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/image-pick.js')) ?>" defer></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Settings';
require ASHWA_ROOT . '/templates/layouts/seller.php';
