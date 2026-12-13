<?php
/**
 * CMS page renderer — templates: default | about | contact | full_width | narrow
 * @var array $store
 * @var array $page
 */
$template = (string)($page['template'] ?? 'default');
// Must not be named $layout — ashwa_view() uses that for the store/seller shell.
$pageLayout = (string)($page['layout'] ?? 'default');
$title = (string)($page['title'] ?? 'Page');
$html = ashwa_page_expand_shortcodes((string)($page['content'] ?? ''), $store);
if (function_exists('ashwa_builder_is') && ashwa_builder_is((string)($page['content'] ?? ''))) {
    $builderDoc = ashwa_builder_decode((string)$page['content']);
    $pageTitle = trim((string)($page['seo_title'] ?? '')) !== ''
        ? (string)$page['seo_title']
        : ((string)($page['title'] ?? 'Page') . ' — ' . $store['name']);
    $builderJs = ASHWA_ROOT . '/public/builder/builder.js';
    $builderCss = ASHWA_ROOT . '/public/builder/builder.css';
    $bv = is_file($builderJs) ? (string)filemtime($builderJs) : '1';
    $boot = function_exists('ashwa_builder_view_boot')
        ? ashwa_builder_view_boot($builderDoc ?: ['version' => 1, 'nodes' => []])
        : ['mode' => 'view', 'doc' => $builderDoc ?: ['version' => 1, 'nodes' => []]];
    ?>
<div id="root" class="ashwa-store" data-look="<?= e((string)($boot['look'] ?? 'soft')) ?>"></div>
<?php if (is_file($builderCss)): ?>
<link rel="stylesheet" href="<?= e(ashwa_url('builder/builder.css')) ?>?v=<?= e($bv) ?>">
<?php endif; ?>
<script>window.__ASHWA_BUILDER__ = <?= json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;</script>
<?php if (is_file($builderJs)): ?>
<script type="module" src="<?= e(ashwa_url('builder/builder.js')) ?>?v=<?= e($bv) ?>"></script>
<?php endif; ?>
<script src="<?= e(ashwa_asset('js/card-images.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/wishlist.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/carousel.js')) ?>" defer></script>
<script src="<?= e(ashwa_asset('js/testimonials-marquee.js')) ?>" defer></script>
    <?php
    return;
}
$sidebar = (string)($page['sidebar'] ?? 'none');
$meta = function_exists('ashwa_page_meta') ? ashwa_page_meta($page) : ['show_title' => true, 'show_featured' => true, 'noindex' => false, 'css_class' => ''];
$showTitle = !empty($meta['show_title']);
$showFeatured = !empty($meta['show_featured']);
$cssClass = trim((string)($meta['css_class'] ?? ''));
$coverUrl = $showFeatured ? ashwa_media_url($page['cover'] ?? null) : null;
$cover2Url = $showFeatured ? ashwa_media_url($page['cover_secondary'] ?? null) : null;
// Template drives width: Default ≈ 1200px (Ashwa), Full width = edge-to-edge.
if ($template === 'full_width' || $pageLayout === 'full_width') {
    $max = 'roar-page--full';
} elseif ($template === 'narrow' || $pageLayout === 'narrow') {
    $max = 'max-w-3xl';
} elseif ($pageLayout === 'boxed') {
    $max = 'max-w-4xl';
} else {
    $max = 'roar-page--default';
}
$pageTitle = trim((string)($page['seo_title'] ?? '')) !== ''
    ? (string)$page['seo_title']
    : ($title . ' — ' . $store['name']);
if (!empty($meta['noindex'])) {
    $ashwaNoIndex = true;
}

