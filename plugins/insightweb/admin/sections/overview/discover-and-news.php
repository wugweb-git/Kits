<?php
/**
 * Overview → Discover and Google News section.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: Discover and Google News. */
function insightweb_section_overview_discover_and_news(): void {
	$rows = insightweb_si_gsc_types_pages();
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No Discover or Google News figures yet (Search Console, daily at 07:15, site time). Google shows these only once a page has appeared there.', 'insightweb' ) . '</p>';
		return;
	}
	$n = fn( $v ) => esc_html( number_format_i18n( (int) $v ) );
	echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Page', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Discover impressions', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Discover clicks', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Google News impressions', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Google News clicks', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td><a href="' . esc_url( home_url( $r->page ) ) . '" target="_blank" rel="noopener">' . esc_html( $r->page ) . '</a></td><td>' . $n( $r->di ) . '</td><td>' . $n( $r->dc ) . '</td><td>' . $n( $r->ni ) . '</td><td>' . $n( $r->nc ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $n.
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'Search Console, 28 days. Google News here means the Google News app and news.google.com, not the News tab of Google Search.', 'insightweb' ) . '</p>';
}
