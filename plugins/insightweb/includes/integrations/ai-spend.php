<?php
/**
 * Cross-provider metered AI spend visibility (Section 14.5.4).
 * Keeps metered LLM/API billing strictly separate from paid advertising spend.
 * Never fabricates costs, never mixes currencies, and distinguishes 0 from unavailable.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_AI_SPEND_OPT = 'insightweb_ai_spend';

/**
 * Inventory of supported metered AI providers and their official billing/usage API status.
 *
 * @return array<string,array<string,string|bool>>
 */
function insightweb_ai_spend_providers(): array {
	return array(
		'openai'     => array(
			'label'    => 'OpenAI',
			'endpoint' => 'https://api.openai.com/v1/organization/costs',
			'auth'     => 'Admin API key (INSIGHTWEB_OPENAI_ADMIN_KEY)',
			'billing'  => true,
			'note'     => 'Official organization costs endpoint; standard project/conversion keys cannot read billing.',
		),
		'openrouter' => array(
			'label'    => 'OpenRouter',
			'endpoint' => 'https://openrouter.ai/api/v1/credits',
			'auth'     => 'Bearer API key (INSIGHTWEB_AI_KEY)',
			'billing'  => true,
			'note'     => 'Returns account total_credits and total_usage in USD.',
		),
		'anthropic'  => array(
			'label'    => 'Anthropic',
			'endpoint' => '',
			'auth'     => 'Enterprise Admin API',
			'billing'  => false,
			'note'     => 'No standard self-serve billing API configured.',
		),
		'gemini'     => array(
			'label'    => 'Google Gemini',
			'endpoint' => '',
			'auth'     => 'Cloud Billing export',
			'billing'  => false,
			'note'     => 'Requires BigQuery Cloud Billing export; not available via API key.',
		),
	);
}

/**
 * Normalize one metered spend record with strict provenance and cost_type. Pure.
 *
 * @param array<string,mixed> $raw Raw provider row.
 * @return array<string,mixed>|null Null when provider is missing.
 */
function insightweb_ai_spend_normalize_row( array $raw ): ?array {
	$provider = sanitize_key( (string) ( $raw['provider'] ?? '' ) );
	if ( '' === $provider ) {
		return null;
	}
	$allowed_types = array( 'actual', 'usage', 'estimated', 'unavailable' );
	$cost_type     = sanitize_key( (string) ( $raw['cost_type'] ?? 'unavailable' ) );
	if ( ! in_array( $cost_type, $allowed_types, true ) ) {
		$cost_type = 'unavailable';
	}
	$has_cost = isset( $raw['cost'] ) && is_numeric( $raw['cost'] ) && 'unavailable' !== $cost_type;
	$currency = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $raw['currency'] ?? '' ) ), 0, 3 ) );
	if ( $has_cost && '' === $currency ) {
		$currency = 'USD';
	}
	return array(
		'provider'        => $provider,
		'metric'          => (string) ( $raw['metric'] ?? 'api_spend' ),
		'unit'            => (string) ( $raw['unit'] ?? 'currency' ),
		'quantity'        => isset( $raw['quantity'] ) && is_numeric( $raw['quantity'] ) ? (float) $raw['quantity'] : null,
		'model'           => (string) ( $raw['model'] ?? '' ),
		'period_start'    => (string) ( $raw['period_start'] ?? '' ),
		'period_end'      => (string) ( $raw['period_end'] ?? '' ),
		'currency'        => $has_cost ? $currency : '',
		'cost'            => $has_cost ? round( (float) $raw['cost'], 6 ) : null,
		'cost_type'       => $cost_type,
		'source_endpoint' => (string) ( $raw['source_endpoint'] ?? '' ),
		'fetched_at'      => (int) ( $raw['fetched_at'] ?? time() ),
		'completeness'    => in_array( (string) ( $raw['completeness'] ?? 'partial' ), array( 'complete', 'partial', 'unavailable' ), true )
			? (string) ( $raw['completeness'] ?? 'partial' )
			: 'partial',
	);
}

/**
 * Summarize metered AI spend rows without ever combining different currencies. Pure.
 * Zero spend is kept strictly separate from unavailable providers.
 *
 * @param array<int,array<string,mixed>> $rows Normalized spend rows.
 * @return array{totals_by_currency:array<string,float>,providers:array<string,array<string,mixed>>,has_estimated:bool,unavailable_providers:string[]}
 */
