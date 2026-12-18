<?php
/**
 * Agents OS / WordPress Abilities API: the ast/ abilities of AST Free.
 *
 * Built the same way as the cev/ abilities in Customer Email Verification:
 * one ability category, abilities registered with the core Abilities API
 * (WordPress 6.9+), Zorem risk metadata Agents OS reads to rate each tool,
 * the list of abilities that return customer data (so masking agents get
 * [masked]) and skill.md offered to the Agents OS Skills tab.
 *
 * On older WordPress versions nothing is registered and the plugin works as
 * before. AST Free deactivates itself while AST PRO is active, so these never
 * sit next to AST PRO's own ast-pro/ abilities.
 *
 * Contract rules:
 * - Ability names never change once shipped. Later versions may only add
 *   abilities, add optional inputs, add enum values or add output fields.
 * - Read abilities start with get- or list-, so Agents OS rates them View.
 *
 * @package wc_advanced_shipment_tracking
 * @since   4.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the plugin's own woo_shippment_provider table; no WordPress API covers it.

if ( ! class_exists( 'AST_Free_Abilities' ) ) {

	/**
	 * Registers the ast/ abilities and answers each call.
	 */
	class AST_Free_Abilities {

		/**
		 * Ability namespace and category slug.
		 */
		const CATEGORY = 'ast';

		/**
		 * Capability every ability needs.
		 */
		const CAPABILITY = 'manage_woocommerce';

		/**
		 * Largest page an agent can ask for.
		 */
		const MAX_PER_PAGE = 100;

		/**
		 * Most recent orders examined by the list abilities. Tracking lives in
		 * order meta, which wc_get_orders() cannot filter on the legacy post
		 * store, so orders are walked in batches up to this cap.
		 */
		const SCAN_CAP = 2000;

		/**
		 * Key the skill is offered under.
		 */
		const SKILL_KEY = 'ast/shipment-tracking';

		/**
		 * Instance of this class.
		 *
		 * @var AST_Free_Abilities|null
		 */
		private static $instance = null;

		/**
		 * Translated strings, built once per request.
		 *
		 * @var array|null
		 */
		private $strings = null;

		/**
		 * Get the class instance.
		 *
		 * @return AST_Free_Abilities
		 */
		public static function get_instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Hook into the Abilities API and Agents OS.
		 */
		public function init() {
			add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
			add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
			add_filter( 'ai_agent_os_pii_covered_abilities', array( $this, 'add_customer_data_abilities' ) );
			add_filter( 'ai_agent_os_plugin_skills', array( $this, 'add_plugin_skill' ) );
		}

		/**
		 * Register only while WooCommerce is active, as the plugin itself does.
		 *
		 * @return bool
		 */
		protected function should_register() {
			return class_exists( 'WooCommerce' );
		}

		/**
		 * The plugin's tracking helpers are needed to answer.
		 *
		 * @return bool
		 */
		protected function is_ready() {
			return did_action( 'init' ) && class_exists( 'WC_Advanced_Shipment_Tracking_Actions' ) && function_exists( 'wc_get_order' );
		}

		/**
		 * The plugin's tracking class.
		 *
		 * @return WC_Advanced_Shipment_Tracking_Actions
		 */
		protected function ast() {
			return WC_Advanced_Shipment_Tracking_Actions::get_instance();
		}

		/*
		|--------------------------------------------------------------------------
		| Agents OS integration
		|--------------------------------------------------------------------------
		*/

		/**
		 * Offer skill.md to Agents OS (its Skills tab).
		 *
		 * @param mixed $skills Skills offered by plugins, keyed "namespace/slug".
		 * @return array
		 */
		public function add_plugin_skill( $skills ) {
			$skills = (array) $skills;
			if ( ! $this->should_register() ) {
				return $skills;
			}

			$file = __DIR__ . '/skill.md';
			if ( ! is_readable( $file ) ) {
				return $skills;
			}

			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads a file shipped inside this plugin, not a URL.
			$content = (string) file_get_contents( $file );
			// Drop the YAML header (name/description); Agents OS takes those as title/description.
			$content = trim( (string) preg_replace( '/\A---\R.*?\R---\R/s', '', $content ) );
			if ( '' === $content ) {
				return $skills;
			}

			$strings = $this->get_strings();

			$skills[ self::SKILL_KEY ] = array(
				'title'       => $strings['skill']['title'],
				'description' => $strings['skill']['description'],
				'content'     => $content,
				'abilities'   => $this->get_ability_names(),
				'requires'    => array( self::CATEGORY . '/get-tracking' ),
			);

			return $skills;
		}

		/**
		 * Every ability name.
		 *
		 * @return string[]
		 */
		protected function get_ability_names() {
			$names = array();
			foreach ( array_keys( $this->get_definitions() ) as $slug ) {
				$names[] = self::CATEGORY . '/' . $slug;
			}
			return $names;
		}

		/**
		 * Ability names whose results carry customer names.
		 *
		 * @return string[]
		 */
		public function get_customer_data_abilities() {
			return array(
				self::CATEGORY . '/list-orders-missing-tracking',
				self::CATEGORY . '/list-shipments',
			);
		}

		/**
		 * Tell Agents OS which abilities return customer data.
		 *
		 * @param mixed $abilities Ability names already covered.
		 * @return array
		 */
		public function add_customer_data_abilities( $abilities ) {
			return array_values( array_unique( array_merge( (array) $abilities, $this->get_customer_data_abilities() ) ) );
		}

		/*
		|--------------------------------------------------------------------------
		| Registration
		|--------------------------------------------------------------------------
		*/

		/**
		 * Register the "Shipment tracking" ability category.
		 */
		public function register_category() {
			if ( ! function_exists( 'wp_register_ability_category' ) || ! $this->should_register() ) {
				return;
			}
			if ( function_exists( 'wp_has_ability_category' ) && wp_has_ability_category( self::CATEGORY ) ) {
				return;
			}

			$strings = $this->get_strings();
			wp_register_ability_category(
				self::CATEGORY,
				array(
					'label'       => $strings['category']['label'],
					'description' => $strings['category']['description'],
				)
			);
		}

		/**
		 * Register every ability.
		 */
		public function register_abilities() {
			if ( ! function_exists( 'wp_register_ability' ) || ! $this->should_register() ) {
				return;
			}

			$strings = $this->get_strings();
			foreach ( $this->get_definitions() as $slug => $definition ) {
				$name = self::CATEGORY . '/' . $slug;
				if ( function_exists( 'wp_has_ability' ) && wp_has_ability( $name ) ) {
					continue;
				}

				$text   = isset( $strings['abilities'][ $slug ] ) ? $strings['abilities'][ $slug ] : array();
				$inputs = isset( $text['inputs'] ) ? (array) $text['inputs'] : array();

				$input_schema = $definition['input'];
				foreach ( array_keys( $input_schema['properties'] ) as $input_name ) {
					if ( isset( $inputs[ $input_name ] ) ) {
						$input_schema['properties'][ $input_name ]['description'] = $inputs[ $input_name ];
					}
				}
				if ( empty( $input_schema['properties'] ) ) {
					// An empty PHP array would encode as a JSON list, not an object.
					unset( $input_schema['properties'] );
				}

				$risk = $definition['risk'];
				wp_register_ability(
					$name,
					array(
						'label'               => isset( $text['label'] ) ? $text['label'] : $name,
						'description'         => isset( $text['description'] ) ? $text['description'] : '',
						'category'            => self::CATEGORY,
						'input_schema'        => $input_schema,
						'output_schema'       => $definition['output'],
						'execute_callback'    => array( $this, $definition['callback'] ),
						'permission_callback' => array( $this, 'read' === $risk ? 'can_read' : 'can_write' ),
						'meta'                => array(
							'show_in_rest' => true,
							'annotations'  => array(
								'readonly'    => 'read' === $risk,
								'destructive' => 'destructive' === $risk,
								'idempotent'  => ! empty( $definition['idempotent'] ),
							),
							'zorem'        => array(
								'risk'          => $risk,
								'required_caps' => array( self::CAPABILITY ),
							),
							'mcp'          => array(
								'public' => true,
								'type'   => 'tool',
							),
						),
					)
				);
			}
		}

		/**
		 * Permission check for the read abilities.
		 *
		 * @return bool
		 */
		public function can_read() {
			return current_user_can( self::CAPABILITY );
		}

		/**
		 * Permission check for the abilities that change an order.
		 *
		 * @return bool
		 */
		public function can_write() {
			return current_user_can( self::CAPABILITY ) && current_user_can( 'edit_shop_orders' );
		}

		/*
		|--------------------------------------------------------------------------
		| Contract
		|--------------------------------------------------------------------------
		*/

		/**
		 * Input and output schemas per ability.
		 *
		 * @return array
		 */
		protected function get_definitions() {
			$paging = array(
				'page'     => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
				'per_page' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => self::MAX_PER_PAGE,
					'default' => 20,
				),
			);

			$order_input = array(
				'type' => 'string',
			);

			$shipment = array(
				'type'       => 'object',
				'properties' => array(
					'tracking_id'     => array( 'type' => 'string' ),
					'carrier'         => array( 'type' => 'string' ),
					'carrier_slug'    => array( 'type' => 'string' ),
					'tracking_number' => array( 'type' => 'string' ),
					'tracking_link'   => array( 'type' => 'string' ),
					'date_shipped'    => array( 'type' => 'string' ),
				),
			);

			$order_row = array(
				'order_id'     => array( 'type' => 'integer' ),
				'order_number' => array( 'type' => 'string' ),
				'status'       => array( 'type' => 'string' ),
				'date_created' => array( 'type' => 'string' ),
				'customer'     => array( 'type' => 'string' ),
				'country'      => array( 'type' => 'string' ),
			);

			return array(
				'get-tracking'                 => array(
					'callback'   => 'execute_get_tracking',
					'risk'       => 'read',
					'idempotent' => true,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array(
							'order_id' => $order_input,
						),
						'required'             => array( 'order_id' ),
						'additionalProperties' => false,
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'order_id'     => array( 'type' => 'integer' ),
							'order_number' => array( 'type' => 'string' ),
							'status'       => array( 'type' => 'string' ),
							'shipments'    => array(
								'type'  => 'array',
								'items' => $shipment,
							),
						),
					),
				),
				'list-orders-missing-tracking' => array(
					'callback'   => 'execute_orders_missing_tracking',
					'risk'       => 'read',
					'idempotent' => true,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array_merge(
							array(
								'status' => array(
									'type'    => 'string',
									'default' => 'processing',
								),
							),
							$paging
						),
						'additionalProperties' => false,
						'default'              => array(),
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'page'     => array( 'type' => 'integer' ),
							'per_page' => array( 'type' => 'integer' ),
							'count'    => array( 'type' => 'integer' ),
							'orders'   => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array_merge( $order_row, array( 'items' => array( 'type' => 'integer' ) ) ),
								),
							),
							'note'     => array( 'type' => 'string' ),
						),
					),
				),
				'list-shipments'               => array(
					'callback'   => 'execute_list_shipments',
					'risk'       => 'read',
					'idempotent' => true,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array_merge(
							array(
								'carrier'        => array( 'type' => 'string' ),
								'shipped_after'  => array(
									'type'    => 'string',
									'pattern' => '^\d{4}-\d{2}-\d{2}$',
								),
								'shipped_before' => array(
									'type'    => 'string',
									'pattern' => '^\d{4}-\d{2}-\d{2}$',
								),
							),
							$paging
						),
						'additionalProperties' => false,
						'default'              => array(),
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'page'            => array( 'type' => 'integer' ),
							'per_page'        => array( 'type' => 'integer' ),
							'count'           => array( 'type' => 'integer' ),
							'total_orders'    => array( 'type' => 'integer' ),
							'total_shipments' => array( 'type' => 'integer' ),
							'carriers'        => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'carrier'   => array( 'type' => 'string' ),
										'shipments' => array( 'type' => 'integer' ),
									),
								),
							),
							'orders'          => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array_merge(
										$order_row,
										array(
											'shipments' => array(
												'type'  => 'array',
												'items' => $shipment,
											),
										)
									),
								),
							),
							'note'            => array( 'type' => 'string' ),
						),
					),
				),
				'list-shipping-carriers'       => array(
					'callback'   => 'execute_shipping_carriers',
					'risk'       => 'read',
					'idempotent' => true,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array(
							'search'           => array( 'type' => 'string' ),
							'include_disabled' => array(
								'type'    => 'boolean',
								'default' => false,
							),
						),
						'additionalProperties' => false,
						'default'              => array(),
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'total'    => array( 'type' => 'integer' ),
							'carriers' => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'name'    => array( 'type' => 'string' ),
										'slug'    => array( 'type' => 'string' ),
										'country' => array( 'type' => 'string' ),
										'enabled' => array( 'type' => 'boolean' ),
										'default' => array( 'type' => 'boolean' ),
										'custom'  => array( 'type' => 'boolean' ),
									),
								),
							),
						),
					),
				),
				'get-settings'                 => array(
					'callback'   => 'execute_settings',
					'risk'       => 'read',
					'idempotent' => true,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array(
							'section' => array(
								'type' => 'string',
								'enum' => array( 'general', 'order_statuses', 'api' ),
							),
						),
						'additionalProperties' => false,
						'default'              => array(),
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'settings' => array(
								'type'  => 'array',
								'items' => array(
									'type'       => 'object',
									'properties' => array(
										'section'     => array( 'type' => 'string' ),
										'key'         => array( 'type' => 'string' ),
										'label'       => array( 'type' => 'string' ),
										'value'       => array( 'type' => 'string' ),
										'value_label' => array( 'type' => 'string' ),
										'options'     => array(
											'type'  => 'array',
											'items' => array(
												'type'       => 'object',
												'properties' => array(
													'value' => array( 'type' => 'string' ),
													'label' => array( 'type' => 'string' ),
												),
											),
										),
										'read_only'   => array( 'type' => 'boolean' ),
									),
								),
							),
						),
					),
				),
				'add-tracking'                 => array(
					'callback'   => 'execute_add_tracking',
					'risk'       => 'write',
					'idempotent' => false,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array(
							'order_id'        => $order_input,
							'carrier'         => array( 'type' => 'string' ),
							'tracking_number' => array( 'type' => 'string' ),
							'date_shipped'    => array(
								'type'    => 'string',
								'pattern' => '^\d{4}-\d{2}-\d{2}$',
							),
							'mark_order_as'   => array(
								'type'    => 'string',
								'enum'    => array( 'none', 'shipped', 'partial_shipped', 'updated_tracking' ),
								'default' => 'none',
							),
						),
						'required'             => array( 'order_id', 'carrier', 'tracking_number' ),
						'additionalProperties' => false,
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'added'        => array( 'type' => 'boolean' ),
							'order_id'     => array( 'type' => 'integer' ),
							'order_number' => array( 'type' => 'string' ),
							'status'       => array( 'type' => 'string' ),
							'shipment'     => $shipment,
						),
					),
				),
				'delete-tracking'              => array(
					'callback'   => 'execute_delete_tracking',
					'risk'       => 'destructive',
					'idempotent' => true,
					'input'      => array(
						'type'                 => 'object',
						'properties'           => array(
							'order_id'        => $order_input,
							'tracking_id'     => array( 'type' => 'string' ),
							'tracking_number' => array( 'type' => 'string' ),
						),
						'required'             => array( 'order_id' ),
						'additionalProperties' => false,
					),
					'output'     => array(
						'type'       => 'object',
						'properties' => array(
							'deleted'      => array( 'type' => 'boolean' ),
							'order_id'     => array( 'type' => 'integer' ),
							'order_number' => array( 'type' => 'string' ),
							'shipment'     => $shipment,
						),
					),
				),
			);
		}

		/**
		 * Labels, descriptions and error messages.
		 *
		 * @return array
		 */
		protected function get_strings() {
			if ( null !== $this->strings ) {
				return $this->strings;
			}

			$order_input    = __( 'The order number as the store shows it, or the order ID.', 'woo-advanced-shipment-tracking' );
			$page_input     = __( 'Page number, starting at 1.', 'woo-advanced-shipment-tracking' );
			$per_page_input = __( 'How many results per page, from 1 to 100. Default 20.', 'woo-advanced-shipment-tracking' );

			$this->strings = array(
				'skill'     => array(
					'title'       => __( 'Shipment tracking', 'woo-advanced-shipment-tracking' ),
					'description' => __( 'How to manage shipment tracking on WooCommerce orders: look up tracking, find orders waiting for tracking, report shipments by carrier, add or remove tracking numbers and review the tracking settings.', 'woo-advanced-shipment-tracking' ),
				),
				'category'  => array(
					'label'       => __( 'Shipment tracking', 'woo-advanced-shipment-tracking' ),
					'description' => __( 'Read and update the shipment tracking recorded on WooCommerce orders with Advanced Shipment Tracking: tracking numbers, carriers, shipments and settings.', 'woo-advanced-shipment-tracking' ),
				),
				'abilities' => array(
					'get-tracking'                 => array(
						'label'       => __( 'See an order\'s tracking', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Returns the shipment tracking recorded on one order: carrier, tracking number, tracking link and shipped date (YYYY-MM-DD) for each shipment, plus the order status.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'order_id' => $order_input,
						),
					),
					'list-orders-missing-tracking' => array(
						'label'       => __( 'See orders missing tracking', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Lists orders in a status (Processing by default) that have no shipment tracking yet, newest first. Returns the order number, status, date, customer name, country and item count.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'status'   => __( 'Order status slug to look in, for example processing or on-hold. Default processing.', 'woo-advanced-shipment-tracking' ),
							'page'     => $page_input,
							'per_page' => $per_page_input,
						),
					),
					'list-shipments'               => array(
						'label'       => __( 'See shipments', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Lists and counts orders that have shipment tracking, newest first, optionally narrowed to one carrier or a shipped-date range. The totals and the per-carrier counts cover every match, not only the page returned.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'carrier'        => __( 'Only shipments whose carrier name contains this text, for example USPS.', 'woo-advanced-shipment-tracking' ),
							'shipped_after'  => __( 'Only shipments shipped on or after this date, as YYYY-MM-DD.', 'woo-advanced-shipment-tracking' ),
							'shipped_before' => __( 'Only shipments shipped on or before this date, as YYYY-MM-DD.', 'woo-advanced-shipment-tracking' ),
							'page'           => $page_input,
							'per_page'       => $per_page_input,
						),
					),
					'list-shipping-carriers'       => array(
						'label'       => __( 'See shipping carriers', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Lists the shipping carriers set up in the store, with the exact name and slug to use when adding tracking. Only enabled carriers are listed unless you ask for disabled ones too.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'search'           => __( 'Only carriers whose name or slug contains this text.', 'woo-advanced-shipment-tracking' ),
							'include_disabled' => __( 'Also list carriers that are turned off. Default false.', 'woo-advanced-shipment-tracking' ),
						),
					),
					'get-settings'                 => array(
						'label'       => __( 'See the shipment tracking settings', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Returns the Advanced Shipment Tracking settings with their labels, current values and allowed options: general settings, the custom order statuses (Shipped, Partially Shipped, Updated Tracking) and the Shipment Tracking API settings.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'section' => __( 'Only this settings section: general, order_statuses or api. Leave it out for all sections.', 'woo-advanced-shipment-tracking' ),
						),
					),
					'add-tracking'                 => array(
						'label'       => __( 'Add tracking to an order', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Adds a shipment tracking number to an order and writes an order note. With mark_order_as it can also change the order status, which emails the customer the same way as tracking added by hand.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'order_id'        => $order_input,
							'carrier'         => __( 'The shipping carrier, by name or slug as list-shipping-carriers shows it.', 'woo-advanced-shipment-tracking' ),
							'tracking_number' => __( 'The tracking number.', 'woo-advanced-shipment-tracking' ),
							'date_shipped'    => __( 'The shipped date as YYYY-MM-DD. Default today.', 'woo-advanced-shipment-tracking' ),
							'mark_order_as'   => __( 'Change the order status after adding: none (default), shipped (Completed), partial_shipped or updated_tracking. The last two need that custom order status turned on.', 'woo-advanced-shipment-tracking' ),
						),
					),
					'delete-tracking'              => array(
						'label'       => __( 'Remove tracking from an order', 'woo-advanced-shipment-tracking' ),
						'description' => __( 'Removes one shipment tracking entry from an order. If the order has several shipments, say which one by tracking_id or tracking_number. This cannot be undone.', 'woo-advanced-shipment-tracking' ),
						'inputs'      => array(
							'order_id'        => $order_input,
							'tracking_id'     => __( 'The tracking_id of the shipment, from get-tracking.', 'woo-advanced-shipment-tracking' ),
							'tracking_number' => __( 'The tracking number of the shipment.', 'woo-advanced-shipment-tracking' ),
						),
					),
				),
				'errors'    => array(
					'ast_not_ready'          => __( 'Advanced Shipment Tracking is not active on this site.', 'woo-advanced-shipment-tracking' ),
					'ast_missing_order'      => __( 'Give an order number.', 'woo-advanced-shipment-tracking' ),
					'ast_order_not_found'    => __( 'No order was found with that number.', 'woo-advanced-shipment-tracking' ),
					'ast_missing_tracking'   => __( 'Give both a carrier and a tracking number.', 'woo-advanced-shipment-tracking' ),
					'ast_unknown_carrier'    => __( 'No shipping carrier with that name is set up in this store. Use list-shipping-carriers to find the exact name.', 'woo-advanced-shipment-tracking' ),
					'ast_duplicate_tracking' => __( 'That tracking number is already on this order.', 'woo-advanced-shipment-tracking' ),
					'ast_status_disabled'    => __( 'That custom order status is turned off in the shipment tracking settings.', 'woo-advanced-shipment-tracking' ),
					'ast_add_failed'         => __( 'The tracking could not be saved.', 'woo-advanced-shipment-tracking' ),
					'ast_no_tracking'        => __( 'This order has no tracking to remove.', 'woo-advanced-shipment-tracking' ),
					'ast_ambiguous_tracking' => __( 'This order has more than one shipment. Give the tracking_id or tracking_number of the one to remove.', 'woo-advanced-shipment-tracking' ),
					'ast_tracking_not_found' => __( 'No shipment with that tracking ID or number is on this order.', 'woo-advanced-shipment-tracking' ),
					'ast_delete_failed'      => __( 'The tracking could not be removed.', 'woo-advanced-shipment-tracking' ),
					'ast_unknown_section'    => __( 'Unknown settings section.', 'woo-advanced-shipment-tracking' ),
					'ast_unknown_status'     => __( 'Unknown order status.', 'woo-advanced-shipment-tracking' ),
				),
			);

			return $this->strings;
		}

		/*
		|--------------------------------------------------------------------------
		| Helpers
		|--------------------------------------------------------------------------
		*/

		/**
		 * Build an error with the translated message for its code.
		 *
		 * @param string $code Error code, a key of get_strings()['errors'].
		 * @return WP_Error
		 */
		protected function error( $code ) {
			$strings = $this->get_strings();
			$message = isset( $strings['errors'][ $code ] ) ? $strings['errors'][ $code ] : $code;
			return new WP_Error( $code, $message );
		}

		/**
		 * Read an integer input, clamped to a range.
		 *
		 * @param array  $input   Ability input.
		 * @param string $key     Input name.
		 * @param int    $default Default value.
		 * @param int    $min     Lowest allowed value.
		 * @param int    $max     Highest allowed value, or 0 for no limit.
		 * @return int
		 */
		protected function int_input( $input, $key, $default, $min, $max = 0 ) {
			$value = isset( $input[ $key ] ) ? (int) $input[ $key ] : (int) $default;
			$value = max( $min, $value );
			if ( 0 < $max ) {
				$value = min( $max, $value );
			}
			return $value;
		}

		/**
		 * Read a string input.
		 *
		 * @param array  $input Ability input.
		 * @param string $key   Input name.
		 * @return string
		 */
		protected function string_input( $input, $key ) {
			return isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
		}

		/**
		 * Read a YYYY-MM-DD input, or '' when missing or malformed.
		 *
		 * @param array  $input Ability input.
		 * @param string $key   Input name.
		 * @return string
		 */
		protected function date_input( $input, $key ) {
			$value = $this->string_input( $input, $key );
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
		}

		/**
		 * Turn the order number an agent gives into a WooCommerce order,
		 * honouring the custom order number plugins AST already supports.
		 *
		 * @param array $input Ability input.
		 * @return WC_Order|WP_Error
		 */
		protected function resolve_order( $input ) {
			$raw = $this->string_input( $input, 'order_id' );
			if ( '' === $raw ) {
				return $this->error( 'ast_missing_order' );
			}

			$order_id = $this->ast()->get_formated_order_id( ltrim( $raw, '#' ) );
			$order    = wc_get_order( absint( $order_id ) );

			if ( ! $order || ! is_a( $order, 'WC_Order' ) ) {
				return $this->error( 'ast_order_not_found' );
			}
			return $order;
		}

		/**
		 * One formatted tracking item, shaped for the agent.
		 *
		 * @param array $item Tracking item, formatted.
		 * @return array
		 */
		protected function shape_shipment( $item ) {
			$slug    = isset( $item['tracking_provider'] ) ? (string) $item['tracking_provider'] : '';
			$carrier = ! empty( $item['formatted_tracking_provider'] ) ? (string) $item['formatted_tracking_provider'] : '';
			if ( '' === $carrier ) {
				$carrier = ! empty( $item['custom_tracking_provider'] ) ? (string) $item['custom_tracking_provider'] : $slug;
			}

			$link = '';
			if ( ! empty( $item['ast_tracking_link'] ) ) {
				$link = (string) $item['ast_tracking_link'];
			} elseif ( ! empty( $item['formatted_tracking_link'] ) ) {
				$link = (string) $item['formatted_tracking_link'];
			}

			return array(
				'tracking_id'     => isset( $item['tracking_id'] ) ? (string) $item['tracking_id'] : '',
				'carrier'         => $carrier,
				'carrier_slug'    => $slug,
				'tracking_number' => isset( $item['tracking_number'] ) ? (string) $item['tracking_number'] : '',
				'tracking_link'   => $link,
				// Shipped dates are stored as UTC midnight timestamps.
				'date_shipped'    => ! empty( $item['date_shipped'] ) ? gmdate( 'Y-m-d', (int) $item['date_shipped'] ) : '',
			);
		}

		/**
		 * The order fields the list abilities share.
		 *
		 * @param WC_Order $order Order.
		 * @return array
		 */
		protected function order_row( $order ) {
			$created = $order->get_date_created();
			$country = $order->get_shipping_country() ? $order->get_shipping_country() : $order->get_billing_country();
			$name    = trim( $order->get_shipping_first_name() . ' ' . $order->get_shipping_last_name() );
			if ( '' === $name ) {
				$name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			}

			return array(
				'order_id'     => (int) $order->get_id(),
				'order_number' => (string) $order->get_order_number(),
				'status'       => wc_get_order_status_name( $order->get_status() ),
				'date_created' => $created ? $created->date( 'Y-m-d' ) : '',
				'customer'     => $name,
				'country'      => (string) $country,
			);
		}

		/**
		 * Note added when a list stopped at SCAN_CAP orders.
		 *
		 * @return string
		 */
		protected function scan_cap_note() {
			return sprintf(
				/* translators: %d: how many recent orders were examined. */
				__( 'Only the %d most recent orders were examined, so older orders are not included.', 'woo-advanced-shipment-tracking' ),
				self::SCAN_CAP
			);
		}

		/**
		 * Find a carrier row by slug, name or custom name (case ignored).
		 *
		 * @param string $carrier Carrier name or slug.
		 * @return object|null Row with ts_slug and provider_name, or null.
		 */
		protected function find_carrier( $carrier ) {
			global $wpdb;
			$table = $this->ast()->table;

			return $wpdb->get_row(
				$wpdb->prepare(
					'SELECT ts_slug, provider_name, custom_provider_name FROM %1s WHERE LOWER(ts_slug) = LOWER(%s) OR LOWER(provider_name) = LOWER(%s) OR LOWER(custom_provider_name) = LOWER(%s) ORDER BY display_in_order DESC LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnquotedComplexPlaceholder -- Table name, the plugin's established pattern.
					$table,
					$carrier,
					$carrier,
					$carrier
				)
			);
		}

		/*
		|--------------------------------------------------------------------------
		| Execute callbacks
		|--------------------------------------------------------------------------
		*/

		/**
		 * Execute ast/get-tracking.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_get_tracking( $input = array() ) {
			if ( ! $this->is_ready() ) {
				return $this->error( 'ast_not_ready' );
			}
			$order = $this->resolve_order( (array) $input );
			if ( is_wp_error( $order ) ) {
				return $order;
			}

			$shipments = array();
			foreach ( $this->ast()->get_tracking_items( $order->get_id(), true ) as $item ) {
				$shipments[] = $this->shape_shipment( $item );
			}

			return array(
				'order_id'     => (int) $order->get_id(),
				'order_number' => (string) $order->get_order_number(),
				'status'       => wc_get_order_status_name( $order->get_status() ),
				'shipments'    => $shipments,
			);
		}

		/**
		 * Execute ast/list-orders-missing-tracking.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_orders_missing_tracking( $input = array() ) {
			if ( ! $this->is_ready() ) {
				return $this->error( 'ast_not_ready' );
			}
			$input    = (array) $input;
			$page     = $this->int_input( $input, 'page', 1, 1 );
			$per_page = $this->int_input( $input, 'per_page', 20, 1, self::MAX_PER_PAGE );

			$status = sanitize_key( $this->string_input( $input, 'status' ) );
			$status = '' === $status ? 'processing' : preg_replace( '/^wc-/', '', $status );
			if ( ! array_key_exists( 'wc-' . $status, wc_get_order_statuses() ) ) {
				return $this->error( 'ast_unknown_status' );
			}

			$ast     = $this->ast();
			$needed  = $per_page * $page;
			$offset  = 0;
			$matches = array();

			while ( count( $matches ) < $needed && $offset < self::SCAN_CAP ) {
				$batch = wc_get_orders(
					array(
						'type'    => 'shop_order',
						'status'  => array( 'wc-' . $status ),
						'limit'   => 100,
						'offset'  => $offset,
						'orderby' => 'date',
						'order'   => 'DESC',
					)
				);
				if ( empty( $batch ) ) {
					break;
				}
				foreach ( $batch as $order ) {
					if ( is_a( $order, 'WC_Order' ) && empty( $ast->get_tracking_items( $order->get_id() ) ) ) {
						$matches[] = $order;
					}
				}
				$offset += 100;
			}

			$rows = array();
			foreach ( array_slice( $matches, ( $page - 1 ) * $per_page, $per_page ) as $order ) {
				$rows[] = array_merge( $this->order_row( $order ), array( 'items' => (int) $order->get_item_count() ) );
			}

			$result = array(
				'page'     => $page,
				'per_page' => $per_page,
				'count'    => count( $rows ),
				'orders'   => $rows,
			);
			if ( $offset >= self::SCAN_CAP && count( $matches ) < $needed ) {
				$result['note'] = $this->scan_cap_note();
			}
			return $result;
		}

		/**
		 * Execute ast/list-shipments.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_list_shipments( $input = array() ) {
			if ( ! $this->is_ready() ) {
				return $this->error( 'ast_not_ready' );
			}
			$input    = (array) $input;
			$page     = $this->int_input( $input, 'page', 1, 1 );
			$per_page = $this->int_input( $input, 'per_page', 20, 1, self::MAX_PER_PAGE );
			$carrier  = strtolower( $this->string_input( $input, 'carrier' ) );
			$after    = $this->date_input( $input, 'shipped_after' );
			$before   = $this->date_input( $input, 'shipped_before' );

			$ast      = $this->ast();
			$offset   = 0;
			$matches  = array();
			$carriers = array();
			$total    = 0;

			while ( $offset < self::SCAN_CAP ) {
				$batch = wc_get_orders(
					array(
						'type'    => 'shop_order',
						'limit'   => 100,
						'offset'  => $offset,
						'orderby' => 'date',
						'order'   => 'DESC',
					)
				);
				if ( empty( $batch ) ) {
					break;
				}

				foreach ( $batch as $order ) {
					if ( ! is_a( $order, 'WC_Order' ) ) {
						continue;
					}
					$items = $ast->get_tracking_items( $order->get_id(), true );
					if ( empty( $items ) ) {
						continue;
					}

					$kept = array();
					foreach ( $items as $item ) {
						$shipment = $this->shape_shipment( $item );
						if ( '' !== $carrier && false === strpos( strtolower( $shipment['carrier'] . ' ' . $shipment['carrier_slug'] ), $carrier ) ) {
							continue;
						}
						// A shipment with no date cannot be placed in a range, so a range leaves it out.
						if ( '' !== $after && ( '' === $shipment['date_shipped'] || $shipment['date_shipped'] < $after ) ) {
							continue;
						}
						if ( '' !== $before && ( '' === $shipment['date_shipped'] || $shipment['date_shipped'] > $before ) ) {
							continue;
						}

						$kept[] = $shipment;
						$label  = '' !== $shipment['carrier'] ? $shipment['carrier'] : __( 'Unknown carrier', 'woo-advanced-shipment-tracking' );

						$carriers[ $label ] = isset( $carriers[ $label ] ) ? $carriers[ $label ] + 1 : 1;
						++$total;
					}

					if ( ! empty( $kept ) ) {
						$matches[] = array(
							'order'     => $order,
							'shipments' => $kept,
						);
					}
				}
				$offset += 100;
			}

			arsort( $carriers );
			$carrier_rows = array();
			foreach ( $carriers as $label => $count ) {
				$carrier_rows[] = array(
					'carrier'   => (string) $label,
					'shipments' => (int) $count,
				);
			}

			$rows = array();
			foreach ( array_slice( $matches, ( $page - 1 ) * $per_page, $per_page ) as $match ) {
				$rows[] = array_merge( $this->order_row( $match['order'] ), array( 'shipments' => $match['shipments'] ) );
			}

			$result = array(
				'page'            => $page,
				'per_page'        => $per_page,
				'count'           => count( $rows ),
				'total_orders'    => count( $matches ),
				'total_shipments' => $total,
				'carriers'        => $carrier_rows,
				'orders'          => $rows,
			);
			if ( $offset >= self::SCAN_CAP ) {
				$result['note'] = $this->scan_cap_note();
			}
			return $result;
		}

		/**
		 * Execute ast/list-shipping-carriers.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_shipping_carriers( $input = array() ) {
			if ( ! $this->is_ready() ) {
				return $this->error( 'ast_not_ready' );
			}
			global $wpdb;
			$input            = (array) $input;
			$search           = strtolower( $this->string_input( $input, 'search' ) );
			$include_disabled = ! empty( $input['include_disabled'] ) && filter_var( $input['include_disabled'], FILTER_VALIDATE_BOOLEAN );
			$table            = $this->ast()->table;

			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnquotedComplexPlaceholder -- Table name, the plugin's established pattern.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT provider_name, custom_provider_name, ts_slug, shipping_country, display_in_order, shipping_default FROM %1s ORDER BY display_in_order DESC, provider_name ASC', $table ) );

			$carriers = array();
			foreach ( (array) $rows as $row ) {
				$enabled = 1 === (int) $row->display_in_order;
				if ( ! $enabled && ! $include_disabled ) {
					continue;
				}
				$name = ! empty( $row->custom_provider_name ) ? (string) $row->custom_provider_name : (string) $row->provider_name;
				if ( '' !== $search && false === strpos( strtolower( $name . ' ' . $row->provider_name . ' ' . $row->ts_slug ), $search ) ) {
					continue;
				}
				$carriers[] = array(
					'name'    => $name,
					'slug'    => (string) $row->ts_slug,
					'country' => (string) $row->shipping_country,
					'enabled' => $enabled,
					'default' => 1 === (int) $row->shipping_default,
					'custom'  => 0 === (int) $row->shipping_default,
				);
			}

			return array(
				'total'    => count( $carriers ),
				'carriers' => $carriers,
			);
		}

		/**
		 * A setting value flattened to text; a { slug: 1 } map lists the slugs that are on.
		 *
		 * @param mixed $value Raw value.
		 * @return string
		 */
		protected function flatten( $value ) {
			if ( ! is_array( $value ) ) {
				return (string) $value;
			}
			$items = array();
			foreach ( $value as $item_key => $item ) {
				if ( is_array( $item ) ) {
					continue;
				}
				if ( is_string( $item_key ) ) {
					if ( 1 === (int) $item ) {
						$items[] = $item_key;
					}
				} else {
					$items[] = (string) $item;
				}
			}
			return implode( ', ', $items );
		}

		/**
		 * One setting row for ast/get-settings.
		 *
		 * @param string $section Section name.
		 * @param string $key     Setting key in ast_general_settings.
		 * @param array  $field   Field definition from the admin settings schema.
		 * @return array
		 */
		protected function setting_row( $section, $key, $field ) {
			$type    = isset( $field['type'] ) ? $field['type'] : '';
			$default = isset( $field['default'] ) ? $field['default'] : '';
			$value   = $this->flatten( get_ast_settings( 'ast_general_settings', $key, $default ) );
			$options = array();
			$label   = $value;

			if ( 'tgl_checkbox' === $type ) {
				$value   = '1' === $value ? '1' : '0';
				$options = array(
					array(
						'value' => '1',
						'label' => __( 'On', 'woo-advanced-shipment-tracking' ),
					),
					array(
						'value' => '0',
						'label' => __( 'Off', 'woo-advanced-shipment-tracking' ),
					),
				);
				$label   = '1' === $value ? $options[0]['label'] : $options[1]['label'];
			} elseif ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
				$labels = array();
				foreach ( $field['options'] as $option_value => $option_label ) {
					if ( is_array( $option_label ) ) {
						$option_label = isset( $option_label['status'] ) ? $option_label['status'] : '';
					}
					$option_label = wp_strip_all_tags( (string) $option_label );
					$options[]    = array(
						'value' => (string) $option_value,
						'label' => $option_label,
					);
					$labels[ (string) $option_value ] = $option_label;
				}
				$chosen = array();
				foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $chosen_value ) {
					$chosen[] = isset( $labels[ $chosen_value ] ) ? $labels[ $chosen_value ] : $chosen_value;
				}
				$label = implode( ', ', $chosen );
			}

			return array(
				'section'     => $section,
				'key'         => $key,
				'label'       => isset( $field['title'] ) ? wp_strip_all_tags( (string) $field['title'] ) : $key,
				'value'       => $value,
				'value_label' => $label,
				'options'     => $options,
				'read_only'   => true,
			);
		}

		/**
		 * Execute ast/get-settings.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_settings( $input = array() ) {
			if ( ! $this->is_ready() || ! class_exists( 'WC_Advanced_Shipment_Tracking_Admin' ) ) {
				return $this->error( 'ast_not_ready' );
			}
			$section = $this->string_input( (array) $input, 'section' );
			if ( '' !== $section && ! in_array( $section, array( 'general', 'order_statuses', 'api' ), true ) ) {
				return $this->error( 'ast_unknown_section' );
			}

			$admin    = WC_Advanced_Shipment_Tracking_Admin::get_instance();
			$sections = array(
				'general'        => $admin->get_add_tracking_options(),
				'order_statuses' => array(
					'wc_ast_status_shipped'          => array(
						'type'  => 'tgl_checkbox',
						'title' => __( 'Rename the Completed order status to Shipped', 'woo-advanced-shipment-tracking' ),
					),
					'wc_ast_status_partial_shipped'  => array(
						'type'  => 'tgl_checkbox',
						'title' => __( 'Enable the Partially Shipped order status', 'woo-advanced-shipment-tracking' ),
					),
					'wc_ast_status_updated_tracking' => array(
						'type'  => 'tgl_checkbox',
						'title' => __( 'Enable the Updated Tracking order status', 'woo-advanced-shipment-tracking' ),
					),
				),
				'api'            => $admin->get_shipment_tracking_api_options(),
			);

			$rows = array();
			foreach ( $sections as $section_name => $fields ) {
				if ( '' !== $section && $section !== $section_name ) {
					continue;
				}
				foreach ( (array) $fields as $key => $field ) {
					if ( ! is_array( $field ) || ! is_string( $key ) ) {
						continue;
					}
					$type = isset( $field['type'] ) ? $field['type'] : '';
					// pro_feature rows are upgrade teasers, not settings of this plugin.
					if ( ! in_array( $type, array( 'tgl_checkbox', 'radio', 'select', 'multiple_select' ), true ) ) {
						continue;
					}
					$rows[] = $this->setting_row( $section_name, $key, $field );
				}
			}

			return array( 'settings' => $rows );
		}

		/**
		 * Execute ast/add-tracking.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_add_tracking( $input = array() ) {
			if ( ! $this->is_ready() ) {
				return $this->error( 'ast_not_ready' );
			}
			$input = (array) $input;
			$order = $this->resolve_order( $input );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$order_id = (int) $order->get_id();

			$carrier = $this->string_input( $input, 'carrier' );
			$number  = str_replace( ' ', '', $this->string_input( $input, 'tracking_number' ) );
			if ( '' === $carrier || '' === $number ) {
				return $this->error( 'ast_missing_tracking' );
			}

			$row = $this->find_carrier( $carrier );
			if ( ! $row ) {
				return $this->error( 'ast_unknown_carrier' );
			}

			$ast = $this->ast();
			foreach ( $ast->get_tracking_items( $order_id ) as $item ) {
				if ( isset( $item['tracking_number'] ) && (string) $item['tracking_number'] === $number ) {
					return $this->error( 'ast_duplicate_tracking' );
				}
			}

			$status_map = array(
				'none'             => '',
				'shipped'          => 1,
				'partial_shipped'  => 2,
				'updated_tracking' => 3,
			);
			$mark_as    = $this->string_input( $input, 'mark_order_as' );
			$mark_as    = isset( $status_map[ $mark_as ] ) ? $mark_as : 'none';
			if ( 'partial_shipped' === $mark_as && ! get_ast_settings( 'ast_general_settings', 'wc_ast_status_partial_shipped', '' ) ) {
				return $this->error( 'ast_status_disabled' );
			}
			if ( 'updated_tracking' === $mark_as && ! get_ast_settings( 'ast_general_settings', 'wc_ast_status_updated_tracking', 0 ) ) {
				return $this->error( 'ast_status_disabled' );
			}

			$date = $this->date_input( $input, 'date_shipped' );

			$item = $ast->add_tracking_item(
				$order_id,
				array(
					'tracking_provider' => (string) $row->ts_slug,
					'tracking_number'   => $number,
					'date_shipped'      => '' !== $date ? $date : gmdate( 'Y-m-d' ),
					'status_shipped'    => $status_map[ $mark_as ],
					'source'            => 'Agents OS',
				)
			);
			if ( empty( $item ) || empty( $item['tracking_id'] ) ) {
				return $this->error( 'ast_add_failed' );
			}

			$item  = array_merge( $item, $ast->get_formatted_tracking_item( $order_id, $item ) );
			$order = wc_get_order( $order_id );

			return array(
				'added'        => true,
				'order_id'     => $order_id,
				'order_number' => $order ? (string) $order->get_order_number() : (string) $order_id,
				'status'       => $order ? wc_get_order_status_name( $order->get_status() ) : '',
				'shipment'     => $this->shape_shipment( $item ),
			);
		}

		/**
		 * Execute ast/delete-tracking.
		 *
		 * Never guesses: with several shipments and no tracking_id or
		 * tracking_number, nothing is removed.
		 *
		 * @param mixed $input Ability input.
		 * @return array|WP_Error
		 */
		public function execute_delete_tracking( $input = array() ) {
			if ( ! $this->is_ready() ) {
				return $this->error( 'ast_not_ready' );
			}
			$input = (array) $input;
			$order = $this->resolve_order( $input );
			if ( is_wp_error( $order ) ) {
				return $order;
			}
			$order_id = (int) $order->get_id();

			$ast   = $this->ast();
			$items = $ast->get_tracking_items( $order_id, true );
			if ( empty( $items ) ) {
				return $this->error( 'ast_no_tracking' );
			}

			$wanted_id     = $this->string_input( $input, 'tracking_id' );
			$wanted_number = str_replace( ' ', '', $this->string_input( $input, 'tracking_number' ) );
			$target        = null;

			if ( '' === $wanted_id && '' === $wanted_number ) {
				if ( 1 !== count( $items ) ) {
					return $this->error( 'ast_ambiguous_tracking' );
				}
				$target = $items[0];
			} else {
				foreach ( $items as $item ) {
					$id_match     = '' !== $wanted_id && isset( $item['tracking_id'] ) && (string) $item['tracking_id'] === $wanted_id;
					$number_match = '' !== $wanted_number && isset( $item['tracking_number'] ) && (string) $item['tracking_number'] === $wanted_number;
					if ( $id_match || $number_match ) {
						$target = $item;
						break;
					}
				}
			}

			if ( null === $target ) {
				return $this->error( 'ast_tracking_not_found' );
			}

			if ( ! $ast->delete_tracking_item( $order_id, $target['tracking_id'] ) ) {
				return $this->error( 'ast_delete_failed' );
			}

			return array(
				'deleted'      => true,
				'order_id'     => $order_id,
				'order_number' => (string) $order->get_order_number(),
				'shipment'     => $this->shape_shipment( $target ),
			);
		}
	}
}

/**
 * Accessor for AST Free's abilities.
 *
 * @since 4.1.0
 *
 * @return AST_Free_Abilities
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Follows the plugin's accessor naming.
function ast_free_abilities() {
	return AST_Free_Abilities::get_instance();
}
