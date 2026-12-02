<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles cart and checkout pre-order logic:
 * badge in cart, mixed-cart notice, and order item meta.
 */
class Wpcpe_Cart {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Display pre-order badge in cart item name
		add_filter( 'woocommerce_cart_item_name', [ __CLASS__, 'cart_item_badge' ], 10, 3 );

		// Mixed-cart notice on cart page
		add_action( 'woocommerce_before_cart_table', [ __CLASS__, 'maybe_show_mixed_cart_notice' ] );

		// Add pre-order data to cart item
		add_filter( 'woocommerce_add_cart_item_data', [ __CLASS__, 'add_cart_item_data' ], 10, 3 );

		// Checkout: show pre-order notice
		add_action( 'woocommerce_before_checkout_form', [ __CLASS__, 'maybe_show_checkout_notice' ] );
	}

	/**
	 * Append Pre-Order badge after cart item name.
	 *
	 * @param string $name         Cart item name HTML.
	 * @param array  $cart_item    Cart item data.
	 * @param string $cart_item_key Cart item key.
	 * @return string
	 */
	public static function cart_item_badge( $name, $cart_item, $cart_item_key ) {
		$product_id = $cart_item['variation_id'] ?: $cart_item['product_id'];

		if ( ! Wpcpe_Product::is_pre_order( $product_id ) ) {
			return $name;
		}

		$badge_text = Wpcpe_Product::get_setting( 'badge_text', __( 'Pre-Order', 'holdcrate-for-woocommerce' ) );
		$name      .= ' <span class="wpcpe-cart-badge">' . esc_html( $badge_text ) . '</span>';

		$date = self::get_cart_item_release_date( $cart_item );
		if ( $date ) {
			$name .= '<br><small class="wpcpe-cart-date">';
			$name .= sprintf(
				/* translators: %s: formatted release date */
				esc_html__( 'Expected: %s', 'holdcrate-for-woocommerce' ),
				esc_html( $date )
			);
			$name .= '</small>';
		}

		return $name;
	}

	/**
	 * Get formatted release date for a cart item.
	 *
	 * @param array $cart_item Cart item data.
	 * @return string Formatted date or empty string.
	 */
	private static function get_cart_item_release_date( $cart_item ) {
		$product_id = $cart_item['variation_id'] ?: $cart_item['product_id'];
		$date       = '';

		if ( ! empty( $cart_item['wpcpe_data']['availability_date'] ) ) {
			$date = Wpcpe_Product::format_date( $cart_item['wpcpe_data']['availability_date'] );
		} else {
			$meta_key = $cart_item['variation_id'] ? '_wpcpe_var_availability_date' : '_wpcpe_availability_date';
			$raw      = get_post_meta( $product_id, $meta_key, true );
			if ( $raw ) {
				$date = Wpcpe_Product::format_date( $raw );
			}
		}

		return $date;
	}

	/**
	 * Show a notice on the cart page if it contains mixed items (pre-order + regular).
	 */
	public static function maybe_show_mixed_cart_notice() {
		if ( ! WC()->cart ) {
			return;
		}

		$has_preorder = false;
		$has_regular  = false;

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product_id = $cart_item['variation_id'] ?: $cart_item['product_id'];
			if ( Wpcpe_Product::is_pre_order( $product_id ) ) {
				$has_preorder = true;
			} else {
				$has_regular = true;
			}
		}

		if ( $has_preorder && $has_regular ) {
			echo '<div class="woocommerce-info wpcpe-mixed-cart-notice">';
			echo wp_kses_post( __( '<strong>Note:</strong> Your cart contains both pre-order and regular items. Pre-order items will be shipped separately once they become available.', 'holdcrate-for-woocommerce' ) );
			echo '</div>';
		}
	}

	/**
	 * Store pre-order data in cart item for later use in order meta.
	 *
	 * @param array $cart_item_data Existing cart item data.
	 * @param int   $product_id     Product ID.
	 * @param int   $variation_id   Variation ID (0 if not a variation).
	 * @return array
	 */
	public static function add_cart_item_data( $cart_item_data, $product_id, $variation_id ) {
		$id_to_check = $variation_id ?: $product_id;

		if ( ! Wpcpe_Product::is_pre_order( $id_to_check ) ) {
			return $cart_item_data;
		}

		$meta_key             = $variation_id ? '_wpcpe_var_availability_date' : '_wpcpe_availability_date';
		$availability_date    = get_post_meta( $id_to_check, $meta_key, true );

		$cart_item_data['wpcpe_data'] = [
			'product_id'        => $product_id,
			'variation_id'      => $variation_id,
			'availability_date' => $availability_date,
		];

		return $cart_item_data;
	}

	/**
	 * Show a pre-order checkout notice.
	 */
	public static function maybe_show_checkout_notice() {
		if ( ! WC()->cart ) {
			return;
		}

		foreach ( WC()->cart->get_cart() as $cart_item ) {
			$product_id = $cart_item['variation_id'] ?: $cart_item['product_id'];
			if ( Wpcpe_Product::is_pre_order( $product_id ) ) {
				echo '<div class="woocommerce-info wpcpe-checkout-notice">';
				echo wp_kses_post( __( 'Your order includes pre-order item(s). You will be notified by email when they are available and ready to ship.', 'holdcrate-for-woocommerce' ) );
				echo '</div>';

				return; // Show once
			}
		}
	}
}
