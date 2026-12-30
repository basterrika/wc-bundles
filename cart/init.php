<?php

defined('ABSPATH') || exit;

add_action('woocommerce_add_to_cart_handler_bundle', 'wc_bundles_handle_purchase');
function wc_bundles_handle_purchase(string|false $url): void {
    require_once WC_BUNDLES_PLUGIN_PATH . 'cart/add-to-cart.php';
    wc_bundles_submit_purchase($url);
}

// New lines and lines restored from the session both get the zero price; product objects are rebuilt on every request
add_filter('woocommerce_add_cart_item', 'wc_bundles_price_free_item');
add_filter('woocommerce_get_cart_item_from_session', 'wc_bundles_price_free_item');
function wc_bundles_price_free_item(array $item): array {
    if (isset($item['wc_bundles_free'])) {
        $item['wc_bundles_price'] = $item['data']->get_price();
        $item['data']->set_price(0);
    }

    return $item;
}

/**
 * Show a free line's usual price crossed out before its zero price, in the cart, mini-cart and checkout.
 */
add_filter('woocommerce_cart_item_price', 'wc_bundles_free_item_price_html', 10, 2);
add_filter('woocommerce_cart_item_subtotal', 'wc_bundles_free_item_price_html', 10, 2);
function wc_bundles_free_item_price_html(string $html, array $item): string {
    if (!isset($item['wc_bundles_free']) || !is_numeric($item['wc_bundles_price'] ?? null)) {
        return $html;
    }

    $args = [
        'qty' => current_filter() === 'woocommerce_cart_item_subtotal' ? $item['quantity'] : 1,
        'price' => (float)$item['wc_bundles_price'],
    ];
    $price = WC()->cart->display_prices_including_tax() ? wc_get_price_including_tax($item['data'], $args) : wc_get_price_excluding_tax($item['data'], $args);

    return '<span class="wc-bundles-free-price">' . wc_format_sale_price($price, $html) . '</span>';
}

/**
 * Free quantities follow the paid sets (see wc_bundles_sync_free_items), so the cart shows them as text instead of an input.
 * Runs late to replace any stepper a theme wraps around the input.
 */
add_filter('woocommerce_cart_item_quantity', 'wc_bundles_free_item_quantity_html', 20, 3);
function wc_bundles_free_item_quantity_html(string $html, string $key, array $item): string {
    if (!isset($item['wc_bundles_free'])) {
        return $html;
    }

    return sprintf('<span class="wc-bundles-free-quantity">%s: %d</span>', esc_html__('Qty', 'wc-bundles'), $item['quantity']);
}

/**
 * Keep free items only while the paid products added with their bundle are in the cart, one free unit per complete set.
 * Quantities follow the sets both ways; a free product the shopper removed has no line and stays out.
 * Only lines tagged by the bundle's own add-to-cart count; the same product added elsewhere does not.
 */
add_action('woocommerce_before_calculate_totals', 'wc_bundles_sync_free_items');
function wc_bundles_sync_free_items(WC_Cart $cart): void {
    static $syncing = false;

    if ($syncing) {
        return;
    }

    $syncing = true;

    try {
        $free = [];

        foreach ($cart->get_cart() as $key => $item) {
            if (isset($item['wc_bundles_free'])) {
                $free[$item['wc_bundles_free']][$key] = $item;
            }
        }

        foreach ($free as $bundle_id => $lines) {
            $sets = wc_bundles_count_sets($cart, (int)$bundle_id);
            $free_ids = $sets ? wc_bundles_get_free_ids(wc_get_product($bundle_id)) : [];
            $remaining = [];
            $first = [];

            foreach ($lines as $key => $item) {
                $product_id = $item['product_id'];
                $first[$product_id] ??= $key;
                $remaining[$product_id] ??= in_array($product_id, $free_ids, true) ? $sets : 0;
                $allowed = min($item['quantity'], $remaining[$product_id]);
                $remaining[$product_id] -= $allowed;

                if ($item['quantity'] <= $allowed) {
                    continue;
                }

                $cart->set_quantity($key, $allowed, false);

                if (!$allowed) {
                    /* translators: %s: Product name. */
                    wc_add_notice(sprintf(__('%s was removed because its bundle is no longer complete.', 'wc-bundles'), $item['data']->get_name()), 'notice');
                }
            }

            foreach ($first as $product_id => $key) {
                $item = $cart->get_cart_item($key);

                if (!$item || $remaining[$product_id] <= 0) {
                    continue;
                }

                $add = $item['data']->is_sold_individually() ? 0 : wc_bundles_limit_to_stock($cart, $item['data'], $remaining[$product_id]);

                if ($add) {
                    $cart->set_quantity($key, $item['quantity'] + $add, false);
                }

                if ($add >= $remaining[$product_id]) {
                    continue;
                }

                /* translators: 1: Quantity available for free, 2: Product name. */
                $message = sprintf(__('Only %1$d × %2$s can be included free with your bundles.', 'wc-bundles'), $item['quantity'] + $add, $item['data']->get_name());

                if (!wc_has_notice($message, 'notice')) {
                    wc_add_notice($message, 'notice');
                }
            }
        }
    }
    finally {
        $syncing = false;
    }
}

