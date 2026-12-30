<?php
/**
 * AI text for InsightWeb (off until set up). One adapter, insightweb_ai_generate_text(): WordPress's own AI client when
 * this site has a connection for text (Settings → Connectors), otherwise the connection an administrator typed under
 * InsightWeb → Settings → Connections: an OpenAI-compatible address, a model name and a key. No provider, address, model or
 * key is in the code, nothing is requested on a page view or by a schedule, and with neither connection the feature is
 * not shown at all.
 *
 * It is only ever called by a button an administrator presses (Overview → Recommendations → Explain with AI). The
 * notice beside that button says what is sent (insightweb_ai_sent_notice()).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The longest prompt sent, in characters. */
const INSIGHTWEB_AI_MAX_PROMPT = 6000;

/** The core AI client can generate text here: the function exists and says so without making a request. */
function insightweb_ai_core_ready(): bool {
	if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
		return false;
	}
	try {
		$b = wp_ai_client_prompt( 'ok' );
		return is_object( $b ) && method_exists( $b, 'is_supported_for_text_generation' ) && true === $b->is_supported_for_text_generation();
	} catch ( \Throwable $e ) {
		return false; // switched off (wp_ai_client_prevent_prompt) or not set up
	}
}

/**
 * The connection an administrator saved under Keys, or null. All three are needed; the address must be https.
 *
 * @return array{url:string,model:string,key:string}|null
 */
function insightweb_ai_connection(): ?array {
	$url   = rtrim( trim( insightweb_key( 'INSIGHTWEB_AI_URL' ) ), '/' );
	$model = trim( insightweb_key( 'INSIGHTWEB_AI_MODEL' ) );
	$key   = trim( insightweb_key( 'INSIGHTWEB_AI_KEY' ) );
	if ( '' === $url || '' === $model || '' === $key || 0 !== strpos( $url, 'https://' ) || ! wp_http_validate_url( $url ) ) {
		return null;
	}
	return array(
		'url'   => $url,
		'model' => $model,
		'key'   => $key,
	);
}

/** Which source answers here: 'core', 'connection' or '' (none: the feature stays hidden). */
function insightweb_ai_text_source(): string {
	if ( insightweb_ai_core_ready() ) {
		return 'core';
	}
	return null !== insightweb_ai_connection() ? 'connection' : '';
}

/** The sentence under an AI button: what is sent, and where. Plain text. */
function insightweb_ai_sent_notice(): string {
	$via   = insightweb_ai_text_source();
	$where = 'core' === $via
		? __( 'the AI connection set up in WordPress (Settings → Connectors)', 'insightweb' )
		: ( ( insightweb_ai_connection()['url'] ?? '' ) ?: __( 'the AI address saved under Settings → Connections', 'insightweb' ) );
	/* translators: %s: where the text goes. */
	return sprintf( __( 'Pressing this sends the text of this recommendation (the page address or search term and its Search Console figures) to %s. Nothing else leaves your site, and nothing is sent until you press it.', 'insightweb' ), $where );
}

/**
 * Generate text.
 *
 * @param string $prompt The prompt (cut at INSIGHTWEB_AI_MAX_PROMPT characters).
 * @return string|WP_Error|null The text; an error when the call failed; null when no AI is set up, so the caller skips the feature.
 */
