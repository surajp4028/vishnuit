<?php
declare(strict_types=1);

function &ashwa_option_cache(): array
{
    static $cache = [];
    return $cache;
}

function ashwa_option(string $name, mixed $default = null): mixed
{
    $cache = &ashwa_option_cache();
    if (array_key_exists($name, $cache)) {
        return $cache[$name];
    }
    $t = ashwa_table('options');
    $row = ashwa_fetch("SELECT option_value FROM `{$t}` WHERE option_name = ? LIMIT 1", [$name]);
    if (!$row) {
        return $default;
    }
    $val = json_decode($row['option_value'], true);
    if (json_last_error() === JSON_ERROR_NONE) {
        $cache[$name] = $val;
        return $val;
    }
    $cache[$name] = $row['option_value'];
    return $row['option_value'];
}

function ashwa_option_set(string $name, mixed $value, bool $autoload = true): void
{
    $t = ashwa_table('options');
    $encoded = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE);
    if (!is_string($encoded)) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE) ?: 'null';
    }
    // Always store JSON for arrays/objects; for scalars wrap if not already JSON string intent
    if (!is_string($value) || (is_string($value) && (str_starts_with(ltrim($value), '{') || str_starts_with(ltrim($value), '[')))) {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE) ?: 'null';
    } else {
        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE) ?: '""';
    }
    $existing = ashwa_fetch("SELECT option_id FROM `{$t}` WHERE option_name = ?", [$name]);
    if ($existing) {
        ashwa_exec("UPDATE `{$t}` SET option_value = ?, autoload = ? WHERE option_name = ?", [$encoded, $autoload ? 1 : 0, $name]);
    } else {
        ashwa_exec("INSERT INTO `{$t}` (option_name, option_value, autoload) VALUES (?, ?, ?)", [$name, $encoded, $autoload ? 1 : 0]);
    }
    $cache = &ashwa_option_cache();
    $cache[$name] = is_string($value) && !(str_starts_with(ltrim($value), '{') || str_starts_with(ltrim($value), '['))
        ? json_decode($encoded, true)
        : $value;
    // Scalars are json-encoded with quotes; decode so cache matches ashwa_option() reads
    if (is_string($value) && !str_starts_with(ltrim($value), '{') && !str_starts_with(ltrim($value), '[')) {
        $cache[$name] = json_decode($encoded, true);
    }
}

function ashwa_option_delete(string $name): void
{
    ashwa_exec('DELETE FROM `' . ashwa_table('options') . '` WHERE option_name = ?', [$name]);
    $cache = &ashwa_option_cache();
    unset($cache[$name]);
}

function ashwa_store_settings(): array
{
    return [
        'name' => (string)ashwa_option('store_name', 'My Store'),
        'tagline' => (string)ashwa_option('store_tagline', ''),
        'about' => (string)ashwa_option('store_about', ''),
        'logo' => ashwa_option('store_logo', null),
        'banner' => ashwa_option('store_banner', null),
        /** Common size-chart image path (uploads). Products may override. */
        'size_chart' => ashwa_option('store_size_chart', null),
        'handle' => (string)ashwa_option('store_handle', 'store'),
        'contact' => array_merge(ashwa_defaults_contact(), (array)ashwa_option('store_contact', [])),
        'payments' => array_replace_recursive(ashwa_defaults_payments(), (array)ashwa_option('store_payments', [])),
        'tax' => (static function (): array {
            $t = array_merge(ashwa_defaults_tax(), (array)ashwa_option('store_tax', []));
            if (!function_exists('ashwa_gst_classes_clean')) {
                require_once ASHWA_ROOT . '/includes/gst-tax.php';
            }
            $t['classes'] = ashwa_gst_classes_clean($t['classes'] ?? []);
            return $t;
        })(),
        'pages' => array_replace_recursive(ashwa_defaults_pages(), (array)ashwa_option('store_pages', [])),
        'testimonials' => array_replace_recursive(['on' => false, 'items' => []], (array)ashwa_option('store_testimonials', [])),
        'storefront' => array_replace_recursive(ashwa_defaults_storefront(), (array)ashwa_option('store_storefront', [])),
        'google_oauth' => array_merge(ashwa_defaults_google_oauth(), (array)ashwa_option('google_oauth', [])),
        'smtp' => array_merge(ashwa_defaults_smtp(), (array)ashwa_option('smtp', [])),
    ];
}
