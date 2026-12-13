<?php
declare(strict_types=1);

/**
 * WordPress-style actions and filters.
 * Callbacks are stored by hook and priority. Nothing is printed unless a callback prints.
 */

function &ashwa_hook_store(): array
{
    static $store = ['actions' => [], 'filters' => []];
    return $store;
}

function ashwa_add_action(string $hook, callable $callback, int $priority = 10): void
{
    $store = &ashwa_hook_store();
    $store['actions'][$hook][$priority][] = $callback;
}

function ashwa_add_filter(string $hook, callable $callback, int $priority = 10): void
{
    $store = &ashwa_hook_store();
    $store['filters'][$hook][$priority][] = $callback;
}

function ashwa_has_action(string $hook): bool
{
    $store = &ashwa_hook_store();
    return !empty($store['actions'][$hook]);
}

function ashwa_do_action(string $hook, mixed ...$args): void
{
    $store = &ashwa_hook_store();
    $list = $store['actions'][$hook] ?? [];
    if ($list === []) {
        return;
    }
    ksort($list);
    foreach ($list as $callbacks) {
        foreach ($callbacks as $callback) {
            $callback(...$args);
        }
    }
}

function ashwa_apply_filters(string $hook, mixed $value, mixed ...$args): mixed
{
    $store = &ashwa_hook_store();
    $list = $store['filters'][$hook] ?? [];
    if ($list === []) {
        return $value;
    }
    ksort($list);
    foreach ($list as $callbacks) {
        foreach ($callbacks as $callback) {
            $value = $callback($value, ...$args);
        }
    }
    return $value;
}
