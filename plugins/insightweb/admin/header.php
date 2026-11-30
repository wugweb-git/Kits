<?php
/**
 * The header at the top of every InsightWeb tab: the plugin name and, under it, the open tab and the data's state.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The header markup.
 *
 * @param string $tab_label The open tab's label.
 */
function insightweb_si_header_html( string $tab_label ): string {
	return '<header class="insightweb-head"><h1 class="insightweb-head__title">' . esc_html__( 'InsightWeb', 'insightweb' ) . '</h1><p class="insightweb-head__meta">' . insightweb_head_meta( $tab_label ) . '</p></header>';
}
