<?php
/**
 * Overview → movers section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: biggest position changes. */
function insightweb_section_overview_movers(): void {
	insightweb_overview_mini_table(
		insightweb_overview_rows( 'pos28 IS NOT NULL AND pos_prev IS NOT NULL AND impr28 >= 20', 'ABS(pos_prev - pos28) DESC' ),
		array(
			'pos_prev' => __( 'Before', 'insightweb' ),
			'pos28'    => __( 'Now', 'insightweb' ),
			'impr28'   => __( 'Impressions', 'insightweb' ),
			'page'     => __( 'Page', 'insightweb' ),
		)
	);
}
