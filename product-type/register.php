<?php

defined('ABSPATH') || exit;

require_once WC_BUNDLES_PLUGIN_PATH . 'product-type/functions.php';

add_filter('product_type_selector', static function($types) {
    $types['bundle'] = __('Bundle', 'wc-bundles');

    return $types;
});

add_filter('woocommerce_product_class', static function($classname, $product_type) {
    if ($product_type !== 'bundle') {
        return $classname;
    }

    require_once WC_BUNDLES_PLUGIN_PATH . 'product-type/class-wc-bundles-product.php';

    return WC_Bundles_Product::class;
}, 10, 2);

// A copy must not share the original's generated image, or regenerating either one deletes the other's picture
add_action('woocommerce_product_duplicate_before_save', static function(WC_Product $duplicate, WC_Product $product) {
    $generated_id = (int)$product->get_meta('_wc_bundles_generated_image_id');
    $duplicate->delete_meta_data('_wc_bundles_generated_image_id');

    if ($generated_id && (int)$product->get_image_id() === $generated_id) {
        $duplicate->set_image_id('');
    }
}, 10, 2);
