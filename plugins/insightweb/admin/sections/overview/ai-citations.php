<?php
/**
 * Overview → AI citations and prompts section (the imports are in includes/imports/ai-imports.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: imported AI citations and the prompt panel's mention rate. */
function insightweb_section_overview_ai_citations(): void {
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$since = wp_date( 'Y-m-d', time() - 90 * DAY_IN_SECONDS );
	$pages = insightweb_si_ready() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(value) n, COUNT(DISTINCT metric) e FROM %i WHERE src = 'ai_cite' AND d >= %s GROUP BY page_key, page ORDER BY n DESC LIMIT 200", $o, $since ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$by    = array();
	foreach ( $pages as $p ) { // page_key is page|query: add the queries of one page together.
		$by[ $p->page ] = ( $by[ $p->page ] ?? 0 ) + (float) $p->n;
	}
	arsort( $by );
	$rate = insightweb_si_ready() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(d, '%%Y-%%m') m, metric, AVG(value) r, COUNT(*) n FROM %i WHERE src = 'ai_prompt' AND d >= %s AND value IS NOT NULL GROUP BY m, metric ORDER BY m DESC, metric LIMIT 24", $o, wp_date( 'Y-m-01', time() - 180 * DAY_IN_SECONDS ) ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	echo '<p><a href="' . esc_url( add_query_arg( array( 'page' => INSIGHTWEB_SI_SLUG, 'tab' => 'pages', 'view' => 'ai' ), admin_url( 'admin.php' ) ) ) . '">' . esc_html__( 'AI search by page', 'insightweb' ) . '</a></p>';
	if ( ! $by && ! $rate ) {
		echo '<p>' . esc_html__( 'Nothing imported yet. Settings → Import takes AI citation exports and your own prompt panel, from any source.', 'insightweb' ) . '</p>';
		return;
	}
	if ( $by ) {
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Most-cited pages (90 days)', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Citations', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $by, 0, 10, true ) as $page => $n ) {
			echo '<tr><td><a href="' . esc_url( home_url( (string) $page ) ) . '" target="_blank" rel="noopener">' . esc_html( (string) $page ) . '</a></td><td>' . esc_html( number_format_i18n( $n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( $rate ) {
		echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Month', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Engine', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Mentioned in', 'insightweb' ) . '</th></tr></thead><tbody>';
		foreach ( $rate as $r ) {
			/* translators: 1: percent, 2: number of prompts checked. */
			echo '<tr><td>' . esc_html( (string) $r->m ) . '</td><td>' . esc_html( (string) $r->metric ) . '</td><td>' . esc_html( sprintf( __( '%1$s%% of %2$d prompts', 'insightweb' ), number_format_i18n( 100 * (float) $r->r, 0 ), (int) $r->n ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
