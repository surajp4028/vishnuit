<?php
declare(strict_types=1);

/**
 * Seed a fashion-style demo catalog (categories, attributes, products, banners, reviews).
 * Downloads coherent fashion photos into uploads/ (Unsplash CDN — redistributable for demo).
 */

/** @return list<string> */
function ashwa_seed_demo_steps(): array
{
    return ['categories', 'media', 'products', 'storefront', 'pages', 'blog', 'reviews', 'home'];
}

/**
 * Run the full seed or one animated step.
 *
 * @return array{ok:bool,step?:string,done?:bool,products_added?:int,products_updated?:int,categories?:int,attributes?:int,reviews?:int,banners?:int,message?:string}
 */
function ashwa_seed_demo(bool $forceImages = false, ?string $step = null): array
{
    if ($step !== null && $step !== 'all') {
        throw new InvalidArgumentException('Start a full import from the theme library.');
    }
    $db = ashwa_db();
    $folder = 'roar-demo/' . bin2hex(random_bytes(12));
    $totals = ['ok' => true, 'step' => 'all', 'done' => true];
    $db->beginTransaction();
    try {
        // Core (ashwa_theme_demo_import) snapshots pages/options for Undo before calling this.
        ashwa_option_set('_demo_media_folder', $folder, false);
        foreach (ashwa_seed_demo_steps() as $name) {
            $result = ashwa_seed_demo_step($name, $forceImages);
            if (empty($result['ok'])) throw new RuntimeException('Demo stage failed: ' . $name);
            foreach (['products_added', 'products_updated', 'categories', 'attributes', 'reviews', 'banners'] as $key) {
                $totals[$key] = ($totals[$key] ?? 0) + (int)($result[$key] ?? 0);
            }
        }
        $db->commit();
        @rmdir(ashwa_uploads_dir() . '/' . $folder); // only removes it when every photo was reused
        return $totals;
    } catch (Throwable $e) {
        if ($db->inTransaction()) $db->rollBack();
        ashwa_rrmdir(ashwa_uploads_dir() . '/' . $folder);
        throw $e;
    }
}

/**
 * @return array{ok:bool,step:string,done:bool,products_added?:int,products_updated?:int,categories?:int,attributes?:int,reviews?:int,banners?:int,message?:string}
 */
function ashwa_seed_demo_step(string $step, bool $forceImages = false): array
{
    return match ($step) {
        'categories' => ashwa_seed_demo_categories(),
        'media' => ashwa_seed_demo_media($forceImages),
        'products' => ashwa_seed_demo_products(),
        'storefront' => ashwa_seed_demo_storefront(),
        'pages' => ashwa_seed_demo_pages(),
        'blog' => ashwa_seed_demo_blog(),
        'reviews' => ashwa_seed_demo_reviews(),
        'home' => ashwa_seed_demo_home(),
        default => throw new InvalidArgumentException('Unknown demo seed step.'),
    };
}

/** @return array{ok:bool,step:string,done:bool,categories:int,attributes:int,message:string} */
function ashwa_seed_demo_categories(): array
{
    if (function_exists('ashwa_ensure_uncategorised')) {
        ashwa_ensure_uncategorised();
    }
    $catT = ashwa_table('categories');
    $cats = [
        ['Ethnic wear', 'ethnic-wear', 1],
        ['Sarees', 'sarees', 2],
        ['Kurtas', 'kurtas', 3],
        ['Ready-to-wear', 'ready-to-wear', 4],
        ['Accessories', 'accessories', 5],
    ];
    $catIds = [];
    $n = 0;
    foreach ($cats as [$name, $slug, $sort]) {
        $ex = ashwa_fetch("SELECT id FROM `{$catT}` WHERE slug=?", [$slug]);
        if ($ex) {
            $catIds[$slug] = (int)$ex['id'];
        } else {
            ashwa_exec("INSERT INTO `{$catT}` (name, slug, sort) VALUES (?,?,?)", [$name, $slug, $sort]);
            $catIds[$slug] = (int)ashwa_insert_id();
            $n++;
        }
    }

    $kids = [
        ['Banarasi', 'banarasi', 'sarees', 1],
        ['Silk', 'silk-sarees', 'sarees', 2],
        ['Cotton kurtas', 'cotton-kurtas', 'kurtas', 1],
        ['Festive sets', 'festive-sets', 'ready-to-wear', 1],
    ];
    foreach ($kids as [$name, $slug, $parent, $sort]) {
        $ex = ashwa_fetch("SELECT id FROM `{$catT}` WHERE slug=?", [$slug]);
        if ($ex) {
            continue;
        }
        ashwa_exec("INSERT INTO `{$catT}` (parent_id, name, slug, sort) VALUES (?,?,?,?)", [$catIds[$parent], $name, $slug, $sort]);
        $n++;
    }

    $attrs = [
        ['name' => 'Size', 'values' => ['XS', 'S', 'M', 'L', 'XL']],
        ['name' => 'Colour', 'values' => ['Ivory', 'Olive', 'Charcoal', 'Rose', 'Navy']],
        ['name' => 'Blouse size', 'values' => ['32', '34', '36', '38']],
        ['name' => 'Fabric', 'values' => ['Silk', 'Cotton', 'Linen', 'Tissue']],
    ];
    if (!ashwa_option('store_attributes')) ashwa_option_set('store_attributes', $attrs);

    return [
        'ok' => true,
        'step' => 'categories',
        'done' => false,
        'categories' => max($n, count($cats) + count($kids)),
        'attributes' => count($attrs),
        'message' => 'Categories & attribute library ready.',
    ];
}

/** Pull a demo slide down a little so the side frames sit darker than the bright center. */
function ashwa_seed_demo_shade_jpeg(string $full, int $brightness): void
{
    if ($brightness === 0 || !ashwa_image_fits_budget($full) || !function_exists('imagecreatefromstring')) {
        return;
    }
    $bin = @file_get_contents($full);
    if (!is_string($bin) || $bin === '') {
        return;
    }
    $im = @imagecreatefromstring($bin);
    if (!$im) {
        return;
    }
    imagefilter($im, IMG_FILTER_CONTRAST, -18);
    imagefilter($im, IMG_FILTER_BRIGHTNESS, $brightness);
    imagefilter($im, IMG_FILTER_COLORIZE, -10, -2, -16);
    imagejpeg($im, $full, 86);
    imagedestroy($im);
}

