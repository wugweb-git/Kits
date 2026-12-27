<?php
/**
 * Unified daily Ads campaign ingestion cron: normalizes spend, impressions, clicks, conversions, and revenue from
 * configured ad channels (Meta, Pinterest, OpenAI Ads, Google Ads, Microsoft Ads, Supermetrics) into
 * wp_insightweb_obs (src = 'ads_<channel>', period = 'day') without affecting organic SEO scores.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_ADS_CRON = 'insightweb_ads_daily';

/**
 * Record one normalized daily ad channel snapshot into wp_insightweb_obs.
 *
 * @param string               $channel Channel slug (google, microsoft, meta, pinterest, openai, supermetrics).
 * @param string               $day     Date in Y-m-d (UTC).
 * @param array<string, float> $metrics Keys: spend, impressions, clicks, conversions, value.
 * @return int Rows written.
 */
function insightweb_ads_store_day( string $channel, string $day, array $metrics ): int {
	if ( ! function_exists( 'insightweb_si_obs_put' ) ) {
		return 0;
	}
	$src   = 'ads_' . sanitize_key( $channel );
	$saved = 0;
	foreach ( array( 'spend', 'impressions', 'clicks', 'conversions', 'value' ) as $m ) {
		if ( isset( $metrics[ $m ] ) && is_numeric( $metrics[ $m ] ) ) {
			if ( insightweb_si_obs_put( 0, '', $src, $m, 'day', $day, array( 'value' => (float) $metrics[ $m ] ) ) ) {
				++$saved;
			}
		}
	}
	return $saved;
}

/**
 * Daily cron: run every registered ads channel reader filter ('insightweb_ads_fetch_channel').
 *
 * @return array<string, int> Channel => rows written.
 */
function insightweb_ads_daily_run(): array {
	$day     = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
	$results = array();
	foreach ( array( 'google', 'microsoft', 'meta', 'pinterest', 'openai', 'supermetrics' ) as $ch ) {
		/**
		 * Filter: fetch normalized daily ad metrics for one channel.
		 * Expected return: array{spend?: float, impressions?: float, clicks?: float, conversions?: float, value?: float}|null.
		 */
		$metrics = apply_filters( 'insightweb_ads_fetch_channel', null, $ch, $day );
		if ( is_array( $metrics ) && $metrics ) {
			$results[ $ch ] = insightweb_ads_store_day( $ch, $day, $metrics );
		}
	}
	return $results;
}
add_action( INSIGHTWEB_ADS_CRON, 'insightweb_ads_daily_run' );

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( INSIGHTWEB_ADS_CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', INSIGHTWEB_ADS_CRON );
		}
	}
);

/**
 * Read 28-day normalized ad totals per channel from wp_insightweb_obs.
 *
 * @param int $days Window size in days.
 * @return array<string, array<string, float>>
 */
function insightweb_ads_summary( int $days = 28 ): array {
	global $wpdb;
	if ( ! function_exists( 'insightweb_si_table' ) ) {
		return array();
	}
	$since = gmdate( 'Y-m-d', time() - ( max( 1, $days ) * DAY_IN_SECONDS ) );
	$tbl   = insightweb_si_table( 'obs' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT src, metric, SUM(value) AS total FROM %i WHERE src LIKE 'ads\_%%' AND period = 'day' AND d >= %s GROUP BY src, metric", $tbl, $since ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $r ) {
		$ch                   = preg_replace( '/^ads_/', '', (string) $r['src'] );
		$out[ $ch ][ (string) $r['metric'] ] = (float) $r['total'];
	}
	return $out;
}
