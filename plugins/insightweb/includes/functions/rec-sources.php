<?php
/**
 * Recommendation sources: the feeds the recommendation engine reads, one per source, and the state of each source
 * (Notion "Recommendation Engine", Method: "Sources each rule uses", the six installed and connected states, and
 * "Telemetry available to recommendations").
 *
 * Each feed is a thin reader (the plugin's own tables and options, read only) and a pure shaper that takes plain arrays
 * and returns rows, so the tests in tests/rec-sources-test.php can feed the shapers directly. Every row has target (a
 * site path, a keyword or a term; null for a site-wide finding) and impr (28-day impressions, int or null when unknown),
 * plus the fields named on its feed. Nothing is fetched, written or sent here. Where the plugin does not collect a thing
 * the page names, the feed says not_available and the report lists it.
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/page-key.php'; // insightweb_si_query_keep(), the one digits rule (also used by the stored page key).

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- read-only feeds from the plugin's own tables; table names via insightweb_si_table().

// The 28-day window every feed uses: the 28 days ending yesterday (as insightweb_si_page_metrics()). recommendation-log.php
// defines the same constant and loads first; define it here only when nothing has, so this file also works alone.
if ( ! defined( 'INSIGHTWEB_REC_WINDOW_DAYS' ) ) {
	define( 'INSIGHTWEB_REC_WINDOW_DAYS', 28 );
}
const INSIGHTWEB_REC_CLARITY_DAYS = 3;  // A page flagged on this many days in the window is a page-quality item.
require_once __DIR__ . '/volume.php'; // insightweb_si_volume_28d(): the one volume rule for gaps and scores (Keyword Rank F5).
const INSIGHTWEB_REC_CRAWL_STALE  = 8;  // The inside crawler check is weekly; a run older than this is late.

/**
 * The 28-day window: from 27 days before yesterday to yesterday, as dates (Y-m-d).
 *
 * @param string $today Today (Y-m-d) in the site's day.
 * @return array{from: string, to: string}
 */
const INSIGHTWEB_REC_WINDOW_LAG = 3; // Days Search Console has not finalised at the window's end (B1-G6); the same lag as the check.

function insightweb_rec_window( string $today ): array {
	$to   = ( new DateTimeImmutable( $today ) )->modify( '-' . INSIGHTWEB_REC_WINDOW_LAG . ' days' );
	$from = $to->modify( '-' . ( INSIGHTWEB_REC_WINDOW_DAYS - 1 ) . ' days' );
	return array(
		'from' => $from->format( 'Y-m-d' ),
		'to'   => $to->format( 'Y-m-d' ),
	);
}

/** Today in the site's day (Y-m-d). */
function insightweb_rec_today(): string {
	$tz = function_exists( 'wp_timezone' ) ? wp_timezone() : new DateTimeZone( 'UTC' );
	return ( new DateTimeImmutable( 'today', $tz ) )->format( 'Y-m-d' );
}

/**
 * The query a page keeps: only the plain-permalink keys, ?p= and ?page_id=, with a numeric value. Tracking, search and
 * any other parameter is dropped (pure).
 *
 * @param string $query A query string, without the question mark.
 */
function insightweb_rec_keep_query( string $query ): string {
	return insightweb_si_query_keep( $query ); // the one rule for the page key (keyword-sync.php).
}

/**
 * The path of a page address, with the query only where the address is a plain-permalink page (?p=, ?page_id=); the
 * fragment and any tracking parameter are cut, and '/' is returned when there is no path.
 *
 * @param string $url Full address or path.
 */
