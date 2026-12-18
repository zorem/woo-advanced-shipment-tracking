<?php
// This template is require()d from inside a class method (layout-app.php), so
// the variables below are function-scoped, not globals. PHPCS analyses the file
// in isolation and cannot see that, hence the false positives.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Plugin's established ast_ hook prefix.
/**
 * Agents OS tab body.
 *
 * Promotes Agents OS: a hero with the coupon offer and a sample chat, how AST
 * works with the Fulfillment Agent, what an agent does, why to use one, a case
 * study and a closing banner.
 *
 * @package wc_advanced_shipment_tracking
 * @since 4.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter the Agents OS offer shown on the Agents OS tab.
 *
 * @since 4.1.0
 *
 * @param array $offer coupon (string), discount (int, percent), url (string).
 */
$ast_aos_offer_defaults = array(
	'coupon'   => 'AOS20',
	'discount' => 20,
	'url'      => 'https://www.zorem.com/product/agents-os/',
);
$ast_aos_offer = wp_parse_args( (array) apply_filters( 'ast_agents_os_offer', $ast_aos_offer_defaults ), $ast_aos_offer_defaults );

$ast_aos_link = function ( $url, $content ) {
	return add_query_arg(
		array(
			'utm_source'   => 'ast-free',
			'utm_medium'   => 'in-plugin',
			'utm_campaign' => 'agents-os',
			'utm_content'  => $content,
		),
		$url
	);
};

$ast_aos_buy_url   = $ast_aos_link( $ast_aos_offer['url'], 'agents-os-tab' );
$ast_aos_free_url  = $ast_aos_link( 'https://wordpress.org/plugins/zorem-ai-agent-connector/', 'agents-os-tab-free-connector' );
$ast_aos_guide_url = $ast_aos_link( 'https://www.zorem.com/wordpress-ai-agent-plugin/', 'agents-os-tab-guide' );
$ast_aos_docs_url  = $ast_aos_link( 'https://docs.zorem.com/docs/ai-agent-os/', 'agents-os-tab-docs' );

/* translators: %s: coupon code, e.g. AOS20. */
$ast_aos_copy_label = sprintf( __( 'Copy coupon code %s', 'woo-advanced-shipment-tracking' ), $ast_aos_offer['coupon'] );

// Agents OS state: active (either build), installed but inactive, or missing.
if ( ! function_exists( 'get_plugins' ) ) {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
}
$ast_aos_file = '';
foreach ( array_keys( get_plugins() ) as $ast_aos_candidate ) {
	if ( 0 === strpos( $ast_aos_candidate, 'ai-agent-os-pro/' ) || 0 === strpos( $ast_aos_candidate, 'zorem-ai-agent-connector/' ) ) {
		$ast_aos_file = $ast_aos_candidate;
		break;
	}
}
if ( defined( 'AI_AGENT_OS_FILE' ) ) {
	$ast_aos_state  = 'active';
	$ast_aos_is_pro = 'ai-agent-os-pro.php' === basename( (string) AI_AGENT_OS_FILE );
} elseif ( '' !== $ast_aos_file ) {
	$ast_aos_state  = 'installed';
	$ast_aos_is_pro = 0 === strpos( $ast_aos_file, 'ai-agent-os-pro/' );
} else {
	$ast_aos_state  = 'missing';
	$ast_aos_is_pro = false;
}
$ast_aos_settings_url = admin_url( 'admin.php?page=ai-agent-os' );
$ast_aos_activate_url = '' !== $ast_aos_file ? wp_nonce_url( self_admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( $ast_aos_file ) ), 'activate-plugin_' . $ast_aos_file ) : '';

// Each feature: text, whether it is new.
$ast_aos_features = array(
	array( __( 'Unlimited agents, one per AI app or team', 'woo-advanced-shipment-tracking' ), false ),
	array( __( 'Ready-made agent profiles', 'woo-advanced-shipment-tracking' ), true ),
	array( __( 'Activity Log with CSV export', 'woo-advanced-shipment-tracking' ), false ),
	array( __( 'Plugin, publishing and SEO tools', 'woo-advanced-shipment-tracking' ), false ),
	array( __( 'Site-building tools', 'woo-advanced-shipment-tracking' ), true ),
	array( __( 'Priority email support', 'woo-advanced-shipment-tracking' ), false ),
);

// Fixed sample data for the chat illustration, not this store's orders.
$ast_aos_chat_orders = array(
	array( '#4821', __( '2 items', 'woo-advanced-shipment-tracking' ) ),
	array( '#4819', __( '1 item', 'woo-advanced-shipment-tracking' ) ),
	array( '#4817', __( '3 items', 'woo-advanced-shipment-tracking' ) ),
);

