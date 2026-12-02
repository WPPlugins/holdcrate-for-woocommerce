<?php
defined( 'ABSPATH' ) || exit;

/**
 * Central data access layer for Holdcrate.
 *
 * All modules (Inventory, Pricing, REST API, Payment) consume data through this class.
 * Schema is versioned so future features (Deposit, REST API) can extend it without
 * breaking existing consumers.
 *
 * Schema version: 1.0
 */
class Wpcpe_Data {

	/**
	 * Get structured pre-order data for a product.
	 *
	 * @param int $product_id Product post ID.
	 * @return array
	 */
	public static function get_product_data( $product_id ) {
		$product_id = absint( $product_id );

		return [
			'product_id'        => $product_id,
			'enabled'           => get_post_meta( $product_id, '_wpcpe_enabled', true ) ?: 'no',
			'released'          => get_post_meta( $product_id, '_wpcpe_released', true ) === 'yes',
			'availability_date' => get_post_meta( $product_id, '_wpcpe_availability_date', true ) ?: '',
			'button_text'       => get_post_meta( $product_id, '_wpcpe_button_text', true ) ?: '',
			'message'           => get_post_meta( $product_id, '_wpcpe_message', true ) ?: '',
			'pricing'           => self::get_pricing_data( $product_id ),
			'inventory'         => self::get_inventory_data( $product_id ),
			// Future: 'payment' => self::get_payment_data( $product_id ),
		];
	}

	/**
	 * Get structured pre-order data for a specific variation.
	 *
	 * @param int $variation_id Variation post ID.
	 * @param int $parent_id    Parent product ID (for inheritance).
	 * @return array Same schema as get_product_data() but variation-scoped.
	 */
	public static function get_variation_data( $variation_id, $parent_id = 0 ) {
		$variation_id = absint( $variation_id );

		if ( ! $parent_id ) {
			$variation = get_post( $variation_id );
			$parent_id = $variation ? $variation->post_parent : 0;
		}

		return [
			'variation_id'      => $variation_id,
			'parent_id'         => $parent_id,
			'enabled'           => get_post_meta( $variation_id, '_wpcpe_var_enabled', true ) ?: 'no',
			'released'          => get_post_meta( $variation_id, '_wpcpe_var_released', true ) === 'yes',
			'availability_date' => get_post_meta( $variation_id, '_wpcpe_var_availability_date', true ) ?: '',
			'pricing'           => self::get_pricing_data( $variation_id, true ),
			'inventory'         => self::get_inventory_data( $variation_id, true ),
			// Future: 'payment' => self::get_payment_data( $variation_id, true ),
		];
	}

	/**
	 * Get pricing adjustment data for a product or variation.
	 *
	 * @param int  $id           Product or variation ID.
	 * @param bool $is_variation Whether this is a variation.
	 * @return array {
	 *   @type string $mode  'none'|'percent_discount'|'fixed_discount'|'percent_increase'|'fixed_increase'
	 *   @type float  $value Numeric adjustment value.
	 * }
	 */
	public static function get_pricing_data( $id, $is_variation = false ) {
		$prefix = $is_variation ? '_wpcpe_var_' : '_wpcpe_';

		return [
			'mode'  => get_post_meta( $id, $prefix . 'price_mode', true ) ?: 'none',
			'value' => (float) ( get_post_meta( $id, $prefix . 'price_value', true ) ?: 0 ),
		];
	}

	/**
	 * Get inventory limit data for a product or variation.
	 *
	 * @param int  $id           Product or variation ID.
	 * @param bool $is_variation Whether this is a variation.
	 * @return array {
	 *   @type int $limit     Maximum pre-orders allowed. 0 = unlimited.
	 *   @type int $sold      Number of pre-orders currently placed.
	 *   @type int $remaining Remaining slots. -1 when unlimited.
	 * }
	 */
	public static function get_inventory_data( $id, $is_variation = false ) {
		$prefix = $is_variation ? '_wpcpe_var_' : '_wpcpe_';
		$limit  = absint( get_post_meta( $id, $prefix . 'max_quantity', true ) );
		$sold   = $limit > 0 ? self::get_pre_order_count( $id, $is_variation ) : 0;

		return [
			'limit'     => $limit,
			'sold'      => $sold,
			'remaining' => $limit > 0 ? max( 0, $limit - $sold ) : - 1,
		];
	}

	/**
	 * Count the number of pre-orders placed for a product or variation.
	 *
	 * Counts order items flagged with _wpcpe_is_preorder=yes from all active
	 * order statuses (pending, processing, on-hold, pre-ordered, completed, etc.).
	 * Excludes only cancelled, refunded, failed, and trashed orders.
	 * This ensures that released/completed pre-orders still consume slots.
	 *
	 * Results are object-cached (5-minute TTL) to prevent N+1 queries.
	 *
	 * @param int  $id           Product or variation ID.
	 * @param bool $is_variation Whether this is a variation.
	 * @return int
	 */
	public static function get_pre_order_count( $id, $is_variation = false ) {
		$cache_key   = 'wpcpe_count_' . absint( $id );
		$cache_group = 'wpcpe';
		$cached      = wp_cache_get( $cache_key, $cache_group );

		if ( false !== $cached ) {
			return (int) $cached;
		}

		global $wpdb;

		if ( $is_variation ) {
			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(qty.meta_value), 0)
					FROM {$wpdb->prefix}woocommerce_order_items AS woi
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS qty
					    ON qty.order_item_id = woi.order_item_id AND qty.meta_key = '_qty'
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS vid
					    ON vid.order_item_id = woi.order_item_id AND vid.meta_key = '_variation_id'
					    AND vid.meta_value = %d
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS is_po
					    ON is_po.order_item_id = woi.order_item_id AND is_po.meta_key = '_wpcpe_is_preorder'
					    AND is_po.meta_value = 'yes'
					INNER JOIN {$wpdb->prefix}posts AS p
					    ON p.ID = woi.order_id AND p.post_status NOT IN (%s, %s, %s, %s)
					WHERE woi.order_item_type = 'line_item'",
					absint( $id ),
					'wc-cancelled',
					'wc-refunded',
					'wc-failed',
					'trash'
				)
			);
		} else {
			$count = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(SUM(qty.meta_value), 0)
					FROM {$wpdb->prefix}woocommerce_order_items AS woi
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS qty
					    ON qty.order_item_id = woi.order_item_id AND qty.meta_key = '_qty'
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS pid
					    ON pid.order_item_id = woi.order_item_id AND pid.meta_key = '_product_id'
					    AND pid.meta_value = %d
					INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS is_po
					    ON is_po.order_item_id = woi.order_item_id AND is_po.meta_key = '_wpcpe_is_preorder'
					    AND is_po.meta_value = 'yes'
					INNER JOIN {$wpdb->prefix}posts AS p
					    ON p.ID = woi.order_id AND p.post_status NOT IN (%s, %s, %s, %s)
					WHERE woi.order_item_type = 'line_item'",
					absint( $id ),
					'wc-cancelled',
					'wc-refunded',
					'wc-failed',
					'trash'
				)
			);
		}

		wp_cache_set( $cache_key, $count, $cache_group, 5 * MINUTE_IN_SECONDS );

		return $count;
	}

	/**
	 * Invalidate the pre-order count cache for a product or variation.
	 * Call this whenever a pre-order is placed or cancelled.
	 *
	 * @param int $id Product or variation ID.
	 */
	public static function invalidate_count_cache( $id ) {
		wp_cache_delete( 'wpcpe_count_' . absint( $id ), 'wpcpe' );
	}
}
