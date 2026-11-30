<?php
/**
 * InsightWeb as a search data provider, through WordPress filters only.
 *
 * Another plugin that wants Search Console figures asks three filters, and InsightWeb answers them from its own tables.
 * This file names no function, constant or table of that plugin: it only hooks the filter names below. Nothing here runs
 * unless something applies those filters, and nothing is registered while Search Console data is not ready.
 *
 * The contract (the asking plugin documents it too):
 * - sourceweb_search_providers( array $providers ): add [ 'id' => 'insightweb', 'label' => 'InsightWeb' ] when ready.
 * - sourceweb_search_page_metrics( array $metrics, array $paths, string $window ): path => [ 'impressions', 'clicks' ] for
 *   the windows '28d' (28 days) and '3m' (90 days; daily rows are kept 90 days). A path is the page's address without host,
 *   query or fragment; a trailing slash does not matter. Only paths no earlier provider has answered are added.
 * - sourceweb_search_keyword_metrics( array $metrics, array $norms, string $window ): normal form of a keyword =>
 *   [ 'impressions', 'clicks', 'position' ] for '28d' (the keyword table keeps 28-day figures only; '3m' gets no rows).
 * - sourceweb_search_demand_terms( $terms ): keywords with at least 20 impressions in 28 days, English, brand flagged,
 *   as q, impr, clicks, pos, brand, rising (false: Rising is off until 8 weeks of history).
 *
 * Ready means the Search Insights tables exist and Search Console has had a successful import. The page figures are
 * answered only while that import is within the last 28 days (an older run leaves the window empty, so no figure is
 * better than a zero).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Search Console data is connected and imported at least once (InsightWeb's own ready check, and its run log). */
function insightweb_hs_ready(): bool {
	if ( ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() ) {
		return false;
	}
	return function_exists( 'insightweb_si_runs' ) && (int) ( insightweb_si_runs()['gsc']['ok'] ?? 0 ) > 0;
}

/** The last Search Console import is within the 28-day window the page figures cover. */
function insightweb_hs_fresh(): bool {
	return insightweb_hs_ready() && (int) ( insightweb_si_runs()['gsc']['ok'] ?? 0 ) > time() - 28 * DAY_IN_SECONDS;
}

/**
 * A path as Search Insights stores it: the address without host, query or fragment, with a leading slash.
 *
 * @param string $p Path as asked.
 */
function insightweb_hs_path( string $p ): string {
	$p = (string) preg_replace( '/[?#].*$/s', '', trim( $p ) );
	return '' === $p ? '/' : $p;
}

/**
 * The slash variants of a path (with and without the trailing slash), so either spelling finds its row.
 *
 * @param string $p A path.
 * @return string[]
 */
function insightweb_hs_variants( string $p ): array {
	$p = insightweb_hs_path( $p );
	if ( '/' === $p ) {
		return array( '/' );
	}
	return array_values( array_unique( array( $p, rtrim( $p, '/' ), rtrim( $p, '/' ) . '/' ) ) );
}

/**
 * Add Search Console page figures for the paths asked and the window, for paths nobody has answered yet.
 *
 * @param mixed  $metrics Answers so far (path => figures).
 * @param mixed  $paths   Paths asked for.
 * @param string $window  '28d' or '3m'.
 * @return array
 */
function insightweb_hs_page_metrics( $metrics, $paths = array(), $window = '28d' ) {
	$metrics = is_array( $metrics ) ? $metrics : array();
	if ( ! insightweb_hs_fresh() || ! function_exists( 'insightweb_si_page_metrics_for' ) ) {
		return $metrics;
	}
	$paths = array_values( array_unique( array_filter( array_map( 'strval', (array) $paths ), 'strlen' ) ) );
	if ( ! $paths ) {
		return $metrics;
	}
	$ask = array();
	foreach ( $paths as $p ) {
		$ask = array_merge( $ask, insightweb_hs_variants( $p ) );
	}
	$rows = insightweb_si_page_metrics_for( array_values( array_unique( $ask ) ), '3m' === (string) $window ? 90 : 28 );
	foreach ( $paths as $p ) {
		if ( isset( $metrics[ $p ] ) ) {
			continue; // an earlier provider's row stays
		}
		foreach ( insightweb_hs_variants( $p ) as $v ) {
			if ( isset( $rows[ $v ] ) ) {
				$metrics[ $p ] = array(
					'impressions' => (int) $rows[ $v ]['impr'],
					'clicks'      => (int) $rows[ $v ]['clicks'],
				);
				break;
			}
		}
	}
	return $metrics;
}

