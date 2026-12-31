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
		'google'       => array( 'reader' => 'implemented', 'note' => 'Google Ads v22 googleAds:searchStream (requires developer token, customer ID, INSIGHTWEB_GOOGLE_ADS_OAUTH_TOKEN)' ),
		'microsoft'    => array( 'reader' => 'implemented', 'note' => 'Microsoft Ads Reporting v13 AccountPerformanceReport (requires INSIGHTWEB_MS_ADS_KEY, INSIGHTWEB_MS_ADS_CUSTOMER_ID, INSIGHTWEB_MS_ADS_OAUTH_TOKEN)' ),
		'openai'       => array( 'reader' => 'implemented', 'note' => 'OpenAI Ads v1 insights (requires read-scoped Bearer token; write-only conversion key returns 401)' ),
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
	$like = $wpdb->esc_like( 'ads_' ) . '%';
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT src, metric, SUM(value) AS total FROM %i WHERE src LIKE %s AND period = 'day' AND d >= %s GROUP BY src, metric", $tbl, $like, $since ), ARRAY_A );
	$out  = array();
	foreach ( $rows as $r ) {
		$ch                   = preg_replace( '/^ads_/', '', (string) $r['src'] );
		$out[ $ch ][ (string) $r['metric'] ] = (float) $r['total'];
	}
	return $out;
}

/**
 * Fetch paginated Meta Graph API list rows safely with Authorization headers only.
 * Guards against non-Meta hosts (preventing token leakage), repeated cursors, empty pages, and unbounded loops.
 *
 * @param string               $first_url Initial Graph API URL (without access_token).
 * @param array<string,string> $headers   Request headers including Authorization: Bearer.
 * @param int                  $max_pages Maximum pages to follow.
 * @return array<int, array<string, mixed>>
 */
