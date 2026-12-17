<?php
/**
 * Server → Bing crawl section (the data is read in includes/integrations/bing-crawl.php).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Overview box: Bing's crawl over the last 28 days and the last 12 weeks. */
function insightweb_section_server_bing_crawl(): void {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		return;
	}
	$o    = insightweb_si_table( 'obs' );
	$from = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-84 days' )->format( 'Y-m-d' );
	// The week key: MySQL's YEARWEEK; the newer SQLite driver has none, so the week's Monday (same grouping and order there).
	$wk = insightweb_si_db_is_mysql_on_sqlite() ? 'DATE_SUB(d, INTERVAL WEEKDAY(d) DAY)' : 'YEARWEEK(d, 3)';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$wk} wk, MIN(d) since, MAX(d) last, SUM(IF(metric = 'crawl-pages', value, 0)) pages, SUM(IF(metric = 'crawl-errors', value, 0)) errors, SUM(IF(metric = 'code-4xx', value, 0)) c4, SUM(IF(metric = 'code-5xx', value, 0)) c5, SUM(IF(metric = 'robots-blocked', value, 0)) robots, MAX(IF(metric = 'in-index', value, 0)) idx FROM %i WHERE src = 'bing' AND period = 'day' AND metric IN ('crawl-pages', 'crawl-errors', 'code-4xx', 'code-5xx', 'robots-blocked', 'in-index') AND d >= %s GROUP BY wk ORDER BY wk DESC LIMIT 12", $o, $from ) );
	if ( ! $rows ) {
		echo '<p>' . esc_html__( 'No Bing crawl figures yet (weekly, Monday 06:45 site time).', 'insightweb' ) . '</p>';
		return;
	}
	$n = fn( $v ) => esc_html( number_format_i18n( (int) $v ) );
	echo '<table class="widefat fixed striped"><thead><tr><th scope="col">' . esc_html__( 'Week from', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Pages crawled', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'Crawl errors', 'insightweb' ) . '</th><th scope="col">4xx</th><th scope="col">5xx</th><th scope="col">' . esc_html__( 'Blocked by robots.txt', 'insightweb' ) . '</th><th scope="col">' . esc_html__( 'In Bing\'s index', 'insightweb' ) . '</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td>' . esc_html( wp_date( 'j M', strtotime( (string) $r->since ) ) ) . '</td><td>' . $n( $r->pages ) . '</td><td>' . $n( $r->errors ) . '</td><td>' . $n( $r->c4 ) . '</td><td>' . $n( $r->c5 ) . '</td><td>' . $n( $r->robots ) . '</td><td>' . $n( $r->idx ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $n.
	}
	echo '</tbody></table>';
	echo '<p class="description">' . esc_html__( 'Bing Webmaster crawl statistics by week (Monday to Sunday); "In Bing\'s index" is the highest count of the week.', 'insightweb' ) . '</p>';
}

// Bing crawl appears on the Server tab only, and only once Bing Webmaster is connected (hidden entirely until then).
add_action(
	'insightweb_si_tab_server',
	function () {
		if ( ! current_user_can( insightweb_si_cap() ) || ! function_exists( 'insightweb_si_bing_on' ) || ! insightweb_si_bing_on() ) {
			return;
		}
		echo '<h3>' . esc_html__( 'Bing crawl (12 weeks)', 'insightweb' ) . '</h3>';
		insightweb_section_server_bing_crawl();
	},
	21
);
