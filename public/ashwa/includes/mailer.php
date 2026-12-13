<?php
declare(strict_types=1);

/**
 * Send email via PHP mail() or SMTP (any hosting).
 * Prefer SMTP when host + username + password are saved.
 * PHP mail() uses envelope sender (-f), Date, Message-ID, multipart body.
 */

/** Best From address for the current site (domain mailbox when possible). */
function ashwa_mail_from_address(?array $smtp = null): string
{
    $smtp = array_merge(ashwa_defaults_smtp(), $smtp ?? (array)ashwa_option('smtp', []));
    $configured = trim((string)($smtp['from_email'] ?? ''));
    if ($configured !== '' && filter_var($configured, FILTER_VALIDATE_EMAIL)) {
        return strtolower($configured);
    }

    $host = strtolower((string)(parse_url(ashwa_base_url(), PHP_URL_HOST) ?? ''));
    $host = preg_replace('/^www\./', '', $host) ?: '';
    $admin = defined('ASHWA_ADMIN_EMAIL') ? strtolower(trim((string)ASHWA_ADMIN_EMAIL)) : '';
    if ($admin !== '' && filter_var($admin, FILTER_VALIDATE_EMAIL) && $host !== '' && $host !== 'localhost' && $host !== '127.0.0.1') {
        $adminDomain = strtolower(substr(strrchr($admin, '@') ?: '', 1));
        if ($adminDomain === $host || str_ends_with($host, '.' . $adminDomain)) {
            return $admin;
        }
    }

    // Prefer SMTP username when it is a valid email on this domain.
    $user = trim((string)($smtp['user'] ?? ''));
    if ($user !== '' && filter_var($user, FILTER_VALIDATE_EMAIL)) {
        return strtolower($user);
    }

    if ($host !== '' && $host !== 'localhost' && $host !== '127.0.0.1' && !str_contains($host, 'ashwa.local')) {
        return 'noreply@' . $host;
    }

    if ($admin !== '' && filter_var($admin, FILTER_VALIDATE_EMAIL)) {
        return $admin;
    }
    return 'noreply@localhost';
}

function ashwa_mail_from_name(?array $smtp = null): string
{
    $smtp = array_merge(ashwa_defaults_smtp(), $smtp ?? (array)ashwa_option('smtp', []));
    $name = trim((string)($smtp['from_name'] ?? ''));
    if ($name !== '') {
        return $name;
    }
    return (string)ashwa_option('store_name', 'Store');
}

/** True when SMTP host + user + password are saved (any host). */
function ashwa_smtp_credentials_ready(?array $smtp = null): bool
{
    $smtp = array_merge(ashwa_defaults_smtp(), $smtp ?? (array)ashwa_option('smtp', []));
    return trim((string)($smtp['host'] ?? '')) !== ''
        && trim((string)($smtp['user'] ?? '')) !== ''
        && (string)($smtp['pass'] ?? '') !== '';
}

/** Remember last failure so Settings / Site health can show why OTP/order mail died. */
function ashwa_mail_remember_error(string $msg, string $to = ''): void
{
    try {
        ashwa_option_set('mail_last_error', [
            'at' => time(),
            'msg' => mb_substr($msg, 0, 500),
            'to' => mb_substr($to, 0, 190),
        ], false);
    } catch (Throwable) {
        // options may not be ready during install
    }
}

function ashwa_mail_clear_error(): void
{
    try {
        ashwa_option_set('mail_last_error', null, false);
    } catch (Throwable) {
    }
}

/** @return array{at?:int,msg?:string,to?:string}|null */
function ashwa_mail_last_error(): ?array
{
    $e = ashwa_option('mail_last_error', null);
    return is_array($e) && !empty($e['msg']) ? $e : null;
}

/**
 * Last send outcome (transport + notes) for Settings → Send test email.
 * @return array{at?:int,ok?:bool,via?:string,to?:string,from?:string,msg?:string}|null
 */
