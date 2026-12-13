<?php
declare(strict_types=1);

/**
 * Welcome email when a shopper creates an account (register page or checkout).
 */

function ashwa_welcome_abs_url(?string $path): ?string
{
    if ($path === null || $path === '') {
        return null;
    }
    if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
        return $path;
    }
    $base = rtrim(ashwa_base_url(), '/');
    return $base . (str_starts_with($path, '/') ? $path : '/' . $path);
}

/**
 * @param array{name?:string,email?:string,phone?:string} $user
 */
function ashwa_notify_welcome_customer(array $user): bool
{
    $to = strtolower(trim((string)($user['email'] ?? '')));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $vars = array_merge(ashwa_mail_store_vars(), ashwa_mail_customer_vars($user));
    $rendered = ashwa_mail_render('welcome', $vars);
    if ($rendered === null) {
        return false;
    }
    return ashwa_mail($to, $rendered['subject'], $rendered['html'], $rendered['text']);
}
