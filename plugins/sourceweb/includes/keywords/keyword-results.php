<?php
/**
 * The sourcing keyword results report (sourceweb_sourcing_results_html()), for SourceWeb's own Keywords screen: one row per
 * keyword record with what it fetched and published over 30 days. Search columns (the keyword's and its published pages'
 * impressions and clicks) appear only when a search data provider answers (search-data.php); otherwise the report is
 * SourceWeb's own data alone.
 *
 * @package sourceweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The sourcing keyword results report as HTML.
 *
 * @return string HTML.
 */
function sourceweb_sourcing_results_html() {
	if ( ! class_exists( 'WP_List_Table' ) ) {
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
	}
	require_once __DIR__ . '/class-sourceweb-keyword-results-table.php';
	$table = new SourceWeb_Sourcing_Keyword_Results_Table( sourceweb_sourcing_kw_report( 30 ) );
	$table->prepare_items();
	ob_start();
	echo '<p>' . esc_html__( 'Results for every keyword: what it fetched over 30 days and what is published.', 'sourceweb' ) . '</p>';
	if ( $table->has_search() ) {
		echo '<p>' . esc_html__( 'The search columns show the impressions of the keyword and the impressions and clicks of its published pages. A dash means the provider has no figure.', 'sourceweb' ) . ' ' . esc_html( sourceweb_search_provider_line() ) . '</p>';
	}
	$table->display();
	return (string) ob_get_clean();
}
