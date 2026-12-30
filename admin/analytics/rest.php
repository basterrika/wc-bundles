<?php

defined('ABSPATH') || exit;

// Loaded on every request because REST requests are not admin requests
add_filter('woocommerce_admin_rest_controllers', 'wc_bundles_register_report_controller');
function wc_bundles_register_report_controller(array $controllers): array {
    require_once WC_BUNDLES_PLUGIN_PATH . 'admin/analytics/class-wc-bundles-report-data-store.php';
    require_once WC_BUNDLES_PLUGIN_PATH . 'admin/analytics/class-wc-bundles-report-controller.php';

    add_filter('woocommerce_data_stores', static function(array $stores): array {
        $stores['reports/bundles'] = WC_Bundles_Report_Data_Store::class;

        return $stores;
    });

    $controllers[] = WC_Bundles_Report_Controller::class;

    return $controllers;
}