function insightweb_rec_path( string $url ): string {
	$path = (string) parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- a plain path read, no network.
	$keep = insightweb_rec_keep_query( (string) parse_url( $url, PHP_URL_QUERY ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- as above.
	$path = '' === $path ? '/' : $path;
	return '' === $keep ? $path : $path . '?' . $keep;
}

/* ---------- Source states ---------- */

/**
 * The state of one source and whether it is fresh, from facts the reader gathered (pure).
 *
 * States: not_installed, off, not_connected, failed (the last run failed, or stored no rows for a week), no_data (never
 * stored rows), or ok. Fresh follows Site Health's "sources fresh" test: false when the source failed or is late.
 * A source in one of the first three states is not run, so it is fresh and its inputs are not applicable.
 *
 * @param array $f Keys: installed, off, connected, problem (string), dry_days (int), has_rows (bool), late (bool).
 * @return array{state: string, fresh: bool}
 */
function insightweb_rec_source_state( array $f ): array {
	$f += array(
		'installed' => true,
		'off'       => false,
		'connected' => true,
		'problem'   => '',
		'dry_days'  => 0,
		'has_rows'  => true,
		'late'      => false,
	);
	if ( ! $f['installed'] ) {
		return array(
			'state' => 'not_installed',
			'fresh' => true,
		);
	}
	if ( $f['off'] ) {
		return array(
			'state' => 'off',
			'fresh' => true,
		);
	}
	if ( ! $f['connected'] ) {
		return array(
			'state' => 'not_connected',
			'fresh' => true,
		);
	}
	if ( '' !== (string) $f['problem'] || (int) $f['dry_days'] > 0 ) {
		return array(
			'state' => 'failed',
			'fresh' => false,
		);
	}
	return array(
		'state' => $f['has_rows'] ? 'ok' : 'no_data',
		'fresh' => ! $f['late'],
	);
}

/**
 * Run-log facts for one source key (the same Site Health reads): a problem, the dry days and whether it is late.
 *
 * @param string $key Run-log key (gsc, inspect, psi, clarity, bing, bing_crawl, bing_kw, rising_*, crawl-in ...).
 * @return array{problem: string, dry_days: int, late: bool}
 */
function insightweb_rec_run_facts( string $key ): array {
	$out = array(
		'problem'  => '',
		'dry_days' => 0,
		'late'     => false,
	);
	if ( function_exists( 'insightweb_si_run_problem' ) ) {
		$out['problem'] = insightweb_si_run_problem( $key );
	}
	if ( function_exists( 'insightweb_si_rows_dry_days' ) ) {
		$out['dry_days'] = insightweb_si_rows_dry_days( $key );
	}
	if ( function_exists( 'insightweb_si_stale' ) ) {
		$out['late'] = insightweb_si_stale( $key );
	}
	return $out;
}

/**
 * Whether a source's last good run came on or after the first day of the run's window (F10, second reading). A flag-only
 * source stores a row only when something is flagged, so a good run that stored none has measured a zero: it counts as data.
 * The run log keeps only the last good run's time, so that time is what is read; a run after the window's end still counts,
 * since it shows the source is working.
 *
 * @param int                             $ok     The last good run (unix time), 0 when none.
 * @param array{from: string, to: string} $window The run window.
 * @param DateTimeZone|null               $tz     The site's time zone; UTC when null.
 */
function insightweb_rec_good_run_in_window( int $ok, array $window, ?DateTimeZone $tz = null ): bool {
	if ( $ok <= 0 ) {
		return false;
	}
	$start = ( new DateTimeImmutable( $window['from'] . ' 00:00:00', $tz ?? new DateTimeZone( 'UTC' ) ) )->getTimestamp();
	return $ok >= $start;
}

/**
 * Whether a source has data for the run (F10): rows inside the window or, for a flag-only source, a good run inside it. With
 * no window (score inputs) only the rows count, as before.
 *
 * @param string     $src       Source for insightweb_rec_has_obs().
 * @param string     $metric    Metric for insightweb_rec_has_obs().
 * @param string     $run_key   The run-log key of the source (clarity, psi, bing_crawl ...).
 * @param array|null $window    Run window, or null.
 * @param string     $date      Date column, as insightweb_rec_has_obs().
 * @param bool       $flag_only True for a source that stores rows only when something is flagged.
 */
function insightweb_rec_has_data( string $src, string $metric, string $run_key, ?array $window, string $date = 'd', bool $flag_only = false ): bool {
	if ( insightweb_rec_has_obs( $src, $metric, $window, $date ) ) {
		return true;
	}
	if ( ! $flag_only || null === $window || ! function_exists( 'insightweb_si_runs' ) ) {
		return false;
	}
	$ok = (int) ( insightweb_si_runs()[ $run_key ]['ok'] ?? 0 );
	return insightweb_rec_good_run_in_window( $ok, $window, function_exists( 'wp_timezone' ) ? wp_timezone() : null );
}

/**
 * Whether the table holds at least one row of a source and metric (F10: per site and window).
 *
 * With a window (the run's, from insightweb_rec_window()), only rows dated inside it count: a source whose rows are all
 * before the window has no data for that run. The date is the row's d, except for URL Inspection, whose rows carry one
 * fixed date (2000-01-01): its date is the day each page was checked, fetched. With no window the answer is as before: any
 * row at all.
 *
 * @param string     $src    Source (gsc, inspect, bing, clarity, psi, kp, glimpse, trends ...).
 * @param string     $metric Metric, or '' for any.
 * @param array|null $window Run window: from and to (Y-m-d, both inclusive). Null: any date.
 * @param string     $date   The date column to test: 'd' (the default) or 'fetched'.
 */
function insightweb_rec_has_obs( string $src, string $metric = '', ?array $window = null, string $date = 'd' ): bool {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return false;
	}
	$o     = insightweb_si_table( 'obs' );
	$where = 'src = %s';
	$args  = array( $o, $src );
	if ( '' !== $metric ) {
		$where .= ' AND metric = %s';
		$args[] = $metric;
	}
	if ( null !== $window ) {
		if ( 'fetched' === $date ) {
			$where .= ' AND fetched >= %s AND fetched < %s';
			$args[] = $window['from'] . ' 00:00:00';
			$args[] = ( new DateTimeImmutable( $window['to'] ) )->modify( '+1 day' )->format( 'Y-m-d' ) . ' 00:00:00';
		} else {
			$where .= ' AND d >= %s AND d <= %s';
			$args[] = $window['from'];
			$args[] = $window['to'];
		}
	}
	// $where is built from the fixed fragments above only; every value goes through prepare().
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE {$where} LIMIT 1", $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- see the comment above.
}

/** Whether Site Kit (which carries Search Console and PageSpeed) is installed. */
function insightweb_rec_sitekit_installed(): bool {
	return ( defined( 'GOOGLESITEKIT_PLUGIN_MAIN_FILE' ) || class_exists( '\Google\Site_Kit\Plugin' ) );
}

/**
 * The state of every source the feeds use.
 *
 * @return array<string, array{state: string, fresh: bool}> Source key => state and freshness.
 */
function insightweb_rec_source_states( ?array $window = null ): array {
	$key_set = function ( string $name ): bool {
		return function_exists( 'insightweb_si_key' ) && '' !== insightweb_si_key( $name );
	};
	$off_conn = function ( string $id ): bool {
		return function_exists( 'insightweb_conn_blocked' ) && insightweb_conn_blocked( $id );
	};
	$out = array();

	// Search Console through Site Kit: the daily page and query figures.
	$gsc_conn = function_exists( 'insightweb_conn_has_data' ) ? insightweb_conn_has_data( 'gsc' ) : true;
	$out['gsc'] = insightweb_rec_source_state(
		array_merge(
			insightweb_rec_run_facts( 'gsc' ),
			array(
				'installed' => insightweb_rec_sitekit_installed(),
				'off'       => $off_conn( 'gsc' ),
				'connected' => $gsc_conn,
				'has_rows'  => insightweb_rec_has_obs( 'gsc', 'p', $window ),
			)
		)
	);

	// URL Inspection runs on Search Console's connection.
	$out['inspect'] = insightweb_rec_source_state(
		array_merge(
			insightweb_rec_run_facts( 'inspect' ),
			array(
				'installed' => insightweb_rec_sitekit_installed(),
				'off'       => $out['gsc']['state'] === 'off',
				'connected' => $gsc_conn,
				'has_rows'  => insightweb_rec_has_obs( 'inspect', 'index', $window, 'fetched' ),
			)
		)
	);

	// Crawler access: the inside check (this server, weekly) and the outside check (the workers job).
	// Crawler checks need no key. Health leaves their lateness to the crawler-access test: the inside run is weekly, the
	// outside run (the workers job) is judged stale after 15 days (insightweb_si_crawl_last()).
	foreach ( array(
		'crawl_inside'  => array( 'insightweb_crawl_inside', INSIGHTWEB_REC_CRAWL_STALE ),
		'crawl_outside' => array( 'insightweb_crawl_outside', 15 ),
	) as $name => $cfg ) {
		$at  = (int) ( ( (array) get_option( $cfg[0], array() ) )['at'] ?? 0 );
		$out[ $name ] = insightweb_rec_source_state(
			array(
				'installed' => true,
				'connected' => true,
				'has_rows'  => $at > 0,
				'late'      => $at > 0 && ( time() - $at ) > $cfg[1] * DAY_IN_SECONDS,
			)
		);
	}

	// Bing Webmaster: crawl stats and keyword volumes, on one key.
	$bing_key = $key_set( 'INSIGHTWEB_BING_WEBMASTER_KEY' );
	$bing_on  = function_exists( 'insightweb_si_bing_on' ) && insightweb_si_bing_on();
	foreach ( array(
		'bing_crawl' => array( 'bing_crawl', 'crawl-pages', true ),  // a clean crawl report is a measured zero
		'bing_kw'    => array( 'bing_kw', 'kw-volume', false ),
	) as $name => $cfg ) {
		$out[ $name ] = insightweb_rec_source_state(
			array_merge(
				insightweb_rec_run_facts( $cfg[0] ),
				array(
					'installed' => true,
					'connected' => $bing_key,
					'off'       => $bing_key && ! $bing_on,
					'has_rows'  => insightweb_rec_has_data( 'bing', $cfg[1], $cfg[0], $window, 'd', $cfg[2] ),
				)
			)
		);
	}

	// Clarity: flags per page, only with the token set.
	$clarity_key = $key_set( 'INSIGHTWEB_CLARITY_TOKEN' );
	$out['clarity'] = insightweb_rec_source_state(
		array_merge(
			insightweb_rec_run_facts( 'clarity' ),
			array(
				'installed' => true,
				'connected' => $clarity_key,
				'off'       => $clarity_key && function_exists( 'insightweb_si_clarity_on' ) && ! insightweb_si_clarity_on(),
				'has_rows'  => insightweb_rec_has_data( 'clarity', 'flag', 'clarity', $window, 'd', true ),
			)
		)
	);

	// PageSpeed: Site Kit's module, else the PageSpeed key.
	$out['psi'] = insightweb_rec_source_state(
		array_merge(
			insightweb_rec_run_facts( 'psi' ),
			array(
				'installed' => true,
				'connected' => insightweb_rec_sitekit_installed() || $key_set( 'INSIGHTWEB_PSI_KEY' ),
				'has_rows'  => insightweb_rec_has_data( 'psi', 'flag', 'psi', $window, 'd', true ),
			)
		)
	);

	// Rising terms: every rising source together (a blocked source is a known limit, not a failure, as in Site Health).
	// Rising is late only when NO active (unblocked) rising source has a fresh run, so one stale optional source does not
	// block the daily Recommendation run from judging fresh Trends RSS / related results.
	$problem   = '';
	$dry       = 0;
	$any_fresh = false;
	$any_late  = false;
	$any_run   = false;
	if ( function_exists( 'insightweb_si_runs' ) ) {
		foreach ( array_keys( insightweb_si_runs() ) as $rk ) {
			if ( 0 !== strpos( (string) $rk, 'rising_' ) ) {
				continue;
			}
			$any_run = true;
			$facts   = insightweb_rec_run_facts( (string) $rk );
			if ( function_exists( 'insightweb_si_rising_blocked' ) && insightweb_si_rising_blocked( (string) $rk ) ) {
				continue;
			}
			$problem = '' === $problem ? $facts['problem'] : $problem;
			$dry     = max( $dry, $facts['dry_days'] );
			if ( $facts['late'] ) {
				$any_late = true;
			} else {
				$any_fresh = true;
			}
		}
	}
	$late = $any_late && ! $any_fresh;
	$out['rising'] = insightweb_rec_source_state(
		array(
			'installed' => true,
			'problem'   => $problem,
			'dry_days'  => $dry,
			'late'      => $late,
			'has_rows'  => $any_run,
		)
	);

	// Duplicates: old-address redirects (Rank Math redirections and old post slugs) plus read-only canonical map.
	$out['redirects'] = insightweb_rec_source_state(
		array(
			'installed' => true,
			'has_rows'  => insightweb_rec_redirect_map() !== array(),
		)
	);

	return $out;
}

/* ---------- Feed 1: content gaps (REC-C3) ---------- */

/**
 * Keyword Rank gap records as feed rows (pure). A gap's volume is the one volume rule (volume.php, the owner's ruling F5):
 * only Keyword Planner and Glimpse monthly figures count, the newest dated month wins (Keyword Planner wins a same-date
 * tie), an undated figure is left out, and the figure is 28 days: monthly searches × 28 ÷ the days in that month. There is
 * no age cut-off and no Bing volume. With no qualifying figure the volume is null (Investigate), and a Trends index is
 * never used as a volume. When a volume is shaped, volume_source says which source gave it (kp or glimpse).
 *
 * @param array $gaps Gap records: id, label, status, action, impr28, pos28, page, note.
 * @param array $obs  kw_id => the keyword's stored rows: array( 'src' => 'kp'|'glimpse', 'd' => 'Y-m-d', 'value' => float|null ).
 * @return array<int, array{target: string, impr: int, volume_28d: float|null, position: float|null, action: string, status: string, kw_id: int}>
 */
function insightweb_rec_shape_gaps( array $gaps, array $obs = array() ): array {
	$rows = array();
	foreach ( $gaps as $g ) {
		$id  = (int) ( $g['id'] ?? 0 );
		$vol = insightweb_si_volume_28d( (array) ( $obs[ $id ] ?? array() ) );
		$row = array(
			'target'     => (string) ( $g['label'] ?? '' ),
			'impr'       => (int) ( $g['impr28'] ?? 0 ),
			'volume_28d' => null === $vol ? null : round( $vol['volume_28d'], 1 ),
			'position'   => isset( $g['pos28'] ) && null !== $g['pos28'] ? round( (float) $g['pos28'], 1 ) : null,
			'action'     => (string) ( $g['action'] ?? '' ),
			'status'     => (string) ( $g['status'] ?? '' ),
			'kw_id'      => $id,
			'roles'      => (int) ( $g['roles'] ?? 0 ), // F8: the role bits; the gap rule leaves out a branded term.
		);
		if ( null !== $vol ) {
			$row['volume_source'] = $vol['source'];
		}
		$rows[] = $row;
	}
	return $rows;
}

/**
 * Reader: the Keyword Rank gap records (the rows insightweb_si_searches_gaps() is built from, with the same filters) and
 * their stored Keyword Planner and Glimpse monthly figures, read for the one volume rule (volume.php).
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_gaps(): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$k    = insightweb_si_table( 'keywords' );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, label, note, status, action, impr28, pos28, page, roles FROM %i WHERE status = 'gap' OR ( note LIKE %s AND COALESCE(status, '') NOT IN ('has-page', 'conflict') AND NOT ( COALESCE(page, '') <> '' AND pos28 IS NOT NULL AND pos28 <= 20 ) ) ORDER BY impr28 DESC, label", $k, $wpdb->esc_like( 'Gap' ) . '%' ), ARRAY_A );
	$gaps = array();
	foreach ( $rows as $r ) {
		if ( function_exists( 'insightweb_si_gap_variant_covered' ) && insightweb_si_gap_variant_covered( (string) $r['label'] ) ) {
			continue; // Covered by a page of ours (the same rule as the Overview box).
		}
		$gaps[] = $r;
	}
	$ids = array_map( 'intval', array_column( $gaps, 'id' ) );
	// Keyword Planner and Glimpse monthly figures already stored (F5): read from the same table, nothing is fetched.
	$obs = array();
	if ( $ids ) {
		$o   = insightweb_si_table( 'obs' );
		$in  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$sql = $wpdb->prepare( "SELECT kw_id, src, d, value FROM %i WHERE src IN ('kp', 'glimpse') AND metric = 'volume' AND value IS NOT NULL AND kw_id IN ({$in})", array_merge( array( $o ), $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is only %d placeholders.
		foreach ( (array) $wpdb->get_results( $sql, ARRAY_A ) as $v ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is the result of $wpdb->prepare() on the line above; its IN list is only %d placeholders.
			$obs[ (int) $v['kw_id'] ][] = array( 'src' => (string) $v['src'], 'd' => (string) $v['d'], 'value' => (float) $v['value'] );
		}
	}
	return insightweb_rec_shape_gaps( $gaps, $obs );
}

/* ---------- Feed 2: pages not indexed (REC-C4 evidence and "fix first") ---------- */

/**
 * Why a page is not indexed, as a class (pure): error (a fault to fix: 404, 5xx, soft 404, blocked, redirect error),
 * google_choice (Google found or crawled it and chose not to index it yet), unknown (Google does not know the address),
 * intended (left out on purpose: noindex, a redirect, another canonical), or other (any reason not listed; never
 * dropped). Matched without regard to case, with curly or straight quotes and dashes. A site can add reasons through
 * the filter insightweb_rec_index_classes (lower-case words found in the reason => class), checked first.
 *
 * @param string $reason Google's coverage state, as URL Inspection gives it.
 * @return string error, google_choice, unknown, intended or other.
 */
function insightweb_rec_index_class( string $reason ): string {
	$r = strtolower( str_replace( array( "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2013}", "\u{2014}" ), array( "'", "'", '"', '"', '-', '-' ), $reason ) );
	$r = trim( (string) preg_replace( '/\s+/', ' ', $r ) );
	if ( '' === $r ) {
		return 'other';
	}
	$classes = array( 'error', 'google_choice', 'unknown', 'intended', 'other' );
	$extra   = function_exists( 'apply_filters' ) ? (array) apply_filters( 'insightweb_rec_index_classes', array() ) : array();
	foreach ( $extra as $words => $class ) {
		if ( '' !== (string) $words && false !== strpos( $r, strtolower( (string) $words ) ) && in_array( $class, $classes, true ) ) {
			return (string) $class;
		}
	}
	// Errors first: "redirect error" must not read as "page with redirect".
	$rules = array(
		'error'         => array( 'not found (404)', 'server error', 'soft 404', 'blocked by robots.txt', 'access forbidden', '(403)', '(401)', 'redirect error' ),
		'google_choice' => array( 'discovered - currently not indexed', 'crawled - currently not indexed' ),
		'unknown'       => array( 'unknown to google' ),
		'intended'      => array( "'noindex'", 'noindex', 'page with redirect', 'alternate page with proper canonical' ),
	);
	foreach ( $rules as $class => $words ) {
		foreach ( $words as $w ) {
			if ( false !== strpos( $r, $w ) ) {
				return $class;
			}
		}
	}
	return 'other'; // including "Duplicate, Google chose different canonical than user": Google disagrees with the site
}

/**
 * The class of a page Google does not index, when the page's own settings say it is meant to stay out of search (pure).
 * Only "URL is unknown to Google" can become intended: the page's no-index setting (Rank Math or Yoast) is on, or its
 * last path segment is one of the slugs, matched as a whole segment. Any other reason keeps the class it gets from
 * insightweb_rec_index_class().
 *
 * @param string $reason Google's reason, as Search Console gives it.
 * @param string $target The page's path or address.
 * @param array  $meta   robots_noindex (Rank Math) and yoast_noindex (Yoast) flags, true when the page has them.
 * @param array  $slugs  Last path segments that mark a page as intended (the caller applies insightweb_rec_intended_slugs).
 */
function insightweb_rec_intended_class( string $reason, string $target, array $meta, array $slugs ): string {
	$class = insightweb_rec_index_class( $reason );
	if ( 'unknown' !== $class ) {
		return $class;
	}
	if ( ! empty( $meta['robots_noindex'] ) || ! empty( $meta['yoast_noindex'] ) ) {
		return 'intended';
	}
	$path  = '/' . trim( insightweb_rec_url_path( $target ), '/' );
	$last  = strtolower( ltrim( (string) substr( $path, (int) strrpos( $path, '/' ) ), '/' ) );
	$lower = array_map( 'strtolower', array_map( 'strval', $slugs ) );
	return in_array( $last, $lower, true ) ? 'intended' : 'unknown';
}

/**
 * The last path segments that mark a page as meant to stay out of search (pure apart from the filter): thank-you pages,
 * error and offline pages, and the order-received page. The filter insightweb_rec_intended_slugs can add more.
 *
 * @return string[] Lower-case segments.
 */
function insightweb_rec_intended_slugs(): array {
	$slugs = array( 'thank-you', 'thanks', 'thankyou', '404', 'not-found', 'offline', 'contact-error', 'order-received' );
	if ( function_exists( 'apply_filters' ) ) {
		$slugs = (array) apply_filters( 'insightweb_rec_intended_slugs', $slugs );
	}
	return array_values( array_unique( array_map( 'strtolower', array_map( 'strval', $slugs ) ) ) );
}

/**
 * The no-index settings a page carries (WordPress): Rank Math's robots list, read only when Rank Math is active, and
 * Yoast's no-index flag. A page with no post at its address carries neither, so it is not read as intended.
 *
 * @param string $target    The page's path.
 * @param bool   $rank_math Whether Rank Math is active (INSIGHTWEB_RANKMATH_ACTIVE).
 * @return array{robots_noindex: bool, yoast_noindex: bool}
 */
function insightweb_rec_page_meta( string $target, bool $rank_math ): array {
	$none = array( 'robots_noindex' => false, 'yoast_noindex' => false );
	if ( ! function_exists( 'url_to_postid' ) || ! function_exists( 'get_post_meta' ) || ! function_exists( 'home_url' ) ) {
		return $none;
	}
	$id = (int) url_to_postid( home_url( $target ) );
	if ( $id <= 0 ) {
		return $none;
	}
	$robots_noindex = false;
	if ( $rank_math ) {
		$robots = get_post_meta( $id, 'rank_math_robots', true );
		$list   = is_array( $robots ) ? $robots : explode( ',', (string) $robots );
		$list   = array_map( 'strtolower', array_map( 'trim', array_map( 'strval', $list ) ) );
		$robots_noindex = in_array( 'noindex', $list, true );
	}
	return array(
		'robots_noindex' => $robots_noindex,
		'yoast_noindex'  => '1' === (string) get_post_meta( $id, '_yoast_wpseo_meta-robots-noindex', true ),
	);
}

/**
 * The class of a not-indexed page for the live items (bug 12): insightweb_rec_index_class(), except that an unknown page
 * can become intended through its own no-index settings or its slug. The page's settings are read only for an unknown
 * page, so no other reason costs a lookup.
 *
 * @param string $reason Google's reason, as URL Inspection gives it.
 * @param string $target The page's path.
 * @return string error, google_choice, unknown, intended or other.
 */
function insightweb_rec_not_indexed_class( string $reason, string $target ): string {
	$class = insightweb_rec_index_class( $reason );
	if ( 'unknown' !== $class ) {
		return $class;
	}
	$rank_math = defined( 'INSIGHTWEB_RANKMATH_ACTIVE' ) && INSIGHTWEB_RANKMATH_ACTIVE;
	return insightweb_rec_intended_class( $reason, $target, insightweb_rec_page_meta( $target, $rank_math ), insightweb_rec_intended_slugs() );
}

/**
 * The site section of an address (pure): its first path segment, lower case; the home page is "home".
 *
 * @param string $path A path or a full address.
 */
function insightweb_rec_section( string $path ): string {
	$p   = (string) ( insightweb_rec_url_path( $path ) );
	$seg = strtolower( (string) strtok( trim( $p, '/' ), '/' ) );
	return '' === $seg ? 'home' : $seg;
}

/** The path of an address or path, without host or query (pure; parse_url, as wp_parse_url needs WordPress). */
function insightweb_rec_url_path( string $url ): string {
	$p = parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure helper, no WordPress loaded in tests.
	return is_string( $p ) ? $p : '';
}

/**
 * URL Inspection results that are not indexed, as feed rows (pure).
 *
 * @param array $rows Each: page, value (1 indexed, 0 not), txt (Google's coverage state), fetched (datetime).
 * @param array $impr Path => 28-day impressions.
 * @param bool  $known Whether impressions are known for the site (Search Console has rows).
 */
function insightweb_rec_shape_not_indexed( array $rows, array $impr, bool $known ): array {
	$out = array();
	foreach ( $rows as $r ) {
		if ( (float) ( $r['value'] ?? 1 ) >= 1 ) {
			continue;
		}
		$page  = (string) ( $r['page'] ?? '' );
		$out[] = array(
			'target'  => $page,
			'reason'  => '' === (string) ( $r['txt'] ?? '' ) ? null : (string) $r['txt'],
			'checked' => substr( (string) ( $r['fetched'] ?? '' ), 0, 10 ) ?: null,
			'impr'    => $known ? (int) ( $impr[ $page ]['impr'] ?? 0 ) : null,
		);
	}
	return $out;
}

/**
 * Reader: pages URL Inspection reports as not indexed, with impressions over the window.
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_not_indexed( bool $gsc_known ): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$o    = insightweb_si_table( 'obs' );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, value, txt, fetched FROM %i WHERE src = 'inspect' AND metric = 'index' AND period = 'state' AND value < 1", $o ), ARRAY_A );
	$paths = array_values( array_unique( array_column( $rows, 'page' ) ) );
	$impr  = $gsc_known && $paths ? insightweb_si_page_metrics_for( $paths, INSIGHTWEB_REC_WINDOW_DAYS ) : array();
	return insightweb_rec_shape_not_indexed( $rows, $impr, $gsc_known );
}

/* ---------- Feed 3: crawler access (fix first, first tier) ---------- */

/**
 * Crawler-access problems as feed rows, one per crawler and page (pure). A check is a problem when it is not 200 or is a
 * challenge page. Expected refusals (a named crawler refused from outside) are not problems; the reader marks them.
 * site_wide is true for every row of a crawler whose home page fails in the same run.
 *
 * @param array $checks Each: agent, kind, url, code (int, 0 = no answer), result (ok, challenge or refused), expected
 *                      (bool), runner (server or outside).
 * @param array $impr   Path => 28-day impressions.
 * @param bool  $known  Whether impressions are known.
 */
function insightweb_rec_shape_crawler_access( array $checks, array $impr, bool $known ): array {
	$home_fails = array();
	foreach ( $checks as $c ) {
		if ( 'home' === ( $c['kind'] ?? '' ) && 'ok' !== ( $c['result'] ?? '' ) && empty( $c['expected'] ) ) {
			$home_fails[ ( $c['runner'] ?? '' ) . '|' . ( $c['agent'] ?? '' ) ] = true;
		}
	}
	$out = array();
	foreach ( $checks as $c ) {
		if ( 'ok' === ( $c['result'] ?? '' ) || ! empty( $c['expected'] ) ) {
			continue;
		}
		$path  = insightweb_rec_path( (string) ( $c['url'] ?? '' ) );
		$out[] = array(
			'target'     => $path,
			'crawler'    => (string) ( $c['agent'] ?? '' ),
			'kind'       => (string) ( $c['kind'] ?? '' ),
			'problem'    => 'challenge' === ( $c['result'] ?? '' ) ? 'challenge' : ( (int) ( $c['code'] ?? 0 ) > 0 ? 'http' : 'no_answer' ),
			'code'       => (int) ( $c['code'] ?? 0 ),
			'runner'     => (string) ( $c['runner'] ?? '' ),
			'site_wide'  => isset( $home_fails[ ( $c['runner'] ?? '' ) . '|' . ( $c['agent'] ?? '' ) ] ),
			'impr'       => $known ? (int) ( $impr[ $path ]['impr'] ?? 0 ) : null,
		);
	}
	return $out;
}

/**
 * Reader: the stored crawler-access runs (inside from this server, outside from the workers job when it is not stale).
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_crawler_access( bool $gsc_known ): array {
	$checks = array();
	foreach ( array(
		'server'  => function_exists( 'insightweb_si_crawl_last' ) ? insightweb_si_crawl_last( 'insightweb_crawl_inside' ) : array(),
		'outside' => function_exists( 'insightweb_si_crawl_last' ) ? insightweb_si_crawl_last( 'insightweb_crawl_outside' ) : array(),
	) as $runner => $run ) {
		foreach ( (array) ( $run['checks'] ?? array() ) as $c ) {
			$c['runner']   = $runner;
			$c['expected'] = function_exists( 'insightweb_si_crawl_expected' ) ? insightweb_si_crawl_expected( $run + array( 'runner' => $runner ), $c ) : false;
			$checks[]      = $c;
		}
	}
	$paths = array();
	foreach ( $checks as $c ) {
		$paths[] = insightweb_rec_path( (string) ( $c['url'] ?? '' ) );
	}
	$paths = array_values( array_unique( $paths ) );
	$impr  = $gsc_known && $paths && function_exists( 'insightweb_si_page_metrics_for' ) ? insightweb_si_page_metrics_for( $paths, INSIGHTWEB_REC_WINDOW_DAYS ) : array();
	return insightweb_rec_shape_crawler_access( $checks, $impr, $gsc_known );
}

/* ---------- Feed 4: Bing crawl stats (fix first, first tier; REC-C4 evidence) ---------- */

/**
 * Bing crawl findings as site-wide rows (pure): one row per finding (4xx, 5xx, blocked by robots.txt) with at least one
 * day in the window. Bing's crawl stats are per site, not per address, so target is null and site_wide is true.
 *
 * @param array  $rows Each: metric (code-4xx, code-5xx or robots-blocked), d (Y-m-d), value (count that day).
 * @param string $from Window start.
 * @param string $to   Window end.
 */
function insightweb_rec_shape_bing_crawl( array $rows, string $from, string $to ): array {
	$by = array();
	foreach ( $rows as $r ) {
		$d = (string) $r['d'];
		if ( $d < $from || $d > $to || (float) $r['value'] <= 0 ) {
			continue;
		}
		$m = (string) $r['metric'];
		if ( ! isset( $by[ $m ] ) ) {
			$by[ $m ] = array(
				'days'     => 0,
				'latest_d' => '',
				'latest'   => 0.0,
			);
		}
		++$by[ $m ]['days'];
		if ( $d >= $by[ $m ]['latest_d'] ) {
			$by[ $m ]['latest_d'] = $d;
			$by[ $m ]['latest']   = (float) $r['value'];
		}
	}
	$out = array();
	ksort( $by );
	foreach ( $by as $m => $b ) {
		$out[] = array(
			'target'        => null,
			'site_wide'     => true,
			'finding'       => $m,
			'days_with'     => $b['days'],
			'latest_day'    => $b['latest_d'],
			'latest'        => $b['latest'],
			'impr'          => null,
		);
	}
	return $out;
}

/**
 * Reader: Bing crawl stats daily rows for the window, as findings.
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_bing_crawl(): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$w    = insightweb_rec_window( insightweb_rec_today() );
	$o    = insightweb_si_table( 'obs' );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT metric, d, value FROM %i WHERE src = 'bing' AND period = 'day' AND page = '' AND kw_id = 0 AND metric IN ('code-4xx', 'code-5xx', 'robots-blocked') AND d BETWEEN %s AND %s", $o, $w['from'], $w['to'] ), ARRAY_A );
	return insightweb_rec_shape_bing_crawl( $rows, $w['from'], $w['to'] );
}

/* ---------- Feed 5: Clarity page-quality flags (REC-C4) ---------- */

/**
 * Pages flagged on enough days of the window (pure). A day's flag is stored by the Clarity job only when the page had 20
 * sessions or more and rage, dead or quick-back at its limit.
 *
 * @param array $rows Each: page, d (Y-m-d) of a flagged day.
 * @param array $impr Path => 28-day impressions.
 * @param bool  $known Whether impressions are known.
 * @param int   $min   Days in the window needed.
 */
function insightweb_rec_shape_clarity_flags( array $rows, array $impr, bool $known, int $min = INSIGHTWEB_REC_CLARITY_DAYS ): array {
	$days = array();
	foreach ( $rows as $r ) {
		$page = (string) $r['page'];
		if ( '' === $page ) {
			continue;
		}
		$days[ $page ][ (string) $r['d'] ] = true;
	}
	$out = array();
	foreach ( $days as $page => $set ) {
		if ( count( $set ) < $min ) {
			continue;
		}
		$out[] = array(
			'target'       => $page,
			'flagged_days' => count( $set ),
			'impr'         => $known ? (int) ( $impr[ $page ]['impr'] ?? 0 ) : null,
		);
	}
	return $out;
}

/**
 * Reader: Clarity flags over the window, with impressions. Needs the Clarity token; without it there are no rows.
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_clarity_flags( bool $gsc_known ): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$w    = insightweb_rec_window( insightweb_rec_today() );
	$o    = insightweb_si_table( 'obs' );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, d FROM %i WHERE src = 'clarity' AND metric = 'flag' AND period = 'day' AND kw_id = 0 AND page <> '' AND value > 0 AND d BETWEEN %s AND %s", $o, $w['from'], $w['to'] ), ARRAY_A );
	$paths = array_values( array_unique( array_column( $rows, 'page' ) ) );
	$impr  = $gsc_known && $paths ? insightweb_si_page_metrics_for( $paths, INSIGHTWEB_REC_WINDOW_DAYS ) : array();
	return insightweb_rec_shape_clarity_flags( $rows, $impr, $gsc_known );
}

/* ---------- Feed 6: PageSpeed mobile flags (REC-C4) ---------- */

/**
 * Pages with a flagged mobile run in the window (pure). The stored flag is set when the mobile score is under the
 * PageSpeed flag setting (50 by default).
 *
 * @param array $flags  Each: page, d, value (1 flagged, 0 not).
 * @param array $scores Each: page, value (mobile performance score 0 to 100, on a run in the window).
 * @param array $impr   Path => 28-day impressions.
 * @param bool  $known  Whether impressions are known.
 */
function insightweb_rec_shape_pagespeed_flags( array $flags, array $scores, array $impr, bool $known ): array {
	$runs = array();
	foreach ( $flags as $f ) {
		if ( (float) $f['value'] >= 1 ) {
			$runs[ (string) $f['page'] ][ (string) $f['d'] ] = true;
		}
	}
	$low = array();
	foreach ( $scores as $s ) {
		$page = (string) $s['page'];
		$v    = $s['value'];
		if ( null !== $v && ( ! isset( $low[ $page ] ) || (float) $v < $low[ $page ] ) ) {
			$low[ $page ] = (float) $v;
		}
	}
	$out = array();
	foreach ( $runs as $page => $set ) {
		$out[] = array(
			'target'       => (string) $page,
			'flagged_runs' => count( $set ),
			'mobile_score' => $low[ $page ] ?? null,
			'impr'         => $known ? (int) ( $impr[ $page ]['impr'] ?? 0 ) : null,
		);
	}
	return $out;
}

/**
 * Reader: PageSpeed flags and the lowest mobile score per page in the window.
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_pagespeed_flags( bool $gsc_known ): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$w     = insightweb_rec_window( insightweb_rec_today() );
	$o     = insightweb_si_table( 'obs' );
	$flags = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, d, value FROM %i WHERE src = 'psi' AND metric = 'flag' AND period = 'day' AND d BETWEEN %s AND %s", $o, $w['from'], $w['to'] ), ARRAY_A );
	$scores = (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, value FROM %i WHERE src = 'psi' AND metric = 'score-mobile' AND period = 'day' AND d BETWEEN %s AND %s", $o, $w['from'], $w['to'] ), ARRAY_A );
	$paths  = array_values( array_unique( array_column( $flags, 'page' ) ) );
	$impr   = $gsc_known && $paths ? insightweb_si_page_metrics_for( $paths, INSIGHTWEB_REC_WINDOW_DAYS ) : array();
	return insightweb_rec_shape_pagespeed_flags( $flags, $scores, $impr, $gsc_known );
}

/* ---------- Feed 7: rising terms (REC-C3 when no page; REC-C1 momentum when a page matches) ---------- */

/**
 * Rising terms as feed rows (pure). A rising term has no impressions or position of its own: impr is always null. The
 * keyword it is linked to, when there is one, is passed under linked_* keys so the engine never reads them as the term's.
 *
 * @param array $rows Each: term, norm, sources (comma list), growth, first_seen, last_seen, kw_id, page, action, status.
 * @param array $kw   kw_id => ['label' => , 'impr28' => , 'pos28' => ].
 */
function insightweb_rec_shape_rising( array $rows, array $kw ): array {
	$out = array();
	foreach ( $rows as $r ) {
		$id    = (int) ( $r['kw_id'] ?? 0 );
		$state = (string) ( $r['status'] ?? '' );
		$link  = $id > 0 && isset( $kw[ $id ] ) ? $kw[ $id ] : null;
		$page  = (string) ( $r['page'] ?? '' );
		// A term inherits the decision of its keyword: a decided keyword makes the term dismissed, until the keyword reopens.
		$decided = null !== $link && ! empty( $link['dismissed'] );
		$out[]   = array(
			'target'         => (string) ( $r['term'] ?? '' ),
			'impr'           => null,
			'growth'         => null === ( $r['growth'] ?? null ) ? null : (float) $r['growth'],
			'state'          => $decided ? 'dismissed' : ( in_array( $state, array( 'noted', 'dismissed' ), true ) ? $state : 'new' ),
			'matching_page'  => '' === $page ? null : $page,
			'first_seen'     => $r['first_seen'] ?? null,
			'last_seen'      => $r['last_seen'] ?? null,
			'sources'        => array_values( array_filter( explode( ',', (string) ( $r['sources'] ?? '' ) ) ) ),
			'action'         => (string) ( $r['action'] ?? '' ),
			'linked_keyword' => null === $link ? null : (string) $link['label'],
			'linked_impr'    => null === $link ? null : (int) $link['impr28'],
			'linked_pos'     => null === $link || null === $link['pos28'] ? null : round( (float) $link['pos28'], 1 ),
		);
	}
	return $out;
}

/**
 * Reader: every rising term stored, with the keyword it is linked to.
 *
 * @return array<int, array<string, mixed>>
 */
function insightweb_rec_feed_rising(): array {
	global $wpdb;
	if ( ! insightweb_si_ready() ) {
		return array();
	}
	$t    = insightweb_si_table( 'rising' );
	$k    = insightweb_si_table( 'keywords' );
	$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT term, norm, sources, growth, first_seen, last_seen, kw_id, page, action, status FROM %i ORDER BY last_seen DESC, id', $t ), ARRAY_A );
	$ids  = array_values( array_unique( array_map( 'intval', array_column( $rows, 'kw_id' ) ) ) );
	$kw   = array();
	$ids  = array_filter( $ids );
	if ( $ids ) {
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, label, impr28, pos28, dismissed FROM %i WHERE id IN ({$in})", array_merge( array( $k ), $ids ) ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is only %d placeholders.
			$kw[ (int) $r['id'] ] = $r;
		}
	}
	return insightweb_rec_shape_rising( $rows, $kw );
}

