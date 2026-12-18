<?php
/**
 * Keyword Rank input states (G3): one keyword's raw inputs become the four signals the model core takes
 * (insightweb_si_kr_model() in score-model.php), and the run's availability map is built from the existing source states.
 * Nothing calls these yet; the daily score (insightweb_si_score() in score.php) and every stored score are unchanged.
 *
 * Source: the Notion page "Keyword Rank" (Signals and their states; R5 and R6; F10 availability; F11 expected click rate;
 * clicks above impressions rejected). The sub-score formulas are the ones the code already has (demand log scale to
 * INSIGHTWEB_SI_SCORE_DEMAND_CAP, opportunity by position, momentum from growth then Trends, engagement as the click rate
 * against the site's own curve at round(position)); only the states around them are new.
 *
 * A signal is scored (Pass, partial or Fail; a 0 is a scored 0), Not applicable, or Missing; Missing is never 0.
 *
 * No WordPress calls in the pure functions. The reader at the end (insightweb_si_kr_availability_now) reads the run log.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whole-number division rounded half up: the exact decimal rule (Keyword Rank, rounding ruling of 18 Dec 2026), the same result
 * on every PHP version because it uses integers only.
 *
 * @param int $num Numerator, 0 or more.
 * @param int $den Denominator, above 0.
 * @return int
 */
function insightweb_si_kr_div_half_up( int $num, int $den ): int {
	// Quotient and remainder, with no product of the inputs: 2 * num + den would overflow a 64-bit integer for a large num (a TypeError
	// in intdiv). The remainder rounds up at exactly half: r >= den - r is the same test as 2 * r >= den, without the doubling.
	$q = intdiv( $num, $den );
	$r = $num - $q * $den;
	return $q + ( $r >= $den - $r ? 1 : 0 );
}

/**
 * A decimal as a whole number of millionths (or the given scale), rounded half up with IEEE operations only (no round()).
 *
 * @param float $v     The value, 0 or more.
 * @param int   $scale The scale.
 * @return int
 */
function insightweb_si_kr_scaled( float $v, int $scale = 1000000 ): int {
	$x = $v * $scale + 0.5;
	// Bounded so the cast never leaves the integer range (a float past it is not representable): 4e18 is far above any real figure.
	return $x >= 4.0e18 ? 4000000000000000000 : (int) floor( $x );
}

/**
 * A ratio sub-score: value / cap x 100, rounded half up on the decimals as stored (millionths), capped to 0-100.
 *
 * @param float $value The measured figure (growth multiple or Trends index).
 * @param float $cap   The figure that reads as a full score.
 * @return int
 */
function insightweb_si_kr_ratio_sub( float $value, float $cap ): int {
	if ( $value >= $cap ) {
		return 100; // at or over the cap: a full score, whatever the size (also keeps 100 * scaled value inside the integer range)
	}
	$den = max( 1, insightweb_si_kr_scaled( $cap ) );
	return (int) min( 100, insightweb_si_kr_div_half_up( 100 * max( 0, insightweb_si_kr_scaled( $value ) ), $den ) );
}

/**
 * The Opportunity sub-score in exact arithmetic (the same bands and ramps as insightweb_si_score_opportunity(), which the old
 * flat score keeps unchanged): the 20-50 ramp and the 50+ ramp are whole-number divisions rounded half up.
 *
 * @param float $pos Unrounded position, above 0.
 * @return int
 */
function insightweb_si_kr_opportunity_sub( float $pos ): int {
	if ( $pos <= 3 ) {
		return 20;
	}
	if ( $pos <= 5 ) {
		return 70;
	}
	if ( $pos <= 20 ) {
		return 100;
	}
	if ( $pos >= 100 ) {
		return 0; // 30 - (pos - 50) / 50 x 30 reaches 0 at position 100 and stays there
	}
	$p = insightweb_si_kr_scaled( $pos ); // millionths of a position
	if ( $pos <= 50 ) {
		// 100 - (p - 20) / 30 x 70
		return insightweb_si_kr_div_half_up( 3000000000 - 70 * ( $p - 20000000 ), 30000000 );
	}
	// 30 - (p - 50) / 50 x 30, never below 0
	$num = 1500000000 - 30 * ( $p - 50000000 );
	return $num <= 0 ? 0 : insightweb_si_kr_div_half_up( $num, 50000000 );
}

