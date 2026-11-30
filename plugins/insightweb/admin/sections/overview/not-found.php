<?php
/**
 * Overview → not found section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Whether a site path opens a published post, page or listing now (no request is made: WordPress's own URL lookup).
 *
 * @param string $path Site path.
 */
function insightweb_overview_path_loads( string $path ): bool {
	if ( '' === $path || '/' !== $path[0] || preg_match( '/[^\x21-\x7e]|%[0-9a-f]{2}/i', $path ) ) {
		return false; // Spaces, invisible characters and encoded fragments (%23) never match a page.
	}
	$id = url_to_postid( home_url( $path ) );
	return $id > 0 && 'publish' === get_post_status( $id );
}

/** Overview box: the 20 paths with the most 404_view events in the stored 28-day window, and where each goes now. */
function insightweb_section_overview_not_found(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$o = insightweb_si_table( 'obs' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT txt, value, d FROM %i WHERE src = 'ga4' AND metric = 'nf' AND period = '28d' ORDER BY value DESC, txt LIMIT 22", $o ) );
	$rows = array_slice( array_values( array_filter( $rows, fn( $r ) => ! insightweb_si_nf_is_test( (string) $r->txt ) ) ), 0, 20 ); // test addresses stored before 12 Nov
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No 404s recorded yet (GA4 runs daily at 07:20, site time).', 'insightweb' ) . '</p>';
		return;
	}
	echo '<table class="widefat striped"><thead><tr><th scope="col">' . esc_html__( 'Path', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Views', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Status', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		$to = insightweb_si_final_path( (string) $r->txt );
		if ( untrailingslashit( $to ) !== untrailingslashit( (string) $r->txt ) ) {
			/* translators: %s: path the redirect ends at. */
			$status = sprintf( esc_html__( 'Redirects to %s', 'insightweb' ), '<a href="' . esc_url( home_url( $to ) ) . '" target="_blank" rel="noopener">' . esc_html( $to ) . '</a>' );
		} elseif ( insightweb_overview_path_loads( (string) $r->txt ) ) {
			$status = esc_html__( 'Loads now (the 404s were earlier)', 'insightweb' );
		} else {
			$status = esc_html__( 'Still 404', 'insightweb' );
		}
		echo '<tr><td>' . esc_html( $r->txt ) . '</td><td>' . esc_html( number_format_i18n( (int) $r->value ) ) . '</td><td>' . $status . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
	}
	echo '</tbody></table>';
	$info = insightweb_si_runs()['ga4']['info']['nf'] ?? array();
	$dim  = 'pagePath' === ( $info['dim'] ?? '' ) ? __( 'page path (some events in the window were sent before the "path" dimension was registered; on a 404 page it is the same address)', 'insightweb' ) : __( 'the event\'s path parameter', 'insightweb' );
	/* translators: 1: last day of the window, 2: what the path comes from. */
	echo '<p class="description">' . esc_html( sprintf( __( '404_view events in the 28 days to %1$s, by %2$s. Skipped days and test addresses (/no-such-page/ and /no-such-page-xyz/) are left out. Status follows Rank Math redirects (exact and regex) and old slugs; "Loads now" means the address opens a published page today (the 404s came before it existed or during an update); "Still 404" means neither, not that the address was checked again.', 'insightweb' ), wp_date( get_option( 'date_format' ), strtotime( (string) $rows[0]->d ) ), $dim ) ) . '</p>';
}