/* ---------- Feed 8: duplicate safeguard evidence (REC-C3) ---------- */

/**
 * The redirect map (old address => where it leads now) as stored: Rank Math's exact redirections and WordPress's old
 * slugs, in a 12-hour cache. Read only; empty when neither exists.
 *
 * @return array<string, string>
 */
function insightweb_rec_redirect_map(): array {
	return function_exists( 'insightweb_si_redirect_map' ) ? (array) insightweb_si_redirect_map() : array();
}

/**
 * Duplicate safeguard evidence as feed rows (pure). Joins redirect targets with stored canonical URL evidence
 * when available (read-only; never rewrites canonical tags). Keeps canonical_available false when none are stored.
 *
 * @param array $map        Old address => address it redirects to.
 * @param array $impr       Path => 28-day impressions.
 * @param bool  $known      Whether impressions are known.
 * @param array $canonicals Optional path => canonical URL string OR array{canonical:string,source?:string,at?:string}.
 */
function insightweb_rec_shape_duplicates( array $map, array $impr, bool $known, array $canonicals = array() ): array {
	$canon_by_path = array();
	foreach ( $canonicals as $p => $entry ) {
		$path = (string) $p;
		if ( '' === $path ) {
			continue;
		}
		if ( is_array( $entry ) ) {
			$c = trim( (string) ( $entry['canonical'] ?? '' ) );
			if ( '' !== $c ) {
				$canon_by_path[ $path ] = array(
					'canonical' => $c,
					'source'    => (string) ( $entry['source'] ?? 'post_meta' ),
					'at'        => (string) ( $entry['at'] ?? '' ),
				);
			}
		} elseif ( is_string( $entry ) && '' !== trim( $entry ) ) {
			$canon_by_path[ $path ] = array(
				'canonical' => trim( $entry ),
				'source'    => 'post_meta',
				'at'        => '',
			);
		}
	}
	$canon_available = $canon_by_path !== array();
	$all_paths       = array_values( array_unique( array_merge( array_map( 'strval', array_keys( $map ) ), array_keys( $canon_by_path ) ) ) );
	$rows            = array();
	foreach ( $all_paths as $from ) {
		$ce     = $canon_by_path[ $from ] ?? null;
		$rows[] = array(
			'target'           => $from,
			'redirects_to'     => (string) ( $map[ $from ] ?? '' ),
			'canonical'        => null !== $ce ? $ce['canonical'] : 'not_available',
			'canonical_source' => null !== $ce ? $ce['source'] : '',
			'canonical_at'     => null !== $ce ? $ce['at'] : '',
			'impr'             => $known ? (int) ( $impr[ $from ]['impr'] ?? 0 ) : null,
		);
	}
	return array(
		'canonical'           => $canon_available ? 'available' : 'not_available',
		'canonical_available' => $canon_available,
		'redirect_available'  => $map !== array(),
		'rows'                => $rows,
	);
}

