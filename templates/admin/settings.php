<?php
/**
 * Admin: Settings page template.
 *
 * @var array $settings Current settings values.
 * @package WPC_Pre_Orders
 */
defined( 'ABSPATH' ) || exit;
?>

<form method="post" action="options.php">
	<?php settings_fields( 'wpcpe_settings_group' ); ?>

    <!-- Button & Badge -->
    <div class="wpcpe-card">
        <h2 class="wpcpe-card-title"><?php esc_html_e( 'Display', 'holdcrate-for-woocommerce' ); ?></h2>
        <p class="wpcpe-card-desc"><?php esc_html_e( 'Control how pre-order products appear to customers.', 'holdcrate-for-woocommerce' ); ?></p>

        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="wpcpe-button-text"><?php esc_html_e( 'Button Text', 'holdcrate-for-woocommerce' ); ?></label>
                </th>
                <td>
                    <input type="text" id="wpcpe-button-text" name="wpcpe_settings[button_text]"
                           value="<?php echo esc_attr( $settings['button_text'] ); ?>"
                           class="regular-text"
                           placeholder="<?php esc_attr_e( 'Pre-Order Now', 'holdcrate-for-woocommerce' ); ?>" />
                    <p class="description"><?php esc_html_e( 'Replaces the "Add to Cart" button text on pre-order products. Can be overridden per product.', 'holdcrate-for-woocommerce' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="wpcpe-badge-text"><?php esc_html_e( 'Badge Text', 'holdcrate-for-woocommerce' ); ?></label>
                </th>
                <td>
                    <input type="text" id="wpcpe-badge-text" name="wpcpe_settings[badge_text]"
                           value="<?php echo esc_attr( $settings['badge_text'] ); ?>"
                           placeholder="<?php esc_attr_e( 'Pre-Order', 'holdcrate-for-woocommerce' ); ?>" />
                    <p class="description"><?php esc_html_e( 'Label shown on the product badge in shop listings and the product page.', 'holdcrate-for-woocommerce' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="wpcpe-message"><?php esc_html_e( 'Default Message', 'holdcrate-for-woocommerce' ); ?></label>
                </th>
                <td>
                    <textarea id="wpcpe-message" name="wpcpe_settings[message]"
                              class="large-text" rows="3"><?php echo esc_textarea( $settings['message'] ); ?></textarea>
                    <p class="description">
						<?php esc_html_e( 'Message displayed on pre-order product pages. Use ', 'holdcrate-for-woocommerce' ); ?>
                        <code>{date}</code>
						<?php esc_html_e( ' as a placeholder for the release date. Can be overridden per product.', 'holdcrate-for-woocommerce' ); ?>
                    </p>
                </td>
            </tr>
        </table>
    </div>

    <!-- Release Date -->
    <div class="wpcpe-card">
        <h2 class="wpcpe-card-title"><?php esc_html_e( 'Release Date', 'holdcrate-for-woocommerce' ); ?></h2>
        <p class="wpcpe-card-desc"><?php esc_html_e( 'Configure how and when release dates are displayed and processed.', 'holdcrate-for-woocommerce' ); ?></p>

        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Show Release Date', 'holdcrate-for-woocommerce' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="wpcpe-show-date" name="wpcpe_settings[show_date]" value="yes"
						<?php checked( $settings['show_date'], 'yes' ); ?> />
						<?php esc_html_e( 'Display the release date on product pages and in cart.', 'holdcrate-for-woocommerce' ); ?>
                    </label>
                </td>
            </tr>
            <tr id="wpcpe-countdown-row">
                <th scope="row"><?php esc_html_e( 'Countdown Timer', 'holdcrate-for-woocommerce' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" id="wpcpe-show-countdown" name="wpcpe_settings[show_countdown]" value="yes"
						<?php checked( $settings['show_countdown'] ?? '', 'yes' ); ?> />
						<?php esc_html_e( 'Show a live countdown to the release date on product pages.', 'holdcrate-for-woocommerce' ); ?>
                    </label>
                    <p class="description"><?php esc_html_e( 'Displays days, hours, minutes, and seconds. Updates in real time via JavaScript.', 'holdcrate-for-woocommerce' ); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="wpcpe-date-format"><?php esc_html_e( 'Date Format', 'holdcrate-for-woocommerce' ); ?></label>
                </th>
                <td>
                    <input type="text" id="wpcpe-date-format" name="wpcpe_settings[date_format]"
                           value="<?php echo esc_attr( $settings['date_format'] ); ?>" />
                    <p class="description">
						<?php
						printf(
							wp_kses_post(
								/* translators: 1: PHP date format documentation URL, 2: current formatted time */
								__( 'PHP <a href="%1$s" target="_blank">date format</a>. Example: <code>F j, Y</code> → %2$s', 'holdcrate-for-woocommerce' )
							),
							'https://www.php.net/manual/en/datetime.format.php',
							esc_html( date_i18n( $settings['date_format'], time() ) )
						);
						?>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Auto-Release', 'holdcrate-for-woocommerce' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="wpcpe_settings[auto_release]" value="yes"
							<?php checked( $settings['auto_release'], 'yes' ); ?> />
						<?php esc_html_e( 'Automatically release products and notify customers when the release date is reached (via WP-Cron, runs hourly).', 'holdcrate-for-woocommerce' ); ?>
                    </label>
                </td>
            </tr>
        </table>
    </div>

    <!-- Notifications -->
    <div class="wpcpe-card">
        <h2 class="wpcpe-card-title"><?php esc_html_e( 'Notifications', 'holdcrate-for-woocommerce' ); ?></h2>
        <p class="wpcpe-card-desc"><?php esc_html_e( 'Configure email notifications for pre-order events.', 'holdcrate-for-woocommerce' ); ?></p>

        <table class="form-table">
            <tr>
                <th scope="row"><?php esc_html_e( 'Admin Notification', 'holdcrate-for-woocommerce' ); ?></th>
                <td>
                    <label>
                        <input type="checkbox" name="wpcpe_settings[notify_admin]" value="yes"
							<?php checked( $settings['notify_admin'], 'yes' ); ?> />
						<?php esc_html_e( 'Send a notification to the admin when a new pre-order is placed.', 'holdcrate-for-woocommerce' ); ?>
                    </label>
                </td>
            </tr>
            <tr>
                <th scope="row"><?php esc_html_e( 'Email Templates', 'holdcrate-for-woocommerce' ); ?></th>
                <td>
                    <p>
                        <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=email' ) ); ?>" class="button">
							<?php esc_html_e( 'Manage Email Templates →', 'holdcrate-for-woocommerce' ); ?>
                        </a>
                    </p>
                    <p class="description">
						<?php esc_html_e( 'Customize the "Pre-Order Confirmed" and "Product Available" email templates in WooCommerce → Settings → Emails.', 'holdcrate-for-woocommerce' ); ?>
                    </p>
                </td>
            </tr>
        </table>
    </div>

    <div class="wpcpe-submit-row">
		<?php submit_button( __( 'Save Settings', 'holdcrate-for-woocommerce' ) ); ?>
    </div>
</form>
