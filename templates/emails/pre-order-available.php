<?php
/**
 * Email template: Product Now Available (HTML).
 *
 * @var WC_Order $order           Order object.
 * @var int      $product_id      Released product ID.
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

$product = $product_id ? wc_get_product( $product_id ) : null;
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
	<?php esc_html_e( 'Great news! The product you pre-ordered is now available and your order is being processed. We\'ll ship it to you as soon as possible.', 'holdcrate-for-woocommerce' ); ?>
</p>

<?php if ( $product ) : ?>
    <table cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin-bottom:20px;">
        <tr>
            <td style="padding:16px;background:#f0fdf4;border-radius:8px;border:1px solid #bbf7d0;">
                <strong style="color:#166534;"><?php esc_html_e( 'Now Available:', 'holdcrate-for-woocommerce' ); ?></strong>
                <?php echo esc_html( $product->get_name() ); ?>
            </td>
        </tr>
    </table>
<?php endif; ?>

<p>
	<?php
	printf(
		/* translators: %s: order number */
		esc_html__( 'Order: %s', 'holdcrate-for-woocommerce' ),
		'<strong>#' . esc_html( $order->get_order_number() ) . '</strong>'
	);
	?>
</p>

<p>
    <a href="<?php echo esc_url( $order->get_view_order_url() ); ?>"
       style="display:inline-block;padding:12px 24px;background:#16a34a;color:#fff;text-decoration:none;border-radius:6px;font-weight:600;">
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
