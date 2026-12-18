<?php
/**
 * The Dashboard's module cards: one per module, with its on/off switch, under rankweb/v1:
 *
 *   GET modules  manage_rankweb  each module: label, what it does, switchable, on, its Settings group, its next job run
 *
 * The switch saves through POST settings/modules (routes.php, manage_options), which keeps every other switch as
 * it is. A module switched off is not loaded on the next request and its scheduled job is taken off (rankweb.php).
 *
 * @package rankweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			RANKWEB_REST,
			'/modules',
			array(
				'methods'             => 'GET',
				'permission_callback' => rankweb_rest_can( RANKWEB_CAP ),
				'callback'            => fn() => rest_ensure_response( array( 'modules' => rankweb_module_cards() ) ),
			)
		);
	}
);

/** The scheduled job of each module that has one (the same hooks rankweb.php takes off a module switched off). */
function rankweb_module_jobs(): array {
	return array(
		'titles'         => 'rankweb_seo_fill_daily',
		'health'         => 'rankweb_seo_endpoints_watchdog',
		'sitemap'        => 'rankweb_seo_sitemap_daily',
		'internal-links' => 'rankweb_link_index_build',
	);
}

/**
 * Where each module is set up besides RankWeb's own Settings, as parts: { label, url } is a link, { text } is words.
 * Most are Rank Math's screens (the module adds to Rank Math; Rank Math holds the rest).
 *
 * @return array key => parts[].
 */
function rankweb_module_where(): array {
	$rm      = fn( string $label, string $page ) => array(
		'label' => $label,
		'url'   => add_query_arg( 'page', $page, admin_url( 'admin.php' ) ),
	);
	$titles  = array( $rm( __( 'Rank Math → Titles & Meta', 'rankweb' ), 'rank-math-options-titles' ) );
	$general = array( $rm( __( 'Rank Math → General Settings', 'rankweb' ), 'rank-math-options-general' ) );
	return array(
		'titles'           => array_merge( $titles, array( array( 'text' => __( 'for single items', 'rankweb' ) ) ) ),
		'canonical'        => $titles,
		'robots'           => $titles,
		'filtered'         => $titles,
		'sitemap'          => array( $rm( __( 'Rank Math → Sitemap Settings', 'rankweb' ), 'rank-math-options-sitemap' ) ),
		'llms'             => $general,
		'breadcrumbs'      => $general,
		'redirects'        => array( $rm( __( 'Rank Math → Redirections', 'rankweb' ), 'rank-math-redirections' ) ),
		'speed'            => array( array( 'text' => __( 'RankWeb → Settings → Page speed', 'rankweb' ) ) ),
		'social'           => array( array( 'text' => __( 'RankWeb → Settings → Social and feeds', 'rankweb' ) ) ),
		'transport'        => array( array( 'text' => __( 'RankWeb → Transport', 'rankweb' ) ) ),
		'redirect-tools'   => array( $rm( __( 'Rank Math → Redirections', 'rankweb' ), 'rank-math-redirections' ), array( 'text' => __( 'or RankWeb → Redirect tools when Rank Math is off', 'rankweb' ) ) ),
		'schema'           => array( array( 'text' => __( 'Each item’s Rank Math Schema tab (read-only for these types)', 'rankweb' ) ) ),
		'rank-math-schema' => array( array( 'text' => __( 'Each item’s Rank Math Schema tab (read-only for these types)', 'rankweb' ) ) ),
		'opengraph'        => array( array( 'text' => __( 'Each item’s Rank Math Social tab', 'rankweb' ) ) ),
		'focus-keywords'   => array( array( 'text' => __( 'Each item’s Rank Math box', 'rankweb' ) ) ),
		'analysis'         => array( array( 'text' => __( 'Rank Math box in the editor', 'rankweb' ) ) ),
		'faq'              => array(
			array(
				'label' => __( 'RankWeb → FAQ', 'rankweb' ),
				'url'   => add_query_arg( 'page', 'rankweb-faq', admin_url( 'admin.php' ) ),
			),
			array( 'text' => __( 'each item’s FAQ box', 'rankweb' ) ),
		),
	);
}

/** A Rank Math screen's address. */
function rankweb_seo_rank_math_url( string $page ): string {
	return add_query_arg( 'page', $page, admin_url( 'admin.php' ) );
}

