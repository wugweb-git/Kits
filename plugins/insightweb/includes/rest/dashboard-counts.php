<?php
/**
 * InsightWeb Dashboard counts: built by the job insightweb_dash_build, never while a screen loads. It sums the
 * Search Console rows Search Insights already stores (table insightweb_obs, src gsc, daily rows) for 7, 28 and 90 days and
 * the same length before, and keeps the result in the transient insightweb_dash. No remote call is made.
 *
 * The job runs twice a day, once more right after the daily Search Console import, and once when the Dashboard finds
 * nothing stored (a single event).
 *
 * @package insightweb
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const INSIGHTWEB_DASH        = 'insightweb_dash';
const INSIGHTWEB_DASH_JOB    = 'insightweb_dash_build';
const INSIGHTWEB_DASH_RANGES = array( 7, 28, 90 );
const INSIGHTWEB_DASH_TOP    = 10;

add_action( INSIGHTWEB_DASH_JOB, 'insightweb_dash_build' );

// Twice a day, booked from an admin request; not while Search Insights is switched off by Delete data.
add_action(
	'admin_init',
	function () {
		if ( ! get_option( 'insightweb_off' ) && ! wp_next_scheduled( INSIGHTWEB_DASH_JOB ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'twicedaily', INSIGHTWEB_DASH_JOB );
		}
	}
);

// Right after the daily import (insightweb_si_daily runs at priority 10): count again in a separate request.
add_action( 'insightweb_daily', 'insightweb_dash_request', 20 );

// Delete data clears this job with the others.
add_filter( 'insightweb_si_cron_hooks', fn( $h ) => array_merge( (array) $h, array( INSIGHTWEB_DASH_JOB ) ) );

/**
 * Ask for a count now (the Dashboard's first view, Count now, or after the daily import): one single event, never a
 * count in this request.
 *
 * @return bool Whether a count is waiting to run.
 */
function insightweb_dash_request(): bool {
	if ( wp_next_scheduled( INSIGHTWEB_DASH_JOB, array( 'now' ) ) ) {
		return true;
	}
	return false !== wp_schedule_single_event( time(), INSIGHTWEB_DASH_JOB, array( 'now' ) );
}

/**
 * The job: every range from the stored rows.
 *
 * @param string $why 'now' when asked for, '' on the regular run.
 * @return array The counts.
 */
function insightweb_dash_build( $why = '' ) {
	unset( $why );
	if ( get_option( 'insightweb_off' ) ) { // After Delete data: keep no figures.
		delete_transient( INSIGHTWEB_DASH );
		return array();
	}
	$c = array(
		'at'     => time(),
		'end'    => '',
		'ranges' => array(),
	);
	if ( function_exists( 'insightweb_si_ready' ) && insightweb_si_ready() ) {
		$c = insightweb_dash_count( $c );
	}
	set_transient( INSIGHTWEB_DASH, $c, 2 * DAY_IN_SECONDS );
	return $c;
}

/**
 * Sum the stored Search Console rows. Anchored on the newest stored day, since Search Console runs a few days behind.
 *
 * @param array $c Counts so far (at).
 * @return array at, end (Y-m-d), ranges: days => [ days, stored, prevStored, clicks, impr, pos, prev*, pages, queries, chart, topPages, topQueries ].
 */
