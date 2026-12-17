<?php
declare(strict_types=1);

/**
 * Template tags every storefront theme calls — the WordPress wp_head / wp_body_open / wp_footer idea.
 *
 *   <head> … <?php ashwa_head(['title' => $pageTitle ?? null, 'noindex' => !empty($ashwaNoIndex)]); ?></head>
 *   <body<?= ashwa_body_attrs('my-classes') ?>><?php ashwa_body_open(); ?>
 *   … <?php ashwa_footer(); ?></body>
 *
 * Core prints what every store needs no matter the theme: SEO/social tags, favicon, analytics pixels,
 * Appearance colours/fonts and Custom CSS, code snippets, the theme-preview and "store closed" notices,
 * CSRF + globals for AJAX, wishlist/popups scripts. Plugins hook in through:
 *   ashwa_enqueue_scripts, ashwa_head          (inside <head>)
 *   ashwa_body_open                            (first thing in <body>)
 *   ashwa_footer                               (just before </body>)
 *   filter ashwa_body_class (string, context)  (extra <body> classes)
 * Themes keep their own markup, fonts, CSS and theme-only scripts.
 */

/** @param array{title?:?string,noindex?:bool,store?:array} $ctx */
function ashwa_head(array $ctx = []): void
{
    $store = $ctx['store'] ?? ashwa_store_settings();
    $favicon = ashwa_media_url($store['storefront']['favicon'] ?? null) ?: ashwa_media_url($store['logo'] ?? null) ?: ashwa_asset('img/ashwa-mark.png');
    $logo = ashwa_media_url($store['logo'] ?? null);
    $title = $ctx['title'] ?? null;
    // Utility pages: a sensible title when the template gave none, and keep them out of search results.
    $view = preg_replace('#^store/#', '', (string)($GLOBALS['ashwa_current_view'] ?? '')) ?? '';
    $utility = [
        'track' => 'Track your order', 'cart' => 'Cart', 'checkout' => 'Checkout', '404' => 'Page not found',
        'order-done' => 'Order placed', 'account' => 'My account', 'login' => 'Log in',
        'register' => 'Create account', 'forgot-password' => 'Reset password',
    ];
    if (isset($utility[$view])) {
        if ($title === null || $title === '' || $title === (string)($store['name'] ?? '')) {
            $title = $utility[$view] . ' — ' . (string)($store['name'] ?? '');
        }
        $ctx['noindex'] = true;
    }
    $seo = function_exists('ashwa_store_seo') ? ashwa_store_seo($store, $title) : [
        'title' => $title ?? (string)$store['name'],
        'description' => (string)($store['tagline'] ?? ''),
        'url' => ashwa_url(''),
        'image' => ashwa_absolute_url($logo ?: $favicon),
        'site' => (string)$store['name'],
    ];
    $noindex = !empty($ctx['noindex']) || (function_exists('ashwa_site_discourages_search') && ashwa_site_discourages_search());
    $faviconAbs = ashwa_absolute_url($favicon);
    $ogTitle = (string)($seo['og_title'] ?? $seo['title']);

    echo '  <title>' . e((string)$seo['title']) . "</title>\n";
    echo '  <meta name="description" content="' . e((string)$seo['description']) . "\">\n";
    if ($noindex) {
        echo "  <meta name=\"robots\" content=\"noindex,nofollow\">\n";
    }
    echo '  <link rel="canonical" href="' . e((string)$seo['url']) . "\">\n";
    echo "  <meta property=\"og:type\" content=\"website\">\n";
    echo '  <meta property="og:site_name" content="' . e((string)$seo['site']) . "\">\n";
    echo '  <meta property="og:title" content="' . e($ogTitle) . "\">\n";
    echo '  <meta property="og:description" content="' . e((string)$seo['description']) . "\">\n";
    echo '  <meta property="og:url" content="' . e((string)$seo['url']) . "\">\n";
    if (!empty($seo['image'])) {
        $img = e((string)$seo['image']);
        echo "  <meta property=\"og:image\" content=\"{$img}\">\n  <meta property=\"og:image:secure_url\" content=\"{$img}\">\n";
        echo "  <meta property=\"og:image:type\" content=\"image/jpeg\">\n  <meta property=\"og:image:width\" content=\"1200\">\n  <meta property=\"og:image:height\" content=\"630\">\n";
    }
    echo "  <meta name=\"twitter:card\" content=\"summary_large_image\">\n";
    echo '  <meta name="twitter:title" content="' . e($ogTitle) . "\">\n";
    echo '  <meta name="twitter:description" content="' . e((string)$seo['description']) . "\">\n";
    if (!empty($seo['image'])) {
        echo '  <meta name="twitter:image" content="' . e((string)$seo['image']) . "\">\n";
    }
    echo '  <link rel="icon" href="' . e($favicon) . "\" type=\"image/png\">\n";
    if ($faviconAbs) {
        echo '  <link rel="shortcut icon" href="' . e($faviconAbs) . "\">\n";
    }
    echo '  <link rel="apple-touch-icon" href="' . e(ashwa_asset('img/apple-touch-icon.png')) . "\">\n";

    ashwa_do_action('ashwa_enqueue_scripts');
    if (function_exists('ashwa_appearance_general_css')) {
        echo '  <style id="ashwa-appearance-general">' . ashwa_appearance_general_css() . "</style>\n";
    }
    if (function_exists('ashwa_appearance_print_custom_css')) {
        ashwa_appearance_print_custom_css();
    }
    if (function_exists('ashwa_appearance_print_snippets')) {
        ashwa_appearance_print_snippets('header');
    }

    $pixels = (array)($store['storefront']['pixels'] ?? []);
    $meta = preg_replace('/[^0-9]/', '', (string)($pixels['meta'] ?? '')) ?? '';
    $ga = preg_replace('/[^A-Za-z0-9-]/', '', (string)($pixels['ga'] ?? '')) ?? '';
    if ($meta !== '') {
        echo "  <script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','" . $meta . "');fbq('track','PageView');</script>\n";
    }
    if ($ga !== '') {
        echo '  <script async src="https://www.googletagmanager.com/gtag/js?id=' . e($ga) . "\"></script>\n";
        echo "  <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config','" . $ga . "');</script>\n";
    }
    ashwa_do_action('ashwa_head');
}

