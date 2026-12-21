<?php
/**
 * Zorem Notices - client.
 *
 * Fetches messages from zorem.com in WP-Cron, keeps them in one option and
 * shows at most one per admin page. Admin page loads never make a request.
 *
 * Privacy: the fetch is the same URL for every site and carries no site data.
 * View and dismiss stats are stored and sent only for plugins whose 'tracking'
 * callback returns true.
 *
 * @package Zorem_Notices
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( class_exists( 'Zorem_Notices_Client', false ) ) {
	return;
}

/**
 * The running copy of the library.
 */
class Zorem_Notices_Client {

	const API          = 'https://www.zorem.com/wp-json/zorem-msg/v1/';
	const CRON_HOOK    = 'zorem_notices_fetch';
	const SEND_HOOK    = 'zorem_notices_send';
	const META         = 'zorem_notices_dismissed';
	const MAX_MESSAGES = 50;
	const MAX_EVENTS   = 200;
	const MAX_BUTTONS  = 5;

	/**
	 * Library version.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Message for this page: false until looked up, then array or null.
	 *
	 * @var array|null|false
	 */
	private $current = false;

	/**
	 * Constructor.
	 *
	 * @param string $version Library version.
	 */
	public function __construct( $version ) {
		$this->version = $version;
	}

	/**
	 * Hooks.
	 */
	public function init() {
		add_action( 'init', array( $this, 'schedule' ) );
		add_action( self::CRON_HOOK, array( $this, 'run' ) );
		add_action( self::SEND_HOOK, array( $this, 'send_events' ) );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'admin_init' ) );
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
			add_action( 'admin_notices', array( $this, 'render' ) );
			add_action( 'in_admin_header', array( $this, 'restore' ), PHP_INT_MAX );
			add_action( 'zorem_notices_banner', array( $this, 'render_banner' ), 10, 2 );
			add_action( 'wp_ajax_zorem_notices_dismiss', array( $this, 'ajax_dismiss' ) );
		}
	}

	/**
	 * Whether messages are switched on for this site.
	 *
	 * @return bool
	 */
	public function enabled() {
		if ( defined( 'ZOREM_DISABLE_NOTICES' ) && ZOREM_DISABLE_NOTICES ) {
			return false;
		}
		$settings = get_option( 'zorem_notices_settings', array() );
		$show     = ! isset( $settings['zorem_notices_show'] ) || (bool) $settings['zorem_notices_show'];

		/**
		 * Filter: return false to switch off all Zorem messages.
		 *
		 * @param bool $show Whether messages are on.
		 */
		return (bool) apply_filters( 'zorem_notices_enabled', $show );
	}

	/* -----------------------------------------------------------------
	 * Fetch
	 * ----------------------------------------------------------------- */

	/**
	 * Make sure the next fetch is planned. The first one runs at a random time
	 * within an hour, so sites do not all call zorem.com together.
	 */
	public function schedule() {
		$next = wp_next_scheduled( self::CRON_HOOK );
		if ( ! $this->enabled() ) {
			if ( $next ) {
				wp_clear_scheduled_hook( self::CRON_HOOK );
			}
			return;
		}
		if ( ! $next ) {
			wp_schedule_single_event( time() + wp_rand( MINUTE_IN_SECONDS, HOUR_IN_SECONDS ), self::CRON_HOOK );
		}
	}

	/**
	 * Cron: fetch, send stats, plan the next run. If this run dies half way,
	 * schedule() plans a new one on the next page load.
	 */
	public function run() {
		if ( ! $this->enabled() || ! Zorem_Notices::plugins() ) {
			return;
		}
		$this->fetch();
		$this->send_events();

		$cache = $this->cache();
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_single_event( time() + $cache['ttl'] + wp_rand( 0, 30 * MINUTE_IN_SECONDS ), self::CRON_HOOK );
	}

	/**
	 * Base URL of the API. ZOREM_NOTICES_API in wp-config.php points a test site
	 * at a staging server.
	 *
	 * @return string
	 */
	private function api() {
		return defined( 'ZOREM_NOTICES_API' ) ? trailingslashit( ZOREM_NOTICES_API ) : self::API;
	}

	/**
	 * Shared request arguments. The user agent is set because WordPress puts the
	 * site URL in its default one.
	 *
	 * @return array
	 */
	private function request_args() {
		return array(
			'timeout'             => 5,
			'user-agent'          => 'Zorem-Notices/' . $this->version,
			'limit_response_size' => 256 * KB_IN_BYTES,
		);
	}

	/**
	 * Get the messages. On any error the last good copy stays.
	 *
	 * @return bool
	 */
	private function fetch() {
		$response = wp_remote_get( $this->api() . 'messages', $this->request_args() );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return false;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) || ! isset( $data['messages'] ) || ! is_array( $data['messages'] ) ) {
			return false;
		}

		$messages = array();
		foreach ( array_slice( $data['messages'], 0, self::MAX_MESSAGES ) as $message ) {
			$message = $this->sanitize( $message );
			if ( $message ) {
				$messages[] = $message;
			}
		}

		$ttl = isset( $data['ttl'] ) ? (int) $data['ttl'] : 0;
		update_option(
			'zorem_notices_cache',
			array(
				'time'     => time(),
				'ttl'      => $ttl ? min( 7 * DAY_IN_SECONDS, max( HOUR_IN_SECONDS, $ttl ) ) : 12 * HOUR_IN_SECONDS,
				'messages' => $messages,
				'rules'    => $this->sanitize_rules( isset( $data['rules'] ) ? $data['rules'] : array() ),
			),
			false
		);
		return true;
	}

	/**
	 * Store rules from the API: if the site has all plugins in 'has' and none in 'not',
	 * only the notice 'show' may show. Top first.
	 *
	 * @param mixed $raw Rules from the API.
	 * @return array[]
	 */
	private function sanitize_rules( $raw ) {
		$rules = array();
		$slugs = function ( $list ) {
			return is_array( $list ) ? array_values( array_filter( $list, function ( $slug ) {
				return is_string( $slug ) && preg_match( '/^[a-z0-9-]{1,40}$/', $slug );
			} ) ) : array();
		};
		foreach ( is_array( $raw ) ? array_slice( $raw, 0, self::MAX_MESSAGES ) : array() as $rule ) {
			$has = is_array( $rule ) && isset( $rule['has'] ) ? $slugs( $rule['has'] ) : array();
			$id  = is_array( $rule ) && isset( $rule['show'] ) ? absint( $rule['show'] ) : 0;
			if ( $has && $id ) {
				$rules[] = array(
					'has'  => $has,
					'not'  => isset( $rule['not'] ) ? $slugs( $rule['not'] ) : array(),
					'show' => $id,
				);
			}
		}
		return $rules;
	}

	/**
	 * Stored messages.
	 *
	 * @return array
	 */
	private function cache() {
		$cache = get_option( 'zorem_notices_cache' );
		if ( ! is_array( $cache ) || ! isset( $cache['messages'], $cache['ttl'] ) || ! is_array( $cache['messages'] ) ) {
			return array(
				'ttl'      => 12 * HOUR_IN_SECONDS,
				'messages' => array(),
			);
		}
		return $cache;
	}

	/**
	 * Reduce one API message to known fields and safe values.
	 *
	 * @param mixed $raw Message from the API.
	 * @return array|null
	 */
	private function sanitize( $raw ) {
		if ( ! is_array( $raw ) || empty( $raw['id'] ) || empty( $raw['plugins'] ) || ! is_array( $raw['plugins'] ) ) {
			return null;
		}
		$text = function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? sanitize_text_field( $raw[ $key ] ) : '';
		};
		$pick = function ( $value, $allowed ) {
			return in_array( $value, $allowed, true ) ? $value : $allowed[0];
		};

		$title  = $text( 'title' );
		$starts = strtotime( $text( 'starts' ) );
		$ends   = $text( 'ends' ) ? strtotime( $text( 'ends' ) ) : 0;
		if ( '' === $title || ! $starts || false === $ends ) {
			return null;
		}

		$buttons = array();
		foreach ( array_slice( isset( $raw['buttons'] ) && is_array( $raw['buttons'] ) ? $raw['buttons'] : array(), 0, self::MAX_BUTTONS ) as $i => $button ) {
			if ( is_array( $button ) && isset( $button['label'], $button['url'] ) && is_string( $button['label'] ) && $this->is_zorem_url( $button['url'] ) ) {
				$buttons[] = array(
					'n'     => isset( $button['n'] ) ? absint( $button['n'] ) : $i + 1,
					'label' => sanitize_text_field( $button['label'] ),
					'url'   => $button['url'],
				);
			}
		}

		$style     = $pick( $text( 'style' ), array( 'info', 'success', 'warning', 'error', 'promo' ) );
		$placement = $pick( $text( 'placement' ), array( 'plugin_pages', 'dashboard', 'woocommerce', 'all' ) );
		$dismiss   = $pick( $text( 'dismiss' ), array( 'forever', 'snooze', 'none' ) );

		// WordPress.org guideline 11, enforced here as well as on zorem.com.
		if ( 'promo' === $style && 'dashboard' !== $placement ) {
			$placement = 'plugin_pages';
		}
		if ( 'none' === $dismiss && ( 'error' !== $style || ! $ends ) ) {
			$dismiss = 'forever';
		}

		// A banner has no close button, so it needs an end and stays on the plugin's own page.
		$display = $ends ? $pick( $text( 'display' ), array( 'notice', 'banner' ) ) : 'notice';
		if ( 'banner' === $display ) {
			$placement = 'plugin_pages';
			$dismiss   = 'none';
		}
		$panel = array();
		foreach ( array( 'top', 'big', 'bottom' ) as $line ) {
			$panel[ $line ] = isset( $raw['panel'][ $line ] ) && is_string( $raw['panel'][ $line ] ) ? sanitize_text_field( $raw['panel'][ $line ] ) : '';
		}

		// Own image or HTML instead of the ready design. If it is not usable, the ready design shows.
		$layout  = $pick( $text( 'layout' ), array( 'ready', 'image', 'html' ) );
		$picture = array();
		foreach ( array( 'wide', 'small' ) as $size ) {
			$picture[ $size ] = isset( $raw['picture'][ $size ] ) && $this->is_zorem_url( $raw['picture'][ $size ] ) ? $raw['picture'][ $size ] : '';
		}
		$picture['alt'] = isset( $raw['picture']['alt'] ) && is_string( $raw['picture']['alt'] ) ? sanitize_text_field( $raw['picture']['alt'] ) : '';
		$html           = 'html' === $layout && isset( $raw['html'] ) && is_string( $raw['html'] ) ? $this->clean_html( $raw['html'] ) : '';
		if ( ( 'image' === $layout && ! $picture['wide'] ) || ( 'html' === $layout && ! $html ) ) {
			$layout = 'ready';
		}

		return array(
			'id'           => absint( $raw['id'] ),
			'layout'       => $layout,
			'picture'      => $picture,
			'html'         => $html,
			'css'          => $html && isset( $raw['css'] ) && is_string( $raw['css'] ) ? $this->clean_css( $raw['css'] ) : '',
			'tabs_mode'    => 'banner' === $display ? $pick( $text( 'tabs_mode' ), array( 'all', 'only', 'except' ) ) : 'all',
			'tabs'         => $this->sanitize_tabs( isset( $raw['tabs'] ) && is_array( $raw['tabs'] ) ? $raw['tabs'] : array() ),
			'display'      => $display,
			'panel'        => $panel,
			'design'       => $this->sanitize_design( isset( $raw['design'] ) && is_array( $raw['design'] ) ? $raw['design'] : array() ),
			'plugins'      => array_map( 'sanitize_key', array_filter( $raw['plugins'], 'is_string' ) ),
			'requires'     => isset( $raw['requires'] ) ? array_map( 'strtolower', array_filter( (array) $raw['requires'], 'is_string' ) ) : array(),
			'style'        => $style,
			'title'        => $title,
			'body'         => isset( $raw['body'] ) && is_string( $raw['body'] ) ? $this->kses( $raw['body'] ) : '',
			'image'        => isset( $raw['image'] ) && $this->is_zorem_url( $raw['image'] ) ? $raw['image'] : '',
			'buttons'      => $buttons,
			'placement'    => $placement,
			'capability'   => $pick( $text( 'capability' ), array( 'manage_options', 'manage_woocommerce' ) ),
			'priority'     => min( 10, max( 1, (int) $text( 'priority' ) ) ),
			'dismiss'      => $dismiss,
			'starts'       => $starts,
			'ends'         => $ends,
			'version_rule' => isset( $raw['version_rule'] ) && is_string( $raw['version_rule'] ) ? trim( $raw['version_rule'] ) : '',
			'licence'      => $pick( $text( 'licence' ), array( 'any', 'active', 'expiring', 'expired' ) ),
			'licence_days' => (int) $text( 'licence_days' ),
		);
	}

	/**
	 * Design choices made on zorem.com. Only colours and sizes within limits get
	 * through, because they end up in a style attribute.
	 *
	 * @param array $raw Raw design.
	 * @return array 'css' (custom properties), 'button' and 'icon'.
	 */
	private function sanitize_design( $raw ) {
		$css    = array();
		$colors = array(
			'accent'     => '--zn',
			'bg'         => '--zn-bg',
			'title'      => '--zn-title',
			'text'       => '--zn-text',
			'link'       => '--zn-link',
			'btn'        => '--zn-btn',
			'btn_text'   => '--zn-btn-text',
			'panel'      => '--zn-panel',
			'panel_text' => '--zn-panel-text',
		);
		foreach ( $colors as $key => $property ) {
			if ( isset( $raw[ $key ] ) && is_string( $raw[ $key ] ) && preg_match( '/^#[0-9a-f]{6}$/i', $raw[ $key ] ) ) {
				$css[] = $property . ':' . $raw[ $key ];
			}
		}
		$sizes = array(
			'title_size' => array( '--zn-title-size', 12, 26 ),
			'text_size'  => array( '--zn-text-size', 11, 18 ),
			'padding'    => array( '--zn-pad', 8, 40 ),
			'radius'     => array( '--zn-radius', 0, 30 ),
			'btn_radius' => array( '--zn-btn-radius', 0, 30 ),
		);
		foreach ( $sizes as $key => $size ) {
			if ( isset( $raw[ $key ] ) && is_numeric( $raw[ $key ] ) ) {
				$css[] = $size[0] . ':' . min( $size[2], max( $size[1], (int) $raw[ $key ] ) ) . 'px';
			}
		}
		return array(
			'css'    => implode( ';', $css ),
			'button' => isset( $raw['button'] ) && in_array( $raw['button'], array( 'below', 'right' ), true ) ? $raw['button'] : '',
			'icon'   => ! isset( $raw['icon'] ) || 'hide' !== $raw['icon'],
		);
	}

	/**
	 * Tabs a banner is limited to.
	 *
	 * @param array $raw Plugin slug => array( 'all' => tabs of its page, 'pick' => chosen tabs ).
	 * @return array Same shape.
	 */
	private function sanitize_tabs( $raw ) {
		$is_tab = function ( $tab ) {
			return is_string( $tab ) && preg_match( '/^[A-Za-z0-9_-]+$/', $tab );
		};
		$tabs   = array();
		foreach ( $raw as $slug => $lists ) {
			foreach ( array( 'all', 'pick' ) as $key ) {
				$tabs[ $slug ][ $key ] = isset( $lists[ $key ] ) && is_array( $lists[ $key ] ) ? array_values( array_filter( $lists[ $key ], $is_tab ) ) : array();
			}
		}
		return $tabs;
	}

	/**
	 * Custom HTML of a message: layout tags only. No scripts, forms, frames or inline
	 * styles. Links are {link}, {link2}... or zorem.com, images come from zorem.com.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private function clean_html( $html ) {
		$html = preg_replace( '#<(script|style|iframe|object|template|noscript|textarea|title)\b.*?</\1\s*>#is', '', $html );
		$both = array_fill_keys( array( 'class', 'id', 'title', 'role', 'aria-label', 'aria-hidden', 'data-copy', 'data-close' ), true );
		$draw = $both + array_fill_keys( array( 'viewbox', 'width', 'height', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'd', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'r', 'cx', 'cy', 'rx', 'ry', 'points', 'transform', 'font-size', 'font-weight', 'text-anchor' ), true );
		$tags = array_fill_keys( array( 'div', 'span', 'p', 'h1', 'h2', 'h3', 'h4', 'b', 'strong', 'i', 'em', 's', 'small', 'br', 'hr', 'ul', 'ol', 'li', 'code', 'section', 'header', 'footer' ), $both )
			+ array_fill_keys( array( 'svg', 'g', 'path', 'rect', 'circle', 'line', 'polygon', 'text' ), $draw )
			+ array(
				'a'      => $both + array( 'href' => true ),
				'button' => $both + array( 'type' => true ),
				'img'    => $both + array_fill_keys( array( 'src', 'alt', 'width', 'height' ), true ),
			);
		$html = preg_replace_callback(
			'/\s(href|src)\s*=\s*(["\'])(.*?)\2/i',
			function ( $found ) {
				$url = html_entity_decode( $found[3], ENT_QUOTES );
				return ( 'href' === strtolower( $found[1] ) && preg_match( '/^\{link[2-5]?\}$/', $url ) ) || $this->is_zorem_url( $url ) ? $found[0] : '';
			},
			wp_kses( $html, $tags, array( 'https' ) )
		);
		return trim( wp_kses( $html, $tags, array( 'https' ) ) );
	}

	/**
	 * CSS of a custom message. It is printed in a shadow root, so it cannot reach the rest
	 * of wp-admin. Nothing is loaded from other sites.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	private function clean_css( $css ) {
		$css = preg_replace( '/@import[^;]*;?/i', '', str_replace( '<', '', $css ) );
		return trim(
			preg_replace_callback(
				'/url\(\s*(["\']?)(.*?)\1\s*\)/i',
				function ( $found ) {
					return 0 === stripos( $found[2], 'data:image/' ) || $this->is_zorem_url( $found[2] ) ? $found[0] : 'none';
				},
				$css
			)
		);
	}

	/**
	 * Basic formatting only. Links that do not go to zorem.com lose their address.
	 *
	 * @param string $html Message body.
	 * @return string
	 */
	private function kses( $html ) {
		$html = wp_kses(
			$html,
			array(
				'b'      => array(),
				'strong' => array(),
				'i'      => array(),
				'em'     => array(),
				'code'   => array(),
				's'      => array(),
				'a'      => array( 'href' => true ),
			),
			array( 'https' )
		);
		return preg_replace_callback(
			'/<a\s[^>]*>/i',
			function ( $tag ) {
				$url = preg_match( '/href\s*=\s*(["\'])(.*?)\1/i', $tag[0], $href ) ? esc_url_raw( html_entity_decode( $href[2], ENT_QUOTES ) ) : '';
				return $this->is_zorem_url( $url ) ? '<a href="' . esc_url( $url ) . '">' : '<a>';
			},
			$html
		);
	}

	/**
	 * Links, buttons and images may only point to zorem.com over HTTPS.
	 *
	 * @param mixed $url URL.
	 * @return bool
	 */
	private function is_zorem_url( $url ) {
		if ( ! is_string( $url ) ) {
			return false;
		}
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'https' === wp_parse_url( $url, PHP_URL_SCHEME ) && ( 'zorem.com' === $host || '.zorem.com' === substr( $host, -10 ) ) ) {
			return true;
		}
		// A test site that sets ZOREM_NOTICES_API also trusts that host.
		return defined( 'ZOREM_NOTICES_API' ) && '' !== $host && wp_parse_url( ZOREM_NOTICES_API, PHP_URL_HOST ) === $host;
	}

	/* -----------------------------------------------------------------
	 * Choose the message
	 * ----------------------------------------------------------------- */

	/**
	 * The one message for this screen and user.
	 *
	 * @return array|null
	 */
	public function current() {
		if ( false !== $this->current ) {
			return $this->current;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return null; // Too early to know; look again later.
		}

		$this->current = $this->best( $screen, false );
		// One Zorem message per page: a banner inside the page wins, except over an error.
		if ( $this->current && 'error' !== $this->current['style'] && $this->best( $screen, true ) ) {
			$this->current = null;
		}
		return $this->current;
	}

	/**
	 * The message that shows on the open tab: the first one that belongs there.
	 *
	 * @param WP_Screen $screen Current screen.
	 * @param bool      $inside See candidates().
	 * @return array|null
	 */
	private function best( $screen, $inside ) {
		foreach ( $this->candidates( $screen, $inside ) as $message ) {
			if ( $this->on_tab( $message ) ) {
				return $message;
			}
		}
		return null;
	}

	/**
	 * Messages for this screen and user, highest priority first. Banners for other tabs
	 * are included, because many settings pages switch tabs without loading a page.
	 *
	 * @param WP_Screen $screen Current screen.
	 * @param bool      $inside True for the banner the plugin prints inside its settings
	 *                          page, false for the message among the admin notices.
	 * @return array[]
	 */
	private function candidates( $screen, $inside ) {
		if ( ! $this->enabled() ) {
			return array();
		}
		$found     = array();
		$dismissed = $this->dismissed();
		$plugins   = Zorem_Notices::plugins();
		$closed    = $this->closed_priority( $dismissed );
		$rule      = $this->store_rule();
		foreach ( $this->cache()['messages'] as $message ) {
			if ( $this->is_hidden( $message, $dismissed ) || ! current_user_can( $message['capability'] ) ) {
				continue;
			}
			$notice = ! $this->is_banner( $message ) && 'error' !== $message['style'];
			if ( $notice && $rule ) {
				// A store rule fits this site: only its notice, also in the plugins of the rule.
				if ( $rule['show'] !== (int) $message['id'] ) {
					continue;
				}
				$message['plugins'] = array_values( array_unique( array_merge( $message['plugins'], $rule['has'] ) ) );
			} elseif ( $notice && $message['priority'] < $closed ) {
				// A closed notice keeps notices with a lower priority away while it runs.
				continue;
			}
			if ( ! $this->required_plugin_active( $message ) ) {
				continue;
			}
			$slugs = $this->matching_plugins( $message );
			if ( ! $slugs || ! $this->screen_matches( $message, $screen, $slugs ) ) {
				continue;
			}
			$message['plugin'] = $this->slug_for_screen( $slugs, $screen );
			if ( $inside !== ( $this->is_banner( $message ) && ! empty( $plugins[ $message['plugin'] ]['banner'] ) ) ) {
				continue;
			}
			$found[] = $message;
		}
		usort(
			$found,
			function ( $a, $b ) {
				return $a['priority'] === $b['priority'] ? $b['id'] - $a['id'] : $b['priority'] - $a['priority'];
			}
		);
		return $found;
	}

	/**
	 * The tab rule of a message on its plugin's page: null when it shows on every tab,
	 * which is also the case for a plugin without a list of tabs.
	 *
	 * @param array $message Message with its 'plugin'.
	 * @return array|null 'mode', 'all' and 'pick'.
	 */
	private function tab_rule( $message ) {
		if ( empty( $message['tabs_mode'] ) || 'all' === $message['tabs_mode'] || empty( $message['tabs'][ $message['plugin'] ]['all'] ) ) {
			return null;
		}
		return array( 'mode' => $message['tabs_mode'] ) + $message['tabs'][ $message['plugin'] ];
	}

	/**
	 * Whether a message belongs on the open tab: ?tab= in the address, else a page that is
	 * a tab of its own, else the first tab. notice.js follows the same rule.
	 *
	 * @param array  $message Message with its 'plugin'.
	 * @param string $tab     Open tab, when the plugin knows better than the address.
	 * @return bool
	 */
	private function on_tab( $message, $tab = '' ) {
		$rule = $this->tab_rule( $message );
		if ( ! $rule ) {
			return true;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Only reads which tab is open.
		if ( '' === $tab && isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ) {
			$tab = sanitize_text_field( wp_unslash( $_GET['tab'] ) );
		}
		if ( '' === $tab ) {
			$page = isset( $_GET['page'] ) && is_string( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
			$tab  = in_array( $page, $rule['all'], true ) ? $page : $rule['all'][0];
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return ( 'only' === $rule['mode'] ) === in_array( $tab, $rule['pick'], true );
	}

	/**
	 * Whether a message is a banner. Messages cached by library 1.1.0 have no 'display'.
	 *
	 * @param array $message Message.
	 * @return bool
	 */
	private function is_banner( $message ) {
		return isset( $message['display'] ) && 'banner' === $message['display'];
	}

	/**
	 * The first store rule that fits this site, while its notice runs. Plugins are the
	 * Zorem plugins active here, by the slug they register with.
	 *
	 * @return array|null 'has', 'not' and 'show'.
	 */
	private function store_rule() {
		$cache = $this->cache();
		if ( empty( $cache['rules'] ) ) {
			return null;
		}
		$here = array_keys( Zorem_Notices::plugins() );
		$now  = time();
		$runs = array();
		foreach ( $cache['messages'] as $message ) {
			if ( ! $this->is_banner( $message ) && $now >= $message['starts'] && ( ! $message['ends'] || $now <= $message['ends'] ) ) {
				$runs[] = (int) $message['id'];
			}
		}
		foreach ( $cache['rules'] as $rule ) {
			if ( in_array( $rule['show'], $runs, true ) && ! array_diff( $rule['has'], $here ) && ! array_intersect( $rule['not'], $here ) ) {
				return $rule;
			}
		}
		return null;
	}

	/**
	 * Highest priority of a notice that was closed on this site and still runs, 0 when none.
	 * Once it ends or is paused on zorem.com, it leaves the cache and lower ones show again.
	 *
	 * @param array $dismissed Message id => time it may return, 0 for never.
	 * @return int
	 */
	private function closed_priority( $dismissed ) {
		$top = 0;
		$now = time();
		foreach ( $this->cache()['messages'] as $message ) {
			if ( isset( $dismissed[ $message['id'] ] ) && ! $this->is_banner( $message ) && $now >= $message['starts'] && ( ! $message['ends'] || $now <= $message['ends'] ) ) {
				$top = max( $top, (int) $message['priority'] );
			}
		}
		return $top;
	}

	/**
	 * Outside its dates, or dismissed / snoozed on this site.
	 *
	 * @param array $message   Message.
	 * @param array $dismissed Message id => time it may return, 0 for never.
	 * @return bool
	 */
	private function is_hidden( $message, $dismissed ) {
		$now = time();
		if ( $now < $message['starts'] || ( $message['ends'] && $now > $message['ends'] ) ) {
			return true;
		}
		if ( ! isset( $dismissed[ $message['id'] ] ) ) {
			return false;
		}
		return 0 === (int) $dismissed[ $message['id'] ] || $now < (int) $dismissed[ $message['id'] ];
	}

	/**
	 * Whether one of the other plugins this message asks for is active, e.g. a
	 * ShipStation message only where ShipStation runs. Checked on this site only;
	 * nothing is sent. Plugins are compared by folder, as main files can change.
	 *
	 * @param array $message Message.
	 * @return bool
	 */
	private function required_plugin_active( $message ) {
		if ( empty( $message['requires'] ) ) {
			return true;
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		foreach ( $active as $file ) {
			if ( in_array( strtolower( strtok( $file, '/' ) ), $message['requires'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Registered plugins this message targets, after the version and licence rules.
	 *
	 * @param array $message Message.
	 * @return string[]
	 */
	private function matching_plugins( $message ) {
		$slugs = array();
		foreach ( Zorem_Notices::plugins() as $slug => $plugin ) {
			if ( ! in_array( $slug, $message['plugins'], true ) ) {
				continue;
			}
			// A site with the PRO or WooCommerce.com version gets nothing meant for the free one.
			if ( 'free' === $plugin['type'] && $this->has_paid_version( $slug ) ) {
				continue;
			}
			if ( '' !== $message['version_rule'] ) {
				if ( ! preg_match( '/^(<=|>=|<|>|=)\s*(\d+(?:\.\d+)*)$/', $message['version_rule'], $rule ) || ! version_compare( $plugin['version'], $rule[2], $rule[1] ) ) {
					continue;
				}
			}
			if ( 'pro' === $plugin['type'] && ! $this->licence_matches( $message, $plugin ) ) {
				continue;
			}
			$slugs[] = $slug;
		}
		return $slugs;
	}

	/**
	 * Whether a PRO or WooCommerce.com version of this free plugin is active here.
	 * Versions of one plugin share the slug without -free, -pro and -woo:
	 * ast-free, ast-pro and ast-pro-woo are all "ast".
	 *
	 * @param string $slug Slug of a free plugin.
	 * @return bool
	 */
	private function has_paid_version( $slug ) {
		$base = preg_replace( '/(-(free|pro|woo))+$/', '', $slug );
		foreach ( Zorem_Notices::plugins() as $other => $plugin ) {
			if ( 'free' !== $plugin['type'] && preg_replace( '/(-(free|pro|woo))+$/', '', $other ) === $base ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Licence rule. It has no effect on free plugins.
	 *
	 * @param array $message Message.
	 * @param array $plugin  Registered plugin.
	 * @return bool
	 */
	private function licence_matches( $message, $plugin ) {
		if ( 'any' === $message['licence'] ) {
			return true;
		}
		$licence = is_callable( $plugin['licence'] ) ? call_user_func( $plugin['licence'] ) : null;
		if ( ! is_array( $licence ) || empty( $licence['status'] ) ) {
			return false;
		}
		if ( 'expiring' !== $message['licence'] ) {
			return $licence['status'] === $message['licence'];
		}
		$left = empty( $licence['expires'] ) ? 0 : $licence['expires'] - time();
		return 'active' === $licence['status'] && $left > 0 && $left <= $message['licence_days'] * DAY_IN_SECONDS;
	}

	/**
	 * Placement rule.
	 *
	 * @param array     $message Message.
	 * @param WP_Screen $screen  Current screen.
	 * @param string[]  $slugs   Matching plugins.
	 * @return bool
	 */
	private function screen_matches( $message, $screen, $slugs ) {
		switch ( $message['placement'] ) {
			case 'dashboard':
				return 'dashboard' === $screen->id;

			case 'woocommerce':
				$ids = function_exists( 'wc_get_screen_ids' ) ? wc_get_screen_ids() : array();
				return in_array( $screen->id, $ids, true ) || 0 === strpos( $screen->id, 'woocommerce_page_' );

			case 'all':
				// Only critical messages go on WordPress's own screens.
				$core = array( 'post', 'page', 'edit-post', 'edit-page', 'upload', 'plugins', 'plugin-install', 'themes', 'users', 'update-core' );
				return 'error' === $message['style'] || ! in_array( $screen->id, $core, true );
		}

		$plugins = Zorem_Notices::plugins();
		foreach ( $slugs as $slug ) {
			if ( in_array( $screen->id, (array) $plugins[ $slug ]['settings_screens'], true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Plugin credited with the view and click: the one whose page this is, else
	 * the first match.
	 *
	 * @param string[]  $slugs  Matching plugins.
	 * @param WP_Screen $screen Current screen.
	 * @return string
	 */
	private function slug_for_screen( $slugs, $screen ) {
		$plugins = Zorem_Notices::plugins();
		foreach ( $slugs as $slug ) {
			if ( in_array( $screen->id, (array) $plugins[ $slug ]['settings_screens'], true ) ) {
				return $slug;
			}
		}
		return $slugs[0];
	}

	/* -----------------------------------------------------------------
	 * Show and dismiss
	 * ----------------------------------------------------------------- */

	/**
	 * Remember which Zorem plugins are installed (for a clean uninstall), and
	 * fetch on demand while debugging.
	 */
	public function admin_init() {
		$known = (array) get_option( 'zorem_notices_plugins', array() );
		$all   = array_values( array_unique( array_merge( $known, array_keys( Zorem_Notices::plugins() ) ) ) );
		if ( count( $all ) !== count( $known ) ) {
			update_option( 'zorem_notices_plugins', $all );
		}

		// Debug mode only: /wp-admin/?zorem_notices_refresh=1 fetches right away.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only repeats the normal fetch, for administrators with WP_DEBUG on.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG && isset( $_GET['zorem_notices_refresh'] ) && current_user_can( 'manage_options' ) ) {
			$this->run();
		}
	}

	/**
	 * Load the two small assets only on a page that can show a message.
	 */
	public function enqueue() {
		$screen = get_current_screen();
		if ( ! $screen || ( ! $this->candidates( $screen, false ) && ! $this->candidates( $screen, true ) ) ) {
			return;
		}
		wp_enqueue_style( 'zorem-notices', plugins_url( 'assets/notice.css', __FILE__ ), array(), $this->version );
		wp_enqueue_script( 'zorem-notices', plugins_url( 'assets/notice.js', __FILE__ ), array(), $this->version, true );
	}

	/**
	 * Some Zorem plugins clear all admin notices from their own settings page.
	 * Hook the message again there, just before WordPress prints the notices.
	 * Pages of other plugins that do the same are left alone.
	 */
	public function restore() {
		$screen = get_current_screen();
		foreach ( Zorem_Notices::plugins() as $plugin ) {
			if ( $screen && in_array( $screen->id, (array) $plugin['settings_screens'], true ) ) {
				add_action( 'admin_notices', array( $this, 'render' ) );
				return;
			}
		}
	}

	/**
	 * Print the message.
	 */
	public function render() {
		$screen  = get_current_screen();
		$current = $this->current();
		if ( ! $screen || ( ! $current && $this->best( $screen, false ) ) ) {
			return; // Held back for a banner inside the page.
		}
		$this->print_list( $this->candidates( $screen, false ), $current, false );
	}

	/**
	 * Print the message that shows now and, hidden next to it, the banners that would show
	 * on another tab. A message without a tab rule shows everywhere, so nothing follows it.
	 *
	 * @param array[]    $list    Messages, highest priority first.
	 * @param array|null $current The one to show now.
	 * @param bool       $inside  Printed inside the page.
	 */
	private function print_list( $list, $current, $inside ) {
		foreach ( $list as $message ) {
			$this->print_message( $message, $inside, $current && $current['id'] === $message['id'] );
			if ( ! $this->tab_rule( $message ) ) {
				return;
			}
		}
	}

	/**
	 * Print the banner inside a plugin's settings page, where the plugin calls
	 * do_action( 'zorem_notices_banner', $slug ).
	 *
	 * @param string $slug Plugin slug.
	 * @param string $tab  Optional: the open tab, if it can differ from ?tab= in the address.
	 */
	public function render_banner( $slug, $tab = '' ) {
		$screen  = get_current_screen();
		$list    = array();
		$current = null;
		foreach ( $screen ? $this->candidates( $screen, true ) : array() as $banner ) {
			if ( $slug === $banner['plugin'] ) {
				$list[]  = $banner;
				$current = ! $current && $this->on_tab( $banner, (string) $tab ) ? $banner : $current;
			}
		}
		$this->print_list( $list, $current, true );
	}

	/**
	 * HTML of one message.
	 *
	 * @param array $message Message with its 'plugin'.
	 * @param bool  $inside  Printed inside the page. Without the 'notice' class, so
	 *                       WordPress does not move it under the page title.
	 * @param bool  $shown   False for a banner that waits for another tab.
	 */
	private function print_message( $message, $inside, $shown ) {
		if ( $shown ) {
			$this->record( $message, 'impression' );
		}

		$banner = $this->is_banner( $message );
		$rule   = $this->tab_rule( $message );
		$layout = isset( $message['layout'] ) ? $message['layout'] : 'ready';
		$fixed  = 'none' === $message['dismiss'];
		// {link}, {link2}... in custom HTML => address of that button.
		$links = array_fill_keys( array( '{link}', '{link2}', '{link3}', '{link4}', '{link5}' ), '#' );
		foreach ( $message['buttons'] as $i => $link ) {
			$n = isset( $link['n'] ) ? $link['n'] : $i + 1;
			$links[ '{link' . ( $n > 1 ? $n : '' ) . '}' ] = esc_url( str_replace( '{plugin}', $message['plugin'], $link['url'] ) );
		}
		$url    = isset( $message['buttons'][0] ) ? str_replace( '{plugin}', $message['plugin'], $message['buttons'][0]['url'] ) : '';
		$design = isset( $message['design'] ) ? $message['design'] : $this->sanitize_design( array() );
		$button = $design['button'] ? $design['button'] : ( $banner ? 'right' : 'below' );
		$icon   = $design['icon'] && ( $message['image'] || ( 'promo' === $message['style'] && ! $banner ) );
		$class  = ( $inside ? 'zorem-notice--inside' : 'notice' ) . ' zorem-notice zorem-notice--' . $message['style'] . ( $banner ? ' zorem-notice--banner' : '' ) . ( 'right' === $button ? ' zorem-notice--row' : '' );
		$class  = 'ready' === $layout ? $class : ( $inside ? 'zorem-notice--inside' : 'notice' ) . ' zorem-notice zorem-notice--own';
		?>
		<div class="<?php echo esc_attr( $class ); ?>" style="<?php echo esc_attr( $design['css'] ); ?>" data-id="<?php echo esc_attr( $message['id'] ); ?>" data-plugin="<?php echo esc_attr( $message['plugin'] ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'zorem_notices_dismiss' ) ); ?>"<?php echo $rule ? ' data-tabs="' . esc_attr( wp_json_encode( $rule ) ) . '"' : ''; ?><?php echo $shown ? '' : ' hidden'; ?>>
			<?php if ( 'image' === $layout ) : ?>
				<?php echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' : ''; ?><picture><?php if ( $message['picture']['small'] ) : ?><source media="(max-width:640px)" srcset="<?php echo esc_url( $message['picture']['small'] ); ?>"><?php endif; ?><img src="<?php echo esc_url( $message['picture']['wide'] ); ?>" alt="<?php echo esc_attr( $message['picture']['alt'] ); ?>"></picture><?php echo $url ? '</a>' : ''; ?>
			<?php elseif ( 'html' === $layout ) : ?>
				<?php // The shadow root keeps this CSS and the CSS of wp-admin apart. A message that cannot be closed hides its own close button. ?>
				<div class="zorem-notice__html"><template shadowrootmode="open"><style><?php echo $this->clean_css( $message['css'] ) . ( $fixed ? '[data-close]{display:none!important}' : '' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- clean_css() leaves no "<". ?></style><?php echo strtr( $this->clean_html( $message['html'] ), array( '<a ' => '<a target="_blank" rel="noopener" ' ) + $links ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in clean_html(). ?></template></div>
			<?php else : ?>
			<?php if ( $banner && array_filter( $message['panel'], 'strlen' ) ) : ?>
				<div class="zorem-notice__panel">
					<?php foreach ( $message['panel'] as $line => $words ) : ?>
						<?php if ( '' !== $words ) : ?>
							<span class="zorem-notice__panel-<?php echo esc_attr( $line ); ?>"><?php echo esc_html( $words ); ?></span>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( $icon ) : ?>
				<span class="zorem-notice__icon" aria-hidden="true"><?php if ( $message['image'] ) : ?><img src="<?php echo esc_url( $message['image'] ); ?>" alt=""><?php else : ?><span class="dashicons dashicons-megaphone"></span><?php endif; ?></span>
			<?php endif; ?>
			<div class="zorem-notice__body">
				<div class="zorem-notice__copy">
					<strong class="zorem-notice__title"><?php echo esc_html( $message['title'] ); ?></strong>
					<div class="zorem-notice__text"><?php echo $this->kses( $message['body'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses() in kses(). ?></div>
				</div>
				<?php if ( $message['buttons'] ) : ?>
					<div class="zorem-notice__actions">
						<?php foreach ( $message['buttons'] as $i => $link ) : ?>
							<a class="<?php echo $i ? 'zorem-notice__link' : 'zorem-notice__btn'; ?>" href="<?php echo esc_url( str_replace( '{plugin}', $message['plugin'], $link['url'] ) ); ?>" target="_blank" rel="noopener"><?php echo esc_html( $link['label'] ); ?></a>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
			<?php endif; ?>
			<?php if ( ! $fixed && ( 'html' !== $layout || false === strpos( $message['html'], 'data-close' ) ) ) : ?>
				<button type="button" class="zorem-notice__close" aria-label="Dismiss">&times;</button>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Dismissals on this site: message id => time it may return, 0 for never.
	 * One user closing a message closes it for every user of the site. Older
	 * versions kept them per user: those still count for that user.
	 *
	 * @return array
	 */
	private function dismissed() {
		$site = get_option( self::META, array() );
		$user = get_user_meta( get_current_user_id(), self::META, true );
		return ( is_array( $site ) ? $site : array() ) + ( is_array( $user ) ? $user : array() );
	}

	/**
	 * AJAX: dismiss or snooze one message for the whole site.
	 */
	public function ajax_dismiss() {
		check_ajax_referer( 'zorem_notices_dismiss', 'nonce' );

		$id     = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		$plugin = isset( $_POST['plugin'] ) ? sanitize_key( wp_unslash( $_POST['plugin'] ) ) : '';
		foreach ( $this->cache()['messages'] as $message ) {
			if ( $message['id'] !== $id ) {
				continue;
			}
			if ( 'none' === $message['dismiss'] || ! current_user_can( $message['capability'] ) ) {
				wp_send_json_error( null, 403 );
			}
			$dismissed = get_option( self::META, array() );
			$dismissed = is_array( $dismissed ) ? $dismissed : array();
			unset( $dismissed[ $id ] );
			$dismissed[ $id ] = 'snooze' === $message['dismiss'] ? time() + 7 * DAY_IN_SECONDS : 0;
			update_option( self::META, array_slice( $dismissed, -200, null, true ), false );

			$rule = $this->store_rule();
			if ( in_array( $plugin, $message['plugins'], true ) || ( $rule && $rule['show'] === $id && in_array( $plugin, $rule['has'], true ) ) ) {
				$message['plugin'] = $plugin;
				$this->record( $message, 'dismiss' );
			}
			wp_send_json_success();
		}
		wp_send_json_error( null, 404 );
	}

	/* -----------------------------------------------------------------
	 * Stats (only with consent)
	 * ----------------------------------------------------------------- */

	/**
	 * Whether stats may be kept and sent for a plugin. A free plugin without a
	 * 'tracking' callback never sends; a PRO plugin sends under its licence terms.
	 *
	 * @param string $slug Plugin slug.
	 * @return bool
	 */
	private function can_track( $slug ) {
		$plugins = Zorem_Notices::plugins();
		if ( ! isset( $plugins[ $slug ] ) ) {
			return false;
		}
		if ( is_callable( $plugins[ $slug ]['tracking'] ) ) {
			return (bool) call_user_func( $plugins[ $slug ]['tracking'] );
		}
		return 'pro' === $plugins[ $slug ]['type'];
	}

	/**
	 * Queue an event, once per message, type and day for the whole site. 'done'
	 * keeps the day's keys after sending, so they are not queued twice.
	 *
	 * @param array  $message Message with its 'plugin'.
	 * @param string $type    impression or dismiss.
	 */
	private function record( $message, $type ) {
		if ( ! $this->can_track( $message['plugin'] ) ) {
			return;
		}
		$today = gmdate( 'Y-m-d' );
		$queue = $this->queue();
		if ( $queue['day'] !== $today ) {
			$queue['day']  = $today;
			$queue['done'] = array();
		}
		$key = $message['id'] . '|' . $message['plugin'] . '|' . $type;
		if ( isset( $queue['done'][ $key ] ) || count( $queue['events'] ) >= self::MAX_EVENTS ) {
			return;
		}
		$plugins               = Zorem_Notices::plugins();
		$queue['done'][ $key ] = 1;
		$queue['events'][]     = array(
			'id'      => $message['id'],
			'plugin'  => $message['plugin'],
			'version' => $plugins[ $message['plugin'] ]['version'],
			'type'    => $type,
			'date'    => $today,
		);
		update_option( 'zorem_notices_queue', $queue, false );

		// Send in the background within a few minutes, not at the next fetch.
		$this->plan_send( wp_rand( 1, 3 ) );
	}

	/**
	 * Stored events.
	 *
	 * @return array
	 */
	private function queue() {
		$queue = get_option( 'zorem_notices_queue' );
		return is_array( $queue ) && isset( $queue['events'], $queue['done'], $queue['day'] ) ? $queue : array(
			'day'    => '',
			'done'   => array(),
			'events' => array(),
		);
	}

	/**
	 * Cron: send queued events in one request. Consent is checked again: events
	 * of a plugin that has since opted out are dropped, not sent.
	 */
	public function send_events() {
		$queue = $this->queue();
		if ( ! $queue['events'] ) {
			return;
		}
		$events = array();
		foreach ( $queue['events'] as $event ) {
			if ( $this->can_track( $event['plugin'] ) ) {
				$events[] = $event;
			}
		}

		if ( $events ) {
			$salt = get_option( 'zorem_notices_salt' );
			if ( ! $salt ) {
				$salt = wp_generate_password( 32, false );
				update_option( 'zorem_notices_salt', $salt, false );
			}
			$args            = $this->request_args();
			$args['headers'] = array( 'Content-Type' => 'application/json' );
			$args['body']    = wp_json_encode(
				array(
					'site'   => hash( 'sha256', home_url() . $salt ),
					'locale' => get_locale(),
					'events' => $events,
				)
			);
			$response        = wp_remote_post( $this->api() . 'events', $args );
			$code            = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( 200 !== $code && 400 !== $code ) {
				// Try again soon. A 400 would never succeed, so it is dropped.
				$this->plan_send( wp_rand( 15, 30 ) );
				return;
			}
		}

		// Someone may have dismissed a message during the request: read the stored
		// queue again and remove only the events handled here.
		wp_cache_delete( 'zorem_notices_queue', 'options' );
		$handled         = $queue['events'];
		$queue           = $this->queue();
		$queue['events'] = array_values(
			array_filter(
				$queue['events'],
				function ( $event ) use ( $handled ) {
					return ! in_array( $event, $handled, true );
				}
			)
		);
		update_option( 'zorem_notices_queue', $queue, false );
		if ( $queue['events'] ) {
			$this->plan_send( 1 );
		}
	}

	/**
	 * Plan sending in the background, unless it is already planned.
	 *
	 * @param int $minutes Minutes from now.
	 */
	private function plan_send( $minutes ) {
		if ( ! wp_next_scheduled( self::SEND_HOOK ) ) {
			wp_schedule_single_event( time() + $minutes * MINUTE_IN_SECONDS, self::SEND_HOOK );
		}
	}
}
