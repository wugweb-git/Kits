<?php
/**
 * Search Console through Site Kit, stored by calendar day (plan §5.1).
 *
 * - One request per day and dimension set: date (site total), date + query, date + query + page. Each stays under the
 *   5,000-row limit; a day that still returns 5,000 rows is marked truncated in the run log and on the screen.
 * - The last 4 days are fetched again every morning (Google finalises data 2–3 days late) and replace what was stored.
 * - A backfill walks back to 90 days, 15 days per run, so 28-day comparisons work from the first week.
 * - Fetch first, then replace: a failed day keeps its stored rows.
 * - Over 5,000 rows: Site Kit does not pass Google's startRow, so query + page rows of such a day are fetched again
 *   page by page (its only filter), for up to 50 pages with the most impressions. The day stays marked truncated only
 *   while pages with impressions are left over, or a single page still returns 5,000 rows. The query-only list (q)
 *   cannot be split this way; its missing tail is the rarest searches, and their records still come from the split.
 *
 * Rows in obs: src gsc, period day; metric total (kw 0), q (query, page ''), qp (query + page), p (page, kw 0: the
 * page's full figures, including the searches Google hides, which qp rows leave out).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/../functions/gsc-paging.php'; // B11: the paged read of the service account's country reports

const INSIGHTWEB_SI_GSC_LIMIT    = 5000;
const INSIGHTWEB_SI_GSC_REFETCH  = 4;
const INSIGHTWEB_SI_GSC_BACKFILL = 90;
const INSIGHTWEB_SI_GSC_PER_RUN  = 15;
const INSIGHTWEB_SI_GSC_BUDGET   = 50; // Seconds per run: stop before a host time limit, so the run is always logged.
const INSIGHTWEB_SI_GSC_SPLIT    = 50; // Pages fetched one by one on a day whose query + page rows hit the limit.

/**
 * Rows of one searchanalytics request through Site Kit's module, as plain arrays: keys, clicks, impressions, position.
 * $url limits the rows to one page (Site Kit's only filter; it does not pass startRow, so this is how a day over the
 * 5,000-row limit is split).
 *
 * @param object $module Site Kit's Search Console module.
 * @param array  $dims   Dimensions.
 * @param string $start  First date (Y-m-d).
 * @param string $end    Last date (Y-m-d).
 * @param string $url    Only this page (full URL), or '' for the whole site.
 * @param int    $start_row First row of the page (0 sends no startRow: the request is the same as before paging).
 * @param int    $limit     Rows asked for (default: the single-request limit).
 * @return array|WP_Error
 */
function insightweb_si_gsc_query( $module, array $dims, string $start, string $end, string $url = '', int $start_row = 0, int $limit = INSIGHTWEB_SI_GSC_LIMIT ) {
	$args = array(
		'dimensions' => $dims,
		'startDate'  => $start,
		'endDate'    => $end,
		'limit'      => $limit,
	);
	if ( '' !== $url ) {
		$args['url'] = $url;
	}
	if ( $start_row > 0 ) {
		$args['startRow'] = $start_row;
	}
	try {
		$r = $module->get_data( 'searchanalytics', $args );
	} catch ( Throwable $e ) {
		return new WP_Error( 'insightweb_gsc', $e->getMessage() );
	}
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$rows = array();
	foreach ( (array) $r as $row ) {
		if ( is_object( $row ) && method_exists( $row, 'getKeys' ) ) {
			$rows[] = array( (array) $row->getKeys(), (int) $row->getClicks(), (int) $row->getImpressions(), (float) $row->getPosition() );
		} elseif ( is_array( $row ) ) {
			$rows[] = array( (array) ( $row['keys'] ?? array() ), (int) ( $row['clicks'] ?? 0 ), (int) ( $row['impressions'] ?? 0 ), (float) ( $row['position'] ?? 0 ) );
		}
	}
	return $rows;
}

/**
 * One searchanalytics request for one day.
 *
 * @param object $module Site Kit's Search Console module.
 * @param array  $dims   Dimensions, e.g. date + query.
 * @param string $day    Date (Y-m-d).
 * @param string $url    Only this page (full URL), or '' for the whole site.
 * @return array|WP_Error Rows as [keys, clicks, impressions, position].
 */
function insightweb_si_gsc_rows( $module, array $dims, string $day, string $url = '' ) {
	return insightweb_si_gsc_query( $module, $dims, $day, $day, $url );
}

/**
 * Rows of one page of a service-account searchanalytics request (B11), as plain arrays like insightweb_si_gsc_query().
 * Site Kit's reader does not page and stays as it is.
 *
 * @param object $module Service account module (InsightWeb_Google_SA).
 * @param array  $dims   Dimensions.
 * @param string $day    Date (Y-m-d), read as one day.
 * @param float  $until  Time after which no further page starts (microtime), 0 for no limit.
 * @return array{rows: array, pages: int, truncated: bool, error: string}|WP_Error WP_Error when the first page failed.
 */
