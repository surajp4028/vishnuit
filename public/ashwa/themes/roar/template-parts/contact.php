<?php
/** Exact Vishnuit catalog contact page. */
$c = $store['contact'];
$pageTitle = 'Contact — ' . $store['name'];
$okUrl = static function (?string $v): bool {
    return (bool)preg_match('#^https?://[^\s/]+\.[^\s]+#i', (string)$v);
};
$rows = [];
if (!empty($c['whatsapp'])) {
    $wa = preg_replace('/\D/', '', (string)$c['whatsapp']);
    $rows[] = ['icon' => 'message-circle', 'label' => 'WhatsApp', 'value' => '+' . $wa, 'href' => 'https://wa.me/' . $wa];
}
if (!empty($c['phone'])) {
    $rows[] = ['icon' => 'phone', 'label' => 'Call', 'value' => $c['phone'], 'href' => 'tel:' . $c['phone']];
}
if (!empty($c['email'])) {
    $rows[] = ['icon' => 'mail', 'label' => 'Email', 'value' => $c['email'], 'href' => 'mailto:' . $c['email']];
}
foreach ([
    ['instagram', 'instagram', 'Instagram'],
    ['facebook', 'facebook', 'Facebook'],
    ['youtube', 'youtube', 'YouTube'],
    ['pinterest', 'pinterest', 'Pinterest'],
    ['x', 'x-twitter', 'X'],
] as [$key, $icon, $lab]) {
    if ($okUrl($c[$key] ?? null)) {
        $rows[] = [
            'icon' => $icon,
            'label' => $lab,
            'value' => preg_replace('#^https?://(www\.)?#i', '', (string)$c[$key]),
            'href' => $c[$key],
        ];
    }
}
if (!empty($c['address'])) {
    $rows[] = [
        'icon' => 'map-pin',
        'label' => 'Visit',
        'value' => $c['address'],
        'href' => 'https://www.google.com/maps/search/' . rawurlencode($c['address']),
    ];
}
$mapOn = !empty($store['storefront']['map']['on']);
$mapQ = $mapOn ? trim((string)(($store['storefront']['map']['query'] ?? '') ?: ($c['address'] ?? ''))) : '';
$zoom = (int)($store['storefront']['map']['zoom'] ?? 14);
if ($zoom < 5) {
    $zoom = 5;
}
if ($zoom > 19) {
    $zoom = 19;
}
// OpenStreetMap embed (works without API key; not blocked by shared XAMPP CSPs that omit Google).
$mapEmbed = '';
$mapDirections = $mapQ !== '' ? ('https://www.google.com/maps/search/' . rawurlencode($mapQ)) : '';
if ($mapQ !== '') {
    $geo = ashwa_geocode_map_query($mapQ);
    if ($geo) {
        $lat = (float)$geo['lat'];
        $lon = (float)$geo['lon'];
        // Rough bbox from zoom (degrees). Higher zoom = tighter box.
        $delta = 360 / (2 ** $zoom) * 0.45;
        $bbox = ($lon - $delta) . '%2C' . ($lat - $delta * 0.65) . '%2C' . ($lon + $delta) . '%2C' . ($lat + $delta * 0.65);
        $mapEmbed = 'https://www.openstreetmap.org/export/embed.html?bbox=' . $bbox . '&layer=mapnik&marker=' . rawurlencode($lat . ',' . $lon);
        $mapDirections = 'https://www.openstreetmap.org/?mlat=' . rawurlencode((string)$lat) . '&mlon=' . rawurlencode((string)$lon) . '#map=' . $zoom . '/' . rawurlencode((string)$lat) . '/' . rawurlencode((string)$lon);
    } else {
        // Fallback: Google embed (allowed by Ashwa CSP) when geocode fails.
        $mapEmbed = 'https://www.google.com/maps?q=' . rawurlencode($mapQ) . '&z=' . $zoom . '&output=embed';
    }
}
?>
<section class="mx-auto max-w-4xl px-5 pt-10 sm:pt-16">
  <p class="text-xs font-semibold tracking-[4px] text-muted">CONTACT</p>
  <h1 class="mt-3 font-display text-4xl font-extrabold tracking-tight sm:text-5xl">We&apos;d love to hear from you</h1>
  <div class="mt-10 grid gap-3 sm:grid-cols-2">
    <?php foreach ($rows as $r): ?>
      <a href="<?= e($r['href']) ?>"<?= str_starts_with($r['href'], 'http') ? ' target="_blank" rel="noopener noreferrer"' : '' ?> class="flex items-start gap-4 rounded-2xl border border-border p-5 transition hover:border-foreground/40">
        <span class="grid size-11 shrink-0 place-items-center rounded-full bg-foreground text-background"><?= ashwa_icon($r['icon'], 'size-5') ?></span>
        <span class="min-w-0"><span class="block text-xs font-semibold tracking-widest text-muted uppercase"><?= e($r['label']) ?></span><span class="mt-1 block font-semibold break-words whitespace-pre-line"><?= e($r['value']) ?></span></span>
      </a>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="text-muted">Contact details coming soon.</p><?php endif; ?>
  </div>
  <?php if ($mapQ && $mapEmbed): ?>
    <div class="mt-8 overflow-hidden rounded-3xl border border-border">
      <iframe title="<?= e($store['name']) ?> location map" src="<?= e($mapEmbed) ?>" class="block aspect-[4/3] w-full border-0 sm:aspect-[16/7]" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>
      <a href="<?= e($mapDirections) ?>" target="_blank" rel="noopener noreferrer" class="flex items-center justify-between gap-3 bg-card px-5 py-3.5 text-sm font-semibold"><span class="flex min-w-0 items-center gap-2"><?= ashwa_icon('map-pin', 'size-4 shrink-0 text-muted') ?><span class="truncate"><?= e($mapQ) ?></span></span><span class="shrink-0 text-muted">Get directions →</span></a>
    </div>
  <?php endif; ?>
</section>
