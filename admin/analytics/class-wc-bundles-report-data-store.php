<?php

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Admin\API\Reports\DataStore;

/**
 * Counts the complete sets of each bundle sold. WooCommerce handles caching, time zones and excluded order statuses.
 */
class WC_Bundles_Report_Data_Store extends DataStore {
    protected static $table_name = 'wc_order_product_lookup';
    protected $cache_key = 'bundles';
    protected $context = 'bundles';

    public function __construct() {
        $date_column = get_option('woocommerce_date_type');
        $this->date_column_name = in_array($date_column, ['date_created', 'date_paid', 'date_completed'], true) ? $date_column : 'date_paid';

        parent::__construct();
    }

    /**
     * Add the titles after the cache, so a renamed bundle shows its new one straight away.
     */
    public function get_data($query_args): stdClass|WP_Error {
        global $wpdb;

        $report = parent::get_data($query_args);

        if (is_wp_error($report) || !$report->data) {
            return $report;
        }

        // One query even when bundles were deleted, which the post cache would look up one by one
        // phpcs:ignore WordPress.DB.PreparedSQL -- The IDs are integers.
        $posts = $wpdb->get_results("SELECT ID, post_title FROM $wpdb->posts WHERE ID IN (" . implode(',', array_column($report->data, 'id')) . ')', OBJECT_K);

        if ($wpdb->last_error) {
            return $this->get_query_error();
        }

        foreach ($report->data as &$bundle) {
            $bundle['title'] = $posts[$bundle['id']]->post_title ?? '';
        }

        return $report;
    }

    /**
     * @param array $query_args Report arguments, with dates already converted to the store's time zone.
     */
    public function get_noncached_data($query_args): stdClass|WP_Error {
        global $wpdb;

        $lookup = self::get_db_table_name();
        $stats = $wpdb->prefix . 'wc_order_stats';
        $statuses = $this->get_status_subquery($query_args);

        $this->clear_all_clauses();
        $this->add_time_period_sql_params($query_args, $stats);
        $this->add_sql_clause('select', "$lookup.order_id, CAST(meta.meta_value AS UNSIGNED) AS bundle_id, SUM($lookup.product_qty) AS quantity");
        $this->add_sql_clause('from', $lookup);
        $this->add_sql_clause('join', "JOIN {$wpdb->prefix}woocommerce_order_itemmeta meta ON meta.order_item_id = $lookup.order_item_id AND meta.meta_key = '_wc_bundles_paid'");
        $this->add_sql_clause('join', "JOIN $stats ON $stats.order_id = $lookup.order_id");
        $this->add_sql_clause('where', "AND $stats.parent_id = 0");
        $this->add_sql_clause('where', $statuses ? "AND ($statuses)" : '');
        $this->add_sql_clause('group_by', "$lookup.order_id, bundle_id, $lookup.product_id");

        // phpcs:ignore WordPress.DB.PreparedSQL -- WooCommerce builds the inner query from validated dates and escaped statuses.
        $rows = $wpdb->get_results(
            "SELECT bundle_id AS id, SUM(sets) AS sets
            FROM (
                SELECT bundle_id, MIN(quantity) AS sets
                FROM ({$this->get_query_statement()}) products
                GROUP BY order_id, bundle_id
            ) bundle_orders
            GROUP BY bundle_id"
        );

        if ($wpdb->last_error) {
            return $this->get_query_error();
        }

        return (object)[
            'data' => array_map(static fn($row) => ['id' => (int)$row->id, 'sets' => (int)$row->sets], $rows),
            'total' => count($rows),
            'pages' => 1,
            'page_no' => 1,
        ];
    }

    /**
     * WooCommerce would keep a failed query's error for a week.
     */
    protected function set_cached_data($cache_key, $value): bool {
        return !is_wp_error($value) && parent::set_cached_data($cache_key, $value);
    }

    private function get_query_error(): WP_Error {
        return new WP_Error('wc_bundles_report_failed', __('The report could not be loaded.', 'wc-bundles'), ['status' => 500]);
    }
}