/**
 * Limit a quantity to add to the stock left. Other lines can share this stock, and WooCommerce checks the total at checkout.
 */
function wc_bundles_limit_to_stock(WC_Cart $cart, WC_Product $product, int $quantity): int {
    if (!$product->is_in_stock()) {
        return 0;
    }

    $in_cart = $cart->get_cart_item_quantities()[$product->get_stock_managed_by_id()] ?? 0;

    return $product->has_enough_stock($in_cart + $quantity) ? $quantity : max(0, (int)$product->get_stock_quantity() - $in_cart);
}

/**
 * Count the complete sets of a bundle's paid products among the lines added with it.
 * A bundle the shopper could not buy now grants nothing, so "Order again" cannot bring back its free items.
 */
function wc_bundles_count_sets(WC_Cart $cart, int $bundle_id): int {
    $bundle = wc_get_product($bundle_id);
    $available = $bundle && wc_bundles_is_available($bundle) && $bundle->is_in_stock();
    $paid_ids = $available ? wc_bundles_get_item_ids($bundle) : [];

    if (!$paid_ids) {
        return 0;
    }

    $quantities = array_fill_keys($paid_ids, 0);

    foreach ($cart->get_cart() as $item) {
        if ((int)($item['wc_bundles_paid'] ?? 0) === $bundle_id && isset($quantities[$item['product_id']])) {
            $quantities[$item['product_id']] += $item['quantity'];
        }
    }

    return min($quantities);
}

// Restored lines get a fresh product object, so free ones need their zero price again
add_action('woocommerce_restore_cart_item', 'wc_bundles_price_restored_item', 10, 2);
function wc_bundles_price_restored_item(string $key, WC_Cart $cart): void {
    // WooCommerce restores the line even when its product was deleted meanwhile
    if ($cart->cart_contents[$key]['data'] instanceof WC_Product) {
        $cart->cart_contents[$key] = wc_bundles_price_free_item($cart->cart_contents[$key]);
    }
}

/**
 * Remember the bundle's free lines as they were before a removal, so Undo can bring back the same options and quantities.
 */
add_action('woocommerce_remove_cart_item', 'wc_bundles_remember_free_items', 10, 2);
function wc_bundles_remember_free_items(string $key, WC_Cart $cart): void {
    $removed = $cart->cart_contents[$key];
    $bundle_id = (int)($removed['wc_bundles_paid'] ?? $removed['wc_bundles_free'] ?? 0);

    if (!$bundle_id || doing_action('woocommerce_before_calculate_totals')) {
        return;
    }

    $free = array_filter($cart->cart_contents, static fn(array $item) => (int)($item['wc_bundles_free'] ?? 0) === $bundle_id);
    $cart->removed_cart_contents[$key]['wc_bundles_free_before'] = array_map(static fn(array $item) => $item['quantity'], $free);
}

/**
 * Undoing a removal puts the bundle's free lines back as they were. The sync then drops any the paid lines no longer cover.
 */
