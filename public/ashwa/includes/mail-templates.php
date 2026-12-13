<?php
declare(strict_types=1);

/**
 * Editable transactional email templates (Settings → Email / SMTP → Templates).
 * Placeholders: {{var}} — scalar values are HTML-escaped; *_html vars are injected raw.
 */

/** @return list<string> */
function ashwa_mail_template_keys(): array
{
    return [
        'welcome',
        'order_placed',
        'order_status',
        'order_payment',
        'forgot_password',
        'merchant_new_order',
    ];
}

/** @return array<string,array{label:string,blurb:string,vars:list<string>}> */
function ashwa_mail_template_meta(): array
{
    return [
        'welcome' => [
            'label' => 'Welcome',
            'blurb' => 'After a shopper creates an account (register page or checkout).',
            'vars' => ['store_name', 'customer_name', 'customer_first', 'logo_html', 'shop_url', 'account_url', 'contact_url', 'home_url', 'phone', 'store_email', 'whatsapp_url', 'contact_rows_html'],
        ],
        'order_placed' => [
            'label' => 'Order placed',
            'blurb' => 'Buyer confirmation when an order is created.',
            'vars' => ['store_name', 'customer_name', 'customer_first', 'order_no', 'order_total', 'pay_method', 'track_url', 'logo_html', 'order_items_html', 'extra_html'],
        ],
        'order_status' => [
            'label' => 'Order status',
            'blurb' => 'When you (or a courier) change fulfilment status.',
            'vars' => ['store_name', 'customer_name', 'customer_first', 'order_no', 'status_label', 'track_url', 'logo_html', 'courier', 'awb', 'tracking_url', 'ship_block_html', 'order_items_html'],
        ],
        'order_payment' => [
            'label' => 'Payment update',
            'blurb' => 'When payment status changes (paid, verified, refunded…).',
            'vars' => ['store_name', 'customer_name', 'customer_first', 'order_no', 'pay_label', 'track_url', 'logo_html', 'downloads_html', 'order_items_html'],
        ],
        'forgot_password' => [
            'label' => 'Forgot password',
            'blurb' => 'OTP email when a shopper resets their password.',
            'vars' => ['store_name', 'customer_name', 'customer_first', 'otp_code', 'logo_html', 'home_url'],
        ],
        'merchant_new_order' => [
            'label' => 'New order alert',
            'blurb' => 'Seller inbox ping when a new order lands.',
            'vars' => ['store_name', 'order_no', 'order_total', 'pay_method', 'customer_name', 'phone', 'store_email', 'customer_email', 'seller_orders_url', 'order_items_html', 'logo_html'],
        ],
    ];
}

function ashwa_mail_button(string $href, string $label): string
{
    return '<a href="' . $href . '" style="display:block;background:#111111;color:#ffffff;text-align:center;padding:14px 16px;text-decoration:none;font-size:12px;font-weight:700;letter-spacing:1.5px;text-transform:uppercase;border-radius:0">' . $label . '</a>';
}

function ashwa_mail_card_break(): string
{
    return '</td></tr><tr><td style="height:10px;line-height:10px;font-size:0;background:#f3f3f3">&nbsp;</td></tr><tr><td style="background:#ffffff;padding:16px 22px 18px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#222;line-height:1.45">';
}

function ashwa_mail_kv(string $label, string $value): string
{
    return '<tr><td style="padding:11px 12px 11px 0;border-bottom:1px solid #f1f1f1;font-size:11px;letter-spacing:1.1px;text-transform:uppercase;color:#9a9a9a;font-weight:700;vertical-align:top;width:46%">' . $label . '</td><td style="padding:11px 0;border-bottom:1px solid #f1f1f1;font-size:13px;color:#222;text-align:right;vertical-align:top">' . $value . '</td></tr>';
}

