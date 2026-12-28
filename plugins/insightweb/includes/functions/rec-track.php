<?php
/**
 * B12: confidence from the track record. A rule (the issue type the after-done check logs its verdict under) with at least
 * INSIGHTWEB_REC_TRACK_MIN_CHECKS finished checks gets a factor from its own helped rate: FLOOR + (CEILING - FLOOR) x helped /
 * finished, so 0.8 at none helped, 1.0 at half, 1.2 at all. Below the threshold the factor is 1.0 and nothing changes.
 * Unclear verdicts are not finished checks. The factor reorders the ranked list when it is read (rec-view.php,
 * insightweb_rec_view_open_rows). Stored priorities are never rewritten, and nothing is stored.
 *
 * Confirmed by owner (27 Dec 2026): 30 finished checks per rule, 0.8 floor, 1.2 ceiling.
 * Change these three constants here only.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Finished checks a rule needs before its track record counts. */
const INSIGHTWEB_REC_TRACK_MIN_CHECKS = 30;
/** The factor at no check helped. */
const INSIGHTWEB_REC_TRACK_FLOOR = 0.8;
/** The factor at every check helped. */
const INSIGHTWEB_REC_TRACK_CEILING = 1.2;

/**
 * The factor for one rule (pure): 1.0 below the threshold; else FLOOR + (CEILING - FLOOR) x helped / finished.
 *
 * @param int $finished Finished checks (helped, same and worse; never unclear).
 * @param int $helped   Of those, the helped ones.
 */
function insightweb_rec_track_factor( int $finished, int $helped ): float {
	if ( $finished < INSIGHTWEB_REC_TRACK_MIN_CHECKS ) {
		return 1.0;
	}
	$rate = max( 0.0, min( 1.0, $helped / $finished ) );
	return INSIGHTWEB_REC_TRACK_FLOOR + ( INSIGHTWEB_REC_TRACK_CEILING - INSIGHTWEB_REC_TRACK_FLOOR ) * $rate;
}

/**
 * One rule's counts (pure): finished, helped and the factor. Unclear is given but never counted.
 *
 * @param array{helped?:int,same?:int,worse?:int,unclear?:int} $counts Verdict counts for one rule.
 * @return array{helped:int,finished:int,factor:float}
 */
function insightweb_rec_track_for( array $counts ): array {
	$helped   = (int) ( $counts['helped'] ?? 0 );
	$finished = $helped + (int) ( $counts['same'] ?? 0 ) + (int) ( $counts['worse'] ?? 0 );
	return array(
		'helped'   => $helped,
		'finished' => $finished,
		'factor'   => insightweb_rec_track_factor( $finished, $helped ),
	);
}

/**
 * The factors by rule, for the rules with the threshold met (pure). A rule below it is not in the map, so it has factor 1.0.
 *
 * @param array $by_type Rule (issue type) => verdict counts.
 * @return array<string,array{helped:int,finished:int,factor:float}>
 */
function insightweb_rec_track_map( array $by_type ): array {
	$out = array();
	foreach ( $by_type as $type => $counts ) {
		$rec = insightweb_rec_track_for( (array) $counts );
		if ( $rec['finished'] >= INSIGHTWEB_REC_TRACK_MIN_CHECKS ) {
			$out[ (string) $type ] = $rec;
		}
	}
	return $out;
}

/**
 * The owner's line for a ranked item (pure). Empty when the factor is 1.
 *
 * @param float $factor   The rule's factor.
 * @param int   $helped   Helped checks for the rule.
 * @param int   $finished Finished checks for the rule.
 */
function insightweb_rec_track_text( float $factor, int $helped, int $finished ): string {
	if ( abs( $factor - 1.0 ) < 1e-9 ) {
		return '';
	}
	$pct = (int) round( abs( $factor - 1.0 ) * 100 );
	if ( $factor > 1.0 ) {
		/* translators: 1: checks that helped, 2: finished checks for this rule, 3: percent the rule ranks higher by. */
		return sprintf( __( 'Track record: %1$s of %2$s checks for this rule helped, so it ranks %3$s%% higher.', 'insightweb' ), number_format_i18n( $helped ), number_format_i18n( $finished ), number_format_i18n( $pct ) );
	}
	/* translators: 1: checks that helped, 2: finished checks for this rule, 3: percent the rule ranks lower by. */
	return sprintf( __( 'Track record: %1$s of %2$s checks for this rule helped, so it ranks %3$s%% lower.', 'insightweb' ), number_format_i18n( $helped ), number_format_i18n( $finished ), number_format_i18n( $pct ) );
}

/**
 * Verdict counts by rule from the store (one counted query per request): type => [ helped, same, worse, unclear ]. Empty
 * before the records exist. The rule is the issue's own type, the same one the check logs its verdict under.
 */
function insightweb_rec_track_counts(): array {
	if ( ! function_exists( 'insightweb_rec_ready' ) || ! insightweb_rec_ready() ) {
		return array();
	}
	global $wpdb;
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			'SELECT i.type AS type, h.result AS result, COUNT(*) AS n FROM %i h JOIN %i i ON i.id = h.issue_id WHERE h.kind = %s GROUP BY i.type, h.result', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names come from insightweb_rec_table().
			insightweb_rec_table( 'history' ),
			insightweb_rec_table( 'issues' ),
			'check'
		),
		ARRAY_A
	);
	$out = array();
	foreach ( $rows as $r ) {
		$type = (string) $r['type'];
		$res  = (string) $r['result'];
		if ( in_array( $res, array( 'helped', 'same', 'worse', 'unclear' ), true ) ) {
			$out[ $type ][ $res ] = ( $out[ $type ][ $res ] ?? 0 ) + (int) $r['n'];
		}
	}
	return $out;
}
