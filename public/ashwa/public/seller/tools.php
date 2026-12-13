<?php
declare(strict_types=1);
// Update steps must keep working while the storefront shows the maintenance page.
define('ASHWA_UPDATER', true);
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
ashwa_require_seller();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    ashwa_require_csrf();
    @set_time_limit(300);
    $action = ashwa_str($_POST['action'] ?? '', 20);
    try {
        if ($action === 'check') {
            $c = ashwa_update_check(true);
            ashwa_json(['ok' => $c['ok'], 'error' => $c['error'], 'latest' => $c['latest'], 'current' => ASHWA_VERSION, 'available' => (bool)ashwa_update_available()]);
        }
        if ($action === 'update') {
            $step = ashwa_str($_POST['step'] ?? '', 20);
            $fn = [
                'start' => 'ashwa_update_step_start', 'download' => 'ashwa_update_step_download', 'verify' => 'ashwa_update_step_verify',
                'backup' => 'ashwa_update_step_backup', 'extract' => 'ashwa_update_step_extract', 'migrate' => 'ashwa_update_step_migrate',
                'finish' => 'ashwa_update_step_finish',
            ][$step] ?? null;
            if (!$fn) {
                ashwa_json(['ok' => false, 'error' => 'Unknown step.'], 400);
            }
            try {
                ashwa_json(['ok' => true, 'step' => $step, 'data' => $fn()]);
            } catch (Throwable $e) {
                // extract/migrate roll back themselves; anything earlier just aborts.
                if (!in_array($step, ['extract', 'migrate'], true)) {
                    ashwa_update_abort($e->getMessage());
                }
                ashwa_json(['ok' => false, 'step' => $step, 'error' => $e->getMessage(), 'version' => ASHWA_VERSION], 422);
            }
        }
        ashwa_json(['ok' => false, 'error' => 'Unknown action.'], 400);
    } catch (Throwable $e) {
        ashwa_json(['ok' => false, 'error' => $e->getMessage()], 500);
    }
}

$card = ashwa_ui_card();
$check = ashwa_update_check(false);
$latest = $check['latest'] ?? null;
$available = ashwa_update_available();
$health = ashwa_site_health();
$history = ashwa_update_history(20);
$blockers = $available ? ashwa_update_blockers($available) : [];
$scoreTone = $health['score'] >= 85 ? 'good' : ($health['score'] >= 60 ? 'recommended' : 'critical');
$scoreLabel = ['good' => 'Good', 'recommended' => 'Should be improved', 'critical' => 'Needs attention'][$scoreTone];
$order = ['critical' => 0, 'recommended' => 1, 'good' => 2];
$checks = $health['checks'];
usort($checks, static fn($a, $b) => $order[$a['status']] <=> $order[$b['status']]);
$statusPill = [
    'good' => 'bg-emerald-500/10 text-emerald-700',
    'recommended' => 'bg-amber-500/10 text-amber-700',
    'critical' => 'bg-red-500/10 text-red-600',
];
$statusText = ['good' => 'Good', 'recommended' => 'Recommended', 'critical' => 'Critical'];
$histPill = ['success' => 'bg-emerald-500/10 text-emerald-700', 'rolled_back' => 'bg-amber-500/10 text-amber-700', 'failed' => 'bg-red-500/10 text-red-600'];
$histText = ['success' => 'Updated', 'rolled_back' => 'Rolled back', 'failed' => 'Failed'];
$notes = static fn(string $s): array => array_values(array_filter(array_map(static fn($l) => trim(preg_replace('/^[-*•]\s*/', '', $l)), explode("\n", $s))));
$circ = 2 * M_PI * 52;