function ashwa_mail_shell(string $brandHtml, string $eyebrow, string $title, string $lead, string $body): string
{
    return '<!doctype html><html><body style="margin:0;padding:0;background:#f3f3f3">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f3f3"><tr><td align="center" style="padding:22px 12px">'
        . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:560px;max-width:560px;border-radius:0">'
        . '<tr><td style="background:#ffffff;padding:24px 22px 2px;border-radius:0">'
        . $brandHtml
        . ($eyebrow !== '' ? '<p style="margin:16px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:10px;letter-spacing:1.6px;text-transform:uppercase;color:#9a9a9a;font-weight:700">' . $eyebrow . '</p>' : '')
        . '<h1 style="margin:8px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.3;font-weight:800;letter-spacing:1.2px;text-transform:uppercase;color:#111111">' . $title . '</h1>'
        . ($lead !== '' ? '<p style="margin:8px 0 0;font-family:Arial,Helvetica,sans-serif;font-size:13px;line-height:1.5;color:#8d8d8d">' . $lead . '</p>' : '')
        . '</td></tr>'
        . '<tr><td style="background:#ffffff;padding:4px 22px 20px;font-family:Arial,Helvetica,sans-serif;font-size:13px;color:#222222;line-height:1.45">' . $body . '</td></tr>'
        . '<tr><td style="height:10px;line-height:10px;font-size:0;background:#f3f3f3">&nbsp;</td></tr>'
        . '<tr><td style="background:#ffffff;padding:12px 22px;font-family:Arial,Helvetica,sans-serif;font-size:11px;color:#9a9a9a">{{store_name}}</td></tr>'
        . '</table></td></tr></table></body></html>';
}

function ashwa_mail_brand_placeholder(): string
{
    return '{{logo_html}}';
}

function ashwa_mail_template_is_legacy(string $html): bool
{
    if (str_contains($html, 'background:#0b1020') && str_contains($html, 'We received your order')) {
        return true;
    }
    if (!str_contains($html, 'border-radius:18px')) {
        return false;
    }
    foreach (['you\'re in', 'We received your order', 'Order update', 'Payment status for order', 'Use this code to set a new password', 'New order landed'] as $mark) {
        if (str_contains($html, $mark)) {
            return true;
        }
    }
    return false;
}