/** Download fashion images; paths stored in option for later product step. */
function ashwa_seed_demo_media(bool $forceImages = false): array
{
    $uploads = ashwa_uploads_dir();
    $ym = (string)ashwa_option('_demo_media_folder');
    if (!preg_match('#^roar-demo/[a-f0-9]{24}$#D', $ym)) throw new RuntimeException('Demo import context missing.');
    $dir = $uploads . '/' . $ym;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $fetchFashion = static function (string $name, string $url, int $shade = 0) use ($ym, $forceImages): string {
        $rel = $ym . '/' . $name . '.jpg';
        $full = ashwa_uploads_dir() . '/' . $rel;
        $bundled = dirname(__DIR__) . '/assets/demo/' . $name . '.jpg';
        $kept = false;
        // Re-import: reuse the photo an earlier import put in the media library instead of a second copy.
        if (!$forceImages) {
            $t = ashwa_table('media');
            foreach (ashwa_fetch_all("SELECT path FROM `{$t}` WHERE name=? ORDER BY id DESC LIMIT 5", [$name . '.jpg']) as $prev) {
                $prevPath = (string)$prev['path'];
                $prevFull = ashwa_uploads_dir() . '/' . $prevPath;
                if ($prevPath !== '' && !str_contains($prevPath, '..') && is_file($prevFull) && filesize($prevFull) > 5000) {
                    return $prevPath;
                }
            }
        }
        if (is_file($bundled)) {
            if (!is_dir(dirname($full))) {
                mkdir(dirname($full), 0755, true);
            }
            if (!@copy($bundled, $full) || !is_file($full) || filesize($full) < 100) {
                throw new RuntimeException('Could not copy bundled photo.');
            }
            $kept = true;
        } elseif (is_file($full) && !$forceImages && filesize($full) > 20000) {
            $kept = true;
        }
        if (!$kept) {
        $bin = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS => 3,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 20,
                CURLOPT_USERAGENT => 'AshwaDemoSeed/1.0',
            ]);
            $bin = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 400 || !$bin) {
                $bin = null;
            }
        }
        if ($bin === null) {
            $ctx = stream_context_create(['http' => ['timeout' => 20, 'header' => "User-Agent: AshwaDemoSeed/1.0\r\n"]]);
            $bin = @file_get_contents($url, false, $ctx) ?: null;
        }
        if ($bin && strlen($bin) > 5000) {
            file_put_contents($full, $bin);
            if ($shade !== 0) {
                ashwa_seed_demo_shade_jpeg($full, $shade);
            }
        } elseif (!is_file($full) && function_exists('imagecreatetruecolor')) {
            $im = imagecreatetruecolor(900, 1200);
            for ($y = 0; $y < 1200; $y++) {
                $t = $y / 1200;
                $col = imagecolorallocate($im, (int)(40 + 80 * $t), (int)(35 + 40 * $t), (int)(50 + 30 * (1 - $t)));
                imageline($im, 0, $y, 900, $y, $col);
            }
            imagejpeg($im, $full, 88);
            imagedestroy($im);
        }
        }
        if (!is_file($full) || filesize($full) < 100) {
            throw new RuntimeException('Demo photo could not be imported.');
        }
        $size = @getimagesize($full);
        if (!$size || empty($size[0]) || empty($size[1])) {
            throw new RuntimeException('Demo photo could not be imported.');
        }
        if (is_file($full)) {
            $t = ashwa_table('media');
            $kind = 'product';
            if (str_contains($name, 'banner') || str_contains($name, 'about') || str_contains($name, 'slide') || str_contains($name, 'slider')) {
                $kind = 'banner';
            }
            $ex = ashwa_fetch("SELECT id FROM `{$t}` WHERE path=?", [$rel]);
            if ($ex) {
                ashwa_exec("UPDATE `{$t}` SET name=?, mime=?, bytes=?, width=?, height=?, kind=? WHERE id=?", [
                    $name . '.jpg', 'image/jpeg', (int)@filesize($full), $size[0], $size[1], $kind, (int)$ex['id'],
                ]);
            } else {
                ashwa_exec("INSERT INTO `{$t}` (path, name, mime, bytes, width, height, kind) VALUES (?,?,?,?,?,?,?)", [
                    $rel, $name . '.jpg', 'image/jpeg', (int)@filesize($full), $size[0], $size[1], $kind,
                ]);
            }
        }
        return $rel;
    };

    $u = static fn(string $id, string $sig = '') =>
        'https://images.unsplash.com/' . $id . '?auto=format&fit=crop&w=900&h=1200&q=80' . ($sig ? '&' . $sig : '');

    // Center stays bright (hat + sea). Side slides are a step darker, same idea as the preview:
    // a bright summer slide between two low, leafy fashion frames. Pexels license, not a theme marketplace asset.
    $px = static fn(int $id): string =>
        'https://images.pexels.com/photos/' . $id . '/pexels-photo-' . $id . '.jpeg?auto=compress&cs=tinysrgb&w=1600&h=900&fit=crop';
    $slider1 = $fetchFashion('demo-slider-1', $px(31482349), -28);
    $slider2 = $fetchFashion('demo-slider-2', $px(1382731), -46);
    $slider3 = $fetchFashion('demo-slider-3', $px(17806539), -8);
    $paths = [
        'slider1' => $slider1,
        'slider2' => $slider2,
        'slider3' => $slider3,
        'bannerA' => $slider1,
        'bannerB' => $slider2,
        'bannerC' => $slider3,
        'about' => $fetchFashion('demo-about', $u('photo-1558171813-4c088753af8f')),
        'popup' => $fetchFashion('demo-popup', $u('photo-1490481651871-ab68de25d43d')),
        'products' => [
            $fetchFashion('demo-kurta-1', $u('photo-1583391733956-3750e0ff4e8b')),
            $fetchFashion('demo-saree-1', $u('photo-1610030469983-98e550d6193c')),
            $fetchFashion('demo-dupatta-1', $u('photo-1594633312681-425c7b97ccd1')),
            $fetchFashion('demo-set-1', $u('photo-1515886657613-9f3515b0c78f')),
            $fetchFashion('demo-kurta-2', $u('photo-1620799140408-edc6dcb6d633')),
            // The first saree-2 photo was taken down upstream (404); this one is live and differs from saree-1.
            $fetchFashion('demo-saree-2c', $u('photo-1610030469668-8e9f641aaf27')),
            $fetchFashion('demo-jacket-1', $u('photo-1594938298603-c8148c4dae35')),
            $fetchFashion('demo-dress-1', $u('photo-1566174053879-31528523f8ae')),
            $fetchFashion('demo-look-a', $u('photo-1523359346063-d879354c0ea5')),
            $fetchFashion('demo-look-b2', $u('photo-1515372039744-b8f02a3ae446')),
        ],
        // One photo per product below, so the card hover never shows a different garment.
        'more' => [
            'saree-3' => $fetchFashion('demo-saree-3', $u('photo-1617627143750-d86bc21e42bb')),
            'kurta-3' => $fetchFashion('demo-kurta-3', $u('photo-1597983073493-88cd35cf93b0')),
            'dress-2' => $fetchFashion('demo-dress-2', $u('photo-1585487000160-6ebcfceb0d03')),
            'suit-1' => $fetchFashion('demo-suit-1', $u('photo-1617137968427-85924c800a22')),
            'gown-1' => $fetchFashion('demo-gown-1', $u('photo-1622122201714-77da0ca8e5d2')),
            'wrap-1' => $fetchFashion('demo-wrap-1', $u('photo-1496747611176-843222e1e57c')),
            'coat-1' => $fetchFashion('demo-coat-1', $u('photo-1483985988355-763728e1935b')),
            'ruffle-1' => $fetchFashion('demo-ruffle-1', $u('photo-1581044777550-4cfa60707c03')),
            'sling-1' => $fetchFashion('demo-sling-1', $u('photo-1492707892479-7bc8d5a4ee93')),
            'shoes-1' => $fetchFashion('demo-shoes-1', $u('photo-1614252235316-8c857d38b5f4')),
            'rack-1' => $fetchFashion('demo-rack-1', $u('photo-1490481651871-ab68de25d43d')),
        ],
    ];
    ashwa_option_set('_demo_seed_media', $paths);

    return [
        'ok' => true,
        'step' => 'media',
        'done' => false,
        'message' => 'Fashion photos & slider images imported.',
    ];
}

