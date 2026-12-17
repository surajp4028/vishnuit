<?php
/** Our story — mirrors Vishnuit catalog about page. */
$pageTitle = 'About — ' . $store['name'];
$imgs = array_values(array_filter(array_map('ashwa_media_url', $store['storefront']['about']['images'] ?? [])));
$heading = trim((string)(($store['storefront']['about']['heading'] ?? '') ?: ($store['tagline'] ?? '') ?: ('The story of ' . $store['name'])));
$paras = preg_split('/\n\s*\n/', (string)($store['about'] ?: "We're a small, passionate team bringing you pieces we truly love. Every order is packed with care — thank you for supporting us!")) ?: [];
$paras = array_values(array_filter(array_map('trim', $paras)));
$perks = array_values(array_filter($store['storefront']['highlights'] ?? [], static fn($h) => !empty($h['on']) && !empty($h['title'])));
$perks = array_slice($perks, 0, 4);
?>
<section class="mx-auto max-w-6xl px-5 pt-10 sm:px-6 sm:pt-16">
  <p class="text-[11px] font-bold tracking-[5px] text-muted">OUR STORY</p>
  <h1 class="mt-4 max-w-4xl font-display text-[2.3rem] leading-[1.04] font-extrabold tracking-tight sm:text-6xl"><?= e($heading) ?></h1>
  <p class="mt-4 text-sm font-semibold text-muted">— <?= e($store['name']) ?></p>
</section>

<?php if (!$imgs): ?>
<section class="mx-auto mt-12 max-w-6xl px-5 sm:px-6">
  <div class="rounded-3xl bg-foreground/[.03] px-6 py-12 sm:px-16 sm:py-20">
    <div class="mx-auto max-w-2xl text-center">
      <?php if ($paras): ?><p class="text-[17px] leading-relaxed text-foreground/85 sm:text-lg"><?= e($paras[0]) ?></p><?php endif; ?>
      <?php foreach (array_slice($paras, 1) as $p): ?><p class="mt-5 text-[16px] leading-relaxed whitespace-pre-line text-foreground/75"><?= e($p) ?></p><?php endforeach; ?>
    </div>
  </div>
</section>
<?php elseif (count($imgs) === 1): ?>
<section class="mx-auto mt-10 grid max-w-6xl items-center gap-10 px-5 sm:mt-14 sm:px-6 md:grid-cols-2 md:gap-16">
  <img src="<?= e($imgs[0]) ?>" alt="<?= e($store['name']) ?>" class="aspect-[4/5] w-full rounded-3xl object-cover">
  <div>
    <?php if ($paras): ?><p class="text-[17px] leading-relaxed text-foreground/85 first-letter:float-left first-letter:mr-3 first-letter:font-display first-letter:text-[4.2rem] first-letter:leading-[.8] first-letter:font-extrabold sm:text-lg"><?= e($paras[0]) ?></p><?php endif; ?>
    <?php foreach (array_slice($paras, 1) as $p): ?><p class="mt-5 text-[16px] leading-relaxed whitespace-pre-line text-foreground/75"><?= e($p) ?></p><?php endforeach; ?>
  </div>
</section>
<?php else: ?>
<section class="mx-auto mt-10 grid max-w-6xl items-center gap-12 px-5 sm:mt-14 sm:px-6 md:grid-cols-[1.1fr_1fr] md:gap-16">
  <div class="relative pr-[22%] pb-[18%]">
    <img src="<?= e($imgs[0]) ?>" alt="<?= e($store['name']) ?>" class="aspect-[4/5] w-full rounded-3xl object-cover">
    <img src="<?= e($imgs[1]) ?>" alt="" class="absolute right-0 bottom-0 aspect-square w-[46%] rounded-3xl border-[6px] border-background object-cover shadow-2xl">
  </div>
  <div>
    <?php if ($paras): ?><p class="text-[17px] leading-relaxed text-foreground/85 first-letter:float-left first-letter:mr-3 first-letter:font-display first-letter:text-[4.2rem] first-letter:leading-[.8] first-letter:font-extrabold sm:text-lg"><?= e($paras[0]) ?></p><?php endif; ?>
    <?php foreach (array_slice($paras, 1) as $p): ?><p class="mt-5 text-[16px] leading-relaxed whitespace-pre-line text-foreground/75"><?= e($p) ?></p><?php endforeach; ?>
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

<section class="mx-auto mt-16 max-w-6xl px-5 sm:mt-24 sm:px-6">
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