$ast_aos_steps = array(
	array(
		'title' => __( 'Install Agents OS', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'Free from WordPress.org. Agents OS PRO adds an agent for each job, approvals and the Activity Log.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		'title' => __( 'Add the Fulfillment Agent', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'In Agents OS PRO, click Add agent and choose the Fulfillment Agent job. Then turn on the Shipment tracking tools you want it to use, and save.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		'title' => __( 'Connect your AI app', 'woo-advanced-shipment-tracking' ),
		'text'  => __( "On the agent's Connect page, add it to Claude, ChatGPT, Grok or Codex. Nothing is connected until you do.", 'woo-advanced-shipment-tracking' ),
	),
	array(
		'title' => __( 'Ask in plain words', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'Ask which orders are missing tracking, or give it a tracking number to add.', 'woo-advanced-shipment-tracking' ),
	),
);

$ast_aos_facts = array(
	array( __( 'Acts as', 'woo-advanced-shipment-tracking' ), __( 'A regular agent', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'Customer details', 'woo-advanced-shipment-tracking' ), __( 'Masked', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'Tools', 'woo-advanced-shipment-tracking' ), __( 'Orders, plus the tracking tools you turn on', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'Skill', 'woo-advanced-shipment-tracking' ), __( 'Shipment tracking', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'Delete and refund tools', 'woo-advanced-shipment-tracking' ), __( 'Locked', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'Connected apps', 'woo-advanced-shipment-tracking' ), __( 'None until you connect one', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'Access ends', 'woo-advanced-shipment-tracking' ), __( 'Never, or on a date you set', 'woo-advanced-shipment-tracking' ) ),
	array( __( 'To stop it', 'woo-advanced-shipment-tracking' ), __( 'Revoke it at any time', 'woo-advanced-shipment-tracking' ) ),
);

$ast_aos_benefits = array(
	array(
		'icon'  => 'message',
		'title' => __( 'Tracking chores in one sentence', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'Ask which orders are missing tracking, then add the carrier and number from the same chat. No hunting through the orders list.', 'woo-advanced-shipment-tracking' ),
		'pro'   => false,
	),
	array(
		'icon'  => 'sliders',
		'title' => __( 'It does only what you allow', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'The Fulfillment Agent works with orders and tracking, nothing more. Refunds are not on its list. Revoke it at any time and its sign-ins end.', 'woo-advanced-shipment-tracking' ),
		'pro'   => false,
	),
	array(
		'icon'  => 'eye-off',
		'title' => __( 'Customer details hidden from the AI', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'Names, emails, phone numbers and addresses reach the agent as [masked]. The tools still work, and the Fulfillment Agent starts with masking on.', 'woo-advanced-shipment-tracking' ),
		'pro'   => false,
	),
	array(
		'icon'  => 'file',
		'title' => __( 'A record of every request', 'woo-advanced-shipment-tracking' ),
		'text'  => __( 'The Activity Log lists every request, change and refusal, and shows whether customer details were shared or hidden. Passwords, keys and personal details are removed before an entry is saved. Export it as CSV.', 'woo-advanced-shipment-tracking' ),
		'pro'   => true,
	),
);

// Each row: what is compared, with your admin login, with an agent.
$ast_aos_compare = array(
	array(
		__( 'What the AI can reach', 'woo-advanced-shipment-tracking' ),
		__( 'Everything your account can: orders, refunds, plugins, users and settings.', 'woo-advanced-shipment-tracking' ),
		__( 'Only the tools on its list. Anything else is refused.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		__( 'If the AI is fooled', 'woo-advanced-shipment-tracking' ),
		__( 'A hidden instruction in an email or web page can act with your full permissions.', 'woo-advanced-shipment-tracking' ),
		__( 'It can only do what you granted. Delete, cancel and refund can be blocked, or held until you approve.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		__( 'Cutting it off', 'woo-advanced-shipment-tracking' ),
		__( 'Means changing the login you also use yourself.', 'woo-advanced-shipment-tracking' ),
		__( 'Revoke the agent. Its sign-ins end and your own login is untouched.', 'woo-advanced-shipment-tracking' ),
	),
	array(
		__( 'Customer details', 'woo-advanced-shipment-tracking' ),
		__( 'Names, emails, phone numbers and addresses are all visible to the AI.', 'woo-advanced-shipment-tracking' ),
		__( 'Masked for the Fulfillment Agent. They arrive as [masked].', 'woo-advanced-shipment-tracking' ),
	),
);

// Each row: tool, its state, whether the agent may use it.
$ast_aos_case = array(
	array( __( 'Read posts', 'woo-advanced-shipment-tracking' ), __( 'Allowed', 'woo-advanced-shipment-tracking' ), true ),
	array( __( 'Save a new post as a draft', 'woo-advanced-shipment-tracking' ), __( 'Allowed', 'woo-advanced-shipment-tracking' ), true ),
	array( __( 'Fill in the SEO title and meta description', 'woo-advanced-shipment-tracking' ), __( 'Allowed', 'woo-advanced-shipment-tracking' ), true ),
	array( __( 'Publish a post', 'woo-advanced-shipment-tracking' ), __( 'Not on its list', 'woo-advanced-shipment-tracking' ), false ),
	array( __( 'Read the activity log', 'woo-advanced-shipment-tracking' ), __( 'Refused', 'woo-advanced-shipment-tracking' ), false ),
);

// Inline Lucide icons (constant markup).
$ast_aos_icon = function ( $name, $size = 18 ) {
	$paths = array(
		'sparkles' => '<path d="M11 4.5l1.8 5a2 2 0 0 0 1.2 1.2l5 1.8-5 1.8a2 2 0 0 0-1.2 1.2l-1.8 5-1.8-5a2 2 0 0 0-1.2-1.2l-5-1.8 5-1.8a2 2 0 0 0 1.2-1.2z"/><path d="M19 3v4"/><path d="M17 5h4"/><path d="M4 18v3"/><path d="M2.5 19.5h3"/>',
		'arrow'    => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
		'download' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/>',
		'check'    => '<path d="M20 6 9 17l-5-5"/>',
		'x'        => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
		'copy'     => '<rect x="9" y="9" width="12" height="12" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/>',
		'wrench'   => '<path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/>',
		'eye-off'  => '<path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.53 13.53 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" y1="2" x2="22" y2="22"/>',
		'toggle'   => '<rect x="2" y="6" width="20" height="12" rx="6"/><circle cx="16" cy="12" r="2"/>',
		'activity' => '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
		'message'  => '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
		'sliders'  => '<path d="M21 4h-7"/><path d="M10 4H3"/><path d="M21 12h-9"/><path d="M8 12H3"/><path d="M21 20h-5"/><path d="M12 20H3"/><path d="M14 2v4"/><path d="M8 10v4"/><path d="M16 18v4"/>',
		'file'     => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5z"/><polyline points="14 2 14 8 20 8"/><path d="M16 13H8"/><path d="M16 17H8"/><path d="M10 9H8"/>',
		'warning'  => '<path d="m21.73 18-8-14a2 2 0 0 0-3.46 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3z"/><path d="M12 9v4"/><path d="M12 17h.01"/>',
		'info'     => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4"/><path d="M12 8h.01"/>',
		'shield'   => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/>',
	);
	$d = isset( $paths[ $name ] ) ? $paths[ $name ] : '';
	return '<svg class="ast-aos-icon" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
};

$ast_aos_print = function ( $html ) {
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Callers pass constant markup or markup escaped where it is built; wp_kses_post would strip required SVG attributes.
	echo $html;
};

// Round status mark: yes (green), no (orange) or warn (amber).
$ast_aos_mark = function ( $type ) use ( $ast_aos_icon ) {
	$icons = array(
		'yes'  => 'check',
		'no'   => 'x',
		'warn' => 'warning',
	);
	return '<span class="ast-aos-mark ast-aos-mark--' . esc_attr( $type ) . '" aria-hidden="true">' . $ast_aos_icon( $icons[ $type ], 11 ) . '</span>';
};

// "[masked]" as Agents OS writes it.
$ast_aos_masked = '<code class="ast-aos-masked">[masked]</code>';

// The coupon code (a button: click copies the code).
$ast_aos_coupon = '<button type="button" class="ast-aos-code" data-ast-aos-copy="' . esc_attr( $ast_aos_offer['coupon'] ) . '" aria-label="' . esc_attr( $ast_aos_copy_label ) . '">'
	. '<span class="ast-aos-code__value">' . esc_html( $ast_aos_offer['coupon'] ) . '</span>' . $ast_aos_icon( 'copy', 12 )
	. '<span class="ast-aos-code__copied">' . esc_html__( 'Copied', 'woo-advanced-shipment-tracking' ) . '</span></button>';

/*
 * The buttons, in the hero and in the closing banner. They follow what is installed:
 * nothing: free version + PRO; free version: open or activate it + PRO; PRO: open or activate it.
 */
$ast_aos_buttons = function () use ( $ast_aos_state, $ast_aos_is_pro, $ast_aos_buy_url, $ast_aos_free_url, $ast_aos_settings_url, $ast_aos_activate_url, $ast_aos_icon, $ast_aos_print ) {
	$own_class = $ast_aos_is_pro ? 'ast-aos-btn ast-aos-btn--primary' : 'ast-aos-btn ast-aos-btn--outline';
	?>
	<div class="ast-aos-btns">
		<?php if ( 'missing' === $ast_aos_state ) : ?>
			<a class="ast-aos-btn ast-aos-btn--outline" href="<?php echo esc_url( $ast_aos_free_url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php $ast_aos_print( $ast_aos_icon( 'download', 15 ) ); ?>
				<?php esc_html_e( 'Download free version', 'woo-advanced-shipment-tracking' ); ?>
			</a>
		<?php elseif ( 'active' === $ast_aos_state ) : ?>
			<a class="<?php echo esc_attr( $own_class ); ?>" href="<?php echo esc_url( $ast_aos_settings_url ); ?>"><?php esc_html_e( 'Open Agents OS', 'woo-advanced-shipment-tracking' ); ?></a>
		<?php elseif ( current_user_can( 'activate_plugins' ) ) : ?>
			<a class="<?php echo esc_attr( $own_class ); ?>" href="<?php echo esc_url( $ast_aos_activate_url ); ?>"><?php esc_html_e( 'Activate Agents OS', 'woo-advanced-shipment-tracking' ); ?></a>
		<?php endif; ?>
		<?php if ( ! $ast_aos_is_pro ) : ?>
			<a class="ast-aos-btn ast-aos-btn--primary" href="<?php echo esc_url( $ast_aos_buy_url ); ?>" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Get Agents OS PRO', 'woo-advanced-shipment-tracking' ); ?>
				<?php $ast_aos_print( $ast_aos_icon( 'arrow', 15 ) ); ?>
			</a>
		<?php endif; ?>
	</div>
	<?php
};
?>
<div class="ast-aos-page">

	<section class="ast-aos-hero<?php echo $ast_aos_is_pro ? ' ast-aos-hero--pro' : ''; ?>">
		<div class="ast-aos-hero__main">
			<div class="ast-aos-hero__head">
				<span class="ast-aos-hero__icon"><?php $ast_aos_print( $ast_aos_icon( 'sparkles', 26 ) ); ?></span>
				<div>
					<span class="ast-aos-badge"><?php esc_html_e( 'Agents OS PRO', 'woo-advanced-shipment-tracking' ); ?></span>
					<h2 class="ast-aos-hero__title"><?php esc_html_e( 'Let AI agents run your store, safely', 'woo-advanced-shipment-tracking' ); ?></h2>
					<p class="ast-aos-hero__text"><?php esc_html_e( "Connect Claude, ChatGPT or Codex to WordPress and decide exactly what each agent can read and change. Every request, change and refusal is logged, and you can hide customer details from agents that don't need them.", 'woo-advanced-shipment-tracking' ); ?></p>
				</div>
			</div>

			<ul class="ast-aos-features">
				<?php foreach ( $ast_aos_features as $ast_aos_feature ) : ?>
					<li>
						<?php $ast_aos_print( $ast_aos_mark( 'yes' ) ); ?>
						<?php echo esc_html( $ast_aos_feature[0] ); ?>
						<?php if ( $ast_aos_feature[1] ) : ?>
							<span class="ast-aos-new"><?php esc_html_e( 'New', 'woo-advanced-shipment-tracking' ); ?></span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<div class="ast-aos-offer">
				<?php if ( 'active' === $ast_aos_state ) : ?>
					<p class="ast-aos-offer__state"><?php $ast_aos_print( $ast_aos_mark( 'yes' ) ); ?> <?php esc_html_e( 'Agents OS is active', 'woo-advanced-shipment-tracking' ); ?></p>
				<?php elseif ( 'installed' === $ast_aos_state ) : ?>
					<p class="ast-aos-offer__state"><?php $ast_aos_print( $ast_aos_mark( 'warn' ) ); ?> <?php esc_html_e( 'Agents OS is installed but not active', 'woo-advanced-shipment-tracking' ); ?></p>
					<?php if ( ! current_user_can( 'activate_plugins' ) ) : ?>
						<p class="ast-aos-offer__note"><?php esc_html_e( 'Ask a site administrator to activate it.', 'woo-advanced-shipment-tracking' ); ?></p>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( ! $ast_aos_is_pro ) : ?>
					<span class="ast-aos-offer__label"><?php esc_html_e( 'Special offer', 'woo-advanced-shipment-tracking' ); ?></span>
					<p class="ast-aos-offer__deal">
						<?php
						$ast_aos_print(
							sprintf(
								/* translators: 1: discount percentage, e.g. 20, 2: coupon code. */
								esc_html__( 'Get %1$d%% off — use code %2$s at checkout.', 'woo-advanced-shipment-tracking' ),
								(int) $ast_aos_offer['discount'],
								$ast_aos_coupon
							)
						);
						?>
					</p>
					<p class="ast-aos-offer__note"><?php esc_html_e( 'Your agent, token and permissions carry over when you upgrade.', 'woo-advanced-shipment-tracking' ); ?></p>
				<?php endif; ?>

				<?php $ast_aos_buttons(); ?>

				<?php if ( ! $ast_aos_is_pro ) : ?>
					<p class="ast-aos-offer__versions">
						<strong><?php esc_html_e( 'Free version:', 'woo-advanced-shipment-tracking' ); ?></strong>
						<?php esc_html_e( 'one agent, a masking switch, and destructive actions locked until you allow them.', 'woo-advanced-shipment-tracking' ); ?>
						<strong><?php esc_html_e( 'PRO adds', 'woo-advanced-shipment-tracking' ); ?></strong>
						<?php esc_html_e( 'an agent for each job, approvals, change limits and the Activity Log.', 'woo-advanced-shipment-tracking' ); ?>
					</p>
				<?php endif; ?>
			</div>
		</div>

		<div class="ast-aos-chat" role="img" aria-label="<?php echo $ast_aos_is_pro ? esc_attr__( 'Example: an AI agent finds orders missing tracking.', 'woo-advanced-shipment-tracking' ) : esc_attr__( 'Example: an AI agent finds orders missing tracking and adds tracking to one of them.', 'woo-advanced-shipment-tracking' ); ?>">
			<div class="ast-aos-panel__head">
				<span class="ast-aos-dot"></span>
				<?php esc_html_e( 'Fulfillment Agent', 'woo-advanced-shipment-tracking' ); ?>
				<span class="ast-aos-panel__tag"><?php esc_html_e( 'Example · demo data', 'woo-advanced-shipment-tracking' ); ?></span>
			</div>
			<div class="ast-aos-chat__msgs">
				<div class="ast-aos-chat__user"><?php esc_html_e( 'Which orders are still missing tracking?', 'woo-advanced-shipment-tracking' ); ?></div>
				<span class="ast-aos-chat__tool"><?php $ast_aos_print( $ast_aos_icon( 'wrench', 12 ) ); ?> ast-list-orders-missing-tracking</span>
				<div class="ast-aos-chat__ai">
					<?php esc_html_e( '3 orders are waiting:', 'woo-advanced-shipment-tracking' ); ?>
					<ul class="ast-aos-chat__orders">
						<?php foreach ( $ast_aos_chat_orders as $ast_aos_chat_order ) : ?>
							<li>
								<span><?php echo esc_html( $ast_aos_chat_order[0] ); ?> &middot; <?php $ast_aos_print( $ast_aos_masked ); ?></span>
								<span><?php echo esc_html( $ast_aos_chat_order[1] ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>
				<?php if ( ! $ast_aos_is_pro ) : // With PRO there is no offer beside the chat, so it stays shorter. ?>
					<div class="ast-aos-chat__user"><?php esc_html_e( 'Add UPS 1Z999AA10123456784 to #4821', 'woo-advanced-shipment-tracking' ); ?></div>
					<span class="ast-aos-chat__tool"><?php $ast_aos_print( $ast_aos_icon( 'wrench', 12 ) ); ?> ast-add-tracking</span>
					<div class="ast-aos-chat__ai ast-aos-chat__ai--done"><?php $ast_aos_print( $ast_aos_icon( 'check', 14 ) ); ?> <?php esc_html_e( 'Tracking added to #4821.', 'woo-advanced-shipment-tracking' ); ?></div>
				<?php endif; ?>
			</div>
			<div class="ast-aos-panel__foot"><?php esc_html_e( 'Customer details reach the agent as [masked]. The tools still work.', 'woo-advanced-shipment-tracking' ); ?></div>
		</div>
	</section>

	<section class="ast-aos-section">
		<span class="ast-aos-kicker"><?php esc_html_e( 'How it works', 'woo-advanced-shipment-tracking' ); ?></span>
		<h3 class="ast-aos-title"><?php esc_html_e( 'How Advanced Shipment Tracking works with the Fulfillment Agent', 'woo-advanced-shipment-tracking' ); ?></h3>
		<p class="ast-aos-lead"><?php esc_html_e( 'Agents OS PRO has a ready-made Fulfillment Agent. Turn on the AST tools for it, and it can find orders missing tracking and add tracking numbers. It starts with customer details masked and delete tools locked.', 'woo-advanced-shipment-tracking' ); ?></p>

		<ol class="ast-aos-grid ast-aos-grid--4 ast-aos-steps">
			<?php foreach ( $ast_aos_steps as $ast_aos_index => $ast_aos_step ) : ?>
				<li class="ast-aos-card">
					<span class="ast-aos-steps__num" aria-hidden="true"><?php echo (int) $ast_aos_index + 1; ?></span>
					<h4 class="ast-aos-card__title"><?php echo esc_html( $ast_aos_step['title'] ); ?></h4>
					<p class="ast-aos-card__text"><?php echo esc_html( $ast_aos_step['text'] ); ?></p>
				</li>
			<?php endforeach; ?>
		</ol>

		<div class="ast-aos-agent">
			<div class="ast-aos-card ast-aos-can">
				<h4 class="ast-aos-can__title"><?php esc_html_e( 'What the Fulfillment Agent can do', 'woo-advanced-shipment-tracking' ); ?></h4>
				<ul class="ast-aos-list">
					<li>
						<?php $ast_aos_print( $ast_aos_mark( 'yes' ) ); ?>
						<div>
							<strong><?php esc_html_e( 'See orders that are missing tracking', 'woo-advanced-shipment-tracking' ); ?></strong>
							<span class="ast-aos-tag"><?php esc_html_e( 'View', 'woo-advanced-shipment-tracking' ); ?></span>
							<code class="ast-aos-tool">ast-list-orders-missing-tracking</code>
						</div>
					</li>
					<li>
						<?php $ast_aos_print( $ast_aos_mark( 'yes' ) ); ?>
						<div>
							<strong><?php esc_html_e( 'Add a tracking number to an order', 'woo-advanced-shipment-tracking' ); ?></strong>
							<span class="ast-aos-tag ast-aos-tag--change"><?php esc_html_e( 'Change', 'woo-advanced-shipment-tracking' ); ?></span>
							<code class="ast-aos-tool">ast-add-tracking</code>
						</div>
					</li>
				</ul>
				<h4 class="ast-aos-can__title ast-aos-can__title--not"><?php esc_html_e( 'What it will not do', 'woo-advanced-shipment-tracking' ); ?></h4>
				<ul class="ast-aos-list">
					<li><?php $ast_aos_print( $ast_aos_mark( 'no' ) ); ?><div><?php esc_html_e( 'Issue refunds or delete anything. Refund and delete tools stay locked.', 'woo-advanced-shipment-tracking' ); ?></div></li>
					<li>
						<?php $ast_aos_print( $ast_aos_mark( 'no' ) ); ?>
						<div>
							<?php
							$ast_aos_print(
								sprintf(
									/* translators: %s: the word [masked]. */
									esc_html__( 'See customer names, emails, phone numbers or addresses. They reach the agent as %s.', 'woo-advanced-shipment-tracking' ),
									$ast_aos_masked
								)
							);
							?>
						</div>
					</li>
					<li><?php $ast_aos_print( $ast_aos_mark( 'no' ) ); ?><div><?php esc_html_e( 'Do anything you have not given it permission for.', 'woo-advanced-shipment-tracking' ); ?></div></li>
				</ul>
			</div>

			<div class="ast-aos-facts">
				<div class="ast-aos-panel__head">
					<span class="ast-aos-dot"></span>
					<?php esc_html_e( 'The Fulfillment Agent', 'woo-advanced-shipment-tracking' ); ?>
					<span class="ast-aos-panel__tag ast-aos-panel__tag--blue"><?php esc_html_e( 'Works with AST', 'woo-advanced-shipment-tracking' ); ?></span>
				</div>
				<dl class="ast-aos-facts__list">
					<?php foreach ( $ast_aos_facts as $ast_aos_fact ) : ?>
						<div>
							<dt><?php echo esc_html( $ast_aos_fact[0] ); ?></dt>
							<dd><?php echo esc_html( $ast_aos_fact[1] ); ?></dd>
						</div>
					<?php endforeach; ?>
				</dl>
				<div class="ast-aos-panel__foot"><?php esc_html_e( 'These are its starting settings. You can change its tools on its Permissions page.', 'woo-advanced-shipment-tracking' ); ?></div>
			</div>
		</div>

		<div class="ast-aos-grid ast-aos-grid--3">
			<div class="ast-aos-card ast-aos-note">
				<span class="ast-aos-iconbox"><?php $ast_aos_print( $ast_aos_icon( 'eye-off' ) ); ?></span>
				<div>
					<h4 class="ast-aos-note__title"><?php esc_html_e( 'Customer details stay masked', 'woo-advanced-shipment-tracking' ); ?></h4>
					<p class="ast-aos-note__text">
						<?php
						$ast_aos_print(
							sprintf(
								/* translators: %s: the word [masked]. */
								esc_html__( 'Names, emails, phone numbers and addresses reach the agent as %s, and the tools still work. You can show or block them per agent.', 'woo-advanced-shipment-tracking' ),
								$ast_aos_masked
							)
						);
						?>
					</p>
				</div>
			</div>
			<div class="ast-aos-card ast-aos-note">
				<span class="ast-aos-iconbox"><?php $ast_aos_print( $ast_aos_icon( 'toggle' ) ); ?></span>
				<div>
					<h4 class="ast-aos-note__title"><?php esc_html_e( 'You set the permissions', 'woo-advanced-shipment-tracking' ); ?></h4>
					<p class="ast-aos-note__text"><?php esc_html_e( "Switch any tool off, or lower it to view-only, on the agent's Permissions page. Delete and refund tools stay locked until you allow them.", 'woo-advanced-shipment-tracking' ); ?></p>
				</div>
			</div>
			<div class="ast-aos-card ast-aos-note">
				<span class="ast-aos-iconbox"><?php $ast_aos_print( $ast_aos_icon( 'activity' ) ); ?></span>
				<div>
					<h4 class="ast-aos-note__title"><?php esc_html_e( 'Every request is logged', 'woo-advanced-shipment-tracking' ); ?></h4>
					<p class="ast-aos-note__text"><?php esc_html_e( 'Agents OS PRO records each request, change and refusal in plain words, with CSV export.', 'woo-advanced-shipment-tracking' ); ?></p>
				</div>
			</div>
		</div>
	</section>

	<section class="ast-aos-section">
		<span class="ast-aos-kicker"><?php esc_html_e( 'What you get', 'woo-advanced-shipment-tracking' ); ?></span>
		<h3 class="ast-aos-title"><?php esc_html_e( 'What an agent does for your store', 'woo-advanced-shipment-tracking' ); ?></h3>
		<div class="ast-aos-grid ast-aos-grid--4">
			<?php foreach ( $ast_aos_benefits as $ast_aos_benefit ) : ?>
				<div class="ast-aos-card">
					<div class="ast-aos-card__top">
						<span class="ast-aos-iconbox"><?php $ast_aos_print( $ast_aos_icon( $ast_aos_benefit['icon'] ) ); ?></span>
						<?php if ( $ast_aos_benefit['pro'] ) : ?>
							<span class="ast-aos-pro"><?php esc_html_e( 'PRO', 'woo-advanced-shipment-tracking' ); ?></span>
						<?php endif; ?>
					</div>
					<h4 class="ast-aos-card__title"><?php echo esc_html( $ast_aos_benefit['title'] ); ?></h4>
					<p class="ast-aos-card__text"><?php echo esc_html( $ast_aos_benefit['text'] ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>
	</section>

	<section class="ast-aos-section ast-aos-why">
		<div>
			<span class="ast-aos-kicker"><?php esc_html_e( 'Why use an agent', 'woo-advanced-shipment-tracking' ); ?></span>
			<h3 class="ast-aos-title"><?php esc_html_e( 'Why not just give the AI your admin login?', 'woo-advanced-shipment-tracking' ); ?></h3>
			<p class="ast-aos-lead"><?php esc_html_e( 'An AI app signed in as you can do everything you can do. An agent is a separate, limited identity: you write the list of what it may read and change, and everything else is refused.', 'woo-advanced-shipment-tracking' ); ?></p>
			<div class="ast-aos-info">
				<?php $ast_aos_print( $ast_aos_icon( 'info', 15 ) ); ?>
				<p><?php esc_html_e( 'An agent narrows what an AI app can do on your site. It does not make the AI right, so check anything important before you rely on it.', 'woo-advanced-shipment-tracking' ); ?></p>
			</div>
		</div>
		<div class="ast-aos-compare">
			<table>
				<thead>
					<tr>
						<td></td>
						<th scope="col"><?php esc_html_e( 'Your admin login', 'woo-advanced-shipment-tracking' ); ?></th>
						<th scope="col" class="is-agent"><?php esc_html_e( 'An agent', 'woo-advanced-shipment-tracking' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $ast_aos_compare as $ast_aos_row ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( $ast_aos_row[0] ); ?></th>
							<td><div><?php $ast_aos_print( $ast_aos_mark( 'warn' ) ); ?><span><?php echo esc_html( $ast_aos_row[1] ); ?></span></div></td>
							<td class="is-agent"><div><?php $ast_aos_print( $ast_aos_mark( 'yes' ) ); ?><span><?php echo esc_html( $ast_aos_row[2] ); ?></span></div></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</section>

	<section class="ast-aos-section ast-aos-card ast-aos-case">
		<div>
			<span class="ast-aos-kicker"><?php esc_html_e( 'Case study · zorem.com', 'woo-advanced-shipment-tracking' ); ?></span>
			<h3 class="ast-aos-title"><?php esc_html_e( 'An agent that can draft posts but not publish them', 'woo-advanced-shipment-tracking' ); ?></h3>
			<p class="ast-aos-lead"><?php esc_html_e( 'We run Agents OS PRO on our own website. Claude works through one agent that can read posts, save a new post as a draft and fill in the SEO title and meta description.', 'woo-advanced-shipment-tracking' ); ?></p>
			<p class="ast-aos-lead"><?php esc_html_e( 'It cannot publish, because that tool is not on its list. A person reads the draft, edits it and publishes it.', 'woo-advanced-shipment-tracking' ); ?></p>
			<div class="ast-aos-refusal">
				<span class="ast-aos-iconbox"><?php $ast_aos_print( $ast_aos_icon( 'shield', 16 ) ); ?></span>
				<p><strong><?php esc_html_e( 'What a refusal looks like.', 'woo-advanced-shipment-tracking' ); ?></strong> <?php esc_html_e( "The agent was asked to read the site's activity log. The site refused, and Claude stopped instead of finding another route. In PRO, a refusal like this shows as Blocked in the Activity Log.", 'woo-advanced-shipment-tracking' ); ?></p>
			</div>
			<a class="ast-aos-more" href="<?php echo esc_url( $ast_aos_guide_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the full guide', 'woo-advanced-shipment-tracking' ); ?> <?php $ast_aos_print( $ast_aos_icon( 'arrow', 14 ) ); ?></a>
		</div>
		<div class="ast-aos-case__list">
			<h4><?php esc_html_e( "The agent's list", 'woo-advanced-shipment-tracking' ); ?></h4>
			<ul>
				<?php foreach ( $ast_aos_case as $ast_aos_row ) : ?>
					<li class="<?php echo esc_attr( $ast_aos_row[2] ? 'is-allowed' : 'is-refused' ); ?>">
						<?php $ast_aos_print( $ast_aos_mark( $ast_aos_row[2] ? 'yes' : 'no' ) ); ?>
						<span><?php echo esc_html( $ast_aos_row[0] ); ?></span>
						<em><?php echo esc_html( $ast_aos_row[1] ); ?></em>
					</li>
				<?php endforeach; ?>
			</ul>
			<p><?php esc_html_e( 'The Fulfillment Agent follows the same pattern: it can update tracking and cannot refund.', 'woo-advanced-shipment-tracking' ); ?></p>
		</div>
	</section>

	<section class="ast-aos-section ast-aos-cta">
		<div>
			<h3 class="ast-aos-cta__title">
				<?php
				if ( $ast_aos_is_pro ) {
					esc_html_e( 'Put your Fulfillment Agent to work', 'woo-advanced-shipment-tracking' );
				} else {
					esc_html_e( 'Try the free version, or go straight to PRO', 'woo-advanced-shipment-tracking' );
				}
				?>
			</h3>
			<?php if ( ! $ast_aos_is_pro ) : ?>
				<p><?php esc_html_e( 'Free: one agent, a masking switch, and destructive actions locked until you allow them.', 'woo-advanced-shipment-tracking' ); ?></p>
				<p><?php esc_html_e( 'PRO: unlimited agents, ready-made agent profiles, approvals, change limits, alerts and the Activity Log.', 'woo-advanced-shipment-tracking' ); ?></p>
			<?php endif; ?>
			<div class="ast-aos-cta__links">
				<a href="<?php echo esc_url( $ast_aos_guide_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the guide', 'woo-advanced-shipment-tracking' ); ?></a>
				<a href="<?php echo esc_url( $ast_aos_docs_url ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Documentation', 'woo-advanced-shipment-tracking' ); ?></a>
			</div>
		</div>
		<div>
			<?php $ast_aos_buttons(); ?>
			<?php if ( ! $ast_aos_is_pro ) : ?>
				<p class="ast-aos-cta__deal">
					<?php
					$ast_aos_print(
						sprintf(
							/* translators: 1: discount percentage, e.g. 20, 2: coupon code. */
							esc_html__( '%1$d%% off PRO with code %2$s', 'woo-advanced-shipment-tracking' ),
							(int) $ast_aos_offer['discount'],
							$ast_aos_coupon
						)
					);
					?>
				</p>
			<?php endif; ?>
		</div>
	</section>

</div>

<script>
// Copy the coupon code when it is clicked. No user-facing strings here:
// the "Copied" label is rendered (translated) in the markup and shown via CSS.
( function () {
	document.querySelectorAll( '.ast-aos-code[data-ast-aos-copy]' ).forEach( function ( button ) {
		button.addEventListener( 'click', function () {
			var code = button.getAttribute( 'data-ast-aos-copy' );
			var done = function () {
				button.classList.add( 'is-copied' );
				setTimeout( function () {
					button.classList.remove( 'is-copied' );
				}, 1800 );
			};
			var fallback = function () {
				var field = document.createElement( 'textarea' );
				field.value = code;
				field.setAttribute( 'readonly', '' );
				field.style.position = 'absolute';
				field.style.left = '-9999px';
				document.body.appendChild( field );
				field.select();
				try {
					if ( document.execCommand( 'copy' ) ) {
						done();
					}
				} catch ( err ) {}
				document.body.removeChild( field );
			};
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( code ).then( done, fallback );
			} else {
				fallback();
			}
		} );
	} );
} )();
</script>
