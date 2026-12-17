<?php
/** @var array $store */
/** @var array $cats */
/** @var array|null $appearF */
$appearF = $appearF ?? (function_exists('ashwa_appearance_footer') ? ashwa_appearance_footer() : ashwa_appearance_default_footer());
$logo = ashwa_media_url($store['logo'] ?? null);
$c = $store['contact'] ?? [];
$waNum = preg_replace('/\D/', '', (string)($c['whatsapp'] ?? ''));
$mark = implode(' ', array_slice(preg_split('/\s+/', trim($store['name'])) ?: [], 0, 2));
$legal = trim((string)(($store['tax']['legalName'] ?? '') ?: $store['name']));
$gstin = trim((string)($store['tax']['gstin'] ?? ''));
$grievance = ($c['email'] ?? '') ?: ($c['phone'] ?? '');

$bg = (string)($appearF['bg'] ?? '#06070b');
$headingColor = (string)($appearF['heading_color'] ?? 'rgba(255,255,255,.35)');
$linkColor = (string)($appearF['link_color'] ?? 'rgba(255,255,255,.65)');
$linkHover = (string)($appearF['link_hover'] ?? '#ffffff');
$colHead = 'text-[10.5px] font-semibold tracking-[3.5px]';
$linkCls = 'group inline-flex items-center gap-1 text-[14px] transition';
$layout = (string)($appearF['layout'] ?? '4col');
$colCount = $layout === '3col' ? 3 : 4;
$columns = array_slice((array)($appearF['columns'] ?? []), 0, $colCount);
$bio = trim((string)($appearF['brand']['bio'] ?? ''));
if ($bio === '') {
    $bio = (string)($store['tagline'] ?: 'Thoughtfully made. Delivered to you.');
}
$showLogo = !isset($appearF['brand']['show_logo']) || !empty($appearF['brand']['show_logo']);
$showSocial = !isset($appearF['brand']['social']) || !empty($appearF['brand']['social']);
$nl = $appearF['newsletter'] ?? [];
$showNl = !empty($nl['on']) || $layout === 'newsletter';
$copyrightTpl = (string)($appearF['bottom']['copyright'] ?? '© {year} {store_name}. All rights reserved.');
$copyright = str_replace(['{year}', '{store_name}'], [date('Y'), $store['name']], $copyrightTpl);
$payShow = $appearF['bottom']['payments'] ?? ['cod' => true, 'upi' => true, 'cards' => true];
$legalMenu = null;
if (!empty($appearF['bottom']['legal_menu'])) {
    $legalMenu = ashwa_appearance_menu((string)$appearF['bottom']['legal_menu']);
}

