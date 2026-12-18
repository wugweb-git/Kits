<?php
/**
 * Plugin Check, prepared SQL: the recommendation list, the data-depth counts and the Search Console window sums run the same
 * statements as before, now written as whole literals. Each result is compared with an independent query written in this file.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes the insightweb_rec_* tables and gsc/ga4/clarity day rows of 2031.
 * Run with wp eval-file on a throwaway install with InsightWeb active:
 *
 *   wp eval-file plugins/insightweb/tests/sql-literal-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.Security.EscapeOutput, WordPress.DB, PluginCheck.Security.DirectDB -- a command-line test runner.

if ( ! defined( 'ABSPATH' ) || ! function_exists( 'add_filter' ) ) {
	fwrite( STDERR, "Run with wp eval-file, on a throwaway install.\n" );
	exit( 1 );
}
$dir = defined( 'INSIGHTWEB_DIR' ) ? INSIGHTWEB_DIR : dirname( __DIR__ ) . '/';
require_once $dir . 'includes/functions/recommendation-log.php';
require_once $dir . 'includes/functions/rec-patterns.php';

$fail = 0;
$ok   = function ( $cond, $name ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $name . "\n";
	if ( ! $cond ) {
		++$fail;
	}
};

global $wpdb;
insightweb_si_install();
foreach ( array( 'rec_links', 'rec_history', 'rec_observations', 'rec_attempts', 'rec_issues' ) as $t ) {
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', insightweb_si_table( $t ) ) );
}
$obs = insightweb_si_table( 'obs' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE d BETWEEN '2031-01-01' AND '2031-12-31'", $obs ) );

// 1. The recommendation list, every filter combination, in the same order as an independent query.
$items = array(
	array( 'id' => 'a00000000001', 'type' => 'low-ctr', 'target' => '/a/', 'title' => 'A', 'place' => 'fix_first', 'impact' => 50, 'sources' => array( 'gsc' ) ),
	array( 'id' => 'a00000000002', 'type' => 'low-ctr', 'target' => '/b/', 'title' => 'B', 'place' => 'ranked', 'impact' => 70, 'sources' => array( 'gsc' ) ),
	array( 'id' => 'a00000000003', 'type' => 'striking', 'target' => 'term c', 'title' => 'C', 'place' => 'ranked', 'impact' => 10, 'sources' => array( 'gsc' ) ),
	array( 'id' => 'a00000000004', 'type' => 'striking', 'target' => 'term d', 'title' => 'D', 'place' => 'investigate', 'impact' => null, 'sources' => array( 'gsc' ) ),
);
insightweb_rec_store_attempt( 'v1:sqltest', $items, 'complete', 1, time() - 100 );
insightweb_rec_set_state( 'a00000000002', 'done', array( 'what' => 'Rewrote the title' ) );
$tbl  = insightweb_rec_table( 'issues' );
$ids  = function ( $rows ) {
	return array_map( function ( $r ) { return (string) $r['id']; }, $rows );
};
$want = function ( $where, $args ) use ( $wpdb, $tbl ) {
	$sql = 'SELECT id FROM %i' . $where . ' ORDER BY (priority IS NULL), priority DESC, impact DESC, id';
	return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( $sql, array_merge( array( $tbl ), $args ) ) ) );
};
$ok( count( $want( '', array() ) ) >= 4, 'the four items are stored' );
$ok( $ids( insightweb_rec_list() ) === $want( '', array() ), 'rec_list(): all, in the stored order' );
$ok( $ids( insightweb_rec_list( 'ranked' ) ) === $want( ' WHERE place = %s', array( 'ranked' ) ), 'rec_list(place): that place only' );
$ok( $ids( insightweb_rec_list( '', 'done' ) ) === $want( ' WHERE state = %s', array( 'done' ) ), 'rec_list(state): that state only' );
$ok( $ids( insightweb_rec_list( 'ranked', 'done' ) ) === $want( ' WHERE place = %s AND state = %s', array( 'ranked', 'done' ) ), 'rec_list(place, state): both' );
$ok( array( 'a00000000002' ) === $ids( insightweb_rec_list( 'ranked', 'done' ) ), 'rec_list(ranked, done) is the one done item' );
$ok( array() === insightweb_rec_list( 'investigate', 'done' ), 'rec_list with no match is empty' );

// 2. Data depth: distinct days per source in a range.
$put = function ( $src, $metric, $d, $page = '/p/', $txt = '' ) use ( $wpdb, $obs ) {
	$wpdb->insert( $obs, array( 'kw_id' => 0, 'page' => $page, 'page_key' => md5( $page ), 'src' => $src, 'metric' => $metric, 'period' => 'day', 'd' => $d, 'clicks' => 2, 'impr' => 20, 'pos' => 4.0, 'txt' => $txt, 'fetched' => '2031-12-31 00:00:00' ) );
};
foreach ( array( '2031-03-01', '2031-03-02', '2031-03-03' ) as $d ) {
	$put( 'gsc', 'p', $d );
	$put( 'gsc', 'p', $d, '/q/' ); // a second page the same day is still one day
}
$put( 'gsc', 'q', '2031-03-09', '/p/', 'a term' ); // another metric: not counted
$put( 'ga4', 'organic', '2031-03-01' );
$put( 'ga4', 'organic', '2031-03-04' );
$put( 'clarity', 'x', '2031-03-02' );
$days = insightweb_rec_oi_days( '2031-03-01', '2031-03-31' );
$ok( array( 'gsc' => 3, 'ga4' => 2, 'clarity' => 1 ) === $days, 'oi_days: distinct days per source (3, 2, 1)' );
$days = insightweb_rec_oi_days( '2031-03-02', '2031-03-03' );
$ok( array( 'gsc' => 2, 'ga4' => 0, 'clarity' => 1 ) === $days, 'oi_days: the range limits the days (2, 0, 1)' );
$days = insightweb_rec_oi_days( '2031-05-01', '2031-05-31' );
$ok( array( 'gsc' => 0, 'ga4' => 0, 'clarity' => 0 ) === $days, 'oi_days: an empty range counts zero' );

// 3. Search Console window sums: site-wide, one page, one term.
$put( 'gsc', 'q', '2031-04-01', '/p/', 'win term' );
$put( 'gsc', 'q', '2031-04-02', '/p/', 'win term' );
$put( 'gsc', 'q', '2031-04-02', '/p2/', 'other term' );
$put( 'gsc', 'p', '2031-04-01', '/win/' );
$put( 'gsc', 'p', '2031-04-02', '/win/' );
$put( 'gsc', 'p', '2031-04-02', '/else/' );
$win = array( 'from' => '2031-04-01', 'to' => '2031-04-30' );
$s   = insightweb_rec_window_sums( 'p', $win );
$ok( 2 === $s['days'] && 60 === $s['impr'] && 6 === $s['clicks'], 'window_sums(p): 2 days, 60 impressions, 6 clicks, site-wide' );
$ok( abs( $s['pos_x_impr'] - 240.0 ) < 0.001, 'window_sums(p): position times impressions' );
$s = insightweb_rec_window_sums( 'p', $win, ' AND page_key = %s', array( md5( '/win/' ) ) );
$ok( 2 === $s['days'] && 40 === $s['impr'] && 4 === $s['clicks'], 'window_sums(p, page_key): one page' );
$s = insightweb_rec_window_sums( 'q', $win, ' AND txt = %s', array( 'win term' ) );
$ok( 2 === $s['days'] && 40 === $s['impr'] && 4 === $s['clicks'], 'window_sums(q, txt): one term' );
$s = insightweb_rec_window_sums( 'q', $win );
$ok( 2 === $s['days'] && 60 === $s['impr'], 'window_sums(q): every term' );
$s = insightweb_rec_window_sums( 'p', array( 'from' => '2031-07-01', 'to' => '2031-07-31' ) );
$ok( 0 === $s['days'] && 0 === $s['impr'], 'window_sums: an empty window is zero' );

$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE d BETWEEN '2031-01-01' AND '2031-12-31'", $obs ) );
echo $fail ? "FAILED: $fail\n" : "All ok\n";
