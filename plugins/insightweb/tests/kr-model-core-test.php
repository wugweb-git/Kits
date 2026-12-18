<?php
/**
 * Keyword Rank model core (G1), with no WordPress. The pure functions in includes/functions/score-model.php, checked against
 * the approved model (Notion "Keyword Rank": Method, Cohorts, "Weights, missing data and formula"; owner rulings of 18 Dec 2026):
 *
 * 1. Cohort from an unrounded position: <= 3 KR-C1, > 3 to <= 10 KR-C2, > 10 to <= 20 KR-C3, > 20 KR-C4, no position KR-C5.
 * 2. The Option B weights per cohort (each cohort adds to 100; KR-C5 is demand 60 and momentum 40 only).
 * 3. Three signal states: scored (Pass, partial or Fail, 0 included), Not applicable (left out of both sums), Missing
 *    (left out of the score, lowers coverage, never 0).
 * 4. Score = sum(W x S over scored) / sum(W over scored); coverage = weight with data / weight that applies; below 50% "not
 *    enough data", exactly 50% scored (whole numbers only, no float compare).
 * 5. Rounding is the exact decimal result, half away from zero, the same on every PHP version.
 * 6. The floor is compared with the unrounded score (54.95 shows 55 but is not at the floor).
 *
 * Usage: php plugins/insightweb/tests/kr-model-core-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/' );
}

require_once dirname( __DIR__ ) . '/includes/functions/score.php';
require_once dirname( __DIR__ ) . '/includes/functions/score-model.php';

$GLOBALS['kr_ok']   = 0;
$GLOBALS['kr_fail'] = 0;
function kr_check( bool $cond, string $what ): void {
	if ( $cond ) {
		++$GLOBALS['kr_ok'];
		return;
	}
	++$GLOBALS['kr_fail'];
	echo "FAIL: {$what}\n";
}

$S = 'insightweb_si_kr_scored';
$N = 'insightweb_si_kr_na';
$M = 'insightweb_si_kr_missing';

// 1. Cohort edges, on unrounded positions.
$edges = array(
	array( 1.0, 'KR-C1' ), array( 3.0, 'KR-C1' ), array( 3.0001, 'KR-C2' ), array( 3.04, 'KR-C2' ), array( 3.05, 'KR-C2' ),
	array( 10.0, 'KR-C2' ), array( 10.0001, 'KR-C3' ), array( 10.04, 'KR-C3' ),
	array( 20.0, 'KR-C3' ), array( 20.0001, 'KR-C4' ), array( 20.5, 'KR-C4' ), array( 99.0, 'KR-C4' ),
	array( null, 'KR-C5' ), array( 0.0, 'KR-C5' ),
);
foreach ( $edges as $e ) {
	kr_check( insightweb_si_kr_cohort( $e[0] ) === $e[1], 'cohort of ' . var_export( $e[0], true ) . ' is ' . $e[1] . ', got ' . insightweb_si_kr_cohort( $e[0] ) );
}

// 2. The Option B weight table, exactly as on the page (null = not applicable in that cohort).
$w = array(
	'KR-C1' => array( 40, 10, 20, 30 ),
	'KR-C2' => array( 35, 30, 15, 20 ),
	'KR-C3' => array( 35, 35, 20, 10 ),
	'KR-C4' => array( 40, 25, 25, 10 ),
	'KR-C5' => array( 60, null, 40, null ),
);
foreach ( $w as $c => $want ) {
	$got = insightweb_si_kr_weights( $c );
	kr_check( array( $got['D'], $got['O'], $got['M'], $got['E'] ) === $want, "weights of {$c}" );
	kr_check( 100 === array_sum( array_filter( $got, 'is_int' ) ), "weights of {$c} add to 100" );
}

// 3. Missing is not 0. KR-C2, D 80 and O 100 scored, M and E missing: (35x80 + 30x100) / 65, not / 100.
$r = insightweb_si_kr_model( 7.0, array( 'D' => $S( 80 ), 'O' => $S( 100 ), 'M' => $M(), 'E' => $M() ) );
kr_check( 'KR-C2' === $r['cohort'] && 'scored' === $r['status'], 'missing: C2 scored' );
kr_check( 5800 === $r['num'] && 65 === $r['den'] && 89 === $r['score'], 'missing: 5800/65 shows 89 (a 0 would give 58), got ' . var_export( $r['score'], true ) );
kr_check( 65 === $r['with_data'] && 100 === $r['applies'], 'missing: coverage is 65 of 100' );
// A scored 0 (Fail) is not Missing: it counts in both sums.
$r = insightweb_si_kr_model( 7.0, array( 'D' => $S( 80 ), 'O' => $S( 100 ), 'M' => $S( 0 ), 'E' => $M() ) );
kr_check( 80 === $r['with_data'] && 5800 === $r['num'] && 80 === $r['den'] && 73 === $r['score'], 'a scored 0 counts: 5800/80 shows 73' );
// An absent signal is Missing, never 0.
$r = insightweb_si_kr_model( 7.0, array( 'D' => $S( 80 ), 'O' => $S( 100 ) ) );
kr_check( 'missing' === $r['states']['M'] && 'missing' === $r['states']['E'] && 5800 === $r['num'], 'an absent signal is Missing' );

// 4. Not applicable is left out of both sums. KR-C1, E not applicable: applies 70, all of it with data, coverage 100%.
$r = insightweb_si_kr_model( 2.0, array( 'D' => $S( 50 ), 'O' => $S( 20 ), 'M' => $S( 50 ), 'E' => $N() ) );
kr_check( 70 === $r['applies'] && 70 === $r['with_data'], 'NA: weight that applies is 70' );
kr_check( 40 * 50 + 10 * 20 + 20 * 50 === $r['num'] && 70 === $r['den'], 'NA: left out of the score sums' );
kr_check( 'na' === $r['states']['E'], 'NA: state kept' );

// 5. Coverage at, just below and just above 50%. KR-C2 weights 35/30/15/20.
$below = insightweb_si_kr_model( 7.0, array( 'D' => $M(), 'O' => $S( 60 ), 'M' => $S( 60 ), 'E' => $M() ) ); // 45
$at    = insightweb_si_kr_model( 7.0, array( 'D' => $S( 60 ), 'O' => $M(), 'M' => $S( 60 ), 'E' => $M() ) ); // 50
$above = insightweb_si_kr_model( 7.0, array( 'D' => $S( 60 ), 'O' => $M(), 'M' => $M(), 'E' => $S( 60 ) ) ); // 55
kr_check( 45 === $below['with_data'] && 'not_enough_data' === $below['status'] && null === $below['score'] && false === $below['at_floor'], '45% is not enough data' );
kr_check( 50 === $at['with_data'] && 'scored' === $at['status'] && 60 === $at['score'], 'exactly 50% is scored' );
kr_check( 55 === $above['with_data'] && 'scored' === $above['status'], '55% is scored' );
// The same edge where NA changes the denominator: KR-C1 with E not applicable applies 70; 35 is exactly 50%.
$at70 = insightweb_si_kr_model( 2.0, array( 'D' => $M(), 'O' => $S( 20 ), 'M' => $S( 50 ), 'E' => $N() ) ); // O 10 + M 20 = 30 of 70
kr_check( 'not_enough_data' === $at70['status'], '30 of 70 is below half' );
$half = insightweb_si_kr_model( 2.0, array( 'D' => $S( 50 ), 'O' => $M(), 'M' => $M(), 'E' => $N() ) ); // 40 of 70
kr_check( 'scored' === $half['status'], '40 of 70 is above half' );
// Nothing scored at all.
$none = insightweb_si_kr_model( 7.0, array( 'D' => $M(), 'O' => $M(), 'M' => $M(), 'E' => $M() ) );
kr_check( 'not_enough_data' === $none['status'] && null === $none['score'], 'nothing scored is not enough data' );
kr_check( is_int( $at['with_data'] ) && is_int( $at['applies'] ) && is_int( $at['num'] ) && is_int( $at['den'] ), 'the decision inputs are whole numbers' );

// 6. KR-C5: demand 60 and momentum 40; opportunity and engagement do not count even if given.
$r = insightweb_si_kr_model( null, array( 'D' => $S( 100 ), 'O' => $S( 100 ), 'M' => $S( 50 ), 'E' => $S( 100 ) ) );
kr_check( 'KR-C5' === $r['cohort'] && 8000 === $r['num'] && 100 === $r['den'] && 80 === $r['score'], 'C5: (60x100 + 40x50) / 100 = 80' );
kr_check( 100 === $r['applies'] && 'na' === $r['states']['O'] && 'na' === $r['states']['E'], 'C5: O and E are not applicable' );
$r = insightweb_si_kr_model( null, array( 'D' => $S( 70 ), 'M' => $M() ) );
kr_check( 60 === $r['with_data'] && 'scored' === $r['status'] && 70 === $r['score'], 'C5: demand alone (60%) is scored' );
$r = insightweb_si_kr_model( null, array( 'D' => $M(), 'M' => $S( 90 ) ) );
kr_check( 40 === $r['with_data'] && 'not_enough_data' === $r['status'], 'C5: momentum alone (40%) is not enough data' );
// The worked example on the page: KR-C4, position 30, D 70, O 77, M and E Missing: 4725 / 65 = 72.7 shown 73, coverage 65%.
$r = insightweb_si_kr_model( 30.0, array( 'D' => $S( 70 ), 'O' => $S( 77 ), 'M' => $M(), 'E' => $M() ) );
kr_check( 4725 === $r['num'] && 65 === $r['den'] && 73 === $r['score'] && 65 === $r['with_data'] && 100 === $r['applies'], 'the page example gives 73, coverage 65%' );
kr_check( abs( $r['coverage'] - 65.0 ) < 0.0001, 'coverage is shown as a percentage' );

// 7. Rounding: the exact decimal, half away from zero.
kr_check( 58 === insightweb_si_kr_round( 5750, 100 ), '57.5 rounds to 58' );
kr_check( 57 === insightweb_si_kr_round( 5749, 100 ), '57.49 rounds to 57' );
kr_check( 3 === insightweb_si_kr_round( 5, 2 ), '2.5 rounds to 3' );
kr_check( 0 === insightweb_si_kr_round( 0, 65 ), '0 stays 0' );
kr_check( 100 === insightweb_si_kr_round( 10000, 100 ), '100 stays 100' );
// 57.5 through the model: KR-C4 D 100, O 35, M 35, E 0: (4000 + 875 + 875 + 0) / 100.
$r = insightweb_si_kr_model( 30.0, array( 'D' => $S( 100 ), 'O' => $S( 35 ), 'M' => $S( 35 ), 'E' => $S( 0 ) ) );
kr_check( 5750 === $r['num'] && 100 === $r['den'] && 58 === $r['score'], 'the model rounds 57.5 to 58' );

// 8. The floor (55) is compared with the unrounded score.
kr_check( 55 === insightweb_si_score_floor(), 'the floor is 55' );
kr_check( true === insightweb_si_kr_at_floor( 5500, 100 ), '55.00 is at the floor' );
kr_check( false === insightweb_si_kr_at_floor( 5499, 100 ), '54.99 is not at the floor' );
kr_check( true === insightweb_si_kr_at_floor( 5501, 100 ), '55.01 is at the floor' );
kr_check( true === insightweb_si_kr_at_floor( 55, 1 ), '55 over 1 is at the floor' );
kr_check( false === insightweb_si_kr_at_floor( 3574, 65 ), '54.98 (3574/65) is not at the floor' );
// 54.90 in KR-C2: 35x61 + 30x56 + 15x41 + 20x53 = 5490 over 100.
$r = insightweb_si_kr_model( 7.0, array( 'D' => $S( 61 ), 'O' => $S( 56 ), 'M' => $S( 41 ), 'E' => $S( 53 ) ) );
kr_check( 5490 === $r['num'] && 55 === $r['score'] && false === $r['at_floor'], '54.90 shows 55 but is not at the floor' );
$r = insightweb_si_kr_model( 7.0, array( 'D' => $S( 55 ), 'O' => $S( 55 ), 'M' => $S( 55 ), 'E' => $S( 55 ) ) );
kr_check( 5500 === $r['num'] && 55 === $r['score'] && true === $r['at_floor'], 'exactly 55 is at the floor' );
$r = insightweb_si_kr_model( null, array( 'D' => $S( 55 ), 'M' => $S( 55 ) ) );
kr_check( 5500 === $r['num'] && true === $r['at_floor'], 'C5 at exactly 55 is at the floor' );
// A floor argument is read as a whole number and nothing else changes it.
kr_check( true === insightweb_si_kr_at_floor( 6000, 100, 60 ) && false === insightweb_si_kr_at_floor( 5999, 100, 60 ), 'the floor can be passed in' );

// 9. Sub-scores are kept inside 0 to 100.
$r = insightweb_si_kr_model( 7.0, array( 'D' => $S( 250 ), 'O' => $S( -5 ), 'M' => $M(), 'E' => $M() ) );
kr_check( 35 * 100 + 30 * 0 === $r['num'], 'a sub-score is kept inside 0 to 100' );

// 10. The existing score function is left as it was (flat weights, missing as 0).
$old = insightweb_si_score( array( 'impr' => 50, 'clicks' => 1, 'pos' => 80.0 ) );
kr_check( 23 === $old['score'], 'insightweb_si_score() is unchanged (tests/run.php pins 23 here)' );

echo $GLOBALS['kr_fail'] ? "kr-model-core: {$GLOBALS['kr_fail']} FAIL, {$GLOBALS['kr_ok']} ok\n" : "kr-model-core: ok={$GLOBALS['kr_ok']} FAIL=0\n";
exit( $GLOBALS['kr_fail'] ? 1 : 0 );