/** @return array{enabled:bool,subject:string,html:string,text:string} */
function ashwa_mail_template_default(string $key): array
{
    $brand = ashwa_mail_brand_placeholder();
    switch ($key) {
        case 'welcome':
            $body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:6px">'
                . ashwa_mail_kv('Track orders', 'Status updates from your account')
                . ashwa_mail_kv('Save favourites', 'Wishlist styles and return later')
                . ashwa_mail_kv('Quicker checkout', 'Details stay saved for next time')
                . '</table>'
                . '{{contact_rows_html}}'
                . ashwa_mail_card_break()
                . ashwa_mail_button('{{shop_url}}', 'Start shopping')
                . '<p style="margin:12px 0 0;text-align:center"><a href="{{account_url}}" style="font-size:12px;font-weight:700;color:#111;text-decoration:none">My account</a> · <a href="{{contact_url}}" style="font-size:12px;font-weight:700;color:#111;text-decoration:none">Contact us</a></p>';
            return [
                'enabled' => true,
                'subject' => 'Welcome to {{store_name}}',
                'html' => ashwa_mail_shell($brand, 'Welcome', 'You\'re in, {{customer_first}}', 'Your account at {{store_name}} is ready.', $body),
                'text' => "Hi {{customer_first}},\n\nWelcome to {{store_name}}! Your account is ready.\nShop: {{shop_url}}\nAccount: {{account_url}}\nContact: {{contact_url}}\n",
            ];
        case 'order_placed':
            $body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">'
                . ashwa_mail_kv('Order total', '{{order_total}}')
                . ashwa_mail_kv('Order reference', '{{order_no}}')
                . ashwa_mail_kv('Payment', '{{pay_method}}')
                . ashwa_mail_kv('Order status', 'Received')
                . '</table>'
                . ashwa_mail_card_break()
                . '{{order_items_html}}'
                . '{{extra_html}}'
                . ashwa_mail_card_break()
                . ashwa_mail_button('{{track_url}}', 'Track order');
            return [
                'enabled' => true,
                'subject' => 'Order #{{order_no}} received · {{store_name}}',
                'html' => ashwa_mail_shell($brand, '', 'Thank you for your order', 'Hi {{customer_first}}, we have your order and will keep you updated.', $body),
                'text' => "Hi {{customer_first}},\n\nWe received order #{{order_no}} for {{order_total}} ({{pay_method}}).\nTrack: {{track_url}}\n",
            ];
        case 'order_status':
            $body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">'
                . ashwa_mail_kv('Order reference', '{{order_no}}')
                . ashwa_mail_kv('Order status', '{{status_label}}')
                . '</table>'
                . '{{ship_block_html}}'
                . ashwa_mail_card_break()
                . '{{order_items_html}}'
                . ashwa_mail_card_break()
                . ashwa_mail_button('{{track_url}}', 'View order');
            return [
                'enabled' => true,
                'subject' => 'Order #{{order_no}} · {{status_label}}',
                'html' => ashwa_mail_shell($brand, 'Order update', '{{status_label}}', 'Hi {{customer_first}}, your order has a new status.', $body),
                'text' => "Hi {{customer_first}},\n\nOrder #{{order_no}} is now {{status_label}}.\nTrack: {{track_url}}\n",
            ];
        case 'order_payment':
            $body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">'
                . ashwa_mail_kv('Order reference', '{{order_no}}')
                . ashwa_mail_kv('Payment', '{{pay_label}}')
                . '</table>'
                . '{{downloads_html}}'
                . ashwa_mail_card_break()
                . '{{order_items_html}}'
                . ashwa_mail_card_break()
                . ashwa_mail_button('{{track_url}}', 'View order');
            return [
                'enabled' => true,
                'subject' => 'Order #{{order_no}} · {{pay_label}}',
                'html' => ashwa_mail_shell($brand, 'Payment', '{{pay_label}}', 'Hi {{customer_first}}, payment for your order was updated.', $body),
                'text' => "Hi {{customer_first}},\n\nPayment for order #{{order_no}} is now {{pay_label}}.\nTrack: {{track_url}}\n",
            ];
        case 'forgot_password':
            $body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">'
                . ashwa_mail_kv('Account', '{{customer_first}}')
                . ashwa_mail_kv('Valid for', '10 minutes')
                . '</table>'
                . '<p style="margin:14px 0 0;padding:14px 10px;border:1px solid #ececec;background:#fafafa;font-size:26px;font-weight:800;letter-spacing:8px;color:#111;text-align:center;border-radius:0">{{otp_code}}</p>'
                . '<p style="margin:10px 0 0;color:#8d8d8d;font-size:12px">If you did not ask for this, ignore this email.</p>';
            return [
                'enabled' => true,
                'subject' => '{{otp_code}} is your {{store_name}} password reset code',
                'html' => ashwa_mail_shell($brand, 'Security', 'Reset your password', 'Hi {{customer_first}}, use this code to set a new password.', $body),
                'text' => "Hi {{customer_first}},\n\nYour password reset code is {{otp_code}}. It is valid for 10 minutes.\n",
            ];
        case 'merchant_new_order':
            $body = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin-top:8px">'
                . ashwa_mail_kv('Order total', '{{order_total}}')
                . ashwa_mail_kv('Order reference', '{{order_no}}')
                . ashwa_mail_kv('Payment', '{{pay_method}}')
                . ashwa_mail_kv('Customer', '{{customer_name}}')
                . ashwa_mail_kv('Phone', '{{phone}}')
                . '</table>'
                . ashwa_mail_card_break()
                . '{{order_items_html}}'
                . ashwa_mail_card_break()
                . ashwa_mail_button('{{seller_orders_url}}', 'Open orders');
            return [
                'enabled' => true,
                'subject' => 'New order {{order_no}} · {{store_name}}',
                'html' => ashwa_mail_shell($brand, 'Seller alert', 'New order landed', '{{customer_name}} placed an order.', $body),
                'text' => "New order #{{order_no}} for {{order_total}} via {{pay_method}}.\n{{customer_name}} · {{phone}}\n{{seller_orders_url}}\n",
            ];
        default:
            return ['enabled' => true, 'subject' => '{{store_name}}', 'html' => '<p>{{store_name}}</p>', 'text' => '{{store_name}}'];
    }
}

/** @return array<string,array{enabled:bool,subject:string,html:string,text:string}> */
function ashwa_mail_templates_defaults(): array
{
    $out = [];
    foreach (ashwa_mail_template_keys() as $k) {
        $out[$k] = ashwa_mail_template_default($k);
    }
    return $out;
}

