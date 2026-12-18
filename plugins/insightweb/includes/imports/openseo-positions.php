<?php
/**
 * OpenSEO positions import (12 Nov 2026): Google positions read through OpenSEO's live results, sent as a CSV on
 * Search Insights → Settings → Imports.
 *
 * - The rows are stored as their own source (src openseo_serp), never as the browser checks (src live): OpenSEO's
 *   reads are not like-for-like with the bookmarklet's, so priority, the Check list and the Live check column keep
 *   reading only the browser checks. The Keywords tab shows the OpenSEO position in its own column.
 * - Columns: date, query (or keyword), position; optional url, top3, paa, source. When there is a source column, only
 *   rows whose source names OpenSEO are stored, so a file that also holds browser checks can be sent as it is.
 * - Only our keywords are stored; other searches are skipped. Position: a number is stored as the value, anything else
 *   (">9", "not found") as text. Stored as month rows with the day of the read (as the browser checks are), so the rollup leaves them; sending the same day again replaces it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_OPENSEO_POS = 'openseo_serp';

add_filter(
	'insightweb_si_import_kinds',
	function ( $kinds ) {
		$kinds[ INSIGHTWEB_SI_OPENSEO_POS ] = __( 'OpenSEO positions (CSV: date, query, position; optional: url, top3, paa, source). Kept apart from the browser checks.', 'insightweb' );
		return $kinds;
	}
);

add_filter(
	'insightweb_si_import_run',
	function ( $out, string $kind, string $raw ) {
		return INSIGHTWEB_SI_OPENSEO_POS === $kind ? insightweb_si_openseo_pos_import( $raw ) : $out;
	},
	10,
	3
);

/**
 * Store one OpenSEO positions file.
 *
 * @param string $raw File or pasted text: a header row, then one row per search.
 * @return array{rows: int, skipped: int, error: string, other: int}
 */
function insightweb_si_openseo_pos_import( string $raw ): array {
	$out  = array(
		'rows'    => 0,
		'skipped' => 0,
		'other'   => 0,
		'error'   => '',
	);
	$read = insightweb_si_import_read( INSIGHTWEB_SI_OPENSEO_POS, $raw );
	if ( '' !== $read['error'] ) {
		$out['error'] = $read['error'];
		return $out;
	}
	$map = insightweb_si_kw_map(); // Our keywords only: an OpenSEO search never becomes a keyword record by itself.
	foreach ( $read['recs'] as $r ) {
		if ( $r['other'] ) {
			++$out['other']; // A browser check or another source in the same file: not stored here.
			continue;
		}
		$id  = (int) ( $map[ insightweb_si_norm( $r['term'] ) ] ?? 0 );
		$chk = insightweb_position_check( $r['txt'], $r['d'] ); // The same check as driver rows (integration-drivers.php).
		if ( '' !== $r['why'] || ! $id || null === $chk ) {
			++$out['skipped'];
			continue;
		}
		$day   = $chk['d'];
		$extra = $r['extra'];
		$ok    = insightweb_si_obs_put(
			$id,
			'',
			INSIGHTWEB_SI_OPENSEO_POS,
			'position',
			'month',
			$day,
			array(
				'value' => $chk['value'],
				'txt'   => $chk['txt'],
			)
		);
		foreach ( $extra as $metric => $v ) {
			$ok = insightweb_si_obs_put( $id, '', INSIGHTWEB_SI_OPENSEO_POS, $metric, 'month', $day, array( 'txt' => $v ) ) && $ok;
		}
		$ok ? ++$out['rows'] : ++$out['skipped'];
	}
	return $out;
}

/**
 * The latest OpenSEO position of each keyword, for the Keywords tab.
 *
 * @param int[] $ids Keyword IDs.
 * @return array<int, object> id => row (value, txt, d).
 */
function insightweb_si_openseo_positions( array $ids ): array {
	global $wpdb;
	$ids = array_filter( array_map( 'intval', $ids ) );
	if ( ! $ids || ! insightweb_si_ready() ) {
		return array();
	}
	$o    = insightweb_si_table( 'obs' );
	$in   = implode( ',', $ids );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, value, txt, d FROM %i WHERE src = %s AND metric = 'position' AND kw_id IN ({$in}) ORDER BY d", $o, INSIGHTWEB_SI_OPENSEO_POS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers and a table name.
	$out  = array();
	foreach ( $rows as $r ) {
		$out[ (int) $r->kw_id ] = $r; // Ordered by day: the latest wins.
	}
	return $out;
}
