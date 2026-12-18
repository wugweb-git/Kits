<?php
/**
 * Tests (no WordPress, no network) for the AdSense read through Site Kit (includes/integrations/adsense-read.php). The module is a
 * stand-in that records its calls; the reply shapes are the two a Site Kit report can take in PHP (an array, and an object with
 * getHeaders() and getRows()). The live reply shape is not checked here: the first live run checks it.
 *
 * Usage: php plugins/insightweb/tests/adsense-read-test.php
 *
 * @package insightweb
 */

// phpcs:disable -- a command-line test with stand-ins for WordPress and the run log.
define( 'ABSPATH', '/' );
define( 'INSIGHTWEB_DIR', dirname( __DIR__ ) . '/' );

$GLOBALS['O']      = array();
$GLOBALS['WRITES'] = array();
$GLOBALS['RUNS']   = array();
$GLOBALS['MODULE'] = null;
$GLOBALS['SITE']   = null; // What insightweb_si_with_module() gives: a module, or a WP_Error.

function __( $s ) { return $s; }
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['O'] ) ? $GLOBALS['O'][ $k ] : $d; }
function add_action( $hook, $cb, $p = 10, $n = 1 ) {}
function wp_timezone() { return new DateTimeZone( 'UTC' ); }
class WP_Error {
	public $code;
	public $message;
	public function __construct( $code = '', $message = '' ) { $this->code = $code; $this->message = $message; }
	public function get_error_message() { return $this->message; }
}
function is_wp_error( $v ) { return $v instanceof WP_Error; }
function insightweb_conn_blocked( $id ) { return false; }
function insightweb_si_run_start( $src ) { $GLOBALS['RUNS'][] = array( 'start', $src ); }
function insightweb_si_run_ok( $src, $info = array() ) { $GLOBALS['RUNS'][] = array( 'ok', $src, $info ); }
function insightweb_si_run_fail( $src, $msg ) { $GLOBALS['RUNS'][] = array( 'fail', $src, $msg ); }
function insightweb_si_run_guard( $src, $fn, ...$args ) { return $fn( ...$args ); }
function insightweb_si_obs_replace_day( $src, $day, $rows, $period = 'day', $metrics = array(), $shape = 'value' ) {
	$GLOBALS['WRITES'][] = array( $src, $day, $rows );
	return count( $rows );
}
function insightweb_si_with_module( string $slug, callable $callback, bool $ignore_off = false ) {
	if ( is_wp_error( $GLOBALS['SITE'] ) ) {
		return $GLOBALS['SITE'];
	}
	return $callback( $GLOBALS['MODULE'] );
}

/** A Site Kit module stand-in: records get_data calls and answers from $GLOBALS['REPLIES'][day]. */
class Fake_Module {
	public $calls = array();
	public function get_data( $name, $args = array() ) {
		$this->calls[] = array( $name, $args );
		$day = $args['startDate'] ?? '';
		$r   = $GLOBALS['REPLIES'][ $day ] ?? null;
		if ( $r instanceof Exception ) {
			throw $r;
		}
		return $r;
	}
}
class Fake_Header {
	private $n;
	public function __construct( $n ) { $this->n = $n; }
	public function getName() { return $this->n; }
}
class Fake_Cell {
	private $v;
	public function __construct( $v ) { $this->v = $v; }
	public function getValue() { return $this->v; }
}
class Fake_Row {
	private $c;
	public function __construct( $c ) { $this->c = $c; }
	public function getCells() { return $this->c; }
}
class Fake_Report {
	private $h;
	private $r;
	public function __construct( $h, $r ) { $this->h = $h; $this->r = $r; }
	public function getHeaders() { return $this->h; }
	public function getRows() { return $this->r; }
}

require_once INSIGHTWEB_DIR . 'includes/integrations/adsense-read.php';

