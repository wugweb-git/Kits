<?php
/**
 * Bing Webmaster beyond searches and links (3 Nov 2026), with the same free key as bing.php:
 *
 * - Crawl, weekly on Monday 06:45 site time: GetCrawlStats (one row a day: pages crawled, crawl errors, pages in Bing's index,
 *   4xx and 5xx answers, blocked by robots.txt) into obs src bing, period day, metrics crawl-pages, crawl-errors,
 *   in-index, code-4xx, code-5xx, robots-blocked; GetCrawlIssues counted in the run log.
 * - Keyword stats, monthly on the 1st at 07:00 site time: GetKeywordStats (Bing's weekly searches across all sites, in the site's market) for the P1 and quick-win keywords, at most INSIGHTWEB_SI_BING_KW a run, into obs src bing, period week, metric
 *   kw-volume (value = Impressions, txt = broad impressions), kw_id set. Only the last 12 weeks are kept.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_SI_BING_CRAWL_CRON = 'insightweb_bing_crawl';
const INSIGHTWEB_SI_BING_KW_CRON    = 'insightweb_bing_kw';
const INSIGHTWEB_SI_BING_KW         = 60;
const INSIGHTWEB_SI_BING_KW_BUDGET  = 50; // Seconds: no new keyword call starts after this, so the run stays inside host time limits (A18). The rest waits for the next month's run.
const INSIGHTWEB_SI_BING_KW_NEXT    = 'insightweb_bing_kw_next'; // Where the next monthly run starts in the keyword list.
const INSIGHTWEB_SI_BING_KW_MORE    = 'insightweb_bing_kw_more'; // The follow-up step a run the budget cut short books (A18).
const INSIGHTWEB_SI_BING_KW_STEP    = 300; // Seconds until that follow-up: 5 minutes, as PageSpeed and URL Inspection.
const INSIGHTWEB_SI_BING_KW_PASS    = 'insightweb_bing_kw_pass'; // This month's pass: the month and how many keywords it covered.
const INSIGHTWEB_SI_BING_ISSUES_OPT  = 'insightweb_bing_crawl_issues'; // Per-page Bing crawl issues from GetCrawlIssues (Bug 25).
const INSIGHTWEB_SI_BING_HISTORY_OPT = 'insightweb_bing_crawl_history'; // Dated per-page crawl-error history snapshots (IW-07).
const INSIGHTWEB_SI_BING_AI_OPT      = 'insightweb_bing_ai_perf'; // Bing AI Performance citation/grounding rows (IW-07).
const INSIGHTWEB_SI_BING_CRAWL_MAP  = array(
	'CrawledPages'       => 'crawl-pages',
	'CrawlErrors'        => 'crawl-errors',
	'InIndex'            => 'in-index',
	'Code4xx'            => 'code-4xx',
	'Code5xx'            => 'code-5xx',
	'BlockedByRobotsTxt' => 'robots-blocked',
);

add_filter(
	'insightweb_si_sources',
	function ( $s ) {
		if ( function_exists( 'insightweb_si_bing_on' ) && insightweb_si_bing_on() ) {
			$s['bing_crawl'] = array(
				'label' => __( 'Bing crawl (weekly)', 'insightweb' ),
				'every' => WEEK_IN_SECONDS,
			);
			$s['bing_kw']    = array(
				'label' => __( 'Bing keyword volumes (monthly)', 'insightweb' ),
				'every' => 31 * DAY_IN_SECONDS,
			);
		}
		return $s;
	}
);
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_SI_BING_CRAWL_CRON, INSIGHTWEB_SI_BING_KW_CRON, INSIGHTWEB_SI_BING_KW_MORE ) ) );

add_action(
	'init',
	function () {
		if ( get_option( 'insightweb_off' ) ) {
			return;
		}
		$tz = wp_timezone();
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_BING_CRAWL_CRON ) ) {
			wp_schedule_event( ( new DateTimeImmutable( 'next monday 06:45', $tz ) )->getTimestamp(), 'weekly', INSIGHTWEB_SI_BING_CRAWL_CRON );
		}
		if ( ! wp_next_scheduled( INSIGHTWEB_SI_BING_KW_CRON ) ) {
			wp_schedule_single_event( ( new DateTimeImmutable( 'first day of next month 07:00', $tz ) )->getTimestamp(), INSIGHTWEB_SI_BING_KW_CRON ); // Booked again after each run: WordPress has no monthly recurrence.
		}
	}
);

/**
 * The weekly crawl run.
 *
 * @param bool $dry Read, do not write.
 */
