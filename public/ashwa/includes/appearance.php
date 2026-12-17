<?php
declare(strict_types=1);

/**
 * Appearance — menus, header & footer configs (WordPress/Shopify-style).
 * Stored in options: store_appearance_menus, store_appearance_locations,
 * store_appearance_header, store_appearance_footer.
 */

/**
 * Menu locations. A theme declares its own in theme.json, like register_nav_menus():
 *   "menus": { "primary": "Main menu", "footer_1": { "label": "Footer links", "hint": "…" } }
 * Plugins can add or rename through the ashwa_menu_locations filter. Without a declaration the
 * classic five locations are offered, so older themes keep working.
 */
function ashwa_appearance_locations_meta(): array
{
    $declared = [];
    if (function_exists('ashwa_theme_metadata') && function_exists('ashwa_active_theme')) {
        foreach ((array)(ashwa_theme_metadata(ashwa_active_theme())['menus'] ?? []) as $key => $row) {
            if (!is_string($key) || !preg_match('/^[a-z][a-z0-9_]{0,30}$/D', $key)) {
                continue;
            }
            $label = is_array($row) ? (string)($row['label'] ?? $key) : (string)$row;
            $declared[$key] = [
                'label' => ashwa_str($label !== '' ? $label : $key, 60),
                'hint' => ashwa_str(is_array($row) ? (string)($row['hint'] ?? '') : '', 120),
            ];
        }
    }
    $locations = $declared ?: ashwa_appearance_classic_locations();
    $filtered = function_exists('ashwa_apply_filters') ? ashwa_apply_filters('ashwa_menu_locations', $locations) : $locations;
    return is_array($filtered) && $filtered ? $filtered : $locations;
}

function ashwa_appearance_classic_locations(): array
{
    return [
        'primary' => ['label' => 'Primary Menu', 'hint' => 'Main top navigation bar'],
        'secondary' => ['label' => 'Secondary Menu', 'hint' => 'Utility / sub-header links'],
        'footer_1' => ['label' => 'Footer Column 1', 'hint' => 'First footer link column'],
        'footer_2' => ['label' => 'Footer Column 2', 'hint' => 'Second footer link column'],
        'mobile' => ['label' => 'Mobile Drawer', 'hint' => 'Links in the mobile slide-out menu'],
    ];
}

function ashwa_appearance_uid(): string
{
    return 'm_' . bin2hex(random_bytes(4));
}

function ashwa_appearance_item_uid(): string
{
    return 'i_' . bin2hex(random_bytes(4));
}

