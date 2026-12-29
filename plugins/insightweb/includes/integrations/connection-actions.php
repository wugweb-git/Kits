<?php
/**
 * The actions of a connected integration on Settings > Connections (pure: no WordPress, no reads).
 *
 * A saved, connected row (state connected or error) offers Test and Manage. Manage holds Edit credentials, Import key
 * file, Disconnect and, for an added (custom) integration only, Remove integration: last, separated, destructive and
 * asked for first. A row that is not connected offers only what it needs to be connected again. Built-in services are
 * never removed. The usage bar is a share of the stored total.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The actions for one row.
 *
 * @param array $f Keys: state (connected|error|other), custom (bool), key_service (bool: has key settings), can_import (bool).
 * @return array{test: bool, manage: bool, menu: array<int,array<string,mixed>>}
 */
function insightweb_conn_actions( array $f ): array {
	$connected = in_array( (string) ( $f['state'] ?? '' ), array( 'connected', 'error' ), true );
	$custom    = ! empty( $f['custom'] );
	$menu      = array();
	if ( $custom || ! empty( $f['key_service'] ) ) {
		$menu[] = array( 'id' => 'edit', 'destructive' => false );
	}
	if ( ! empty( $f['can_import'] ) ) {
		$menu[] = array( 'id' => 'import', 'destructive' => false );
	}
	if ( $connected ) {
		$menu[] = array( 'id' => 'disconnect', 'destructive' => false );
	}
	if ( $connected && $custom ) {
		$menu[] = array( 'id' => 'remove', 'destructive' => true, 'separated' => true, 'confirm' => true );
	}
	return array(
		'test'   => $connected,
		'manage' => (bool) $menu,
		'menu'   => $menu,
	);
}

/**
 * The usage bar: the share of the stored total still left. Unknown when nothing is stored.
 *
 * @param float|null $left  Credits left, or null.
 * @param float|null $total The stored total, or null.
 * @return array{known: bool, pct: int|null}
 */
function insightweb_conn_usage( ?float $left, ?float $total ): array {
	if ( null === $left ) {
		return array( 'known' => false, 'pct' => null );
	}
	if ( null === $total || $total <= 0 ) {
		return array( 'known' => true, 'pct' => null );
	}
	return array( 'known' => true, 'pct' => (int) min( 100, max( 0, round( $left / $total * 100 ) ) ) );
}

/**
 * Multi-method connection registry (Section 14.5.6, pure): maps every provider supporting multiple
 * connection methods to its ordered methods, fallback rule, and required credential fields.
 * Never duplicates provider records.
 *
 * @return array<string, array{label: string, methods: array<int, array{id: string, label: string, fields: string[]}>, fallback: string}>
 */
function insightweb_conn_methods(): array {
	return array(
		'search-console' => array(
			'label'    => 'Google Search Console',
			'methods'  => array(
				array( 'id' => 'service-account', 'label' => 'Google Service Account JSON', 'fields' => array( 'insightweb_google_sa' ) ),
				array( 'id' => 'site-kit', 'label' => 'Site Kit (OAuth)', 'fields' => array( 'googlesitekit_search-console_settings' ) ),
				array( 'id' => 'rank-math', 'label' => 'Rank Math Analytics (read-only backup)', 'fields' => array( 'rank_math_analytics_gsc' ) ),
			),
			'fallback' => 'service-account -> site-kit -> rank-math',
		),
		'ga4'            => array(
			'label'    => 'Google Analytics 4',
			'methods'  => array(
				array( 'id' => 'service-account', 'label' => 'Google Service Account JSON', 'fields' => array( 'insightweb_google_sa' ) ),
				array( 'id' => 'site-kit', 'label' => 'Site Kit (OAuth)', 'fields' => array( 'googlesitekit_analytics-4_settings' ) ),
			),
			'fallback' => 'service-account -> site-kit',
		),
		'pagespeed'      => array(
			'label'    => 'PageSpeed Insights',
			'methods'  => array(
				array( 'id' => 'site-kit', 'label' => 'Site Kit', 'fields' => array( 'googlesitekit_pagespeed-insights_settings' ) ),
				array( 'id' => 'api-key', 'label' => 'Direct PSI API Key', 'fields' => array( 'INSIGHTWEB_PSI_KEY' ) ),
			),
			'fallback' => 'site-kit -> api-key',
		),
		'google-ads'     => array(
			'label'    => 'Google Ads',
			'methods'  => array(
				array( 'id' => 'oauth-api', 'label' => 'Google Ads v22 API (OAuth + dev token)', 'fields' => array( 'INSIGHTWEB_GOOGLE_ADS_KEY', 'INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID', 'INSIGHTWEB_GOOGLE_ADS_OAUTH_TOKEN' ) ),
				array( 'id' => 'site-kit', 'label' => 'Site Kit Ads module', 'fields' => array( 'googlesitekit_ads_settings' ) ),
			),
			'fallback' => 'oauth-api -> site-kit',
		),
	);
}

/** Option storing preferred active method per multi-method provider (Section 14.5.6, non-autoloaded). */
const INSIGHTWEB_CONN_METHOD_PREFS_OPT = 'insightweb_conn_method_prefs';

/**
 * Read saved preferred connection method per provider.
 *
 * @return array<string,string>
 */
function insightweb_conn_method_prefs(): array {
	$raw = function_exists( 'get_option' ) ? get_option( INSIGHTWEB_CONN_METHOD_PREFS_OPT, array() ) : array();
	return is_array( $raw ) ? array_map( 'sanitize_key', $raw ) : array();
}

/**
 * Sanitize a provider => method choice against insightweb_conn_methods(). Pure.
 *
 * @param string $provider Provider slug.
 * @param string $method   Method slug.
 */
function insightweb_conn_method_valid( string $provider, string $method ): bool {
	$all = insightweb_conn_methods();
	if ( ! isset( $all[ $provider ]['methods'] ) ) {
		return false;
	}
	foreach ( (array) $all[ $provider ]['methods'] as $m ) {
		if ( (string) ( $m['id'] ?? '' ) === $method ) {
			return true;
		}
	}
	return false;
}

if ( function_exists( 'add_action' ) ) {
	add_action(
		'admin_post_insightweb_conn_method',
		function () {
			if ( ! current_user_can( insightweb_si_cap() ) ) {
				wp_die( esc_html__( 'Not allowed.', 'insightweb' ), 403 );
			}
			check_admin_referer( 'insightweb_conn_method' );
			$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( $_POST['provider'] ) ) : '';
			$method   = isset( $_POST['method'] ) ? sanitize_key( wp_unslash( $_POST['method'] ) ) : '';
			if ( insightweb_conn_method_valid( $provider, $method ) ) {
				$prefs              = insightweb_conn_method_prefs();
				$prefs[ $provider ] = $method;
				update_option( INSIGHTWEB_CONN_METHOD_PREFS_OPT, $prefs, false );
			}
			wp_safe_redirect( add_query_arg( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'settings', 'section' => 'connections', 'msg' => 'saved' ), admin_url( 'admin.php' ) ) );
			exit;
		}
	);
}
