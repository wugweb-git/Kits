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
rd_chk( 'partial' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'volume' => 'not_yet' ) ), $fresh_all, $need ), 'a needed source with no data yet, Search Console ok: the attempt is partial' );
rd_chk( 'failed' === insightweb_rec_attempt_status( $all_ok, array_merge( $fresh_all, array( 'search_console' => false ) ), $need ), 'Search Console late (not fresh): the attempt is failed' );
rd_chk( 'partial' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'redirects' => 'failed' ) ), $fresh_all, $need ), 'an optional source that failed, Search Console ok: the attempt is partial' );
rd_chk( 'failed' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'search_console' => 'failed' ) ), $fresh_all, $need ), 'Search Console failed: the attempt is failed' );
rd_chk( 'failed' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'search_console' => 'not_installed' ) ), $fresh_all, $need ), 'a site with no Search Console: the attempt is failed, never partial' );
rd_chk( 'complete' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'volume' => 'not_installed' ) ), array_merge( $fresh_all, array( 'volume' => false ) ), $need ), 'a source that is not installed is not needed: the attempt can be complete' );
rd_chk( 'complete' === insightweb_rec_attempt_status( array_merge( $all_ok, array( 'rising' => 'switched_off' ) ), $fresh_all, $need ), 'a source that is switched off is not needed: the attempt can be complete' );
rd_chk( 'failed' === insightweb_rec_attempt_status( array(), array(), $need ), 'no states at all: the attempt is failed, never complete by default' );

// Each rule is judged on its own sources (B1): evaluated when every source it names is not installed, switched off, or
// ok and fresh.
$reg   = insightweb_rec_registry();
$st    = array( 'search_console' => 'ok', 'bing_crawl' => 'failed', 'clarity' => 'switched_off', 'url_inspection' => 'ok', 'redirects' => 'not_yet' );
$fr    = array( 'search_console' => true, 'bing_crawl' => true, 'clarity' => false, 'url_inspection' => false );
$eval  = insightweb_rec_rule_eval( $st, $fr, $reg );
rd_chk( true === ( $eval['striking'] ?? null ), 'rule eval: striking (Search Console ok and fresh) is evaluated' );
rd_chk( false === ( $eval['bing-crawl'] ?? null ), 'rule eval: bing-crawl (its source failed) is not evaluated' );
rd_chk( true === ( $eval['clarity-flag'] ?? null ), 'rule eval: clarity-flag (its source switched off) is evaluated, with no items' );
rd_chk( false === ( $eval['not-indexed'] ?? null ), 'rule eval: not-indexed (its source late) is not evaluated' );
rd_chk( false === ( $eval['duplicate'] ?? null ), 'rule eval: duplicate (one of its two sources has no data yet) is not evaluated' );
rd_chk( false === ( $eval['gap'] ?? null ), 'rule eval: a rule whose source has no state at all is not evaluated' );
rd_chk( array_keys( $reg ) === array_keys( $eval ), 'rule eval: one entry per rule in the registry, in its order' );
rd_chk( 'partial' === insightweb_rec_attempt_status( $st, $fr, insightweb_rec_needed_sources() ), 'the same states: Search Console ok, bing crawl failed, the attempt is partial' );

// The per-rule map is kept per attempt in one option, the latest 60 attempts, the oldest pruned (pure part).
$log = array();
for ( $i = 1; $i <= 61; $i++ ) {
	$log = insightweb_rec_attempt_rules_add( $log, 'v1:2026-12-06@' . ( 1000 + $i ), array( 'striking' => true ), array( 'not-indexed' => $i ) );
}
rd_chk( 60 === count( $log ), 'attempt rules: 61 writes keep 60 attempts' );
rd_chk( ! isset( $log['v1:2026-12-06@1001'] ) && isset( $log['v1:2026-12-06@1061'] ), 'attempt rules: the first attempt is pruned, the latest kept' );
rd_chk( array( 'striking' => true ) === $log['v1:2026-12-06@1061']['rules'] && array( 'not-indexed' => 61 ) === $log['v1:2026-12-06@1061']['cut'], 'attempt rules: each entry keeps the rule map and the cut counts' );
$again = insightweb_rec_attempt_rules_add( $log, 'v1:2026-12-06@1030', array( 'striking' => false ), array() );
rd_chk( 60 === count( $again ) && false === $again['v1:2026-12-06@1030']['rules']['striking'] && 'v1:2026-12-06@1030' === array_key_last( $again ), 'attempt rules: writing an attempt again replaces it and makes it the latest' );

// Why each source stopped a rule today, kept for the screen: late for ok but not fresh, else the state.
$why_want = array( 'bing_crawl' => 'failed', 'url_inspection' => 'late', 'redirects' => 'not_yet' );
$why_got  = array_intersect_key( insightweb_rec_source_why( insightweb_rec_needed_sources(), $st, $fr ), array_flip( array( 'bing_crawl', 'url_inspection', 'redirects', 'search_console', 'clarity' ) ) );
ksort( $why_want );
ksort( $why_got );
rd_chk( $why_want === $why_got, 'source why: failed, late and no data yet are named; working and stopped sources are not' );
$ex = insightweb_rec_attempt_rules_add( array(), 'a@1', array( 'bing-crawl' => false ), array(), 60, array( 'why' => array( 'bing_crawl' => 'failed' ), 'per_rule' => 100, 'other' => 1 ) );
rd_chk( array( 'bing_crawl' => 'failed' ) === $ex['a@1']['why'] && 100 === $ex['a@1']['per_rule'] && ! isset( $ex['a@1']['other'] ), 'attempt rules: why and the quota are kept with the map, nothing else' );

