<?php
/**
 * Uninstall Advanced Shipment Tracking for WooCommerce.
 *
 * @package woo-advanced-shipment-tracking
 */

// Exit if the file is not called by WordPress during uninstall.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'zorem_usage_tracker_send' );

// Messages from zorem.com: the last Zorem plugin removed clears the shared data.
if ( is_readable( __DIR__ . '/includes/zorem-notices/loader.php' ) ) {
	require_once __DIR__ . '/includes/zorem-notices/loader.php';
}
if ( class_exists( 'Zorem_Notices', false ) ) {
	Zorem_Notices::uninstall( 'ast-free' );
}
