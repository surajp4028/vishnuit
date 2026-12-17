<?php
/** Exact Vishnuit policy page (catalog/[handle]/policy/[type]/page.tsx). */
$pageTitle = ($titles[$key] ?? 'Page') . ' — ' . $store['name'];
?>
<section class="mx-auto max-w-3xl px-5 pt-10 sm:pt-16">
  <p class="text-xs font-semibold tracking-[4px] text-muted"><?= e(strtoupper($store['name'])) ?></p>
  <h1 class="mt-3 font-display text-4xl font-extrabold tracking-tight"><?= e($titles[$key] ?? 'Page') ?></h1>
  <div class="mt-8 text-[16px] leading-relaxed whitespace-pre-line text-foreground/85"><?= e($contentText) ?></div>
</section>
