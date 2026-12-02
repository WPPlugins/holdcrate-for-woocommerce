/* global wpcpe_admin */
( function ( $ ) {
	'use strict';

	$( function () {

		/* ── Live clock ─────────────────────────────────────────────── */
		var $clock = $( '#wpcpe-current-time' );
		if ( $clock.length && window.wpcpe_admin && typeof window.wpcpe_admin.utc_offset !== 'undefined' ) {
			var utcOffsetMs = parseFloat( window.wpcpe_admin.utc_offset ) * 3600 * 1000;

			function updateClock() {
				var now = new Date( Date.now() + utcOffsetMs );
				var Y   = now.getUTCFullYear();
				var M   = String( now.getUTCMonth() + 1 ).padStart( 2, '0' );
				var D   = String( now.getUTCDate() ).padStart( 2, '0' );
				var h   = String( now.getUTCHours() ).padStart( 2, '0' );
				var i   = String( now.getUTCMinutes() ).padStart( 2, '0' );
				var s   = String( now.getUTCSeconds() ).padStart( 2, '0' );
				$clock.text( Y + '-' + M + '-' + D + ' ' + h + ':' + i + ':' + s );
			}

			updateClock();
			setInterval( updateClock, 1000 );
		}

		/* ── Product-level radio mode toggle ─────────────────────────── */
		var $panel  = $( '#wpcpe_product_data' );
		var $radios = $panel.find( 'input[name="_wpcpe_mode"]' );
		var $fields = $panel.find( '.wpcpe-fields-if-enabled' );

		/**
		 * Add or remove the Pre-Order badge on the variation h3 header.
		 *
		 * @param {jQuery} $variationSettings - The .wpcpe-variation-settings element.
		 * @param {boolean} show              - True to show badge, false to remove.
		 */
		function updateVariationBadge( $variationSettings, show ) {
			var $variation = $variationSettings.closest( '.woocommerce_variation' );
			var $h3        = $variation.find( '> h3' );

			$h3.find( '.wpcpe-var-badge' ).remove();

			if ( show ) {
				var label = ( window.wpcpe_admin && window.wpcpe_admin.i18n && window.wpcpe_admin.i18n.pre_order )
					? window.wpcpe_admin.i18n.pre_order
					: 'Pre-Order';
				$h3.append( '<span class="wpcpe-var-badge">' + label + '</span>' );
			}
		}

		/**
		 * Toggle all variation-settings panels whose parent product matches.
		 * Uses data-product-id attribute rendered by PHP.
		 */
		function applyVariationMode( mode ) {
			var productId = $( '#post_ID' ).val();

			$( '.wpcpe-variation-settings[data-product-id="' + productId + '"]' ).each( function () {
				var $settings = $( this );
				if ( mode === 'per_variation' ) {
					$settings.slideDown( 150 );
				} else {
					$settings.slideUp( 150 );
					updateVariationBadge( $settings, false );
					return; // skip badge update when mode is not per_variation
				}

				// Update badge based on checkbox state
				var isEnabled = $settings.find( '.wpcpe-variation-wrap input[type="checkbox"]' ).is( ':checked' );
				updateVariationBadge( $settings, isEnabled );
			} );
		}

		function applyMode() {
			var mode = $radios.filter( ':checked' ).val();

			if ( mode === 'enabled' ) {
				$fields.slideDown( 150 );
			} else {
				$fields.slideUp( 150 );
			}

			// Show/hide the info notice row for per_variation mode
			var $noticeRow = $panel.find( '.wpcpe-row-variation-info' );
			if ( mode === 'per_variation' ) {
				$noticeRow.slideDown( 150 );
			} else {
				$noticeRow.slideUp( 150 );
			}

			// Show/hide released notice only in enabled mode
			var $releasedNotice = $panel.find( '.wpcpe-released-notice' );
			if ( mode === 'enabled' ) {
				$releasedNotice.slideDown( 150 );
			} else {
				$releasedNotice.slideUp( 150 );
			}

			// Sync variation panels to new mode
			applyVariationMode( mode );
		}

		if ( $radios.length ) {
			applyMode();
			$radios.on( 'change', applyMode );
		}

		// Apply current mode when WooCommerce loads, reloads, or adds variations
		$( document ).on( 'woocommerce_variations_loaded woocommerce_variations_added', function () {
			var mode = $radios.filter( ':checked' ).val();
			if ( mode ) {
				applyVariationMode( mode );
			}
		} );

		/* ── Sync UI when admin changes product type ─────────────────── */
		$( '#product-type' ).on( 'change', function () {
			var isVariable   = ( $( this ).val() === 'variable' );
			var $perVarLabel = $panel.find( '.wpcpe-radio-per-variation' );
			var $enableLabel = $panel.find( '.wpcpe-mode-enable-label' );

			// Show/hide per-variation radio
			if ( isVariable ) {
				$perVarLabel.show();
				$enableLabel.text( $enableLabel.data( 'labelVariable' ) );
			} else {
				$perVarLabel.hide();
				$enableLabel.text( $enableLabel.data( 'labelSimple' ) );

				// If currently in per_variation mode, reset to disabled
				if ( $radios.filter( ':checked' ).val() === 'per_variation' ) {
					$panel.find( 'input[name="_wpcpe_mode"][value="disabled"]' ).prop( 'checked', true );
					applyMode();
				}
			}
		} ).trigger( 'change' );

		/* ── Variation enable checkbox toggles date field + badge ────── */
		$( document ).on( 'change', '.wpcpe-variation-wrap input[type="checkbox"]', function () {
			var $check        = $( this );
			var $wrap         = $check.closest( '.wpcpe-variation-wrap' );
			var $settings     = $check.closest( '.wpcpe-variation-settings' );
			var $dateField    = $wrap.find( '.wpcpe-var-field-if-enabled' );
			var isChecked     = $check.is( ':checked' );

			if ( isChecked ) {
				$dateField.slideDown( 150 );
			} else {
				$dateField.slideUp( 150 );
			}

			updateVariationBadge( $settings, isChecked );
		} );

		/* ── Product-level Release Now ───────────────────────────────── */
		$( document ).on( 'click', '.wpcpe-btn-release', function ( e ) {
			e.preventDefault();

			var $btn      = $( this );
			var productId = $btn.data( 'product-id' );
			var nonce     = $btn.data( 'nonce' );
			var i18n      = ( window.wpcpe_admin && window.wpcpe_admin.i18n ) ? window.wpcpe_admin.i18n : {};
			var confirmMsg = i18n.release_confirm || 'Are you sure you want to release this product now?';

			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			var originalText = $btn.text();
			$btn.prop( 'disabled', true ).text( i18n.releasing || 'Releasing\u2026' );

			$.ajax( {
				url:    ( window.wpcpe_admin && window.wpcpe_admin.ajax_url ) ? window.wpcpe_admin.ajax_url : ajaxurl,
				method: 'POST',
				data:   {
					action:     'wpcpe_release_product',
					product_id: productId,
					nonce:      nonce,
				},
				success: function ( response ) {
					if ( response.success ) {
						alert( response.data.message || i18n.release_success || 'Released!' );
						window.location.reload();
					} else {
						alert( ( response.data && response.data.message ) || i18n.error || 'An error occurred.' );
						$btn.prop( 'disabled', false ).text( originalText );
					}
				},
				error: function () {
					alert( i18n.error || 'An error occurred.' );
					$btn.prop( 'disabled', false ).text( originalText );
				},
			} );
		} );

		/* ── Variation-level Release Now ─────────────────────────────── */
		$( document ).on( 'click', '.wpcpe-btn-release-variation', function ( e ) {
			e.preventDefault();

			var $btn        = $( this );
			var variationId = $btn.data( 'variation-id' );
			var nonce       = $btn.data( 'nonce' );
			var i18n        = ( window.wpcpe_admin && window.wpcpe_admin.i18n ) ? window.wpcpe_admin.i18n : {};
			var confirmMsg  = i18n.release_variation_confirm || 'Are you sure you want to release this variation now?';

			if ( ! window.confirm( confirmMsg ) ) {
				return;
			}

			var originalText = $btn.text();
			$btn.prop( 'disabled', true ).text( i18n.releasing || 'Releasing\u2026' );

			$.ajax( {
				url:    ( window.wpcpe_admin && window.wpcpe_admin.ajax_url ) ? window.wpcpe_admin.ajax_url : ajaxurl,
				method: 'POST',
				data:   {
					action:       'wpcpe_release_variation',
					variation_id: variationId,
					nonce:        nonce,
				},
				success: function ( response ) {
					if ( response.success ) {
						alert( response.data.message || i18n.release_success || 'Released!' );
						window.location.reload();
					} else {
						alert( ( response.data && response.data.message ) || i18n.error || 'An error occurred.' );
						$btn.prop( 'disabled', false ).text( originalText );
					}
				},
				error: function () {
					alert( i18n.error || 'An error occurred.' );
					$btn.prop( 'disabled', false ).text( originalText );
				},
			} );
		} );

		/* ── Premium: Live price preview ────────────────────────────── */
		function updatePricePreview( $modeSelect, $valueInput, $preview ) {
			var mode  = $modeSelect.val();
			var value = parseFloat( $valueInput.val() ) || 0;

			$preview.removeClass( 'wpcpe-price-preview--discount wpcpe-price-preview--increase' );

			if ( mode === 'none' || value <= 0 ) {
				$preview.text( '' );
				return;
			}

			var label = '';

			if ( mode === 'percent_discount' ) {
				label = value + '% off during pre-order';
				$preview.addClass( 'wpcpe-price-preview--discount' );
			} else if ( mode === 'fixed_discount' ) {
				label = value.toFixed( 2 ) + ' off during pre-order';
				$preview.addClass( 'wpcpe-price-preview--discount' );
			} else if ( mode === 'percent_increase' ) {
				label = '+' + value + '% during pre-order';
				$preview.addClass( 'wpcpe-price-preview--increase' );
			} else if ( mode === 'fixed_increase' ) {
				label = '+' + value.toFixed( 2 ) + ' during pre-order';
				$preview.addClass( 'wpcpe-price-preview--increase' );
			}

			$preview.text( label );
		}

		// Product-level price preview
		var $priceMode    = $( '#wpcpe_price_mode' );
		var $priceValue   = $( '#wpcpe_price_value' );
		var $pricePreview = $( '#wpcpe_price_preview' );

		if ( $priceMode.length ) {
			$priceMode.on( 'change', function () {
				updatePricePreview( $priceMode, $priceValue, $pricePreview );
			} );
			$priceValue.on( 'input', function () {
				updatePricePreview( $priceMode, $priceValue, $pricePreview );
			} );
			updatePricePreview( $priceMode, $priceValue, $pricePreview );
		}

		/* ── Settings: hide Countdown row when Show Release Date is off ── */
		var $showDate     = $( '#wpcpe-show-date' );
		var $countdownRow = $( '#wpcpe-countdown-row' );

		if ( $showDate.length && $countdownRow.length ) {
			function toggleCountdownRow() {
				if ( $showDate.is( ':checked' ) ) {
					$countdownRow.show();
				} else {
					$countdownRow.hide();
				}
			}

			// Apply on load (respects saved state)
			toggleCountdownRow();

			// Update on toggle
			$showDate.on( 'change', toggleCountdownRow );
		}


	} );

} )( jQuery );