/** @return array{ok:bool,step:string,done:bool,products_added:int,products_updated:int,message:string} */
function ashwa_seed_demo_products(): array
{
    $media = ashwa_option('_demo_seed_media', null);
    if (!is_array($media) || empty($media['products'])) {
        ashwa_seed_demo_media(false);
        $media = ashwa_option('_demo_seed_media', []);
    }
    $imgs = array_values((array)($media['products'] ?? []));
    if (!$imgs) {
        throw new RuntimeException('Demo media missing — photo download failed.');
    }

    $catT = ashwa_table('categories');
    $catIds = [];
    foreach (['ethnic-wear', 'sarees', 'kurtas', 'ready-to-wear', 'accessories'] as $slug) {
        $row = ashwa_fetch("SELECT id FROM `{$catT}` WHERE slug=?", [$slug]);
        if (!$row) {
            ashwa_seed_demo_categories();
            $row = ashwa_fetch("SELECT id FROM `{$catT}` WHERE slug=?", [$slug]);
        }
        if (!$row) {
            throw new RuntimeException('Could not create demo categories.');
        }
        $catIds[$slug] = (int)$row['id'];
    }

    $sizeOpt = ['name' => 'Size', 'values' => ['XS', 'S', 'M', 'L', 'XL']];
    $colourKurta = ['name' => 'Colour', 'values' => ['Ivory', 'Olive', 'Charcoal']];
    $blouseOpt = ['name' => 'Blouse size', 'values' => ['32', '34', '36', '38']];
    $fabricSilk = ['name' => 'Fabric', 'values' => ['Silk', 'Tissue']];

    $mkVariants = static function (array $options): array {
        if (!$options) {
            return [];
        }
        if (count($options) === 1) {
            $opt = $options[0];
            $name = (string)($opt['name'] ?? 'Option');
            $out = [];
            foreach (($opt['values'] ?? []) as $s) {
                $out[] = ['key' => $name . ':' . $s, 'price' => null, 'stock' => 12];
            }
            return $out;
        }
        $out = [];
        foreach (($options[0]['values'] ?? []) as $a) {
            foreach (($options[1]['values'] ?? []) as $b) {
                $out[] = [
                    'key' => $options[0]['name'] . ':' . $a . ' / ' . $options[1]['name'] . ':' . $b,
                    'price' => null,
                    'stock' => 8,
                ];
            }
        }
        return $out;
    };

    // slug, name, cat, price, compare, featured, imgIndex, desc, options, relatedSlugs
    $products = [
        ['banarasi-silk-kurta', 'Banarasi Silk Kurta', 'kurtas', 2499, 3499, true, 0, 'Handwoven sheen with a soft fall — festive ready. Pair with the Ivory Dupatta.', [$sizeOpt, $colourKurta], ['ivory-cotton-dupatta', 'charcoal-nehru-jacket']],
        ['midnight-embroidered-saree', 'Midnight Embroidered Saree', 'sarees', 5999, 7999, true, 1, 'Deep indigo with gold threadwork for evening occasions.', [$blouseOpt, $fabricSilk], ['rose-tissue-saree', 'ivory-cotton-dupatta']],
        ['ivory-cotton-dupatta', 'Ivory Cotton Dupatta', 'ethnic-wear', 899, 1299, false, 2, 'Breathable cotton with delicate border — works with kurtas and sarees.', [], ['banarasi-silk-kurta', 'olive-linen-kurta']],
        ['festive-coord-set', 'Festive Co-ord Set', 'ready-to-wear', 3299, 4299, true, 3, 'Matching kurta and pants in warm sand tones.', [$sizeOpt], ['blush-anarkali-dress', 'olive-linen-kurta']],
        ['olive-linen-kurta', 'Olive Linen Kurta', 'kurtas', 1899, null, false, 4, 'Everyday linen with a clean collar.', [$sizeOpt, $colourKurta], ['charcoal-nehru-jacket', 'ivory-cotton-dupatta']],
        ['rose-tissue-saree', 'Rose Tissue Saree', 'sarees', 4499, 5499, false, 5, 'Light tissue weave with a soft rose cast.', [$blouseOpt], ['midnight-embroidered-saree', 'blush-anarkali-dress']],
        ['charcoal-nehru-jacket', 'Charcoal Nehru Jacket', 'ready-to-wear', 2799, 3499, true, 6, 'Structured jacket over kurtas or shirts.', [$sizeOpt], ['banarasi-silk-kurta', 'olive-linen-kurta']],
        ['blush-anarkali-dress', 'Blush Anarkali Dress', 'ready-to-wear', 3599, 4599, false, 7, 'Flared silhouette with subtle embroidery.', [$sizeOpt], ['festive-coord-set', 'rose-tissue-saree']],
        // imgI as a string = key in $media['more'] (single photo, no borrowed hover image).
        ['kanjivaram-silk-saree', 'Kanjivaram Silk Saree', 'sarees', 6999, 8999, true, 'saree-3', 'Temple-border Kanjivaram in festive red and gold. Comes with an unstitched blouse piece.', [$blouseOpt], ['midnight-embroidered-saree', 'rose-tissue-saree']],
        ['printed-cotton-kurta-set', 'Printed Cotton Kurta Set', 'ethnic-wear', 1999, 2599, false, 'kurta-3', 'Block-print kurta with a contrast dupatta. Soft cotton for long days.', [$sizeOpt], ['ivory-cotton-dupatta', 'olive-linen-kurta']],
        ['navy-bandhgala-suit', 'Navy Bandhgala Suit', 'ready-to-wear', 7499, 8999, true, 'suit-1', 'Tailored two-piece in deep navy. Sharp enough for a reception, easy enough for dinner.', [$sizeOpt], ['charcoal-nehru-jacket', 'banarasi-silk-kurta']],
        ['wine-corduroy-midi-dress', 'Wine Corduroy Midi Dress', 'ready-to-wear', 2299, 2999, false, 'dress-2', 'Fine-wale corduroy with a band collar and a relaxed skirt.', [$sizeOpt], ['floral-wrap-dress', 'blush-anarkali-dress']],
        ['rose-print-maxi-gown', 'Rose Print Maxi Gown', 'ready-to-wear', 4299, 5499, false, 'gown-1', 'Halter maxi in a bold rose print that moves when you walk.', [$sizeOpt], ['floral-wrap-dress', 'blush-anarkali-dress']],
        ['floral-wrap-dress', 'Floral Wrap Dress', 'ready-to-wear', 2499, null, false, 'wrap-1', 'Wrap dress in airy georgette with a tie waist.', [$sizeOpt], ['rose-print-maxi-gown', 'wine-corduroy-midi-dress']],
        ['burgundy-wool-coat', 'Burgundy Wool Coat', 'ready-to-wear', 5999, 7499, false, 'coat-1', 'Double-faced wool blend with a high collar. Built for winter travel.', [$sizeOpt], ['navy-bandhgala-suit', 'wine-corduroy-midi-dress']],
        ['blush-ruffle-top', 'Blush Ruffle Top', 'ready-to-wear', 1499, 1999, false, 'ruffle-1', 'Puff-sleeve top in printed organza. Pairs with denim or a skirt.', [$sizeOpt], ['floral-wrap-dress', 'festive-coord-set']],
        ['quilted-leather-sling', 'Quilted Leather Sling', 'accessories', 2899, 3499, false, 'sling-1', 'Quilted sling with a chain strap and room for phone, keys and cards.', [], ['tan-leather-brogues', 'ivory-cotton-dupatta']],
        ['tan-leather-brogues', 'Tan Leather Brogues', 'accessories', 3999, null, false, 'shoes-1', 'Hand-finished full brogues on a cushioned sole.', [['name' => 'Size', 'values' => ['7', '8', '9', '10', '11']]], ['navy-bandhgala-suit', 'charcoal-nehru-jacket']],
    ];
    $more = (array)($media['more'] ?? []);

    $prodT = ashwa_table('products');
    $added = 0;
    $updated = 0;
    $idBySlug = [];
    $newIds = [];

    // Pass 1 — upsert products
    foreach ($products as [$slug, $name, $cat, $price, $compare, $feat, $imgI, $desc, $options, $_rel]) {
        $variants = $mkVariants($options);
        $nImgs = count($imgs);
        if (is_string($imgI)) {
            if (empty($more[$imgI])) {
                continue; // photo missing — skip rather than show another product's picture
            }
            $imgSet = [(string)$more[$imgI]];
        } elseif ($slug === 'banarasi-silk-kurta') {
            // Hero variable product gets 5 gallery images; others get 3.
            $imgSet = [
                $imgs[$imgI % $nImgs],
                $imgs[($imgI + 1) % $nImgs],
                $imgs[($imgI + 3) % $nImgs],
                $imgs[($imgI + 4) % $nImgs],
                $imgs[($imgI + 8) % $nImgs],
            ];
        } else {
            $imgSet = [
                $imgs[$imgI % $nImgs],
                $imgs[($imgI + 1) % $nImgs],
                $imgs[($imgI + 3) % $nImgs],
            ];
        }
        $imgJson = json_encode($imgSet, JSON_UNESCAPED_UNICODE);
        $optJson = json_encode($options, JSON_UNESCAPED_UNICODE);
        $varJson = json_encode($variants, JSON_UNESCAPED_UNICODE);
        $type = $options ? 'variable' : 'simple';
        $ex = ashwa_fetch("SELECT id, images FROM `{$prodT}` WHERE slug=?", [$slug]);
        if ($ex) {
            // Earlier imports saved a generated gradient when an upstream photo was gone. Swap in the live one.
            $old = json_decode((string)$ex['images'], true);
            if (is_array($old)) {
                $fixed = array_map(static function ($path) use ($imgs): string {
                    $path = (string)$path;
                    if (preg_match('#(^|/)demo-saree-2b?\.jpg$#', $path)) return (string)$imgs[5];
                    if (preg_match('#(^|/)demo-look-b\.jpg$#', $path)) return (string)$imgs[9];
                    return $path;
                }, $old);
                if ($fixed !== $old) {
                    ashwa_exec("UPDATE `{$prodT}` SET images=? WHERE id=?", [json_encode(array_values(array_unique($fixed)), JSON_UNESCAPED_UNICODE), (int)$ex['id']]);
                    $updated++;
                }
            }
            $idBySlug[$slug] = (int)$ex['id'];
            continue;
        } else {
            ashwa_exec(
                "INSERT INTO `{$prodT}` (category_id, name, slug, description, price, compare_price, stock, images, options, variants, status, featured, product_type) VALUES (?,?,?,?,?,?,?,?,?,?, 'active', ?, ?)",
                [$catIds[$cat], $name, $slug, $desc, $price, $compare, 25, $imgJson, $optJson, $varJson, $feat ? 1 : 0, $type]
            );
            $idBySlug[$slug] = (int)ashwa_insert_id();
            $newIds[$slug] = true;
            $added++;
        }
    }

    // Pass 2 — wire related products (connected catalog)
    foreach ($products as [$slug, $_n, $_c, $_p, $_cp, $_f, $_i, $_d, $_o, $relSlugs]) {
        $id = $idBySlug[$slug] ?? 0;
        if (!$id || empty($newIds[$slug])) {
            continue; // never rewrite related products the seller may have edited
        }
        $related = [];
        foreach ($relSlugs as $rs) {
            if (!empty($idBySlug[$rs])) {
                $related[] = (int)$idBySlug[$rs];
            }
        }
        ashwa_exec("UPDATE `{$prodT}` SET related=? WHERE id=?", [json_encode($related, JSON_UNESCAPED_UNICODE), $id]);
    }

    return [
        'ok' => true,
        'step' => 'products',
        'done' => false,
        'products_added' => $added,
        'products_updated' => $updated,
        'message' => 'Products, variants & related links ready.',
    ];
}