function ashwa_mail_last_result(): ?array
{
    $r = ashwa_option('mail_last_result', null);
    return is_array($r) ? $r : null;
}

function ashwa_mail_remember_result(bool $ok, string $via, string $to, string $from, string $msg = ''): void
{
    try {
        ashwa_option_set('mail_last_result', [
            'at' => time(),
            'ok' => $ok,
            'via' => $via,
            'to' => mb_substr($to, 0, 190),
            'from' => mb_substr($from, 0, 190),
            'msg' => mb_substr($msg, 0, 500),
        ], false);
    } catch (Throwable) {
    }
}

function ashwa_mail_site_host(): string
{
    $host = strtolower((string)(parse_url(ashwa_base_url(), PHP_URL_HOST) ?: 'localhost'));
    return preg_replace('/^www\./', '', $host) ?: 'localhost';
}

function ashwa_mail_message_id(string $fromEmail): string
{
    $domain = strtolower(substr(strrchr($fromEmail, '@') ?: '', 1)) ?: ashwa_mail_site_host();
    return sprintf('<%s.%s@%s>', bin2hex(random_bytes(8)), dechex(time()), $domain);
}

function ashwa_mail_plain_from_html(string $html, ?string $text = null): string
{
    if ($text !== null && trim($text) !== '') {
        return $text;
    }
    $plain = html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</div>'], "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $plain = preg_replace("/[ \t]+/", ' ', $plain) ?? $plain;
    $plain = preg_replace("/\n{3,}/", "\n\n", $plain) ?? $plain;
    return trim($plain) !== '' ? trim($plain) : 'Message from your store.';
}

/**
 * Send email. Uses SMTP when enabled or when credentials are saved; else PHP mail().
 */
function ashwa_mail(string $to, string $subject, string $html, ?string $text = null): bool
{
    $to = strtolower(trim($to));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        ashwa_mail_remember_error('Invalid recipient address.', $to);
        ashwa_mail_remember_result(false, 'none', $to, '', 'Invalid recipient address.');
        return false;
    }

    $smtp = array_merge(ashwa_defaults_smtp(), (array)ashwa_option('smtp', []));
    $fromEmail = ashwa_mail_from_address($smtp);
    $fromName = ashwa_mail_from_name($smtp);
    $plain = ashwa_mail_plain_from_html($html, $text);
    $errors = [];
    $via = 'php';

    $useSmtp = (!empty($smtp['enabled']) || ashwa_smtp_credentials_ready($smtp)) && trim((string)$smtp['host']) !== '';

    $ok = false;
    if ($useSmtp) {
        $ok = ashwa_smtp_send($smtp, $to, $subject, $html, $plain, $fromEmail, $fromName, $errors);
        if ($ok) {
            $via = 'smtp';
        } else {
            // Don't kill OTP / order mail if SMTP is misconfigured — try PHP mail next.
            $phpOk = ashwa_php_mail_send($to, $subject, $html, $plain, $fromEmail, $fromName, $errors);
            if ($phpOk) {
                $ok = true;
                $via = 'php-fallback';
                $errors[] = 'SMTP failed; handed to PHP mail() fallback.';
            }
        }
    } else {
        $ok = ashwa_php_mail_send($to, $subject, $html, $plain, $fromEmail, $fromName, $errors);
        $via = 'php';
    }

    if ($ok) {
        ashwa_mail_clear_error();
        $note = match ($via) {
            'smtp' => 'Sent via SMTP.',
            'php-fallback' => 'SMTP failed; PHP mail() accepted the message (inbox delivery still depends on the host).',
            default => 'Sent via PHP mail(). For best inbox delivery on shared hosting, save SMTP host + mailbox login.',
        };
        if ($errors) {
            $note .= ' ' . implode(' · ', $errors);
        }
        ashwa_mail_remember_result(true, $via, $to, $fromEmail, $note);
    } else {
        $hint = $errors ? implode(' · ', $errors) : 'mail() returned false';
        ashwa_mail_remember_error($hint . ' · From: ' . $fromEmail, $to);
        ashwa_mail_remember_result(false, $via, $to, $fromEmail, $hint);
        error_log('[ashwa mail] fail to=' . $to . ' from=' . $fromEmail . ' ' . $hint);
    }

    // Outbox is a local debug aid only — never write on a public host.
    if (function_exists('ashwa_show_dev_otp') && ashwa_show_dev_otp() && (!$ok || empty($smtp['enabled']))) {
        ashwa_mail_outbox($to, $subject, $html, $plain, $ok);
    }
    return $ok;
}

