<?php
/**
 * Keyword Rank G6 (owner F3), with no WordPress: ONE eligibility rule for every "worth doing" decision. A keyword is eligible
 * when it has a valid score, coverage of 50% or more, and the unrounded score at or above the floor. Recommended use
 * (write-page, focus-page, exclude), the focus candidate and the REC-C1 striking rule all read it, so they cannot disagree.
 *
 * Usage: php plugins/insightweb/tests/kr-eligible-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}
foreach ( array( 'add_action' => null, '__' => null, 'apply_filters' => null, 'esc_html' => null ) as $fn => $_ ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '( $a = null, $b = null ) { return $b ?? $a; }' );
	}
}
function insightweb_si_now() {
	return '2026-12-18 10:00:00';
}
foreach ( array( 'DAY_IN_SECONDS' => 86400, 'MINUTE_IN_SECONDS' => 60 ) as $c => $v ) {
	if ( ! defined( $c ) ) {
		define( $c, $v );
	}
}
foreach ( array( 'add_filter' => null, 'get_transient' => false, 'set_transient' => true ) as $fn => $ret ) {
	if ( ! function_exists( $fn ) ) {
		eval( 'function ' . $fn . '() { return ' . var_export( $ret, true ) . '; }' );
	}
}
if ( ! function_exists( '_n' ) ) {
	function _n( $one, $many, $n ) {
		return 1 === (int) $n ? $one : $many;
	}
}
if ( ! function_exists( 'number_format_i18n' ) ) {
	function number_format_i18n( $n, $d = 0 ) {
		return number_format( (float) $n, (int) $d );
	}
}
foreach ( array( 'score', 'score-model', 'score-inputs', 'score-store', 'compute', 'rec-sources', 'recommendations', 'recommendation-log' ) as $f ) {
	require_once dirname( __DIR__ ) . '/includes/functions/' . $f . '.php';
}
if ( ! function_exists( 'insightweb_si_clarity_flagged' ) ) {
	function insightweb_si_clarity_flagged( array $m ): bool {
		return false;
	}
}

$ok  = 0;
$bad = 0;
function el( bool $c, string $w ): void {
	global $ok, $bad;
	if ( $c ) {
		++$ok;
		return;
	}
	++$bad;
	echo "FAIL: {$w}\n";
}

// The four states of a model result. coverage is a percent; at_floor is the unrounded test the model already made.
$E  = array( 'status' => 'scored', 'score' => 70, 'coverage' => 100.0, 'at_floor' => true ); // eligible
$BF = array( 'status' => 'scored', 'score' => 40, 'coverage' => 100.0, 'at_floor' => false ); // below the floor
$LC = array( 'status' => 'not_enough_data', 'score' => null, 'coverage' => 45.0, 'at_floor' => false ); // coverage under 50%
$NS = array( 'status' => 'not_enough_data', 'score' => null, 'coverage' => 0.0, 'at_floor' => false ); // no valid score
$ED = array( 'status' => 'scored', 'score' => 55, 'coverage' => 50.0, 'at_floor' => true ); // exactly 50% is scored; at the floor

// 1. The pure rule.
el( function_exists( 'insightweb_si_kr_eligible' ), 'insightweb_si_kr_eligible exists' );
el( true === insightweb_si_kr_eligible( $E ), 'eligible: a valid score, enough coverage, at the floor' );
el( true === insightweb_si_kr_eligible( $ED ), 'eligible: exactly 50% coverage and exactly at the floor' );
el( false === insightweb_si_kr_eligible( $BF ), 'not eligible: a valid score below the floor' );
el( false === insightweb_si_kr_eligible( $LC ), 'not eligible: coverage under 50%' );
el( false === insightweb_si_kr_eligible( $NS ), 'not eligible: no valid score' );
el( false === insightweb_si_kr_eligible( array() ), 'not eligible: nothing given' );
el( false === insightweb_si_kr_eligible( array( 'status' => 'scored', 'score' => null, 'coverage' => 100.0, 'at_floor' => true ) ), 'not eligible: scored status with no score is not a valid score' );
el( false === insightweb_si_kr_eligible( array( 'status' => 'scored', 'score' => 80, 'coverage' => 49.0, 'at_floor' => true ) ), 'not eligible: coverage 49% even with a score above the floor' );
// Exact whole numbers win over the float when the model gives them: 49/100 of the weight is under half.
el( false === insightweb_si_kr_eligible( array( 'status' => 'scored', 'score' => 80, 'coverage' => 50.0, 'at_floor' => true, 'with_data' => 49, 'applies' => 100, 'den' => 49 ) ), 'not eligible: the exact weights say under half even if the display coverage rounds to 50' );
// A real model result: the rounded score 55 of a raw 54.6 is not at the floor, so not eligible.
$m = insightweb_si_kr_model( 6.0, array(
	'D' => array( 'state' => 'scored', 'value' => 55 ), 'O' => array( 'state' => 'scored', 'value' => 55 ),
	'M' => array( 'state' => 'scored', 'value' => 55 ), 'E' => array( 'state' => 'scored', 'value' => 54 ) ), 55 );
el( 'scored' === $m['status'] && insightweb_si_kr_eligible( $m ) === (bool) $m['at_floor'], 'a real model result: eligibility follows its unrounded at_floor' );
// 2. The stored columns read back into the same shape.
el( function_exists( 'insightweb_si_kr_from_columns' ), 'insightweb_si_kr_from_columns exists' );
$row = array( 'score' => 70, 'kr_status' => 'scored', 'kr_coverage' => '100.00', 'kr_num' => 7000, 'kr_den' => 100 );
$m   = insightweb_si_kr_from_columns( $row );
el( 'scored' === $m['status'] && 70 === $m['score'] && true === $m['at_floor'] && insightweb_si_kr_eligible( $m ), 'columns: a scored row at the floor is eligible' );
$m = insightweb_si_kr_from_columns( array( 'score' => 55, 'kr_status' => 'scored', 'kr_coverage' => '100.00', 'kr_num' => 5460, 'kr_den' => 100 ) );
el( 55 === $m['score'] && false === $m['at_floor'] && ! insightweb_si_kr_eligible( $m ), 'columns: 54.6 shown as 55 is not at the floor' );
$m = insightweb_si_kr_from_columns( array( 'score' => 0, 'kr_status' => 'not_enough_data', 'kr_coverage' => '40.00', 'kr_num' => null, 'kr_den' => null ) );
el( null === $m['score'] && 'not_enough_data' === $m['status'] && ! insightweb_si_kr_eligible( $m ), 'columns: not enough data has no score (the stored 0 is not read as one)' );
$m = insightweb_si_kr_from_columns( array( 'score' => 0, 'kr_status' => null, 'kr_coverage' => null, 'kr_num' => null, 'kr_den' => null ) );
el( null === $m['score'] && ! insightweb_si_kr_eligible( $m ), 'columns: a keyword with no model result (an old row) has no valid score' );
$m = insightweb_si_kr_from_columns( array() );
el( null === $m['score'] && ! insightweb_si_kr_eligible( $m ), 'columns: no row at all has no valid score' );

// 3. Recommended use: each decision, for eligible / below floor / coverage under 50% / no score.
$use = function ( array $model, array $extra ) {
	return insightweb_si_recommended_use( array( 'score' => (int) ( $model['score'] ?? 0 ), 'eligible' => insightweb_si_kr_eligible( $model ), 'ned' => 'scored' !== $model['status'] ) + $extra );
};
$page_win = array( 'pos' => 12.0, 'has_page' => true, 'impr' => 100 );
$no_page  = array( 'pos' => null, 'has_page' => false, 'impr' => 100 );
$top3     = array( 'pos' => 2.0, 'has_page' => true, 'impr' => 100 );
$empty    = array( 'pos' => null, 'has_page' => false, 'impr' => 0 );
// focus-page
el( array( 'focus-page' ) === $use( $E, $page_win ), 'focus-page: eligible, page, winnable position' );
el( array() === $use( $BF, $page_win ), 'focus-page: below the floor is no longer listed' );
el( array() === $use( $LC, $page_win ), 'focus-page: coverage under 50% is not listed' );
el( array() === $use( $NS, $page_win ), 'focus-page: no valid score is not listed' );
// write-page
el( array( 'write-page' ) === $use( $E, $no_page ), 'write-page: eligible, no page, not ranking' );
el( ! in_array( 'write-page', $use( $BF, $no_page ), true ), 'write-page: below the floor is not listed' );
el( ! in_array( 'write-page', $use( $LC, $no_page ), true ), 'write-page: coverage under 50% is not listed' );
el( ! in_array( 'write-page', $use( $NS, $no_page ), true ), 'write-page: no valid score is not listed' );
// secondary is not a "worth doing" ranking call: it follows page and position only (unchanged).
el( array( 'secondary' ) === $use( $E, $top3 ), 'secondary: top-3 with a page (unchanged)' );
el( array( 'secondary' ) === $use( $NS, $top3 ), 'secondary: unchanged for no score (not a floor decision)' );
// exclude: never fires on an eligible keyword; fires on a below-floor one with no impressions and nothing else to say; never on no-score ones.
el( ! in_array( 'exclude', $use( $E, $empty ), true ), 'exclude: never on an eligible keyword, even with no impressions' );
el( array( 'exclude' ) === $use( $BF, $empty ), 'exclude: a valid score below the floor with no impressions' );
el( array() === $use( $LC, $empty ), 'exclude: coverage under 50% is Investigate-grade, not excluded' );
el( array() === $use( $NS, $empty ), 'exclude: no valid score is not excluded (not a real 0)' );
el( array( 'exclude' ) === insightweb_si_recommended_use( array( 'roles' => 128, 'score' => 90, 'eligible' => true ) ), 'exclude: the owner role still wins outright (an explicit owner decision, not the rule)' );
// the flat callers (no model): the old score stands in, now with the floor on focus-page too.
el( array( 'focus-page' ) === insightweb_si_recommended_use( array( 'score' => 70 ) + $page_win ), 'flat caller: score 70 keeps focus-page' );
el( array() === insightweb_si_recommended_use( array( 'score' => 30 ) + $page_win ), 'flat caller: score 30 loses focus-page' );
// 4. Focus candidate and focus health agree with the rule.
el( true === insightweb_si_is_focus_candidate( 70, 12.0, true, insightweb_si_kr_eligible( $E ) ), 'focus candidate: eligible' );
el( false === insightweb_si_is_focus_candidate( 40, 12.0, true, insightweb_si_kr_eligible( $BF ) ), 'focus candidate: below the floor' );
el( false === insightweb_si_is_focus_candidate( 0, 12.0, true, insightweb_si_kr_eligible( $NS ) ), 'focus candidate: no valid score' );

// 5. The score row passes the one rule to all of them.
$kr  = function ( float $pos, $impr ) {
	return array( 'pos' => $pos, 'pos_from' => 'search_console', 'impr' => $impr, 'clicks' => (int) round( $impr * 0.2 ), 'growth' => 2.0, 'trends' => 80, 'volume' => 3000.0,
		'curve' => array( 1 => 0.3, 6 => 0.05, 12 => 0.01 ), 'avail' => array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true ) );
};
$row = insightweb_si_score_row( array( 'pos' => 6.0, 'impr' => 2000, 'has_page' => true, 'roles' => 2, 'kr' => $kr( 6.0, 2000 ) ) );
el( 'focus-page' === $row['recommended'] && 'scored' === $row['kr_status'] && '' === $row['focus_health'], 'row: an eligible keyword with a page and a Focus role: focus-page, health agrees' );
$row = insightweb_si_score_row( array( 'pos' => 6.0, 'impr' => 0, 'has_page' => true, 'roles' => 0, 'kr' => array( 'pos' => 6.0, 'pos_from' => 'live', 'impr' => null, 'clicks' => null, 'growth' => null, 'trends' => null, 'volume' => null, 'curve' => array(), 'avail' => array( 'gsc' => 'connected', 'live' => 'ok', 'trends' => 'ok', 'volume' => true ) ) ) );
el( 'not_enough_data' === $row['kr_status'] && '' === $row['recommended'] && '' === $row['focus_health'], 'row: no valid score is not focus-page, not excluded, no health call' );

// 6. REC-C1 striking: left out / Investigate / ranked, from the stored model result.
$curve = array( 5 => 0.06, 10 => 0.02 );
$kwk   = function ( string $label, ?array $krm, array $over = array() ) {
	$k = array( 'label' => $label, 'pos' => 12.0, 'impr' => 400, 'clicks' => 8, 'roles' => 0, 'dismissed' => 0, 'growth' => null, 'trends' => null );
	if ( null !== $krm ) {
		$k['kr'] = $krm;
	}
	return $over + $k;
};
$opt   = array( 'term_curve' => $curve, 'from' => 8, 'to' => 20, 'min_impr' => 50 );
$types = function ( array $kws ) use ( $opt ) {
	$out = array();
	foreach ( insightweb_rec_build( $kws, array(), $opt ) as $i ) {
		if ( 'striking' === $i['type'] ) {
			$out[ $i['target'] ] = $i;
		}
	}
	return $out;
};
$s = $types( array(
	$kwk( 'eligible term', $E ),
	$kwk( 'below floor term', $BF ),
	$kwk( 'low coverage term', $LC ),
	$kwk( 'no score term', $NS ),
	$kwk( 'no row term', insightweb_si_kr_from_columns( array() ) ),
	$kwk( 'legacy term', null ),
) );
el( isset( $s['eligible term'] ) && 'ranked' === $s['eligible term']['place'] && null !== $s['eligible term']['impact'], 'striking: an eligible term is ranked with an impact' );
el( ! isset( $s['below floor term'] ), 'striking: a term below the floor is left out' );
el( isset( $s['low coverage term'] ) && 'investigate' === $s['low coverage term']['place'] && null === $s['low coverage term']['impact'] && null === $s['low coverage term']['priority'], 'striking: coverage under 50% goes to Investigate (no impact, no priority)' );
el( isset( $s['no score term'] ) && 'investigate' === $s['no score term']['place'], 'striking: no valid score goes to Investigate' );
el( isset( $s['no row term'] ) && 'investigate' === $s['no row term']['place'], 'striking: a term with no model result goes to Investigate' );
el( isset( $s['legacy term'] ) && 'ranked' === $s['legacy term']['place'], 'striking: a caller that gives no model result keeps the old behaviour' );
el( isset( $s['eligible term'] ) && 70 === $s['eligible term']['score'], 'striking: the item shows the model score (70), not the flat one' );
el( isset( $s['eligible term'] ) && $s['eligible term']['score'] !== insightweb_si_score( array( 'impr' => 400, 'clicks' => 8, 'pos' => 12.0 ) )['score'], 'striking: that differs from the flat score the old rule showed' );
el( isset( $s['no score term'] ) && 0 === $s['no score term']['score'], 'striking: an Investigate term shows no invented score (0 is the item default)' );
// ranked order: the eligible ones are ranked by priority as before.
$s2 = $types( array( $kwk( 'bigger', $E, array( 'impr' => 900, 'clicks' => 9 ) ), $kwk( 'smaller', $ED, array( 'impr' => 200, 'clicks' => 2 ) ), $kwk( 'dropped', $BF, array( 'impr' => 5000, 'clicks' => 50 ) ) ) );
el( isset( $s2['bigger'], $s2['smaller'] ) && ! isset( $s2['dropped'] ) && $s2['bigger']['priority'] > $s2['smaller']['priority'], 'striking: eligible terms rank by priority, the below-floor one with the most impressions is not in the list' );

echo $bad ? "kr-eligible: {$bad} FAIL, {$ok} ok\n" : "kr-eligible: ok={$ok} FAIL=0\n";
exit( $bad ? 1 : 0 );