function insightweb_si_bing_crawl_run( bool $dry = false ): array {
	return insightweb_si_run_guard( 'bing_crawl', 'insightweb_si_bing_crawl_run_unguarded', $dry );
}

/**
 * The run itself; insightweb_si_bing_crawl_run() calls it so a PHP error closes the run.
 *
 * @param bool $dry See above.
 */
function insightweb_si_bing_crawl_run_unguarded( bool $dry = false ): array {
	if ( get_option( 'insightweb_off' ) || ! insightweb_si_ready() || ! function_exists( 'insightweb_si_bing_on' ) || ! insightweb_si_bing_on() ) {
		return array( 'off' => true );
	}
	if ( ! $dry ) {
		insightweb_si_run_start( 'bing_crawl' );
	}
	$stats = insightweb_si_bing_call( 'GetCrawlStats' );
	if ( is_wp_error( $stats ) ) {
		if ( ! $dry ) {
			insightweb_si_run_fail( 'bing_crawl', $stats->get_error_message() );
		}
		return array( 'error' => $stats->get_error_message() );
	}
	$issues = insightweb_si_bing_call( 'GetCrawlIssues' );
	$rows   = 0;
	$up_to  = '';
	$keep   = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-' . ( insightweb_si_bing_days() ) . ' days' )->format( 'Y-m-d' );
	foreach ( (array) $stats as $r ) {
		$d = insightweb_si_bing_date( (string) ( $r['Date'] ?? '' ) );
		if ( '' === $d || $d < $keep ) {
			continue; // Days the rollup already folded into months are not stored again.
		}
		foreach ( INSIGHTWEB_SI_BING_CRAWL_MAP as $field => $metric ) {
			if ( isset( $r[ $field ] ) && ! $dry ) {
				insightweb_si_obs_put( 0, '', 'bing', $metric, 'day', $d, array( 'value' => (float) $r[ $field ] ) );
			}
		}
		++$rows;
		$up_to = max( $up_to, $d );
	}
	$issue_rows = is_wp_error( $issues ) ? array() : insightweb_si_bing_shape_crawl_issues( $issues, 50 );
	$info       = array(
		'rows'   => $rows,
		'issues' => is_wp_error( $issues ) ? null : count( (array) $issues ),
	);
	if ( '' !== $up_to ) {
		$info['up_to'] = $up_to;
	}
	if ( is_wp_error( $issues ) ) {
		$info['warnings'] = array( $issues->get_error_message() );
	}
	if ( ! $dry ) {
		if ( ! is_wp_error( $issues ) ) {
			update_option( INSIGHTWEB_SI_BING_ISSUES_OPT, $issue_rows, false );
			$hist_day = '' !== $up_to ? $up_to : gmdate( 'Y-m-d' );
			$history  = get_option( INSIGHTWEB_SI_BING_HISTORY_OPT, array() );
			update_option(
				INSIGHTWEB_SI_BING_HISTORY_OPT,
				insightweb_si_bing_append_crawl_history( is_array( $history ) ? $history : array(), $hist_day, $issue_rows, 90 ),
				false
			);
		}
		insightweb_si_run_ok( 'bing_crawl', $info );
	}
	return $info;
}