/**
 * @param list<string> $errors
 */
function ashwa_php_mail_send(string $to, string $subject, string $html, string $plain, string $fromEmail, string $fromName, array &$errors): bool
{
    if (!function_exists('mail')) {
        $errors[] = 'PHP mail() is disabled on this host';
        return false;
    }

    $safeName = str_replace(["\r", "\n", '"'], '', $fromName);
    $boundary = 'ashwa_' . bin2hex(random_bytes(12));
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $headers = [
        'MIME-Version: 1.0',
        'Date: ' . date('r'),
        'Message-ID: ' . ashwa_mail_message_id($fromEmail),
        'From: "' . $safeName . '" <' . $fromEmail . '>',
        'Reply-To: ' . $fromEmail,
        'Sender: ' . $fromEmail,
        'Return-Path: ' . $fromEmail,
        'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
        'X-Mailer: Ashwa/' . (defined('ASHWA_VERSION') ? ASHWA_VERSION : '1'),
    ];

    $body = '--' . $boundary . "\r\n";
    $body .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($plain)) . "\r\n";
    $body .= '--' . $boundary . "\r\n";
    $body .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $body .= chunk_split(base64_encode($html)) . "\r\n";
    $body .= '--' . $boundary . "--\r\n";

    $headerStr = implode("\r\n", $headers);
    // Envelope sender (-f) helps on cPanel / Hostinger / most shared hosts.
    $ok = @mail($to, $encodedSubject, $body, $headerStr, '-f' . $fromEmail);
    if (!$ok) {
        // Some hosts reject -f; retry without it before failing.
        $ok = @mail($to, $encodedSubject, $body, $headerStr);
        if ($ok) {
            $errors[] = 'PHP mail() accepted without envelope sender (-f)';
        } else {
            $errors[] = 'PHP mail() rejected the message (From should be a mailbox on this domain, or use SMTP)';
        }
    }
    return (bool)$ok;
}

