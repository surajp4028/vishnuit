<?php
declare(strict_types=1);

/**
 * Exact Vishnuit seller UI tokens from src/components/store/ui.tsx
 * — use these class strings; do not invent .btn / .field shims.
 */
function ashwa_ui_input(): string
{
    return 'w-full rounded-2xl border border-border bg-background px-4 py-3 text-[15px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-4 focus:ring-foreground/5';
}

/** Premium select — same chrome as inputs (native arrow hidden). */
function ashwa_ui_select(): string
{
    return 'w-full appearance-none rounded-xl border border-border bg-background px-3 py-2 pr-9 text-[13px] font-semibold outline-none transition focus:border-foreground/40 focus:ring-2 focus:ring-foreground/5';
}

/** Compact text input for dense Appearance editors. */
function ashwa_ui_input_sm(): string
{
    return 'w-full rounded-xl border border-border bg-background px-3 py-2 text-[13px] outline-none transition placeholder:text-muted/70 focus:border-foreground/40 focus:ring-2 focus:ring-foreground/5';
}

function ashwa_ui_card(): string
{
    return 'rounded-[1.6rem] border border-border bg-card';
}

/** Tighter card for Appearance editors — less bloat. */
function ashwa_ui_card_sm(): string
{
    return 'rounded-2xl border border-border bg-card';
}

function ashwa_ui_btn_dark(): string
{
    return 'inline-flex items-center justify-center gap-2 rounded-full bg-foreground px-5 py-3 text-sm font-semibold text-background transition active:scale-[.98] disabled:opacity-50';
}

function ashwa_ui_btn_light(): string
{
    return 'inline-flex items-center justify-center gap-2 rounded-full border border-border bg-card px-5 py-3 text-sm font-semibold transition active:scale-[.98] disabled:opacity-50';
}

function ashwa_ui_label(): string
{
    return 'mb-1.5 block text-[12px] font-semibold text-muted';
}

/**
 * Exact Vishnuit Toggle from src/components/store/ui.tsx —
 * pill switch (not a native checkbox). Hidden input keeps form POSTs working.
 *
 * @param array{
 *   name?:string,checked?:bool,label:string,sub?:string,attrs?:string,id?:string,
 *   compact?:bool,icon?:string,eyebrow?:string
 * } $o
 */
