<?php
/** @var array $post */
/** @var list<array> $related */
$related = $related ?? [];
$comments = $comments ?? [];
$commentsOpen = $commentsOpen ?? false;
$commentNote = $commentNote ?? '';
$pageTitle = $post['title'] . ' — ' . $store['name'];
$cover = ashwa_post_cover_url($post['cover'] ?? null);
$when = ashwa_format_date((string)($post['published_at'] ?? ''));

if (function_exists('ashwa_builder_is') && ashwa_builder_is((string)($post['content'] ?? ''))) {
    $builderDoc = ashwa_builder_decode((string)$post['content']);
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

$body = ashwa_post_html((string)($post['content'] ?? ''));
?>
<style>
  .ashwa-post {
    margin: 0 auto;
    max-width: 48rem;
    padding: 1.25rem 1.15rem 1.5rem;
  }
  @media (min-width: 640px) {
    .ashwa-post { padding: 2rem 1.5rem 1.75rem; }
  }
  .ashwa-post h1 {
    margin: 0.5rem 0 0;
    font-family: var(--font-display, inherit);
    font-size: clamp(1.55rem, 5vw, 2.25rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.18;
    overflow: visible;
  }
  .ashwa-post-cover {
    margin: 1.25rem 0 0;
    overflow: hidden;
    border-radius: var(--radius-2xl);
    border: 1px solid var(--border);
    background: color-mix(in oklab, var(--foreground) 4%, transparent);
  }
  .ashwa-post-cover img {
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    object-fit: cover;
  }
  .ashwa-journal {
    border-top: 1px solid var(--border);
    background: color-mix(in oklab, var(--foreground) 2%, transparent);
    padding: 1.75rem 0 2.25rem;
    scroll-margin-top: 7.5rem;
  }
  .ashwa-journal-inner {
    margin: 0 auto;
    max-width: 72rem;
    padding: 0 0 0 1.15rem;
  }
  @media (min-width: 640px) {
    .ashwa-journal-inner { padding-left: 1.5rem; }
  }
  .ashwa-journal-head {
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    gap: 0.75rem;
    padding-right: 1.15rem;
    margin-bottom: 1rem;
  }
  @media (min-width: 640px) {
    .ashwa-journal-head { padding-right: 1.5rem; }
  }
  .ashwa-journal-head h2 {
    margin: 0;
    font-family: var(--font-display, inherit);
    font-size: 1.2rem;
    font-weight: 800;
    letter-spacing: -0.02em;
  }
  .ashwa-journal-scroller {
    display: flex;
    gap: 0.85rem;
    overflow-x: auto;
    overflow-y: hidden;
    -webkit-overflow-scrolling: touch;
    scroll-snap-type: x mandatory;
    scrollbar-width: thin;
    padding: 0.15rem 1.15rem 0.85rem 0;
  }
  @media (min-width: 640px) {
    .ashwa-journal-scroller { padding-right: 1.5rem; gap: 1rem; }
  }
  .ashwa-journal-card {
    flex: 0 0 min(78vw, 260px);
    scroll-snap-align: start;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--radius-2xl);
    background: var(--card, #fff);
    color: inherit;
    text-decoration: none;
    transition: transform .18s ease, box-shadow .18s ease;
  }
  @media (min-width: 640px) {
    .ashwa-journal-card { flex-basis: 240px; }
  }
  .ashwa-journal-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 12px 24px -16px rgba(0,0,0,.3);
  }
  .ashwa-journal-media {
    position: relative;
    aspect-ratio: 16 / 10;
    background: color-mix(in oklab, var(--foreground) 4%, transparent);
    overflow: hidden;
  }
  .ashwa-journal-media img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  .ashwa-journal-body { padding: 0.85rem 0.95rem 1rem; }
  .ashwa-journal-meta {
    margin: 0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    color: var(--muted);
  }
  .ashwa-journal-title {
    margin: 0.35rem 0 0;
    font-family: var(--font-display, inherit);
    font-size: 0.95rem;
    font-weight: 700;
    line-height: 1.3;
    color: var(--foreground);
  }
  .ashwa-journal-card:hover .ashwa-journal-title { color: var(--accent, #2563eb); }
  .ashwa-journal-read {
    display: inline-flex;
    margin-top: 0.55rem;
    font-size: 12px;
    font-weight: 700;
    color: var(--accent, #2563eb);
  }
</style>

<article class="ashwa-post">
  <a href="<?= e(ashwa_blog_index_url()) ?>" class="inline-flex items-center gap-1.5 text-[13px] font-semibold text-muted transition hover:text-foreground"><?= ashwa_icon('arrow-left', 'size-3.5') ?> All news</a>

  <header class="mt-4 sm:mt-5">
    <p class="text-[10px] font-bold tracking-[3px] text-muted uppercase"><?= e((string)$post['category']) ?><?= $when !== '' ? ' · ' . e($when) : '' ?></p>
    <h1><?= e($post['title']) ?></h1>
    <?php if (!empty($post['excerpt'])): ?>
      <p class="mt-3 text-[15px] leading-relaxed text-muted sm:text-[15.5px]"><?= e($post['excerpt']) ?></p>
    <?php endif; ?>
  </header>

  <?php if ($cover): ?>
    <figure class="ashwa-post-cover">
      <img src="<?= e($cover) ?>" alt="">
    </figure>
  <?php endif; ?>

  <?php if ($body !== ''): ?>
    <div class="ashwa-page-body prose-ashwa mt-7 text-[15.5px] leading-[1.75] text-foreground/90 sm:mt-8 sm:text-[16px] [&_a]:font-semibold [&_a]:text-accent [&_a]:underline [&_a]:underline-offset-4 [&_h2]:mt-8 [&_h2]:font-display [&_h2]:text-[1.25rem] [&_h2]:font-extrabold [&_h2]:tracking-tight sm:[&_h2]:text-[1.35rem] [&_h3]:mt-6 [&_h3]:font-display [&_h3]:text-lg [&_h3]:font-bold [&_img]:max-w-full [&_img]:h-auto [&_li]:ml-5 [&_li]:list-disc [&_ol>li]:list-decimal [&_strong]:font-bold [&_strong]:text-foreground [&_table]:w-full [&_ul]:space-y-1.5 [&_ul]:pt-1">
      <?= $body ?>
    </div>
  <?php else: ?>
    <div class="mt-8 rounded-2xl border border-dashed border-border bg-card px-5 py-10 text-center">
      <p class="font-display text-lg font-bold">Story coming soon</p>
      <p class="mt-1 text-sm text-muted">Full article is being written. Browse the shop in the meantime.</p>
    </div>
  <?php endif; ?>

  <section class="mt-9 border-t border-border pt-6" aria-label="Comments">
    <h2 class="font-display text-lg font-extrabold tracking-tight">Comments<?php if (!empty($comments)): ?> <span class="text-muted">(<?= count($comments) ?>)</span><?php endif; ?></h2>
    <?php if (!empty($commentNote)): ?>
      <p class="mt-3 rounded-xl border border-border bg-card px-3 py-2 text-[13px]"><?= e($commentNote) ?></p>
    <?php endif; ?>
    <?php if (!empty($comments)): ?>
      <ol class="mt-4 space-y-3">
        <?php foreach ($comments as $c): ?>
          <li class="rounded-2xl border border-border bg-card px-4 py-3">
            <p class="text-[13px] font-semibold"><?= e((string)$c['author_name']) ?> <span class="font-normal text-muted">· <?= e(ashwa_format_date((string)($c['created_at'] ?? ''), true)) ?></span></p>
            <p class="mt-1.5 whitespace-pre-wrap text-[14px] leading-relaxed"><?= e((string)$c['body']) ?></p>
          </li>
        <?php endforeach; ?>
      </ol>
    <?php elseif (empty($commentNote)): ?>
      <p class="mt-2 text-[13px] text-muted"><?= !empty($commentsOpen) ? 'Be the first to comment.' : 'Comments are closed.' ?></p>
    <?php endif; ?>
    <?php if (!empty($commentsOpen)): ?>
      <form method="post" class="mt-4 space-y-2">
        <?= ashwa_csrf_field() ?>
        <input type="hidden" name="action" value="comment">
        <input type="text" name="website" value="" tabindex="-1" autocomplete="off" class="absolute -left-[9999px] h-0 w-0 opacity-0" aria-hidden="true">
        <div class="grid gap-2 sm:grid-cols-2">
          <input name="author_name" required maxlength="80" placeholder="Name" class="w-full rounded-xl border border-border bg-background px-3 py-2 text-[14px] outline-none">
          <input type="email" name="author_email" required maxlength="180" placeholder="Email" class="w-full rounded-xl border border-border bg-background px-3 py-2 text-[14px] outline-none">
        </div>
        <textarea name="body" required maxlength="2000" rows="4" placeholder="Comment" class="w-full rounded-xl border border-border bg-background px-3 py-2 text-[14px] outline-none"></textarea>
        <button type="submit" class="inline-flex items-center rounded-pill bg-foreground px-4 py-2.5 text-[13px] font-bold text-background">Post comment</button>
      </form>
    <?php endif; ?>
  </section>

  <div class="mt-9 flex flex-wrap items-center justify-between gap-3 border-t border-border pt-5 sm:mt-10 sm:pt-6">
    <a href="<?= e(ashwa_blog_index_url()) ?>" class="text-[13px] font-semibold text-muted hover:text-foreground">← More stories</a>
    <a href="<?= e(ashwa_url('shop')) ?>" class="inline-flex items-center gap-1.5 rounded-pill bg-foreground px-4 py-2.5 text-[13px] font-bold text-background">Shop the collection <?= ashwa_icon('arrow-right', 'size-3.5') ?></a>
  </div>
</article>

<?php if ($related): ?>
<section class="ashwa-journal" aria-label="More from the journal">
  <div class="ashwa-journal-inner">
    <div class="ashwa-journal-head">
      <h2>More from the journal</h2>
      <a href="<?= e(ashwa_blog_index_url()) ?>" class="text-[13px] font-bold text-accent">View all</a>
    </div>
    <div class="ashwa-journal-scroller" role="list">
      <?php foreach ($related as $p):
        $rc = ashwa_post_cover_url($p['cover'] ?? null);
        $rw = ashwa_format_date((string)($p['published_at'] ?? ''));
      ?>
        <a role="listitem" href="<?= e(ashwa_post_permalink($p)) ?>" class="ashwa-journal-card">
          <div class="ashwa-journal-media">
            <?php if ($rc): ?><img src="<?= e($rc) ?>" alt=""><?php endif; ?>
          </div>
          <div class="ashwa-journal-body">
            <p class="ashwa-journal-meta"><?= e((string)$p['category']) ?><?= $rw !== '' ? ' · ' . e($rw) : '' ?></p>
            <h3 class="ashwa-journal-title"><?= e($p['title']) ?></h3>
            <span class="ashwa-journal-read">Read →</span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>
