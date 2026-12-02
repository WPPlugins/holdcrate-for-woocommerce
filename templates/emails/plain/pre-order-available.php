<?php
/**
 * Email template: Product Now Available (Plain Text).
 *
 * @var WC_Order $order           Order object.
 * @var int      $product_id      Released product ID.
 * @var string   $email_heading   Email heading.
 * @var string   $additional_content Additional content.
 * @var bool     $plain_text      Whether plain text.
 * @var WC_Email $email           Email object.
 * @package WPC_Pre_Orders
 */
defined( 'ABSPATH' ) || exit;

$product = $product_id ? wc_get_product( $product_id ) : null;

echo "= " . esc_html( $email_heading ) . " =\n\n";
printf(
	/* translators: %s: customer first name */
	esc_html__( 'Hi %s,', 'holdcrate-for-woocommerce' ),
	esc_html( $order->get_billing_first_name() )
);
echo "\n\n";
echo esc_html__( "Great news! Your pre-ordered product is now available and your order is being processed.", 'holdcrate-for-woocommerce' );
echo "\n\n";

if ( $product ) {
	printf(
		/* translators: %s: product name */
		esc_html__( 'Product: %s', 'holdcrate-for-woocommerce' ),
		esc_html( $product->get_name() )
	);
	echo "\n";
}

printf(
	/* translators: %s: order number */
	esc_html__( 'Order: #%s', 'holdcrate-for-woocommerce' ),
	esc_html( $order->get_order_number() )
);
echo "\n";
echo esc_url( $order->get_view_order_url() );
echo "\n\n";

if ( $additional_content ) {
	echo esc_html( wp_strip_all_tags( $additional_content ) );
	echo "\n\n";
}

echo esc_html( wp_strip_all_tags( wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ) ) );