/**
 * Normalize Bing GetCrawlIssues entries into per-page rows (Bug 25). Pure: no WordPress DB/HTTP calls.
 *
 * @param mixed $raw   Decoded response from GetCrawlIssues.
 * @param int   $limit Maximum rows to keep (default 50).
 * @return array<int, array{url: string, http_code: int, issue: string, in_links: int}>
 */
function insightweb_si_bing_shape_crawl_issues( $raw, int $limit = 50 ): array {
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$url = trim( (string) ( $row['Url'] ?? $row['url'] ?? '' ) );
		if ( '' === $url || 0 !== strpos( $url, 'http' ) ) {
			continue;
		}
		$out[] = array(
			'url'       => $url,
			'http_code' => (int) ( $row['HttpCode'] ?? $row['http_code'] ?? 0 ),
			'issue'     => trim( (string) ( $row['Issues'] ?? $row['Issue'] ?? $row['issue'] ?? '' ) ),
			'in_links'  => (int) ( $row['InLinks'] ?? $row['in_links'] ?? 0 ),
		);
		if ( count( $out ) >= max( 1, $limit ) ) {
			break;
		}
	}
	return $out;
}

/**
 * Append a dated per-page Bing crawl-error snapshot and prune entries older than $keep_days (IW-07). Pure.
 *
 * @param array<string, array> $history    Existing day => issue_rows map.
 * @param string               $day        Snapshot date (Y-m-d).
 * @param array                $issue_rows Normalized issue rows from insightweb_si_bing_shape_crawl_issues().
 * @param int                  $keep_days  Retention window in days (default 90).
 * @return array<string, array>
 */
function insightweb_si_bing_append_crawl_history( array $history, string $day, array $issue_rows, int $keep_days = 90 ): array {
	if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
		return $history;
	}
	$history[ $day ] = array_slice( array_values( $issue_rows ), 0, 50 );
	$cutoff          = gmdate( 'Y-m-d', strtotime( $day . ' -' . max( 1, $keep_days ) . ' days' ) );
	foreach ( array_keys( $history ) as $d ) {
		if ( ! is_string( $d ) || $d < $cutoff ) {
			unset( $history[ $d ] );
		}
	}
	krsort( $history );
	return array_slice( $history, 0, max( 1, $keep_days ), true );
}

/**
 * Normalize Bing AI Performance citation/grounding rows from API or CSV/JSON import (IW-07). Pure.
 *
 * @param mixed $raw   Raw decoded rows.
 * @param int   $limit Maximum rows to return (default 100).
 * @return array<int, array{day: string, url: string, query: string, citations: int, impressions: int}>
 */
function insightweb_si_bing_shape_ai_perf( $raw, int $limit = 100 ): array {
	if ( ! is_array( $raw ) ) {
		return array();
	}
	$out = array();
	foreach ( $raw as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$url = trim( (string) ( $row['url'] ?? $row['Url'] ?? $row['page'] ?? $row['Page'] ?? '' ) );
		$q   = trim( (string) ( $row['query'] ?? $row['Query'] ?? $row['grounding_query'] ?? '' ) );
		if ( '' === $url && '' === $q ) {
			continue;
		}
		$day = trim( (string) ( $row['day'] ?? $row['date'] ?? $row['Date'] ?? '' ) );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
			$day = gmdate( 'Y-m-d' );
		}
		$out[] = array(
			'day'         => $day,
			'url'         => $url,
			'query'       => $q,
			'citations'   => max( 0, (int) ( $row['citations'] ?? $row['Citations'] ?? $row['cite_count'] ?? 0 ) ),
			'impressions' => max( 0, (int) ( $row['impressions'] ?? $row['Impressions'] ?? 0 ) ),
		);
		if ( count( $out ) >= max( 1, $limit ) ) {
			break;
		}
	}
	return $out;
}

/**
 * Store normalized Bing AI Performance rows (non-autoloaded, capped at 500) and mirror daily
 * citation counts into obs (src='bing', metric='ai_cite') when obs storage is available (IW-07).
 *
 * @param array  $rows   Normalized or raw AI Performance rows.
 * @param string $source Label ('api' or 'import').
 * @return array{stored: int, total: int, source: string}
 */