function insightweb_si_gsc_rows_paged( $module, array $dims, string $day, float $until ) {
	$fetch = function ( int $start, int $limit ) use ( $module, $dims, $day ) {
		$rows = insightweb_si_gsc_query( $module, $dims, $day, $day, '', $start, $limit ); // the same query and row shape as the single request
		return is_wp_error( $rows ) ? $rows->get_error_message() : $rows;
	};
	// The same clock the Discover reader uses; a filter lets the tests drive time by hand.
	$clock    = apply_filters( 'insightweb_si_types_clock', 'microtime' );
	$deadline = $until > 0 ? $until : INF;
	$res      = insightweb_gsc_page_loop( $fetch, $clock, $deadline );
	if ( 0 === $res['pages'] && '' !== $res['error'] ) {
		return new WP_Error( 'insightweb_gsc', $res['error'] ); // nothing read: the report counts as failed, its stored rows stay
	}
	return $res;
}

/**
 * Query + page rows of a day over the row limit, fetched again page by page for the pages with the most impressions.
 *
 * @param object $module Site Kit's Search Console module.
 * @param string $day    Date (Y-m-d).
 * @param array  $qp     The truncated query + page rows.
 * @param array  $pages  The day's page rows (date + page), for the page list and its order.
 * @param float  $until  Stop starting new page calls after this time (microtime), 0 for no limit.
 * @return array array{rows: array, pages: int, left: int, full: bool, error: string} rows replaces $qp; left counts pages
 *                with impressions not fetched one by one; full is true when a single page also hit the limit; error is the
 *                first page's problem, '' when every page asked loaded.
 */
function insightweb_si_gsc_split_qp( $module, string $day, array $qp, array $pages, float $until = 0 ) {
	usort( $pages, fn( $a, $b ) => $b[2] <=> $a[2] );
	$pages = array_values( array_filter( $pages, fn( $r ) => $r[2] > 0 && '' !== (string) ( $r[0][1] ?? '' ) ) );
	$split = array();
	$rows  = array();
	$full  = false;
	$error = '';
	foreach ( array_slice( $pages, 0, INSIGHTWEB_SI_GSC_SPLIT ) as $p ) {
		if ( $until && microtime( true ) > $until ) {
			break; // Out of time: the pages left keep the first request's rows, and the day stays marked truncated.
		}
		$url = (string) $p[0][1];
		$got = insightweb_si_gsc_rows( $module, array( 'date', 'query' ), $day, $url );
		if ( is_wp_error( $got ) ) {
			// One page that fails keeps the first request's rows for it; the other pages are still fetched (11 Dec 2026).
			$error = $error ?: $got->get_error_message();
			continue;
		}
		$full          = $full || count( $got ) >= INSIGHTWEB_SI_GSC_LIMIT;
		$split[ $url ] = true;
		foreach ( $got as $r ) {
			$rows[] = array( array( $r[0][0] ?? $day, (string) ( $r[0][1] ?? '' ), $url ), $r[1], $r[2], $r[3] );
		}
	}
	foreach ( $qp as $r ) {
		if ( ! isset( $split[ (string) ( $r[0][2] ?? '' ) ] ) ) {
			$rows[] = $r; // Pages not fetched one by one keep the rows of the first request.
		}
	}
	return array(
		'rows'  => $rows,
		'pages' => count( $split ),
		'left'  => max( 0, count( $pages ) - count( $split ) ),
		'full'  => $full,
		'error' => $error,
	);
}

/**
 * Normalize Google Search Console brandedClassification rows (B11 official API dimension). Pure.
 * Only BRANDED and NON_BRANDED keys are accepted; unknown/malformed rows are ignored.
 *
 * @param mixed $rows API response rows (objects or arrays with keys, clicks, impressions).
 * @return array<string, array{clicks: int, impressions: int}>
 */
function insightweb_si_gsc_shape_branded( $rows ): array {
	$out = array();
	if ( ! is_array( $rows ) ) {
		return $out;
	}
	foreach ( $rows as $row ) {
		$r    = is_object( $row ) ? (array) $row : ( is_array( $row ) ? $row : array() );
		$keys = (array) ( $r['keys'] ?? array() );
		$cls  = strtoupper( trim( (string) ( $keys[0] ?? '' ) ) );
		if ( 'BRANDED' !== $cls && 'NON_BRANDED' !== $cls ) {
			continue;
		}
		$out[ $cls ] = array(
			'clicks'      => (int) ( $out[ $cls ]['clicks'] ?? 0 ) + (int) ( $r['clicks'] ?? 0 ),
			'impressions' => (int) ( $out[ $cls ]['impressions'] ?? 0 ) + (int) ( $r['impressions'] ?? 0 ),
		);
	}
	return $out;
}

/**
 * Query Search Console branded vs non-branded totals through the service account (B11).
 * Official API rule: brandedClassification cannot be combined with a query filter in the same request.
 * Does NOT modify the Site Kit reader path. Ineligible properties return WP_Error cleanly.
 *
 * @param object $module InsightWeb_Google_SA instance.
 * @param string $start  Start date (Y-m-d).
 * @param string $end    End date (Y-m-d).
 * @return array<string, array{clicks: int, impressions: int}>|WP_Error
 */
