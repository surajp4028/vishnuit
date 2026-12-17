<?php
/** @var string $content */
/** @var array $store */
$store ??= ashwa_store_settings();
$look = $store['storefront']['look'] ?? 'sharp';
if (!in_array($look, ['sharp', 'minimal', 'soft'], true)) {
  $look = 'sharp';
}
$pixels = $store['storefront']['pixels'] ?? ['meta' => '', 'ga' => ''];
$wa = $store['storefront']['wa'] ?? ['on' => true, 'number' => ''];
$waNum = preg_replace('/\D/', '', (string)($wa['number'] ?: ($store['contact']['whatsapp'] ?? '')));
$favicon = ashwa_media_url($store['storefront']['favicon'] ?? null) ?: ashwa_media_url($store['logo'] ?? null) ?: ashwa_asset('img/ashwa-mark.png');
$appleIcon = ashwa_asset('img/apple-touch-icon.png');
$logo = ashwa_media_url($store['logo'] ?? null);
$ashwaChrome = function_exists('ashwa_apply_filters') ? ashwa_apply_filters('ashwa_storefront_chrome', null, $store) : null;
if (is_array($ashwaChrome) && isset($ashwaChrome['allCats'], $ashwaChrome['pickRows'])) {
    $allCats = $ashwaChrome['allCats'];
    $pickRows = $ashwaChrome['pickRows'];
} else {
    $allCats = ashwa_fetch_all('SELECT id, parent_id, name, slug FROM `' . ashwa_table('categories') . '` ORDER BY sort, name');
    $pickRows = ashwa_fetch_all('SELECT id, name, slug, price, compare_price, images, category_id, featured FROM `' . ashwa_table('products') . "` WHERE status='active' ORDER BY featured DESC, id DESC LIMIT 120");
}
$uncatSlug = function_exists('ashwa_uncategorised_slug') ? ashwa_uncategorised_slug() : 'uncategorised';
// Keep Uncategorised for product fallback — hide it from the public category strip / mega menu.
$cats = array_values(array_filter($allCats, static function ($c) use ($uncatSlug) {
    return empty($c['parent_id']) && (string)($c['slug'] ?? '') !== $uncatSlug;
}));
$childrenOf = static function (int $pid) use ($allCats): array {
    return array_values(array_filter($allCats, fn($c) => (int)($c['parent_id'] ?? 0) === $pid));
};

$pickCatMap = ashwa_products_category_map(array_map(static fn($p) => (int)$p['id'], $pickRows));
/** Mega-menu picks: parent category includes products tagged on any of its subcategories. Prefer items with a photo. */
$picksFor = static function (?int $catId) use ($pickRows, $pickCatMap, $childrenOf): array {
    $allowed = null;
    if ($catId !== null) {
        $allowed = [$catId];
        foreach ($childrenOf($catId) as $k) {
            $allowed[] = (int)$k['id'];
            // One more level (e.g. Men → Tops → T-Shirts)
            foreach ($childrenOf((int)$k['id']) as $gk) {
                $allowed[] = (int)$gk['id'];
            }
        }
        $allowed = array_values(array_unique($allowed));
    }
    $withImg = [];
    $noImg = [];
    foreach ($pickRows as $p) {
        if ($allowed !== null && !ashwa_product_in_categories($p, $allowed, $pickCatMap)) {
            continue;
        }
        $imgs = ashwa_image_keys($p['images'] ?? '[]');
        $row = [
            'name' => $p['name'],
            'slug' => $p['slug'],
            'price' => (float)$p['price'],
            'compare' => $p['compare_price'] !== null ? (float)$p['compare_price'] : null,
            'image' => ashwa_media_url($imgs[0] ?? null),
        ];
        if ($row['image']) {
            $withImg[] = $row;
        } else {
            $noImg[] = $row;
        }
        if (count($withImg) >= 2) {
            break;
        }
    }
    $out = array_slice(array_merge($withImg, $noImg), 0, 2);
    return $out;
};
$allPick = $picksFor(null)[0] ?? null;
$path = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', '/');
$activeCat = $_GET['c'] ?? null;
$user = function_exists('ashwa_current_user') ? ashwa_current_user() : null;
$meInitials = null;
if ($user && ($user['role'] ?? '') === 'customer') {
    $parts = preg_split('/\s+/', trim((string)($user['name'] ?? ''))) ?: [];
    $meInitials = strtoupper(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($parts, 0, 2)))) ?: 'ME';
}
$appearF = function_exists('ashwa_appearance_footer') ? ashwa_appearance_footer() : null;
$appearH = function_exists('ashwa_appearance_header') ? ashwa_appearance_header() : ashwa_appearance_default_header();
$appearG = function_exists('ashwa_appearance_general') ? ashwa_appearance_general() : null;
if (is_array($appearG) && in_array((string)($appearG['look'] ?? ''), ['sharp', 'minimal', 'soft'], true)) {
  $look = (string)$appearG['look'];
}
$hdrSearch = (string)($appearH['search'] ?? 'expanded');
$hdrShowSearch = $hdrSearch !== 'hidden';
$hdrShowAccount = !empty($appearH['show_account']);
$hdrShowWish = !empty($appearH['show_wishlist']);
$hdrShowCart = !isset($appearH['show_cart']) || !empty($appearH['show_cart']);
$hdrIcons = function_exists('ashwa_appearance_clean_header_icons')
  ? ashwa_appearance_clean_header_icons($appearH['icons'] ?? null)
  : ['search' => 'search', 'account' => 'user-round', 'wishlist' => 'heart', 'cart' => 'shopping-bag'];
