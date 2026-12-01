<?php
/**
 * AST - Settings screen: TrackShip free trial banner.
 *
 * Sits directly under the top tab bar, below the sale banner (pro-promo.php)
 * while that one runs. Shows until TRACKSHIP_OFFER_ENDS.
 *
 * Not dismissible: it is one compact row above the settings, not inside them.
 * It is skipped on the TrackShip tab (already a full TrackShip page) and on
 * Go Pro (already an upgrade page), and hidden once TrackShip is active or the
 * store is connected.
 *
 * The offer and the link come from WC_Advanced_Shipment_Tracking_Admin_Notice,
 * so the banner and the admin notice always say the same thing. The link
 * carries utm_medium=settings-banner so the two placements can be compared.
 *
 * @package WooCommerce_Advanced_Shipment_Tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- These are presentation variables local to this template, not true globals.

if ( ! class_exists( 'WC_Advanced_Shipment_Tracking_Admin_Notice' ) || ! WC_Advanced_Shipment_Tracking_Admin_Notice::trackship_offer_active() || WC_Advanced_Shipment_Tracking_Admin_Notice::trackship_in_use() ) {
	return;
}

// Same skip list format as pro-promo.php; ast-settings.js reads it off the
// banner to keep it in sync when tabs swap without a reload.
$ast_ts_promo_skip_tabs = array( 'addons', 'trackship' );
$ast_ts_promo_tab       = isset( $ast_active_tab ) ? $ast_active_tab : 'settings';
$ast_ts_promo_days      = WC_Advanced_Shipment_Tracking_Admin_Notice::TRACKSHIP_TRIAL_DAYS;
$ast_ts_promo_shipments = WC_Advanced_Shipment_Tracking_Admin_Notice::TRACKSHIP_TRIAL_SHIPMENTS;
$ast_ts_promo_url       = WC_Advanced_Shipment_Tracking_Admin_Notice::trackship_trial_url( 'settings-banner' );
$ast_ts_promo_logo      = wc_advanced_shipment_tracking()->plugin_dir_url() . 'assets/images/trackship-logo-white.png';
?>
<div class="ast-promo ast-promo--trackship" role="status" data-ast-promo-skip-tabs="<?php echo esc_attr( implode( ' ', $ast_ts_promo_skip_tabs ) ); ?>" <?php echo in_array( $ast_ts_promo_tab, $ast_ts_promo_skip_tabs, true ) ? 'hidden' : ''; ?>>

	<div class="ast-promo__panel" aria-hidden="true">
		<span class="ast-promo__logo"><img src="<?php echo esc_url( $ast_ts_promo_logo ); ?>" alt="" width="140" height="21"></span>
		<?php
		// The numbers are wrapped in their own span so they show in TrackShip green.
		$ast_ts_promo_hl = '<span class="ast-promo__hl">%s</span>';
		?>
		<span class="ast-promo__panel-line">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: trial length, e.g. "30-day". */
					__( '%s free trial', 'woo-advanced-shipment-tracking' ),
					sprintf(
						$ast_ts_promo_hl,
						/* translators: %s: number of trial days. */
						esc_html( sprintf( __( '%s-day', 'woo-advanced-shipment-tracking' ), number_format_i18n( $ast_ts_promo_days ) ) )
					)
				),
				array( 'span' => array( 'class' => true ) )
			);
			?>
		</span>
		<span class="ast-promo__panel-line">
			<?php
			echo wp_kses(
				sprintf(
					/* translators: %s: number of free shipments in the trial. */
					__( '%s free shipments', 'woo-advanced-shipment-tracking' ),
					sprintf( $ast_ts_promo_hl, esc_html( number_format_i18n( $ast_ts_promo_shipments ) ) )
				),
				array( 'span' => array( 'class' => true ) )
			);
			?>
		</span>
	</div>

	<div class="ast-promo__body">

		<div class="ast-promo__copy">
			<strong class="ast-promo__title"><?php esc_html_e( 'Stop answering “Where is my order?” emails', 'woo-advanced-shipment-tracking' ); ?></strong>
			<p class="ast-promo__text"><?php esc_html_e( 'You already add the tracking number. TrackShip takes it from there — following every shipment across 1000+ carriers and telling your customer by email and SMS until it arrives.', 'woo-advanced-shipment-tracking' ); ?></p>
		</div>

		<a class="ast-promo__cta" href="<?php echo esc_url( $ast_ts_promo_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Start free trial', 'woo-advanced-shipment-tracking' ); ?></a>

	</div>

</div>