/** @return array{ok:bool,step:string,done:bool,banners:int,message:string} */
function ashwa_seed_demo_storefront(): array
{
    $media = ashwa_option('_demo_seed_media', []);
    if (!is_array($media) || empty($media['bannerA'])) {
        ashwa_seed_demo_media(false);
        $media = ashwa_option('_demo_seed_media', []);
    }
    $bannerA = (string)($media['slider1'] ?? $media['bannerA'] ?? '');
    $bannerB = (string)($media['slider2'] ?? $media['bannerB'] ?? '');
    $bannerC = (string)($media['slider3'] ?? $media['bannerC'] ?? '');
    $aboutImg = (string)($media['about'] ?? '');
    $popupImg = (string)($media['popup'] ?? $bannerA);

    $luxuryPopup = array_merge(ashwa_default_popup(), [
        'id' => 'demo-luxury',
        'name' => 'Welcome offer',
        'status' => 'published',
        'template' => 'newsletter',
        'layout' => 'split',
        'image' => $popupImg,
        'eyebrow' => 'Private list',
        'title' => 'Take 10% off your first order',
        'body' => 'Join the list for early access to new drops, festive edits and your welcome code.',
        'cta' => 'Get my code',
        'link' => '/shop',
        'bg' => '#0b0b0c',
        'color' => '#f7f3ea',
        'accent' => '#c4a574',
        'position' => 'mc',
        'delay' => 6,
        'corners' => 'soft',
        'shadow' => 'strong',
        'animation' => 'zoom',
        'trigger' => 'load',
        'frequency' => 'once',
        'pages' => 'home',
        'collectEmail' => true,
        'emailPlaceholder' => 'Your email address',
        'choices' => ['Sarees', 'Kurtas', 'Everything'],
        'choiceLabel' => 'I love',
        'successText' => 'You are in. Use code ASHWA10 at checkout for 10% off your first order over ₹999.',
        'dismissText' => 'No thanks, maybe later',
    ]);

    ashwa_option_set('store_storefront', array_replace(ashwa_defaults_storefront(), array_replace((array)ashwa_option('store_storefront', []), [
        'banners' => [
            ['id' => 'b1', 'key' => $bannerA, 'kicker' => 'Women collections', 'title' => 'Summer breeze', 'subtitle' => 'Light and airy fashion', 'cta' => 'Learn more', 'link' => '/shop'],
            ['id' => 'b2', 'key' => $bannerB, 'kicker' => 'New season', 'title' => 'City layers', 'subtitle' => 'Looks for warm days and evenings', 'cta' => 'Shop now', 'link' => '/shop'],
            ['id' => 'b3', 'key' => $bannerC, 'kicker' => 'Top trending', 'title' => 'Season edits', 'subtitle' => 'Unique pieces already on sale', 'cta' => 'View offers', 'link' => '/shop?sort=off'],
        ],
        'interval' => 5,
        'bar' => ['on' => true, 'items' => [
            'Sustainable materials',
            'Free delivery on orders over ₹999',
            '30 day money back guarantee',
            'Cash on delivery',
            'Secure payment',
        ]],
        'popups' => [$luxuryPopup],
    ])));

    $ct = ashwa_table('coupons');
    if (!ashwa_fetch("SELECT id FROM `{$ct}` WHERE code='ASHWA10'")) {
        ashwa_exec(
            "INSERT INTO `{$ct}` (code, description, type, value, max_discount, min_order, free_shipping, active) VALUES (?,?,?,?,?,?,?,1)",
            ['ASHWA10', '10% off demo', 'percent', 10, 500, 999, 0]
        );
    }

    if (!(string)ashwa_option('store_tagline', '')) {
        ashwa_option_set('store_tagline', 'Handcrafted ethnic wear, delivered across India');
    }
    if (!(string)ashwa_option('store_name', '')) {
        ashwa_option_set('store_name', 'Ashwa');
    }

    return [
        'ok' => true,
        'step' => 'storefront',
        'done' => false,
        'banners' => 3,
        'message' => 'Banners, contact & home content set.',
    ];
}