function insightweb_si_gsc_sa_branded_query( $module, string $start, string $end ) {
	if ( ! is_object( $module ) || ! method_exists( $module, 'get_data' ) ) {
		return new WP_Error( 'insightweb_gsc_branded', __( 'Service account Search Console client is not available.', 'insightweb' ) );
	}
	$args = array(
		'startDate'  => $start,
		'endDate'    => $end,
		'dimensions' => array( 'brandedClassification' ),
		'rowLimit'   => 10,
	);
	$res  = $module->get_data( 'searchanalytics', $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	return insightweb_si_gsc_shape_branded( $res );
}

/** Option storing the latest B11 brandedClassification summary (non-autoloaded). */
const INSIGHTWEB_SI_GSC_BRANDED_OPT = 'insightweb_gsc_branded';

/**
 * Persist normalized B11 brandedClassification totals (non-autoloaded).
 *
 * @param array  $data  Output of insightweb_si_gsc_shape_branded().
 * @param string $start Start date (Y-m-d).
 * @param string $end   End date (Y-m-d).
 */
function insightweb_si_gsc_store_branded( array $data, string $start, string $end ): bool {
	$payload = array(
		'start'      => $start,
		'end'        => $end,
		'updated_at' => gmdate( 'c' ),
		'totals'     => $data,
	);
	return (bool) update_option( INSIGHTWEB_SI_GSC_BRANDED_OPT, $payload, false );
}

/**
 * Read the latest stored B11 brandedClassification summary.
 *
 * @return array{start: string, end: string, updated_at: string, totals: array}
 */
function insightweb_si_gsc_get_branded(): array {
	$raw = get_option( INSIGHTWEB_SI_GSC_BRANDED_OPT, array() );
	if ( ! is_array( $raw ) ) {
		$raw = array();
	}
	return array(
		'start'      => (string) ( $raw['start'] ?? '' ),
		'end'        => (string) ( $raw['end'] ?? '' ),
		'updated_at' => (string) ( $raw['updated_at'] ?? '' ),
		'totals'     => is_array( $raw['totals'] ?? null ) ? $raw['totals'] : array(),
	);
}

/**
 * Daily B11 brandedClassification reader (scheduled cron).
 * Uses the Google Search Console service-account path; skips cleanly when not configured.
 *
 * @param bool $dry_run When true, performs zero HTTP calls and zero DB writes.
 * @return array{ok: bool, skipped?: bool, reason?: string, stored?: bool, start?: string, end?: string}
 */
function insightweb_si_gsc_branded_cron( bool $dry_run = false ): array {
	if ( ! class_exists( 'InsightWeb_Google_SA' ) ) {
		return array( 'ok' => false, 'skipped' => true, 'reason' => 'sa_class_missing' );
	}
	$end   = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS );
	$start = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
	if ( $dry_run ) {
		return array( 'ok' => true, 'skipped' => true, 'reason' => 'dry_run', 'start' => $start, 'end' => $end );
	}
	$sa = new InsightWeb_Google_SA( 'search-console' );
	if ( method_exists( $sa, 'is_ready' ) && ! $sa->is_ready() ) {
		return array( 'ok' => false, 'skipped' => true, 'reason' => 'sa_not_ready' );
	}
	$res = insightweb_si_gsc_sa_branded_query( $sa, $start, $end );
	if ( is_wp_error( $res ) ) {
		return array( 'ok' => false, 'reason' => $res->get_error_message() );
	}
	$stored = insightweb_si_gsc_store_branded( $res, $start, $end );
	return array( 'ok' => true, 'stored' => $stored, 'start' => $start, 'end' => $end );
}

if ( function_exists( 'add_action' ) ) {
	add_action( 'insightweb_gsc_branded_daily', 'insightweb_si_gsc_branded_cron' );
	add_action(
		'init',
		function () {
			if ( function_exists( 'wp_next_scheduled' ) && function_exists( 'wp_schedule_event' ) && ! wp_next_scheduled( 'insightweb_gsc_branded_daily' ) ) {
				wp_schedule_event( time() + 900, 'daily', 'insightweb_gsc_branded_daily' );
			}
		}
	);
}

/**
 * Fetch one day: site total, queries, queries by page.
 *
 * @param object $module Site Kit's Search Console module.
 * @param string $day    Date (Y-m-d).
 * @param float  $until  Time (microtime) after which no more per-page calls start; 0 for no limit.
 * @return array|WP_Error array{total: array, q: array, qp: array, truncated: string[]}
 */