/**
 * The Demand sub-score. Demand is the ONE float in the sub-scores, because it is a logarithm: v = log10(1 + total) / log10(1 +
 * cap) x 100. The tie rule is stated so the result cannot differ between PHP versions: sub = floor(v + 0.5 + 1e-9), using only
 * IEEE operations (no round()), so a value within 1e-9 below a .5 rounds up. A tie is not reachable in practice (a logarithm of an
 * integer is not a terminating decimal) except the exact 0 and the cap.
 *
 * @param float $total Impressions plus volume, above 0.
 * @return int
 */
function insightweb_si_kr_demand_sub( float $total ): int {
	$v = log10( 1 + $total ) / log10( 1 + INSIGHTWEB_SI_SCORE_DEMAND_CAP ) * 100;
	return (int) max( 0, min( 100, floor( $v + 0.5 + 1e-9 ) ) );
}

/**
 * The Engagement sub-score in exact arithmetic: (clicks / impressions) / expected x 100, with the site's expected rate read to nine
 * decimals, rounded half up, capped at 100. A figure too large for whole-number arithmetic is capped by the float path.
 *
 * @param int   $clicks   Clicks, above 0.
 * @param int   $impr     Impressions, above 0.
 * @param float $expected The site's click rate at the position, above 0.
 * @return int
 */
function insightweb_si_kr_engagement_sub( int $clicks, int $impr, float $expected ): int {
	$e   = max( 1, insightweb_si_kr_scaled( $expected, 1000000000 ) );
	$num = $clicks * 100 * 1000000000;
	$den = $impr * $e;
	if ( ! is_int( $num ) || ! is_int( $den ) ) {
		return (int) max( 0, min( 100, floor( ( $clicks / $impr ) / $expected * 100 + 0.5 ) ) ); // beyond whole-number range: far past the cap in practice
	}
	return (int) min( 100, insightweb_si_kr_div_half_up( $num, $den ) );
}

/**
 * The four signals of one keyword, from raw inputs passed as arguments.
 *
 * @param array $in {
 *     Raw inputs.
 *
 *     @type float|null          $pos    Band position, unrounded (Search Console 28-day position, else the live position); null = not ranking.
 *     @type string|null         $pos_from Where that position came from: 'search_console' or 'live'; null/absent with no position. Absent with a position reads as 'search_console'.
 *     @type int|null            $impr   Search Console impressions, 28 days; null = no figure (R6).
 *     @type int|null            $clicks Search Console clicks, 28 days; null = no figure.
 *     @type float|null          $growth Rising growth multiple; null = none. 0 or less is data.
 *     @type int|float|null      $trends Trends index; null = none.
 *     @type float|null          $volume Volume per 28 days, already resolved (G2 owns how it is picked); null = Missing.
 *     @type array<int, float>   $curve  The site's click-rate curve by rounded position (insightweb_si_ctr_curve()).
 *     @type array               $avail  The run's availability map (insightweb_si_kr_availability()).
 * }
 * @return array{cohort: string, signals: array<string, array{state: string, value: int|null}>, why: array<string, string>, rejected: array<int, array{field: string, reason: string, source: string}>}
 */