/**
 * Read-only collector for declared canonical URLs stored in SEO plugin post meta (Rank Math, Yoast, SEOPress).
 * Never rewrites canonical tags.
 *
 * @return array<string, array{canonical: string, source: string, at: string}>
 */
function insightweb_rec_canonical_map(): array {
	global $wpdb;
	if ( ! isset( $wpdb ) || ! function_exists( 'insightweb_si_object_path' ) ) {
		return array();
	}
	$meta_sources = array(
		'rank_math_canonical_url'    => 'rank_math',
		'_yoast_wpseo_canonical'     => 'yoast',
		'_seopress_titles_canonical' => 'seopress',
	);
	$keys         = array_keys( $meta_sources );
	$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- read-only.
	$rows = (array) $wpdb->get_results(
		$wpdb->prepare(
			"SELECT m.post_id, m.meta_key, m.meta_value, p.post_modified_gmt FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_status = 'publish' WHERE m.meta_key IN ({$placeholders}) AND m.meta_value <> '' ORDER BY m.post_id ASC LIMIT 1000",
			$keys
		)
	);
	$out = array();
	foreach ( $rows as $r ) {
		$path = insightweb_si_object_path( 'post', (int) $r->post_id );
		$val  = trim( (string) ( $r->meta_value ?? '' ) );
		if ( '' === $path || '' === $val || isset( $out[ $path ] ) ) {
			continue;
		}
		$out[ $path ] = array(
			'canonical' => $val,
			'source'    => $meta_sources[ (string) $r->meta_key ] ?? 'post_meta',
			'at'        => (string) ( $r->post_modified_gmt ?? '' ),
		);
	}
	return $out;
}