function insightweb_si_gsc_fetch_day( $module, string $day, float $until = 0 ) {
	$out = array(
		'truncated'         => array(),
		'country_truncated' => array(), // country reports cut short by the page cap, the clock or an error (B11)
		'failed'            => array(), // report => its problem, for a report that did not load (the day keeps the others)
	);
	$sa = $module instanceof InsightWeb_Google_SA;
	foreach ( array(
		'total' => array( 'date' ),
		'q'     => array( 'date', 'query' ),
		'qp'    => array( 'date', 'query', 'page' ),
		'p'     => array( 'date', 'page' ),
		'c'     => array( 'date', 'country' ), // the Dashboard by country (country.php); Site Kit has no country filter but passes dimensions through
		'cp'    => array( 'date', 'country', 'page' ), // pages by country
		'cq'    => array( 'date', 'country', 'query' ), // searches by country
	) as $key => $dims ) {
		$paged = null;
		if ( $sa && in_array( $key, array( 'c', 'cp', 'cq' ), true ) ) {
			$paged = insightweb_si_gsc_rows_paged( $module, $dims, $day, $until );
			$rows  = is_wp_error( $paged ) ? $paged : $paged['rows'];
		} else {
			$rows = insightweb_si_gsc_rows( $module, $dims, $day );
		}
		// Only the country totals can be cut short: cp and cq keep their 500 most-shown rows by design and are never marked truncated.
		if ( is_array( $paged ) && $paged['truncated'] && 'c' === $key ) {
			$out['country_truncated'][] = $key;
		}
		if ( is_wp_error( $rows ) ) {
			// A report that fails is left out of the day's store (its stored rows stay); the other reports are still kept.
			$out['failed'][ $key ] = $rows->get_error_message();
			$out[ $key ]           = array();
			continue;
		}
		if ( count( $rows ) >= INSIGHTWEB_SI_GSC_LIMIT && ! in_array( $key, array( 'cp', 'cq' ), true ) ) {
			$out['truncated'][] = $key; // the country detail keeps only its most-shown rows anyway, so it is never "truncated"
		}
		$out[ $key ] = $rows;
	}
	if ( in_array( 'qp', $out['truncated'], true ) ) {
		$split = insightweb_si_gsc_split_qp( $module, $day, $out['qp'], $out['p'], $until );
		$out['qp']    = $split['rows'];
		$out['split'] = $split['pages'];
		if ( ! empty( $split['error'] ) ) {
			$out['failed']['qp-split'] = $split['error']; // the pages that did load are kept; the rest keep the first request's rows
		}
		if ( ! $split['left'] && ! $split['full'] && empty( $split['error'] ) ) {
			$out['truncated'] = array_values( array_diff( $out['truncated'], array( 'qp' ) ) );
		}
	}
	if ( count( array_diff_key( $out['failed'], array( 'qp-split' => true ) ) ) >= 7 ) {
		return new WP_Error( 'insightweb_gsc', reset( $out['failed'] ) ); // every report failed: nothing to keep
	}
	return $out;
}

/**
 * The country detail rows of one day (pages and searches by country) ready to store.
 *
 * @param array $data What insightweb_si_gsc_fetch_day() returned.
 * @param array $ids  Normalised query => keyword id, from the day's stored searches.
 * @return array[]
 */
function insightweb_si_gsc_country_detail_rows( array $data, array $ids ): array {
	if ( ! function_exists( 'insightweb_country_page_store_rows' ) ) {
		return array();
	}
	return array_merge(
		insightweb_country_page_store_rows( (array) ( $data['cp'] ?? array() ), 'insightweb_si_path' ),
		insightweb_country_query_store_rows( (array) ( $data['cq'] ?? array() ), fn( string $q ) => (int) ( $ids[ insightweb_si_norm( $q ) ] ?? 0 ) )
	);
}

/**
 * Replace the stored rows of one day with $data. Queries become keyword records (role Searched).
 *
 * @param string $day  Date (Y-m-d).
 * @param array  $data What insightweb_si_gsc_fetch_day() returned.
 * The delete and the inserts run in one transaction: if any write fails, the day's earlier rows stay.
 *
 * @return int|WP_Error Rows written, or why the day was not replaced.
 */
function insightweb_si_gsc_store_day( string $day, array $data ) {
	$labels = array();
	foreach ( array( 'q', 'qp' ) as $key ) {
		foreach ( $data[ $key ] as $r ) {
			$labels[] = (string) ( $r[0][1] ?? '' );
		}
	}
	$ids  = insightweb_si_kw_ids( array_unique( $labels ), INSIGHTWEB_SI_ROLE_SEARCHED );
	$vals = array();
	foreach ( $data['total'] as $r ) {
		$vals[] = array( 0, '', 'total', $r[1], $r[2], $r[3] );
	}
	foreach ( function_exists( 'insightweb_country_store_rows' ) ? insightweb_country_store_rows( (array) ( $data['c'] ?? array() ) ) : array() as $cv ) {
		$vals[] = $cv;
	}
	foreach ( insightweb_si_gsc_country_detail_rows( $data, $ids ) as $cv ) {
		$vals[] = $cv;
	}
	foreach ( (array) ( $data['p'] ?? array() ) as $r ) {
		$page = insightweb_si_page_key( (string) ( $r[0][1] ?? '' ) );
		if ( '' !== $page ) {
			$vals[] = array( 0, $page, 'p', $r[1], $r[2], $r[3] );
		}
	}
	foreach ( array( 'q', 'qp' ) as $key ) {
		foreach ( $data[ $key ] as $r ) {
			$id = $ids[ insightweb_si_norm( (string) ( $r[0][1] ?? '' ) ) ] ?? 0;
			if ( ! $id ) {
				continue;
			}
			$page   = 'qp' === $key ? insightweb_si_qp_page( (string) ( $r[0][2] ?? '' ) ) : '';
			$vals[] = array( $id, $page, $key, $r[1], $r[2], $r[3] );
		}
	}
	// Two queries that normalise to the same record on the same day and page are added together.
	$merged = array();
	foreach ( $vals as $v ) {
		$key = $v[0] . '|' . $v[1] . '|' . $v[2];
		if ( ! isset( $merged[ $key ] ) ) {
			$merged[ $key ] = $v;
			continue;
		}
		$m              = $merged[ $key ];
		$impr           = $m[4] + $v[4];
		$merged[ $key ] = array( $m[0], $m[1], $m[2], $m[3] + $v[3], $impr, $impr ? ( $m[5] * $m[4] + $v[5] * $v[4] ) / $impr : 0 );
	}
	$rows = array_map( fn( $v ) => array( $v[0], $v[1], '' === $v[1] ? '' : md5( $v[1] ), $v[2], $v[3], $v[4], $v[5] ), array_values( $merged ) );
	$kept = array_values( array_diff( array( 'total', 'q', 'qp', 'p', 'c', 'cp', 'cq' ), array_keys( (array) ( $data['failed'] ?? array() ) ) ) );
	$n    = insightweb_si_obs_replace_day( 'gsc', $day, $rows, 'day', $kept, 'gsc' ); // only the reports that loaded are replaced
	if ( is_wp_error( $n ) ) {
		/* translators: 1: date, 2: database error. */
		return new WP_Error( 'insightweb_store', sprintf( __( 'Search Console rows for %1$s could not be saved, so the earlier rows were kept: %2$s', 'insightweb' ), $day, $n->get_error_message() ) );
	}
	return $n;
}