function insightweb_si_kr_signals( array $in ): array {
	$avail  = (array) ( $in['avail'] ?? array() );
	$gsc_ok = 'connected' === ( $avail['gsc'] ?? 'not_connected' );
	$pos    = isset( $in['pos'] ) && null !== $in['pos'] && (float) $in['pos'] > 0 ? (float) $in['pos'] : null;
	$cohort = insightweb_si_kr_cohort( $pos );
	$vol    = isset( $in['volume'] ) && null !== $in['volume'] ? (float) $in['volume'] : null;
	// Search Console figures are data only when Search Console is connected and this run succeeded (F10).
	$impr   = $gsc_ok && isset( $in['impr'] ) && null !== $in['impr'] ? (int) $in['impr'] : null;
	$clicks = $gsc_ok && isset( $in['clicks'] ) && null !== $in['clicks'] ? (int) $in['clicks'] : null;
	$why    = array();
	$rej    = array();

	// Impossible figures are rejected with a reason and never clamped (a negative is not a measured 0); the keyword's other
	// measurements stay.
	if ( null !== $impr && $impr < 0 ) {
		$rej[] = array(
			'field'  => 'impr28',
			'reason' => 'impr_negative',
			'source' => 'search_console',
		);
		$impr  = null;
	}
	if ( null !== $vol && $vol < 0 ) {
		$rej[] = array(
			'field'  => 'volume28',
			'reason' => 'volume_negative',
			'source' => 'volume',
		);
		$vol   = null;
	}
	// Impossible clicks:
	if ( null !== $clicks ) {
		$reason = '';
		if ( $clicks < 0 ) {
			$reason = 'clicks_negative';
		} elseif ( null !== $impr && $clicks > $impr ) {
			$reason = 'clicks_gt_impr';
		}
		if ( '' !== $reason ) {
			$rej[]  = array(
				'field'  => 'clicks28',
				'reason' => $reason,
				'source' => 'search_console',
			);
			$clicks = null;
		}
	}

	// Demand: impressions plus volume. Zero impressions on a connected Search Console is a scored 0; any other zero total
	// (R5: Search Console off and volume 0; R6: connected but no impressions figure) is Missing.
	$total = null === $impr && null === $vol ? null : (float) ( $impr ?? 0 ) + ( $vol ?? 0.0 );
	if ( null !== $total && $total > 0 ) {
		$d = insightweb_si_kr_scored( insightweb_si_kr_demand_sub( $total ) );
		$why['D'] = 'total above 0';
	} elseif ( $gsc_ok && 0 === $impr ) {
		$d = insightweb_si_kr_scored( 0 );
		$why['D'] = 'connected, impressions 0, no volume';
	} else {
		$d = insightweb_si_kr_missing();
		$why['D'] = null === $total ? 'no impressions and no volume' : 'zero total without a connected 0 (R5, R6)';
	}

	// Opportunity: Missing when THIS keyword's position source failed (the source its band position came from, not the live
	// check in general); Not applicable when it has no position and nothing failed; else the existing curve. A keyword whose
	// position came from Search Console is not touched by a live-check failure. With no position, "not ranking" cannot be told
	// from "unknown" when the live check (the fallback source) failed. (Oracle: position source failed = Missing.)
	$from = isset( $in['pos_from'] ) ? (string) $in['pos_from'] : ( null !== $pos ? 'search_console' : '' );
	if ( 'live' === $from ) {
		$pos_failed = 'failed' === ( $avail['live'] ?? 'ok' );
	} elseif ( 'search_console' === $from ) {
		$pos_failed = 'failed' === ( $avail['gsc'] ?? 'not_connected' );
	} else {
		// No position and no source named: only the live check can say it is not ranking, so only its failure leaves the position
		// unknown (Missing). A failed Search Console with a working live check that found no position stays Not applicable: that is
		// the oracle's cell gsc-failed-c5-trends (hand_gsc_failed.json), which the review's finding 5 asked to read the other way.
		// Cohort: a keyword with no position is recorded in KR-C5 (there is no position to band).
		$pos_failed = 'failed' === ( $avail['live'] ?? 'ok' );
	}
	if ( $pos_failed ) {
		$o = insightweb_si_kr_missing();
		$why['O'] = 'position source failed';
	} elseif ( null === $pos ) {
		$o = insightweb_si_kr_na();
		$why['O'] = 'not ranking';
	} else {
		$o = insightweb_si_kr_scored( insightweb_si_kr_opportunity_sub( $pos ) );
		$why['O'] = 'ranking';
	}

	// Momentum: growth above 0, else Trends above 0, else growth of 0 or less (a scored 0), else Missing.
	$growth = isset( $in['growth'] ) && null !== $in['growth'] ? (float) $in['growth'] : null;
	$trends = isset( $in['trends'] ) && null !== $in['trends'] && 'failed' !== ( $avail['trends'] ?? 'ok' ) ? (float) $in['trends'] : null;
	if ( null !== $growth && $growth > 0 ) {
		$m = insightweb_si_kr_scored( insightweb_si_kr_ratio_sub( $growth, INSIGHTWEB_SI_SCORE_GROWTH_CAP ) );
		$why['M'] = 'growth above 0';
	} elseif ( null !== $trends && $trends > 0 ) {
		$m = insightweb_si_kr_scored( insightweb_si_kr_ratio_sub( $trends, INSIGHTWEB_SI_SCORE_TRENDS_CAP ) );
		$why['M'] = 'Trends above 0';
	} elseif ( null !== $growth ) {
		$m = insightweb_si_kr_scored( 0 );
		$why['M'] = 'growth 0 or less';
	} else {
		$m = insightweb_si_kr_missing();
		$why['M'] = 'no growth, Trends 0 or none';
	}

	// Engagement: the click rate against the site's own curve at round(position). F11: a zero or absent curve value is Missing.
	$curve    = (array) ( $in['curve'] ?? array() );
	$expected = null !== $pos && $pos < 1.0e6 && isset( $curve[ (int) round( $pos ) ] ) ? (float) $curve[ (int) round( $pos ) ] : null;
	if ( 'KR-C5' === $cohort ) {
		$e = insightweb_si_kr_na();
		$why['E'] = 'not ranking';
	} elseif ( ! $gsc_ok || null === $impr ) {
		$e = insightweb_si_kr_missing();
		$why['E'] = $gsc_ok ? 'impressions null (R6)' : 'Search Console not connected or failed';
	} elseif ( 0 === $impr ) {
		$e = insightweb_si_kr_na();
		$why['E'] = 'zero impressions';
	} elseif ( null === $expected || $expected <= 0 ) {
		$e = insightweb_si_kr_missing();
		$why['E'] = 'no curve value (F11)';
	} elseif ( null === $clicks ) {
		$e = insightweb_si_kr_missing();
		$why['E'] = $rej ? 'clicks rejected' : 'clicks null';
	} elseif ( 0 === $clicks ) {
		$e = insightweb_si_kr_scored( 0 );
		$why['E'] = 'zero clicks';
	} else {
		$e = insightweb_si_kr_scored( insightweb_si_kr_engagement_sub( $clicks, $impr, $expected ) );
		$why['E'] = 'click rate against the curve';
	}

	return array(
		'cohort'   => $cohort,
		'signals'  => array(
			'D' => $d,
			'O' => $o,
			'M' => $m,
			'E' => $e,
		),
		'why'      => $why,
		'rejected' => $rej,
	);
}

