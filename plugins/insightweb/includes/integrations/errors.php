<?php
/**
 * InsightWeb unified integration error handler & exponential backoff helper.
 *
 * Adapted from workspace (10).tar audit deliverable with fixes for real Connections URL,
 * single non-autoloaded status option, adapter key sanitization, guarded cron retries,
 * and plain-PHP/CLI safety.
 *
 * @package insightweb
 * @since   1.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_OPT_CONN_STATUS = 'insightweb_connection_status';

/**
 * Record an integration error, increment its consecutive failure count, optionally
 * schedule a retry when a listener is hooked, and return an escaped fallback card.
 *
 * @param string $adapter Adapter slug (clarity, bing, serpapi, etc.).
 * @param string $code    Error code (401, 403, 429, timeout, empty, etc.).
 * @param string $message Human-readable message (plain text; escaped on output).
 * @param array  $context Extra structured context for debug logging.
 * @return string Escaped HTML error card.
 */
function insightweb_integration_error( string $adapter, string $code, string $message, array $context = array() ): string {
	$adapter = sanitize_key( $adapter );
	$code    = sanitize_key( $code );
	if ( '' === $adapter ) {
		$adapter = 'unknown';
	}

	insightweb_log_integration_error( $adapter, $code, $message, $context );

	$prev     = insightweb_get_connection_status( $adapter );
	$failures = is_array( $prev ) ? (int) ( $prev['failures'] ?? 0 ) : 0;
	$delay    = insightweb_backoff_delay( $failures );

	insightweb_set_connection_status(
		$adapter,
		array(
			'state'    => 'error',
			'code'     => $code,
			'message'  => $message,
			'since'    => time(),
			'failures' => $failures + 1,
			'retry_in' => $delay,
		)
	);

	// Schedule a retry only when a real callback is registered so no orphan cron event is created.
	$hook = 'insightweb_retry_' . $adapter;
	if ( function_exists( 'has_action' ) && has_action( $hook ) && function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_single_event' ) && ! wp_next_scheduled( $hook ) ) {
		wp_schedule_single_event( time() + $delay, $hook );
	}

	return insightweb_format_error_message( $adapter, $code, $message );
}

/**
 * Write a structured debug line when WP_DEBUG is enabled.
 *
 * @param string $adapter Adapter slug.
 * @param string $code    Error code.
 * @param string $message Error message.
 * @param array  $context Extra context.
 */
function insightweb_log_integration_error( string $adapter, string $code, string $message, array $context ): void {
	if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
		return;
	}
	$json  = function_exists( 'wp_json_encode' ) ? (string) wp_json_encode( $context ) : (string) json_encode( $context );
	$entry = sprintf( '[InsightWeb] %s error %s: %s | context: %s', $adapter, $code, $message, $json );
	error_log( $entry ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated by WP_DEBUG.
}

/**
 * Store connection status for one adapter in a single non-autoloaded option.
 *
 * @param string $adapter Adapter slug.
 * @param array  $status  Status payload.
 */
function insightweb_set_connection_status( string $adapter, array $status ): void {
	$adapter = sanitize_key( $adapter );
	if ( '' === $adapter || ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return;
	}
	$all             = get_option( INSIGHTWEB_OPT_CONN_STATUS, array() );
	$all             = is_array( $all ) ? $all : array();
	$all[ $adapter ] = $status;
	update_option( INSIGHTWEB_OPT_CONN_STATUS, $all, false );
}

/**
 * Read connection status for one adapter.
 *
 * @param string $adapter Adapter slug.
 * @return array|null
 */
function insightweb_get_connection_status( string $adapter ): ?array {
	$adapter = sanitize_key( $adapter );
	$all     = insightweb_get_all_connection_statuses();
	$row     = $all[ $adapter ] ?? null;
	return is_array( $row ) ? $row : null;
}

/**
 * Clear stored error state and consecutive failure count after a successful call.
 *
 * @param string $adapter Adapter slug.
 */