/** @return array{ok:bool,step:string,done:bool,reviews:int,message:string} */
function ashwa_seed_demo_reviews(): array
{
    // Never insert sample rows into product_reviews. Demo copy must not show as verified purchases.
    return [
        'ok' => true,
        'step' => 'reviews',
        'reviews' => 0,
        'message' => 'Skipped sample reviews so the live shop does not show fake verified purchases.',
    ];
}

function ashwa_seed_demo_pages(): array
{
    if (function_exists('ashwa_pages_ensure_seeded')) {
        ashwa_pages_ensure_seeded();
    }
    // Written for the shopper of a fashion store. [store_name] / [contact_url] expand on the page.
    $privacy = <<<'HTML'
<p>[store_name] respects your privacy. This page explains what we collect when you shop with us, why, and the choices you have.</p>
<h2>What we collect</h2>
<ul>
<li>Your name, phone, email and delivery address, so we can deliver your order</li>
<li>Order history and sizes, so returns and exchanges are quick</li>
<li>Messages you send us on email, WhatsApp or the contact page</li>
</ul>
<h2>How we use it</h2>
<p>Only to process orders, arrange delivery, answer questions and, if you sign up, send occasional new-arrival emails. Payments are handled by our payment partner; we never see or store your full card details.</p>
<h2>Who we share it with</h2>
<p>The courier that delivers your parcel and the payment provider that processes your payment. We do not sell your personal data.</p>
<h2>Your choices</h2>
<p>You can unsubscribe from emails at any time, and ask us to correct or delete your details through the <a href="[contact_url]">contact page</a>.</p>
HTML;
    $terms = <<<'HTML'
<p>By placing an order with [store_name] you agree to these terms. Please read them along with our shipping and refund policies.</p>
<h2>Products and prices</h2>
<p>We photograph every piece in natural light, but colours can look slightly different on screens. Handloom and hand-dyed fabrics have small variations — that is part of the craft, not a defect. Prices include GST unless shown otherwise.</p>
<h2>Orders</h2>
<ul>
<li>An order is confirmed once payment succeeds or a cash-on-delivery order is verified</li>
<li>We may cancel an order if an item sells out or a price was shown in error, and refund you in full</li>
</ul>
<h2>Use of this site</h2>
<p>Photos and text on this site belong to [store_name]. Please do not reuse them without permission.</p>
<h2>Questions</h2>
<p>Write to us any time through the <a href="[contact_url]">contact page</a>.</p>
HTML;
    $shipping = <<<'HTML'
<p>Every [store_name] order is checked, folded in tissue and packed in a recyclable box before it leaves the studio.</p>
<h2>Delivery times</h2>
<ul>
<li><strong>Metro cities:</strong> 2–4 working days</li>
<li><strong>Rest of India:</strong> 4–7 working days</li>
<li>Orders placed before 2pm ship the same day</li>
</ul>
<h2>Charges</h2>
<p>Free delivery on orders over ₹999. Below that, a flat shipping fee is shown at checkout. Cash on delivery is available on most pin codes.</p>
<h2>Tracking</h2>
<p>You will get a tracking link by email and SMS once your parcel is picked up. You can also check it any time on the Track order page.</p>
HTML;
    $refund = <<<'HTML'
<p>If something is not right, we will make it right. Most [store_name] pieces can be exchanged or returned within 7 days of delivery.</p>
<h2>What can be returned</h2>
<ul>
<li>Unworn, unwashed items with tags attached</li>
<li>In the original packaging</li>
<li>Not marked “final sale”, custom-stitched or altered</li>
</ul>
<h2>How to start a return</h2>
<p>Open your order from the link in your confirmation email, or message us with your order number. We arrange a pickup from your address on most pin codes.</p>
<h2>Refunds</h2>
<p>Once the piece reaches us and passes a quick check, the refund goes to your original payment method within 5–7 working days. Cash-on-delivery orders are refunded by bank transfer or store credit — your choice.</p>
HTML;
    $about = <<<'HTML'
<p>[store_name] began with a simple idea: clothes for the days that matter should feel as good as they look. We work with weavers and embroiderers across Varanasi, Kanchipuram and Jaipur, in small batches, so every piece gets the time it deserves.</p>
<h2>How we make it</h2>
<ul>
<li><strong>Honest fabric</strong> — pure silks, breathable cottons and linens, chosen by hand</li>
<li><strong>Small batches</strong> — fewer pieces, made well, so nothing is wasted</li>
<li><strong>Finished by hand</strong> — hems, borders and buttons checked before anything ships</li>
</ul>
<blockquote>We would rather make a hundred pieces you keep for years than a thousand you forget.</blockquote>
<h2>Visit us</h2>
<p>Our studio is open for fittings on weekends. Come see the drape and colour in person, or <a href="[contact_url]">message us</a> and we will help you choose.</p>
HTML;
    $contact = <<<'HTML'
<p>Questions about a size, fabric or an order? We usually reply within a few hours.</p>
[contact_cards]
<h2>Studio hours</h2>
<ul>
<li>Monday – Friday: 10am – 7pm</li>
<li>Saturday – Sunday: 11am – 6pm (fittings by appointment)</li>
</ul>
<h2>Quick answers</h2>
<ul>
<li><strong>Sizing help:</strong> send your usual size and height on WhatsApp — we will suggest the right fit</li>
<li><strong>Order status:</strong> use the Track order page with your order number</li>
<li><strong>Returns:</strong> see our Refund &amp; Exchange policy, or message us to book a pickup</li>
</ul>
HTML;

    $map = [
        'privacy' => ['Privacy Policy', $privacy],
        'terms' => ['Terms & Conditions', $terms],
        'shipping' => ['Shipping Policy', $shipping],
        'refund' => ['Refund & Exchange', $refund],
        'about' => ['Made by hand, worn for years', $about],
        'contact' => ['We’d love to hear from you', $contact],
    ];
    $n = 0;
    foreach ($map as $key => [$title, $html]) {
        $page = function_exists('ashwa_page_by_system_key') ? ashwa_page_by_system_key($key) : null;
        if (!$page) {
            continue;
        }
        ashwa_exec(
            'UPDATE `' . ashwa_pages_table() . '` SET title=?, content=?, status=\'publish\' WHERE id=?',
            [$title, $html, (int)$page['id']]
        );
        $n++;
    }
    // Legacy option mirrors
    $pagesOpt = (array)ashwa_option('store_pages', []);
    foreach (array_intersect_key($map, array_flip(['privacy', 'terms', 'shipping', 'refund'])) as $key => [$title, $html]) {
        $pagesOpt[$key] = ['title' => $title, 'content' => strip_tags(str_replace(['</p>', '</h2>'], ["\n\n", "\n"], $html))];
    }
    ashwa_option_set('store_pages', $pagesOpt);

    return [
        'ok' => true,
        'step' => 'pages',
        'done' => false,
        'message' => 'About, contact and policy pages ready.',
        'pages' => $n,
    ];
}

