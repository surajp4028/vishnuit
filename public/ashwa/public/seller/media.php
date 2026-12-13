<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();
$input = ashwa_ui_input();
$card = ashwa_ui_card();
$btnDark = ashwa_ui_btn_dark();
$label = ashwa_ui_label();

$filter = ashwa_str($_GET['f'] ?? 'all', 20);
$q = ashwa_str($_GET['q'] ?? '', 80);
$allowedFilters = ['all', 'images', 'video', 'png', 'jpg', 'webp', 'gif', 'documents', 'other'];
if (!in_array($filter, $allowedFilters, true)) {
    $filter = 'all';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 20);
    if ($action === 'upload') {
        $kind = ashwa_str($_POST['kind'] ?? 'auto', 20);
        $r = ashwa_handle_upload($_FILES['file'] ?? [], $kind !== '' ? $kind : 'auto');
        if (!empty($r['ok'])) {
            ashwa_flash('ok', 'Uploaded ' . basename((string)$r['path']));
        } else {
            ashwa_flash('error', $r['error'] ?? 'Upload failed');
        }
        $redir = ashwa_url('seller/media.php');
        if ($filter !== 'all') {
            $redir .= '?f=' . rawurlencode($filter);
        }
        ashwa_redirect($redir);
    }
    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $r = ashwa_media_delete($id);
        ashwa_flash($r['ok'] ? 'ok' : 'error', $r['ok'] ? 'Deleted from library.' : ($r['error'] ?? 'Could not delete.'));
        $redir = ashwa_url('seller/media.php');
        $params = [];
        if ($filter !== 'all') {
            $params['f'] = $filter;
        }
        if ($q !== '') {
            $params['q'] = $q;
        }
        if ($params) {
            $redir .= '?' . http_build_query($params);
        }
        ashwa_redirect($redir);
    }
}

// Index anything already sitting in public/uploads/ (demo seed, manual copies, etc.)
ashwa_media_sync_uploads();
$rows = ashwa_fetch_all('SELECT * FROM `' . ashwa_table('media') . '` ORDER BY id DESC LIMIT 500');

$counts = [
    'all' => 0,
    'images' => 0,
    'video' => 0,
    'png' => 0,
    'jpg' => 0,
    'webp' => 0,
    'gif' => 0,
    'documents' => 0,
    'other' => 0,
];
foreach ($rows as $m) {
    $bucket = ashwa_media_bucket($m);
    $ext = ashwa_media_ext((string)($m['path'] ?? $m['name'] ?? ''));
    $counts['all']++;
    if ($bucket === 'image') {
        $counts['images']++;
        if (isset($counts[$ext])) {
            $counts[$ext]++;
        }
    } elseif ($bucket === 'video') {
        $counts['video']++;
    } elseif ($bucket === 'document') {
        $counts['documents']++;
    } else {
        $counts['other']++;
    }
}

$media = array_values(array_filter($rows, static function (array $m) use ($filter, $q): bool {
    $bucket = ashwa_media_bucket($m);
    $ext = ashwa_media_ext((string)($m['path'] ?? $m['name'] ?? ''));
    $ok = match ($filter) {
        'images' => $bucket === 'image',
        'video' => $bucket === 'video',
        'documents' => $bucket === 'document',
        'other' => $bucket === 'other',
        'png', 'jpg', 'webp', 'gif' => $bucket === 'image' && $ext === $filter,
        default => true,
    };
    if (!$ok) {
        return false;
    }
    if ($q === '') {
        return true;
    }
    $hay = strtolower(($m['name'] ?? '') . ' ' . ($m['path'] ?? '') . ' ' . ($m['kind'] ?? '') . ' ' . ($m['mime'] ?? ''));
    return str_contains($hay, strtolower($q));
}));

$filters = [
    ['all', 'All', 'images'],
    ['images', 'Images', 'image'],
    ['png', 'PNG', 'image'],
    ['jpg', 'JPG', 'image'],
    ['webp', 'WEBP', 'image'],
    ['gif', 'GIF', 'image'],
    ['video', 'Video', 'film'],
    ['documents', 'Documents', 'file-text'],
    ['other', 'Other', 'file'],
];

