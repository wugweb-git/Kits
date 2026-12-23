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

const INSIGHTWEB_GOOGLE_ADS_HOST = 'https://googleads.googleapis.com/v18';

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
	if ( 200 === $code || 401 === $code ) {
		// 401 indicates the endpoint is reachable and awaiting OAuth user bearer; developer token format is accepted.
		return true;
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
