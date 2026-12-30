# Bundles for WooCommerce

Adds a **Bundle** product type to WooCommerce. A bundle groups simple and variable products on one product page so
shoppers can pick their options and add the whole set to the cart in one click. You can also include free products
that stay free for as long as the paid ones are in the cart.

## Installation

1. Copy the `wc-bundles` folder into `wp-content/plugins/`.
2. Activate **Bundles for WooCommerce** under **Plugins**.

## Creating a bundle

1. Add a new product and choose **Bundle** as the product type.
2. Open the **Bundle items** tab and pick the products to include.
   - **Products** are paid. One of each is added to the cart at its own price.
   - **Free products** are added at no cost, one per complete set of paid products.
   - Drag products to change the order they're shown in.
3. Publish the product.

The bundle's price is the sum of its paid products. Variable products show a price range until the shopper picks
their options.

If the bundle has no featured image, the product image box offers **Generate from bundle products**, which builds
one from the images of the products in it. This needs the PHP GD extension.

## How it works for shoppers

- The theme's product page stays as it is. The bundle only replaces the add-to-cart area.
- Each product added from a bundle becomes its own cart line, so stock, taxes and shipping work as usual.
- Free products follow the paid ones. If the shopper removes a paid product or lowers its quantity, the free
  products are reduced or removed to match. Undoing the removal brings them back.
- Free lines show their usual price crossed out, and their quantity can't be changed by hand.
- Orders, emails and the customer's account show which lines were "Part of" or "Free with" which bundle.

## Reports

**Analytics → Bundles** lists how many complete sets of each bundle were sold in the selected date range. It
follows the same date type and excluded order statuses as the rest of WooCommerce Analytics. You can compare it with an
earlier period, sort it, and narrow it down to one or more bundles.