/**
 * @param mixed $raw
 * @return array{enabled:bool,subject:string,html:string,text:string}
 */
function ashwa_mail_template_clean_one(string $key, mixed $raw): array
{
    $d = ashwa_mail_template_default($key);
    if (!is_array($raw)) {
        return $d;
    }
    $subject = trim((string)($raw['subject'] ?? ''));
    $html = (string)($raw['html'] ?? '');
    $text = (string)($raw['text'] ?? '');
    if ($subject === '') {
        $subject = $d['subject'];
    }
    if (trim(strip_tags($html)) === '' && trim($html) === '') {
        $html = $d['html'];
    }
    if (ashwa_mail_template_is_legacy($html)) {
        $html = $d['html'];
        if ($text === '' || str_contains($text, 'We received order') || str_contains($html, 'border-radius')) {
            $text = $d['text'];
        }
        if (in_array($subject, ['Welcome to {{store_name}} 👋', $d['subject']], true) || $subject === $d['subject']) {
            $subject = $d['subject'];
        }
    }
    if (strlen($subject) > 200) {
        $subject = substr($subject, 0, 200);
    }
    // Cap stored HTML to keep options table sane.
    if (strlen($html) > 80000) {
        $html = substr($html, 0, 80000);
    }
    if (strlen($text) > 20000) {
        $text = substr($text, 0, 20000);
    }
    return [
        'enabled' => array_key_exists('enabled', $raw) ? !empty($raw['enabled']) : true,
        'subject' => $subject,
        'html' => $html !== '' ? $html : $d['html'],
        'text' => $text,
    ];
}

/** @return array<string,array{enabled:bool,subject:string,html:string,text:string}> */
function ashwa_mail_templates(): array
{
    $saved = (array)ashwa_option('mail_templates', []);
    $out = [];
    foreach (ashwa_mail_template_keys() as $k) {
        $out[$k] = ashwa_mail_template_clean_one($k, $saved[$k] ?? null);
    }
    return $out;
}

/** @return array{enabled:bool,subject:string,html:string,text:string} */
function ashwa_mail_template(string $key): array
{
    if (!in_array($key, ashwa_mail_template_keys(), true)) {
        return ashwa_mail_template_default('welcome');
    }
    return ashwa_mail_templates()[$key];
}

/**
 * @param array<string,string> $vars
 * @return array{subject:string,html:string,text:string}|null null when disabled
 */
function ashwa_mail_render(string $key, array $vars): ?array
{
    $tpl = ashwa_mail_template($key);
    if (empty($tpl['enabled'])) {
        return null;
    }
    $esc = static function (string $s): string {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    };
    $apply = static function (string $tpl, array $vars, bool $asHtml) use ($esc): string {
        return (string)preg_replace_callback('/\{\{\s*([a-z0-9_]+)\s*\}\}/i', static function ($m) use ($vars, $asHtml, $esc) {
            $name = strtolower($m[1]);
            if (!array_key_exists($name, $vars)) {
                return '';
            }
            $val = (string)$vars[$name];
            if (!$asHtml) {
                return $val;
            }
            // Raw HTML fragments (logo, blocks) — already built with e().
            if (str_ends_with($name, '_html')) {
                return $val;
            }
            return $esc($val);
        }, $tpl);
    };
    // Ensure store_name always present.
    if (!isset($vars['store_name'])) {
        $store = function_exists('ashwa_store_settings') ? ashwa_store_settings() : [];
        $vars['store_name'] = (string)($store['name'] ?? ashwa_option('store_name', 'Store'));
    }
    return [
        'subject' => $apply($tpl['subject'], $vars, false),
        'html' => $apply($tpl['html'], $vars, true),
        'text' => $apply($tpl['text'] !== '' ? $tpl['text'] : strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $tpl['html'])), $vars, false),
    ];
}

