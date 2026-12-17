<?php
/** @var string $content */
$user = ashwa_current_user();
$store = ashwa_store_settings();
$logo = ashwa_media_url($store['logo'] ?? null);
$initials = strtoupper(mb_substr(preg_replace('/\s+/', '', $store['name'] ?: 'AS'), 0, 2));
$userInitials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice(preg_split('/\s+/', trim($user['name'] ?? 'U')) ?: ['U'], 0, 2))));
$userAvatar = ashwa_media_url($user['avatar'] ?? null);
$newOrders = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('orders') . "` WHERE status='new'")['n'] ?? 0);
$pendingReviews = ashwa_count_pending_reviews();
$pendingComments = function_exists('ashwa_count_pending_comments') ? ashwa_count_pending_comments() : 0;
try {
    ashwa_update_check(false);
} catch (Throwable) {
}
// Fleet heartbeat / scheduled auto-update (throttled; never blocks the seller UI hard)
try {
    ashwa_fleet_tick(false);
} catch (Throwable) {
}
$updateDot = ashwa_update_available() !== null;
$uid = (string)ashwa_option('store_uid', 'ASHWA');

$navGroups = [
  [
    'title' => 'Main',
    'items' => [
      ['href' => 'index.php', 'label' => 'Dashboard', 'icon' => 'home'],
      ['href' => 'orders.php', 'label' => 'Orders', 'icon' => 'shopping-bag', 'badge' => 'orders'],
      ['href' => 'customers.php', 'label' => 'Customers', 'icon' => 'user'],
      ['href' => 'sales.php', 'label' => 'Sales & reports', 'icon' => 'bar-chart-3'],
      ['href' => 'pages.php', 'label' => 'Pages', 'icon' => 'file'],
      ['href' => 'posts.php', 'label' => 'Blog & News', 'icon' => 'file-text'],
      ['href' => 'post-categories.php', 'label' => 'Blog categories', 'icon' => 'layout-grid'],
      ['href' => 'comments.php', 'label' => 'Comments', 'icon' => 'message-circle', 'badge' => 'comments'],
      ['href' => 'media.php', 'label' => 'Media', 'icon' => 'images'],
    ],
  ],
  [
    'title' => 'Catalog',
    'items' => [
      ['href' => 'products.php', 'label' => 'Products', 'icon' => 'package'],
      ['href' => 'categories.php', 'label' => 'Categories', 'icon' => 'layout-grid'],
      ['href' => 'attributes.php', 'label' => 'Attributes', 'icon' => 'tags'],
      ['href' => 'coupons.php', 'label' => 'Coupons', 'icon' => 'ticket-percent'],
      ['href' => 'reviews.php', 'label' => 'Reviews', 'icon' => 'message-circle', 'badge' => 'reviews'],
      ['href' => 'shipping.php', 'label' => 'Shipping', 'icon' => 'truck'],
      ['href' => 'invoices.php', 'label' => 'Invoices', 'icon' => 'file-text'],
      ['href' => 'storefront.php', 'label' => 'Storefront', 'icon' => 'palette'],
    ],
  ],
  [
    'title' => 'System',
    'items' => [
      [
        'label' => 'Appearance',
        'icon' => 'paintbrush',
        'children' => [
          ['href' => 'appearance-site.php', 'label' => 'Overview'],
          ['href' => 'appearance-theme-library.php', 'label' => 'Themes'],
          ['href' => 'appearance-customize.php', 'label' => 'Customize'],
          ['href' => 'appearance-plugins.php', 'label' => 'Plugins'],
          ['href' => 'appearance-general.php', 'label' => 'General'],
          ['href' => 'appearance-header.php', 'label' => 'Header'],
          ['href' => 'appearance-footer.php', 'label' => 'Footer'],
          ['href' => 'appearance-menus.php', 'label' => 'Menus'],
          ['href' => 'appearance-code.php', 'label' => 'Code & CSS'],
          ['href' => 'appearance-theme-editor.php', 'label' => 'Edit code'],
        ],
      ],
      ['href' => 'profile.php', 'label' => 'My profile', 'icon' => 'user'],
      ['href' => 'billing.php', 'label' => 'Plan & billing', 'icon' => 'credit-card'],
      ['href' => 'settings.php', 'label' => 'Settings', 'icon' => 'settings'],
      ['href' => 'backup.php', 'label' => 'Backup', 'icon' => 'archive'],
      ['href' => 'tools.php', 'label' => 'Tools', 'icon' => 'wrench', 'dot' => 'update'],
    ],
  ],
];
$nav = [];
foreach ($navGroups as $g) {
  foreach ($g['items'] as $n) {
    if (!empty($n['children']) && is_array($n['children'])) {
      foreach ($n['children'] as $ch) {
        $nav[] = $ch + ['icon' => $n['icon'] ?? 'paintbrush'];
      }
    } else {
      $nav[] = $n;
    }
  }
}
$bottom = ['index.php', 'products.php', 'orders.php', 'sales.php'];
$navFile = static function (string $href): string {
  $path = parse_url($href, PHP_URL_PATH);
  return basename(is_string($path) && $path !== '' ? $path : $href);
};
$moreHrefs = array_values(array_unique(array_filter(array_map(static fn($n) => $navFile((string)($n['href'] ?? '')), $nav), static fn($h) => $h !== '' && !in_array($h, $bottom, true))));
$here = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$active = static function (string $href) use ($here, $navFile): bool {
  $file = $navFile($href);
  $fileMatch = $here === $file || ($file === 'index.php' && ($here === '' || $here === 'index.php'));
  if (!$fileMatch) {
    return false;
  }
  $query = parse_url($href, PHP_URL_QUERY);
  if (!is_string($query) || $query === '') {
    return true;
  }
  parse_str($query, $want);
  foreach ($want as $k => $v) {
    $got = (string)($_GET[$k] ?? ($k === 'tab' && $file === 'settings.php' ? 'profile' : ''));
    if ($got !== (string)$v) {
      return false;
    }
  }
  return true;
};
$appearHrefs = ['appearance-themes.php', 'appearance-theme-library.php', 'appearance-plugins.php', 'appearance-general.php', 'appearance-site.php', 'appearance-header.php', 'appearance-footer.php', 'appearance-menus.php', 'appearance-code.php', 'appearance-theme-editor.php'];
$appearOpen = in_array($here, $appearHrefs, true);
$storeUrl = ashwa_url();
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Seller') ?> · Ashwa</title>
  <link rel="icon" href="<?= e(ashwa_asset('img/ashwa-mark.png')) ?>" type="image/png">
  <link rel="apple-touch-icon" href="<?= e(ashwa_asset('img/apple-touch-icon.png')) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= e(ashwa_asset('css/vishnuit-tw.css')) ?>">
  <link rel="stylesheet" href="<?= e(ashwa_asset('css/ashwa-extras.css')) ?>">
