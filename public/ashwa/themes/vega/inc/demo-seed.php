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
    $step = $step !== null && $step !== '' ? $step : 'all';
    if ($step === 'all') {
        $totals = [
            'ok' => true,
            'products_added' => 0,
            'products_updated' => 0,
            'categories' => 0,
            'attributes' => 0,
            'reviews' => 0,
            'banners' => 0,
        ];
        foreach (ashwa_seed_demo_steps() as $s) {
            $r = ashwa_seed_demo_step($s, $forceImages);
            foreach (['products_added', 'products_updated', 'categories', 'attributes', 'reviews', 'banners'] as $k) {
                if (isset($r[$k])) {
                    $totals[$k] = (int)$totals[$k] + (int)$r[$k];
                }
            }
        }
        $totals['done'] = true;
        $totals['message'] = 'Demo catalog ready.';
        return $totals;
    }
    return ashwa_seed_demo_step($step, $forceImages);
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
    ];
    $catIds = [];
    $n = 0;
    foreach ($cats as [$name, $slug, $sort]) {
        $ex = ashwa_fetch("SELECT id FROM `{$catT}` WHERE slug=?", [$slug]);
        if ($ex) {
            $catIds[$slug] = (int)$ex['id'];
            ashwa_exec("UPDATE `{$catT}` SET name=?, sort=? WHERE id=?", [$name, $sort, (int)$ex['id']]);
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
            ashwa_exec("UPDATE `{$catT}` SET parent_id=?, name=?, sort=? WHERE id=?", [$catIds[$parent], $name, $sort, (int)$ex['id']]);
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
    ashwa_option_set('store_attributes', $attrs);

    return [
        'ok' => true,
        'step' => 'categories',
        'done' => false,
        'categories' => max($n, count($cats) + count($kids)),
        'attributes' => count($attrs),
        'message' => 'Categories & attribute library ready.',
    ];
}

/** Download fashion images; paths stored in option for later product step. */
function ashwa_seed_demo_media(bool $forceImages = false): array
{
    $uploads = ashwa_uploads_dir();
    $ym = date('Y/m');
    $dir = $uploads . '/' . $ym;
    if (!is_dir($dir)) {
        mkdir($dir, 0755, true);
    }

    $fetchFashion = static function (string $name, string $url) use ($ym, $forceImages): string {
        $rel = $ym . '/' . $name . '.jpg';
        $full = ashwa_uploads_dir() . '/' . $rel;
        if (is_file($full) && !$forceImages && filesize($full) > 20000) {
            return $rel;
        }
        $bin = null;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_TIMEOUT => 45,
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
            $ctx = stream_context_create(['http' => ['timeout' => 45, 'header' => "User-Agent: AshwaDemoSeed/1.0\r\n"]]);
            $bin = @file_get_contents($url, false, $ctx) ?: null;
        }
        if ($bin && strlen($bin) > 5000) {
            file_put_contents($full, $bin);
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
        if (is_file($full)) {
            $t = ashwa_table('media');
            $kind = 'product';
            if (str_contains($name, 'banner') || str_contains($name, 'about')) {
                $kind = 'banner';
            }
            $ex = ashwa_fetch("SELECT id FROM `{$t}` WHERE path=?", [$rel]);
            if ($ex) {
                ashwa_exec("UPDATE `{$t}` SET name=?, mime=?, bytes=?, width=?, height=?, kind=? WHERE id=?", [
                    $name . '.jpg', 'image/jpeg', (int)@filesize($full), 900, 1200, $kind, (int)$ex['id'],
                ]);
            } else {
                ashwa_exec("INSERT INTO `{$t}` (path, name, mime, bytes, width, height, kind) VALUES (?,?,?,?,?,?,?)", [
                    $rel, $name . '.jpg', 'image/jpeg', (int)@filesize($full), 900, 1200, $kind,
                ]);
            }
        }
        return $rel;
    };

    $u = static fn(string $id, string $sig = '') =>
        'https://images.unsplash.com/' . $id . '?auto=format&fit=crop&w=900&h=1200&q=80' . ($sig ? '&' . $sig : '');

    // Slider trio inspired by Sumilux preview (beach hat + lifestyle sides).
    // ThemeForest assets are licensed for their theme; Unsplash stand-ins keep demo redistributable.
    $uw = static fn(string $id) =>
        'https://images.unsplash.com/' . $id . '?auto=format&fit=crop&w=1600&h=900&q=82';
    $paths = [
        'slider1' => $fetchFashion('demo-slider-1', $uw('photo-1515886657613-9f3515b0c78f')),
        'slider2' => $fetchFashion('demo-slider-2', $uw('photo-1483985988355-763728e1935b')),
        'slider3' => $fetchFashion('demo-slider-3', $uw('photo-1469334031218-e382a71b716b')),
        'bannerA' => $fetchFashion('demo-banner-1', $uw('photo-1515886657613-9f3515b0c78f')),
        'bannerB' => $fetchFashion('demo-banner-2', $uw('photo-1483985988355-763728e1935b')),
        'bannerC' => $fetchFashion('demo-banner-3', $uw('photo-1469334031218-e382a71b716b')),
        'about' => $fetchFashion('demo-about', $u('photo-1558171813-4c088753af8f')),
        'popup' => $fetchFashion('demo-popup', $u('photo-1490481651871-ab68de25d43d')),
        'products' => [
            $fetchFashion('demo-kurta-1', $u('photo-1583391733956-3750e0ff4e8b')),
            $fetchFashion('demo-saree-1', $u('photo-1610030469983-98e550d6193c')),
            $fetchFashion('demo-dupatta-1', $u('photo-1594633312681-425c7b97ccd1')),
            $fetchFashion('demo-set-1', $u('photo-1515886657613-9f3515b0c78f')),
            $fetchFashion('demo-kurta-2', $u('photo-1620799140408-edc6dcb6d633')),
            $fetchFashion('demo-saree-2', $u('photo-1602810316693-366ad10f77a0')),
            $fetchFashion('demo-jacket-1', $u('photo-1594938298603-c8148c4dae35')),
            $fetchFashion('demo-dress-1', $u('photo-1566174053879-31528523f8ae')),
            $fetchFashion('demo-look-a', $u('photo-1523359346063-d879354c0ea5')),
            $fetchFashion('demo-look-b', $u('photo-1509631179647-0177331693ac')),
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
    foreach (['ethnic-wear', 'sarees', 'kurtas', 'ready-to-wear'] as $slug) {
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
    ];

    $prodT = ashwa_table('products');
    $added = 0;
    $updated = 0;
    $idBySlug = [];

    // Pass 1 — upsert products
    foreach ($products as [$slug, $name, $cat, $price, $compare, $feat, $imgI, $desc, $options, $_rel]) {
        $variants = $mkVariants($options);
        $nImgs = count($imgs);
        // Hero variable product gets 5 gallery images; others get 3.
        if ($slug === 'banarasi-silk-kurta') {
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
        $ex = ashwa_fetch("SELECT id FROM `{$prodT}` WHERE slug=?", [$slug]);
        if ($ex) {
            ashwa_exec(
                "UPDATE `{$prodT}` SET category_id=?, name=?, description=?, price=?, compare_price=?, stock=?, images=?, options=?, variants=?, status='active', featured=?, product_type=? WHERE id=?",
                [$catIds[$cat], $name, $desc, $price, $compare, 25, $imgJson, $optJson, $varJson, $feat ? 1 : 0, $type, (int)$ex['id']]
            );
            $idBySlug[$slug] = (int)$ex['id'];
            $updated++;
        } else {
            ashwa_exec(
                "INSERT INTO `{$prodT}` (category_id, name, slug, description, price, compare_price, stock, images, options, variants, status, featured, product_type) VALUES (?,?,?,?,?,?,?,?,?,?, 'active', ?, ?)",
                [$catIds[$cat], $name, $slug, $desc, $price, $compare, 25, $imgJson, $optJson, $varJson, $feat ? 1 : 0, $type]
            );
            $idBySlug[$slug] = (int)ashwa_insert_id();
            $added++;
        }
    }

    // Pass 2 — wire related products (connected catalog)
    foreach ($products as [$slug, $_n, $_c, $_p, $_cp, $_f, $_i, $_d, $_o, $relSlugs]) {
        $id = $idBySlug[$slug] ?? 0;
        if (!$id) {
            continue;
        }
        $related = [];
        foreach ($relSlugs as $rs) {
            if (!empty($idBySlug[$rs])) {
                $related[] = (int)$idBySlug[$rs];
            }
        }
        ashwa_exec("UPDATE `{$prodT}` SET related=? WHERE id=?", [json_encode($related, JSON_UNESCAPED_UNICODE), $id]);
    }

    $legacy = ashwa_fetch_all("SELECT id, images FROM `{$prodT}` WHERE images LIKE '%photo-%'");
    foreach ($legacy as $i => $row) {
        $idx = $i % count($imgs);
        ashwa_exec("UPDATE `{$prodT}` SET images=? WHERE id=?", [json_encode([$imgs[$idx]]), (int)$row['id']]);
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
        'name' => 'Luxury welcome',
        'status' => 'published',
        'template' => 'newsletter',
        'layout' => 'stack',
        'image' => $popupImg,
        'eyebrow' => 'PRIVATE LIST',
        'title' => 'Enter the summer edit',
        'body' => 'Join for early access to new drops and a welcome offer on your first order.',
        'cta' => 'Join the list',
        'link' => '/shop',
        'bg' => '#0b0b0c',
        'color' => '#f7f3ea',
        'accent' => '#c4a574',
        'position' => 'mc',
        'delay' => 2,
        'corners' => 'soft',
        'shadow' => 'strong',
        'animation' => 'zoom',
        'trigger' => 'load',
        'frequency' => 'once',
        'pages' => 'home',
        'collectEmail' => true,
        'emailPlaceholder' => 'Email address',
        'choices' => [],
        'choiceLabel' => '',
        'successText' => 'Welcome. Your invite is on its way.',
        'dismissText' => 'Continue shopping',
    ]);

    ashwa_option_set('store_storefront', array_replace_recursive(ashwa_defaults_storefront(), array_replace_recursive((array)ashwa_option('store_storefront', []), [
        'banners' => [
            ['id' => 'b1', 'key' => $bannerA, 'title' => 'Summer breeze', 'subtitle' => 'Women collections — light and airy fashion', 'cta' => 'Learn more', 'link' => '/shop'],
            ['id' => 'b2', 'key' => $bannerB, 'title' => 'New season edit', 'subtitle' => 'Looks for warm days and late evenings', 'cta' => 'Shop now', 'link' => '/shop'],
            ['id' => 'b3', 'key' => $bannerC, 'title' => 'Top trending', 'subtitle' => 'Unique pieces of the season', 'cta' => 'View offers', 'link' => '/shop?sort=off'],
        ],
        'interval' => 5,
        'bar' => ['on' => true, 'items' => [
            'Sustainable materials',
            'Free delivery on orders over ₹999',
            '30 day money back guarantee',
            'Cash on delivery',
            'Secure payment',
        ]],
        'look' => 'sharp',
        'shipping' => ['cod' => 49, 'upi' => 0, 'freeAbove' => 999, 'minOrder' => 0, 'perItem' => false],
        'about' => [
            'heading' => 'Crafted for celebrations',
            'images' => $aboutImg !== '' ? [$aboutImg] : [],
            'home' => true,
        ],
        'wa' => ['on' => true, 'number' => '919876543210'],
        'map' => ['on' => true, 'query' => 'Connaught Place, New Delhi', 'zoom' => 14],
        'highlights' => [
            ['icon' => 'leaf', 'title' => 'Sustainable materials', 'sub' => 'Chosen with care', 'on' => true],
            ['icon' => 'truck', 'title' => 'Free delivery', 'sub' => 'On orders over ₹999', 'on' => true],
            ['icon' => 'badge', 'title' => '30 day returns', 'sub' => 'Money-back guarantee', 'on' => true],
            ['icon' => 'wallet', 'title' => 'Cash on delivery', 'sub' => 'Pay when it arrives', 'on' => true],
            ['icon' => 'shield', 'title' => 'Secure payment', 'sub' => 'UPI & cards', 'on' => true],
        ],
        'popups' => [$luxuryPopup],
        'reviews' => [
            'enabled' => true,
            'who' => 'anyone',
            'autoApprove' => true,
            'autoApproveHighOnly' => false,
            'verifiedBadge' => true,
        ],
    ])));

    ashwa_option_set('store_about', "Ashwa is a modern ethnic fashion house making silks, kurtas and ready-to-wear that feel special for everyday festivals.\n\nEvery piece is quality-checked before it leaves our atelier.");
    ashwa_option_set('store_contact', array_merge(ashwa_defaults_contact(), [
        'phone' => '+91 98765 43210',
        'whatsapp' => '919876543210',
        'email' => 'hello@ashwa.local',
        'address' => '12 Atelier Lane, Connaught Place, New Delhi 110001',
        'instagram' => 'https://www.instagram.com/ashwafashion',
        'facebook' => '',
        'youtube' => '',
        'pinterest' => '',
        'x' => '',
    ]));

    ashwa_option_set('store_testimonials', [
        'on' => true,
        'items' => [
            ['id' => 't1', 'name' => 'Ananya Sharma', 'place' => 'Delhi', 'text' => 'Fabric quality is excellent and the fit is true to size. Packaging felt premium.', 'rating' => 5, 'on' => true],
            ['id' => 't2', 'name' => 'Rahul Mehta', 'place' => 'Pune', 'text' => 'Ordered a kurta for a wedding — arrived on time and looked even better in person.', 'rating' => 5, 'on' => true],
            ['id' => 't3', 'name' => 'Meera Iyer', 'place' => 'Jaipur', 'text' => 'Loved the saree drape. Will order again for Diwali.', 'rating' => 4, 'on' => true],
            ['id' => 't4', 'name' => 'Kabir Singh', 'place' => 'Chandigarh', 'text' => 'The Nehru jacket is structured and sharp. Exactly as shown.', 'rating' => 5, 'on' => true],
            ['id' => 't5', 'name' => 'Priya Nair', 'place' => 'Kochi', 'text' => 'Soft tissue saree, beautiful colour. Support helped with blouse size.', 'rating' => 5, 'on' => true],
            ['id' => 't6', 'name' => 'Ishaan Gupta', 'place' => 'Lucknow', 'text' => 'Quick delivery and neat packing. The co-ord set is a new favourite.', 'rating' => 4, 'on' => true],
            ['id' => 't7', 'name' => 'Sana Khan', 'place' => 'Hyderabad', 'text' => 'Embroidery is delicate and even. Feels festive without being heavy.', 'rating' => 5, 'on' => true],
            ['id' => 't8', 'name' => 'Arjun Desai', 'place' => 'Ahmedabad', 'text' => 'Third order now — consistent quality every time.', 'rating' => 5, 'on' => true],
        ],
    ]);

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
        'banners' => 2,
        'message' => 'Banners, contact & home content set.',
    ];
}

/** @return array{ok:bool,step:string,done:bool,reviews:int,message:string} */
function ashwa_seed_demo_reviews(): array
{
    $prodT = ashwa_table('products');
    $rt = ashwa_table('product_reviews');
    $slugs = [
        'banarasi-silk-kurta',
        'midnight-embroidered-saree',
        'ivory-cotton-dupatta',
        'festive-coord-set',
        'olive-linen-kurta',
        'rose-tissue-saree',
        'charcoal-nehru-jacket',
        'blush-anarkali-dress',
    ];
    $samples = [
        ['Ananya Sharma', 'ananya.demo@ashwa.local', 5, 'Beautiful fabric', 'Fabric quality is excellent and the fit is true to size. Packaging felt premium.'],
        ['Rahul Mehta', 'rahul.demo@ashwa.local', 5, 'Wedding ready', 'Arrived on time and looked even better in person. Will recommend to family.'],
        ['Meera Iyer', 'meera.demo@ashwa.local', 4, 'Lovely drape', 'Loved the drape and colour. Slight delay in courier but product is worth it.'],
        ['Kabir Singh', 'kabir.demo@ashwa.local', 5, 'Sharp fit', 'Structured and sharp — exactly as shown in the photos.'],
        ['Priya Nair', 'priya.demo@ashwa.local', 5, 'Soft & festive', 'Soft tissue, beautiful colour. Support helped with size questions quickly.'],
        ['Ishaan Gupta', 'ishaan.demo@ashwa.local', 4, 'New favourite', 'Quick delivery and neat packing. This is my new favourite piece.'],
        ['Sana Khan', 'sana.demo@ashwa.local', 5, 'Delicate work', 'Embroidery is delicate and even. Feels festive without being heavy.'],
        ['Arjun Desai', 'arjun.demo@ashwa.local', 5, 'Consistent quality', 'Third order from this store — consistent quality every time.'],
    ];

    $n = 0;
    foreach ($slugs as $i => $slug) {
        $p = ashwa_fetch("SELECT id FROM `{$prodT}` WHERE slug=?", [$slug]);
        if (!$p) {
            continue;
        }
        $pid = (int)$p['id'];
        // Two reviews per product from rotating sample pool
        foreach ([0, 1] as $off) {
            $s = $samples[($i + $off) % count($samples)];
            [$name, $email, $rating, $title, $body] = $s;
            $email = strtolower(str_replace('@', '+' . $slug . $off . '@', $email));
            $ex = ashwa_fetch("SELECT id FROM `{$rt}` WHERE product_id=? AND LOWER(guest_email)=?", [$pid, $email]);
            if ($ex) {
                ashwa_exec(
                    "UPDATE `{$rt}` SET guest_name=?, rating=?, title=?, body=?, status='approved', verified=1 WHERE id=?",
                    [$name, $rating, $title, $body, (int)$ex['id']]
                );
            } else {
                ashwa_exec(
                    "INSERT INTO `{$rt}` (product_id, user_id, guest_name, guest_email, rating, title, body, status, verified) VALUES (?,NULL,?,?,?,?,?,'approved',1)",
                    [$pid, $name, $email, $rating, $title, $body]
                );
                $n++;
            }
        }
    }

    return [
        'ok' => true,
        'step' => 'reviews',
        'done' => false,
        'reviews' => $n > 0 ? $n : (int)(ashwa_fetch("SELECT COUNT(*) n FROM `{$rt}`")['n'] ?? 0),
        'message' => 'Product reviews published.',
    ];
}

/** Policy pages with Ashwa-related copy. */
function ashwa_seed_demo_pages(): array
{
    if (function_exists('ashwa_pages_ensure_seeded')) {
        ashwa_pages_ensure_seeded();
    }
    $privacy = <<<'HTML'
<p>Ashwa helps merchants run online stores. This Privacy Policy explains how store data and customer data are handled when you use Ashwa.</p>
<h2>What we collect</h2>
<p>Account details, store settings, order information, and support messages needed to operate your shop.</p>
<h2>How we use it</h2>
<p>To power checkout, payments, shipping, and seller tools. We do not sell personal data.</p>
<h2>Contact</h2>
<p>Questions about privacy: email the store owner listed on the Contact page, or reach Ashwa support through your seller dashboard.</p>
HTML;
    $terms = <<<'HTML'
<p>These Terms cover use of an Ashwa-powered storefront and the seller tools that ship with Ashwa.</p>
<h2>Your store</h2>
<p>You are responsible for products, pricing, taxes, and fulfilment. Ashwa provides the software that runs the shop.</p>
<h2>Payments &amp; shipping</h2>
<p>Payment and shipping plugins (such as Razorpay and Shiprocket) are governed by those providers’ own terms in addition to these.</p>
<h2>Changes</h2>
<p>We may update these terms as Ashwa evolves. Continued use of the store means you accept the latest version published here.</p>
HTML;
    $shipping = <<<'HTML'
<p>Orders on this Ashwa store are packed carefully and handed to the courier partner configured in Shipping settings.</p>
<p>Metro cities usually arrive in 2–5 days. Cash on delivery may be available depending on your pin code.</p>
HTML;
    $refund = <<<'HTML'
<p>Unworn items may be returned within 7 days unless marked final sale. Open a request from your order email or account page.</p>
<p>Approved refunds are processed to the original payment method. Ashwa stores use the refund rules set by the merchant.</p>
HTML;

    $map = [
        'privacy' => ['Privacy Policy', $privacy],
        'terms' => ['Terms & Conditions', $terms],
        'shipping' => ['Shipping Policy', $shipping],
        'refund' => ['Refund & Exchange', $refund],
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
    foreach ($map as $key => [$title, $html]) {
        $pagesOpt[$key] = ['title' => $title, 'content' => strip_tags(str_replace(['</p>', '</h2>'], ["\n\n", "\n"], $html))];
    }
    ashwa_option_set('store_pages', $pagesOpt);

    return [
        'ok' => true,
        'step' => 'pages',
        'done' => false,
        'message' => 'Privacy, terms & policy pages ready.',
        'pages' => $n,
    ];
}

/** One Ashwa blog post + one approved comment. */
function ashwa_seed_demo_blog(): array
{
    $media = ashwa_option('_demo_seed_media', []);
    $cover = is_array($media) ? (string)($media['about'] ?? $media['bannerA'] ?? '') : '';
    $slug = 'welcome-to-ashwa';
    $existing = function_exists('ashwa_post_by_slug') ? ashwa_post_by_slug($slug) : null;
    $content = <<<'HTML'
<p>Ashwa is built for merchants who want a fast storefront with payments, shipping, pages, and a visual builder in one place.</p>
<p>After you import the Roar demo, you get a fashion-ready homepage, sample catalog, policy pages, and a luxury welcome popup — then you replace the copy with your brand.</p>
<h2>What ships by default</h2>
<ul>
<li><strong>Roar theme</strong> — the default Ashwa storefront</li>
<li><strong>Razorpay &amp; Shiprocket</strong> — ready to configure in Settings</li>
<li><strong>Ashwa Builder</strong> — edit the homepage like Elementor</li>
</ul>
<p>Open Themes → Import demo when you want the full layout. Until then, your store keeps a simple welcome page so the shop feels clean on day one.</p>
HTML;
    if ($existing && empty($existing['trashed_at'])) {
        $id = (int)$existing['id'];
        ashwa_exec(
            'UPDATE `' . ashwa_posts_table() . '` SET title=?, content=?, excerpt=?, cover=?, published=1, published_at=COALESCE(published_at, NOW()) WHERE id=?',
            [
                'Welcome to Ashwa',
                $content,
                'How Ashwa helps you launch a modern ecommerce store.',
                $cover !== '' ? $cover : null,
                $id,
            ]
        );
    } else {
        $saved = ashwa_post_save([
            'title' => 'Welcome to Ashwa',
            'slug' => $slug,
            'content' => $content,
            'excerpt' => 'How Ashwa helps you launch a modern ecommerce store.',
            'cover' => $cover,
            'category' => 'News',
            'published' => 1,
            'published_at' => date('Y-m-d'),
        ]);
        $id = (int)($saved['id'] ?? 0);
    }
    $comments = 0;
    if ($id > 0) {
        $ct = ashwa_comments_table();
        $email = 'reader.demo@ashwa.local';
        $ex = ashwa_fetch("SELECT id FROM `{$ct}` WHERE post_id=? AND LOWER(author_email)=? LIMIT 1", [$id, $email]);
        if ($ex) {
            ashwa_exec(
                "UPDATE `{$ct}` SET author_name=?, body=?, status='approved' WHERE id=?",
                ['Demo Reader', 'Clear intro to Ashwa — the builder and demo import make onboarding easy.', (int)$ex['id']]
            );
        } else {
            ashwa_exec(
                "INSERT INTO `{$ct}` (post_id, author_name, author_email, body, status, ip) VALUES (?,?,?,?,'approved','127.0.0.1')",
                [$id, 'Demo Reader', $email, 'Clear intro to Ashwa — the builder and demo import make onboarding easy.']
            );
            $comments = 1;
        }
    }

    return [
        'ok' => true,
        'step' => 'blog',
        'done' => false,
        'message' => 'Ashwa blog post & comment ready.',
        'posts' => $id > 0 ? 1 : 0,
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
        return [
            'id' => $uid('section'),
            'type' => 'section',
            'name' => 'Section',
            'content' => ['video' => ''],
            'styles' => $styles($sectionDesktop),
            'children' => [$row],
        ];
    };

    $heroContent = [
        'source' => $slides !== [] ? 'custom' : 'storefront',
        'autoplay' => true,
        'speed' => 5,
        'arrows' => true,
        'dots' => true,
        'effect' => 'fade',
        'slides' => $slides,
    ];
    // Empty slide list → live storefront banners (upgrade migration path).
    if ($slides === []) {
        $heroContent['source'] = 'storefront';
    }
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
    $categories = $mkWidget('categories', 'Categories', ['source' => 'storefront', 'limit' => 8], $styles([]));
    $offer = $mkWidget('offer', 'Limited offer', ['source' => 'storefront'], $styles([]));
    $products = $mkWidget('products', 'Products', [
        'source' => 'all',
        'sort' => 'newest',
        'limit' => 8,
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
    $producttabs = $mkWidget('producttabs', 'Product tabs', [
        'heading' => 'SHOP THE EDIT',
        'showHeading' => true,
        'view' => 'grid',
        'columns' => 4,
        'defaultTab' => 0,
        'tabStyle' => 'text',
        'tabs' => [
            ['id' => 'tab-ethnic', 'label' => 'ETHNIC', 'source' => 'category', 'category' => 'Ethnic wear', 'productIds' => [], 'sort' => 'newest', 'limit' => 4],
            ['id' => 'tab-sarees', 'label' => 'SAREES', 'source' => 'category', 'category' => 'Sarees', 'productIds' => [], 'sort' => 'newest', 'limit' => 4],
            ['id' => 'tab-kurtas', 'label' => 'KURTAS', 'source' => 'category', 'category' => 'Kurtas', 'productIds' => [], 'sort' => 'newest', 'limit' => 4],
        ],
    ], $styles(['columns' => 4, 'gap' => 12, 'padding' => $box(48, 24), 'background' => '#ffffff'], ['columns' => 2], ['columns' => 2]));
    $howto = $mkWidget('howto', 'How to order', ['source' => 'default'], $styles([]));
    $reviews = $mkWidget('reviews', 'Reviews', ['source' => 'storefront'], $styles(['columns' => 3, 'gap' => 16], ['columns' => 2], ['columns' => 1]));
    $instagram = $mkWidget('instagram', 'Instagram', ['source' => 'storefront'], $styles([]));

    return [
        'version' => 1,
        'nodes' => [
            $stack($hero, ['maxWidth' => 'full', 'padding' => $box(0), 'background' => '#ffffff', 'minHeight' => 0]),
            $stack($marquee, ['maxWidth' => 'full', 'padding' => $box(0), 'background' => '#ffffff', 'minHeight' => 0]),
            $stack($icons, ['maxWidth' => 'boxed', 'padding' => $box(16, 24, 8, 24), 'background' => '#ffffff']),
            $stack($look, ['maxWidth' => 'boxed', 'padding' => $box(32, 24, 16, 24), 'background' => '#ffffff']),
            $stack($categories, ['maxWidth' => 'boxed', 'padding' => $box(48, 24), 'background' => '#ffffff']),
            $stack($offer, ['maxWidth' => 'boxed', 'padding' => $box(32, 24), 'background' => '#ffffff']),
            $stack($products, ['maxWidth' => 'boxed', 'padding' => $box(48, 24), 'background' => '#ffffff']),
            $stack($producttabs, ['maxWidth' => 'boxed', 'padding' => $box(48, 24), 'background' => '#ffffff']),
            $stack($howto, ['maxWidth' => 'boxed', 'padding' => $box(64, 24), 'background' => '#ffffff']),
            $stack($reviews, ['maxWidth' => 'full', 'padding' => $box(64, 0), 'background' => '#ffffff']),
            $stack($instagram, ['maxWidth' => 'boxed', 'padding' => $box(64, 24), 'background' => '#ffffff']),
        ],
    ];
}

/** Publish Home as Builder page with the full demo layout. */
function ashwa_seed_demo_home(): array
{
    $media = ashwa_option('_demo_seed_media', []);
    if (!is_array($media)) {
        $media = [];
    }
    $rels = [
        (string)($media['slider1'] ?? $media['bannerA'] ?? ''),
        (string)($media['slider2'] ?? $media['bannerB'] ?? ''),
        (string)($media['slider3'] ?? $media['bannerC'] ?? ''),
    ];
    $urls = [];
    foreach ($rels as $rel) {
        if ($rel === '') {
            continue;
        }
        $url = function_exists('ashwa_media_url') ? (string)ashwa_media_url($rel) : '';
        if ($url === '') {
            $url = rtrim(ashwa_web_path('uploads'), '/') . '/' . ltrim($rel, '/');
        }
        if (function_exists('ashwa_builder_public_url')) {
            $url = ashwa_builder_public_url($url);
        }
        $urls[] = $url;
    }
    while (count($urls) < 3) {
        $urls[] = $urls[0] ?? ashwa_asset('img/home-welcome.jpg');
    }

    $doc = ashwa_seed_demo_builder_doc($urls);
    if (function_exists('ashwa_pages_ensure_seeded')) {
        ashwa_pages_ensure_seeded();
    }
    $home = function_exists('ashwa_page_by_system_key') ? ashwa_page_by_system_key('home') : null;
    if (!$home) {
        throw new RuntimeException('Home page missing — cannot attach Builder layout.');
    }
    $raw = ashwa_builder_encode($doc);
    ashwa_exec(
        'UPDATE `' . ashwa_pages_table() . '` SET content=?, template=?, layout=?, sidebar=?, status=\'publish\',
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
    ashwa_option_set('vega_builder_home', '1');
    ashwa_option_set('vega_demo_imported', 'imported');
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