/**
 * Optional threshold evaluation for Rank Math SEO Score evidence (Section 14.5.8). Pure.
 * Never silently alters recommendation ranking when no explicit threshold is configured.
 *
 * @param int|null $score     Rank Math score (0..100) or null when missing.
 * @param int|null $threshold Owner-configured threshold (1..100) or null when unconfigured.
 * @return string 'missing'|'unconfigured'|'below'|'meets'
 */
function insightweb_rec_rankmath_score_flag( ?int $score, ?int $threshold = null ): string {
	if ( null === $score ) {
		return 'missing';
	}
	if ( null === $threshold || $threshold <= 0 ) {
		return 'unconfigured';
	}
	return $score < $threshold ? 'below' : 'meets';
}

/**
 * Pure evidence wrapper for Rank Math SEO Score per path (Section 14.5.2).
 * Explicitly preserves missing (available=false, score=null) vs numeric zero (available=true, score=0).
 * No threshold or scoring weight is applied here.
 *
 * @param string $path   Site-relative path.
 * @param array  $scores Map of path => score from insightweb_si_rankmath_scores().
 * @return array{available: bool, score: int|null, status: string, source: string}
 */
function insightweb_rec_rankmath_score_evidence( string $path, array $scores ): array {
	if ( array_key_exists( $path, $scores ) && is_numeric( $scores[ $path ] ) ) {
		return array(
			'available' => true,
			'score'     => max( 0, min( 100, (int) $scores[ $path ] ) ),
			'status'    => 'scored',
			'source'    => 'rank_math',
		);
	}
	return array(
		'available' => false,
		'score'     => null,
		'status'    => 'missing',
		'source'    => 'rank_math',
	);
}