</head>
<body class="bg-[#f6f7fb] text-foreground antialiased">
<div class="min-h-dvh bg-[#f6f7fb]">
  <aside class="fixed inset-y-0 left-0 z-40 hidden h-dvh w-64 flex-col border-r border-border bg-card lg:flex">
    <div class="flex items-center gap-3 border-b border-border px-4 py-4">
      <span class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-background text-xs font-bold">
        <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="size-full object-contain p-1"><?php else: ?><?= e($initials) ?><?php endif; ?>
      </span>
      <div class="min-w-0">
        <p class="truncate font-display font-bold"><?= e($store['name']) ?></p>
        <p class="truncate text-xs text-muted">@<?= e($store['handle']) ?> · Free</p>
        <button type="button" data-uid-chip title="Your store ID — tap to copy" data-uid="<?= e($uid) ?>" class="mt-1 inline-flex items-center gap-1.5 rounded-full border border-border bg-background px-2.5 py-1 font-mono text-[11px] font-semibold text-muted transition hover:text-foreground">
          <span class="font-sans text-[10px] tracking-wider">ID</span><span data-uid-label><?= e($uid) ?></span>
        </button>
      </div>
    </div>
    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 py-2">
      <?php foreach ($navGroups as $g): ?>
        <div class="mb-3">
          <p class="px-3 pt-2 pb-1.5 text-[10px] font-bold tracking-[2px] text-muted/70 uppercase"><?= e($g['title']) ?></p>
          <?php foreach ($g['items'] as $n):
            if (!empty($n['children']) && is_array($n['children'])):
              $childOn = false;
              foreach ($n['children'] as $ch) {
                if ($active($ch['href'] ?? '')) { $childOn = true; break; }
              }
              $open = $childOn || (($n['label'] ?? '') === 'Appearance' && $appearOpen);
          ?>
            <div class="mb-0.5" data-nav-accordion <?= $open ? 'data-open' : '' ?>>
              <button type="button" data-nav-acc-btn class="flex w-full items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition <?= $open ? 'bg-foreground/5 text-foreground' : 'text-muted hover:bg-foreground/5 hover:text-foreground' ?>">
                <?= ashwa_icon($n['icon'] ?? 'paintbrush', 'size-4') ?>
                <span class="flex-1 text-left"><?= e($n['label']) ?></span>
                <?= ashwa_icon('chevron-down', 'size-3.5 transition ' . ($open ? 'rotate-180' : '')) ?>
              </button>
              <div class="mt-0.5 space-y-0.5 pl-3 <?= $open ? '' : 'hidden' ?>" data-nav-acc-panel>
                <?php foreach ($n['children'] as $ch):
                  $on = $active($ch['href'] ?? '');
                ?>
                  <a href="<?= e(ashwa_url('seller/' . $ch['href'])) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2 text-[13px] font-medium transition <?= $on ? 'bg-accent text-white shadow-md shadow-accent/25' : 'text-muted hover:bg-foreground/5 hover:text-foreground' ?>">
                    <span class="flex-1"><?= e($ch['label']) ?></span>
                  </a>
                <?php endforeach; ?>
              </div>
            </div>
          <?php else:
            $on = $active($n['href'] ?? '');
            $badgeN = match ($n['badge'] ?? '') {
              'orders' => $newOrders,
              'reviews' => $pendingReviews,
              'comments' => $pendingComments,
              default => 0,
            };
          ?>
            <a href="<?= e(ashwa_url('seller/' . $n['href'])) ?>" class="flex items-center gap-3 rounded-xl px-3 py-2 text-sm font-medium transition <?= $on ? 'bg-accent text-white shadow-md shadow-accent/25' : 'text-muted hover:bg-foreground/5 hover:text-foreground' ?>">
              <?= ashwa_icon($n['icon'], 'size-4') ?>
              <span class="flex-1"><?= e($n['label']) ?></span>
              <?php if (!empty($n['badge']) && $badgeN > 0): ?>
                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold <?= $on ? 'bg-white text-accent' : 'bg-red-500 text-white' ?>"><?= $badgeN ?></span>
              <?php endif; ?>
              <?php if (($n['dot'] ?? '') === 'update' && $updateDot): ?>
                <span class="tl-nav-dot <?= $on ? 'is-on' : '' ?>" data-update-dot title="Update available"></span>
              <?php endif; ?>
            </a>
          <?php endif; endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <div class="space-y-0.5 border-t border-border p-3">
      <a href="<?= e($storeUrl) ?>" target="_blank" rel="noopener" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-muted hover:bg-foreground/5 hover:text-foreground"><?= ashwa_icon('external-link', 'size-4') ?> View my store</a>
      <form method="post" action="<?= e(ashwa_url('seller/logout.php')) ?>"><?= ashwa_csrf_field() ?><button type="submit" class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm text-muted hover:bg-red-500/10 hover:text-red-500"><?= ashwa_icon('log-out', 'size-4') ?> Log out</button></form>
    </div>
  </aside>

  <div class="lg:pl-64">
    <header data-seller-topbar class="ashwa-seller-topbar sticky top-0 flex h-16 items-center justify-between gap-3 border-b border-border bg-card px-4 md:px-8">
      <div class="flex min-w-0 items-center gap-3 lg:hidden">
        <span class="grid size-10 shrink-0 place-items-center overflow-hidden rounded-xl border border-border bg-background text-xs font-bold">
          <?php if ($logo): ?><img src="<?= e($logo) ?>" alt="" class="size-full object-contain p-1"><?php else: ?><?= e($initials) ?><?php endif; ?>
        </span>
        <div class="min-w-0">
          <p class="truncate font-display text-[15px] font-bold"><?= e($store['name']) ?></p>
          <p class="truncate text-[11px] text-muted">Free plan · <span class="font-mono"><?= e($uid) ?></span></p>
        </div>
      </div>
      <div class="relative hidden items-center gap-2 lg:flex">
        <img src="<?= e(ashwa_asset('img/ashwa-mark.png')) ?>" alt="Ashwa" class="size-8 rounded-lg object-contain">
        <span class="font-display text-sm font-extrabold tracking-tight">Ashwa</span>
      </div>
      <div class="flex items-center gap-2">
        <button type="button" data-uid-chip title="Your store ID — tap to copy" data-uid="<?= e($uid) ?>" class="hidden items-center gap-1.5 rounded-full border border-border bg-background px-2.5 py-1 font-mono text-[11px] font-semibold text-muted transition hover:text-foreground md:inline-flex">
          <span class="font-sans text-[10px] tracking-wider">ID</span><span data-uid-label><?= e($uid) ?></span>
        </button>
        <a href="<?= e($storeUrl) ?>" target="_blank" rel="noopener" class="hidden items-center gap-1.5 rounded-full border border-border px-3.5 py-2 text-sm font-semibold sm:inline-flex"><?= ashwa_icon('external-link', 'size-4') ?> View store</a>
        <a href="<?= e(ashwa_url('seller/profile.php')) ?>" title="My profile" class="grid size-9 shrink-0 place-items-center overflow-hidden rounded-full bg-accent text-xs font-bold text-white ring-2 ring-accent/20 transition hover:ring-accent/40">
          <?php if ($userAvatar): ?><img src="<?= e($userAvatar) ?>" alt="" class="size-full object-cover"><?php else: ?><?= e($userInitials) ?><?php endif; ?>
        </a>
      </div>
    </header>
    <main class="mx-auto max-w-6xl px-4 pt-5 pb-28 md:px-8 md:pt-8 lg:pb-12">
      <?php if ($m = ashwa_flash('ok')): ?><div class="ashwa-flash ashwa-flash-ok" role="status"><p><?= e($m) ?></p><button type="button" class="ashwa-flash-x" aria-label="Dismiss">✕</button></div><?php endif; ?>
      <?php if ($m = ashwa_flash('warn')): ?><div class="ashwa-flash ashwa-flash-warn" role="status"><p><?= e($m) ?></p><button type="button" class="ashwa-flash-x" aria-label="Dismiss">✕</button></div><?php endif; ?>
      <?php
        $errFlash = ashwa_flash('error');
        // Never show the unauthenticated gate message on a page that already passed ashwa_require_seller().
        if ($errFlash && $errFlash !== 'Please sign in to continue.'):
      ?>
        <div class="ashwa-flash ashwa-flash-err" role="alert"><p><?= e($errFlash) ?></p><button type="button" class="ashwa-flash-x" aria-label="Dismiss">✕</button></div>
      <?php endif; ?>
      <?= $content ?>
    </main>
  </div>

  <nav class="ashwa-sbar fixed inset-x-0 bottom-0 z-40 border-t border-border bg-card/95 px-1 pt-1.5 pb-[max(8px,env(safe-area-inset-bottom))] backdrop-blur lg:hidden" aria-label="Seller">
    <div class="ashwa-sbar-inner grid grid-cols-5">
      <?php foreach ($nav as $n): if (!in_array($n['href'], $bottom, true)) continue; $on = $active($n['href']); $badgeN = ($n['badge'] ?? '') === 'orders' ? $newOrders : (($n['badge'] ?? '') === 'reviews' ? $pendingReviews : 0); ?>
        <a href="<?= e(ashwa_url('seller/' . $n['href'])) ?>" <?= $on ? 'aria-current="page"' : '' ?> class="ashwa-sbar-item relative flex flex-col items-center gap-0.5 rounded-2xl py-1.5 text-[10.5px] font-semibold <?= $on ? 'is-on text-accent' : 'text-muted' ?>">
          <?= ashwa_icon($n['icon'], 'size-5') ?><?= e(explode(' ', $n['label'])[0]) ?>
          <?php if (!empty($n['badge']) && $badgeN > 0): ?><span class="absolute top-0 right-[22%] rounded-full bg-red-500 px-1.5 text-[9px] text-white"><?= $badgeN ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <button type="button" data-seller-more aria-haspopup="dialog" aria-expanded="false" class="ashwa-sbar-item relative flex flex-col items-center gap-0.5 rounded-2xl py-1.5 text-[10.5px] font-semibold <?= in_array($here, $moreHrefs, true) ? 'is-on text-accent' : 'text-muted' ?>">
        <?= ashwa_icon('more-horizontal', 'size-5') ?>More
        <?php if ($pendingReviews + $pendingComments > 0): ?><span class="absolute top-0 right-[22%] rounded-full bg-red-500 px-1.5 text-[9px] text-white"><?= $pendingReviews + $pendingComments ?></span><?php elseif ($updateDot): ?><span class="tl-nav-dot tl-nav-dot-abs" title="Update available"></span><?php endif; ?>
      </button>
    </div>
  </nav>

  <?php
    // The More sheet: everything that isn't in the bottom bar, as tiles grouped like the sidebar.
    $appearIcons = [
      'appearance-site.php' => 'layout-dashboard', 'appearance-theme-library.php' => 'palette',
      'appearance-customize.php' => 'sliders-horizontal', 'appearance-plugins.php' => 'unplug',
      'appearance-general.php' => 'settings-2', 'appearance-header.php' => 'app-window',
      'appearance-footer.php' => 'layout-grid', 'appearance-menus.php' => 'menu',
      'appearance-code.php' => 'code', 'appearance-theme-editor.php' => 'pencil',
    ];
    $moreGroups = [];
    foreach ($navGroups as $g) {
      $plain = [];
      foreach ($g['items'] as $n) {
        if (!empty($n['children']) && is_array($n['children'])) {
          $kids = [];
          foreach ($n['children'] as $ch) {
            $kids[] = $ch + ['icon' => $appearIcons[$navFile($ch['href'] ?? '')] ?? ($n['icon'] ?? 'paintbrush')];
          }
          $moreGroups[] = ['title' => $n['label'], 'items' => $kids];
          continue;
        }
        if (in_array($n['href'] ?? '', $bottom, true)) continue;
        $plain[] = $n;
      }
      if ($plain) {
        $moreGroups[] = ['title' => $g['title'] === 'System' ? 'Account & system' : $g['title'], 'items' => $plain];
      }
    }
    // Store pages first, then catalog, account, and the long Appearance list last.
    usort($moreGroups, static fn($a, $b) => (int)($a['title'] === 'Appearance') <=> (int)($b['title'] === 'Appearance'));
  ?>
  <div data-seller-more-sheet hidden class="ashwa-more lg:hidden" role="dialog" aria-modal="true" aria-labelledby="ashwa-more-title">
    <div class="ashwa-more-panel">
      <div class="ashwa-more-head">
        <span class="ashwa-more-grip" aria-hidden="true"></span>
        <div class="min-w-0 flex-1">
          <p id="ashwa-more-title" class="ashwa-more-title">Menu</p>
          <p class="ashwa-more-sub"><?= e($store['name']) ?></p>
        </div>
        <button type="button" data-seller-more-close aria-label="Close menu" class="ashwa-more-x"><?= ashwa_icon('x', 'size-4') ?></button>
      </div>
      <label class="ashwa-more-search">
        <?= ashwa_icon('search', 'size-4') ?>
        <input type="search" data-more-search placeholder="Search the menu" autocomplete="off" enterkeyhint="search" aria-label="Search the menu">
      </label>
      <div class="ashwa-more-body">
        <?php foreach ($moreGroups as $g): ?>
          <section class="ashwa-more-group" data-more-group>
            <p class="ashwa-more-label"><?= e($g['title']) ?></p>
            <div class="ashwa-more-grid">
              <?php foreach ($g['items'] as $n):
                $on = $active($n['href'] ?? '');
                $badgeN = match ($n['badge'] ?? '') {
                  'orders' => $newOrders,
                  'reviews' => $pendingReviews,
                  'comments' => $pendingComments,
                  default => 0,
                };
              ?>
                <a href="<?= e(ashwa_url('seller/' . $n['href'])) ?>" data-more-item data-label="<?= e(strtolower($g['title'] . ' ' . $n['label'])) ?>" class="ashwa-more-tile<?= $on ? ' is-on' : '' ?>" <?= $on ? 'aria-current="page"' : '' ?>>
                  <span class="ashwa-more-ico"><?= ashwa_icon($n['icon'] ?? 'layout-grid', 'size-5') ?></span>
                  <span class="ashwa-more-name"><?= e($n['label']) ?></span>
                  <?php if ($badgeN > 0): ?><span class="ashwa-more-badge"><?= $badgeN ?></span><?php endif; ?>
                  <?php if (($n['dot'] ?? '') === 'update' && $updateDot): ?><span class="tl-nav-dot ashwa-more-dot" data-update-dot title="Update available"></span><?php endif; ?>
                </a>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
        <p class="ashwa-more-empty" data-more-empty hidden>Nothing matches. Try another word.</p>
      </div>
      <div class="ashwa-more-foot">
        <a href="<?= e($storeUrl) ?>" target="_blank" rel="noopener" class="ashwa-more-btn"><?= ashwa_icon('external-link', 'size-4') ?>View my store</a>
        <form method="post" action="<?= e(ashwa_url('seller/logout.php')) ?>"><?= ashwa_csrf_field() ?><button type="submit" class="ashwa-more-btn is-danger"><?= ashwa_icon('log-out', 'size-4') ?>Log out</button></form>
      </div>
    </div>
  </div>
