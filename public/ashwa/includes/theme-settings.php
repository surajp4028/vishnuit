<?php
declare(strict_types=1);

/**
 * Theme settings declared by the theme itself, like Shopify's settings_schema.json.
 *
 * theme.json:
 *   "settings": [
 *     { "id": "cards", "label": "Product cards", "description": "…",
 *       "settings": [
 *         { "id": "card_ratio", "type": "select", "label": "Image shape", "default": "3/4",
 *           "options": [ { "value": "3/4", "label": "Portrait" }, … ],
 *           "css_var": "--roar-card-ratio" },
 *         { "id": "card_radius", "type": "range", "min": 0, "max": 28, "step": 2, "unit": "px", "default": 16,
 *           "css_var": "--roar-card-radius" },
 *         { "id": "card_hover", "type": "checkbox", "default": true, "body_attr": true }
 *       ] } ]
 *
 * Types: checkbox, select, radio, range, color, text, textarea.
 * Values live in the theme_mods_<slug> option, so every theme keeps its own.
 * "css_var"   → printed in :root by core on every storefront page (ashwa_enqueue_scripts).
 * "body_attr" → data-theme-<id>="value" on <body> when the theme echoes ashwa_theme_body_attrs().
 * Both are applied live in Appearance → Customize before saving.
 */

const ASHWA_THEME_SETTING_TYPES = ['checkbox', 'select', 'radio', 'range', 'color', 'text', 'textarea'];

/** @return list<array{id:string,label:string,description:string,settings:list<array<string,mixed>>}> */
function ashwa_theme_settings_schema(?string $slug = null): array
{
    static $cache = [];
    $slug = $slug ?? ashwa_active_theme();
    if (isset($cache[$slug])) {
        return $cache[$slug];
    }
    $meta = ashwa_theme_metadata($slug);
    $groups = [];
    $seen = [];
    foreach ((array)($meta['settings'] ?? []) as $g) {
        if (!is_array($g) || !preg_match('/^[a-z][a-z0-9_]{0,40}$/D', (string)($g['id'] ?? ''))) {
            continue;
        }
        $fields = [];
        foreach ((array)($g['settings'] ?? []) as $f) {
            $field = is_array($f) ? ashwa_theme_setting_field($f) : null;
            if ($field === null || isset($seen[$field['id']])) {
                continue;
            }
            $seen[$field['id']] = true;
            $fields[] = $field;
        }
        if ($fields) {
            $groups[] = [
                'id' => (string)$g['id'],
                'label' => ashwa_str((string)($g['label'] ?? $g['id']), 60),
                'description' => ashwa_str((string)($g['description'] ?? ''), 240),
                'settings' => $fields,
            ];
        }
    }
    return $cache[$slug] = $groups;
}

/** Normalised field definition, or null when the theme.json entry is unusable. */
function ashwa_theme_setting_field(array $f): ?array
{
    $id = (string)($f['id'] ?? '');
    $type = (string)($f['type'] ?? '');
    if (!preg_match('/^[a-z][a-z0-9_]{0,40}$/D', $id) || !in_array($type, ASHWA_THEME_SETTING_TYPES, true)) {
        return null;
    }
    $field = [
        'id' => $id,
        'type' => $type,
        'label' => ashwa_str((string)($f['label'] ?? $id), 80),
        'info' => ashwa_str((string)($f['info'] ?? ''), 240),
        'css_var' => preg_match('/^--[a-z0-9-]{1,48}$/D', (string)($f['css_var'] ?? '')) ? (string)$f['css_var'] : '',
        'body_attr' => !empty($f['body_attr']),
    ];
    if ($type === 'select' || $type === 'radio') {
        $opts = [];
        foreach ((array)($f['options'] ?? []) as $o) {
            $value = is_array($o) ? (string)($o['value'] ?? '') : (string)$o;
            if ($value === '' || strlen($value) > 40 || !preg_match('#^[A-Za-z0-9_./ -]+$#D', $value)) {
                continue;
            }
            $opts[] = ['value' => $value, 'label' => ashwa_str(is_array($o) ? (string)($o['label'] ?? $value) : $value, 60)];
        }
        if (!$opts) {
            return null;
        }
        $field['options'] = $opts;
        $values = array_column($opts, 'value');
        $default = (string)($f['default'] ?? $values[0]);
        $field['default'] = in_array($default, $values, true) ? $default : $values[0];
    } elseif ($type === 'range') {
        $min = (float)($f['min'] ?? 0);
        $max = (float)($f['max'] ?? 100);
        if ($max <= $min) {
            return null;
        }
        $field['min'] = $min;
        $field['max'] = $max;
        $field['step'] = max(0.01, (float)($f['step'] ?? 1));
        $field['unit'] = preg_match('/^(px|rem|em|%|ms|s|)$/D', (string)($f['unit'] ?? '')) ? (string)($f['unit'] ?? '') : '';
        $field['default'] = min($max, max($min, (float)($f['default'] ?? $min)));
    } elseif ($type === 'checkbox') {
        $field['default'] = !empty($f['default']);
    } elseif ($type === 'color') {
        $field['default'] = ashwa_theme_setting_hex((string)($f['default'] ?? '#000000')) ?? '#000000';
    } else {
        $field['max_length'] = $type === 'textarea' ? 2000 : 200;
        $field['default'] = ashwa_str((string)($f['default'] ?? ''), $field['max_length']);
        $field['css_var'] = ''; // free text never goes into CSS
        $field['body_attr'] = false;
    }
    return $field;
}

