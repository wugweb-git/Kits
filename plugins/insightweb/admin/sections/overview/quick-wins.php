<?php
/**
 * Overview → quick wins section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: quick wins. */
function insightweb_section_overview_quick_wins(): void {
	$rows  = insightweb_overview_rows( insightweb_si_view_sql( 'quick' ) . ' AND ' . insightweb_si_entity_sql(), 'impr28 DESC' ); // The same rows as the Quick wins view.
	$curve = insightweb_si_ctr_curve();
	foreach ( $rows as $r ) {
		$impr   = (int) $r->impr28;
		$r->ctr = $impr ? number_format_i18n( 100 * (int) $r->clicks28 / $impr, 1 ) . '%' . ( insightweb_si_ctr_low( null === $r->pos28 ? null : (float) $r->pos28, (int) $r->clicks28, $impr, $curve ) ? ' · ' . __( 'low for this position', 'insightweb' ) : '' ) : '';
	}
	insightweb_overview_mini_table(
		$rows,
		array(
			'pos28'  => __( 'Position', 'insightweb' ),
			'impr28' => __( 'Impressions', 'insightweb' ),
			'ctr'    => __( 'Click rate', 'insightweb' ),
			'page'   => __( 'Page', 'insightweb' ),
			'action' => __( 'Suggested action', 'insightweb' ),
		)
	);
	if ( $curve ) {
		echo '<p class="description">' . esc_html__( '"Low for this position": clicked less than half as often as this site\'s own search terms at the same position (the median over 28 days).', 'insightweb' ) . '</p>';
	}
}