/** One fashion blog post + one approved comment, and on-topic covers for the sample posts. */
function ashwa_seed_demo_blog(): array
{
    $media = (array)ashwa_option('_demo_seed_media', []);
    $more = (array)($media['more'] ?? []);
    $prods = (array)($media['products'] ?? []);
    $cover = (string)($more['saree-3'] ?? $prods[1] ?? $media['about'] ?? '');
    $slug = 'the-festive-edit';
    $content = <<<'HTML'
<p>The festive edit has landed: Kanjivaram and Banarasi silks, easy kurta sets and a few pieces we have been quietly obsessing over all year.</p>
<p>We kept the colours deep and the borders light, so every saree feels special for a wedding but easy enough for a long day of celebrations.</p>
<h2>Three ways to wear it</h2>
<ul>
<li><strong>The classic:</strong> a silk saree with a contrast blouse and one statement earring</li>
<li><strong>The easy one:</strong> a printed cotton kurta set with a soft dupatta for daytime pujas</li>
<li><strong>The modern pick:</strong> a rose-print maxi gown with flats for the sangeet</li>
</ul>
<p>Sizes in the most-loved colours go quickly in the first two weeks. If you see something you like, message us — we are happy to hold it for a day.</p>
HTML;
    $post = [
        'title' => 'The festive edit is here',
        'slug' => $slug,
        'content' => $content,
        'excerpt' => 'Silks, easy kurta sets and three ways to wear them this season.',
        'cover' => $cover,
        'category' => 'New in',
        'published' => 1,
        'published_at' => date('Y-m-d'),
    ];
    $id = 0;
    $existing = function_exists('ashwa_post_by_slug') ? ashwa_post_by_slug($slug, false) : null;
    $legacy = function_exists('ashwa_post_by_slug') ? ashwa_post_by_slug('welcome-to-ashwa', false) : null;
    $posts = 0;
    if ($existing) {
        $id = (int)$existing['id'];
    } elseif ($legacy && str_contains((string)($legacy['content'] ?? ''), 'Ashwa is built for merchants')) {
        // Older demo post about the platform itself: turn it into the store post (only if never edited).
        $saved = ashwa_post_save($post, (int)$legacy['id']);
        $id = (int)($saved['id'] ?? $legacy['id']);
    } else {
        $saved = ashwa_post_save($post);
        $id = (int)($saved['id'] ?? 0);
        $posts = $id > 0 ? 1 : 0;
    }

    // Sample posts get covers that match their topic, unless the seller already picked one of their own.
    $topical = [
        'caring-for-silk-at-home' => (string)($prods[1] ?? ''),
        'studio-visit-this-weekend' => (string)($more['rack-1'] ?? ''),
        'festive-edit-under-3999' => (string)($more['kurta-3'] ?? ''),
        'welcome-new-season' => (string)($more['gown-1'] ?? ''),
    ];
    $pt = ashwa_table('posts');
    foreach ($topical as $ps => $img) {
        if ($img === '') continue;
        $row = ashwa_fetch("SELECT id, cover FROM `{$pt}` WHERE slug=? LIMIT 1", [$ps]);
        if ($row && ($row['cover'] === null || $row['cover'] === '' || preg_match('#(^|/)demo-[a-z0-9-]+\.jpg$#', (string)$row['cover']))) {
            ashwa_exec("UPDATE `{$pt}` SET cover=? WHERE id=?", [$img, (int)$row['id']]);
        }
    }

    $comments = 0;
    if ($id > 0) {
        $ct = ashwa_comments_table();
        $email = 'reader.demo@ashwa.local';
        $body = 'Bought the Kanjivaram for my sister’s wedding — the colour is even richer in person.';
        $ex = ashwa_fetch("SELECT id FROM `{$ct}` WHERE post_id=? AND LOWER(author_email)=? LIMIT 1", [$id, $email]);
        if ($ex) {
            ashwa_exec("UPDATE `{$ct}` SET author_name=?, body=?, status='approved' WHERE id=?", ['Meera', $body, (int)$ex['id']]);
        } else {
            ashwa_exec(
                "INSERT INTO `{$ct}` (post_id, author_name, author_email, body, status, ip) VALUES (?,?,?,?,'approved','127.0.0.1')",
                [$id, 'Meera', $email, $body]
            );
            $comments = 1;
        }
    }

    return [
        'ok' => true,
        'step' => 'blog',
        'done' => false,
        'message' => 'Blog post and comment ready.',
        'posts' => $posts,
        'comments' => $comments,
    ];
}

