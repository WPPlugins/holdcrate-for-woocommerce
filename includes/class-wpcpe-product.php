<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles product-level pre-order meta, product page display, and release logic.
 */
class Wpcpe_Product {

	/**
	 * Initialize hooks.
	 */
	public static function init() {
		// Product data tab in editor
		add_filter( 'woocommerce_product_data_tabs', [ __CLASS__, 'product_data_tabs' ] );
		add_action( 'woocommerce_product_data_panels', [ __CLASS__, 'product_data_panels' ] );
		add_action( 'woocommerce_process_product_meta', [ __CLASS__, 'save_product_meta' ] );

		// Variation pre-order settings
		add_action( 'woocommerce_product_after_variable_attributes', [ __CLASS__, 'variation_fields' ], 10, 3 );
		add_action( 'woocommerce_save_product_variation', [ __CLASS__, 'save_variation_meta' ], 10, 2 );

		// Frontend product page
		add_action( 'woocommerce_before_add_to_cart_button', [ __CLASS__, 'render_message' ] );
		add_filter( 'woocommerce_product_single_add_to_cart_text', [ __CLASS__, 'button_text' ], 10, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', [ __CLASS__, 'archive_button_text' ], 10, 2 );

		// Loop / archive: add badge after title
		add_action( 'woocommerce_after_shop_loop_item_title', [ __CLASS__, 'render_loop_badge' ], 8 );

		// Variation AJAX response: include pre-order data
		add_filter( 'woocommerce_available_variation', [ __CLASS__, 'variation_data' ], 10, 3 );

		// Admin: release product action on product edit page
		add_action( 'wp_ajax_wpcpe_release_product',   [ __CLASS__, 'ajax_release_product' ] );
		// Admin: release a single variation
		add_action( 'wp_ajax_wpcpe_release_variation', [ __CLASS__, 'ajax_release_variation' ] );

		// Stock bypass filters for pre-order products
		add_filter( 'woocommerce_is_purchasable', [ __CLASS__, 'force_purchasable' ], 10, 2 );
		add_filter( 'woocommerce_product_is_in_stock', [ __CLASS__, 'force_in_stock' ], 10, 2 );
		add_filter( 'woocommerce_product_backorders_allowed', [ __CLASS__, 'force_backorders' ], 10, 2 );
		add_filter( 'woocommerce_get_availability', [ __CLASS__, 'clean_backorder_message' ], 10, 2 );
	}

	/**
	 * Add Pre-Order tab to WooCommerce product data tabs.
	 *
	 * @param array $tabs Existing tabs.
	 * @return array
	 */
	public static function product_data_tabs( $tabs ) {
		$tabs['wpcpe_pre_order'] = [
			'label'    => esc_html__( 'Pre-Order', 'holdcrate-for-woocommerce' ),
			'target'   => 'wpcpe_product_data',
			'class'    => [ 'hide_if_external' ],
			'priority' => 62,
		];

		return $tabs;
	}

	/**
	 * Render Pre-Order data panel on product edit screen.
	 */
	public static function product_data_panels() {
		global $post;

		$product_id  = $post->ID;
		$product     = wc_get_product( $product_id );
		$is_variable = $product && $product->is_type( 'variable' );

		// _wpcpe_enabled stores: 'no' | 'yes' | 'var'
		$enabled           = get_post_meta( $product_id, '_wpcpe_enabled', true ) ?: 'no';
		$released          = get_post_meta( $product_id, '_wpcpe_released', true ) === 'yes';
		$availability_date = get_post_meta( $product_id, '_wpcpe_availability_date', true ) ?: '';
		$button_text       = get_post_meta( $product_id, '_wpcpe_button_text', true ) ?: '';
		$message           = get_post_meta( $product_id, '_wpcpe_message', true ) ?: '';

		// Premium: pricing & inventory
		$pricing_data   = Wpcpe_Data::get_pricing_data( $product_id );
		$price_mode     = $pricing_data['mode'];
		$price_value    = $pricing_data['value'];
		$inventory_data = Wpcpe_Data::get_inventory_data( $product_id );
		$max_qty        = $inventory_data['limit'];
		$sold_qty       = $inventory_data['sold'];

		// Map stored value to UI mode
		if ( 'yes' === $enabled ) {
			$mode = 'enabled';
		} elseif ( 'var' === $enabled ) {
			$mode = 'per_variation';
		} else {
			$mode = 'disabled';
		}

		// Format date for datetime-local input
		$date_value = '';
		if ( $availability_date ) {
			$dt         = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $availability_date, new DateTimeZone( 'UTC' ) );
			$date_value = $dt ? $dt->setTimezone( wp_timezone() )->format( 'Y-m-d\TH:i' ) : '';
		}
		?>
        <div id="wpcpe_product_data" class="panel woocommerce_options_panel wpcpe-product-panel">
            <div class="options_group wpcpe-options-group">

                <!-- Mode selector row -->
                <div class="wpcpe-row">
                    <div class="wpcpe-th"><?php esc_html_e( 'Pre-Order', 'holdcrate-for-woocommerce' ); ?></div>
                    <div class="wpcpe-td">
                        <span class="wpcpe-radio-group">

                            <label class="wpcpe-radio-label">
                                <input type="radio" name="_wpcpe_mode" value="disabled"
                                       <?php checked( $mode, 'disabled' ); ?> />
                                <?php esc_html_e( 'Disable', 'holdcrate-for-woocommerce' ); ?>
                            </label>

                            <label class="wpcpe-radio-label">
                                <input type="radio" name="_wpcpe_mode" value="enabled"
                                       <?php checked( $mode, 'enabled' ); ?> />
                                <span class="wpcpe-mode-enable-label"
                                      data-label-simple="<?php esc_attr_e( 'Enable', 'holdcrate-for-woocommerce' ); ?>"
                                      data-label-variable="<?php esc_attr_e( 'Enable for all variations', 'holdcrate-for-woocommerce' ); ?>">
                                    <?php echo esc_html( $is_variable
                                        ? __( 'Enable for all variations', 'holdcrate-for-woocommerce' )
                                        : __( 'Enable', 'holdcrate-for-woocommerce' ) ); ?>
                                </span>
                            </label>

                            <!-- Always in DOM; JS shows only for variable products -->
                            <label class="wpcpe-radio-label wpcpe-radio-per-variation"<?php echo ! $is_variable ? ' style="display:none"' : ''; ?>>
                                <input type="radio" name="_wpcpe_mode" value="per_variation"
                                       <?php checked( $mode, 'per_variation' ); ?> />
                                <?php esc_html_e( 'Enable per variation', 'holdcrate-for-woocommerce' ); ?>
                            </label>

                        </span>
                    </div>
                </div>

				<?php if ( 'enabled' === $mode && $released ) : ?>
                <!-- Released notice (only when actually released) -->
                <div class="wpcpe-row wpcpe-released-notice">
                    <div class="wpcpe-th"></div>
                    <div class="wpcpe-td">
                        <span class="wpcpe-released-badge">✓ <?php esc_html_e( 'Released', 'holdcrate-for-woocommerce' ); ?></span>
                        <span class="wpcpe-released-hint">
                            <?php esc_html_e( 'To start a new pre-order cycle: set a new future Release Date below and save the product.', 'holdcrate-for-woocommerce' ); ?>
                        </span>
                    </div>
                </div>
			<?php endif; ?>

                <!-- Per-variation info notice — always in DOM, JS toggles visibility -->
                <div class="wpcpe-row wpcpe-row-variation-info"<?php echo 'per_variation' !== $mode ? ' style="display:none"' : ''; ?>>
                    <div class="wpcpe-th"></div>
                    <div class="wpcpe-td">
                        <div class="wpcpe-variation-mode-info">
                            <span class="dashicons dashicons-info-outline"></span>
                            <?php esc_html_e( 'Pre-order is configured individually for each variation. Expand the Variations tab to set release dates. Button Text and Product Message use the global settings.', 'holdcrate-for-woocommerce' ); ?>
                        </div>
                    </div>
                </div>

                <!-- Fields shown only in "enabled" mode -->
                <div class="wpcpe-fields-if-enabled"<?php echo 'enabled' !== $mode ? ' style="display:none"' : ''; ?>>

					<?php
					$now     = new DateTimeImmutable( 'now', wp_timezone() );
					$tz_name = wp_timezone()->getName();
					?>

                    <!-- Release Date -->
                    <div class="wpcpe-row">
                        <div class="wpcpe-th"><?php esc_html_e( 'Release Date', 'holdcrate-for-woocommerce' ); ?></div>
                        <div class="wpcpe-td">
                            <input type="datetime-local" id="wpcpe_availability_date"
                                   name="_wpcpe_availability_date"
                                   value="<?php echo esc_attr( $date_value ); ?>" />
                            <span class="wpcpe-desc">
                                <?php esc_html_e( 'The date and time when the product will be available. Leave empty for no scheduled release.', 'holdcrate-for-woocommerce' ); ?>
                            </span>
                            <span class="wpcpe-desc wpcpe-desc--muted">
                                <?php
                                printf(
                                    /* translators: 1: current datetime, 2: timezone name */
                                    esc_html__( 'Current site time: %1$s (%2$s)', 'holdcrate-for-woocommerce' ),
                                    '<strong id="wpcpe-current-time">' . esc_html( $now->format( 'Y-m-d H:i:s' ) ) . '</strong>',
                                    esc_html( $tz_name )
                                );
                                ?>
                            </span>
                        </div>
                    </div>

                    <!-- Button Text -->
                    <div class="wpcpe-row">
                        <div class="wpcpe-th"><?php esc_html_e( 'Button Text', 'holdcrate-for-woocommerce' ); ?></div>
                        <div class="wpcpe-td">
                            <input type="text" id="wpcpe_button_text" name="_wpcpe_button_text"
                                   value="<?php echo esc_attr( $button_text ); ?>"
                                   placeholder="<?php echo esc_attr( self::get_setting( 'button_text', __( 'Pre-Order Now', 'holdcrate-for-woocommerce' ) ) ); ?>" />
                            <span class="wpcpe-desc">
                                <?php esc_html_e( 'Overrides the global button text. Leave empty to use global setting.', 'holdcrate-for-woocommerce' ); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Product Message -->
                    <div class="wpcpe-row">
                        <div class="wpcpe-th"><?php esc_html_e( 'Product Message', 'holdcrate-for-woocommerce' ); ?></div>
                        <div class="wpcpe-td">
                            <textarea id="wpcpe_message" name="_wpcpe_message" rows="3"
                                      placeholder="<?php echo esc_attr( self::get_setting( 'message', __( 'This product is available for pre-order.', 'holdcrate-for-woocommerce' ) ) ); ?>"><?php echo esc_textarea( $message ); ?></textarea>
                            <span class="wpcpe-desc">
                                <?php esc_html_e( 'Message displayed on the product page. Use {date} as a placeholder for the release date.', 'holdcrate-for-woocommerce' ); ?>
                            </span>
                        </div>
                    </div>

					<!-- Inventory Limit -->
                    <div class="wpcpe-row">
                        <div class="wpcpe-th"><?php esc_html_e( 'Pre-Order Limit', 'holdcrate-for-woocommerce' ); ?></div>
                        <div class="wpcpe-td">
                            <input type="number" name="_wpcpe_max_quantity" id="wpcpe_max_quantity"
                                   value="<?php echo esc_attr( $max_qty ); ?>"
                                   min="0" step="1" style="width:100px" />
                            <span class="wpcpe-desc">
                                <?php
                                if ( $max_qty > 0 ) {
                                    printf(
                                        /* translators: 1: sold count, 2: limit */
                                        esc_html__( '0 = unlimited. Currently %1$d / %2$d pre-orders placed.', 'holdcrate-for-woocommerce' ),
                                        absint( $sold_qty ),
                                        absint( $max_qty )
                                    );
                                } else {
                                    esc_html_e( '0 = unlimited.', 'holdcrate-for-woocommerce' );
                                }
                                ?>
                            </span>
                        </div>
                    </div>

                    <!-- Pre-Order Price Adjustment -->
                    <div class="wpcpe-row">
                        <div class="wpcpe-th"><?php esc_html_e( 'Pre-Order Price', 'holdcrate-for-woocommerce' ); ?></div>
                        <div class="wpcpe-td">
                            <div class="wpcpe-price-row">
                                <select name="_wpcpe_price_mode" id="wpcpe_price_mode" class="wpcpe-price-mode-select">
                                    <option value="none" <?php selected( $price_mode, 'none' ); ?>><?php esc_html_e( 'No adjustment', 'holdcrate-for-woocommerce' ); ?></option>
                                    <option value="percent_discount" <?php selected( $price_mode, 'percent_discount' ); ?>><?php esc_html_e( '% Discount', 'holdcrate-for-woocommerce' ); ?></option>
                                    <option value="fixed_discount" <?php selected( $price_mode, 'fixed_discount' ); ?>><?php esc_html_e( 'Fixed Discount', 'holdcrate-for-woocommerce' ); ?></option>
                                    <option value="percent_increase" <?php selected( $price_mode, 'percent_increase' ); ?>><?php esc_html_e( '% Increase', 'holdcrate-for-woocommerce' ); ?></option>
                                    <option value="fixed_increase" <?php selected( $price_mode, 'fixed_increase' ); ?>><?php esc_html_e( 'Fixed Increase', 'holdcrate-for-woocommerce' ); ?></option>
                                </select>
                                <input type="number" name="_wpcpe_price_value" id="wpcpe_price_value"
                                       class="wpcpe-price-value-input"
                                       value="<?php echo esc_attr( $price_value ); ?>"
                                       min="0" step="0.01" style="width:90px"
                                       placeholder="0" />
                                <span class="wpcpe-price-preview" id="wpcpe_price_preview"></span>
                            </div>
                            <span class="wpcpe-desc">
                                <?php esc_html_e( 'Adjust the product price during the pre-order period. Applied at runtime — no data is permanently changed.', 'holdcrate-for-woocommerce' ); ?>
                            </span>
                        </div>
                    </div>

					<?php if ( ! $released && 'enabled' === $mode ) : ?>
                    <!-- Manual Release -->
                    <div class="wpcpe-row">
                        <div class="wpcpe-th"><?php esc_html_e( 'Manual Release', 'holdcrate-for-woocommerce' ); ?></div>
                        <div class="wpcpe-td">
                            <button type="button" class="button wpcpe-btn-release"
                                    data-product-id="<?php echo esc_attr( $product_id ); ?>"
                                    data-nonce="<?php echo esc_attr( wp_create_nonce( 'wpcpe-release-' . $product_id ) ); ?>">
								<?php esc_html_e( 'Release Now', 'holdcrate-for-woocommerce' ); ?>
                            </button>
                            <span class="wpcpe-desc">
                                <?php esc_html_e( 'Immediately release this product and notify all pre-order customers.', 'holdcrate-for-woocommerce' ); ?>
                            </span>
                        </div>
                    </div>
					<?php endif; ?>

                </div><!-- .wpcpe-fields-if-enabled -->

            </div>
        </div>
		<?php
	}