/** Append a copy of outbound mail under storage/mail-outbox (local / failed sends). */
function ashwa_mail_outbox(string $to, string $subject, string $html, ?string $text, bool $delivered): void
{
    $dir = ASHWA_ROOT . '/storage/mail-outbox';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        return;
    }
    $stamp = date('Ymd-His');
    $safe = preg_replace('/[^a-z0-9._+-]+/i', '_', $to) ?: 'mail';
    $file = $dir . '/' . $stamp . '-' . $safe . '.json';
    @file_put_contents($file, json_encode([
        'at' => date('c'),
        'to' => $to,
        'subject' => $subject,
        'text' => $text,
        'html' => $html,
        'delivered' => $delivered,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    @file_put_contents($dir . '/latest.txt', "to: {$to}\nsubject: {$subject}\ntext: " . ($text ?? '') . "\n");
}

/**
 * @param list<string> $errors
 */
function ashwa_smtp_send(array $smtp, string $to, string $subject, string $html, string $plain, string $fromEmail, string $fromName, array &$errors = []): bool
{
    $host = trim((string)($smtp['host'] ?? ''));
    $port = (int)($smtp['port'] ?: 587);
    $enc = (string)($smtp['encryption'] ?? 'tls');
    if ($host === '') {
        $errors[] = 'SMTP host empty';
        return false;
    }

    // Auto-pick SSL wrap for 465 if encryption left as tls by mistake.
    if ($port === 465 && $enc === 'tls') {
        $enc = 'ssl';
    }
    if ($port === 587 && $enc === 'ssl') {
        $enc = 'tls';
    }

    $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host;
    $fp = @fsockopen($remote, $port, $errno, $errstr, 20);
    if (!$fp) {
        $errors[] = 'SMTP connect failed: ' . ($errstr ?: (string)$errno);
        return false;
    }
    stream_set_timeout($fp, 20);
    $read = static function () use ($fp): string {
        $data = '';
        while ($line = fgets($fp, 512)) {
            $data .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        return $data;
    };
    $write = static function (string $cmd) use ($fp): void {
        fwrite($fp, $cmd . "\r\n");
    };
    $greeting = $read();
    if ($greeting === '' || !preg_match('/^220/', $greeting)) {
        $errors[] = 'SMTP bad greeting';
        fclose($fp);
        return false;
    }
    $ehloHost = ashwa_mail_site_host();
    $write('EHLO ' . $ehloHost);
    $ehlo = $read();
    if ($enc === 'tls') {
        $write('STARTTLS');
        $tlsResp = $read();
        if (!preg_match('/^220/', $tlsResp)) {
            $errors[] = 'STARTTLS failed';
            fclose($fp);
            return false;
        }
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
            $errors[] = 'TLS handshake failed';
            fclose($fp);
            return false;
        }
        $write('EHLO ' . $ehloHost);
        $ehlo = $read();
    }
    if (!empty($smtp['user'])) {
        $user = (string)$smtp['user'];
        $pass = (string)$smtp['pass'];
        $authed = false;
        if (stripos($ehlo, 'AUTH') !== false && stripos($ehlo, 'PLAIN') !== false) {
            $write('AUTH PLAIN ' . base64_encode("\0" . $user . "\0" . $pass));
            $auth = $read();
            $authed = str_starts_with($auth, '235');
        }
        if (!$authed) {
            $write('AUTH LOGIN');
            $read();
            $write(base64_encode($user));
            $read();
            $write(base64_encode($pass));
            $auth = $read();
            $authed = str_starts_with($auth, '235');
        }
        if (!$authed) {
            $errors[] = 'SMTP login failed (check email + password)';
            fclose($fp);
            return false;
        }
    }
    $write('MAIL FROM:<' . $fromEmail . '>');
    $mailFrom = $read();
    if (!preg_match('/^250/', $mailFrom)) {
        $errors[] = 'MAIL FROM rejected — From email must be allowed by this SMTP server';
        fclose($fp);
        return false;
    }
    $write('RCPT TO:<' . $to . '>');
    $rcpt = $read();
    if (!preg_match('/^250/', $rcpt)) {
        $errors[] = 'RCPT TO rejected';
        fclose($fp);
        return false;
    }
    $write('DATA');
    $read();
    $safeName = str_replace(["\r", "\n", '"'], '', $fromName);
    $boundary = 'ashwa_' . bin2hex(random_bytes(12));
    $payload = 'From: "' . $safeName . '" <' . $fromEmail . ">\r\n";
    $payload .= 'To: <' . $to . ">\r\n";
    $payload .= 'Date: ' . date('r') . "\r\n";
    $payload .= 'Message-ID: ' . ashwa_mail_message_id($fromEmail) . "\r\n";
    $payload .= 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\n";
    $payload .= "MIME-Version: 1.0\r\n";
    $payload .= 'Content-Type: multipart/alternative; boundary="' . $boundary . "\"\r\n\r\n";
    $payload .= '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $payload .= chunk_split(base64_encode($plain));
    $payload .= '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
    $payload .= chunk_split(base64_encode($html));
    $payload .= '--' . $boundary . "--";
    $payload = str_replace("\r\n.", "\r\n..", $payload);
    fwrite($fp, $payload . "\r\n.\r\n");
    $ok = str_starts_with($read(), '250');
    if (!$ok) {
        $errors[] = 'SMTP DATA rejected';
    }
    $write('QUIT');
    fclose($fp);
    return $ok;
}
