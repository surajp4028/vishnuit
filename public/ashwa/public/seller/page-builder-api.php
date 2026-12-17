<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

$type = ashwa_builder_type((string)($_GET['type'] ?? 'page'));
$id = (int)($_GET['id'] ?? 0);
$payload = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $payload = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($payload)) {
        ashwa_json(['ok' => false, 'error' => 'Send the document as JSON.'], 422);
    }
    if ($id < 1 && isset($payload['pageId'])) {
        $id = (int)$payload['pageId'];
    }
    if (isset($payload['entityType'])) {
        $type = ashwa_builder_type((string)$payload['entityType']);
    }
}

$entity = ashwa_builder_resolve_entity($id > 0 ? $id : null, $type);
if (!$entity) {
    ashwa_json(['ok' => false, 'error' => $type === 'post' ? 'Post not available.' : 'Page not available.'], 404);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $doc = ashwa_builder_working_doc($entity);
    $status = $type === 'post'
        ? (!empty($entity['published']) ? 'publish' : 'draft')
        : (string)($entity['status'] ?? 'draft');
    $draftRaw = (string)($entity['builder_draft'] ?? '');
    $revs = json_decode((string)($entity['builder_revisions'] ?? '[]'), true);
    ashwa_json([
        'ok' => true,
        'entityType' => $type,
        'pageId' => (int)$entity['id'],
        'title' => (string)$entity['title'],
        'status' => $status,
        'hasDraft' => $draftRaw !== '',
        'hasRevision' => is_array($revs) && $revs !== [],
        'doc' => $doc,
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_array($payload)) {
    ashwa_json(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$action = (string)($payload['action'] ?? 'draft');
if (!in_array($action, ['draft', 'publish', 'restore'], true)) {
    $action = 'draft';
}
$doc = $payload['doc'] ?? null;
if ($action !== 'restore' && !is_array($doc)) {
    ashwa_json(['ok' => false, 'error' => 'Missing document.'], 422);
}
if ($action === 'restore') {
    $doc = ashwa_builder_decode((string)($entity['content'] ?? '')) ?? ['version' => 1, 'nodes' => []];
}
$result = ashwa_builder_save((int)$entity['id'], is_array($doc) ? $doc : ['version' => 1, 'nodes' => []], $action, $type);
if (empty($result['ok'])) {
    ashwa_json(['ok' => false, 'error' => (string)($result['error'] ?? 'Could not save.')], 422);
}

$fresh = ashwa_builder_resolve_entity((int)$entity['id'], $type) ?? $entity;
$publicUrl = $type === 'post'
    ? (function_exists('ashwa_post_permalink') ? ashwa_post_permalink($fresh) : '')
    : ashwa_page_public_url($fresh);

ashwa_json([
    'ok' => true,
    'entityType' => $type,
    'status' => $result['status'],
    'hasDraft' => !empty($result['hasDraft']),
    'hasRevision' => !empty($result['hasRevision']),
    'publicUrl' => $publicUrl,
]);