/**
 * Days to fetch this run: the last 4 days, then up to 15 older days still missing within 90 days (or the daily-figures setting, if shorter).
 *
 * @param DateTimeImmutable|null $today   Today (site time zone); for tests.
 * @param int                    $per_run Older days per run.
 */
function insightweb_si_gsc_days( ?DateTimeImmutable $today = null, int $per_run = INSIGHTWEB_SI_GSC_PER_RUN ): array {
	$today = $today ?? new DateTimeImmutable( 'today', wp_timezone() );
	$days  = array();
	for ( $i = 1; $i <= INSIGHTWEB_SI_GSC_REFETCH; $i++ ) {
		$days[] = $today->modify( "-{$i} days" )->format( 'Y-m-d' );
	}
	$next  = (string) get_option( 'insightweb_backfill', '' ); // The next older day to backfill.
	$floor = $today->modify( '-' . min( INSIGHTWEB_SI_GSC_BACKFILL, insightweb_si_keep_days() ) . ' days' )->format( 'Y-m-d' ); // never a day already rolled up
	$from  = $next && $next < end( $days ) ? $next : $today->modify( '-' . ( INSIGHTWEB_SI_GSC_REFETCH + 1 ) . ' days' )->format( 'Y-m-d' );
	$d     = new DateTimeImmutable( $from, wp_timezone() );
	for ( $i = 0; $i < $per_run; $i++ ) {
		$day = $d->format( 'Y-m-d' );
		if ( $day < $floor ) {
			break;
		}
		$days[] = $day;
		$d      = $d->modify( '-1 day' );
	}
	return $days;
}

/**
 * The daily Search Console run. Never throws; failures go to the run log and the stored data stays.
 *
 * @param array $args days (override the day list), dry (fetch only: nothing stored).
 * @return array Report: days, rows, truncated, error, per-day row counts.
 */
