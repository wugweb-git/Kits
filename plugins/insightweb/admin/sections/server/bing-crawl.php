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
		if ( function_exists( 'insightweb_state' ) && function_exists( 'insightweb_btn' ) ) {
			echo insightweb_state( 'empty', __( 'Waiting for Bing crawl data', 'insightweb' ), __( 'InsightWeb tables are not ready yet. Complete setup in Settings to start collecting crawl stats.', 'insightweb' ), insightweb_btn( __( 'Open Settings', 'insightweb' ), 'settings', array( 'href' => insightweb_si_url( 'settings' ), 'variant' => 'ghost', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo '<p>' . esc_html__( 'Nothing yet.', 'insightweb' ) . '</p>';
		}
		return;
	}
	$o    = insightweb_si_table( 'obs' );
	$from = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-84 days' )->format( 'Y-m-d' );
	// The week key: MySQL's YEARWEEK; the newer SQLite driver has none, so the week's Monday (same grouping and order there).
	$wk = insightweb_si_db_is_mysql_on_sqlite() ? 'DATE_SUB(d, INTERVAL WEEKDAY(d) DAY)' : 'YEARWEEK(d, 3)';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT {$wk} wk, MIN(d) since, MAX(d) last, SUM(IF(metric = 'crawl-pages', value, 0)) pages, SUM(IF(metric = 'crawl-errors', value, 0)) errors, SUM(IF(metric = 'code-4xx', value, 0)) c4, SUM(IF(metric = 'code-5xx', value, 0)) c5, SUM(IF(metric = 'robots-blocked', value, 0)) robots, MAX(IF(metric = 'in-index', value, 0)) idx FROM %i WHERE src = 'bing' AND period = 'day' AND metric IN ('crawl-pages', 'crawl-errors', 'code-4xx', 'code-5xx', 'robots-blocked', 'in-index') AND d >= %s GROUP BY wk ORDER BY wk DESC LIMIT 12", $o, $from ) );
	if ( ! $rows ) {
		if ( function_exists( 'insightweb_state' ) && function_exists( 'insightweb_btn' ) ) {
			echo insightweb_state( 'empty', __( 'No Bing crawl figures yet', 'insightweb' ), __( 'Bing Webmaster crawl stats are fetched weekly (Monday 06:45 site time). Verify this site is added in Bing Webmaster Tools.', 'insightweb' ), insightweb_btn( __( 'Open Connections', 'insightweb' ), 'plug', array( 'href' => insightweb_si_url( 'settings' ) . '#iw-conn', 'variant' => 'ghost', 'size' => 'sm' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped where built.
		} else {
			echo '<p>' . esc_html__( 'No Bing crawl figures yet (weekly, Monday 06:45 site time).', 'insightweb' ) . '</p>';
		}
		return;
	}
	$n = fn( $v ) => esc_html( number_format_i18n( (int) $v ) );
	$cells = array();
	foreach ( $rows as $r ) {
		$cells[] = array(
			'week'   => esc_html( wp_date( 'j M', strtotime( (string) $r->since ) ) ),
			'pages'  => $n( $r->pages ),
			'errors' => $n( $r->errors ),
			'c4'     => $n( $r->c4 ),
			'c5'     => $n( $r->c5 ),
			'robots' => $n( $r->robots ),
			'idx'    => $n( $r->idx ),
			'_sort'  => array(
				'week'   => (string) $r->since,
				'pages'  => (int) $r->pages,
				'errors' => (int) $r->errors,
				'c4'     => (int) $r->c4,
				'c5'     => (int) $r->c5,
				'robots' => (int) $r->robots,
				'idx'    => (int) $r->idx,
			),
		);
	}
	insightweb_si_simple_table(
		'bing-crawl',
		array(
			'week'   => __( 'Week from', 'insightweb' ),
			'pages'  => __( 'Pages crawled', 'insightweb' ),
			'errors' => __( 'Crawl errors', 'insightweb' ),
			'c4'     => '4xx',
			'c5'     => '5xx',
			'robots' => __( 'Blocked by robots.txt', 'insightweb' ),
			'idx'    => __( 'In Bing\'s index', 'insightweb' ),
		),
		$cells,
		array( 'fixed' => true, 'sortable' => array_fill_keys( array( 'week', 'pages', 'errors', 'c4', 'c5', 'robots', 'idx' ), true ) )
	);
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
		if ( function_exists( 'insightweb_si_bing_crawl_issues' ) && function_exists( 'insightweb_si_bing_feeds' ) && function_exists( 'insightweb_si_bing_quota' ) ) {
			$snap = get_transient( 'insightweb_bing_live_summary' );
			if ( ! is_array( $snap ) ) {
				$stats  = insightweb_si_bing_crawl_stats();
				$issues = insightweb_si_bing_crawl_issues();
				$feeds  = insightweb_si_bing_feeds();
				$quota  = insightweb_si_bing_quota();
				$snap   = array(
					'stats'  => is_wp_error( $stats ) ? null : count( (array) $stats ),
					'issues' => is_wp_error( $issues ) ? null : count( (array) $issues ),
					'feeds'  => is_wp_error( $feeds ) ? null : count( (array) $feeds ),
					'quota'  => is_wp_error( $quota ) ? null : (int) ( ( (array) $quota )['DailyQuota'] ?? 0 ),
				);
				set_transient( 'insightweb_bing_live_summary', $snap, HOUR_IN_SECONDS );
			}
			echo '<h3>' . esc_html__( 'Bing Webmaster health (live snapshot)', 'insightweb' ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr>'
				. '<th scope="col">' . esc_html__( 'Crawl stat points', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Crawl issues', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Sitemaps / feeds', 'insightweb' ) . '</th>'
				. '<th scope="col">' . esc_html__( 'Daily URL submission quota', 'insightweb' ) . '</th>'
				. '</tr></thead><tbody><tr>'
				. '<td>' . esc_html( null !== $snap['stats'] ? number_format_i18n( (int) $snap['stats'] ) : insightweb_missing( 'not_yet' ) ) . '</td>'
				. '<td>' . esc_html( null !== $snap['issues'] ? number_format_i18n( (int) $snap['issues'] ) : insightweb_missing( 'not_yet' ) ) . '</td>'
				. '<td>' . esc_html( null !== $snap['feeds'] ? number_format_i18n( (int) $snap['feeds'] ) : insightweb_missing( 'not_yet' ) ) . '</td>'
				. '<td>' . esc_html( null !== $snap['quota'] ? number_format_i18n( (int) $snap['quota'] ) : insightweb_missing( 'not_yet' ) ) . '</td>'
				. '</tr></tbody></table>';
			echo '<p class="description">' . esc_html__( 'Cached for 1 hour from Bing Webmaster GetCrawlStats, GetCrawlIssues, GetFeeds, and GetUrlSubmissionQuota.', 'insightweb' ) . '</p>';
			$stored_issues = defined( 'INSIGHTWEB_SI_BING_ISSUES_OPT' ) ? (array) get_option( INSIGHTWEB_SI_BING_ISSUES_OPT, array() ) : array();
			echo '<h3>' . esc_html__( 'Bing crawl issues by page', 'insightweb' ) . '</h3>';
			if ( ! $stored_issues ) {
				echo '<p class="description">' . esc_html__( 'No per-page Bing crawl issues stored yet (updated during the weekly Bing crawl run).', 'insightweb' ) . '</p>';
			} else {
				echo '<table class="widefat striped"><thead><tr>'
					. '<th scope="col">' . esc_html__( 'URL', 'insightweb' ) . '</th>'
					. '<th scope="col">' . esc_html__( 'HTTP code', 'insightweb' ) . '</th>'
					. '<th scope="col">' . esc_html__( 'Issue', 'insightweb' ) . '</th>'
					. '<th scope="col">' . esc_html__( 'Inbound links', 'insightweb' ) . '</th>'
					. '</tr></thead><tbody>';
				foreach ( $stored_issues as $ir ) {
					if ( ! is_array( $ir ) || empty( $ir['url'] ) ) {
						continue;
					}
					echo '<tr>'
						. '<td><a href="' . esc_url( (string) $ir['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( (string) $ir['url'] ) . '</a></td>'
						. '<td>' . esc_html( ! empty( $ir['http_code'] ) ? (string) (int) $ir['http_code'] : insightweb_missing( 'not_yet' ) ) . '</td>'
						. '<td>' . esc_html( '' !== (string) ( $ir['issue'] ?? '' ) ? (string) $ir['issue'] : insightweb_missing( 'not_yet' ) ) . '</td>'
						. '<td>' . esc_html( number_format_i18n( (int) ( $ir['in_links'] ?? 0 ) ) ) . '</td>'
						. '</tr>';
				}
				echo '</tbody></table>';
				echo '<p class="description">' . esc_html__( 'Up to 50 pages stored from the latest weekly Bing GetCrawlIssues run.', 'insightweb' ) . '</p>';
			}
		}
	},
	21
);
