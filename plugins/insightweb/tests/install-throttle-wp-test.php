<?php
/**
 * A failed table install is not retried on every request (owner, 11 Dec 2026). When the tables are still missing after
 * dbDelta, the installer sets a throttle transient (one hour, five minutes on an admin request), logs once, and skips dbDelta
 * until the transient expires. Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/install-throttle-wp-test.php
 *
 * The failure is made deterministic: a dbdelta_create_queries filter removes every CREATE statement, so the tables cannot be
 * created and each attempt counts. The test drops InsightWeb's tables and version options first (the test leaves a fresh
 * install behind it, rebuilt by the last check).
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
if ( ! function_exists( 'insightweb_si_install' ) || ! function_exists( 'insightweb_si_missing_tables' ) ) {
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
$names = array_merge( insightweb_si_table_names(), array( 'keywords', 'kw_map' ) );
$drop  = function () use ( $wpdb, $names ) {
	foreach ( $names as $n ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}insightweb_{$n}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	foreach ( array( INSIGHTWEB_SI_DB_OPTION, INSIGHTWEB_KW_DB_OPTION, 'insightweb_si_install_throttle' ) as $o ) {
		delete_option( $o );
	}
	delete_transient( 'insightweb_si_install_throttle' );
	delete_transient( 'insightweb_kw_install_throttle' );
};
$drop();

// Every CREATE statement is removed, so dbDelta creates nothing and each installer attempt counts.
$attempts = 0;
$block    = function ( $queries ) use ( &$attempts ) {
	++$attempts;
	return array();
};
add_filter( 'dbdelta_create_queries', $block );

// 1. The first attempt fails: tables still missing, and the throttle is set.
insightweb_si_install();
$after_first = $attempts;
$ok( $after_first > 0, 'the first install attempt runs dbDelta' );
$ok( count( insightweb_si_missing_tables( insightweb_si_table_names(), true ) ) > 0, 'after the failed attempt the tables are still missing' );
$ok( false !== get_transient( 'insightweb_si_install_throttle' ), 'a failed attempt sets the throttle transient' );

// 2. The next request does not retry dbDelta while the throttle holds.
insightweb_si_install();
insightweb_si_install();
$ok( $attempts === $after_first, 'the next requests do not retry dbDelta (throttle holds): ' . ( $attempts - $after_first ) . ' retries' );

// 3. When the throttle expires, the install is tried again.
delete_transient( 'insightweb_si_install_throttle' );
insightweb_si_install();
$ok( $attempts > $after_first, 'after the throttle expires, the install is tried again' );

// 4. Once the install works, the throttle is cleared and the tables are there.
remove_filter( 'dbdelta_create_queries', $block );
delete_transient( 'insightweb_si_install_throttle' ); // the window passes, as it would in production
insightweb_si_install();
$ok( array() === insightweb_si_missing_tables( insightweb_si_table_names(), true ), 'with dbDelta working again, every Search Insights table is created' );
$ok( false === get_transient( 'insightweb_si_install_throttle' ), 'a successful install clears the throttle' );
$ok( INSIGHTWEB_SI_DB_VERSION === (string) get_option( INSIGHTWEB_SI_DB_OPTION ), 'and the version is recorded' );

// Leave a fresh, working install behind.
$drop();
insightweb_si_install();
insightweb_kw_install();

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