function insightweb_si_bing_ai_perf_store( array $rows, string $source = 'import' ): array {
	$clean    = insightweb_si_bing_shape_ai_perf( $rows, 500 );
	$existing = get_option( INSIGHTWEB_SI_BING_AI_OPT, array() );
	$by_key   = array();
	if ( is_array( $existing ) ) {
		foreach ( $existing as $e ) {
			if ( is_array( $e ) ) {
				$by_key[ ( $e['day'] ?? '' ) . '|' . ( $e['url'] ?? '' ) . '|' . ( $e['query'] ?? '' ) ] = $e;
			}
		}
	}
	$stored = 0;
	foreach ( $clean as $r ) {
		$key            = $r['day'] . '|' . $r['url'] . '|' . $r['query'];
		$r['source']    = $source;
		$by_key[ $key ] = $r;
		++$stored;
		if ( function_exists( 'insightweb_si_obs_put' ) && $r['citations'] > 0 ) {
			insightweb_si_obs_put( 0, $r['url'], 'bing', 'ai_cite', 'day', $r['day'], array( 'value' => (float) $r['citations'], 'txt' => $r['query'] ) );
		}
	}
	$merged = array_values( $by_key );
	usort( $merged, fn( $a, $b ) => strcmp( (string) ( $b['day'] ?? '' ), (string) ( $a['day'] ?? '' ) ) );
	$merged = array_slice( $merged, 0, 500 );
	update_option( INSIGHTWEB_SI_BING_AI_OPT, $merged, false );
	return array(
		'stored' => $stored,
		'total'  => count( $merged ),
		'source' => $source,
	);
}
add_action( INSIGHTWEB_SI_BING_CRAWL_CRON, fn() => insightweb_si_bing_crawl_run() );

/**
 * The market Bing keyword stats are asked for: country and language. Default: the site language (WordPress locale, such
 * as en_GB gives gb and en-GB; a locale with no country gives us and en-US). A site says otherwise with the filter
 * insightweb_si_bing_kw_market, returning array( 'country' => 'gb', 'language' => 'en-GB' ); an empty or partial answer
 * keeps the default for the missing part.
 *
 * @return array{country: string, language: string}
 */
function insightweb_si_bing_kw_market(): array {
	$parts = explode( '_', (string) get_locale() );
	$lang  = strtolower( (string) ( $parts[0] ?? 'en' ) );
	$cc    = isset( $parts[1] ) && 2 === strlen( $parts[1] ) ? strtoupper( $parts[1] ) : 'US';
	$def   = array(
		'country'  => strtolower( $cc ),
		'language' => ( '' !== $lang ? $lang : 'en' ) . '-' . $cc,
	);
	$set   = apply_filters( 'insightweb_si_bing_kw_market', array() );
	$set   = is_array( $set ) ? $set : array();
	return array(
		'country'  => isset( $set['country'] ) && '' !== (string) $set['country'] ? strtolower( (string) $set['country'] ) : $def['country'],
		'language' => isset( $set['language'] ) && '' !== (string) $set['language'] ? (string) $set['language'] : $def['language'],
	);
}

/**
 * The monthly keyword-volume run for the P1 and quick-win keywords.
 *
 * @param bool $dry Read, do not write.
 */
function insightweb_si_bing_kw_run( bool $dry = false ): array {
	return insightweb_si_run_guard( 'bing_kw', 'insightweb_si_bing_kw_run_unguarded', $dry );
}

/**
 * The keyword indexes one run asks for, in order: from $offset, round to the top of the list (A18).
 *
 * @param int $count  Keywords in the list.
 * @param int $offset Where the last run started or stopped.
 * @return int[]
 */