function insightweb_si_gsc_run( array $args = array() ): array {
	if ( function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( 'gsc' ) && empty( $args['days'] ) ) {
		return array(
			'off'   => true,
			'error' => '',
		); // Disconnected (Settings → Connections): no read, nothing logged as a failure, stored data stays.
	}
	@set_time_limit( 600 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- long import/AI run
	$days   = $args['days'] ?? insightweb_si_gsc_days();
	$dry    = ! empty( $args['dry'] );
	$report = insightweb_si_with_module(
		'search-console',
		function ( $module ) use ( $days, $dry ) {
			$rep   = array(
				'days'       => array(),
				'rows'       => 0,
				'truncated'  => array(),
				'country_truncated' => array(), // day => the country reports cut short (B11): the run is not counted as complete
				'incomplete' => array(), // day => the reports that did not load (the rest of the day is stored)
				'error'      => '',
			);
			$start = microtime( true );
			foreach ( $days as $i => $day ) {
				if ( $i >= INSIGHTWEB_SI_GSC_REFETCH && microtime( true ) - $start > INSIGHTWEB_SI_GSC_BUDGET ) {
					$rep['stopped'] = $day; // The backfill goes on from here next run.
					break;
				}
				$data = insightweb_si_gsc_fetch_day( $module, $day, $start + INSIGHTWEB_SI_GSC_BUDGET );
				if ( is_wp_error( $data ) ) {
					/* translators: 1: date, 2: error message. */
					$rep['error'] = sprintf( __( 'Search Console could not be read for %1$s: %2$s', 'insightweb' ), $day, $data->get_error_message() );
					break;
				}
				if ( $data['truncated'] ) {
					$rep['truncated'][ $day ] = $data['truncated'];
				}
				if ( ! empty( $data['country_truncated'] ) ) {
					$rep['country_truncated'][ $day ] = $data['country_truncated'];
				}
				if ( ! empty( $data['failed'] ) ) {
					$rep['incomplete'][ $day ] = array_keys( $data['failed'] );
				}
				if ( ! empty( $data['split'] ) ) {
					$rep['split'][ $day ] = $data['split'];
				}
				$n = $dry ? count( $data['q'] ) + count( $data['qp'] ) + count( $data['total'] ) : insightweb_si_gsc_store_day( $day, $data );
				if ( is_wp_error( $n ) ) {
					$rep['error'] = $n->get_error_message();
					break;
				}
				$rep['days'][ $day ] = array(
					'q'     => count( $data['q'] ),
					'qp'    => count( $data['qp'] ),
					'p'     => count( $data['p'] ),
					'impr'  => (int) array_sum( array_column( $data['total'], 2 ) ),
					'named' => (int) array_sum( array_column( $data['q'], 2 ) ),
				);
				$rep['rows']        += $n;
				if ( ! $dry && $i >= INSIGHTWEB_SI_GSC_REFETCH ) {
					// Save the backfill position after each older day, so a run cut short still moves on.
					update_option( 'insightweb_backfill', ( new DateTimeImmutable( $day, wp_timezone() ) )->modify( '-1 day' )->format( 'Y-m-d' ), false );
				}
				if ( $dry ) {
					$rep['sample'][ $day ] = array_slice( $data['q'], 0, 5 );
				}
			}
			// Section 9.30 IW-01: persist device and searchAppearance totals for the latest fetched window.
			if ( ! $dry && empty( $rep['error'] ) && ! empty( $rep['days'] ) ) {
				$dim_days = array_keys( $rep['days'] );
				sort( $dim_days );
				$dim_start = (string) reset( $dim_days );
				$dim_end   = (string) end( $dim_days );
				$dims      = insightweb_si_gsc_fetch_dims( $module, $dim_start, $dim_end );
				if ( $dims['device'] || $dims['search_appearance'] || ! empty( $dims['device_positions'] ) ) {
					insightweb_si_gsc_store_dims( $dims['device'], $dims['search_appearance'], $dim_start, $dim_end, (array) ( $dims['device_positions'] ?? array() ) );
					$rep['dims'] = array(
						'device'            => count( $dims['device'] ),
						'search_appearance' => count( $dims['search_appearance'] ),
						'device_positions'  => count( (array) ( $dims['device_positions'] ?? array() ) ),
					);
				}
			}
			return $rep;
		}
	);
	if ( is_wp_error( $report ) ) {
		// Site Kit can't be used: read the same days from Rank Math Analytics when it has them (rankmath.php).
		$backup = insightweb_si_rankmath_gsc_run( $days, $dry, $report->get_error_message() );
		if ( null !== $backup ) {
			return $backup;
		}
		if ( ! $dry ) {
			insightweb_si_run_fail( 'gsc', $report->get_error_message() );
		}
		return array( 'error' => $report->get_error_message() );
	}
	if ( ! $dry ) {
		$done = array_keys( $report['days'] );
		if ( $report['error'] ) {
			insightweb_si_run_fail( 'gsc', $report['error'] );
		} elseif ( $report['incomplete'] ) {
			// The good reports are stored; the card shows the problem until a later run loads those days in full.
			$first = (string) array_key_first( $report['incomplete'] );
			/* translators: 1: number of days, 2: first date, 3: the reports that did not load, e.g. "total, qp". */
			insightweb_si_run_fail( 'gsc', sprintf( __( 'Search Console did not load some reports for %1$d day(s), from %2$s (%3$s). The other reports of those days are stored.', 'insightweb' ), count( $report['incomplete'] ), $first, implode( ', ', (array) $report['incomplete'][ $first ] ) ) );
		} elseif ( $report['country_truncated'] ) {
			// As Discover does: a day cut short is stored as read and the run is not counted as complete (freshness reads the run log).
			$first = (string) array_key_first( $report['country_truncated'] );
			/* translators: 1: number of days, 2: first date, 3: the country reports cut short, e.g. "cp, cq". */
			insightweb_si_run_fail( 'gsc', sprintf( __( 'Search Console country detail was cut short on %1$d day(s), from %2$s (%3$s): page limit, time or an error. The rows read are stored; the day is not counted as complete.', 'insightweb' ), count( $report['country_truncated'] ), $first, implode( ', ', (array) $report['country_truncated'][ $first ] ) ) );
		} else {
			insightweb_si_run_ok(
				'gsc',
				array(
					'days'      => count( $done ),
					'rows'      => $report['rows'],
					'truncated' => $report['truncated'],
					'split'     => $report['split'] ?? array(),
					'up_to'     => $done ? max( $done ) : '',
				)
			);
		}
	}
	return $report;
}

/**
 * Search Console figures per page path over the last $days days (ending yesterday), summed from the daily page rows
 * (metric p, so searches Google hides are included). For other plugins, e.g. SourceWeb's per-keyword view.
 *
 * @param string[] $paths Site paths such as /news/x/; empty for every page.
 * @param int      $days  Window length.
 * @return array<string, array{clicks: int, impr: int, pos: float|null}> path => figures.
 */
function insightweb_si_page_metrics( array $paths = array(), int $days = 28 ): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$o    = insightweb_si_table( 'obs' );
	$end  = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '-1 day' );
	$args = array( $end->modify( '-' . ( max( 1, $days ) - 1 ) . ' days' )->format( 'Y-m-d' ), $end->format( 'Y-m-d' ) );
	$in   = '';
	if ( $paths ) {
		$keys = array_map( 'md5', array_values( array_unique( array_map( 'strval', $paths ) ) ) );
		$in   = ' AND page_key IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')';
		$args = array_merge( $args, $keys );
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,PluginCheck.Security.DirectDB.UnescapedDBParameter -- $in holds only one %s per path, built above; the table is %i.
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(clicks) c, SUM(impr) i, SUM(pos * impr) / NULLIF(SUM(impr), 0) p FROM %i WHERE src = 'gsc' AND metric = 'p' AND period = 'day' AND d BETWEEN %s AND %s{$in} GROUP BY page", array_merge( array( $o ), $args ) ) );
	$out  = array();
	foreach ( (array) $rows as $r ) {
		$out[ (string) $r->page ] = array(
			'clicks' => (int) $r->c,
			'impr'   => (int) $r->i,
			'pos'    => null === $r->p ? null : round( (float) $r->p, 1 ),
		);
	}
	return $out;
}

