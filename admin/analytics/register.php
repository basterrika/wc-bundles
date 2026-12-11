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
        ['wp-hooks', 'wp-element', 'wp-i18n', 'wp-components', 'wc-components', 'wc-date', 'wc-navigation'],
        WC_BUNDLES_VERSION,
        true
    );
    wp_localize_script('wc-bundles-analytics', 'wcBundlesAnalytics', ['nonce' => wp_create_nonce('wc_bundles_analytics')]);
    wp_set_script_translations('wc-bundles-analytics', 'wc-bundles');
}

add_action('wp_ajax_wc_bundles_analytics', 'wc_bundles_ajax_analytics_report');
function wc_bundles_ajax_analytics_report(): void {
    global $wpdb;

    check_ajax_referer('wc_bundles_analytics', 'nonce');

    if (!current_user_can('view_woocommerce_reports')) {
        wp_send_json_error(__('You are not allowed to view reports.', 'wc-bundles'), 403);
    }

    $range = [];

    foreach (['after', 'before'] as $key) {
        $date = DateTime::createFromFormat('!Y-m-d\\TH:i:s', sanitize_text_field(wp_unslash($_GET[$key] ?? '')), wp_timezone());

        if (!$date) {
            wp_send_json_error(__('Invalid date range.', 'wc-bundles'), 400);
        }

        $range[] = $date->format('Y-m-d H:i:s');
    }

    $date_column = get_option('woocommerce_date_type', 'date_paid');
    $date_column = in_array($date_column, ['date_created', 'date_paid', 'date_completed'], true) ? $date_column : 'date_paid';

    $excluded = (array)apply_filters('woocommerce_analytics_excluded_order_statuses', (array)get_option('woocommerce_excluded_report_order_statuses', apply_filters('woocommerce_analytics_settings_default_excluded_order_statuses', ['pending', 'failed', 'cancelled'])));
    $excluded = array_map(static fn($status) => mb_substr('wc-' . trim($status), 0, 20), array_merge(['auto-draft', 'trash'], $excluded));

    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT bundle_id, SUM(sets) AS sets
        FROM (
            SELECT order_id, bundle_id, MIN(quantity) AS sets
            FROM (
                SELECT lookup.order_id, CAST(meta.meta_value AS UNSIGNED) AS bundle_id, SUM(lookup.product_qty) AS quantity
                FROM {$wpdb->prefix}wc_order_product_lookup lookup
                JOIN {$wpdb->prefix}woocommerce_order_itemmeta meta ON meta.order_item_id = lookup.order_item_id AND meta.meta_key = '_wc_bundles_paid'
                JOIN {$wpdb->prefix}wc_order_stats stats ON stats.order_id = lookup.order_id
                WHERE stats.parent_id = 0
                AND stats.`$date_column` BETWEEN %s AND %s
                AND stats.status NOT IN (" . implode(',', array_fill(0, count($excluded), '%s')) . ")
                GROUP BY lookup.order_id, bundle_id, lookup.product_id
            ) products
            GROUP BY order_id, bundle_id
        ) bundle_orders
        GROUP BY bundle_id
        ORDER BY sets DESC",
        ...$range,
        ...$excluded
    ), ARRAY_A);

    if ($wpdb->last_error) {
        wp_send_json_error(__('The report could not be loaded.', 'wc-bundles'), 500);
    }

    _prime_post_caches(wp_list_pluck($rows, 'bundle_id'), false);

    wp_send_json_success(array_map(static fn($row) => [
        'id' => (int)$row['bundle_id'],
        'title' => get_the_title((int)$row['bundle_id']) ?: sprintf(__('#%d (deleted)', 'wc-bundles'), $row['bundle_id']),
        'sets' => (int)$row['sets'],
    ], $rows));
}
