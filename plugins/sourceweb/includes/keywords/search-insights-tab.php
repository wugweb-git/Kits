<?php
/**
 * SourceWeb's soft link to InsightWeb.
 *
 * - The sourcing keyword results report (sourceweb_sourcing_results_html()), for SourceWeb's own Keywords screen. It is not an
 *   InsightWeb tab. The page figures come from InsightWeb (insightweb_si_page_metrics) only when it is active.
 * - The searches behind Sourcing → Keywords → Suggestions (filter sourceweb_search_demand_terms): Search
 *   Insights' keywords with their 28-day figures, English only (owner: no Hindi or Hinglish suggestions).
 * - Soft link both ways: without InsightWeb the suggestions get no searches; Search Insights' own screens do not depend on this file.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sourcing keyword results report (one row per keyword record: fetched, published, keyword and page impressions),
 * as HTML for SourceWeb's own Keywords screen. It lives in SourceWeb, not in InsightWeb (owner, 28 Nov 2026: no Sourcing
 * keywords tab in InsightWeb). InsightWeb's page figures are used only when InsightWeb is active.
 *
 * @return string HTML.
 */
function sourceweb_sourcing_results_html() {
	if ( ! class_exists( 'WP_List_Table' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	}
	require_once __DIR__ . '/class-sourceweb-si-keywords-table.php';
	$table = new SourceWeb_Sourcing_SI_Keywords_Table( sourceweb_sourcing_kw_report( 30 ) );
	$table->prepare_items();
	ob_start();
	echo '<p>' . esc_html__( 'Results for every keyword: what it fetched over 30 days, what is published, and the Search Console impressions of the keyword and of the published pages.', 'sourceweb' ) . '</p>';
	if ( ! function_exists( 'insightweb_si_ready' ) ) {
		echo '<p>' . esc_html__( 'Page figures need InsightWeb with Search Console connected.', 'sourceweb' ) . '</p>';
	} elseif ( ! $table->has_page_data() ) {
		echo '<p>' . esc_html__( 'Page figures appear after InsightWeb\'s next Search Console import.', 'sourceweb' ) . '</p>';
	}
	$table->display();
	return (string) ob_get_clean();
}

/**
 * Search Insights' searches for the suggestions: keyword, 28-day impressions / clicks / position, brand. English only.
 *
 * @param mixed $terms Null when nothing has offered searches yet.
 * @return array|null
 */
function sourceweb_sourcing_si_terms( $terms ) {
	if ( ! sourceweb_sourcing_si_available() ) {
		return $terms;
	}
	global $wpdb;
	$k     = insightweb_si_table( 'keywords' );
	$brand = (int) apply_filters( 'sourceweb_si_role_brand', defined( 'INSIGHTWEB_SI_ROLE_BRAND' ) ? (int) INSIGHTWEB_SI_ROLE_BRAND : 8 ); // InsightWeb's Brand role bit; 8 when InsightWeb's constant is not there
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the table name comes from Search Insights.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT norm, label, impr28, clicks28, pos28, roles FROM %i WHERE lang = 'en' AND impr28 >= 20 ORDER BY impr28 DESC LIMIT 5000", $k ) ); // the suggestions' own floor (keyword-suggestions.php)
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[] = array(
			'q'      => '' !== (string) $r->label ? (string) $r->label : (string) $r->norm,
			'impr'   => (int) $r->impr28,
			'clicks' => (int) $r->clicks28,
			'pos'    => null === $r->pos28 ? 0.0 : (float) $r->pos28,
			'brand'  => (bool) ( (int) $r->roles & $brand ),
			'rising' => false, // Search Console Rising is off until 8 weeks of history (owner, 24 Oct 2026)
		);
	}
	return array_merge( is_array( $terms ) ? $terms : array(), $out ); // another provider's searches are kept
}
add_filter( 'sourceweb_search_demand_terms', 'sourceweb_sourcing_si_terms' );

/** Search Insights is installed and switched on. */
function sourceweb_sourcing_si_available() {
	return function_exists( 'insightweb_si_ready' ) && function_exists( 'insightweb_si_table' ) && insightweb_si_ready();
}
