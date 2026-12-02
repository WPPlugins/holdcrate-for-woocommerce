<?php
defined( 'ABSPATH' ) || exit;

/**
 * Main Holdcrate orchestrator — singleton.
 * Boots all modules and registers global hooks.
 */
class Wpcpe {

	/**
	 * Singleton instance.
	 *
	 * @var Wpcpe|null
	 */
	protected static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return Wpcpe
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor — initialize all modules.
	 */
	protected function __construct() {
		$this->init_modules();
		$this->register_hooks();
	}

	/**
	 * Initialize all plugin modules.
	 */
	private function init_modules() {
		Wpcpe_Product::init();
		Wpcpe_Cart::init();
		Wpcpe_Order::init();
		Wpcpe_Account::init();
		Wpcpe_Inventory::init(); // Pre-order inventory limits
		Wpcpe_Pricing::init();   // Pre-order price adjustments

		if ( is_admin() ) {
			Wpcpe_Admin::init();
		}
	}

	/**
	 * Register global hooks.
	 */
	private function register_hooks() {
		// HPOS compatibility declaration
		add_action( 'before_woocommerce_init', [ $this, 'declare_hpos_compatibility' ] );

		// Register custom email classes
		add_filter( 'woocommerce_email_classes', [ $this, 'register_emails' ] );

		// Register custom order status
		add_action( 'init', [ $this, 'register_order_status' ] );
		add_filter( 'wc_order_statuses', [ $this, 'add_order_status' ] );

		// Register WP-Cron schedule for auto-release
		add_filter( 'cron_schedules', [ $this, 'add_cron_schedule' ] );
		add_action( 'wpcpe_auto_release', [ $this, 'run_auto_release' ] );

		// Schedule cron on activation hook equivalent
		add_action( 'init', [ $this, 'maybe_schedule_cron' ] );

		// Frontend asset enqueue
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_frontend' ] );
	}

