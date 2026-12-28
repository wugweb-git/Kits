<?php
/**
 * SE Ranking weekly scheduled reader: pulls account subscription quota and domain overview metrics into
 * wp_insightweb_obs (src = 'seranking', period = 'week') when INSIGHTWEB_SERANKING_KEY is saved.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SERANKING_CRON = 'insightweb_seranking';
const INSIGHTWEB_SERANKING_API  = 'https://api.seranking.com/v1';

/**
 * Call one SE Ranking GET endpoint with Token authentication.
 *
 * @param string $path  Endpoint path starting with /.
 * @param array  $query Optional query parameters.
 * @return array|WP_Error
 */
function insightweb_seranking_get( string $path, array $query = array() ) {
	$key = function_exists( 'insightweb_key' ) ? insightweb_key( 'INSIGHTWEB_SERANKING_KEY' ) : '';
	if ( '' === $key ) {
		return new WP_Error( 'insightweb_seranking_key', __( 'No SE Ranking API key is saved.', 'insightweb' ) );
	}
	$url = add_query_arg( $query, INSIGHTWEB_SERANKING_API . $path );
	$res = wp_remote_get(
		$url,
		array(
			'timeout' => 25,
			'headers' => array(
				'Authorization' => 'Token ' . $key,
				'Accept'        => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		$msg = function_exists( 'insightweb_key_scrub' ) ? insightweb_key_scrub( $res->get_error_message(), $key ) : $res->get_error_message();
		return new WP_Error( 'insightweb_seranking_http', $msg );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $body ) ) {
		/* translators: %d: HTTP status code. */
		return new WP_Error( 'insightweb_seranking_api', sprintf( __( 'SE Ranking answered %d.', 'insightweb' ), $code ) );
	}
	return $body;
}

/**
 * Weekly cron: pull SE Ranking subscription quota & domain overview (/v1/domain/overview/db) into wp_insightweb_obs.
 *
 * @param bool $dry When true, write nothing and trigger no external requests.
 * @return array<string, mixed>
 */
function insightweb_seranking_run( bool $dry = false ): array {
	$key = function_exists( 'insightweb_key' ) ? insightweb_key( 'INSIGHTWEB_SERANKING_KEY' ) : '';
	if ( $dry ) {
		return array(
			'dry_run'    => true,
			'rows'       => 0,
			'configured' => '' !== $key,
			'endpoints'  => array( '/account/subscription', '/domain/overview/db' ),
		);
	}
	if ( '' === $key || ! function_exists( 'insightweb_si_obs_put' ) ) {
		return array( 'rows' => 0, 'skipped' => 'missing_key' );
	}
	$day  = gmdate( 'Y-m-d' );
	$rows = 0;
	$sub  = insightweb_seranking_get( '/account/subscription' );
	if ( is_wp_error( $sub ) ) {
		return array( 'rows' => 0, 'error' => $sub->get_error_message() );
	}
	$info = (array) ( $sub['subscription_info'] ?? array() );
	if ( isset( $info['units_left'] ) && insightweb_si_obs_put( 0, '', 'seranking', 'units_left', 'week', $day, array( 'value' => (float) $info['units_left'] ) ) ) {
		++$rows;
	}
	$host = (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST );
	$host = preg_replace( '/^www\./i', '', $host );
	if ( '' !== $host ) {
		$ov = insightweb_seranking_get(
			'/domain/overview/db',
			array(
				'source'          => 'us',
				'domain'          => $host,
				'with_subdomains' => 1,
			)
		);
		if ( ! is_wp_error( $ov ) && is_array( $ov ) ) {
			$entry = ( isset( $ov[0] ) && is_array( $ov[0] ) ) ? $ov[0] : $ov;
			$org   = (array) ( $entry['organic'] ?? $entry );
			foreach ( array( 'keywords_count', 'traffic_sum', 'price_sum' ) as $m ) {
				if ( isset( $org[ $m ] ) && is_numeric( $org[ $m ] ) ) {
					if ( insightweb_si_obs_put( 0, '', 'seranking', $m, 'week', $day, array( 'value' => (float) $org[ $m ] ) ) ) {
						++$rows;
					}
				}
			}
		}
	}
	return array( 'rows' => $rows, 'day' => $day );
}
add_action( INSIGHTWEB_SERANKING_CRON, 'insightweb_seranking_run' );

add_action(
	'init',
	function () {
		$has_key = '' !== ( function_exists( 'insightweb_key' ) ? insightweb_key( 'INSIGHTWEB_SERANKING_KEY' ) : '' );
		if ( $has_key && ! wp_next_scheduled( INSIGHTWEB_SERANKING_CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'weekly', INSIGHTWEB_SERANKING_CRON );
		} elseif ( ! $has_key && wp_next_scheduled( INSIGHTWEB_SERANKING_CRON ) && function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( INSIGHTWEB_SERANKING_CRON );
		}
	}
);
