<?php
/**
 * My Account: Pre-Orders tab content.
 *
 * @var WC_Order[] $orders Pre-ordered orders for the current customer.
 * @package WPC_Pre_Orders
 */
defined( 'ABSPATH' ) || exit;
?>

<h2><?php esc_html_e( 'My Pre-Orders', 'holdcrate-for-woocommerce' ); ?></h2>

<?php if ( empty( $orders ) ) : ?>
    <div class="woocommerce-message woocommerce-message--info woocommerce-Message woocommerce-Message--info wc-empty-cart-message">
        <a class="button wc-backward" href="<?php echo esc_url( apply_filters( 'woocommerce_return_to_shop_redirect', wc_get_page_permalink( 'shop' ) ) ); ?>">
			<?php esc_html_e( 'Browse Products', 'holdcrate-for-woocommerce' ); ?>
        </a>
		<?php esc_html_e( 'No pre-orders found.', 'holdcrate-for-woocommerce' ); ?>
    </div>
<?php else : ?>
    <table class="woocommerce-orders-table woocommerce-MyAccount-orders shop_table shop_table_responsive my_account_orders account-orders-table">
        <thead>
        <tr>
            <th class="woocommerce-orders-table__header woocommerce-orders-table__header-order-number">
                <span class="nobr"><?php esc_html_e( 'Order', 'holdcrate-for-woocommerce' ); ?></span>
            </th>
            <th class="woocommerce-orders-table__header">
                <span class="nobr"><?php esc_html_e( 'Date', 'holdcrate-for-woocommerce' ); ?></span>
            </th>
            <th class="woocommerce-orders-table__header">
                <span class="nobr"><?php esc_html_e( 'Items', 'holdcrate-for-woocommerce' ); ?></span>
            </th>
            <th class="woocommerce-orders-table__header">
                <span class="nobr"><?php esc_html_e( 'Expected Release', 'holdcrate-for-woocommerce' ); ?></span>
            </th>
            <th class="woocommerce-orders-table__header">
                <span class="nobr"><?php esc_html_e( 'Total', 'holdcrate-for-woocommerce' ); ?></span>
            </th>
            <th class="woocommerce-orders-table__header">
                <span class="nobr"><?php esc_html_e( 'Actions', 'holdcrate-for-woocommerce' ); ?></span>
            </th>
        </tr>
        </thead>
        <tbody>
		<?php foreach ( $orders as $order ) :
			$product_ids = (array) $order->get_meta( '_wpcpe_product_ids' );
			$notified    = $order->get_meta( '_wpcpe_notification_sent' ) === 'yes';

			// Earliest release date among pre-ordered products
			$earliest_date = '';
			foreach ( $product_ids as $pid ) {
				$meta_key = get_post_meta( $pid, '_wpcpe_var_availability_date', true ) ? '_wpcpe_var_availability_date' : '_wpcpe_availability_date';
				$date     = get_post_meta( $pid, $meta_key, true );
				if ( $date && ( ! $earliest_date || $date < $earliest_date ) ) {
					$earliest_date = $date;
				}
			}

			$release_display = $earliest_date ? Wpcpe_Product::format_date( $earliest_date ) : esc_html__( 'TBA', 'holdcrate-for-woocommerce' );
			?>
            <tr class="woocommerce-orders-table__row order">
                <td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Order', 'holdcrate-for-woocommerce' ); ?>">
                    <a href="<?php echo esc_url( $order->get_view_order_url() ); ?>">
                        #<?php echo esc_html( $order->get_order_number() ); ?>
                    </a>
                </td>
                <td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Date', 'holdcrate-for-woocommerce' ); ?>">
					<?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?>
                </td>
                <td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Items', 'holdcrate-for-woocommerce' ); ?>">
					<?php
					$items = $order->get_items();
					$names = array_map( function ( $item ) {
						return $item->get_name();
					}, array_values( $items ) );
					echo esc_html( implode( ', ', array_slice( $names, 0, 2 ) ) );
					if ( count( $names ) > 2 ) {
						echo esc_html(
							sprintf(
								/* translators: %d: number of other items */
								_n( ' and %d more', ' and %d more', count( $names ) - 2, 'holdcrate-for-woocommerce' ),
								count( $names ) - 2
							)
						);
					}
					?>
                </td>
                <td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Expected Release', 'holdcrate-for-woocommerce' ); ?>">
					<?php if ( $notified ) : ?>
                        <span class="wpcpe-status-badge wpcpe-status-badge--released">
                            ✓ <?php esc_html_e( 'Released', 'holdcrate-for-woocommerce' ); ?>
                        </span>
					<?php else : ?>
                        <span class="wpcpe-release-date-text"><?php echo esc_html( $release_display ); ?></span>
					<?php endif; ?>
                </td>
                <td class="woocommerce-orders-table__cell" data-title="<?php esc_attr_e( 'Total', 'holdcrate-for-woocommerce' ); ?>">
					<?php echo wp_kses_post( $order->get_formatted_order_total() ); ?>
                </td>
                <td class="woocommerce-orders-table__cell">
                    <a href="<?php echo esc_url( $order->get_view_order_url() ); ?>" class="woocommerce-button button">
						<?php esc_html_e( 'View', 'holdcrate-for-woocommerce' ); ?>
                    </a>
                </td>
            </tr>
		<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