/**
 * Add the keyword table's 28-day figures for the keywords asked (28d only), for keywords nobody has answered yet.
 *
 * @param mixed  $metrics Answers so far (norm => figures).
 * @param mixed  $norms   Keywords asked for (normal form).
 * @param string $window  '28d' or '3m'.
 * @return array
 */
function insightweb_hs_keyword_metrics( $metrics, $norms = array(), $window = '28d' ) {
	global $wpdb;
	$metrics = is_array( $metrics ) ? $metrics : array();
	if ( ! insightweb_hs_ready() || '3m' === (string) $window || ! function_exists( 'insightweb_si_table' ) ) {
		return $metrics;
	}
	$norms = array_values( array_unique( array_filter( array_map( 'strval', (array) $norms ), 'strlen' ) ) );
	foreach ( array_chunk( $norms, 500 ) as $chunk ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per keyword, built here; the table is %i.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT norm, impr28, clicks28, pos28 FROM %i WHERE impr28 > 0 AND norm IN (' . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')', array_merge( array( insightweb_si_table( 'keywords' ) ), $chunk ) ) );
		foreach ( (array) $rows as $r ) {
			if ( ! isset( $metrics[ (string) $r->norm ] ) ) {
				$metrics[ (string) $r->norm ] = array(
					'impressions' => (int) $r->impr28,
					'clicks'      => (int) $r->clicks28,
					'position'    => null === $r->pos28 ? 0.0 : (float) $r->pos28,
				);
			}
		}
	}
	return $metrics;
}

/**
 * Add the searches with demand: keywords with at least 20 impressions in 28 days, English, brand flagged. Searches an
 * earlier provider gave are kept.
 *
 * @param mixed $terms Terms so far, or null.
 * @return array|mixed
 */
function insightweb_hs_demand_terms( $terms ) {
	global $wpdb;
	if ( ! insightweb_hs_ready() || ! function_exists( 'insightweb_si_table' ) ) {
		return $terms;
	}
	$brand = defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ? (int) INSIGHTWEB_SI_ROLE_BRAND : 8;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the keyword table.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT norm, label, impr28, clicks28, pos28, roles FROM %i WHERE lang = 'en' AND impr28 >= 20 ORDER BY impr28 DESC LIMIT 5000", insightweb_si_table( 'keywords' ) ) );
	$out  = array();
	foreach ( $rows as $r ) {
		$out[] = array(
			'q'      => '' !== (string) $r->label ? (string) $r->label : (string) $r->norm,
			'impr'   => (int) $r->impr28,
			'clicks' => (int) $r->clicks28,
			'pos'    => null === $r->pos28 ? 0.0 : (float) $r->pos28,
			'brand'  => (bool) ( (int) $r->roles & $brand ),
			'rising' => false,
		);
	}
	return array_merge( is_array( $terms ) ? $terms : array(), $out );
}

add_filter(
	'sourceweb_search_providers',
	static function ( $providers ) {
		$providers = is_array( $providers ) ? $providers : array();
		if ( insightweb_hs_ready() ) {
			$providers[] = array(
				'id'    => 'insightweb',
				'label' => __( 'InsightWeb (Search Console)', 'insightweb' ),
			);
		}
		return $providers;
	}
);
add_filter( 'sourceweb_search_page_metrics', 'insightweb_hs_page_metrics', 10, 3 );
add_filter( 'sourceweb_search_keyword_metrics', 'insightweb_hs_keyword_metrics', 10, 3 );
add_filter( 'sourceweb_search_demand_terms', 'insightweb_hs_demand_terms' );
