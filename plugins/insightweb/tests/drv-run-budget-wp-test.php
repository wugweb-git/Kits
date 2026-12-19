<?php
/**
 * The added-integration search runner (serp-drivers.php) keeps to a time budget a run: slow answers stop it cleanly, the
 * keywords not reached come first next run, and no error is recorded. HTTP is stubbed (a made-up key, no network); each
 * answer takes a measured pause. RUN ON A THROWAWAY INSTALL ONLY (it writes the driver state option):
 *   wp --path=/path/to/throwaway eval-file plugins/insightweb/tests/drv-run-budget-wp-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test.
if ( ! defined( 'ABSPATH' ) ) {
	exit( "Run via: wp eval-file <this file>\n" );
}
$fail = 0;
$ok   = function ( $c, $n ) use ( &$fail ) {
	echo ( $c ? 'ok   ' : 'FAIL ' ) . $n . "\n";
	$c || ++$fail;
};
if ( ! function_exists( 'insightweb_drv_fetch' ) ) {
	exit( "Drivers not loaded.\n" );
}
$terms = array();
for ( $i = 1; $i <= 30; $i++ ) {
	$terms[] = 'made up keyword ' . $i;
}
add_filter( 'insightweb_drv_terms', fn() => $terms );
delete_option( INSIGHTWEB_DRV_STATE );

$calls = array();
$pause = 1; // seconds an answer takes
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$calls, &$pause ) {
		if ( false === strpos( $url, 'openserp' ) ) {
			return $pre;
		}
		$calls[] = array( 'url' => $url, 'timeout' => (float) ( $args['timeout'] ?? 0 ), 'at' => microtime( true ) );
		sleep( $pause );
		// Part of the page only and no result of ours: the runner asks once more for each keyword.
		return array(
			'response' => array( 'code' => 200, 'message' => 'OK' ),
			'body'     => wp_json_encode( array( 'meta' => array( 'partial' => true ), 'results' => array( array( 'rank' => 1, 'url' => 'https://other.example/a' ) ) ) ),
			'headers'  => array( 'x-credits-remaining' => '50' ),
			'cookies'  => array(),
		);
	},
	10,
	3
);
$data = array( 'id' => 'custom-made-up', 'value' => 'made-up-key-not-real', 'kind' => 'openserp' );

// Without a budget: what one run costs (2 keywords a run, one retry each, then the balance call).
add_filter( 'insightweb_drv_run_budget', fn() => 0 );
$t0 = microtime( true );
insightweb_drv_fetch( 'openserp', $data );
$base = microtime( true ) - $t0;
echo 'info unbudgeted run: ' . count( $calls ) . ' calls, ' . round( $base, 1 ) . ' s with ' . $pause . ' s an answer (the host stops a run at its own limit; a live answer can take up to 45 s: up to ' . ( count( $calls ) * 45 ) . ' s)' . "\n";
remove_all_filters( 'insightweb_drv_run_budget' );

// With a 1.5 s budget: the run stops after the call that crosses it, with no error, and says why.
delete_option( INSIGHTWEB_DRV_STATE );
$calls = array();
add_filter( 'insightweb_drv_run_budget', fn() => 1.5 );
$t0  = microtime( true );
$r   = insightweb_drv_fetch( 'openserp', $data );
$dur = microtime( true ) - $t0;
echo 'info budgeted run: ' . count( $calls ) . ' calls, ' . round( $dur, 1 ) . " s\n";
$ok( ! is_wp_error( $r ), 'a run that runs out of time returns no error' );
$ok( count( $calls ) <= 2 && count( $calls ) >= 1 && $dur < 3.5, 'it stops starting calls once the budget is spent (' . count( $calls ) . ' calls)' );
$ok( $dur < $base, 'and takes less time than the unbudgeted run (' . round( $dur, 1 ) . ' < ' . round( $base, 1 ) . ' s)' );
foreach ( $calls as $c ) {
	$ok( $c['timeout'] > 0 && $c['timeout'] <= 45, 'each call keeps a timeout of 45 s or less (' . $c['timeout'] . ')' );
}
$st = insightweb_drv_state( 'openserp', 'custom-made-up' );
$searches = count( array_filter( $calls, fn( $c ) => false !== strpos( $c['url'], 'google/search' ) ) );
$ok( (int) $st['used'] === $searches, 'every call made is counted against the month (' . (int) $st['used'] . ' of ' . $searches . ' searches)' );
$ok( 0 === (int) $st['offset'] ? false : true, 'the keywords reached are marked done, so the next run starts after them (offset ' . (int) $st['offset'] . ')' );
$rep = insightweb_drv_report();
$ok( 'time' === ( $rep['reason'] ?? '' ), 'the run note says it stopped for time: ' . wp_json_encode( $rep ) );
$ok( false !== strpos( insightweb_drv_run_words( $rep ), 'time limit' ), 'and the run line says so in words: ' . insightweb_drv_run_words( $rep ) );

// Next run carries on with the next keyword (stub the first call to show which keyword is asked).
$seen = array();
remove_all_filters( 'insightweb_drv_run_budget' );
add_filter( 'insightweb_drv_run_budget', fn() => 1.5 );
$off = (int) $st['offset'];
add_filter(
	'pre_http_request',
	function ( $pre, $args, $url ) use ( &$seen ) {
		if ( false !== strpos( $url, 'openserp.org/v1/google/search' ) ) {
			parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $q );
			$seen[] = urldecode( (string) ( $q['text'] ?? '' ) );
		}
		return $pre;
	},
	5,
	3
);
$calls = array();
insightweb_drv_fetch( 'openserp', $data );
$ok( ( $seen[0] ?? '' ) === 'made up keyword ' . ( $off + 1 ), 'the next run starts at the next keyword, not again at the first (' . ( $seen[0] ?? 'none' ) . ')' );

delete_option( INSIGHTWEB_DRV_STATE );
echo $fail ? "drv-run-budget: FAIL={$fail}\n" : "drv-run-budget: all ok\n";
exit( $fail ? 1 : 0 );
