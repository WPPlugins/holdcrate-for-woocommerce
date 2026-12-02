<?php
defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce email: Product Now Available.
 * Sent to customer when their pre-ordered product is released.
 */
class Wpcpe_Email_Available extends WC_Email {

	/**
	 * Released product ID for this trigger.
	 *
	 * @var int
	 */
	public $product_id = 0;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'wpcpe_product_available';
		$this->customer_email = true;
		$this->title          = __( 'Holdcrate: Product Available', 'holdcrate-for-woocommerce' );
		$this->description    = __( 'Sent to the customer when their pre-ordered product is now available.', 'holdcrate-for-woocommerce' );
		$this->template_html  = 'emails/pre-order-available.php';
		$this->template_plain = 'emails/plain/pre-order-available.php';
		$this->template_base  = WPCPE_DIR . 'templates/';

		$this->subject = $this->get_option( 'subject', __( 'Great news! Your pre-order is ready — Order {order_number}', 'holdcrate-for-woocommerce' ) );
		$this->heading = $this->get_option( 'heading', __( 'Your Pre-Order is Ready!', 'holdcrate-for-woocommerce' ) );

		add_action( 'wpcpe_email_product_available_notification', [ $this, 'trigger' ], 10, 2 );

		parent::__construct();
	}

	/**
	 * Trigger the email.
	 *
	 * @param int $order_id   Order ID.
	 * @param int $product_id Released product ID.
	 */
	public function trigger( $order_id, $product_id = 0 ) {
		$this->setup_locale();
		$this->product_id = absint( $product_id );

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$this->object    = $order;
		$this->recipient = $order->get_billing_email();

		$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
		$this->placeholders['{order_number}'] = $order->get_order_number();

		if ( $this->is_enabled() && $this->get_recipient() ) {
			$this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
		}

		$this->restore_locale();
	}

	/**
	 * Get email content (HTML).
	 *
	 * @return string
	 */
	public function get_content_html() {
		return wc_get_template_html(
			$this->template_html,
			[
				'order'              => $this->object,
				'product_id'         => $this->product_id,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => false,
				'email'              => $this,
			],
			'',
			$this->template_base
		);
	}

	/**
	 * Get email content (plain text).
	 *
	 * @return string
	 */
	public function get_content_plain() {
		return wc_get_template_html(
			$this->template_plain,
			[
				'order'              => $this->object,
				'product_id'         => $this->product_id,
				'email_heading'      => $this->get_heading(),
				'additional_content' => $this->get_additional_content(),
				'sent_to_admin'      => false,
				'plain_text'         => true,
				'email'              => $this,
			],
			'',
			$this->template_base
		);
	}

	/**
	 * Default additional content.
	 *
	 * @return string
	 */
	public function get_default_additional_content() {
		return __( 'Your order is now being processed and will ship soon. Thank you for your patience!', 'holdcrate-for-woocommerce' );
	}

	/**
	 * Add form fields for WooCommerce email settings.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
	}
}
