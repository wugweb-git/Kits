<?php
/**
 * Overview → brand section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: brand searches. */
function insightweb_section_overview_brand(): void {
	insightweb_overview_mini_table(
		insightweb_overview_rows( 'roles & ' . (int) INSIGHTWEB_SI_ROLE_BRAND, 'impr28 DESC' ),
		array(
			'pos28'    => __( 'Position', 'insightweb' ),
			'impr28'   => __( 'Impressions', 'insightweb' ),
			'clicks28' => __( 'Clicks', 'insightweb' ),
			'live_txt' => __( 'Live check', 'insightweb' ),
		)
	);
	// Sitelinks: brand searches where the live check found two or more of our links in the top 20.
	global $wpdb;
	$o     = insightweb_si_table( 'obs' );
	$k     = insightweb_si_table( 'keywords' );
	$links = insightweb_si_ready() ? (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.label, o.value, o.d FROM %i o JOIN %i k ON k.id = o.kw_id WHERE o.src = 'live' AND o.metric = 'ours' AND o.value >= 2 AND k.roles & %d AND o.d = (SELECT MAX(d) FROM %i WHERE src = 'live' AND metric = 'ours' AND kw_id = o.kw_id) ORDER BY o.value DESC LIMIT 10", $o, $k, INSIGHTWEB_SI_ROLE_BRAND, $o ) ) : array(); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( $links ) {
		$parts = array();
		foreach ( $links as $l ) {
			/* translators: 1: brand search, 2: number of our links. */
			$parts[] = sprintf( __( '%1$s (%2$d links)', 'insightweb' ), $l->label, (int) $l->value );
		}
		/* translators: %s: brand searches with their link counts. */
		echo '<p>' . esc_html( sprintf( __( 'Sitelinks in the last live check: %s.', 'insightweb' ), implode( ', ', $parts ) ) ) . '</p>';
	}
	echo '<p class="description">' . esc_html__( 'AI referrals have their own box. Sitelinks come from the monthly live check (Check list tab); unlinked mentions come in a later phase.', 'insightweb' ) . '</p>';
}
