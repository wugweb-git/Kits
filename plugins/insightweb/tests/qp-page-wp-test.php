<?php
/**
 * The query-page writer on a site with PRETTY permalinks. A Search Console query-page row for a ?p=N address is stored under
 * its own page ("/?p=N"), not collapsed onto "/" (the home page): insightweb_si_gsc_store_day() must use
 * insightweb_si_qp_page() for 'qp' rows, not insightweb_si_page_key(), which drops the query on a pretty-permalink site. Checked
 * through the real writer and read back from the stored rows.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It sets a pretty permalink structure for the run, writes one keyword and daily Search Console
 * rows, and removes them and restores the structure at the end. Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/qp-page-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}

global $wpdb;
$fail = 0;
$ok   = function ( $cond, $what ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

$old_structure = (string) get_option( 'permalink_structure', '' );
update_option( 'permalink_structure', '/%postname%/' );
$ok( function_exists( 'insightweb_si_gsc_store_day' ) && function_exists( 'insightweb_si_qp_page' ), 'the writer and the query-page helper are loaded' );
$ok( '' !== insightweb_si_slash_mode(), 'the site is on pretty permalinks (the slash mode is set)' );

$term = 'qp page call site probe';
$day  = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-3 days' )->format( 'Y-m-d' );
$home = home_url( '/' );
$data = array(
	'total' => array(),
	'p'     => array(),
	'c'     => array(),
	'q'     => array( array( array( '', $term ), 50, 500, 3.0 ) ),
	'qp'    => array(
		array( array( '', $term, $home . '?p=7' ), 11, 110, 2.0 ),
		array( array( '', $term, $home . 'guide/' ), 22, 220, 4.0 ),
		array( array( '', $term, $home ), 5, 50, 6.0 ),
	),
);
$n = insightweb_si_gsc_store_day( $day, $data );
$ok( ! is_wp_error( $n ), 'the Search Console writer stores the day' );

$obs  = insightweb_si_table( 'obs' );
$rows = $wpdb->get_results( $wpdb->prepare( "SELECT page, clicks FROM %i WHERE src = 'gsc' AND metric = 'qp' AND period = 'day' AND d = %s ORDER BY page", $obs, $day ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$by   = array();
foreach ( (array) $rows as $r ) {
	$by[ (string) $r['page'] ] = (int) $r['clicks'];
}
$ok( isset( $by['/?p=7'] ) && 11 === $by['/?p=7'], 'a ?p=7 query-page row is stored as /?p=7 with its 11 clicks (got: ' . wp_json_encode( $by ) . ')' );
$ok( isset( $by['/guide'] ) || isset( $by['/guide/'] ), 'a pretty address keeps its own page' );
$ok( isset( $by['/'] ) && 5 === $by['/'], 'the home page row keeps only its own 5 clicks, not the ?p=7 row added in' );

// Cleanup: the keyword rows this test wrote, and the permalink structure.
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'gsc' AND period = 'day' AND d = %s AND metric IN ('q','qp')", $obs, $day ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
update_option( 'permalink_structure', $old_structure );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
echo 'EXIT-STATUS ' . ( $fail ? 1 : 0 ) . "\n";
