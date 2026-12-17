<?php
declare(strict_types=1);

/** Storefront promotional popups stored on store_storefront.popups. */

function ashwa_popup_positions(): array
{
    return ['tl', 'tc', 'tr', 'ml', 'mc', 'mr', 'bl', 'bc', 'br'];
}

function ashwa_popup_hex(string $v, string $fallback): string
{
    $v = trim($v);
    return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : $fallback;
}

function ashwa_popup_link(string $link): string
{
    $link = trim($link);
    if ($link === '') {
        return '';
    }
    if (str_starts_with($link, '/') && !str_starts_with($link, '//') && !str_contains($link, '\\')) {
        return ashwa_str($link, 300);
    }
    if (preg_match('#^https?://[^\s]+$#i', $link)) {
        return ashwa_str($link, 300);
    }
    return '';
}

function ashwa_popup_image(string $key): string
{
    $key = ashwa_str($key, 400);
    if ($key === '' || str_contains($key, '..') || str_contains($key, "\0")) {
        return '';
    }
    return $key;
}

/** @return list<string> */
function ashwa_popup_choices(mixed $raw): array
{
    if (is_string($raw)) {
        $raw = preg_split('/\s*,\s*/', $raw) ?: [];
    }
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $c) {
        $c = ashwa_str((string)$c, 24);
        if ($c === '') {
            continue;
        }
        $out[] = $c;
        if (count($out) >= 4) {
            break;
        }
    }
    return $out;
}

/** Ready-made newsletter popup shown when the seller has not saved any yet. */
function ashwa_default_popup(): array
{
    return [
        'id' => 'default-newsletter',
        'name' => 'Newsletter',
        'status' => 'draft',
        'template' => 'newsletter',
        'layout' => 'split',
        'image' => '',
        'eyebrow' => 'Members only',
        'title' => 'Get 10% off your first order',
        'body' => 'Join the list for new arrivals, early access, and a welcome code.',
        'cta' => 'Subscribe',
        'link' => '',
        'bg' => '#ffffff',
        'color' => '#1a1a1a',
        'accent' => '#111111',
        'position' => 'mc',
        'delay' => 1,
        'autoClose' => 0,
        'closeButton' => true,
        'animation' => 'fade',
        'corners' => 'soft',
        'shadow' => 'strong',
        'trigger' => 'load',
        'scrollPercent' => 40,
        'frequency' => 'once',
        'frequencyCount' => 3,
        'pages' => 'all',
        'collectEmail' => true,
        'emailPlaceholder' => 'Email address',
        'choices' => ['Women', 'Men', 'Everyone'],
        'choiceLabel' => "I'm shopping for",
        'successText' => "You're on the list. Watch your inbox for the welcome code.",
        'dismissText' => 'No thanks',
    ];
}

