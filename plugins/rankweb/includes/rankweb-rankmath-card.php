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
		'icon'     => plugins_url( 'assets/icons/rank-math.svg', RANKWEB_DIR . 'rankweb.php' ),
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
 * The same card as plain HTML, for the Settings screen without the Kits shell. Escaped here.
 */
function rankweb_rm_card_html(): string {
	$r = rankweb_rm_row();
	wp_register_style( 'rankweb-rm-card', false, array(), RANKWEB_VERSION );
	wp_enqueue_style( 'rankweb-rm-card' );
	wp_add_inline_style( 'rankweb-rm-card', '.rw-conn-list{list-style:none;margin:0 0 16px;padding:0;border:1px solid #e2e4e7;border-radius:8px;background:#fff;max-width:760px}.rw-conn{display:grid;grid-template-columns:36px minmax(0,1fr) auto auto;gap:8px 14px;align-items:center;padding:14px 16px;margin:0}.rw-conn__icon{width:36px;height:36px;display:block;border-radius:8px}.rw-conn__main{display:flex;flex-direction:column;gap:2px;min-width:0}.rw-conn__meta{color:#5f6368;font-size:12px;line-height:1.4}.rw-status{display:inline-block;padding:2px 10px;border-radius:999px;background:#f0f0f1;color:#3c434a;font-size:12px;font-weight:600;white-space:nowrap}.rw-status--ok{background:#111;color:#fff}.rw-status--warn{box-shadow:inset 0 0 0 1px #8c8f94;color:#111}@media(max-width:460px){.rw-conn{grid-template-columns:36px minmax(0,1fr)}.rw-conn .rw-status,.rw-conn>form,.rw-conn>a{grid-column:2;justify-self:start}}' );

	$out  = '<h2>' . esc_html__( 'Connected services', 'rankweb' ) . '</h2><ul class="rw-conn-list"><li class="rw-conn">';
	$out .= '<img class="rw-conn__icon" src="' . esc_url( $r['icon'] ) . '" alt="" width="36" height="36">';
	$out .= '<span class="rw-conn__main"><strong>' . esc_html( $r['provider'] ) . '</strong>';
	if ( '' !== $r['note'] ) {
		$out .= '<span class="rw-conn__meta">' . esc_html( $r['note'] ) . '</span>';
	}
	$out .= '</span><span class="rw-status' . ( '' !== $r['tone'] ? ' rw-status--' . esc_attr( $r['tone'] ) : '' ) . '">' . esc_html( $r['status'] ) . '</span>';
	$b = $r['button'];
	if ( $b && ! empty( $b['href'] ) ) {
		$out .= '<a class="button" href="' . esc_url( $b['href'] ) . '">' . esc_html( $b['label'] ) . '</a>';
	} elseif ( $b ) {
		$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'rankweb_rm', '_wpnonce', true, false ) . '<input type="hidden" name="action" value="rankweb_rm"><input type="hidden" name="do" value="' . esc_attr( $b['kind'] ) . '"><button type="submit" class="button' . ( 'connect' === $b['kind'] ? ' button-primary' : '' ) . '">' . esc_html( $b['label'] ) . '</button></form>';
	}
	return $out . '</li></ul>';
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