// Accepted attempts: complete and partial are both accepted; the latest per run wins; failed never.
$acc = insightweb_rec_accepted_attempts(
	array(
		array( 'attempt_id' => 'r1@1', 'run_id' => 'r1', 'status' => 'complete', 'ran_at' => 1 ),
		array( 'attempt_id' => 'r1@2', 'run_id' => 'r1', 'status' => 'partial', 'ran_at' => 2 ),
		array( 'attempt_id' => 'r2@1', 'run_id' => 'r2', 'status' => 'failed', 'ran_at' => 1 ),
	)
);
rd_chk( array( 'r1' => 'r1@2' ) === $acc, 'a partial attempt can be the accepted one; a failed one never' );

// Expiry for one issue, per rule (G1): decided by the issue's own id, not by how many items the quota cut.
rd_chk( 'no-longer-applies' === insightweb_rec_rule_expiry( false, true, false ), 'expiry: absent, rule judged, its id not cut: no longer applies' );
rd_chk( 'not-evaluated' === insightweb_rec_rule_expiry( false, false, false ), 'expiry: absent, rule not judged today: flagged, kept' );
rd_chk( 'keep' === insightweb_rec_rule_expiry( false, true, true ), 'expiry: its id was found but cut by the quota: kept, not flagged' );
rd_chk( 'keep' === insightweb_rec_rule_expiry( true, false, false ), 'expiry: present: kept' );

// G2: a source never connected is stopped, like switched off: its rule is judged (no items) and the run can be complete.
$g2_st = array( 'search_console' => 'ok', 'clarity' => 'not_connected' ) + array_fill_keys( insightweb_rec_needed_sources(), 'not_installed' );
$g2_st['search_console'] = 'ok';
$g2_st['clarity']        = 'not_connected';
$g2_fr = array( 'search_console' => true );
rd_chk( insightweb_rec_source_judged( 'clarity', $g2_st, $g2_fr ), 'G2: a source not connected counts as judged (stopped)' );
rd_chk( true === ( insightweb_rec_rule_eval( $g2_st, $g2_fr, $reg )['clarity-flag'] ?? null ), 'G2: the Clarity rule is judged when Clarity was never connected' );
rd_chk( 'complete' === insightweb_rec_attempt_status( $g2_st, $g2_fr, insightweb_rec_needed_sources() ), 'G2: Clarity never connected does not make every run partial' );
rd_chk( ! isset( insightweb_rec_source_why( insightweb_rec_needed_sources(), $g2_st, $g2_fr )['clarity'] ), 'G2: Clarity not connected is not listed as not judged' );
$g2_st['search_console'] = 'not_connected';
rd_chk( 'failed' === insightweb_rec_attempt_status( $g2_st, $g2_fr, insightweb_rec_needed_sources() ), 'G2: Search Console not connected still fails the attempt' );

// Urgent (11 Dec 2026): Bing and Rising failed, Clarity was never connected, everything else ok and fresh. The run must
// still be accepted as partial, every rule that needs no failed source is judged, and only the rules that need Bing or
// Rising are not evaluated. One broken optional source must never empty the whole list.
$ur_st = array(
	'search_console' => 'ok', 'url_inspection' => 'ok', 'crawler_access' => 'ok', 'pagespeed' => 'ok', 'redirects' => 'ok',
	'clarity' => 'not_connected', 'volume' => 'failed', 'rising' => 'failed', 'bing_crawl' => 'failed',
);
$ur_fr = array_fill_keys( array_keys( $ur_st ), true );
rd_chk( 'partial' === insightweb_rec_attempt_status( $ur_st, $ur_fr, insightweb_rec_needed_sources() ), 'urgent: Bing and Rising failed, Search Console ok: the attempt is partial, not failed' );
$ur_eval = insightweb_rec_rule_eval( $ur_st, $ur_fr, $reg );
$ur_bad  = array();
$ur_ok   = 0;
foreach ( $reg as $rule => $def ) {
	$needs_failed = (bool) array_intersect( (array) ( $def['sources'] ?? array() ), array( 'volume', 'rising', 'bing_crawl' ) );
	if ( ( ! $needs_failed ) !== ( $ur_eval[ $rule ] ?? null ) ) {
		$ur_bad[] = $rule;
	}
	$ur_ok += ! $needs_failed ? 1 : 0;
}
rd_chk( array() === $ur_bad, 'urgent: a rule is judged exactly when none of its sources failed (wrong: ' . implode( ',', $ur_bad ) . ')' );
rd_chk( $ur_ok > 0, 'urgent: the rules that need no failed source are still judged and kept in the run' );
rd_chk( true === ( $ur_eval['clarity-flag'] ?? null ), 'urgent: the Clarity rule is judged although Clarity was never connected (stopped, not failed)' );

// The run's id and its window: the rule set version and the end date of the 28-day window (yesterday).
rd_chk( 'v1:2026-12-06' === insightweb_rec_run_id( 1, '2026-12-06' ), 'the run id is the rule set version and the window end date' );
$w = insightweb_rec_window( '2026-12-07' );
rd_chk( '2026-12-04' === $w['to'] && '2026-11-07' === $w['from'], 'the window ends three days back (Search Console lag) and runs 28 days' );

echo $rd_fail ? "$rd_fail failed\n" : "all ok\n";
if ( isset( $GLOBALS['iw_fail'] ) ) {
	$GLOBALS['iw_fail'] += $rd_fail;
} else {
	exit( $rd_fail ? 1 : 0 );
}