/**
 * insightweb_si_page_metrics() for a given set of paths, asked in chunks so the IN list stays short. An empty set gives an
 * empty result (insightweb_si_page_metrics() with no paths means every page).
 *
 * @param string[] $paths Site paths.
 * @param int      $days  Days to the day before today.
 * @return array<string, array{clicks: int, impr: int, pos: float|null}>
 */
function insightweb_si_page_metrics_for( array $paths, int $days = 28 ): array {
	$out = array();
	foreach ( array_chunk( array_values( array_unique( array_map( 'strval', $paths ) ) ), 500 ) as $chunk ) {
		$out += insightweb_si_page_metrics( $chunk, $days );
	}
	return $out;
}

/** Non-autoloaded option storing GSC device and searchAppearance dimension totals (Section 9.30 IW-01). */
const INSIGHTWEB_SI_GSC_DIMS_OPT = 'insightweb_gsc_dims';

/**
 * Normalize Google Search Console device dimension rows (MOBILE, DESKTOP, TABLET). Pure.
 *
 * @param array $rows Raw Search Analytics rows with keys[0] = device.
 * @return array<string,array{clicks:int,impressions:int,position:float|null}>
 */
function insightweb_si_gsc_shape_device( $rows ): array {
	$out     = array();
	$allowed = array( 'DESKTOP', 'MOBILE', 'TABLET' );
	foreach ( (array) $rows as $r ) {
		$key = strtoupper( trim( (string) ( ( is_array( $r ) ? ( $r['keys'][0] ?? '' ) : ( $r->keys[0] ?? '' ) ) ) ) );
		if ( ! in_array( $key, $allowed, true ) ) {
			continue;
		}
		$clicks = (int) ( is_array( $r ) ? ( $r['clicks'] ?? 0 ) : ( $r->clicks ?? 0 ) );
		$impr   = (int) ( is_array( $r ) ? ( $r['impressions'] ?? 0 ) : ( $r->impressions ?? 0 ) );
		$pos    = is_array( $r ) ? ( $r['position'] ?? null ) : ( $r->position ?? null );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array( 'clicks' => 0, 'impressions' => 0, 'position' => null );
		}
		$out[ $key ]['clicks']      += $clicks;
		$out[ $key ]['impressions'] += $impr;
		if ( is_numeric( $pos ) ) {
			$out[ $key ]['position'] = round( (float) $pos, 2 );
		}
	}
	return $out;
}

/**
 * Normalize Google Search Console searchAppearance dimension rows. Pure.
 *
 * @param array $rows Raw Search Analytics rows with keys[0] = searchAppearance.
 * @return array<string,array{clicks:int,impressions:int,position:float|null}>
 */
function insightweb_si_gsc_shape_search_appearance( $rows ): array {
	$out = array();
	foreach ( (array) $rows as $r ) {
		$key = strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', (string) ( is_array( $r ) ? ( $r['keys'][0] ?? '' ) : ( $r->keys[0] ?? '' ) ) ) );
		if ( '' === $key ) {
			continue;
		}
		$clicks = (int) ( is_array( $r ) ? ( $r['clicks'] ?? 0 ) : ( $r->clicks ?? 0 ) );
		$impr   = (int) ( is_array( $r ) ? ( $r['impressions'] ?? 0 ) : ( $r->impressions ?? 0 ) );
		$pos    = is_array( $r ) ? ( $r['position'] ?? null ) : ( $r->position ?? null );
		if ( ! isset( $out[ $key ] ) ) {
			$out[ $key ] = array( 'clicks' => 0, 'impressions' => 0, 'position' => null );
		}
		$out[ $key ]['clicks']      += $clicks;
		$out[ $key ]['impressions'] += $impr;
		if ( is_numeric( $pos ) ) {
			$out[ $key ]['position'] = round( (float) $pos, 2 );
		}
	}
	return $out;
}