$renderMenuLinks = static function (?array $menu) use ($linkCls, $linkColor): void {
    if (!$menu || empty($menu['items'])) {
        return;
    }
    echo '<ul class="mt-5 space-y-3">';
    foreach ($menu['items'] as $it) {
        $href = ashwa_appearance_item_href($it);
        $target = ($it['target'] ?? '') === '_blank' ? ' target="_blank" rel="noopener"' : '';
        echo '<li><a href="' . e($href) . '"' . $target . ' class="' . e($linkCls) . ' footer-link" style="color:' . e($linkColor) . '">' . e($it['label']) . '</a></li>';
    }
    echo '</ul>';
};
?>
<footer class="relative isolate mt-24 overflow-hidden text-white" style="background:<?= e($bg) ?>" data-appear-footer>
  <style>
    [data-appear-footer] a.footer-link:hover { color: <?= e($linkHover) ?> !important; }
  </style>
  <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-px bg-gradient-to-r from-transparent via-white/25 to-transparent"></div>
  <div class="pointer-events-none absolute -top-40 left-1/2 -z-10 h-80 w-[60rem] -translate-x-1/2 rounded-full bg-[radial-gradient(closest-side,rgba(212,160,23,.13),transparent)]"></div>
  <div class="mx-auto max-w-6xl px-5 sm:px-8">
    <div class="flex flex-col gap-8 border-b border-white/[.07] py-12 sm:py-16 lg:flex-row lg:items-end lg:justify-between">
      <div class="max-w-xl">
        <?php if ($showLogo && $logo): ?><img src="<?= e($logo) ?>" alt="<?= e($store['name']) ?>" class="mb-6 h-11 w-auto max-w-[170px] rounded-xl bg-white p-1.5 object-contain"><?php endif; ?>
        <p class="font-display text-[1.7rem] leading-[1.1] font-extrabold tracking-tight sm:text-[2.6rem]">
          <span class="bg-gradient-to-br from-white via-white to-white/45 bg-clip-text text-transparent"><?= e($bio) ?></span>
        </p>
        <p class="mt-4 text-sm text-white/45">— <?= e($store['name']) ?></p>
      </div>
      <?php if ($showSocial): ?>
      <div class="flex flex-wrap gap-3">
        <a href="<?= e(ashwa_url('shop')) ?>" class="inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase transition hover:gap-3">Shop now →</a>
        <?php if ($waNum): ?><a href="https://wa.me/<?= e($waNum) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-2 rounded-pill border border-white/15 px-6 py-3 text-[13px] font-bold tracking-wide uppercase transition hover:border-white/40">Chat with us</a><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>

    <?php if ($showNl): ?>
    <div class="border-b border-white/[.07] py-10">
      <div class="mx-auto flex max-w-2xl flex-col items-start gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p class="font-display text-xl font-extrabold"><?= e((string)($nl['heading'] ?? 'Join the list')) ?></p>
          <?php if (!empty($nl['sub'])): ?><p class="mt-1 text-sm text-white/45"><?= e((string)$nl['sub']) ?></p><?php endif; ?>
        </div>
        <form action="<?= e(ashwa_url('contact')) ?>" method="get" class="flex w-full max-w-md gap-2">
          <input type="email" name="email" placeholder="<?= e((string)($nl['placeholder'] ?? 'Email address')) ?>" class="h-11 flex-1 rounded-pill border border-white/15 bg-white/[.04] px-4 text-sm text-white outline-none placeholder:text-white/35 focus:border-white/40">
          <button type="submit" class="rounded-pill bg-white px-5 text-[12px] font-bold tracking-wide text-black uppercase"><?= e((string)($nl['button'] ?? 'Subscribe')) ?></button>
        </form>
      </div>
    </div>
    <?php endif; ?>

    <div class="grid grid-cols-2 gap-x-6 gap-y-10 py-12 sm:py-14 <?= $colCount === 3 ? 'md:grid-cols-3' : 'md:grid-cols-4' ?>">
      <?php foreach ($columns as $col):
        $type = (string)($col['type'] ?? 'menu');
        $title = (string)($col['title'] ?? '');
        $menu = null;
        if ($type === 'menu') {
            $menu = ashwa_appearance_menu_for_location((string)($col['menu_location'] ?? 'footer_1'));
        }
      ?>
      <div class="<?= $type === 'contact' || $type === 'payments' ? 'col-span-2 md:col-span-1' : '' ?>">
        <?php if ($title !== ''): ?><p class="<?= e($colHead) ?>" style="color:<?= e($headingColor) ?>"><?= e(strtoupper($title)) ?></p><?php endif; ?>
        <?php if ($type === 'menu' && $menu): ?>
          <?php $renderMenuLinks($menu); ?>
        <?php elseif ($type === 'menu' && strcasecmp($title, 'Help') === 0): ?>
          <ul class="mt-5 space-y-3">
            <li><a href="<?= e(ashwa_url('about')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Our story</a></li>
            <li><a href="<?= e(ashwa_url('contact')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Contact us</a></li>
            <li><a href="<?= e(ashwa_url('track')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Track order</a></li>
            <li><a href="<?= e(ashwa_url('cart')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Your bag</a></li>
            <?php foreach (ashwa_published_policy_links() as $policy): ?>
              <li><a href="<?= e($policy['url']) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>"><?= e($policy['label']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        <?php elseif ($type === 'menu'): ?>
          <ul class="mt-5 space-y-3">
            <li><a href="<?= e(ashwa_url('shop')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">All products</a></li>
            <?php foreach (array_slice($cats ?? [], 0, 5) as $x): ?><li><a href="<?= e(ashwa_url('shop?c=' . urlencode($x['slug']))) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>"><?= e($x['name']) ?></a></li><?php endforeach; ?>
            <li><a href="<?= e(ashwa_url('shop?sort=off')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Offers</a></li>
            <li><a href="<?= e(ashwa_blog_index_url()) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>"><?= e(trim((string)((ashwa_posts_page()['title'] ?? '') ?: 'Blog'))) ?></a></li>
          </ul>
        <?php elseif ($type === 'contact'): ?>
          <ul class="mt-5 space-y-3.5 text-[14px]" style="color:<?= e($linkColor) ?>">
            <?php if (!empty($c['phone'])): ?><li><a href="tel:<?= e($c['phone']) ?>" class="footer-link transition" style="color:<?= e($linkColor) ?>"><?= e($c['phone']) ?></a></li><?php endif; ?>
            <?php if (!empty($c['email'])): ?><li><a href="mailto:<?= e($c['email']) ?>" class="break-all footer-link transition" style="color:<?= e($linkColor) ?>"><?= e($c['email']) ?></a></li><?php endif; ?>
            <?php if (!empty($c['address'])): ?><li class="whitespace-pre-line"><?= e($c['address']) ?></li><?php endif; ?>
          </ul>
        <?php elseif ($type === 'payments'): ?>
          <div class="mt-4 flex flex-wrap gap-2">
            <?php foreach (function_exists('ashwa_payment_methods') ? ashwa_payment_methods($store) : [] as $payMethod):
              $payId = (string)$payMethod['id'];
              if ($payId === 'cod' && empty($payShow['cod'])) continue;
              if ($payId === 'upi' && empty($payShow['upi'])) continue;
              if (!in_array($payId, ['cod', 'upi'], true) && empty($payShow['cards'])) continue;
            ?><span class="inline-flex items-center gap-1.5 rounded-lg border border-white/10 bg-white/[.03] px-2.5 py-1.5 text-[11.5px] font-medium text-white/70"><?= e((string)$payMethod['label']) ?></span><?php endforeach; ?>
          </div>
          <p class="mt-3 text-[11.5px] text-white/40">Secure checkout</p>
        <?php elseif ($type === 'newsletter'): ?>
          <p class="mt-4 text-sm text-white/45"><?= e((string)($nl['sub'] ?? 'New drops & offers')) ?></p>
        <?php elseif ($type === 'brand'): ?>
          <p class="mt-4 text-sm text-white/45"><?= e($bio) ?></p>
        <?php else: ?>
          <?php
          // Fallback Help-style links when second menu empty
          ?>
          <ul class="mt-5 space-y-3">
            <li><a href="<?= e(ashwa_url('about')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Our story</a></li>
            <li><a href="<?= e(ashwa_url('contact')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Contact us</a></li>
            <li><a href="<?= e(ashwa_url('track')) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>">Track order</a></li>
            <?php foreach (ashwa_published_policy_links() as $policy): ?>
              <li><a href="<?= e($policy['url']) ?>" class="<?= e($linkCls) ?> footer-link" style="color:<?= e($linkColor) ?>"><?= e($policy['label']) ?></a></li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div aria-hidden class="pointer-events-none overflow-hidden px-4 pt-4 pb-6 text-center select-none sm:pb-8">
    <span class="inline-block bg-gradient-to-b from-white/[.16] to-white/[.02] bg-clip-text font-display leading-none font-extrabold tracking-tight whitespace-nowrap text-transparent uppercase" style="font-size:min(15vw,<?= number_format(128 / max(mb_strlen($mark), 4), 2) ?>vw,10rem)"><?= e(strtoupper($mark)) ?></span>
  </div>
  <div class="border-t border-white/[.07]">
    <div class="mx-auto max-w-6xl px-5 py-5 text-[11.5px] leading-relaxed text-white/40 sm:px-8">
      <p>
        <span class="text-white/55">Sold by <?= e($legal) ?></span>
        <?php if ($gstin !== ''): ?> · GSTIN <span class="font-mono tracking-wide"><?= e($gstin) ?></span><?php endif; ?>
        <?php if (!empty($c['address'])): ?> · <?= e(preg_replace('/\s*\n\s*/', ', ', (string)$c['address'])) ?><?php endif; ?>
      </p>
      <?php if ($grievance): ?>
      <p class="mt-1">
        <?php if (!empty($c['email'])): ?>Email <a href="mailto:<?= e($c['email']) ?>" class="break-all underline-offset-4 hover:text-white/80 hover:underline"><?= e($c['email']) ?></a><?php endif; ?>
        <?php if (!empty($c['email']) && !empty($c['phone'])): ?> · <?php endif; ?>
        <?php if (!empty($c['phone'])): ?>Phone <a href="tel:<?= e($c['phone']) ?>" class="underline-offset-4 hover:text-white/80 hover:underline"><?= e($c['phone']) ?></a><?php endif; ?>
        <?php if ($grievance): ?><?= (!empty($c['email']) || !empty($c['phone'])) ? ' · ' : '' ?>Grievance: <a href="<?= !empty($c['email']) ? 'mailto:' . e($c['email']) : 'tel:' . e($c['phone']) ?>" class="underline-offset-4 hover:text-white/80 hover:underline"><?= e($grievance) ?></a><?php endif; ?>
      </p>
      <?php endif; ?>
    </div>
  </div>
  <div class="border-t border-white/[.07]">
    <div class="mx-auto flex max-w-6xl flex-col items-center justify-between gap-4 px-5 pt-6 pb-28 text-xs text-white/40 sm:flex-row sm:px-8 sm:pb-6">
      <div class="text-center sm:text-left">
        <p><?= e($copyright) ?> <a href="<?= e(ashwa_url('sitemap.xml')) ?>" class="ml-1 whitespace-nowrap text-white/45 underline-offset-4 transition hover:text-white/80 hover:underline">Sitemap</a> · <a href="<?= e(ashwa_url('seller/login')) ?>" class="whitespace-nowrap text-white/45 underline-offset-4 transition hover:text-white/80 hover:underline">Seller login</a></p>
        <?php if ($legalMenu && !empty($legalMenu['items'])): ?>
          <p class="mt-2 flex flex-wrap justify-center gap-x-3 gap-y-1 sm:justify-start">
            <?php foreach ($legalMenu['items'] as $it): ?>
              <a href="<?= e(ashwa_appearance_item_href($it)) ?>" class="underline-offset-4 hover:text-white/80 hover:underline"><?= e($it['label']) ?></a>
            <?php endforeach; ?>
          </p>
        <?php endif; ?>
      </div>
      <a href="https://www.vishnuit.co.in" target="_blank" rel="noopener" class="group inline-flex items-center gap-2.5 rounded-pill border border-white/10 bg-white/[.03] py-1.5 pr-3.5 pl-4 transition hover:border-white/25">
        <span class="text-[11px] tracking-wide text-white/50 transition group-hover:text-white/80">Powered by</span>
        <img src="<?= e(ashwa_asset('img/ashwa-mark-white.png')) ?>" alt="Ashwa" class="h-5 w-auto opacity-85 transition group-hover:opacity-100" width="20" height="20">
        <span class="font-display text-[12px] font-extrabold tracking-tight text-white/75 transition group-hover:text-white">Ashwa</span>
      </a>
    </div>
  </div>
</footer>
