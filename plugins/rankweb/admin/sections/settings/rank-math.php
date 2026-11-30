<?php
/**
 * The Rank Math connection card (Settings → Connected services): one row with the Rank Math icon, its status and a
 * Connect / Disconnect button. A prefixed copy of the row logic InsightWeb uses (plugins are standalone: no shared runtime).
 *
 * "Connected" means RankWeb reads Rank Math: its schema bridge is loaded and its scores and settings are used. Disconnect
 * turns that reading off and changes nothing stored; RankWeb still works on its own, as it does when Rank Math is missing.
 * It does not take over the head output: turn Rank Math's own output off in Rank Math if RankWeb should print it.
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const RANKWEB_RM_OPTION = 'rankweb_conn_rankmath'; // '1' | '0'; none stored: connected while Rank Math is active (nothing turns off on update).

/**
 * The state of the card, from facts. Pure.
 *
 * @param string $plugin  'active' | 'inactive' | 'missing'.
 * @param bool   $enabled Reading is on.
 * @param bool   $can_install  The user may install plugins.
 * @param bool   $can_activate The user may activate plugins.
 * @return array{state: string, label: string, tone: string, button: array|null, note: string}
 */
function rankweb_rm_resolve( string $plugin, bool $enabled, bool $can_install = true, bool $can_activate = true ): array {
	if ( 'missing' === $plugin ) {
		return array(
			'state'  => 'needs_provider',
			'label'  => __( 'Needs Rank Math', 'rankweb' ),
			'tone'   => 'warn',
			'button' => $can_install ? array(
				'kind'  => 'install',
				'label' => __( 'Install Rank Math', 'rankweb' ),
			) : null,
			'note'   => __( 'RankWeb works without it.', 'rankweb' ),
		);
	}
	if ( 'inactive' === $plugin ) {
		return array(
			'state'  => 'needs_provider',
			'label'  => __( 'Needs Rank Math', 'rankweb' ),
			'tone'   => 'warn',
			'button' => $can_activate ? array(
				'kind'  => 'activate',
				'label' => __( 'Activate Rank Math', 'rankweb' ),
			) : null,
			'note'   => __( 'RankWeb works without it.', 'rankweb' ),
		);
	}
	if ( ! $enabled ) {
		return array(
			'state'  => 'not_connected',
			'label'  => __( 'Not connected', 'rankweb' ),
			'tone'   => '',
			'button' => array(
				'kind'  => 'connect',
				'label' => __( 'Connect', 'rankweb' ),
			),
			'note'   => __( 'RankWeb does not read Rank Math. Nothing stored is changed.', 'rankweb' ),
		);
	}
	return array(
		'state'  => 'connected',
		'label'  => __( 'Connected', 'rankweb' ),
		'tone'   => 'ok',
		'button' => array(
			'kind'  => 'disconnect',
			'label' => __( 'Disconnect', 'rankweb' ),
		),
		'note'   => '',
	);
}