ob_start();
?>
<div class="tl-page" data-tools data-csrf="<?= e(ashwa_csrf_token()) ?>" data-endpoint="<?= e(ashwa_url('seller/tools.php')) ?>">
  <div class="flex flex-wrap items-end justify-between gap-3">
    <div>
      <h1 class="font-display text-2xl font-extrabold tracking-tight">Tools</h1>
      <p class="mt-1 text-sm text-muted">Site health, server info and one-click Ashwa updates.</p>
    </div>
    <span class="inline-flex items-center gap-2 rounded-full border border-border bg-card px-3.5 py-1.5 text-xs font-semibold">
      <img src="<?= e(ashwa_asset('img/ashwa-mark.png')) ?>" alt="" class="size-4 rounded object-contain">
      Ashwa <span class="font-mono" data-current-version><?= e(ASHWA_VERSION) ?></span>
    </span>
  </div>

  <div class="tl-top mt-5">
    <section class="<?= e($card) ?> tl-score p-5 sm:p-6" data-health-score="<?= (int)$health['score'] ?>">
      <div class="tl-ring tl-<?= e($scoreTone) ?>">
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52" class="tl-ring-bg"/><circle cx="60" cy="60" r="52" class="tl-ring-fg" style="stroke-dasharray:<?= round($circ, 2) ?>;stroke-dashoffset:<?= round($circ * (1 - $health['score'] / 100), 2) ?>"/></svg>
        <span><b><?= (int)$health['score'] ?></b><small>/100</small></span>
      </div>
      <div class="min-w-0">
        <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase">Site health</p>
        <p class="mt-1 font-display text-xl font-extrabold tracking-tight"><?= e($scoreLabel) ?></p>
        <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
          <span class="rounded-full px-2.5 py-1 <?= $statusPill['critical'] ?>"><?= (int)$health['counts']['critical'] ?> critical</span>
          <span class="rounded-full px-2.5 py-1 <?= $statusPill['recommended'] ?>"><?= (int)$health['counts']['recommended'] ?> recommended</span>
          <span class="rounded-full px-2.5 py-1 <?= $statusPill['good'] ?>"><?= (int)$health['counts']['good'] ?> passed</span>
        </div>
      </div>
    </section>

    <section class="<?= e($card) ?> tl-update p-5 sm:p-6" data-update-card>
      <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
          <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase">Ashwa updates</p>
          <?php if ($available): ?>
            <p class="mt-1 font-display text-xl font-extrabold tracking-tight"><span class="tl-dot" aria-hidden="true"></span> Version <span class="font-mono"><?= e($available['version']) ?></span> is available</p>
            <p class="mt-1 text-sm text-muted">You have <?= e(ASHWA_VERSION) ?><?= $available['released_at'] ? ' · released ' . e(ashwa_ist((string)$available['released_at'], 'd M Y')) : '' ?></p>
          <?php else: ?>
            <p class="mt-1 font-display text-xl font-extrabold tracking-tight">You’re up to date</p>
            <p class="mt-1 text-sm text-muted">Ashwa <?= e(ASHWA_VERSION) ?> is the latest version.</p>
          <?php endif; ?>
          <p class="mt-1 text-xs text-muted" data-checked-at>
            <?= !empty($check['checked_at']) ? 'Checked ' . e(ashwa_ist((int)$check['checked_at'], 'd M, h:i A')) . ' IST' : 'Not checked yet' ?>
            <?= !empty($check['error']) ? ' · <span class="text-red-600">' . e($check['error']) . '</span>' : '' ?>
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" data-check-now class="inline-flex items-center gap-2 rounded-full border border-border px-4 py-2 text-sm font-semibold hover:bg-foreground/5"><?= ashwa_icon('refresh-cw', 'size-4') ?> <span>Check now</span></button>
          <?php if ($available): ?>
            <button type="button" data-update-now data-to="<?= e($available['version']) ?>" <?= $blockers ? 'disabled' : '' ?> class="inline-flex items-center gap-2 rounded-full bg-foreground px-5 py-2 text-sm font-bold text-background disabled:opacity-50"><?= ashwa_icon('download', 'size-4') ?> Update now</button>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($available): ?>
        <?php $lines = $notes((string)$available['changelog']); if ($lines): ?>
          <ul class="tl-notes mt-4" data-changelog>
            <?php foreach (array_slice($lines, 0, 8) as $l): ?><li><?= ashwa_icon('check', 'size-3.5') ?><span><?= e($l) ?></span></li><?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <?php if ($blockers): ?>
          <div class="mt-4 rounded-2xl bg-red-500/10 px-4 py-3 text-sm text-red-600"><?php foreach ($blockers as $b): ?><p><?= e($b) ?></p><?php endforeach; ?></div>
        <?php else: ?>
          <p class="mt-4 text-xs text-muted">A backup of the current files is made first. Photos, settings, orders and your config are never touched.</p>
        <?php endif; ?>
      <?php endif; ?>
    </section>
  </div>

  <section class="<?= e($card) ?> mt-5 p-5 sm:p-6" data-health-checks>
    <div class="flex items-center justify-between gap-3">
      <p class="font-display text-lg font-extrabold tracking-tight">Health checks</p>
      <span class="text-xs text-muted"><?= count($checks) ?> checks</span>
    </div>
    <ul class="tl-checks mt-3">
      <?php foreach ($checks as $c): ?>
        <li class="tl-check" data-check="<?= e($c['id']) ?>" data-status="<?= e($c['status']) ?>">
          <span class="tl-check-ico tl-<?= e($c['status']) ?>"><?= ashwa_icon($c['status'] === 'good' ? 'check' : ($c['status'] === 'critical' ? 'x' : 'alert-triangle'), 'size-3.5') ?></span>
          <div class="min-w-0 flex-1">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-sm font-semibold"><?= e($c['label']) ?> <span class="text-xs font-medium text-muted">· <?= e($c['group']) ?></span></p>
              <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold <?= $statusPill[$c['status']] ?>"><?= $statusText[$c['status']] ?></span>
            </div>
            <p class="mt-0.5 text-sm text-foreground/80 tl-break"><?= e($c['value']) ?></p>
            <?php if ($c['hint'] !== ''): ?><p class="mt-0.5 text-xs text-muted"><?= e($c['hint']) ?></p><?php endif; ?>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="<?= e($card) ?> mt-5 p-5 sm:p-6" data-server-info>
    <p class="font-display text-lg font-extrabold tracking-tight">Server info</p>
    <div class="mt-3 space-y-2">
      <?php foreach ($health['info'] as $group => $rows): ?>
        <details class="tl-info" <?= $group === 'Ashwa' ? 'open' : '' ?>>
          <summary><?= e($group) ?><?= ashwa_icon('chevron-down', 'size-4') ?></summary>
          <dl>
            <?php foreach ($rows as $k => $v): ?><div><dt><?= e($k) ?></dt><dd class="tl-break"><?= e($v) ?></dd></div><?php endforeach; ?>
          </dl>
        </details>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="<?= e($card) ?> mt-5 p-5 sm:p-6" data-update-history>
    <p class="font-display text-lg font-extrabold tracking-tight">Update history</p>
    <?php if (!$history): ?>
      <p class="mt-3 text-sm text-muted">No updates yet. Past upgrades show here with their changelog.</p>
    <?php else: ?>
      <ul class="tl-history mt-3">
        <?php foreach ($history as $h): $st = (string)$h['status']; ?>
          <li data-history-row="<?= e($h['to_version']) ?>" data-history-status="<?= e($st) ?>">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <p class="text-sm font-semibold"><span class="font-mono"><?= e($h['from_version']) ?></span> → <span class="font-mono"><?= e($h['to_version']) ?></span></p>
              <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold <?= $histPill[$st] ?? $statusPill['recommended'] ?>"><?= e($histText[$st] ?? $st) ?></span>
            </div>
            <p class="mt-0.5 text-xs text-muted"><?= e(ashwa_ist((string)$h['started_at'])) . ' IST' ?><?= !empty($h['migrations']) ? ' · DB: ' . e($h['migrations']) : '' ?></p>
            <?php if (!empty($h['error'])): ?><p class="mt-1 text-xs text-red-600"><?= e($h['error']) ?></p><?php endif; ?>
            <?php if (!empty($h['changelog'])): ?>
              <details class="tl-log mt-1.5"><summary>Changelog</summary><p class="whitespace-pre-line"><?= e($h['changelog']) ?></p></details>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
