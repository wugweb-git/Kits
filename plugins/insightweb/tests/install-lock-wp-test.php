<?php
/**
 * Two first requests do not run the table install at once (owner, 12 Dec 2026: "Table already exists" seen once on a fresh
 * Playground). The installer takes a short lock (an autoload-off option, taken with add_option, so only one request gets it).
 * A held lock younger than 60 seconds skips the install; an older (stale) lock is taken over and the install runs. The lock
 * is released after the install. Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/install-lock-wp-test.php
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
$reset = function () use ( $wpdb, $names ) {
	foreach ( $names as $n ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}insightweb_{$n}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
	foreach ( array( INSIGHTWEB_SI_DB_OPTION, INSIGHTWEB_KW_DB_OPTION, 'insightweb_si_install_throttle', 'insightweb_installing' ) as $o ) {
		delete_option( $o );
	}
	delete_transient( 'insightweb_si_install_throttle' );
	delete_transient( 'insightweb_kw_install_throttle' );
};

// Counts dbDelta attempts: every CREATE is removed, so each attempt that runs is counted.
$attempts = 0;
$block    = function ( $queries ) use ( &$attempts ) {
	++$attempts;
	return array();
};
add_filter( 'dbdelta_create_queries', $block );

// 1. A held lock (another request is installing, taken 5 seconds ago): the install is skipped and the lock is left alone.
$reset();
add_option( 'insightweb_installing', time() - 5, '', 'no' );
insightweb_si_install();
$ok( 0 === $attempts, 'a held lock: dbDelta is not run while another request installs' );
$ok( false !== get_option( 'insightweb_installing', false ), 'a held lock: it is left for the request that holds it' );

// 2. A stale lock (taken 120 seconds ago, the other request died): it is taken over and the install runs.
$reset();
update_option( 'insightweb_installing', time() - 120, 'no' );
insightweb_si_install();
$ok( $attempts > 0, 'a stale lock (over 60 s): the install runs' );
$ok( false === get_option( 'insightweb_installing', false ), 'after the install the lock is released' );

// 3. No lock: a normal install runs and releases the lock.
$reset();
insightweb_si_install();
$ok( $attempts > 0 && false === get_option( 'insightweb_installing', false ), 'no lock: the install runs and the lock is released' );

// 4. dbDelta's own errors are not printed to the page (the error is logged once, by the installer).
$reset();
$printed = '';
ob_start();
insightweb_si_install();
$printed = ob_get_clean();
$ok( ! preg_match( '/already exists|WordPress database error/i', $printed ), 'dbDelta errors are not printed to the page' );

remove_filter( 'dbdelta_create_queries', $block );
$reset();
insightweb_si_install();
insightweb_kw_install();
echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
