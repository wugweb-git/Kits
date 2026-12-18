<?php
/**
 * The header at the top of every InsightWeb tab (the tab name as the page title, and the connected count beside it), and the
 * one quiet footer line at the bottom of every tab (the version and the last update).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The header markup.
 *
 * @param string $tab_label The open tab's label, as the page title.
 */
function insightweb_si_header_html( string $tab_label ): string {
	return '<header class="insightweb-head"><div class="insightweb-head__row"><h1 class="insightweb-head__title">' . esc_html( $tab_label ) . '</h1><p class="insightweb-head__meta">' . insightweb_head_connected() . '</p></div></header>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the count is escaped where built.
}

/**
 * The one quiet line at the very bottom of every InsightWeb tab: the version and the last update (not in the header).
 */
function insightweb_si_footer_html(): string {
	$parts = array();
	if ( defined( 'INSIGHTWEB_VERSION' ) ) {
		$parts[] = 'v' . INSIGHTWEB_VERSION;
	}
	if ( function_exists( 'insightweb_si_runs' ) ) {
		$last = 0;
		foreach ( insightweb_si_runs() as $r ) {
			$last = max( $last, (int) ( $r['ok'] ?? 0 ) );
		}
		if ( $last ) {
			/* translators: %s: date and time. */
			$parts[] = sprintf( __( 'Updated %s', 'insightweb' ), wp_date( 'j M, H:i', $last ) );
		}
	}
	if ( ! $parts ) {
		return '';
	}
	$html = '<p class="insightweb-foot">';
	foreach ( $parts as $part ) {
		$html .= '<span>' . esc_html( $part ) . '</span>';
	}
	return $html . '</p>';
}
