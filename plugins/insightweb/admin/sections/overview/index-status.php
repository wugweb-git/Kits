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
		echo '<div class="insightweb-cards">' . insightweb_kpi( __( 'Indexed', 'insightweb' ), 'success', insightweb_missing( 'not_yet' ) ) . insightweb_kpi( __( 'Not indexed', 'insightweb' ), 'warning', insightweb_missing( 'not_yet' ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		echo '<p class="description">' . esc_html__( 'Search Console totals are not entered yet and no page has been inspected. Enter the Page indexing totals in Settings; the daily inspection fills the rest.', 'insightweb' ) . '</p>';
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Open Settings', 'insightweb' ), 'settings', array( 'href' => insightweb_si_url( 'settings' ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		return;
	}
	echo '<div class="insightweb-cards">' . insightweb_kpi( __( 'Indexed', 'insightweb' ), 'success', number_format_i18n( $yes ) ) . insightweb_kpi( __( 'Not indexed', 'insightweb' ), 'warning', number_format_i18n( $not ) ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	echo '<p class="description">' . esc_html( $basis ) . '</p>';
	// Checked against not yet checked (observations, item 6): the pages URL Inspection has looked at, and the not-indexed
	// total from Search Console less those checked as not indexed. Both come from stored rows: no request is made here.
	$inspected_not = array_sum( $by );
	if ( $states ) {
		/* translators: 1: pages checked by URL Inspection, 2: of those, pages not indexed. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Checked by URL Inspection: %1$s pages, %2$s not indexed.', 'insightweb' ), number_format_i18n( count( $states ) ), number_format_i18n( $inspected_not ) ) ) . '</p>';
		if ( function_exists( 'insightweb_index_coverage_site' ) ) { // Owner observations 9 and 10: every not-indexed figure says what it covers (phase 1).
			$cov = insightweb_index_coverage_site( $states );
			/* translators: 1: checked pages that are indexed, 2: pages checked, 3: published pages not checked yet, 4: age of the checks, e.g. "3 days". */
			$line = __( '%1$s of %2$s checked pages are indexed (%3$s published pages not checked yet; checks are up to %4$s old)', 'insightweb' );
			/* translators: %d: number of days. */
			echo '<p class="description">' . esc_html( insightweb_index_coverage_line( $cov, $line, __( '%d day', 'insightweb' ), __( '%d days', 'insightweb' ), 'number_format_i18n' ) ) . '</p>';
		}
	}
	if ( $tot ) {
		/* translators: %s: pages not indexed and not yet checked by URL Inspection. */
		echo '<p class="description">' . esc_html( sprintf( __( 'Not indexed and not yet checked: %s pages.', 'insightweb' ), number_format_i18n( max( 0, $not - $inspected_not ) ) ) ) . '</p>';
	}
	$sec = array(); // The not-indexed pages by their first path section, so a section's problems read together.
	foreach ( $states as $page => $st ) {
		if ( ! $st[0] ) {
			$k         = insightweb_si_path_section( (string) $page );
			$sec[ $k ] = ( $sec[ $k ] ?? 0 ) + 1;
		}
	}
	arsort( $sec );
	$unindexed = add_query_arg( 'view', 'unindexed', insightweb_si_url( 'pages' ) ); // The Pages tab's Not indexed list.
	if ( $by || $sec ) {
		echo '<details class="iw-details"><summary class="insightweb-btn">' . insightweb_label( 'chevron-down', __( 'Details', 'insightweb' ) ) . '</summary>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- icon markup is filtered where built, the text is escaped in insightweb_label().
		echo '<p class="insightweb-actions">' . insightweb_btn( __( 'Open the not indexed pages', 'insightweb' ), 'list', array( 'href' => $unindexed, 'size' => 'sm' ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
	}
	if ( $by ) {
		echo '<table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Reason', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Pages', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $by, 0, 10, true ) as $reason => $n ) {
			echo '<tr><td>' . esc_html( $reason ) . '</td><td>' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $sec ) {
		echo '<table class="insightweb-table"><thead><tr><th scope="col">' . esc_html__( 'Path section', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Pages', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $sec, 0, 10, true ) as $k => $n ) {
			echo '<tr><td><code>' . esc_html( $k ) . '</code></td><td>' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $by || $sec ) {
		echo '</details>';
	}
}
