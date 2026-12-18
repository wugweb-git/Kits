<?php
/**
 * Tests (no WordPress, no network) for Discover and Google News paging (includes/integrations/search-console-types.php,
 * audit item 21): each day and type is read in pages of 1,000 rows (startRow moves on); a short last page ends the day;
 * a day that fills all the pages is recorded as truncated and the run is logged as a failure naming it.
 *
 * Usage: php plugins/insightweb/tests/gsc-types-paging-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress and Site Kit's Search Console client.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error {
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function add_filter() {}
function add_action() {}
function apply_filters( $t, $v ) { return $GLOBALS['FILTERS'][ $t ] ?? $v; }
$GLOBALS['FILTERS'] = array();
$GLOBALS['SLEEP'] = 0;
function wp_strip_all_tags( $s ) { return strip_tags( (string) $s ); }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
function insightweb_si_path( $u ) { return (string) $u; }
function insightweb_si_page_key( $u ) { return insightweb_si_path( $u ); } // the stored page key (keyword-sync.php), stubbed as its path.
function insightweb_si_ready() { return true; }
function insightweb_conn_blocked( $id ) { return false; }
function insightweb_gsa_property( $s ) { return 'sc-domain:site.test'; }
function get_option( $k, $d = false ) {
	return 'googlesitekit_search-console_settings' === $k ? array( 'propertyID' => 'sc-domain:site.test' ) : $d;
}
function insightweb_si_with_module( $name, $cb ) { return $cb( new Stub_Module() ); }
function insightweb_si_run_start( $k ) {}
function insightweb_si_run_ok( $k, $info ) { $GLOBALS['LOG'][] = array( 'ok', $k, $info ); }
function insightweb_si_run_fail( $k, $m ) { $GLOBALS['LOG'][] = array( 'fail', $k, $m ); }
function insightweb_si_obs_replace_day( $src, $day, $rows, $period, $metrics, $shape ) { return count( $rows ); }
class Stub_Module {
	public function get_client() { return null; }
}
class Fake_Row {
	private $k;
	public function __construct( $k ) { $this->k = $k; }
	public function getKeys() { return $this->k; }
	public function getClicks() { return 1; }
	public function getImpressions() { return 2; }
	public function getPosition() { return 3.0; }
}
class Fake_Response {
	private $rows;
	public function __construct( $rows ) { $this->rows = $rows; }
	public function getRows() { return $this->rows; }
}
class Fake_SA_Req {
	public $d = array();
	public function __call( $n, $a ) {
		if ( 0 === strpos( $n, 'set' ) ) {
			$this->d[ lcfirst( substr( $n, 3 ) ) ] = $a[0] ?? null;
		}
		return $this;
	}
}
// The rows a stand-in property has: one new address per row, so every row counts once.
$GLOBALS['ROWS_FOR']  = fn( int $start, int $limit ) => null;
$GLOBALS['REQS']      = array();
$GLOBALS['LOG']       = array();
$GLOBALS['SA_TOTAL'] = 0;
// A fake clock: it moves only when a stand-in request says it took STEP seconds. No wall clock, no sleep.
$GLOBALS['T']    = 1000.0;
$GLOBALS['STEP'] = 0.0;
$GLOBALS['FILTERS']['insightweb_si_types_clock'] = fn( $precise ) => $GLOBALS['T'];
class Fake_SearchAnalytics {
	public function query( $property, $req ) {
		$d = $req->d;
		$GLOBALS['REQS'][] = array( $d['type'] ?? '', $d['startDate'] ?? '', (int) ( $d['startRow'] ?? 0 ), (int) ( $d['rowLimit'] ?? 0 ) );
		$start = (int) ( $d['startRow'] ?? 0 );
		$limit = (int) ( $d['rowLimit'] ?? 0 );
		$GLOBALS['T'] += $GLOBALS['STEP'];
		$n     = ( $GLOBALS['ROWS_FOR'] )( $start, $limit );
		$rows  = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$rows[] = new Fake_Row( array( 'https://site.test/' . $d['type'] . '/' . $d['startDate'] . '/' . ( $start + $i ) ) );
		}
		return new Fake_Response( $rows );
	}
}
$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

// Site Kit's Search Console client classes, namespaced as Site Kit ships them.
eval( 'namespace Google\\Site_Kit_Dependencies\\Google\\Service\\SearchConsole {
	class SearchAnalyticsQueryRequest extends \\Fake_SA_Req {}
}' );
eval( 'namespace Google\\Site_Kit_Dependencies\\Google\\Service {
	class SearchConsole {
		public $searchanalytics;
		public function __construct( $client ) { $this->searchanalytics = new \\Fake_SearchAnalytics(); }
	}
}' );

// The run guard (includes/db/run-log.php) is tested on its own; here the job runs as it is.
function insightweb_si_run_guard( $src, $fn, ...$args ) { return $fn( ...$args ); }
require_once dirname( __DIR__ ) . '/includes/integrations/search-console-types.php';

/* 1. Every page is full: all ten pages are read for each day and type, and the days are marked truncated. */
$GLOBALS['ROWS_FOR'] = fn( int $start, int $limit ) => 1000;
$GLOBALS['REQS']     = array();
$GLOBALS['LOG']      = array();
$out = insightweb_si_gsc_types_run( false );
$discover = array_filter( $GLOBALS['REQS'], fn( $r ) => 'discover' === $r[0] );
$starts   = array_values( array_unique( array_map( fn( $r ) => $r[2], $discover ) ) );
sort( $starts );
t( array( 0, 1000, 2000, 3000, 4000, 5000, 6000, 7000, 8000, 9000 ) === $starts, '1: a full day is read in ten pages, startRow moving 1,000 at a time' );
t( 60 === count( $GLOBALS['REQS'] ), '1: 3 days, 2 types, 10 pages each: 60 requests' );
t( ! is_wp_error( $out ) && 6 === count( $out['truncated'] ?? array() ), '1: each full day and type is listed as truncated (3 days x 2 types)' );
$fail = array_values( array_filter( $GLOBALS['LOG'], fn( $l ) => 'gsc_types' === $l[1] ) );
t( 1 === count( $fail ) && 'fail' === $fail[0][0] && false !== strpos( (string) $fail[0][2], 'discover' ), '1: the run is logged as a failure naming the days that filled every page' );