/** @return list<array<string, mixed>> */
function ashwa_sanitize_popups(mixed $raw): array
{
    $out = [];
    if (!is_array($raw)) {
        return $out;
    }
    $positions = ashwa_popup_positions();
    foreach ($raw as $i => $p) {
        if (!is_array($p)) {
            continue;
        }
        $status = (($p['status'] ?? '') === 'published') ? 'published' : 'draft';
        $pos = (string)($p['position'] ?? 'mc');
        if (!in_array($pos, $positions, true)) {
            $pos = 'mc';
        }
        $anim = (string)($p['animation'] ?? 'fade');
        if (!in_array($anim, ['fade', 'slide', 'zoom', 'none'], true)) {
            $anim = 'fade';
        }
        $corners = (string)($p['corners'] ?? 'soft');
        if (!in_array($corners, ['sharp', 'soft', 'round'], true)) {
            $corners = 'soft';
        }
        $shadow = (string)($p['shadow'] ?? 'soft');
        if (!in_array($shadow, ['none', 'soft', 'strong'], true)) {
            $shadow = 'soft';
        }
        $trigger = (string)($p['trigger'] ?? 'load');
        if (!in_array($trigger, ['load', 'scroll', 'delay'], true)) {
            $trigger = 'load';
        }
        $freq = (string)($p['frequency'] ?? 'once');
        if (!in_array($freq, ['once', 'times', 'always'], true)) {
            $freq = 'once';
        }
        $pages = (($p['pages'] ?? 'all') === 'home') ? 'home' : 'all';
        $layout = (string)($p['layout'] ?? '');
        if (!in_array($layout, ['split', 'stack', 'bar'], true)) {
            $layout = array_key_exists('layout', $p) ? 'split' : 'stack';
        }
        $template = ashwa_str((string)($p['template'] ?? ''), 40);
        $out[] = [
            'id' => ashwa_str((string)($p['id'] ?? ('p' . $i)), 40) ?: ('p' . $i),
            'name' => ashwa_str((string)($p['name'] ?? 'Popup'), 60) ?: 'Popup',
            'status' => $status,
            'template' => $template,
            'layout' => $layout,
            'image' => ashwa_popup_image((string)($p['image'] ?? '')),
            'eyebrow' => ashwa_str((string)($p['eyebrow'] ?? ''), 40),
            'title' => ashwa_str((string)($p['title'] ?? ''), 80),
            'body' => ashwa_str((string)($p['body'] ?? ''), 280),
            'cta' => ashwa_str((string)($p['cta'] ?? ''), 30),
            'link' => ashwa_store_href(ashwa_popup_link((string)($p['link'] ?? ''))),
            'bg' => ashwa_popup_hex((string)($p['bg'] ?? ''), '#ffffff'),
            'color' => ashwa_popup_hex((string)($p['color'] ?? ''), '#0a0f1f'),
            'accent' => ashwa_popup_hex((string)($p['accent'] ?? ''), '#1d4ed8'),
            'position' => $pos,
            'delay' => max(0, min(60, (int)($p['delay'] ?? 0))),
            'autoClose' => max(0, min(120, (int)($p['autoClose'] ?? 0))),
            'closeButton' => !isset($p['closeButton']) || !empty($p['closeButton']),
            'animation' => $anim,
            'corners' => $corners,
            'shadow' => $shadow,
            'trigger' => $trigger,
            'scrollPercent' => max(1, min(100, (int)($p['scrollPercent'] ?? 40))),
            'frequency' => $freq,
            'frequencyCount' => max(1, min(20, (int)($p['frequencyCount'] ?? 3))),
            'pages' => $pages,
            'collectEmail' => !empty($p['collectEmail']),
            'emailPlaceholder' => ashwa_str((string)($p['emailPlaceholder'] ?? 'Email address'), 40) ?: 'Email address',
            'choices' => ashwa_popup_choices($p['choices'] ?? []),
            'choiceLabel' => ashwa_str((string)($p['choiceLabel'] ?? ''), 40),
            'successText' => ashwa_str((string)($p['successText'] ?? "You're on the list."), 160) ?: "You're on the list.",
            'dismissText' => ashwa_str((string)($p['dismissText'] ?? ''), 30),
        ];
        if (count($out) >= 8) {
            break;
        }
    }
    return $out;
}

/** Saved popups, or the default newsletter draft when none have been saved. */
function ashwa_editor_popups(mixed $raw): array
{
    $list = ashwa_sanitize_popups($raw);
    return $list ?: [ashwa_default_popup()];
}

/** Published popups with resolved image URLs for the storefront. */
function ashwa_public_popups(?array $storefront = null): array
{
    $sf = $storefront ?? (ashwa_store_settings()['storefront'] ?? []);
    $list = ashwa_sanitize_popups($sf['popups'] ?? []);
    $out = [];
    foreach ($list as $p) {
        if (($p['status'] ?? '') !== 'published') {
            continue;
        }
        if ($p['image'] !== '') {
            $p['imageUrl'] = ashwa_media_url((string)$p['image']) ?: '';
        } elseif (($p['layout'] ?? '') === 'split') {
            $p['imageUrl'] = ashwa_asset('img/popup-default.jpg');
        } else {
            $p['imageUrl'] = '';
        }
        $out[] = $p;
    }
    return $out;
}

function ashwa_store_is_home(): bool
{
    $path = function_exists('ashwa_request_path') ? ashwa_request_path() : '';
    return $path === '' || $path === 'home' || $path === 'index.php';
}

/** Store a popup signup. Returns an error string, or empty on success. */
function ashwa_popup_subscribe(string $email, string $choice, string $popupId): string
{
    $email = strtolower(trim($email));
    if ($email === '' || strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return 'Enter a valid email address.';
    }
    $choice = ashwa_str($choice, 24);
    $popupId = ashwa_str($popupId, 40);
    $list = ashwa_option('store_popup_leads', []);
    if (!is_array($list)) {
        $list = [];
    }
    foreach ($list as $row) {
        if (is_array($row) && strtolower((string)($row['email'] ?? '')) === $email) {
            return '';
        }
    }
    $list[] = [
        'email' => $email,
        'choice' => $choice,
        'popup' => $popupId,
        'at' => date('c'),
    ];
    if (count($list) > 2000) {
        $list = array_slice($list, -2000);
    }
    ashwa_option_set('store_popup_leads', $list, false);
    return '';
}