function insightweb_ai_generate_text( string $prompt ) {
	$via = insightweb_ai_text_source();
	if ( '' === $via ) {
		return null;
	}
	$prompt = mb_substr( $prompt, 0, INSIGHTWEB_AI_MAX_PROMPT );
	if ( 'core' === $via ) {
		try {
			$r = wp_ai_client_prompt( $prompt )->generate_text();
		} catch ( \Throwable $e ) {
			return new WP_Error( 'insightweb_ai_failed', __( 'The AI connection did not answer.', 'insightweb' ) );
		}
		return is_wp_error( $r ) || is_string( $r ) ? $r : new WP_Error( 'insightweb_ai_failed', __( 'The AI connection did not answer.', 'insightweb' ) );
	}
	$c   = insightweb_ai_connection();
	$t0  = microtime( true );
	$res = wp_remote_post(
		$c['url'] . '/chat/completions',
		array(
			'timeout'            => 45,
			'reject_unsafe_urls' => true,
			'headers'            => array(
				'Authorization' => 'Bearer ' . $c['key'],
				'Content-Type'  => 'application/json',
			),
			'body'               => wp_json_encode(
				array(
					'model'    => $c['model'],
					'messages' => array(
						array(
							'role'    => 'user',
							'content' => $prompt,
						),
					),
				)
			),
		)
	);
	$ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
	if ( is_wp_error( $res ) ) {
		if ( function_exists( 'insightweb_ai_obs_record' ) ) {
			insightweb_ai_obs_record( (string) $c['model'], 0, $ms, false, null );
		}
		return new WP_Error( 'insightweb_ai_failed', insightweb_key_scrub( $res->get_error_message(), $c['key'] ) );
	}
	$code   = (int) wp_remote_retrieve_response_code( $res );
	$json   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	$text   = is_array( $json ) ? ( $json['choices'][0]['message']['content'] ?? null ) : null;
	$tokens = is_array( $json ) ? (int) ( $json['usage']['total_tokens'] ?? 0 ) : 0;
	$cost   = is_array( $json ) && isset( $json['usage']['cost'] ) && is_numeric( $json['usage']['cost'] ) ? (float) $json['usage']['cost'] : null;
	if ( 402 === $code ) { // A 402 says the account has no credit; it does not show the key's state, so the message does not say the key is fine.
		if ( function_exists( 'insightweb_ai_obs_record' ) ) {
			insightweb_ai_obs_record( (string) $c['model'], $tokens, $ms, false, $cost );
		}
		return new WP_Error( 'insightweb_ai_failed', preg_match( '/(^|\.)openrouter\.ai$/i', (string) wp_parse_url( $c['url'], PHP_URL_HOST ) )
			? __( 'No credit on this account (HTTP 402). Add credit to the OpenRouter account at openrouter.ai (Credits), then try again.', 'insightweb' )
			: __( 'No credit on this account (HTTP 402). Add credit to the account that owns the key, then try again.', 'insightweb' ) );
	}
	if ( $code < 200 || $code >= 300 || ! is_string( $text ) ) {
		if ( function_exists( 'insightweb_ai_obs_record' ) ) {
			insightweb_ai_obs_record( (string) $c['model'], $tokens, $ms, false, $cost );
		}
		/* translators: %d: HTTP status. */
		return new WP_Error( 'insightweb_ai_failed', sprintf( __( 'The AI connection did not answer (HTTP %d).', 'insightweb' ), $code ) );
	}
	if ( function_exists( 'insightweb_ai_obs_record' ) ) {
		insightweb_ai_obs_record( (string) $c['model'], $tokens, $ms, true, $cost );
	}
	return $text;
}

/**
 * The Test button of the AI key: asks the saved address for its model list (no text is generated).
 *
 * @param string $value The key.
 * @return true|WP_Error
 */
function insightweb_key_test_ai( string $value ) {
	$c = insightweb_ai_connection();
	if ( null === $c ) {
		return new WP_Error( 'insightweb_key_test', __( 'Save the address (https), the model and the key first.', 'insightweb' ) );
	}
	$res = wp_remote_get(
		$c['url'] . '/models',
		array(
			'timeout'            => 20,
			'reject_unsafe_urls' => true,
			'headers'            => array( 'Authorization' => 'Bearer ' . $value ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'insightweb_key_test', insightweb_key_scrub( $res->get_error_message(), $value ) );
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	/* translators: %d: HTTP status. */
	return ( $code >= 200 && $code < 300 ) ? true : new WP_Error( 'insightweb_key_test', sprintf( __( 'The address answered %d. The key or the address is wrong.', 'insightweb' ), $code ) );
}

/** The address: only its shape is checked (https), no request. @param string $value Address. @return true|WP_Error */
function insightweb_key_test_ai_url( string $value ) {
	return 0 === strpos( trim( $value ), 'https://' ) && wp_http_validate_url( trim( $value ) ) ? true : new WP_Error( 'insightweb_key_test', __( 'The address must start with https:// and be a public address, for example one ending in /v1.', 'insightweb' ) );
}

/** The registry entries (added in insightweb_key_registry()). @return array<int,array> */
function insightweb_ai_key_entries(): array {
	return array(
		array(
			'id'      => 'INSIGHTWEB_AI_URL',
			'label'   => __( 'AI address (OpenAI-compatible)', 'insightweb' ),
			'help'    => __( 'The base address of an OpenAI-compatible service, for example https://…/v1. Used only when WordPress has no AI connection of its own, and only when you press Explain with AI.', 'insightweb' ),
			'test'    => 'insightweb_key_test_ai_url',
			'used_by' => 'ai',
			'kind'    => 'url',
		),
		array(
			'id'      => 'INSIGHTWEB_AI_MODEL',
			'label'   => __( 'AI model name', 'insightweb' ),
			'help'    => __( 'The model name that service asks for, as it writes it.', 'insightweb' ),
			'used_by' => 'ai',
		),
		array(
			'id'      => 'INSIGHTWEB_AI_KEY',
			'label'   => __( 'AI key', 'insightweb' ),
			'help'    => __( 'The key for that service. Test asks the address for its model list; no text is generated and nothing about your site is sent.', 'insightweb' ),
			'test'    => 'insightweb_key_test_ai',
			'used_by' => 'ai',
		),
	);
}
