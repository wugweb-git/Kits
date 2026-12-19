<?php
/**
 * Opportunity Intelligence for recommendations. Each recommendation says what the figures around it show (a pattern),
 * what supports the trigger, what challenges it, and which decision the rules allow: act, investigate, monitor or hold.
 *
 * Source: the Notion page "Opportunity Intelligence inside Recommendations" (sections 1 to 10), the cohort tables
 * "Opportunity Intelligence in this cohort", and the Data dictionary entries "OI pattern thresholds" (with "Checks before a
 * pattern counts") and "Organic engagement and outcome". Rules decide; AI only explains. Nothing here invents a signal, a
 * threshold, a cause or an outcome: every figure is a stored row, and anything not collected is "not available", never 0.
 *
 * Two parts, kept apart:
 *  - Pure functions (no WordPress calls): insightweb_rec_oi_evaluate() takes one item and a context of two 28-day windows
 *    and returns the added fields. Tests: tests/rec-patterns-test.php.
 *  - A thin context builder, insightweb_rec_oi_context(), that reads the rows the plugin already stores (the obs table and
 *    the run log and site notes helpers) and returns the context for the pure part.
 *
 * The item keeps every key it had. The keys added are: trigger, context, pattern, interpretation, counter_signals,
 * evidence_state, recommended_action, hold_reason, verification_plan, decision. A key the item already has is never
 * replaced, so the trigger stays as the rule wrote it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The thresholds of the seven patterns. Source: Notion, Data dictionary, "OI pattern thresholds" and "Checks before a pattern
 * counts". Relative changes are fractions (0.2 is +20%); position changes are absolute places.
 *
 * @return array<string, int|float>
 */
function insightweb_rec_oi_thresholds(): array {
	return array(
		'window'          => 28,    // days per window: the last 28 days, and the 28 before them
		'min_days'        => 56,    // rows stored for a source that a check uses (both windows together)
		'min_impr'        => 100,   // Search Console patterns: impressions in each window, per page
		'min_sessions'    => 20,    // GA4 and Clarity patterns: sessions in each window
		'flat_impr'       => 10,    // demand patterns: under this in both windows counts as flat
		'flat_band'       => 0.10,  // demand patterns: impressions within 10% either way count as flat
		'impr_up'         => 0.20,  // impressions +20% or more
		'position_stable' => 1.0,   // position within 1.0 place either way
		'position_worse'  => 1.0,   // position 1.0 place or more worse (a higher number)
		'ctr_up'          => 0.10,  // click rate up 10% or more (relative)
		'ctr_down'        => -0.10, // click rate down 10% or more (relative)
		'active_up'       => 0.10,  // Clarity active seconds up 10% or more
		'active_down'     => -0.10, // Clarity active seconds down 10% or more
		'sessions_up'     => 0.20,  // organic sessions +20% or more
		'sessions_down'   => -0.10, // organic sessions down 10% or more
		'flag_days'       => 3,     // Clarity quality flag on 3 or more days in the window
		'share_points'    => 2.0,   // rage, dead or quick-back share up 2 points or more
		'demand_up'       => 0.20,  // demand +20% or more
		'outcome_band'    => 0.05,  // organic key events within 5% either way
	);
}

/**
 * The seven patterns, in the order of the Notion table, with the signals each one reads. The signals decide which site notes
 * bear on a pattern.
 *
 * @return array<string, array{signals: string[]}>
 */
function insightweb_rec_oi_patterns(): array {
	return array(
		'impressions_up_position_stable' => array( 'signals' => array( 'impr', 'position' ) ),
		'position_down_ctr_up'           => array( 'signals' => array( 'position', 'ctr' ) ),
		'ctr_down_engagement_up'         => array( 'signals' => array( 'ctr', 'clarity' ) ),
		'visibility_up_sessions_down'    => array( 'signals' => array( 'impr', 'sessions' ) ),
		'traffic_up_quality_down'        => array( 'signals' => array( 'sessions', 'clarity' ) ),
		'demand_up_visibility_flat'      => array( 'signals' => array( 'demand', 'impr' ) ),
		'visibility_up_outcome_flat'     => array( 'signals' => array( 'impr', 'sessions', 'outcome' ) ),
	);
}

/**
 * The patterns each cohort can show (Notion, "Opportunity Intelligence in this cohort", Patterns row). An item with no
 * known cohort falls back to its type, and to every pattern when the type is none of the three.
 *
 * @param array $item A recommendation item.
 * @return string[] Pattern keys to try, in order.
 */
function insightweb_rec_oi_candidates( array $item ): array {
	$by_cohort = array(
		'REC-C1' => array( 'impressions_up_position_stable', 'position_down_ctr_up' ),
		'REC-C2' => array( 'ctr_down_engagement_up', 'visibility_up_sessions_down' ),
		'REC-C3' => array( 'demand_up_visibility_flat' ),
		'REC-C4' => array( 'traffic_up_quality_down', 'visibility_up_outcome_flat' ),
		'REC-C9' => array(), // decay (Plan B9): no Opportunity Intelligence pattern applies; an empty list, not the fallback.
	);
	$by_type   = array(
		'striking'  => 'REC-C1',
		'low-ctr'   => 'REC-C2',
		'duplicate' => 'REC-C3',
		'real-conflict' => 'REC-C3',
	);
	$cohort    = (string) ( $item['cohort'] ?? '' );
	if ( ! isset( $by_cohort[ $cohort ] ) ) {
		$cohort = $by_type[ (string) ( $item['type'] ?? '' ) ] ?? '';
	}
	return $by_cohort[ $cohort ] ?? array_keys( insightweb_rec_oi_patterns() );
}

/**
 * One value as a float, or null when it is not a number (a missing value is never 0).
 *
 * @param mixed $v Value.
 */
function insightweb_rec_oi_num( $v ): ?float {
	return null !== $v && '' !== $v && is_numeric( $v ) ? (float) $v : null;
}

/**
 * One window of figures, normalised. Missing values stay null.
 *
 * @param mixed $w Raw window: impr, clicks, pos, sessions, demand, outcome, psi, and clarity (sessions, active, flag_days,
 *                 rage, dead, quickback).
 * @return array<string, mixed>
 */
function insightweb_rec_oi_window( $w ): array {
	$w      = is_array( $w ) ? $w : array();
	$cl     = is_array( $w['clarity'] ?? null ) ? $w['clarity'] : array();
	$impr   = null === insightweb_rec_oi_num( $w['impr'] ?? null ) ? null : (int) round( (float) $w['impr'] );
	$clicks = null === insightweb_rec_oi_num( $w['clicks'] ?? null ) ? null : (int) round( (float) $w['clicks'] );
	$cs     = insightweb_rec_oi_num( $cl['sessions'] ?? null );
	$flags  = insightweb_rec_oi_num( $cl['flag_days'] ?? null );
	return array(
		'impr'     => $impr,
		'clicks'   => $clicks,
		'ctr'      => ( null !== $impr && $impr > 0 && null !== $clicks ) ? $clicks / $impr : null,
		'pos'      => insightweb_rec_oi_num( $w['pos'] ?? null ),
		'sessions' => null === insightweb_rec_oi_num( $w['sessions'] ?? null ) ? null : (int) round( (float) $w['sessions'] ),
		'demand'   => insightweb_rec_oi_num( $w['demand'] ?? null ),
		'outcome'  => insightweb_rec_oi_num( $w['outcome'] ?? null ),
		'psi'      => insightweb_rec_oi_num( $w['psi'] ?? null ),
		'clarity'  => array(
			'sessions'  => null === $cs ? null : (int) round( $cs ),
			'active'    => insightweb_rec_oi_num( $cl['active'] ?? null ),
			'flag_days' => null === $flags ? null : (int) round( $flags ),
			'rage'      => insightweb_rec_oi_num( $cl['rage'] ?? null ),
			'dead'      => insightweb_rec_oi_num( $cl['dead'] ?? null ),
			'quickback' => insightweb_rec_oi_num( $cl['quickback'] ?? null ),
		),
	);
}

/**
 * Relative change between two figures (0.2 is +20%). Null when either is missing or the earlier one is 0.
 *
 * @param mixed $prev Earlier window.
 * @param mixed $cur  Last window.
 */
function insightweb_rec_oi_rel( $prev, $cur ): ?float {
	if ( ! is_numeric( $prev ) || ! is_numeric( $cur ) || (float) $prev <= 0 ) {
		return null;
	}
	return ( (float) $cur - (float) $prev ) / (float) $prev;
}

/**
 * A signed percent for a sentence: +20%, -10%.
 *
 * @param float $rel Relative change.
 */
function insightweb_rec_oi_pct( float $rel ): string {
	return sprintf( '%+d%%', (int) round( $rel * 100 ) );
}

/**
 * One matcher's result.
 *
 * @param bool     $ok      The checks passed, so the pattern could be read.
 * @param bool     $hold    A source is late or failed.
 * @param string   $why     Why the checks did not pass (empty when they did).
 * @param bool     $fires   The pattern matched.
 * @param string[] $support Sentences that reinforce the pattern.
 * @param string[] $against Sentences that challenge it.
 * @param string   $interp  The interpretation, when it fires.
 * @return array<string, mixed>
 */