function insightweb_reset_error_count( string $adapter ): void {
	$adapter = sanitize_key( $adapter );
	if ( '' === $adapter || ! function_exists( 'get_option' ) || ! function_exists( 'update_option' ) ) {
		return;
	}
	$all = get_option( INSIGHTWEB_OPT_CONN_STATUS, array() );
	if ( ! is_array( $all ) || ! isset( $all[ $adapter ] ) ) {
		return;
	}
	unset( $all[ $adapter ] );
	update_option( INSIGHTWEB_OPT_CONN_STATUS, $all, false );
}

/**
 * Exponential backoff delays: 1h, 3h, 6h, 12h, 24h. Pure.
 *
 * @param int $failures Number of consecutive prior failures.
 * @return int Delay in seconds.
 */
function insightweb_backoff_delay( int $failures ): int {
	$delays = array( 3600, 10800, 21600, 43200, 86400 );
	$idx    = max( 0, min( $failures, count( $delays ) - 1 ) );
	return $delays[ $idx ];
}

/**
 * Return all stored adapter error statuses.
 *
 * @return array<string, array>
 */
function insightweb_get_all_connection_statuses(): array {
	if ( ! function_exists( 'get_option' ) ) {
		return array();
	}
	$all = get_option( INSIGHTWEB_OPT_CONN_STATUS, array() );
	return is_array( $all ) ? $all : array();
}

/**
 * Format an escaped fallback HTML error card using InsightWeb's state pattern.
 *
 * @param string $adapter Adapter slug.
 * @param string $code    Error code.
 * @param string $message Original plain-text message.
 * @return string Escaped HTML.
 */
function insightweb_format_error_message( string $adapter, string $code, string $message ): string {
	$adapter = sanitize_key( $adapter );
	$labels  = array(
		'clarity'   => __( 'Microsoft Clarity', 'insightweb' ),
		'bing'      => __( 'Bing Webmaster', 'insightweb' ),
		'serpapi'   => __( 'SerpApi', 'insightweb' ),
		'openseo'   => __( 'OpenSEO', 'insightweb' ),
		'hotjar'    => __( 'Hotjar', 'insightweb' ),
		'amplitude' => __( 'Amplitude', 'insightweb' ),
		'meta'      => __( 'Meta', 'insightweb' ),
		'pinterest' => __( 'Pinterest', 'insightweb' ),
		'ahrefs'    => __( 'Ahrefs', 'insightweb' ),
		'semrush'   => __( 'Semrush', 'insightweb' ),
		'seranking' => __( 'SE Ranking', 'insightweb' ),
	);
	$name     = $labels[ $adapter ] ?? ucfirst( $adapter );
	$conn_url = function_exists( 'insightweb_si_url' )
		? insightweb_si_url( 'settings' ) . '#iw-conn'
		: ( function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=insightweb' ) : '' );

	$fixes = array(
		'401'     => sprintf(
			/* translators: %s: Connections settings URL */
			__( 'Authentication failed. <a href="%s">Update your credentials in Connections</a>.', 'insightweb' ),
			esc_url( $conn_url )
		),
		'403'     => sprintf(
			/* translators: %s: Connections settings URL */
			__( 'Access forbidden. <a href="%s">Check permissions in Connections</a>.', 'insightweb' ),
			esc_url( $conn_url )
		),
		'429'     => esc_html__( 'Rate limit reached. Will retry automatically with backoff.', 'insightweb' ),
		'timeout' => esc_html__( 'Request timed out. Will retry automatically.', 'insightweb' ),
		'empty'   => esc_html__( 'No data available yet. Data appears after the next scheduled run.', 'insightweb' ),
	);

	$fix  = $fixes[ $code ] ?? esc_html( $message );
	$icon = function_exists( 'insightweb_icon' ) ? insightweb_icon( 'error' ) . ' ' : '';

	return sprintf(
		'<div class="insightweb-state insightweb-state--error" role="alert"><p class="insightweb-state__head">%s<span>%s</span></p><p class="insightweb-state__text">%s</p></div>',
		$icon,
		/* translators: %s: service name */
		esc_html( sprintf( __( '%s error', 'insightweb' ), $name ) ),
		$fix // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $fixes / esc_html().
	);
}