function insightweb_si_bing_kw_order( int $count, int $offset ): array {
	if ( $count <= 0 ) {
		return array();
	}
	$start = $offset % $count;
	return array_merge( range( $start, $count - 1 ), $start > 0 ? range( 0, $start - 1 ) : array() );
}

/**
 * Where the next monthly run starts: after the keywords this run reached (A18).
 *
 * @param int $count   Keywords in the list.
 * @param int $start   Where this run started.
 * @param int $reached Keywords this run asked for.
 */
function insightweb_si_bing_kw_next_offset( int $count, int $start, int $reached ): int {
	return $count > 0 ? ( $start + $reached ) % $count : 0;
}

/**
 * Whether the time budget is used up. The clock is passed in, so the test can drive it.
 *
 * @param float $t0     Microtime when the run started.
 * @param float $now    Microtime now.
 * @param int   $budget Seconds.
 */
function insightweb_si_bing_kw_over_budget( float $t0, float $now, int $budget = INSIGHTWEB_SI_BING_KW_BUDGET ): bool {
	return $now - $t0 > $budget;
}

/**
 * This month's pass: a new month starts at zero covered.
 *
 * @param array  $pass  The stored pass: month, reached.
 * @param string $month Y-m.
 */
function insightweb_si_bing_kw_pass( array $pass, string $month ): array {
	if ( ( $pass['month'] ?? '' ) !== $month ) {
		return array(
			'month'   => $month,
			'reached' => 0,
		);
	}
	return array(
		'month'   => $month,
		'reached' => (int) ( $pass['reached'] ?? 0 ),
	);
}

/**
 * Whether the month's pass still has keywords to cover.
 *
 * @param int $count   Keywords in the list.
 * @param int $reached Keywords covered this month.
 */
function insightweb_si_bing_kw_more_left( int $count, int $reached ): bool {
	return $count > 0 && $reached < $count;
}

/**
 * The run itself; insightweb_si_bing_kw_run() calls it so a PHP error closes the run.
 *
 * @param bool $dry See above.
 */