function ashwa_theme_setting_hex(string $v): ?string
{
    $v = trim($v);
    return preg_match('/^#[0-9a-fA-F]{6}$/D', $v) ? strtolower($v) : null;
}

/** One submitted value made safe for its field; the default when it is not valid. */
function ashwa_theme_setting_clean(array $field, mixed $raw): mixed
{
    switch ($field['type']) {
        case 'checkbox':
            return in_array($raw, [true, 1, '1', 'on', 'true'], true);
        case 'select':
        case 'radio':
            $v = is_scalar($raw) ? (string)$raw : '';
            return in_array($v, array_column($field['options'], 'value'), true) ? $v : $field['default'];
        case 'range':
            if (!is_numeric($raw)) {
                return $field['default'];
            }
            $v = min($field['max'], max($field['min'], (float)$raw));
            return floor($v) == $v ? (int)$v : round($v, 2);
        case 'color':
            return ashwa_theme_setting_hex(is_scalar($raw) ? (string)$raw : '') ?? $field['default'];
        default:
            return ashwa_str(is_scalar($raw) ? (string)$raw : '', (int)$field['max_length']);
    }
}

/** Every setting of a theme: saved value when valid, else the theme's default. @return array<string,mixed> */
function ashwa_theme_settings(?string $slug = null): array
{
    $slug = $slug ?? ashwa_active_theme();
    $saved = (array)(ashwa_theme_mods($slug)['settings'] ?? []);
    $out = [];
    foreach (ashwa_theme_settings_schema($slug) as $group) {
        foreach ($group['settings'] as $field) {
            $out[$field['id']] = array_key_exists($field['id'], $saved)
                ? ashwa_theme_setting_clean($field, $saved[$field['id']])
                : $field['default'];
        }
    }
    return $out;
}

/** Value of one setting of the active theme (templates call this). */
function ashwa_theme_setting(string $id, mixed $default = null): mixed
{
    $all = ashwa_theme_settings();
    return array_key_exists($id, $all) ? $all[$id] : $default;
}

/** @param array<string,mixed> $input raw POST values @return array<string,mixed> what was stored */
function ashwa_theme_settings_save(string $slug, array $input): array
{
    $clean = [];
    foreach (ashwa_theme_settings_schema($slug) as $group) {
        foreach ($group['settings'] as $field) {
            // Unticked checkboxes are absent from a form post: that means false, not "keep".
            $raw = $input[$field['id']] ?? ($field['type'] === 'checkbox' ? false : $field['default']);
            $clean[$field['id']] = ashwa_theme_setting_clean($field, $raw);
        }
    }
    $mods = ashwa_theme_mods($slug);
    $mods['settings'] = $clean;
    ashwa_theme_mods_save($slug, $mods);
    return $clean;
}

function ashwa_theme_settings_reset(string $slug): void
{
    $mods = ashwa_theme_mods($slug);
    unset($mods['settings']);
    ashwa_theme_mods_save($slug, $mods);
}

/** CSS value for a css_var setting. */
function ashwa_theme_setting_css_value(array $field, mixed $value): string
{
    return match ($field['type']) {
        'checkbox' => $value ? '1' : '0',
        'range' => $value . $field['unit'],
        default => (string)$value,
    };
}

/** ":root{--x:…}" for every css_var setting of the active theme. Values are already validated. */
function ashwa_theme_settings_css(?array $values = null, ?string $slug = null): string
{
    $slug = $slug ?? ashwa_active_theme();
    $values = $values ?? ashwa_theme_settings($slug);
    $decl = '';
    foreach (ashwa_theme_settings_schema($slug) as $group) {
        foreach ($group['settings'] as $field) {
            if ($field['css_var'] !== '' && array_key_exists($field['id'], $values)) {
                $decl .= $field['css_var'] . ':' . ashwa_theme_setting_css_value($field, $values[$field['id']]) . ';';
            }
        }
    }
    return $decl === '' ? '' : ':root{' . $decl . '}';
}

/** data-theme-<id>="…" attributes for <body>. Themes echo this inside their <body> tag. */
function ashwa_theme_body_attrs(?array $values = null, ?string $slug = null): string
{
    $slug = $slug ?? ashwa_active_theme();
    $values = $values ?? ashwa_theme_settings($slug);
    $out = '';
    foreach (ashwa_theme_settings_schema($slug) as $group) {
        foreach ($group['settings'] as $field) {
            if ($field['body_attr'] && array_key_exists($field['id'], $values)) {
                $v = $field['type'] === 'checkbox' ? ($values[$field['id']] ? '1' : '0') : (string)$values[$field['id']];
                $out .= ' data-theme-' . str_replace('_', '-', $field['id']) . '="' . e($v) . '"';
            }
        }
    }
    return $out;
}

/** Hooked on ashwa_enqueue_scripts by ashwa_theme_boot(). */
function ashwa_theme_settings_print_css(): void
{
    $css = ashwa_theme_settings_css();
    if ($css !== '') {
        echo '<style id="ashwa-theme-settings">' . $css . "</style>\n";
    }
}