/**
 * Store normalized GSC device and searchAppearance totals (non-autoloaded).
 *
 * @param array  $device     Output of insightweb_si_gsc_shape_device().
 * @param array  $appearance Output of insightweb_si_gsc_shape_search_appearance().
 * @param string $start      Window start (Y-m-d).
 * @param string $end        Window end (Y-m-d).
 */
function insightweb_si_gsc_store_dims( array $device, array $appearance, string $start, string $end, array $device_positions = array() ): bool {
	return function_exists( 'update_option' )
		? (bool) update_option(
			INSIGHTWEB_SI_GSC_DIMS_OPT,
			array(
				'start'             => $start,
				'end'               => $end,
				'updated_at'        => gmdate( 'c' ),
				'device'            => $device,
				'search_appearance' => $appearance,
				'device_positions'  => array_slice( array_values( $device_positions ), 0, 500 ),
			),
			false
		)
		: false;
}

/**
 * Read stored GSC device and searchAppearance totals plus per-position device samples.
 *
 * @return array{start:string,end:string,updated_at:string,device:array,search_appearance:array,device_positions:array}
 */
function insightweb_si_gsc_get_dims(): array {
	$raw = function_exists( 'get_option' ) ? get_option( INSIGHTWEB_SI_GSC_DIMS_OPT, array() ) : array();
	if ( ! is_array( $raw ) ) {
		$raw = array();
	}
	return array(
		'start'             => (string) ( $raw['start'] ?? '' ),
		'end'               => (string) ( $raw['end'] ?? '' ),
		'updated_at'        => (string) ( $raw['updated_at'] ?? '' ),
		'device'            => is_array( $raw['device'] ?? null ) ? $raw['device'] : array(),
		'search_appearance' => is_array( $raw['search_appearance'] ?? null ) ? $raw['search_appearance'] : array(),
		'device_positions'  => is_array( $raw['device_positions'] ?? null ) ? $raw['device_positions'] : array(),
	);
}

/**
 * Shape GSC ['device', 'page'] rows into B10 per-position samples: [pos, clicks, impr, false, device]. Pure.
 *
 * @param mixed $rows  Raw Search Analytics rows with keys = [device, page].
 * @param int   $limit Maximum samples to keep (default 500).
 * @return array<int, array{0:float,1:int,2:int,3:bool,4:string}>
 */
function insightweb_si_gsc_shape_device_positions( $rows, int $limit = 500 ): array {
	$out     = array();
	$allowed = array( 'desktop', 'mobile', 'tablet' );
	foreach ( (array) $rows as $r ) {
		$keys = is_array( $r ) ? (array) ( $r['keys'] ?? array() ) : (array) ( $r->keys ?? array() );
		$dev  = strtolower( trim( (string) ( $keys[0] ?? '' ) ) );
		if ( ! in_array( $dev, $allowed, true ) ) {
			continue;
		}
		$pos = is_array( $r ) ? ( $r['position'] ?? null ) : ( $r->position ?? null );
		if ( ! is_numeric( $pos ) ) {
			continue;
		}
		$clicks = (int) ( is_array( $r ) ? ( $r['clicks'] ?? 0 ) : ( $r->clicks ?? 0 ) );
		$impr   = (int) ( is_array( $r ) ? ( $r['impressions'] ?? 0 ) : ( $r->impressions ?? 0 ) );
		if ( $impr <= 0 ) {
			continue;
		}
		$page  = trim( (string) ( $keys[1] ?? '' ) );
		$out[] = array( (float) $pos, $clicks, $impr, false, $dev, $page );
		if ( count( $out ) >= max( 1, $limit ) ) {
			break;
		}
	}
	return $out;
}

/**
 * Fetch device and searchAppearance aggregates plus per-page device position samples (IW-01 / B10).
 * Failures return empty arrays so the core daily Search Console run is never blocked.
 *
 * @param mixed  $module Search Console module or InsightWeb_Google_SA instance.
 * @param string $start  Start date (Y-m-d).
 * @param string $end    End date (Y-m-d).
 * @return array{device:array,search_appearance:array,device_positions:array}
 */
function insightweb_si_gsc_fetch_dims( $module, string $start, string $end ): array {
	$out = array(
		'device'            => array(),
		'search_appearance' => array(),
		'device_positions'  => array(),
	);
	foreach ( array(
		'device'            => array( array( 'device' ), 'insightweb_si_gsc_shape_device', 100 ),
		'search_appearance' => array( array( 'searchAppearance' ), 'insightweb_si_gsc_shape_search_appearance', 100 ),
		'device_positions'  => array( array( 'device', 'page' ), 'insightweb_si_gsc_shape_device_positions', 500 ),
	) as $key => $cfg ) {
		try {
			$rows = $module->get_data(
				'searchanalytics',
				array(
					'startDate'  => $start,
					'endDate'    => $end,
					'dimensions' => $cfg[0],
					'rowLimit'   => $cfg[2],
				)
			);
			if ( ! is_wp_error( $rows ) && is_array( $rows ) ) {
				$fn          = $cfg[1];
				$out[ $key ] = $fn( $rows );
			}
		} catch ( Throwable $e ) {
			// Dimension read is optional; keep the core daily GSC figures intact.
		}
	}
	return $out;
}
