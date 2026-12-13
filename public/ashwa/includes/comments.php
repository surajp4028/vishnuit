<?php
declare(strict_types=1);

/** Blog comments. Open/moderation come from Overview → Discussion. */

function ashwa_comments_table(): string
{
    return ashwa_table('post_comments');
}

function ashwa_comments_are_open(): bool
{
    try {
        return !empty(ashwa_site_settings()['comments_open']);
    } catch (Throwable) {
        return false;
    }
}

/** @return list<array<string,mixed>> */
function ashwa_comments_for_post(int $postId): array
{
    if ($postId < 1) {
        return [];
    }
    try {
        return ashwa_fetch_all(
            'SELECT id, author_name, body, created_at FROM `' . ashwa_comments_table() . "` WHERE post_id=? AND status='approved' ORDER BY id ASC",
            [$postId]
        );
    } catch (Throwable) {
        return [];
    }
}

function ashwa_count_pending_comments(): int
{
    try {
        return (int)(ashwa_fetch(
            'SELECT COUNT(*) n FROM `' . ashwa_comments_table() . "` WHERE status='pending'"
        )['n'] ?? 0);
    } catch (Throwable) {
        return 0;
    }
}

/** @return list<array<string,mixed>> */
function ashwa_comments_list_seller(?string $status = null): array
{
    $sql = 'SELECT c.*, p.title AS post_title, p.slug AS post_slug FROM `' . ashwa_comments_table() . '` c
            LEFT JOIN `' . ashwa_posts_table() . '` p ON p.id = c.post_id';
    $args = [];
    if ($status !== null && $status !== '' && $status !== 'all') {
        $sql .= ' WHERE c.status=?';
        $args[] = $status;
    }
    $sql .= ' ORDER BY c.id DESC LIMIT 200';
    try {
        return ashwa_fetch_all($sql, $args);
    } catch (Throwable) {
        return [];
    }
}

/**
 * @param array<string,mixed> $in
 * @return array{ok:bool,code:string}
 */
function ashwa_comment_submit(int $postId, array $in): array
{
    if ($postId < 1 || !ashwa_comments_are_open()) {
        return ['ok' => false, 'code' => 'closed'];
    }
    $post = ashwa_post_by_id($postId);
    if (!$post || empty($post['published']) || !empty($post['trashed_at'])) {
        return ['ok' => false, 'code' => 'closed'];
    }
    $ip = (string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'local');
    $ip = trim(explode(',', $ip)[0]);
    if (!ashwa_rate_limit('comment:' . $ip, 6, 600)) {
        return ['ok' => false, 'code' => 'limited'];
    }
    if (trim((string)($in['website'] ?? '')) !== '') {
        return ['ok' => true, 'code' => 'pending'];
    }
    $name = ashwa_str($in['author_name'] ?? '', 80);
    $email = ashwa_str($in['author_email'] ?? '', 180);
    $body = trim(strip_tags((string)($in['body'] ?? '')));
    if (mb_strlen($body) > 2000) {
        $body = mb_substr($body, 0, 2000);
    }
    if (mb_strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($body) < 2) {
        return ['ok' => false, 'code' => 'invalid'];
    }
    $status = !empty(ashwa_site_settings()['comment_moderation']) ? 'pending' : 'approved';
    ashwa_exec(
        'INSERT INTO `' . ashwa_comments_table() . '` (post_id, author_name, author_email, body, status, ip) VALUES (?,?,?,?,?,?)',
        [$postId, $name, $email, $body, $status, ashwa_str($ip, 45)]
    );
    return ['ok' => true, 'code' => $status === 'pending' ? 'pending' : 'saved'];
}

function ashwa_comment_set_status(int $id, string $status): bool
{
    if ($id < 1 || !in_array($status, ['pending', 'approved', 'trash'], true)) {
        return false;
    }
    $n = ashwa_exec(
        'UPDATE `' . ashwa_comments_table() . '` SET status=? WHERE id=?',
        [$status, $id]
    );
    return $n > 0;
}

function ashwa_comment_delete(int $id): bool
{
    if ($id < 1) {
        return false;
    }
    return ashwa_exec('DELETE FROM `' . ashwa_comments_table() . '` WHERE id=?', [$id]) > 0;
}