function insightweb_dash_count( array $c ): array {
	global $wpdb;
	$o   = insightweb_si_table( 'obs' );
	$end = (string) $wpdb->get_var( $wpdb->prepare( "SELECT MAX(d) FROM %i WHERE src = 'gsc' AND metric = 'total' AND period = 'day'", $o ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- background count.
	if ( '' === $end ) {
		foreach ( INSIGHTWEB_DASH_RANGES as $n ) {
			$c['ranges'][ $n ] = array(
				'days'       => $n,
				'from'       => function_exists( 'wp_date' ) ? wp_date( 'Y-m-d', time() - ( $n - 1 ) * DAY_IN_SECONDS ) : gmdate( 'Y-m-d', time() - ( $n - 1 ) * 86400 ),
				'stored'     => 0,
				'prevStored' => 0,
				'clicks'     => 0,
				'impr'       => 0,
				'pos'        => null,
				'prevClicks' => 0,
				'prevImpr'   => 0,
				'prevPos'    => null,
				'pages'      => 0,
				'queries'    => 0,
				'prevPages'  => 0,
				'prevQuery'  => 0,
				'chart'      => array(),
				'topPages'   => array(),
				'topQueries' => array(),
				'empty'      => true,
				'is_mock'    => false,
				'message'    => function_exists( '__' ) ? __( 'Not yet. Search Console figures appear after the first daily run.', 'insightweb' ) : 'Not yet. Search Console figures appear after the first daily run.',
			);
		}
		return $c;
	}
	$c['end'] = $end;
	$e        = new DateTimeImmutable( $end, wp_timezone() );
	$longest  = max( INSIGHTWEB_DASH_RANGES );
	$first    = $e->modify( '-' . ( 2 * $longest - 1 ) . ' days' )->format( 'Y-m-d' );
	// One row per day: the site totals (clicks, impressions, position weighted by impressions).
	$days = array();
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- background count.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT d, SUM(clicks) c, SUM(impr) i, SUM(pos * impr) pw FROM %i WHERE src = 'gsc' AND metric = 'total' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY d ORDER BY d", $o, $first, $end ) ) as $r ) {
		$days[ (string) $r->d ] = array( (int) $r->c, (int) $r->i, (float) $r->pw );
	}
	$k = insightweb_si_table( 'keywords' );
	// The distinct pages and searches of all six windows (each range and the one before it) in two scans of the rows, not twelve
	// (28 Nov 2026: each window read the same rows again; on the 294,656-row site that was most of the Dashboard count).
	$windows = array();
	foreach ( INSIGHTWEB_DASH_RANGES as $n ) {
		$windows[ 'now' . $n ]  = array( $e->modify( '-' . ( $n - 1 ) . ' days' )->format( 'Y-m-d' ), $end );
		$windows[ 'prev' . $n ] = array( $e->modify( '-' . ( 2 * $n - 1 ) . ' days' )->format( 'Y-m-d' ), $e->modify( '-' . $n . ' days' )->format( 'Y-m-d' ) );
	}
	$distinct = array(
		'p' => insightweb_dash_distinct( 'p', 'page_key', $windows ),
		'q' => insightweb_dash_distinct( 'q', 'kw_id', $windows ),
	);
	foreach ( INSIGHTWEB_DASH_RANGES as $n ) {
		$from  = $e->modify( '-' . ( $n - 1 ) . ' days' )->format( 'Y-m-d' );
		$pfrom = $e->modify( '-' . ( 2 * $n - 1 ) . ' days' )->format( 'Y-m-d' );
		$pend  = $e->modify( '-' . $n . ' days' )->format( 'Y-m-d' );
		$now   = insightweb_dash_window( $days, $from, $end );
		$prev  = insightweb_dash_window( $days, $pfrom, $pend );
		$row   = array(
			'days'       => $n,
			'from'       => $from,
			'stored'     => $now['stored'],
			'prevStored' => $prev['stored'],
			'clicks'     => $now['clicks'],
			'impr'       => $now['impr'],
			'pos'        => $now['pos'],
			'prevClicks' => $prev['clicks'],
			'prevImpr'   => $prev['impr'],
			'prevPos'    => $prev['pos'],
			'pages'      => $distinct['p'][ 'now' . $n ],
			'queries'    => $distinct['q'][ 'now' . $n ],
			'prevPages'  => $prev['stored'] ? $distinct['p'][ 'prev' . $n ] : 0,
			'prevQuery'  => $prev['stored'] ? $distinct['q'][ 'prev' . $n ] : 0,
			'chart'      => array(),
			'chartImpr'  => array(),
			'chartPos'   => array(),
			'topPages'   => array(),
			'topQueries' => array(),
		);
		foreach ( $days as $d => $v ) {
			if ( $d >= $from ) {
				$row['chart'][ $d ]     = $v[0];
				$row['chartImpr'][ $d ] = $v[1];
				$row['chartPos'][ $d ]  = $v[1] > 0 ? round( $v[2] / $v[1], 1 ) : null; // impression-weighted average position of the day
			}
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- background count; table name only.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT page, SUM(clicks) c, SUM(impr) i, SUM(pos * impr) / NULLIF(SUM(impr), 0) p FROM {$o} WHERE src = 'gsc' AND metric = 'p' AND period = 'day' AND d BETWEEN %s AND %s GROUP BY page_key, page ORDER BY c DESC, i DESC LIMIT %d", $from, $end, INSIGHTWEB_DASH_TOP ) ) as $r ) {
			$row['topPages'][] = array( (string) $r->page, (int) $r->c, (int) $r->i, null === $r->p ? null : round( (float) $r->p, 1 ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- background count; table names only.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT k.label, SUM(o.clicks) c, SUM(o.impr) i, SUM(o.pos * o.impr) / NULLIF(SUM(o.impr), 0) p FROM {$o} o JOIN {$k} k ON k.id = o.kw_id WHERE o.src = 'gsc' AND o.metric = 'q' AND o.period = 'day' AND o.d BETWEEN %s AND %s GROUP BY o.kw_id, k.label ORDER BY c DESC, i DESC LIMIT %d", $from, $end, INSIGHTWEB_DASH_TOP ) ) as $r ) {
			$row['topQueries'][] = array( (string) $r->label, (int) $r->c, (int) $r->i, null === $r->p ? null : round( (float) $r->p, 1 ) );
		}
		$c['ranges'][ $n ] = $row;
	}
	return $c;
}

/**
 * The select list that counts the distinct values of a column in several date windows in one scan: one
 * COUNT(DISTINCT CASE WHEN d BETWEEN a AND b THEN col END) per window.
 *
 * @param string                  $col     Column (page_key or kw_id).
 * @param array<string, string[]> $windows Name => [ from, to ] (Y-m-d, inclusive).
 * @return array{0: string, 1: string[]} The select list and its values, in order.
 */
function insightweb_dash_distinct_select( string $col, array $windows ): array {
	$col = 'kw_id' === $col ? 'kw_id' : 'page_key'; // The only two columns asked.
	$sql = array();
	$arg = array();
	foreach ( $windows as $name => $w ) {
		$sql[] = "COUNT(DISTINCT CASE WHEN d BETWEEN %s AND %s THEN {$col} END)";
		$arg[] = $w[0];
		$arg[] = $w[1];
	}
	unset( $name );
	return array( implode( ', ', $sql ), $arg );
}

/**
 * Distinct pages (metric p) or searches (metric q) with impressions on the days of each window, from the stored rows.
 * The same figures as one COUNT(DISTINCT col) ... AND impr > 0 query per window.
 *
 * @param string                  $metric  p or q.
 * @param string                  $col     page_key or kw_id.
 * @param array<string, string[]> $windows Name => [ from, to ].
 * @return array<string, int> Name => count.
 */
function insightweb_dash_distinct( string $metric, string $col, array $windows ): array {
	global $wpdb;
	$out = array_fill_keys( array_keys( $windows ), 0 );
	if ( ! $windows ) {
		return $out;
	}
	$o                 = insightweb_si_table( 'obs' );
	list( $sel, $arg ) = insightweb_dash_distinct_select( $col, $windows );
	$lo                = min( array_column( $windows, 0 ) );
	$hi                = max( array_column( $windows, 1 ) );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- background count; $sel is built from fixed text and one %s per date.
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT {$sel} FROM %i WHERE src = 'gsc' AND metric = %s AND period = 'day' AND d BETWEEN %s AND %s AND impr > 0", array_merge( $arg, array( $o, $metric, $lo, $hi ) ) ), ARRAY_N );
	if ( is_array( $row ) ) {
		$i = 0;
		foreach ( array_keys( $windows ) as $name ) {
			$out[ $name ] = (int) ( $row[ $i++ ] ?? 0 );
		}
	}
	return $out;
}

/**
 * Totals of the stored days between two dates (inclusive).
 *
 * @param array  $days Y-m-d => [ clicks, impressions, position × impressions ].
 * @param string $from First day.
 * @param string $to   Last day.
 * @return array stored (days with rows), clicks, impr, pos (weighted by impressions; null without impressions).
 */
function insightweb_dash_window( array $days, string $from, string $to ): array {
	$out = array(
		'stored' => 0,
		'clicks' => 0,
		'impr'   => 0,
		'pos'    => null,
	);
	$pw  = 0.0;
	foreach ( $days as $d => $v ) {
		if ( $d < $from || $d > $to ) {
			continue;
		}
		++$out['stored'];
		$out['clicks'] += (int) $v[0];
		$out['impr']   += (int) $v[1];
		$pw            += (float) $v[2];
	}
	if ( $out['impr'] > 0 ) {
		$out['pos'] = round( $pw / $out['impr'], 1 );
	}
	return $out;
}
