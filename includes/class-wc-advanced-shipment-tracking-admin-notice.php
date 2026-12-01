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
	 * BFCM 2026 sale window, in the site's timezone. The notice shows from the
	 * first moment to the last and retires itself afterwards. Nothing else
	 * hides it except the per-user dismiss.
	 */
	const BFCM_STARTS = '2026-11-19 00:00:00';
	const BFCM_ENDS   = '2026-12-01 23:59:59';

	/**
	 * User meta flag for the BFCM notice. Dismissal is per user, not site-wide.
	 */
	const BFCM_DISMISS_META = 'ast_bfcm_2026_notice_dismissed';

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
	 * The TrackShip notice waits until the store has added tracking to this many
	 * orders (ast_shipped_orders_count) and AST has been around for
	 * TRACKSHIP_MIN_AGE, so the pitch lands after the manual work is felt.
	 */
	const TRACKSHIP_MIN_ORDERS = 5;
	const TRACKSHIP_MIN_AGE    = 7 * DAY_IN_SECONDS;

	/**
	 * × / Dismiss hides the TrackShip notice for this long, per user.
	 */
	const TRACKSHIP_SNOOZE      = 90 * DAY_IN_SECONDS;
	const TRACKSHIP_SNOOZE_META = 'ast_trackship_notice_4_0_9_snoozed_until';

	/**
	 * Zorem Delivery Timeline - wp.org slug (also its plugin folder) and the
	 * option that stores the dismiss. The card hides once the plugin is installed.
	 */
	const DELIVERY_TIMELINE_SLUG   = 'zorem-delivery-timeline-for-woocommerce';
	const DELIVERY_TIMELINE_IGNORE = 'ast_delivery_timeline_notice_4_0_9_ignore';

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

		// Admin notices: the BFCM sale (retires itself after Dec 1), the TrackShip
		// free trial and Zorem Delivery Timeline. The older notices were removed in 4.0.9.

		// Counts every order's first tracking number, whichever path added it
		// (meta box, CSV, REST API, helper functions). The TrackShip notice waits
		// for TRACKSHIP_MIN_ORDERS on this count.
		add_action( 'update_order_status_after_adding_tracking', array( $this, 'count_shipped_order' ), 20, 2 );

		// BFCM 2026 sale (Nov 19 - Dec 1, dismissible per user).
		add_action( 'admin_notices', array( $this, 'ast_bfcm_notice' ) );

		// TrackShip free trial (every admin screen except AST settings, snoozes 90 days per user).
		add_action( 'admin_init', array( $this, 'record_first_seen' ) );
		add_action( 'admin_notices', array( $this, 'ast_trackship_notice_4_0_9' ) );

		// Zorem Delivery Timeline announcement (permanently dismissible).
		add_action( 'admin_notices', array( $this, 'ast_delivery_timeline_notice_4_0_9' ) );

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

		// The BFCM card is dismissed per user, so it goes to user meta.
		if ( isset( $_GET['ast-bfcm-2026-notice'], $_GET['nonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), 'ast_bfcm_2026_dismiss_notice' ) ) {
			update_user_meta( get_current_user_id(), self::BFCM_DISMISS_META, 1 );
		}

		// The Delivery Timeline card is dismissed for the whole site.
		if ( isset( $_GET['ast-delivery-timeline-notice-4-0-9'], $_GET['nonce'] )
			&& wp_verify_nonce( sanitize_key( wp_unslash( $_GET['nonce'] ) ), 'ast_delivery_timeline_dismiss_notice_4_0_9' ) ) {
			update_option( self::DELIVERY_TIMELINE_IGNORE, 'true' );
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
	 * The AST settings screen renders its own in-page banner, so the admin
	 * notices are not shown there.
	 */
	private function is_ast_settings_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check.
		return 'woocommerce-advanced-shipment-tracking' === $page;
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
	 * Store the first time AST ran in wp-admin, so the TrackShip notice can wait
	 * TRACKSHIP_MIN_AGE. add_option() never overwrites, so this is set once. On
	 * stores that update from an older version, the clock starts at the update.
	 */
	public function record_first_seen() {
		add_option( 'ast_first_seen', time(), '', false );
	}

	/**
	 * TrackShip trial card. On every admin screen except the AST settings screen
	 * (that one has the TrackShip banner), once the store has added tracking to
	 * TRACKSHIP_MIN_ORDERS orders and AST has been around for TRACKSHIP_MIN_AGE.
	 * Shows alongside the BFCM card while the sale runs; the two are independent.
	 */
	private function trackship_notice_visible() {
		// Every admin screen except AST's own settings, which carry the TrackShip banner instead.
		if ( ! self::trackship_offer_active() || $this->is_ast_settings_screen() || ! current_user_can( 'manage_woocommerce' ) || self::trackship_in_use() ) {
			return false;
		}
		if ( (int) get_option( 'ast_shipped_orders_count', 0 ) < self::TRACKSHIP_MIN_ORDERS ) {
			return false;
		}
		$first_seen = (int) get_option( 'ast_first_seen', 0 );
		if ( ! $first_seen || time() - $first_seen < self::TRACKSHIP_MIN_AGE ) {
			return false;
		}
		return (int) get_user_meta( get_current_user_id(), self::TRACKSHIP_SNOOZE_META, true ) <= time();
	}

	/**
	 * BFCM 2026 card. Only inside the sale window, only for administrators
	 * (they make the purchase), never on the AST settings screen (that screen
	 * has its own BFCM banner, see settings/partials/pro-promo.php), and not
	 * once AST PRO is active. Independent of the TrackShip card - both can show.
	 */
	private function bfcm_notice_visible() {
		$starts = new DateTime( self::BFCM_STARTS, wp_timezone() );
		$ends   = new DateTime( self::BFCM_ENDS, wp_timezone() );
		$now    = time();
		if ( $now < $starts->getTimestamp() || $now > $ends->getTimestamp() ) {
			return false;
		}
		if ( class_exists( 'ast_pro' ) || $this->is_ast_settings_screen() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		return ! get_user_meta( get_current_user_id(), self::BFCM_DISMISS_META, true );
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
		if ( ! $this->bfcm_notice_visible() && ! $this->trackship_notice_visible() && ! $this->delivery_timeline_notice_visible() ) {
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
	 * Shipped-orders counter (used by the TrackShip notice)
	 * ----------------------------------------------------------------- */

	/**
	 * Count an order the first time it gets a tracking number. Runs after the
	 * item is saved, so a single stored item means this was the order's first —
	 * extra tracking numbers on the same order don't inflate the count.
	 *
	 * @param string   $status_shipped Unused.
	 * @param WC_Order $order          Order the tracking was added to.
	 */
	public function count_shipped_order( $status_shipped, $order ) {
		$items = $order->get_meta( '_wc_shipment_tracking_items', true );
		if ( ! is_array( $items ) || 1 !== count( $items ) ) {
			return;
		}
		update_option( 'ast_shipped_orders_count', (int) get_option( 'ast_shipped_orders_count', 0 ) + 1, false );
	}

	/* -----------------------------------------------------------------
	 * Notice: BFCM 2026 sale (BFCM40)
	 * ----------------------------------------------------------------- */

	/**
	 * Black Friday / Cyber Monday 2026 card on the shared .zui-pnotice shell,
	 * with a black accent and a shopping-bag emblem so it reads as the sale
	 * rather than the everyday AST PRO card. The only controls are the
	 * upgrade button and the x, which dismisses it for this user only.
	 *
	 * The link carries its own campaign (bfcm-2026) and placement, so sale
	 * traffic from the notice and from the settings banner can be told apart
	 * in GA4.
	 */
	public function ast_bfcm_notice() {
		if ( ! $this->bfcm_notice_visible() ) {
			return;
		}

		$upgrade_url = ast_utm_url( 'https://www.zorem.com/product/woocommerce-advanced-shipment-tracking/', 'admin-notice', 'bfcm-2026' );
		$dismiss_url = $this->dismiss_url( 'ast-bfcm-2026-notice', 'ast_bfcm_2026_dismiss_notice' );
		$ends        = new DateTime( self::BFCM_ENDS, wp_timezone() );
		?>
		<style>
			#ast-bfcm-notice { --zui-pnotice-accent: #0F172A; }
			#ast-bfcm-notice .zui-pnotice__avatar { font-size: 22px; }
			#ast-bfcm-notice .ast-bfcm-coupon { padding: 1px 7px; background: #F1F5F9; border: 1px dashed #CBD5E1; border-radius: 5px; font-family: ui-monospace, SFMono-Regular, Consolas, monospace; font-size: 12px; font-weight: 700; letter-spacing: 0.06em; color: #0F172A; }
			#ast-bfcm-notice .ast-bfcm-old { text-decoration: line-through; color: #94A3B8; }
			#ast-bfcm-notice .ast-bfcm-new { font-weight: 700; color: #0F172A; }
			#ast-bfcm-notice .ast-bfcm-sep { margin: 0 4px; color: #CBD5E1; }
		</style>
		<?php
		$this->open_pnotice( 'ast-bfcm-notice', $dismiss_url, array(
			'emoji'        => '🛍️',
			'emblem_bg'    => '#0F172A',
			'emblem_color' => '#FFFFFF',
		) );
		?>
				<strong class="zui-pnotice__title"><?php esc_html_e( 'Black Friday: 40% off Advanced Shipment Tracking PRO — only sale of the year', 'woo-advanced-shipment-tracking' ); ?></strong>
				<p class="zui-pnotice__text">
					<?php
					echo wp_kses_post( sprintf(
						/* translators: %s: coupon code. */
						esc_html__( 'Use code %s at checkout', 'woo-advanced-shipment-tracking' ),
						'<code class="ast-bfcm-coupon">BFCM40</code>'
					) );
					?>
					<span class="ast-bfcm-sep" aria-hidden="true">·</span><span class="ast-bfcm-old">$129</span> → <span class="ast-bfcm-new">$77</span>
					<span class="ast-bfcm-sep" aria-hidden="true">·</span><?php esc_html_e( 'New purchases only', 'woo-advanced-shipment-tracking' ); ?>
					<span class="ast-bfcm-sep" aria-hidden="true">·</span>
					<?php
					/* translators: %s: date the sale ends. */
					printf( esc_html__( 'Ends %s', 'woo-advanced-shipment-tracking' ), esc_html( wp_date( 'M j, Y', $ends->getTimestamp() ) ) );
					?>
				</p>

				<div class="zui-pnotice__actions">
					<a class="zui-pnotice__btn" href="<?php echo esc_url( $upgrade_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Upgrade → $77', 'woo-advanced-shipment-tracking' ); ?></a>
				</div>
		<?php
		$this->close_pnotice( 'ast-bfcm-notice' );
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
	 * Notice: Zorem Delivery Timeline (free plugin)
	 * ----------------------------------------------------------------- */

	/**
	 * Delivery Timeline card. Installing a plugin is an admin job, so it needs
	 * install_plugins. Not on the AST settings screen, and hidden once the plugin
	 * is installed (active or not) or the card has been dismissed.
	 *
	 * @return bool
	 */
	private function delivery_timeline_notice_visible() {
		if ( get_option( self::DELIVERY_TIMELINE_IGNORE ) || $this->is_ast_settings_screen() || ! current_user_can( 'install_plugins' ) ) {
			return false;
		}
		return ! is_dir( WP_PLUGIN_DIR . '/' . self::DELIVERY_TIMELINE_SLUG );
	}

	/**
	 * Zorem Delivery Timeline announcement on the shared .zui-pnotice shell, in
	 * AST blue with a calendar-check emblem. Both links carry utm tags with
	 * their own campaign, so this traffic can be told apart in GA4.
	 */
	public function ast_delivery_timeline_notice_4_0_9() {
		if ( ! $this->delivery_timeline_notice_visible() ) {
			return;
		}

		$utm         = array(
			'utm_source'   => 'ast-free',
			'utm_medium'   => 'admin-notice',
			'utm_campaign' => 'delivery-timeline',
		);
		$install_url = add_query_arg( $utm + array( 'utm_content' => 'install' ), 'https://wordpress.org/plugins/' . self::DELIVERY_TIMELINE_SLUG . '/' );
		$learn_url   = add_query_arg( $utm + array( 'utm_content' => 'learn-more' ), 'https://docs.zorem.com/docs/estimated-delivery-date/' );
		$dismiss_url = $this->dismiss_url( 'ast-delivery-timeline-notice-4-0-9', 'ast_delivery_timeline_dismiss_notice_4_0_9' );
		?>
		<style>
			/* NEW badge in front of the title, centred on the title line. */
			#ast-delivery-timeline-notice-4-0-9 .ast-dt-title { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
			#ast-delivery-timeline-notice-4-0-9 .ast-dt-new { display: inline-flex; align-items: center; height: 20px; padding: 0 8px; border-radius: 999px; background: #3B64D3; color: #fff; font-size: 10.5px; font-weight: 800; letter-spacing: 0.08em; line-height: 1; }
		</style>
		<?php
		$this->open_pnotice( 'ast-delivery-timeline-notice-4-0-9', $dismiss_url, array(
			'svg'          => '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4"/><path d="M8 2v4"/><path d="M3 10h18"/><path d="m9 16 2 2 4-4"/></svg>',
			'emblem_bg'    => '#3B64D3',
			'emblem_color' => '#FFFFFF',
		) );
		?>
				<strong class="zui-pnotice__title ast-dt-title"><span class="ast-dt-new"><?php esc_html_e( 'NEW', 'woo-advanced-shipment-tracking' ); ?></span><span><?php esc_html_e( 'Show delivery dates before customers buy', 'woo-advanced-shipment-tracking' ); ?></span></strong>
				<p class="zui-pnotice__text"><?php esc_html_e( 'Zorem Delivery Timeline shows customers a clear “Get it by” delivery estimate on your product, cart and checkout pages, so they know when their order will arrive before they check out. Free on WordPress.org.', 'woo-advanced-shipment-tracking' ); ?></p>

				<div class="zui-pnotice__actions">
					<a class="zui-pnotice__btn" href="<?php echo esc_url( $install_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Install free plugin', 'woo-advanced-shipment-tracking' ); ?></a>
					<a class="zui-pnotice__btn zui-pnotice__btn--ghost" href="<?php echo esc_url( $learn_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'woo-advanced-shipment-tracking' ); ?></a>
				</div>
		<?php
		$this->close_pnotice( 'ast-delivery-timeline-notice-4-0-9' );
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