function insightweb_ai_spend_summary( array $rows ): array {
	$totals      = array();
	$by_provider = array();
	$estimated   = false;
	$unavailable = array();

	foreach ( $rows as $r ) {
		$norm = insightweb_ai_spend_normalize_row( (array) $r );
		if ( ! $norm ) {
			continue;
		}
		$p = (string) $norm['provider'];
		if ( 'unavailable' === $norm['cost_type'] || null === $norm['cost'] ) {
			$unavailable[ $p ] = $p;
			$by_provider[ $p ] = $norm;
			continue;
		}
		if ( 'estimated' === $norm['cost_type'] ) {
			$estimated = true;
		}
		$cur            = (string) $norm['currency'];
		$totals[ $cur ] = round( ( $totals[ $cur ] ?? 0.0 ) + (float) $norm['cost'], 6 );
		if ( ! isset( $by_provider[ $p ] ) || 'unavailable' === ( $by_provider[ $p ]['cost_type'] ?? '' ) ) {
			$by_provider[ $p ] = $norm;
		}
	}

	return array(
		'totals_by_currency'    => $totals,
		'providers'             => $by_provider,
		'has_estimated'         => $estimated,
		'unavailable_providers' => array_values( $unavailable ),
	);
}

/**
 * Persist normalized metered AI spend rows (non-autoloaded).
 *
 * @param array<int,array<string,mixed>> $rows Normalized rows.
 */
function insightweb_ai_spend_store( array $rows ): bool {
	$clean = array();
	foreach ( $rows as $r ) {
		$n = insightweb_ai_spend_normalize_row( (array) $r );
		if ( $n ) {
			$clean[] = $n;
		}
	}
	return function_exists( 'update_option' )
		? (bool) update_option( INSIGHTWEB_AI_SPEND_OPT, array( 'rows' => $clean, 'updated_at' => time() ), false )
		: false;
}

/**
 * Read stored metered AI spend snapshot.
 *
 * @return array{rows:array<int,array<string,mixed>>,updated_at:int}
 */
function insightweb_ai_spend_get(): array {
	$raw = function_exists( 'get_option' ) ? get_option( INSIGHTWEB_AI_SPEND_OPT, array() ) : array();
	if ( ! is_array( $raw ) ) {
		return array( 'rows' => array(), 'updated_at' => 0 );
	}
	return array(
		'rows'       => isset( $raw['rows'] ) && is_array( $raw['rows'] ) ? $raw['rows'] : array(),
		'updated_at' => (int) ( $raw['updated_at'] ?? 0 ),
	);
}

/**
 * Parse OpenRouter /api/v1/credits JSON payload into a normalized row. Pure.
 *
 * @param array<string,mixed> $body Decoded JSON response.
 * @param int                 $now  Unix timestamp.
 * @return array<string,mixed>|null
 */
function insightweb_ai_spend_parse_openrouter( array $body, int $now = 0 ): ?array {
	if ( ! isset( $body['data'] ) || ! is_array( $body['data'] ) || ! isset( $body['data']['total_usage'] ) || ! is_numeric( $body['data']['total_usage'] ) ) {
		return null;
	}
	$usage = (float) $body['data']['total_usage'];
	return insightweb_ai_spend_normalize_row(
		array(
			'provider'        => 'openrouter',
			'metric'          => 'total_usage',
			'unit'            => 'USD',
			'quantity'        => isset( $body['data']['total_credits'] ) && is_numeric( $body['data']['total_credits'] ) ? (float) $body['data']['total_credits'] : null,
			'model'           => 'account_total',
			'period_start'    => '',
			'period_end'      => gmdate( 'Y-m-d', $now > 0 ? $now : time() ),
			'currency'        => 'USD',
			'cost'            => $usage,
			'cost_type'       => 'actual',
			'source_endpoint' => 'https://openrouter.ai/api/v1/credits',
			'fetched_at'      => $now > 0 ? $now : time(),
			'completeness'    => 'complete',
		)
	);
}

/**
 * Fetch live metered AI spend from configured official billing endpoints and store the snapshot.
 * Never fabricates costs for unconfigured or unsupported providers.
 *
 * @return array<int,array<string,mixed>> Stored normalized rows.
 */
function insightweb_ai_spend_fetch_all(): array {
	$now  = time();
	$rows = array();

	// 1. OpenRouter (/api/v1/credits) — uses existing INSIGHTWEB_AI_KEY.
	$or_key = function_exists( 'insightweb_key' ) ? (string) insightweb_key( 'INSIGHTWEB_AI_KEY' ) : ( defined( 'INSIGHTWEB_AI_KEY' ) ? (string) INSIGHTWEB_AI_KEY : '' );
	if ( '' !== trim( $or_key ) && function_exists( 'wp_remote_get' ) ) {
		$res = wp_remote_get(
			'https://openrouter.ai/api/v1/credits',
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . trim( $or_key ) ),
				'timeout' => 15,
			)
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$decoded = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$parsed  = is_array( $decoded ) ? insightweb_ai_spend_parse_openrouter( $decoded, $now ) : null;
			if ( $parsed ) {
				$rows[] = $parsed;
			}
		}
	}

	// 2. OpenAI (/v1/organization/costs) — requires Admin API key (INSIGHTWEB_OPENAI_ADMIN_KEY).
	$oa_key = function_exists( 'insightweb_key' ) ? (string) insightweb_key( 'INSIGHTWEB_OPENAI_ADMIN_KEY' ) : ( defined( 'INSIGHTWEB_OPENAI_ADMIN_KEY' ) ? (string) INSIGHTWEB_OPENAI_ADMIN_KEY : '' );
	if ( '' !== trim( $oa_key ) && function_exists( 'wp_remote_get' ) ) {
		$start = $now - 30 * DAY_IN_SECONDS;
		$url   = 'https://api.openai.com/v1/organization/costs?start_time=' . $start . '&limit=30';
		$res   = wp_remote_get(
			$url,
			array(
				'headers' => array( 'Authorization' => 'Bearer ' . trim( $oa_key ) ),
				'timeout' => 15,
			)
		);
		if ( ! is_wp_error( $res ) && 200 === (int) wp_remote_retrieve_response_code( $res ) ) {
			$decoded = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			$sum     = 0.0;
			$cur     = 'USD';
			$found   = false;
			foreach ( (array) ( $decoded['data'] ?? array() ) as $bucket ) {
				foreach ( (array) ( $bucket['results'] ?? array() ) as $item ) {
					if ( isset( $item['amount']['value'] ) && is_numeric( $item['amount']['value'] ) ) {
						$sum  += (float) $item['amount']['value'];
						$cur   = strtoupper( (string) ( $item['amount']['currency'] ?? 'USD' ) );
						$found = true;
					}
				}
			}
			if ( $found ) {
				$rows[] = insightweb_ai_spend_normalize_row(
					array(
						'provider'        => 'openai',
						'metric'          => 'organization_costs',
						'unit'            => $cur,
						'model'           => 'account_total',
						'period_start'    => gmdate( 'Y-m-d', $start ),
						'period_end'      => gmdate( 'Y-m-d', $now ),
						'currency'        => $cur,
						'cost'            => $sum,
						'cost_type'       => 'actual',
						'source_endpoint' => 'https://api.openai.com/v1/organization/costs',
						'fetched_at'      => $now,
						'completeness'    => 'complete',
					)
				);
			}
		}
	}

	// Mark remaining unsupported/unconfigured providers explicitly as unavailable.
	$have = array_fill_keys( array_column( $rows, 'provider' ), true );
	foreach ( insightweb_ai_spend_providers() as $pid => $meta ) {
		if ( ! isset( $have[ $pid ] ) ) {
			$rows[] = insightweb_ai_spend_normalize_row(
				array(
					'provider'     => $pid,
					'cost_type'    => 'unavailable',
					'completeness' => 'unavailable',
					'fetched_at'   => $now,
				)
			);
		}
	}

	insightweb_ai_spend_store( array_values( array_filter( $rows ) ) );
	return array_values( array_filter( $rows ) );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'insightweb_ai_spend_daily', 'insightweb_ai_spend_fetch_all' );
	add_action(
		'init',
		function () {
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'insightweb_ai_spend_daily' ) ) {
				wp_schedule_event( time() + 600, 'daily', 'insightweb_ai_spend_daily' );
			}
		}
	);
}
