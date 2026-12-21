<?php
/**
 * Zorem Notices - loader and version election.
 *
 * The same folder is bundled in every Zorem plugin. Each copy announces its
 * version here and only the newest copy runs, so a site with several Zorem
 * plugins makes one request and shows one notice.
 *
 * The first copy loaded defines the Zorem_Notices class, whichever version it
 * is. Keep its public methods backwards compatible; put new behaviour in
 * class-zorem-notices-client.php.
 *
 * @package Zorem_Notices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Zorem_Notices', false ) ) {

	/**
	 * Registry shared by every bundled copy.
	 */
	class Zorem_Notices {

		/**
		 * Bundled copies: version => client class file.
		 *
		 * @var array
		 */
		private static $copies = array();

		/**
		 * Registered plugins: slug => args.
		 *
		 * @var array
		 */
		private static $plugins = array();

		/**
		 * The running client.
		 *
		 * @var Zorem_Notices_Client|null
		 */
		private static $client = null;

		/**
		 * Announce a bundled copy.
		 *
		 * @param string $version Library version.
		 * @param string $file    Client class file of that copy.
		 */
		public static function add_copy( $version, $file ) {
			self::$copies[ $version ] = $file;
			if ( ! has_action( 'plugins_loaded', array( __CLASS__, 'boot' ) ) ) {
				add_action( 'plugins_loaded', array( __CLASS__, 'boot' ), 5 );
			}
		}

		/**
		 * Register a plugin.
		 *
		 * @param string $slug    Plugin slug used on zorem.com, e.g. ast-free.
		 * @param string $version Plugin version.
		 * @param array  $args    {
		 *     Optional.
		 *
		 *     @type string   $type             'free' or 'pro'.
		 *     @type string[] $settings_screens Screen ids of the plugin's own pages.
		 *     @type callable $tracking         Returns true when usage stats may be sent. Free
		 *                                      plugins must pass it; without it nothing is sent.
		 *     @type bool     $banner           True when the settings page has a place for banners:
		 *                                      do_action( 'zorem_notices_banner', $slug ), with
		 *                                      the open tab as optional last argument. Without it
		 *                                      banners show at the top of that page.
		 *     @type callable $licence          PRO: returns array( 'status' => 'active'|'expired', 'expires' => timestamp ).
		 * }
		 */
		public static function register( $slug, $version, $args = array() ) {
			self::$plugins[ $slug ] = array_merge(
				array(
					'type'             => 'free',
					'settings_screens' => array(),
					'tracking'         => null,
					'licence'          => null,
					'banner'           => false,
				),
				$args,
				array( 'version' => $version )
			);
		}

		/**
		 * Registered plugins.
		 *
		 * @return array
		 */
		public static function plugins() {
			return self::$plugins;
		}

		/**
		 * Start the newest copy whose client file is there. Some hosts' malware
		 * scanners delete that file; messages then stop, but the site keeps working.
		 */
		public static function boot() {
			if ( null !== self::$client || ! self::$copies ) {
				return;
			}
			$versions = array_keys( self::$copies );
			usort( $versions, 'version_compare' );

			foreach ( array_reverse( $versions ) as $version ) {
				if ( ! is_readable( self::$copies[ $version ] ) ) {
					continue;
				}
				require_once self::$copies[ $version ];
				if ( class_exists( 'Zorem_Notices_Client', false ) ) {
					self::$client = new Zorem_Notices_Client( $version );
					self::$client->init();
				}
				return;
			}
		}

		/**
		 * Whether a message will be shown on the current admin screen. Plugins use
		 * it to hold back their own notices, so only one Zorem notice shows.
		 *
		 * @return bool
		 */
		public static function has_message() {
			return null !== self::$client && null !== self::$client->current();
		}

		/**
		 * Call from a plugin's uninstall.php. The last Zorem plugin to go removes
		 * everything the library stored.
		 *
		 * @param string $slug Plugin slug passed to register().
		 */
		public static function uninstall( $slug ) {
			$installed = array_diff( (array) get_option( 'zorem_notices_plugins', array() ), array( $slug ) );
			if ( $installed ) {
				update_option( 'zorem_notices_plugins', array_values( $installed ) );
				return;
			}
			foreach ( array( 'plugins', 'settings', 'cache', 'queue', 'salt', 'dismissed' ) as $name ) {
				delete_option( 'zorem_notices_' . $name );
			}
			wp_clear_scheduled_hook( 'zorem_notices_fetch' );
			wp_clear_scheduled_hook( 'zorem_notices_send' );
			delete_metadata( 'user', 0, 'zorem_notices_dismissed', '', true );
		}
	}
}

// Announce this copy only when its client file is there: loaders before 1.4.3,
// bundled in other Zorem plugins, require the newest copy without checking.
if ( is_readable( __DIR__ . '/class-zorem-notices-client.php' ) ) {
	Zorem_Notices::add_copy( '1.4.3', __DIR__ . '/class-zorem-notices-client.php' );
}
