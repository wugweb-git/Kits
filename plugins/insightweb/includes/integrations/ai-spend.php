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
