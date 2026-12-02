<?php
defined( 'ABSPATH' ) || exit;

/**
 * Admin interface for Holdcrate.
 * Handles: settings page, admin menu, enqueue, AJAX.
 */
class Wpcpe_Admin {

	/**
	 * Initialize admin hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', [ __CLASS__, 'admin_menu' ] );
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_assets' ] );
		add_action( 'admin_init', [ __CLASS__, 'register_settings' ] );

		// Product editor: enqueue admin JS for product data panel
		add_action( 'admin_enqueue_scripts', [ __CLASS__, 'enqueue_product_assets' ] );

		// Add settings link to plugins page
		add_filter( 'plugin_action_links', [ __CLASS__, 'action_links' ], 10, 2 );

		// Show pre-order state badge on product list
		add_filter( 'display_post_states', [ __CLASS__, 'display_post_states' ], 10, 2 );

		// Admin product list filters
		add_action( 'restrict_manage_posts', [ __CLASS__, 'restrict_manage_posts' ] );
		add_filter( 'request', [ __CLASS__, 'filter_products_list' ] );
	}

	/**
	 * Add Pre-Order / Released state badge on the admin product list.
	 *
	 * @param array   $post_states An array of post display states.
	 * @param WP_Post $post        The current post object.
	 * @return array
	 */
	public static function display_post_states( $post_states, $post ) {
		if ( 'product' !== $post->post_type ) {
			return $post_states;
		}

		$enabled  = get_post_meta( $post->ID, '_wpcpe_enabled', true );
		$released = get_post_meta( $post->ID, '_wpcpe_released', true );

		if ( ! in_array( $enabled, [ 'yes', 'var' ], true ) ) {
			return $post_states;
		}

		if ( 'var' === $enabled ) {
			// Per-variation mode: show badge only if at least one variation has a date set
			$has_var_date = get_posts( [
				'post_type'      => 'product_variation',
				'post_parent'    => $post->ID,
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => [
					'relation' => 'AND',
					[ 'key' => '_wpcpe_var_enabled', 'value' => 'yes' ],
					[ 'key' => '_wpcpe_var_availability_date', 'value' => '', 'compare' => '!=' ],
				],
			] );

			if ( $has_var_date ) {
				$post_states['wpcpe_pre_order'] = '<span style="color:#1e40af;background:#dbeafe;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;">' . esc_html__( 'Pre-Order (per variation)', 'holdcrate-for-woocommerce' ) . '</span>';
			}
		} elseif ( 'yes' === $released ) {
			$post_states['wpcpe_released'] = '<span style="color:#166534;background:#dcfce7;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;">' . esc_html__( 'Pre-Order Released', 'holdcrate-for-woocommerce' ) . '</span>';
		} else {
			// 'enabled' mode: only show badge if a release date is set
			$date = get_post_meta( $post->ID, '_wpcpe_availability_date', true );
			if ( ! empty( $date ) ) {
				$post_states['wpcpe_pre_order'] = '<span style="color:#92400e;background:#fef3c7;padding:1px 6px;border-radius:3px;font-size:11px;font-weight:600;">' . esc_html__( 'Pre-Order', 'holdcrate-for-woocommerce' ) . '</span>';
			}
		}

		return $post_states;
	}

	/**
	 * Register admin menu.
	 */
	public static function admin_menu() {
		add_menu_page(
			__( 'Holdcrate', 'holdcrate-for-woocommerce' ),
			__( 'Holdcrate', 'holdcrate-for-woocommerce' ),
			'manage_woocommerce',
			'wpcpe-settings',
			[ __CLASS__, 'render_settings_page' ]
		);
	}