/**
 * Attributes for <body>: theme setting data-* attributes plus a class list a plugin can extend.
 * Returns a string that starts with a space, e.g. ' class="…" data-theme-…="…"'.
 */
function ashwa_body_attrs(string $classes = '', array $extra = []): string
{
    $classes = trim((string)ashwa_apply_filters('ashwa_body_class', $classes, $extra));
    $classes = trim(preg_replace('/[^A-Za-z0-9_\- :\/\[\].]+/', ' ', $classes) ?? '');
    $out = $classes !== '' ? ' class="' . e($classes) . '"' : '';
    foreach ($extra as $name => $value) {
        if (is_string($name) && preg_match('/^data-[a-z0-9-]{1,40}$/D', $name)) {
            $out .= ' ' . $name . '="' . e((string)$value) . '"';
        }
    }
    if (function_exists('ashwa_theme_body_attrs')) {
        $out .= ashwa_theme_body_attrs();
    }
    return $out;
}

/** First thing inside <body>. Notices use inline styles so they look right under any theme. */
function ashwa_body_open(array $ctx = []): void
{
    $store = $ctx['store'] ?? ashwa_store_settings();
    $previewSlug = function_exists('ashwa_theme_preview_slug') ? ashwa_theme_preview_slug() : null;
    if ($previewSlug) {
        $previewMeta = ashwa_theme_metadata($previewSlug);
        $name = (string)($previewMeta['name'] ?? $previewSlug);
        $link = 'color:inherit;text-decoration:underline;margin:0 6px';
        echo '<div style="position:relative;z-index:80;display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:4px 10px;padding:8px 16px;background:#0b0d12;color:#fff;font:600 12px/1.4 system-ui,sans-serif;text-align:center">'
            . '<span>Previewing ' . e($name) . ' with your catalog — not live yet.</span>'
            . '<a style="' . $link . '" href="' . e(ashwa_url('shop')) . '">Shop</a>'
            . '<a style="' . $link . '" href="' . e(ashwa_url('cart')) . '">Cart</a>'
            . '<a style="' . $link . '" href="' . e(ashwa_url('account')) . '">Account</a>'
            . '<a style="' . $link . '" href="' . e(ashwa_url('?preview_theme=off')) . '">Exit preview</a>'
            . "</div>\n";
    }
    if (function_exists('ashwa_appearance_print_snippets')) {
        ashwa_appearance_print_snippets('body');
    }
    $closed = (array)($store['storefront']['closed'] ?? []);
    if (!empty($closed['on'])) {
        $msg = (string)($closed['message'] ?? '') ?: "We're taking a short break — you can browse, and orders open again soon.";
        echo '<div role="status" style="background:#fbbf24;color:#000;padding:8px 16px;text-align:center;font:600 12.5px/1.4 system-ui,sans-serif">' . e($msg) . "</div>\n";
    }
    ashwa_do_action('ashwa_body_open');
}