$hdrCartIcon = (string)($hdrIcons['cart'] ?? ((($appearH['cart_style'] ?? 'bag') === 'cart') ? 'shopping-cart' : 'shopping-bag'));
$hdrWishIcon = (string)($hdrIcons['wishlist'] ?? 'heart');
$hdrAccountIcon = (string)($hdrIcons['account'] ?? 'user-round');
$hdrSearchIcon = (string)($hdrIcons['search'] ?? 'search');
$hdrCartCount = !isset($appearH['cart_show_count']) || !empty($appearH['cart_show_count']);
$hdrWishCount = !isset($appearH['wishlist_show_count']) || !empty($appearH['wishlist_show_count']);
$hdrLogoW = min(180, max(90, (int)($appearH['logo_width'] ?? 130)));
$hdrSticky = !isset($appearH['sticky']) || !empty($appearH['sticky']);
$hdrTransparent = !empty($appearH['transparent']);
$hdrTransparentScope = in_array((string)($appearH['transparent_scope'] ?? 'home'), ['home', 'all'], true)
  ? (string)$appearH['transparent_scope']
  : 'home';
$homePath = trim((string)(parse_url(ashwa_url(''), PHP_URL_PATH) ?: ''), '/');
$herePath = trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: ''), '/');
$isStoreHome = function_exists('ashwa_store_is_home') ? ashwa_store_is_home() : ($herePath === $homePath || $herePath === $homePath . '/index.php');
// Per-page chrome overrides (CMS pages) — default = Appearance settings.
$ashwaPageChrome = is_array($ashwaPageChrome ?? null) ? $ashwaPageChrome : [];
$pageHeaderMode = in_array((string)($ashwaPageChrome['header_mode'] ?? 'default'), ['default', 'solid', 'transparent', 'hidden'], true)
  ? (string)($ashwaPageChrome['header_mode'] ?? 'default')
  : 'default';
$pageFooterMode = in_array((string)($ashwaPageChrome['footer_mode'] ?? 'default'), ['default', 'hidden'], true)
  ? (string)($ashwaPageChrome['footer_mode'] ?? 'default')
  : 'default';
$hideHeader = $pageHeaderMode === 'hidden';
$hideFooter = $pageFooterMode === 'hidden';
if ($pageHeaderMode === 'solid') {
  $hdrTransparent = false;
} elseif ($pageHeaderMode === 'transparent') {
  $hdrTransparent = true;
}
// Home = white text over hero. All + non-home = light translucent bar (no white-on-white).
$hdrOver = !$hideHeader && $hdrTransparent && ($isStoreHome || $hdrTransparentScope === 'all' || $pageHeaderMode === 'transparent');
$hdrOverLight = $hdrOver && !$isStoreHome;
$hdrCatBar = is_array($appearH['cat_bar'] ?? null) ? $appearH['cat_bar'] : ['on' => true, 'align' => 'default'];
$hdrCatBarOn = !isset($hdrCatBar['on']) || !empty($hdrCatBar['on']);
$hdrCatAlign = in_array((string)($hdrCatBar['align'] ?? 'default'), ['default', 'left', 'center'], true)
  ? (string)$hdrCatBar['align']
  : 'default';
$hdrLayoutKeys = function_exists('ashwa_appearance_header_layout_keys')
  ? ashwa_appearance_header_layout_keys()
  : ['logo_left', 'logo_center', 'compact', 'split_center', 'logo_left_nav_center'];
$hdrLayout = in_array((string)($appearH['layout'] ?? ''), $hdrLayoutKeys, true)
  ? (string)$appearH['layout']
  : 'logo_left';
$hdrSplitCenter = $hdrLayout === 'split_center';
$hdrNavCenter = $hdrLayout === 'logo_left_nav_center';
$hdrLogoCenter = $hdrLayout === 'logo_center';
$hdrBlur = !isset($appearH['blur']) || !empty($appearH['blur']);
$hdrBorder = !isset($appearH['border']) || !empty($appearH['border']);
$hdrBg = trim((string)($appearH['bg'] ?? ''));
$hdrPadY = min(32, max(8, (int)($appearH['padding_y'] ?? ($hdrLayout === 'compact' ? 10 : 14))));
$hdrCartLabel = !empty($appearH['cart_show_label']);
$hdrWishLabel = !empty($appearH['wishlist_show_label']);
$hdrShell = ($hdrSticky ? 'sticky top-0 ' : '') . 'z-40 '
  . ($hdrBorder ? 'border-b border-border/70 ' : '')
  . ($hdrBlur ? 'bg-background/85 backdrop-blur-xl' : 'bg-background');
$hdrShellStyle = $hdrBg !== '' ? 'background:' . $hdrBg : '';
$hdrMob = is_array($appearH['mobile'] ?? null) ? $appearH['mobile'] : [];
$mobShowSearch = !isset($hdrMob['show_search']) || !empty($hdrMob['show_search']);
$mobShowAccount = !isset($hdrMob['show_account']) || !empty($hdrMob['show_account']);
$mobShowWish = !empty($hdrMob['show_wishlist']);
$mobShowCart = !isset($hdrMob['show_cart']) || !empty($hdrMob['show_cart']);
$navPrimary = function_exists('ashwa_appearance_menu_for_location') ? ashwa_appearance_menu_for_location('primary') : null;
$navMobile = function_exists('ashwa_appearance_menu_for_location') ? (ashwa_appearance_menu_for_location('mobile') ?: $navPrimary) : $navPrimary;
$seo = function_exists('ashwa_store_seo') ? ashwa_store_seo($store, $pageTitle ?? null) : [
  'title' => $pageTitle ?? $store['name'],
  'description' => (string)($store['tagline'] ?? ''),
  'url' => ashwa_url(''),
  'image' => ashwa_absolute_url($logo ?: $favicon),
  'site' => (string)$store['name'],
];
$faviconAbs = ashwa_absolute_url($favicon);
