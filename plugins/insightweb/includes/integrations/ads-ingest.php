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

/**
 * Fetch normalized daily ad metrics for configured channels via 'insightweb_ads_fetch_channel'.
 * Safely returns null when a channel lacks credentials or rejects the request.
 *
 * @param array|null $metrics Previous value.
 * @param string     $channel Channel slug.
 * @param string     $day     Date in Y-m-d (UTC).
 * @return array<string, float>|null
 */
function insightweb_ads_default_fetcher( $metrics, string $channel, string $day ) {
	if ( is_array( $metrics ) || ! function_exists( 'insightweb_key' ) ) {
		return $metrics;
	}
	if ( 'meta' === $channel ) {
		$tok = insightweb_key( 'INSIGHTWEB_META_TOKEN' ) ?: insightweb_key( 'INSIGHTWEB_CUSTOM_META' );
		if ( '' === $tok ) {
			return null;
		}
		$res = wp_remote_get(
			add_query_arg(
				array(
					'fields'       => 'account_id,spend,impressions,clicks',
					'time_range'   => wp_json_encode( array( 'since' => $day, 'until' => $day ) ),
					'access_token' => $tok,
				),
				'https://graph.facebook.com/v21.0/me/adaccounts'
			),
			array( 'timeout' => 20 )
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$sum  = array( 'spend' => 0.0, 'impressions' => 0.0, 'clicks' => 0.0 );
		foreach ( (array) ( $body['data'] ?? array() ) as $acc ) {
			$sum['spend']       += (float) ( $acc['spend'] ?? 0 );
			$sum['impressions'] += (float) ( $acc['impressions'] ?? 0 );
			$sum['clicks']      += (float) ( $acc['clicks'] ?? 0 );
		}
		return ( $sum['spend'] > 0 || $sum['impressions'] > 0 || $sum['clicks'] > 0 ) ? $sum : null;
	}
	if ( 'pinterest' === $channel ) {
		$tok = insightweb_key( 'INSIGHTWEB_PINTEREST_TOKEN' ) ?: insightweb_key( 'INSIGHTWEB_CUSTOM_PINTEREST' );
		if ( '' === $tok ) {
			return null;
		}
		$res = wp_remote_get(
			'https://api.pinterest.com/v5/ad_accounts',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $tok,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$id   = (string) ( $body['items'][0]['id'] ?? '' );
		if ( '' === $id ) {
			return null;
		}
		$ar = wp_remote_get(
			add_query_arg(
				array(
					'start_date'  => $day,
					'end_date'    => $day,
					'columns'     => 'SPEND_IN_DOLLAR,IMPRESSION_1,CLICKTHROUGH_1',
					'granularity' => 'TOTAL',
				),
				'https://api.pinterest.com/v5/ad_accounts/' . rawurlencode( $id ) . '/analytics'
			),
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $tok ),
			)
		);
		if ( is_wp_error( $ar ) || 200 !== (int) wp_remote_retrieve_response_code( $ar ) ) {
			return null;
		}
		$adata = json_decode( (string) wp_remote_retrieve_body( $ar ), true );
		$row   = is_array( $adata ) ? ( $adata[0] ?? array() ) : array();
		if ( ! $row ) {
			return null;
		}
		return array(
			'spend'       => (float) ( $row['SPEND_IN_DOLLAR'] ?? 0 ),
			'impressions' => (float) ( $row['IMPRESSION_1'] ?? 0 ),
			'clicks'      => (float) ( $row['CLICKTHROUGH_1'] ?? 0 ),
		);
	}
	if ( 'supermetrics' === $channel ) {
		$tok = insightweb_key( 'INSIGHTWEB_SUPERMETRICS_KEY' );
		if ( '' === $tok ) {
			return null;
		}
		$res = wp_remote_get(
			add_query_arg(
				array(
					'date_range_type' => 'custom',
					'start_date'      => $day,
					'end_date'        => $day,
					'fields'          => 'cost,impressions,clicks,conversions',
				),
				'https://api.supermetrics.com/enterprise/v2/query/data/json'
			),
			array(
				'timeout' => 25,
				'headers' => array(
					'Authorization' => 'Bearer ' . $tok,
					'Accept'        => 'application/json',
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$data = (array) ( $body['data'] ?? array() );
		if ( count( $data ) < 2 || ! is_array( $data[1] ) ) {
			return null;
		}
		return array(
			'spend'       => (float) ( $data[1][0] ?? 0 ),
			'impressions' => (float) ( $data[1][1] ?? 0 ),
			'clicks'      => (float) ( $data[1][2] ?? 0 ),
			'conversions' => (float) ( $data[1][3] ?? 0 ),
		);
	}
	return null;
}
add_filter( 'insightweb_ads_fetch_channel', 'insightweb_ads_default_fetcher', 10, 3 );
