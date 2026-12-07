<?php
/**
 * The daily recommendations job, pure parts only (no WordPress, no database): the Opportunity Intelligence keys stored
 * with each observation (with the rules' decision kept apart), the sources the rules need, the freshness of each source,
 * when an attempt may be complete, and the run's id and window. What needs WordPress (storing, accepting, the owner's
 * decision surviving a run, the check and the review on the database) is in tests/rec-store-wp-test.php.
 *
 * Usage: php plugins/insightweb/tests/rec-daily-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}
if ( ! function_exists( '__' ) ) {
	function __( $s, $d = '' ) {
		return $s;
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter() {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value = null ) {
		return $value;
	}
}
require_once __DIR__ . '/../includes/functions/rec-sources.php';
require_once __DIR__ . '/../includes/functions/recommendation-log.php';
require_once __DIR__ . '/../includes/functions/recommendations.php';

$rd_fail = 0;
function rd_chk( $ok, $what ) {
	global $rd_fail;
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n";
	$rd_fail += $ok ? 0 : 1;
}

// Opportunity Intelligence: only the keys an item carries are stored, and the rules' decision is kept as rule_decision.
$item = array(
	'id'          => 'aaaaaaaaaaaa',
	'title'       => 'Term',
	'decision'    => 'monitor',
	'trigger'     => 12.0,
	'pattern'     => 'traffic_up_quality_down',
	'interpretation' => 'Visits rose.',
	'counter_signals' => array( 'a site change' ),
);
$oi   = insightweb_rec_oi_of( $item );
rd_chk( 12.0 === $oi['trigger'] && 'traffic_up_quality_down' === $oi['pattern'], 'the Opportunity Intelligence keys an item carries are stored with its observation' );
rd_chk( 'monitor' === $oi['rule_decision'] && ! array_key_exists( 'decision', $oi ), 'the rules decision is stored as rule_decision, never as the owner decision' );
rd_chk( ! array_key_exists( 'title', $oi ) && ! array_key_exists( 'hold_reason', $oi ), 'keys the item does not carry, and non-OI keys, are not invented or copied' );
rd_chk( array() === insightweb_rec_oi_of( array( 'id' => 'x' ) ), 'an item with no Opportunity Intelligence keys stores an empty set' );

// The sources the rules need: every source named in the registry.
$needed = insightweb_rec_needed_sources();
rd_chk( in_array( 'search_console', $needed, true ) && in_array( 'redirects', $needed, true ) && in_array( 'volume', $needed, true ), 'the sources the rules need include Search Console, redirects and volume' );
rd_chk( count( $needed ) === count( array_unique( $needed ) ), 'each needed source is listed once' );

// Freshness from the raw source states: two raw sources can feed one engine source, and both must be fresh.
$fresh = insightweb_rec_daily_fresh_map(
	array(
		'gsc'           => array( 'state' => 'ok', 'fresh' => false ),
		'crawl_inside'  => array( 'state' => 'ok', 'fresh' => true ),
		'crawl_outside' => array( 'state' => 'ok', 'fresh' => false ),
		'bing_kw'       => 'not_installed',
		'unknown_key'   => 'ok',
	)
);
rd_chk( false === $fresh['search_console'] && false === $fresh['crawler_access'] && true === $fresh['volume'], 'freshness: a stale source is not fresh, a bare state counts as fresh, unknown keys are ignored' );
rd_chk( ! isset( $fresh['unknown_key'] ), 'a source the engine does not use gets no freshness' );

// Whether an attempt can be complete.
$all_ok = array( 'search_console' => 'ok', 'redirects' => 'ok', 'volume' => 'ok', 'rising' => 'ok' );
$fresh_all = array( 'search_console' => true, 'redirects' => true, 'volume' => true, 'rising' => true );
$need      = array( 'search_console', 'redirects', 'volume', 'rising' );
rd_chk( 'complete' === insightweb_rec_attempt_status( $all_ok, $fresh_all, $need ), 'every needed source ok and fresh: the attempt is complete' );
rd_chk( 'failed' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'volume' => 'not_yet' ) ), $fresh_all, $need ), 'a needed source with no data yet: the attempt is failed' );
rd_chk( 'failed' === insightweb_rec_attempt_status( $all_ok, array_merge( $fresh_all, array( 'search_console' => false ) ), $need ), 'a needed source that is late (not fresh): the attempt is failed' );
rd_chk( 'failed' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'redirects' => 'failed' ) ), $fresh_all, $need ), 'a needed source that failed: the attempt is failed' );
rd_chk( 'complete' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'volume' => 'not_installed' ) ), array_merge( $fresh_all, array( 'volume' => false ) ), $need ), 'a source that is not installed is not needed: the attempt can be complete' );
rd_chk( 'complete' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'rising' => 'switched_off' ) ), $fresh_all, $need ), 'a source that is switched off is not needed: the attempt can be complete' );
rd_chk( 'failed' === insightweb_rec_attempt_status( array(), array(), $need ), 'no states at all: the attempt is failed, never complete by default' );

// The run's id and its window: the rule set version and the end date of the 28-day window (yesterday).
rd_chk( 'v1:2026-12-06' === insightweb_rec_run_id( 1, '2026-12-06' ), 'the run id is the rule set version and the window end date' );
$w = insightweb_rec_window( '2026-12-07' );
rd_chk( '2026-12-06' === $w['to'] && '2026-11-09' === $w['from'], 'the window ends yesterday and runs 28 days' );

echo $rd_fail ? "$rd_fail failed\n" : "all ok\n";
if ( isset( $GLOBALS['iw_fail'] ) ) {
	$GLOBALS['iw_fail'] += $rd_fail;
} else {
	exit( $rd_fail ? 1 : 0 );
}