	/**
	 * Enqueue settings page assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_assets( $hook ) {
		if ( 'toplevel_page_wpcpe-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style( 'wpcpe-admin', WPCPE_URI . 'assets/css/wpcpe-admin.css', [ 'woocommerce_admin_styles' ], WPCPE_VERSION );
		wp_enqueue_script( 'wpcpe-admin', WPCPE_URI . 'assets/js/wpcpe-admin.js', [ 'jquery' ], WPCPE_VERSION, true );
	}

	/**
	 * Enqueue product editor assets.
	 *
	 * @param string $hook Current admin page hook.
	 */
	public static function enqueue_product_assets( $hook ) {
		if ( ! in_array( $hook, [ 'post.php', 'post-new.php' ], true ) ) {
			return;
		}

		if ( 'product' !== get_post_type() ) {
			return;
		}

		wp_enqueue_style( 'wpcpe-admin', WPCPE_URI . 'assets/css/wpcpe-admin.css', [], WPCPE_VERSION );
		wp_enqueue_script( 'wpcpe-admin', WPCPE_URI . 'assets/js/wpcpe-admin.js', [ 'jquery' ], WPCPE_VERSION, true );

		wp_localize_script( 'wpcpe-admin', 'wpcpe_admin', [
			'ajax_url'   => admin_url( 'admin-ajax.php' ),
			'utc_offset' => (string) ( new DateTimeImmutable( 'now', wp_timezone() ) )->getOffset() / 3600,
			'i18n'       => [
				'pre_order'                => __( 'Pre-Order', 'holdcrate-for-woocommerce' ),
				'releasing'                => __( 'Releasing…', 'holdcrate-for-woocommerce' ),
				'release_confirm'          => __( 'Are you sure you want to release this product now? All pre-order customers will be notified immediately.', 'holdcrate-for-woocommerce' ),
				'release_variation_confirm' => __( 'Are you sure you want to release this variation now?', 'holdcrate-for-woocommerce' ),
				'release_success'          => __( 'Product released successfully! Customers have been notified.', 'holdcrate-for-woocommerce' ),
				'error'                    => __( 'An error occurred. Please try again.', 'holdcrate-for-woocommerce' ),
			],
		] );
	}

	/**
	 * Register plugin settings.
	 */
	public static function register_settings() {
		register_setting( 'wpcpe_settings_group', 'wpcpe_settings', [
			'sanitize_callback' => [ __CLASS__, 'sanitize_settings' ],
		] );
	}

	/**
	 * Sanitize settings on save.
	 *
	 * @param array $input Raw settings input.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$sanitized = [];

		$sanitized['button_text']       = sanitize_text_field( wp_unslash( $input['button_text'] ?? '' ) );
		$sanitized['badge_text']        = sanitize_text_field( wp_unslash( $input['badge_text'] ?? 'Pre-Order' ) );
		$sanitized['message']           = sanitize_textarea_field( wp_unslash( $input['message'] ?? '' ) );
		$sanitized['show_date']         = ! empty( $input['show_date'] ) ? 'yes' : 'no';
		$sanitized['show_countdown']    = ! empty( $input['show_countdown'] ) ? 'yes' : 'no';
		$sanitized['date_format']       = sanitize_text_field( wp_unslash( $input['date_format'] ?? get_option( 'date_format', 'F j, Y' ) ) );
		$sanitized['auto_release']      = ! empty( $input['auto_release'] ) ? 'yes' : 'no';
		$sanitized['notify_admin']      = ! empty( $input['notify_admin'] ) ? 'yes' : 'no';

		return $sanitized;
	}

	/**
	 * Add plugin settings links.
	 *
	 * @param array  $links Plugin action links.
	 * @param string $file  Plugin file basename.
	 * @return array
	 */
	public static function action_links( $links, $file ) {
		if ( plugin_basename( WPCPE_FILE ) === $file ) {
			array_unshift( $links, '<a href="' . admin_url( 'admin.php?page=wpcpe-settings' ) . '">' . esc_html__( 'Settings', 'holdcrate-for-woocommerce' ) . '</a>' );
		}

		return $links;
	}

	/* ─── Page Renderers ───────────────────────────────────────────────── */

	/**
	 * Render the shared page header with navigation.
	 *
	 * @param string $extra_buttons Optional HTML for action buttons.
	 */
	private static function render_header( $extra_buttons = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only settings page tab detection.
		$current_page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';

		$nav_items = [
			'wpcpe-settings' => esc_html__( 'Settings', 'holdcrate-for-woocommerce' ),
		];
		?>
        <div class="wrap wpcpe-wrap">
            <div class="wpcpe-settings-header">
                <div class="wpcpe-settings-header-inner">
                    <div class="wpcpe-header-left">
                        <div class="wpcpe-logo">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/>
                                <path d="M3 6h18"/>
                                <path d="M16 10a4 4 0 0 1-8 0"/>
                            </svg>
                        </div>
                        <div>
                            <h1>
								<?php echo esc_html__( 'Holdcrate for WooCommerce', 'holdcrate-for-woocommerce' ) . ' ' . esc_html( WPCPE_VERSION ); ?>
                            </h1>
                            <p class="wpcpe-tagline">
								<?php esc_html_e( 'Allow customers to pre-order upcoming products with release date management and automated notifications.', 'holdcrate-for-woocommerce' ); ?>
                            </p>
                        </div>
                    </div>
					<?php if ( $extra_buttons ) : ?>
                        <div class="wpcpe-header-actions"><?php echo wp_kses_post( $extra_buttons ); ?></div>
					<?php endif; ?>
                </div>
            </div>

            <div class="wpcpe-admin-nav">
                <div class="wpcpe-nav-container">
					<?php foreach ( $nav_items as $slug => $label ) : ?>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>"
                           class="wpcpe-nav-item <?php echo esc_attr( $current_page === $slug ? 'active' : '' ); ?>">
							<?php echo esc_html( $label ); ?>
                        </a>
					<?php endforeach; ?>
                    <a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product&wpcpe_filter=active' ) ); ?>"
                       class="wpcpe-nav-item">
						<?php esc_html_e( 'Pre-Order Products', 'holdcrate-for-woocommerce' ); ?>
                    </a>
                </div>
            </div>

            <div class="wpcpe-page-content">
		<?php
	}

