<?php
/**
 * Tests (no WordPress, no network) for the Search Console daily import keeping a day when one report fails
 * (includes/integrations/search-console.php, audit items 9 and 21):
 *
 * 1. One page whose split call fails keeps the other pages' rows; the day is not lost and the error is recorded.
 * 2. One failing report (the country split, or the site total) leaves that report out of the store; the rest is stored.
 * 3. Every report failing is still an error: nothing is kept, nothing is written.
 * 4. A day with a failed report is logged as a failure naming the report, and the rest of the day is stored.
 *
 * The module is a stand-in that answers each searchanalytics request from a table. WordPress functions are stand-ins.
 *
 * Usage: php plugins/insightweb/tests/gsc-partial-day-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
function __( $s ) { return $s; }
function is_wp_error( $v ) { return $v instanceof WP_Error; }
class WP_Error {
	public $code;
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->code = $c; $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function insightweb_si_table( $t ) { return 'wp_insightweb_' . $t; }
function insightweb_conn_blocked( $id ) { return false; }
function insightweb_si_path( $u ) { return (string) wp_parse_url_path( $u ); }
function insightweb_si_qp_page( $u ) { return insightweb_si_path( $u ); }
function insightweb_si_page_key( $u ) { return insightweb_si_path( $u ); } // the stored page key (keyword-sync.php), stubbed as its path.
function wp_parse_url_path( $u ) { $p = parse_url( $u, PHP_URL_PATH ); return $p ? $p : $u; }
function insightweb_si_norm( $q ) { return strtolower( trim( $q ) ); }
function insightweb_si_kw_ids( $labels, $role ) { $o = array(); foreach ( $labels as $i => $l ) { $o[ insightweb_si_norm( $l ) ] = $i + 1; } return $o; }
function insightweb_si_with_module( $name, $cb ) { return $cb( $GLOBALS['MODULE'] ); }
function insightweb_si_rankmath_gsc_run( $days, $dry, $why ) { return null; }
function insightweb_si_run_ok( $k, $info ) { $GLOBALS['LOG'][] = array( 'ok', $k, $info ); }
function insightweb_si_run_fail( $k, $m ) { $GLOBALS['LOG'][] = array( 'fail', $k, $m ); }
function update_option() { return true; }
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
$GLOBALS['WRITES'] = array();
$GLOBALS['LOG']    = array();
function insightweb_si_obs_replace_day( $src, $day, $rows, $period, $metrics, $shape ) {
	$GLOBALS['WRITES'][] = array( 'day' => $day, 'rows' => count( $rows ), 'metrics' => $metrics );
	return count( $rows );
}

// Rows as Site Kit returns them: objects with accessor methods.
class Fake_Row {
	private $k;
	private $c;
	private $i;
	private $p;
	public function __construct( $k, $c, $i, $p ) { $this->k = $k; $this->c = $c; $this->i = $i; $this->p = $p; }
	public function getKeys() { return $this->k; }
	public function getClicks() { return $this->c; }
	public function getImpressions() { return $this->i; }
	public function getPosition() { return $this->p; }
}
class Rowed_Module {
	public $fail = array();
	public function get_data( $type, $args ) {
		$dims = implode( ',', $args['dimensions'] );
		$url  = $args['url'] ?? '';
		$key  = $url ? 'split:' . $url : $dims;
		if ( ! empty( $this->fail[ $key ] ) ) {
			return new WP_Error( 'boom', 'Search Console said no for ' . $key );
		}
		$day = $args['startDate'];
		$out = array();
		if ( 'date' === $dims ) {
			$out[] = array( 'keys' => array( $day ), 'clicks' => 4, 'impressions' => 40, 'position' => 2.0 );
		} elseif ( 'date,query' === $dims && '' === $url ) {
			$out[] = array( 'keys' => array( $day, 'alpha' ), 'clicks' => 2, 'impressions' => 20, 'position' => 2.0 );
		} elseif ( 'date,query,page' === $dims ) {
			for ( $i = 0; $i < 5000; $i++ ) { // over the limit: the day is truncated and the split runs
				$out[] = array( 'keys' => array( $day, 'q' . $i, 'https://site.test/a/' ), 'clicks' => 0, 'impressions' => 1, 'position' => 9.0 );
			}
		} elseif ( 'date,page' === $dims ) {
			$out[] = array( 'keys' => array( $day, 'https://site.test/a/' ), 'clicks' => 5, 'impressions' => 50, 'position' => 1.0 );
			$out[] = array( 'keys' => array( $day, 'https://site.test/b/' ), 'clicks' => 3, 'impressions' => 30, 'position' => 1.0 );
		} elseif ( 'date,query' === $dims && '' !== $url ) {
			$out[] = array( 'keys' => array( $day, 'split-' . $url ), 'clicks' => 1, 'impressions' => 3, 'position' => 1.0 );
		}
		$rows = array();
		foreach ( $out as $r ) {
			$rows[] = new Fake_Row( $r['keys'], $r['clicks'], $r['impressions'], $r['position'] );
		}
		return $rows;
	}
}

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

require_once dirname( __DIR__ ) . '/includes/integrations/search-console.php';
$DAY = '2026-12-10';
if ( ! defined( 'INSIGHTWEB_SI_ROLE_SEARCHED' ) ) { define( 'INSIGHTWEB_SI_ROLE_SEARCHED', 16 ); }

/* 1. One page's split call fails: the other pages are kept, the day is not lost. */
$m = new Rowed_Module();
$m->fail['split:https://site.test/b/'] = true;
$d = insightweb_si_gsc_fetch_day( $m, $DAY );
t( ! is_wp_error( $d ), '1: a failed page split does not fail the day' );
t( ! is_wp_error( $d ) && isset( $d['failed']['qp-split'] ), '1: the failed split is recorded' );
t( ! is_wp_error( $d ) && in_array( 'split-https://site.test/a/', array_map( fn( $r ) => $r[0][1] ?? '', $d['qp'] ), true ), '1: the page that loaded keeps its split rows' );