	/**
	 * Declare WooCommerce HPOS compatibility.
	 */
	public function declare_hpos_compatibility() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPCPE_FILE, true );
		}
	}

	/**
	 * Register custom WooCommerce email classes.
	 * Email files are loaded lazily here — WC_Email is guaranteed to exist
	 * since this callback fires on the woocommerce_email_classes filter.
	 *
	 * @param array $email_classes Existing email classes.
	 * @return array
	 */
	public function register_emails( $email_classes ) {
		require_once WPCPE_DIR . 'includes/class-wpcpe-email-confirmed.php';
		require_once WPCPE_DIR . 'includes/class-wpcpe-email-available.php';

		$email_classes['Wpcpe_Email_Confirmed'] = new Wpcpe_Email_Confirmed();
		$email_classes['Wpcpe_Email_Available'] = new Wpcpe_Email_Available();

		return $email_classes;
	}

	/**
	 * Register wc-pre-ordered order status.
	 */
	public function register_order_status() {
		register_post_status( 'wc-pre-ordered', [
			'label'                     => _x( 'Pre-Ordered', 'Order status', 'holdcrate-for-woocommerce' ),
			'public'                    => true,
			'exclude_from_search'       => false,
			'show_in_admin_all_list'    => true,
			'show_in_admin_status_list' => true,
			/* translators: %s: count */
			'label_count'               => _n_noop( 'Pre-Ordered <span class="count">(%s)</span>', 'Pre-Ordered <span class="count">(%s)</span>', 'holdcrate-for-woocommerce' ),
		] );
	}

	/**
	 * Add wc-pre-ordered to WooCommerce order statuses list.
	 *
	 * @param array $statuses Existing statuses.
	 * @return array
	 */
	public function add_order_status( $statuses ) {
		$statuses['wc-pre-ordered'] = _x( 'Pre-Ordered', 'Order status', 'holdcrate-for-woocommerce' );

		return $statuses;
	}

	/**
	 * Add custom WP-Cron schedule (every hour).
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_cron_schedule( $schedules ) {
		$schedules['wpcpe_hourly'] = [
			'interval' => HOUR_IN_SECONDS,
			'display'  => esc_html__( 'Every Hour (Holdcrate)', 'holdcrate-for-woocommerce' ),
		];

		return $schedules;
	}

	/**
	 * Schedule the auto-release cron if not already scheduled.
	 */
	public function maybe_schedule_cron() {
		if ( ! wp_next_scheduled( 'wpcpe_auto_release' ) ) {
			wp_schedule_event( time(), 'wpcpe_hourly', 'wpcpe_auto_release' );
		}
	}

	/**
	 * Run auto-release: find products whose release date has passed and release them.
	 */
	public function run_auto_release() {
		$settings    = get_option( 'wpcpe_settings', [] );
		$auto_release = $settings['auto_release'] ?? 'yes';

		if ( 'yes' !== $auto_release ) {
			return;
		}

		$now = current_time( 'timestamp', true ); // UTC timestamp

		// Query all products with pre-order enabled and a release date in the past
		$args = [
			'post_type'      => [ 'product', 'product_variation' ],
			'post_status'    => 'publish',
			'posts_per_page' => - 1,
			'fields'         => 'ids',
			'meta_query'     => [
				'relation' => 'AND',
				[
					'key'   => '_wpcpe_enabled',
					'value' => 'yes',
				],
				[
					'key'     => '_wpcpe_released',
					'compare' => 'NOT EXISTS',
				],
				[
					'key'     => '_wpcpe_availability_date',
					'value'   => '',
					'compare' => '!=',
				],
			],
		];

		$product_ids = get_posts( $args );

		if ( empty( $product_ids ) ) {
			return;
		}

		foreach ( $product_ids as $product_id ) {
			$availability_date = get_post_meta( $product_id, '_wpcpe_availability_date', true );
			if ( empty( $availability_date ) ) {
				continue;
			}

			// Compare stored UTC datetime against current UTC time
			$release_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $availability_date, new DateTimeZone( 'UTC' ) );
			if ( $release_dt && $release_dt->getTimestamp() <= $now ) {
				Wpcpe_Product::release( $product_id );
			}
		}

		// Auto-release for per-variation mode: query product_variation posts directly
		$var_args = [
			'post_type'      => 'product_variation',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => [
				'relation' => 'AND',
				[
					'key'   => '_wpcpe_var_enabled',
					'value' => 'yes',
				],
				[
					'key'     => '_wpcpe_var_released',
					'compare' => 'NOT EXISTS',
				],
				[
					'key'     => '_wpcpe_var_availability_date',
					'value'   => '',
					'compare' => '!=',
				],
			],
		];

		$variation_ids = get_posts( $var_args );

		foreach ( $variation_ids as $var_id ) {
			// Only release if parent is in 'var' mode
			$variation      = wc_get_product( $var_id );
			$parent_id      = $variation ? $variation->get_parent_id() : 0;
			$parent_enabled = $parent_id ? get_post_meta( $parent_id, '_wpcpe_enabled', true ) : '';

			if ( 'var' !== $parent_enabled ) {
				continue;
			}

			$availability_date = get_post_meta( $var_id, '_wpcpe_var_availability_date', true );
			if ( empty( $availability_date ) ) {
				continue;
			}

			$release_dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $availability_date, new DateTimeZone( 'UTC' ) );
			if ( $release_dt && $release_dt->getTimestamp() <= $now ) {
				update_post_meta( $var_id, '_wpcpe_var_released', 'yes' );
				Wpcpe_Product::release( $var_id );
			}
		}
	}

	/**
	 * Enqueue frontend styles and scripts.
	 */
	public function enqueue_frontend() {
		if ( is_product() || is_cart() || is_checkout() || is_account_page() || is_shop() || is_product_category() || is_product_tag() ) {
			wp_enqueue_style( 'wpcpe-frontend', WPCPE_URI . 'assets/css/wpcpe-frontend.css', [], WPCPE_VERSION );

			// Enqueue JS for customer-local timezone date conversion
			wp_enqueue_script( 'wpcpe-frontend', WPCPE_URI . 'assets/js/wpcpe-frontend.js', [], WPCPE_VERSION, true );

			$settings = get_option( 'wpcpe_settings', [] );
			wp_localize_script( 'wpcpe-frontend', 'wpcpe_frontend', [
				'date_format'    => $settings['date_format'] ?? get_option( 'date_format', 'F j, Y' ),
				'show_countdown' => ( $settings['show_countdown'] ?? '' ) === 'yes' ? '1' : '0',
			] );
		}
	}
}