/** One "where to set it up" link. */
function rankweb_module_status_link( string $label, string $url ): string {
	return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
}

/** Status of the sitemap and llms.txt from the hourly check (health-watchdog.php). */
function rankweb_module_status_endpoints(): string {
	$last = (array) get_option( 'rankweb_seo_endpoints_last', array() );
	if ( empty( $last['at'] ) ) {
		return esc_html__( 'Not checked yet (hourly check).', 'rankweb' );
	}
	$when = wp_date( 'j M Y, g:i a', (int) $last['at'] );
	if ( ! empty( $last['problems'] ) ) {
		return '<span class="dashicons dashicons-warning" aria-hidden="true"></span> ' . esc_html( implode( ' ', (array) $last['problems'] ) . ' ' . sprintf( 'Checked %s.', $when ) );
	}
	return '<span class="dashicons dashicons-yes" aria-hidden="true"></span> ' . esc_html( sprintf( 'Both answer. Checked %s.', $when ) );
}

/** Status of Search Insights from its Site Health test. */
function rankweb_module_status_search_insights(): string {
	if ( ! function_exists( 'insightweb_si_health_test' ) ) {
		return '';
	}
	$t = insightweb_si_health_test();
	return '<span class="dashicons dashicons-' . ( 'good' === $t['status'] ? 'yes' : 'warning' ) . '" aria-hidden="true"></span> ' . esc_html( $t['label'] );
}

/** Status of the FAQ: pages with one and drafts waiting (from the FAQ screen's hourly count, when there is one). */
function rankweb_module_status_faq(): string {
	$ix = get_transient( 'rankweb_faq_index' );
	if ( ! is_array( $ix ) || ! isset( $ix['counts'] ) ) {
		// The count is kept for an hour after RankWeb → FAQ builds it; rebuild it in the background, not on this view.
		if ( function_exists( 'rankweb_faq_index' ) && ! wp_next_scheduled( 'rankweb_faq_index_build' ) ) {
			wp_schedule_single_event( time(), 'rankweb_faq_index_build' );
		}
		return '';
	}
	$faq    = array_sum( wp_list_pluck( $ix['counts'], 'faq' ) );
	$drafts = array_sum( wp_list_pluck( $ix['counts'], 'drafts' ) );
	return esc_html( sprintf( '%s pages show an FAQ. %s', number_format_i18n( $faq ), $drafts ? sprintf( '%d draft questions waiting.', $drafts ) : 'No drafts waiting.' ) );
}

/**
 * A module's status in words, from the checks that already run (stored results; nothing is counted here).
 *
 * @param string $key Module key.
 * @return array { text, warn }.
 */
function rankweb_module_status( string $key ): array {
	$text = '';
	if ( in_array( $key, array( 'sitemap', 'llms', 'health' ), true ) && function_exists( 'rankweb_module_status_endpoints' ) ) {
		$text = rankweb_module_status_endpoints();
	} elseif ( 'faq' === $key && function_exists( 'rankweb_module_status_faq' ) ) {
		$text = rankweb_module_status_faq();
	}
	return array(
		'text' => trim( wp_strip_all_tags( $text ) ),
		'warn' => false !== strpos( $text, 'dashicons-warning' ),
	);
}

/** One card per module. Read only: nothing is counted here. */
function rankweb_module_cards(): array {
	$admin = current_user_can( 'manage_options' );
	$jobs  = rankweb_module_jobs();
	$cards = array();
	$where = rankweb_module_where();
	foreach ( rankweb_seo_modules() as $key => $mod ) {
		$on      = rankweb_seo_module_on( $key );
		$next    = isset( $jobs[ $key ] ) && $on ? wp_next_scheduled( $jobs[ $key ] ) : false;
		$tab     = rankweb_seo_module_tab( $key );
		$cards[] = array(
			'key'         => $key,
			'label'       => $mod['label'],
			'desc'        => $mod['desc'] ?? '',
			'switch'      => ! empty( $mod['switch'] ),
			'on'          => $on,
			'settingsUrl' => $admin && 'modules' !== $tab ? rankweb_seo_settings_url( $tab ) : '',
			'next'        => $next ? (int) $next : 0,
			'where'       => $where[ $key ] ?? array(),
			'status'      => $on ? rankweb_module_status( $key ) : array(
				'text' => '',
				'warn' => false,
			),
		);
	}
	return $cards;
}
