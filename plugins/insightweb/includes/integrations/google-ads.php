<?php
/**
 * Google Ads adapter (Settings → Connections): stores the developer token (INSIGHTWEB_GOOGLE_ADS_KEY) and optional
 * Customer ID (INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID) and verifies token format / API reachability on Test.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_GOOGLE_ADS_HOST = 'https://googleads.googleapis.com/v22';

/**
 * Tests a Google Ads developer token.
 *
 * @param string $value Developer token.
 * @return true|WP_Error
 */
function insightweb_google_ads_test( string $value ) {
	$token = trim( $value );
	if ( '' === $token || strlen( $token ) < 12 || preg_match( '/\s/', $token ) ) {
		return new WP_Error( 'insightweb_key_test', __( 'Enter a valid Google Ads developer token.', 'insightweb' ) );
	}
	$res = wp_safe_remote_get(
		INSIGHTWEB_GOOGLE_ADS_HOST . '/customers:listAccessibleCustomers',
		array(
			'timeout' => 15,
			'headers' => array(
				'developer-token' => $token,
				'Accept'          => 'application/json',
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	if ( 200 === $code ) {
		return true;
	}
	if ( 401 === $code ) {
		return new WP_Error(
			'insightweb_key_test',
			__( 'Google Ads answered 401 (authentication failed). A developer token alone is not sufficient; an OAuth 2.0 Bearer token with the adwords scope is required.', 'insightweb' )
		);
	}
	return new WP_Error(
		'insightweb_key_test',
		sprintf(
			/* translators: %d: HTTP status code. */
			__( 'Google Ads answered %d. Check the developer token.', 'insightweb' ),
			$code
		)
	);
}

/**
 * Google Ads Keyword Planner: fetch keyword ideas & search volume (v22 generateKeywordIdeas).
 *
 * @param string[] $seeds  Seed keywords (up to 20).
 * @param string   $geo    Geo target constant ID (default 2840 = United States).
 * @param string   $lang   Language constant ID (default 1000 = English).
 * @param string   $bearer OAuth 2.0 Bearer token with adwords scope.
 * @return array<int, array<string, mixed>>|WP_Error
 */
function insightweb_google_ads_keyword_ideas( array $seeds, string $geo = '2840', string $lang = '1000', string $bearer = '' ) {
	$dev = function_exists( 'insightweb_key' ) ? insightweb_key( 'INSIGHTWEB_GOOGLE_ADS_KEY' ) : '';
	$cid = function_exists( 'insightweb_key' ) ? preg_replace( '/\D+/', '', insightweb_key( 'INSIGHTWEB_GOOGLE_ADS_CUSTOMER_ID' ) ) : '';
	if ( '' === $dev || '' === $cid || '' === $bearer ) {
		return new WP_Error( 'insightweb_google_ads_planner', __( 'Keyword Planner requires a Google Ads developer token, 10-digit customer ID, and OAuth Bearer token.', 'insightweb' ) );
	}
	$seeds = array_values( array_filter( array_slice( array_map( 'trim', $seeds ), 0, 20 ) ) );
	if ( ! $seeds ) {
		return array();
	}
	$url  = INSIGHTWEB_GOOGLE_ADS_HOST . '/customers/' . rawurlencode( $cid ) . ':generateKeywordIdeas';
	$body = array(
		'language'           => 'languageConstants/' . preg_replace( '/\D+/', '', $lang ),
		'geoTargetConstants' => array( 'geoTargetConstants/' . preg_replace( '/\D+/', '', $geo ) ),
		'keywordSeed'        => array( 'keywords' => $seeds ),
	);
	$res = wp_remote_post(
		$url,
		array(
			'timeout' => 30,
			'headers' => array(
				'Authorization'   => 'Bearer ' . $bearer,
				'developer-token' => $dev,
				'Content-Type'    => 'application/json',
				'Accept'          => 'application/json',
			),
			'body'    => wp_json_encode( $body ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$data = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $data ) ) {
		/* translators: %d: HTTP status code. */
		return new WP_Error( 'insightweb_google_ads_planner', sprintf( __( 'Google Ads Keyword Planner answered %d.', 'insightweb' ), $code ) );
	}
	$out = array();
	foreach ( (array) ( $data['results'] ?? array() ) as $row ) {
		$m     = (array) ( $row['keywordIdeaMetrics'] ?? array() );
		$out[] = array(
			'keyword'     => (string) ( $row['text'] ?? '' ),
			'volume'      => isset( $m['avgMonthlySearches'] ) ? (int) $m['avgMonthlySearches'] : null,
			'competition' => (string) ( $m['competition'] ?? '' ),
			'low_bid'     => isset( $m['lowTopOfPageBidMicros'] ) ? round( (float) $m['lowTopOfPageBidMicros'] / 1000000, 2 ) : null,
			'high_bid'    => isset( $m['highTopOfPageBidMicros'] ) ? round( (float) $m['highTopOfPageBidMicros'] / 1000000, 2 ) : null,
		);
	}
	return $out;
}
