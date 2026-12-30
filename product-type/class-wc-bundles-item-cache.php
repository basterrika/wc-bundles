<?php

defined('ABSPATH') || exit;

/**
 * Loads the items of all bundles in a list together, instead of querying them again for each bundle.
 */
final class WC_Bundles_Item_Cache {

    /** @var array<int, true> Posts loaded since the last prime, by ID. */
    private static array $post_ids = [];

    /**
     * Keep every ID. WordPress may load meta before product types, so bundles can't be told apart yet.
     */
    public static function remember_posts(mixed $check, array $post_ids): mixed {
        self::$post_ids += array_fill_keys($post_ids, true);

        return $check;
    }

    /**
     * @param list<int> $item_ids Items of the bundle being shown.
     */
    public static function prime(array $item_ids): void {
        $post_ids = array_keys(self::$post_ids);
        self::$post_ids = [];
        $listed_ids = [];

        foreach ($post_ids as $post_id) {
            $types = get_object_term_cache($post_id, 'product_type');

            if (!is_array($types) || !in_array('bundle', array_column($types, 'slug'), true)) {
                continue;
            }

            foreach (['_wc_bundles_item_ids', '_wc_bundles_free_item_ids'] as $key) {
                $saved_ids = get_post_meta($post_id, $key, true);

                if (is_array($saved_ids)) {
                    $listed_ids = array_merge($listed_ids, wp_parse_id_list($saved_ids));
                }
            }
        }

        // Limit only the other bundles' items. Any left out still load with their own bundle.
        $listed_ids = array_slice(array_unique($listed_ids), 0, 200);
        _prime_post_caches(array_unique(array_merge($item_ids, $listed_ids)));
    }
}
