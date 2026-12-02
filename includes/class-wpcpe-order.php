<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles order-level pre-order operations:
 * status assignment, order item meta, and cancellation handling.
 */
class Wpcpe_Order {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Save pre-order data to order item when order is created
		add_action( 'woocommerce_checkout_create_order_line_item', [ __CLASS__, 'save_order_item_meta' ], 10, 4 );

		// Set order status to pre-ordered if it contains pre-order items
		add_action( 'woocommerce_checkout_order_processed', [ __CLASS__, 'maybe_set_pre_order_status' ], 10, 3 );

		// Store product IDs in order meta for easy querying
		add_action( 'woocommerce_checkout_order_processed', [ __CLASS__, 'store_pre_order_meta' ], 20, 3 );

		// Send confirmation email when order transitions to pre-ordered
		add_action( 'woocommerce_order_status_pre-ordered', [ __CLASS__, 'send_confirmation_email' ], 10, 2 );

		// Handle available email sending
		add_action( 'wpcpe_send_available_email', [ __CLASS__, 'send_available_email' ], 10, 2 );

		// Handle order cancellation
		add_action( 'woocommerce_order_status_cancelled', [ __CLASS__, 'handle_cancel' ] );

		// Show pre-order info in admin order view
		add_action( 'woocommerce_admin_order_data_after_order_details', [ __CLASS__, 'admin_order_meta' ] );

		// Hide internal meta keys from admin order display
		add_filter( 'woocommerce_hidden_order_itemmeta', [ __CLASS__, 'hidden_order_itemmeta' ] );
	}

	/**
	 * Save pre-order data to order line item meta.
	 *
	 * @param WC_Order_Item_Product $item         Order item.
	 * @param string                $cart_item_key Cart item key.
	 * @param array                 $values        Cart item data.
	 * @param WC_Order              $order         Order object.
	 */
	public static function save_order_item_meta( $item, $cart_item_key, $values, $order ) {
		if ( empty( $values['wpcpe_data'] ) ) {
			return;
		}

		$data = $values['wpcpe_data'];

		// Internal hidden meta
		$item->add_meta_data( '_wpcpe_preorder_data', $data );

		// Flag this item as a pre-order item for later release tracking
		$item->add_meta_data( '_wpcpe_is_preorder', 'yes' );

		// Visible: release date
		if ( ! empty( $data['availability_date'] ) ) {
			$formatted = Wpcpe_Product::format_date( $data['availability_date'] );
			if ( $formatted ) {
				/* translators: visible label in order item */
				$item->add_meta_data( __( 'Expected Release', 'holdcrate-for-woocommerce' ), $formatted );
			}
		}
	}

	/**
	 * Set order status to wc-pre-ordered if any item is a pre-order.
	 *
	 * @param int       $order_id   Order ID.
	 * @param array     $posted_data Posted checkout data.
	 * @param WC_Order  $order      Order object.
	 */
	public static function maybe_set_pre_order_status( $order_id, $posted_data, $order ) {
		if ( ! self::order_has_pre_order( $order ) ) {
			return;
		}

		// Use WC_Order API for HPOS compatibility
		$order->update_meta_data( '_wpcpe_has_pre_order', 'yes' );
		$order->save();

		// Set status — avoid triggering payment-complete flow
		$order->update_status( 'pre-ordered', __( 'Order contains pre-order items.', 'holdcrate-for-woocommerce' ) );
	}

	/**
	 * Store pre-ordered product IDs in order meta (for easy querying during release).
	 *
	 * @param int      $order_id   Order ID.
	 * @param array    $posted_data Posted checkout data.
	 * @param WC_Order $order      Order object.
	 */
	public static function store_pre_order_meta( $order_id, $posted_data, $order ) {
		if ( $order->get_meta( '_wpcpe_has_pre_order' ) !== 'yes' ) {
			return;
		}

		$product_ids = [];

		foreach ( $order->get_items() as $item ) {
			/** @var WC_Order_Item_Product $item */
			$product_id = $item->get_variation_id() ?: $item->get_product_id();
			if ( Wpcpe_Product::is_pre_order( $product_id ) ) {
				$product_ids[] = $product_id;
			}
		}

		$order->update_meta_data( '_wpcpe_product_ids', $product_ids );
		$order->save();

		do_action( 'wpcpe_pre_order_placed', $order_id, $product_ids );
	}

	/**
	 * Send confirmation email when order enters pre-ordered status.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object.
	 */
	public static function send_confirmation_email( $order_id, $order ) {
		$mailer = WC()->mailer();
		$mails  = $mailer->get_emails();

		if ( isset( $mails['Wpcpe_Email_Confirmed'] ) ) {
			$mails['Wpcpe_Email_Confirmed']->trigger( $order_id, $order );
		}
	}

	/**
	 * Send "product available" email.
	 *
	 * @param int $order_id   Order ID.
	 * @param int $product_id Released product ID.
	 */
	public static function send_available_email( $order_id, $product_id ) {
		$mailer = WC()->mailer();
		$mails  = $mailer->get_emails();

		if ( isset( $mails['Wpcpe_Email_Available'] ) ) {
			$mails['Wpcpe_Email_Available']->trigger( $order_id, $product_id );
		}
	}

	/**
	 * Handle order cancellation: re-mark product as available if all pre-orders for it are cancelled.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function handle_cancel( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_wpcpe_has_pre_order' ) !== 'yes' ) {
			return;
		}

		// Log cancellation note
		$order->add_order_note( __( 'Pre-order cancelled.', 'holdcrate-for-woocommerce' ) );
	}

	/**
	 * Display pre-order notice in admin order detail view.
	 *
	 * @param WC_Order $order Order object.
	 */
	public static function admin_order_meta( $order ) {
		if ( $order->get_meta( '_wpcpe_has_pre_order' ) !== 'yes' ) {
			return;
		}

		$product_ids     = (array) $order->get_meta( '_wpcpe_product_ids' );
		$notified        = $order->get_meta( '_wpcpe_notification_sent' ) === 'yes';
		?>
        <div class="wpcpe-admin-order-notice">
            <strong><?php esc_html_e( 'Pre-Order', 'holdcrate-for-woocommerce' ); ?></strong>
			<?php if ( $notified ) : ?>
                <span class="wpcpe-admin-badge wpcpe-admin-badge--released">
                    <?php esc_html_e( 'Released & Notified', 'holdcrate-for-woocommerce' ); ?>
                </span>
			<?php else : ?>
                <span class="wpcpe-admin-badge wpcpe-admin-badge--pending">
                    <?php esc_html_e( 'Awaiting Release', 'holdcrate-for-woocommerce' ); ?>
                </span>
			<?php endif; ?>
        </div>
		<?php
	}

	/**
	 * Hide internal pre-order meta keys from admin order item display.
	 *
	 * @param array $hidden Existing hidden keys.
	 * @return array
	 */
	public static function hidden_order_itemmeta( $hidden ) {
		$hidden[] = '_wpcpe_preorder_data';
		$hidden[] = '_wpcpe_is_preorder';
		$hidden[] = '_wpcpe_notified';

		return $hidden;
	}

	/**
	 * Check if an order contains pre-order items.
	 *
	 * @param WC_Order $order Order object.
	 * @return bool
	 */
	public static function order_has_pre_order( $order ) {
		foreach ( $order->get_items() as $item ) {
			/** @var WC_Order_Item_Product $item */
			$product_id = $item->get_variation_id() ?: $item->get_product_id();
			if ( Wpcpe_Product::is_pre_order( $product_id ) ) {
				return true;
			}
		}

		return false;
	}
}