	/**
	 * Save product pre-order meta.
	 *
	 * @param int $post_id Product ID.
	 */
	public static function save_product_meta( $post_id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified by WooCommerce in the edit product screen.
		$mode = sanitize_key( wp_unslash( $_POST['_wpcpe_mode'] ?? 'disabled' ) );

		switch ( $mode ) {
			case 'enabled':
				$enabled = 'yes';
				break;
			case 'per_variation':
				$enabled = 'var';
				break;
			default:
				$enabled = 'no';
				break;
		}

		update_post_meta( $post_id, '_wpcpe_enabled', $enabled );

		// Convert datetime-local value (site local time) to UTC for storage
		$raw_date = sanitize_text_field( wp_unslash( $_POST['_wpcpe_availability_date'] ?? '' ) );
		if ( $raw_date ) {
			$dt     = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $raw_date, wp_timezone() );
			$utc_dt = $dt ? $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
			update_post_meta( $post_id, '_wpcpe_availability_date', $utc_dt );

			// Auto-reset the released flag when a new future release date is set while pre-order is enabled.
			if ( 'yes' === $enabled && $dt ) {
				$now_utc = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
				if ( $dt->setTimezone( new DateTimeZone( 'UTC' ) ) > $now_utc ) {
					delete_post_meta( $post_id, '_wpcpe_released' );
				}
			}
		} else {
			update_post_meta( $post_id, '_wpcpe_availability_date', '' );
		}