function insightweb_meta_fetch_pages( string $first_url, array $headers, int $max_pages = 10 ): array {
	$url     = $first_url;
	$seen    = array();
	$results = array();
	for ( $page = 0; $page < $max_pages && '' !== $url; ++$page ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'graph.facebook.com' !== $host || isset( $seen[ $url ] ) ) {
			break;
		}
		$seen[ $url ] = true;
		$res          = wp_remote_get( $url, array( 'timeout' => 20, 'headers' => $headers ) );
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			break;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $body ) ) {
			break;
		}
		$rows = (array) ( $body['data'] ?? array() );
		if ( ! $rows ) {
			break;
		}
		foreach ( $rows as $r ) {
			if ( is_array( $r ) ) {
				$results[] = $r;
			}
		}
		$next = (string) ( $body['paging']['next'] ?? '' );
		if ( '' !== $next ) {
			$next_host = strtolower( (string) wp_parse_url( $next, PHP_URL_HOST ) );
			if ( 'graph.facebook.com' !== $next_host ) {
				break;
			}
			// Never forward any access_token query parameter embedded by Graph paging links.
			$parts = wp_parse_url( $next );
			$query = array();
			if ( ! empty( $parts['query'] ) ) {
				parse_str( (string) $parts['query'], $query );
				unset( $query['access_token'] );
			}
			$base = 'https://graph.facebook.com' . (string) ( $parts['path'] ?? '' );
			$next = $query ? $base . '?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ) : $base;
		}
		$url = $next;
	}
	return $results;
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
		$ver      = defined( 'INSIGHTWEB_META_GRAPH' ) ? INSIGHTWEB_META_GRAPH : 'v27.0';
		$hdrs     = array(
			'Authorization' => 'Bearer ' . $tok,
			'Accept'        => 'application/json',
		);
		$accounts = insightweb_meta_fetch_pages(
			'https://graph.facebook.com/' . $ver . '/me/adaccounts?fields=id,account_id',
			$hdrs,
			10
		);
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
			$rows = insightweb_meta_fetch_pages( $ins_url, $hdrs, 10 );
			foreach ( $rows as $row ) {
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
	if ( 'google' === $channel ) {
		$dev    = trim( (string) insightweb_key( 'INSIGHTWEB_GOOGLE_ADS_KEY' ) );
		$cid    = preg_replace( '/\D+/', '', (string) insightweb_key( 'INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID' ) );
		$bearer = trim( (string) insightweb_key( 'INSIGHTWEB_GOOGLE_ADS_OAUTH_TOKEN' ) );
		if ( '' === $dev || '' === $cid || '' === $bearer || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return null;
		}
		$hdrs = array(
			'Authorization'   => 'Bearer ' . $bearer,
			'developer-token' => $dev,
			'Content-Type'    => 'application/json',
			'Accept'          => 'application/json',
		);
		$login_cid = preg_replace( '/\D+/', '', (string) insightweb_key( 'INSIGHTWEB_GOOGLE_ADS_LOGIN_CUSTOMER_ID' ) );
		if ( '' !== $login_cid ) {
			$hdrs['login-customer-id'] = $login_cid;
		}
		$query = "SELECT metrics.cost_micros, metrics.impressions, metrics.clicks, metrics.conversions, metrics.conversions_value FROM customer WHERE segments.date = '{$day}'";
		$res   = wp_remote_post(
			'https://googleads.googleapis.com/v22/customers/' . rawurlencode( $cid ) . '/googleAds:searchStream',
			array(
				'timeout' => 25,
				'headers' => $hdrs,
				'body'    => wp_json_encode( array( 'query' => $query ) ),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$chunks = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $chunks ) ) {
			return null;
		}
		$sum = array( 'spend' => 0.0, 'impressions' => 0.0, 'clicks' => 0.0, 'conversions' => 0.0, 'value' => 0.0 );
		$any = false;
		foreach ( $chunks as $chunk ) {
			foreach ( (array) ( $chunk['results'] ?? array() ) as $r ) {
				$m                  = (array) ( $r['metrics'] ?? array() );
				$sum['spend']      += ( (float) ( $m['costMicros'] ?? 0 ) ) / 1000000.0;
				$sum['impressions'] += (float) ( $m['impressions'] ?? 0 );
				$sum['clicks']     += (float) ( $m['clicks'] ?? 0 );
				$sum['conversions'] += (float) ( $m['conversions'] ?? 0 );
				$sum['value']      += (float) ( $m['conversionsValue'] ?? 0 );
				$any                = true;
			}
		}
		return $any ? $sum : null;
	}
	if ( 'microsoft' === $channel ) {
		$dev    = trim( (string) insightweb_key( 'INSIGHTWEB_MS_ADS_KEY' ) );
		$cid    = preg_replace( '/\D+/', '', (string) insightweb_key( 'INSIGHTWEB_MS_ADS_CUSTOMER_ID' ) );
		$bearer = trim( (string) insightweb_key( 'INSIGHTWEB_MS_ADS_OAUTH_TOKEN' ) );
		if ( '' === $dev || '' === $cid || '' === $bearer || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return null;
		}
		$parts = explode( '-', $day );
		$res   = wp_remote_post(
			'https://reporting.api.bingads.microsoft.com/Reporting/v13/GenerateReport/Submit',
			array(
				'timeout' => 25,
				'headers' => array(
					'Authorization'   => 'Bearer ' . $bearer,
					'DeveloperToken'  => $dev,
					'CustomerId'      => $cid,
					'Content-Type'    => 'application/json',
					'Accept'          => 'application/json',
				),
				'body'    => wp_json_encode(
					array(
						'ReportRequest' => array(
							'Type'        => 'AccountPerformanceReportRequest',
							'Format'      => 'Csv',
							'Aggregation' => 'Daily',
							'Columns'     => array( 'Spend', 'Impressions', 'Clicks', 'Conversions', 'Revenue' ),
							'Time'        => array(
								'CustomDateRangeStart' => array( 'Day' => (int) $parts[2], 'Month' => (int) $parts[1], 'Year' => (int) $parts[0] ),
								'CustomDateRangeEnd'   => array( 'Day' => (int) $parts[2], 'Month' => (int) $parts[1], 'Year' => (int) $parts[0] ),
							),
						),
					)
				),
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$rows = (array) ( $body['data'] ?? array() );
		if ( ! $rows || ! is_array( $rows[0] ?? null ) ) {
			return null;
		}
		$r = $rows[0];
		return array(
			'spend'       => (float) ( $r['Spend'] ?? $r['spend'] ?? 0 ),
			'impressions' => (float) ( $r['Impressions'] ?? $r['impressions'] ?? 0 ),
			'clicks'      => (float) ( $r['Clicks'] ?? $r['clicks'] ?? 0 ),
			'conversions' => (float) ( $r['Conversions'] ?? $r['conversions'] ?? 0 ),
			'value'       => (float) ( $r['Revenue'] ?? $r['value'] ?? 0 ),
		);
	}
	if ( 'openai' === $channel ) {
		$tok = trim( (string) ( insightweb_key( 'INSIGHTWEB_OPENAI_ADS_KEY' ) ?: insightweb_key( 'INSIGHTWEB_OPENAI_TOKEN' ) ?: insightweb_key( 'INSIGHTWEB_CUSTOM_OPENAI' ) ) );
		if ( '' === $tok || 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			return null;
		}
		$base = defined( 'INSIGHTWEB_OPENAI_BASE' ) ? INSIGHTWEB_OPENAI_BASE : 'https://api.ads.openai.com/v1/';
		$res  = wp_remote_get(
			add_query_arg(
				array(
					'level'      => 'account',
					'start_date' => $day,
					'end_date'   => $day,
				),
				$base . 'insights'
			),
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
		$rows = (array) ( $body['data'] ?? array() );
		if ( ! $rows ) {
			return null;
		}
		$sum = array( 'spend' => 0.0, 'impressions' => 0.0, 'clicks' => 0.0, 'conversions' => 0.0 );
		$any = false;
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$sum['spend']       += (float) ( $row['spend'] ?? 0 );
			$sum['impressions'] += (float) ( $row['impressions'] ?? 0 );
			$sum['clicks']      += (float) ( $row['clicks'] ?? 0 );
			$sum['conversions'] += (float) ( $row['conversions'] ?? 0 );
			$any                 = true;
		}
		return $any ? $sum : null;
	}
	return null;
}
add_filter( 'insightweb_ads_fetch_channel', 'insightweb_ads_default_fetcher', 10, 3 );