/** @return array<string,mixed> */
function ashwa_seed_demo_builder_uid(string $prefix): string
{
    return $prefix . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
}

/**
 * Builder homepage matching the Ashwa sample stack (hero from storefront banners).
 *
 * @return array{version:int,nodes:list<array<string,mixed>>}
 */
function ashwa_seed_demo_builder_doc(array $slideUrls): array
{
    $uid = static fn(string $p) => ashwa_seed_demo_builder_uid($p);
    $box = static fn(int $t = 0, ?int $r = null, ?int $b = null, ?int $l = null) => [
        't' => $t,
        'r' => $r ?? $t,
        'b' => $b ?? $t,
        'l' => $l ?? ($r ?? $t),
    ];
    $styles = static function (array $desktop, array $tablet = [], array $mobile = []) {
        return ['desktop' => $desktop, 'tablet' => $tablet, 'mobile' => $mobile];
    };
    $slides = [];
    $copy = [
        ['WOMEN COLLECTIONS', 'Summer breeze', 'Light and airy fashion', 'Learn more'],
        ['NEW SEASON', 'City layers', 'Looks for warm days and evenings', 'Shop now'],
        ['TOP TRENDING', 'Season edits', 'Unique pieces already on sale', 'View offers'],
    ];
    // Empty $slideUrls → hero uses live storefront banners (existing-customer migration).
    if ($slideUrls !== []) {
        foreach ([0, 1, 2] as $i) {
            $img = $slideUrls[$i] ?? ($slideUrls[0] ?? '');
            if ($img === '') {
                continue;
            }
            [$badge, $heading, $sub, $cta] = $copy[$i];
            $slides[] = [
                'image' => $img,
                'badge' => $badge,
                'heading' => $heading,
                'sub' => $sub,
                'cta' => $cta,
                'href' => '/shop',
            ];
        }
    }
    $mkWidget = static function (string $type, string $name, array $content, array $style) use ($uid): array {
        return [
            'id' => $uid($type),
            'type' => $type,
            'name' => $name,
            'content' => $content,
            'styles' => $style,
            'children' => [],
        ];
    };
    $stack = static function (array $widget, array $sectionDesktop) use ($uid, $styles): array {
        $wide = !empty($sectionDesktop['_wide']);
        unset($sectionDesktop['_wide']);
        $col = [
            'id' => $uid('column'),
            'type' => 'column',
            'name' => 'Column',
            'content' => [],
            'styles' => $styles(['display' => 'flex', 'direction' => 'column', 'gap' => 16, 'width' => 100, 'align' => 'stretch']),
            'children' => [$widget],
        ];
        $row = [
            'id' => $uid('row'),
            'type' => 'row',
            'name' => 'Row',
            'content' => [],
            'styles' => $styles(
                ['display' => 'flex', 'direction' => 'row', 'gap' => 24, 'align' => 'stretch'],
                ['direction' => 'column'],
                ['direction' => 'column', 'gap' => 16]
            ),
            'children' => [$col],
        ];
        $section = [
            'id' => $uid('section'),
            'type' => 'section',
            'name' => 'Section',
            'content' => ['video' => ''],
            'styles' => $styles($sectionDesktop),
            'children' => [$row],
        ];
        if ($wide) {
            // Blocks span the screen with a side gap (ashwa-extras.css: .aw-wide).
            $section['className'] = 'aw-wide';
        }
        return $section;
    };

    // Always Storefront → Banners. Baking custom URLs made the live slider drift from the Banners screen.
    $heroContent = [
        'source' => 'storefront',
        'autoplay' => true,
        'speed' => 5,
        'arrows' => true,
        'dots' => true,
        'transition' => 'slide',
        'slides' => [],
    ];
    $hero = $mkWidget('hero', 'Hero slider', $heroContent, $styles(['minHeight' => 440, 'color' => '#ffffff', 'textAlign' => 'left'], ['minHeight' => 400], ['minHeight' => 420]));

    $marquee = $mkWidget('marquee', 'Offer marquee', [
        'source' => 'storefront',
        'text' => 'Free shipping · Easy returns · Secure checkout',
        'speed' => 40,
    ], $styles([]));

    $icons = $mkWidget('icons', 'Highlights', [
        'source' => 'storefront',
        'items' => [],
    ], $styles(['columns' => 5, 'gap' => 16], ['columns' => 2], ['columns' => 1]));

    $look = $mkWidget('look', 'Shop the look', ['source' => 'storefront'], $styles([]));
    $categories = $mkWidget('categories', 'Categories', ['source' => 'storefront', 'limit' => 6, 'layout' => 'tiles', 'kicker' => 'EXPLORE', 'heading' => 'Shop by category'], $styles([]));
    $offer = $mkWidget('offer', 'Limited offer', ['source' => 'storefront'], $styles([]));
    $products = $mkWidget('products', 'Products', [
        'source' => 'all',
        'sort' => 'newest',
        'limit' => 4,
        'view' => 'grid',
        'kicker' => 'TOP TRENDING',
        'heading' => 'New arrivals',
        'showImage' => true,
        'showHover' => true,
        'showCategory' => true,
        'showTitle' => true,
        'showRating' => true,
        'showPrice' => true,
    ], $styles(['columns' => 4, 'gap' => 18], ['columns' => 2], ['columns' => 1]));
    // Photos from this import (media step). Empty when an existing store is migrated: those blocks are skipped.
    $media = (array)ashwa_option('_demo_seed_media', []);
    $more = (array)($media['more'] ?? []);
    $pub = static function (string $key): string {
        if ($key === '') return '';
        $url = function_exists('ashwa_media_url') ? (string)(ashwa_media_url($key) ?? '') : '';
        return $url !== '' && function_exists('ashwa_builder_public_url') ? ashwa_builder_public_url($url) : $url;
    };
    $shopCat = static fn(string $slug): string => '/shop?c=' . $slug;

    $producttabs = $mkWidget('producttabs', 'Product tabs', [
        'heading' => 'SHOP THE EDIT',
        'showHeading' => true,
        'view' => 'grid',
        'columns' => 4,
        'defaultTab' => 0,
        'tabStyle' => 'text',
        'showDots' => false,
        'tabs' => [
            ['id' => 'tab-sarees', 'label' => 'SAREES', 'source' => 'category', 'category' => 'Sarees', 'productIds' => [], 'sort' => 'newest', 'limit' => 4],
            ['id' => 'tab-ready', 'label' => 'READY TO WEAR', 'source' => 'category', 'category' => 'Ready-to-wear', 'productIds' => [], 'sort' => 'newest', 'limit' => 4],
            ['id' => 'tab-featured', 'label' => 'BESTSELLERS', 'source' => 'featured', 'category' => '', 'productIds' => [], 'sort' => 'newest', 'limit' => 4],
        ],
    ], $styles(['columns' => 4, 'gap' => 12], ['columns' => 2], ['columns' => 2]));

    $bannerItems = array_values(array_filter([
        ['image' => $pub((string)($more['saree-3'] ?? '')), 'kicker' => 'The festive edit', 'heading' => 'Silk sarees', 'cta' => 'Shop sarees', 'href' => $shopCat('sarees')],
        ['image' => $pub((string)($more['suit-1'] ?? '')), 'kicker' => 'Tailored for him', 'heading' => 'Occasion wear', 'cta' => 'Shop now', 'href' => $shopCat('ready-to-wear')],
        ['image' => $pub((string)($more['sling-1'] ?? '')), 'kicker' => 'Finish the look', 'heading' => 'Accessories', 'cta' => 'Shop accessories', 'href' => $shopCat('accessories')],
    ], static fn($row) => $row['image'] !== ''));
    $banners = count($bannerItems) >= 2 ? $mkWidget('banners', 'Collection banners', [
        'kicker' => 'COLLECTIONS',
        'heading' => 'Dressed for every occasion',
        'layout' => count($bannerItems) === 2 ? 'split' : 'feature',
        'height' => 'tall',
        'items' => $bannerItems,
    ], $styles([])) : null;

    $storyImg = $pub((string)($media['about'] ?? ($more['rack-1'] ?? '')));
    $story = $storyImg !== '' ? $mkWidget('story', 'Brand story', [
        'image' => $storyImg,
        'kicker' => 'OUR STORY',
        'heading' => 'Made by hand, worn for years',
        'text' => "Every piece starts with a weaver or an embroiderer we know by name — in Varanasi, Kanchipuram and Jaipur.\nSmall batches, honest fabric and finishing you can feel.",
        'cta' => 'Read our story',
        'href' => '/about',
        'side' => 'left',
        'tone' => 'cream',
        'stats' => [
            ['value' => '120+', 'label' => 'Artisan partners'],
            ['value' => '18k', 'label' => 'Happy customers'],
            ['value' => '4.8★', 'label' => 'Average rating'],
        ],
    ], $styles([])) : null;

    $newsletter = $mkWidget('newsletter', 'Newsletter', [
        'kicker' => 'PRIVATE LIST',
        'heading' => 'First look at every new drop',
        'text' => 'Early access to new drops and styling notes. Use code ASHWA10 for 10% off your first order.',
        'placeholder' => 'Email address',
        'button' => 'Join the list',
        'success' => 'You are on the list. Code ASHWA10 takes 10% off your first order over ₹999.',
        'tone' => 'dark',
    ], $styles([]));
    $howto = $mkWidget('howto', 'How to order', [
        'kicker' => '',
        'heading' => 'How to order',
        'items' => [
            ['icon' => 'bag', 'title' => 'Pick your style', 'text' => 'Browse the collection and add what you love to your bag.'],
            ['icon' => 'wallet', 'title' => 'Pay your way', 'text' => 'UPI · Cards · COD — checkout is secure.'],
            ['icon' => 'truck', 'title' => 'Delivered to you', 'text' => 'Packed with care and shipped to your door.'],
        ],
    ], $styles([]));
    $reviews = $mkWidget('reviews', 'Reviews', ['source' => 'storefront'], $styles(['columns' => 3, 'gap' => 16], ['columns' => 2], ['columns' => 1]));
    $instagram = $mkWidget('instagram', 'Instagram', ['source' => 'storefront'], $styles([]));
    $whatsapp = $mkWidget('whatsapp', 'WhatsApp', [
        'source' => 'storefront',
        'heading' => 'Need help choosing?',
        'text' => '',
    ], $styles([]));

    // Padding mirrors coded front-page rhythm (mt-16/mt-24 ≈ 32–48), not stacked 48+48 gaps.
    // Content sections are full width with a 32px side gap ("wide"); hero, marquee and reviews run edge to edge.
    $white = static fn(array $pad, string $width = 'wide') => $width === 'wide'
        ? ['maxWidth' => 'full', 'padding' => ['t' => $pad['t'], 'r' => 32, 'b' => $pad['b'], 'l' => 32], 'background' => '#ffffff', 'minHeight' => 0, '_wide' => true]
        : ['maxWidth' => $width, 'padding' => $pad, 'background' => '#ffffff', 'minHeight' => 0];
    // Rhythm: big visual blocks alternate with product rows, so the page never reads as one long grid.
    $nodes = [
        $stack($hero, $white($box(0), 'full')),
        $stack($marquee, $white($box(0), 'full')),
        $stack($icons, $white($box(16, 16, 8, 16))),
        $stack($categories, $white($box(40, 16, 16, 16))),
        $stack($products, $white($box(40, 16, 16, 16))),
    ];
    // Kept to a normal-length home: one product row, collections, tabs, story, reviews, sign-up.
    // Shop the look, How to order, Instagram and WhatsApp stay available in the builder (the WhatsApp
    // button already floats on every page).
    if ($banners) $nodes[] = $stack($banners, $white($box(48, 16, 16, 16)));
    $nodes[] = $stack($offer, $white($box(32, 16, 16, 16)));
    $nodes[] = $stack($producttabs, $white($box(48, 16, 16, 16)));
    if ($story) $nodes[] = $stack($story, $white($box(48, 16, 16, 16)));
    $nodes[] = $stack($reviews, $white($box(56, 0, 24, 0), 'full'));
    $nodes[] = $stack($newsletter, $white($box(40, 16, 56, 16)));

    return [
        'version' => 1,
        'nodes' => $nodes,
    ];
}

