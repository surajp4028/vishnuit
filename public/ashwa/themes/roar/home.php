<?php
/** @var list<array> $posts */
$pageTitle = 'News — ' . $store['name'];
?>
<style>
  .ashwa-news-head {
    margin: 0 auto;
    max-width: 72rem;
    padding: 1.15rem 1rem 0.85rem;
  }
  @media (min-width: 640px) {
    .ashwa-news-head { padding: 2rem 1.5rem 1.15rem; }
  }
  .ashwa-news-head .eyebrow {
    margin: 0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.22em;
    text-transform: uppercase;
    color: var(--muted);
  }
  .ashwa-news-head h1 {
    margin: 0.4rem 0 0;
    font-family: var(--font-display, inherit);
    font-size: clamp(1.55rem, 2.4vw, 2rem);
    font-weight: 800;
    letter-spacing: -0.03em;
    line-height: 1.2;
    overflow: visible;
  }
  .ashwa-news-head .count {
    margin: 0.35rem 0 0;
    font-size: 13px;
    color: var(--muted);
  }
  .ashwa-news-head .rule {
    margin-top: 1rem;
    border: 0;
    border-top: 1px solid var(--border);
  }
  .ashwa-news-grid-wrap {
    margin: 0 auto;
    max-width: 72rem;
    padding: 0.85rem 1rem 3.5rem;
  }
  @media (min-width: 640px) {
    .ashwa-news-grid-wrap { padding: 1.25rem 1.5rem 4.5rem; }
  }
  .ashwa-news-grid {
    display: grid;
    gap: 1rem;
    grid-template-columns: 1fr;
  }
  @media (min-width: 700px) {
    .ashwa-news-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (min-width: 1024px) {
    .ashwa-news-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
  }
  .ashwa-news-card {
    display: flex;
    flex-direction: column;
    min-height: 0;
    overflow: hidden;
    border: 1px solid var(--border);
    border-radius: var(--radius-2xl);
    background: var(--card, #fff);
    color: inherit;
    text-decoration: none;
    transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
  }
  .ashwa-news-card:hover {
    transform: translateY(-2px);
    border-color: color-mix(in oklab, var(--foreground) 22%, transparent);
    box-shadow: 0 14px 28px -18px rgba(0,0,0,.35);
  }
  .ashwa-news-card.is-featured {
    grid-column: 1 / -1;
  }
  @media (min-width: 700px) {
    .ashwa-news-card.is-featured {
      grid-column: span 2;
      flex-direction: row;
      align-items: stretch;
    }
  }
  @media (min-width: 1024px) {
    .ashwa-news-card.is-featured { grid-column: span 2; }
  }
  .ashwa-news-media {
    position: relative;
    flex: 0 0 auto;
    aspect-ratio: 16 / 10;
    background: color-mix(in oklab, var(--foreground) 4%, transparent);
    overflow: hidden;
  }
  @media (min-width: 700px) {
    .ashwa-news-card.is-featured .ashwa-news-media {
      width: 48%;
      aspect-ratio: auto;
      min-height: 220px;
      align-self: stretch;
    }
  }
  .ashwa-news-media img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    transition: transform .5s ease;
  }
  .ashwa-news-card:hover .ashwa-news-media img { transform: scale(1.03); }
  .ashwa-news-badge {
    position: absolute;
    top: 0.75rem;
    left: 0.75rem;
    z-index: 1;
    border-radius: var(--radius-md);
    background: rgba(255,255,255,.95);
    color: #111;
    padding: 0.2rem 0.5rem;
    font-size: 10px;
    font-weight: 800;
    letter-spacing: 0.08em;
  }
  .ashwa-news-body {
    display: flex;
    flex-direction: column;
    flex: 1 1 auto;
    min-width: 0;
    padding: 0.95rem 1rem 1.1rem;
  }
  @media (min-width: 700px) {
    .ashwa-news-card.is-featured .ashwa-news-body {
      justify-content: center;
      padding: 1.35rem 1.5rem;
    }
  }
  .ashwa-news-meta {
    margin: 0;
    font-size: 10px;
    font-weight: 700;
    letter-spacing: 0.14em;
    text-transform: uppercase;
    color: var(--muted);
  }
  .ashwa-news-title {
    margin: 0.45rem 0 0;
    font-family: var(--font-display, inherit);
    font-size: 1.05rem;
    font-weight: 800;
    letter-spacing: -0.02em;
    line-height: 1.25;
    color: var(--foreground);
  }
  .ashwa-news-card.is-featured .ashwa-news-title {
    font-size: clamp(1.25rem, 2vw, 1.65rem);
    line-height: 1.2;
  }
  .ashwa-news-card:hover .ashwa-news-title { color: var(--accent, #2563eb); }
  .ashwa-news-excerpt {
    margin: 0.45rem 0 0;
    font-size: 13.5px;
    line-height: 1.55;
    color: var(--muted);
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    overflow: hidden;
  }
  .ashwa-news-card.is-featured .ashwa-news-excerpt { -webkit-line-clamp: 3; }
  .ashwa-news-read {
    margin-top: 0.75rem;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    font-size: 13px;
    font-weight: 700;
    color: var(--accent, #2563eb);
  }
</style>

<?php
$blogTotal = (int)($blogTotal ?? count($posts));
$blogPage = (int)($blogPage ?? 1);
$blogPages = (int)($blogPages ?? 1);
$blogBase = (string)($blogBase ?? ashwa_blog_index_url());
$blogCategory = $blogCategory ?? null;
?>
<section class="ashwa-news-head">
  <p class="eyebrow">Blog &amp; news</p>
  <h1><?= !empty($blogCategory['name']) ? e((string)$blogCategory['name']) : ('From ' . e($store['name'])) ?></h1>
  <p class="count"><?= $blogTotal ?> stor<?= $blogTotal === 1 ? 'y' : 'ies' ?> · updates, tips &amp; offers</p>
  <hr class="rule">
</section>

<section class="ashwa-news-grid-wrap">
  <?php if (!$posts): ?>
    <div class="rounded-2xl border border-border bg-card px-6 py-14 text-center">
      <p class="font-display text-xl font-bold">No posts yet</p>
      <p class="mt-2 text-sm text-muted">Check back soon for news and updates.</p>
    </div>
  <?php else: ?>
    <div class="ashwa-news-grid">
      <?php foreach ($posts as $i => $p):
        $cover = ashwa_post_cover_url($p['cover'] ?? null);
        $when = ashwa_format_date((string)($p['published_at'] ?? ''));
        $featured = $i === 0 && $blogPage === 1;
      ?>
        <a href="<?= e(ashwa_post_permalink($p)) ?>" class="ashwa-news-card<?= $featured ? ' is-featured' : '' ?>">
          <div class="ashwa-news-media">
            <?php if ($cover): ?>
              <img src="<?= e($cover) ?>" alt="">
            <?php endif; ?>
            <?php if ($featured): ?><span class="ashwa-news-badge">FEATURED</span><?php endif; ?>
          </div>
          <div class="ashwa-news-body">
            <p class="ashwa-news-meta"><?= e(ashwa_post_category_label($p)) ?><?= $when !== '' ? ' · ' . e($when) : '' ?></p>
            <h2 class="ashwa-news-title"><?= e($p['title']) ?></h2>
            <?php if (!empty($p['excerpt'])): ?>
              <p class="ashwa-news-excerpt"><?= e($p['excerpt']) ?></p>
            <?php endif; ?>
            <span class="ashwa-news-read">Read <?= ashwa_icon('arrow-right', 'size-3.5') ?></span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($blogPages > 1): ?>
      <nav class="mt-8 flex items-center justify-center gap-2 text-sm" aria-label="Blog pages">
        <?php if ($blogPage > 1): ?>
          <a class="rounded-lg border border-border px-3 py-1.5 font-semibold" href="<?= e(ashwa_paged_url($blogBase, $blogPage - 1)) ?>">Previous</a>
        <?php endif; ?>
        <span class="text-muted">Page <?= $blogPage ?> of <?= $blogPages ?></span>
        <?php if ($blogPage < $blogPages): ?>
          <a class="rounded-lg border border-border px-3 py-1.5 font-semibold" href="<?= e(ashwa_paged_url($blogBase, $blogPage + 1)) ?>">Next</a>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>
