<?php
/**
 * The tables exist on a fresh install with no admin request (owner, 11 Dec 2026). Cron, WP-CLI and REST writes used to
 * fail until an admin page had created the tables, so the reopen history line was lost.
 *
 * Two phases, on a throwaway install with InsightWeb active. Phase 1 drops the plugin's tables and version options (a
 * fresh install as far as the plugin can tell); phase 2 loads WordPress in a new process, as WP-CLI does for cron work,
 * and writes an observation. admin_init does not fire in phase 2, so only the load-time check can create the tables.
 *
 *   wp db query "DROP TABLE IF EXISTS wp_insightweb_obs, ..."   (phase 1: see the list in the test below)
 *   wp option delete insightweb_db; wp option delete insightweb_kw_db; wp option delete insightweb_installed
 *   wp eval-file plugins/insightweb/tests/tables-on-load-wp-test.php   (phase 2)
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

set_exception_handler(
	function ( $e ) {
		fwrite( STDOUT, 'FAIL setup: ' . $e->getMessage() . "\n" ); // A missing plugin is an error here, not a silent exit.
		exit( 1 );
	}
);

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
if ( ! function_exists( 'insightweb_si_obs_put' ) || ! function_exists( 'insightweb_si_install' ) || ! function_exists( 'insightweb_kw_install' ) ) {
	fwrite( STDOUT, "FAIL setup: InsightWeb is not active on this install.\n" );
	exit( 1 );
}

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
$names = array( 'kw_pages', 'obs', 'rising', 'links', 'scores', 'rec_issues', 'rec_attempts', 'rec_observations', 'rec_history', 'rec_links', 'keywords', 'kw_map' );
$has   = function ( $name ) use ( $wpdb ) {
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', insightweb_si_table( $name ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

// 0. The phase: no admin request has run in this process.
$ok( 0 === (int) did_action( 'admin_init' ), 'no admin request in this process (admin_init has not fired)' );

// 1. The load-time check created every table before any write.
$missing = array_filter( $names, fn( $n ) => ! $has( $n ) );
$ok( array() === $missing, 'every InsightWeb table exists at load: ' . ( $missing ? 'missing ' . implode( ', ', $missing ) : 'all there' ) );
$ok( INSIGHTWEB_SI_DB_VERSION === (string) get_option( INSIGHTWEB_SI_DB_OPTION ), 'the Search Insights version option is set to the current version' );
$ok( INSIGHTWEB_KW_DB_VERSION === (string) get_option( INSIGHTWEB_KW_DB_OPTION ), 'the keyword version option is set to the current version' );

// 2. A cron-style write (no admin request) lands in the observation table.
$today = wp_date( 'Y-m-d' );
$wrote = insightweb_si_obs_put( 0, '/tables-on-load/', 'note', 'auto', 'note', $today, array( 'value' => 0, 'txt' => 'cron write, no admin request' ) );
$row   = $wpdb->get_var( $wpdb->prepare( 'SELECT txt FROM %i WHERE src = %s AND page = %s AND d = %s', insightweb_si_table( 'obs' ), 'note', '/tables-on-load/', $today ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( $wrote && 'cron write, no admin request' === $row, 'a cron-style observation write succeeds and reads back on a fresh install' );

// Tidy: the test row.
$wpdb->delete( insightweb_si_table( 'obs' ), array( 'src' => 'note', 'page' => '/tables-on-load/' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