/** Default menus matching today’s Ashwa storefront. */
function ashwa_appearance_default_menus(): array
{
    $primaryId = 'menu_primary';
    $footerId = 'menu_footer';
    return [
        [
            'id' => $primaryId,
            'name' => 'Primary Navigation',
            'is_default' => true,
            'items' => [
                ['id' => 'i_home', 'type' => 'page', 'label' => 'Home', 'url' => '/', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
                ['id' => 'i_shop', 'type' => 'page', 'label' => 'Shop all', 'url' => '/shop', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
                ['id' => 'i_news', 'type' => 'page', 'label' => 'Blog', 'url' => '/blog', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
            ],
        ],
        [
            'id' => $footerId,
            'name' => 'Footer Quick Links',
            'is_default' => true,
            'items' => [
                ['id' => 'i_about', 'type' => 'page', 'label' => 'Our story', 'url' => '/about', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
                ['id' => 'i_contact', 'type' => 'page', 'label' => 'Contact us', 'url' => '/contact', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
                ['id' => 'i_track', 'type' => 'page', 'label' => 'Track order', 'url' => '/track', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
                ['id' => 'i_privacy', 'type' => 'page', 'label' => 'Privacy', 'url' => '/page/privacy', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
                ['id' => 'i_terms', 'type' => 'page', 'label' => 'Terms', 'url' => '/page/terms', 'target' => '_self', 'badge' => '', 'badge_color' => '', 'children' => []],
            ],
        ],
    ];
}

function ashwa_appearance_default_locations(): array
{
    return [
        'primary' => 'menu_primary',
        'secondary' => null,
        'footer_1' => null, // Shop column falls back to categories
        'footer_2' => 'menu_footer', // Help / legal links
        'mobile' => 'menu_primary',
    ];
}

/** Header defaults = current Ashwa look (logo left + menu + icons). */
/** Elements available in the WoodMart-style header builder. */
function ashwa_appearance_header_element_meta(): array
{
    return [
        'logo' => ['label' => 'Logo', 'icon' => 'store'],
        'menu' => ['label' => 'Main menu', 'icon' => 'menu'],
        'search' => ['label' => 'Search', 'icon' => 'search'],
        'account' => ['label' => 'Account', 'icon' => 'user-round'],
        'wishlist' => ['label' => 'Wishlist', 'icon' => 'heart'],
        'cart' => ['label' => 'Cart / Bag', 'icon' => 'shopping-bag'],
    ];
}

function ashwa_appearance_default_header_builder(): array
{
    return [
        'left' => ['logo', 'menu'],
        'center' => [],
        'right' => ['search', 'account', 'cart'],
    ];
}

function ashwa_appearance_clean_builder(mixed $raw): array
{
    $allowed = array_keys(ashwa_appearance_header_element_meta());
    $out = ['left' => [], 'center' => [], 'right' => []];
    $seen = [];
    foreach (['left', 'center', 'right'] as $slot) {
        foreach (array_slice((array)(is_array($raw) ? ($raw[$slot] ?? []) : []), 0, 8) as $el) {
            $el = ashwa_str((string)$el, 20);
            if (!in_array($el, $allowed, true) || isset($seen[$el])) {
                continue;
            }
            $seen[$el] = true;
            $out[$slot][] = $el;
        }
    }
    if (!$out['left'] && !$out['center'] && !$out['right']) {
        return ashwa_appearance_default_header_builder();
    }
    return $out;
}

/** Desktop header layout presets shown in Appearance → Header. */
function ashwa_appearance_header_layout_keys(): array
{
    return ['logo_left', 'logo_center', 'compact', 'split_center', 'logo_left_nav_center'];
}

/**
 * Layout cards for the seller UI (title, short desc, snapshot thumb).
 * Default remains logo_left — current Ashwa bar.
 */
function ashwa_appearance_header_layout_options(): array
{
    $base = 'img/header-layouts';
    $thumb = static fn(string $file): string => ashwa_asset($base . '/' . $file);
    return [
        'logo_left' => [
            'title' => 'Logo left',
            'desc' => 'Logo left → menu → icons (default)',
            'thumb' => $thumb('logo_left.png'),
        ],
        'logo_center' => [
            'title' => 'Logo center',
            'desc' => 'Logo upar center · menu neeche',
            'thumb' => $thumb('logo_center.png'),
        ],
        'compact' => [
            'title' => 'Compact',
            'desc' => 'Logo left hi · bar chhota / tight',
            'thumb' => $thumb('compact.png'),
        ],
        'split_center' => [
            'title' => 'Center brand',
            'desc' => 'Menu left · logo bilkul center · icons right',
            'thumb' => $thumb('split_center.png'),
        ],
        'logo_left_nav_center' => [
            'title' => 'Logo · centered menu',
            'desc' => 'Logo left · menu beech mein · icons right',
            'thumb' => $thumb('logo_left_nav_center.png'),
        ],
    ];
}

/**
 * Transparent-over-banner designs. Picking one turns transparent on and
 * applies a matching layout / search style the seller can still edit.
 */
function ashwa_appearance_transparent_design_options(): array
{
    $base = 'img/header-layouts';
    $thumb = static fn(string $file): string => ashwa_asset($base . '/' . $file);
    return [
        'off' => [
            'title' => 'Solid',
            'desc' => 'Normal opaque header',
            'thumb' => $thumb('logo_left.png'),
            'transparent' => false,
            'layout' => null,
            'search' => null,
        ],
        'classic' => [
            'title' => 'Clear · keep layout',
            'desc' => 'Over the home banner · your current layout',
            'thumb' => $thumb('logo_left_nav_center.png'),
            'transparent' => true,
            'layout' => null,
            'search' => null,
        ],
        'split_center' => [
            'title' => 'Clear · center brand',
            'desc' => 'Menu left · logo center · icon utilities',
            'thumb' => $thumb('split_center.png'),
            'transparent' => true,
            'layout' => 'split_center',
            'search' => 'icon',
        ],
        'logo_left_nav_center' => [
            'title' => 'Clear · logo left',
            'desc' => 'Logo left · centered menu · icons',
            'thumb' => $thumb('logo_left_nav_center.png'),
            'transparent' => true,
            'layout' => 'logo_left_nav_center',
            'search' => 'icon',
        ],
        'announce' => [
            'title' => 'Clear · announce top',
            'desc' => 'Same as logo-left clear · use Storefront bar for offers',
            'thumb' => $thumb('transparent_announce.png'),
            'transparent' => true,
            'layout' => 'logo_left_nav_center',
            'search' => 'icon',
        ],
        'social' => [
            'title' => 'Clear · social top',
            'desc' => 'Fashion clear bar · pair with a rich announce bar',
            'thumb' => $thumb('transparent_social.png'),
            'transparent' => true,
            'layout' => 'logo_left_nav_center',
            'search' => 'icon',
        ],
    ];
}

function ashwa_appearance_default_header(): array
{
    return [
        'builder' => ashwa_appearance_default_header_builder(),
        'layout' => 'logo_left',
        'transparent_design' => 'off',
        'logo_width' => 130,
        'logo_dark' => null,
        'sticky' => true,
        'transparent' => false,
        // home = only storefront home over hero; all = every page (non-home uses light clear bar)
        'transparent_scope' => 'home',
        'blur' => true,
        'border' => true,
        'bg' => '',
        'padding_y' => 14,
        'search' => 'expanded', // icon | expanded | hidden
        'show_account' => true,
        'show_wishlist' => false, // classic Ashwa header has no wishlist by default
        'show_cart' => true,
        'cart_style' => 'bag', // bag | cart
        'cart_show_count' => true,
        'cart_show_label' => false,
        'wishlist_show_count' => true,
        'wishlist_show_label' => false,
        'wishlist_pref_v2' => 1,
        // Product category strip under the main header (mega / pills)
        'cat_bar' => [
            'on' => true,
            'align' => 'default', // default | left | center
        ],
        // Icon keys (same vocabulary as Storefront highlights where possible)
        'icons' => [
            'search' => 'search',
            'account' => 'user-round',
            'wishlist' => 'heart',
            'cart' => 'shopping-bag',
        ],
        // Phone / drawer chrome — independent of desktop Visible cards
        'mobile' => [
            'show_search' => true,
            'show_account' => true,
            'show_wishlist' => false,
            'show_cart' => true,
        ],
        'cta' => ['on' => false, 'label' => 'Track order', 'url' => '/track'],
        'announce' => ['use_storefront_bar' => true, 'on' => false, 'text' => '', 'bg' => '#0a0f1f', 'color' => '#ffffff'],
        'primary_menu' => 'primary',
        'secondary_menu' => 'secondary',
    ];
}

/** Whether an element is placed somewhere in the header builder. */
function ashwa_appearance_header_has(array $header, string $el): bool
{
    $b = ashwa_appearance_clean_builder($header['builder'] ?? null);
    foreach (['left', 'center', 'right'] as $slot) {
        if (in_array($el, $b[$slot], true)) {
            return true;
        }
    }
    return false;
}

/** Footer defaults ≈ current dark footer. */
function ashwa_appearance_default_footer(): array
{
    return [
        'layout' => '4col', // 3col | 4col | newsletter
        'bg' => '#06070b',
        'heading_color' => 'rgba(255,255,255,.35)',
        'link_color' => 'rgba(255,255,255,.65)',
        'link_hover' => '#ffffff',
        'divider' => 'gradient',
        'columns' => [
            ['type' => 'menu', 'title' => 'Shop', 'menu_location' => 'footer_1'],
            ['type' => 'menu', 'title' => 'Help', 'menu_location' => 'footer_2'],
            ['type' => 'contact', 'title' => 'Contact'],
            ['type' => 'payments', 'title' => 'We accept'],
        ],
        'brand' => ['show_logo' => true, 'bio' => '', 'social' => true],
        'newsletter' => ['on' => false, 'heading' => 'Join the list', 'sub' => 'New drops & offers', 'placeholder' => 'Email address', 'button' => 'Subscribe'],
        'bottom' => [
            'copyright' => '© {year} {store_name}. All rights reserved.',
            'payments' => ['cod' => true, 'upi' => true, 'cards' => true],
            'legal_menu' => null,
        ],
    ];
}

function ashwa_appearance_clean_item(mixed $raw, int $depth = 0): ?array
{
    if (!is_array($raw) || $depth > 3) {
        return null;
    }
    $id = preg_replace('/[^\w-]/', '', (string)($raw['id'] ?? '')) ?: ashwa_appearance_item_uid();
    $type = ashwa_str((string)($raw['type'] ?? 'custom'), 20);
    if (!in_array($type, ['page', 'category', 'custom', 'system'], true)) {
        $type = 'custom';
    }
    $url = ashwa_str((string)($raw['url'] ?? ''), 500);
    if ($url !== '' && !preg_match('~^(https?://|/|#|mailto:|tel:)~i', $url)) {
        $url = '/' . ltrim($url, '/');
    }
    $kids = [];
    foreach ((array)($raw['children'] ?? []) as $ch) {
        $c = ashwa_appearance_clean_item($ch, $depth + 1);
        if ($c) {
            $kids[] = $c;
        }
    }
    $kids = array_slice($kids, 0, 40);
    return [
        'id' => $id,
        'type' => $type,
        'label' => ashwa_str((string)($raw['label'] ?? 'Link'), 80) ?: 'Link',
        'url' => $url !== '' ? $url : '/',
        'target' => (($raw['target'] ?? '') === '_blank') ? '_blank' : '_self',
        'badge' => ashwa_str((string)($raw['badge'] ?? ''), 20),
        'badge_color' => ashwa_str((string)($raw['badge_color'] ?? ''), 20),
        'ref' => ashwa_str((string)($raw['ref'] ?? ''), 80),
        'children' => $kids,
    ];
}

function ashwa_appearance_clean_menu(mixed $raw): ?array
{
    if (!is_array($raw)) {
        return null;
    }
    $id = preg_replace('/[^\w-]/', '', (string)($raw['id'] ?? '')) ?: ashwa_appearance_uid();
    $items = [];
    foreach (array_slice((array)($raw['items'] ?? []), 0, 80) as $it) {
        $c = ashwa_appearance_clean_item($it);
        if ($c) {
            $items[] = $c;
        }
    }
    return [
        'id' => $id,
        'name' => ashwa_str((string)($raw['name'] ?? 'Menu'), 80) ?: 'Menu',
        'is_default' => !empty($raw['is_default']),
        'items' => $items,
    ];
}

/**
 * Ensure Primary menu includes a News item (not pre-selected — selection is
 * route-based in chrome). Persists once when missing so existing stores get it.
 *
 * @param list<array<string,mixed>> $menus
 * @return list<array<string,mixed>>
 */
function ashwa_appearance_ensure_news_menu(array $menus): array
{
    $page = function_exists('ashwa_posts_page') ? ashwa_posts_page() : null;
    $slug = strtolower(trim((string)($page['slug'] ?? 'blog')));
    if ($slug === '') {
        $slug = 'blog';
    }
    $label = trim((string)($page['title'] ?? 'Blog'));
    if ($label === '') {
        $label = 'Blog';
    }
    $url = '/' . $slug;
    $primaryId = (string)(ashwa_appearance_locations()['primary'] ?? 'menu_primary');
    $changed = false;
    foreach ($menus as &$m) {
        $id = (string)($m['id'] ?? '');
        if ($id !== $primaryId && $id !== 'menu_primary' && $id !== 'primary') {
            continue;
        }
        $items = is_array($m['items'] ?? null) ? $m['items'] : [];
        $found = false;
        foreach ($items as $i => $it) {
            $itemUrl = strtolower(trim((string)($it['url'] ?? '')));
            $itemLabel = strtolower(trim((string)($it['label'] ?? '')));
            $itemId = (string)($it['id'] ?? '');
            $isBlog = in_array($itemUrl, ['/news', '/blog', $url], true)
                || in_array($itemLabel, ['news', 'blog'], true)
                || in_array($itemId, ['i_news', 'mi_news'], true);
            if (!$isBlog) {
                continue;
            }
            $found = true;
            if ($itemUrl !== $url) {
                $items[$i]['url'] = $url;
                $changed = true;
            }
            if (in_array($itemLabel, ['news', 'blog', ''], true) && (string)($it['label'] ?? '') !== $label) {
                $items[$i]['label'] = $label;
                $changed = true;
            }
            $items[$i]['type'] = 'page';
            break;
        }
        if (!$found) {
            $items[] = [
                'id' => 'i_news',
                'label' => $label,
                'url' => $url,
                'type' => 'page',
                'target' => '_self',
                'parent' => '',
                'badge' => '',
                'badge_color' => '',
                'children' => [],
            ];
            $changed = true;
        }
        $m['items'] = $items;
        break;
    }
    unset($m);
    if ($changed) {
        ashwa_option_set('store_appearance_menus', array_values($menus));
    }
    return $menus;
}

/** @return list<array<string,mixed>> */
function ashwa_appearance_menus(): array
{
    $raw = ashwa_option('store_appearance_menus', null);
    if (!is_array($raw) || !$raw) {
        $menus = ashwa_appearance_default_menus();
        ashwa_option_set('store_appearance_menus', $menus);
        $locs = ashwa_option('store_appearance_locations', null);
        if (!is_array($locs)) {
            ashwa_option_set('store_appearance_locations', ashwa_appearance_default_locations());
        }
        return ashwa_appearance_ensure_news_menu($menus);
    }
    $out = [];
    foreach ($raw as $m) {
        $c = ashwa_appearance_clean_menu($m);
        if ($c) {
            $out[] = $c;
        }
    }
    if (!$out) {
        $out = ashwa_appearance_default_menus();
        ashwa_option_set('store_appearance_menus', $out);
    }
    return ashwa_appearance_ensure_news_menu($out);
}

function ashwa_appearance_save_menus(array $menus): void
{
    $out = [];
    foreach ($menus as $m) {
        $c = ashwa_appearance_clean_menu($m);
        if ($c) {
            $out[] = $c;
        }
    }
    if (!$out) {
        $out = ashwa_appearance_default_menus();
    }
    ashwa_option_set('store_appearance_menus', array_values($out));
}

function ashwa_appearance_menu(string $id): ?array
{
    foreach (ashwa_appearance_menus() as $m) {
        if ((string)$m['id'] === $id) {
            return $m;
        }
    }
    return null;
}

function ashwa_appearance_locations(): array
{
    $raw = ashwa_option('store_appearance_locations', null);
    // Classic defaults plus any location the active theme declares (empty until a menu is assigned).
    $d = ashwa_appearance_default_locations() + array_fill_keys(array_keys(ashwa_appearance_locations_meta()), null);
    if (!is_array($raw)) {
        ashwa_option_set('store_appearance_locations', $d);
        return $d;
    }
    $out = [];
    foreach ($d as $k => $v) {
        $val = $raw[$k] ?? $v;
        $out[$k] = ($val === null || $val === '') ? null : (string)$val;
    }
    return $out;
}

function ashwa_appearance_save_locations(array $locs): void
{
    $d = ashwa_appearance_default_locations() + array_fill_keys(array_keys(ashwa_appearance_locations_meta()), null);
    // Keep assignments for locations another theme declared, so switching back restores them.
    $out = array_filter((array)ashwa_option('store_appearance_locations', []), static fn($v, $k) => is_string($k) && !array_key_exists($k, $d), ARRAY_FILTER_USE_BOTH);
    $menuIds = array_column(ashwa_appearance_menus(), 'id');
    foreach ($d as $k => $_) {
        $val = $locs[$k] ?? null;
        if ($val === null || $val === '' || $val === '0') {
            $out[$k] = null;
        } else {
            $val = (string)$val;
            $out[$k] = in_array($val, $menuIds, true) ? $val : null;
        }
    }
    ashwa_option_set('store_appearance_locations', $out);
}

function ashwa_appearance_menu_for_location(string $location): ?array
{
    $locs = ashwa_appearance_locations();
    $id = $locs[$location] ?? null;
    if (!$id) {
        return null;
    }
    return ashwa_appearance_menu((string)$id);
}

function ashwa_appearance_header(): array
{
    $raw = ashwa_option('store_appearance_header', null);
    $d = ashwa_appearance_default_header();
    if (!is_array($raw)) {
        ashwa_option_set('store_appearance_header', $d);
        return $d;
    }
    $dirty = false;
    if (!array_key_exists('cart_style', $raw)) {
        $raw['cart_style'] = 'bag';
        $raw['cart_show_count'] = true;
        $raw['show_wishlist'] = false;
        $raw['wishlist_show_count'] = true;
        $dirty = true;
    }
    // Migrate old show_* flags into WoodMart builder slots once.
    if (!isset($raw['builder']) || !is_array($raw['builder'])) {
        $left = ['logo'];
        $right = [];
        if (($raw['layout'] ?? '') !== 'logo_center') {
            $left[] = 'menu';
        }
        $search = (string)($raw['search'] ?? 'expanded');
        if ($search !== 'hidden') {
            $right[] = 'search';
        }
        if (!isset($raw['show_account']) || !empty($raw['show_account'])) {
            $right[] = 'account';
        }
        // Wishlist stays OFF unless the seller explicitly enabled it.
        if (!empty($raw['show_wishlist'])) {
            $right[] = 'wishlist';
        }
        if (!isset($raw['show_cart']) || !empty($raw['show_cart'])) {
            $right[] = 'cart';
        }
        $center = (($raw['layout'] ?? '') === 'logo_center') ? ['menu'] : [];
        $raw['builder'] = ['left' => $left, 'center' => $center, 'right' => $right];
        $dirty = true;
    }
    // One-time: older seeds forced wishlist into the builder — strip unless explicitly kept.
    if (empty($raw['wishlist_pref_v2'])) {
        if (is_array($raw['builder'] ?? null)) {
            foreach (['left', 'center', 'right'] as $slot) {
                if (!isset($raw['builder'][$slot]) || !is_array($raw['builder'][$slot])) {
                    continue;
                }
                $raw['builder'][$slot] = array_values(array_filter(
                    $raw['builder'][$slot],
                    static fn($el) => (string)$el !== 'wishlist'
                ));
            }
        }
        $raw['show_wishlist'] = false;
        if (is_array($raw['mobile'] ?? null)) {
            $raw['mobile']['show_wishlist'] = false;
        }
        $raw['wishlist_pref_v2'] = 1;
        $dirty = true;
    }
    $merged = array_replace_recursive($d, $raw);
    $merged['builder'] = ashwa_appearance_clean_builder($merged['builder'] ?? null);
    $merged['icons'] = ashwa_appearance_clean_header_icons($merged['icons'] ?? null);
    // Keep legacy show_* in sync with builder (for older templates).
    $merged['show_account'] = ashwa_appearance_header_has($merged, 'account');
    $merged['show_wishlist'] = ashwa_appearance_header_has($merged, 'wishlist');
    $merged['show_cart'] = ashwa_appearance_header_has($merged, 'cart');
    if (!ashwa_appearance_header_has($merged, 'search')) {
        $merged['search'] = 'hidden';
    } elseif (($merged['search'] ?? '') === 'hidden') {
        $merged['search'] = 'expanded';
    }
    $mob = is_array($merged['mobile'] ?? null) ? $merged['mobile'] : [];
    $merged['mobile'] = [
        'show_search' => !isset($mob['show_search']) || !empty($mob['show_search']),
        'show_account' => !isset($mob['show_account']) || !empty($mob['show_account']),
        'show_wishlist' => !empty($mob['show_wishlist']),
        'show_cart' => !isset($mob['show_cart']) || !empty($mob['show_cart']),
    ];
    if ($dirty) {
        ashwa_option_set('store_appearance_header', $merged);
    }
    return $merged;
}

function ashwa_appearance_save_header(array $cfg): void
{
    $d = ashwa_appearance_default_header();
    $builder = ashwa_appearance_clean_builder($cfg['builder'] ?? null);
    $search = ashwa_str((string)($cfg['search'] ?? $d['search']), 20);
    if (!in_array($search, ['icon', 'expanded', 'hidden'], true)) {
        $search = 'expanded';
    }
    if (!ashwa_appearance_header_has(['builder' => $builder], 'search')) {
        $search = 'hidden';
    } elseif ($search === 'hidden') {
        $search = 'expanded';
    }
    $cartStyle = ashwa_str((string)($cfg['cart_style'] ?? $d['cart_style']), 20);
    if (!in_array($cartStyle, ['bag', 'cart'], true)) {
        $cartStyle = 'bag';
    }
    $layoutUi = ashwa_str((string)($cfg['layout'] ?? 'builder'), 40);
    $layoutKeys = array_merge(['builder'], ashwa_appearance_header_layout_keys());
    if (!in_array($layoutUi, $layoutKeys, true)) {
        $layoutUi = 'builder';
    }
    $tDesign = ashwa_str((string)($cfg['transparent_design'] ?? ''), 40);
    $tOpts = ashwa_appearance_transparent_design_options();
    if ($tDesign === '' || !isset($tOpts[$tDesign])) {
        $tDesign = !empty($cfg['transparent']) ? 'classic' : 'off';
    }
    // Prefer explicit transparent flag from the seller form; fall back to design presets.
    $transparent = array_key_exists('transparent', $cfg)
        ? !empty($cfg['transparent'])
        : !empty($tOpts[$tDesign]['transparent']);
    if (!$transparent) {
        $tDesign = 'off';
    } elseif ($tDesign === 'off') {
        $tDesign = 'classic';
    }
    $tScope = ashwa_str((string)($cfg['transparent_scope'] ?? $d['transparent_scope'] ?? 'home'), 20);
    if (!in_array($tScope, ['home', 'all'], true)) {
        $tScope = 'home';
    }
    $catBarIn = is_array($cfg['cat_bar'] ?? null) ? $cfg['cat_bar'] : [];
    $catAlign = ashwa_str((string)($catBarIn['align'] ?? ($d['cat_bar']['align'] ?? 'default')), 20);
    if (!in_array($catAlign, ['default', 'left', 'center'], true)) {
        $catAlign = 'default';
    }
    $out = [
        'builder' => $builder,
        'layout' => $layoutUi,
        'transparent_design' => $tDesign,
        'logo_width' => min(240, max(80, (int)($cfg['logo_width'] ?? $d['logo_width']))),
        'logo_dark' => null,
        'sticky' => !empty($cfg['sticky']),
        'transparent' => $transparent,
        'transparent_scope' => $tScope,
        'blur' => !isset($cfg['blur']) || !empty($cfg['blur']),
        'border' => !isset($cfg['border']) || !empty($cfg['border']),
        'bg' => ashwa_str((string)($cfg['bg'] ?? ''), 30),
        'padding_y' => min(32, max(8, (int)($cfg['padding_y'] ?? $d['padding_y']))),
        'search' => $search,
        'show_account' => ashwa_appearance_header_has(['builder' => $builder], 'account'),
        'show_wishlist' => ashwa_appearance_header_has(['builder' => $builder], 'wishlist'),
        'show_cart' => ashwa_appearance_header_has(['builder' => $builder], 'cart'),
        'cart_style' => $cartStyle,
        'cart_show_count' => !isset($cfg['cart_show_count']) || !empty($cfg['cart_show_count']),
        'cart_show_label' => !empty($cfg['cart_show_label']),
        'wishlist_show_count' => !isset($cfg['wishlist_show_count']) || !empty($cfg['wishlist_show_count']),
        'wishlist_show_label' => !empty($cfg['wishlist_show_label']),
        'wishlist_pref_v2' => 1,
        'cat_bar' => [
            'on' => !isset($catBarIn['on']) || !empty($catBarIn['on']),
            'align' => $catAlign,
        ],
        'icons' => ashwa_appearance_clean_header_icons($cfg['icons'] ?? null),
        'mobile' => [
            'show_search' => !isset($cfg['mobile']['show_search']) || !empty($cfg['mobile']['show_search']),
            'show_account' => !isset($cfg['mobile']['show_account']) || !empty($cfg['mobile']['show_account']),
            'show_wishlist' => !empty($cfg['mobile']['show_wishlist']),
            'show_cart' => !isset($cfg['mobile']['show_cart']) || !empty($cfg['mobile']['show_cart']),
        ],
        'cta' => ['on' => false, 'label' => 'Track order', 'url' => '/track'],
        'announce' => [
            'use_storefront_bar' => true,
            'on' => false,
            'text' => '',
            'bg' => '#0a0f1f',
            'color' => '#ffffff',
        ],
        'primary_menu' => 'primary',
        'secondary_menu' => 'secondary',
    ];
    ashwa_option_set('store_appearance_header', $out);
}

/** Allowed header element icons (Storefront-style picker). */
function ashwa_appearance_header_icon_options(): array
{
    return [
        'search' => ['search', 'sparkles', 'package'],
        'account' => ['user-round', 'user', 'badge-check'],
        'wishlist' => ['heart', 'star', 'gift'],
        'cart' => ['shopping-bag', 'shopping-cart', 'bag', 'package'],
    ];
}

function ashwa_appearance_clean_header_icons(mixed $raw): array
{
    $d = ashwa_appearance_default_header()['icons'];
    $opts = ashwa_appearance_header_icon_options();
    $out = $d;
    if (!is_array($raw)) {
        return $out;
    }
    foreach ($d as $slot => $fallback) {
        $val = ashwa_str((string)($raw[$slot] ?? $fallback), 30);
        $out[$slot] = in_array($val, $opts[$slot] ?? [], true) ? $val : $fallback;
    }
    // cart_style sync: bag ↔ shopping-bag, cart ↔ shopping-cart
    return $out;
}

function ashwa_appearance_footer(): array
{
    $raw = ashwa_option('store_appearance_footer', null);
    $d = ashwa_appearance_default_footer();
    if (!is_array($raw)) {
        ashwa_option_set('store_appearance_footer', $d);
        return $d;
    }
    return array_replace_recursive($d, $raw);
}

function ashwa_appearance_save_footer(array $cfg): void
{
    $d = ashwa_appearance_default_footer();
    $layout = ashwa_str((string)($cfg['layout'] ?? $d['layout']), 20);
    if (!in_array($layout, ['3col', '4col', 'newsletter'], true)) {
        $layout = '4col';
    }
    $cols = [];
    foreach (array_slice((array)($cfg['columns'] ?? $d['columns']), 0, 4) as $col) {
        if (!is_array($col)) {
            continue;
        }
        $type = ashwa_str((string)($col['type'] ?? 'menu'), 20);
        if (!in_array($type, ['brand', 'menu', 'newsletter', 'contact', 'payments'], true)) {
            $type = 'menu';
        }
        $cols[] = [
            'type' => $type,
            'title' => ashwa_str((string)($col['title'] ?? ''), 40),
            'menu_location' => ashwa_str((string)($col['menu_location'] ?? 'footer_1'), 30),
        ];
    }
    if (!$cols) {
        $cols = $d['columns'];
    }
    $out = [
        'layout' => $layout,
        'bg' => ashwa_str((string)($cfg['bg'] ?? $d['bg']), 30),
        'heading_color' => ashwa_str((string)($cfg['heading_color'] ?? $d['heading_color']), 40),
        'link_color' => ashwa_str((string)($cfg['link_color'] ?? $d['link_color']), 40),
        'link_hover' => ashwa_str((string)($cfg['link_hover'] ?? $d['link_hover']), 40),
        'divider' => ashwa_str((string)($cfg['divider'] ?? 'gradient'), 20),
        'columns' => $cols,
        'brand' => [
            'show_logo' => !isset($cfg['brand']['show_logo']) || !empty($cfg['brand']['show_logo']),
            'bio' => ashwa_str((string)($cfg['brand']['bio'] ?? ''), 300),
            'social' => !isset($cfg['brand']['social']) || !empty($cfg['brand']['social']),
        ],
        'newsletter' => [
            'on' => !empty($cfg['newsletter']['on']),
            'heading' => ashwa_str((string)($cfg['newsletter']['heading'] ?? 'Join the list'), 60),
            'sub' => ashwa_str((string)($cfg['newsletter']['sub'] ?? ''), 120),
            'placeholder' => ashwa_str((string)($cfg['newsletter']['placeholder'] ?? 'Email address'), 60),
            'button' => ashwa_str((string)($cfg['newsletter']['button'] ?? 'Subscribe'), 40),
        ],
        'bottom' => [
            'copyright' => ashwa_str((string)($cfg['bottom']['copyright'] ?? $d['bottom']['copyright']), 200),
            'payments' => [
                'cod' => !empty($cfg['bottom']['payments']['cod']),
                'upi' => !empty($cfg['bottom']['payments']['upi']),
                'cards' => !empty($cfg['bottom']['payments']['cards']),
            ],
            'legal_menu' => ashwa_str((string)($cfg['bottom']['legal_menu'] ?? ''), 40) ?: null,
        ],
    ];
    ashwa_option_set('store_appearance_footer', $out);
}

/** Resolve menu item URL for storefront. */
function ashwa_appearance_item_href(array $item): string
{
    $url = (string)($item['url'] ?? '/');
    if ($url === '' || $url === '/') {
        return ashwa_url();
    }
    if (preg_match('~^(https?://|mailto:|tel:|#)~i', $url)) {
        return $url;
    }
    return ashwa_url(ltrim($url, '/'));
}

/** Whether a menu item matches the current request path (for nav active styles). */
function ashwa_appearance_item_active(array $item, string $path): bool
{
    $url = (string)($item['url'] ?? '/');
    if ($url === '' || $url === '/') {
        return $path === '';
    }
    if (preg_match('~^(https?://|mailto:|tel:|#)~i', $url)) {
        return false;
    }
    $p = parse_url($url, PHP_URL_PATH);
    $itemPath = trim((string)($p !== null ? $p : $url), '/');
    if ($itemPath === '') {
        return $path === '';
    }
    return $path === $itemPath || str_starts_with($path, $itemPath . '/');
}

/** Flatten catalog sources for the menu builder left rail. */
function ashwa_appearance_catalog_sources(): array
{
    $pages = [
        ['type' => 'page', 'label' => 'Home', 'url' => '/', 'ref' => 'home'],
        ['type' => 'page', 'label' => 'Shop All', 'url' => '/shop', 'ref' => 'shop'],
        ['type' => 'page', 'label' => 'My account', 'url' => '/account', 'ref' => 'account'],
        ['type' => 'page', 'label' => 'Orders', 'url' => '/account?tab=orders', 'ref' => 'orders'],
        ['type' => 'page', 'label' => 'About Us', 'url' => '/about', 'ref' => 'about'],
        ['type' => 'page', 'label' => 'Contact', 'url' => '/contact', 'ref' => 'contact'],
        ['type' => 'page', 'label' => 'Blog', 'url' => '/blog', 'ref' => 'blog'],
        ['type' => 'page', 'label' => 'Track Order', 'url' => '/track', 'ref' => 'track'],
        ['type' => 'page', 'label' => 'Privacy Policy', 'url' => '/page/privacy', 'ref' => 'privacy'],
        ['type' => 'page', 'label' => 'Terms of Service', 'url' => '/page/terms', 'ref' => 'terms'],
        ['type' => 'page', 'label' => 'Refund Policy', 'url' => '/page/refund', 'ref' => 'refund'],
        ['type' => 'page', 'label' => 'Shipping Policy', 'url' => '/page/shipping', 'ref' => 'shipping'],
    ];
    try {
        if (function_exists('ashwa_pages_ensure_seeded')) {
            ashwa_pages_ensure_seeded();
        }
        if (function_exists('ashwa_pages_list_seller')) {
            $byRef = [];
            foreach ($pages as $i => $row) {
                $byRef[(string)($row['ref'] ?? '')] = $i;
            }
            foreach (ashwa_pages_list_seller(false) as $pg) {
                $key = (string)($pg['system_key'] ?? '');
                $ref = $key !== '' ? $key : ('cms:' . (int)($pg['id'] ?? 0));
                $slug = (string)($pg['slug'] ?? '');
                if ($slug === '' && $key === '') {
                    continue;
                }
                if ($key === 'about') {
                    $path = '/about';
                } elseif ($key === 'contact') {
                    $path = '/contact';
                } elseif ($key === 'blog' || (function_exists('ashwa_page_is_posts_page') && ashwa_page_is_posts_page($pg))) {
                    $path = '/' . $slug;
                } elseif (in_array($key, ['privacy', 'terms', 'refund', 'shipping'], true)) {
                    $path = '/page/' . $key;
                } else {
                    $path = '/pages/' . rawurlencode($slug);
                }
                $label = trim((string)($pg['title'] ?? 'Page'));
                if ($label === '') {
                    $label = 'Page';
                }
                if (($pg['status'] ?? '') !== 'publish') {
                    $label .= ' (Draft)';
                }
                if (isset($byRef[$ref])) {
                    $pages[$byRef[$ref]]['label'] = $label;
                    $pages[$byRef[$ref]]['url'] = $path;
                    continue;
                }
                $pages[] = [
                    'type' => 'page',
                    'label' => $label,
                    'url' => $path,
                    'ref' => $ref,
                ];
                $byRef[$ref] = count($pages) - 1;
            }
        }
    } catch (Throwable $e) {
    }
    $cats = [];
    try {
        foreach (ashwa_fetch_all('SELECT id, name, slug, parent_id FROM `' . ashwa_table('categories') . '` ORDER BY sort, name') as $c) {
            $prefix = !empty($c['parent_id']) ? '— ' : '';
            $cats[] = [
                'type' => 'category',
                'label' => $prefix . (string)$c['name'],
                'url' => '/shop?c=' . rawurlencode((string)$c['slug']),
                'ref' => 'cat:' . (int)$c['id'],
            ];
        }
    } catch (Throwable $e) {
    }
    $products = [];
    try {
        foreach (ashwa_fetch_all(
            'SELECT id, name, slug FROM `' . ashwa_table('products') . "` WHERE status='active' AND (trashed_at IS NULL OR trashed_at='') ORDER BY featured DESC, id DESC LIMIT 40"
        ) as $p) {
            $products[] = [
                'type' => 'custom',
                'label' => (string)$p['name'],
                'url' => '/p/' . rawurlencode((string)$p['slug']),
                'ref' => 'prod:' . (int)$p['id'],
            ];
        }
    } catch (Throwable $e) {
        try {
            foreach (ashwa_fetch_all(
                'SELECT id, name, slug FROM `' . ashwa_table('products') . "` WHERE status='active' ORDER BY id DESC LIMIT 40"
            ) as $p) {
                $products[] = [
                    'type' => 'custom',
                    'label' => (string)$p['name'],
                    'url' => '/p/' . rawurlencode((string)$p['slug']),
                    'ref' => 'prod:' . (int)$p['id'],
                ];
            }
        } catch (Throwable $e2) {
        }
    }
    $posts = [];
    try {
        if (function_exists('ashwa_posts_list')) {
            foreach (array_slice(ashwa_posts_list(true), 0, 40) as $post) {
                $slug = (string)($post['slug'] ?? '');
                if ($slug === '') {
                    continue;
                }
                $posts[] = [
                    'type' => 'custom',
                    'label' => (string)($post['title'] ?? $slug),
                    'url' => '/' . (function_exists('ashwa_posts_path_prefix') ? ashwa_posts_path_prefix() : 'blog') . '/' . rawurlencode($slug),
                    'ref' => 'post:' . (int)($post['id'] ?? 0),
                ];
            }
        }
    } catch (Throwable $e) {
    }
    $system = [
        ['type' => 'system', 'label' => 'Wishlist', 'url' => '/account?tab=wishlist', 'ref' => 'wishlist'],
        ['type' => 'system', 'label' => 'Cart', 'url' => '/cart', 'ref' => 'cart'],
        ['type' => 'system', 'label' => 'Search', 'url' => '/shop', 'ref' => 'search'],
        ['type' => 'system', 'label' => 'Login', 'url' => '/login', 'ref' => 'login'],
    ];
    return [
        'pages' => $pages,
        'categories' => $cats,
        'products' => $products,
        'posts' => $posts,
        'system' => $system,
    ];
}

function ashwa_appearance_reset_general(): void
{
    ashwa_option_set('store_appearance_general', ashwa_appearance_default_general());
}

function ashwa_appearance_reset_header(): void
{
    ashwa_option_set('store_appearance_header', ashwa_appearance_default_header());
}

function ashwa_appearance_reset_footer(): void
{
    ashwa_option_set('store_appearance_footer', ashwa_appearance_default_footer());
}

function ashwa_appearance_reset_menus(): void
{
    ashwa_option_set('store_appearance_menus', ashwa_appearance_default_menus());
    ashwa_option_set('store_appearance_locations', ashwa_appearance_default_locations());
}

/** Global theme — colors + typography (Appearance → General). */
function ashwa_appearance_default_general(): array
{
    return [
        'colors' => [
            'primary' => '#1d4ed8',
            'secondary' => '#d4a017',
            'tertiary' => '#0a0f1f',
            'background' => '#ffffff',
            'foreground' => '#0a0f1f',
            'muted' => '#5b6475',
            'border' => '#e4e7ee',
            'card' => '#ffffff',
            'success' => '#047857',
            'danger' => '#e40014',
        ],
        'fonts' => [
            'display' => 'jakarta', // jakarta | inter | serif — default for headings
            'body' => 'inter', // inter | jakarta
        ],
        'type' => [
            'h1' => ['size' => 40, 'weight' => 800, 'lh' => 1.15, 'font' => 'display'],
            'h2' => ['size' => 30, 'weight' => 800, 'lh' => 1.2, 'font' => 'display'],
            'h3' => ['size' => 22, 'weight' => 700, 'lh' => 1.25, 'font' => 'display'],
            'h4' => ['size' => 18, 'weight' => 700, 'lh' => 1.3, 'font' => 'display'],
            'p' => ['size' => 15, 'weight' => 400, 'lh' => 1.6, 'font' => 'body'],
            'small' => ['size' => 13, 'weight' => 500, 'lh' => 1.45, 'font' => 'body'],
            'button' => ['size' => 13, 'weight' => 700, 'lh' => 1.2, 'font' => 'body'],
        ],
        'look' => 'sharp',
        'button_radius' => 'auto', // auto | pill | soft | sharp
        'link_underline' => false,
        'content_width' => 1280, // px max for store containers
    ];
}

function ashwa_appearance_hex(string $raw, string $fallback): string
{
    $raw = trim($raw);
    if (preg_match('/^#[0-9a-fA-F]{6}$/', $raw)) {
        return strtolower($raw);
    }
    if (preg_match('/^#[0-9a-fA-F]{3}$/', $raw)) {
        return '#' . $raw[1] . $raw[1] . $raw[2] . $raw[2] . $raw[3] . $raw[3];
    }
    return $fallback;
}

function ashwa_appearance_general(): array
{
    $d = ashwa_appearance_default_general();
    $raw = ashwa_option('store_appearance_general', null);
    if (!is_array($raw)) {
        ashwa_option_set('store_appearance_general', $d);
        return $d;
    }
    $merged = array_replace_recursive($d, $raw);
    foreach ($d['colors'] as $k => $fallback) {
        $merged['colors'][$k] = ashwa_appearance_hex((string)($merged['colors'][$k] ?? ''), $fallback);
    }
    $disp = (string)($merged['fonts']['display'] ?? 'jakarta');
    $body = (string)($merged['fonts']['body'] ?? 'inter');
    $merged['fonts']['display'] = in_array($disp, ['jakarta', 'inter', 'serif'], true) ? $disp : 'jakarta';
    $merged['fonts']['body'] = in_array($body, ['inter', 'jakarta'], true) ? $body : 'inter';
    foreach ($d['type'] as $k => $row) {
        $t = is_array($merged['type'][$k] ?? null) ? $merged['type'][$k] : [];
        $font = ashwa_str((string)($t['font'] ?? $row['font'] ?? 'display'), 20);
        if (!in_array($font, ['display', 'body', 'jakarta', 'inter', 'serif'], true)) {
            $font = (string)($row['font'] ?? 'display');
        }
        $merged['type'][$k] = [
            'size' => min(72, max(10, (int)($t['size'] ?? $row['size']))),
            'weight' => in_array((int)($t['weight'] ?? $row['weight']), [400, 500, 600, 700, 800], true)
                ? (int)($t['weight'] ?? $row['weight'])
                : (int)$row['weight'],
            'lh' => min(2.2, max(1.0, (float)($t['lh'] ?? $row['lh']))),
            'font' => $font,
        ];
    }
    $look = (string)($merged['look'] ?? 'sharp');
    $merged['look'] = in_array($look, ['sharp', 'minimal', 'soft'], true) ? $look : 'sharp';
    $br = ashwa_str((string)($merged['button_radius'] ?? 'auto'), 20);
    $merged['button_radius'] = in_array($br, ['auto', 'pill', 'soft', 'sharp'], true) ? $br : 'auto';
    $merged['link_underline'] = !empty($merged['link_underline']);
    $merged['content_width'] = min(1600, max(960, (int)($merged['content_width'] ?? 1280)));
    return $merged;
}

function ashwa_appearance_save_general(array $cfg): void
{
    $d = ashwa_appearance_default_general();
    $colors = [];
    foreach ($d['colors'] as $k => $fallback) {
        $colors[$k] = ashwa_appearance_hex((string)($cfg['colors'][$k] ?? $fallback), $fallback);
    }
    $disp = ashwa_str((string)($cfg['fonts']['display'] ?? 'jakarta'), 20);
    $body = ashwa_str((string)($cfg['fonts']['body'] ?? 'inter'), 20);
    $type = [];
    foreach ($d['type'] as $k => $row) {
        $t = is_array($cfg['type'][$k] ?? null) ? $cfg['type'][$k] : [];
        $w = (int)($t['weight'] ?? $row['weight']);
        if (!in_array($w, [400, 500, 600, 700, 800], true)) {
            $w = (int)$row['weight'];
        }
        $font = ashwa_str((string)($t['font'] ?? $row['font'] ?? 'display'), 20);
        if (!in_array($font, ['display', 'body', 'jakarta', 'inter', 'serif'], true)) {
            $font = (string)($row['font'] ?? 'display');
        }
        $type[$k] = [
            'size' => min(72, max(10, (int)($t['size'] ?? $row['size']))),
            'weight' => $w,
            'lh' => min(2.2, max(1.0, (float)($t['lh'] ?? $row['lh']))),
            'font' => $font,
        ];
    }
    $look = ashwa_str((string)($cfg['look'] ?? 'sharp'), 20);
    if (!in_array($look, ['sharp', 'minimal', 'soft'], true)) {
        $look = 'sharp';
    }
    $br = ashwa_str((string)($cfg['button_radius'] ?? 'auto'), 20);
    if (!in_array($br, ['auto', 'pill', 'soft', 'sharp'], true)) {
        $br = 'auto';
    }
    ashwa_option_set('store_appearance_general', [
        'colors' => $colors,
        'fonts' => [
            'display' => in_array($disp, ['jakarta', 'inter', 'serif'], true) ? $disp : 'jakarta',
            'body' => in_array($body, ['inter', 'jakarta'], true) ? $body : 'inter',
        ],
        'type' => $type,
        'look' => $look,
        'button_radius' => $br,
        'link_underline' => !empty($cfg['link_underline']),
        'content_width' => min(1600, max(960, (int)($cfg['content_width'] ?? 1280))),
    ]);
}

/** Font-family CSS value for a general font key. */
function ashwa_appearance_font_stack(string $key): string
{
    return match ($key) {
        'serif' => 'var(--font-serif), Georgia, serif',
        'jakarta' => 'var(--font-jakarta), system-ui, sans-serif',
        default => 'var(--font-inter), system-ui, sans-serif',
    };
}

/**
 * Inline <style> for storefront from Appearance → General.
 * Safe to echo inside <head>.
 */
function ashwa_appearance_general_css(?array $g = null): string
{
    $g = $g ?? ashwa_appearance_general();
    $c = $g['colors'];
    $display = ashwa_appearance_font_stack((string)$g['fonts']['display']);
    $body = ashwa_appearance_font_stack((string)$g['fonts']['body']);
    $border = (string)$c['border'];
    $resolveFont = static function (array $row) use ($display, $body): string {
        $f = (string)($row['font'] ?? 'display');
        return match ($f) {
            'body', 'inter' => $f === 'inter' ? ashwa_appearance_font_stack('inter') : $body,
            'jakarta' => ashwa_appearance_font_stack('jakarta'),
            'serif' => ashwa_appearance_font_stack('serif'),
            default => $display,
        };
    };
    $width = (int)($g['content_width'] ?? 1280);
    $css = ":root{"
        . "--accent:" . $c['primary'] . ";"
        . "--accent-2:" . $c['secondary'] . ";"
        . "--background:" . $c['background'] . ";"
        . "--foreground:" . $c['foreground'] . ";"
        . "--muted:" . $c['muted'] . ";"
        . "--card:" . $c['card'] . ";"
        . "--border:" . $border . ";"
        . "--ring: color-mix(in oklab," . $c['primary'] . " 28%, transparent);"
        . "--font-display:" . $display . ";"
        . "--font-sans:" . $body . ";"
        . "--ashwa-h1:" . (int)$g['type']['h1']['size'] . "px;"
        . "--ashwa-h2:" . (int)$g['type']['h2']['size'] . "px;"
        . "--ashwa-h3:" . (int)$g['type']['h3']['size'] . "px;"
        . "--ashwa-h4:" . (int)$g['type']['h4']['size'] . "px;"
        . "--ashwa-p:" . (int)$g['type']['p']['size'] . "px;"
        . "--ashwa-small:" . (int)$g['type']['small']['size'] . "px;"
        . "--ashwa-content:" . $width . "px;"
        . "}"
        . "body{font-family:var(--font-sans);font-size:var(--ashwa-p);color:var(--foreground);background:var(--background);}"
        . ".font-display{font-family:var(--font-display);}"
        . ".max-w-7xl,.container-x{max-width:var(--ashwa-content)!important;}"
        . "h1,.ashwa-h1{font-family:" . $resolveFont($g['type']['h1']) . ";font-size:var(--ashwa-h1);font-weight:" . (int)$g['type']['h1']['weight'] . ";line-height:" . (float)$g['type']['h1']['lh'] . ";}"
        . "h2,.ashwa-h2{font-family:" . $resolveFont($g['type']['h2']) . ";font-size:var(--ashwa-h2);font-weight:" . (int)$g['type']['h2']['weight'] . ";line-height:" . (float)$g['type']['h2']['lh'] . ";}"
        . "h3,.ashwa-h3{font-family:" . $resolveFont($g['type']['h3']) . ";font-size:var(--ashwa-h3);font-weight:" . (int)$g['type']['h3']['weight'] . ";line-height:" . (float)$g['type']['h3']['lh'] . ";}"
        . "h4,.ashwa-h4{font-family:" . $resolveFont($g['type']['h4']) . ";font-size:var(--ashwa-h4);font-weight:" . (int)$g['type']['h4']['weight'] . ";line-height:" . (float)$g['type']['h4']['lh'] . ";}"
        . "p,.ashwa-p{font-family:" . $resolveFont($g['type']['p']) . ";font-size:var(--ashwa-p);font-weight:" . (int)$g['type']['p']['weight'] . ";line-height:" . (float)$g['type']['p']['lh'] . ";}"
        . ".btn-accent,.bg-accent{background-color:var(--accent);}"
        . ".text-accent{color:var(--accent);}"
        . ".btn-dark{background:var(--foreground);}"
        . "::selection{background:color-mix(in oklab,var(--accent) 22%,transparent);}";
    if (!empty($g['link_underline'])) {
        $css .= "a:hover{text-decoration:underline;text-underline-offset:3px;}";
    }
    $br = (string)($g['button_radius'] ?? 'auto');
    if ($br === 'pill') {
        $css .= ".btn-dark,.btn-accent,.btn-ghost,button.rounded-full,.rounded-pill{border-radius:999px!important;}";
    } elseif ($br === 'sharp') {
        $css .= ".btn-dark,.btn-accent,.btn-ghost,button.rounded-full,.rounded-pill{border-radius:0!important;}";
    } elseif ($br === 'soft') {
        $css .= ".btn-dark,.btn-accent,.btn-ghost,button.rounded-full,.rounded-pill{border-radius:14px!important;}";
    }
    return $css;
}

function ashwa_appearance_ensure_seeded(): void
{
    ashwa_appearance_menus();
    ashwa_appearance_locations();
    ashwa_appearance_header();
    ashwa_appearance_footer();
    ashwa_appearance_general();
}
