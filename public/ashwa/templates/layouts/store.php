<?php
// Header and footer come as a pair from the first theme in the chain that has both (active → parent → default).
$header = $footer = '';
$ashwaChain = ashwa_theme_chain();
if (!in_array(ASHWA_DEFAULT_THEME, $ashwaChain, true)) {
    $ashwaChain[] = ASHWA_DEFAULT_THEME;
}
foreach ($ashwaChain as $ashwaThemeSlug) {
    $dir = ashwa_theme_dir($ashwaThemeSlug);
    if (is_file($dir . '/header.php') && is_file($dir . '/footer.php')) {
        $header = $dir . '/header.php';
        $footer = $dir . '/footer.php';
        break;
    }
}
if ($header === '' || $footer === '') {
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