/** Shared brand + contact helpers for template vars. */
function ashwa_mail_brand_html(): string
{
    $store = function_exists('ashwa_store_settings') ? ashwa_store_settings() : [];
    $storeName = trim((string)($store['name'] ?? ashwa_option('store_name', 'Store'))) ?: 'Store';
    $logoRel = '';
    if (function_exists('ashwa_media_url')) {
        $logoRel = (string)(ashwa_media_url($store['logo'] ?? null) ?: ashwa_media_url($store['storefront']['favicon'] ?? null) ?: '');
    }
    $logo = $logoRel;
    if ($logo !== '' && function_exists('ashwa_welcome_abs_url')) {
        $logo = (string)(ashwa_welcome_abs_url($logoRel) ?? $logoRel);
    } elseif ($logo !== '' && !str_starts_with($logo, 'http')) {
        $logo = rtrim(ashwa_base_url(), '/') . (str_starts_with($logo, '/') ? $logo : '/' . $logo);
    }
    if ($logo !== '') {
        return '<img src="' . e($logo) . '" alt="' . e($storeName) . '" width="120" height="36" style="display:block;max-width:120px;max-height:36px;width:auto;height:auto;object-fit:contain;border:0;border-radius:0">';
    }
    return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:13px;font-weight:800;letter-spacing:1.6px;text-transform:uppercase;color:#111111">' . e($storeName) . '</div>';
}

/** @return array<string,string> */
function ashwa_mail_store_vars(): array
{
    $store = function_exists('ashwa_store_settings') ? ashwa_store_settings() : [];
    $storeName = trim((string)($store['name'] ?? ashwa_option('store_name', 'Store'))) ?: 'Store';
    $phone = trim((string)($store['contact']['phone'] ?? ''));
    $email = trim((string)($store['contact']['email'] ?? ''));
    $wa = preg_replace('/\D/', '', (string)(($store['storefront']['wa']['number'] ?? '') ?: ($store['contact']['whatsapp'] ?? ''))) ?: '';
    $waUrl = $wa !== '' ? ('https://wa.me/' . $wa) : '';
    $rows = '';
    if ($phone !== '' || $email !== '' || $waUrl !== '') {
        $rows = '<div style="margin-top:14px;padding-top:10px;border-top:1px solid #eceef4"><p style="margin:0 0 6px;font-size:10px;letter-spacing:1.6px;text-transform:uppercase;color:#889;font-weight:700">Need help?</p><table role="presentation" style="width:100%;border-collapse:collapse">';
        if ($phone !== '') {
            $rows .= '<tr><td style="padding:6px 0;color:#888;font-size:13px;width:72px">Phone</td><td style="padding:6px 0;font-size:14px"><a href="tel:' . e(preg_replace('/\s+/', '', $phone) ?? $phone) . '" style="color:#0a0f1f;text-decoration:none;font-weight:600">' . e($phone) . '</a></td></tr>';
        }
        if ($email !== '') {
            $rows .= '<tr><td style="padding:6px 0;color:#888;font-size:13px">Email</td><td style="padding:6px 0;font-size:14px"><a href="mailto:' . e($email) . '" style="color:#0a0f1f;text-decoration:none;font-weight:600">' . e($email) . '</a></td></tr>';
        }
        if ($waUrl !== '') {
            $rows .= '<tr><td style="padding:6px 0;color:#888;font-size:13px">WhatsApp</td><td style="padding:6px 0;font-size:14px"><a href="' . e($waUrl) . '" style="color:#0a0f1f;text-decoration:none;font-weight:600">Chat with us</a></td></tr>';
        }
        $rows .= '</table></div>';
    }
    return [
        'store_name' => $storeName,
        'logo_html' => ashwa_mail_brand_html(),
        'home_url' => ashwa_url(),
        'shop_url' => ashwa_url('shop'),
        'account_url' => ashwa_url('account'),
        'contact_url' => ashwa_url('contact'),
        'phone' => $phone,
        'store_email' => $email,
        'whatsapp_url' => $waUrl,
        'contact_rows_html' => $rows,
        'seller_orders_url' => ashwa_url('seller/orders.php'),
    ];
}

/**
 * @param array{name?:string,email?:string} $user
 * @return array<string,string>
 */
function ashwa_mail_customer_vars(array $user): array
{
    $name = trim((string)($user['name'] ?? ''));
    $first = $name !== '' ? (explode(' ', $name)[0] ?: $name) : 'there';
    return [
        'customer_name' => $name !== '' ? $name : 'there',
        'customer_first' => $first,
        'customer_email' => trim((string)($user['email'] ?? '')),
    ];
}
