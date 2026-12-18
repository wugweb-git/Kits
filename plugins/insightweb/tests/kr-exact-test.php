<?php
/**
 * Keyword Rank, review findings 2, 4, 5 and 6, with no WordPress:
 *  - every sub-score in the model path is exact (integer arithmetic) and rounds half up, the same on every PHP version; demand is
 *    the one float (a logarithm), with a stated tie rule: floor(v + 0.5 + 1e-9);
 *  - the old flat score functions are byte-identical (a golden table taken before the change);
 *  - an undated volume is excluded AND leaves the reason volume_undated with its source (the helper returns it, the store records it);
 *  - negative impressions and negative volume are rejected with a reason, never clamped;
 *  - Search Console failed and no position (live check ok): Opportunity is Not applicable (the oracle's gsc-failed-c5-trends); live check failed and no position: Missing;
 *  - the owner's rule (18 Dec 2026, Search Console Help 7042828): a Search Console position counts over a failed live check (O scored); no Search Console position and a failed live check: O Missing;
 *  - no sub-score can overflow or throw, whatever the size of the input (5 million, 50 million, PHP_INT_MAX).
 *
 * Usage: php plugins/insightweb/tests/kr-exact-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
foreach ( array( 'add_action' => null, '__' => null, 'apply_filters' => null ) as $fn => $_ ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '( $a = null, $b = null ) { return $b ?? $a; }' );
	}
}
function insightweb_si_now() {
	return '2026-12-18 10:00:00';
}
foreach ( array( 'score', 'score-model', 'score-inputs', 'score-store', 'volume' ) as $f ) {
	require_once dirname( __DIR__ ) . '/includes/functions/' . $f . '.php';
}
$ok  = 0;
$bad = 0;
function ex( bool $c, string $w ): void {
	global $ok, $bad;
	if ( $c ) {
		++$ok;
		return;
	}
	++$bad;
	echo "FAIL: {$w}\n";
}
$av    = array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
$curve = array( 1 => 0.3, 7 => 0.5, 12 => 0.04, 40 => 0.01 );
$sig   = function ( array $over ) use ( $av, $curve ) {
	return insightweb_si_kr_signals( $over + array( 'pos' => 7.0, 'pos_from' => 'search_console', 'impr' => 400, 'clicks' => 57, 'growth' => null, 'trends' => null, 'volume' => null, 'curve' => $curve, 'avail' => $av ) );
};
$val = function ( array $s, string $k ) {
	return $s['signals'][ $k ]['value'];
};

// 1. Exact ties, half up.
ex( 29 === $val( $sig( array() ), 'E' ), 'engagement: 57 clicks / 400 impressions against an expected 0.5 is exactly 28.5 and gives 29 (float round gave 28)' );
ex( 100 === $val( $sig( array( 'clicks' => 400 ) ), 'E' ), 'engagement: capped at 100' );
ex( 50 === $val( $sig( array( 'pos' => 12.0, 'impr' => 1000, 'clicks' => 20 ) ), 'E' ), 'engagement: 2% against 4% is 50' );
ex( 13 === $val( $sig( array( 'pos' => 12.0, 'impr' => 1000, 'clicks' => 5 ) ), 'E' ), 'engagement: 0.5% against 4% is 12.5 and gives 13' );
ex( 1 === $val( $sig( array( 'growth' => 0.025, 'trends' => null ) ), 'M' ), 'growth 0.025 against the cap 5.0 is exactly 0.5 and gives 1' );
ex( 12 === $val( $sig( array( 'growth' => 0.575 ) ), 'M' ), 'growth 0.575 is exactly 11.5 and gives 12' );
ex( 20 === $val( $sig( array( 'growth' => 1.0 ) ), 'M' ), 'growth 1.0 is 20' );
ex( 100 === $val( $sig( array( 'growth' => 9.0 ) ), 'M' ), 'growth over the cap is 100' );
ex( 13 === $val( $sig( array( 'growth' => null, 'trends' => 12.5 ) ), 'M' ), 'Trends 12.5 against the cap 100 is exactly 12.5 and gives 13' );
ex( 1 === $val( $sig( array( 'growth' => null, 'trends' => 0.5 ) ), 'M' ), 'Trends 0.5 is exactly 0.5 and gives 1' );
ex( 28 === $val( $sig( array( 'growth' => null, 'trends' => 28 ) ), 'M' ), 'Trends 28 is 28' );
// Opportunity: the 20-50 ramp and the 50+ ramp.
$o = fn( float $p ) => $val( $sig( array( 'pos' => $p, 'impr' => 400, 'clicks' => 0 ) ), 'O' );
ex( 29 === $o( 52.5 ) && 26 === $o( 57.5 ), 'opportunity: 52.5 is exactly 28.5 (29) and 57.5 exactly 25.5 (26)' );
ex( 30 === $o( 50.0 ) && 98 === $o( 20.9 ) && 88 === $o( 25.0 ) && 42 === $o( 45.0 ) && 0 === $o( 100.0 ) && 0 === $o( 150.0 ), 'opportunity: 50, 20.9, 25, 45, 100 and 150' );
ex( 20 === $o( 3.0 ) && 70 === $o( 4.0 ) && 70 === $o( 5.0 ) && 100 === $o( 5.1 ) && 100 === $o( 20.0 ), 'opportunity: the top-3, 70 and 100 bands' );
// Demand: the one float. The tie rule is floor(v + 0.5 + 1e-9), clamped.
$d = fn( float $t ) => $val( insightweb_si_kr_signals( array( 'pos' => null, 'impr' => null, 'clicks' => null, 'volume' => $t, 'curve' => array(), 'avail' => $av ) ), 'D' );
ex( 100 === $d( 5000.0 ) && 100 === $d( 90000.0 ) && 8 === $d( 1.0 ) && 54 === $d( 100.0 ), 'demand: 1, 100, 5000 and above the cap' );

// 2. The flat score functions are byte-identical to what they were (golden table taken before this change).
$gold = array( 'opp' => array( '52.5' => 29, '57.5' => 26, '45' => 42, '25' => 88, '51' => 29, '70' => 18, '75' => 15, '100' => 0, '20.9' => 98, '3' => 20, '4' => 70, '12' => 100, '21' => 98, '50' => 30 ) );
$all  = true;
foreach ( $gold['opp'] as $p => $want ) {
	$all = $all && $want === insightweb_si_score_opportunity( (float) $p );
}
ex( $all, 'flat opportunity: unchanged for 14 positions' );
ex( 100 === insightweb_si_score_engagement( 57, 400 ) && 100 === insightweb_si_score_engagement( 10, 100 ) && 0 === insightweb_si_score_engagement( 0, 10 ) && 1 === insightweb_si_score_engagement( 1, 1000 ), 'flat engagement: unchanged' );
ex( 1 === insightweb_si_score_momentum( 0.025, null ) && 20 === insightweb_si_score_momentum( 1.0, null ) && 50 === insightweb_si_score_momentum( 2.5, null ) && 100 === insightweb_si_score_momentum( 6.0, null ) && 5 === insightweb_si_score_momentum( null, 5 ) && 28 === insightweb_si_score_momentum( null, 28 ) && 100 === insightweb_si_score_momentum( null, 150 ), 'flat momentum: unchanged' );
ex( 8 === insightweb_si_score_demand( 1, 0 ) && 54 === insightweb_si_score_demand( 100, 0 ) && 100 === insightweb_si_score_demand( 5000, 0 ), 'flat demand: unchanged' );

// 3. Negative impressions and volume are rejected with a reason, never clamped.
$s = $sig( array( 'impr' => -5, 'clicks' => 0 ) );
ex( 'missing' === $s['signals']['D']['state'] && array( 'impr28', 'impr_negative', 'search_console' ) === array_values( $s['rejected'][0] ), 'negative impressions: rejected (impr_negative, search_console); demand is Missing, not a measured 0' );
ex( 'missing' === $s['signals']['E']['state'], 'negative impressions: engagement is Missing too' );
$s = $sig( array( 'impr' => null, 'clicks' => null, 'volume' => -10.0 ) );
ex( 'missing' === $s['signals']['D']['state'] && 1 === count( $s['rejected'] ) && 'volume28' === $s['rejected'][0]['field'] && 'volume_negative' === $s['rejected'][0]['reason'], 'negative volume: rejected (volume_negative); demand is Missing, not a measured 0' );
$s = $sig( array( 'impr' => 100, 'clicks' => 1, 'volume' => -10.0 ) );
ex( 'scored' === $s['signals']['D']['state'] && 1 === count( $s['rejected'] ), 'negative volume with impressions: demand comes from the impressions, the volume is rejected' );
$s = $sig( array( 'impr' => -1, 'clicks' => -1 ) );
ex( 2 === count( $s['rejected'] ), 'negative impressions and clicks: both rejected, each with its reason' );
$s = $sig( array( 'impr' => 0, 'clicks' => 0, 'volume' => 0.0 ) );
ex( array() === $s['rejected'] && 'scored' === $s['signals']['D']['state'], 'a zero is a zero: no rejection, a measured 0 on a connected Search Console' );

// 4. No position: Opportunity is Missing when the live check failed, Not applicable when it worked and found none, whatever Search Console
// did (the oracle's cell gsc-failed-c5-trends: Search Console failed, live check ok, no position = na). Recorded in KR-C5.
$f = array( 'gsc' => 'failed', 'live' => 'ok', 'trends' => 'ok', 'volume' => true );
$s = insightweb_si_kr_signals( array( 'pos' => null, 'impr' => null, 'clicks' => null, 'volume' => 50.0, 'curve' => array(), 'avail' => $f ) );
ex( 'na' === $s['signals']['O']['state'] && 'KR-C5' === $s['cohort'], 'Search Console failed, live check ok, no position: Opportunity Not applicable (the oracle cell), cohort KR-C5' );
$f2 = array( 'gsc' => 'failed', 'live' => 'failed', 'trends' => 'ok', 'volume' => true );
$s2 = insightweb_si_kr_signals( array( 'pos' => null, 'impr' => null, 'clicks' => null, 'volume' => 50.0, 'curve' => array(), 'avail' => $f2 ) );
ex( 'missing' === $s2['signals']['O']['state'] && 'KR-C5' === $s2['cohort'], 'Search Console and the live check both failed, no position: Opportunity Missing, cohort KR-C5' );
$m = insightweb_si_kr_model( null, $s2['signals'], 55 );
$c = insightweb_si_kr_store_columns( $m, $s2, array() );
ex( 'KR-C5' === $c['kr_cohort'] && 'missing' === $c['kr_state_o'], 'the store records the truth: cohort KR-C5, Opportunity Missing (no weight in KR-C5, so the score and coverage are not touched)' );
$a = insightweb_si_kr_signals( array( 'pos' => null, 'impr' => null, 'clicks' => null, 'volume' => 50.0, 'curve' => array(), 'avail' => $av ) );
ex( 'na' === $a['signals']['O']['state'] && 'na' === insightweb_si_kr_store_columns( insightweb_si_kr_model( null, $a['signals'], 55 ), $a, array() )['kr_state_o'], 'nothing failed and no position: Not applicable, stored as such' );
$m1 = insightweb_si_kr_model( null, $s2['signals'], 55 );
$m2 = insightweb_si_kr_model( null, $a['signals'], 55 );
ex( $m1['score'] === $m2['score'] && $m1['coverage'] === $m2['coverage'], 'in KR-C5 a Missing O changes neither the score nor the coverage' );

// The owner's rule for the position source (18 Dec 2026): Search Console's own position is the stronger reading, so a failed live check
// cannot void it. Named test: test_search_console_position_counts_over_a_failed_live_check.
$lf = array( 'gsc' => 'connected', 'live' => 'failed', 'trends' => 'ok', 'volume' => true );
$r  = insightweb_si_kr_signals( array( 'pos' => 7.4, 'pos_from' => 'search_console', 'impr' => 100, 'clicks' => 4, 'volume' => null, 'curve' => $curve, 'avail' => $lf ) );
ex( 'scored' === $r['signals']['O']['state'] && 100 === $r['signals']['O']['value'], 'Search Console position present, live check failed: Opportunity is scored from the Search Console position' );
$r = insightweb_si_kr_signals( array( 'pos' => null, 'pos_from' => null, 'impr' => 100, 'clicks' => 4, 'volume' => null, 'curve' => $curve, 'avail' => $lf ) );
ex( 'missing' === $r['signals']['O']['state'], 'no Search Console position and the live check failed: Opportunity is Missing' );
$r = insightweb_si_kr_signals( array( 'pos' => 7.4, 'pos_from' => 'live', 'impr' => 100, 'clicks' => 4, 'volume' => null, 'curve' => $curve, 'avail' => $lf ) );
ex( 'missing' === $r['signals']['O']['state'], 'a position that came from the live check, with the live check failed: Opportunity is Missing' );

// 4b. No sub-score overflows or throws, at any size. Engagement crashed (TypeError) for about 46-92 million clicks before this guard.
$big = function ( int $clicks, int $impr, float $pos = 7.0 ) use ( $sig ) {
	return $sig( array( 'pos' => $pos, 'impr' => $impr, 'clicks' => $clicks ) );
};
foreach ( array( array( 5000000, 20000000, 50 ), array( 46000000, 184000000, 50 ), array( 50000000, 200000000, 50 ), array( 90000000, 360000000, 50 ), array( 92000000, 92000000, 100 ), array( PHP_INT_MAX, PHP_INT_MAX, 100 ), array( PHP_INT_MAX >> 1, PHP_INT_MAX, 100 ), array( 1, PHP_INT_MAX, 0 ) ) as $t ) {
	try {
		$g = $big( $t[0], $t[1] );
		ex( 'scored' === $g['signals']['E']['state'] && $t[2] === $g['signals']['E']['value'], "engagement at {$t[0]} clicks of {$t[1]} impressions (expected 0.5, so {$t[2]}): " . var_export( $g['signals']['E'], true ) );
	} catch ( Throwable $x ) {
		ex( false, "engagement at {$t[0]} clicks of {$t[1]} impressions threw " . get_class( $x ) . ': ' . $x->getMessage() );
	}
}
foreach ( array( 'growth' => array( 1.0e300, PHP_INT_MAX, 1.0e19, 4.0e9 ), 'trends' => array( 1.0e300, PHP_INT_MAX, 1.0e19, 4.0e9 ) ) as $k => $vals ) {
	foreach ( $vals as $v ) {
		try {
			$g = $sig( array( $k => $v ) );
			ex( 100 === $g['signals']['M']['value'], "{$k} at " . var_export( $v, true ) . ' is capped at 100' );
		} catch ( Throwable $x ) {
			ex( false, "{$k} at " . var_export( $v, true ) . ' threw ' . get_class( $x ) );
		}
	}
}
foreach ( array( 1.0e18, 1.0e300, 9.0e15, 5.0e9 ) as $v ) {
	try {
		$g = $sig( array( 'pos' => $v, 'impr' => 400, 'clicks' => 0 ) );
		ex( 0 === $g['signals']['O']['value'], 'opportunity at position ' . var_export( $v, true ) . ' is 0' );
	} catch ( Throwable $x ) {
		ex( false, 'opportunity at position ' . var_export( $v, true ) . ' threw ' . get_class( $x ) );
	}
}
foreach ( array( PHP_INT_MAX, 1.0e300 ) as $v ) {
	try {
		$g = $sig( array( 'impr' => PHP_INT_MAX, 'clicks' => 0, 'volume' => (float) $v ) );
		ex( 100 === $g['signals']['D']['value'], 'demand at ' . var_export( $v, true ) . ' is 100' );
	} catch ( Throwable $x ) {
		ex( false, 'demand at ' . var_export( $v, true ) . ' threw ' . get_class( $x ) );
	}
}

// 5. Undated volume: excluded, with its reason and source.
$obs = array( array( 'src' => 'kp', 'd' => '', 'value' => 900.0 ), array( 'src' => 'glimpse', 'd' => '2026-11-01', 'value' => 300.0 ), array( 'src' => 'glimpse', 'd' => 'not a date', 'value' => 50.0 ), array( 'src' => 'bing', 'd' => '', 'value' => 70.0 ) );
ex( function_exists( 'insightweb_si_volume_pick' ), 'the helper returns the excluded figures alongside the pick' );
$r = insightweb_si_volume_pick( $obs );
ex( 'glimpse' === $r['pick']['source'] && abs( $r['pick']['volume_28d'] - 300 * 28 / 30 ) < 1e-9, 'pick: the dated figure wins' );
ex( 2 === count( $r['excluded'] ) && 'volume_undated' === $r['excluded'][0]['reason'] && 'kp' === $r['excluded'][0]['src'] && 'glimpse' === $r['excluded'][1]['src'], 'excluded: both undated figures, each with reason volume_undated and its source (Bing is not a volume source, so it is not listed)' );
ex( insightweb_si_volume_28d( $obs ) === $r['pick'], 'insightweb_si_volume_28d() returns what it always did' );
$r2 = insightweb_si_volume_pick( array( array( 'src' => 'kp', 'd' => '', 'value' => 900.0 ) ) );
ex( null === $r2['pick'] && 1 === count( $r2['excluded'] ) && null === insightweb_si_volume_28d( array( array( 'src' => 'kp', 'd' => '', 'value' => 900.0 ) ) ), 'only an undated figure: no pick (Missing), and the reason is kept' );
$m = insightweb_si_kr_model( null, $a['signals'], 55 );
$c = insightweb_si_kr_store_columns( $m, $a, array( 'volume_excluded' => $r['excluded'] ) );
ex( 'volume28:volume_undated:kp,glimpse' === $c['kr_reject'], 'the store records it: ' . var_export( $c['kr_reject'], true ) );
$c = insightweb_si_kr_store_columns( $m, $sig( array( 'clicks' => -1 ) ), array( 'volume_excluded' => $r['excluded'] ) );
ex( 'clicks28:clicks_negative; volume28:volume_undated:kp,glimpse' === $c['kr_reject'], 'the store records a clicks rejection and the undated volume together' );
$c = insightweb_si_kr_store_columns( $m, $a, array() );
ex( null === $c['kr_reject'], 'nothing rejected: NULL' );

echo $bad ? "kr-exact: {$bad} FAIL, {$ok} ok\n" : "kr-exact: ok={$ok} FAIL=0\n";
exit( $bad ? 1 : 0 );
