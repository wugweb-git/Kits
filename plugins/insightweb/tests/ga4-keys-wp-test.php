<?php
/**
 * GA4 rows keyed as the writer keys them now (owner observation 14, 11 Dec 2026). Day rows written before the site's slash
 * rule applied to landing paths sit without the trailing slash, and their page_key (md5 of the path) differs from the same
 * page's key elsewhere. insightweb_si_ga4_rekey_step() brings them in line in batches; a re-run changes nothing; two rows
 * for one page on one day add up (two real landing addresses), never double-counted.
 *
 * Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/ga4-keys-wp-test.php
 *
 * The test days are in 2001, and the test removes its rows and options at the end.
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
if ( ! function_exists( 'insightweb_si_table' ) || ! function_exists( 'insightweb_si_ga4_rekey_step' ) ) {
	fwrite( STDOUT, "FAIL setup: InsightWeb is not active, or the GA4 rekey is missing.\n" );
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
$o   = insightweb_si_table( 'obs' );
$d1  = '2001-06-01';
$d2  = '2001-06-02';
$pk  = fn( $page, $txt = '' ) => md5( $page . ( '' !== $txt ? '|' . $txt : '' ) );
$row = function ( string $d, string $metric, string $page, string $txt, float $v, string $key ) use ( $wpdb, $o ) {
	$wpdb->insert( $o, array( 'kw_id' => 0, 'page' => $page, 'page_key' => $key, 'src' => 'ga4', 'metric' => $metric, 'period' => 'day', 'd' => $d, 'value' => $v, 'txt' => $txt, 'fetched' => '2001-06-03 00:00:00' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

// Start clean: no test rows, no rekey progress.
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'ga4' AND d IN (%s, %s)", $o, $d1, $d2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'insightweb_ga4_rekey_done' );
delete_option( 'insightweb_ga4_rekey_after' );
$wpdb->query( "DELETE FROM {$o} WHERE src IN ('ga4','gsc') AND page LIKE '%agra%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// The uttarakhand pair. Day 1: one row, written without the slash. Day 2: a row without the slash and one with it, for the
// same page (two landing addresses in GA4), plus an AI row without the slash.
$row( $d1, 'organic', '/directory/uttarakhand', '', 5, $pk( '/directory/uttarakhand' ) );
$row( $d2, 'organic', '/directory/uttarakhand', '', 3, $pk( '/directory/uttarakhand' ) );
$row( $d2, 'organic', '/directory/uttarakhand/', '', 4, $pk( '/directory/uttarakhand/' ) );
$row( $d2, 'ai', '/directory/uttarakhand', 'chatgpt.com', 2, $pk( '/directory/uttarakhand', 'chatgpt.com' ) );
// The Agra target: GA4 knows it as /directory/uttar-pradesh/agra (no slash).
$row( $d1, 'organic', '/directory/uttar-pradesh/agra', '', 9, $pk( '/directory/uttar-pradesh/agra' ) );

// Rekey in batches of one row, to exercise the cursor, until done.
$batches = 0;
do {
	$step = insightweb_si_ga4_rekey_step( 1, 1 );
	++$batches;
} while ( empty( $step['done'] ) && $batches < 200 );
$ok( ! empty( $step['done'] ), 'the rekey finishes (done after ' . $batches . ' batches of one row)' );

$get = function ( string $d, string $metric, string $txt = '' ) use ( $wpdb, $o ) {
	return $wpdb->get_results( $wpdb->prepare( "SELECT page, page_key, value, txt FROM %i WHERE src = 'ga4' AND period = 'day' AND kw_id = 0 AND d = %s AND metric = %s AND txt = %s ORDER BY page", $o, $d, $metric, $txt ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

$d1o  = array_values( array_filter( $get( $d1, 'organic' ), fn( $r ) => '/directory/uttarakhand/' === $r['page'] ) );
$ok( 1 === count( $d1o ) && $pk( '/directory/uttarakhand/' ) === $d1o[0]['page_key'], 'day 1: the row now reads /directory/uttarakhand/ with the writer\'s key' );
$ok( 1 === count( $d1o ) && 5.0 === (float) $d1o[0]['value'], 'day 1: its sessions are unchanged (5)' );

$d2o = $get( $d2, 'organic' );
$ok( 1 === count( $d2o ) && '/directory/uttarakhand/' === $d2o[0]['page'] && 7.0 === (float) $d2o[0]['value'], 'day 2: the two landing addresses of one page are one row with their sessions added (3 + 4 = 7)' );
$d2a = $get( $d2, 'ai', 'chatgpt.com' );
$ok( 1 === count( $d2a ) && '/directory/uttarakhand/' === $d2a[0]['page'] && $pk( '/directory/uttarakhand/', 'chatgpt.com' ) === $d2a[0]['page_key'], 'AI row: re-keyed with its source in the key' );
$agra = $get( $d1, 'organic' );
$ok( ! empty( array_filter( $agra, fn( $r ) => '/directory/uttar-pradesh/agra/' === $r['page'] && 9.0 === (float) $r['value'] ) ), 'agra target: re-keyed with the slash, sessions unchanged' );

$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE src = 'ga4' AND period = 'day' AND kw_id = 0 AND d IN (%s, %s) AND page <> '' AND page NOT LIKE %s", $o, $d1, $d2, '%/' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 0 === $left, 'no test-day GA4 row is left without the slash' );

$sum = (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(value) FROM %i WHERE src = 'ga4' AND metric = 'organic' AND period = 'day' AND kw_id = 0 AND page = %s AND d IN (%s, %s)", $o, '/directory/uttarakhand/', $d1, $d2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 12.0 === $sum, 'the uttarakhand organic sessions over both days add to 12 (5 + 7), counted once' );

// A re-run changes nothing: the batch finds only rows already in the writer's form.
$again = insightweb_si_ga4_rekey_batch( 0, 1000 );
$ok( 0 === (int) $again['moved'] && 0 === (int) $again['merged'], 're-run: nothing moves or merges (idempotent)' );
$sum2 = (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(value) FROM %i WHERE src = 'ga4' AND metric = 'organic' AND period = 'day' AND kw_id = 0 AND page = %s AND d IN (%s, %s)", $o, '/directory/uttarakhand/', $d1, $d2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$ok( 12.0 === $sum2, 're-run: the total is still 12' );

// The Agra redirect: a rule (from the site's redirect rules; here added through the filter insightweb_si_redirect_rules) sends /directory/agra/ to the page
// its visitors land on, and the resolver returns that page's join key.
$rule = function ( $map ) {
	return array_merge( $map, array( insightweb_si_page_join_key( '/directory/agra/', insightweb_si_slash_mode() ) => insightweb_si_page_join_key( '/directory/uttar-pradesh/agra/', insightweb_si_slash_mode() ) ) );
};
add_filter( 'insightweb_si_redirect_rules', $rule );
$ok( insightweb_si_page_join_key( '/directory/uttar-pradesh/agra/', insightweb_si_slash_mode() ) === insightweb_si_resolve_final( '/directory/agra/' ), 'agra: the resolver follows the redirect rule to the final page' );
remove_filter( 'insightweb_si_redirect_rules', $rule );

// The Pages screen end to end: Agra has Search Console impressions and no Analytics of its own; its visitors land on the
// redirected page, whose sessions it takes and says so. A page with its own Analytics is not marked.
$yday = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' ); // the day Pages counts as its last day
$wpdb->insert( $o, array( 'kw_id' => 0, 'page' => '/directory/agra/', 'page_key' => md5( '/directory/agra/' ), 'src' => 'gsc', 'metric' => 'p', 'period' => 'day', 'd' => $yday, 'clicks' => 44, 'impr' => 1385, 'pos' => 8.0, 'fetched' => '2001-06-03 00:00:00' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$row( $yday, 'organic', '/directory/uttar-pradesh/agra/', '', 9, $pk( '/directory/uttar-pradesh/agra/' ) ); // the writer's form
add_filter( 'insightweb_si_redirect_rules', $rule );
$pages = insightweb_si_pages_data();
remove_filter( 'insightweb_si_redirect_rules', $rule );
$agra_row = $pages[ insightweb_si_page_join_key( '/directory/agra/', insightweb_si_slash_mode() ) ] ?? array();
$ok( 9 === (int) ( $agra_row['organic'] ?? -1 ), 'Pages: Agra takes its redirect target\'s organic sessions (9)' );
$ok( '/directory/uttar-pradesh/agra/' === ( $agra_row['redirected_to'] ?? '' ), 'Pages: Agra says where its Analytics come from (redirected_to)' );
$ok( 'other' === ( $agra_row['resolved_by'] ?? '' ), 'Pages: the row says how it was resolved (other: a rule from the filter)' );
$target_row = $pages[ insightweb_si_page_join_key( '/directory/uttar-pradesh/agra/', insightweb_si_slash_mode() ) ] ?? array();
$ok( ! isset( $target_row['redirected_to'] ), 'Pages: the target page is not marked as redirected' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'gsc' AND metric = 'p' AND d = %s AND page = %s", $o, $yday, '/directory/agra/' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$o} WHERE src IN ('ga4','gsc') AND page LIKE '%agra%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared

// Tidy: the test rows and the rekey progress.
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'ga4' AND d IN (%s, %s)", $o, $d1, $d2 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'insightweb_ga4_rekey_done' );
delete_option( 'insightweb_ga4_rekey_after' );

echo $fail ? "$fail failed\n" : "all ok\n";
exit( $fail ? 1 : 0 );
