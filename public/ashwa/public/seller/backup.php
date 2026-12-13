<?php
declare(strict_types=1);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

@set_time_limit(300);

if (($_GET['download'] ?? '') !== '') {
    $path = ashwa_site_backup_path((string)$_GET['download']);
    if (!$path) {
        http_response_code(404);
        echo 'Backup not found.';
        exit;
    }
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . (string)filesize($path));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');
    readfile($path);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    $action = ashwa_str($_POST['action'] ?? '', 40);
    $ajax = ($_POST['ajax'] ?? '') === '1' || str_contains((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json');

    try {
        if ($action === 'create_step') {
            $step = ashwa_str($_POST['step'] ?? '', 20);
            $r = ashwa_site_backup_step($step);
            ashwa_json($r);
        }
        if ($action === 'delete') {
            $file = (string)($_POST['file'] ?? '');
            ashwa_site_backup_delete($file); // throws RuntimeException with clear message
            ashwa_json(['ok' => true, 'message' => 'Backup deleted.']);
        }
        if ($action === 'restore') {
            $file = (string)($_POST['file'] ?? '');
            $path = ashwa_site_backup_path($file);
            if (!$path) {
                ashwa_json(['ok' => false, 'error' => 'Backup not found.'], 404);
            }
            $r = ashwa_site_backup_restore($path, false);
            ashwa_json($r);
        }
        if ($action === 'import') {
            if (empty($_FILES['backup'])) {
                ashwa_json(['ok' => false, 'error' => 'Choose a .zip backup file.'], 400);
            }
            $r = ashwa_site_backup_import_upload($_FILES['backup']);
            ashwa_json($r);
        }
        if ($action === 'import_restore') {
            // Upload + restore in one go (fresh Ashwa migrate flow)
            if (empty($_FILES['backup'])) {
                ashwa_json(['ok' => false, 'error' => 'Choose a .zip backup file.'], 400);
            }
            $imp = ashwa_site_backup_import_upload($_FILES['backup']);
            $path = ashwa_site_backup_path((string)$imp['file']);
            if (!$path) {
                ashwa_json(['ok' => false, 'error' => 'Import saved but file missing.'], 500);
            }
            $r = ashwa_site_backup_restore($path, false);
            $r['imported_file'] = $imp['file'];
            ashwa_json($r);
        }
        if ($action === 'list') {
            $list = array_map(static function (array $b): array {
                return [
                    'file' => $b['file'],
                    'bytes' => $b['bytes'],
                    'size' => ashwa_fmt_bytes((float)$b['bytes']),
                    'label' => $b['label'],
                    'mtime' => $b['mtime'],
                ];
            }, ashwa_site_backup_list());
            ashwa_json(['ok' => true, 'backups' => $list]);
        }
        ashwa_json(['ok' => false, 'error' => 'Unknown action.'], 400);
    } catch (Throwable $e) {
        if ($ajax) {
            ashwa_json(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        ashwa_flash('error', $e->getMessage());
        ashwa_redirect(ashwa_url('seller/backup.php'));
    }
}

$backups = ashwa_site_backup_list();
$card = ashwa_ui_card();
$siteUrl = defined('ASHWA_SITE_URL') ? (string)ASHWA_SITE_URL : ashwa_base_url();

ob_start();
?>
<div
  class="bk-page space-y-5"
  data-backup
  data-csrf="<?= e(ashwa_csrf_token()) ?>"
  data-endpoint="<?= e(ashwa_url('seller/backup.php')) ?>"
  data-download-base="<?= e(ashwa_url('seller/backup.php?download=')) ?>"
  data-site-url="<?= e($siteUrl) ?>"
>
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase">System</p>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Backup</h1>
      <p class="mt-1 max-w-xl text-sm text-muted">Full store package — database + photos. Move to another Ashwa without touching that install’s DB password or config.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <button type="button" data-bk-import class="<?= e(ashwa_ui_btn_light()) ?> !py-2.5 !px-4 text-sm">
        <?= ashwa_icon('upload', 'size-4') ?> Import ZIP
      </button>
      <button type="button" data-bk-create class="<?= e(ashwa_ui_btn_dark()) ?> !py-2.5 !px-5 text-sm">
        <?= ashwa_icon('archive', 'size-4') ?> Create backup
      </button>
    </div>
  </div>

  <?= ashwa_seller_flash() ?>

  <div class="<?= e($card) ?> overflow-hidden" style="background:linear-gradient(135deg,#fff 0%,#f7f8fb 55%,#eef2ff 100%);">
    <div class="grid gap-5 p-5 sm:grid-cols-[1.2fr_.8fr] sm:items-center">
      <div>
        <div class="inline-flex items-center gap-2 rounded-full border border-border bg-white/80 px-3 py-1 text-[11px] font-semibold text-muted">
          <?= ashwa_icon('shield-check', 'size-3.5 text-emerald-600') ?>
          Config &amp; DB connection stay on this machine
        </div>
        <h2 class="mt-3 font-display text-xl font-extrabold tracking-tight text-[#111]">All-in-One style migrate</h2>
        <p class="mt-1.5 text-sm leading-relaxed text-muted">Products, orders, customers, media, News, pages, storefront, coupons, reviews — packed as one ZIP. Restore here, or import on a fresh Ashwa and we remap URLs automatically.</p>
        <ul class="mt-3 grid gap-1.5 text-sm text-[#333] sm:grid-cols-2">
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-emerald-500"></span>Includes uploads + full DB</li>
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-emerald-500"></span>URL remap on restore</li>
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-amber-500"></span>Never overwrites config.php</li>
          <li class="flex gap-2"><span class="mt-1.5 size-1.5 shrink-0 rounded-full bg-amber-500"></span>Stored outside web root</li>
        </ul>
      </div>
      <div class="rounded-2xl border border-border bg-white/90 p-4 text-sm shadow-sm">
        <p class="text-[10px] font-bold tracking-[0.16em] text-muted uppercase">This install</p>
        <p class="mt-1 font-mono text-xs break-all text-[#111]"><?= e($siteUrl) ?></p>
        <div class="mt-3">
          <div class="rounded-xl bg-[#f6f7f9] px-3 py-2.5">
            <p class="text-[10px] font-semibold text-muted uppercase">Backups on this server</p>
            <p class="font-display text-lg font-extrabold" data-bk-count><?= count($backups) ?></p>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="<?= e($card) ?> p-5">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div>
        <h2 class="font-display text-lg font-extrabold tracking-tight">Your backups</h2>
        <p class="text-sm text-muted">Download to keep offline · Restore replaces store content on this install</p>
      </div>
    </div>

    <div class="mt-4" data-bk-list>
      <?php if (!$backups): ?>
        <div class="bk-empty rounded-2xl border border-dashed border-border px-5 py-10 text-center" data-bk-empty>
          <div class="mx-auto mb-3 grid size-12 place-items-center rounded-full bg-foreground/[.04] text-muted"><?= ashwa_icon('hard-drive', 'size-6') ?></div>
          <p class="font-semibold">No backups yet</p>
          <p class="mt-1 text-sm text-muted">Create one before big catalog changes or before moving hosts.</p>
          <button type="button" data-bk-create-empty class="mt-4 <?= e(ashwa_ui_btn_dark()) ?> !py-2.5 !px-5 text-sm"><?= ashwa_icon('archive', 'size-4') ?> Create first backup</button>
        </div>
      <?php else: ?>
        <ul class="divide-y divide-border rounded-2xl border border-border overflow-hidden" data-bk-ul>
          <?php foreach ($backups as $b): ?>
            <li class="bk-row flex flex-wrap items-center gap-3 bg-card px-4 py-3.5" data-file="<?= e($b['file']) ?>">
              <div class="grid size-10 shrink-0 place-items-center rounded-xl bg-foreground/[.04]"><?= ashwa_icon('archive', 'size-5') ?></div>
              <div class="min-w-0 flex-1">
                <p class="truncate text-sm font-semibold"><?= e($b['file']) ?></p>
                <p class="text-xs text-muted"><?= e($b['label']) ?> · <?= e(ashwa_fmt_bytes((float)$b['bytes'])) ?></p>
              </div>
              <div class="flex flex-wrap gap-1.5">
                <a class="bk-chip" href="<?= e(ashwa_url('seller/backup.php?download=' . rawurlencode($b['file']))) ?>"><?= ashwa_icon('download', 'size-3.5') ?> Download</a>
                <button type="button" class="bk-chip" data-bk-restore="<?= e($b['file']) ?>"><?= ashwa_icon('rotate-ccw', 'size-3.5') ?> Restore</button>
                <button type="button" class="bk-chip bk-chip-danger" data-bk-delete="<?= e($b['file']) ?>"><?= ashwa_icon('trash-2', 'size-3.5') ?> Delete</button>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>

  <details class="<?= e($card) ?> p-5">
    <summary class="cursor-pointer list-none font-semibold flex items-center justify-between gap-2">
      <span>What’s included / excluded</span>
      <span class="text-xs font-normal text-muted">Tap to expand</span>
    </summary>
    <div class="mt-4 grid gap-4 text-sm sm:grid-cols-2">
      <div>
        <p class="text-[10px] font-bold tracking-[0.14em] text-emerald-700 uppercase">Included</p>
        <ul class="mt-2 space-y-1 text-muted">
          <li>All database tables (products, orders, customers, news, reviews…)</li>
          <li>Media library files in <code class="text-xs">uploads/</code></li>
          <li>Storefront, pages, settings stored in the DB</li>
          <li>Payment / SMTP keys that live in options (content secrets)</li>
        </ul>
      </div>
      <div>
        <p class="text-[10px] font-bold tracking-[0.14em] text-amber-700 uppercase">Never included</p>
        <ul class="mt-2 space-y-1 text-muted">
          <li><code class="text-xs">config/ashwa-config.php</code> — DB host, password, AUTH_KEY, fleet URLs</li>
          <li>PHP sessions &amp; remember-me tokens (cleared on restore)</li>
          <li>Update packages, mail outbox, nested backups</li>
          <li>Executable scripts inside uploads</li>
        </ul>
      </div>
    </div>
  </details>
</div>

<!-- Create progress -->
<div class="tl-modal" data-bk-modal="create" hidden>
  <div class="tl-modal-card" role="dialog" aria-modal="true" aria-labelledby="bk-create-title">
    <div class="tl-orb" data-bk-orb><span></span><span></span><span></span></div>
    <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase" data-bk-kicker>Creating backup</p>
    <h2 id="bk-create-title" class="mt-1 font-display text-2xl font-extrabold tracking-tight" data-bk-title>Packing your store</h2>
    <div class="tl-bar mt-5"><span data-bk-bar></span></div>
    <ol class="tl-steps mt-5">
      <li data-step="prepare"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Prepare</p><p class="text-xs text-muted">Safe workspace outside the web root</p></div></li>
      <li data-step="database"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Database</p><p class="text-xs text-muted">Export every Ashwa table</p></div></li>
      <li data-step="uploads"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Photos &amp; media</p><p class="text-xs text-muted">Copy uploads into the package</p></div></li>
      <li data-step="package"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">ZIP package</p><p class="text-xs text-muted">Seal &amp; save to backup library</p></div></li>
    </ol>
    <p class="mt-4 hidden rounded-2xl px-4 py-3 text-sm" data-bk-msg></p>
    <div class="mt-5 hidden grid gap-2" data-bk-actions>
      <a href="#" class="inline-flex w-full items-center justify-center gap-2 rounded-full border border-border px-5 py-2.5 text-sm font-semibold" data-bk-dl>Download ZIP</a>
      <button type="button" class="w-full rounded-full bg-foreground px-5 py-2.5 text-sm font-bold text-background" data-bk-close>Done</button>
    </div>
  </div>
</div>

<!-- Restore confirm -->
<div class="tl-modal" data-bk-modal="restore-warn" hidden>
  <div class="tl-modal-card" role="dialog" aria-modal="true">
    <div class="mb-4 grid size-12 place-items-center rounded-full bg-amber-500/15 text-amber-700"><?= ashwa_icon('alert-triangle', 'size-6') ?></div>
    <p class="text-[10px] font-bold tracking-[0.18em] text-amber-700/80 uppercase">Replace store content</p>
    <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight">Restore this backup?</h2>
    <p class="mt-3 text-sm leading-relaxed text-muted">Everything in the database and media library will be replaced with <span class="font-semibold text-foreground" data-bk-restore-name></span>. Your <span class="font-semibold text-foreground">config.php / DB password stay</span>. Current seller session may need a fresh login.</p>
    <div class="mt-5 grid gap-2 sm:grid-cols-2">
      <button type="button" data-bk-restore-cancel class="rounded-full border border-border px-5 py-2.5 text-sm font-semibold">Cancel</button>
      <button type="button" data-bk-restore-confirm class="rounded-full bg-red-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-red-700">Replace &amp; restore</button>
    </div>
  </div>
</div>

<!-- Restore / import progress -->
<div class="tl-modal" data-bk-modal="restore" hidden>
  <div class="tl-modal-card" role="dialog" aria-modal="true">
    <div class="tl-orb" data-bk-orb-restore><span></span><span></span><span></span></div>
    <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase" data-bk-kicker-restore>Restoring</p>
    <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight" data-bk-title-restore>Putting your store back</h2>
    <div class="tl-bar mt-5"><span data-bk-bar-restore style="width:18%"></span></div>
    <ol class="tl-steps mt-5">
      <li data-rstep="validate" class="is-active"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Validate package</p><p class="text-xs text-muted">Manifest + safe paths</p></div></li>
      <li data-rstep="database"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Restore database</p><p class="text-xs text-muted">Keep this install’s connection</p></div></li>
      <li data-rstep="remap"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Remap URLs</p><p class="text-xs text-muted">Old site → this Ashwa URL</p></div></li>
      <li data-rstep="media"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold">Restore media</p><p class="text-xs text-muted">Photos into uploads/</p></div></li>
    </ol>
    <p class="mt-4 hidden rounded-2xl px-4 py-3 text-sm" data-bk-msg-restore></p>
    <div class="mt-5 hidden" data-bk-actions-restore>
      <button type="button" class="w-full rounded-full bg-foreground px-5 py-2.5 text-sm font-bold text-background" data-bk-close-restore>Done</button>
    </div>
  </div>
</div>

<!-- Import picker -->
<div class="tl-modal" data-bk-modal="import" hidden>
  <div class="tl-modal-card" role="dialog" aria-modal="true">
    <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase">Import</p>
    <h2 class="mt-1 font-display text-2xl font-extrabold tracking-tight">Bring a backup ZIP</h2>
    <p class="mt-2 text-sm text-muted">From another Ashwa or an offline copy. We validate the package, then you can restore.</p>
    <label class="mt-5 flex cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl border border-dashed border-border bg-background px-4 py-8 text-center transition hover:border-foreground/30">
      <span class="grid size-12 place-items-center rounded-full bg-foreground/[.05]"><?= ashwa_icon('upload', 'size-6') ?></span>
      <span class="text-sm font-semibold">Drop or choose <span class="text-accent">.zip</span></span>
      <span class="text-xs text-muted">Max 512 MB · Ashwa site backup only</span>
      <input type="file" accept=".zip,application/zip" class="sr-only" data-bk-file>
    </label>
    <p class="mt-3 hidden text-sm font-medium" data-bk-file-name></p>
    <label class="mt-4 flex items-start gap-3 rounded-2xl border border-border px-4 py-3 text-sm">
      <input type="checkbox" data-bk-import-restore class="mt-1 size-4 rounded border-border">
      <span><span class="font-semibold">Restore immediately</span><span class="mt-0.5 block text-xs text-muted">After import, replace this store’s content (config stays).</span></span>
    </label>
    <p class="mt-3 hidden rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600" data-bk-import-err></p>
    <div class="mt-5 grid gap-2 sm:grid-cols-2">
      <button type="button" data-bk-import-cancel class="rounded-full border border-border px-5 py-2.5 text-sm font-semibold">Cancel</button>
      <button type="button" data-bk-import-go class="rounded-full bg-foreground px-5 py-2.5 text-sm font-bold text-background disabled:opacity-40" disabled>Import</button>
    </div>
  </div>
</div>

<!-- Delete confirm -->
<div class="tl-modal" data-bk-modal="delete" hidden>
  <div class="tl-modal-card" role="dialog" aria-modal="true">
    <h2 class="font-display text-xl font-extrabold tracking-tight">Delete backup?</h2>
    <p class="mt-2 text-sm text-muted">Remove <span class="font-semibold text-foreground" data-bk-delete-name></span> from this server. Downloads you already saved are fine.</p>
    <p class="mt-3 hidden rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600" data-bk-delete-err></p>
    <div class="mt-5 grid gap-2 sm:grid-cols-2">
      <button type="button" data-bk-delete-cancel class="rounded-full border border-border px-5 py-2.5 text-sm font-semibold">Cancel</button>
      <button type="button" data-bk-delete-confirm class="rounded-full bg-red-600 px-5 py-2.5 text-sm font-bold text-white">Delete</button>
    </div>
  </div>
</div>

<script src="<?= e(ashwa_asset('js/backup.js')) ?>" defer></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Backup';
require ASHWA_ROOT . '/templates/layouts/seller.php';