$bodyClass = 'ashwa-page-body prose-ashwa text-[15.5px] leading-[1.75] text-foreground/90 sm:text-[16px]'
    . ' [&_a]:font-semibold [&_a]:text-accent [&_a]:underline [&_a]:underline-offset-4'
    . ' [&_p]:my-3.5 [&_p:first-child]:mt-0 [&_p:last-child]:mb-0'
    . ' [&_h1]:mt-8 [&_h1]:mb-3 [&_h1]:font-display [&_h1]:text-[1.65rem] [&_h1]:font-extrabold [&_h1]:tracking-tight sm:[&_h1]:text-[1.85rem]'
    . ' [&_h2]:mt-8 [&_h2]:mb-2.5 [&_h2]:font-display [&_h2]:text-[1.25rem] [&_h2]:font-extrabold [&_h2]:tracking-tight sm:[&_h2]:text-[1.35rem]'
    . ' [&_h3]:mt-6 [&_h3]:mb-2 [&_h3]:font-display [&_h3]:text-lg [&_h3]:font-bold'
    . ' [&_img]:my-5 [&_img]:max-w-full [&_img]:h-auto [&_img]:rounded-2xl'
    . ' [&_ul]:my-4 [&_ul]:space-y-1.5 [&_ul]:pl-5 [&_li]:ml-0 [&_li]:list-disc'
    . ' [&_ol]:my-4 [&_ol]:space-y-1.5 [&_ol]:pl-5 [&_ol>li]:list-decimal'
    . ' [&_blockquote]:my-5 [&_blockquote]:border-l-4 [&_blockquote]:border-foreground/20 [&_blockquote]:pl-4 [&_blockquote]:italic [&_blockquote]:text-muted'
    . ' [&_table]:my-5 [&_table]:w-full [&_table]:border-collapse [&_td]:border [&_td]:border-border [&_td]:p-2.5 [&_th]:border [&_th]:border-border [&_th]:bg-foreground/[.04] [&_th]:p-2.5 [&_th]:text-left'
    . ' [&_strong]:font-bold [&_strong]:text-foreground'
    . ' [&_.ashwa-kicker]:text-[11px] [&_.ashwa-kicker]:font-bold [&_.ashwa-kicker]:tracking-[5px] [&_.ashwa-kicker]:text-muted';

$wrapClass = trim('ashwa-cms-page roar-page ' . $cssClass);

if ($template === 'about'):
    // Prefer page featured images; fall back to storefront about photos.
    $imgs = array_values(array_filter([$coverUrl, $cover2Url]));
    if (!$imgs) {
        $imgs = array_values(array_filter(array_map('ashwa_media_url', $store['storefront']['about']['images'] ?? [])));
    }
    $perks = array_values(array_filter($store['storefront']['highlights'] ?? [], static fn($h) => !empty($h['on']) && !empty($h['title'])));
    $perks = array_slice($perks, 0, 4);
?>
<div class="<?= e($wrapClass) ?>" data-page-template="about">
<section class="mx-auto max-w-6xl px-5 pt-10 sm:px-6 sm:pt-16">
  <p class="text-[11px] font-bold tracking-[5px] text-muted">OUR STORY</p>
  <?php if ($showTitle): ?>
  <h1 class="mt-4 max-w-4xl font-display text-[2.3rem] leading-[1.04] font-extrabold tracking-tight sm:text-6xl"><?= e($title) ?></h1>
  <p class="mt-4 text-sm font-semibold text-muted">— <?= e($store['name']) ?></p>
  <?php endif; ?>
</section>

<?php if ($imgs): ?>
<section class="mx-auto mt-10 grid max-w-6xl items-start gap-10 px-5 sm:mt-14 sm:px-6 <?= count($imgs) === 1 ? 'md:grid-cols-2 md:gap-16' : 'md:grid-cols-[1.1fr_1fr] md:gap-16' ?>">
  <?php if (count($imgs) === 1): ?>
    <img src="<?= e($imgs[0]) ?>" alt="<?= e($title) ?>" class="aspect-[4/5] w-full rounded-3xl object-cover">
  <?php else: ?>
    <div class="relative pr-[22%] pb-[18%]">
      <img src="<?= e($imgs[0]) ?>" alt="<?= e($title) ?>" class="aspect-[4/5] w-full rounded-3xl object-cover">
      <img src="<?= e($imgs[1]) ?>" alt="" class="absolute right-0 bottom-0 aspect-square w-[46%] rounded-3xl border-[6px] border-background object-cover shadow-2xl">
    </div>
  <?php endif; ?>
  <div class="<?= e($bodyClass) ?>"><?= $html ?></div>
</section>
<?php else: ?>
<section class="mx-auto mt-12 max-w-6xl px-5 sm:px-6">
  <div class="rounded-3xl bg-foreground/[.03] px-6 py-12 sm:px-16 sm:py-20">
    <div class="mx-auto max-w-2xl <?= e($bodyClass) ?>"><?= $html ?></div>
  </div>
</section>
<?php endif; ?>

