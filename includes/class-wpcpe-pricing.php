<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles pre-order price adjustments.
 *
 * Meta keys:
 *   _wpcpe_price_mode      — product-level mode
 *   _wpcpe_price_value     — product-level value
 *   _wpcpe_var_price_mode  — variation-level mode
 *   _wpcpe_var_price_value — variation-level value
 *
 * Modes:
 *   none             — no adjustment (default)
 *   percent_discount — subtract X% from regular price
 *   fixed_discount   — subtract fixed amount from regular price
 *   percent_increase — add X% to regular price
 *   fixed_increase   — add fixed amount to regular price
 */
class Wpcpe_Pricing {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Apply adjusted price for simple products
		add_filter( 'woocommerce_product_get_price',         [ __CLASS__, 'filter_price' ], 10, 2 );
		add_filter( 'woocommerce_product_get_sale_price',    [ __CLASS__, 'filter_sale_price' ], 10, 2 );

		// Apply adjusted price for variation products
		add_filter( 'woocommerce_product_variation_get_price',      [ __CLASS__, 'filter_price' ], 10, 2 );
		add_filter( 'woocommerce_product_variation_get_sale_price', [ __CLASS__, 'filter_sale_price' ], 10, 2 );

		// Flush variation price cache when saved
		add_action( 'woocommerce_save_product_variation', [ __CLASS__, 'flush_variation_price_cache' ], 20 );
	}

	/**
	 * Filter the product price for active pre-orders.
	 *
	 * Applies to both simple products and variations.
	 *
	 * @param string|float      $price   Current price.
	 * @param WC_Product        $product Product object.
	 * @return string|float
	 */
	public static function filter_price( $price, $product ) {
		if ( '' === $price || null === $price ) {
			return $price;
		}

		$adjusted = self::get_adjusted_price( (float) $price, $product );

		return null !== $adjusted ? (string) $adjusted : $price;
	}

	/**
	 * Filter sale_price so WooCommerce shows strikethrough correctly.
	 *
	 * When pre-order pricing is active: the adjusted price becomes the sale_price,
	 * and regular_price stays as-is. This triggers WooCommerce's native strikethrough UI.
	 *
	 * @param string|float $price   Current sale price.
	 * @param WC_Product   $product Product object.
	 * @return string|float
	 */
	public static function filter_sale_price( $price, $product ) {
		$data = self::resolve_pricing_data( $product );

		if ( ! $data || 'none' === $data['mode'] || $data['value'] <= 0 ) {
			return $price;
		}

		// Only return a sale_price if the product is actually in pre-order
		if ( ! self::product_is_active_pre_order( $product ) ) {
			return $price;
		}

		$regular = (float) $product->get_regular_price( 'edit' );

		if ( $regular <= 0 ) {
			return $price;
		}

		$adjusted = self::calculate( $regular, $data['mode'], $data['value'] );

		return $adjusted < $regular ? (string) $adjusted : $price;
	}

	/**
	 * Return the pre-order price badge HTML for a product.
	 * Called by Wpcpe_Product::render_message() to embed inside .wpcpe-product-notice.
	 * Returns empty string when no badge should be shown.
	 *
	 * Modifier classes on the returned span:
	 *   wpcpe-price-badge--discount  — price is lower than regular (discount modes)
	 *   wpcpe-price-badge--increase  — price is higher than regular (surcharge modes)
	 *
	 * @param int $product_id Product ID.
	 * @return string
	 */
	public static function get_notice_html( $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! $product || ! self::product_is_active_pre_order( $product ) ) {
			return '';
		}

		$data = self::resolve_pricing_data( $product );

		if ( ! $data || 'none' === $data['mode'] || $data['value'] <= 0 ) {
			return '';
		}

		$label = self::get_mode_label( $data['mode'], $data['value'] );

		if ( ! $label ) {
			return '';
		}

		// Determine direction modifier class
		$is_increase = in_array( $data['mode'], [ 'percent_increase', 'fixed_increase' ], true );
		$modifier    = $is_increase ? 'wpcpe-price-badge--increase' : 'wpcpe-price-badge--discount';
		$icon        = $is_increase ? '📈' : '🏷';

		return '<span class="wpcpe-price-badge ' . esc_attr( $modifier ) . '">'
			. '<span class="wpcpe-price-badge__icon">' . $icon . '</span> '
			. wp_kses_post( $label )
			. '</span>';
	}

	/**
	 * Get the adjusted pre-order price for a product.
	 *
	 * Returns null if no adjustment is configured or product is not in pre-order.
	 *
	 * @param float      $price   Original price.
	 * @param WC_Product $product Product or variation object.
	 * @return float|null
	 */
	public static function get_adjusted_price( $price, $product ) {
		if ( ! self::product_is_active_pre_order( $product ) ) {
			return null;
		}

		$data = self::resolve_pricing_data( $product );

		if ( ! $data || 'none' === $data['mode'] || $data['value'] <= 0 ) {
			return null;
		}

		return self::calculate( $price, $data['mode'], $data['value'] );
	}

	/**
	 * Calculate the adjusted price given a mode and value.
	 *
	 * @param float  $price Original price.
	 * @param string $mode  Adjustment mode.
	 * @param float  $value Adjustment value.
	 * @return float
	 */
	public static function calculate( $price, $mode, $value ) {
		switch ( $mode ) {
			case 'percent_discount':
				$adjusted = $price * ( 1 - ( $value / 100 ) );
				break;
			case 'fixed_discount':
				$adjusted = $price - $value;
				break;
			case 'percent_increase':
				$adjusted = $price * ( 1 + ( $value / 100 ) );
				break;
			case 'fixed_increase':
				$adjusted = $price + $value;
				break;
			default:
				return $price;
		}

		return max( 0, round( $adjusted, wc_get_price_decimals() ) );
	}

	/**
	 * Get a human-readable label for the pricing mode shown on the product page.
	 *
	 * @param string $mode  Adjustment mode.
	 * @param float  $value Adjustment value.
	 * @return string
	 */
	public static function get_mode_label( $mode, $value ) {
		switch ( $mode ) {
			case 'percent_discount':
				return sprintf(
					/* translators: %s: discount percentage */
					__( '%s%% off for pre-order', 'holdcrate-for-woocommerce' ),
					wc_format_decimal( $value, 0 )
				);
			case 'fixed_discount':
				return sprintf(
					/* translators: %s: formatted discount amount */
					__( '%s off for pre-order', 'holdcrate-for-woocommerce' ),
					wc_price( $value )
				);
			case 'percent_increase':
				return sprintf(
					/* translators: %s: increase percentage */
					__( '%s%% pre-order premium', 'holdcrate-for-woocommerce' ),
					wc_format_decimal( $value, 0 )
				);
			case 'fixed_increase':
				return sprintf(
					/* translators: %s: formatted surcharge amount */
					__( '%s pre-order surcharge', 'holdcrate-for-woocommerce' ),
					wc_price( $value )
				);
			default:
				return '';
		}
	}

	/**
	 * Resolve pricing meta for a product or variation.
	 * Variations inherit product-level pricing if no variation-level is set.
	 *
	 * @param WC_Product $product Product or variation object.
	 * @return array|null Pricing data array or null.
	 */
	private static function resolve_pricing_data( $product ) {
		$is_variation = $product->is_type( 'variation' );
		$id           = $product->get_id();

		$data = Wpcpe_Data::get_pricing_data( $id, $is_variation );

		// Variation inherits parent pricing when mode is 'none'
		if ( $is_variation && 'none' === $data['mode'] ) {
			$parent_id = $product->get_parent_id();

			if ( $parent_id ) {
				$data = Wpcpe_Data::get_pricing_data( $parent_id, false );
			}
		}

		return $data;
	}

	/**
	 * Check if a product object is currently an active pre-order.
	 * Works for both simple products and variations.
	 *
	 * @param WC_Product $product Product or variation object.
	 * @return bool
	 */
	private static function product_is_active_pre_order( $product ) {
		return Wpcpe_Product::is_pre_order( $product->get_id() );
	}

	/**
	 * Flush the variation price cache after saving so changes appear immediately.
	 *
	 * @param int $variation_id Variation ID.
	 */
	public static function flush_variation_price_cache( $variation_id ) {
		$variation = wc_get_product( $variation_id );

		if ( $variation ) {
			$parent = wc_get_product( $variation->get_parent_id() );

			if ( $parent ) {
				$parent->get_children(); // Trigger cache rebuild
				delete_transient( 'wc_var_prices_' . $parent->get_id() );
			}
		}
	}
}