function insightweb_rec_oi_result( bool $ok, bool $hold, string $why, bool $fires = false, array $support = array(), array $against = array(), string $interp = '' ): array {
	return array(
		'ok'      => $ok,
		'hold'    => $hold,
		'why'     => $why,
		'fires'   => $fires,
		'support' => $support,
		'against' => $against,
		'interp'  => $interp,
	);
}

/**
 * The label of a source, for the sentences.
 *
 * @param string $src Source key: gsc, ga4 or clarity.
 */
function insightweb_rec_oi_source_label( string $src ): string {
	$labels = array(
		'gsc'     => __( 'Search Console', 'insightweb' ),
		'ga4'     => __( 'GA4', 'insightweb' ),
		'clarity' => __( 'Clarity', 'insightweb' ),
	);
	return $labels[ $src ] ?? $src;
}

/**
 * Whether the sources a check uses are fresh and have enough days. A source that Site Health marks late or failed holds the
 * decision (the pattern does not fire). Days are rows stored for the whole source, both windows together.
 *
 * @param array    $ctx     Context (status, days).
 * @param string[] $sources gsc, ga4 or clarity.
 * @return array{ok: bool, hold: bool, why: string}
 */
function insightweb_rec_oi_need( array $ctx, array $sources ): array {
	$min = (int) insightweb_rec_oi_thresholds()['min_days'];
	foreach ( $sources as $src ) {
		$label = insightweb_rec_oi_source_label( $src );
		$st    = (string) ( $ctx['status'][ $src ] ?? 'unknown' );
		if ( 'late' === $st || 'failed' === $st ) {
			return array(
				'ok'   => false,
				'hold' => true,
				/* translators: 1: source name, 2: "late" or "failed". */
				'why'  => sprintf( __( '%1$s is %2$s (Site Health)', 'insightweb' ), $label, 'late' === $st ? __( 'late', 'insightweb' ) : __( 'failed', 'insightweb' ) ),
			);
		}
		if ( 'fresh' !== $st ) {
			return array(
				'ok'   => false,
				'hold' => false,
				/* translators: %s: source name. */
				'why'  => sprintf( __( 'the status of %s is not known', 'insightweb' ), $label ),
			);
		}
		$days = $ctx['days'][ $src ] ?? null;
		if ( null === $days ) {
			return array(
				'ok'   => false,
				'hold' => false,
				/* translators: %s: source name. */
				'why'  => sprintf( __( 'the days of %s rows are not known', 'insightweb' ), $label ),
			);
		}
		if ( (int) $days < $min ) {
			return array(
				'ok'   => false,
				'hold' => false,
				/* translators: 1: source name, 2: days stored, 3: days needed. */
				'why'  => sprintf( __( '%1$s has %2$d days of rows, %3$d are needed', 'insightweb' ), $label, (int) $days, $min ),
			);
		}
	}
	return array(
		'ok'   => true,
		'hold' => false,
		'why'  => '',
	);
}

/**
 * The minimum in both windows. Empty when it passes, otherwise the reason.
 *
 * @param int|null $a    Earlier window.
 * @param int|null $b    Last window.
 * @param int      $min  Minimum.
 * @param string   $what What is counted, for the sentence.
 */
function insightweb_rec_oi_min( ?int $a, ?int $b, int $min, string $what ): string {
	if ( null === $a || null === $b ) {
		/* translators: %s: what is counted, such as sessions. */
		return sprintf( __( '%s not available in both windows', 'insightweb' ), $what );
	}
	if ( $a < $min || $b < $min ) {
		/* translators: 1: what is counted, 2: minimum. */
		return sprintf( __( '%1$s under %2$d in one of the windows', 'insightweb' ), $what, $min );
	}
	return '';
}

/**
 * Matcher: impressions up, position stable (exposure may be expanding).
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_impr_stable( array $c, array $p, array $ctx ): array {
	$t    = insightweb_rec_oi_thresholds();
	$need = insightweb_rec_oi_need( $ctx, array( 'gsc' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	$why = insightweb_rec_oi_min( $c['impr'], $p['impr'], (int) $t['min_impr'], __( 'impressions', 'insightweb' ) );
	if ( '' === $why && ( null === $c['pos'] || null === $p['pos'] ) ) {
		$why = __( 'position not available in both windows', 'insightweb' );
	}
	if ( '' !== $why ) {
		return insightweb_rec_oi_result( false, false, $why );
	}
	$ir      = insightweb_rec_oi_rel( $p['impr'], $c['impr'] );
	$moved   = (float) $c['pos'] - (float) $p['pos'];
	$stable  = abs( $moved ) <= (float) $t['position_stable'];
	$fires   = null !== $ir && $ir >= (float) $t['impr_up'] && $stable;
	$support = array();
	$against = array();
	if ( null !== $ir && $ir >= (float) $t['impr_up'] ) {
		/* translators: %s: signed percent, such as +20%. */
		$support[] = sprintf( __( 'Impressions %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $ir ) );
	}
	if ( $stable ) {
		/* translators: %+.1f: signed places, such as -0.4. */
		$support[] = sprintf( __( 'Average position moved %+.1f places', 'insightweb' ), $moved );
	} else {
		/* translators: %+.1f: signed places, such as -2.0. */
		$against[] = sprintf( __( 'Average position moved %+.1f places, more than the stable band', 'insightweb' ), $moved );
	}
	$interp = $fires
		? __( 'Exposure may be expanding: the page is shown more often and its average position has barely moved. Visibility is growing, so the click rate is the figure to watch.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, $against, $interp );
}

/**
 * Matcher: position worse, click rate up (query mix or page relevance may be changing).
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_position_ctr( array $c, array $p, array $ctx ): array {
	$t    = insightweb_rec_oi_thresholds();
	$need = insightweb_rec_oi_need( $ctx, array( 'gsc' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	$why = insightweb_rec_oi_min( $c['impr'], $p['impr'], (int) $t['min_impr'], __( 'impressions', 'insightweb' ) );
	if ( '' === $why && ( null === $c['pos'] || null === $p['pos'] || null === $c['ctr'] || null === $p['ctr'] ) ) {
		$why = __( 'position or click rate not available in both windows', 'insightweb' );
	}
	if ( '' !== $why ) {
		return insightweb_rec_oi_result( false, false, $why );
	}
	$moved   = (float) $c['pos'] - (float) $p['pos'];
	$cr      = insightweb_rec_oi_rel( $p['ctr'], $c['ctr'] );
	$fires   = $moved >= (float) $t['position_worse'] && null !== $cr && $cr >= (float) $t['ctr_up'];
	$support = array();
	$against = array();
	if ( $moved >= (float) $t['position_worse'] ) {
		/* translators: %+.1f: signed places, such as +1.5. */
		$support[] = sprintf( __( 'Average position moved %+.1f places, worse', 'insightweb' ), $moved );
	}
	if ( null !== $cr && $cr >= (float) $t['ctr_up'] ) {
		/* translators: %s: signed percent, such as +15%. */
		$support[] = sprintf( __( 'Click rate %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $cr ) );
	}
	if ( $moved <= -(float) $t['position_worse'] ) {
		/* translators: %+.1f: signed places, such as -1.5. */
		$against[] = sprintf( __( 'Average position moved %+.1f places, better, so the click rate may simply follow the position', 'insightweb' ), $moved );
	}
	$interp = $fires
		? __( 'Query mix or page relevance may be changing: the page ranks lower for some queries and its click rate still rose.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, $against, $interp );
}

/**
 * Matcher: click rate down, Clarity engagement up. The worked case of Notion section 3: do not rewrite the title only for CTR.
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_ctr_engagement( array $c, array $p, array $ctx ): array {
	$t    = insightweb_rec_oi_thresholds();
	$need = insightweb_rec_oi_need( $ctx, array( 'gsc', 'clarity' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	$why = insightweb_rec_oi_min( $c['impr'], $p['impr'], (int) $t['min_impr'], __( 'impressions', 'insightweb' ) );
	if ( '' === $why ) {
		$why = insightweb_rec_oi_min( $c['clarity']['sessions'], $p['clarity']['sessions'], (int) $t['min_sessions'], __( 'Clarity sessions', 'insightweb' ) );
	}
	if ( '' === $why && ( null === $c['ctr'] || null === $p['ctr'] ) ) {
		$why = __( 'click rate not available in both windows', 'insightweb' );
	}
	if ( '' === $why && ( null === $c['clarity']['active'] || null === $p['clarity']['active'] ) ) {
		$why = __( 'Clarity active seconds not available in both windows', 'insightweb' );
	}
	if ( '' !== $why ) {
		return insightweb_rec_oi_result( false, false, $why );
	}
	$cr      = insightweb_rec_oi_rel( $p['ctr'], $c['ctr'] );
	$ar      = insightweb_rec_oi_rel( $p['clarity']['active'], $c['clarity']['active'] );
	$fires   = null !== $cr && null !== $ar && $cr <= (float) $t['ctr_down'] && $ar >= (float) $t['active_up'];
	$support = array();
	$against = array();
	if ( null !== $cr && $cr <= (float) $t['ctr_down'] ) {
		/* translators: %s: signed percent, such as -25%. */
		$support[] = sprintf( __( 'Click rate %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $cr ) );
	}
	if ( null !== $ar && $ar >= (float) $t['active_up'] ) {
		/* translators: %s: signed percent, such as +15%. */
		$support[] = sprintf( __( 'Clarity active time %s, so engagement is holding', 'insightweb' ), insightweb_rec_oi_pct( $ar ) );
	}
	if ( null !== $c['sessions'] && null !== $p['sessions'] && $p['sessions'] > 0 && $c['sessions'] >= $p['sessions'] * 0.9 ) {
		$support[] = __( 'Organic sessions stable or up', 'insightweb' );
	}
	if ( null !== $ar && $ar <= (float) $t['active_down'] ) {
		/* translators: %s: signed percent, such as -15%. */
		$against[] = sprintf( __( 'Clarity active time %s, so engagement is falling too', 'insightweb' ), insightweb_rec_oi_pct( $ar ) );
	}
	$flags_c = $c['clarity']['flag_days'];
	$flags_p = $p['clarity']['flag_days'];
	if ( null !== $flags_c && $flags_c >= (int) $t['flag_days'] && ( null === $flags_p || $flags_c > $flags_p ) ) {
		/* translators: %d: days with a Clarity quality flag. */
		$against[] = sprintf( __( 'Clarity quality flag on %d days, more than before', 'insightweb' ), $flags_c );
	}
	$interp = $fires
		? __( 'Click rate has declined while engagement remains healthy. The decline may be associated with broader impression exposure or a change in query mix. The figures do not establish that the title is underperforming.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, $against, $interp );
}

/**
 * Matcher: impressions up, organic sessions down (click capture or query mix).
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_visibility_sessions( array $c, array $p, array $ctx ): array {
	$t    = insightweb_rec_oi_thresholds();
	$need = insightweb_rec_oi_need( $ctx, array( 'gsc', 'ga4' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	$why = insightweb_rec_oi_min( $c['impr'], $p['impr'], (int) $t['min_impr'], __( 'impressions', 'insightweb' ) );
	if ( '' === $why ) {
		$why = insightweb_rec_oi_min( $c['sessions'], $p['sessions'], (int) $t['min_sessions'], __( 'organic sessions', 'insightweb' ) );
	}
	if ( '' !== $why ) {
		return insightweb_rec_oi_result( false, false, $why );
	}
	$ir      = insightweb_rec_oi_rel( $p['impr'], $c['impr'] );
	$sr      = insightweb_rec_oi_rel( $p['sessions'], $c['sessions'] );
	$cr      = insightweb_rec_oi_rel( $p['clicks'], $c['clicks'] );
	$fires   = null !== $ir && null !== $sr && $ir >= (float) $t['impr_up'] && $sr <= (float) $t['sessions_down'];
	$support = array();
	$against = array();
	if ( null !== $ir && $ir >= (float) $t['impr_up'] ) {
		/* translators: %s: signed percent, such as +30%. */
		$support[] = sprintf( __( 'Impressions %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $ir ) );
	}
	if ( null !== $sr && $sr <= (float) $t['sessions_down'] ) {
		/* translators: %s: signed percent, such as -15%. */
		$support[] = sprintf( __( 'Organic sessions %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $sr ) );
	}
	if ( null !== $cr && $cr >= (float) $t['ctr_up'] && null !== $sr && $sr <= (float) $t['sessions_down'] ) {
		/* translators: %s: signed percent, such as +12%. */
		$against[] = sprintf( __( 'Search Console clicks %s while organic sessions fell: the two sources disagree', 'insightweb' ), insightweb_rec_oi_pct( $cr ) );
	}
	$interp = $fires
		? __( 'Visibility has grown, but fewer visits arrive from organic search. Check click capture (the title and description as shown in search) and the query mix behind the extra impressions.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, $against, $interp );
}

/**
 * Matcher: organic traffic up, quality down (growth may bring less relevant visitors).
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_traffic_quality( array $c, array $p, array $ctx ): array {
	$t    = insightweb_rec_oi_thresholds();
	$need = insightweb_rec_oi_need( $ctx, array( 'ga4', 'clarity' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	$why = insightweb_rec_oi_min( $c['sessions'], $p['sessions'], (int) $t['min_sessions'], __( 'organic sessions', 'insightweb' ) );
	if ( '' === $why ) {
		$why = insightweb_rec_oi_min( $c['clarity']['sessions'], $p['clarity']['sessions'], (int) $t['min_sessions'], __( 'Clarity sessions', 'insightweb' ) );
	}
	if ( '' === $why && null === $c['clarity']['flag_days'] && null === $c['clarity']['active'] && null === $c['clarity']['rage'] ) {
		$why = __( 'Clarity quality figures not available', 'insightweb' );
	}
	if ( '' !== $why ) {
		return insightweb_rec_oi_result( false, false, $why );
	}
	$sr      = insightweb_rec_oi_rel( $p['sessions'], $c['sessions'] );
	$ar      = insightweb_rec_oi_rel( $p['clarity']['active'], $c['clarity']['active'] );
	$reasons = array();
	$flags   = $c['clarity']['flag_days'];
	if ( null !== $flags && $flags >= (int) $t['flag_days'] ) {
		/* translators: %d: days with a Clarity quality flag. */
		$reasons[] = sprintf( __( 'Clarity quality flag on %d days', 'insightweb' ), $flags );
	}
	if ( null !== $ar && $ar <= (float) $t['active_down'] ) {
		/* translators: %s: signed percent, such as -12%. */
		$reasons[] = sprintf( __( 'Clarity active time %s', 'insightweb' ), insightweb_rec_oi_pct( $ar ) );
	}
	$share_up = null;
	foreach ( array( 'rage', 'dead', 'quickback' ) as $k ) {
		if ( null !== $c['clarity'][ $k ] && null !== $p['clarity'][ $k ] ) {
			$d        = (float) $c['clarity'][ $k ] - (float) $p['clarity'][ $k ];
			$share_up = null === $share_up ? $d : max( $share_up, $d );
		}
	}
	if ( null !== $share_up && $share_up >= (float) $t['share_points'] ) {
		/* translators: %s: points, such as 2.5. */
		$reasons[] = sprintf( __( 'rage, dead or quick-back share up %s points', 'insightweb' ), number_format( $share_up, 1, '.', '' ) );
	}
	$fires   = null !== $sr && $sr >= (float) $t['sessions_up'] && array() !== $reasons;
	$support = array();
	$against = array();
	if ( null !== $sr && $sr >= (float) $t['sessions_up'] ) {
		/* translators: %s: signed percent, such as +25%. */
		$support[] = sprintf( __( 'Organic sessions %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $sr ) );
	}
	foreach ( $reasons as $r ) {
		$support[] = $r;
	}
	if ( null !== $ar && $ar >= (float) $t['active_up'] ) {
		/* translators: %s: signed percent, such as +15%. */
		$against[] = sprintf( __( 'Clarity active time %s, so visitors are engaging', 'insightweb' ), insightweb_rec_oi_pct( $ar ) );
	}
	$interp = $fires
		? __( 'Growth may bring less relevant visitors: the new visits show weaker quality signals on Clarity.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, $against, $interp );
}

/**
 * Matcher: demand up, visibility flat (a content or ranking opportunity). Per keyword or topic, so there is no page minimum.
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_demand_flat( array $c, array $p, array $ctx ): array {
	$t    = insightweb_rec_oi_thresholds();
	$need = insightweb_rec_oi_need( $ctx, array( 'gsc' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	if ( null === $c['demand'] || null === $p['demand'] ) {
		return insightweb_rec_oi_result( false, false, __( 'demand not available in both windows (Trends or volume)', 'insightweb' ) );
	}
	if ( null === $c['impr'] || null === $p['impr'] ) {
		return insightweb_rec_oi_result( false, false, __( 'impressions not available in both windows', 'insightweb' ) );
	}
	$dr      = insightweb_rec_oi_rel( $p['demand'], $c['demand'] );
	$ir      = insightweb_rec_oi_rel( $p['impr'], $c['impr'] );
	$flat    = ( $c['impr'] < (int) $t['flat_impr'] && $p['impr'] < (int) $t['flat_impr'] ) || ( null !== $ir && abs( $ir ) <= (float) $t['flat_band'] );
	$fires   = null !== $dr && $dr >= (float) $t['demand_up'] && $flat;
	$support = array();
	if ( null !== $dr && $dr >= (float) $t['demand_up'] ) {
		/* translators: %s: signed percent, such as +30%. */
		$support[] = sprintf( __( 'Demand %s against the 28 days before', 'insightweb' ), insightweb_rec_oi_pct( $dr ) );
	}
	if ( $flat ) {
		$support[] = __( 'Visibility flat: impressions within 10%, or under 10 in both windows', 'insightweb' );
	}
	$interp = $fires
		? __( 'Demand is rising for this topic while the site is not seen more for it. A page or a ranking may be missing.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, array(), $interp );
}

/**
 * Matcher: visibility up, measured outcome flat. Stays off while organic key events are not collected.
 *
 * @param array $c   Last window (normalised).
 * @param array $p   Earlier window (normalised).
 * @param array $ctx Context.
 */
function insightweb_rec_oi_m_outcome_flat( array $c, array $p, array $ctx ): array {
	$t = insightweb_rec_oi_thresholds();
	if ( null === $c['outcome'] || null === $p['outcome'] ) {
		return insightweb_rec_oi_result( false, false, __( 'organic key events are not collected, so this pattern stays off', 'insightweb' ) );
	}
	$need = insightweb_rec_oi_need( $ctx, array( 'gsc', 'ga4' ) );
	if ( ! $need['ok'] ) {
		return insightweb_rec_oi_result( false, $need['hold'], $need['why'] );
	}
	$ir      = insightweb_rec_oi_rel( $p['impr'], $c['impr'] );
	$sr      = insightweb_rec_oi_rel( $p['sessions'], $c['sessions'] );
	$or      = insightweb_rec_oi_rel( $p['outcome'], $c['outcome'] );
	$up      = ( null !== $ir && $ir >= (float) $t['impr_up'] ) || ( null !== $sr && $sr >= (float) $t['sessions_up'] );
	$flat    = null !== $or && abs( $or ) <= (float) $t['outcome_band'];
	$fires   = $up && $flat;
	$support = array();
	if ( $up ) {
		$support[] = __( 'Visibility up against the 28 days before', 'insightweb' );
	}
	if ( $flat ) {
		/* translators: %s: signed percent, such as +2%. */
		$support[] = sprintf( __( 'Organic key events %s', 'insightweb' ), insightweb_rec_oi_pct( $or ) );
	}
	$interp = $fires
		? __( 'More traffic may not be turning into value: the measured outcome has not moved.', 'insightweb' )
		: '';
	return insightweb_rec_oi_result( true, false, '', $fires, $support, array(), $interp );
}

/**
 * Runs one pattern's matcher on two windows.
 *
 * @param string $key Pattern key.
 * @param array  $c   Last window (normalised).
 * @param array  $p   Earlier window (normalised).
 * @param array  $ctx Context.
 */
function insightweb_rec_oi_run( string $key, array $c, array $p, array $ctx ): array {
	switch ( $key ) {
		case 'impressions_up_position_stable':
			return insightweb_rec_oi_m_impr_stable( $c, $p, $ctx );
		case 'position_down_ctr_up':
			return insightweb_rec_oi_m_position_ctr( $c, $p, $ctx );
		case 'ctr_down_engagement_up':
			return insightweb_rec_oi_m_ctr_engagement( $c, $p, $ctx );
		case 'visibility_up_sessions_down':
			return insightweb_rec_oi_m_visibility_sessions( $c, $p, $ctx );
		case 'traffic_up_quality_down':
			return insightweb_rec_oi_m_traffic_quality( $c, $p, $ctx );
		case 'demand_up_visibility_flat':
			return insightweb_rec_oi_m_demand_flat( $c, $p, $ctx );
		case 'visibility_up_outcome_flat':
			return insightweb_rec_oi_m_outcome_flat( $c, $p, $ctx );
	}
	return insightweb_rec_oi_result( false, false, __( 'unknown pattern', 'insightweb' ) );
}

/**
 * Site changes that bear on a pattern. A note inside either window counts against the pattern only when it names the item's
 * own page, path or keyword (its page is then the item's target), or when its signal is one the pattern rests on. A
 * site-wide note that names nothing is shown as context and never changes a decision.
 *
 * @param string $pattern Pattern key.
 * @param array  $ctx     Context (events).
 * @param string $target  The item's page path or term.
 * @return string[] Sentences.
 */
function insightweb_rec_oi_relevant_changes( string $pattern, array $ctx, string $target ): array {
	$signals = insightweb_rec_oi_patterns()[ $pattern ]['signals'] ?? array();
	$out     = array();
	foreach ( (array) ( $ctx['events'] ?? array() ) as $e ) {
		if ( ! is_array( $e ) || ! in_array( $e['window'] ?? '', array( 'current', 'previous' ), true ) ) {
			continue;
		}
		$sig  = (string) ( $e['signal'] ?? '' );
		$page = (string) ( $e['page'] ?? '' );
		if ( ( '' !== $sig && in_array( $sig, $signals, true ) ) || ( '' !== $page && $page === $target ) ) {
			$out[] = (string) ( $e['text'] ?? '' );
		}
	}
	return $out;
}

/**
 * The decision the rules allow for a pattern that fires with nothing challenging it.
 *
 * @param string $pattern Pattern key.
 */
function insightweb_rec_oi_pattern_decision( string $pattern ): string {
	$map = array(
		'impressions_up_position_stable' => 'monitor',
		'position_down_ctr_up'           => 'investigate',
		'ctr_down_engagement_up'         => 'investigate',
		'visibility_up_sessions_down'    => 'investigate',
		'traffic_up_quality_down'        => 'investigate',
		'demand_up_visibility_flat'      => 'act',
		'visibility_up_outcome_flat'     => 'investigate',
	);
	return $map[ $pattern ] ?? 'investigate';
}

/**
 * The action the rules allow, by decision and pattern or trigger type. Fixed text: AI never writes it.
 *
 * @param string      $decision Decision.
 * @param string|null $pattern  Pattern key, or null.
 * @param string      $type     Item type.
 */
function insightweb_rec_oi_action( string $decision, ?string $pattern, string $type ): string {
	if ( 'none' === $decision ) {
		return __( 'No figures in the two windows for this item yet, so there is nothing to decide.', 'insightweb' );
	}
	if ( 'hold' === $decision ) {
		return __( 'Do not act on this run. Check again after the next complete run.', 'insightweb' );
	}
	if ( 'monitor' === $decision ) {
		return __( 'Check again once the missing figures are stored, and read the result 28 days after any action.', 'insightweb' );
	}
	if ( 'duplicate' === $type && 'investigate' === $decision ) {
		return __( 'Check whether the addresses show the same content, then choose one canonical address before changing anything.', 'insightweb' );
	}
	$pattern_text = array(
		'impressions_up_position_stable' => __( 'Keep the page as it is and watch whether the extra impressions turn into clicks.', 'insightweb' ),
		'position_down_ctr_up'           => __( 'Check whether the query mix or the relevance of the page is changing before changing it.', 'insightweb' ),
		'ctr_down_engagement_up'         => __( 'Do not rewrite the title only to lift the click rate. Check which queries bring the extra impressions, whether the click rate fell across all of them or only in new groups, and whether high-intent queries are losing clicks.', 'insightweb' ),
		'visibility_up_sessions_down'    => __( 'Check click capture (the title and description as shown in search) and the query mix behind the extra impressions.', 'insightweb' ),
		'traffic_up_quality_down'        => __( 'Check whether the landing pages that gained visits fit the visitors they bring: the Clarity flags and engagement on those pages.', 'insightweb' ),
		'demand_up_visibility_flat'      => __( 'Write or improve a page for this topic, after checking which page already owns it.', 'insightweb' ),
		'visibility_up_outcome_flat'     => __( 'Check whether the extra visits reach the goal pages. Organic key events are not collected yet, so this pattern stays off.', 'insightweb' ),
	);
	if ( null !== $pattern && isset( $pattern_text[ $pattern ] ) ) {
		return $pattern_text[ $pattern ];
	}
	if ( 'investigate' === $decision ) {
		return __( 'Check the figures that challenge the trigger (see counter_signals) before changing anything.', 'insightweb' );
	}
	// Act on the trigger alone: the rule's own suggestion for its type.
	$type_text = array(
		'striking'  => __( 'Improve the page for this term: its title, the opening text and a link or two from related pages.', 'insightweb' ),
		'low-ctr'   => __( 'Review the title and description of this page as they appear in search.', 'insightweb' ),
		'duplicate' => __( 'Set one address as the canonical one and redirect the others to it.', 'insightweb' ),
		'real-conflict' => __( 'Merge the weaker page into the stronger one with a redirect, or link the weaker page to the stronger one. Do not weaken either page.', 'insightweb' ),
	);
	return $type_text[ $type ] ?? __( 'Review the figures behind this item.', 'insightweb' );
}

/**
 * What to read 28 days after the decision.
 *
 * @param string|null $pattern Pattern key, or null.
 */
function insightweb_rec_oi_verification( ?string $pattern ): string {
	$measures = array(
		'ctr_down_engagement_up'         => __( 'the click rate and the Clarity active seconds of the page', 'insightweb' ),
		'impressions_up_position_stable' => __( 'impressions, average position and clicks', 'insightweb' ),
		'visibility_up_sessions_down'    => __( 'impressions and organic sessions', 'insightweb' ),
		'traffic_up_quality_down'        => __( 'organic sessions, Clarity flags and active seconds', 'insightweb' ),
		'position_down_ctr_up'           => __( 'average position and click rate for the query group', 'insightweb' ),
		'demand_up_visibility_flat'      => __( 'impressions for the topic and whether a page ranks for it', 'insightweb' ),
		'visibility_up_outcome_flat'     => __( 'impressions, organic sessions and organic key events, once collected', 'insightweb' ),
	);
	$what     = $measures[ (string) $pattern ] ?? __( 'impressions, clicks and average position for this item', 'insightweb' );
	/* translators: %s: the figures to read, such as impressions and clicks. */
	return sprintf( __( 'Read %s 28 days after the decision. A deliberate hold is judged the same way.', 'insightweb' ), $what );
}

/**
 * Runs the seven patterns on the two windows, in cohort order, and picks the first that fires.
 *
 * @param array $item Item.
 * @param array $ctx  Context (raw).
 * @param array $c    Last window (normalised).
 * @param array $p    Earlier window (normalised).
 * @return array{results: array<string, array<string, mixed>>, pattern: ?string}
 */
function insightweb_rec_oi_match( array $item, array $ctx, array $c, array $p ): array {
	$results = array();
	$fired   = null;
	foreach ( insightweb_rec_oi_candidates( $item ) as $key ) {
		$results[ $key ] = insightweb_rec_oi_run( $key, $c, $p, $ctx );
		if ( null === $fired && $results[ $key ]['fires'] ) {
			$fired = $key;
		}
	}
	return array(
		'results' => $results,
		'pattern' => $fired,
	);
}

/**
 * The added keys of one item, from the item and its context. Pure: no WordPress calls except translation.
 *
 * Context shape: current and previous (raw windows: impr, clicks, pos, sessions, demand, outcome, psi, clarity{sessions,
 * active, flag_days, rage, dead, quickback}); days (rows stored per source, site-wide: gsc, ga4, clarity); status (per
 * source: fresh, late, failed or unknown, from Site Health); events (null, or a list of arrays with window current|previous|
 * none, signal, page, text); seasonal (null, or current, previous and basis for the year-earlier windows).
 *
 * @param array $item Recommendation item.
 * @param array $ctx  Context.
 * @return array<string, mixed> The added keys.
 */
function insightweb_rec_oi_evaluate( array $item, array $ctx = array() ): array {
	$c_raw  = insightweb_rec_oi_window( $ctx['current'] ?? array() );
	$p_raw  = insightweb_rec_oi_window( $ctx['previous'] ?? array() );
	$type   = (string) ( $item['type'] ?? '' );
	$target = (string) ( $item['target'] ?? '' );
	$m      = insightweb_rec_oi_match( $item, $ctx, $c_raw, $p_raw );
	$res    = $m['results'];
	$fired  = $m['pattern'];

	$has_any  = null !== $c_raw['impr'] || null !== $c_raw['clicks'] || null !== $c_raw['pos'] || null !== $c_raw['sessions'] || null !== $c_raw['demand'];
	$any_ok   = false;
	$any_hold = false;
	$why      = array();
	foreach ( $res as $r ) {
		$any_ok   = $any_ok || $r['ok'];
		$any_hold = $any_hold || $r['hold'];
		if ( '' !== $r['why'] && ! in_array( $r['why'], $why, true ) ) {
			$why[] = $r['why'];
		}
	}

	$against     = array();
	$decision    = 'none';
	$evidence    = 'inconclusive';
	$hold_reason = '';
	$interp      = '';

	if ( 'duplicate' === $type ) {
		// Structural: the decision follows the address relation alone. Patterns add context only (see the return below).
		// The item's own 'confirmed' (set by the engine from the redirect or canonical evidence) decides. $ctx['redirect'] is a fallback.
		$confirmed   = true === ( $item['confirmed'] ?? null ) || true === ( $ctx['redirect'] ?? false );
		$decision    = $confirmed ? 'act' : 'investigate';
		$evidence    = $confirmed ? 'supported' : 'inconclusive';
		$hold_reason = $confirmed ? '' : __( 'Neither a shared canonical address nor a redirect is recorded for these addresses.', 'insightweb' );
		$interp      = null !== $fired ? (string) $res[ $fired ]['interp'] : __( 'The same page is reached under more than one address. Patterns add context only.', 'insightweb' );
	} elseif ( ! $has_any ) {
		$decision = 'none';
		$interp   = __( 'No figures for this item in the two windows.', 'insightweb' );
	} elseif ( null !== $fired ) {
		$support = $res[ $fired ]['support'];
		$against = array_values( array_unique( array_merge( $res[ $fired ]['against'], insightweb_rec_oi_relevant_changes( $fired, $ctx, $target ) ) ) );
		$C       = count( $against );
		$S       = 1 + count( $support ); // the trigger's own figures count as one piece of support
		$evidence = 0 === $C ? 'supported' : ( $S >= $C ? 'mixed' : 'contradicted' );
		$decision = $C > 0 ? 'investigate' : insightweb_rec_oi_pattern_decision( $fired );
		if ( 'ctr_down_engagement_up' === $fired ) {
			$hold_reason = __( 'Do not rewrite the title only to improve the click rate while engagement is holding.', 'insightweb' );
		}
		if ( $C > 0 && '' === $hold_reason ) {
			$hold_reason = __( 'A site change or a conflicting signal may explain this: check it before acting.', 'insightweb' );
		}
		$interp = (string) $res[ $fired ]['interp'];
	} elseif ( $any_ok ) {
		// No pattern matched and the checks could be read: the trigger stands unless something challenges it.
		foreach ( $res as $key => $r ) {
			if ( $r['ok'] ) {
				$against = array_merge( $against, $r['against'], insightweb_rec_oi_relevant_changes( $key, $ctx, $target ) );
			}
		}
		$against = array_values( array_unique( $against ) );
		$C       = count( $against );
		// Inputs that could not be read: the notion of "an item whose impact needs a missing input goes to Investigate".
		$missing = array();
		foreach ( $res as $r ) {
			if ( ! $r['ok'] && ! $r['hold'] && '' !== $r['why'] && ! in_array( $r['why'], $missing, true ) ) {
				$missing[] = $r['why'];
			}
		}
		if ( $C > 0 ) {
			$evidence    = 1 >= $C ? 'mixed' : 'contradicted'; // one piece of support: the trigger itself
			$decision    = 'investigate';
			$hold_reason = __( 'Some signals challenge the trigger: act only after they are checked.', 'insightweb' );
			$interp      = __( 'Some signals challenge the trigger. See counter_signals.', 'insightweb' );
		} elseif ( array() !== $missing ) {
			$evidence    = 'inconclusive';
			$decision    = 'investigate';
			$hold_reason = implode( '; ', $missing );
			$interp      = __( 'No pattern matched, and some inputs are missing, so the trigger cannot be confirmed. See the not-available items in context.', 'insightweb' );
		} else {
			$evidence = 'supported';
			$decision = 'act';
			$interp   = __( 'No known pattern matched. The trigger rests on its own figures, and the wider signals neither confirm nor challenge them.', 'insightweb' );
		}
	} elseif ( $any_hold ) {
		$decision    = 'hold';
		$hold_reason = implode( '; ', $why );
		$interp      = __( 'A source is late or failed, so no pattern is read in this run.', 'insightweb' );
	} else {
		$decision    = 'monitor';
		$hold_reason = implode( '; ', $why );
		$interp      = __( 'Not enough data to read a pattern. See the not-available items in context.', 'insightweb' );
	}

	// Seasonality: the same pattern on the year-earlier windows, when they are stored. Shown beside the change only.
	$seasonal = array(
		'available' => false,
		'text'      => __( 'not available: less than 13 months of rows stored', 'insightweb' ),
	);
	if ( null !== $fired && is_array( $ctx['seasonal'] ?? null ) ) {
		$sc    = insightweb_rec_oi_window( $ctx['seasonal']['current'] ?? array() );
		$sp    = insightweb_rec_oi_window( $ctx['seasonal']['previous'] ?? array() );
		$sr    = insightweb_rec_oi_run( $fired, $sc, $sp, $ctx );
		$basis = (string) ( $ctx['seasonal']['basis'] ?? '' );
		if ( ! $sr['ok'] ) {
			$seasonal = array(
				'available' => false,
				/* translators: %s: why the year-earlier check could not be read. */
				'text'      => sprintf( __( 'not available: %s', 'insightweb' ), $sr['why'] ),
			);
		} else {
			$text     = $sr['fires'] ? __( 'seasonal: the same pattern appeared a year earlier', 'insightweb' ) : __( 'not seasonal: the pattern did not appear a year earlier', 'insightweb' );
			$seasonal = array(
				'available' => true,
				'text'      => '' !== $basis ? $text . ' (' . $basis . ')' : $text,
			);
		}
	}

	return array(
		'trigger'            => sprintf(
			/* translators: 1: rule id, 2: rule version, 3: item type. */
			__( 'Rule %1$s, version %2$s: %3$s', 'insightweb' ),
			'' !== (string) ( $item['rule_id'] ?? '' ) ? (string) $item['rule_id'] : __( 'Not recorded', 'insightweb' ),
			'' !== (string) ( $item['rule_version'] ?? '' ) ? (string) $item['rule_version'] : __( 'Not recorded', 'insightweb' ),
			$type
		),
		'context'            => insightweb_rec_oi_entries( $item, $ctx, $c_raw, $p_raw, $fired, $res, $seasonal ),
		'pattern'            => $fired,
		'interpretation'     => $interp,
		'counter_signals'    => 'duplicate' === $type ? array() : $against,
		'evidence_state'     => $evidence,
		'recommended_action' => insightweb_rec_oi_action( $decision, 'duplicate' === $type ? null : $fired, $type ),
		'hold_reason'        => $hold_reason,
		'verification_plan'  => insightweb_rec_oi_verification( 'duplicate' === $type ? null : $fired ),
		'decision'           => $decision,
	);
}

/**
 * The context entries: one per signal, with its state (available or not available), its two values, its change and a
 * sentence. Missing evidence is a not-available entry, so nothing drops out silently. Each candidate pattern's check is also
 * listed here, with fires, no or not_available.
 *
 * @param array       $item     Item.
 * @param array       $ctx      Context (raw).
 * @param array       $c        Last window (normalised).
 * @param array       $p        Earlier window (normalised).
 * @param string|null $fired    Pattern that fired, or null.
 * @param array       $res      Matcher results by pattern key.
 * @param array       $seasonal Seasonal result: available (bool) and text.
 * @return array<string, array<string, mixed>>
 */
function insightweb_rec_oi_entries( array $item, array $ctx, array $c, array $p, ?string $fired, array $res, array $seasonal ): array {
	$in_pattern = null !== $fired ? ( insightweb_rec_oi_patterns()[ $fired ]['signals'] ?? array() ) : array();
	$role       = static function ( string $key ) use ( $in_pattern ) {
		return in_array( $key, $in_pattern, true ) ? 'supporting' : 'context';
	};
	$entry      = static function ( string $label, $cur, $prev, $change, string $text, string $role_name ) {
		return array(
			'label'    => $label,
			'state'    => 'available',
			'role'     => $role_name,
			'current'  => $cur,
			'previous' => $prev,
			'change'   => $change,
			'text'     => $text,
		);
	};
	$na         = static function ( string $label, string $reason ) {
		return array(
			'label'    => $label,
			'state'    => 'not_available',
			'role'     => 'missing',
			'current'  => null,
			'previous' => null,
			'change'   => null,
			'text'     => $reason,
		);
	};
	$out        = array();

	$out['impr'] = null !== $c['impr'] && null !== $p['impr']
		? $entry( __( 'Impressions', 'insightweb' ), $c['impr'], $p['impr'], insightweb_rec_oi_rel( $p['impr'], $c['impr'] ), __( 'Impressions in the last 28 days against the 28 before.', 'insightweb' ), $role( 'impr' ) )
		: $na( __( 'Impressions', 'insightweb' ), __( 'Impressions are not available in both windows.', 'insightweb' ) );

	$out['position'] = null !== $c['pos'] && null !== $p['pos']
		? $entry( __( 'Average position', 'insightweb' ), $c['pos'], $p['pos'], $c['pos'] - $p['pos'], __( 'Average position in places; a higher number is worse. The change is in places.', 'insightweb' ), $role( 'position' ) )
		: $na( __( 'Average position', 'insightweb' ), __( 'Average position is not available in both windows.', 'insightweb' ) );

	$out['ctr'] = null !== $c['ctr'] && null !== $p['ctr']
		? $entry( __( 'Click rate', 'insightweb' ), $c['ctr'], $p['ctr'], insightweb_rec_oi_rel( $p['ctr'], $c['ctr'] ), __( 'Clicks divided by impressions; the change is relative.', 'insightweb' ), $role( 'ctr' ) )
		: $na( __( 'Click rate', 'insightweb' ), __( 'Click rate is not available in both windows.', 'insightweb' ) );

	$out['sessions'] = null !== $c['sessions'] && null !== $p['sessions']
		? $entry( __( 'Organic sessions', 'insightweb' ), $c['sessions'], $p['sessions'], insightweb_rec_oi_rel( $p['sessions'], $c['sessions'] ), __( 'GA4 organic sessions for this page; the change is relative.', 'insightweb' ), $role( 'sessions' ) )
		: $na( __( 'Organic sessions', 'insightweb' ), __( 'Organic sessions are not available in both windows.', 'insightweb' ) );

	$out['clarity'] = null !== $c['clarity']['active'] && null !== $p['clarity']['active']
		? $entry( __( 'Clarity active seconds', 'insightweb' ), $c['clarity']['active'], $p['clarity']['active'], insightweb_rec_oi_rel( $p['clarity']['active'], $c['clarity']['active'] ), __( 'Clarity active seconds, the engagement stand-in for organic traffic; the change is relative.', 'insightweb' ), $role( 'clarity' ) )
		: $na( __( 'Clarity active seconds', 'insightweb' ), __( 'Clarity active seconds are not available in both windows (56 days of Clarity rows are needed).', 'insightweb' ) );

	$out['clarity_quality'] = null !== $c['clarity']['flag_days']
		? $entry( __( 'Clarity quality flags', 'insightweb' ), $c['clarity']['flag_days'], $p['clarity']['flag_days'], null, __( 'Days with a Clarity quality flag in each window.', 'insightweb' ), $role( 'clarity' ) )
		: $na( __( 'Clarity quality flags', 'insightweb' ), __( 'Clarity quality flags are not available.', 'insightweb' ) );

	$out['demand'] = null !== $c['demand'] && null !== $p['demand']
		? $entry( __( 'Demand', 'insightweb' ), $c['demand'], $p['demand'], insightweb_rec_oi_rel( $p['demand'], $c['demand'] ), __( 'Demand index or volume; the change is relative.', 'insightweb' ), $role( 'demand' ) )
		: $na( __( 'Demand', 'insightweb' ), __( 'Demand is not available in both 28-day windows: Trends and volume are stored monthly or as a 12-month index.', 'insightweb' ) );

	$out['outcome'] = null !== $c['outcome'] && null !== $p['outcome']
		? $entry( __( 'Organic key events', 'insightweb' ), $c['outcome'], $p['outcome'], insightweb_rec_oi_rel( $p['outcome'], $c['outcome'] ), __( 'Organic key events; the change is relative.', 'insightweb' ), $role( 'outcome' ) )
		: $na( __( 'Organic key events', 'insightweb' ), __( 'Organic key events are not collected (GA4 pulls them for referral and social traffic only), so the outcome is not available.', 'insightweb' ) );

	$out['psi'] = $na( __( 'PageSpeed', 'insightweb' ), __( 'PageSpeed is weekly; no two-window figure is read by the patterns yet.', 'insightweb' ) );

	$events = $ctx['events'] ?? null;
	if ( is_array( $events ) ) {
		$now  = count( array_filter( $events, static fn( $e ) => is_array( $e ) && 'current' === ( $e['window'] ?? '' ) ) );
		$then = count( array_filter( $events, static fn( $e ) => is_array( $e ) && 'previous' === ( $e['window'] ?? '' ) ) );
		$out['site_changes'] = $entry( __( 'Site changes', 'insightweb' ), $now, $then, null, __( 'Site notes dated in each window. They are context, and count against a pattern only when they bear on it.', 'insightweb' ), 'context' );
		// One entry per note in either window, so each is visible. A note counts only when it names this item (its page is then set).
		$n = 0;
		foreach ( $events as $e ) {
			if ( ! is_array( $e ) || ! in_array( $e['window'] ?? '', array( 'current', 'previous' ), true ) ) {
				continue;
			}
			$names                    = '' !== (string) ( $e['page'] ?? '' );
			$out[ 'site_note_' . $n ] = array(
				'label'    => __( 'Site note', 'insightweb' ),
				'state'    => 'available',
				'role'     => 'context',
				'current'  => null,
				'previous' => null,
				'change'   => null,
				'text'     => (string) ( $e['text'] ?? '' ) . ' ' . ( $names
					? __( '(names this item: it counts against a pattern it bears on)', 'insightweb' )
					: __( '(context only: it names neither this item nor a signal of the pattern)', 'insightweb' ) ),
			);
			++$n;
		}
	} else {
		$out['site_changes'] = $na( __( 'Site changes', 'insightweb' ), __( 'Site notes were not read.', 'insightweb' ) );
	}

	$out['seasonal'] = array(
		'label'    => __( 'Seasonality', 'insightweb' ),
		'state'    => $seasonal['available'] ? 'available' : 'not_available',
		'role'     => $seasonal['available'] ? 'context' : 'missing',
		'current'  => null,
		'previous' => null,
		'change'   => null,
		'text'     => $seasonal['text'],
	);

	foreach ( $res as $key => $r ) {
		$out[ 'pattern_' . $key ] = array(
			'label'    => $key,
			'state'    => $r['fires'] ? 'fires' : ( $r['ok'] ? 'no' : 'not_available' ),
			'role'     => $r['ok'] ? 'context' : 'missing',
			'current'  => null,
			'previous' => null,
			'change'   => null,
			'text'     => $r['ok'] ? ( $r['fires'] ? $r['interp'] : __( 'The pattern did not match.', 'insightweb' ) ) : $r['why'],
		);
	}

	$i = 0;
	foreach ( (array) ( $item['na'] ?? array() ) as $note ) {
		if ( is_string( $note ) && '' !== $note ) {
			$out[ 'item_na_' . $i ] = $na( __( 'Item input not available', 'insightweb' ), $note );
			++$i;
		}
	}

	foreach ( array( 'gsc', 'ga4', 'clarity' ) as $src ) {
		$st                  = (string) ( $ctx['status'][ $src ] ?? 'unknown' );
		$out[ 'status_' . $src ] = array(
			'label'    => insightweb_rec_oi_source_label( $src ),
			'state'    => 'fresh' === $st ? 'available' : 'not_available',
			'role'     => 'context',
			'current'  => $st,
			'previous' => null,
			'change'   => null,
			'text'     => sprintf(
				/* translators: 1: source name, 2: status (fresh, late, failed or unknown). */
				__( '%1$s: %2$s (Site Health)', 'insightweb' ),
				insightweb_rec_oi_source_label( $src ),
				$st
			),
		);
	}
	return $out;
}

/**
 * Adds the Opportunity Intelligence keys to an item. A key the item already has is kept as it is, so the trigger is never
 * overridden. With a context given, this is pure.
 *
 * @param array      $item Recommendation item.
 * @param array|null $ctx  Context, or null to read the stored rows through insightweb_rec_oi_context().
 * @return array The item, with the added keys.
 */
function insightweb_rec_oi_attach( array $item, ?array $ctx = null ): array {
	$ctx   = null === $ctx ? insightweb_rec_oi_context( $item ) : $ctx;
	$added = insightweb_rec_oi_evaluate( $item, $ctx );
	foreach ( $added as $key => $value ) {
		if ( ! array_key_exists( $key, $item ) ) {
			$item[ $key ] = $value;
		}
	}
	return $item;
}

/**
 * The text for the "Explain with AI" prompt, built here from the rule outputs only. It adds no figure that is not in the
 * item: the decision, the pattern, and the sentences the rules wrote. Place it after the item's own facts.
 *
 * @param array $rec An item that went through insightweb_rec_oi_attach().
 */
function insightweb_rec_oi_prompt_text( array $rec ): string {
	if ( ! isset( $rec['decision'] ) ) {
		return '';
	}
	$lines = array();
	/* translators: %s: a decision word such as investigate. */
	$lines[] = sprintf( __( 'Rule decision: %s.', 'insightweb' ), (string) $rec['decision'] );
	if ( ! empty( $rec['pattern'] ) ) {
		/* translators: %s: pattern key. */
		$lines[] = sprintf( __( 'Pattern found by the rules: %s.', 'insightweb' ), (string) $rec['pattern'] );
	}
	if ( ! empty( $rec['interpretation'] ) ) {
		$lines[] = (string) $rec['interpretation'];
	}
	foreach ( (array) ( $rec['counter_signals'] ?? array() ) as $c ) {
		/* translators: %s: a sentence that challenges the trigger. */
		$lines[] = sprintf( __( 'Challenge: %s', 'insightweb' ), (string) $c );
	}
	if ( ! empty( $rec['hold_reason'] ) ) {
		/* translators: %s: why an action should wait. */
		$lines[] = sprintf( __( 'Hold: %s', 'insightweb' ), (string) $rec['hold_reason'] );
	}
	/* translators: %s: the action the rules allow. */
	$lines[] = sprintf( __( 'Action the rules allow: %s', 'insightweb' ), (string) ( $rec['recommended_action'] ?? '' ) );
	return implode( "\n", $lines );
}

/* ---------- The context builder: reads the stored rows. Anything not collected is left out, never 0. ---------- */

/**
 * Builds the context from the rows the plugin already stores. Reads the obs table (through insightweb_si_table()), the run
 * log (insightweb_si_runs(), insightweb_si_run_problem(), insightweb_si_stale()) and the site notes
 * (insightweb_si_site_notes()). Nothing is fetched from the network.
 *
 * Windows: the last 28 days stored, ending yesterday (as insightweb_si_page_metrics() does), and the 28 days before. The
 * year-earlier windows are added only when Search Console rows reach back 13 months; rows older than 90 days are monthly, so
 * they are read as a daily average over the days of the month and labelled "monthly approximation".
 *
 * @param array $item Recommendation item.
 * @return array Context for insightweb_rec_oi_evaluate().
 */
function insightweb_rec_oi_context( array $item ): array {
	$empty = array(
		'current'  => array(),
		'previous' => array(),
		'days'     => array(),
		'status'   => array(),
		'events'   => null,
		'seasonal' => null,
	);
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return $empty;
	}
	$type   = (string) ( $item['type'] ?? '' );
	$target = (string) ( $item['target'] ?? '' );
	$kw_id  = 0;
	if ( 'striking' === $type && function_exists( 'insightweb_kw_id_by_norm' ) && function_exists( 'insightweb_si_norm' ) ) {
		$kw_id = (int) insightweb_kw_id_by_norm( insightweb_si_norm( $target ) );
	}
	$page_key = ( 0 === $kw_id && '' !== $target && 'striking' !== $type ) ? md5( $target ) : '';

	$w   = (int) insightweb_rec_oi_thresholds()['window'];
	$end = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' );
	$to  = $end->format( 'Y-m-d' );
	$cur = $end->modify( '-' . ( $w - 1 ) . ' days' )->format( 'Y-m-d' );
	$pre = $end->modify( '-' . ( 2 * $w - 1 ) . ' days' )->format( 'Y-m-d' );

	$split = insightweb_rec_oi_split( insightweb_rec_oi_rows( $kw_id, $page_key, $pre, $to, false ), $cur, $pre, $to );

	$status = array();
	foreach ( array( 'gsc', 'ga4', 'clarity' ) as $src ) {
		$status[ $src ] = insightweb_rec_oi_status( $src );
	}

	$events = null;
	if ( function_exists( 'insightweb_si_site_notes' ) ) {
		$events = array();
		foreach ( insightweb_si_site_notes( $pre, $to ) as $note ) {
			$day      = (string) ( $note['d'] ?? '' );
			$names    = '' !== $target && ( false !== stripos( (string) ( $note['txt'] ?? '' ), $target ) || $target === (string) ( $note['page'] ?? '' ) );
			$events[] = array(
				'window' => $day >= $cur ? 'current' : 'previous',
				'signal' => '', // free text names no signal; a signal-tagged note would set one
				'page'   => $names ? $target : '', // the note names this item's page, path or keyword
				'text'   => sprintf(
					/* translators: 1: day, 2: the site note's own text. */
					__( 'Site note on %1$s: %2$s', 'insightweb' ),
					$day,
					(string) ( $note['txt'] ?? '' )
				),
			);
		}
	}

	return array(
		'current'  => insightweb_rec_oi_aggregate( $split['current'] ),
		'previous' => insightweb_rec_oi_aggregate( $split['previous'] ),
		'days'     => insightweb_rec_oi_days( $pre, $to ),
		'status'   => $status,
		'events'   => $events,
		'seasonal' => insightweb_rec_oi_seasonal( $kw_id, $page_key, $cur, $pre, $to ),
	);
}

/**
 * Rows of the obs table for one scope: a keyword (its Search Console query rows) or a page (its Search Console page rows,
 * GA4 organic sessions and Clarity rows, by page_key). Daily rows only, unless $months adds the monthly Search Console rows.
 *
 * @param int    $kw_id    Keyword id, or 0.
 * @param string $page_key md5 of the page path, or ''.
 * @param string $from     First day (Y-m-d).
 * @param string $to       Last day (Y-m-d).
 * @param bool   $months   Also read monthly Search Console rows (older than 90 days).
 * @return object[]
 */
function insightweb_rec_oi_rows( int $kw_id, string $page_key, string $from, string $to, bool $months ): array {
	global $wpdb;
	$o = insightweb_si_table( 'obs' );
	if ( $kw_id > 0 ) {
		$period = $months ? "( period = 'day' OR ( period = 'month' AND src = 'gsc' ) )" : "period = 'day'";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $period is one of two fixed strings.
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, period, src, metric, clicks, impr, pos, value FROM %i WHERE {$period} AND kw_id = %d AND src = 'gsc' AND metric = 'q' AND d BETWEEN %s AND %s", $o, $kw_id, $from, $to ) );
	}
	if ( '' === $page_key ) {
		return array();
	}
	$period = $months ? "( period = 'day' OR ( period = 'month' AND src = 'gsc' ) )" : "period = 'day'";
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $period is one of two fixed strings.
	return (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, period, src, metric, clicks, impr, pos, value FROM %i WHERE {$period} AND kw_id = 0 AND page_key = %s AND d BETWEEN %s AND %s AND ( ( src = 'gsc' AND metric = 'p' ) OR ( src = 'ga4' AND metric = 'organic' ) OR src = 'clarity' )", $o, $page_key, $from, $to ) );
}

/**
 * Splits rows into the two windows, grouped by source. Rows outside both windows are dropped. Monthly rows are spread over
 * the days of their month (a daily average), so they can be summed like daily rows.
 *
 * @param object[] $rows Rows.
 * @param string   $cur  First day of the last window.
 * @param string   $pre  First day of the earlier window.
 * @param string   $to   Last day.
 * @return array{current: array<string, object[]>, previous: array<string, object[]>, basis: string}
 */
function insightweb_rec_oi_split( array $rows, string $cur, string $pre, string $to ): array {
	$out   = array(
		'current'  => array(),
		'previous' => array(),
		'basis'    => 'daily',
	);
	$daily = array();
	foreach ( $rows as $r ) {
		if ( 'month' === (string) ( $r->period ?? '' ) ) {
			$out['basis'] = 'monthly approximation';
			$first        = new DateTimeImmutable( substr( (string) $r->d, 0, 7 ) . '-01' );
			$days         = (int) $first->format( 't' );
			for ( $i = 0; $i < $days; $i++ ) {
				$day = $first->modify( '+' . $i . ' days' )->format( 'Y-m-d' );
				if ( $day < $pre || $day > $to ) {
					continue;
				}
				$spread         = clone $r;
				$spread->d      = $day;
				$spread->impr   = null === $r->impr ? null : (int) $r->impr / $days;
				$spread->clicks = null === $r->clicks ? null : (int) $r->clicks / $days;
				$spread->value  = null === $r->value ? null : (float) $r->value / $days;
				$daily[]        = $spread;
			}
			continue;
		}
		$daily[] = $r;
	}
	foreach ( $daily as $r ) {
		$d = (string) $r->d;
		if ( $d < $pre || $d > $to ) {
			continue;
		}
		$window                                  = $d >= $cur ? 'current' : 'previous';
		$out[ $window ][ (string) $r->src ][] = $r;
	}
	return $out;
}

/**
 * Rows summed into one window's figures: Search Console impressions, clicks and average position (weighted by impressions),
 * GA4 organic sessions, and the Clarity figures. A source with no rows in the window is left out (null), not 0.
 *
 * @param array<string, object[]> $by_src Rows of one window, grouped by source.
 * @return array Raw window.
 */
function insightweb_rec_oi_aggregate( array $by_src ): array {
	$out = array();
	if ( ! empty( $by_src['gsc'] ) ) {
		$impr = 0.0;
		$clk  = 0.0;
		$pw   = 0.0;
		foreach ( $by_src['gsc'] as $r ) {
			$impr += (float) ( $r->impr ?? 0 );
			$clk  += (float) ( $r->clicks ?? 0 );
			$pw   += null === $r->pos ? 0.0 : (float) $r->pos * (float) ( $r->impr ?? 0 );
		}
		$out['impr']   = (int) round( $impr );
		$out['clicks'] = (int) round( $clk );
		$out['pos']    = $impr > 0 ? round( $pw / $impr, 2 ) : null;
	}
	if ( ! empty( $by_src['ga4'] ) ) {
		$sum = 0.0;
		foreach ( $by_src['ga4'] as $r ) {
			$sum += (float) ( $r->value ?? 0 );
		}
		$out['sessions'] = (int) round( $sum );
	}
	if ( ! empty( $by_src['clarity'] ) ) {
		$out['clarity'] = insightweb_rec_oi_clarity( $by_src['clarity'] );
	}
	return $out;
}

/**
 * Clarity's figures for one window, from its daily rows. Shares and active seconds are averaged weighted by each day's
 * sessions. A flag day is one that insightweb_si_clarity_flagged() flags.
 *
 * @param object[] $rows Daily Clarity rows of the page.
 * @return array{sessions: int, active: float|null, flag_days: int, rage: float|null, dead: float|null, quickback: float|null}
 */
function insightweb_rec_oi_clarity( array $rows ): array {
	$by_day = array();
	foreach ( $rows as $r ) {
		$by_day[ (string) $r->d ][ (string) $r->metric ] = (float) ( $r->value ?? 0 );
	}
	$sess = 0.0;
	$w    = 0.0;
	$acc  = array(
		'active'    => 0.0,
		'rage'      => 0.0,
		'dead'      => 0.0,
		'quickback' => 0.0,
	);
	$flag = 0;
	foreach ( $by_day as $m ) {
		$s     = (float) ( $m['sessions'] ?? 0 );
		$sess += $s;
		if ( $s > 0 ) {
			$w += $s;
			foreach ( array_keys( $acc ) as $k ) {
				$acc[ $k ] += (float) ( $m[ $k ] ?? 0 ) * $s;
			}
		}
		if ( function_exists( 'insightweb_si_clarity_flagged' ) && insightweb_si_clarity_flagged( $m ) ) {
			++$flag;
		}
	}
	$avg = static function ( string $k ) use ( $acc, $w ) {
		return $w > 0 ? round( $acc[ $k ] / $w, 2 ) : null;
	};
	return array(
		'sessions'  => (int) round( $sess ),
		'active'    => $avg( 'active' ),
		'flag_days' => $flag,
		'rage'      => $avg( 'rage' ),
		'dead'      => $avg( 'dead' ),
		'quickback' => $avg( 'quickback' ),
	);
}

/**
 * Days with rows, site-wide and per source, over a range. Depth of stored data is read here, not one page's rows, so a page
 * with few visits is not mistaken for a short history.
 *
 * @param string $from First day.
 * @param string $to   Last day.
 * @return array<string, int|null> gsc, ga4, clarity: a count, or null when the query failed.
 */
function insightweb_rec_oi_days( string $from, string $to ): array {
	global $wpdb;
	$o   = insightweb_si_table( 'obs' );
	$out = array();
	// phpcs:disable WordPress.DB.DirectDatabaseQuery -- reads the plugin's own table.
	$n_gsc     = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT d) FROM %i WHERE period = 'day' AND src = 'gsc' AND metric = 'p' AND d BETWEEN %s AND %s", $o, $from, $to ) );
	$n_ga4     = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT d) FROM %i WHERE period = 'day' AND src = 'ga4' AND metric = 'organic' AND d BETWEEN %s AND %s", $o, $from, $to ) );
	$n_clarity = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT d) FROM %i WHERE period = 'day' AND src = 'clarity' AND d BETWEEN %s AND %s", $o, $from, $to ) );
	// phpcs:enable WordPress.DB.DirectDatabaseQuery
	foreach ( array( 'gsc' => $n_gsc, 'ga4' => $n_ga4, 'clarity' => $n_clarity ) as $src => $n ) {
		$out[ $src ] = null === $n ? null : (int) $n;
	}
	return $out;
}

/**
 * The year-earlier windows for the seasonal check, or null when Search Console rows do not reach back 13 months.
 *
 * @param int    $kw_id    Keyword id, or 0.
 * @param string $page_key md5 of the page path, or ''.
 * @param string $cur      First day of the last window.
 * @param string $pre      First day of the earlier window.
 * @param string $to       Last day.
 * @return array{current: array, previous: array, basis: string}|null
 */
function insightweb_rec_oi_seasonal( int $kw_id, string $page_key, string $cur, string $pre, string $to ): ?array {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$first = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(d) FROM %i WHERE src = 'gsc' AND metric IN ('p', 'q') AND period IN ('day', 'month')", $o ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$back  = static function ( string $day ): string {
		return ( new DateTimeImmutable( $day ) )->modify( '-365 days' )->format( 'Y-m-d' );
	};
	if ( '' === $first || $first > $back( $pre ) ) {
		return null;
	}
	$split = insightweb_rec_oi_split(
		insightweb_rec_oi_rows( $kw_id, $page_key, $back( $pre ), $back( $to ), true ),
		$back( $cur ),
		$back( $pre ),
		$back( $to )
	);
	return array(
		'current'  => insightweb_rec_oi_aggregate( $split['current'] ),
		'previous' => insightweb_rec_oi_aggregate( $split['previous'] ),
		'basis'    => $split['basis'],
	);
}

/**
 * A source's state from the run log: failed, late, fresh, or unknown when it has never run here.
 *
 * @param string $src Source key.
 */
function insightweb_rec_oi_status( string $src ): string {
	if ( ! function_exists( 'insightweb_si_runs' ) || ! function_exists( 'insightweb_si_run_problem' ) || ! function_exists( 'insightweb_si_stale' ) ) {
		return 'unknown';
	}
	if ( ! isset( insightweb_si_runs()[ $src ] ) ) {
		return 'unknown';
	}
	if ( '' !== insightweb_si_run_problem( $src ) ) {
		return 'failed';
	}
	return insightweb_si_stale( $src ) ? 'late' : 'fresh';
}