function insightweb_si_bing_kw_run_unguarded( bool $dry = false ): array {
	if ( ! $dry ) {
		wp_clear_scheduled_hook( INSIGHTWEB_SI_BING_KW_CRON ); // The init hook books next month's run.
	}
	if ( get_option( 'insightweb_off' ) || ! insightweb_si_ready() || ! function_exists( 'insightweb_si_bing_on' ) || ! insightweb_si_bing_on() ) {
		return array( 'off' => true );
	}
	global $wpdb;
	if ( ! $dry ) {
		insightweb_si_run_start( 'bing_kw' );
	}
	$k     = insightweb_si_table( 'keywords' );
	$o     = insightweb_si_table( 'obs' );
	$quick = insightweb_si_view_sql( 'quick' );
	$p1    = insightweb_si_view_sql( 'p1' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $p1 and $quick are the fixed view conditions of insightweb_si_view_sql(); the table is %i.
	$kws  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, label FROM %i WHERE ( {$p1} OR {$quick} ) AND label NOT LIKE %s ORDER BY impr28 DESC LIMIT %d", $k, '%' . $wpdb->esc_like( '{' ) . '%', INSIGHTWEB_SI_BING_KW ) );
	if ( '' !== (string) $wpdb->last_error ) {
		// The list was not read: the run is closed as failed, not as OK with 0 keywords.
		if ( ! $dry ) {
			insightweb_si_run_fail( 'bing_kw', (string) $wpdb->last_error );
		}
		return array( 'rows' => 0 );
	}
	$rows    = 0;
	$fail    = array();
	$cut     = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-84 days' )->format( 'Y-m-d' );
	$market  = insightweb_si_bing_kw_market();
	$count   = count( $kws );
	$start   = (int) get_option( INSIGHTWEB_SI_BING_KW_NEXT, 0 );
	$pass    = insightweb_si_bing_kw_pass( (array) get_option( INSIGHTWEB_SI_BING_KW_PASS, array() ), wp_date( 'Y-m' ) );
	if ( ! $dry && ! insightweb_si_bing_kw_more_left( $count, $pass['reached'] ) ) {
		// The month's list is covered: no second pass in the same month (A18).
		insightweb_si_run_ok( 'bing_kw', array( 'rows' => 0, 'keywords' => $count, 'left' => 0, 'covered' => true, 'warnings' => array() ) ); // covered: not asked, so not a zero
		return array( 'rows' => 0 );
	}
	$reached = 0;
	$stopped = false;
	$t0      = microtime( true );
	foreach ( insightweb_si_bing_kw_order( $count, $start ) as $idx ) {
		if ( insightweb_si_bing_kw_over_budget( $t0, microtime( true ) ) ) {
			$stopped = true; // Out of time: the rest is asked for in a follow-up step from here (A18).
			break;
		}
		$kw = $kws[ $idx ];
		++$reached;
		try {
			$r = insightweb_si_bing_call(
				'GetKeywordStats',
				array(
					'q'        => (string) $kw->label,
					'country'  => $market['country'],
					'language' => $market['language'],
				)
			);
		} catch ( Throwable $e ) {
			$r = new WP_Error( 'bing_kw', $e->getMessage() ); // One failed call does not end the run unclosed (A18).
		}
		if ( is_wp_error( $r ) ) {
			$fail[] = $kw->label . ': ' . $r->get_error_message();
			if ( count( $fail ) >= 3 ) {
				break; // Bing refuses: stop for this month.
			}
			continue;
		}
		foreach ( (array) $r as $w ) {
			$d = insightweb_si_bing_date( (string) ( $w['Date'] ?? '' ) );
			if ( '' === $d || $d < $cut ) {
				continue;
			}
			if ( ! $dry ) {
				insightweb_si_obs_put(
					(int) $kw->id,
					'',
					'bing',
					'kw-volume',
					'week',
					$d,
					array(
						'value' => (float) ( $w['Impressions'] ?? 0 ),
						'txt'   => (string) (int) ( $w['BroadImpressions'] ?? 0 ),
					)
				);
			}
			++$rows;
		}
	}
	if ( $dry ) {
		return array(
			'keywords' => count( $kws ),
			'rows'     => $rows,
			'warnings' => $fail,
		);
	}
	// The next step starts where this one stopped (A18); the pass counts what it covered this month.
	update_option( INSIGHTWEB_SI_BING_KW_NEXT, insightweb_si_bing_kw_next_offset( $count, $start, $reached ), false );
	$pass['reached'] += $reached;
	update_option( INSIGHTWEB_SI_BING_KW_PASS, $pass, false );
	if ( $stopped && insightweb_si_bing_kw_more_left( $count, $pass['reached'] ) && ! wp_next_scheduled( INSIGHTWEB_SI_BING_KW_MORE ) ) {
		wp_schedule_single_event( time() + INSIGHTWEB_SI_BING_KW_STEP, INSIGHTWEB_SI_BING_KW_MORE ); // A follow-up step, 5 minutes on (A18).
	}
	// Only the last 12 weeks of volumes are kept.
	$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE src = 'bing' AND metric = 'kw-volume' AND period = 'week' AND d < %s", $o, $cut ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( ! $rows && $fail ) {
		insightweb_si_run_fail( 'bing_kw', (string) $fail[0] );
	} else {
		insightweb_si_run_ok(
			'bing_kw',
			array(
				'rows'     => $rows,
				'keywords' => count( $kws ),
				'left'     => max( 0, $count - $pass['reached'] ), // not yet covered this month: the follow-up steps ask for them
				'warnings' => $fail,
			)
		);
	}
	return array( 'rows' => $rows );
}
add_action( INSIGHTWEB_SI_BING_KW_CRON, fn() => insightweb_si_bing_kw_run() );
add_action( INSIGHTWEB_SI_BING_KW_MORE, fn() => insightweb_si_bing_kw_run() ); // A follow-up step (A18).

