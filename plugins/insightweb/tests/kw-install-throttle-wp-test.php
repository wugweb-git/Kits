<?php
/**
 * A failed keyword-table install waits before its next attempt (owner, 11 Dec 2026, the same rule as the Search Insights
 * tables). insightweb_kw_install() checks the keyword and map tables after dbDelta: when one is missing it sets a throttle
 * transient (one hour; five minutes on an admin request), logs once, and does not record the version. A later request
 * runs no dbDelta until the throttle expires. Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/kw-install-throttle-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

set_exception_handler(
	function ( $e ) {
		fwrite( STDOUT, 'FAIL setup: ' . $e->getMessage() . "\n" );
		exit( 1 );
	}
);
if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDOUT, "FAIL setup: run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
if ( ! function_exists( 'insightweb_kw_install' ) || ! function_exists( 'insightweb_si_missing_tables' ) ) {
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
$reset = function () use ( $wpdb ) {
	foreach ( array( 'keywords', 'kw_map' ) as $n ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}insightweb_{$n}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	delete_option( INSIGHTWEB_KW_DB_OPTION );
	delete_transient( 'insightweb_kw_install_throttle' );
};
$missing = function () {
	return insightweb_si_missing_tables( array( 'keywords', 'kw_map' ), true );
};

// Every CREATE is removed, so each attempt that runs is counted.
$attempts = 0;
$block    = function ( $queries ) use ( &$attempts ) {
	++$attempts;
	return array();
};
add_filter( 'dbdelta_create_queries', $block );

$reset();
insightweb_kw_install();
$after_first = $attempts;
$ok( $after_first > 0, 'the first keyword install attempt runs dbDelta' );
$ok( count( $missing() ) > 0, 'after the failed attempt the keyword tables are still missing' );
$ok( false !== get_transient( 'insightweb_kw_install_throttle' ), 'a failed attempt sets the keyword throttle' );
$ok( INSIGHTWEB_KW_DB_VERSION !== (string) get_option( INSIGHTWEB_KW_DB_OPTION ), 'a failed attempt does not record the version' );

insightweb_kw_install();
insightweb_kw_install();
$ok( $attempts === $after_first, 'the next requests do not retry the keyword install (throttle holds)' );

// The window passes, dbDelta works again: the tables are created, the version is recorded, the throttle is cleared.
remove_filter( 'dbdelta_create_queries', $block );
delete_transient( 'insightweb_kw_install_throttle' );
insightweb_kw_install();
$ok( array() === $missing(), 'with dbDelta working, the keyword tables are created' );
$ok( INSIGHTWEB_KW_DB_VERSION === (string) get_option( INSIGHTWEB_KW_DB_OPTION ), 'and the version is recorded' );
$ok( false === get_transient( 'insightweb_kw_install_throttle' ), 'a successful install clears the throttle' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
