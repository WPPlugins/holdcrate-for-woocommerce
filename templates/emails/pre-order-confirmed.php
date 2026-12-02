<?php
/**
 * Email template: Pre-Order Confirmed (HTML).
 *
 * @var WC_Order $order           Order object.
 * @var string   $email_heading   Email heading.
 * @var string   $additional_content Additional content.
 * @var bool     $sent_to_admin   Whether email is sent to admin.
 * @var bool     $plain_text      Whether plain text.
 * @var WC_Email $email           Email object.
 * @package WPC_Pre_Orders
 */
defined( 'ABSPATH' ) || exit;

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email );

// Build pre-order items list directly from order line items
// (cannot rely on _wpcpe_product_ids meta: it is stored at priority 20,
// after the email fires at priority 10 of woocommerce_order_status_pre-ordered)
$preorder_items = [];
foreach ( $order->get_items() as $item ) {
	/** @var WC_Order_Item_Product $item */
	$variation_id = $item->get_variation_id();
	$product_id   = $variation_id ?: $item->get_product_id();

	if ( ! Wpcpe_Product::is_pre_order( $product_id ) ) {
		continue;
	}

	$meta_key     = $variation_id ? '_wpcpe_var_availability_date' : '_wpcpe_availability_date';
	$release_date = get_post_meta( $product_id, $meta_key, true );
	$date_str     = $release_date ? Wpcpe_Product::format_date( $release_date ) : esc_html__( 'TBA', 'holdcrate-for-woocommerce' );

	$preorder_items[] = [
		'name'     => $item->get_name(),
		'qty'      => $item->get_quantity(),
		'date_str' => $date_str,
	];
}
?>

<p>
	<?php
	printf(
		/* translators: %s: customer first name */
		esc_html__( 'Hi %s,', 'holdcrate-for-woocommerce' ),
		esc_html( $order->get_billing_first_name() )
	);
	?>
</p>

<p>
	<?php esc_html_e( 'Thank you for your pre-order! We\'ve received your order and it\'s confirmed. Your pre-ordered item(s) will be shipped as soon as they become available, and we\'ll send you an email notification right away.', 'holdcrate-for-woocommerce' ); ?>
</p>

<?php if ( ! empty( $preorder_items ) ) : ?>

    <h2><?php esc_html_e( 'Pre-Ordered Items', 'holdcrate-for-woocommerce' ); ?></h2>
    <table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;">
        <thead>
        <tr>
            <th style="text-align:left;padding:8px 0;border-bottom:2px solid #e5e7eb;"><?php esc_html_e( 'Product', 'holdcrate-for-woocommerce' ); ?></th>
            <th style="text-align:center;padding:8px 0;border-bottom:2px solid #e5e7eb;"><?php esc_html_e( 'Qty', 'holdcrate-for-woocommerce' ); ?></th>
            <th style="text-align:right;padding:8px 0;border-bottom:2px solid #e5e7eb;"><?php esc_html_e( 'Expected Release', 'holdcrate-for-woocommerce' ); ?></th>
        </tr>
        </thead>
        <tbody>
		<?php foreach ( $preorder_items as $row ) : ?>
            <tr>
                <td style="padding:10px 0;border-bottom:1px solid #f3f4f6;"><?php echo esc_html( $row['name'] ); ?></td>
                <td style="padding:10px 0;border-bottom:1px solid #f3f4f6;text-align:center;"><?php echo esc_html( $row['qty'] ); ?></td>
                <td style="padding:10px 0;border-bottom:1px solid #f3f4f6;text-align:right;"><?php echo esc_html( $row['date_str'] ); ?></td>
            </tr>
		<?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>


<p style="margin-top:20px;">
	<?php
	printf(
		/* translators: %s: order number */
		esc_html__( 'Your order number is: %s', 'holdcrate-for-woocommerce' ),
		'<strong>#' . esc_html( $order->get_order_number() ) . '</strong>'
	);
	?>
</p>

<p>
    <a href="<?php echo esc_url( $order->get_view_order_url() ); ?>"
       style="display:inline-block;padding:12px 24px;background:#6366f1;color:#fff;text-decoration:none;border-radius:6px;font-weight:600;">
		<?php esc_html_e( 'View Your Order', 'holdcrate-for-woocommerce' ); ?>
    </a>
</p>

<?php if ( $additional_content ) : ?>
    <p><?php echo wp_kses_post( $additional_content ); ?></p>
<?php endif; ?>

<?php
/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );
