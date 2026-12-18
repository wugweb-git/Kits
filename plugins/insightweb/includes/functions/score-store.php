<?php
/**
 * Keyword Rank score store (G5): what the model result is kept as, in the score table's kr_* columns. Pure: it maps a
 * model result (insightweb_si_kr_model) and the input states (insightweb_si_kr_signals) to column values and touches no
 * database. Nothing calls it yet, so no stored score changes; the old columns (score, s_*) keep being written by today's code.
 *
 * Every kr_* column is NULL until a model result is stored: NULL means "not computed yet", never zero.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The kr_* columns of the scores table, in table order. */
function insightweb_si_kr_store_keys(): array {
	return array( 'kr_cohort', 'kr_status', 'kr_coverage', 'kr_state_d', 'kr_state_o', 'kr_state_m', 'kr_state_e', 'kr_num', 'kr_den', 'kr_input_from', 'kr_input_to', 'kr_volume_src', 'kr_reject', 'kr_at' );
}

/**
 * The new columns for one keyword.
 *
 * @param array $model   insightweb_si_kr_model() result.
 * @param array $signals insightweb_si_kr_signals() result (its "rejected" list gives the reason of a rejected observation).
 * @param array $ctx     Optional: volume_excluded (insightweb_si_volume_pick()'s excluded figures), input_from and input_to (Y-m-d, the dates the inputs cover), volume_source (a short name), at (Y-m-d H:i:s; default now).
 * @return array<string, mixed> Column => value, every kr_* column, NULL where the fact is not known.
 */
function insightweb_si_kr_store_columns( array $model, array $signals, array $ctx = array() ): array {
	$date   = function ( $v ) {
		return is_string( $v ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) ? $v : null;
	};
	$state  = function ( $k ) use ( $model, $signals ) {
		$s = $model['states'][ $k ] ?? null;
		// Opportunity has no weight in KR-C5, so the model calls it Not applicable there; but a position that could not be read (the source failed) is still
		// recorded as Missing, so the stored state tells the truth about the input (it changes neither the score nor the coverage).
		if ( 'O' === $k && 'na' === $s && 'missing' === ( $signals['signals'][ $k ]['state'] ?? null ) ) {
			$s = 'missing';
		}
		return in_array( $s, array( 'scored', 'na', 'missing' ), true ) ? (string) $s : null;
	};
	$rej    = array();
	foreach ( (array) ( $signals['rejected'] ?? array() ) as $r ) {
		if ( is_array( $r ) && isset( $r['field'], $r['reason'] ) ) {
			$rej[] = (string) $r['field'] . ':' . (string) $r['reason'];
		}
	}
	// Volume figures left out for want of a date (F5): one entry for the reason, with the sources it covers.
	$undated = array();
	foreach ( (array) ( $ctx['volume_excluded'] ?? array() ) as $x ) {
		if ( is_array( $x ) && 'volume_undated' === ( $x['reason'] ?? '' ) && is_string( $x['src'] ?? null ) ) {
			$undated[ $x['src'] ] = $x['src'];
		}
	}
	if ( $undated ) {
		$rej[] = 'volume28:volume_undated:' . implode( ',', $undated );
	}
	$volume = isset( $ctx['volume_source'] ) && is_string( $ctx['volume_source'] ) && '' !== $ctx['volume_source'] ? substr( $ctx['volume_source'], 0, 24 ) : null;
	$at     = isset( $ctx['at'] ) && is_string( $ctx['at'] ) && '' !== $ctx['at'] ? $ctx['at'] : ( function_exists( 'insightweb_si_now' ) ? insightweb_si_now() : gmdate( 'Y-m-d H:i:s' ) );
	$scored = 'scored' === ( $model['status'] ?? '' );
	return array(
		'kr_cohort'     => isset( $model['cohort'] ) ? (string) $model['cohort'] : null,
		'kr_status'     => in_array( $model['status'] ?? null, array( 'scored', 'not_enough_data' ), true ) ? (string) $model['status'] : null,
		'kr_coverage'   => isset( $model['coverage'] ) ? round( (float) $model['coverage'], 2 ) : null,
		'kr_state_d'    => $state( 'D' ),
		'kr_state_o'    => $state( 'O' ),
		'kr_state_m'    => $state( 'M' ),
		'kr_state_e'    => $state( 'E' ),
		'kr_num'        => $scored && isset( $model['num'] ) ? (int) $model['num'] : null,
		'kr_den'        => $scored && isset( $model['den'] ) ? (int) $model['den'] : null,
		'kr_input_from' => $date( $ctx['input_from'] ?? null ),
		'kr_input_to'   => $date( $ctx['input_to'] ?? null ),
		'kr_volume_src' => $volume,
		'kr_reject'     => $rej ? substr( implode( '; ', $rej ), 0, 191 ) : null,
		'kr_at'         => $at,
	);
}

/**
 * One keyword through the model: the G3 input states into the G1 model, and what the score store and its readers need.
 *
 * @param array    $in    insightweb_si_kr_signals() inputs, plus optional 'ctx' (insightweb_si_kr_store_columns() context).
 * @param int|null $floor The floor; null = insightweb_si_score_floor().
 * @return array{score: int, parts: array{s_demand: int, s_opportunity: int, s_engagement: int, s_momentum: int}, status: string, at_floor: bool, ned: bool, model: array, signals: array, columns: array}
 *         score is the shown score, or 0 for "not enough data" (the column cannot be NULL; status says which it is).
 */
function insightweb_si_kr_compute( array $in, ?int $floor = null ): array {
	$pos  = isset( $in['pos'] ) && null !== $in['pos'] && (float) $in['pos'] > 0 ? (float) $in['pos'] : null;
	$sig  = insightweb_si_kr_signals( $in );
	$mod  = insightweb_si_kr_model( $pos, $sig['signals'], $floor ?? insightweb_si_score_floor() );
	$ned  = 'scored' !== $mod['status'];
	$part = function ( string $k ) use ( $sig ): int {
		$s = $sig['signals'][ $k ] ?? array();
		return 'scored' === ( $s['state'] ?? '' ) && null !== ( $s['value'] ?? null ) ? (int) $s['value'] : 0;
	};
	return array(
		'score'    => $ned ? 0 : (int) $mod['score'],
		'parts'    => array(
			's_demand'      => $part( 'D' ),
			's_opportunity' => $part( 'O' ),
			's_engagement'  => $part( 'E' ),
			's_momentum'    => $part( 'M' ),
		),
		'status'   => (string) $mod['status'],
		'at_floor' => ! $ned && ! empty( $mod['at_floor'] ),
		'ned'      => $ned,
		'model'    => $mod,
		'signals'  => $sig,
		'columns'  => insightweb_si_kr_store_columns( $mod, $sig, (array) ( $in['ctx'] ?? array() ) ),
	);
}