ob_start();
?>
<div class="space-y-5" data-media-gallery>
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Media</h1>
      <p class="mt-1 text-sm text-muted">Gallery of every upload — images, videos and documents.</p>
    </div>
    <p class="text-sm font-semibold text-muted"><?= count($media) ?> shown · <?= (int)$counts['all'] ?> total</p>
  </div>
  <?= ashwa_seller_flash() ?>

  <form method="post" enctype="multipart/form-data" class="<?= e($card) ?> space-y-4 p-5">
    <?= ashwa_csrf_field() ?>
    <input type="hidden" name="action" value="upload">
    <div class="flex flex-wrap items-end gap-3">
      <div class="min-w-0 flex-1">
        <label class="<?= e($label) ?>">Upload file</label>
        <input type="file" name="file" required class="<?= e($input) ?>" accept="image/*,video/mp4,video/webm,video/quicktime,.pdf,.doc,.docx,.txt,.zip">
      </div>
      <div class="w-full sm:w-44">
        <label class="<?= e($label) ?>">Type</label>
        <select name="kind" class="<?= e($input) ?>">
          <option value="auto">Auto-detect</option>
          <option value="product">Product image</option>
          <option value="banner">Banner</option>
          <option value="logo">Logo</option>
          <option value="qr">QR</option>
          <option value="video">Video</option>
          <option value="document">Document</option>
          <option value="other">Other</option>
        </select>
      </div>
      <button class="<?= e($btnDark) ?> shrink-0" type="submit"><?= ashwa_icon('upload', 'size-4') ?> Upload</button>
    </div>
    <p class="text-xs text-muted">Images ≤ 8&nbsp;MB · Videos ≤ 50&nbsp;MB · Documents (PDF/DOC/TXT/ZIP) ≤ 20&nbsp;MB</p>
  </form>

  <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-wrap gap-1.5">
      <?php foreach ($filters as [$key, $lab, $ico]):
        $n = (int)($counts[$key] ?? 0);
        if ($key !== 'all' && $n === 0 && !in_array($key, ['images', 'video', 'documents'], true)) {
            // Still show empty type chips lightly so filters are discoverable
        }
        $on = $filter === $key;
        $href = ashwa_url('seller/media.php') . ($key === 'all' && $q === '' ? '' : '?' . http_build_query(array_filter(['f' => $key === 'all' ? null : $key, 'q' => $q !== '' ? $q : null])));
      ?>
        <a href="<?= e($href) ?>" class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-semibold transition <?= $on ? 'border-accent bg-accent text-white shadow-sm shadow-accent/20' : 'border-border bg-card text-muted hover:border-foreground/20 hover:text-foreground' ?>">
          <?= ashwa_icon($ico, 'size-3.5') ?>
          <?= e($lab) ?>
          <span class="<?= $on ? 'text-white/80' : 'text-muted' ?>"><?= $n ?></span>
        </a>
      <?php endforeach; ?>
    </div>
    <form method="get" class="relative w-full sm:w-64">
      <?php if ($filter !== 'all'): ?><input type="hidden" name="f" value="<?= e($filter) ?>"><?php endif; ?>
      <?= ashwa_icon('search', 'pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted') ?>
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search name or path" class="h-10 w-full rounded-full border border-border bg-card pr-3 pl-10 text-sm outline-none focus:border-foreground/20">
    </form>
  </div>

  <div class="<?= e($card) ?> p-4 sm:p-5">
    <?php if (!$media): ?>
      <div class="flex flex-col items-center justify-center gap-2 py-16 text-center">
        <span class="grid size-14 place-items-center rounded-2xl bg-foreground/[.04] text-muted"><?= ashwa_icon('images', 'size-7') ?></span>
        <p class="font-display text-lg font-bold">No files in this filter</p>
        <p class="max-w-sm text-sm text-muted">Upload images, videos or documents above — or clear the filter to see the full gallery.</p>
      </div>
    <?php else: ?>
      <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5">
        <?php foreach ($media as $m):
          $bucket = ashwa_media_bucket($m);
          $ext = ashwa_media_ext((string)($m['path'] ?? $m['name'] ?? ''));
          $url = ashwa_upload_url((string)$m['path']);
          $isImg = $bucket === 'image';
          $isVid = $bucket === 'video';
        ?>
          <article
            class="group relative min-w-0 overflow-hidden rounded-2xl border border-border bg-background"
            data-media-item
            data-id="<?= (int)$m['id'] ?>"
            data-url="<?= e($url) ?>"
            data-name="<?= e((string)$m['name']) ?>"
            data-kind="<?= e((string)($m['kind'] ?? 'product')) ?>"
            data-mime="<?= e((string)($m['mime'] ?? '')) ?>"
            data-bucket="<?= e($bucket) ?>"
          >
            <div class="relative aspect-square bg-foreground/[.04]">
              <?php if ($isImg): ?>
                <button type="button" data-media-open class="absolute inset-0 block size-full cursor-zoom-in" aria-label="Open editor">
                  <img src="<?= e(ashwa_media_thumb_url($m)) ?>" alt="" class="size-full object-cover" loading="lazy">
                </button>
              <?php elseif ($isVid): ?>
                <video src="<?= e($url) ?>" class="size-full object-cover" muted preload="metadata"></video>
                <span class="absolute top-2 left-2 inline-flex items-center gap-1 rounded-full bg-black/60 px-2 py-0.5 text-[10px] font-bold text-white"><?= ashwa_icon('film', 'size-3') ?> VIDEO</span>
              <?php else: ?>
                <div class="flex size-full flex-col items-center justify-center gap-2 p-3 text-center">
                  <?= ashwa_icon('file-text', 'size-8 text-muted') ?>
                  <span class="rounded-full bg-foreground/5 px-2 py-0.5 text-[10px] font-bold tracking-wide uppercase"><?= e($ext !== '' ? $ext : 'file') ?></span>
                </div>
              <?php endif; ?>
              <div class="absolute inset-x-0 bottom-0 flex gap-1 bg-gradient-to-t from-black/70 to-transparent p-2 opacity-0 transition group-hover:opacity-100">
                <?php if ($isImg): ?>
                  <button type="button" data-media-open class="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-white/95 px-2 py-1.5 text-[11px] font-bold text-black"><?= ashwa_icon('sparkles', 'size-3') ?> Edit</button>
                <?php endif; ?>
                <button type="button" data-copy-url class="inline-flex flex-1 items-center justify-center gap-1 rounded-lg bg-white/95 px-2 py-1.5 text-[11px] font-bold text-black"><?= ashwa_icon('copy', 'size-3') ?> Copy</button>
                <a href="<?= e($url) ?>" target="_blank" rel="noopener" class="inline-flex items-center justify-center rounded-lg bg-white/95 px-2 py-1.5 text-black"><?= ashwa_icon('external-link', 'size-3.5') ?></a>
              </div>
            </div>
            <div class="space-y-1 p-2.5">
              <p class="truncate text-[12px] font-semibold" title="<?= e((string)$m['name']) ?>"><?= e((string)$m['name']) ?></p>
              <p class="truncate font-mono text-[10px] text-muted"><?= e((string)$m['path']) ?></p>
              <div class="flex items-center justify-between gap-2 pt-0.5">
                <span class="truncate text-[10px] font-medium text-muted"><?= e(strtoupper($ext ?: 'FILE')) ?> · <?= e(ashwa_format_bytes(isset($m['bytes']) ? (int)$m['bytes'] : null)) ?></span>
                <form method="post" onsubmit="return confirm('Delete this file from the library?');">
                  <?= ashwa_csrf_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
                  <button type="submit" class="grid size-7 place-items-center rounded-lg text-muted transition hover:bg-red-500/10 hover:text-red-600" title="Delete"><?= ashwa_icon('trash-2', 'size-3.5') ?></button>
                </form>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>