$fails = 0;
function t( $ok, $name ) { global $fails; echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n"; if ( ! $ok ) { ++$fails; } }

$HEAD = array(
	array( 'name' => 'DATE', 'type' => 'DIMENSION' ),
	array( 'name' => 'ESTIMATED_EARNINGS', 'type' => 'METRIC_CURRENCY' ),
	array( 'name' => 'IMPRESSIONS', 'type' => 'METRIC_TALLY' ),
	array( 'name' => 'PAGE_VIEWS_CTR', 'type' => 'METRIC_RATIO' ),
	array( 'name' => 'PAGE_VIEWS_RPM', 'type' => 'METRIC_CURRENCY' ),
);
$ROW = array( 'cells' => array( array( 'value' => '2026-12-10' ), array( 'value' => '1.23' ), array( 'value' => '4500' ), array( 'value' => '0.0123' ), array( 'value' => '2.45' ) ) );
$GOOD = array( 'headers' => $HEAD, 'rows' => array( $ROW ) );

$p = insightweb_si_adsense_parse( $GOOD );
t( is_array( $p ) && 1.23 === $p['ESTIMATED_EARNINGS'] && 4500.0 === $p['IMPRESSIONS'] && 0.0123 === $p['PAGE_VIEWS_CTR'] && 2.45 === $p['PAGE_VIEWS_RPM'], '1: an array reply maps the four columns to their values' );

$obj = new Fake_Report(
	array_map( fn( $h ) => new Fake_Header( $h['name'] ), $HEAD ),
	array( new Fake_Row( array( new Fake_Cell( '2026-12-10' ), new Fake_Cell( '1.23' ), new Fake_Cell( '4500' ), new Fake_Cell( '0.0123' ), new Fake_Cell( '2.45' ) ) ) )
);
$p = insightweb_si_adsense_parse( $obj );
t( is_array( $p ) && 1.23 === $p['ESTIMATED_EARNINGS'] && 2.45 === $p['PAGE_VIEWS_RPM'], '2: an object reply (getHeaders/getRows) maps the same way' );

$miss = array( 'headers' => array_values( array_filter( $HEAD, fn( $h ) => 'PAGE_VIEWS_RPM' !== $h['name'] ) ), 'rows' => array( $ROW ) );
$p = insightweb_si_adsense_parse( $miss );
t( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'PAGE_VIEWS_RPM' ), '3: a missing column is an error that names it, never a zero' );

$p = insightweb_si_adsense_parse( array( 'headers' => $HEAD, 'rows' => array() ) );
t( array() === $p, '4: a day with no rows is no activity (empty figures, not an error)' );

$bad = $ROW; $bad['cells'][1] = array( 'value' => 'n/a' );
$p = insightweb_si_adsense_parse( array( 'headers' => $HEAD, 'rows' => array( $bad ) ) );
t( is_wp_error( $p ) && false !== strpos( $p->get_error_message(), 'ESTIMATED_EARNINGS' ), '5: a value that is not a number is an error, never a zero' );

t( is_wp_error( insightweb_si_adsense_parse( array( 'rows' => array() ) ) ), '6: a reply with no headers is an error' );

