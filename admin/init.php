<?php

defined('ABSPATH') || exit;

require_once WC_BUNDLES_PLUGIN_PATH . 'admin/product-image/register.php';
require_once WC_BUNDLES_PLUGIN_PATH . 'admin/attribute-color/register.php';
require_once WC_BUNDLES_PLUGIN_PATH . 'admin/analytics/register.php';

add_action('current_screen', 'wc_bundles_init_product_editor');
function wc_bundles_init_product_editor(WP_Screen $screen): void {
    if ($screen->base !== 'post' || $screen->post_type !== 'product') {
        return;
    }

    require_once WC_BUNDLES_PLUGIN_PATH . 'admin/product-data/register.php';
    add_action('admin_enqueue_scripts', 'wc_bundles_enqueue_product_image_script');
}
