<?php
/**
 * TrackShip integration tab — re-skinned to match the AST PRO TrackShip hero.
 *
 * Pure marketing landing: no AJAX, no form submit, no nonce. The only live
 * contracts are the `trackship_script` enqueue and the wordpress.org install
 * URL, both preserved verbatim. Markup mirrors the AST PRO dark hero design
 * (glow orbs + gradient TrackShip wordmark + 2×2 feature grid + testimonial
 * card) so the free and pro plugins read as siblings.
 *
 * @package wc_advanced_shipment_tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * PHPCS / Plugin Check suppressions for this file.
 *
 * WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound: These are presentation variables
 * local to this template, not true globals. The names are also part of the template contract for themes
 * overriding this file.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- These are presentation variables local to this template, not true globals.

wp_enqueue_script( 'trackship_script' );

if ( ! function_exists( 'zui_icon' ) ) {
	require_once dirname( __DIR__, 2 ) . '/assets/zui/icons.php';
}

$ast_ts_logo        = wc_advanced_shipment_tracking()->plugin_dir_url() . 'assets/images/trackship.png';
$ast_ts_install_url = 'https://wordpress.org/plugins/trackship-for-woocommerce/';
$ast_ts_learn_url   = 'https://www.trackship.com/';

// Trial offer - same source as the TrackShip admin notice and settings banner.
$ast_ts_trial_days      = class_exists( 'WC_Advanced_Shipment_Tracking_Admin_Notice' ) ? WC_Advanced_Shipment_Tracking_Admin_Notice::TRACKSHIP_TRIAL_DAYS : 30;
$ast_ts_trial_shipments = class_exists( 'WC_Advanced_Shipment_Tracking_Admin_Notice' ) ? WC_Advanced_Shipment_Tracking_Admin_Notice::TRACKSHIP_TRIAL_SHIPMENTS : 200;
$ast_ts_trial_url       = class_exists( 'WC_Advanced_Shipment_Tracking_Admin_Notice' ) ? WC_Advanced_Shipment_Tracking_Admin_Notice::trackship_trial_url( 'trackship-tab' ) : 'https://my.trackship.com/?register=1&promo=ast&utm_source=ast-free&utm_medium=plugin&utm_campaign=ast-trial-dec2026';

// The offer strip, the "Start free trial" button and the offer text in the card
// show only while the offer runs; after it ends the tab shows its regular content.
$ast_ts_offer_active = class_exists( 'WC_Advanced_Shipment_Tracking_Admin_Notice' ) && WC_Advanced_Shipment_Tracking_Admin_Notice::trackship_offer_active();

$ast_ts_features = array(
	__( 'Branded tracking experience in your store', 'woo-advanced-shipment-tracking' ),
	__( 'Automate your post-shipping workflow', 'woo-advanced-shipment-tracking' ),
	__( 'Amazon-style post-purchase experience', 'woo-advanced-shipment-tracking' ),
	__( 'Reduce time spent on customer service', 'woo-advanced-shipment-tracking' ),
);

$ast_ts_cards = array(
	array(
		'icon'   => 'globe',
		'tint'   => '#eff6ff',
		'accent' => '#2563eb',
		'title'  => __( 'Real-time Tracking', 'woo-advanced-shipment-tracking' ),
		'desc'   => __( 'Automatically track shipments across 1010+ carriers worldwide with instant status updates.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		'icon'   => 'mail',
		'tint'   => '#ede9fe',
		'accent' => '#7c3aed',
		'title'  => __( 'Automated Emails', 'woo-advanced-shipment-tracking' ),
		'desc'   => __( 'Trigger custom email notifications based on delivery status like Out for Delivery or Delivered.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		'icon'   => 'clipboard-list',
		'tint'   => '#ecfdf5',
		'accent' => '#16a34a',
		'title'  => __( 'Tracking Page', 'woo-advanced-shipment-tracking' ),
		'desc'   => __( 'A professional, branded tracking page on your store to keep customers coming back.', 'woo-advanced-shipment-tracking' ),
	),
);
?>
<section class="tab_section" id="trackship-tab">
	<div class="ast-set-ts" id="ast-set-ts">

		<?php /* ───── Dark hero ───── */ ?>
		<div class="ast-set-ts-hero">
			<span class="ast-set-ts-hero__glow ast-set-ts-hero__glow--1" aria-hidden="true"></span>
			<span class="ast-set-ts-hero__glow ast-set-ts-hero__glow--2" aria-hidden="true"></span>

			<div class="ast-set-ts-hero__inner">

				<div class="ast-set-ts-hero__left">
					<span class="ast-set-ts-badge">
						<?php zui_icon( 'sparkles' ); ?><span><?php esc_html_e( 'Drive Repeat Business', 'woo-advanced-shipment-tracking' ); ?></span>
					</span>

					<h1 class="ast-set-ts-title ts_landing_header">
						<?php esc_html_e( 'Your Post-Shipping Autopilot with', 'woo-advanced-shipment-tracking' ); ?> <span class="ast-set-ts-title__grad">TrackShip</span>
					</h1>

					<p class="ast-set-ts-lead">
						<?php esc_html_e( 'Automate post-purchase shipment tracking across 1010+ carriers and deliver an Amazon-style branded experience right inside your store — without outsourcing your retention to plain carrier websites.', 'woo-advanced-shipment-tracking' ); ?>
					</p>

					<div class="ast-set-ts-features">
						<?php foreach ( $ast_ts_features as $ast_feat ) : ?>
							<div class="ast-set-ts-feature">
								<?php zui_icon( 'check-circle' ); ?><span><?php echo esc_html( $ast_feat ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>

					<?php /* Trial offer, highlighted right above the install button. */ ?>
					<?php if ( $ast_ts_offer_active ) : ?>
					<div class="ast-set-ts-offer">
						<span class="ast-set-ts-offer__icon"><?php zui_icon( 'zap' ); ?></span>
						<span class="ast-set-ts-offer__item">
							<?php
							/* translators: %s: number of trial days. */
							echo esc_html( sprintf( __( '%s-day free trial', 'woo-advanced-shipment-tracking' ), number_format_i18n( $ast_ts_trial_days ) ) );
							?>
						</span>
						<span class="ast-set-ts-offer__sep" aria-hidden="true"></span>
						<span class="ast-set-ts-offer__item">
							<?php
							/* translators: %s: number of free shipments in the trial. */
							echo esc_html( sprintf( __( '%s free shipments', 'woo-advanced-shipment-tracking' ), number_format_i18n( $ast_ts_trial_shipments ) ) );
							?>
						</span>
						<span class="ast-set-ts-offer__note"><?php esc_html_e( 'No credit card', 'woo-advanced-shipment-tracking' ); ?></span>
					</div>
					<?php endif; ?>

					<div class="ast-set-ts-actions">
						<a class="ast-set-ts-btn ast-set-ts-btn--primary ts_install_btn" href="<?php echo esc_url( $ast_ts_install_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php zui_icon( 'download' ); ?>
							<span><?php esc_html_e( 'Install TrackShip for WooCommerce', 'woo-advanced-shipment-tracking' ); ?></span>
						</a>
						<?php if ( $ast_ts_offer_active ) : ?>
						<a class="ast-set-ts-btn ast-set-ts-btn--trial" href="<?php echo esc_url( $ast_ts_trial_url ); ?>" target="_blank" rel="noopener noreferrer">
							<?php zui_icon( 'zap' ); ?>
							<span><?php esc_html_e( 'Start free trial', 'woo-advanced-shipment-tracking' ); ?></span>
						</a>
						<?php endif; ?>
						<a class="ast-set-ts-btn ast-set-ts-btn--ghost" href="<?php echo esc_url( $ast_ts_learn_url ); ?>" target="_blank" rel="noopener noreferrer">
							<span><?php esc_html_e( 'Learn more about TrackShip', 'woo-advanced-shipment-tracking' ); ?></span><?php zui_icon( 'arrow-right' ); ?>
						</a>
					</div>
				</div>

				<div class="ast-set-ts-hero__right">
					<div class="ast-set-ts-card">
						<div class="ast-set-ts-card__top">
							<div class="ast-set-ts-card__brand">
								<span class="ast-set-ts-card__logo"><img class="ts_landing_logo" src="<?php echo esc_url( $ast_ts_logo ); ?>" alt="TrackShip"></span>
								<div>
									<h4 class="ast-set-ts-card__name"><?php esc_html_e( 'TrackShip Engine', 'woo-advanced-shipment-tracking' ); ?></h4>
									<p class="ast-set-ts-card__sub"><?php esc_html_e( 'INTEGRATED SOLUTION', 'woo-advanced-shipment-tracking' ); ?></p>
								</div>
							</div>
							<span class="ast-set-ts-rating"><?php zui_icon( 'star' ); ?><span>4.9 / 5</span></span>
						</div>

						<p class="ast-set-ts-card__quote ts_landing_h3">
							<?php if ( $ast_ts_offer_active ) : ?>
							<strong class="ast-set-ts-card__offer">
								<?php
								/* translators: %s: number of trial days. */
								echo esc_html( sprintf( __( 'Start Your %s-Day Free Trial', 'woo-advanced-shipment-tracking' ), number_format_i18n( $ast_ts_trial_days ) ) );
								?>
							</strong>
							<?php
							/* translators: %s: number of shipments included in the trial. */
							echo esc_html( sprintf( __( 'Track up to %s shipments and unlock all premium features, including branded tracking pages, automated shipment notifications, and powerful analytics.', 'woo-advanced-shipment-tracking' ), number_format_i18n( $ast_ts_trial_shipments ) ) );
							?>
							<?php else : ?>
								<?php /* Regular TrackShip trial, shown once the December offer has ended. */ ?>
								<strong class="ast-set-ts-card__offer"><?php esc_html_e( 'Start Your 15-Day Free Trial', 'woo-advanced-shipment-tracking' ); ?></strong>
								<?php esc_html_e( 'Track up to 100 shipments and unlock all premium features, including branded tracking pages, automated shipment notifications, and powerful analytics. No credit card required. Activate your free trial now!', 'woo-advanced-shipment-tracking' ); ?>
							<?php endif; ?>
						</p>

						<div class="ast-set-ts-card__foot">
							<span class="ast-set-ts-card__nocard"><?php zui_icon( 'shield-check' ); ?><span><?php esc_html_e( 'No credit card required', 'woo-advanced-shipment-tracking' ); ?></span></span>
							<a class="ast-set-ts-card__more" href="<?php echo esc_url( $ast_ts_learn_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Visit trackship.com', 'woo-advanced-shipment-tracking' ); ?> <?php zui_icon( 'arrow-right' ); ?></a>
						</div>
					</div>
				</div>

			</div>
		</div>

		<?php /* ───── Feature cards row ───── */ ?>
		<div class="ast-set-ts-cards">
			<?php foreach ( $ast_ts_cards as $ast_card ) : ?>
				<div class="ast-set-ts-fcard">
					<span class="ast-set-ts-fcard__icon" style="background: <?php echo esc_attr( $ast_card['tint'] ); ?>; color: <?php echo esc_attr( $ast_card['accent'] ); ?>;">
						<?php zui_icon( $ast_card['icon'] ); ?>
					</span>
					<h4 class="ast-set-ts-fcard__title"><?php echo esc_html( $ast_card['title'] ); ?></h4>
					<p class="ast-set-ts-fcard__desc"><?php echo esc_html( $ast_card['desc'] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>

	</div>
</section>
