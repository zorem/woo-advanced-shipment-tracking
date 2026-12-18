<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WC_Advanced_Shipment_Tracking_Admin_Notice {

	/**
	 * Instance of this class.
	 *
	 * @var object Class Instance
	 */
	private static $instance;

	/**
	 * Whether the one-time .notice style reset for the cards has been printed.
	 *
	 * @var bool
	 */
	private static $pnotice_reset_printed = false;

	/**
	 * TrackShip free trial offer, shared by the admin notice and the settings
	 * banner (settings/partials/trackship-promo.php). Must match the TrackShip
	 * readme and trackship.com/pricing - change it here and both placements follow.
	 */
	const TRACKSHIP_TRIAL_DAYS      = 30;
	const TRACKSHIP_TRIAL_SHIPMENTS = 200;
	const TRACKSHIP_TRIAL_URL       = 'https://my.trackship.com/?register=1&promo=ast&utm_source=ast-free&utm_medium=plugin&utm_campaign=ast-trial-dec2026';

	/**
	 * Last moment of the TrackShip trial offer, in the site's timezone. After it,
	 * the notice and the settings banner retire themselves and the TrackShip tab
	 * goes back to its regular content.
	 */
	const TRACKSHIP_OFFER_ENDS = '2026-12-31 23:59:59';

	/**
	 * × / Dismiss hides the TrackShip notice for this long, per user.
	 */
	const TRACKSHIP_SNOOZE      = 90 * DAY_IN_SECONDS;
	const TRACKSHIP_SNOOZE_META = 'ast_trackship_notice_4_0_9_snoozed_until';

	public function __construct() {
		$this->init();
	}

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function init() {
		add_action( 'admin_init', array( $this, 'handle_dismissals' ) );

		// Priority 20 so admin_styles() (priority 4) has already run and
		// wp_style_is( 'zui' ) reports the settings-screen bundle correctly.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_notice_assets' ), 20 );

		// Admin notice: the TrackShip free trial.
		// Sales are announced with messages from zorem.com (includes/zorem-notices/).

		// TrackShip free trial (until the offer ends, unless TrackShip is active; snoozes 90 days per user).
		add_action( 'admin_notices', array( $this, 'ast_trackship_notice_4_0_9' ) );

		// Shortcode used by the settings screen to inject a status message inline.
		add_shortcode( 'ast_settings_admin_notice', array( $this, 'ast_settings_admin_notice' ) );

		// Shipping Carriers tab — DB update notice (above search).
		add_action( 'before_shipping_provider_list', array( $this, 'ast_db_update_notice' ) );
	}

	/* -----------------------------------------------------------------
	 * Shared helpers
	 * ----------------------------------------------------------------- */

	/**
	 * Verify the incoming dismiss request and persist the ignore flag.
	 * Registered dismiss endpoints live in one place so the caller stays trivial.
	 */
	public function handle_dismissals() {
		$map = array(
			'ast-3-9-2-db-update-notice-ignore' => array( 'ast_db_update_dismiss_notice', 'ast_3_9_2_db_update_notice_ignore' ),
		);
		foreach ( $map as $query_arg => list( $action, $option ) ) {
			if ( isset( $_GET[ $query_arg ], $_GET['nonce'] )
				&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), $action ) ) {
				update_option( $option, 'true' );
			}
		}

		// The TrackShip card snoozes per user.
		if ( isset( $_GET['ast-trackship-notice-4-0-9'], $_GET['nonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), 'ast_trackship_dismiss_notice_4_0_9' ) ) {
			update_user_meta( get_current_user_id(), self::TRACKSHIP_SNOOZE_META, time() + self::TRACKSHIP_SNOOZE );
		}
	}

	/**
	 * Build a nonced dismiss URL for the current request. Returned raw so callers
	 * can pick the right escaping for their context — esc_url() for an href,
	 * esc_attr() for a data-* attribute. Double-escaping breaks the URL because
	 * esc_url() converts `&` to `&amp;`, and esc_attr() over that yields
	 * `&amp;amp;`, which the browser only single-decodes when JS reads it. That
	 * left $.get() firing a malformed URL where only the first query arg reached
	 * the server, so the dismiss nonce check silently failed.
	 */
	private function dismiss_url( $query_arg, $nonce_action ) {
		return add_query_arg( array(
			$query_arg => 'true',
			'nonce'    => wp_create_nonce( $nonce_action ),
		) );
	}

	/**
	 * The TrackShip promo is only for stores that do not have TrackShip for
	 * WooCommerce installed. Installed counts whether the plugin is active or not:
	 * the function exists when it is active, and the plugin file is there when it
	 * is installed but deactivated. Public and static so the settings banner can use the same check.
	 *
	 * @return bool
	 */
	public static function trackship_in_use() {
		return function_exists( 'trackship_for_woocommerce' )
			|| file_exists( WP_PLUGIN_DIR . '/trackship-for-woocommerce/trackship-for-woocommerce.php' );
	}

	/**
	 * Whether the TrackShip trial offer is still running (until TRACKSHIP_OFFER_ENDS).
	 * Public and static so the settings banner and the TrackShip tab can use it.
	 *
	 * @return bool
	 */
	public static function trackship_offer_active() {
		$ends = new DateTime( self::TRACKSHIP_OFFER_ENDS, wp_timezone() );
		return time() <= $ends->getTimestamp();
	}

	/**
	 * TrackShip trial link. Every placement (notice, settings banner, TrackShip
	 * tab) uses the same link with the UTM tags already in TRACKSHIP_TRIAL_URL.
	 *
	 * @param string $placement Where the link is shown. Not added to the URL; kept
	 *                          so callers stay the same if per-placement tags return.
	 * @return string Raw URL; escape it at output.
	 */
	public static function trackship_trial_url( $placement = '' ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- See the docblock.
		return self::TRACKSHIP_TRIAL_URL;
	}

	/**
	 * Whether TrackShip for WooCommerce is active. The notice uses this, not
	 * trackship_in_use(): a store that has TrackShip installed but switched off
	 * still sees the notice.
	 *
	 * @return bool
	 */
	public static function trackship_active() {
		return function_exists( 'trackship_for_woocommerce' );
	}

	/**
	 * TrackShip trial card. Shows on every admin screen until the offer ends
	 * (TRACKSHIP_OFFER_ENDS), to users who manage the store, unless TrackShip is
	 * active or this user dismissed it. Independent of the other cards.
	 */
	private function trackship_notice_visible() {
		if ( ! self::trackship_offer_active() || ! current_user_can( 'manage_woocommerce' ) || self::trackship_active() ) {
			return false;
		}
		return (int) get_user_meta( get_current_user_id(), self::TRACKSHIP_SNOOZE_META, true ) <= time();
	}

	/**
	 * Load the .zui-pnotice component for notices that render on every admin
	 * screen. The settings screens already pull it in through the zui.css
	 * aggregator, so this only fires where that bundle is absent — the file is
	 * authored to work outside `.zui-scope` with hardcoded token fallbacks.
	 */
	public function enqueue_notice_assets() {
		// Only the notices hooked in init() need this file. If another notice is
		// hooked back, add its *_visible() check here too.
		if ( ! $this->trackship_notice_visible() ) {
			return;
		}

		$zui_dir  = wc_advanced_shipment_tracking()->plugin_dir_url() . 'assets/zui/';
		$zui_path = wc_advanced_shipment_tracking()->get_plugin_path() . '/assets/zui/';
		$css_file = $zui_path . 'css/components/plugin-notice.css';
		// Versioned off the file itself, not the library VERSION: a consumer-side
		// edit to the component leaves that version untouched, so browsers keep
		// serving the stale copy and the card renders half-styled until a manual
		// reload. The mtime changes with every edit and stays cacheable after.
		$zui_ver  = file_exists( $css_file ) ? filemtime( $css_file ) : wc_advanced_shipment_tracking()->version;
		wp_enqueue_style( 'zui-pnotice', $zui_dir . 'css/components/plugin-notice.css', array(), $zui_ver );
	}

	/**
	 * AST's entry from the shared ZUI brand registry — icon key plus the emblem
	 * colour pair, so a notice emblem matches the settings-header emblem without
	 * hardcoding either. Falls back to the AST values if the lookup ever misses.
	 *
	 * @return array
	 */
	private function zui_brand() {
		require_once SHIPMENT_TRACKING_PATH . '/assets/zui/brand.php';
		require_once SHIPMENT_TRACKING_PATH . '/assets/zui/icons.php';

		$brand = zui_get_plugin_brand( 'woo-advanced-shipment-tracking/woocommerce-advanced-shipment-tracking.php' );
		if ( ! is_array( $brand ) ) {
			$brand = array(
				'icon'         => 'package',
				'emblem_bg'    => '#DBEAFE',
				'emblem_color' => '#2563EB',
			);
		}
		return $brand;
	}

	/**
	 * Open a .zui-pnotice card with the library's documented shell: brand
	 * emblem, then the body wrapper the caller fills. Both cards carry the same
	 * emblem, so building it in one place keeps them in sync with the
	 * settings-header emblem via brand.php.
	 *
	 * @param string     $id          DOM id, also used by the behaviour script.
	 * @param string     $dismiss_url Raw nonced dismiss URL.
	 * @param array|null $brand       Emblem override (icon, emblem_bg, emblem_color) for
	 *                                cards about another product. Defaults to AST's.
	 *                                An 'emoji' key prints that character instead of
	 *                                the icon (ZUI has no icon for some campaigns).
	 *                                An 'image' key (URL) prints that image instead,
	 *                                for another product's own logo.
	 */
	private function open_pnotice( $id, $dismiss_url, $brand = null ) {
		$this->zui_brand(); // Loads icons.php even when the emblem is overridden.
		$brand        = $brand ? $brand : $this->zui_brand();
		$emblem_style = sprintf(
			'--zui-pnotice-avatar-bg:%s;--zui-pnotice-avatar-color:%s;',
			$brand['emblem_bg'],
			$brand['emblem_color']
		);
		?>
		<?php if ( ! self::$pnotice_reset_printed ) : ?>
			<?php self::$pnotice_reset_printed = true; ?>
			<style>
				/* The cards carry core's .notice class (see below). Undo the parts of
				   core's .notice / .wrap .notice / .notice p styles that would
				   otherwise reshape the ZUI card. */
				/* WooCommerce pages add their own .notice margin and padding; the
				   IDs keep the card's ZUI spacing above those rules. */
				#wpbody #wpbody-content .zui-pnotice.notice { margin: 12px 0; padding: 18px 20px; }
				#wpbody #wpbody-content .zui-pnotice.notice p.zui-pnotice__text { margin: 0; padding: 0; }
				/* Core and WooCommerce colour and underline links inside .notice;
				   the ID raises specificity above those rules. */
				#wpbody .zui-pnotice.notice a.zui-pnotice__btn { color: #fff; text-decoration: none; box-shadow: none; }
				#wpbody .zui-pnotice.notice a.zui-pnotice__btn--ghost { color: #1e293b; }
			</style>
		<?php endif; ?>
		<?php
		/*
		 * "notice" is core's notice class. WooCommerce pages (Orders, Edit order,
		 * and the other WooCommerce screens) print admin notices inside a hidden
		 * wrapper, and only elements with div.notice / .updated / .error are moved
		 * out of it into view. Without this class the card is printed but never seen.
		 */
		?>
		<div class="zui-pnotice notice" id="<?php echo esc_attr( $id ); ?>" role="status" data-dismiss-url="<?php echo esc_attr( $dismiss_url ); ?>">

			<span class="zui-pnotice__avatar" aria-hidden="true" style="<?php echo esc_attr( $emblem_style ); ?>">
				<?php
				if ( ! empty( $brand['svg'] ) ) {
					echo $brand['svg']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed SVG markup defined in this class, no user input.
				} elseif ( ! empty( $brand['image'] ) ) {
					echo '<img src="' . esc_url( $brand['image'] ) . '" alt="" width="24" height="24">';
				} elseif ( ! empty( $brand['emoji'] ) ) {
					echo esc_html( $brand['emoji'] );
				} else {
					zui_icon( $brand['icon'] );
				}
				?>
			</span>

			<div class="zui-pnotice__body">
		<?php
	}

	/**
	 * Close the card started by open_pnotice() and emit its behaviour script.
	 *
	 * @param string $id DOM id passed to open_pnotice().
	 */
	private function close_pnotice( $id ) {
		?>
			</div>

			<button type="button" class="zui-pnotice__close" aria-label="<?php esc_attr_e( 'Dismiss', 'woo-advanced-shipment-tracking' ); ?>">&times;</button>
		</div>
		<?php
		$this->pnotice_behavior_script( $id );
	}

	/**
	 * Gutter fix + dismissal for one .zui-pnotice card, matching the
	 * component's JS contract (nothing is auto-wired; the consumer decides).
	 * Printed per card rather than once at admin_footer so the margin is set
	 * before the card is painted — at footer time the browser has already laid
	 * the notice out and the correction shows up as a visible sideways jump.
	 *
	 * @param string $id DOM id of the card.
	 */
	private function pnotice_behavior_script( $id ) {
		?>
		<script>
		( function () {
			var notice = document.getElementById( <?php echo wp_json_encode( $id ); ?> );
			if ( ! notice ) {
				return;
			}

			// Left gutter. wp-admin normally supplies it through #wpcontent's
			// 20px padding-left, but any plugin screen running a full-bleed app
			// zeroes that padding — and CSS cannot ask whether it is still
			// there. Naming those screens breaks the moment another plugin uses
			// a different wrapper, so measure what the page actually has and top
			// it up to 20px. Works on every screen without knowing any of them.
			//
			// Measured from where the card actually sits, not from #wpcontent's
			// padding alone: on WooCommerce pages #wpcontent has no padding but
			// .wrap adds 20px, so topping up from #wpcontent doubled the gutter.
			// Core moves div.notice under the page heading on DOM ready, so it is
			// measured again on load, once the card is in its final place.
			function fixGutter() {
				var content = document.getElementById( 'wpcontent' );
				notice.style.marginLeft = '';
				var box = notice.getBoundingClientRect();
				if ( ! content || ! box.width ) {
					return;
				}
				var gap = box.left - content.getBoundingClientRect().left;
				if ( gap < 20 ) {
					notice.style.marginLeft = ( 20 - gap ) + 'px';
				}
			}
			fixGutter();
			window.addEventListener( 'load', fixGutter );

			notice.addEventListener( 'click', function ( e ) {
				// The CTA opens in a new tab and must leave this page alone.
				// Nothing here touches it, but admin screens are full of
				// document-level click handlers from other plugins, so the event
				// is stopped at the card rather than left to bubble into one.
				if ( e.target.closest( '.zui-pnotice__btn' ) ) {
					e.stopPropagation();
					return;
				}

				// Only the explicit dismiss controls store the flag. Opening the
				// review or pricing page is not proof the user acted on it —
				// plenty of people get sidetracked on the way — so the card
				// stays until the user says so themselves.
				if ( ! e.target.closest( '.zui-pnotice__close, .zui-pnotice__link' ) ) {
					return;
				}
				notice.setAttribute( 'hidden', '' );
				fetch( notice.dataset.dismissUrl, { credentials: 'same-origin' } );
			} );
		}() );
		</script>
		<?php
	}

	/* -----------------------------------------------------------------
	 * Notice: settings admin message shortcode
	 * ----------------------------------------------------------------- */

	public function ast_settings_admin_notice() {
		ob_start();
		include 'views/admin_message_panel.php';
		return ob_get_clean();
	}

	/* -----------------------------------------------------------------
	 * Notice: TrackShip free trial
	 * ----------------------------------------------------------------- */

	/**
	 * TrackShip trial card on the shared .zui-pnotice shell, in TrackShip green
	 * with the TrackShip logo, so it reads as a separate service and not as an
	 * AST tier. The copy never says "upgrade" for the same reason.
	 *
	 * "How TrackShip works" opens AST's own TrackShip tab. "Start free trial"
	 * carries utm_medium=admin-notice so it can be compared with the banner.
	 */
	public function ast_trackship_notice_4_0_9() {
		if ( ! $this->trackship_notice_visible() ) {
			return;
		}

		$trial_url   = self::trackship_trial_url( 'admin-notice' );
		$tab_url     = admin_url( 'admin.php?page=woocommerce-advanced-shipment-tracking&tab=trackship' );
		$dismiss_url = $this->dismiss_url( 'ast-trackship-notice-4-0-9', 'ast_trackship_dismiss_notice_4_0_9' );
		?>
		<style>
			#ast-trackship-notice-4-0-9 { --zui-pnotice-accent: #22C99A; }
			/* The component crops an image emblem to a full-size circle (meant for
			   photos), which clips the logo's corners. Show the logo whole instead. */
			#ast-trackship-notice-4-0-9 .zui-pnotice__avatar img { width: 24px; height: 24px; border-radius: 0; object-fit: contain; }
			#ast-trackship-notice-4-0-9 .zui-pnotice__btn:not(.zui-pnotice__btn--ghost) { background: #14A37C; }
			#ast-trackship-notice-4-0-9 .zui-pnotice__btn:not(.zui-pnotice__btn--ghost):hover { background: #0F8A68; }
			#ast-trackship-notice-4-0-9 .ast-ts-chips { display: flex; flex-wrap: wrap; gap: 6px; margin: 10px 0 0; padding: 0; list-style: none; }
			#ast-trackship-notice-4-0-9 .ast-ts-chip { margin: 0; padding: 3px 10px; border-radius: 999px; background: #E8FAF4; color: #0F7A5C; font-size: 12px; font-weight: 600; line-height: 1.5; }
			#ast-trackship-notice-4-0-9 .ast-ts-chip--plain { background: #F1F5F9; color: #475569; }
		</style>
		<?php
		$this->open_pnotice( 'ast-trackship-notice-4-0-9', $dismiss_url, array(
			'image'        => wc_advanced_shipment_tracking()->plugin_dir_url() . 'assets/images/trackship.png',
			'emblem_bg'    => '#E8FAF4',
			'emblem_color' => '#0F7A5C',
		) );
		?>
				<strong class="zui-pnotice__title"><?php esc_html_e( 'Your customers are still checking the carrier’s site', 'woo-advanced-shipment-tracking' ); ?></strong>
				<p class="zui-pnotice__text"><?php esc_html_e( 'You add the tracking number; TrackShip does the rest. It follows every shipment across 1000+ carriers and keeps your customer posted by email and SMS — on a tracking page that lives on your store, not the carrier’s.', 'woo-advanced-shipment-tracking' ); ?></p>

				<ul class="ast-ts-chips">
					<li class="ast-ts-chip">
						<?php
						/* translators: %d: number of trial days. */
						echo esc_html( sprintf( __( '✓ %d-day free trial', 'woo-advanced-shipment-tracking' ), self::TRACKSHIP_TRIAL_DAYS ) );
						?>
					</li>
					<li class="ast-ts-chip">
						<?php
						/* translators: %d: number of free shipments in the trial. */
						echo esc_html( sprintf( __( '✓ %d free shipments', 'woo-advanced-shipment-tracking' ), self::TRACKSHIP_TRIAL_SHIPMENTS ) );
						?>
					</li>
					<li class="ast-ts-chip ast-ts-chip--plain"><?php esc_html_e( 'No credit card', 'woo-advanced-shipment-tracking' ); ?></li>
				</ul>

				<div class="zui-pnotice__actions">
					<a class="zui-pnotice__btn" href="<?php echo esc_url( $trial_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start free trial', 'woo-advanced-shipment-tracking' ); ?></a>
					<a class="zui-pnotice__btn zui-pnotice__btn--ghost" href="<?php echo esc_url( $tab_url ); ?>"><?php esc_html_e( 'How TrackShip works', 'woo-advanced-shipment-tracking' ); ?></a>
					<button type="button" class="zui-pnotice__link"><?php esc_html_e( 'Dismiss', 'woo-advanced-shipment-tracking' ); ?></button>
				</div>
		<?php
		$this->close_pnotice( 'ast-trackship-notice-4-0-9' );
	}

	/* -----------------------------------------------------------------
	 * Notice: Shipping-carriers DB update (above search on carriers tab)
	 * -----------------------------------------------------------------
	 * Built on the shared .zui-notice library component
	 * (assets/zui/css/components/notice.css). Variants (--info / --success /
	 * --error) drive accent + tint, so we don't ship a separate colour system.
	 * The dismiss option name is version-tagged (matches PRO's ast_3_2_...
	 * pattern), so bumping the plugin version resurfaces the notice for
	 * existing users after a carrier-DB refresh ships.
	 */
	public function ast_db_update_notice() {
		if ( get_option( 'ast_3_9_2_db_update_notice_ignore' ) ) {
			return;
		}
		$dismiss_url = $this->dismiss_url( 'ast-3-9-2-db-update-notice-ignore', 'ast_db_update_dismiss_notice' );
		?>
		<div class="zui-notice zui-notice--info ast-carriers-update-notice" id="ast-db-update-notice" role="status" data-dismiss-url="<?php echo esc_attr( $dismiss_url ); ?>">
			<span class="zui-notice__icon">
				<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" width="20" height="20"><polyline points="23 4 23 10 17 10"/><path d="M20.49 15a9 9 0 1 1-.08-3.8"/></svg>
			</span>
			<div class="zui-notice__body">
				<strong class="zui-notice__title"><?php esc_html_e( 'New shipping carriers available', 'woo-advanced-shipment-tracking' ); ?></strong>
				<p class="zui-notice__text"><?php esc_html_e( 'Update your carriers list to add the latest providers.', 'woo-advanced-shipment-tracking' ); ?></p>
			</div>
			<div class="ast-carriers-update-notice__actions">
				<button type="button" class="zui-btn-primary" id="ast-notice-update-btn">
					<?php esc_html_e( 'Update Carriers', 'woo-advanced-shipment-tracking' ); ?>
				</button>
			</div>
			<button type="button" class="zui-notice__close" id="ast-notice-dismiss-btn" aria-label="<?php esc_attr_e( 'Dismiss', 'woo-advanced-shipment-tracking' ); ?>">&times;</button>
		</div>
		<?php
	}
}