<script>
window.ASHWA_MEDIA_EDIT = {
  csrf: <?= json_encode(ashwa_csrf_token()) ?>,
  editUrl: <?= json_encode(ashwa_web_path('api/media-edit')) ?>
};
</script>
<script src="<?= e(ashwa_asset('js/media-editor.js')) ?>" defer></script>
<script>
(function(){
  document.querySelectorAll('[data-media-item] [data-copy-url]').forEach(function(btn){
    btn.addEventListener('click', function(e){
      e.stopPropagation();
      var card = btn.closest('[data-media-item]');
      var url = card && card.getAttribute('data-url');
      if (!url) return;
      navigator.clipboard.writeText(url).then(function(){
        var prev = btn.innerHTML;
        btn.textContent = 'Copied';
        setTimeout(function(){ btn.innerHTML = prev; }, 1200);
      }).catch(function(){});
    });
  });
  document.querySelectorAll('[data-media-open]').forEach(function(btn){
    btn.addEventListener('click', function(e){
      e.preventDefault();
      e.stopPropagation();
      var card = btn.closest('[data-media-item]');
      if (!card || typeof window.ashwaOpenMediaEditor !== 'function') return;
      window.ashwaOpenMediaEditor({
        id: Number(card.getAttribute('data-id') || 0),
        url: card.getAttribute('data-url'),
        name: card.getAttribute('data-name') || 'Image',
        kind: card.getAttribute('data-kind') || 'product',
        mime: card.getAttribute('data-mime') || '',
        csrf: (window.ASHWA_MEDIA_EDIT && ASHWA_MEDIA_EDIT.csrf) || '',
        editUrl: (window.ASHWA_MEDIA_EDIT && ASHWA_MEDIA_EDIT.editUrl) || '',
        onSaved: function(){ location.reload(); }
      });
    });
  });
})();
</script>
<?php
$content = ob_get_clean();
$pageTitle = 'Media';
require ASHWA_ROOT . '/templates/layouts/seller.php';
