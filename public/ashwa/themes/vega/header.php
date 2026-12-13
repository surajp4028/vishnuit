<?php
require __DIR__ . '/inc/chrome.php';
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($seo['title']) ?></title>
  <meta name="description" content="<?= e($seo['description']) ?>">
  <?php if (empty($ashwaNoIndex) && function_exists('ashwa_site_discourages_search') && ashwa_site_discourages_search()) { $ashwaNoIndex = true; } ?>
  <?php if (!empty($ashwaNoIndex)): ?>
  <meta name="robots" content="noindex,nofollow">
  <?php endif; ?>
  <link rel="canonical" href="<?= e($seo['url']) ?>">
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="<?= e($seo['site']) ?>">
  <meta property="og:title" content="<?= e($seo['og_title'] ?? $seo['title']) ?>">
  <meta property="og:description" content="<?= e($seo['description']) ?>">
  <meta property="og:url" content="<?= e($seo['url']) ?>">
  <?php if (!empty($seo['image'])): ?>
  <meta property="og:image" content="<?= e($seo['image']) ?>">
  <meta property="og:image:secure_url" content="<?= e($seo['image']) ?>">
  <meta property="og:image:type" content="image/jpeg">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= e($seo['og_title'] ?? $seo['title']) ?>">
  <meta name="twitter:description" content="<?= e($seo['description']) ?>">
  <?php if (!empty($seo['image'])): ?>
  <meta name="twitter:image" content="<?= e($seo['image']) ?>">
  <?php endif; ?>
  <link rel="icon" href="<?= e($favicon) ?>" type="image/png">
  <?php if ($faviconAbs): ?><link rel="shortcut icon" href="<?= e($faviconAbs) ?>"><?php endif; ?>
  <link rel="apple-touch-icon" href="<?= e($appleIcon) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Instrument+Serif:ital@0;1&family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
  <?php ashwa_do_action('ashwa_enqueue_scripts'); ?>
  <?php if (function_exists('ashwa_appearance_general_css')): ?>
  <style id="ashwa-appearance-general"><?= ashwa_appearance_general_css() ?></style>
  <?php endif; ?>
  <?php if (function_exists('ashwa_appearance_print_custom_css')) {
    ashwa_appearance_print_custom_css();
  } ?>
  <?php if (function_exists('ashwa_appearance_print_snippets')) {
    ashwa_appearance_print_snippets('header');
  } ?>
  <?php if (!empty($pixels['meta'])): ?>
  <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','<?= e($pixels['meta']) ?>');fbq('track','PageView');</script>
  <?php endif; ?>
  <?php if (!empty($pixels['ga'])): ?>
  <script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($pixels['ga']) ?>"></script>
  <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','<?= e($pixels['ga']) ?>');</script>
  <?php endif; ?>