/** Publish Home as Builder page with the full demo layout. */
function ashwa_seed_demo_home(): array
{
    $doc = ashwa_seed_demo_builder_doc([]);
    if (function_exists('ashwa_pages_ensure_seeded')) {
        ashwa_pages_ensure_seeded();
    }
    $home = function_exists('ashwa_page_by_system_key') ? ashwa_page_by_system_key('home') : null;
    if (!$home) {
        throw new RuntimeException('Home page missing — cannot attach Builder layout.');
    }
    $raw = ashwa_builder_encode($doc);
    ashwa_exec(
        'UPDATE `' . ashwa_pages_table() . '` SET content=?, builder_draft=NULL, template=?, layout=?, sidebar=?, status=\'publish\',
         published_at=COALESCE(published_at, NOW()) WHERE id=?',
        [$raw, 'full_width', 'full_width', 'none', (int)$home['id']]
    );

    $postsId = (int)ashwa_site_settings()['page_for_posts'];
    if ($postsId === (int)$home['id']) {
        $postsId = 0;
    }
    ashwa_site_settings_save([
        'show_on_front' => 'page',
        'page_on_front' => (int)$home['id'],
        'page_for_posts' => $postsId,
    ]);
    ashwa_option_set('builder_home', '1');
    ashwa_option_set('theme_demo_imported', 'imported');
    ashwa_option_set('ashwa_storefront_mode', 'builder');
    ashwa_option_set('_demo_seed_media', null);

    return [
        'ok' => true,
        'step' => 'home',
        'done' => true,
        'message' => 'Builder homepage published.',
        'home_id' => (int)$home['id'],
    ];
}
