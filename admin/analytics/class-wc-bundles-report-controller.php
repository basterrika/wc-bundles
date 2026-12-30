<?php

defined('ABSPATH') || exit;

use Automattic\WooCommerce\Admin\API\Reports\GenericController;

/**
 * Serves the Bundles report at wc-analytics/reports/bundles.
 * WooCommerce handles routes, permissions and dates.
 */
class WC_Bundles_Report_Controller extends GenericController {
    protected $rest_base = 'reports/bundles';

    public function get_item_schema(): array {
        return $this->add_additional_fields_schema([
            '$schema' => 'http://json-schema.org/draft-04/schema#',
            'title' => 'report_bundles',
            'type' => 'object',
            'properties' => [
                'id' => [
                    'description' => __('Bundle ID.', 'wc-bundles'),
                    'type' => 'integer',
                    'context' => ['view', 'edit'],
                    'readonly' => true,
                ],
                'title' => [
                    'description' => __('Bundle title, empty when the bundle was deleted.', 'wc-bundles'),
                    'type' => 'string',
                    'context' => ['view', 'edit'],
                    'readonly' => true,
                ],
                'sets' => [
                    'description' => __('Number of complete sets sold.', 'wc-bundles'),
                    'type' => 'integer',
                    'context' => ['view', 'edit'],
                    'readonly' => true,
                ],
            ],
        ]);
    }

    public function get_collection_params(): array {
        $params = parent::get_collection_params();
        // Every bundle is returned at once, so the page can sort them and add up the total without more requests
        unset($params['page'], $params['per_page'], $params['order'], $params['orderby']);

        return $params;
    }
}