/**
 * Reader: Rank Math SEO Score evidence for a list of paths (read-only; preserves missing vs 0).
 *
 * @param string[] $paths Site-relative paths.
 * @return array<string, array{available: bool, score: int|null, status: string, source: string}>
 */
function insightweb_rec_feed_rankmath_scores( array $paths ): array {
	$scores = function_exists( 'insightweb_si_rankmath_scores' ) ? (array) insightweb_si_rankmath_scores() : array();
	$out    = array();
	foreach ( $paths as $p ) {
		$path         = (string) $p;
		$out[ $path ] = insightweb_rec_rankmath_score_evidence( $path, $scores );
	}
	return $out;
}

/**
 * Reader: the redirect and canonical evidence with impressions for the affected addresses.
 *
 * @return array<string, mixed>
 */
function insightweb_rec_feed_duplicate_evidence( bool $gsc_known ): array {
	$map        = insightweb_rec_redirect_map();
	$canonicals = insightweb_rec_canonical_map();
	$keys       = array_values( array_unique( array_merge( array_keys( $map ), array_keys( $canonicals ) ) ) );
	$impr       = $gsc_known && $keys && function_exists( 'insightweb_si_page_metrics_for' ) ? insightweb_si_page_metrics_for( array_map( 'strval', $keys ), INSIGHTWEB_REC_WINDOW_DAYS ) : array();
	return insightweb_rec_shape_duplicates( $map, $impr, $gsc_known, $canonicals );
}

/* ---------- Feed 9: content decay (Plan B9, rule decay, REC-C9) ---------- */

/** Stored months a page needs before it can be judged (Plan B9: six). */
const INSIGHTWEB_REC_DECAY_MIN_MONTHS = 6;

/** A page must have been there this many months (Plan B9: six); a post date counts from the post's month. */
const INSIGHTWEB_REC_DECAY_MIN_AGE = 6;

/** Clicks needed in the earlier three months (Plan B9: 30 a month on average). */
const INSIGHTWEB_REC_DECAY_MIN_EARLIER = 90;

/** Terms shown for a page (Plan B9: the top five that lost clicks). */
const INSIGHTWEB_REC_DECAY_TERMS = 5;

/**
 * A month as an index: year x 12 + month - 1 for a 'Y-m' string; -1 when the string is not a month (pure).
 *
 * @param string $ym A 'Y-m' string.
 */
function insightweb_rec_month_index( string $ym ): int {
	if ( ! preg_match( '/^(\d{4})-(\d{2})$/', $ym, $m ) ) {
		return -1;
	}
	$mo = (int) $m[2];
	return ( $mo < 1 || $mo > 12 ) ? -1 : (int) $m[1] * 12 + $mo - 1;
}

/**
 * The 'Y-m' string of a month index (pure); the reverse of insightweb_rec_month_index().
 *
 * @param int $idx A month index.
 */
function insightweb_rec_month_of( int $idx ): string {
	return sprintf( '%04d-%02d', intdiv( $idx, 12 ), $idx % 12 + 1 );
}

/**
 * Clicks by month index, from a 'Y-m' => clicks array; keys that are not months are dropped (pure).
 *
 * @param array $series 'Y-m' => clicks.
 * @return array<int,int> Month index => clicks.
 */
function insightweb_rec_month_totals( array $series ): array {
	$out = array();
	foreach ( $series as $ym => $c ) {
		$i = insightweb_rec_month_index( (string) $ym );
		if ( $i >= 0 ) {
			$out[ $i ] = (int) $c;
		}
	}
	return $out;
}

/** The sum of the clicks in the given month indexes (pure). */
function insightweb_rec_sum_months( array $totals, array $idx ): int {
	$sum = 0;
	foreach ( $idx as $i ) {
		$sum += (int) ( $totals[ $i ] ?? 0 );
	}
	return $sum;
}

/**
 * Content decay: the pages that get fewer search clicks than they did (Plan B9). Pure: no WordPress call.
 *
 * Recent is the last three full months ($opts['last'] is the last of them). The earlier level is the same three months a
 * year before, when the site has 15 months of history (confidence 0.7; the season is ruled out); otherwise the page's
 * best earlier three-month run that ends before the recent months (confidence 0.4; the season is not ruled out). A tie for
 * the best run takes the later one. A page fires only when all of these hold, and the comparisons are whole numbers, so the
 * edges are exact:
 *  - recent is at most 0.8 of earlier (5 x recent <= 4 x earlier);
 *  - earlier averages 30 clicks a month or more (at least 90 in three months);
 *  - the page fell at least 0.10 more than the site: page ratio <= site ratio - 0.10, written as
 *    site_earlier x (10 x page_recent + page_earlier) <= 10 x site_recent x page_earlier;
 *  - the page has at least six stored months, and is at least six months old (its first stored month, or its post month
 *    in $opts['age'] when the path is a post, is at least six months before the last full month);
 *  - the address is not blocked (an open not-indexed, crawler-access or duplicate issue, or a redirect from it).
 * The impact is (earlier minus recent) a month times 28/30, never more than the earlier level a month. The current, partial
 * month is never passed in: the caller reads full months only.
 *
 * @param array $months  Path => ['Y-m' => clicks] for the page's stored months (daily rows of a month summed with its monthly row).
 * @param array $site    ['Y-m' => clicks] for every page, over the same months.
 * @param array $blocked Paths with an open issue or a redirect.
 * @param array $opts    last: 'Y-m' of the last full month (required). age: path => 'Y-m' post month. terms: path => term => ['Y-m' => clicks].
 * @return array<int,array<string,mixed>> Rows that fire, largest impact first.
 */
