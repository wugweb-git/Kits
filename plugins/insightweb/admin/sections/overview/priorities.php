<?php
/**
 * Overview → priorities section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: counts per priority and view, linked to the Keywords tab. */
function insightweb_section_overview_priorities(): void {
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$labels = array(
		'p1'        => 'P1',
		'p2'        => __( 'P2 (gaps)', 'insightweb' ),
		'conflict'  => __( 'Conflicts', 'insightweb' ),
		'quick'     => __( 'Quick wins', 'insightweb' ),
		'notranked' => __( 'Tracked, not ranking', 'insightweb' ),
		'all'       => __( 'All keywords', 'insightweb' ),
	);
	$movers = insightweb_si_entity_movers(); // Listing names count as in the Keywords views: the ones that moved most, not all.
	echo '<ul class="insightweb-prio-list">';
	foreach ( $labels as $view => $label ) {
		echo '<li><a href="' . esc_url( add_query_arg( 'view', $view, insightweb_si_url( 'keywords' ) ) ) . '">' . esc_html( $label ) . '</a>: ' . esc_html( number_format_i18n( insightweb_si_view_count( $view, $movers ) ) ) . '</li>';
	}
	echo '</ul>';
	$all = insightweb_overview_priorities_all_line();
	if ( '' !== $all ) {
		echo '<p class="description">' . esc_html( $all ) . '</p>';
	}
}

/**
 * Why the Sources row's priority counts are higher than the Priorities box and the Keywords tab (12 Nov 2026: P1 224
 * against 203): the daily calculation counts every keyword record, the views fold listing names into one row and
 * count only the INSIGHTWEB_SI_MOVERS that moved most. Empty when no calculation is logged.
 */
function insightweb_overview_priorities_all_line(): string {
	$prio = (array) ( insightweb_si_runs()['roles']['info']['prio'] ?? array() );
	if ( ! $prio ) {
		return '';
	}
	/* translators: 1: listing names counted one by one, 2–4: P1, P2, P3 over every record. */
	return sprintf( __( 'Listing names are folded here, as on the Keywords tab (only the %1$s that moved most count one by one). The daily calculation in the Sources box counts every record, listing names too: P1 %2$s, P2 %3$s, P3 %4$s.', 'insightweb' ), number_format_i18n( (int) INSIGHTWEB_SI_MOVERS ), number_format_i18n( (int) ( $prio['P1'] ?? 0 ) ), number_format_i18n( (int) ( $prio['P2'] ?? 0 ) ), number_format_i18n( (int) ( $prio['P3'] ?? 0 ) ) );
}