$GLOBALS['MODULE'] = new Fake_Module();
$GLOBALS['REPLIES'] = array( '2026-12-10' => $GOOD, '2026-12-09' => $GOOD, '2026-12-08' => $GOOD );
$GLOBALS['SITE'] = null;
$GLOBALS['WRITES'] = array(); $GLOBALS['RUNS'] = array();
$rep = insightweb_si_adsense_run( array( 'days' => array( '2026-12-10', '2026-12-09', '2026-12-08' ) ) );
t( '' === $rep['error'] && 3 === count( $GLOBALS['WRITES'] ) && 12 === $rep['rows'], '7: three days write three days of four rows each' );
$call = $GLOBALS['MODULE']->calls[0] ?? array( '', array() );
t( 'report' === $call[0] && '2026-12-10' === $call[1]['startDate'] && '2026-12-10' === $call[1]['endDate'] && array( 'DATE' ) === $call[1]['dimensions'], '7: the report is asked for one day, by DATE' );
t( array( 'ESTIMATED_EARNINGS', 'IMPRESSIONS', 'PAGE_VIEWS_CTR', 'PAGE_VIEWS_RPM' ) === $call[1]['metrics'], '7: the four shared metrics are asked for, in Site Kit\'s list' );
$rows = $GLOBALS['WRITES'][0][2] ?? array();
t( array( 'earnings', 'impressions', 'ctr', 'rpm' ) === array_column( $rows, 3 ) && 'adsense' === $GLOBALS['WRITES'][0][0], '7: rows are stored under src adsense, one per metric' );
t( array( 'start', 'adsense' ) === array_slice( $GLOBALS['RUNS'][0], 0, 2 ) && 'ok' === $GLOBALS['RUNS'][1][0], '7: the run logs a start and a good run' );

$GLOBALS['MODULE'] = new Fake_Module();
$GLOBALS['REPLIES'] = array( '2026-12-10' => $GOOD, '2026-12-09' => new Exception( 'AdSense is not linked' ), '2026-12-08' => $GOOD );
$GLOBALS['WRITES'] = array(); $GLOBALS['RUNS'] = array();
$rep = insightweb_si_adsense_run( array( 'days' => array( '2026-12-10', '2026-12-09', '2026-12-08' ) ) );
t( false !== strpos( $rep['error'], '2026-12-09' ) && false !== strpos( $rep['error'], 'not linked' ), '8: a failing day stops the run and names the day and the reason' );
t( 1 === count( $GLOBALS['WRITES'] ), '8: the days after the failure are not read or stored' );
t( 'fail' === ( $GLOBALS['RUNS'][1][0] ?? '' ), '8: the run logs a failure' );

$GLOBALS['MODULE'] = new Fake_Module();
$GLOBALS['SITE'] = new WP_Error( 'insightweb_sitekit', 'Site Kit by Google is not active.' );
$GLOBALS['WRITES'] = array(); $GLOBALS['RUNS'] = array();
$rep = insightweb_si_adsense_run( array( 'days' => array( '2026-12-10' ) ) );
t( 'Site Kit by Google is not active.' === $rep['error'] && 0 === count( $GLOBALS['WRITES'] ), '9: without Site Kit, nothing is read or stored, and the reason is said' );
$GLOBALS['SITE'] = null;

$GLOBALS['MODULE'] = new Fake_Module();
$GLOBALS['REPLIES'] = array( '2026-12-10' => $GOOD );
$GLOBALS['WRITES'] = array(); $GLOBALS['RUNS'] = array();
insightweb_si_adsense_run( array( 'days' => array( '2026-12-10' ), 'dry' => true ) );
t( 0 === count( $GLOBALS['WRITES'] ) && 0 === count( $GLOBALS['RUNS'] ), '10: a dry run stores nothing and writes no run log' );

$GLOBALS['MODULE'] = new Fake_Module();
$GLOBALS['REPLIES'] = array( '2026-12-10' => array( 'headers' => $HEAD, 'rows' => array() ) );
$GLOBALS['WRITES'] = array(); $GLOBALS['RUNS'] = array();
$rep = insightweb_si_adsense_run( array( 'days' => array( '2026-12-10' ) ) );
t( '' === $rep['error'] && 0 === count( $GLOBALS['WRITES'] ) && 'ok' === ( $GLOBALS['RUNS'][1][0] ?? '' ), '11: a day with no activity is a good run that stores nothing' );

t( 3 === INSIGHTWEB_SI_ADSENSE_DAYS && 'insightweb_adsense' === INSIGHTWEB_SI_ADSENSE_CRON, '12: three days a run, on the adsense cron hook' );

echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit( $fails ? 1 : 0 );