<?php if ($perks): ?>
<section class="mx-auto mt-16 max-w-6xl px-5 sm:mt-24 sm:px-6">
  <div class="grid grid-cols-2 gap-px overflow-hidden rounded-3xl border border-border bg-border md:grid-cols-4">
    <?php foreach ($perks as $h): ?>
      <div class="bg-background p-5 sm:p-7">
        <?= ashwa_icon((string)($h['icon'] ?? 'sparkles'), 'size-6 text-foreground/70') ?>
        <p class="mt-4 font-display text-[15px] font-bold"><?= e($h['title']) ?></p>
        <?php if (!empty($h['sub'])): ?><p class="mt-1 text-[13px] text-muted"><?= e($h['sub']) ?></p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="mx-auto mt-16 mb-10 max-w-6xl px-5 sm:mt-24 sm:px-6">
  <div class="flex flex-col items-start justify-between gap-6 rounded-3xl bg-[#0b0d12] px-7 py-10 text-white sm:flex-row sm:items-center sm:px-12 sm:py-14">
    <div>
      <p class="text-[11px] font-bold tracking-[4px] text-white/50">COME SAY HELLO</p>
      <p class="mt-2 max-w-md font-display text-2xl font-extrabold tracking-tight sm:text-3xl">Find something you&apos;ll love.</p>
    </div>
    <div class="flex flex-wrap gap-3">
      <a href="<?= e(ashwa_url('shop')) ?>" class="inline-flex items-center gap-2 rounded-pill bg-white px-6 py-3 text-[13px] font-bold tracking-wide text-black uppercase">Shop now <?= ashwa_icon('arrow-right', 'size-4') ?></a>
      <a href="<?= e(ashwa_url('contact')) ?>" class="inline-flex items-center rounded-pill border border-white/20 px-6 py-3 text-[13px] font-bold tracking-wide uppercase">Contact us</a>
    </div>
  </div>
</section>
</div>

<?php elseif ($template === 'contact'):
    $c = $store['contact'] ?? [];
    $mapOn = !empty($store['storefront']['map']['on']);
    $mapQ = $mapOn ? trim((string)(($store['storefront']['map']['query'] ?? '') ?: ($c['address'] ?? ''))) : '';
    $zoom = (int)($store['storefront']['map']['zoom'] ?? 14);
    if ($zoom < 5) {
        $zoom = 5;
    }
    if ($zoom > 19) {
        $zoom = 19;
    }
    $mapEmbed = '';
    $mapDirections = $mapQ !== '' ? ('https://www.google.com/maps/search/' . rawurlencode($mapQ)) : '';
    if ($mapQ !== '') {
        $geo = function_exists('ashwa_geocode_map_query') ? ashwa_geocode_map_query($mapQ) : null;
        if ($geo) {
            $lat = (float)$geo['lat'];
            $lon = (float)$geo['lon'];
            $delta = 360 / (2 ** $zoom) * 0.45;
            $bbox = ($lon - $delta) . '%2C' . ($lat - $delta * 0.65) . '%2C' . ($lon + $delta) . '%2C' . ($lat + $delta * 0.65);
            $mapEmbed = 'https://www.openstreetmap.org/export/embed.html?bbox=' . $bbox . '&layer=mapnik&marker=' . rawurlencode($lat . ',' . $lon);
            $mapDirections = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$lat) . '&mlon=' . rawurlencode((string)$lon) . '#map=' . $zoom . '/' . rawurlencode((string)$lat) . '/' . rawurlencode((string)$lon);
        } else {
            $mapEmbed = 'https://www.google.com/maps?q=' . rawurlencode($mapQ) . '&z=' . $zoom . '&output=embed';
        }
    }
?>
<section class="<?= e($wrapClass) ?> mx-auto max-w-4xl px-5 pt-10 pb-16 sm:pt-16" data-page-template="contact">
  <p class="text-xs font-semibold tracking-[4px] text-muted">CONTACT</p>
  <?php if ($showTitle): ?>
  <h1 class="mt-3 font-display text-4xl font-extrabold tracking-tight sm:text-5xl"><?= e($title) ?></h1>
  <?php endif; ?>
  <?php if ($coverUrl): ?>
    <img src="<?= e($coverUrl) ?>" alt="" class="mt-8 aspect-[21/9] w-full rounded-3xl object-cover">
  <?php endif; ?>
  <div class="mt-8 <?= e($bodyClass) ?>"><?= $html ?></div>
  <?php if ($mapQ && $mapEmbed): ?>
    <div class="mt-8 overflow-hidden rounded-3xl border border-border">
      <iframe title="<?= e($store['name']) ?> location map" src="<?= e($mapEmbed) ?>" class="block aspect-[4/3] w-full border-0 sm:aspect-[16/7]" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
      <a href="<?= e($mapDirections) ?>" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between gap-3 bg-card px-5 py-3.5 text-sm font-semibold"><span class="flex min-w-0 items-center gap-2"><?= ashwa_icon('map-pin', 'size-4 shrink-0 text-muted') ?><span class="truncate"><?= e($mapQ) ?></span></span><span class="shrink-0 text-muted">Get directions →</span></a>
    </div>
  <?php endif; ?>