</div>
<script>
(() => {
  const sheet = document.querySelector('[data-seller-more-sheet]');
  const opener = document.querySelector('[data-seller-more]');
  if (!sheet || !opener) return;
  const search = sheet.querySelector('[data-more-search]');
  const closeBtn = sheet.querySelector('[data-seller-more-close]');
  const filter = (q) => {
    q = q.trim().toLowerCase();
    let any = false;
    sheet.querySelectorAll('[data-more-group]').forEach((g) => {
      let shown = 0;
      g.querySelectorAll('[data-more-item]').forEach((a) => {
        const hit = !q || (a.dataset.label || '').includes(q);
        a.hidden = !hit;
        if (hit) shown++;
      });
      g.hidden = shown === 0;
      if (shown) any = true;
    });
    const empty = sheet.querySelector('[data-more-empty]');
    if (empty) empty.hidden = any;
  };
  const open = () => {
    sheet.hidden = false;
    opener.setAttribute('aria-expanded', 'true');
    document.documentElement.classList.add('ashwa-more-open');
    requestAnimationFrame(() => sheet.classList.add('is-open'));
    sheet.querySelector('.ashwa-more-body')?.scrollTo(0, 0);
    closeBtn?.focus({ preventScroll: true });
  };
  const close = () => {
    sheet.classList.remove('is-open');
    opener.setAttribute('aria-expanded', 'false');
    document.documentElement.classList.remove('ashwa-more-open');
    const done = () => { sheet.hidden = true; if (search) { search.value = ''; filter(''); } };
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) done(); else setTimeout(done, 200);
    opener.focus({ preventScroll: true });
  };
  opener.addEventListener('click', open);
  closeBtn?.addEventListener('click', close);
  sheet.addEventListener('click', (e) => { if (e.target === sheet) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !sheet.hidden) close(); });
  search?.addEventListener('input', () => filter(search.value));
  window.matchMedia('(min-width: 1024px)').addEventListener?.('change', (m) => { if (m.matches && !sheet.hidden) close(); });
})();
document.querySelectorAll('[data-uid-chip]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const uid = btn.getAttribute('data-uid') || '';
    navigator.clipboard?.writeText(uid).then(() => {
      const lab = btn.querySelector('[data-uid-label]');
      if (!lab) return;
      const prev = lab.textContent;
      lab.textContent = 'Copied';
      setTimeout(() => { lab.textContent = prev; }, 1200);
    });
  });
});
document.querySelectorAll('.ashwa-flash').forEach((el) => {
  const close = () => {
    el.classList.add('is-out');
    setTimeout(() => el.remove(), 280);
  };
  el.querySelector('.ashwa-flash-x')?.addEventListener('click', close);
  setTimeout(close, 4200);
});
document.querySelectorAll('[data-nav-accordion]').forEach((box) => {
  const btn = box.querySelector('[data-nav-acc-btn]');
  const panel = box.querySelector('[data-nav-acc-panel]');
  const chev = btn?.querySelector('svg:last-child');
  btn?.addEventListener('click', () => {
    const open = box.hasAttribute('data-open');
    if (open) {
      box.removeAttribute('data-open');
      panel?.classList.add('hidden');
      chev?.classList.remove('rotate-180');
    } else {
      box.setAttribute('data-open', '');
      panel?.classList.remove('hidden');
      chev?.classList.add('rotate-180');
    }
  });
});
</script>
<script src="<?= e(ashwa_asset('js/seller-unsaved.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/seller-img-fallback.js')) ?>" defer></script>
</body>
</html>
