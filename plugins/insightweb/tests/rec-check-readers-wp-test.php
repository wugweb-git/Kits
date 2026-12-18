<?php
/**
 * The daily check job, for the rule types, on a WordPress install (bug 21): one done item per type, marked done 25 days
 * ago, with rows seeded in the after-window, and the job's verdict read back from the history. Negative items have no
 * evidence after done and must read unclear.
 *
 * RUN ON A THROWAWAY INSTALL ONLY. It writes the insightweb_rec_* tables, daily rows in the obs table, and two options
 * (the crawl runs). Do not run it on a site with data you keep, and not on staging or production:
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/rec-check-readers-wp-test.php
 *
 * It proves: gap helped when the term shows on any page; not-indexed helped when re-inspected after done; crawler-access
 * helped when a run after done covers the page; bing-crawl helped on 10 quiet days; clarity-flag helped on Clarity data
 * with no flag; pagespeed-flag helped when measured after done; and each run-dependent type reads unclear without a read
 * after done.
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
require_once $dir . 'includes/functions/rec-check.php';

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
$o = insightweb_si_table( 'obs' );
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE page LIKE '/wp-rd-%%' OR txt LIKE 'wp rd%%' OR src IN ('bing', 'inspect', 'clarity', 'psi')", $o ) );
delete_option( 'insightweb_crawl_inside' );

$now      = time();
$done_at = $now - 25 * DAY_IN_SECONDS;

// Write one row: page rows keyed by page, query rows by term, the rest by their address (or nothing for site-level).
$obs = function ( array $r ) use ( $wpdb, $o ) {
	$r += array( 'kw_id' => 0, 'page' => '', 'txt' => '', 'clicks' => null, 'impr' => null, 'pos' => null, 'value' => null, 'fetched' => gmdate( 'Y-m-d H:i:s' ) );
	$r['page_key'] = md5( '' !== $r['page'] ? $r['page'] : $r['txt'] . '|' . $r['metric'] );
	$wpdb->replace( $o, $r ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

// A done item, with its round moved back to the done time, so the check is due.
$item = function ( string $id, string $type, string $target ) use ( $wpdb, $done_at ) {
	insightweb_rec_store_attempt( 'v1:readers-' . $id, array( array( 'id' => $id, 'type' => $type, 'target' => $target, 'title' => $target, 'place' => 'fix_first', 'impact' => null, 'sources' => array( 'gsc' ) ) ), 'complete', 1, $done_at );
	insightweb_rec_set_state( $id, 'done', array( 'what' => 'set in the test' ) );
	$wpdb->query( $wpdb->prepare( "UPDATE %i SET at = %s WHERE issue_id = %s AND kind = 'round'", insightweb_rec_table( 'history' ), gmdate( 'Y-m-d H:i:s', $done_at ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

$wins  = insightweb_rec_check_windows( $done_at, insightweb_rec_check_days(), insightweb_rec_check_lag() );
$a_day = $wins['after']['from'];              // first day of the after-window
$a_end = $wins['after']['to'];
$after = function ( int $i ) use ( $a_day ) {
	return gmdate( 'Y-m-d', strtotime( $a_day . ' UTC' ) + $i * DAY_IN_SECONDS );
};

// Seeded rows, one set per type.
for ( $i = 0; $i < 12; $i++ ) { // gap: site query days in the after-window, with other terms
	$obs( array( 'src' => 'gsc', 'metric' => 'q', 'period' => 'day', 'd' => $after( $i ), 'txt' => 'wp rd other', 'clicks' => 1, 'impr' => 10, 'pos' => 5.0 ) );
}
$obs( array( 'src' => 'gsc', 'metric' => 'q', 'period' => 'day', 'd' => $a_day, 'txt' => 'wp rd term', 'clicks' => 1, 'impr' => 4, 'pos' => 6.0, 'page' => '/wp-rd-page/' ) );
$obs( array( 'src' => 'inspect', 'metric' => 'index', 'period' => 'state', 'd' => $a_day, 'page' => '/wp-rd-ni/', 'value' => 1.0, 'txt' => 'Submitted and indexed', 'fetched' => gmdate( 'Y-m-d H:i:s', $done_at + 5 * DAY_IN_SECONDS ) ) );
$obs( array( 'src' => 'inspect', 'metric' => 'index', 'period' => 'state', 'd' => $a_day, 'page' => '/wp-rd-ni-old/', 'value' => 1.0, 'txt' => 'Submitted and indexed', 'fetched' => gmdate( 'Y-m-d H:i:s', $done_at - 2 * DAY_IN_SECONDS ) ) );
for ( $i = 0; $i < 10; $i++ ) { // bing: ten quiet days in the after-window
	$obs( array( 'src' => 'bing', 'metric' => 'code-4xx', 'period' => 'day', 'd' => $after( $i ), 'value' => 0.0 ) );
}
$obs( array( 'src' => 'clarity', 'metric' => 'sessions', 'period' => 'day', 'd' => $a_day, 'page' => '/wp-rd-cl/', 'value' => 40.0 ) );
$obs( array( 'src' => 'psi', 'metric' => 'flag', 'period' => 'day', 'd' => $a_day, 'page' => '/wp-rd-ps/', 'value' => 0.0 ) );
$obs( array( 'src' => 'psi', 'metric' => 'score-mobile', 'period' => 'day', 'd' => $a_day, 'page' => '/wp-rd-ps/', 'value' => 92.0 ) );
$obs( array( 'src' => 'psi', 'metric' => 'flag', 'period' => 'day', 'd' => gmdate( 'Y-m-d', $done_at - 3 * DAY_IN_SECONDS ), 'page' => '/wp-rd-ps-old/', 'value' => 0.0 ) );
$obs( array( 'src' => 'clarity', 'metric' => 'sessions', 'period' => 'day', 'd' => gmdate( 'Y-m-d', $done_at - 3 * DAY_IN_SECONDS ), 'page' => '/wp-rd-cl-old/', 'value' => 40.0 ) );
// Crawl run after done that covers /wp-rd-cr/ (and not /wp-rd-cr-other/).
update_option( 'insightweb_crawl_inside', array( 'at' => $done_at + 5 * DAY_IN_SECONDS, 'checks' => array( array( 'url' => home_url( '/wp-rd-cr/' ), 'agent' => 'Googlebot', 'kind' => 'page', 'result' => 'ok', 'code' => 200, 'expected' => false ) ) ), false );

// Items: one positive per type, then three negatives with no evidence after done.
$item( '100000000001', 'gap', 'wp rd term' );
$item( '100000000002', 'not-indexed', '/wp-rd-ni/' );
$item( '100000000003', 'crawler-access', '/wp-rd-cr/' );
$item( '100000000004', 'bing-crawl', 'site' );
$item( '100000000005', 'clarity-flag', '/wp-rd-cl/' );
$item( '100000000006', 'pagespeed-flag', '/wp-rd-ps/' );
$item( '100000000007', 'not-indexed', '/wp-rd-ni-old/' );
$item( '100000000008', 'crawler-access', '/wp-rd-cr-other/' );
$item( '100000000009', 'pagespeed-flag', '/wp-rd-ps-old/' );

// Check the calibration: the rounds are 25 days old, so the job is due.
$ok( insightweb_rec_unix( (string) $wpdb->get_var( $wpdb->prepare( "SELECT at FROM %i WHERE issue_id = '100000000001' AND kind = 'round' LIMIT 1", insightweb_rec_table( 'history' ) ) ) ) === $done_at, 'premise: each round is dated 25 days ago' );

$checked = insightweb_rec_run_checks( $now, insightweb_rec_check_wait_days() );
$ok( 9 === $checked, 'the daily job checks all nine done items (got ' . $checked . ')' );

$result = array();
foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT issue_id, result FROM %i WHERE kind = 'check'", insightweb_rec_table( 'history' ) ), ARRAY_A ) as $r ) {
	$result[ $r['issue_id'] ] = $r['result'];
}
$want = array(
	'100000000001'  => 'helped',
	'100000000002'   => 'helped',
	'100000000003'   => 'helped',
	'100000000004' => 'helped',
	'100000000005'   => 'helped',
	'100000000006'   => 'helped',
	'100000000007'   => 'unclear',
	'100000000008'   => 'unclear',
	'100000000009'   => 'unclear',
);
foreach ( $want as $id => $verdict ) {
	$ok( isset( $result[ $id ] ) && $verdict === $result[ $id ], "$id: $verdict (" . ( $result[ $id ] ?? 'no check' ) . ')' );
}

// The three types that have no evidence in the after-window read unclear through the same path (the scorer's wording).
$ok( 'unclear' === insightweb_rec_check_eval( 'not-indexed', array(), array(), array( 'evaluated' => false ) )['result'], 'scorer: not evaluated is unclear' );

// Pinned: low-CTR, striking-distance and duplicate never reach the new readers (no 'evaluated' option is set for them).
foreach ( array( 'low-ctr', 'striking', 'duplicate' ) as $t ) {
	$in = insightweb_rec_check_inputs( $t, '/wp-rd-pin/', $wins, $done_at );
	$ok( ! array_key_exists( 'evaluated', $in['opts'] ), "$t: inputs unchanged (no reader option)" );
}

// Cleanup: the rows this test wrote.
$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE page LIKE '/wp-rd-%%' OR txt LIKE 'wp rd%%' OR src IN ('bing', 'inspect', 'clarity', 'psi')", $o ) );
delete_option( 'insightweb_crawl_inside' );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
echo 'EXIT-STATUS ' . ( $fail ? 1 : 0 ) . "\n";
