<?php
/**
 * Overview → content gaps section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: content gaps (the keyword map's demand gaps and every P2 keyword), with the suggested page type. */
function insightweb_section_overview_content_gaps(): void {
	$gaps = insightweb_si_searches_gaps();
	if ( ! $gaps ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Gap', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Searches', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $gaps as $g ) {
		echo '<tr><td>' . esc_html( $g[0] ) . '</td><td>' . esc_html( $g[1] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}