function insightweb_rec_shape_decay( array $months, array $site, array $blocked, array $opts = array() ): array {
	$last = insightweb_rec_month_index( (string) ( $opts['last'] ?? '' ) );
	$sidx = insightweb_rec_month_totals( $site );
	if ( $last < 0 || ! $sidx ) {
		return array();
	}
	$skip   = array_fill_keys( array_map( 'strval', $blocked ), true );
	$yoy_ok = min( array_keys( $sidx ) ) <= $last - 14; // 15 months of history: the last full month and the 14 before it
	$recent_idx = array( $last - 2, $last - 1, $last );
	$rows       = array();
	foreach ( $months as $path => $series ) {
		$path = (string) $path;
		if ( isset( $skip[ $path ] ) || ! is_array( $series ) ) {
			continue;
		}
		$page = insightweb_rec_month_totals( $series );
		if ( count( $page ) < INSIGHTWEB_REC_DECAY_MIN_MONTHS ) {
			continue;
		}
		$start = min( array_keys( $page ) );
		$post  = insightweb_rec_month_index( (string) ( $opts['age'][ $path ] ?? '' ) );
		if ( $post >= 0 ) {
			$start = $post;
		}
		if ( $start > $last - ( INSIGHTWEB_REC_DECAY_MIN_AGE - 1 ) ) {
			continue; // younger than six months
		}
		$recent = insightweb_rec_sum_months( $page, $recent_idx );
		$site_r = insightweb_rec_sum_months( $sidx, $recent_idx );
		if ( $yoy_ok ) {
			$bidx = array( $last - 14, $last - 13, $last - 12 );
			$base = array(
				'yoy'     => true,
				'idx'     => $bidx,
				'earlier' => insightweb_rec_sum_months( $page, $bidx ),
				'site'    => insightweb_rec_sum_months( $sidx, $bidx ),
				'conf'    => 0.7,
			);
		} else {
			$base = null;
			for ( $e = $last - 3; $e >= $start + 2; $e-- ) { // newest first, so a tie keeps the later run
				$bidx = array( $e - 2, $e - 1, $e );
				$sum  = insightweb_rec_sum_months( $page, $bidx );
				if ( null === $base || $sum > $base['earlier'] ) {
					$base = array(
						'yoy'     => false,
						'idx'     => $bidx,
						'earlier' => $sum,
						'site'    => insightweb_rec_sum_months( $sidx, $bidx ),
						'conf'    => 0.4,
					);
				}
			}
			if ( null === $base ) {
				continue; // no earlier run before the recent months
			}
		}
		$earlier = $base['earlier'];
		if ( $earlier < INSIGHTWEB_REC_DECAY_MIN_EARLIER || 5 * $recent > 4 * $earlier || $base['site'] <= 0 ) {
			continue;
		}
		if ( $base['site'] * ( 10 * $recent + $earlier ) > 10 * $site_r * $earlier ) {
			continue; // the page did not fall more than the site by 0.10
		}
		$terms = array();
		foreach ( (array) ( $opts['terms'][ $path ] ?? array() ) as $term => $tseries ) {
			$tot = insightweb_rec_month_totals( (array) $tseries );
			$tr  = insightweb_rec_sum_months( $tot, $recent_idx );
			$te  = insightweb_rec_sum_months( $tot, $base['idx'] );
			if ( $te - $tr > 0 ) {
				$terms[] = array(
					'term'    => (string) $term,
					'recent'  => $tr,
					'earlier' => $te,
					'lost'    => $te - $tr,
				);
			}
		}
		usort( $terms, static fn( array $a, array $b ): int => ( $b['lost'] <=> $a['lost'] ) ?: strcmp( $a['term'], $b['term'] ) );
		$rows[] = array(
			'target'        => $path,
			'recent'        => $recent,
			'earlier'       => $earlier,
			'ratio'         => $recent / $earlier,
			'site_ratio'    => $site_r / $base['site'],
			'yoy'           => $base['yoy'],
			'months'        => count( $page ),
			'recent_avg'    => $recent / 3,
			'earlier_avg'   => $earlier / 3,
			'impact'        => min( ( $earlier - $recent ) * 28 / 90, $earlier / 3 ),
			'confidence'    => $base['conf'],
			'baseline'      => $base['yoy'] ? 'yoy' : 'peak',
			'baseline_from' => insightweb_rec_month_of( min( $base['idx'] ) ),
			'baseline_to'   => insightweb_rec_month_of( max( $base['idx'] ) ),
			'recent_from'   => insightweb_rec_month_of( $last - 2 ),
			'recent_to'     => insightweb_rec_month_of( $last ),
			'terms'         => array_slice( $terms, 0, INSIGHTWEB_REC_DECAY_TERMS ),
		);
	}
	usort(
		$rows,
		static fn( array $a, array $b ): int => ( $b['impact'] <=> $a['impact'] ) ?: strcmp( $a['target'], $b['target'] )
	);
	return $rows;
}

/**
 * The addresses that stop the decay rule for a page: an open not-indexed issue, a crawler-access problem, a duplicate
 * address, or a redirect from it (Plan B9). Pure.
 *
 * @param array $not_indexed The not-indexed feed rows.
 * @param array $crawler     The crawler-access feed rows.
 * @param array $dup         The duplicate evidence feed (rows, each with a target).
 * @param array $redirects   The redirect map, from => to: a redirect from an address blocks it.
 * @return string[] Unique paths.
 */