</section>

<?php else:
  $hasSidebar = in_array($sidebar, ['left', 'right'], true);
  $excerpt = trim((string)($page['excerpt'] ?? ''));
?>
<article class="<?= e($wrapClass) ?> mx-auto w-full px-5 pt-7 pb-12 sm:px-6 sm:pt-10 sm:pb-16 <?= e($max) ?>" data-page-template="<?= e($template) ?>">
  <?php if ($hasSidebar): ?>
  <div class="grid items-start gap-8 lg:grid-cols-[<?= $sidebar === 'left' ? '200px_minmax(0,1fr)' : 'minmax(0,1fr)_200px' ?>] lg:gap-12">
    <?php if ($sidebar === 'left'): ?>
      <aside class="space-y-2 border-b border-border pb-4 text-sm lg:border-b-0 lg:pb-0">
        <p class="text-[10px] font-bold tracking-[3px] text-muted uppercase">Pages</p>
        <?php foreach (ashwa_pages_list_published() as $navP): ?>
          <a href="<?= e(ashwa_page_public_url($navP)) ?>" class="block py-0.5 font-semibold <?= ((int)$navP['id'] === (int)$page['id']) ? 'text-foreground' : 'text-muted hover:text-foreground' ?>"><?= e((string)$navP['title']) ?></a>
        <?php endforeach; ?>
      </aside>
    <?php endif; ?>
    <div class="min-w-0">
      <header class="roar-page-head">
        <p class="text-[10px] font-bold tracking-[3px] text-muted uppercase"><?= e((string)$store['name']) ?></p>
        <?php if ($showTitle): ?><h1 class="roar-page-title"><?= e($title) ?></h1><?php endif; ?>
        <?php if ($excerpt !== ''): ?><p class="roar-page-excerpt"><?= e($excerpt) ?></p><?php endif; ?>
      </header>
      <?php if ($coverUrl): ?><figure class="roar-page-cover"><img src="<?= e($coverUrl) ?>" alt=""></figure><?php endif; ?>
      <?php if (trim(strip_tags($html)) !== ''): ?>
        <div class="roar-page-content mt-6 sm:mt-7 <?= e($bodyClass) ?>"><?= $html ?></div>
      <?php else: ?>
        <div class="mt-6 rounded-2xl border border-dashed border-border bg-card px-5 py-8 text-center">
          <p class="font-display text-base font-bold">Nothing here yet</p>
          <p class="mt-1 text-sm text-muted">Add content in the page editor.</p>
        </div>
      <?php endif; ?>
    </div>
    <?php if ($sidebar === 'right'): ?>
      <aside class="space-y-2 border-t border-border pt-4 text-sm lg:border-t-0 lg:pt-0">
        <p class="text-[10px] font-bold tracking-[3px] text-muted uppercase">Pages</p>
        <?php foreach (ashwa_pages_list_published() as $navP): ?>
          <a href="<?= e(ashwa_page_public_url($navP)) ?>" class="block py-0.5 font-semibold <?= ((int)$navP['id'] === (int)$page['id']) ? 'text-foreground' : 'text-muted hover:text-foreground' ?>"><?= e((string)$navP['title']) ?></a>
        <?php endforeach; ?>
      </aside>
    <?php endif; ?>
  </div>
  <?php else: ?>
  <header class="roar-page-head">
    <p class="text-[10px] font-bold tracking-[3px] text-muted uppercase"><?= e((string)$store['name']) ?></p>
    <?php if ($showTitle): ?><h1 class="roar-page-title"><?= e($title) ?></h1><?php endif; ?>
    <?php if ($excerpt !== ''): ?><p class="roar-page-excerpt"><?= e($excerpt) ?></p><?php endif; ?>
  </header>
  <?php if ($coverUrl): ?><figure class="roar-page-cover"><img src="<?= e($coverUrl) ?>" alt=""></figure><?php endif; ?>
  <?php if (trim(strip_tags($html)) !== ''): ?>
    <div class="roar-page-content mt-6 sm:mt-7 <?= e($bodyClass) ?>"><?= $html ?></div>
  <?php else: ?>
    <div class="mt-6 rounded-2xl border border-dashed border-border bg-card px-5 py-8 text-center">
      <p class="font-display text-base font-bold">Nothing here yet</p>
      <p class="mt-1 text-sm text-muted">Add content in the page editor.</p>
    </div>
  <?php endif; ?>
  <?php endif; ?>
</article>
<?php endif; ?>
