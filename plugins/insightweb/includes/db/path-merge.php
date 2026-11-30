<?php
/**
 * One-time merge of stored rows whose page differs only by the trailing slash or the host's case (version 1.6.0).
 *
 * From 1.6.0 insightweb_si_path() gives every page one form (the site's permalink rule), so new imports already add
 * such rows together. This job does the same for the rows stored before: Search Console style rows only (clicks,
 * impressions and position), where adding up is right. A row whose new form already exists is added to it (clicks and
 * impressions summed, position weighted by impressions) and removed; otherwise its page is renamed. 500 rows per run,
 * booked again until done. The counts before and after are kept in the option insightweb_si_path_merge.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_PATH_MERGE     = 'insightweb_si_path_merge';
const INSIGHTWEB_SI_PATH_MERGE_JOB = 'insightweb_path_merge';

/**
 * Two rows of one page, day and metric as one: clicks and impressions added, position weighted by impressions.
 *
 * @param array $a clicks, impr, pos.
 * @param array $b clicks, impr, pos.
 * @return array{clicks: int, impr: int, pos: float|null}
 */
function insightweb_si_merge_gsc( array $a, array $b ): array {
	$ia   = (int) ( $a['impr'] ?? 0 );
	$ib   = (int) ( $b['impr'] ?? 0 );
	$impr = $ia + $ib;
	$pa   = isset( $a['pos'] ) ? (float) $a['pos'] : null;
	$pb   = isset( $b['pos'] ) ? (float) $b['pos'] : null;
	if ( null === $pa || null === $pb ) {
		$pos = $pa ?? $pb;
	} else {
		$pos = $impr ? ( $pa * $ia + $pb * $ib ) / $impr : ( $pa + $pb ) / 2;
	}
	return array(
		'clicks' => (int) ( $a['clicks'] ?? 0 ) + (int) ( $b['clicks'] ?? 0 ),
		'impr'   => $impr,
		'pos'    => $pos,
	);
}

/**
 * One run: up to $limit rows after the last id seen.
 *
 * @param int $limit Rows per run.
 * @return array The job's state.
 */
function insightweb_si_path_merge_step( int $limit = 500 ): array {
	global $wpdb;
	$st = (array) get_option( INSIGHTWEB_SI_PATH_MERGE, array() );
	if ( ! empty( $st['done'] ) || ! insightweb_si_ready() ) {
		return $st;
	}
	$o = insightweb_si_table( 'obs' );
	if ( ! isset( $st['last'] ) ) {
		$st = array(
			'last'    => 0,
			'renamed' => 0,
			'merged'  => 0,
			'before'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE page <> '' AND clicks IS NOT NULL", $o ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'started' => gmdate( 'c' ),
		);
	}
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, kw_id, page, src, metric, period, d, clicks, impr, pos FROM %i WHERE id > %d AND page <> '' AND clicks IS NOT NULL ORDER BY id LIMIT %d", $o, (int) $st['last'], $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$mode = insightweb_si_slash_mode();
	foreach ( $rows as $r ) {
		$st['last'] = (int) $r['id'];
		$new        = insightweb_si_path_slash( (string) $r['page'], $mode );
		if ( $new === $r['page'] ) {
			continue;
		}
		$twin = $wpdb->get_row( $wpdb->prepare( 'SELECT id, clicks, impr, pos FROM %i WHERE src = %s AND metric = %s AND period = %s AND d = %s AND kw_id = %d AND page_key = %s', $o, $r['src'], $r['metric'], $r['period'], $r['d'], (int) $r['kw_id'], md5( $new ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $twin ) {
			$m = insightweb_si_merge_gsc( $twin, $r );
			$wpdb->update( $o, $m, array( 'id' => (int) $twin['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $o, array( 'id' => (int) $r['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			++$st['merged'];
		} else {
			$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$o,
				array(
					'page'     => $new,
					'page_key' => md5( $new ),
				),
				array( 'id' => (int) $r['id'] )
			);
			++$st['renamed'];
		}
	}
	if ( count( $rows ) < $limit ) {
		$st['done']  = true;
		$st['after'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE page <> '' AND clicks IS NOT NULL", $o ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$st['ended'] = gmdate( 'c' );
	}
	update_option( INSIGHTWEB_SI_PATH_MERGE, $st, false );
	return $st;
}

add_action(
	INSIGHTWEB_SI_PATH_MERGE_JOB,
	function () {
		$st = insightweb_si_path_merge_step();
		if ( empty( $st['done'] ) ) {
			wp_schedule_single_event( time() + 60, INSIGHTWEB_SI_PATH_MERGE_JOB );
		}
	}
);
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_SI_PATH_MERGE_JOB ) ) );

// Booked once, after the update, while the site has a slash rule and the merge has not finished.
add_action(
	'admin_init',
	function () {
		if ( get_option( 'insightweb_off' ) || '' === insightweb_si_slash_mode() || ! empty( ( (array) get_option( INSIGHTWEB_SI_PATH_MERGE, array() ) )['done'] ) ) {
			return;
		}
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_PATH_MERGE_JOB ) ) {
			wp_schedule_single_event( time() + 120, INSIGHTWEB_SI_PATH_MERGE_JOB );
		}
	}
);
