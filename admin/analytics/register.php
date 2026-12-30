<?php

defined('ABSPATH') || exit;

add_filter('woocommerce_analytics_report_menu_items', 'wc_bundles_add_analytics_menu_item');
function wc_bundles_add_analytics_menu_item(array $items): array {
    array_splice($items, -1, 0, [
        [
            'id' => 'wc-bundles-analytics',
            'title' => __('Bundles', 'wc-bundles'),
            'parent' => 'woocommerce-analytics',
            'path' => '/analytics/bundles',
        ]
    ]);

    return $items;
}

add_action('admin_enqueue_scripts', 'wc_bundles_enqueue_analytics_script');
function wc_bundles_enqueue_analytics_script(): void {
    if (!Automattic\WooCommerce\Admin\PageController::is_admin_page()) {
        return;
    }

    wp_enqueue_script(
        'wc-bundles-analytics',
        WC_BUNDLES_PLUGIN_URL . 'admin/analytics/script.js',
        ['wp-data', 'wp-element', 'wp-hooks', 'wp-html-entities', 'wp-i18n', 'wc-components', 'wc-date', 'wc-navigation', 'wc-number', 'wc-store-data'],
        WC_BUNDLES_VERSION,
        true
    );
    wp_set_script_translations('wc-bundles-analytics', 'wc-bundles');
}