function ashwa_ui_toggle(array $o): string
{
    $name = (string)($o['name'] ?? '');
    $checked = !empty($o['checked']);
    $label = (string)($o['label'] ?? '');
    $sub = (string)($o['sub'] ?? '');
    $extra = (string)($o['attrs'] ?? '');
    $compact = !empty($o['compact']);
    $icon = (string)($o['icon'] ?? '');
    $eyebrow = (string)($o['eyebrow'] ?? '');
    $id = (string)($o['id'] ?? ('tg_' . preg_replace('/[^a-z0-9]+/i', '_', $name ?: uniqid('t', true))));
    $input = $name !== ''
        ? '<input type="checkbox" name="' . e($name) . '" value="1" id="' . e($id) . '" class="peer sr-only" data-ashwa-toggle ' . ($checked ? 'checked ' : '') . $extra . '>'
        : '<input type="checkbox" id="' . e($id) . '" class="peer sr-only" data-ashwa-toggle ' . ($checked ? 'checked ' : '') . $extra . '>';

    $iconHtml = '';
    if ($icon !== '' && function_exists('ashwa_icon')) {
        $iconBox = $compact ? 'size-7 rounded-lg' : 'size-9 rounded-xl';
        $iconSz = $compact ? 'size-3.5' : 'size-4';
        $iconHtml = '<span class="grid ' . $iconBox . ' shrink-0 place-items-center bg-foreground/[.04] text-foreground">' . ashwa_icon($icon, $iconSz) . '</span>';
    }
    $eyeHtml = $eyebrow !== ''
        ? '<span class="mb-0.5 block text-[9px] font-bold tracking-[1.4px] text-muted uppercase">' . e($eyebrow) . '</span>'
        : '';
    $subHtml = $sub !== '' ? '<span class="mt-0.5 block text-[11px] leading-snug text-muted">' . e($sub) . '</span>' : '';
    $labelSize = $compact ? 'text-[13px]' : 'text-[15px]';
    $pad = $compact ? 'gap-3 rounded-xl px-3 py-2.5' : 'gap-4 rounded-2xl px-4 py-3.5';
    $track = $compact ? 'h-6 w-10' : 'h-7 w-12';
    $knob = $compact ? 'size-4' : 'size-5';
    $knobOn = $compact ? '1.15rem' : '1.5rem';
    $knobOff = '0.25rem';

    $sizeAttr = $compact ? ' data-tg-size="sm"' : '';
    // Empty label → compact switch only (avoids w-full crushing sibling text in flex rows).
    if ($label === '' && $sub === '' && $icon === '' && $eyebrow === '') {
        return ashwa_ui_switch(['name' => $name, 'checked' => $checked, 'attrs' => $extra, 'id' => $id]);
    }
    return '<label for="' . e($id) . '" class="flex w-full min-w-0 cursor-pointer items-center justify-between ' . $pad . ' border border-border bg-background text-left transition hover:border-foreground/20 hover:bg-foreground/[.015]" data-tg-card' . $sizeAttr . '>'
        . $input
        . '<span class="flex min-w-0 flex-1 items-center gap-2.5">'
        . $iconHtml
        . '<span class="min-w-0">' . $eyeHtml . '<span class="block truncate ' . $labelSize . ' font-semibold">' . e($label) . '</span>' . $subHtml . '</span>'
        . '</span>'
        . '<span class="relative ' . $track . ' shrink-0 rounded-full bg-foreground/15 transition" data-tg-track>'
        . '<span class="absolute top-1 ' . $knob . ' rounded-full bg-background shadow transition-all" data-tg-knob style="left:' . ($checked ? $knobOn : $knobOff) . '"></span>'
        . '</span></label>';
}

/** Tiny pill switch only (for dense rows). Still posts via hidden checkbox. */
function ashwa_ui_switch(array $o): string
{
    $name = (string)($o['name'] ?? '');
    $checked = !empty($o['checked']);
    $extra = (string)($o['attrs'] ?? '');
    $id = (string)($o['id'] ?? ('sw_' . preg_replace('/[^a-z0-9]+/i', '_', $name ?: uniqid('s', true))));
    $input = $name !== ''
        ? '<input type="checkbox" name="' . e($name) . '" value="1" id="' . e($id) . '" class="peer sr-only" data-ashwa-toggle ' . ($checked ? 'checked ' : '') . $extra . '>'
        : '<input type="checkbox" id="' . e($id) . '" class="peer sr-only" data-ashwa-toggle ' . ($checked ? 'checked ' : '') . $extra . '>';
    return '<label for="' . e($id) . '" class="inline-flex cursor-pointer items-center" data-tg-size="sm" title="Toggle">'
        . $input
        . '<span class="relative h-6 w-10 shrink-0 rounded-full bg-foreground/15 transition" data-tg-track>'
        . '<span class="absolute top-1 size-4 rounded-full bg-background shadow transition-all" data-tg-knob style="left:' . ($checked ? '1.15rem' : '0.25rem') . '"></span>'
        . '</span></label>';
}

function ashwa_seller_flash(): string
{
    $ok = ashwa_flash('ok');
    $err = ashwa_flash('error');
    $html = '';
    if ($ok) {
        $html .= '<div class="ashwa-flash ashwa-flash-ok" role="status"><p>' . e($ok) . '</p><button type="button" class="ashwa-flash-x" aria-label="Dismiss">✕</button></div>';
    }
    // Auth gate message belongs on login only — never on authenticated seller pages.
    if ($err && $err !== 'Please sign in to continue.') {
        $html .= '<div class="ashwa-flash ashwa-flash-err" role="alert"><p>' . e($err) . '</p><button type="button" class="ashwa-flash-x" aria-label="Dismiss">✕</button></div>';
    }
    return $html;
}