/** Rank Math's plugin state: active, installed but off, or missing. */
function rankweb_rm_plugin_state(): string {
	$pre = apply_filters( 'rankweb_rankmath_plugin_state', null );
	if ( is_string( $pre ) ) {
		return $pre;
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'active';
	}
	if ( ! function_exists( 'get_plugins' ) && file_exists( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	return isset( get_plugins()['seo-by-rank-math/rank-math.php'] ) ? 'inactive' : 'missing';
}

/** Whether reading Rank Math is on (the stored flag; on when none is stored). */
function rankweb_rm_enabled(): bool {
	return '0' !== (string) get_option( RANKWEB_RM_OPTION, '1' );
}

/** Whether RankWeb reads Rank Math now: it is active and not disconnected. */
function rankweb_rm_reading(): bool {
	return defined( 'RANK_MATH_VERSION' ) && rankweb_rm_enabled();
}

/** The card's row for the screen. */
function rankweb_rm_row(): array {
	$plugin = rankweb_rm_plugin_state();
	$can_i  = current_user_can( 'install_plugins' ) && ( ! function_exists( 'wp_is_file_mod_allowed' ) || wp_is_file_mod_allowed( 'install_plugins' ) );
	$s      = rankweb_rm_resolve( $plugin, rankweb_rm_enabled(), $can_i, current_user_can( 'activate_plugins' ) );
	if ( $s['button'] && 'install' === $s['button']['kind'] ) {
		$s['button']['href'] = add_query_arg(
			array(
				's'    => 'rank math seo',
				'tab'  => 'search',
				'type' => 'term',
			),
			admin_url( 'plugin-install.php' )
		);
	}
	if ( $s['button'] && 'activate' === $s['button']['kind'] ) {
		$s['button']['href'] = wp_nonce_url( admin_url( 'plugins.php?action=activate&plugin=' . rawurlencode( 'seo-by-rank-math/rank-math.php' ) ), 'activate-plugin_seo-by-rank-math/rank-math.php' );
	}
	return array(
		'icon'     => plugins_url( 'assets/admin/icons/rank-math.svg', RANKWEB_DIR . 'rankweb.php' ),
		'provider' => __( 'Rank Math SEO', 'rankweb' ),
		'state'    => $s['state'],
		'status'   => $s['label'],
		'tone'     => $s['tone'],
		'note'     => $s['note'],
		'button'   => $s['button'],
	);
}

/**
 * Connect or Disconnect. The route's permission callback has checked the nonce and manage_options.
 *
 * @param WP_REST_Request $request Request with action: connect | disconnect.
 */
function rankweb_rm_rest( WP_REST_Request $request ) {
	$action = (string) $request['action'];
	if ( ! in_array( $action, array( 'connect', 'disconnect' ), true ) ) {
		return new WP_Error( 'rankweb_bad_action', __( 'Unknown action.', 'rankweb' ), array( 'status' => 400 ) );
	}
	update_option( RANKWEB_RM_OPTION, 'connect' === $action ? '1' : '0', false );
	return rest_ensure_response( array( 'row' => rankweb_rm_row() ) );
}

add_action(
	'rest_api_init',
	function () {
		if ( ! function_exists( 'rankweb_rest_can' ) || ! defined( 'RANKWEB_REST' ) ) {
			return;
		}
		register_rest_route(
			RANKWEB_REST,
			'/services/rank-math/(?P<action>[a-z]+)',
			array(
				'methods'             => 'POST',
				'permission_callback' => rankweb_rest_can( 'manage_options' ),
				'callback'            => 'rankweb_rm_rest',
			)
		);
	}
);

/**
 * The same card as plain HTML, for the Settings screen: one row with the service's mark, its state and its button. Escaped here.
 */
function rankweb_section_settings_rank_math(): string {
	$r = rankweb_rm_row();
	$b = $r['button'];
	$a = '';
	if ( $b && ! empty( $b['href'] ) ) {
		$a = rankweb_btn( (string) $b['label'], 'arrow-right', array( 'href' => (string) $b['href'], 'size' => 'sm' ) );
	} elseif ( $b ) {
		$a = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'rankweb_rm', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="rankweb_rm"><input type="hidden" name="do" value="' . esc_attr( $b['kind'] ) . '">' . rankweb_btn( (string) $b['label'], 'connect' === $b['kind'] ? 'plug' : 'unplug', array( 'type' => 'submit', 'size' => 'sm', 'variant' => 'connect' === $b['kind'] ? 'primary' : '' ) ) . '</form>';
	}
	$a   .= rankweb_logo_controls( 'rank-math', (string) $r['provider'] );
	$mark = rankweb_brand_chip( 'rank-math', (string) $r['provider'] );
	return '<h2>' . rankweb_icon( 'plug' ) . ' ' . esc_html__( 'Connected services', 'rankweb' ) . '</h2>' . rankweb_rows( array( rankweb_row( $mark, (string) $r['provider'], (string) $r['note'], rankweb_tone_pill( (string) $r['tone'], (string) $r['status'] ), $a ) ) );
}

add_action(
	'admin_post_rankweb_rm',
	function () {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'rankweb_rm' ) || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'rankweb' ), '', array( 'response' => 403 ) );
		}
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( in_array( $do, array( 'connect', 'disconnect' ), true ) ) {
			update_option( RANKWEB_RM_OPTION, 'connect' === $do ? '1' : '0', false );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=rankweb-settings' ) );
		exit;
	}
);
