<?php
/**
 * The PageSpeed repair's backup table (psi_backup) is created by the install with the other tables, and the uninstall knows it.
 *
 * RUN ON A THROWAWAY INSTALL ONLY: wp eval-file plugins/insightweb/tests/psi-backup-table-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/db/schema.php';
require_once $dir . 'includes/db/psi-repair.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};
global $wpdb;

$ok( in_array( 'psi_backup', insightweb_si_table_names(), true ), 'the table is in the list the install and the table check use' );

// Drop it, then the install must create it again.
$wpdb->suppress_errors( true );
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', insightweb_si_table( 'psi_backup' ) ) );
delete_option( INSIGHTWEB_SI_DB_OPTION );
insightweb_si_install();
$wpdb->suppress_errors( false );
$n = $wpdb->query( $wpdb->prepare( 'SELECT 1 FROM %i LIMIT 1', insightweb_si_table( 'psi_backup' ) ) );
$ok( false !== $n, 'the install creates the backup table' );

echo $fail ? "$fail failed\n" : "All passed\n";
exit( $fail ? 1 : 0 );