	/**
	 * Render the shared page footer.
	 */
	private static function render_footer() {
		?>
            </div><!-- .wpcpe-page-content -->
        </div><!-- .wpcpe-wrap -->
		<?php
	}

	/**
	 * Render the settings page.
	 */
	public static function render_settings_page() {
		$settings = get_option( 'wpcpe_settings', [] );

		$defaults = [
			'button_text'      => __( 'Pre-Order Now', 'holdcrate-for-woocommerce' ),
			'badge_text'       => __( 'Pre-Order', 'holdcrate-for-woocommerce' ),
			'message'          => __( 'This product is available for pre-order. Expected release: {date}.', 'holdcrate-for-woocommerce' ),
			'show_date'        => 'yes',
			'show_countdown'   => 'no',
			'date_format'      => get_option( 'date_format', 'F j, Y' ),
			'auto_release'             => 'yes',
			'notify_admin'             => 'yes',
		];

		$settings = wp_parse_args( $settings, $defaults );

		self::render_header();
		include WPCPE_DIR . 'templates/admin/settings.php';
		self::render_footer();
	}

	/**
	 * Render filter dropdown in admin product list.
	 *
	 * @param string $post_type The current post type.
	 */
	public static function restrict_manage_posts( $post_type ) {
		if ( 'product' !== $post_type ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query filter option retrieval.
		$current = isset( $_GET['wpcpe_filter'] ) ? sanitize_text_field( wp_unslash( $_GET['wpcpe_filter'] ) ) : '';
		?>
		<select name="wpcpe_filter" id="wpcpe_filter">
			<option value=""><?php esc_html_e( 'All Pre-order Statuses', 'holdcrate-for-woocommerce' ); ?></option>
			<option value="active" <?php selected( $current, 'active' ); ?>><?php esc_html_e( 'Active Pre-orders', 'holdcrate-for-woocommerce' ); ?></option>
			<option value="released" <?php selected( $current, 'released' ); ?>><?php esc_html_e( 'Released Pre-orders', 'holdcrate-for-woocommerce' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Filter product query based on selected pre-order status.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public static function filter_products_list( $vars ) {
		global $pagenow;

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only query parameter check.
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! isset( $_GET['wpcpe_filter'] ) || empty( $_GET['wpcpe_filter'] ) ) {
			return $vars;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only context query.
		$post_type = $vars['post_type'] ?? ( isset( $_GET['post_type'] ) ? sanitize_text_field( wp_unslash( $_GET['post_type'] ) ) : '' );
		if ( 'product' === $post_type ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter state retrieval.
			$filter     = sanitize_text_field( wp_unslash( $_GET['wpcpe_filter'] ) );
			$meta_query = isset( $vars['meta_query'] ) ? (array) $vars['meta_query'] : [];

			if ( 'active' === $filter ) {
				$meta_query[] = [
					'relation' => 'AND',
					[
						'key'     => '_wpcpe_enabled',
						'value'   => [ 'yes', 'var' ],
						'compare' => 'IN',
					],
					[
						'relation' => 'OR',
						[
							'key'     => '_wpcpe_released',
							'value'   => 'yes',
							'compare' => '!=',
						],
						[
							'key'     => '_wpcpe_released',
							'compare' => 'NOT EXISTS',
						],
					],
				];
			} elseif ( 'released' === $filter ) {
				$meta_query[] = [
					'relation' => 'AND',
					[
						'key'     => '_wpcpe_enabled',
						'value'   => [ 'yes', 'var' ],
						'compare' => 'IN',
					],
					[
						'key'     => '_wpcpe_released',
						'value'   => 'yes',
						'compare' => '=',
					],
				];
			}

			$vars['meta_query'] = $meta_query;
		}

		return $vars;
	}
}
