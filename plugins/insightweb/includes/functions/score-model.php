<?php
/**
 * The Keyword Rank model core (G1): pure functions for the approved five-cohort model. Nothing calls them yet; the daily
 * score (insightweb_si_score() in score.php) is unchanged until a later step switches it over.
 *
 * Source: the Notion page "Keyword Rank" (Method, Cohorts, "Weights, missing data and formula"; owner rulings of
 * 18 Dec 2026). In short:
 * - A keyword's cohort comes from its band position, unrounded: <= 3 KR-C1, > 3 to <= 10 KR-C2, > 10 to <= 20 KR-C3,
 *   > 20 KR-C4, no position KR-C5.
 * - Each cohort weighs the four signals (demand D, opportunity O, momentum M, engagement E) with the approved Option B
 *   numbers. KR-C5 has demand and momentum only.
 * - A signal is scored (Pass, partial or Fail: a 0 counts), Not applicable (left out of both sums) or Missing (left out of
 *   the score, lowers coverage, never counted as 0).
 * - Score = sum(W x S over scored) / sum(W over scored). Coverage = weight with data / weight that applies. Below 50% it is
 *   "not enough data"; exactly 50% is scored. The score is kept as a whole-number fraction, so no decision reads a float.
 * - The shown score is the exact decimal result rounded half away from zero (the same on every PHP version); the floor is
 *   compared with the unrounded score.
 *
 * No WordPress calls here.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The cohort of a keyword, from its band position (Search Console 28-day position, else the live position), unrounded.
 *
 * @param float|null $pos Position, or null when the keyword is not ranking. A position of 0 or less is not a position.
 * @return string KR-C1 to KR-C5.
 */
function insightweb_si_kr_cohort( ?float $pos ): string {
	if ( null === $pos || $pos <= 0 ) {
		return 'KR-C5';
	}
	if ( $pos <= 3 ) {
		return 'KR-C1';
	}
	if ( $pos <= 10 ) {
		return 'KR-C2';
	}
	return $pos <= 20 ? 'KR-C3' : 'KR-C4';
}

/**
 * The name of a cohort, as the Keywords table shows it (the spec's cohort table, approved 3 Dec 2026).
 *
 * @param string|null $cohort KR-C1 to KR-C5.
 * @return string The name, or '' when there is no such cohort.
 */
function insightweb_si_kr_cohort_name( ?string $cohort ): string {
	$names = array(
		'KR-C1' => __( 'Top 3', 'insightweb' ),
		'KR-C2' => __( 'Page 1', 'insightweb' ),
		'KR-C3' => __( 'Striking distance', 'insightweb' ),
		'KR-C4' => __( 'Far', 'insightweb' ),
		'KR-C5' => __( 'Gap', 'insightweb' ),
	);
	return $names[ (string) $cohort ] ?? '';
}

/**
 * The coverage of a keyword as text: a whole percentage, one decimal when it has one. Not known is "Not yet", never 0.
 *
 * @param float|null $coverage Coverage, 0 to 100.
 * @return string
 */
function insightweb_si_kr_coverage_text( ?float $coverage ): string {
	if ( null === $coverage ) {
		return __( 'Not yet', 'insightweb' );
	}
	$text = number_format( $coverage, 1, '.', '' );
	return ( '.0' === substr( $text, -2 ) ? substr( $text, 0, -2 ) : $text ) . '%';
}

/**
 * The ORDER BY of the Keywords table's score sort: each cohort on its own (KR-C1 first), then the keywords with no
 * valid score last inside it, then the score in the chosen direction.
 *
 * @param string $order ASC or DESC (the score's direction).
 * @return string
 */
function insightweb_si_kr_score_order_sql( string $order ): string {
	$dir = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';
	return "s.kr_cohort IS NULL, s.kr_cohort ASC, s.score IS NULL OR s.kr_status = 'not_enough_data', s.score " . $dir;
}

/**
 * The Option B weights of a cohort (approved 2 Dec 2026, judgment): whole numbers that add to 100. A null weight means the
 * signal does not apply in that cohort (KR-C5 opportunity and engagement).
 *
 * @param string $cohort KR-C1 to KR-C5.
 * @return array{D: int|null, O: int|null, M: int|null, E: int|null}
 */
function insightweb_si_kr_weights( string $cohort ): array {
	$table = array(
		'KR-C1' => array( 'D' => 40, 'O' => 10, 'M' => 20, 'E' => 30 ),
		'KR-C2' => array( 'D' => 35, 'O' => 30, 'M' => 15, 'E' => 20 ),
		'KR-C3' => array( 'D' => 35, 'O' => 35, 'M' => 20, 'E' => 10 ),
		'KR-C4' => array( 'D' => 40, 'O' => 25, 'M' => 25, 'E' => 10 ),
		'KR-C5' => array( 'D' => 60, 'O' => null, 'M' => 40, 'E' => null ),
	);
	return $table[ $cohort ] ?? $table['KR-C5'];
}