function insightweb_rec_decay_blocked( array $not_indexed, array $crawler, array $dup, array $redirects = array() ): array {
	$out = array();
	foreach ( array( $not_indexed, $crawler, (array) ( $dup['rows'] ?? array() ) ) as $rows ) {
		foreach ( $rows as $r ) {
			$t = is_array( $r ) && is_scalar( $r['target'] ?? null ) ? trim( (string) $r['target'] ) : '';
			if ( '' !== $t ) {
				$out[] = $t;
			}
		}
	}
	foreach ( array_keys( $redirects ) as $from ) {
		$t = trim( (string) $from );
		if ( '' !== $t ) {
			$out[] = $t;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * A post's month ('Y-m') when the site path is one of its posts, else '' (WordPress; the post date counts as the age).
 *
 * @param string $path A site path.
 */
function insightweb_rec_post_month( string $path ): string {
	if ( ! function_exists( 'url_to_postid' ) || ! function_exists( 'home_url' ) || ! function_exists( 'get_post_field' ) ) {
		return '';
	}
	$id = (int) url_to_postid( home_url( $path ) );
	if ( $id <= 0 ) {
		return '';
	}
	$date = (string) get_post_field( 'post_date', $id );
	return preg_match( '/^(\d{4}-\d{2})/', $date, $m ) ? $m[1] : '';
}

/**
 * The raw reads for the decay rule over the last 36 full months (cached six hours by the caller): the site's clicks by
 * month, each candidate page's clicks by month (a page with under 90 clicks in 36 months cannot fire, so only the others
 * are read), each page's post month, and the search terms of those pages by month.
 *
 * @param int $last_idx Month index of the last full month.
 * @return array{months: array, site: array, age: array, terms: array}
 */
function insightweb_rec_decay_read( int $last_idx ): array {
	global $wpdb;
	$out  = array( 'months' => array(), 'site' => array(), 'age' => array(), 'terms' => array() );
	$obs  = insightweb_si_table( 'obs' );
	$kw   = insightweb_si_table( 'keywords' );
	$from = insightweb_rec_month_of( $last_idx - 35 ) . '-01';
	$upto = insightweb_rec_month_of( $last_idx + 1 ) . '-01';
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTRING(d, 1, 7) AS ym, SUM(clicks) AS c FROM %i WHERE src = 'gsc' AND metric = 'p' AND kw_id = 0 AND period IN ('day', 'month') AND d >= %s AND d < %s GROUP BY ym", $obs, $from, $upto ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out['site'][ (string) $r->ym ] = (int) $r->c;
	}
	$cand = array_values( array_filter( array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT page FROM %i WHERE src = 'gsc' AND metric = 'p' AND kw_id = 0 AND period IN ('day', 'month') AND d >= %s AND d < %s GROUP BY page HAVING SUM(clicks) >= %d", $obs, $from, $upto, INSIGHTWEB_REC_DECAY_MIN_EARLIER ) ) ), 'strlen' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	foreach ( array_chunk( $cand, 500 ) as $chunk ) {
		$in = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUBSTRING(d, 1, 7) AS ym, SUM(clicks) AS c FROM %i WHERE src = 'gsc' AND metric = 'p' AND kw_id = 0 AND period IN ('day', 'month') AND d >= %s AND d < %s AND page IN ($in) GROUP BY page, ym", ...array_merge( array( $obs, $from, $upto ), $chunk ) ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out['months'][ (string) $r->page ][ (string) $r->ym ] = (int) $r->c;
		}
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.page AS page, k.label AS label, SUBSTRING(o.d, 1, 7) AS ym, SUM(o.clicks) AS c FROM %i o JOIN %i k ON k.id = o.kw_id WHERE o.src = 'gsc' AND o.metric = 'qp' AND o.period IN ('day', 'month') AND o.d >= %s AND o.d < %s AND o.page IN ($in) GROUP BY o.page, k.label, ym", ...array_merge( array( $obs, $kw, $from, $upto ), $chunk ) ) ) as $r ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$out['terms'][ (string) $r->page ][ (string) $r->label ][ (string) $r->ym ] = (int) $r->c;
		}
		foreach ( $chunk as $p ) {
			$m = insightweb_rec_post_month( $p );
			if ( '' !== $m ) {
				$out['age'][ $p ] = $m;
			}
		}
	}
	return $out;
}

/**
 * Content decay rows for the daily run and the Overview (Plan B9): the raw reads cached for six hours, then the pure shaper
 * with the blocked addresses. Empty when Search Console has not been read or the stores are not ready.
 *
 * @param bool     $gsc_known Search Console has been read.
 * @param string[] $blocked   Paths with an open issue or a redirect (insightweb_rec_decay_blocked()).
 * @param string   $today     Today's date, Y-m-d, in the site's time zone.
 * @return array<int,array<string,mixed>> Rows as insightweb_rec_shape_decay() gives them.
 */
function insightweb_rec_feed_decay( bool $gsc_known, array $blocked, string $today ): array {
	if ( ! $gsc_known || ! function_exists( 'insightweb_si_ready' ) || ! insightweb_si_ready() || ! function_exists( 'insightweb_si_table' ) ) {
		return array();
	}
	$cur = insightweb_rec_month_index( substr( $today, 0, 7 ) );
	if ( $cur < 0 ) {
		return array();
	}
	$last_idx = $cur - 1;
	$key      = 'insightweb_rec_decay_' . md5( insightweb_rec_month_of( $last_idx ) );
	$raw      = get_transient( $key );
	if ( ! is_array( $raw ) ) {
		$raw = insightweb_rec_decay_read( $last_idx );
		set_transient( $key, $raw, 6 * HOUR_IN_SECONDS );
	}
	return insightweb_rec_shape_decay(
		(array) ( $raw['months'] ?? array() ),
		(array) ( $raw['site'] ?? array() ),
		$blocked,
		array(
			'last'  => insightweb_rec_month_of( $last_idx ),
			'age'   => (array) ( $raw['age'] ?? array() ),
			'terms' => (array) ( $raw['terms'] ?? array() ),
		)
	);
}

/* ---------- Everything together ---------- */

/**
 * Every feed, the source states and what is not available, in one array for the engine. Reads only; no network.
 *
 * @return array<string, mixed>
 */
function insightweb_rec_feeds(): array {
	$today       = insightweb_rec_today();
	$window      = insightweb_rec_window( $today );
	$states      = insightweb_rec_source_states( $window );
	$gsc         = 'ok' === $states['gsc']['state'];
	$not_indexed = insightweb_rec_feed_not_indexed( $gsc );
	$crawler     = insightweb_rec_feed_crawler_access( $gsc );
	$dup         = insightweb_rec_feed_duplicate_evidence( $gsc );
	$rm_paths    = array();
	foreach ( array_merge( (array) $not_indexed, (array) $crawler ) as $row ) {
		$rp = (string) ( $row['target'] ?? $row['page'] ?? '' );
		if ( '' !== $rp ) {
			$rm_paths[] = $rp;
		}
	}
	if ( is_array( $dup ) && ! empty( $dup['rows'] ) ) {
		foreach ( (array) $dup['rows'] as $row ) {
			$rp = (string) ( $row['target'] ?? $row['page'] ?? '' );
			if ( '' !== $rp ) {
				$rm_paths[] = $rp;
			}
		}
	}
	$rm_paths    = array_values( array_unique( array_filter( $rm_paths ) ) );
	$rm_scores   = function_exists( 'insightweb_rec_feed_rankmath_scores' ) ? insightweb_rec_feed_rankmath_scores( $rm_paths ) : array();
	$ga4_ke      = function_exists( 'insightweb_si_ga4_key_events_by_page' ) ? insightweb_si_ga4_key_events_by_page() : array();
	return array(
		'window'             => $window,
		'gaps'               => insightweb_rec_feed_gaps(),
		'not_indexed'        => $not_indexed,
		'crawler_access'     => $crawler,
		'bing_crawl'         => insightweb_rec_feed_bing_crawl(),
		'clarity_flags'      => insightweb_rec_feed_clarity_flags( $gsc ),
		'pagespeed_flags'    => insightweb_rec_feed_pagespeed_flags( $gsc ),
		'rising'             => insightweb_rec_feed_rising(),
		'duplicate_evidence' => $dup,
		'rankmath_scores'    => $rm_scores,
		'ga4_key_events'     => $ga4_ke,
		'query_pages'        => insightweb_rec_feed_query_pages( $gsc ),
		'decay'              => insightweb_rec_feed_decay( $gsc, insightweb_rec_decay_blocked( $not_indexed, $crawler, $dup, insightweb_rec_redirect_map() ), $today ),
		'source_states'      => $states,
		'not_available'      => array(
			'canonical'           => ( is_array( $dup ) && ! empty( $dup['canonical_available'] ) ) ? 'available' : 'not_stored',
			'rising_impr'         => 'not_collected',    // a rising term's own impressions and position.
			'bing_crawl_per_page' => function_exists( 'insightweb_si_bing_crawl_issues' ) ? 'stored_summary' : 'not_stored',
			'url_inspection_all'  => 'partial_queue',    // URL Inspection checks a daily queue, not every page.
			'bing_volume_other'   => 'top_keywords_only', // Bing volumes exist for priority and quick-win keywords only.
		),
	);
}

/**
 * Search Console query × page clicks over the last 28 days for the real-conflicts rule (B8): the most clicked queries
 * (at most INSIGHTWEB_REC_CONFLICT_CAP, each with at least INSIGHTWEB_REC_CONFLICT_MIN_CLICKS), each address's clicks in
 * the window and per day, and each address's title. Read from the stored daily rows only (obs: gsc, qp, day), bounded by
 * the cap and by the window. Kept for six hours, since Search Console rows arrive once a day. Empty until those rows exist.
 *
 * @param bool $gsc_known Search Console has been read.
 * @return array<int,array{query: string, pages: array<string,int>, daily: array<string,array<string,int>>, titles: array<string,string>}>
 */
function insightweb_rec_feed_query_pages( bool $gsc_known ): array {
	global $wpdb;
	if ( ! $gsc_known || ! function_exists( 'insightweb_si_table' ) ) {
		return array();
	}
	$since = gmdate( 'Y-m-d', time() - 28 * DAY_IN_SECONDS );
	$key   = 'insightweb_rec_qp_' . md5( $since );
	$kept  = get_transient( $key );
	if ( is_array( $kept ) ) {
		return $kept;
	}
	$obs  = insightweb_si_table( 'obs' );
	$kw   = insightweb_si_table( 'keywords' );
	$top  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT o.kw_id AS id, k.label AS label FROM %i o JOIN %i k ON k.id = o.kw_id WHERE o.src = 'gsc' AND o.metric = 'qp' AND o.period = 'day' AND o.d >= %s GROUP BY o.kw_id, k.label HAVING SUM(o.clicks) >= %d ORDER BY SUM(o.clicks) DESC LIMIT %d", $obs, $kw, $since, INSIGHTWEB_REC_CONFLICT_MIN_CLICKS, INSIGHTWEB_REC_CONFLICT_CAP ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- the cap and the floor are constants.
	$feed = array();
	if ( $top ) {
		$queries = array();
		foreach ( $top as $t ) {
			$queries[ (int) $t->id ] = array(
				'query'  => (string) $t->label,
				'pages'  => array(),
				'daily'  => array(),
				'titles' => array(),
			);
		}
		$ids  = array_keys( $queries );
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$args = array_merge( array( $obs, $since ), $ids );
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT kw_id, page, d, clicks FROM %i WHERE src = 'gsc' AND metric = 'qp' AND period = 'day' AND d >= %s AND clicks > 0 AND kw_id IN ($in)", ...$args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $in is %d placeholders only.
		foreach ( $rows as $r ) {
			$id   = (int) $r->kw_id;
			$page = (string) $r->page;
			if ( '' === $page || ! isset( $queries[ $id ] ) ) {
				continue;
			}
			$day                                 = (string) $r->d;
			$c                                   = (int) $r->clicks;
			$queries[ $id ]['pages'][ $page ]    = ( $queries[ $id ]['pages'][ $page ] ?? 0 ) + $c;
			$queries[ $id ]['daily'][ $day ][ $page ] = ( $queries[ $id ]['daily'][ $day ][ $page ] ?? 0 ) + $c;
		}
		$titles = array();
		foreach ( $queries as $q ) {
			foreach ( array_keys( $q['pages'] ) as $page ) {
				if ( ! array_key_exists( $page, $titles ) ) {
					$titles[ $page ] = insightweb_rec_page_title( (string) $page );
				}
			}
		}
		foreach ( $queries as $q ) {
			$q['titles'] = array_intersect_key( $titles, $q['pages'] );
			$feed[]      = $q;
		}
	}
	set_transient( $key, $feed, 6 * HOUR_IN_SECONDS );
	return $feed;
}

/** A page's title by its site path; '' when the address is not one of the site's posts or pages. */
function insightweb_rec_page_title( string $path ): string {
	$id = function_exists( 'url_to_postid' ) ? (int) url_to_postid( home_url( $path ) ) : 0;
	return $id ? (string) get_the_title( $id ) : '';
}
