<?php
defined( 'ABSPATH' ) || exit;

/**
 * My Account: Pre-Orders tab.
 */
class Wpcpe_Account {

	/**
	 * My Account endpoint slug.
	 */
	const ENDPOINT = 'pre-orders';

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Register endpoint
		add_action( 'init', [ __CLASS__, 'add_endpoint' ] );

		// Add to My Account menu
		add_filter( 'woocommerce_account_menu_items', [ __CLASS__, 'add_menu_item' ] );

		// Render endpoint content
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', [ __CLASS__, 'endpoint_content' ] );

	}

	/**
	 * Register custom My Account endpoint.
	 */
	public static function add_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );

		// Flush once after activation, now that the endpoint is registered.
		if ( 'yes' === get_option( 'wpcpe_flush_rewrite_rules' ) ) {
			delete_option( 'wpcpe_flush_rewrite_rules' );
			flush_rewrite_rules();
		}
	}

	/**
	 * Add Pre-Orders item to My Account navigation.
	 *
	 * @param array $items Existing menu items.
	 * @return array
	 */
	public static function add_menu_item( $items ) {
		// Insert before logout
		$logout = $items['customer-logout'] ?? null;

		if ( $logout ) {
			unset( $items['customer-logout'] );
		}

		$items[ self::ENDPOINT ] = __( 'Pre-Orders', 'holdcrate-for-woocommerce' );

		if ( $logout ) {
			$items['customer-logout'] = $logout;
		}

		return $items;
	}

	/**
	 * Render the Pre-Orders page content.
	 */
	public static function endpoint_content() {
		$customer_id = get_current_user_id();

		if ( ! $customer_id ) {
			echo '<p>' . esc_html__( 'Please log in to view your pre-orders.', 'holdcrate-for-woocommerce' ) . '</p>';

			return;
		}

		// Get all pre-ordered orders for this customer
		$orders = wc_get_orders( [
			'customer_id' => $customer_id,
			'status'      => 'pre-ordered',
			'limit'       => - 1,
			'return'      => 'objects',
			'orderby'     => 'date',
			'order'       => 'DESC',
		] );

		wc_get_template(
			'myaccount/pre-orders.php',
			[ 'orders' => $orders ],
			'',
			WPCPE_DIR . 'templates/'
		);
	}
}
