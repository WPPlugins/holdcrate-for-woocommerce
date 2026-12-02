/**
 * Holdcrate — Frontend JavaScript
 *
 * Responsibilities:
 *  1. Convert UTC release dates to customer's local browser timezone (Intl.DateTimeFormat).
 *  2. In Per-Variation Mode: listen to WooCommerce variation events and update
 *     the pre-order notice, release date, and Add-to-Cart button text in real time.
 *  3. Countdown Timer: renders a live DD:HH:MM:SS countdown below the release date
 *     when enabled via Settings → Release Date → Countdown Timer.
 *
 * @package WPC_Pre_Orders
 */
( function () {
	'use strict';

	/* ─── Helpers ─────────────────────────────────────────────────────── */

	/**
	 * Build Intl.DateTimeFormat options from a PHP date format string.
	 *
	 * @param {string} phpFormat
	 * @returns {object}
	 */
	function buildIntlOptions( phpFormat ) {
		var opts = { timeZone: Intl.DateTimeFormat().resolvedOptions().timeZone };
		var fmt  = phpFormat || '';

		var hasYear   = /[Yy]/.test( fmt );
		var hasMonth  = /[FMmn]/.test( fmt );
		var hasDay    = /[dj]/.test( fmt );
		var hasHour   = /[GgHh]/.test( fmt );
		var hasMinute = /i/.test( fmt );
		var hasSecond = /s/.test( fmt );

		if ( hasYear )   { opts.year   = 'numeric'; }
		if ( hasMonth )  { opts.month  = /[FM]/.test( fmt ) ? 'long' : '2-digit'; }
		if ( hasDay )    { opts.day    = /j/.test( fmt ) ? 'numeric' : '2-digit'; }
		if ( hasHour )   { opts.hour   = 'numeric'; opts.hour12 = /[gh]/.test( fmt ); }
		if ( hasMinute ) { opts.minute = '2-digit'; }
		if ( hasSecond ) { opts.second = '2-digit'; }

		if ( ! hasYear && ! hasMonth && ! hasDay ) {
			opts.year  = 'numeric';
			opts.month = 'long';
			opts.day   = 'numeric';
		}

		return opts;
	}

	/**
	 * Format a UTC ISO datetime string using the customer's local timezone.
	 *
	 * @param {string} isoString  e.g. "2026-07-19T22:00:00Z"
	 * @param {Intl.DateTimeFormat} formatter
	 * @returns {string|null}
	 */
	function formatLocalDate( isoString, formatter ) {
		if ( ! isoString ) {
			return null;
		}
		var d = new Date( isoString );
		if ( isNaN( d.getTime() ) ) {
			return null;
		}
		try {
			return formatter.format( d );
		} catch ( e ) {
			return null;
		}
	}

	/* ─── 1. Localise all existing <time class="wpcpe-local-time"> ─────── */

	function localiseAll() {
		var elems = document.querySelectorAll( '.wpcpe-local-time[datetime]' );
		if ( ! elems.length ) {
			return;
		}

		var phpFormat = ( window.wpcpe_frontend && window.wpcpe_frontend.date_format )
			? window.wpcpe_frontend.date_format : '';
		var opts   = buildIntlOptions( phpFormat );
		var locale = document.documentElement.lang || navigator.language || 'en';

		var formatter;
		try {
			formatter = new Intl.DateTimeFormat( locale, opts );
		} catch ( e ) {
			return;
		}

		elems.forEach( function ( el ) {
			var formatted = formatLocalDate( el.getAttribute( 'datetime' ), formatter );
			if ( formatted ) {
				el.textContent = formatted;
			}
		} );
	}

	/* ─── 2. Per-variation UI update ──────────────────────────────────── */

	var phpFormat = ( window.wpcpe_frontend && window.wpcpe_frontend.date_format )
		? window.wpcpe_frontend.date_format : '';
	var locale    = document.documentElement.lang || navigator.language || 'en';
	var formatter = null;

	try {
		formatter = new Intl.DateTimeFormat( locale, buildIntlOptions( phpFormat ) );
	} catch ( e ) { /* no-op */ }

	/**
	 * Update .wpcpe-product-notice when a variation is selected.
	 * PHP has already built the complete inner HTML; we just replace and show.
	 *
	 * @param {Event}  event
	 * @param {object} data  Variation data containing wpcpe_is_preorder, wpcpe_button_text, wpcpe_notice_html
	 */
	function onFoundVariation( event, data ) {
		var $form = getVariationForm( event );
		if ( ! $form ) {
			return;
		}

		var isPreorder = !! ( data && data.wpcpe_is_preorder );
		var $notice    = findNotice( $form );
		var $addToCart = findAddToCart( $form );

		// Lazy-init: capture the original button text the first time we see it.
		// Handles both page-load forms (set in init()) and dynamic quick view forms.
		if ( $addToCart.length && ! $addToCart.data( 'wpcpe-original-text' ) ) {
			$addToCart.data( 'wpcpe-original-text', $addToCart.text().trim() );
		}

		if ( ! $notice.length ) {
			return;
		}

		if ( isPreorder ) {
			// Replace entire notice content in one shot, then localise dates
			$notice.html( data.wpcpe_notice_html || '' ).show();
			localiseAll();
			startVariationCountdown( $notice[0] );

			// Update button
			$addToCart.show().removeClass( 'disabled' );
			if ( data.wpcpe_button_text ) {
				$addToCart.text( data.wpcpe_button_text );
			}
		} else {
			// Not a pre-order: hide notice, restore button
			$notice.hide().empty();
			var orig = $addToCart.data( 'wpcpe-original-text' );
			if ( orig ) {
				$addToCart.text( orig );
			}
		}
	}

	/**
	 * Restore state when the variation selection is cleared.
	 */
	function onResetVariation( event ) {
		var $form = getVariationForm( event );
		if ( ! $form ) {
			return;
		}

		var $notice    = findNotice( $form );
		var $addToCart = findAddToCart( $form );

		// Restore original button text
		var orig = $addToCart.data( 'wpcpe-original-text' );
		if ( orig ) {
			$addToCart.text( orig );
		}

		if ( $notice.length ) {
			if ( $notice.data( 'wpcpe-var-mode' ) ) {
				// var-mode: hide and clear — no variation selected
				$notice.hide().empty();
			} else {
				// Simple product: restore default visibility
				if ( $notice.data( 'wpcpe-default-visible' ) ) {
					$notice.show();
				} else {
					$notice.hide();
				}
				// Restore date line visibility
				var $dw = $notice.find( '.wpcpe-release-date' );
				if ( $dw.length ) {
					if ( $dw.data( 'wpcpe-default-visible' ) ) {
						$dw.show();
					} else {
						$dw.hide();
					}
				}
			}
		}
	}

	/**
	 * Get the jQuery variation form from an event target.
	 *
	 * @param {Event} event
	 * @returns {jQuery|null}
	 */
	function getVariationForm( event ) {
		if ( typeof jQuery === 'undefined' ) {
			return null;
		}
		var $target = jQuery( event.target );
		if ( $target.is( '.variations_form' ) ) {
			return $target;
		}
		return $target.closest( '.variations_form' );
	}

	/**
	 * Find .wpcpe-product-notice relative to a variation form.
	 *
	 * Tries multiple ancestor selectors so it works on product pages
	 * (inside .product) AND quick view popups (various wrapper classes).
	 *
	 * @param {jQuery} $form  The .variations_form element.
	 * @returns {jQuery}      Possibly empty jQuery set.
	 */
	function findNotice( $form ) {
		if ( ! $form || ! $form.length ) {
			return jQuery();
		}

		// Walk up the DOM trying progressively wider containers
		var containers = [
			'.product',
			'.wc-quick-view-modal',
			'#yith-quick-view-content',
			'.quick-view',
			'.product-quick-view',
		];

		for ( var i = 0; i < containers.length; i++ ) {
			var $ancestor = $form.closest( containers[ i ] );
			if ( $ancestor.length ) {
				var $notice = $ancestor.find( '.wpcpe-product-notice' );
				if ( $notice.length ) {
					return $notice;
				}
			}
		}

		// Last resort: any notice that is a sibling/cousin of the form's parent
		var $notice = $form.parent().find( '.wpcpe-product-notice' );
		if ( $notice.length ) {
			return $notice;
		}

		// Absolute fallback: search the whole document
		return jQuery( '.wpcpe-product-notice' ).first();
	}

	/**
	 * Find .single_add_to_cart_button relative to a variation form.
	 *
	 * In standard product pages the button is INSIDE the form.
	 * In quick view popups it is often OUTSIDE the form (a sibling).
	 *
	 * @param {jQuery} $form  The .variations_form element.
	 * @returns {jQuery}      Possibly empty jQuery set.
	 */
	function findAddToCart( $form ) {
		if ( ! $form || ! $form.length ) {
			return jQuery();
		}

		// 1. Standard: button inside form
		var $btn = $form.find( '.single_add_to_cart_button' );
		if ( $btn.length ) {
			return $btn;
		}

		// 2. Walk up through known quick view containers
		var containers = [
			'.product',
			'.wc-quick-view-modal',
			'#yith-quick-view-content',
			'.quick-view',
			'.product-quick-view',
		];

		for ( var i = 0; i < containers.length; i++ ) {
			var $ancestor = $form.closest( containers[ i ] );
			if ( $ancestor.length ) {
				$btn = $ancestor.find( '.single_add_to_cart_button' );
				if ( $btn.length ) {
					return $btn;
				}
			}
		}

		// 3. Sibling search within the form's parent
		$btn = $form.parent().find( '.single_add_to_cart_button' );
		if ( $btn.length ) {
			return $btn;
		}

		return jQuery();
	}

	/* ─── Bootstrap ───────────────────────────────────────────────────── */

	function init() {
		localiseAll();

		if ( typeof jQuery === 'undefined' ) {
			return;
		}

		// Store the default visibility of notices so we can restore on reset
		jQuery( '.wpcpe-product-notice' ).each( function () {
			jQuery( this ).data( 'wpcpe-default-visible', jQuery( this ).is( ':visible' ) );
			var $dw = jQuery( this ).find( '.wpcpe-release-date' );
			if ( $dw.length ) {
				$dw.data( 'wpcpe-default-visible', $dw.is( ':visible' ) );
			}
		} );

		// Store the original Add-to-Cart button text so we can restore it on reset
		jQuery( '.variations_form' ).each( function () {
			var $btn = jQuery( this ).find( '.single_add_to_cart_button' );
			if ( $btn.length ) {
				$btn.data( 'wpcpe-original-text', $btn.text().trim() );
			}
		} );

		// WooCommerce variation events (fired on the .variations_form element)
		jQuery( document ).on( 'found_variation', onFoundVariation );
		jQuery( document ).on( 'reset_data',      onResetVariation );

		// Refresh after cart fragment updates
		jQuery( document ).on( 'wc_fragments_refreshed', localiseAll );

		// Start countdowns for server-rendered notices
		initCountdowns();
	}

	/* ─── 3. Countdown Timer ──────────────────────────────────────────── */

	/** Active countdown intervals: [{notice, timer}] */
	var countdownTimers = [];

	/**
	 * Check if the countdown setting is enabled.
	 *
	 * @returns {boolean}
	 */
	function isCountdownEnabled() {
		return window.wpcpe_frontend && window.wpcpe_frontend.show_countdown === '1';
	}

	/**
	 * Zero-pad a number to at least 2 digits.
	 *
	 * @param {number} n
	 * @returns {string}
	 */
	function pad( n ) {
		return String( Math.max( 0, n ) ).padStart( 2, '0' );
	}

	/**
	 * Create a single countdown segment (value + label).
	 *
	 * @param {string} value
	 * @param {string} label
	 * @returns {HTMLElement}
	 */
	function makeSegment( value, label ) {
		var seg = document.createElement( 'span' );
		seg.className = 'wpcpe-countdown__segment';
		seg.innerHTML =
			'<span class="wpcpe-countdown__value">' + value + '</span>'
			+ '<span class="wpcpe-countdown__label">' + label + '</span>';
		return seg;
	}

	/**
	 * Render or update the countdown block inside a .wpcpe-product-notice.
	 *
	 * @param {HTMLElement} notice   The .wpcpe-product-notice container.
	 * @param {Date}        target   Release date object.
	 */
	function renderCountdown( notice, target ) {
		var el = notice.querySelector( '.wpcpe-countdown' );

		if ( ! el ) {
			el = document.createElement( 'span' );
			el.className = 'wpcpe-countdown';

			// Insert immediately after .wpcpe-release-date, or at end if not present
			var dateEl = notice.querySelector( '.wpcpe-release-date' );
			if ( dateEl && dateEl.nextSibling ) {
				notice.insertBefore( el, dateEl.nextSibling );
			} else if ( dateEl ) {
				dateEl.insertAdjacentElement( 'afterend', el );
			} else {
				notice.appendChild( el );
			}
		}

		function tick() {
			var diff = target - new Date();

			var totalSecs = Math.max( 0, Math.floor( diff / 1000 ) );
			var secs  = totalSecs % 60;
			var mins  = Math.floor( totalSecs / 60 ) % 60;
			var hours = Math.floor( totalSecs / 3600 ) % 24;
			var days  = Math.floor( totalSecs / 86400 );

			var segments = [];
			if ( days > 0 ) {
				segments.push( makeSegment( days, days === 1 ? 'Day' : 'Days' ) );
			}
			segments.push( makeSegment( pad( hours ), 'Hrs' ) );
			segments.push( makeSegment( pad( mins ),  'Min' ) );
			segments.push( makeSegment( pad( secs ),  'Sec' ) );

			// Build with JS separator elements between segments
			el.innerHTML = '';
			segments.forEach( function ( seg, i ) {
				if ( i > 0 ) {
					var sep = document.createElement( 'span' );
					sep.className = 'wpcpe-countdown__sep';
					sep.textContent = ':';
					el.appendChild( sep );
				}
				el.appendChild( seg );
			} );

			if ( diff <= 0 ) {
				clearCountdowns( notice );
			}
		}

		tick();
		var timer = setInterval( tick, 1000 );
		countdownTimers.push( { notice: notice, timer: timer } );
	}

	/**
	 * Clear countdown timers (and DOM element) for a specific notice or all notices.
	 *
	 * @param {HTMLElement|null} notice  Specific notice, or null to clear all.
	 */
	function clearCountdowns( notice ) {
		countdownTimers = countdownTimers.filter( function ( entry ) {
			if ( notice && entry.notice !== notice ) {
				return true; // Keep others
			}
			clearInterval( entry.timer );
			var el = entry.notice.querySelector( '.wpcpe-countdown' );
			if ( el && el.parentNode ) {
				el.parentNode.removeChild( el );
			}
			return false;
		} );
	}

	/**
	 * Initialise countdowns for all server-rendered (non-var-mode) notices.
	 * Called once on page load.
	 */
	function initCountdowns() {
		if ( ! isCountdownEnabled() ) {
			return;
		}
		var notices = document.querySelectorAll( '.wpcpe-product-notice:not([data-wpcpe-var-mode])' );
		notices.forEach( function ( notice ) {
			var timeEl = notice.querySelector( '.wpcpe-release-date time[datetime]' );
			if ( ! timeEl ) {
				return;
			}
			var target = new Date( timeEl.getAttribute( 'datetime' ) );
			if ( isNaN( target.getTime() ) || target <= new Date() ) {
				return;
			}
			renderCountdown( notice, target );
		} );
	}

	/**
	 * Start (or restart) a countdown on a specific notice after variation HTML is injected.
	 *
	 * @param {HTMLElement} notice
	 */
	function startVariationCountdown( notice ) {
		if ( ! isCountdownEnabled() ) {
			return;
		}
		clearCountdowns( notice );
		var timeEl = notice.querySelector( '.wpcpe-release-date time[datetime]' );
		if ( ! timeEl ) {
			return;
		}
		var target = new Date( timeEl.getAttribute( 'datetime' ) );
		if ( isNaN( target.getTime() ) || target <= new Date() ) {
			return;
		}
		renderCountdown( notice, target );
	}

	/**
	 * Re-sync all active countdowns after tab becomes visible.
	 * setInterval drifts or pauses when a tab is hidden (browser throttling).
	 * The target Date is always UTC (datetime="...Z"), so all timezones are correct.
	 */
	function resyncCountdowns() {
		if ( document.hidden ) {
			return;
		}
		// Restart each active timer to force an immediate tick
		countdownTimers.forEach( function ( entry ) {
			clearInterval( entry.timer );
			var timeEl = entry.notice.querySelector( '.wpcpe-release-date time[datetime]' );
			if ( ! timeEl ) {
				return;
			}
			var target = new Date( timeEl.getAttribute( 'datetime' ) );
			if ( ! isNaN( target.getTime() ) && target > new Date() ) {
				// Re-render immediately, then continue every second
				var el = entry.notice.querySelector( '.wpcpe-countdown' );
				if ( el ) {
					entry.notice.removeChild( el );
				}
				renderCountdown( entry.notice, target );
			}
		} );
		// Remove entries that were cleared inside renderCountdown (expired)
		countdownTimers = countdownTimers.filter( function ( e ) {
			return !! e.timer;
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}

	// Re-sync when user returns to tab after sleep/switch
	document.addEventListener( 'visibilitychange', resyncCountdowns );

	/* ─── 4. Dynamic Content Integration (Quick View, Popups) ─────── */

	/**
	 * Scan a root element for new .wpcpe-product-notice containers
	 * and start countdowns / localise dates inside them.
	 * Safe to call multiple times — skips notices that already have a timer.
	 *
	 * @param {HTMLElement} [root]  Element to search within. Defaults to document.
	 */
	function initInContext( root ) {
		var ctx = root || document;

		// Localise dates inside the new content
		localiseAll();

		if ( ! isCountdownEnabled() ) {
			return;
		}

		var notices = ctx.querySelectorAll
			? ctx.querySelectorAll( '.wpcpe-product-notice' )
			: [];

		notices.forEach( function ( notice ) {
			// Skip if a countdown is already running for this notice
			var already = countdownTimers.some( function ( e ) {
				return e.notice === notice;
			} );
			if ( already ) {
				return;
			}

			var timeEl = notice.querySelector( '.wpcpe-release-date time[datetime]' );
			if ( ! timeEl ) {
				return;
			}

			var target = new Date( timeEl.getAttribute( 'datetime' ) );
			if ( isNaN( target.getTime() ) || target <= new Date() ) {
				return;
			}

			renderCountdown( notice, target );
		} );
	}

	/* --- Public API -------------------------------------------------- */

	/**
	 * window.wpcpeInitCountdowns( root )
	 *
	 * Call this after injecting pre-order notice HTML into the page.
	 * Accepts an optional root element to limit the search scope.
	 *
	 * @example
	 *   // In your quick view open callback:
	 *   window.wpcpeInitCountdowns( document.querySelector( '.quick-view-modal' ) );
	 */
	window.wpcpeInitCountdowns = initInContext;

	/* --- Custom event ------------------------------------------------ */

	/**
	 * Dispatch  document.dispatchEvent( new CustomEvent('wpcpe:content_loaded', { detail: { root: el } }) )
	 * to trigger countdown init for a specific container.
	 */
	document.addEventListener( 'wpcpe:content_loaded', function ( e ) {
		initInContext( e.detail && e.detail.root ? e.detail.root : null );
	} );

	/* --- Common quick view plugin events ----------------------------- */

	// YITH WooCommerce Quick View
	jQuery( document ).on( 'yith_wcqv_product_summary_loaded', function () {
		initInContext( document.querySelector( '#yith-quick-view-content' ) );
	} );

	// WooCommerce Quick View (official)
	jQuery( document ).on( 'wc_quick_view_open', function () {
		initInContext( document.querySelector( '.wc-quick-view-modal' ) );
	} );

	/* --- MutationObserver: auto-detect any new notices --------------- */

	if ( typeof MutationObserver !== 'undefined' ) {
		var observer = new MutationObserver( function ( mutations ) {
			mutations.forEach( function ( mutation ) {
				mutation.addedNodes.forEach( function ( node ) {
					if ( node.nodeType !== 1 ) {
						return; // Text nodes etc.
					}
					// Check if the added node itself is a notice
					if ( node.classList && node.classList.contains( 'wpcpe-product-notice' ) ) {
						initInContext( node.parentElement || document );
						return;
					}
					// Or contains notices
					if ( node.querySelector && node.querySelector( '.wpcpe-product-notice' ) ) {
						initInContext( node );
					}
				} );
			} );
		} );

		observer.observe( document.body, { childList: true, subtree: true } );
	}

} )();
