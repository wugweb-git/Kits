<?php
/**
 * Search Insights' seven numbers and its API rule, as they were in RankWeb (moved 11 Nov 2026, docs/plugins/insightweb-plan.md).
 *
 * Only values that differ from the default are stored. Where: while RankWeb is active, in its option rankweb_seo_settings,
 * key 'search-insights', as before (RankWeb's export carries it); without RankWeb, in InsightWeb's own option
 * insightweb_numbers (InsightWeb writes to another plugin's option only while that plugin is active). The constants are defined
 * here from the stored numbers, with the same defaults. The Settings screen writes only through
 * insightweb_si_settings_save().
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The settings numbers: constant => [label, help, default]. As RankWeb's module list had them, plus the quick-win positions (1.6.0). */
function insightweb_si_setting_fields(): array {
	return array(
		'INSIGHTWEB_SI_HIGH_TRENDS'       => array(
			'label'   => 'High demand: Trends at least',
			'help'    => '',
			'default' => 20,
		),
		'INSIGHTWEB_SI_HIGH_IMPR'         => array(
			'label'   => 'High demand: impressions in 28 days at least',
			'help'    => '',
			'default' => 50,
		),
		'INSIGHTWEB_SI_QUICK_MIN'         => array(
			'label'   => 'Quick win: impressions at least',
			'help'    => 'Fewer impressions than this: the position is marked "too few impressions".',
			'default' => 10,
		),
		'INSIGHTWEB_SI_QUICK_FROM'        => array(
			'label'   => 'Quick win: position from',
			'help'    => 'Striking distance starts here (default 4).',
			'default' => 4,
		),
		'INSIGHTWEB_SI_QUICK_TO'          => array(
			'label'   => 'Quick win: position up to',
			'help'    => 'And ends here (default 20).',
			'default' => 20,
		),
		'INSIGHTWEB_SI_MOVERS'            => array(
			'label'   => 'Listing names shown one by one',
			'help'    => 'The rest are one "entity" row.',
			'default' => 20,
		),
		'INSIGHTWEB_SI_PSI_FLAG'          => array(
			'label'   => 'PageSpeed mobile score that flags a page (under)',
			'help'    => '',
			'default' => 50,
		),
		'INSIGHTWEB_SI_RM_LOW'            => array(
			'label'   => 'Rank Math SEO score that is "low" (under)',
			'help'    => '',
			'default' => 50,
		),
		'INSIGHTWEB_SI_KEEP_DAYS'         => array(
			'label'   => 'Daily figures kept (days)',
			'help'    => 'Older days become monthly totals.',
			'default' => 90,
		),
	);
}

const INSIGHTWEB_NUMBERS_OPTION = 'insightweb_numbers'; // the numbers when RankWeb is not active.

/** Whether the numbers live in RankWeb's option: only while RankWeb is active. */
function insightweb_si_numbers_in_rankweb(): bool {
	return (bool) apply_filters( 'insightweb_numbers_in_rankweb_option', defined( 'RANKWEB_VERSION' ) );
}

/** The saved numbers (only those that differ from the default; the key may also hold RankWeb's old switch, 'on'). */
function insightweb_si_settings_saved(): array {
	if ( ! insightweb_si_numbers_in_rankweb() ) {
		return (array) get_option( INSIGHTWEB_NUMBERS_OPTION, array() );
	}
	$all = (array) get_option( 'rankweb_seo_settings', array() );
	return (array) ( $all['search-insights'] ?? array() );
}