		update_post_meta( $post_id, '_wpcpe_button_text', sanitize_text_field( wp_unslash( $_POST['_wpcpe_button_text'] ?? '' ) ) );
		update_post_meta( $post_id, '_wpcpe_message',     sanitize_textarea_field( wp_unslash( $_POST['_wpcpe_message'] ?? '' ) ) );

		// Premium: inventory limit
		$max_qty = isset( $_POST['_wpcpe_max_quantity'] ) ? absint( wp_unslash( $_POST['_wpcpe_max_quantity'] ) ) : 0;
		update_post_meta( $post_id, '_wpcpe_max_quantity', $max_qty );
		Wpcpe_Data::invalidate_count_cache( $post_id );

		// Premium: pricing adjustment
		$allowed_price_modes = [ 'none', 'percent_discount', 'fixed_discount', 'percent_increase', 'fixed_increase' ];
		$price_mode          = sanitize_key( wp_unslash( $_POST['_wpcpe_price_mode'] ?? 'none' ) );
		$price_mode          = in_array( $price_mode, $allowed_price_modes, true ) ? $price_mode : 'none';
		$price_value         = max( 0, (float) ( isset( $_POST['_wpcpe_price_value'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpcpe_price_value'] ) ) : 0 ) );

		update_post_meta( $post_id, '_wpcpe_price_mode',  $price_mode );
		update_post_meta( $post_id, '_wpcpe_price_value', $price_value );

		// Flush variation price cache so pricing changes appear immediately
		if ( 'var' === $enabled ) {
			delete_transient( 'wc_var_prices_' . $post_id );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Render variation-level pre-order fields.
	 *
	 * @param int     $loop           Variation loop index.
	 * @param array   $variation_data Variation data.
	 * @param WP_Post $variation      Variation post.
	 */
	public static function variation_fields( $loop, $variation_data, $variation ) {
		$product        = wc_get_product( $variation->post_parent );
		$product_id     = $product ? $product->get_id() : 0;
		$parent_enabled = $product ? get_post_meta( $product_id, '_wpcpe_enabled', true ) : 'no';

		// Always render — JS will toggle visibility based on the mode radio
		$variation_id      = $variation->ID;
		$enabled           = get_post_meta( $variation_id, '_wpcpe_var_enabled', true ) ?: 'no';
		$released          = get_post_meta( $variation_id, '_wpcpe_var_released', true ) === 'yes';
		$availability_date = get_post_meta( $variation_id, '_wpcpe_var_availability_date', true ) ?: '';

		// Premium: per-variation pricing & inventory
		$var_pricing   = Wpcpe_Data::get_pricing_data( $variation_id, true );
		$var_inventory = Wpcpe_Data::get_inventory_data( $variation_id, true );
		$var_price_mode  = $var_pricing['mode'];
		$var_price_value = $var_pricing['value'];
		$var_max_qty     = $var_inventory['limit'];
		$var_sold_qty    = $var_inventory['sold'];

		// Convert stored UTC to site local time for datetime-local input
		$date_value = '';
		if ( $availability_date ) {
			$dt         = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $availability_date, new DateTimeZone( 'UTC' ) );
			$date_value = $dt ? $dt->setTimezone( wp_timezone() )->format( 'Y-m-d\\TH:i' ) : '';
		}

		$now     = new DateTimeImmutable( 'now', wp_timezone() );
		$tz_name = wp_timezone()->getName();

		// Initial visibility: hidden unless parent is already in 'var' mode
		$is_var_mode = ( 'var' === $parent_enabled );
		?>
        <div class="form-row form-row-full wpcpe-variation-settings" data-product-id="<?php echo esc_attr( $product_id ); ?>" style="<?php echo esc_attr( $is_var_mode ? '' : 'display:none' ); ?>">
            <label><?php esc_html_e( 'Holdcrate', 'holdcrate-for-woocommerce' ); ?></label>
            <div class="wpcpe-variation-wrap">

				<?php if ( $released ) : ?>
                <div class="wpcpe-released-notice wpcpe-var-released-notice">
                    <span class="wpcpe-released-badge">&#10003; <?php esc_html_e( 'Released', 'holdcrate-for-woocommerce' ); ?></span>
                    <span class="wpcpe-released-hint">
                        <?php esc_html_e( 'To start a new pre-order cycle: set a new future Release Date and save.', 'holdcrate-for-woocommerce' ); ?>
                    </span>
                </div>
				<?php endif; ?>

                <!-- Enable checkbox -->
                <p class="form-field form-row">
                    <label>
                        <input type="checkbox" name="wpcpe_var_enabled[<?php echo esc_attr( $loop ); ?>]"
                               value="yes" <?php checked( $enabled, 'yes' ); ?> />
						<?php esc_html_e( 'Enable Pre-Order for this variation', 'holdcrate-for-woocommerce' ); ?>
                    </label>
                </p>

                <!-- Release Date -->
                <p class="form-field form-row wpcpe-var-field-if-enabled"<?php echo 'yes' !== $enabled ? ' style="display:none"' : ''; ?>>
                    <label><?php esc_html_e( 'Release Date', 'holdcrate-for-woocommerce' ); ?></label>
                    <input type="datetime-local"
                           name="wpcpe_var_availability_date[<?php echo esc_attr( $loop ); ?>]"
                           value="<?php echo esc_attr( $date_value ); ?>" />
                    <span class="description">
                        <?php
                        printf(
                            /* translators: 1: current datetime, 2: timezone name */
                            esc_html__( 'Current site time: %1$s (%2$s)', 'holdcrate-for-woocommerce' ),
                            '<strong>' . esc_html( $now->format( 'Y-m-d H:i:s' ) ) . '</strong>',
                            esc_html( $tz_name )
                        );
                        ?>
                    </span>
                </p>

                <!-- Release Now button (only when enabled and not yet released) -->
				<?php if ( 'yes' === $enabled && ! $released ) : ?>
                <p class="form-field form-row wpcpe-var-field-if-enabled">
                    <label><?php esc_html_e( 'Manual Release', 'holdcrate-for-woocommerce' ); ?></label>
                    <button type="button" class="button wpcpe-btn-release-variation"
                            data-variation-id="<?php echo esc_attr( $variation_id ); ?>"
                            data-nonce="<?php echo esc_attr( wp_create_nonce( 'wpcpe-release-var-' . $variation_id ) ); ?>">
						<?php esc_html_e( 'Release Now', 'holdcrate-for-woocommerce' ); ?>
                    </button>
                    <span class="description">
                        <?php esc_html_e( 'Immediately release this variation and notify customers who pre-ordered it.', 'holdcrate-for-woocommerce' ); ?>
                    </span>
                </p>
				<?php endif; ?>

                <!-- Inventory Limit (variation) -->
                <p class="form-field form-row wpcpe-var-field-if-enabled"<?php echo 'yes' !== $enabled ? ' style="display:none"' : ''; ?>>
                    <label><?php esc_html_e( 'Pre-Order Limit', 'holdcrate-for-woocommerce' ); ?></label>
                    <input type="number" name="wpcpe_var_max_quantity[<?php echo esc_attr( $loop ); ?>]"
                           value="<?php echo esc_attr( $var_max_qty ); ?>"
                           min="0" step="1" style="width:80px" />
                    <span class="description">
                        <?php
                        if ( $var_max_qty > 0 ) {
                            printf(
                                /* translators: 1: sold count, 2: limit */
                                esc_html__( '0 = unlimited. Currently %1$d / %2$d placed.', 'holdcrate-for-woocommerce' ),
                                absint( $var_sold_qty ),
                                absint( $var_max_qty )
                            );
                        } else {
                            esc_html_e( '0 = unlimited.', 'holdcrate-for-woocommerce' );
                        }
                        ?>
                    </span>
                </p>

                <!-- Pre-Order Price (variation) -->
                <p class="form-field form-row wpcpe-var-field-if-enabled"<?php echo 'yes' !== $enabled ? ' style="display:none"' : ''; ?>>
                    <label><?php esc_html_e( 'Pre-Order Price', 'holdcrate-for-woocommerce' ); ?></label>
                    <select name="wpcpe_var_price_mode[<?php echo esc_attr( $loop ); ?>]" class="wpcpe-price-mode-select">
                        <option value="none" <?php selected( $var_price_mode, 'none' ); ?>><?php esc_html_e( 'Inherit / No adjustment', 'holdcrate-for-woocommerce' ); ?></option>
                        <option value="percent_discount" <?php selected( $var_price_mode, 'percent_discount' ); ?>><?php esc_html_e( '% Discount', 'holdcrate-for-woocommerce' ); ?></option>
                        <option value="fixed_discount" <?php selected( $var_price_mode, 'fixed_discount' ); ?>><?php esc_html_e( 'Fixed Discount', 'holdcrate-for-woocommerce' ); ?></option>
                        <option value="percent_increase" <?php selected( $var_price_mode, 'percent_increase' ); ?>><?php esc_html_e( '% Increase', 'holdcrate-for-woocommerce' ); ?></option>
                        <option value="fixed_increase" <?php selected( $var_price_mode, 'fixed_increase' ); ?>><?php esc_html_e( 'Fixed Increase', 'holdcrate-for-woocommerce' ); ?></option>
                    </select>
                    <input type="number" name="wpcpe_var_price_value[<?php echo esc_attr( $loop ); ?>]"
                           class="wpcpe-price-value-input"
                           value="<?php echo esc_attr( $var_price_value ); ?>"
                           min="0" step="0.01" style="width:80px" placeholder="0" />
                </p>

                <input type="hidden" name="wpcpe_var_id[<?php echo esc_attr( $loop ); ?>]"
                       value="<?php echo esc_attr( $variation_id ); ?>" />

            </div><!-- .wpcpe-variation-wrap -->
        </div><!-- .wpcpe-variation-settings -->
		<?php
	}


	/**
	 * Save variation pre-order meta.
	 *
	 * @param int $variation_id Variation post ID.
	 * @param int $loop         Loop index.
	 */
	public static function save_variation_meta( $variation_id, $loop ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified by WooCommerce when saving variation data.
		$enabled = isset( $_POST['wpcpe_var_enabled'][ $loop ] ) ? 'yes' : 'no';
		update_post_meta( $variation_id, '_wpcpe_var_enabled', $enabled );

		$raw_date = sanitize_text_field( wp_unslash( $_POST['wpcpe_var_availability_date'][ $loop ] ?? '' ) );
		if ( $raw_date ) {
			$dt     = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i', $raw_date, wp_timezone() );
			$utc_dt = $dt ? $dt->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' ) : '';
			update_post_meta( $variation_id, '_wpcpe_var_availability_date', $utc_dt );

			// Auto-reset the variation released flag when a new future date is saved
			if ( 'yes' === $enabled && $dt ) {
				$now_utc = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
				if ( $dt->setTimezone( new DateTimeZone( 'UTC' ) ) > $now_utc ) {
					delete_post_meta( $variation_id, '_wpcpe_var_released' );
				}
			}
		} else {
			update_post_meta( $variation_id, '_wpcpe_var_availability_date', '' );
		}

		// Premium: variation inventory limit
		$var_max_qty = isset( $_POST['wpcpe_var_max_quantity'][ $loop ] ) ? absint( wp_unslash( $_POST['wpcpe_var_max_quantity'][ $loop ] ) ) : 0;
		update_post_meta( $variation_id, '_wpcpe_var_max_quantity', $var_max_qty );
		Wpcpe_Data::invalidate_count_cache( $variation_id );

		// Premium: variation pricing
		$allowed_price_modes = [ 'none', 'percent_discount', 'fixed_discount', 'percent_increase', 'fixed_increase' ];
		$var_price_mode      = sanitize_key( wp_unslash( $_POST['wpcpe_var_price_mode'][ $loop ] ?? 'none' ) );
		$var_price_mode      = in_array( $var_price_mode, $allowed_price_modes, true ) ? $var_price_mode : 'none';
		$var_price_value     = max( 0, (float) ( isset( $_POST['wpcpe_var_price_value'][ $loop ] ) ? sanitize_text_field( wp_unslash( $_POST['wpcpe_var_price_value'][ $loop ] ) ) : 0 ) );

		update_post_meta( $variation_id, '_wpcpe_var_price_mode',  $var_price_mode );
		update_post_meta( $variation_id, '_wpcpe_var_price_value', $var_price_value );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Include per-variation pre-order data in AJAX variation response.
	 *
	 * @param array                $data      Variation data array.
	 * @param WC_Product_Variable  $product   Parent product.
	 * @param WC_Product_Variation $variation Variation object.
	 * @return array
	 */
	public static function variation_data( $data, $product, $variation ) {
		$parent_enabled = get_post_meta( $product->get_id(), '_wpcpe_enabled', true );

		if ( 'var' !== $parent_enabled ) {
			return $data;
		}

		$var_id      = $variation->get_id();
		$enabled     = get_post_meta( $var_id, '_wpcpe_var_enabled', true );
		$released    = get_post_meta( $var_id, '_wpcpe_var_released', true );
		$is_preorder = ( 'yes' === $enabled && 'yes' !== $released );

		// Button text: variation-level → product-level → global setting
		$btn_text = get_post_meta( $var_id, '_wpcpe_button_text', true );
		if ( empty( $btn_text ) ) {
			$btn_text = get_post_meta( $product->get_id(), '_wpcpe_button_text', true );
		}
		if ( empty( $btn_text ) ) {
			$btn_text = self::get_setting( 'button_text', __( 'Pre-Order Now', 'holdcrate-for-woocommerce' ) );
		}

		$data['wpcpe_is_preorder'] = $is_preorder;
		$data['wpcpe_button_text'] = $is_preorder ? $btn_text : '';
		$data['wpcpe_notice_html'] = $is_preorder
			? self::build_variation_notice_html( $var_id, $product )
			: '';

		return $data;
	}

	/**
	 * Build the complete inner HTML for .wpcpe-product-notice for a pre-order variation.
	 * Called by variation_data() to pass a single HTML blob to JS.
	 *
	 * @param int                 $var_id  Variation ID.
	 * @param WC_Product_Variable $product Parent product.
	 * @return string Safe HTML string.
	 */
	private static function build_variation_notice_html( $var_id, $product ) {
		$badge_text = self::get_setting( 'badge_text', __( 'Pre-Order', 'holdcrate-for-woocommerce' ) );

		// Message: variation → product → global (with {date} placeholder support)
		$message = get_post_meta( $var_id, '_wpcpe_var_message', true );
		if ( empty( $message ) ) {
			$message = get_post_meta( $product->get_id(), '_wpcpe_message', true );
		}
		if ( empty( $message ) ) {
			$message = self::get_setting( 'message', __( 'This product is available for pre-order.', 'holdcrate-for-woocommerce' ) );
		}

		// Release date
		$raw_date = get_post_meta( $var_id, '_wpcpe_var_availability_date', true );
		$utc_iso  = $raw_date ? self::get_utc_iso( $raw_date ) : '';
		$date_str = $raw_date ? self::format_date( $raw_date ) : '';

		// Replace {date} placeholder in message
		if ( $utc_iso ) {
			$time_el  = '<time class="wpcpe-local-time" datetime="' . esc_attr( $utc_iso ) . '">' . esc_html( $date_str ) . '</time>';
			$message  = str_replace( '{date}', $time_el, $message );
		} else {
			$message = str_replace( '{date}', __( 'TBD', 'holdcrate-for-woocommerce' ), $message );
		}

		// Build HTML
		$html  = '<span class="wpcpe-notice-header">';
		$html .= '<span class="wpcpe-badge">' . esc_html( $badge_text ) . '</span>';
		$html .= '<span class="wpcpe-notice-text">' . wp_kses_post( $message ) . '</span>';
		$html .= '</span>';

		if ( $utc_iso ) {
			$settings  = get_option( 'wpcpe_settings', [] );
			$show_date = $settings['show_date'] ?? 'yes';

			if ( 'yes' === $show_date ) {
				$html .= '<span class="wpcpe-release-date">';
				$html .= '<span class="wpcpe-notice-icon">📅</span>';
				$html .= sprintf(
					/* translators: %s: formatted release date */
					esc_html__( 'Expected: %s', 'holdcrate-for-woocommerce' ),
					'<strong><time class="wpcpe-local-time" datetime="' . esc_attr( $utc_iso ) . '">' . esc_html( $date_str ) . '</time></strong>'
				);
				$html .= '</span>';
			}
		}

		// Price badge (if configured)
		$price_badge = Wpcpe_Pricing::get_notice_html( $var_id );
		if ( $price_badge ) {
			$html .= $price_badge;
		}

		// Slots notice (if applicable)
		$slots_notice = Wpcpe_Inventory::get_notice_html( $var_id );
		if ( $slots_notice ) {
			$html .= $slots_notice;
		}

		return apply_filters( 'wpcpe_variation_notice_html', $html, $var_id, $product->get_id() );
	}



	/**
	 * Render pre-order message on single product page.
	 *
	 * For variable products in 'var' mode: always render a hidden container so JS
	 * can populate and show it dynamically when a pre-order variation is selected.
	 */
	public static function render_message() {
		global $product;

		if ( ! $product ) {
			return;
		}

		$product_id     = $product->get_id();
		$parent_enabled = '';

		// For variable products in 'var' mode: render hidden container for JS
		if ( $product->is_type( 'variable' ) ) {
			$parent_enabled = get_post_meta( $product_id, '_wpcpe_enabled', true );

			if ( 'var' === $parent_enabled ) {
				echo '<div class="wpcpe-product-notice" style="display:none" data-wpcpe-var-mode="1"></div>';
				return;
			}

			// For variable products NOT in var mode: skip (handled as simple)
			if ( 'yes' !== $parent_enabled ) {
				return;
			}
		}

		// Simple products / variable products with product-level pre-order
		if ( ! self::is_pre_order( $product_id ) ) {
			return;
		}

		$settings = get_option( 'wpcpe_settings', [] );
		$show_date  = $settings['show_date'] ?? 'yes';
		$badge_text = self::get_setting( 'badge_text', __( 'Pre-Order', 'holdcrate-for-woocommerce' ) );

		// Always resolve release date — needed for {date} placeholder even when show_date=no
		$raw_date = '';
		if ( $product->is_type( 'variation' ) ) {
			$parent_id      = $product->get_parent_id();
			$parent_enabled = get_post_meta( $parent_id, '_wpcpe_enabled', true );

			if ( 'var' === $parent_enabled ) {
				$raw_date = get_post_meta( $product->get_id(), '_wpcpe_var_availability_date', true );
			} else {
				$raw_date = get_post_meta( $parent_id, '_wpcpe_availability_date', true );
			}
		} else {
			$raw_date = get_post_meta( $product->get_id(), '_wpcpe_availability_date', true );
		}

		$date_str       = $raw_date ? self::format_date( $raw_date ) : '';
		$utc_iso        = $raw_date ? self::get_utc_iso( $raw_date ) : '';
		$show_date_line = ( 'yes' === $show_date && $raw_date !== '' );

		$message = get_post_meta( $product->get_id(), '_wpcpe_message', true );
		if ( empty( $message ) ) {
			$message = self::get_setting( 'message', __( 'This product is available for pre-order.', 'holdcrate-for-woocommerce' ) );
		}

		// Replace {date} placeholder: use <time> element so JS can localise for the customer
		if ( $raw_date ) {
			$placeholder = '<time class="wpcpe-local-time" datetime="' . esc_attr( $utc_iso ) . '">' . esc_html( $date_str ) . '</time>';
			$message     = str_replace( '{date}', $placeholder, $message );
		} else {
			$message = str_replace( '{date}', __( 'TBD', 'holdcrate-for-woocommerce' ), $message );
		}

		$message = apply_filters( 'wpcpe_availability_message', $message, $product->get_id() );
		?>
        <div class="wpcpe-product-notice">
            <span class="wpcpe-notice-header">
                <span class="wpcpe-badge"><?php echo esc_html( $badge_text ); ?></span>
                <span class="wpcpe-notice-text"><?php echo wp_kses_post( $message ); ?></span>
            </span>
			<?php if ( $show_date_line ) : ?>
                <span class="wpcpe-release-date">
                    <span class="wpcpe-notice-icon">📅</span>
                    <?php
                    $time_el = '<time class="wpcpe-local-time" datetime="' . esc_attr( $utc_iso ) . '">' . esc_html( $date_str ) . '</time>';
                    echo wp_kses_post( sprintf(
						/* translators: %s: formatted release date */
						__( 'Expected: %s', 'holdcrate-for-woocommerce' ),
						'<strong>' . $time_el . '</strong>'
					) );
                    ?>
                </span>
			<?php endif; ?>

			<?php
			// Pre-order price badge (below release date)
			$price_badge = Wpcpe_Pricing::get_notice_html( $product->get_id() );
			if ( $price_badge ) {
				echo $price_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			// Inventory slots notice (below price badge)
			$slots_notice = Wpcpe_Inventory::get_notice_html( $product->get_id() );
			if ( $slots_notice ) {
				echo $slots_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
        </div>
		<?php
	}

	/**
	 * Change "Add to Cart" button text on single product page.
	 *
	 * @param string     $text    Default text.
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	public static function button_text( $text, $product ) {
		if ( ! self::is_pre_order( $product->get_id() ) ) {
			return $text;
		}

		$btn_text = get_post_meta( $product->get_id(), '_wpcpe_button_text', true );
		if ( empty( $btn_text ) ) {
			$btn_text = self::get_setting( 'button_text', __( 'Pre-Order Now', 'holdcrate-for-woocommerce' ) );
		}

		return apply_filters( 'wpcpe_button_text', $btn_text, $product->get_id() );
	}

	/**
	 * Change "Add to Cart" button text on archive/loop pages.
	 *
	 * @param string     $text    Default text.
	 * @param WC_Product $product Product object.
	 * @return string
	 */
	public static function archive_button_text( $text, $product ) {
		if ( ! self::is_pre_order( $product->get_id() ) ) {
			return $text;
		}

		$btn_text = get_post_meta( $product->get_id(), '_wpcpe_button_text', true );
		if ( empty( $btn_text ) ) {
			$btn_text = self::get_setting( 'button_text', __( 'Pre-Order Now', 'holdcrate-for-woocommerce' ) );
		}

		return apply_filters( 'wpcpe_button_text', $btn_text, $product->get_id() );
	}

	/**
	 * Render pre-order badge in shop loop.
	 */
	public static function render_loop_badge() {
		global $product;

		if ( ! $product || ! self::is_pre_order( $product->get_id() ) ) {
			return;
		}

		$badge_text = self::get_setting( 'badge_text', __( 'Pre-Order', 'holdcrate-for-woocommerce' ) );
		echo '<span class="wpcpe-loop-badge">' . esc_html( apply_filters( 'wpcpe_badge_html', $badge_text, $product->get_id() ) ) . '</span>';
	}

	/**
	 * AJAX: Manually release a product.
	 */
	public static function ajax_release_product() {
		check_ajax_referer( 'wpcpe-release-' . absint( $_POST['product_id'] ?? 0 ), 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'holdcrate-for-woocommerce' ) ] );
		}

		$product_id = absint( wp_unslash( $_POST['product_id'] ?? 0 ) );
		if ( ! $product_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid product ID.', 'holdcrate-for-woocommerce' ) ] );
		}

		self::release( $product_id );

		// Stamp the actual release datetime so the stored date reflects when it was released
		$now_utc = ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->format( 'Y-m-d H:i:s' );
		update_post_meta( $product_id, '_wpcpe_availability_date', $now_utc );

		wp_send_json_success( [ 'message' => __( 'Product released successfully. Customers have been notified.', 'holdcrate-for-woocommerce' ) ] );
	}

	/**
	 * AJAX: Manually release a single variation (per-variation mode).
	 */
	public static function ajax_release_variation() {
		check_ajax_referer( 'wpcpe-release-var-' . absint( $_POST['variation_id'] ?? 0 ), 'nonce' );
		$variation_id = absint( wp_unslash( $_POST['variation_id'] ?? 0 ) );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'holdcrate-for-woocommerce' ) ] );
		}

		if ( ! $variation_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid variation ID.', 'holdcrate-for-woocommerce' ) ] );
		}

		// Release using the variation ID directly
		self::release( $variation_id );

		// Stamp the actual release datetime on the variation
		$now_utc = ( new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) ) )->format( 'Y-m-d H:i:s' );
		update_post_meta( $variation_id, '_wpcpe_var_availability_date', $now_utc );
		update_post_meta( $variation_id, '_wpcpe_var_released', 'yes' );

		wp_send_json_success( [ 'message' => __( 'Variation released successfully. Customers have been notified.', 'holdcrate-for-woocommerce' ) ] );
	}


	/**
	 * Release a pre-order product: mark as released, notify customers.
	 *
	 * @param int $product_id Product or variation ID.
	 */
	public static function release( $product_id ) {
		do_action( 'wpcpe_before_release', $product_id );

		// Mark this product as released
		update_post_meta( $product_id, '_wpcpe_released', 'yes' );

		// Find all orders containing this product with an unnotified line item
		$orders_to_notify = self::get_pre_orders_for_product( $product_id );

		foreach ( $orders_to_notify as $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				continue;
			}

			// Mark the specific line item(s) for this product as notified
			// and send one email per occurrence (usually 1 item per order)
			$notified_in_this_order = false;
			foreach ( $order->get_items() as $item ) {
				/** @var WC_Order_Item_Product $item */
				$item_pid = $item->get_variation_id() ?: $item->get_product_id();

				if ( (int) $item_pid !== (int) $product_id ) {
					continue;
				}

				// Skip if already notified for this item
				if ( $item->get_meta( '_wpcpe_notified' ) === 'yes' ) {
					continue;
				}

				// Mark this item as notified
				$item->update_meta_data( '_wpcpe_notified', 'yes' );
				$item->save();
				$notified_in_this_order = true;
			}

			if ( ! $notified_in_this_order ) {
				continue;
			}

			// Send per-product available email
			do_action( 'wpcpe_send_available_email', $order_id, $product_id );

			// Check if ALL pre-order items in this order are now notified
			// Only then transition the order status to processing
			$all_notified = true;
			foreach ( $order->get_items() as $item ) {
				if ( $item->get_meta( '_wpcpe_is_preorder' ) === 'yes'
				     && $item->get_meta( '_wpcpe_notified' ) !== 'yes' ) {
					$all_notified = false;
					break;
				}
			}

			if ( $all_notified ) {
				// All products in this order have been released — transition to processing
				$new_status = apply_filters( 'wpcpe_order_status_after_release', 'processing', $order_id );
				$order->update_status(
					$new_status,
					__( 'All pre-ordered products have been released and customer notified.', 'holdcrate-for-woocommerce' )
				);
				$order->update_meta_data( '_wpcpe_notification_sent', 'yes' );
				$order->save();
			} else {
				// Partial release: add order note but keep wc-pre-ordered status
				$product_obj = wc_get_product( $product_id );
				$order->add_order_note( sprintf(
					/* translators: %s: product name */
					__( 'Pre-order released for: %s. Other pre-ordered items are still pending.', 'holdcrate-for-woocommerce' ),
					$product_obj ? $product_obj->get_name() : '#' . $product_id
				) );
				$order->save();
			}
		}

		do_action( 'wpcpe_after_release', $product_id );
		do_action( 'wpcpe_product_released', $product_id );
	}

	/**
	 * Get all order IDs that contain a specific product as an unnotified pre-order line item.
	 *
	 * Queries directly via order line item meta so orders with multiple pre-order products
	 * are still found even after partial releases changed the order status away from pre-ordered.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return int[]
	 */
	public static function get_pre_orders_for_product( $product_id ) {
		global $wpdb;

		$product_id = absint( $product_id );

		// Find order_item IDs for this product that:
		// 1. Are flagged as pre-order items (_wpcpe_is_preorder = yes)
		// 2. Have NOT been notified yet (no _wpcpe_notified meta or value != yes)
		$order_ids = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT oi.order_id
			 FROM {$wpdb->prefix}woocommerce_order_items AS oi

			 -- Must be for the target product or variation
			 INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_pid
			     ON oi.order_item_id = oim_pid.order_item_id
			    AND oim_pid.meta_key IN ('_product_id', '_variation_id')
			    AND oim_pid.meta_value = %d

			 -- Must be flagged as a pre-order item
			 INNER JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_pre
			     ON oi.order_item_id = oim_pre.order_item_id
			    AND oim_pre.meta_key = '_wpcpe_is_preorder'
			    AND oim_pre.meta_value = 'yes'

			 -- Must NOT already be notified
			 LEFT JOIN {$wpdb->prefix}woocommerce_order_itemmeta AS oim_notified
			     ON oi.order_item_id = oim_notified.order_item_id
			    AND oim_notified.meta_key = '_wpcpe_notified'

			 WHERE oi.order_item_type = 'line_item'
			   AND ( oim_notified.meta_value IS NULL OR oim_notified.meta_value != 'yes' )",
			$product_id
		) );

		return array_map( 'absint', (array) $order_ids );
	}


	/**
	 * Check if a product (or its parent) is in pre-order mode.
	 *
	 * @param int $product_id Product or variation ID.
	 * @return bool
	 */
	public static function is_pre_order( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return false;
		}

		// For variations: check parent's mode first
		if ( $product->is_type( 'variation' ) ) {
			$parent_id      = $product->get_parent_id();
			$parent_enabled = get_post_meta( $parent_id, '_wpcpe_enabled', true );

			if ( 'var' === $parent_enabled ) {
				$var_enabled  = get_post_meta( $product_id, '_wpcpe_var_enabled', true );
				$var_released = get_post_meta( $product_id, '_wpcpe_var_released', true );
				return 'yes' === $var_enabled && 'yes' !== $var_released;
			}

			// Fall through to parent product check
			$product_id = $parent_id;
		}

		$enabled  = get_post_meta( $product_id, '_wpcpe_enabled', true );
		$released = get_post_meta( $product_id, '_wpcpe_released', true );

		// Require: enabled=yes and not yet released (date is optional)
		$result = ( 'yes' === $enabled && 'yes' !== $released );

		return apply_filters( 'wpcpe_is_pre_order', $result, $product_id );
	}

	/**
	 * Format a UTC datetime string for display using settings date format.
	 *
	 * @param string $utc_datetime UTC datetime string (Y-m-d H:i:s).
	 * @return string Formatted date string.
	 */
	public static function format_date( $utc_datetime ) {
		if ( empty( $utc_datetime ) ) {
			return '';
		}

		$settings    = get_option( 'wpcpe_settings', [] );
		$date_format = $settings['date_format'] ?? get_option( 'date_format', 'F j, Y' );

		// Convert stored UTC datetime to site local time using WordPress timezone
		$dt    = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc_datetime, new DateTimeZone( 'UTC' ) );
		$local = $dt ? $dt->setTimezone( wp_timezone() ) : null;

		if ( ! $local ) {
			return '';
		}

		return date_i18n( $date_format, $local->getTimestamp() );
	}

	/**
	 * Return the UTC datetime as an ISO 8601 string (for HTML <time datetime="...">).
	 * Customers' browsers will use this to display local time via JavaScript.
	 *
	 * @param string $utc_datetime Stored UTC datetime string (Y-m-d H:i:s).
	 * @return string ISO 8601 UTC string, e.g. "2026-07-19T22:00:00Z", or empty string.
	 */
	public static function get_utc_iso( $utc_datetime ) {
		if ( empty( $utc_datetime ) ) {
			return '';
		}

		$dt = DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $utc_datetime, new DateTimeZone( 'UTC' ) );

		return $dt ? $dt->format( 'Y-m-d\TH:i:s\Z' ) : '';
	}

	/**
	 * Get a setting value with a fallback default.
	 *
	 * @param string $key      Setting key.
	 * @param mixed  $default  Default value.
	 * @return mixed
	 */
	public static function get_setting( $key, $default = '' ) {
		$settings = get_option( 'wpcpe_settings', [] );

		return $settings[ $key ] ?? $default;
	}

	/**
	 * Force pre-order products to be purchasable.
	 *
	 * @param bool       $purchasable Whether the product is purchasable.
	 * @param WC_Product $product     The product.
	 * @return bool
	 */
	public static function force_purchasable( $purchasable, $product ) {
		$product_id = is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : (int) $product;
		if ( $product_id && self::is_pre_order( $product_id ) ) {
			return true;
		}
		return $purchasable;
	}

	/**
	 * Force pre-order products to be reported as in stock for the add to cart form.
	 *
	 * @param bool       $is_in_stock Whether the product is in stock.
	 * @param WC_Product $product     The product.
	 * @return bool
	 */
	public static function force_in_stock( $is_in_stock, $product ) {
		$product_id = is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : (int) $product;
		if ( $product_id && self::is_pre_order( $product_id ) ) {
			return true;
		}
		return $is_in_stock;
	}

	/**
	 * Force backorders to be allowed on pre-order products so stock quantity is bypassed on cart add.
	 *
	 * @param bool $allowed    Whether backorders are allowed.
	 * @param int  $product_id The product ID.
	 * @return bool
	 */
	public static function force_backorders( $allowed, $product_id ) {
		if ( $product_id && self::is_pre_order( $product_id ) ) {
			return true;
		}
		return $allowed;
	}

	/**
	 * Clean backorder/out of stock messages for pre-order products.
	 *
	 * @param array      $availability Availability data.
	 * @param WC_Product $product      The product.
	 * @return array
	 */
	public static function clean_backorder_message( $availability, $product ) {
		$product_id = is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : (int) $product;
		if ( $product_id && self::is_pre_order( $product_id ) ) {
			$availability['availability'] = '';
			$availability['class']        = 'in-stock';
		}
		return $availability;
	}
}
