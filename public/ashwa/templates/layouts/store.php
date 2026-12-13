<?php
$ashwaThemeSlug = 'vega';
if (function_exists('ashwa_active_theme')) {
    $ashwaTry = ashwa_active_theme();
    if (function_exists('ashwa_theme_slug_ok') && ashwa_theme_slug_ok($ashwaTry)) {
        $ashwaThemeSlug = $ashwaTry;
    }
}
$header = ASHWA_ROOT . '/themes/' . $ashwaThemeSlug . '/header.php';
$footer = ASHWA_ROOT . '/themes/' . $ashwaThemeSlug . '/footer.php';
if ($ashwaThemeSlug !== 'vega' && (!is_file($header) || !is_file($footer))) {
    $header = ASHWA_ROOT . '/themes/vega/header.php';
    $footer = ASHWA_ROOT . '/themes/vega/footer.php';
}
if (!is_file($header) || !is_file($footer)) {
    http_response_code(500);
    echo 'Storefront theme layout is missing.';
    return;
}
if (function_exists('ashwa_do_action')) {
    ashwa_do_action('ashwa_storefront_render');
}
require $header;
if (function_exists('ashwa_do_action')) {
    ashwa_do_action('ashwa_before_content');
}
echo '  <main>' . $content . "</main>\n";
if (function_exists('ashwa_do_action')) {
    ashwa_do_action('ashwa_after_content');
}
require $footer;