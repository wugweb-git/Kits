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
	$vol    = isset( $in['volume'] ) && null !== $in['volume'] ? max( 0.0, (float) $in['volume'] ) : null;
	// Search Console figures are data only when Search Console is connected and this run succeeded (F10).
	$impr   = $gsc_ok && isset( $in['impr'] ) && null !== $in['impr'] ? (int) $in['impr'] : null;
	$clicks = $gsc_ok && isset( $in['clicks'] ) && null !== $in['clicks'] ? (int) $in['clicks'] : null;
	$why    = array();
	$rej    = array();

	// Impossible clicks: rejected with a reason; the keyword's other measurements stay.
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
		$d = insightweb_si_kr_scored( (int) max( 0, min( 100, round( log10( 1 + $total ) / log10( 1 + INSIGHTWEB_SI_SCORE_DEMAND_CAP ) * 100 ) ) ) );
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
		$pos_failed = 'failed' === ( $avail['live'] ?? 'ok' );
	}
	if ( $pos_failed ) {
		$o = insightweb_si_kr_missing();
		$why['O'] = 'position source failed';
	} elseif ( null === $pos ) {
		$o = insightweb_si_kr_na();
		$why['O'] = 'not ranking';
	} else {
		$o = insightweb_si_kr_scored( insightweb_si_score_opportunity( $pos ) );
		$why['O'] = 'ranking';
	}

	// Momentum: growth above 0, else Trends above 0, else growth of 0 or less (a scored 0), else Missing.
	$growth = isset( $in['growth'] ) && null !== $in['growth'] ? (float) $in['growth'] : null;
	$trends = isset( $in['trends'] ) && null !== $in['trends'] && 'failed' !== ( $avail['trends'] ?? 'ok' ) ? (float) $in['trends'] : null;
	if ( null !== $growth && $growth > 0 ) {
		$m = insightweb_si_kr_scored( (int) max( 0, min( 100, round( $growth / INSIGHTWEB_SI_SCORE_GROWTH_CAP * 100 ) ) ) );
		$why['M'] = 'growth above 0';
	} elseif ( null !== $trends && $trends > 0 ) {
		$m = insightweb_si_kr_scored( (int) max( 0, min( 100, round( $trends / INSIGHTWEB_SI_SCORE_TRENDS_CAP * 100 ) ) ) );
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
	$expected = null !== $pos && isset( $curve[ (int) round( $pos ) ] ) ? (float) $curve[ (int) round( $pos ) ] : null;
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
		$e = insightweb_si_kr_scored( (int) max( 0, min( 100, round( ( $clicks / $impr ) / $expected * 100 ) ) ) );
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