/** Just before </body>: AJAX globals, shared store scripts, popups, footer snippets, plugin scripts. */
function ashwa_footer(array $ctx = []): void
{
    $store = $ctx['store'] ?? ashwa_store_settings();
    $user = function_exists('ashwa_current_user') ? ashwa_current_user() : null;
    echo '  <meta name="csrf-token" content="' . e(ashwa_csrf_token()) . "\">\n";
    echo '  <script>window.ASHWA_BASE=' . json_encode(rtrim(ashwa_web_path(), '/'), JSON_HEX_TAG | JSON_UNESCAPED_SLASHES)
        . ';window.ASHWA_CSRF=' . json_encode(ashwa_csrf_token(), JSON_HEX_TAG)
        . ';window.ASHWA_CUSTOMER=' . (!empty($user) && ($user['role'] ?? '') === 'customer' ? 'true' : 'false') . ";</script>\n";
    foreach (['wishlist.js', 'card-images.js', 'product-video.js'] as $js) {
        echo '  <script src="' . e(ashwa_asset('js/' . $js)) . "\" defer></script>\n";
    }
    $popups = function_exists('ashwa_public_popups') ? ashwa_public_popups($store['storefront'] ?? []) : [];
    if ($popups) {
        echo '  <script type="application/json" id="ashwa-popups">' . json_encode([
            'items' => $popups,
            'home' => ashwa_store_is_home(),
            'subscribe' => ashwa_web_path('api/popup-subscribe'),
            'fallback' => ashwa_asset('img/popup-default.jpg'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . "</script>\n";
        echo '  <script src="' . e(ashwa_asset('js/store-popups.js')) . "\" defer></script>\n";
    }
    if (function_exists('ashwa_appearance_print_snippets')) {
        ashwa_appearance_print_snippets('footer');
    }
    ashwa_do_action('ashwa_footer');
}

/**
 * Mount a Builder document on a storefront page. Themes call this instead of copying the boot markup.
 * Loads the builder bundle (which carries the storefront widget CSS) once per request.
 */
function ashwa_builder_render(array $doc): void
{
    $js = ASHWA_ROOT . '/public/builder/builder.js';
    if (!is_file($js) || !function_exists('ashwa_builder_view_boot')) {
        return;
    }
    $css = ASHWA_ROOT . '/public/builder/builder.css';
    $version = (string)(@filemtime($js) ?: ASHWA_VERSION);
    $boot = ashwa_builder_view_boot($doc);
    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    if (is_file($css)) {
        echo '<link rel="stylesheet" href="' . e(ashwa_url('builder/builder.css')) . '?v=' . e($version) . "\">\n";
    }
    echo '<div id="root" class="ashwa-store" data-look="' . e((string)($boot['look'] ?? 'soft')) . '"></div>' . "\n";
    echo '<script>window.__ASHWA_BUILDER__ = ' . json_encode($boot, $flags) . ";</script>\n";
    echo '<script type="module" src="' . e(ashwa_url('builder/builder.js')) . '?v=' . e($version) . "\"></script>\n";
    // Hero slider + testimonial rows are driven by these after React paints.
    echo '<script src="' . e(ashwa_asset('js/carousel.js')) . "\" defer></script>\n";
    echo '<script src="' . e(ashwa_asset('js/testimonials-marquee.js')) . "\" defer></script>\n";
}
