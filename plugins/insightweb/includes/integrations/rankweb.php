<?php
/**
 * What Search Insights reads from RankWeb (read only; nothing is written to RankWeb, and no score is worked out here):
 * - the SEO score of each published item, the integer RankWeb keeps in post meta _rankweb_score (0–100; the meta is absent
 *   when RankWeb has not enough data). Shown as "SEO Score (RankWeb)" beside Rank Math's score on the Pages tab.
 *
 * Only when RankWeb is active. With it inactive nothing here runs, and InsightWeb works as before.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Whether RankWeb is active: its version constant and its site-score function are both loaded. */
function insightweb_si_rankweb_active(): bool {
	return defined( 'RANKWEB_VERSION' ) && function_exists( 'rankweb_seo_score_site' );
}

/**
 * RankWeb SEO score per site path, for published items that have one. Read in batches of 500 by post ID, cached for an
 * hour. Nothing is read while RankWeb is inactive.
 *
 * @return array<string, int> path => score (0–100, for display only).
 */
function insightweb_si_rankweb_scores(): array {
	if ( ! insightweb_si_rankweb_active() ) {
		return array();
	}
	$cached = get_transient( 'insightweb_rw_scores' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	global $wpdb;
	$out  = array();
	$last = 0;
	do {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read only, cached below.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_value FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key = %s AND m.meta_value <> '' AND m.post_id > %d ORDER BY m.post_id ASC LIMIT %d", '_rankweb_score', $last, 500 ) );
		if ( ! $rows ) {
			break;
		}
		$ids = array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) );
		_prime_post_caches( $ids, true, false ); // with terms: a permalink with %category% asks for them per post otherwise
		foreach ( $rows as $r ) {
			$path = insightweb_si_object_path( 'post', (int) $r->post_id );
			if ( '' !== $path && is_numeric( $r->meta_value ) ) {
				$out[ $path ] = max( 0, min( 100, (int) $r->meta_value ) );
			}
		}
		$last = max( $ids );
	} while ( count( $rows ) === 500 );
	set_transient( 'insightweb_rw_scores', $out, HOUR_IN_SECONDS );
	return $out;
}
