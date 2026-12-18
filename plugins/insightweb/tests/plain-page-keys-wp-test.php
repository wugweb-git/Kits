<?php
/**
 * Plain-permalink page keys on a WordPress install with PLAIN permalinks (no permalink structure). Two posts get two rows,
 * not one on "/": the Search Console writer stores each post's page under its ?p= address (insightweb_si_page_key()), and the
 * Pages tab and the page figures join on that key (insightweb_si_page_join_key()). Checked from the stored rows:
 *
 * - the page figures keep one row per post, with the figures the writer was given;
 * - the Pages rows (insightweb_si_pages_data()) show both posts, and no row on "/" with their clicks.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes two posts and daily Search Console rows, and removes them at the end. Run with
 * wp eval-file on a throwaway install with InsightWeb active and PLAIN permalinks:
 *
 *   wp eval-file plugins/insightweb/tests/plain-page-keys-wp-test.php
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

$ok( '' === (string) get_option( 'permalink_structure', '' ), 'the install uses plain permalinks' );
$ok( function_exists( 'insightweb_si_page_key' ) && function_exists( 'insightweb_si_pages_data' ), 'the page-key and Pages functions are loaded' );

// Two posts. Their permalinks are plain: /?p=ID.
$post_ids = array();
foreach ( array( 'Trail guide', 'Boot care' ) as $title ) {
	$post_ids[] = (int) wp_insert_post( array( 'post_title' => $title, 'post_status' => 'publish', 'post_type' => 'post', 'post_content' => 'x' ) );
}
list( $a, $b ) = $post_ids;
$url_a = (string) get_permalink( $a );
$url_b = (string) get_permalink( $b );
$ok( false !== strpos( $url_a, '?p=' ) && false !== strpos( $url_b, '?p=' ), 'the posts have plain addresses (?p=)' );
$key_a = '/?p=' . $a;
$key_b = '/?p=' . $b;

// Search Console daily page rows, written by the real writer: post A gets 120 clicks, post B 30.
$day  = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-2 days' )->format( 'Y-m-d' );
$data = array(
	'total' => array(),
	'q'     => array(),
	'qp'    => array(),
	'c'     => array(),
	'p'     => array(
		array( array( '', $url_a ), 120, 900, 4.2 ),
		array( array( '', $url_b ), 30, 400, 6.1 ),
	),
);
$n = insightweb_si_gsc_store_day( $day, $data );
$ok( ! is_wp_error( $n ), 'the Search Console writer stores the day' );

// 1. The stored page figures: one row per post, with the figures given.
$metrics = insightweb_si_page_metrics( array(), 28 );
$ok( isset( $metrics[ $key_a ] ) && 120 === (int) $metrics[ $key_a ]['clicks'], 'page figures: post A has its own row (' . $key_a . ') with 120 clicks' );
$ok( isset( $metrics[ $key_b ] ) && 30 === (int) $metrics[ $key_b ]['clicks'], 'page figures: post B has its own row (' . $key_b . ') with 30 clicks' );
$ok( ! isset( $metrics['/'] ) || (int) $metrics['/']['clicks'] !== 150, 'page figures: no collapsed row on / with both posts (150)' );

// 2. The Pages tab: the same two rows after the join.
$pages = insightweb_si_pages_data();
$ok( isset( $pages[ $key_a ] ) && 120 === (int) ( $pages[ $key_a ]['clicks'] ?? -1 ), 'Pages: post A is a row with its 120 clicks' );
$ok( isset( $pages[ $key_b ] ) && 30 === (int) ( $pages[ $key_b ]['clicks'] ?? -1 ), 'Pages: post B is a row with its 30 clicks' );
$ok( ! isset( $pages['/'] ) || (int) ( $pages['/']['clicks'] ?? 0 ) !== 150, 'Pages: no row on / carrying both posts' );
$ok( 2 === count( array_intersect( array_keys( $pages ), array( $key_a, $key_b ) ) ), 'Pages: the two posts are two distinct rows' );

// Cleanup: the posts and the daily rows this test wrote.
foreach ( $post_ids as $pid ) {
	wp_delete_post( (int) $pid, true );
}
$obs = insightweb_si_table( 'obs' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'gsc' AND metric = 'p' AND period = 'day' AND d = %s AND page IN (%s, %s)", $obs, $day, $key_a, $key_b ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
echo 'EXIT-STATUS ' . ( $fail ? 1 : 0 ) . "\n";
