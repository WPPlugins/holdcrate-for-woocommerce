<?php
/*
Plugin Name: Holdcrate for WooCommerce
Plugin URI: https://profiles.wordpress.org/wpclever/
Description: Allow customers to pre-order upcoming products with release date management and automated notifications.
Author: WPClever
Text Domain: holdcrate-for-woocommerce
Domain Path: /languages/
Requires Plugins: woocommerce
Version: 1.0.1
Requires at least: 5.9
Requires PHP: 7.4
WC requires at least: 3.0
WC tested up to: 11.3
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html
*/

defined( 'ABSPATH' ) || exit;

! defined( 'WPCPE_VERSION' ) && define( 'WPCPE_VERSION', '1.0.1' );
! defined( 'WPCPE_FILE' ) && define( 'WPCPE_FILE', __FILE__ );
! defined( 'WPCPE_URI' ) && define( 'WPCPE_URI', plugin_dir_url( __FILE__ ) );
! defined( 'WPCPE_DIR' ) && define( 'WPCPE_DIR', plugin_dir_path( __FILE__ ) );

// Keep this file compatible with old PHP versions so the requirement check below can always run.
if ( ! function_exists( 'wpcpe_activate' ) ) {
	register_activation_hook( __FILE__, 'wpcpe_activate' );
	register_deactivation_hook( __FILE__, 'wpcpe_deactivate' );

	/**
	 * Schedule a rewrite rules flush for the next request (prints nothing).
	 */
	function wpcpe_activate() {
		update_option( 'wpcpe_flush_rewrite_rules', 'yes' );
	}

	/**
	 * Remove the My Account endpoint rules.
	 */
	function wpcpe_deactivate() {
		delete_option( 'wpcpe_flush_rewrite_rules' );
		flush_rewrite_rules();
	}
}

if ( ! function_exists( 'wpcpe_init' ) ) {
	add_action( 'plugins_loaded', 'wpcpe_init', 11 );

	function wpcpe_init() {
		if ( version_compare( PHP_VERSION, '7.4', '<' ) ) {
			add_action( 'admin_notices', 'wpcpe_notice_php' );

			return null;
		}

		if ( ! function_exists( 'WC' ) || ! version_compare( WC()->version, '3.0', '>=' ) ) {
			add_action( 'admin_notices', 'wpcpe_notice_wc' );

			return null;
		}

		// Load includes (email classes are loaded lazily inside woocommerce_email_classes filter)
		require_once WPCPE_DIR . 'includes/class-wpcpe-data.php';      // Central data layer — load first
		require_once WPCPE_DIR . 'includes/class-wpcpe-inventory.php'; // Inventory limit module
		require_once WPCPE_DIR . 'includes/class-wpcpe-pricing.php';   // Pre-order pricing module
		require_once WPCPE_DIR . 'includes/class-wpcpe-product.php';
		require_once WPCPE_DIR . 'includes/class-wpcpe-cart.php';
		require_once WPCPE_DIR . 'includes/class-wpcpe-order.php';
		require_once WPCPE_DIR . 'includes/class-wpcpe-account.php';
		require_once WPCPE_DIR . 'includes/class-wpcpe-admin.php';
		require_once WPCPE_DIR . 'includes/class-wpcpe.php';

		return Wpcpe::instance();
	}
}

if ( ! function_exists( 'wpcpe_notice_php' ) ) {
	function wpcpe_notice_php() {
		?>
        <div class="notice notice-error">
            <p>
				<?php
				printf(
					/* translators: 1: plugin name, 2: required PHP version, 3: current PHP version */
					esc_html__( '%1$s requires PHP version %2$s or greater. You are running PHP version %3$s.', 'holdcrate-for-woocommerce' ),
					'<strong>Holdcrate</strong>',
					'7.4',
					esc_html( PHP_VERSION )
				);
				?>
            </p>
        </div>
		<?php
	}
}

if ( ! function_exists( 'wpcpe_notice_wc' ) ) {
	function wpcpe_notice_wc() {
		?>
        <div class="notice notice-error">
            <p>
				<?php
				printf(
					/* translators: 1: plugin name, 2: required WooCommerce version */
					esc_html__( '%1$s requires WooCommerce version %2$s or greater to be installed and active.', 'holdcrate-for-woocommerce' ),
					'<strong>Holdcrate</strong>',
					'3.0'
				);
				?>
            </p>
        </div>
		<?php
	}
}