/* 2. The last page is short: the day stops there, and every row is counted once. */
$GLOBALS['ROWS_FOR'] = fn( int $start, int $limit ) => 0 === $start ? 1000 : 200;
$GLOBALS['REQS']     = array();
$GLOBALS['LOG']      = array();
$out = insightweb_si_gsc_types_run( false );
$day_d = array_values( array_filter( $GLOBALS['REQS'], fn( $r ) => 'discover' === $r[0] ) );
t( 6 === count( $day_d ), '2: a short last page ends the day (two requests for each of three days)' );
t( ! is_wp_error( $out ) && 1200 === ( array_values( $out['discover'] ?? array() )[0] ?? null ), '2: the two pages are stored as 1,200 pages' );
t( ! is_wp_error( $out ) && empty( $out['truncated'] ), '2: a day that ends inside a page is not truncated' );
$ok = array_values( array_filter( $GLOBALS['LOG'], fn( $l ) => 'gsc_types' === $l[1] && 'ok' === $l[0] ) );
t( 1 === count( $ok ), '2: the run is logged as done' );

/* 3. Out of time before the first day: nothing is read or stored, and the days are reported as not read. */
$GLOBALS['FILTERS']['insightweb_si_types_budget'] = 0;
$GLOBALS['ROWS_FOR'] = fn( int $start, int $limit ) => 1000;
$GLOBALS['REQS']     = array();
$GLOBALS['LOG']      = array();
$GLOBALS['WRITES']   = array();
$out = insightweb_si_gsc_types_run( false );
t( array() === $GLOBALS['REQS'], '3: no page is requested once the budget is gone' );
t( ! is_wp_error( $out ) && 6 === count( $out['skipped'] ?? array() ), '3: every day and type is reported as skipped' );
$fail = array_values( array_filter( $GLOBALS['LOG'], fn( $l ) => 'gsc_types' === $l[1] ) );
t( 1 === count( $fail ) && 'fail' === $fail[0][0] && false !== strpos( (string) $fail[0][2], 'time ran out' ), '3: the run is logged as a failure saying time ran out' );

/* 4. Out of time part-way through a day: that day is stored as read and marked truncated; the rest are skipped. */
$GLOBALS['FILTERS']['insightweb_si_types_budget'] = 0.02;
$GLOBALS['STEP']     = 0.01;
$GLOBALS['ROWS_FOR'] = fn( int $start, int $limit ) => 1000;
$GLOBALS['REQS']     = array();
$GLOBALS['LOG']      = array();
$GLOBALS['WRITES']   = array();
$out = insightweb_si_gsc_types_run( false );
$first_discover = array_values( array_filter( $GLOBALS['REQS'], fn( $r ) => 'discover' === $r[0] ) );
t( count( $first_discover ) >= 2 && count( $first_discover ) < 30, '4: the budget stops the reads part-way (' . count( $first_discover ) . ' requests)' );
t( ! is_wp_error( $out ) && ! empty( $out['truncated'] ), '4: the day cut short is marked truncated' );
t( ! is_wp_error( $out ) && ! empty( $out['skipped'] ), '4: later days are skipped, not stored empty' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
