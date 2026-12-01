<?php
/**
 * Overview → Request indexing section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: today's Request indexing list, as a table: page, why it is not indexed, impressions. At most 10 rows. */
function insightweb_section_overview_request_indexing(): void {
	$rows = insightweb_si_request_list( 10 );
	if ( ! $rows ) { // nothing to ask for: the same card, empty
		echo '<p class="description">' . esc_html__( 'Ask Google for these by hand: Search Console → URL Inspection → Request indexing.', 'insightweb' ) . '</p>';
		echo '<table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'State', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Impressions (28 days)', 'insightweb' ) . '</th></tr></thead><tbody><tr><td colspan="3">' . insightweb_state( 'empty', __( 'Nothing to request', 'insightweb' ), __( 'No inspected page is waiting to be indexed.', 'insightweb' ) ) . '</td></tr></tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo '<p class="description">' . esc_html__( 'Ask Google for these by hand: Search Console → URL Inspection → Request indexing.', 'insightweb' ) . '</p>';
	echo '<table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'State', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Impressions (28 days)', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( array_slice( $rows, 0, 10 ) as $r ) {
		$why = '' !== (string) $r['reason'] ? (string) $r['reason'] : __( 'Not indexed', 'insightweb' );
		echo '<tr><td><a href="' . esc_url( home_url( $r['path'] ) ) . '">' . esc_html( $r['path'] ) . '</a></td><td>' . esc_html( $why ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['impr'] ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	if ( isset( insightweb_si_extra_tabs()['pages'] ) ) {
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'View all', 'insightweb' ), 'arrow-right', array( 'href' => insightweb_si_url( 'pages' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
}
