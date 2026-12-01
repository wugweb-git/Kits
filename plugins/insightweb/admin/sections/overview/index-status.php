<?php
/**
 * Overview → Index status section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Overview box (12 Nov 2026: three different "not indexed" figures). The headline is Search Console's Page indexing
 * totals with the day they were read; then URL Inspection's figures, labelled as the pages we inspected, each by its
 * latest result (the Pages tab's Not indexed view counts the same pages); the queue's state; Google's reasons.
 */
function insightweb_section_overview_index_status(): void {
	$tot    = insightweb_si_coverage_totals( insightweb_si_coverage() );
	$states = insightweb_si_index_states();
	$by     = array();
	foreach ( $states as $st ) {
		if ( ! $st[0] ) {
			$reason        = '' !== $st[1] ? $st[1] : __( 'No reason given', 'insightweb' );
			$by[ $reason ] = ( $by[ $reason ] ?? 0 ) + 1;
		}
	}
	arsort( $by );
	if ( $tot ) { // Search Console's Page indexing totals, entered by hand: the whole site as Google counts it.
		$yes   = (int) $tot[0];
		$not   = (int) $tot[1];
		$basis = '' !== $tot[2] ? sprintf( /* translators: %s: date. */ __( 'Search Console, read %s', 'insightweb' ), wp_date( 'j M Y', (int) strtotime( $tot[2] . ' 12:00:00' ) ) ) : __( 'Search Console', 'insightweb' );
	} elseif ( $states ) {
		list( , $yes, $not ) = insightweb_si_inspect_summary();
		$basis               = __( 'Pages we inspected, latest result', 'insightweb' );
	} else { // no totals and nothing inspected: the same card, empty, with where the figures come from
		echo '<div class="insightweb-cards">' . insightweb_kpi( __( 'Indexed', 'insightweb' ), 'success', '–' ) . insightweb_kpi( __( 'Not indexed', 'insightweb' ), 'warning', '–' ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<p class="description">' . esc_html__( 'Search Console totals are not entered yet and no page has been inspected. Enter the Page indexing totals in Settings; the daily inspection fills the rest.', 'insightweb' ) . '</p>';
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Open Settings', 'insightweb' ), 'settings', array( 'href' => insightweb_si_url( 'settings' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo '<div class="insightweb-cards">' . insightweb_kpi( __( 'Indexed', 'insightweb' ), 'success', number_format_i18n( $yes ) ) . insightweb_kpi( __( 'Not indexed', 'insightweb' ), 'warning', number_format_i18n( $not ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="description">' . esc_html( $basis ) . '</p>';
	if ( $by ) {
		echo '<details class="iw-details"><summary class="insightweb-btn">' . insightweb_label( 'chevron-down', __( 'Details', 'insightweb' ) ) . '</summary><table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Reason', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Pages', 'insightweb' ) . '</th></tr></thead><tbody>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		foreach ( array_slice( $by, 0, 10, true ) as $reason => $n ) {
			echo '<tr><td>' . esc_html( $reason ) . '</td><td>' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</tbody></table></details>';
	}
}