</head>
<body data-look="<?= e($look) ?>" class="min-h-dvh bg-background text-foreground antialiased<?= ($hdrOver && $isStoreHome) ? ' ashwa-home-clear' : '' ?><?= $hdrOverLight ? ' ashwa-page-clear' : '' ?>">
  <?php if (function_exists('ashwa_appearance_print_snippets')) {
    ashwa_appearance_print_snippets('body');
  } ?>
  <?php
  $closed = $store['storefront']['closed'] ?? ['on' => false, 'message' => ''];
  if (!empty($closed['on'])): ?>
  <div class="bg-amber-400 px-4 py-2 text-center text-[12.5px] font-semibold text-black"><?= e($closed['message'] ?: "We're taking a short break — you can browse, and orders open again soon.") ?></div>
  <?php endif;
  $barItems = array_values(array_filter(array_map(static function ($t) {
      $text = trim((string)$t);
      if ($text === '') return '';
      return function_exists('ashwa_builder_fix_text') ? ashwa_builder_fix_text($text) : $text;
  }, $store['storefront']['bar']['items'] ?? []), static fn($t) => $t !== ''));
  if (!empty($store['storefront']['bar']['on']) && $barItems): ?>
  <?php /* Exact Vishnuit AnnounceBar — src/components/catalog/announce-bar.tsx (SSR first frame + JS class transitions) */ ?>
  <div class="overflow-hidden bg-[#0a0b10] text-white" data-announce-bar data-items="<?= e(json_encode($barItems, JSON_UNESCAPED_UNICODE)) ?>">
    <div class="ashwa-announce-inner mx-auto flex h-8 max-w-3xl min-w-0 items-center justify-center gap-1 px-2 sm:h-9 sm:gap-1.5">
      <?php if (count($barItems) > 1): ?>
      <button type="button" data-announce-prev aria-label="Previous offer" class="grid size-7 shrink-0 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"><?= ashwa_icon('chevron-left', 'size-4') ?></button>
      <?php endif; ?>
      <div class="relative h-full min-w-0 flex-1 overflow-hidden sm:w-[28rem] sm:flex-none" data-announce-stage>
        <?php foreach ($barItems as $bi => $bt): ?>
          <span data-announce-item="<?= (int)$bi ?>" aria-hidden="<?= $bi === 0 ? 'false' : 'true' ?>" class="absolute inset-0 flex min-w-0 items-center justify-center overflow-hidden px-1 transition-all duration-500 <?= $bi === 0 ? 'translate-y-0 opacity-100' : 'translate-y-full opacity-0' ?>"><span class="block w-full truncate text-center text-[11px] font-semibold tracking-[0.8px] uppercase sm:text-[12px] sm:tracking-[1.5px]"><?= e($bt) ?></span></span>
        <?php endforeach; ?>
      </div>
      <?php if (count($barItems) > 1): ?>
      <button type="button" data-announce-next aria-label="Next offer" class="grid size-7 shrink-0 place-items-center rounded-full text-white/60 transition hover:bg-white/10 hover:text-white"><?= ashwa_icon('chevron-right', 'size-4') ?></button>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php if (!$hideHeader): ?>
  <header class="<?= e($hdrShell) ?><?= $hdrOver ? ' ashwa-header-over' : '' ?><?= $hdrOverLight ? ' ashwa-header-over-light' : '' ?>"<?= $hdrShellStyle !== '' ? ' style="' . e($hdrShellStyle) . '"' : '' ?> data-header-layout="<?= e($hdrLayout) ?>"<?= $hdrOver ? ' data-header-over' : '' ?><?= $hdrOverLight ? ' data-header-over-light' : '' ?>>
    <div class="ashwa-header-inner flex items-center gap-3 sm:gap-5<?= ($hdrLogoCenter || $hdrSplitCenter) ? ' md:relative' : '' ?>" style="padding-top:<?= (int)$hdrPadY ?>px;padding-bottom:<?= (int)$hdrPadY ?>px">
      <button type="button" data-open-menu aria-label="Menu" class="grid size-9 shrink-0 place-items-center rounded-full md:hidden">
        <?= ashwa_icon('menu', 'size-5') ?>
      </button>
      <?php
        $blogPrefix = function_exists('ashwa_posts_path_prefix') ? ashwa_posts_path_prefix() : 'blog';
        $blogPage = function_exists('ashwa_posts_page') ? ashwa_posts_page() : null;
        $blogLabel = trim((string)($blogPage['title'] ?? 'Blog')) ?: 'Blog';
        $hdrNavHtml = static function () use ($navPrimary, $path, $blogPrefix, $blogLabel): void {
            if (!empty($navPrimary['items'])) {
                foreach ($navPrimary['items'] as $nit) {
                    $nh = ashwa_appearance_item_href($nit);
                    $nActive = ashwa_appearance_item_active($nit, $path);
                    echo '<a href="' . e($nh) . '" class="uppercase transition hover:text-foreground ' . ($nActive ? 'text-foreground' : 'text-muted') . '"' . ((($nit['target'] ?? '') === '_blank') ? ' target="_blank" rel="noopener"' : '') . '>' . e((string)$nit['label']) . '</a>';
                }
                return;
            }
            $blogOn = $path === $blogPrefix || str_starts_with($path, $blogPrefix . '/');
            echo '<a href="' . e(ashwa_url()) . '" class="uppercase transition hover:text-foreground ' . ($path === '' ? 'text-foreground' : 'text-muted') . '">Home</a>';
            echo '<a href="' . e(ashwa_url('shop')) . '" class="uppercase transition hover:text-foreground ' . ($path === 'shop' || str_starts_with($path, 'shop/') ? 'text-foreground' : 'text-muted') . '">Shop all</a>';
            echo '<a href="' . e(ashwa_url($blogPrefix)) . '" class="uppercase transition hover:text-foreground ' . ($blogOn ? 'text-foreground' : 'text-muted') . '">' . e($blogLabel) . '</a>';
        };
        $hdrLogoHtml = static function () use ($logo, $store, $hdrLogoW): void {
            if ($logo) {
                echo '<img src="' . e($logo) . '" alt="' . e($store['name']) . '" class="h-8 w-auto object-contain sm:h-9" style="max-width:' . (int)$hdrLogoW . 'px">';
            } else {
                echo '<span class="truncate font-display text-[17px] font-extrabold tracking-tight sm:text-xl">' . e($store['name']) . '</span>';
            }
        };
      ?>
      <?php if ($hdrSplitCenter): ?>
      <nav class="hidden min-w-0 max-w-[42%] flex-wrap items-center gap-5 text-[12.5px] font-semibold tracking-wide md:flex lg:gap-6 lg:text-[13px]">
        <?php $hdrNavHtml(); ?>
      </nav>
      <a href="<?= e(ashwa_url()) ?>" class="flex min-w-0 shrink-0 items-center md:absolute md:left-1/2 md:-translate-x-1/2">
        <?php $hdrLogoHtml(); ?>
      </a>
      <?php else: ?>
      <a href="<?= e(ashwa_url()) ?>" class="flex min-w-0 shrink-0 items-center<?= $hdrLogoCenter ? ' md:absolute md:left-1/2 md:-translate-x-1/2' : '' ?>">
        <?php $hdrLogoHtml(); ?>
      </a>
      <nav class="hidden items-center gap-6 text-[13px] font-semibold tracking-wide md:flex<?= $hdrLogoCenter ? ' md:hidden' : '' ?><?= $hdrNavCenter ? ' min-w-0 flex-1 flex-wrap justify-center' : '' ?>">
        <?php if (!$hdrLogoCenter) { $hdrNavHtml(); } ?>
      </nav>
      <?php endif; ?>
      <?php if ($hdrShowSearch && $hdrSearch === 'expanded' && !$hdrSplitCenter && !$hdrNavCenter): ?>
      <div class="relative hidden max-w-md flex-1 md:block" data-search-desktop>
        <form action="<?= e(ashwa_url('shop')) ?>" method="get" class="relative w-full" data-search-box>
          <?= ashwa_icon('search', 'pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted') ?>
          <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search for products" enterkeyhint="search" autocomplete="off" role="combobox" aria-expanded="false" aria-controls="store-search-list" class="h-10 w-full rounded-pill border border-transparent bg-foreground/[.05] pr-10 pl-11 text-sm outline-none transition placeholder:text-muted focus:border-foreground/15 focus:bg-background">
        </form>
      </div>
      <?php elseif ($hdrShowSearch && $hdrSearch === 'expanded' && ($hdrSplitCenter || $hdrNavCenter)): ?>
      <div class="relative mr-1 hidden w-44 shrink-0 lg:block xl:w-52" data-search-desktop>
        <form action="<?= e(ashwa_url('shop')) ?>" method="get" class="relative w-full" data-search-box>
          <?= ashwa_icon('search', 'pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted') ?>
          <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search" enterkeyhint="search" autocomplete="off" class="h-9 w-full rounded-pill border border-transparent bg-foreground/[.05] pr-3 pl-9 text-sm outline-none transition placeholder:text-muted focus:border-foreground/15 focus:bg-background">
        </form>
      </div>
      <?php endif; ?>
      <div class="ml-auto flex items-center gap-1 sm:gap-2">
        <?php
          $hdrVis = static function (bool $desk, bool $phone): string {
              return ($phone ? 'grid' : 'hidden') . ' ' . ($desk ? 'md:grid' : 'md:hidden');
          };
        ?>
        <?php if ($hdrShowSearch && $hdrSearch === 'icon'): ?>
          <button type="button" data-toggle-search aria-label="Search" class="<?= e($hdrVis(true, false)) ?> size-9 place-items-center rounded-full hover:bg-foreground/5"><?= ashwa_icon($hdrSearchIcon, 'size-5') ?></button>
        <?php endif; ?>
        <?php if ($hdrShowSearch && $mobShowSearch): ?>
          <button type="button" data-toggle-search aria-label="Search" class="grid size-9 place-items-center rounded-full md:hidden"><?= ashwa_icon($hdrSearchIcon, 'size-5') ?></button>
        <?php endif; ?>
        <?php if ($hdrShowAccount || $mobShowAccount): ?>
        <a href="<?= e(ashwa_url($meInitials ? 'account' : 'login')) ?>" aria-label="<?= $meInitials ? 'My account' : 'Log in' ?>" class="<?= e($hdrVis($hdrShowAccount, $mobShowAccount)) ?> size-9 place-items-center rounded-full hover:bg-foreground/5 sm:size-10">
          <?php if ($meInitials): ?>
            <span class="grid size-8 place-items-center rounded-full bg-foreground text-[11px] font-bold text-background"><?= e($meInitials) ?></span>
          <?php else: ?>
            <?= ashwa_icon($hdrAccountIcon, 'size-5') ?>
          <?php endif; ?>
        </a>
        <?php endif; ?>
        <?php if ($hdrShowWish || $mobShowWish): ?>
        <a href="<?= e(ashwa_url('account?tab=wishlist')) ?>" aria-label="Wishlist" class="<?= e($hdrVis($hdrShowWish, $mobShowWish)) ?> relative size-9 place-items-center rounded-full hover:bg-foreground/5 sm:size-10<?= $hdrWishLabel ? ' md:!inline-flex md:w-auto md:gap-1.5 md:px-2' : '' ?>">
          <?= ashwa_icon($hdrWishIcon, 'size-5') ?>
          <?php if ($hdrWishLabel): ?><span class="ashwa-header-label text-[12px] font-semibold">Wishlist</span><?php endif; ?>
          <?php if ($hdrWishCount): ?><span class="absolute top-0.5 right-0 grid h-[18px] min-w-[18px] place-items-center rounded-pill bg-[#ff3f6c] px-1 text-[10px] font-bold text-white" data-wish-count hidden>0</span><?php endif; ?>
        </a>
        <?php endif; ?>
        <?php if ($hdrShowCart || $mobShowCart): ?>
        <button type="button" data-open-bag aria-label="Open bag" class="<?= e($hdrVis($hdrShowCart, $mobShowCart)) ?> relative size-9 place-items-center rounded-full hover:bg-foreground/5 sm:size-10<?= $hdrCartLabel ? ' md:!inline-flex md:w-auto md:gap-1.5 md:px-2' : '' ?>">
          <?= ashwa_icon($hdrCartIcon, 'size-5') ?>
          <?php if ($hdrCartLabel): ?><span class="ashwa-header-label text-[12px] font-semibold"><?= ($hdrCartIcon === 'shopping-cart') ? 'Cart' : 'Bag' ?></span><?php endif; ?>
          <?php if ($hdrCartCount): ?><span class="absolute top-0.5 right-0 grid h-[18px] min-w-[18px] place-items-center rounded-pill bg-[#ff3f6c] px-1 text-[10px] font-bold text-white" data-cart-count hidden>0</span><?php endif; ?>
        </button>
        <?php endif; ?>
      </div>
    </div>
    <?php if ($hdrLogoCenter): ?>
    <nav class="ashwa-header-inner hidden items-center justify-center gap-6 pb-3 text-[13px] font-semibold tracking-wide md:flex">
      <?php $hdrNavHtml(); ?>
    </nav>
    <?php endif; ?>
    <?php if ($mobShowSearch && $hdrShowSearch): ?>
    <div data-mobile-search hidden class="border-t border-border/70 px-3 py-2.5 md:hidden">
      <form action="<?= e(ashwa_url('shop')) ?>" method="get" class="relative w-full">
        <?= ashwa_icon('search', 'pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted') ?>
        <input type="search" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Search for products" autofocus enterkeyhint="search" autocomplete="off" class="h-10 w-full rounded-pill border border-transparent bg-foreground/[.05] pr-10 pl-11 text-sm outline-none transition placeholder:text-muted focus:border-foreground/15 focus:bg-background">
      </form>
    </div>
    <?php endif; ?>

    <?php if ($cats && $hdrCatBarOn): ?>
    <div class="relative border-t border-border/70" data-cat-bar-wrap data-cat-align="<?= e($hdrCatAlign) ?>">
      <div class="ashwa-header-inner flex gap-1 overflow-x-auto py-1.5 [scrollbar-width:none]<?= $hdrCatAlign === 'center' ? ' justify-center' : ($hdrCatAlign === 'left' ? ' justify-start' : '') ?>" data-cat-bar>
        <a href="<?= e(ashwa_url('shop')) ?>" data-mega-key="all" class="relative shrink-0 rounded-pill px-3.5 py-1.5 text-[12.5px] font-semibold transition <?= ($path === 'shop' && !$activeCat) ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>">All</a>
        <?php foreach ($cats as $c): ?>
          <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" data-mega-key="<?= e($c['slug']) ?>" class="relative shrink-0 rounded-pill px-3.5 py-1.5 text-[12.5px] font-semibold transition <?= $activeCat === $c['slug'] ? 'bg-foreground text-background' : 'text-muted hover:text-foreground' ?>"><?= e($c['name']) ?></a>
        <?php endforeach; ?>
      </div>
      <div data-mega-backdrop hidden class="absolute inset-x-0 top-full z-20 hidden h-screen animate-[fadeIn_.2s_ease] bg-black/25 backdrop-blur-[3px] max-md:!hidden md:block"></div>
      <div data-mega hidden class="absolute inset-x-0 top-full z-30 hidden animate-[fadeIn_.18s_ease] border-b border-border/70 bg-background/[.97] shadow-[0_30px_60px_-30px_rgba(0,0,0,.45)] backdrop-blur-2xl max-md:!hidden md:block">
        <div class="ashwa-header-inner mx-auto grid h-[330px] max-w-7xl grid-cols-[minmax(0,1fr)_auto] gap-10 py-7" data-mega-panel="all">
          <div class="min-w-0">
            <p class="text-[11px] font-bold tracking-[4px] text-muted">BROWSE</p>
            <a href="<?= e(ashwa_url('shop')) ?>" class="mt-1 inline-block font-display text-4xl font-extrabold tracking-tight">Everything</a>
            <div class="mt-6 grid max-h-[190px] grid-cols-3 gap-x-8 gap-y-5 overflow-y-auto pr-2 lg:grid-cols-4">
              <?php foreach ($cats as $c): ?>
                <div class="min-w-0">
                  <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" class="block truncate text-[14px] font-bold hover:underline"><?= e($c['name']) ?></a>
                  <?php foreach (array_slice($childrenOf((int)$c['id']), 0, 4) as $k): ?>
                    <a href="<?= e(ashwa_url('shop?c=' . urlencode($k['slug']))) ?>" class="mt-1 block truncate text-[13px] text-muted hover:text-foreground"><?= e($k['name']) ?></a>
                  <?php endforeach; ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php if ($allPick): ?>
          <div class="flex gap-4">
            <a href="<?= e(ashwa_url('p/' . $allPick['slug'])) ?>" class="group relative block h-full w-[205px] overflow-hidden rounded-2xl bg-foreground/5">
              <?php if ($allPick['image']): ?><img src="<?= e($allPick['image']) ?>" alt="" class="absolute inset-0 size-full object-cover transition duration-700 group-hover:scale-105"><?php endif; ?>
              <span class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/0 to-black/0"></span>
              <span class="absolute top-3 left-3 rounded-md bg-white/90 px-2 py-0.5 text-[10px] font-extrabold tracking-wider text-black">EDITOR'S PICK</span>
              <span class="absolute inset-x-0 bottom-0 p-3.5 text-white">
                <span class="line-clamp-2 text-[13.5px] leading-snug font-semibold"><?= e($allPick['name']) ?></span>
                <span class="mt-1 flex items-baseline gap-1.5 text-[13px]"><b><?= e(ashwa_rupee($allPick['price'])) ?></b></span>
              </span>
            </a>
          </div>
          <?php endif; ?>
        </div>
        <?php foreach ($cats as $c):
          $kids = $childrenOf((int)$c['id']);
          $picks = $picksFor((int)$c['id']);
        ?>
        <div class="ashwa-header-inner mx-auto grid h-[330px] max-w-7xl grid-cols-[minmax(0,1fr)_auto] gap-10 py-7" data-mega-panel="<?= e($c['slug']) ?>" hidden>
          <div class="min-w-0">
            <p class="text-[11px] font-bold tracking-[4px] text-muted">SHOP</p>
            <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" class="group mt-1 inline-flex items-center gap-3 font-display text-4xl font-extrabold tracking-tight"><?= e($c['name']) ?><span class="grid size-9 place-items-center rounded-full border border-border transition group-hover:translate-x-1 group-hover:border-foreground"><svg viewBox="0 0 24 24" class="size-4" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6" /></svg></span></a>
            <?php if ($kids): ?>
              <div class="mt-6 grid max-w-xl grid-cols-2 gap-x-8 gap-y-1">
                <a href="<?= e(ashwa_url('shop?c=' . urlencode($c['slug']))) ?>" class="rounded-lg py-1.5 text-[15px] font-semibold hover:text-foreground">All <?= e($c['name']) ?></a>
                <?php foreach ($kids as $k): ?><a href="<?= e(ashwa_url('shop?c=' . urlencode($k['slug']))) ?>" class="rounded-lg py-1.5 text-[15px] text-muted transition hover:translate-x-0.5 hover:text-foreground"><?= e($k['name']) ?></a><?php endforeach; ?>
              </div>
            <?php else: ?>
              <p class="mt-4 max-w-sm text-sm text-muted">Explore everything in <?= e($c['name']) ?> — new arrivals, bestsellers and more.</p>
            <?php endif; ?>
          </div>
          <div class="flex gap-4">
            <?php foreach ($picks as $i => $pk): ?>
              <a href="<?= e(ashwa_url('p/' . $pk['slug'])) ?>" class="group relative block h-full w-[205px] overflow-hidden rounded-2xl bg-foreground/5">
                <?php if ($pk['image']): ?><img src="<?= e($pk['image']) ?>" alt="" class="absolute inset-0 size-full object-cover transition duration-700 group-hover:scale-105"><?php endif; ?>
                <span class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/0 to-black/0"></span>
                <span class="absolute top-3 left-3 rounded-md bg-white/90 px-2 py-0.5 text-[10px] font-extrabold tracking-wider text-black"><?= $i === 0 ? 'TRENDING' : 'HOT NOW' ?></span>
                <span class="absolute inset-x-0 bottom-0 p-3.5 text-white">
                  <span class="line-clamp-2 text-[13.5px] leading-snug font-semibold"><?= e($pk['name']) ?></span>
                  <span class="mt-1 flex items-baseline gap-1.5 text-[13px]"><b><?= e(ashwa_rupee($pk['price'])) ?></b><?php if ($pk['compare'] && $pk['compare'] > $pk['price']): ?><span class="text-[11.5px] text-white/60 line-through"><?= e(ashwa_rupee($pk['compare'])) ?></span><?php endif; ?></span>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
  </header>
  <?php endif; ?>