add_action('woocommerce_restore_cart_item', 'wc_bundles_restore_free_items', 15, 2);
function wc_bundles_restore_free_items(string $key, WC_Cart $cart): void {
    $before = $cart->cart_contents[$key]['wc_bundles_free_before'] ?? [];
    unset($cart->cart_contents[$key]['wc_bundles_free_before']);

    if (!$before) {
        return;
    }

    $bundle_id = $cart->cart_contents[$key]['wc_bundles_paid'] ?? $cart->cart_contents[$key]['wc_bundles_free'];
    $later = false;

    foreach ($cart->removed_cart_contents as $removed_key => $item) {
        if ($removed_key === $key) {
            $later = true;
        }
        elseif ($later && isset($item['wc_bundles_free_before']) && ($item['wc_bundles_paid'] ?? $item['wc_bundles_free']) === $bundle_id) {
            $cart->removed_cart_contents[$removed_key]['wc_bundles_free_before'] = $before;
        }
    }

    $lines = array_intersect_key($cart->cart_contents + $cart->removed_cart_contents, $before);
    $cart->cart_contents = array_diff_key($cart->cart_contents, $before);

    foreach ($before as $free_key => $quantity) {
        $item = $lines[$free_key] ?? null;
        $product = $item && !isset($item['wc_bundles_free_before']) ? wc_get_product($item['variation_id'] ?: $item['product_id']) : false;
        $quantity = $product ? wc_bundles_limit_to_stock($cart, $product, $quantity) : 0;

        if ($quantity) {
            $cart->cart_contents[$free_key] = wc_bundles_price_free_item(['data' => $product, 'quantity' => $quantity] + $item);
            unset($cart->removed_cart_contents[$free_key]);
        }
    }
}

/**
 * Record the bundle on each order line. The readable "Free with" / "Part of" line is built from it on display.
 * The title is kept as it was at purchase, so renaming or deleting the bundle later leaves past orders alone.
 * Paid lines of a bundle with no complete set stay untagged. The shopper got no free items, so they were ordinary purchases.
 */
add_action('woocommerce_checkout_create_order_line_item', 'wc_bundles_add_order_item_meta', 10, 3);
function wc_bundles_add_order_item_meta(WC_Order_Item_Product $item, string $key, array $values): void {
    $tag = isset($values['wc_bundles_free']) ? 'wc_bundles_free' : 'wc_bundles_paid';

    if (!isset($values[$tag])) {
        return;
    }

    $bundle_id = (int)$values[$tag];

    if ($tag === 'wc_bundles_paid' && (!wc_bundles_count_sets(WC()->cart, $bundle_id) || !in_array($item->get_product_id(), wc_bundles_get_item_ids(wc_get_product($bundle_id)), true))) {
        return;
    }

    $item->add_meta_data('_' . $tag, $bundle_id, true);

    if (get_post_status($bundle_id) === 'publish') {
        $item->add_meta_data('_wc_bundles_title', get_post_field('post_title', $bundle_id), true);
    }
}

/**
 * Show why a line is free or grouped wherever order items are listed: admin, emails, thank-you page and account.
 */
add_filter('woocommerce_order_item_get_formatted_meta_data', 'wc_bundles_order_item_bundle_meta', 10, 2);
function wc_bundles_order_item_bundle_meta(array $meta, WC_Order_Item $item): array {
    $free = (int)$item->get_meta('_wc_bundles_free');
    $key = $free ? '_wc_bundles_free' : '_wc_bundles_paid';
    $bundle_id = $free ?: (int)$item->get_meta($key);

    if (!$bundle_id) {
        return $meta;
    }

    $row_id = key(wp_list_filter($meta, ['key' => $key])) ?? $key;
    $meta = array_diff_key($meta, wp_list_filter($meta, ['key' => '_wc_bundles_title']));
    $title = '';

    foreach ($item->get_meta_data() as $row) {
        if ($row->key === '_wc_bundles_title') {
            $title = (string)$row->get_data()['value'];
        }
    }

    if ($title === '') {
        // A bare bundle ID means nothing to staff
        unset($meta[$row_id]);
        return $meta;
    }

    $meta[$row_id] = (object)[
        'key' => $key,
        'value' => $bundle_id,
        'display_key' => $free ? __('Free with', 'wc-bundles') : __('Part of', 'wc-bundles'),
        'display_value' => esc_html($title),
    ];

    return $meta;
}

/**
 * "Order again" re-tags bundle lines; the reordered cart then loads like a session, so free lines are priced and
 * wc_bundles_sync_free_items drops any the bundle no longer grants.
 */
add_filter('woocommerce_order_again_cart_item_data', 'wc_bundles_order_again_item_data', 10, 2);
function wc_bundles_order_again_item_data(array $data, WC_Order_Item $item): array {
    foreach (['wc_bundles_paid', 'wc_bundles_free'] as $tag) {
        if ($bundle_id = (int)$item->get_meta('_' . $tag)) {
            $data[$tag] = $bundle_id;
        }
    }

    return $data;
}
