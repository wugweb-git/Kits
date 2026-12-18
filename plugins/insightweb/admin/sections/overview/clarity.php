<?php
/**
 * Overview → clarity section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A Clarity share as "12.5%", or a dash when missing.
 *
 * @param mixed $v Per cent.
 */
function insightweb_overview_clarity_pct( $v ): string {
	return is_numeric( $v ) ? number_format_i18n( (float) $v, 1 ) . '%' : insightweb_missing( 'not_yet' );
}

/**
 * A Clarity time as "34 s", or a dash when missing.
 *
 * @param mixed $v Seconds.
 */
function insightweb_overview_clarity_secs( $v ): string {
	/* translators: %s: seconds. */
	return is_numeric( $v ) ? sprintf( __( '%s s', 'insightweb' ), number_format_i18n( round( (float) $v ) ) ) : insightweb_missing( 'not_yet' );
}

/**
 * Pages per session with one decimal, or a dash when missing.
 *
 * @param mixed $v Pages per session.
 */
function insightweb_overview_clarity_num( $v ): string {
	return is_numeric( $v ) ? number_format_i18n( (float) $v, 1 ) : insightweb_missing( 'not_yet' );
}

/**
 * Sessions by device as "Mobile / PC / Tablet" figures, e.g. "120 / 80 / 3".
 *
 * @param mixed $devices device => sessions.
 */
function insightweb_overview_clarity_devices_txt( $devices ): string {
	$by = array_change_key_case( (array) $devices, CASE_LOWER );
	$n  = array();
	foreach ( array( 'mobile', 'pc', 'tablet' ) as $d ) {
		$n[] = number_format_i18n( (int) ( $by[ $d ] ?? 0 ) );
	}
	return implode( ' / ', $n );
}

/** The line shown when Clarity has nothing to show: no token, or no data yet. */
function insightweb_overview_clarity_empty_line(): string {
	if ( function_exists( 'insightweb_si_clarity_on' ) && ! insightweb_si_clarity_on() ) {
		if ( '' === insightweb_si_key( 'INSIGHTWEB_CLARITY_TOKEN' ) ) {
			return __( 'No Clarity token: add it under Settings → Connections.', 'insightweb' );
		}
		return __( 'Clarity is disconnected: connect it again under Settings → Connections.', 'insightweb' ); // a token is set, but Clarity is switched off.
	}
	return __( 'No Clarity data yet; it imports daily at 00:10.', 'insightweb' );
}

/** Overview box: Clarity totals for 28 days (clarity.php), linked to the Clarity tab. */
function insightweb_section_overview_clarity(): void {
	$s = function_exists( 'insightweb_si_clarity_summary' ) && function_exists( 'insightweb_si_clarity_on' ) && insightweb_si_clarity_on() ? (array) insightweb_si_clarity_summary( 28 ) : array();
	if ( empty( $s['days'] ) ) {
		return; // Owner, 28 Nov 2026: no card without a value; the Clarity tab and Settings say what is missing.
	}
	$flagged = '<a href="' . esc_url( add_query_arg( 'view', 'flagged', insightweb_si_url( 'clarity' ) ) ) . '">' . esc_html( number_format_i18n( (int) ( $s['flagged'] ?? 0 ) ) ) . '</a>';
	$rows    = array(
		__( 'Sessions', 'insightweb' )                      => esc_html( number_format_i18n( (int) ( $s['sessions'] ?? 0 ) ) ),
		__( 'Pages per session', 'insightweb' )             => esc_html( insightweb_overview_clarity_num( $s['pps'] ?? null ) ),
		__( 'Scroll depth', 'insightweb' )                  => esc_html( insightweb_overview_clarity_pct( $s['scroll'] ?? null ) ),
		__( 'Active time', 'insightweb' )                   => esc_html( insightweb_overview_clarity_secs( $s['active'] ?? null ) ),
		__( 'Dead clicks', 'insightweb' )                   => esc_html( insightweb_overview_clarity_pct( $s['dead'] ?? null ) ),
		__( 'Rage clicks', 'insightweb' )                   => esc_html( insightweb_overview_clarity_pct( $s['rage'] ?? null ) ),
		__( 'Quick backs', 'insightweb' )                   => esc_html( insightweb_overview_clarity_pct( $s['quickback'] ?? null ) ),
		__( 'Excessive scrolling', 'insightweb' )           => esc_html( insightweb_overview_clarity_pct( $s['xscroll'] ?? null ) ),
		__( 'Script errors', 'insightweb' )                 => esc_html( insightweb_overview_clarity_pct( $s['jserror'] ?? null ) ),
		__( 'Pages flagged (3+ days)', 'insightweb' )       => $flagged,
		__( 'Mobile / PC / Tablet sessions', 'insightweb' ) => esc_html( insightweb_overview_clarity_devices_txt( $s['devices'] ?? array() ) ),
	);
	echo '<table class="widefat striped"><tbody>';
	foreach ( $rows as $label => $value ) {
		echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $value . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</tbody></table>';
	$days = (int) $s['days'];
	/* translators: %s: number of days. */
	$line = sprintf( _n( '%s day of data', '%s days of data', $days, 'insightweb' ), number_format_i18n( $days ) );
	if ( ! empty( $s['last'] ) ) {
		/* translators: %s: date. */
		$line .= ' · ' . sprintf( __( 'last day %s', 'insightweb' ), mysql2date( 'j M Y', (string) $s['last'] ) );
	}
	echo '<p class="description">' . esc_html( $line ) . '</p>';
	echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Clarity', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'clarity' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
}
