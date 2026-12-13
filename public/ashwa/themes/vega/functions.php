<?php
declare(strict_types=1);

/**
 * Roar setup. Styles print from ashwa_enqueue_scripts so the header stays free of hardcoded sheet URLs.
 * Storefront queries for the header chrome go through the ashwa_storefront_chrome filter.
 */

ashwa_add_action('ashwa_enqueue_scripts', 'vega_print_styles');
ashwa_add_action('ashwa_after_setup_theme', 'vega_after_setup');
ashwa_add_filter('ashwa_sidebars', 'vega_sidebars');

function vega_print_styles(): void
{
    echo '<link rel="stylesheet" href="' . e(ashwa_asset('css/vishnuit-tw.css')) . "\">\n";
    echo '  <link rel="stylesheet" href="' . e(ashwa_asset('css/ashwa-extras.css')) . "\">\n";
}

/** @param array<string,array<string,string>> $sidebars */
function vega_sidebars(array $sidebars): array
{
    $sidebars['shop'] = ['id' => 'shop', 'name' => 'Shop', 'description' => 'Shown beside the shop listing when a template asks for it.'];
    $sidebars['footer'] = ['id' => 'footer', 'name' => 'Footer', 'description' => 'Footer columns are still edited in Appearance → Footer.'];
    return $sidebars;
}

function vega_after_setup(): void
{
    ashwa_do_action('ashwa_register_nav_menus', [
        'primary' => 'Primary',
        'mobile' => 'Mobile',
        'footer' => 'Footer',
    ]);
    // Demo is manual. Do not auto-seed. Do not mark upgrades as "pending"
    // (that would swap a live coded home for the welcome screen).
    if (ashwa_option('vega_demo_imported', null) === null) {
        try {
            $n = (int)(ashwa_fetch('SELECT COUNT(*) n FROM `' . ashwa_table('products') . '`')['n'] ?? 0);
        } catch (Throwable) {
            $n = 0;
        }
        if ($n > 0) {
            ashwa_option_set('vega_demo_imported', 'existing');
            if ((string)ashwa_option('ashwa_storefront_mode', '') === '') {
                ashwa_option_set('ashwa_storefront_mode', 'coded');
            }
        } elseif ((string)ashwa_option('ashwa_storefront_mode', '') === 'welcome') {
            ashwa_option_set('vega_demo_imported', 'pending');
        } else {
            // Leave null on ambiguous boots; serve_front defaults to coded.
            ashwa_option_set('vega_demo_imported', 'none');
        }
    }
}
