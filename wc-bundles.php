<?php
/**
 * Plugin Name: Bundles for WooCommerce
 * Description: Create and manage product bundles for WooCommerce.
 * Version: 1.3.0
 * Author: Mikel
 * Author URI: https://basterrika.com
 * Update URI: https://github.com/basterrika/wc-bundles
 * Text Domain: wc-bundles
 * Requires PHP: 8.4
 * Requires at least: 6.5
 * Domain Path: /translations
 * Requires Plugins: woocommerce
 * WC requires at least: 9.3
 * WC tested up to: 11.3
 */

defined('ABSPATH') || exit;

const WC_BUNDLES_VERSION = '1.3.0';

define('WC_BUNDLES_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WC_BUNDLES_PLUGIN_URL', plugin_dir_url(__FILE__));

add_action('plugins_loaded', static function() {
    if (!class_exists('WooCommerce')) {
        return;
    }

    add_action('before_woocommerce_init', static function() {
        Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__);
    });

    require_once WC_BUNDLES_PLUGIN_PATH . 'product-type/register.php';
    require_once WC_BUNDLES_PLUGIN_PATH . 'cart/init.php';
    require_once WC_BUNDLES_PLUGIN_PATH . 'admin/analytics/rest.php';

    if (!is_admin()) {
        require_once WC_BUNDLES_PLUGIN_PATH . 'frontend/init.php';
    }
    else {
        require_once WC_BUNDLES_PLUGIN_PATH . 'admin/init.php';
    }
}, 20);