/**
 * The run's availability map (F10), built from the existing source states and facts the caller read. Pure.
 *
 * What the code does NOT record (so it is not invented here): availability per window (the run log keeps the last run's
 * problem and dry days, not "this 28-day window was fetched"); per metric (Search Console is one state for page, query and
 * position figures); and a keyword with no Search Console row is stored as 0 impressions by compute.php, not as null, so the
 * R6 case (connected, impressions null) cannot yet be told from a real 0 until the compute step passes null.
 *
 * @param array<string, array{state: string, fresh: bool}> $states Source states (insightweb_rec_source_states()).
 * @param array                                           $facts  Keys: trends_problem (string), trends_rows (bool), live_problem (string), volume_rows (bool).
 * @return array{gsc: string, live: string, trends: string, volume: bool}
 */
function insightweb_si_kr_availability( array $states, array $facts = array() ): array {
	$gsc = (string) ( $states['gsc']['state'] ?? '' );
	if ( 'failed' === $gsc ) {
		$g = 'failed';
	} elseif ( in_array( $gsc, array( 'ok', 'no_data' ), true ) ) {
		$g = 'connected';
	} else {
		$g = 'not_connected'; // not installed, off, not connected, or no state at all.
	}
	if ( '' !== (string) ( $facts['trends_problem'] ?? '' ) ) {
		$t = 'failed';
	} elseif ( array_key_exists( 'trends_rows', $facts ) && ! $facts['trends_rows'] ) {
		$t = 'none';
	} else {
		$t = 'ok';
	}
	return array(
		'gsc'        => $g,
		'live'       => '' !== (string) ( $facts['live_problem'] ?? '' ) ? 'failed' : 'ok',
		'trends'     => $t,
		'volume'     => ! empty( $facts['volume_rows'] ),
	);
}

/**
 * The availability map for this run, read from the run log and the source states (the daily compute reads it once).
 *
 * The filter insightweb_si_kr_availability is a TEST SEAM: the tests use it to set which sources worked. It is not a setting
 * and nothing in the plugin adds to it; a site filter that changes the map changes which signals count as Missing.
 *
 * @return array{gsc: string, live: string, trends: string, volume: bool}
 */
function insightweb_si_kr_availability_now(): array {
	$states = function_exists( 'insightweb_rec_source_states' ) ? insightweb_rec_source_states() : array();
	$facts  = array();
	if ( function_exists( 'insightweb_rec_run_facts' ) ) {
		$facts['trends_problem'] = insightweb_rec_run_facts( 'rising_trends_interest' )['problem'];
		$facts['live_problem']   = insightweb_rec_run_facts( 'live' )['problem'];
	}
	if ( function_exists( 'insightweb_rec_has_obs' ) ) {
		$facts['trends_rows'] = insightweb_rec_has_obs( 'trends', 'index' );
		$facts['volume_rows'] = insightweb_rec_has_obs( 'kp', 'volume' ) || insightweb_rec_has_obs( 'glimpse', 'volume' );
	}
	/**
	 * Filters the run's availability map (which sources worked: gsc, live, trends, volume). For a site's own check and the tests.
	 *
	 * @param array $map The map built from the source states and the run facts.
	 */
	return (array) apply_filters( 'insightweb_si_kr_availability', insightweb_si_kr_availability( $states, $facts ) );
}