/**
 * A scored signal: Pass, partial or Fail. A sub-score of 0 is a scored 0, not Missing.
 *
 * @param int $value Sub-score, kept inside 0 to 100.
 * @return array{state: string, value: int}
 */
function insightweb_si_kr_scored( int $value ): array {
	return array( 'state' => 'scored', 'value' => max( 0, min( 100, $value ) ) );
}

/** A signal that does not apply (left out of both sums). */
function insightweb_si_kr_na(): array {
	return array( 'state' => 'na', 'value' => null );
}

/** A signal with no data (left out of the score, lowers coverage). */
function insightweb_si_kr_missing(): array {
	return array( 'state' => 'missing', 'value' => null );
}

/**
 * A fraction rounded to a whole number, half away from zero, using whole numbers only (no float, no round()).
 *
 * @param int $num Numerator, 0 or more.
 * @param int $den Denominator, above 0.
 * @return int
 */
function insightweb_si_kr_round( int $num, int $den ): int {
	return intdiv( 2 * $num + $den, 2 * $den );
}

/**
 * Whether an exact score, num / den, is at or above the floor. The unrounded score is compared: 54.95 shows 55 and is
 * still below a floor of 55.
 *
 * @param int      $num   Numerator of the exact score.
 * @param int      $den   Denominator, above 0.
 * @param int|null $floor The floor; null reads insightweb_si_score_floor().
 * @return bool
 */
function insightweb_si_kr_at_floor( int $num, int $den, ?int $floor = null ): bool {
	$floor = null === $floor ? insightweb_si_score_floor() : $floor;
	return $den > 0 && $num >= $floor * $den;
}

/**
 * The model for one keyword: cohort, signal states, exact score, shown score, coverage, and whether it is at the floor.
 *
 * @param float|null                                  $pos     Band position, unrounded, or null when not ranking.
 * @param array<string, array{state: string, value: int|null}> $signals Keys D, O, M, E, built with insightweb_si_kr_scored(),
 *                                                              _na() or _missing(). An absent or unknown signal is Missing,
 *                                                              never 0. A signal that does not apply in the cohort is Not
 *                                                              applicable whatever is given.
 * @param int|null                                    $floor   The floor; null reads insightweb_si_score_floor().
 * @return array{cohort: string, status: string, states: array<string, string>, sub: array<string, int|null>, weights: array, with_data: int, applies: int, coverage: float, num: int|null, den: int|null, score: int|null, at_floor: bool}
 */
function insightweb_si_kr_model( ?float $pos, array $signals, ?int $floor = null ): array {
	$cohort  = insightweb_si_kr_cohort( $pos );
	$weights = insightweb_si_kr_weights( $cohort );
	$states  = array();
	$sub     = array();
	$num     = 0;
	$den     = 0; // weight of the scored signals.
	$applies = 0; // weight that applies: everything except Not applicable.
	foreach ( array( 'D', 'O', 'M', 'E' ) as $key ) {
		$sig   = isset( $signals[ $key ] ) && is_array( $signals[ $key ] ) ? $signals[ $key ] : array();
		$state = (string) ( $sig['state'] ?? 'missing' );
		if ( null === $weights[ $key ] ) {
			$state = 'na';
		} elseif ( 'scored' === $state && ! isset( $sig['value'] ) ) {
			$state = 'missing'; // a score with no number is no data, never 0.
		} elseif ( 'scored' !== $state && 'na' !== $state ) {
			$state = 'missing';
		}
		$states[ $key ] = $state;
		$sub[ $key ]    = 'scored' === $state ? max( 0, min( 100, (int) $sig['value'] ) ) : null;
		if ( 'na' === $state ) {
			continue;
		}
		$applies += (int) $weights[ $key ];
		if ( 'scored' === $state ) {
			$den += (int) $weights[ $key ];
			$num += (int) $weights[ $key ] * (int) $sub[ $key ];
		}
	}
	$enough = $applies > 0 && $den > 0 && 2 * $den >= $applies; // coverage of 50% or more, whole numbers.
	return array(
		'cohort'    => $cohort,
		'status'    => $enough ? 'scored' : 'not_enough_data',
		'states'    => $states,
		'sub'       => $sub,
		'weights'   => $weights,
		'with_data' => $den,
		'applies'   => $applies,
		'coverage'  => $applies > 0 ? 100 * $den / $applies : 0.0, // for display only; no decision reads it.
		'num'       => $enough ? $num : null,
		'den'       => $enough ? $den : null,
		'score'     => $enough ? insightweb_si_kr_round( $num, $den ) : null,
		'at_floor'  => $enough && insightweb_si_kr_at_floor( $num, $den, $floor ),
	);
}