</div>

<div class="tl-modal" data-update-modal hidden>
  <div class="tl-modal-card" role="dialog" aria-modal="true" aria-labelledby="tl-modal-title">
    <div class="tl-orb" data-orb><span></span><span></span><span></span></div>
    <p class="text-[10px] font-bold tracking-[0.18em] text-muted uppercase" data-modal-kicker>Updating Ashwa</p>
    <h2 id="tl-modal-title" class="mt-1 font-display text-2xl font-extrabold tracking-tight" data-modal-title><span class="font-mono"><?= e(ASHWA_VERSION) ?></span> → <span class="font-mono" data-modal-to></span></h2>
    <div class="tl-bar mt-5"><span data-bar></span></div>
    <ol class="tl-steps mt-5" data-steps>
      <?php foreach ([['download', 'Downloading', 'Fetching the release from Vishnu IT'], ['verify', 'Verifying', 'Checking the sha256 fingerprint'], ['backup', 'Backing up', 'Saving a copy of your current files'], ['extract', 'Installing files', 'Store paused for shoppers for a few seconds'], ['migrate', 'Updating database', 'Running new database migrations'], ['finish', 'Finishing', 'Cleaning up and switching back on']] as [$k, $t, $d]): ?>
        <li data-step="<?= $k ?>"><span class="tl-step-ico"><i class="tl-spin"></i><?= ashwa_icon('check', 'size-3.5') ?></span><div><p class="text-sm font-semibold"><?= $t ?></p><p class="text-xs text-muted"><?= $d ?></p></div></li>
      <?php endforeach; ?>
    </ol>
    <p class="mt-4 hidden rounded-2xl px-4 py-3 text-sm" data-modal-msg></p>
    <div class="mt-5 hidden" data-modal-actions><button type="button" data-modal-close class="w-full rounded-full bg-foreground px-5 py-2.5 text-sm font-bold text-background">Done</button></div>
  </div>
</div>
<script src="<?= e(ashwa_asset('js/tools.js')) ?>" defer></script>
<?php
$content = ob_get_clean();
$pageTitle = 'Tools';
require ASHWA_ROOT . '/templates/layouts/seller.php';
