<?php
/**
 * Overview → site search section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: what people search on the site (WordPress search, Directory, GA4 site search), counts only. */
function insightweb_section_overview_site_search(): void {
	$rows = insightweb_si_site_searches( 28, 15 );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'Nothing yet: searches are counted from today.', 'insightweb' ) . '</p>';
		return;
	}
	$where = array(
		'wp'       => __( 'Site search (WordPress or GA4, the higher count)', 'insightweb' ),
		'dir-q'    => __( 'Directory search', 'insightweb' ),
		'dir-pin'  => __( 'Directory postal code', 'insightweb' ),
		'dir-near' => __( 'Near me (district found)', 'insightweb' ),
	);
	$where = (array) apply_filters( 'insightweb_si_search_places', $where ); // a site names the postal code its own way
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Term', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Where', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Searches', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( $r->txt ) . '</td><td>' . esc_html( $where[ $r->metric ] ?? $r->metric ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->n ) ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'Minimum counts: a search answered from the page cache never reaches WordPress, so it is not counted (mostly Directory searches; WordPress search results are normally not cached). Daily counts per term only: no IP address, user or session is stored, and terms that look like emails or phone numbers are dropped.', 'insightweb' ) . '</p>';
}