// The constants, from the saved numbers or the defaults (in a function, so no loop variable is left in the global scope).
function insightweb_si_define_constants(): void {
	$saved = insightweb_si_settings_saved();
	foreach ( insightweb_si_setting_fields() as $name => $field ) {
		if ( ! defined( $name ) ) {
			define( $name, array_key_exists( $name, $saved ) ? $saved[ $name ] : $field['default'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.VariableConstantNameFound -- the names come from the fixed list in insightweb_si_setting_fields() (the INSIGHTWEB_SI_ settings constants other code reads).
		}
	}
}
insightweb_si_define_constants();

/**
 * The workers' earlier address and permission, set under Settings → Numbers → Worker address: a REST namespace (such as
 * an earlier name of these routes) that answers like insightweb/v1 for the worker routes, and a capability the workers'
 * user may hold instead of insightweb_worker. Both empty by default.
 *
 * @return array{namespace:string,cap:string}
 */
function insightweb_si_worker_compat(): array {
	$v = get_option( 'insightweb_worker_compat', array() );
	$v = is_array( $v ) ? $v : array();
	return array(
		'namespace' => trim( (string) ( $v['namespace'] ?? '' ), '/' ),
		'cap'       => (string) ( $v['cap'] ?? '' ),
	);
}

/** Whether the current request may use the Search Insights APIs: administrators, or the workers' user (insightweb_worker, or the capability set as the workers' earlier one). */
function insightweb_si_api_allowed() {
	$extra = insightweb_si_worker_compat()['cap'];
	return current_user_can( 'manage_options' ) || current_user_can( 'insightweb_worker' ) || ( '' !== $extra && current_user_can( $extra ) );
}

// The workers' earlier namespace answers the worker routes (search-insights, crawl) as insightweb/v1 does.
add_filter(
	'rest_pre_dispatch',
	function ( $result, $server, $request ) {
		$ns = insightweb_si_worker_compat()['namespace'];
		if ( null !== $result || '' === $ns || 'insightweb/v1' === $ns || ! $request instanceof WP_REST_Request ) {
			return $result;
		}
		$route  = (string) $request->get_route();
		$prefix = '/' . $ns . '/';
		if ( 0 !== strpos( $route, $prefix ) ) {
			return $result;
		}
		$tail = substr( $route, strlen( $prefix ) );
		if ( ! in_array( strtok( $tail, '/' ), array( 'search-insights', 'crawl' ), true ) ) {
			return $result;
		}
		$request->set_route( '/insightweb/v1/' . $tail );
		return $server->dispatch( $request );
	},
	10,
	3
);

add_action(
	'admin_post_insightweb_worker_compat',
	function () {
		if ( ! current_user_can( 'manage_options' ) || ! check_admin_referer( 'insightweb_worker_compat' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
		}
		$ns  = isset( $_POST['namespace'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['namespace'] ) ), '/' ) : '';
		$cap = isset( $_POST['cap'] ) ? sanitize_key( wp_unslash( $_POST['cap'] ) ) : '';
		$ns  = preg_match( '#^[a-z0-9-]+/v[0-9]+$#', $ns ) ? $ns : '';
		update_option(
			'insightweb_worker_compat',
			array(
				'namespace' => $ns,
				'cap'       => $cap,
			),
			false
		);
		wp_safe_redirect( add_query_arg( array( 'section' => 'numbers', 'saved' => 'worker' ), insightweb_si_return_url( 'settings' ) ) );
		exit;
	}
);

/**
 * Save the numbers. The Settings screen's route and the admin-post action insightweb_settings both come here.
 * - Only values that differ from the default are stored, so a later default change reaches unchanged fields.
 * - A field not sent keeps its stored value.
 * - Nothing is written when nothing changed (the stored values compared, whatever their order).
 *
 * @param array $posted const => number as sent (strings or integers).
 * @param bool  $reset  Restore defaults: every number goes back to its default.
 * @return bool Whether the option was written.
 */
function insightweb_si_settings_save( array $posted, bool $reset = false ): bool {
	$rank = insightweb_si_numbers_in_rankweb();
	$all  = $rank ? (array) get_option( 'rankweb_seo_settings', array() ) : array(); // RankWeb's option (only while RankWeb is active): every other key stays as it is.
	$had  = insightweb_si_settings_saved();
	$mine = $had;
	foreach ( insightweb_si_setting_fields() as $const => $f ) {
		if ( $reset ) {
			unset( $mine[ $const ] ); // Back to the default.
			continue;
		}
		if ( ! array_key_exists( $const, $posted ) ) {
			continue; // Field not sent: its stored value stays.
		}
		$value = max( 0, (int) $posted[ $const ] );
		if ( $value === $f['default'] ) {
			unset( $mine[ $const ] ); // Equal to the default: never stored, so a later default change is followed, even if a stale value equal to the default was stored before.
		} else {
			$mine[ $const ] = $value;
		}
	}
	$a = $mine;
	$b = $had;
	ksort( $a );
	ksort( $b );
	if ( $a === $b ) {
		return false;
	}
	if ( ! $rank ) {
		update_option( INSIGHTWEB_NUMBERS_OPTION, $mine, true ); 
		return true;
	}
	if ( $mine ) {
		$all['search-insights'] = $mine;
	} else {
		unset( $all['search-insights'] );
	}
	update_option( 'rankweb_seo_settings', $all, true ); // read on every request (the constants), so autoloaded.
	return true;
}

add_action(
	'admin_post_insightweb_settings',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		check_admin_referer( 'insightweb_settings' );
		$reset  = isset( $_POST['reset'] );
		$posted = (array) wp_unslash( $_POST['f'] ?? array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each known field is read as an integer in insightweb_si_settings_save().
		// The form sends every field; one it leaves out goes back to its default, as before.
		foreach ( insightweb_si_setting_fields() as $const => $f ) {
			if ( ! isset( $posted[ $const ] ) ) {
				$posted[ $const ] = $f['default'];
			}
		}
		insightweb_si_settings_save( $posted, $reset );
		wp_safe_redirect( add_query_arg( 'saved', $reset ? 'reset' : 'saved', insightweb_si_url( 'settings' ) ) );
		exit;
	}
);

/* ---------- The options, registered with the Settings API ---------- */

const INSIGHTWEB_DELETE_DATA = 'insightweb_delete_data'; // 1: uninstall.php deletes InsightWeb's own data. Default 0: it keeps everything.

/**
 * Every option the InsightWeb Settings screen saves, as register_setting() arguments. The names and stored shapes are
 * the ones used before (no migration); the default is what the code reads when the option is missing.
 */
function insightweb_registered_settings(): array {
	return array(
		'insightweb_gdelt_on'       => array(
			'type'              => 'boolean',
			'description'       => 'Use GDELT for Rising.',
			'default'           => false,
			'sanitize_callback' => fn( $v ) => rest_sanitize_boolean( $v ) ? 1 : 0,
			'show_in_rest'      => array( 'schema' => array( 'type' => 'boolean' ) ),
		),
		'insightweb_tool_seeds'     => array(
			'type'              => 'string',
			'description'       => 'Seeds for keyword tools, one search per line.',
			'default'           => '',
			'sanitize_callback' => fn( $v ) => function_exists( 'insightweb_si_tool_seeds_clean' ) ? insightweb_si_tool_seeds_clean( sanitize_textarea_field( (string) $v ) ) : sanitize_textarea_field( (string) $v ),
			'show_in_rest'      => array( 'schema' => array( 'type' => 'string' ) ),
		),
		INSIGHTWEB_DELETE_DATA => array(
			'type'              => 'boolean',
			'description'       => 'Delete InsightWeb\'s own data when the plugin is deleted.',
			'default'           => false,
			'sanitize_callback' => fn( $v ) => rest_sanitize_boolean( $v ) ? 1 : 0,
			'show_in_rest'      => array( 'schema' => array( 'type' => 'boolean' ) ),
		),
	);
}

add_action(
	'init',
	function () {
		foreach ( insightweb_registered_settings() as $name => $args ) {
			register_setting( 'insightweb', $name, $args );
		}
	}
);

// The seven numbers live in RankWeb's option while RankWeb is active, and RankWeb registers that option itself.
// Without RankWeb they are in insightweb_numbers (insightweb_si_settings_save()), which the Settings screen reaches
// through its own route, so InsightWeb registers nothing for another plugin's option.

/** Whether InsightWeb's data goes when the plugin is deleted (Settings → Numbers → Keeping data). */
function insightweb_delete_data_on(): bool {
	return (bool) get_option( INSIGHTWEB_DELETE_DATA, 0 );
}

/**
 * Save "Delete this plugin's data when it is deleted". Nothing is written when it is already so.
 *
 * @param bool $on On.
 * @return bool Whether the option was written.
 */
function insightweb_delete_data_save( bool $on ): bool {
	if ( insightweb_delete_data_on() === $on ) {
		return false;
	}
	update_option( INSIGHTWEB_DELETE_DATA, $on ? 1 : 0, false );
	return true;
}
