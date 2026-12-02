=== Holdcrate for WooCommerce ===
Contributors: wpclever
Tags: woocommerce, pre-order, pre-orders, preorder, release date
Requires at least: 5.9
Tested up to: 7.1
WC requires at least: 3.0
WC tested up to: 11.3
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Allow customers to pre-order upcoming products with release date management and automated notifications.

== Description ==

**Holdcrate for WooCommerce** lets customers place orders for products before they are released or back in stock. You can enable pre-orders for each product or variation, set an optional release date, adjust the price, limit the number of pre-orders, and send email notifications when an order is placed and when the product becomes available.

**Features:**

*   Enable pre-orders per product or per variation
*   Optional release date (leave it blank to show "TBD")
*   Countdown timer on the product page
*   Price adjustment for pre-orders (percentage or fixed, discount or increase)
*   Limit on the number of pre-orders per product or variation
*   Dedicated order status (`wc-pre-ordered`)
*   Email notifications through WooCommerce (Pre-Order Confirmed, Product Available)
*   Manual release button in the product editor
*   Hourly cron job that releases products when the release date is reached
*   Pre-Orders tab in the WooCommerce My Account page
*   Product list filter for active or released pre-orders
*   Compatible with High-Performance Order Storage (HPOS)

== Per-Product and Per-Variation Settings ==

*   **Simple and variable products:** Enable pre-orders for a simple product, or use per-variation mode to configure each variation separately.
*   **Variation settings:** Each variation can have its own button text, message, release date, price adjustment, and slot limit.
*   **Manual release:** Release a simple product or a single variation from the product editor.

== Release Date and Countdown Timer ==

*   **Timezone:** Release dates are stored in UTC and shown in the customer's browser timezone.
*   **Countdown timer:** When enabled in the settings, the product page shows the days, hours, minutes, and seconds remaining until the release date.
*   **No release date:** If the release date is empty, the date placeholder in the message is replaced with "TBD" and the countdown timer is hidden.
*   **Automatic release:** When the release date is reached, an hourly cron job releases the product and notifies the customers who pre-ordered it.

== Pre-Order Pricing ==

*   **Discount:** Reduce the price of pre-orders by a percentage or a fixed amount.
*   **Increase:** Raise the price of pre-orders by a percentage or a fixed amount.
*   **Price notice:** The adjustment is shown in the product notice. The CSS classes `--discount` and `--increase` can be used for custom styling.

== Pre-Order Limits ==

*   **Slot limit:** Set a maximum number of pre-orders. The product page shows how many slots are available.
*   **Low slot notice:** A notice such as "Only 5 pre-order slots remaining!" appears when the remaining slots are at or below 10, or 20% of the limit if that is higher.
*   **Limit reached:** When the limit is reached, the product page shows "Pre-orders are now full for this product." and further pre-orders are blocked.

== Installation ==

1. Upload the `holdcrate-for-woocommerce` folder to the `/wp-content/plugins/` directory, or install the plugin through the WordPress admin panel.
2. Activate the plugin through the **Plugins** menu.
3. Go to **Holdcrate** to configure the global settings.
4. Edit a product and configure the options in the **Pre-Order** panel.

== Changelog ==

= 1.0.1 =
* Fixed: Added the missing "Requires PHP: 7.4" header and a PHP version check before loading the plugin.
* Fixed: The My Account "Pre-Orders" endpoint is now registered correctly after activation (rewrite rules are flushed once).

= 1.0.0 =
* Initial release.