/* 2. The country split fails: the rest of the day is stored, and the country metrics are kept, not blanked. */
$m = new Rowed_Module();
$m->fail['date,country'] = true;
$d = insightweb_si_gsc_fetch_day( $m, $DAY );
t( ! is_wp_error( $d ) && isset( $d['failed']['c'] ), '2: a failing country report is recorded and the day is kept' );
t( ! is_wp_error( $d ) && ! empty( $d['total'] ) && ! empty( $d['q'] ), '2: the other reports still have their rows' );

/* 3. Every report failing is an error: nothing is kept. */
$m = new Rowed_Module();
foreach ( array( 'date', 'date,query', 'date,query,page', 'date,page', 'date,country', 'date,country,page', 'date,country,query' ) as $k ) {
	$m->fail[ $k ] = true;
}
$d = insightweb_si_gsc_fetch_day( $m, $DAY );
t( is_wp_error( $d ), '3: when every report fails the day is an error' );

/* 4. The store keeps the metrics that failed: they are left out of the replace. */
$GLOBALS['WRITES'] = array();
$m                 = new Rowed_Module();
$m->fail['date,country'] = true;
$m->fail['date,country,page'] = true;
$m->fail['date,country,query'] = true;
$d = insightweb_si_gsc_fetch_day( $m, $DAY );
insightweb_si_gsc_store_day( $DAY, $d );
$metrics = $GLOBALS['WRITES'][0]['metrics'] ?? array();
t( ! in_array( 'c', $metrics, true ) && ! in_array( 'cp', $metrics, true ) && ! in_array( 'cq', $metrics, true ), '4: the failed country reports are not replaced' );
t( in_array( 'total', $metrics, true ) && in_array( 'q', $metrics, true ), '4: the reports that loaded are replaced' );

/* 5. The run logs the day as failed, naming the report, and still writes the day's other reports. */
$GLOBALS['LOG'] = array();
$GLOBALS['WRITES'] = array();
$GLOBALS['MODULE'] = new Rowed_Module();
$GLOBALS['MODULE']->fail['date,country'] = true;
$r = insightweb_si_gsc_run( array( 'days' => array( $DAY ) ) );
$last = end( $GLOBALS['LOG'] );
t( count( $GLOBALS['WRITES'] ) === 1, '5: the day is stored' );
t( is_array( $last ) && 'fail' === $last[0] && false !== strpos( (string) $last[2], 'c' ), '5: the run is logged as a failure naming the report' );
t( empty( $r['error'] ), '5: the run reports no error for the whole run' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
