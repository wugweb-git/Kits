<?php
/**
 * Tests (no WordPress) for the Rank Math fallback of the daily Search Console run (includes/integrations/rank-math.php):
 *
 * 1. insightweb_si_rankmath_days_to_fill(): only days with no stored Search Console total are filled.
 * 2. insightweb_si_rankmath_gsc_run() against a stand-in database: days Search Console already stored are kept (never
 *    replaced, so their country rows and hidden-search figures stay); missing days are filled; with every day already
 *    stored nothing is written and null is returned, so the caller logs why Site Kit could not be used.
 *
 * Usage: php plugins/insightweb/tests/rankmath-fallback-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress.
define( 'ABSPATH', '/' );
class WP_Error {
	public $m;
	public function __construct( $c = '', $m = '' ) { $this->m = $m; }
	public function get_error_message() { return $this->m; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function __( $s ) { return $s; }
function home_url( $p = '' ) { return 'https://site.test' . $p; }
function insightweb_si_table( $t ) { return 'wp_insightweb_' . $t; }
function insightweb_conn_blocked( $id ) { return false; }
$GLOBALS['stored_days'] = array();
$GLOBALS['written']     = array();
$GLOBALS['log']         = array();
function insightweb_si_gsc_store_day( $day, $data ) { $GLOBALS['written'][] = $day; return count( $data['qp'] ); }
function insightweb_si_run_ok( $k, $info ) { $GLOBALS['log'][] = array( 'ok', $k, $info ); }
function insightweb_si_run_fail( $k, $m ) { $GLOBALS['log'][] = array( 'fail', $k, $m ); }
class Stand_In_DB {
	public $prefix = 'wp_';
	public function prepare( $q, ...$a ) { return array( $q, is_array( $a[0] ?? null ) ? $a[0] : $a ); }
	public function get_var( $p ) { return 'wp_rank_math_analytics_gsc'; }
	public function get_results( $p ) {
		return array( (object) array( 'query' => 'stray dogs', 'page' => '/a/', 'c' => 3, 'i' => 40, 'p' => 6.0 ) );
	}
	public function get_col( $p ) {
		$asked = array_slice( $p[1], 1 );
		return array_values( array_intersect( $GLOBALS['stored_days'], $asked ) );
	}
}
$GLOBALS['wpdb'] = new Stand_In_DB();
require dirname( __DIR__ ) . '/includes/integrations/rank-math.php';

$fail = 0;
function chk( $ok, $what ) { global $fail; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $what . "\n"; if ( ! $ok ) { ++$fail; } }

// 1. Pure.
$days = array( '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-04' );
chk( array( '2026-12-03', '2026-12-04' ) === insightweb_si_rankmath_days_to_fill( $days, array( '2026-12-01', '2026-12-02' ) ), 'only days with no stored total are filled' );
chk( array() === insightweb_si_rankmath_days_to_fill( $days, $days ), 'every day stored: nothing to fill' );

// 2. The run.
$GLOBALS['stored_days'] = array( '2026-12-01', '2026-12-02' );
$rep                    = insightweb_si_rankmath_gsc_run( $days, false, 'Site Kit is not connected.' );
chk( array( '2026-12-03', '2026-12-04' ) === $GLOBALS['written'], 'days Search Console already stored are not replaced; the missing two are filled' );
chk( array( '2026-12-01', '2026-12-02' ) === $rep['kept'], 'the report names the days kept' );
chk( 'ok' === $GLOBALS['log'][0][0] && 2 === $GLOBALS['log'][0][2]['kept'], 'the run is logged with the number of days kept' );

$GLOBALS['written']     = array();
$GLOBALS['log']         = array();
$GLOBALS['stored_days'] = $days;
chk( null === insightweb_si_rankmath_gsc_run( $days, false, 'Site Kit is not connected.' ) && ! $GLOBALS['written'] && ! $GLOBALS['log'], 'every day stored: nothing written, null returned so Site Kit\'s failure is logged by the caller' );

echo $fail ? "\n{$fail} failed\n" : "\nall ok\n";
exit( $fail ? 1 : 0 );
