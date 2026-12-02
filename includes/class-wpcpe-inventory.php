<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles pre-order inventory limits.
 *
 * Meta keys:
 *   _wpcpe_max_quantity     — product-level limit (int, 0 = unlimited)
 *   _wpcpe_var_max_quantity — variation-level limit (int, 0 = unlimited)
 */
class Wpcpe_Inventory {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Validate quantity before adding to cart
		add_filter( 'woocommerce_add_to_cart_validation', [ __CLASS__, 'validate_quantity' ], 20, 5 );

		// Invalidate count cache when order status changes to/from pre-ordered
		add_action( 'woocommerce_order_status_changed', [ __CLASS__, 'maybe_invalidate_cache' ], 10, 3 );
	}

	/**
	 * Validate that the requested quantity does not exceed the remaining pre-order slots.
	 *
	 * @param bool   $passed      Current validation state.
	 * @param int    $product_id  Product ID.
	 * @param int    $quantity    Quantity being added.
	 * @param int    $variation_id Variation ID (0 for simple).
	 * @param array  $variations  Variation attributes.
	 * @return bool
	 */
	public static function validate_quantity( $passed, $product_id, $quantity, $variation_id = 0, $variations = [] ) {
		if ( ! $passed ) {
			return false;
		}

		$id           = $variation_id ?: $product_id;
		$is_variation = $variation_id > 0;

		// Only validate for active pre-orders
		if ( ! Wpcpe_Product::is_pre_order( $id ) ) {
			return true;
		}

		$data      = Wpcpe_Data::get_inventory_data( $id, $is_variation );
		$limit     = $data['limit'];

		if ( $limit <= 0 ) {
			return true; // Unlimited
		}

		$remaining = $data['remaining'];

		// Also account for quantity already in cart for this item
		$in_cart = self::get_quantity_in_cart( $product_id, $variation_id );

		if ( ( $quantity + $in_cart ) > $remaining ) {
			$message = $remaining <= 0
				? __( 'Sorry, pre-orders for this product are now full.', 'holdcrate-for-woocommerce' )
				: sprintf(
					/* translators: %d: number of remaining slots */
					_n(
						'Only %d pre-order slot remaining for this product.',
						'Only %d pre-order slots remaining for this product.',
						$remaining,
						'holdcrate-for-woocommerce'
					),
					$remaining
				);

			wc_add_notice( $message, 'error' );

			return false;
		}

		return true;
	}

	/**
	 * Return the remaining slots notice HTML for a product.
	 * Called by Wpcpe_Product::render_message() to embed inside .wpcpe-product-notice.
	 * Returns empty string when no notice should be shown.
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function get_notice_html( $product_id ) {
		if ( ! Wpcpe_Product::is_pre_order( $product_id ) ) {
			return '';
		}

		$product      = wc_get_product( $product_id );
		$is_variation = $product && $product->is_type( 'variation' );

		// For variable (parent) products, slots are shown per-variation
		if ( $product && $product->is_type( 'variable' ) ) {
			return '';
		}

		$data      = Wpcpe_Data::get_inventory_data( $product_id, $is_variation );
		$limit     = $data['limit'];
		$remaining = $data['remaining'];

		// No limit set = unlimited → no notice
		if ( $limit <= 0 ) {
			return '';
		}

		$threshold = max( 10, (int) ceil( $limit * 0.2 ) );

		if ( $remaining <= 0 ) {
			// Full
			return '<span class="wpcpe-slots-notice wpcpe-slots-notice--full">'
				. '<span class="wpcpe-notice-icon">🔴</span>'
				. esc_html__( 'Pre-orders are now full for this product.', 'holdcrate-for-woocommerce' )
				. '</span>';
		}

		if ( $remaining <= $threshold ) {
			// Running low — urgent warning
			return '<span class="wpcpe-slots-notice wpcpe-slots-notice--low">'
				. '<span class="wpcpe-notice-icon">⚡</span>'
				. sprintf(
					esc_html(
						/* translators: %d: remaining slot count */
						_n(
							'Only %d pre-order slot remaining!',
							'Only %d pre-order slots remaining!',
							$remaining,
							'holdcrate-for-woocommerce'
						)
					),
					$remaining
				)
				. '</span>';
		}

		// Slots available — show remaining/total info
		return '<span class="wpcpe-slots-notice wpcpe-slots-notice--available">'
			. '<span class="wpcpe-notice-icon">🎫</span>'
			. sprintf(
				/* translators: 1: remaining slots, 2: total limit */
				esc_html__( '%1$d of %2$d pre-order slots available.', 'holdcrate-for-woocommerce' ),
				$remaining,
				$limit
			)
			. '</span>';
	}

	/**
	 * Get the quantity of a product/variation already in the current cart.
	 *
	 * @param int $product_id   Product ID.
	 * @param int $variation_id Variation ID (0 for simple).
	 * @return int
	 */
	private static function get_quantity_in_cart( $product_id, $variation_id = 0 ) {
		$total = 0;

		if ( ! WC()->cart ) {
			return 0;
		}

		foreach ( WC()->cart->get_cart() as $item ) {
			if ( (int) $item['product_id'] === (int) $product_id ) {
				if ( ! $variation_id || (int) $item['variation_id'] === (int) $variation_id ) {
					$total += (int) $item['quantity'];
				}
			}
		}

		return $total;
	}

	/**
	 * Invalidate cached pre-order count when an order status changes.
	 * Triggers on any transition involving 'wc-pre-ordered'.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $old_status Previous status.
	 * @param string $new_status New status.
	 */
	public static function maybe_invalidate_cache( $order_id, $old_status, $new_status ) {
		if ( 'pre-ordered' !== $old_status && 'pre-ordered' !== $new_status ) {
			return;
		}

		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		foreach ( $order->get_items() as $item ) {
			$pid = $item->get_product_id();
			$vid = $item->get_variation_id();

			Wpcpe_Data::invalidate_count_cache( $pid );

			if ( $vid ) {
				Wpcpe_Data::invalidate_count_cache( $vid );
			}
		}
	}

	/**
	 * Get the effective inventory limit for an ID.
	 *
	 * @param int  $id           Product or variation ID.
	 * @param bool $is_variation Whether this is a variation.
	 * @return int 0 = unlimited.
	 */
	public static function get_limit( $id, $is_variation = false ) {
		$prefix = $is_variation ? '_wpcpe_var_' : '_wpcpe_';

		return absint( get_post_meta( $id, $prefix . 'max_quantity', true ) );
	}
}
