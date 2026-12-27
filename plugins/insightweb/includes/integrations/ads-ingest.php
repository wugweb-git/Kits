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
 * In dry-run mode, reports which channels have active readers/credentials without making HTTP calls or writing rows.
 *
 * @param bool $dry When true, write nothing and trigger no external requests.
 * @return array<string, mixed> Channel => rows written (or dry-run plan).
 */
function insightweb_ads_daily_run( bool $dry = false ): array {
	$day      = gmdate( 'Y-m-d', time() - DAY_IN_SECONDS );
	$statuses = insightweb_ads_channel_capabilities();
	$results  = array();
	if ( $dry ) {
		foreach ( $statuses as $ch => $cap ) {
			$results[ $ch ] = array(
				'dry_run' => true,
				'day'     => $day,
				'reader'  => $cap['reader'],
				'note'    => $cap['note'],
			);
		}
		return $results;
	}
	foreach ( array_keys( $statuses ) as $ch ) {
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

/**
 * Honest capability matrix for the six Ads channels shown on the Ads tab.
 * Never claim a channel is implemented merely because it appears in a loop.
 *
 * @return array<string, array{reader: string, note: string}>
 */
function insightweb_ads_channel_capabilities(): array {
	return array(
		'meta'         => array( 'reader' => 'implemented', 'note' => 'Graph API /{ad_account_id}/insights (Authorization: Bearer)' ),
		'pinterest'    => array( 'reader' => 'implemented', 'note' => 'Pinterest API v5 /ad_accounts/{id}/analytics' ),
		'supermetrics' => array( 'reader' => 'implemented', 'note' => 'Requires INSIGHTWEB_SUPERMETRICS_KEY, INSIGHTWEB_SUPERMETRICS_DS_ID, INSIGHTWEB_SUPERMETRICS_ACCOUNTS' ),
		'google'       => array( 'reader' => 'pending', 'note' => 'Google Ads v22 daily spend reader pending OAuth 2.0 Bearer token flow' ),
		'microsoft'    => array( 'reader' => 'pending', 'note' => 'Microsoft Advertising Reporting API reader pending OAuth 2.0 flow' ),
		'openai'       => array( 'reader' => 'pending', 'note' => 'OpenAI Ads reporting reader pending official Ads Reporting API access' ),
	);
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
		$ver  = defined( 'INSIGHTWEB_META_GRAPH' ) ? INSIGHTWEB_META_GRAPH : 'v27.0';
		$hdrs = array(
			'Authorization' => 'Bearer ' . $tok,
			'Accept'        => 'application/json',
		);
		$acc_res = wp_remote_get(
			'https://graph.facebook.com/' . $ver . '/me/adaccounts?fields=id,account_id',
			array( 'timeout' => 20, 'headers' => $hdrs )
		);
		if ( is_wp_error( $acc_res ) || 200 !== (int) wp_remote_retrieve_response_code( $acc_res ) ) {
			return null;
		}
		$acc_body = json_decode( (string) wp_remote_retrieve_body( $acc_res ), true );
		$accounts = (array) ( $acc_body['data'] ?? array() );
		if ( ! $accounts ) {
			return null;
		}
		$sum = array( 'spend' => 0.0, 'impressions' => 0.0, 'clicks' => 0.0 );
		$any = false;
		foreach ( $accounts as $acc ) {
			$act_id = (string) ( $acc['id'] ?? '' );
			if ( '' === $act_id && ! empty( $acc['account_id'] ) ) {
				$act_id = 'act_' . preg_replace( '/\D+/', '', (string) $acc['account_id'] );
			}
			if ( '' === $act_id || 1 !== preg_match( '/^act_\d+$/', $act_id ) ) {
				continue;
			}
			$ins_url = add_query_arg(
				array(
					'fields'     => 'spend,impressions,clicks',
					'level'      => 'account',
					'time_range' => wp_json_encode( array( 'since' => $day, 'until' => $day ) ),
				),
				'https://graph.facebook.com/' . $ver . '/' . rawurlencode( $act_id ) . '/insights'
			);
			$ins_res = wp_remote_get( $ins_url, array( 'timeout' => 20, 'headers' => $hdrs ) );
			if ( is_wp_error( $ins_res ) || 200 !== (int) wp_remote_retrieve_response_code( $ins_res ) ) {
				continue;
			}
			$ins_body = json_decode( (string) wp_remote_retrieve_body( $ins_res ), true );
			foreach ( (array) ( $ins_body['data'] ?? array() ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$sum['spend']       += (float) ( $row['spend'] ?? 0 );
				$sum['impressions'] += (float) ( $row['impressions'] ?? 0 );
				$sum['clicks']      += (float) ( $row['clicks'] ?? 0 );
				$any                 = true;
			}
		}
		return $any ? $sum : null;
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
		$tok      = insightweb_key( 'INSIGHTWEB_SUPERMETRICS_KEY' );
		$ds_id    = trim( (string) insightweb_key( 'INSIGHTWEB_SUPERMETRICS_DS_ID' ) );
		$accounts = trim( (string) insightweb_key( 'INSIGHTWEB_SUPERMETRICS_ACCOUNTS' ) );
		if ( '' === $tok || '' === $ds_id || '' === $accounts ) {
			return null;
		}
		$res = wp_remote_get(
			add_query_arg(
				array(
					'ds_id'           => $ds_id,
					'ds_accounts'     => $accounts,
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
