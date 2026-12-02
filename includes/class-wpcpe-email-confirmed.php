<?php
defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce email: Pre-Order Confirmed.
 * Sent to customer when their pre-order is placed.
 */
class Wpcpe_Email_Confirmed extends WC_Email {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id             = 'wpcpe_pre_order_confirmed';
		$this->customer_email = true;
		$this->title          = __( 'Holdcrate: Pre-Order Confirmed', 'holdcrate-for-woocommerce' );
		$this->description    = __( 'Sent to the customer when a pre-order is placed.', 'holdcrate-for-woocommerce' );
		$this->template_html  = 'emails/pre-order-confirmed.php';
		$this->template_plain = 'emails/plain/pre-order-confirmed.php';
		$this->template_base  = WPCPE_DIR . 'templates/';

		// Default subject & heading
		$this->subject = $this->get_option( 'subject', __( 'Pre-Order Confirmed: {order_number}', 'holdcrate-for-woocommerce' ) );
		$this->heading = $this->get_option( 'heading', __( 'Your Pre-Order is Confirmed', 'holdcrate-for-woocommerce' ) );

		// Triggers
		add_action( 'wpcpe_email_pre_order_confirmed_notification', [ $this, 'trigger' ], 10, 2 );

		parent::__construct();
	}

	/**
	 * Trigger the email.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order object (optional).
	 */
	public function trigger( $order_id, $order = null ) {
		$this->setup_locale();

		if ( $order_id && ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$this->object = $order;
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
		return __( 'We will notify you as soon as your pre-ordered item is available and ready to ship.', 'holdcrate-for-woocommerce' );
	}

	/**
	 * Add form fields for WooCommerce email settings.
	 */
	public function init_form_fields() {
		parent::init_form_fields();
	}
}
