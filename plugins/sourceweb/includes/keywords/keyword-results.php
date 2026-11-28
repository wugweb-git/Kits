<?php
/**
 * The sourcing keyword results report (sourceweb_sourcing_results_html()), for SourceWeb's own Keywords screen: one row per
 * keyword record with what it fetched and published over 30 days. It uses only SourceWeb's own data; there are no page
 * or search figures (SourceWeb has no search data of its own).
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
	$table->display();
	return (string) ob_get_clean();
}
